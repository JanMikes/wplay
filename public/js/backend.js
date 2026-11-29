/* wplay backend adapter.
 * READ side: the small `window.claude.use('db'|'user')` API the Hrozen liga UI was written against
 * (originally the Claude artifact runtime) — live documents from GET /api/state?since=<rev> (polled).
 * WRITE side: `wplay.cmd(name, payload)` -> POST /api/command/<name> (intent commands, docs/DOMAIN.md);
 * the server owns every rule and computed value. Plus login / registration / claim helpers and
 * `wplay.now()` — the server clock (the live table must agree across TV and phones).
 */
(()=>{
  'use strict';
  const H={'Content-Type':'application/json','X-Requested-With':'wplay','Accept':'application/json'};
  const store=new Map();            // "collection/id" -> data
  const subs=new Set();             // () => void, called after every change
  const meSubs=new Set();
  let rev=0,me=null,loaded=false,timer=null,inflight=false,again=false,failures=0,offset=null;
  let readyResolve;const ready=new Promise(r=>readyResolve=r);

  const clone=v=>v===undefined?undefined:JSON.parse(JSON.stringify(v));
  const isObj=v=>v&&typeof v==='object'&&!Array.isArray(v);
  const merge=(a,b)=>{for(const k in b){const v=b[k];if(isObj(v)&&isObj(a[k]))merge(a[k],v);else a[k]=v}return a};

  class ApiError extends Error{constructor(msg,code,status){super(msg);this.code=code;this.status=status}}
  async function api(method,url,body){
    let r;
    try{r=await fetch(url,{method,headers:H,credentials:'same-origin',cache:'no-store',body:body===undefined?undefined:JSON.stringify(body)})}
    catch(e){throw new ApiError('Spojení se serverem selhalo','network',0)}
    let j=null;try{j=await r.json()}catch(e){}
    if(!r.ok)throw new ApiError(j?.message||'Chyba serveru ('+r.status+')',j?.code||'http_'+r.status,r.status);
    return j;
  }

  const fire=()=>{subs.forEach(f=>{try{f()}catch(e){console.error(e)}})};
  function apply(state){
    if(state.full)store.clear();
    for(const d of state.docs){const k=d.c+'/'+d.id;if(d.data===null)store.delete(k);else store.set(k,d.data)}
    rev=Math.max(state.full?0:rev,state.rev);
    const meChanged=JSON.stringify(me)!==JSON.stringify(state.me);me=state.me;
    if(meChanged&&loaded)meSubs.forEach(f=>{try{f(me)}catch(e){}});
    return state.docs.length>0||state.full;
  }
  async function poll(){
    if(inflight){again=true;return}inflight=true;again=false;clearTimeout(timer);
    try{
      const t0=Date.now();const st=await api('GET','/api/state?since='+rev);const t1=Date.now();
      // server clock offset, measured at the request midpoint and smoothed (skips slow round-trips)
      if(typeof st.now==='number'&&t1-t0<2000){const o=st.now-(t0+t1)/2;offset=offset===null?o:offset*0.7+o*0.3}
      const changed=apply(st);failures=0;
      if(!loaded){loaded=true;readyResolve()}
      if(changed)fire();
    }catch(e){failures++;if(!loaded&&failures>=3){loaded=true;readyResolve()}}
    finally{inflight=false;if(again)setTimeout(poll,0);else schedule()}
  }
  // Poll until the local copy includes revision `target` (a command's result) — at most ~2 s.
  async function syncTo(target){for(let i=0;i<40&&rev<target;i++){if(inflight)await new Promise(r=>setTimeout(r,50));else await poll()}}
  function schedule(){clearTimeout(timer);const base=document.hidden?5000:1500;timer=setTimeout(poll,failures?Math.min(15000,base*2**failures):base)}
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)poll()});
  addEventListener('online',()=>poll());

  const snap=p=>({id:p.split('/').pop(),exists:store.has(p),data:()=>clone(store.get(p)),metadata:{}});
  const doc=p=>({
    get:async()=>{await ready;return snap(p)},
    onSnapshot(f){let last;const run=()=>{const s=JSON.stringify(store.get(p)??null);if(s===last)return;last=s;f(snap(p))};subs.add(run);ready.then(()=>setTimeout(run,0));return()=>subs.delete(run)}
  });
  const collection=c=>({
    doc:id=>doc(c+'/'+id),
    onSnapshot(f){let last;const run=()=>{const ks=[...store.keys()].filter(k=>k.startsWith(c+'/'));const s=JSON.stringify(ks.map(k=>[k,store.get(k)]));if(s===last)return;last=s;f({docs:ks.map(snap)})};subs.add(run);ready.then(()=>setTimeout(run,0));return()=>subs.delete(run)}
  });
  const user={
    isOwner:async()=>{await ready;return !!me?.admin},
    canEdit:async()=>{await ready;return !!me?.admin},
    can:async()=>{await ready;return !!me},
    id:async()=>{await ready;return me?.id||null},
  };
  window.claude={use:async n=>{await ready;return n==='db'?{doc,collection}:user}};

  window.wplay={
    ApiError,
    me:()=>me,
    onMe(f){meSubs.add(f);ready.then(()=>f(me))},
    login:(login,password)=>api('POST','/api/auth/login',{login,password}),
    logout:()=>api('POST','/api/auth/logout').catch(()=>{}),
    register:d=>api('POST','/api/auth/register',d),
    peekClaim:t=>api('GET','/api/auth/claim/'+encodeURIComponent(t)),
    claim:d=>api('POST','/api/auth/claim',d),
    forgot:email=>api('POST','/api/auth/forgot',{email}),
    changePassword:(currentPassword,newPassword)=>api('POST','/api/auth/password',{currentPassword,newPassword}),
    /** Run an intent command; resolves with {ok, rev, data} once the change is visible locally. */
    cmd:async(name,payload)=>{const r=await api('POST','/api/command/'+encodeURIComponent(name),payload||{});await syncTo(r.rev);return r},
    now:()=>Date.now()+(offset??0),
    refresh:poll,
  };
  poll();
})();
