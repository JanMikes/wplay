/* wplay backend adapter.
 * Implements the small `window.claude.use('db'|'user')` API the Hrozen liga UI was written against
 * (originally the Claude artifact runtime), on top of the wplay.cz JSON API:
 *   GET  /api/state?since=<rev>  -> changed docs since a revision (polled)
 *   POST /api/doc                -> {path, op: set|merge|delete, data}   (rules enforced server-side)
 * plus `window.wplay` helpers for login / registration / claim links / admin actions.
 */
(()=>{
  'use strict';
  const H={'Content-Type':'application/json','X-Requested-With':'wplay','Accept':'application/json'};
  const store=new Map();            // "collection/id" -> data
  const subs=new Set();             // () => void, called after every change
  const meSubs=new Set();
  let rev=0,me=null,loaded=false,timer=null,inflight=false,failures=0;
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
    if(inflight)return;inflight=true;clearTimeout(timer);
    try{
      const st=await api('GET','/api/state?since='+rev);
      const changed=apply(st);failures=0;
      if(!loaded){loaded=true;readyResolve()}
      if(changed)fire();
    }catch(e){failures++;if(!loaded&&failures>=3){loaded=true;readyResolve()}}
    finally{inflight=false;schedule()}
  }
  function schedule(){clearTimeout(timer);const base=document.hidden?5000:1500;timer=setTimeout(poll,failures?Math.min(15000,base*2**failures):base)}
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)poll()});
  addEventListener('online',()=>poll());

  const snap=p=>({id:p.split('/').pop(),exists:store.has(p),data:()=>clone(store.get(p)),metadata:{}});
  async function write(p,op,data){
    const r=await api('POST','/api/doc',{path:p,op,data:data??{}});
    if(r.data===null||op==='delete')store.delete(p);else store.set(p,r.data);
    fire();setTimeout(poll,50);
    return r;
  }
  const doc=p=>({
    get:async()=>{await ready;return snap(p)},
    set:d=>write(p,'set',clone(d)),
    update:d=>write(p,'merge',clone(d)),
    delete:()=>write(p,'delete'),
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
    claimLink:(playerId,send=false)=>api('POST','/api/admin/claim-link',{playerId,send}),
    forgot:email=>api('POST','/api/auth/forgot',{email}),
    approve:async playerId=>{const r=await api('POST','/api/admin/approve',{playerId});await poll();return r},
    refresh:poll,
  };
  poll();
})();
