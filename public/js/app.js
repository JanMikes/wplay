{
const GLYPHS=['♠','♥','♦','♣','A','K','Q','J','10','7','★','♛','$','?'];
const COLORS=['#E3B04B','#F08A84','#8FD3B6','#9DB7F5','#F3EBD8','#C9A2F0','#F5B57A','#7FD1E8','#D6E36B','#F2A0C8'];
const DEF_BLINDS='10/20, 20/40, 30/60, 50/100, 100/200, 200/400, 400/800, 500/1000, 1000/2000, 2000/4000';
const S={props:{},votes:{},openT:new Set(),year:(()=>{try{return localStorage.getItem('hl-year')}catch(e){return null}})(),players:{},games:{},tours:{},jack:{},settings:{},emails:{},loaded:0,db:null,user:null,admin:false,canWrite:false,uid:null};
const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const num=(v,d=0)=>Number.isFinite(+v)?+v:d;
const fmt=(x,dec=1)=>(Math.round(x*10**dec)/10**dec).toLocaleString('cs-CZ');
const $=id=>document.getElementById(id);
const toast=m=>{const t=$('toast');t.textContent=m;t.style.display='block';clearTimeout(toast.h);toast.h=setTimeout(()=>t.style.display='none',2600)};
function openModal(title,html,onClose){const m=$('modal');m.innerHTML=`<div class="mbox" role="dialog" aria-modal="true" aria-label="${esc(title)}"><div class="mhead"><h2>${esc(title)}</h2><button type="button" class="mx" aria-label="Zavřít">×</button></div>${html}</div>`;m.hidden=false;document.documentElement.style.overflow='hidden';m._onClose=onClose;m.querySelector('.mx').onclick=closeModal;m.onmousedown=e=>{m._down=e.target===m};m.ontouchstart=e=>{m._down=e.target===m};m.onclick=e=>{if(e.target===m&&m._down)closeModal();m._down=false};setTimeout(()=>[...m.querySelectorAll('.mbox input:not([type=hidden]):not([type=radio]),.mbox select,.mbox textarea')].find(x=>x.offsetParent)?.focus(),40)}
function closeModal(){const m=$('modal');if(m.hidden)return;m.hidden=true;m._refresh=null;m.innerHTML='';document.documentElement.style.overflow='';const f=m._onClose;m._onClose=null;f&&f()}
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeModal()});
const fsEl=()=>document.fullscreenElement||document.webkitFullscreenElement;
const fsSync=()=>{if(!fsEl())document.body.classList.remove('fsmode')};document.addEventListener('fullscreenchange',fsSync);document.addEventListener('webkitfullscreenchange',fsSync);
function fsOn(){document.body.classList.add('fsmode');const el=document.documentElement;const r=el.requestFullscreen||el.webkitRequestFullscreen;try{r&&Promise.resolve(r.call(el)).catch(()=>{})}catch(e){}}
function fsOff(){document.body.classList.remove('fsmode');if(fsEl()){const x=document.exitFullscreen||document.webkitExitFullscreen;try{x&&Promise.resolve(x.call(document)).catch(()=>{})}catch(e){}}}
document.addEventListener('click',e=>{const b=e.target.closest&&e.target.closest('#fs,#fsx');if(!b)return;e.preventDefault();b.id==='fs'?fsOn():fsOff()});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&document.body.classList.contains('fsmode')&&$('modal').hidden)fsOff()});
const pid=()=>Math.random().toString(36).slice(2,10);
const AVN=20;const hasImg=p=>Number.isInteger(p?.avatar)&&p.avatar>=0&&p.avatar<AVN;
function av(p,size=36){if(hasImg(p))return `<img class="av" src="av/a${String(p.avatar).padStart(2,'0')}.webp" alt="" width="${size}" height="${size}" style="width:${size}px;height:${size}px;object-fit:cover;background:#F3EBD8">`;const c=COLORS[num(p?.color)%COLORS.length]||COLORS[0];const g=GLYPHS[num(p?.glyph)%GLYPHS.length]||'♠';return `<span class="av" aria-hidden="true" style="--c:${c};width:${size}px;height:${size}px;font-size:${Math.round(size*(g.length>1?.38:.5))}px">${esc(g)}</span>`}
const pname=id=>S.players[id]?.nick||'?';
const plink=id=>`<a class="pl" href="#hrac-${esc(id)}">${av(S.players[id],30)}<span>${esc(pname(id))}</span></a>`;
const pa=(id,size=26)=>`<span class="pl" style="gap:8px">${av(S.players[id],size)}<span>${esc(pname(id))}</span></span>`;
const pl=(n,a,b,c)=>n===1?a:n>=2&&n<=4?b:c;
const fdate=d=>{const m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(d||'');return m?`${+m[3]}. ${+m[2]}. ${m[1]}`:''};
const PAYL=['1. místo','2. místo','Výhra za hru'];
const AUTO_SPLIT=[43.3,21.7,35];
const paySplit=()=>{const x=S.settings.paySplit2;return Array.isArray(x)&&x.length===3?x.map(v=>num(v)):[43.3,21.7,35]};
const splitPot=(pot,pc)=>{const a=pc.map(p=>Math.round(pot*p/100/50)*50);const tot=pc.reduce((x,y)=>x+y,0);if(tot===100)a[0]+=pot-a.reduce((x,y)=>x+y,0);return a};
const kc=v=>num(v).toLocaleString('cs-CZ')+' Kč';
const payFor=(b,n)=>{const x=S.settings.payouts?.[b]?.[n];return Array.isArray(x)?x:null};
function payBox(t,e){if(!t.buyIn)return '';const n=e.n;const pot=num(t.buyIn)*n;const pay=t.payout||[];const ng=(t.gameIds||[]).length||1;const sum=num(pay[0])+num(pay[1])+num(pay[2])*ng;
  const who=i=>i<2&&t.status==='done'?e.rows.filter(r=>r.rank===i+1).map(r=>pa(r.p,26)).join(' '):'';
  return `<div class="card"><h3 style="margin-bottom:14px">Výplatní listina</h3><div class="row" style="justify-content:space-between;margin-bottom:10px"><span class="mut">Vklad ${kc(t.buyIn)} × ${n} hráčů</span><b class="gold">Bank ${kc(pot)}</b></div>${PAYL.map((l,i)=>`<div class="row" style="justify-content:space-between;border-top:1px solid var(--line);padding:9px 0;flex-wrap:nowrap"><span>${l}</span><span class="row" style="gap:10px;flex-wrap:nowrap">${who(i)}<b>${pay[i]?kc(pay[i])+(i===2?` <span class="small mut" style="font-weight:400">× ${ng}</span>`:''):'–'}</b></span></div>`).join('')}${pot-sum?`<div class="row small mut" style="justify-content:space-between;border-top:1px solid var(--line);padding-top:9px"><span>Zbývá z banku</span><span>${kc(pot-sum)}</span></div>`:''}</div>`}
const gname=id=>S.games[id]?.name||S.props[id]?.name||'?';
const blindsOf=t=>String(t?.blinds||DEF_BLINDS).split(',').map(s=>s.trim()).filter(Boolean);

/* ---------- výpočty ---------- */
const IC={phone:'M8 2h8a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM11 18h2',list:'M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01',user:'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 4-6 8-6s8 2 8 6',check:'M5 12.5l4.5 4.5L19 7.5',x:'M6 6l12 12M18 6L6 18',bulb:'M9 18h6M10 21h4M12 3a6 6 0 0 0-4 10.5c.7.7 1 1.5 1 2.5h6c0-1 .3-1.8 1-2.5A6 6 0 0 0 12 3z',alert:'M12 8v5M12 16.5v.5M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',cards:'M7 4h8a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM17 7l2.2.6a2 2 0 0 1 1.4 2.4l-2.5 9.4M11 9l1.2 2.4L11 14l-1.2-2.6z',crown:'M3 18h18M4 8l4 4 4-7 4 7 4-4-2 10H6z',coins:'M5 7c0-1.7 3.1-3 7-3s7 1.3 7 3-3.1 3-7 3-7-1.3-7-3zM5 7v5c0 1.7 3.1 3 7 3s7-1.3 7-3V7M5 12v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5',target:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 1v5M12 18v5M1 12h5M18 12h5',swords:'M4 4l9 9M20 4l-9 9M7 17l-3 3M17 17l3 3M14.5 14.5l3 3M9.5 14.5l-3 3',shield:'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',star:'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3l-5.5 2.9 1-6.2L3 9.6l6.2-.9z',medal:'M12 4a5 5 0 1 0 0 10 5 5 0 0 0 0-10zM8.5 13L7 21l5-3 5 3-1.5-8',flame:'M12 3c1.5 3.5 6 5.5 6 10.5a6 6 0 0 1-12 0c0-2.5 1.2-4 2.5-5.5.3 2 1.3 3 2.5 3.5C11 9 10.5 6 12 3z',spade:'M12 3C9 7 4 9 4 13a4 4 0 0 0 7 2.6V18l-2 3h6l-2-3v-2.4A4 4 0 0 0 20 13c0-4-5-6-8-10z'};
const BD={king:{icon:'crown',label:'Hráč sezóny',desc:'Nejvyšší úspěšnost v sezóně'},points:{icon:'coins',label:'Král bodů',desc:'Nejvíc bodů v sezóně'},hunter:{icon:'target',label:'Lovec'},killer:{icon:'swords',label:'Kat stolu',desc:'Nejvíc vyřazených soupeřů'},iron:{icon:'shield',label:'Železný muž',desc:'Nejvíc odehraných turnajů'},bonus:{icon:'star',label:'Bonusový král',desc:'Nejvíc bonusů'},second:{icon:'medal',label:'Věčně druhý',desc:'Nejvíc druhých míst'},streak:{icon:'flame',label:'Série výher'},flush:{icon:'cards',label:'Čistá postupka'},spec:{icon:'spade',label:'Specialista'}};
const icon=(n,sz=18)=>`<svg width="${sz}" height="${sz}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${IC[n]||IC.star}"/></svg>`;
const badges=(st,p,big)=>(st.B?.[p]||[]).map(b=>big?`<div class="bdg lg"><span class="bi">${b.num?`<b class="bn">${b.num}</b>`:icon(b.icon,22)}</span><span><b>${esc(b.label)}</b><span class="bd">${esc(b.desc||'')}</span></span></div>`:`<span class="bi" data-tip="${esc(b.label+(b.desc?' – '+b.desc:''))}" aria-label="${esc(b.label+(b.desc?' – '+b.desc:''))}" role="img" tabindex="0">${b.num?`<b class="bn">${b.num}</b>`:icon(b.icon,16)}</span>`).join('');
const tYear=t=>String(t.season||(t.date||'').slice(0,4)||new Date().getFullYear());
const years=()=>[...new Set(Object.values(S.tours).map(tYear))].sort((a,b)=>b-a);
const curYear=()=>{const ys=years();if(S.year==='all'||ys.includes(S.year))return S.year;return ys[0]||String(new Date().getFullYear())};
const inYear=t=>curYear()==='all'||tYear(t)===curYear();
const yLabel=()=>curYear()==='all'?'všech let':curYear();
function yearBar(){const ys=years();if(!ys.length)return '';const y=curYear();const opts=[...ys.map(x=>[x,x]),['all','Všechna léta']];return `<div class="ydd"><button type="button" class="ybtn" aria-haspopup="listbox" aria-expanded="false" aria-label="Sezóna">${esc(y==='all'?'Všechna léta':y)}<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button><div class="ymenu" role="listbox" hidden>${opts.map(([v,l])=>`<button type="button" role="option" data-year="${esc(v)}" aria-selected="${v===y}" class="${v===y?'on':''}">${esc(l)}</button>`).join('')}</div></div>`}
const tourList=()=>Object.values(S.tours).sort((a,b)=>num(a.seq)-num(b.seq)||String(a.date||'').localeCompare(String(b.date||'')));
function evalT(t){
  const ps=(t.playerIds||[]).filter(x=>S.players[x]);const n=ps.length;const gs=t.gameIds||[];
  const rows=ps.map(p=>{let pts=0,mx=0,bon=0;const cells=gs.map(g=>{const v=t.scores?.[p]?.[g];const b=num(t.bonus?.[p]?.[g]);bon+=b;if(v===null||v===undefined||v==='')return{g,v:null,b};pts+=num(v);mx+=n-1;return{g,v:num(v),b}});return{p,pts,mx,bon,cells}});
  const key=r=>r.pts*1000+(t.tiebreakBonus?r.bon:0);
  const keys=[...new Set(rows.map(key))].sort((a,b)=>b-a);
  rows.forEach(r=>r.rank=keys.indexOf(key(r))+1);
  rows.sort((a,b)=>a.rank-b.rank||b.bon-a.bon);
  return{n,rows,gs,maxRank:keys.length};
}
function stats(league=true){
  const T=tourList().filter(t=>t.status==='done'&&(!league||t.league!==false)&&inYear(t));
  const P={};const H={};const gstat={};
  const get=p=>P[p]||(P[p]={p,events:0,wins:0,pod:0,last:0,second:0,pts:0,mx:0,gw:0,zero:0,bon:0,bt:{},pg:{},hist:[]});
  T.forEach(t=>{const e=evalT(t);e.rows.forEach(r=>{const s=get(r.p);s.events++;s.pts+=r.pts;s.mx+=r.mx;s.bon+=r.bon;
    if(r.rank===1)s.wins++;if(r.rank===2)s.second++;if(r.rank<=3)s.pod++;if(r.rank===e.maxRank&&e.n>1)s.last++;
    s.hist.push({t,rank:r.rank,pts:r.pts,mx:r.mx,bon:r.bon,cells:r.cells,n:e.n});
    r.cells.forEach(c=>{const bl=S.games[c.g]?.bonus||'Bonus';if(c.b)s.bt[bl]=(s.bt[bl]||0)+c.b;if(c.v===null)return;const q=s.pg[c.g]||(s.pg[c.g]={pts:0,mx:0,w:0,n:0});q.pts+=c.v;q.mx+=e.n-1;q.n++;if(c.v===e.n-1){q.w++;s.gw++}if(c.v===0)s.zero++});
    e.rows.forEach(o=>{if(o.p===r.p)return;const k=r.p+'|'+o.p;const h=H[k]||(H[k]=[0,0,0]);if(r.rank<o.rank)h[0]++;else if(r.rank>o.rank)h[1]++;else h[2]++});
  })});
  Object.values(P).forEach(s=>{s.eff=s.mx?100*s.pts/s.mx:0;s.avg=s.events?s.pts/s.events:0;s.best=s.hist.reduce((a,h)=>h.mx&&(!a||h.pts/h.mx>a.pts/a.mx)?h:a,null)});
  const order=Object.values(P).filter(s=>!S.players[s.p]?.hidden).sort((a,b)=>b.eff-a.eff||b.wins-a.wins);
  const B={};const give=(p,k,extra)=>{if(!p)return;(B[p]=B[p]||[]).push({k,...BD[k],...(extra||{})})};
  const best=f=>{let b=null,v=-1;order.forEach(s=>{const x=f(s);if(x>v){v=x;b=s}});return v>0?b:null};
  if(order.length){give(order[0].p,'king');give(best(s=>s.pts)?.p,'points');give(best(s=>s.events)?.p,'iron');give(best(s=>s.bon)?.p,'bonus');
    const sec=best(s=>s.second);if(sec&&sec.second>=2)give(sec.p,'second');
    const ko=best(s=>s.bt['Vyřazení']||0);if(ko)give(ko.p,'killer');
    Object.values(S.games).forEach(g=>{const c=order.filter(s=>s.pg[g.id]&&s.pg[g.id].n>=3).sort((a,b)=>b.pg[g.id].pts/b.pg[g.id].mx-a.pg[g.id].pts/a.pg[g.id].mx)[0];if(c)give(c.p,/lovec/i.test(g.name)?'hunter':'spec',{label:/lovec/i.test(g.name)?'Lovec':'Specialista – '+g.name,desc:`Nejvyšší úspěšnost ve hře ${g.name} (${Math.round(100*c.pg[g.id].pts/c.pg[g.id].mx)} %)`})});
    Object.values(S.jack).forEach(w=>{const t=S.tours[w.tid];if(t&&inYear(t)&&S.players[w.pid]&&!S.players[w.pid].hidden)give(w.pid,'flush',{desc:`${t.name}${t.date?' '+fdate(t.date):''} · vybral ${kc(w.amount)}`})});
    const run={},mx={};T.forEach(t=>{const e=evalT(t);e.rows.forEach(r=>{run[r.p]=r.rank===1?(run[r.p]||0)+1:0;mx[r.p]=Math.max(mx[r.p]||0,run[r.p])})});
    Object.entries(mx).forEach(([p,v])=>{if(v>=2&&!S.players[p]?.hidden)give(p,'streak',{num:v,desc:`nejdelší řada ${v} ${v<5?'výhry':'výher'} po sobě`})});
  }
  return{T,P,H,order,B};
}

/* ---------- navigace ---------- */
const NAV=[['zive','Živý stůl'],['turnaje','Turnaje'],['hraci','Hráči'],['statistiky','Statistiky'],['hry','Hry a jackpot']];
function route(){
  const h=(location.hash||'#domu').slice(1);const base=h.split('-')[0];
  $('nav').innerHTML=NAV.map(([k,l])=>`<a href="#${k}" class="${k==='zive'?'live ':''}${base===k||(base==='hrac'&&k==='hraci')||(base==='turnaj'&&k==='turnaje')?'on':''}">${l}${k==='zive'&&S.settings.liveId?' ●':''}</a>`).join('');{const me=myPlayer();const pl=`<a href="#profil" ${S.uid?'':'data-auth="1"'} class="navprof ${base==='profil'?'on':''}" aria-label="Můj profil" title="Můj profil">${me?av(me,32):icon('user',20)}</a>`;$('nav').innerHTML+=pl;$('hprof').innerHTML=pl}
  if(!S.loaded){return}
  const app=$('app');
  const v={domu:vHome,zive:vLive,turnaje:vTours,hraci:vPlayers,statistiky:vStats,jackpot:vGames,hry:vGames,profil:vProfile,registrace:vReg,hrac:vPlayer,turnaj:vTour,claim:vHome}[base]||vHome;
  const id=h.slice(base.length+1);
  if(document.activeElement&&app.contains(document.activeElement)&&document.activeElement.matches('input:not([type=checkbox]),textarea')&&route.keep===h)return; // neruš psaní
  route.keep=h;
  const op=[...app.querySelectorAll('details[open]')].map(d=>d.id);
  app.innerHTML=v(id);
  {const m=$('modal');if(!m.hidden&&m._refresh)m._refresh()}
  op.forEach(i=>{const d=i&&$(i);if(d)d.open=true});
  bind(base,id);
}
addEventListener('hashchange',()=>{route.keep=null;route();scrollTo(0,0)});
let rT;const rerender=()=>{cancelAnimationFrame(rT);rT=requestAnimationFrame(route)};

/* ---------- přehled ---------- */
function vHome(){
  const st=stats();const live=S.tours[S.settings.liveId];const done=st.T;const last=done[done.length-1];
  let h=`<section class="logo"><div class="big" style="font-size:clamp(36px,5.5vw,60px);color:#E6C27A">Hrozen liga</div><div class="tag">All in or nothing</div>${yearBar()}<p class="mut" style="margin:.6em 0 0">Domácí pokerová liga · sezóna ${esc(yLabel())} · ${done.length} odehraných turnajů · ${Object.values(S.players).filter(p=>!p.hidden).length} hráčů</p></section>`;
  if(live)h+=`<a class="card" href="#zive" style="text-decoration:none;color:inherit;border-color:var(--red)"><div class="row"><span class="medal" style="background:var(--red);color:var(--bg)">ŽIVĚ</span><h2>${esc(live.name||'Turnaj')}</h2></div><p class="mut" style="margin:.4em 0 0">Právě se hraje – klikni pro stůl s časovačem a blindy.</p></a>`;
  if(!st.order.length)return h+`<div class="empty">Zatím žádný odehraný turnaj. Založ první v sekci Turnaje.</div>`;
  const a=st.order[0],ptsKing=[...st.order].sort((x,y)=>y.pts-x.pts)[0];
  h+=`<section class="hero"><div class="card goldc"><div class="small" style="font-weight:300;font-size:12px;letter-spacing:.14em">HRÁČ SEZÓNY ${esc(curYear()==='all'?'':curYear())}</div><div class="row" style="gap:14px;flex-wrap:nowrap;margin:6px 0">${av(S.players[a.p],60)}<div class="big">${esc(pname(a.p))}</div></div><div style="font-weight:300;font-size:14px">${fmt(a.eff)} % úspěšnost · ${a.wins}× výhra · ${a.pod}× na bedně</div></div>
  <div class="card"><div class="small gold" style="font-weight:300;font-size:12px;letter-spacing:.14em">KRÁL BODŮ</div><div class="row" style="gap:14px;flex-wrap:nowrap;margin:6px 0">${av(S.players[ptsKing.p],60)}<div class="big">${esc(pname(ptsKing.p))}</div></div><div class="mut" style="font-weight:300;font-size:14px">${ptsKing.pts} bodů za ${ptsKing.events} turnajů</div></div>
  ${last?`<a class="card" href="#turnaj-${esc(last.id)}" style="text-decoration:none;color:inherit"><div class="small gold" style="font-weight:300;font-size:12px;letter-spacing:.14em">POSLEDNÍ TURNAJ</div><h2 style="margin:.2em 0">${esc(last.name)}</h2><div class="row mut" style="gap:8px;font-weight:300;font-size:14px">Vítěz: ${evalT(last).rows.filter(r=>r.rank===1).map(r=>pa(r.p,30)).join(' ')}</div></a>`:''}</section>`;
  h+=`<section><h2 style="margin-bottom:20px">Pořadí sezóny ${esc(curYear()==='all'?'– celkem':curYear())}</h2>${leaderTable(st,8)}<a href="#statistiky" style="display:inline-block;margin-top:24px">Všechny statistiky →</a></section>`;
  if(last){const ld=last.date?fdate(last.date):'';h+=`<section><div class="row" style="justify-content:space-between;align-items:baseline"><h2>Poslední turnaj: ${esc(last.name)}</h2><span class="mut">${esc(ld)}${ld?' · ':''}${evalT(last).n} hráčů</span></div><div style="margin-top:20px">${scoreTable(last,false)}</div><a href="#turnaj-${esc(last.id)}" style="display:inline-block;margin-top:24px">Detail turnaje →</a></section>`}
  {const ps=Object.values(S.players).filter(p=>!p.hidden).sort((a,b)=>(st.P[b.id]?.eff||0)-(st.P[a.id]?.eff||0)||a.nick.localeCompare(b.nick,'cs'));h+=`<section><h2 style="margin-bottom:20px">Hráči</h2><div class="prow">${ps.map(p=>pCard(st,p)).join('')}</div><a href="#hraci" style="display:inline-block;margin-top:24px">Všichni hráči →</a></section>`}
  return h;
}
function leaderTable(st,lim=99){
  return `<div class="scroll"><table class="ltab"><thead><tr><th>#</th><th>Hráč</th><th>Úspěšnost</th><th class="n">Turn.</th><th class="n">Výhry</th><th class="n">Bedna</th><th class="n">Body</th></tr></thead><tbody>${st.order.slice(0,lim).map((s,i)=>`<tr><td><b class="gold">${i+1}</b></td><td><span class="row" style="gap:10px;flex-wrap:nowrap">${plink(s.p)}<span class="pbad inl">${badges(st,s.p)}</span></span></td><td><div class="row" style="flex-wrap:nowrap;gap:8px"><div class="bar"><i style="width:${Math.min(100,s.eff)}%"></i></div><b>${fmt(s.eff)} %</b></div></td><td class="n">${s.events}</td><td class="n"><b>${s.wins}</b></td><td class="n">${s.pod}</td><td class="n">${s.pts}</td></tr>`).join('')}</tbody></table></div>`;
}

/* ---------- živý stůl ---------- */
const liveT=()=>S.tours[S.settings.liveId]||(S.demo?S.demoT:null);
/* A time call ends by itself at `until` (same rule as the server's LiveClock::effective), so every screen
   shows the right state even when nobody presses "Rozhodnuto". */
function liveOf(t){const L=t.live||{};const to=L.timeout;if(!to||num(to.until)>wplay.now())return L;
  const dur=Math.max(1,num(t.levelMin,15))*60000;const M={...L,timeout:null};if(to.resume){M.running=true;M.startedAt=num(to.until)-(dur-num(L.remaining,dur))}return M}
function liveCalc(t){
  const L=liveOf(t);const bl=blindsOf(t);const dur=Math.max(1,num(t.levelMin,15))*60000;
  let lv=num(L.level),rem=num(L.remaining,dur);
  if(L.running){const el=wplay.now()-num(L.startedAt);lv+=Math.floor(el/dur);rem=dur-(el%dur)}
  if(lv>=bl.length){lv=bl.length-1;if(L.running)rem=0}
  return{lv,rem,dur,bl,running:!!L.running,gi:num(L.gameIndex)};
}
function vLive(ph){
  const t=ph||liveT();
  if(!t){const nx=Object.values(S.tours).filter(x=>x.status!=='done').sort((a,b)=>num(b.createdAt)-num(a.createdAt)||String(b.date||'').localeCompare(String(a.date||'')))[0];
    const fake={id:'_ph',name:nx?.name||'Turnaj',playerIds:[],gameIds:nx?.gameIds?.length?nx.gameIds:Object.values(S.games).filter(g=>!g.novinka).sort((a,b)=>num(a.order)-num(b.order)).slice(0,5).map(g=>g.id),levelMin:nx?.levelMin,blinds:nx?.blinds,scores:{},live:{running:false,gameIndex:0,level:0}};
    let inner='';try{inner=vLive(fake)}catch(e){}
    return `<h1>Živý stůl</h1><div class="lph"><div class="lphbg" aria-hidden="true" inert>${inner}</div><div class="lphov"><div class="lphc">${nx?`<div class="small mut" style="letter-spacing:.14em;text-transform:uppercase">Připravený turnaj</div><div class="lphn">${esc(nx.name)}</div><div class="mut small">${[nx.date&&fdate(nx.date),(nx.playerIds||[]).length+' hráčů',(nx.gameIds||[]).length+' her'].filter(Boolean).map(esc).join(' · ')}</div>${S.admin?`<button class="btn" id="phStart">Zahájit turnaj</button>`:'<div class="mut small">Turnaj zatím nezačal.</div>'}`:`<div class="lphn">Žádný připravený turnaj</div>${S.admin?'<button class="btn" id="phNew">+ Založit turnaj</button>':''}`}<button class="btn ghost sm eyeb" id="demoBtn" aria-label="Zobrazit náhled" title="Zobrazit náhled"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button></div></div></div>`}
  const e=evalT(t);const ps=t.playerIds.filter(p=>S.players[p]);const n=ps.length;
  const LS=liveState(t);const c=LS.c;const g=LS.g;const gl=(t.gameIds||[]).length;
  const cards=ps.map(p=>{const r=e.rows.find(r=>r.p===p);const out=LS.out.includes(p);const v=t.scores?.[p]?.[g];const win=out&&num(v)===n-1;const last=LS.inn.length===1&&!out;
    const btn=S.admin?`<button type="button" class="xbtn${out?' undo':last?' ok':''}" data-elim="${esc(p)}" aria-label="${esc(pname(p))} – ${out?'vrátit do hry':last?'potvrdit vítěze':'vyřadit'}" title="${out?'Vrátit do hry':last?'Potvrdit vítěze':'Vyřadit'}">${out?'↺':last?'✓':'✕'}</button>`:'';
    const used=num(t.live?.times?.[p]);const left=Math.max(0,2-used);const tb=S.admin?`<button type="button" class="tbtn" data-time="${esc(p)}" ${left<=0||out||liveOf(t).timeout?'disabled':''} aria-label="Time pro ${esc(pname(p))}, zbývá ${left}×" title="Time – zbývá ${left}×"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9 2h6"/></svg><span>${left}</span></button>`:`<span class="tbtn ro" role="img" aria-label="Zbývá ${left}× time" title="Time – zbývá ${left}×"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9 2h6"/></svg><span>${left}</span></span>`;
    return `<div class="pc${out&&!win?' out':''}${win?' win':''}">${tb}${btn}<span class="avw">${av(S.players[p],72)}</span><b>${esc(pname(p))}</b><span class="pst">${win?'vítěz hry':out?`vyřazen · ${num(v)} b.`:'ve hře'}</span></div>`}).join('');
  const rc=['m1','m2','m3'];
  return `${t._demo?'<div class="note row" style="justify-content:space-between"><span>Náhled – turnaj ve skutečnosti neběží. Hráči a body jsou z posledního turnaje, časovač běží jen u tebe.</span><button class="btn ghost" id="demoOff">Ukončit náhled</button></div>':''}
  <button class="btn ghost fsx" id="fsx" type="button">✕ Ukončit celou obrazovku</button><div class="sb" id="lw">
  <div class="sbm">
   <div class="sbh"><div class="mut">${esc(t.name)} · Hra ${c.gi+1} z ${gl}</div><div class="gseq">${(t.gameIds||[]).map((x,i)=>`<span class="${i===c.gi?'cur':i<c.gi?'past':'next'}">${i<c.gi?'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12l5 5L20 6"/></svg>':''}<span class="gfull">${esc(gname(x))}</span><span class="gab" title="${esc(gname(x))}">${esc(gname(x).length<=4?gname(x):gname(x).slice(0,2).toUpperCase())}</span></span>`).join('<span class="gdot" aria-hidden="true">·</span>')}</div><button class="btn ghost sm" id="fs" aria-label="Celá obrazovka" title="Celá obrazovka"><svg class="fsi" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg><span class="fst">Celá obrazovka</span></button></div>
   <div class="sbt">${esc(gname(g))}</div>
   <div class="sbmid">
    <div class="sbc"><div class="lab">Zbývá</div><div class="trow"><div class="timer${c.running?'':' paused'}" id="ltimer">--:--</div>${S.admin?`<button type="button" class="pbtn" data-l="toggle" aria-label="${c.running?'Pozastavit čas':'Spustit čas'}" title="${c.running?'Pauza':'Spustit'}"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">${c.running?'<rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/>':'<path d="M8 5v14l11-7z"/>'}</svg></button>`:''}</div><div class="prog"><i id="lprog"></i></div></div>
    <div class="sbr"><div class="sbb"><div class="lab" id="lblv">Blindy</div><div class="bl" id="lbl">–</div></div><div class="sbn"><span class="mut">Další</span><b id="lnext">–</b></div></div>
   </div>
   ${S.admin&&!LS.inn.length&&c.gi<gl-1&&t.id!=='_ph'?`<button class="btn" data-l="game:${c.gi+1}">Hra dohraná · Další: ${esc(gname(t.gameIds[c.gi+1]))}</button>`:''}
   <div class="pcs" style="--n:${Math.max(n,4)}">${cards}</div>
   ${liveOf(t).timeout?`<div class="tov" role="alertdialog" aria-label="Time"><div class="tovb">${av(S.players[t.live.timeout.p],120)}<div class="lab" style="color:#E6C27A">Time</div><div style="font-size:clamp(22px,2.4cqw,34px);font-weight:600">${esc(pname(t.live.timeout.p))}</div><div class="tocnt" id="tocnt">30</div><div class="prog" style="width:min(420px,60cqw)"><i id="toprog" style="width:100%"></i></div><p class="mut small" style="margin:0">Hra stojí · ${Math.max(0,2-num(t.live?.times?.[t.live.timeout.p]))}× time zbývá</p>${S.admin?'<button class="btn" data-l="timeend">Rozhodnuto – pokračovat</button>':''}</div></div>`:''}
  </div>
  <aside class="sbs"><div class="lab">Pořadí</div>${e.rows.map(r=>`<div class="sr"><span class="medal ${r.rank<=3?rc[r.rank-1]:''}">${r.rank}</span>${av(S.players[r.p],40)}<span class="nm">${esc(pname(r.p))}</span><b>${r.pts}</b></div>`).join('')}
   <div class="bank" style="margin-top:auto"><div class="row" style="justify-content:space-between"><span class="mut">Jackpot · čistá postupka</span><b style="font-size:20px;color:#F3EBD8">${kc(jackpot().bal)}</b></div></div>
   ${t.buyIn?`<div class="bank" style="margin-top:8px"><div class="row" style="justify-content:space-between"><span class="mut">Bank</span><b class="gold" style="font-size:28px">${kc(num(t.buyIn)*e.n)}</b></div>${PAYL.map((l,i)=>t.payout?.[i]?`<div class="row small" style="justify-content:space-between"><span class="mut">${l}</span><span>${kc(t.payout[i])}</span></div>`:'').join('')}</div>`:''}</aside>
  </div>`;
}
function liveCtrl(t){
  const c=liveCalc(t);
  return `<div class="card" style="margin-top:16px"><h3 style="margin-bottom:20px">Ovládání (admin)</h3><div class="ctrl">
  <button class="btn" data-l="toggle">${c.running?'Pauza':'Spustit čas'}</button>
  <button class="btn ghost" data-l="prev">◀ Level</button><button class="btn ghost" data-l="next">Level ▶</button>
  <button class="btn ghost" data-l="reset">Restart levelu</button>
  <select id="lgsel" aria-label="Aktuální hra" style="width:auto">${(t.gameIds||[]).map((g,i)=>`<option value="${i}" ${i===c.gi?'selected':''}>Hra ${i+1}: ${esc(gname(g))}</option>`).join('')}</select>
  ${t._demo?'':`<a class="btn ghost" href="#turnaj-${esc(t.id)}" style="text-decoration:none">Zapsat body</a>`}</div>
  <p class="small mut" style="margin-bottom:0">Změna hry vrátí blindy na první level. Délka levelu a struktura blindů se nastavuje v detailu turnaje.</p></div>`;
}
function tick(){
  const t=liveT();if(!t||!$('ltimer'))return;
  const c=liveCalc(t);const sec=Math.ceil(c.rem/1000);
  $('ltimer').textContent=`${Math.floor(sec/60)}:${String(sec%60).padStart(2,'0')}`;
  $('ltimer').classList.toggle('warn',c.running&&sec<=60);
  const bf=b=>String(b).split('/').map(x=>esc(x.trim())).join('<span class="sl" aria-label="/"></span>');
  const h1=c.bl[c.lv]?bf(c.bl[c.lv]):'–',h2=c.bl[c.lv+1]?bf(c.bl[c.lv+1]):'poslední level';
  if($('lbl').innerHTML!==h1)$('lbl').innerHTML=h1;$('lblv').textContent=`Blindy · level ${c.lv+1}`;
  if($('lnext').innerHTML!==h2)$('lnext').innerHTML=h2;
  $('lprog').style.width=Math.min(100,Math.max(0,100*(1-c.rem/c.dur)))+'%';
  const to=t.live?.timeout;if(to&&$('tocnt')){const r=Math.max(0,num(to.until)-wplay.now());$('tocnt').textContent=Math.ceil(r/1000);$('tocnt').classList.toggle('warn',r<=10000);$('toprog').style.width=(r/300)+'%';
    if(r<=0){route.keep=null;rerender()}}  // expired: liveOf() hides the overlay and the clock runs again
}
setInterval(tick,250);
async function liveAct(a){
  const t=liveT();if(!t)return;
  if(!t._demo){await cmd('LiveTableAction',{tournamentId:t.id,action:a});return}  // the server's LiveClock owns the real table
  // Náhled (demo) only: the same rules as LiveClock, computed locally and never saved.
  const c=liveCalc(t);let L={...liveOf(t)};if(L.timeout&&['toggle','next','prev','reset'].includes(a))return;
  if(a==='toggle')L=c.running?{...L,running:false,level:c.lv,remaining:c.rem}:{...L,running:true,level:c.lv,startedAt:wplay.now()-(c.dur-c.rem)};
  if(a==='next'||a==='prev'){const lv=Math.max(0,Math.min(c.bl.length-1,c.lv+(a==='next'?1:-1)));L={...L,level:lv,remaining:c.dur,startedAt:wplay.now()}}
  if(a==='reset')L={...L,level:c.lv,remaining:c.dur,startedAt:wplay.now()};
  if(a.startsWith('game:'))L={gameIndex:+a.slice(5),level:0,remaining:c.dur,running:false,times:{},timeout:null};
  if(a.startsWith('time:')){const p=a.slice(5);if(L.timeout||num(L.times?.[p])>=2)return;L={...L,running:false,level:c.lv,remaining:c.rem,times:{...(L.times||{}),[p]:num(L.times?.[p])+1},timeout:{p,until:wplay.now()+30000,resume:c.running}}}
  if(a==='timeend'){const to=L.timeout;if(!to)return;L={...L,timeout:null};if(to.resume){L.running=true;L.startedAt=wplay.now()-(c.dur-num(L.remaining,c.dur))}}
  t.live=L;route.keep=null;rerender();
}
function liveState(t){const c=liveCalc(t);const g=t.gameIds?.[c.gi];const ps=(t.playerIds||[]).filter(p=>S.players[p]);const out=ps.filter(p=>{const v=t.scores?.[p]?.[g];return v!==null&&v!==undefined&&v!==''});return{c,g,ps,out,inn:ps.filter(p=>!out.includes(p))}}
async function setRes(t,p,g,pts,bon){if(t._demo){t.scores={...t.scores,[p]:{...(t.scores?.[p]||{}),[g]:pts}};t.bonus={...t.bonus,[p]:{...(t.bonus?.[p]||{}),[g]:bon}};route.keep=null;rerender();return}
  await cmd('RecordGameResult',{tournamentId:t.id,playerId:p,gameId:g,points:pts,bonus:bon})}
function elimPopup(p){const t=liveT();if(!t)return;const L=liveState(t);const n=L.ps.length;const winner=L.inn.length===1&&L.inn[0]===p;const pts=winner?n-1:L.out.length;const bl=S.games[L.g]?.bonus||'Bonus';const cur=num(t.bonus?.[p]?.[L.g]);
  openModal(winner?'Vítěz hry':'Vyřadit ze hry',`<form class="form" id="ef"><div class="row" style="gap:16px">${av(S.players[p],64)}<div><div style="font-size:20px;font-weight:600">${esc(pname(p))}</div><div class="small mut">${esc(gname(L.g))} · hra ${L.c.gi+1} z ${t.gameIds.length}</div></div></div>
  <input type="hidden" name="pts" value="${pts}"><div class="ptsbox"><div><div class="lab">Body za umístění</div><div class="small mut" style="margin-top:4px">${winner?'Poslední ve hře = vítěz':`Vypadává jako ${n-L.out.length}. z ${n}`}</div></div><div class="row" style="gap:14px;flex-wrap:nowrap"><b id="ptsv">${pts} b.</b><div class="stepc"><button type="button" class="stp" data-st="1" aria-label="Přidat bod">+</button><button type="button" class="stp" data-st="-1" aria-label="Ubrat bod">−</button></div></div></div>
  <fieldset class="rad"><legend>Bonus? <span class="mut" style="font-weight:400">(${esc(bl)})</span></legend><label><input type="radio" name="hb" value="0" ${cur?'':'checked'}> Ne</label><label><input type="radio" name="hb" value="1" ${cur?'checked':''}> Ano</label></fieldset>
  <label id="bcnt" ${cur?'':'hidden'}>Počet bonusů<input name="bon" type="number" min="1" value="${Math.max(1,cur)}" inputmode="numeric"></label>
  <div class="row"><button class="btn">${winner?'Potvrdit vítěze':'Vyřadit'}</button><button type="button" class="btn ghost" id="efx">Zrušit</button></div></form>`);
  const f=$('ef');f.querySelectorAll('.stp').forEach(b=>b.onclick=()=>{const v=Math.max(0,Math.min(n-1,num(f.elements.pts.value)+ +b.dataset.st));f.elements.pts.value=v;$('ptsv').textContent=v+' b.'});f.querySelectorAll('[name=hb]').forEach(r=>r.onchange=()=>{const on=f.elements.hb.value==='1';$('bcnt').hidden=!on;if(on)f.elements.bon.focus()});$('efx').onclick=closeModal;
  f.onsubmit=async ev=>{ev.preventDefault();const P=Math.max(0,Math.min(n-1,Math.round(num(f.elements.pts.value))));const B=f.elements.hb.value==='1'?Math.max(1,Math.round(num(f.elements.bon.value,1))):0;closeModal();await setRes(t,p,L.g,P,B);
    const t2=liveT();const L2=liveState(t2);if(!winner&&L2.inn.length===1)setTimeout(()=>elimPopup(L2.inn[0]),200);else if(winner)setTimeout(()=>nextGamePopup(t2,p,L.g),200);else toast(`${pname(p)} vyřazen – ${P} b.`)}}
function nextGamePopup(t,p,g){if(!t)return;const gi=liveCalc(t).gi;const gl=(t.gameIds||[]).length;const last=gi>=gl-1;const ng=last?'':gname(t.gameIds[gi+1]);
  openModal(last?'Turnaj dohrán':'Hra dohraná',`<div class="row" style="gap:16px;margin-bottom:18px">${av(S.players[p],64)}<div><div class="small mut">${esc(gname(g))} · hra ${gi+1} z ${gl}</div><div style="font-size:20px;font-weight:600">Vyhrál ${esc(pname(p))}</div></div></div><p style="margin-top:0">${last?'Byla to poslední hra večera. Ukončit turnaj a započítat ho do statistik?':`Zahájit další hru turnaje: <b class="gold">${esc(ng)}</b> (hra ${gi+2} z ${gl})?`}</p><div class="row"><button class="btn" id="ngy">${last?'Ukončit turnaj':'Zahájit další hru'}</button><button class="btn ghost" id="ngn">Později</button></div>`);
  $('ngn').onclick=closeModal;$('ngy').onclick=async()=>{closeModal();if(last){if(t._demo){toast('Náhled – turnaj se neukončuje');return}await cmd('FinishTournament',{tournamentId:t.id});toast('Turnaj ukončen a započten do statistik');location.hash='turnaj-'+t.id}else liveAct('game:'+(gi+1))}}
function undoPopup(p){const t=liveT();const L=liveState(t);openModal('Vrátit do hry',`<div class="row" style="gap:16px;margin-bottom:18px">${av(S.players[p],64)}<div><div style="font-size:20px;font-weight:600">${esc(pname(p))}</div><div class="small mut">${esc(gname(L.g))} · má zapsáno ${t.scores[p][L.g]} b.</div></div></div><p>Vrátit hráče do hry? Body a bonus za tuto hru se smažou.</p><div class="row"><button class="btn" id="uy">Vrátit do hry</button><button class="btn ghost" id="un">Zrušit</button></div>`);$('un').onclick=closeModal;$('uy').onclick=async()=>{closeModal();await setRes(t,p,L.g,null,0)}}

/* ---------- turnaje ---------- */
function vTours(){
  const T=tourList().filter(inYear).reverse();
  let h=`<div class="row" style="justify-content:space-between"><h1>Turnaje</h1><div class="row">${yearBar()}${S.admin?'<button class="btn" id="newT">+ Nový turnaj</button>':''}</div></div>`;
  if(!T.length)return h+'<div class="empty">Zatím žádné turnaje.</div>';
  return h+`<div class="scroll"><table class="tlist"><thead><tr><th>Turnaj</th><th>Datum</th><th class="n">Hráčů</th><th>Vítěz</th>${S.admin?'<th></th>':''}</tr></thead><tbody>${T.map(t=>{const e=evalT(t);const w=t.status==='done'?e.rows.filter(r=>r.rank===1).map(r=>pa(r.p,24)).join(' '):'–';const op=S.openT.has(t.id);return `<tr class="xr${op?' open':''}" data-x="${esc(t.id)}"><td><div class="tl1"><span class="tln"><button type="button" class="xt" aria-expanded="${op}" aria-controls="xr-${esc(t.id)}"><svg class="xch" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>${esc(t.name)}</button>${t.league===false?' <span class="small mut">mimo ligu</span>':''}${t.status==='live'?' <b class="small" style="color:var(--red)">● živě</b>':''} <span class="pbad inl" style="vertical-align:middle">${flushIcon(t)}</span></span><span class="mmeta">${t.date?esc(fdate(t.date).replace(/\s/g,'').replace(/\.(\d{2})(\d{2})$/,'.$2')):''} (${e.n})</span></div><div class="mwin">${w}</div></td><td>${esc(fdate(t.date))}</td><td class="n">${e.n}</td><td>${w}</td>${S.admin?`<td class="n" style="width:56px"><div class="kmenu"><button type="button" class="kbtn" aria-label="Akce – ${esc(t.name)}" aria-haspopup="menu" aria-expanded="false"><svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></button><div class="kpop" role="menu" hidden>${t.status==='live'?'<a role="menuitem" href="#zive">Živý stůl</a>':t.status!=='done'?`<button role="menuitem" data-golive="${esc(t.id)}">Zahájit živě</button>`:''}<button role="menuitem" data-tedit="${esc(t.id)}">Nastavení</button><button role="menuitem" data-tres="${esc(t.id)}">Upravit výsledky</button><button role="menuitem" class="danger" data-tdel="${esc(t.id)}">Smazat</button></div></div></td>`:''}</tr>${op?`<tr class="xrow" id="xr-${esc(t.id)}"><td colspan="${S.admin?5:4}"><div class="xbox">${tourPeek(t,e)}</div></td></tr>`:''}`}).join('')}</tbody></table></div>`;
}
function tourPeek(t,e){return `${scoreTable(t,false)}<div class="xfoot">${t.buyIn?payBox(t,e):''}<a class="pl" href="#turnaj-${esc(t.id)}" style="align-self:flex-end">Otevřít detail turnaje →</a></div>`}
function newTourForm(){
  const games=Object.values(allGames()).filter(gameOk).sort((a,b)=>num(a.order)-num(b.order));const last=tourList().slice(-1)[0];
  const defG=last?.gameIds?.length===5?last.gameIds:games.slice(0,5).map(g=>g.id);
  return `<form class="form" id="tf">
  <div class="grid"><label>Název<input name="name" required placeholder="Hrozen"></label><label>Datum<input name="date" type="date" value="${new Date().toISOString().slice(0,10)}"></label></div>
  <div><b>Hry večera</b> <span class="small mut" id="gcount"></span><div class="chips" id="gpick" style="margin-top:10px" data-order="${esc(defG.filter(x=>allGames()[x]&&gameOk(allGames()[x])).join(','))}">${games.map(g=>`<button type="button" class="chip gch" data-g="${esc(g.id)}"><span class="gn"></span>${esc(g.name)}</button>`).join('')}</div></div>
  <div><b>Kdo je přítomen</b><div class="chips" style="margin-top:8px">${Object.values(S.players).filter(p=>!p.hidden).sort((a,b)=>a.nick.localeCompare(b.nick,'cs')).map(p=>`<button type="button" class="chip" data-p="${esc(p.id)}" aria-pressed="false">${av(p,30)}${esc(p.nick)}</button>`).join('')||'<span class="mut">Nejdřív zaregistruj hráče.</span>'}</div></div>
  <div class="grid"><label>Délka levelu (min)<input name="levelMin" type="number" min="1" value="15"></label><label style="grid-column:span 2">Blindy (oddělené čárkou)<input name="blinds" value="${esc(last?.blinds||DEF_BLINDS)}"></label></div>
  <div><b>Vklad</b><div class="row" style="justify-content:space-between;gap:10px;margin-top:8px"><div class="chips">${[1000,500].map((v,i)=>`<label class="chip rch" style="flex-direction:row;padding:6px 16px"><input type="radio" name="buyIn" value="${v}" ${i===0?'checked':''} style="width:18px;min-height:18px;accent-color:#D9B46A"> ${kc(v)}</label>`).join('')}</div><div class="seg" role="radiogroup" aria-label="Rozdělení banku"><label><input type="radio" name="paymode" value="auto" checked><span>Automaticky</span></label><label><input type="radio" name="paymode" value="custom"><span>Vlastní</span></label></div></div></div>
  <div><div><b>Výplatní listina</b> <span class="small mut" id="potinfo"></span></div><div class="grid paygrid" style="margin-top:8px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">${PAYL.map((l,i)=>`<div class="paycol"><span class="pl2">${l}</span><div class="payrow"><label class="pct"><input name="pc${i}" type="number" min="0" max="100" step="0.1" inputmode="numeric" value="${AUTO_SPLIT[i]}" aria-label="${l} – procenta" readonly><span>%</span></label><input name="pay${i}" type="number" min="0" step="10" inputmode="numeric" aria-label="${l} – částka"></div></div>`).join('')}</div><p class="small mut" id="payhint" style="margin:8px 0 0"></p></div>
  <label style="flex-direction:row;align-items:center"><input type="checkbox" name="league" checked style="width:22px;min-height:22px"> Počítat do ligy</label>
  <div class="row"><button class="btn">Založit turnaj</button><button type="button" class="btn ghost" id="tfx">Zrušit</button></div></form>`;
}
function scoreTable(t,ed){const e=evalT(t);
  const opts=(v,n)=>`<option value="">–</option>`+Array.from({length:n},(_,i)=>n-1-i).map(x=>`<option value="${x}" ${v===x?'selected':''}>${x}</option>`).join('');
  const dup=t.gameIds.map(g=>{const vs=e.rows.map(r=>t.scores?.[r.p]?.[g]).filter(v=>v!==null&&v!==undefined&&v!=='');return vs.length!==new Set(vs).size});
  let h='';
  if(ed)h+=`<p class="note small" style="margin:0">V každé buňce vyber body za umístění ve hře (vítěz ${e.n-1}, poslední 0) a tlačítkem + přidej bonus (${t.gameIds.map(g=>esc(S.games[g]?.bonus||'bonus')).join(', ')}). Ukládá se hned.</p>`;
  h+=`<div class="scroll ${ed?'':'stabw'}"><table class="stab"><thead><tr><th>Hráč</th>${t.gameIds.map((g,i)=>`<th class="c">${esc(gname(g))}</th>`).join('')}<th class="n">Body</th><th class="c">Pořadí</th></tr></thead><tbody>
  ${e.rows.map(r=>`<tr><td>${plink(r.p)}</td>${r.cells.map((c,i)=>{
    if(ed)return `<td class="c"><div class="cellin"><select class="${dup[i]?'dup':''}" data-s="${esc(r.p)}|${esc(c.g)}" aria-label="${esc(pname(r.p))} – ${esc(gname(c.g))}">${opts(c.v,e.n)}</select><span class="bon"><button type="button" data-b="${esc(r.p)}|${esc(c.g)}|-1" aria-label="Ubrat bonus">−</button><b>${c.b||''}</b><button type="button" data-b="${esc(r.p)}|${esc(c.g)}|1" aria-label="Přidat bonus">+</button></span></div></td>`;
    return `<td class="c ${c.v===e.n-1?'win':c.v===0?'zero':''}">${c.v===null?'–':c.v}${c.b?`<span class="bonc" title="Bonus +${c.b}" aria-label="bonus ${c.b}">${c.b}</span>`:''}</td>`}).join('')}
  <td class="n"><b>${r.pts}</b></td><td class="c"><span class="medal ${r.rank<=3?'m'+r.rank:''}">${r.rank}</span></td></tr>`).join('')}</tbody></table></div>`;
  if(!ed){const ab=g=>{const n=gname(g);return n.length<=4?n:n.slice(0,2)};h+=`<div class="smob">${e.rows.map(r=>`<div class="smr"><div class="smh">${plink(r.p)}<span class="smp"><b>${r.pts}</b><span class="small mut">b.</span><span class="medal ${r.rank<=3?'m'+r.rank:''}">${r.rank}</span></span></div><div class="smg" style="grid-template-columns:repeat(${r.cells.length},1fr)">${r.cells.map(c=>`<div class="smc ${c.v===e.n-1?'win':c.v===0?'zero':''}"><span class="sml" title="${esc(gname(c.g))}">${esc(ab(c.g))}</span><b>${c.v===null?'–':c.v}${c.b?`<span class="bonc" aria-label="bonus ${c.b}">${c.b}</span>`:''}</b></div>`).join('')}</div></div>`).join('')}</div>`}
  if(dup.some(Boolean))h+=`<p class="small" style="color:var(--red)">Pozor: v označené hře mají dva hráči stejný počet bodů.</p>`;
  return h}
function editTour(id){const t=S.tours[id];if(!t)return;openModal('Nastavení turnaje',tourSettingsForm(S.tours[id]));const f=$('ts');f.onsubmit=async ev=>{ev.preventDefault();const d=new FormData(f);await cmd('UpdateTournamentSettings',{tournamentId:id,name:d.get('name'),date:d.get('date')||'',levelMin:num(d.get('levelMin'),15),blinds:d.get('blinds'),league:!!d.get('league'),tiebreakBonus:!!d.get('tiebreakBonus'),buyIn:d.get('buyIn')?num(d.get('buyIn')):null,payout:PAYL.map((_,i)=>d.get('pay'+i)===''?null:Math.round(num(d.get('pay'+i))))});closeModal();toast('Uloženo')};
    $('delT')&&($('delT').onclick=()=>delTour(id))}
function delTour(id){const t=S.tours[id];if(!t)return;ask('Opravdu smazat turnaj „'+t.name+'“? Nejde to vrátit.',async()=>{closeModal();await cmd('DeleteTournament',{tournamentId:id});location.hash='turnaje'})}
async function startLive(id){if(!S.tours[id])return;await cmd('StartLiveTable',{tournamentId:id});location.hash='zive'}
function vTour(id){
  const t=S.tours[id];if(!t)return '<div class="empty">Turnaj nenalezen.</div>';
  const e=evalT(t);const adm=S.admin;const ed=false;
  let h=`<a class="back" href="#turnaje">← Zpět na turnaje</a><div class="row" style="justify-content:space-between;margin-top:-24px"><div><h1>${esc(t.name)}</h1><p class="mut" style="margin:0">${[t.place,t.date&&fdate(t.date),e.n+' hráčů',t.league===false&&'mimo ligu'].filter(Boolean).map(esc).join(' · ')}</p></div>
  ${adm?`<div class="ctrl">${t.status==='done'?'<button class="btn ghost" id="reopen">Upravit výsledky</button><button class="btn ghost" id="setT">Nastavení</button>':`${t.status!=='live'?'<button class="btn" id="goLive">Zahájit živě</button>':'<a class="btn" href="#zive" style="text-decoration:none">Živý stůl</a>'}<button class="btn ghost" id="editSc">Upravit výsledky</button><button class="btn ghost" id="finish">Ukončit turnaj</button><button class="btn ghost" id="setT">Nastavení</button>`}</div>`:''}</div>`;
  tFlush(t).forEach(w=>{h+=`<div class="note row" style="gap:12px;border-color:rgba(217,180,106,.45);background:rgba(217,180,106,.08)"><span class="bi">${icon('cards',16)}</span><b>Čistá postupka!</b>${pa(w.pid,28)}<span class="mut">vybral jackpot ${kc(w.amount)}</span></div>`});
  h+=scoreTable(t,ed);
  h+=payBox(t,e);
  return h;
}

function tourSettingsForm(t){return `<form class="form" id="ts"><div class="grid"><label>Název<input name="name" value="${esc(t.name)}"></label><label>Datum<input name="date" type="date" value="${esc(t.date||'')}"></label><label>Délka levelu (min)<input name="levelMin" type="number" min="1" value="${num(t.levelMin,15)}"></label></div><label>Blindy<input name="blinds" value="${esc(t.blinds||DEF_BLINDS)}"></label><div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr))"><label>Vklad<select name="buyIn"><option value="">bez vkladu</option>${[1000,500].map(v=>`<option value="${v}" ${num(t.buyIn)===v?'selected':''}>${kc(v)}</option>`).join('')}</select></label>${PAYL.map((l,i)=>`<label>${l}<input name="pay${i}" type="number" min="0" step="10" value="${t.payout?.[i]??''}"></label>`).join('')}</div><label style="flex-direction:row;align-items:center"><input type="checkbox" name="league" ${t.league!==false?'checked':''} style="width:22px;min-height:22px"> Počítat do ligy</label><label style="flex-direction:row;align-items:center"><input type="checkbox" name="tiebreakBonus" ${t.tiebreakBonus?'checked':''} style="width:22px;min-height:22px"> Při rovnosti bodů rozhodují bonusy</label><div class="row"><button class="btn">Uložit</button><button type="button" class="btn red" id="delT">Smazat turnaj</button></div></form>`}

/* ---------- hráči ---------- */
function pCard(st,p){const s=st.P[p.id];const r=st.order.findIndex(x=>x.p===p.id)+1;return `<a class="card pcard" href="#hrac-${esc(p.id)}">${r?`<span class="prank">${r}.</span>`:''}<span class="pbad">${badges(st,p.id)}</span>${av(p,112)}<div class="pname">${esc(p.nick)}</div>${s?`<div class="ppct">${fmt(s.eff)} %</div><div class="small mut">úspěšnost</div><div class="pstats"><div><b>${s.events}</b><span>turnajů</span></div><div><b>${s.wins}</b><span>výher</span></div><div><b>${s.pod}</b><span>na bedně</span></div></div>`:'<div class="small mut" style="margin-top:8px">Zatím bez ligového turnaje</div>'}</a>`}
function vPlayers(){
  const st=stats();const ps=Object.values(S.players).filter(p=>!p.hidden).sort((a,b)=>(st.P[b.id]?.eff||0)-(st.P[a.id]?.eff||0)||a.nick.localeCompare(b.nick,'cs'));
  if(!ps.length)return `<div class="row" style="justify-content:space-between"><h1>Hráči</h1>${S.admin?'<button class="btn" id="newP">+ Nový hráč</button>':''}</div>${pendingBox()}<div class="empty">Zatím nikdo. ${S.admin?'Přidej prvního hráče.':'<a href="#registrace">Zaregistruj se jako první hráč.</a>'}</div>`;
  return `<div class="row" style="justify-content:space-between"><h1>Hráči</h1><div class="row">${yearBar()}${S.admin?'<button class="btn" id="newP">+ Nový hráč</button>':''}</div></div>${pendingBox()}<div class="grid pgrid" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr))">${ps.map(p=>pCard(st,p)).join('')}</div>`;
}
function pendingBox(){if(!S.admin)return '';const pp=Object.values(S.players).filter(p=>p.pending);if(!pp.length)return '';
  return `<div class="card" style="display:flex;flex-direction:column;gap:12px;border-color:rgba(217,180,106,.45)"><h3 style="margin:0">Čekají na schválení</h3>${pp.map(p=>`<div class="row" style="justify-content:space-between"><a class="pl" href="#hrac-${esc(p.id)}">${av(p,30)}<span>${esc(p.nick)}</span></a><span class="row" style="gap:8px">${S.emails[p.id]?`<span class="small mut">${esc(S.emails[p.id])}</span>`:''}<button class="btn sm" data-approve="${esc(p.id)}">Schválit</button><button class="btn ghost sm" data-reject="${esc(p.id)}">Zamítnout</button></span></div>`).join('')}</div>`}
function vPlayer(id){
  const p=S.players[id];if(!p)return '<div class="empty">Hráč nenalezen.</div>';
  const st=stats();const s=st.P[id];const rank=st.order.findIndex(x=>x.p===id)+1;
  let h=`<a class="back" href="#hraci">← Zpět na hráče</a><div class="row" style="margin-top:-24px">${av(p,84)}<div style="flex:1"><h1>${esc(p.nick)}</h1><p class="mut" style="margin:0">${rank?`${rank}. místo · sezóna ${esc(yLabel())}`:'V této sezóně bez ligového turnaje'}${S.admin&&S.emails[id]?' · '+esc(S.emails[id]):''}</p></div><div class="row">${yearBar()}${S.admin||(S.uid&&p.uid===S.uid)?'<button class="btn ghost" id="editP">Upravit profil</button>':''}${S.admin?'<button class="btn ghost" id="claimP">Odkaz pro přihlášení</button>':''}${S.admin&&p.pending?'<button class="btn" id="approveP">Schválit hráče</button>':''}</div></div>`;
  const all=stats(false).P[id];
  if(!s&&!all)return h+'<div class="empty">Statistiky se objeví po prvním odehraném turnaji.</div>';
  if(st.B?.[id]?.length)h+=`<section><h2 style="margin-bottom:20px">Odznaky</h2><div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr))">${badges(st,id,true)}</div></section>`;
  if(s){h+=`<div class="kpis">${[['Úspěšnost',fmt(s.eff)+' %'],[pl(s.events,'turnaj','turnaje','turnajů'),s.events],[pl(s.wins,'výhra','výhry','výher'),s.wins],['Na bedně',s.pod+'×'],[pl(s.gw,'vyhraná hra','vyhrané hry','vyhraných her'),s.gw],['Ø bodů',fmt(s.avg)],[pl(s.bon,'bonus','bonusy','bonusů'),s.bon]].map(([k,v])=>`<div class="kpi"><b>${v}</b><span>${k}</span></div>`).join('')}</div>`;
  const best=Object.entries(s.pg).sort((a,b)=>b[1].pts/b[1].mx-a[1].pts/a[1].mx);
  h+=`<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))"><div class="card"><h3 style="margin-bottom:18px">Úspěšnost podle her</h3>${best.map(([g,q],i)=>`<div class="row" style="flex-wrap:nowrap;margin-bottom:8px"><span style="width:96px">${esc(gname(g))}</span><div class="bar"><i style="width:${100*q.pts/q.mx}%;${i?'background:#5E8C78':''}"></i></div><b style="width:48px;text-align:right">${Math.round(100*q.pts/q.mx)} %</b><span class="small mut" style="width:64px;text-align:right">${q.w}× výhra</span></div>`).join('')}</div>
  <div class="card"><h3 style="margin-bottom:18px">Vzájemné souboje</h3>${Object.entries(st.H).filter(([k])=>k.startsWith(id+'|')&&!S.players[k.split('|')[1]]?.hidden).map(([k,v])=>[k.split('|')[1],v]).sort((a,b)=>(b[1][0]-b[1][1])-(a[1][0]-a[1][1])).map(([o,v])=>`<div class="row" style="flex-wrap:nowrap;margin-bottom:6px"><span style="width:130px">${pa(o,24)}</span><div class="bar" style="display:flex"><i style="width:${100*v[0]/(v[0]+v[1]+v[2])}%"></i></div><b style="width:64px;text-align:right" class="${v[0]>v[1]?'gold':''}">${v[0]} : ${v[1]}</b></div>`).join('')}<p class="small mut" style="margin-bottom:0">Kdo skončil v turnaji výš, když hráli oba.</p></div>
  <div class="card"><h3 style="margin-bottom:18px">Bonusy</h3>${Object.entries(s.bt).sort((a,b)=>b[1]-a[1]).map(([k,v])=>`<div class="row" style="justify-content:space-between;border-bottom:1px solid var(--line);padding:6px 0"><span>${esc(k)}</span><b class="gold">${v}</b></div>`).join('')||'<p class="mut">Zatím žádné.</p>'}</div></div>`}
  h+=`<section><h2>Turnaj po turnaji</h2><div class="scroll"><table class="htab"><thead><tr><th>Turnaj</th><th class="n">Hráčů</th><th>Hry</th><th class="n">Body</th><th class="n">%</th><th class="c">Pořadí</th></tr></thead><tbody>${(all?.hist||[]).map(x=>`<tr><td><a class="pl" href="#turnaj-${esc(x.t.id)}">${esc(x.t.name)}</a>${x.t.league===false?' <span class="small mut">mimo ligu</span>':''}</td><td class="n">${x.n}</td><td>${x.cells.map(c=>`<span class="medal ${c.v===x.n-1?'m1':''}" title="${esc(gname(c.g))}" style="${c.v===null?'opacity:.4':''}">${c.v===null?'–':c.v}</span>`).join(' ')}</td><td class="n"><b>${x.pts}</b> / ${x.mx}</td><td class="n">${x.mx?Math.round(100*x.pts/x.mx):0} %</td><td class="c"><span class="medal ${x.rank<=3?'m'+x.rank:''}">${x.rank}</span></td></tr>`).join('')}</tbody></table></div></section>`;

  return h;
}

/* ---------- statistiky ---------- */
function vStats(){
  const st=stats();if(!st.order.length)return `<div class="row" style="justify-content:space-between"><h1>Statistiky</h1>${yearBar()}</div><div class="empty">V této sezóně zatím žádné odehrané ligové turnaje.</div>`;
  const O=st.order;const by=(f)=>[...O].sort((a,b)=>f(b)-f(a))[0];
  const bestN=O.map(s=>s.best&&{s,b:s.best}).filter(Boolean).sort((a,b)=>b.b.pts/b.b.mx-a.b.pts/a.b.mx)[0];
  const rec=[['Nejlepší večer',bestN?`${Math.round(100*bestN.b.pts/bestN.b.mx)} %`:'–',bestN?`${bestN.b.t.name} (${bestN.b.pts}/${bestN.b.mx})`:'',bestN?.s.p],
   ['Nejvíc výher',by(s=>s.wins).wins+'×','',by(s=>s.wins).p],['Železný muž',by(s=>s.events).events+' turnajů','',by(s=>s.events).p],
   ['Nejvíc vyhraných her',by(s=>s.gw).gw,'',by(s=>s.gw).p],['Bonusový král',by(s=>s.bon).bon+' bonusů','',by(s=>s.bon).p],['Nejvíc druhých míst',by(s=>s.second).second+'×','',by(s=>s.second).p]];
  const games=Object.values(S.games).sort((a,b)=>num(a.order)-num(b.order));
  const spec=games.map(g=>{const c=O.filter(s=>s.pg[g.id]&&s.pg[g.id].n>=3).sort((a,b)=>b.pg[g.id].pts/b.pg[g.id].mx-a.pg[g.id].pts/a.pg[g.id].mx);return c[0]?{g,s:c[0],e:100*c[0].pg[g.id].pts/c[0].pg[g.id].mx}:null}).filter(Boolean);
  const bl=[...new Set(games.map(g=>g.bonus).filter(Boolean))];
  const winners=st.T.map(t=>({t,w:evalT(t).rows.filter(r=>r.rank<=3)}));
  return `<div class="row" style="justify-content:space-between"><h1>Statistiky ${esc(curYear()==='all'?'– celkem':curYear())}</h1>${yearBar()}</div><section><h2 style="margin-bottom:20px">Celkové pořadí</h2>${leaderTable(st)}</section>
  <section><h2 style="margin-bottom:20px">Rekordy</h2><div class="grid">${rec.map(([a,b,c,p])=>`<div class="card"><div class="small gold" style="font-weight:700">${a}</div><div class="recrow"><div class="big recn" style="font-size:32px;margin:4px 0 8px">${esc(b)}</div>${p?`<span class="recp">${pa(p,32)}</span>`:''}</div>${c?`<div class="mut small" style="margin-top:4px">${esc(c)}</div>`:''}</div>`).join('')}</div></section>
  <section><h2 style="margin-bottom:20px">Specialisté na hry</h2><div class="grid specg">${spec.map(x=>`<div class="card"><div class="small gold" style="font-weight:700">${esc(x.g.name)}</div><div class="recrow"><div class="big recn" style="font-size:32px;margin:4px 0 8px">${Math.round(x.e)} %</div><span class="recp">${pa(x.s.p,32)}</span></div><div class="mut small" style="margin-top:4px">${x.s.pg[x.g.id].w}× výhra</div></div>`).join('')}</div><p class="small mut">Hráči s alespoň 3 odehranými koly dané hry.</p></section>
  <section><h2 style="margin-bottom:20px">Bonusy</h2><div class="scroll btabw"><table><thead><tr><th>Hráč</th><th class="n">Celkem</th>${bl.map(b=>{const g=Object.values(S.games).find(x=>x.bonus===b);const n=g?g.name:b;const ab=n.length<=4?n:n.slice(0,2);return `<th class="n" style="text-transform:uppercase;cursor:help" data-tip="${esc(n)} – bonus „${esc(b)}“">${esc(ab)}</th>`}).join('')}<th class="n">Na turnaj</th></tr></thead><tbody>${[...O].sort((a,b)=>b.bon-a.bon).map(s=>`<tr><td>${plink(s.p)}</td><td class="n"><b class="gold">${s.bon}</b></td>${bl.map(b=>`<td class="n">${s.bt[b]||0}</td>`).join('')}<td class="n">${fmt(s.bon/s.events)}</td></tr>`).join('')}</tbody></table></div><div class="bmob">${[...O].sort((a,b)=>b.bon-a.bon).map(s=>`<div class="smr"><div class="smh">${plink(s.p)}<span class="smp"><b>${s.bon}</b><span class="small mut">bonusů · ${fmt(s.bon/s.events)}/turnaj</span></span></div><div class="smg" style="grid-template-columns:repeat(${bl.length},1fr)">${bl.map(b=>{const g=Object.values(S.games).find(x=>x.bonus===b);const n=g?g.name:b;const ab=n.length<=4?n:n.slice(0,2);const v=s.bt[b]||0;return `<div class="smc ${v?'':'zero'}" title="${esc(n)} – bonus ${esc(b)}"><span class="sml">${esc(ab)}</span><b>${v}</b></div>`}).join('')}</div></div>`).join('')}</div></section>
  <section><h2 style="margin-bottom:20px">Stupně vítězů</h2><div class="grid">${winners.map(x=>`<a class="card" href="#turnaj-${esc(x.t.id)}" style="text-decoration:none;color:inherit;padding:20px"><div class="row" style="justify-content:space-between;gap:6px"><b style="font-weight:600">${esc(x.t.name)}</b><span class="small mut">${esc(fdate(x.t.date))}</span></div><div style="display:flex;flex-direction:column;gap:10px;margin-top:14px">${x.w.map(r=>`<div class="row" style="gap:10px;flex-wrap:nowrap"><span class="medal m${r.rank}">${r.rank}</span>${pa(r.p,r.rank===1?36:30)}</div>`).join('')}</div></a>`).join('')}</div></section>`;
}


/* ---------- jackpot ---------- */
const tFlush=t=>Object.values(S.jack).filter(w=>w.tid===t.id);
const flushIcon=(t,sz=16)=>tFlush(t).map(w=>`<span class="bi fl" data-tip="${esc('Čistá postupka – '+pname(w.pid)+' vybral '+kc(w.amount))}" role="img" aria-label="${esc('Čistá postupka – '+pname(w.pid))}" tabindex="0">${icon('cards',sz)}</span>`).join('');
const jFee=()=>num(S.settings.jackpotFee,50);
function jackpot(){const ev=[];
  tourList().forEach(t=>{const f=num(t.jackpotFee);if(f>0){const n=(t.playerIds||[]).filter(p=>S.players[p]).length;ev.push({type:'in',t,amt:f*n,n,f,ts:num(t.createdAt)||Date.parse(t.date||'')||0})}});
  Object.values(S.jack).forEach(w=>ev.push({type:'win',w,amt:-num(w.amount),ts:num(w.ts)}));
  ev.sort((a,b)=>a.ts-b.ts);const start=num(S.settings.jackpotStart);let bal=start;ev.forEach(e=>{bal+=e.amt;e.bal=bal});return{bal,ev,start}}
function vJackpot(){
  const J=jackpot();const wins=J.ev.filter(e=>e.type==='win');const lastWin=wins[wins.length-1];
  const hist=[...J.ev].reverse();
  return `<section style="display:flex;flex-direction:column;gap:clamp(28px,4vw,44px)"><div class="row" style="justify-content:space-between"><h2>Bank za čistou postupku</h2>${S.admin?'<div class="row"><button class="btn ghost" id="jSet">Nastavení</button><button class="btn" id="jWin">Padla čistá postupka!</button></div>':''}</div>
  <div class="jhero"><div><div class="lab">Aktuální jackpot</div><div class="jamt">${kc(J.bal)}</div><p class="mut jdesc" style="margin:6px 0 0">Každý hráč přidá s každým novým turnajem ${kc(jFee())}. Bank roste, dokud někomu nepadne čistá postupka – ten si bere celý jackpot.</p></div>
  <div class="jside">${lastWin?`<div class="lab">Naposledy vybral</div><div style="margin:10px 0 4px">${pa(lastWin.w.pid,44)}</div><div class="mut small">${esc(fdate(new Date(lastWin.ts).toISOString().slice(0,10)))} · ${kc(-lastWin.amt)}</div>`:`<div class="lab">Naposledy vybral</div><p class="mut" style="margin:10px 0 0">Zatím nikdo – čistá postupka ještě nepadla.</p>`}</div></div>
  <div><h3 class="hh">Historie banku</h3>${hist.length?`<div class="scroll jtabw"><table><thead><tr><th>Datum</th><th>Událost</th><th class="n">Změna</th><th class="n">Stav banku</th></tr></thead><tbody>${(S.jAll?hist:hist.slice(0,3)).map(e=>e.type==='in'?`<tr><td>${esc(fdate(e.t.date)||'')}</td><td>Turnaj <a class="pl" href="#turnaj-${esc(e.t.id)}">${esc(e.t.name)}</a> <span class="small mut">· ${e.n} × ${kc(e.f)}</span></td><td class="n" style="color:#8FD3B6">+${kc(e.amt)}</td><td class="n">${kc(e.bal)}</td></tr>`:`<tr><td>${esc(fdate(new Date(e.ts).toISOString().slice(0,10)))}</td><td><span class="row" style="gap:10px">Čistá postupka ${pa(e.w.pid,26)}</span></td><td class="n" style="color:var(--red)">−${kc(-e.amt)}</td><td class="n">${kc(e.bal)}</td></tr>`).join('')}${J.start&&(S.jAll||hist.length<3)?`<tr><td></td><td class="mut">Počáteční stav</td><td></td><td class="n">${kc(J.start)}</td></tr>`:''}</tbody></table></div><div class="jmob">${(S.jAll?hist:hist.slice(0,3)).map(e=>{const sd=d=>{const x=new Date(d);return isNaN(x)?'':`${x.getDate()}.${x.getMonth()+1}.${String(x.getFullYear()).slice(2)}`};const inn=e.type==='in';const ds=inn?sd(e.t.date):sd(e.ts);return `<div class="smr"><div class="smh">${inn?`<a class="pl" href="#turnaj-${esc(e.t.id)}" style="font-weight:600">${esc(e.t.name)}</a>`:`<span class="row" style="gap:8px;font-weight:600">Čistá postupka ${pa(e.w.pid,24)}</span>`}<span class="small mut">${esc(ds)}</span></div><div class="smg" style="grid-template-columns:repeat(3,1fr)"><div class="smc"><span class="sml">Vklad</span><b>${inn?`${e.n}× ${kc(e.f).replace(' Kč','')}`:'–'}</b></div><div class="smc"><span class="sml">Změna</span><b style="color:${inn?'#8FD3B6':'var(--red)'}">${inn?'+':'−'}${kc(Math.abs(e.amt))}</b></div><div class="smc"><span class="sml">Stav banku</span><b>${kc(e.bal)}</b></div></div></div>`}).join('')}</div>${hist.length>3?`<button type="button" class="btn ghost sm" id="jAll" style="margin-top:14px">${S.jAll?'Zobrazit méně':`Zobrazit vše (${hist.length})`}</button>`:''}`:'<div class="empty">Jackpot se začne plnit s prvním novým turnajem.</div>'}</div></section>`;
}
function jackWinModal(){const J=jackpot();const ps=Object.values(S.players).filter(p=>!p.hidden).sort((a,b)=>a.nick.localeCompare(b.nick,'cs'));const T=tourList();const cur=S.tours[S.settings.liveId]||T[T.length-1];
  openModal('Padla čistá postupka!',`<form class="form" id="jf"><div class="ptsbox"><div><div class="lab">Výhra</div><div class="small mut" style="margin-top:4px">Celý aktuální jackpot</div></div><b>${kc(J.bal)}</b></div>
  <div><b>Komu padla?</b><div class="chips" style="margin-top:10px">${ps.map(p=>`<label class="chip rch" style="flex-direction:row"><input type="radio" name="pid" value="${esc(p.id)}" style="position:absolute;opacity:0;pointer-events:none">${av(p,30)}${esc(p.nick)}</label>`).join('')}</div></div>
  <label>Turnaj<select name="tid">${[...T].reverse().map(t=>`<option value="${esc(t.id)}" ${t===cur?'selected':''}>${esc(t.name)}${t.date?' · '+esc(fdate(t.date)):''}</option>`).join('')}</select></label>
  <div class="row"><button class="btn">Vyplatit jackpot</button><button type="button" class="btn ghost" id="jfx">Zrušit</button></div></form>`);
  const f=$('jf');$('jfx').onclick=closeModal;
  f.onsubmit=async ev=>{ev.preventDefault();const who=f.elements.pid.value;if(!who){toast('Vyber hráče');return}if(J.bal<=0){toast('Jackpot je prázdný');return}
    const r=await cmd('PayOutJackpot',{playerId:who,tournamentId:f.elements.tid.value});closeModal();toast(`${pname(who)} vyhrává ${kc(r.data.amount)}!`)}}
function jackSetModal(){openModal('Nastavení jackpotu',`<form class="form" id="jsf"><label>Příspěvek na hráče a turnaj (Kč)<input name="fee" type="number" min="0" step="10" value="${jFee()}"></label><label>Počáteční stav banku (Kč)<input name="start" type="number" min="0" step="50" value="${num(S.settings.jackpotStart)}"></label><p class="small mut" style="margin:0">Příspěvek se použije pro nově založené turnaje. Počáteční stav se hodí, pokud už v jackpotu nějaké peníze jsou.</p>
  ${Object.keys(S.jack).length?`<details><summary>Výplaty</summary>${Object.values(S.jack).sort((a,b)=>b.ts-a.ts).map(w=>`<div class="row" style="justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--line)">${pa(w.pid,24)}<span>${kc(w.amount)}</span><button type="button" class="btn ghost sm" data-jdel="${esc(w.id)}">Smazat</button></div>`).join('')}</details>`:''}
  <div class="row"><button class="btn">Uložit</button><button type="button" class="btn ghost" id="jsx">Zrušit</button></div></form>`);
  const f=$('jsf');$('jsx').onclick=closeModal;f.querySelectorAll('[data-jdel]').forEach(b=>b.onclick=()=>{closeModal();ask('Smazat tuto výplatu jackpotu? Peníze se vrátí do banku.',()=>cmd('DeleteJackpotPayout',{payoutId:b.dataset.jdel}).catch(()=>{}))});
  f.onsubmit=async ev=>{ev.preventDefault();await cmd('UpdateJackpotSettings',{fee:Math.max(0,Math.round(num(f.elements.fee.value,50))),start:Math.max(0,Math.round(num(f.elements.start.value)))});closeModal();toast('Uloženo')}}

/* ---------- typy her ---------- */
const allGames=()=>{const o={...S.games};Object.values(S.props).forEach(p=>{if(!o[p.id])o[p.id]={...p,novinka:true,proposal:true,order:1000+num(p.ts)/1e13}});return o};
function promote(){/* approved proposals are promoted by the server */}
function myPlayer(){return Object.values(S.players).find(p=>S.uid&&p.uid===S.uid&&!p.hidden)}
function splitBonus(r){const m=String(r||'').match(/\n*\s*Bonus\s*„[^“]*“\s*:\s*([\s\S]*)$/);return m?{rules:r.slice(0,m.index).trim(),bdesc:m[1].trim()}:{rules:String(r||'').trim(),bdesc:''}}
function edFields(g){const sp=splitBonus(g.rules);return `<label>Název hry<input name="name" required maxlength="40" value="${esc(g.name||'')}"></label>
  <div class="fld"><span class="fl">Pravidla</span><div class="rtool"><button type="button" class="rtb" data-rt="step">${icon('list',15)}Krok</button><button type="button" class="rtb" data-rt="hl"><i style="font-style:italic;font-weight:700;color:#E6C27A">I</i>Zvýraznění</button><span class="small mut">Označ řádky a klikni – kroky dostanou zlatá čísla, zvýraznění žlutou kurzívu s čárkou.</span></div>
  <textarea name="rules" rows="8" placeholder="Jednou větou, o co ve hře jde.&#10;&#10;1. První krok.&#10;2. Druhý krok.">${esc(sp.rules)}</textarea></div>
  <div class="grid" style="grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:14px"><label>Název bonusu<input name="bonus" maxlength="40" placeholder="např. Vyřazení" value="${esc(g.bonus||'')}"></label><label>Za co se bonus dává<input name="bdesc" maxlength="200" placeholder="např. za každého hráče, kterého vyřadíš" value="${esc(sp.bdesc)}"></label></div>
  <div class="fld"><span class="fl">Náhled</span><div class="rules rprev" id="edprev"></div></div>`}
function bindEditor(f){const prev=()=>{const r=propRules(f);$('edprev').innerHTML=r?fmtRules(r):'<span class="mut small">Tady uvidíš, jak budou pravidla vypadat.</span>'};
  ['rules','bonus','bdesc','name'].forEach(n=>f.elements[n].addEventListener('input',prev));prev();f.querySelectorAll('[data-rt]').forEach(b=>b.onclick=()=>rtApply(f.elements.rules,b.dataset.rt))}
function propForm(g){g=g||{};return `<form class="form" id="pf"><input type="hidden" name="id" value="${esc(g.id||'')}"><p class="small mut" style="margin:0">Návrh uvidí všichni v sekci Hry a jackpot. Do turnajů se hra zařadí, až ji většina hráčů odhlasuje.</p>
  ${edFields(g)}
  <div class="row"><button class="btn">${g.id?'Uložit návrh':'Odeslat návrh'}</button>${g.id?'<button type="button" class="btn ghost" id="pfdel">Smazat návrh</button>':''}<button type="button" class="btn ghost" id="pfx">Zrušit</button></div></form>`}
const propRules=f=>{const r=f.elements.rules.value.trim();const b=f.elements.bonus.value.trim(),d=f.elements.bdesc.value.trim();return r+(b||d?`\n\nBonus „${b||'Bonus'}“: ${d}`:'')};
function rtApply(ta,kind){const v=ta.value;let a=ta.selectionStart,b=ta.selectionEnd;a=v.lastIndexOf('\n',a-1)+1;let e=v.indexOf('\n',b);if(e<0)e=v.length;if(b>a&&v[b-1]==='\n')e=b-1;
  const lines=v.slice(a,e).split('\n').map(l=>l.replace(/^(\d+\.\s+|→\s*)/,''));let out;
  if(kind==='step'){const prev=v.slice(0,a).split('\n').reverse();let n=0;for(const l of prev.slice(1)){const m=l.match(/^(\d+)\.\s/);if(m){n=+m[1];break}if(l.trim())break}
    out=lines.map((l,i)=>`${n+i+1}. ${l}`).join('\n');let pre=v.slice(0,a),post=v.slice(e);if(n===0&&pre.trim()&&!/\n\s*\n$/.test(pre))pre=pre.replace(/\n?$/,'\n\n');ta.value=pre+out+post;ta.selectionStart=ta.selectionEnd=pre.length+out.length}
  else{out='→ '+lines.join(' ');let pre=v.slice(0,a),post=v.slice(e);if(pre.trim()&&!/\n\s*\n$/.test(pre))pre=pre.replace(/\n?$/,'\n\n');if(post.trim()&&!/^\n\s*\n/.test(post))post='\n\n'+post.replace(/^\n/,'');ta.value=pre+out+post;ta.selectionStart=ta.selectionEnd=pre.length+out.length}
  ta.focus();ta.dispatchEvent(new Event('input'))}
function openProp(g){if(!myPlayer()&&!S.admin){toast(S.uid?'Návrhy můžou posílat jen schválení hráči':'Nejdřív se přihlas');if(!S.uid)openAuth('log');return}openModal(g?'Upravit návrh':'Navrhnout vlastní hru',propForm(g));const f=$('pf');$('pfx').onclick=closeModal;
  bindEditor(f);
  $('pfdel')&&($('pfdel').onclick=()=>{closeModal();ask('Smazat návrh hry „'+g.name+'“?',()=>cmd('DeleteProposal',{proposalId:g.id}).catch(()=>{}))});
  f.onsubmit=async ev=>{ev.preventDefault();
    await cmd('SaveProposal',{proposalId:f.elements.id.value||null,name:f.elements.name.value.trim(),bonus:f.elements.bonus.value.trim(),rules:propRules(f)});closeModal();toast('Návrh uložen – teď se o něm hlasuje');location.hash='hry'}}

function authArt(){const spade='M0 -22 C-6 -10 -22 -4 -22 8 C-22 18 -12 22 -4 16 C-5 22 -8 27 -12 30 L12 30 C8 27 5 22 4 16 C12 22 22 18 22 8 C22 -4 6 -10 0 -22Z',club='CLUB',heart='M0 18 C-26 0 -20 -20 -8 -20 C-3 -20 0 -15 0 -12 C0 -15 3 -20 8 -20 C20 -20 26 0 0 18Z',diamond='M0 -20 L14 0 L0 20 L-14 0Z';
  const card=(x,y,r,sym,red,cls,sc=1)=>`<g class="af ${cls}" transform="translate(${x} ${y}) rotate(${r}) scale(${sc})"><rect x="-38" y="-52" width="76" height="104" rx="9" fill="url(#acard)" stroke="#E6C27A" stroke-opacity=".5"/>${sym==='CLUB'?`<g fill="#14181C" transform="scale(1.1)"><circle cy="-12" r="9.5"/><circle cx="-11" cy="3" r="9.5"/><circle cx="11" cy="3" r="9.5"/><path d="M-2 0h4l4 22h-12z"/></g>`:`<path d="${sym}" fill="${red?'#B8322A':'#14181C'}" transform="scale(1.15)"/>`}</g>`;
  const chip=(x,y,r,c1,cls)=>`<g class="af ${cls}" transform="translate(${x} ${y})"><circle r="${r}" fill="${c1}" stroke="#E6C27A" stroke-width="2"/><circle r="${r*.78}" fill="none" stroke="#F3DDA2" stroke-width="${r*.22}" stroke-dasharray="${r*.42} ${r*.42}"/><circle r="${r*.5}" fill="${c1}" stroke="#E6C27A" stroke-opacity=".6"/><path d="M0 ${-r*.25} l${r*.22} ${r*.25} -${r*.22} ${r*.25} -${r*.22} -${r*.25}z" fill="#E6C27A"/></g>`;
  const die=(x,y,r,cls)=>`<g class="af ${cls}" transform="translate(${x} ${y}) rotate(${r})"><rect x="-22" y="-22" width="44" height="44" rx="9" fill="url(#agold)"/><g fill="#2B1E0A"><circle cx="-10" cy="-10" r="4"/><circle r="4"/><circle cx="10" cy="10" r="4"/></g></g>`;
  const spark=(x,y,s)=>`<path class="asp" d="M${x} ${y-s}Q${x} ${y} ${x+s} ${y}Q${x} ${y} ${x} ${y+s}Q${x} ${y} ${x-s} ${y}Q${x} ${y} ${x} ${y-s}Z" fill="#FBE7B0"/>`;
  return `<svg class="aart" viewBox="0 0 400 560" role="img" aria-label="Hrozen liga – korunka, karty a žetony"><defs>
  <linearGradient id="agold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFF1C4"/><stop offset=".45" stop-color="#E6C27A"/><stop offset="1" stop-color="#8A6424"/></linearGradient>
  <linearGradient id="acard" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFFDF6"/><stop offset="1" stop-color="#E9E1CF"/></linearGradient>
  <radialGradient id="aglow"><stop offset="0" stop-color="#FFE9A8" stop-opacity=".95"/><stop offset=".25" stop-color="#E6C27A" stop-opacity=".45"/><stop offset="1" stop-color="#E6C27A" stop-opacity="0"/></radialGradient>
  <linearGradient id="arib" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#22343C"/><stop offset="1" stop-color="#0A1418"/></linearGradient></defs>
  <g opacity=".22" stroke="#E6C27A" stroke-width="1.2"><path d="M-40 470 C120 380 260 330 460 300"/><path d="M-40 500 C140 410 280 360 460 340"/><path d="M-40 120 C100 170 260 150 460 70"/></g>
  <circle class="aglow" cx="200" cy="235" r="170" fill="url(#aglow)"/>
  ${card(78,160,-22,diamond,true,'a1',.62)}${chip(330,120,22,'#1B3A44','a2')}${die(306,385,16,'a3')}
  <path d="M58 150 H342 L200 410 Z" fill="none" stroke="url(#agold)" stroke-width="13" stroke-linejoin="round"/><path d="M84 166 H316 L200 378 Z" fill="none" stroke="#E6C27A" stroke-opacity=".45" stroke-width="2" stroke-linejoin="round"/>
  ${card(214,215,14,club,false,'a4',.95)}
  <g transform="translate(200 108)"><path d="M-52 26 L-60 -18 L-28 4 L0 -34 L28 4 L60 -18 L52 26 Z" fill="url(#agold)" stroke="#8A6424" stroke-width="2" stroke-linejoin="round"/><rect x="-54" y="24" width="108" height="14" rx="4" fill="url(#agold)" stroke="#8A6424" stroke-width="2"/><circle cx="-60" cy="-20" r="6" fill="#FFF1C4"/><circle cx="0" cy="-37" r="7" fill="#FFF1C4"/><circle cx="60" cy="-20" r="6" fill="#FFF1C4"/><circle cy="31" r="4" fill="#B8322A"/></g>
  <g transform="translate(200 288)"><path d="M-180 -6 L-150 -22 L-150 20 L-180 8 L-166 1 Z" fill="#0A1418" stroke="#E6C27A" stroke-opacity=".6"/><path d="M180 -6 L150 -22 L150 20 L180 8 L166 1 Z" fill="#0A1418" stroke="#E6C27A" stroke-opacity=".6"/><path d="M-152 -24 Q0 -44 152 -24 L152 18 Q0 -2 -152 18 Z" fill="url(#arib)" stroke="#E6C27A" stroke-width="2"/><text x="0" y="3" text-anchor="middle" font-family="Montserrat,system-ui,sans-serif" font-weight="700" font-size="22" letter-spacing="5" fill="url(#agold)">HROZEN LIGA</text></g>
  ${card(150,440,-14,spade,false,'a5',1.05)}${chip(98,515,20,'#B8322A','a6')}${chip(318,486,15,'#1B3A44','a7')}
  ${spark(126,96,9)}${spark(300,250,7)}${spark(250,62,6)}${spark(70,330,6)}${spark(342,430,8)}</svg>`}
const authDone=msg=>{try{sessionStorage.setItem('hl-flash',msg)}catch(e){}location.hash='profil';location.reload()};
function openAuth(mode){const reg=mode==='reg';
  const regHtml=`<form class="form" id="af"><div class="astep s1"><label>Přezdívka<input name="nick" maxlength="20" autocomplete="nickname"></label>
    <div><b>Avatar</b><div class="pick" id="apick" style="margin-top:8px">${Array.from({length:AVN},(_,i)=>`<button type="button" data-a="${i}" aria-label="Avatar ${i+1}" aria-pressed="false">${av({avatar:i},64)}</button>`).join('')}</div><input type="hidden" name="avatar" value=""></div>
    <button type="button" class="btn ablock" id="aNext">Pokračovat</button></div>
    <div class="astep s2" hidden><label>E-mail<input name="email" type="email" autocomplete="email"></label><label>Heslo<input name="pw" type="password" minlength="8" autocomplete="new-password"></label><label>Heslo znovu<input name="pw2" type="password" minlength="8" autocomplete="new-password"></label>
    <p class="small mut" style="margin:0">Registraci ještě schválí správce ligy – pak můžeš hlasovat a hrát v turnajích.</p>
    <div class="row" style="gap:10px;flex-wrap:nowrap"><button type="button" class="btn ghost" id="aBack">Zpět</button><button class="btn ablock" style="flex:1">Zaregistrovat</button></div></div></form>`;
  const nicks=Object.values(S.players).filter(p=>!p.hidden).sort((a,b)=>a.nick.localeCompare(b.nick,'cs'));
  const logHtml=`<form class="form" id="af"><label class="lgnick">Přezdívka<select name="login"><option value="">– vyber svou přezdívku –</option>${nicks.map(p=>`<option value="${esc(p.nick)}">${esc(p.nick)}</option>`).join('')}</select></label>
    <label class="lgmail" hidden>E-mail<input name="loginEmail" type="email" autocomplete="username" autocapitalize="off"></label>
    <a href="#" id="lgMode" class="small">Přihlásit se e-mailem</a>
    <label>Heslo<input name="pw" type="password" required autocomplete="current-password"></label>
    <button class="btn ablock" id="lgBtn">Přihlásit se</button><p class="small mut" style="margin:0"><a href="#" id="lgForgot">Zapomenuté heslo?</a> · V lize hraješ, ale heslo ještě nemáš? Požádej správce ligy o odkaz pro přihlášení.</p></form>`;
  openModal(reg?'Registrace':'Přihlášení',`<div class="auth"><div class="aleft"><div class="acol" role="img" aria-label="Zlatá koruna, karty, kostka a žetony"></div></div>
  <div class="aright"><div class="atabs"><button type="button" class="${reg?'':'on'}" data-am="log">Přihlášení</button><button type="button" class="${reg?'on':''}" data-am="reg">Registrace</button></div>
  <div class="ahead"><div class="ah">${reg?'Vítej u stolu':'Ahoj hráči'}</div><div class="mut">${reg?'<span id="aStepT">Krok 1 ze 2 · přezdívka a avatar</span>':'Vítej zpátky v Hrozen lize'}</div></div>
  ${reg?regHtml:logHtml}
  <div class="aswitch small mut">${reg?'Už v lize hraješ? <a href="#" data-am="log">Přihlásit se</a>':'Jsi v lize nový? <a href="#" data-am="reg">Zaregistruj se</a>'}</div></div></div>`);
  const m=$('modal');m.querySelector('.mbox').classList.add('authbox');const f=$('af');
  m.querySelectorAll('[data-am]').forEach(b=>b.onclick=e=>{e.preventDefault();openAuth(b.dataset.am==='reg'?'reg':'log')});
  const busy=on=>f.querySelectorAll('button').forEach(b=>b.disabled=on);
  if(reg){
    const step=n=>{f.querySelector('.s1').hidden=n!==1;f.querySelector('.s2').hidden=n!==2;$('aStepT').textContent=n===1?'Krok 1 ze 2 · přezdívka a avatar':'Krok 2 ze 2 · e-mail a heslo';if(n===2)f.email.focus()};
    $('aNext').onclick=()=>{const nick=f.nick.value.trim();if(!nick){toast('Zadej přezdívku');return}if(Object.values(S.players).some(p=>p.nick.toLowerCase()===nick.toLowerCase())){toast('Tahle přezdívka už existuje');return}if(f.avatar.value===''){toast('Vyber si avatara');return}step(2)};
    $('aBack').onclick=()=>step(1);
    f.querySelectorAll('#apick button').forEach(b=>b.onclick=()=>{f.avatar.value=b.dataset.a;f.querySelectorAll('#apick button').forEach(x=>{const on=x===b;x.classList.toggle('on',on);x.setAttribute('aria-pressed',on)})});
    f.onsubmit=async ev=>{ev.preventDefault();const pw=f.pw.value,em=f.email.value.trim();if(!/^\S+@\S+\.\S+$/.test(em)){toast('Zadej platný e-mail');return}
      if(pw.length<8){toast('Heslo musí mít aspoň 8 znaků');return}if(pw!==f.pw2.value){toast('Hesla se neshodují');return}
      busy(true);try{await wplay.register({nick:f.nick.value.trim(),avatar:+f.avatar.value,email:em,password:pw});authDone('Registrace hotová – počkej na schválení správcem ligy.')}catch(e){busy(false);toast(e.message||'Registrace se nepovedla')}}}
  else{let byMail=false;$('lgMode').onclick=e=>{e.preventDefault();byMail=!byMail;f.querySelector('.lgnick').hidden=byMail;f.querySelector('.lgmail').hidden=!byMail;$('lgMode').textContent=byMail?'Přihlásit se přezdívkou':'Přihlásit se e-mailem';(byMail?f.loginEmail:f.login).focus()};
    $('lgForgot').onclick=e=>{e.preventDefault();forgotModal(f.loginEmail.value.trim())};f.onsubmit=async ev=>{ev.preventDefault();const l=(byMail?f.loginEmail.value:f.login.value).trim();if(!l||!f.pw.value){toast('Vyplň přezdívku a heslo');return}
      busy(true);try{await wplay.login(l,f.pw.value);authDone('Přihlášeno – vítej zpátky!')}catch(e){busy(false);toast(e.message||'Přihlášení se nepovedlo')}}}}
function forgotModal(em){openModal('Zapomenuté heslo',`<form class="form" id="fgf"><p style="margin:0">Zadej e-mail, který máš u svého hráčského profilu. Pošleme ti odkaz pro nastavení nového hesla.</p><label>E-mail<input name="email" type="email" autocomplete="email" required value="${esc(em)}"></label><div class="row"><button class="btn">Poslat odkaz</button><button type="button" class="btn ghost" id="fgx">Zrušit</button></div></form>`);
  const f=$('fgf');$('fgx').onclick=closeModal;f.onsubmit=async ev=>{ev.preventDefault();try{await wplay.forgot(f.email.value.trim());closeModal();toast('Pokud k e-mailu existuje účet, poslali jsme na něj odkaz.')}catch(e){toast(e.message)}}}
function pwModal(){openModal('Změnit heslo',`<form class="form" id="cpf"><label>Současné heslo<input name="cur" type="password" autocomplete="current-password" required></label><label>Nové heslo<input name="pw" type="password" minlength="8" autocomplete="new-password" required></label><label>Nové heslo znovu<input name="pw2" type="password" minlength="8" autocomplete="new-password" required></label><div class="row"><button class="btn">Změnit heslo</button><button type="button" class="btn ghost" id="cpx">Zrušit</button></div></form>`);
  const f=$('cpf');$('cpx').onclick=closeModal;f.onsubmit=async ev=>{ev.preventDefault();if(f.pw.value.length<8){toast('Nové heslo musí mít aspoň 8 znaků');return}if(f.pw.value!==f.pw2.value){toast('Hesla se neshodují');return}
    try{await wplay.changePassword(f.cur.value,f.pw.value);closeModal();toast('Heslo změněno')}catch(e){toast(e.message||'Změna hesla se nepovedla')}}}
async function openClaim(token){let info;try{info=await wplay.peekClaim(token)}catch(e){toast(e.message||'Odkaz je neplatný');history.replaceState(null,'','#domu');route();return}
  openModal('Přihlášení do ligy',`<form class="form" id="cf"><div class="row" style="gap:16px">${info.player?av(info.player,64):''}<div><div style="font-size:20px;font-weight:600">${esc(info.player?.nick||info.email||'')}</div><div class="small mut">${info.email?'Nastav si nové heslo.':'Propoj svůj hráčský profil s e-mailem a heslem.'}</div></div></div>
  <label>E-mail<input name="email" type="email" autocomplete="email" required value="${esc(info.email||'')}"></label><label>Heslo<input name="pw" type="password" minlength="8" autocomplete="new-password" required></label><label>Heslo znovu<input name="pw2" type="password" minlength="8" autocomplete="new-password" required></label>
  <button class="btn ablock">Uložit a přihlásit</button></form>`,()=>{if(location.hash.startsWith('#claim-'))history.replaceState(null,'','#domu')});
  const f=$('cf');f.onsubmit=async ev=>{ev.preventDefault();if(f.pw.value.length<8){toast('Heslo musí mít aspoň 8 znaků');return}if(f.pw.value!==f.pw2.value){toast('Hesla se neshodují');return}
    try{await wplay.claim({token,email:f.email.value.trim(),password:f.pw.value});authDone('Vítej u stolu!')}catch(e){toast(e.message||'Nepovedlo se')}}}
async function claimLinkModal(pid){const p=S.players[pid];if(!p)return;let r;try{r=(await wplay.cmd('IssueClaimLink',{playerId:pid})).data}catch(e){toast(e.message);return}
  openModal('Odkaz pro přihlášení',`<p style="margin-top:0">Pošli tento odkaz hráči <b>${esc(p.nick)}</b>. Nastaví si přes něj e-mail a heslo (funguje jednou, platí do ${esc(fdate(r.expires))}). Starší odkazy pro tohoto hráče přestanou platit.</p><input id="clurl" readonly value="${esc(r.url)}"><div class="row" style="margin-top:14px"><button class="btn" id="clcopy">Zkopírovat</button>${r.email?`<button class="btn ghost" id="clmail">Poslat na ${esc(r.email)}</button>`:''}<button class="btn ghost" id="clx">Zavřít</button></div>`);
  $('clurl').onfocus=e=>e.target.select();$('clx').onclick=closeModal;
  $('clmail')&&($('clmail').onclick=async()=>{try{const s=(await wplay.cmd('IssueClaimLink',{playerId:pid,send:true})).data;r.url=s.url;$('clurl').value=s.url;toast(s.queued?`Odkaz se odesílá na ${s.email} – kdyby nedorazil, zkopíruj ho a pošli ručně`:'E-mail hráče neznáme – pošli odkaz ručně')}catch(e){toast(e.message)}});
  $('clcopy').onclick=async()=>{try{await navigator.clipboard.writeText(r.url);toast('Odkaz zkopírován')}catch(e){$('clurl').select();toast('Zkopíruj odkaz ručně')}}}
async function approvePlayer(pid){try{await wplay.cmd('ApprovePlayer',{playerId:pid});toast(`${pname(pid)} schválen – vítej v lize!`)}catch(e){toast(e.message)}}
function vProfile(){const me=myPlayer();const pend=Object.values(S.players).find(p=>S.uid&&p.uid===S.uid&&p.pending);const mine=Object.values(S.props).filter(p=>S.uid&&p.uid===S.uid);
  if(!S.uid)return `<h1>Můj profil</h1><div class="card" style="display:flex;flex-direction:column;gap:18px"><div><div style="font-size:20px;font-weight:600">Nejsi přihlášený</div><p class="mut" style="margin:6px 0 0">Jsi v lize nový? Zaregistruj se. Pokud už v lize hraješ a nemáš heslo, požádej správce ligy o odkaz pro přihlášení.</p></div><div class="pjoin"><div class="pj"><b>Jsem nový hráč</b><button class="btn" id="regMe">Zaregistrovat se</button></div><div class="pj"><b>Už v lize hraju</b><button class="btn ghost" id="logMe">Přihlásit se</button></div></div></div>`;
  return `<h1>Můj profil</h1>${me?`<div class="card row" style="gap:18px;align-items:center">${av(me,72)}<div style="flex:1"><div style="font-size:22px;font-weight:600">${esc(me.nick)}</div><a class="pl small" href="#hrac-${esc(me.id)}">Moje statistiky →</a>${wplay.me()?.email?`<div class="small mut" style="margin-top:4px">${esc(wplay.me().email)}</div>`:''}</div><button class="btn ghost" id="profEdit">Upravit přezdívku a avatara</button></div>`:pend?`<div class="card row" style="gap:18px;align-items:center">${av(pend,72)}<div style="flex:1"><div style="font-size:22px;font-weight:600">${esc(pend.nick)}</div><p class="mut" style="margin:4px 0 0">Registrace čeká na schválení správcem ligy.</p></div></div>`:`<div class="card"><div style="font-size:20px;font-weight:600">Účet zatím nemá hráčský profil</div><p class="mut" style="margin:6px 0 0">${S.admin?'Jsi přihlášený jako správce ligy.':'Požádej správce ligy o odkaz pro přihlášení ke svému profilu.'}</p></div>`}
  <section style="display:flex;flex-direction:column;gap:16px"><div class="row" style="justify-content:space-between"><h2>Vlastní hra</h2>${me?'<button class="btn" id="propNew">+ Navrhnout vlastní hru</button>':''}</div><p class="mut" style="margin:0">Máš nápad na novou hru? Navrhni ji. Ostatní o ní hlasují a do turnajů se zařadí, až ji schválí většina hráčů.</p>
  ${mine.length?`<div style="display:flex;flex-direction:column;gap:8px">${mine.map(p=>{const V=gameVotes(p);return `<div class="card row" style="justify-content:space-between;padding:14px 18px"><b>${esc(p.name)}</b><span class="row" style="gap:12px"><span class="small mut">ANO ${V.yes} · NE ${V.no} · potřeba ${V.need}</span><button class="btn ghost sm" data-pe="${esc(p.id)}">Upravit</button></span></div>`}).join('')}</div>`:''}</section>
  <div class="row" style="gap:14px"><button class="btn ghost" id="pwChange">Změnit heslo</button><button class="btn ghost" id="logout">Odhlásit se</button>${S.admin?'<span class="small mut">Přihlášen jako správce ligy</span>':''}</div>`}

function gameVotes(g){const ps=Object.values(S.players).filter(p=>!p.hidden);const N=ps.length;const by={};
  Object.entries(S.votes).filter(([k])=>k.startsWith('p_')).forEach(([k,d])=>{const v=d?.v?.[g.id];if(d.pid&&(v===1||v===0))by[d.pid]=v});
  Object.entries(S.votes).filter(([k])=>!k.startsWith('p_')).forEach(([k,d])=>{const v=d?.v?.[g.id];if(d.pid&&(v===1||v===0))by[d.pid]=v});
  const vals=ps.map(p=>by[p.id]);const yes=vals.filter(v=>v===1).length,no=vals.filter(v=>v===0).length;const need=Math.floor(N/2)+1;
  return{ps,by,yes,no,N,need,status:yes>=need?'approved':no>=need?'rejected':'voting'}}
const gameOk=g=>!g.novinka||gameVotes(g).status==='approved';
async function castVote(gid,pid,val){await cmd('CastVote',{gameId:gid,value:val})}
function voteBox(g){const V=gameVotes(g);const me=myPlayer();const who=me?me.id:'';const mv=who?V.by[who]:undefined;
  const head=V.status==='approved'?`<div class="vstat ok">${icon('check',16)}Odhlasováno – hra se bude hrát</div>`:V.status==='rejected'?`<div class="vstat no">${icon('x',16)}Zamítnuto – hra se hrát nebude</div>`:`<div class="vstat">Bude se hra hrát? <span class="mut">Schválí ji ${V.need} hlasů ANO z ${V.N}.</span></div>`;
  const ys=V.ps.filter(p=>V.by[p.id]===1),ns=V.ps.filter(p=>V.by[p.id]===0);const avs=l=>l.map(p=>`<span class="vav" data-tip="${esc(p.nick)}">${av(p,30)}</span>`).join('');
  const line=`<div class="vline"><div class="vside y"><b>ANO ${V.yes}</b><span class="vavs">${avs(ys)}</span></div><div class="vmid"><span class="vy" style="width:${V.N?V.yes/V.N*100:0}%"></span><span class="vn" style="width:${V.N?V.no/V.N*100:0}%"></span><i style="left:${V.N?V.need/V.N*100:50}%"></i></div><div class="vside n"><span class="vavs">${avs(ns)}</span><b>NE ${V.no}</b></div></div>`;
  const sel='';
  const btns=(who||sel)?`<div class="vact">${sel}<button type="button" class="vb2 y ${mv===1?'on':''}" ${who?`data-vote="${esc(g.id)}|${esc(who)}|1"`:'disabled'}>${icon('check',16)}Ano</button><button type="button" class="vb2 n ${mv===0?'on':''}" ${who?`data-vote="${esc(g.id)}|${esc(who)}|0"`:'disabled'}>${icon('x',16)}Ne</button></div>`:(S.canWrite?'<p class="small mut" style="margin:0">Hlasovat můžeš, až budeš mít propojený hráčský profil – <a class="pl" href="#profil">nastavíš v profilu</a>.</p>':'');
  return `<div class="vote">${head}${line}${V.status==='voting'?btns:''}</div>`}

function fmtRules(txt){const blocks=String(txt).replace(/\r/g,'').split(/\n\s*\n/).map(b=>b.trim()).filter(Boolean);
  const em=t=>esc(t).replace(/(?<!\p{L})(\p{Lu}{3,}(?:[ \-]\p{Lu}+)*)(?!\p{L})/gu,'<b>$1</b>').replace(/(\d+ ?: ?\d+)/g,'<b class="gold">$1</b>');
  return blocks.map((b,bi)=>{const lines=b.split('\n').map(l=>l.trim()).filter(Boolean);
    if(/^\+\s+/.test(lines[0]))return `<div class="rplus">${icon('bulb',18)}<span>${em(lines.join(' ').replace(/^\+\s*/,''))}</span></div>`;
    if(/^!\s*/.test(lines[0]))return `<div class="rwarn">${icon('alert',18)}<span>${em(lines.join(' ').replace(/^!\s*/,''))}</span></div>`;
    if(lines.every(l=>/^\d+\.\s/.test(l)))return `<ol class="rsteps">${lines.map(l=>`<li><span class="rn">${l.match(/^\d+/)[0]}</span><span>${em(l.replace(/^\d+\.\s*/,''))}</span></li>`).join('')}</ol>`;
    if(bi===0&&lines.length===1&&b.length<140){const m=b.match(/^(.+?)\s=\s(.+)$/);return m?`<p class="rlead"><b>${esc(m[1])}</b> = ${em(m[2])}</p>`:`<p class="rlead">${em(b)}</p>`}
    const l0=lines[0].replace(/^→\s*/,'');const lab=l0.match(/^(.{2,50}?):\s+(.*)$/)||l0.match(/^(.{2,50}?):$/);
    if(lab&&!/^\d/.test(lines[0])){const k=lab[1];if(!/^bonus/i.test(k)){const all=[lab[2]||'',...lines.slice(1)].map(l=>l.replace(/^→\s*/,'')).filter(Boolean).join(' ');return `<p class="rarr">${esc(k)}: ${em(all)}</p>`}const cls=/^bonus/i.test(k)?'rbonus':/^(tip|jednodu)/i.test(k)?'rtip':/(all-in|pozor|pozn|výjimk)/i.test(k)?'rnote':'rinfo';const cap1=t=>t?t[0].toUpperCase()+t.slice(1):t;const rest=[cap1(lab[2]||''),...lines.slice(1)].filter(Boolean);
      return `<div class="rbox ${cls}"><div class="rk">${cls==='rbonus'?icon('star',15):cls==='rtip'?icon('bulb',15):cls==='rnote'?icon('alert',15):''}${esc(k)}</div><div>${rest.map(l=>/^→/.test(l)?`<p class="rarr">${em(l.replace(/^→\s*/,''))}</p>`:`<p>${em(l)}</p>`).join('')}</div></div>`}
    return lines.map(l=>/^→/.test(l)?`<p class="rarr">${em(l.replace(/^→\s*/,''))}</p>`:`<p>${em(l)}</p>`).join('')}).join('')}

const pc=(c,cls='')=>{const r=/[♥♦]/.test(c);return `<span class="pcd ${r?'red':''} ${cls}"><b>${c.slice(0,-1)}</b><i>${c.slice(-1)}</i></span>`};
function doubleDemo(){
  const cap=['Ali jde all-in, Kandy dorovná. Oba otočí karty. Na stole už leží flop.','1. kolo: rozdá se zbytek karet, které na stole před all-inem ještě nebyly – turn a river.','1. kolo vyhrává Kandy – trojice dam. Stav 0 : 1.','2. kolo: pod první kolo se rozdá nový turn a river. Flop platí pro obě kola.','2. kolo vyhrává zase Kandy. Stav 0 : 2 → Ali vypadává.'];
  return `<div class="ddemo anim" data-s="0" data-t="${DD_T.join(',')}" aria-label="Animovaný příklad hry Double">
  <div class="dd-top"><span class="lab">Příklad</span></div>
  <div class="dd-table">
    <div class="dd-hand dd-ali"><div class="dd-nm">Ali · all-in</div>${pc('A♠')}${pc('K♠')}<div class="dd-ps"><b>0</b><span>vyhraná kola</span></div></div>
    <div class="dd-board">
      <span class="dd-rl r1l">1. kolo</span><span class="dd-rl r2l">2. kolo</span>
      <div class="dd-flop">${pc('K♦')}${pc('8♣')}${pc('3♥')}</div>
      <div class="dd-run dd-run1">${pc('5♠','r1')}${pc('Q♦','r1 w1')}</div>
      <div class="dd-run dd-run2">${pc('4♣','r2')}${pc('Q♠','r2 w2')}</div>
    </div>
    <div class="dd-hand dd-kan"><div class="dd-nm">Kandy · dorovnal</div>${pc('Q♥','kw')}${pc('Q♣','kw')}<div class="dd-ps"><b class="dd-n s0">0</b><b class="dd-n s1">1</b><b class="dd-n s2">2</b><span>vyhraná kola</span></div></div>
  </div>
  <div class="dd-cap">${cap.map((c,i)=>`<p class="c${i}">${c}</p>`).join('')}</div>
  ${demoCtrl(cap.length,i=>`d${i}`)}</div>`}
/*gdemo*/
/* generické animované příklady her */
const cd=(c,a='',cls='')=>{const r=/[♥♦]/.test(c);return `<span class="pcd gcd ${r?'red':''} ${cls}" ${a}><span class="fc"><b>${c.slice(0,-1)}</b><i>${c.slice(-1)}</i></span><span class="bk"></span></span>`};
function gDemo(caps,body,times){return `<div class="ddemo gdemo anim" data-t="${times.map(t=>Math.round(t*16)/10).join(',')}" data-s="-1" aria-label="Animovaný příklad hry"><div class="dd-top"><span class="lab">Příklad</span></div>${body}<div class="dd-cap">${caps.map((c,i)=>`<p data-show="${i}">${c}</p>`).join('')}</div>${demoCtrl(caps.length,i=>'',i=>`data-on="${i}"`)}</div>`}
const hand=(nm,cards,score='')=>`<div class="dd-hand"><div class="dd-nm">${nm}</div>${cards}${score}</div>`;
function gameDemo(id){
  if(id==='double')return doubleDemo();
  if(id==='odhalena')return gDemo(['Každý dostane 2 karty lícem dolů.','Každý si jednu kartu vybere a otočí ji – všichni najednou. Ali ukazuje dvojku, Kandy eso.','Hraje se dál normálně: flop, turn a river.','Na konci se ukážou karty. Ali vyhrál i s otočenou dvojkou, takže bere bonus „Dvojka nahoře“.'],
    `<div class="dd-table">${hand('Ali',cd('2♣','data-down="0" data-up="3"')+cd('K♥','data-down="0-2" data-up="3"'))}<div class="dd-board gb">${cd('K♠','data-show="2-3" data-up="3"')}${cd('7♦','data-show="2-3"')}${cd('2♥','data-show="2-3" data-up="3"')}${cd('4♣','data-show="2-3"')}${cd('J♠','data-show="2-3"')}</div>${hand('Kandy',cd('A♠','data-down="0" data-dim="3"')+cd('9♦','data-down="0-2" data-dim="3"'))}</div>`,[0,2.5,5.5,8.5,13]);
  if(id==='vymena')return gDemo(['Blindy: small blind 20, big blind 40. Ali je na řadě jako první po big blindu – v ruce má 9♣ a 3♦.','Ali chce měnit, takže nejdřív hned vloží poplatek 40 (hodnota big blindu).','Trojku odhodí lícem dolů – zůstane ležet u něj, nikdo ji nevidí.','Z balíčku dostane novou kartu: 9♥.','Teprve teď normálně sází – dorovná big blind 40 (mohl by i zvýšit, nebo složit).','Flop 9♠ K♦ 4♣ – díky vyměněné kartě má Ali trojici devítek.'],
    `<div class="dd-table">${`<div class="dd-hand"><div class="dd-nm">Ali</div>${cd('9♣','data-up="5"')}<span class="dd-slot">${cd('3♦','data-show="0-1"')}${cd('9♥','data-show="3-5" data-up="5"')}</span><div class="gali"><span class="gpile" data-show="2-5">${cd('3♦','data-down="2-5"','gsmall')}<span class="glab">odhozená</span></span><span class="gchip gc2" data-show="1-5"><b>40</b><small>výměna</small></span><span class="gchip gc2" data-show="4-5"><b>40</b><small>sázka</small></span></div></div>`}<div class="dd-board gb gcol"><div class="gpot"><span class="glab">Pot</span><b class="gpv" data-show="0">60</b><b class="gpv" data-show="1-3">100</b><b class="gpv" data-show="4-5">140</b></div><div class="grow">${cd('9♠','data-show="5" data-up="5"')}${cd('K♦','data-show="5"')}${cd('4♣','data-show="5"')}</div></div><div class="gblinds"><div class="dd-hand"><div class="dd-nm">Small blind</div>${cd('A♦','data-down="0-5"','gsmall')}${cd('J♣','data-down="0-5"','gsmall')}<span class="gchip gc2"><b>20</b><small>SB</small></span></div><div class="dd-hand"><div class="dd-nm">Big blind</div>${cd('7♠','data-down="0-5"','gsmall')}${cd('7♥','data-down="0-5"','gsmall')}<span class="gchip gc2"><b>40</b><small>BB</small></span></div></div></div>`,[0,3.5,6.5,9,11.5,14,18]);
  if(id==='predkrm')return gDemo(['Každý dostane 2 karty.','Hned po rozdání se doprostřed otočí jedna karta – první karta flopu: dáma.','Sází se už s vědomím, že na stole leží dáma.','Na flopu se dootočí už jen 2 karty.','Turn a river. Ali vyhrál s dámou v ruce – stejnou hodnotou jako odhalená karta → bonus „Do páru“.'],
    `<div class="dd-table">${hand('Ali',cd('A♣')+cd('Q♥','data-up="4"'))}<div class="dd-board gb"><span class="gfirst">${cd('Q♠','data-show="1-4" data-up="1-4"')}<span class="glab gfl" data-show="1-4">předkrm</span></span>${cd('5♦','data-show="3-4"')}${cd('9♣','data-show="3-4"')}${cd('2♠','data-show="4"')}${cd('7♥','data-show="4"')}</div>${hand('Kandy',cd('8♠','data-dim="4"')+cd('8♦','data-dim="4"'))}</div>`,[0,2.5,5,7.5,10,15]);
  if(id==='mrtva')return gDemo(['Každý dostane 2 karty.','Otočí se mrtvá karta: dáma. Všechny dámy jsou v tomto rozdání mrtvé – Ali hraje jen s esem.','Flop: i dáma na stole je mrtvá a nepočítá se.','Turn a river. Ali má s jedinou živou kartou pár es, Kandy pár králů → Ali vyhrává i s mrtvou kartou. Bonus „S mrtvou kartou“.'],
    `<div class="dd-table">${hand('Ali',cd('Q♦','data-dead="1-3"')+cd('A♠','data-up="3"'))}<div class="dd-board gb gcol"><div class="gdead" data-show="1-3">${cd('Q♣','','gdeadsrc')}<span class="glab gdl">Mrtvá hodnota</span></div><div class="grow">${cd('Q♥','data-show="2-3" data-dead="2-3"')}${cd('K♦','data-show="2-3"')}${cd('4♠','data-show="2-3"')}${cd('A♦','data-show="3" data-up="3"')}${cd('9♣','data-show="3"')}</div></div>${hand('Kandy',cd('K♣','data-dim="3"')+cd('7♥','data-dim="3"'))}</div>`,[0,2.5,6,9,15]);
  return ''}
const inR=(st,r)=>String(r).split(',').some(x=>{const[a,b]=x.split('-').map(Number);return b===undefined?st===a:st>=a&&st<=b});
function demoCtrl(n,cls,attr=()=>''){return `<div class="dd-ctrl"><button type="button" class="dcb" data-dc="prev" aria-label="Předchozí krok">‹</button><div class="dd-dots">${Array.from({length:n},(_,i)=>`<button type="button" class="dd-dot ${cls(i)}" ${attr(i)} data-dc="go:${i}" aria-label="Krok ${i+1}"></button>`).join('')}</div><button type="button" class="dcb" data-dc="next" aria-label="Další krok">›</button><button type="button" class="dcb dplay" data-dc="play" aria-label="Pozastavit / přehrát"><span class="ps">❚❚</span><span class="pl">▶</span></button></div>`}
const DM=new WeakMap();
function demoApply(e,st){if(e.dataset.s==String(st))return;e.dataset.s=st;
  e.querySelectorAll('[data-show]').forEach(x=>x.classList.toggle('hid',!inR(st,x.dataset.show)));
  [['down','down'],['up','up'],['dead','dead'],['dim','dim'],['on','on']].forEach(([a,c])=>e.querySelectorAll('[data-'+a+']').forEach(x=>x.classList.toggle(c,inR(st,x.dataset[a]))))}
function demoState(e){let d=DM.get(e);if(!d){d={start:performance.now(),paused:false,st:0};DM.set(e,d)}return d}
setInterval(()=>{document.querySelectorAll('.anim').forEach(e=>{const T=e.dataset.t.split(',').map(Number);const d=demoState(e);
  if(!d.paused){const t=((performance.now()-d.start)/1000)%T[T.length-1];let st=0;for(let i=0;i<T.length-1;i++)if(t>=T[i])st=i;d.st=st}
  e.classList.toggle('paused',d.paused);demoApply(e,d.st)})},150);
document.addEventListener('click',ev=>{if(ev.target.closest('#burger')){const h=document.querySelector('header.top');const o=!h.classList.contains('open');h.classList.toggle('open',o);$('burger').setAttribute('aria-expanded',o);return}if(ev.target.closest('#nav a')){document.querySelector('header.top').classList.remove('open');$('burger').setAttribute('aria-expanded','false')}const au=ev.target.closest('[data-auth]');if(au){ev.preventDefault();openAuth('log');return}});
document.addEventListener('click',ev=>{const b=ev.target.closest('[data-dc]');if(!b)return;const e=b.closest('.anim');if(!e)return;ev.preventDefault();const T=e.dataset.t.split(',').map(Number);const n=T.length-1;const d=demoState(e);const a=b.dataset.dc;
  if(a==='play'){if(d.paused){d.paused=false;d.start=performance.now()-T[d.st]*1000}else d.paused=true}
  else{d.paused=true;d.st=a==='prev'?(d.st-1+n)%n:a==='next'?(d.st+1)%n:+a.slice(3)}
  e.classList.toggle('paused',d.paused);demoApply(e,d.st)});

const DD_T=[0,4,8,13.5,17.5,25];


function vGames(){
  const AG=Object.values(allGames());const ord=(a,b)=>num(a.order)-num(b.order);
  const ok=AG.filter(gameOk).sort(ord);const pend=AG.filter(g=>!gameOk(g)&&(S.admin||gameVotes(g).status!=='rejected')).sort(ord);
  const card=g=>{const n=tourList().filter(t=>(t.gameIds||[]).some(x=>x===g.id&&Object.values(t.scores||{}).some(o=>o?.[g.id]!==null&&o?.[g.id]!==undefined))).length;const st=gameVotes(g).status;const canP=g.proposal&&(S.admin||(S.uid&&g.uid===S.uid));const auth=g.by||g.author;
    return `<details class="card gm" id="gd-${esc(g.id)}"><summary><span class="gt">${esc(g.name)}</span>${g.novinka?`<span class="nbadge ${st}">${st==='approved'?'Novinka':st==='rejected'?'Zamítnuto':'Hlasování'}</span>`:''}<span class="small mut">Bonus: <b class="gold">${esc(g.bonus||'–')}</b>${gameOk(g)?` · odehráno ${n}×`:''}${auth&&S.players[auth]?` · navrhl ${esc(S.players[auth].nick)}`:''}</span></summary>
  <div class="rules">${g.novinka&&st!=='approved'?voteBox(g):''}${g.rules?fmtRules(g.rules):'<span class="mut">Pravidla zatím nejsou doplněná.</span>'}</div>${gameDemo(g.id)}${S.admin&&!g.proposal?`<button class="btn ghost" data-ge="${esc(g.id)}" style="margin-top:14px">Upravit</button>`:''}${canP?`<button class="btn ghost" data-pe="${esc(g.id)}" style="margin-top:14px">Upravit návrh</button>`:''}</details>`};
  return `<h1>Hry a jackpot</h1>${vJackpot()}<section style="display:flex;flex-direction:column;gap:20px"><div class="row" style="justify-content:space-between"><h2>Typy her</h2>${S.admin?'<button class="btn" id="newG">+ Nová hra</button>':''}</div><p class="mut" style="margin:0">Klikni na hru a přečti si její popis a základní pravidla. Bonus se v tabulce turnaje přidává tlačítkem +.</p>
  <div style="display:flex;flex-direction:column;gap:10px">${ok.map(card).join('')}</div></section>
  <section style="display:flex;flex-direction:column;gap:20px"><div class="row" style="justify-content:space-between"><h2>Návrhy nových her</h2>${S.canWrite?'<button class="btn ghost" id="propNew">+ Navrhnout vlastní hru</button>':''}</div><p class="mut" style="margin:0">O návrzích hlasují hráči. Do turnajů se hra zařadí, až ji odhlasuje většina – pak se sama přesune nahoru mezi schválené hry.</p>
  ${pend.length?`<div style="display:flex;flex-direction:column;gap:10px">${pend.map(card).join('')}</div>`:'<div class="empty">Zatím žádné návrhy. Máš nápad? Navrhni vlastní hru.</div>'}</section>
  `;
}

function gameForm(g){g=g||{};return `<form class="form" id="gf"><input type="hidden" name="id" value="${esc(g.id||'')}">${edFields(g)}<label class="row" style="gap:10px;flex-direction:row;align-items:center"><input type="checkbox" name="novinka" ${g.novinka?'checked':''} style="width:auto;min-height:0"> Novinka – nechat o hře hlasovat (hraje se, až ji schválí většina)</label><div class="row"><button class="btn">Uložit hru</button><button type="button" class="btn ghost" id="gfx">Zrušit</button></div></form>`}
function openGame(g){openModal(g?'Upravit hru: '+g.name:'Nová hra',gameForm(g));const f=$('gf');$('gfx').onclick=closeModal;bindEditor(f);
  f.onsubmit=async ev=>{ev.preventDefault();await cmd('SaveGame',{gameId:f.elements.id.value||null,name:f.elements.name.value.trim(),bonus:f.elements.bonus.value.trim(),rules:propRules(f),novinka:f.elements.novinka.checked});closeModal();toast('Hra uložena')}}

/* ---------- registrace ---------- */
function regForm(p,prof){
  const ed=!!p;p=p||{avatar:0};
  return `<form class="form" id="rf" data-id="${esc(p.id||'')}">
  <label>Přezdívka<input name="nick" required maxlength="20" value="${esc(p.nick||'')}"></label>
    <div><b>Avatar</b><div class="pick" id="gp" style="margin-top:10px">${Array.from({length:AVN},(_,i)=>`<button type="button" data-a="${i}" class="${i===p.avatar?'on':''}" aria-label="Avatar ${i+1}" aria-pressed="${i===p.avatar}">${av({avatar:i},64)}</button>`).join('')}</div></div>
  <input type="hidden" name="avatar" value="${hasImg(p)?p.avatar:''}">
  <div class="row"><button class="btn">${ed?'Uložit profil':'Zaregistrovat'}</button>${ed&&S.admin&&!prof?'<button type="button" class="btn red" id="delP">Smazat hráče</button>':''}</div></form>`;
}
function vReg(){return vPlayers()}
function vRegOld(){
  return `<h1>Registrace hráče</h1><div class="card">${S.canWrite?regForm():`<p style="margin:0">Registraci provádí správce ligy. Napiš mu přezdívku, e-mail a jaký chceš avatar – nebo si od něj nech dát přístup „Přispěvatel“, pak se zaregistruješ sám.</p>`}</div><p class="small mut">E-mail vidí jen správce ligy.</p>`;
}

/* ---------- události ---------- */
/* Every change is an intent command (docs/DOMAIN.md); commands on the same tournament run in order. */
const Q={};function cmd(name,payload){const key=payload?.tournamentId||name;const q=(Q[key]||Promise.resolve()).catch(()=>{});
  return Q[key]=q.then(()=>wplay.cmd(name,payload)).catch(e=>{toast(e?.message||'Uložení se nepovedlo');throw e})}
const ask=(msg,fn)=>{const b=document.createElement('div');b.className='card';b.style.cssText='position:fixed;inset:auto 16px 16px 16px;max-width:420px;margin:auto;z-index:60;border-color:var(--red)';b.innerHTML=`<p style="margin-top:0">${esc(msg)}</p><div class="row"><button class="btn red">Ano</button><button class="btn ghost">Ne</button></div>`;document.body.append(b);const[y,n]=b.querySelectorAll('button');y.onclick=()=>{b.remove();fn()};n.onclick=()=>b.remove();y.focus()};
function bind(base,id){
  const app=$('app');
  app.querySelectorAll('.ydd').forEach(d=>{const b=d.querySelector('.ybtn'),m=d.querySelector('.ymenu');b.onclick=e=>{e.stopPropagation();const o=m.hidden;document.querySelectorAll('.ymenu').forEach(x=>x.hidden=true);m.hidden=!o;b.setAttribute('aria-expanded',o);if(o){const r=b.getBoundingClientRect();const h=m.offsetHeight;m.style.left=(r.right-m.offsetWidth)+'px';m.style.top=(r.bottom+6+h>innerHeight?r.top-6-h:r.bottom+6)+'px'}}});app.querySelectorAll('[data-year]').forEach(b=>b.onclick=()=>{S.year=b.dataset.year;try{localStorage.setItem('hl-year',S.year)}catch(e){};route.keep=null;rerender()});
  if(base==='zive'){$('phStart')&&($('phStart').onclick=()=>{const nx=Object.values(S.tours).filter(x=>x.status!=='done').sort((a,b)=>num(b.createdAt)-num(a.createdAt)||String(b.date||'').localeCompare(String(a.date||'')))[0];if(nx)startLive(nx.id)});$('phNew')&&($('phNew').onclick=()=>{location.hash='turnaje';setTimeout(()=>$('newT')&&$('newT').click(),300)});$('demoBtn')&&($('demoBtn').onclick=()=>{const src=tourList().filter(t=>t.status==='done').slice(-1)[0];if(!src){toast('Zatím není z čeho udělat náhled');return}
      const g0=src.gameIds[0];const sc={};Object.keys(src.scores||{}).forEach(p=>sc[p]={[g0]:src.scores[p]?.[g0]??null});
      S.demoT={...src,_demo:true,status:'live',scores:sc,bonus:{},live:{gameIndex:1,level:3,running:true,startedAt:wplay.now()-(num(src.levelMin,15)*60000-262000)}};S.demo=true;route.keep=null;rerender()});
    $('demoOff')&&($('demoOff').onclick=()=>{S.demo=false;S.demoT=null;route.keep=null;rerender()});
    app.querySelectorAll('[data-time]').forEach(b=>b.onclick=()=>liveAct('time:'+b.dataset.time));
    app.querySelectorAll('[data-elim]').forEach(b=>b.onclick=()=>{const p=b.dataset.elim;const L=liveState(liveT());L.out.includes(p)?undoPopup(p):elimPopup(p)});
    tick();

    app.querySelectorAll('[data-l]').forEach(b=>b.onclick=()=>liveAct(b.dataset.l));$('lgsel')&&($('lgsel').onchange=e=>liveAct('game:'+e.target.value))}
  if(base==='turnaje')app.querySelectorAll('tr[data-x]').forEach(r=>r.onclick=e=>{if(e.target.closest('.kmenu,a'))return;const id=r.dataset.x;S.openT.has(id)?S.openT.delete(id):S.openT.add(id);route.keep=null;rerender()});
  if(base==='turnaje')app.querySelectorAll('[data-golive]').forEach(b=>b.onclick=()=>startLive(b.dataset.golive));
  if(base==='turnaje'){app.querySelectorAll('.kmenu').forEach(d=>{const b=d.querySelector('.kbtn'),m=d.querySelector('.kpop');b.onclick=e=>{e.stopPropagation();const o=m.hidden;document.querySelectorAll('.kpop').forEach(x=>x.hidden=true);document.querySelectorAll('.kbtn').forEach(x=>x.setAttribute('aria-expanded','false'));m.hidden=!o;b.setAttribute('aria-expanded',o);if(o){const r=b.getBoundingClientRect();const h=m.offsetHeight;m.style.left=(r.right-m.offsetWidth)+'px';m.style.top=(r.bottom+6+h>innerHeight?r.top-6-h:r.bottom+6)+'px'}}});
    app.querySelectorAll('[data-tedit]').forEach(b=>b.onclick=()=>{b.closest('.kpop').hidden=true;const t=S.tours[b.dataset.tedit];editTour(t.id)});
    app.querySelectorAll('[data-tres]').forEach(b=>b.onclick=()=>{b.closest('.kpop').hidden=true;openScores(b.dataset.tres)});
    app.querySelectorAll('[data-tdel]').forEach(b=>b.onclick=()=>{b.closest('.kpop').hidden=true;delTour(b.dataset.tdel)})}
  if(base==='turnaje'&&$('newT'))$('newT').onclick=()=>{openModal('Nový turnaj',newTourForm());const f=$('tf');
    f.querySelectorAll('.chip[data-p]').forEach(c=>c.onclick=()=>{c.classList.toggle('on');c.setAttribute('aria-pressed',c.classList.contains('on'))});
    $('tfx').onclick=closeModal;
    let gord=($('gpick').dataset.order||'').split(',').filter(Boolean);
    const pcs=()=>PAYL.map((_,i)=>num(f['pc'+i].value));
    const recalc=(force)=>{const b=num(f.querySelector('[name=buyIn]:checked')?.value);const n=f.querySelectorAll('.chip[data-p].on').length;const pot=b*n;const pc=pcs();const pcSum=Math.round(pc.reduce((a,x)=>a+x,0)*10)/10;const ng=Math.max(1,gord.length);
      if(n>=2&&(force||!f.dataset.touched)){const pr=splitPot(pot,pc);const per=Math.floor(pr[2]/ng/10)*10;pr[0]+=pr[2]-per*ng;f.pay0.value=pr[0];f.pay1.value=pr[1];f.pay2.value=per}
      if(n<2)PAYL.forEach((_,i)=>f['pay'+i].value='');
      const gtot=num(f.pay2.value)*ng;const sum=num(f.pay0.value)+num(f.pay1.value)+gtot;$('potinfo').textContent=n?`· bank ${kc(pot)} (${n} hráčů × ${kc(b)})${sum&&pot-sum?' · zbývá '+kc(pot-sum):''}`:'';
      $('payhint').textContent=n<2?'Vyber hráče – bank se rozdělí sám podle procent.':pcSum!==100?`Procenta dávají dohromady ${pcSum} %, mají dát 100 %.`:(f.dataset.touched?'Upraveno ručně – zbytek banku se přepočítal do výhry za hru.':(f.paymode.value==='custom'?'Vlastní rozdělení podle procent.':'Automaticky podle ligového klíče 43,3 / 21,7 / 35 %.'))+` Na výhry her jde celkem ${kc(gtot)} (${ng} ${ng===1?'hra':ng<5?'hry':'her'} × ${kc(num(f.pay2.value))}).`};
    PAYL.forEach((_,i)=>f['pc'+i].oninput=()=>{f.dataset.touched='';recalc(true)});
    f.querySelectorAll('[name=paymode]').forEach(r=>r.onchange=()=>{const cu=f.paymode.value==='custom';const sp=cu?paySplit():AUTO_SPLIT;PAYL.forEach((_,i)=>{f['pc'+i].readOnly=!cu;f['pc'+i].value=sp[i]});f.querySelector('.paygrid').classList.toggle('cu',cu);f.dataset.touched='';recalc(true)});
    f.querySelectorAll('.chip[data-p]').forEach(c=>c.addEventListener('click',()=>{f.dataset.touched='';recalc(true)}));
    const gp=$('gpick');
    const gdraw=()=>{gp.querySelectorAll('[data-g]').forEach(b=>{const i=gord.indexOf(b.dataset.g);b.classList.toggle('on',i>=0);b.setAttribute('aria-pressed',i>=0);b.querySelector('.gn').textContent=i>=0?i+1:''});$('gcount').textContent=`· vybráno ${gord.length} – pořadí podle kliknutí`};
    gp.querySelectorAll('[data-g]').forEach(b=>b.onclick=()=>{const g=b.dataset.g;gord=gord.includes(g)?gord.filter(x=>x!==g):[...gord,g];gdraw();recalc(false)});gdraw();
    f.querySelectorAll('[name=buyIn]').forEach(r=>r.onchange=()=>{f.dataset.touched='';recalc(true)});
    PAYL.forEach((_,i)=>f['pay'+i].oninput=()=>{f.dataset.touched='1';if(i<2){const pot=num(f.querySelector('[name=buyIn]:checked')?.value)*f.querySelectorAll('.chip[data-p].on').length;const ng=Math.max(1,gord.length);f.pay2.value=Math.max(0,Math.floor((pot-num(f.pay0.value)-num(f.pay1.value))/ng/10)*10)}recalc(false)});recalc(true);
    f.onsubmit=async ev=>{ev.preventDefault();const d=new FormData(f);const ps=[...f.querySelectorAll('.chip[data-p].on')].map(c=>c.dataset.p);if(ps.length<2){toast('Vyber alespoň 2 hráče');return}if(!gord.length){toast('Vyber alespoň jednu hru');return}
      const pay=PAYL.map((_,i)=>d.get('pay'+i)===''?null:Math.round(num(d.get('pay'+i))));const custom=f.paymode.value==='custom'&&pay.every(v=>v!==null);
      const r=await cmd('CreateTournament',{name:d.get('name').trim(),date:d.get('date')||'',gameIds:[...gord],playerIds:ps,league:!!d.get('league'),levelMin:num(d.get('levelMin'),15),blinds:d.get('blinds'),buyIn:num(d.get('buyIn'),1000),payout:pay,...(custom?{paySplit:pcs()}:{})});
      closeModal();location.hash='turnaj-'+r.data.id}};
  if(base==='turnaj'){const t=S.tours[id];if(!t)return;
    bindScores(app,id);
    $('goLive')&&($('goLive').onclick=()=>startLive(id));
    $('finish')&&($('finish').onclick=async()=>{await cmd('FinishTournament',{tournamentId:id});toast('Turnaj ukončen a započten do statistik')});
    $('reopen')&&($('reopen').onclick=()=>openScores(id));$('editSc')&&($('editSc').onclick=()=>openScores(id));
    $('setT')&&($('setT').onclick=()=>editTour(id))}
  if(base==='jackpot'||base==='hry'){$('jAll')&&($('jAll').onclick=()=>{S.jAll=!S.jAll;route.keep=null;rerender()});$('jWin')&&($('jWin').onclick=jackWinModal);$('jSet')&&($('jSet').onclick=jackSetModal)}
  if(base==='hry'||base==='jackpot'){$('propNew')&&($('propNew').onclick=()=>openProp());app.querySelectorAll('[data-pe]').forEach(b=>b.onclick=e=>{e.preventDefault();openProp(S.props[b.dataset.pe])});app.querySelectorAll('[data-voteas]').forEach(x=>x.onchange=()=>{S.voteAs=x.value;route.keep=null;rerender()});app.querySelectorAll('[data-vote]').forEach(b=>b.onclick=e=>{e.preventDefault();const[g,p,v]=b.dataset.vote.split('|');castVote(g,p,+v).catch(()=>{})});$('newG')&&($('newG').onclick=()=>openGame());app.querySelectorAll('[data-ge]').forEach(b=>b.onclick=()=>openGame(S.games[b.dataset.ge]))}
  if(base==='hraci'&&$('newP'))$('newP').onclick=()=>{openModal('Nový hráč',regForm());bindReg(false)};
  if(base==='profil'){$('regMe')&&($('regMe').onclick=()=>openAuth('reg'));$('logMe')&&($('logMe').onclick=()=>openAuth('log'));$('propNew')&&($('propNew').onclick=()=>openProp());app.querySelectorAll('[data-pe]').forEach(b=>b.onclick=()=>openProp(S.props[b.dataset.pe]));$('profEdit')&&($('profEdit').onclick=()=>{openModal('Upravit profil',regForm(myPlayer(),true));bindReg()})}
  if(base==='registrace'&&$('modal').hidden){if(S.admin){openModal('Nový hráč',regForm(),()=>{if(location.hash==='#registrace')location.hash='hraci'});bindReg(false)}else openAuth('reg')}
  $('editP')&&($('editP').onclick=()=>{openModal('Upravit profil',regForm(S.players[id]));bindReg()});
  $('claimP')&&($('claimP').onclick=()=>claimLinkModal(id));$('approveP')&&($('approveP').onclick=()=>approvePlayer(id));
  app.querySelectorAll('[data-approve]').forEach(b=>b.onclick=()=>approvePlayer(b.dataset.approve));
  app.querySelectorAll('[data-reject]').forEach(b=>b.onclick=()=>ask('Zamítnout registraci hráče '+pname(b.dataset.reject)+'?',()=>cmd('RejectRegistration',{playerId:b.dataset.reject}).catch(()=>{})));
  if(base==='claim'&&id&&bind.claim!==id){bind.claim=id;openClaim(id)}
  $('pwChange')&&($('pwChange').onclick=pwModal);
  $('logout')&&($('logout').onclick=async()=>{await wplay.logout();try{sessionStorage.setItem('hl-flash','Odhlášeno')}catch(e){}location.hash='domu';location.reload()});
}
function bindScores(root,id){
  root.querySelectorAll('select[data-s]').forEach(s=>s.onchange=()=>{const[p,g]=s.dataset.s.split('|');const v=s.value===''?null:+s.value;cmd('RecordGameResult',{tournamentId:id,playerId:p,gameId:g,points:v}).catch(()=>{})});
  root.querySelectorAll('[data-b]').forEach(b=>b.onclick=()=>{const[p,g,d]=b.dataset.b.split('|');const cur=num(S.tours[id].bonus?.[p]?.[g]);const v=Math.max(0,cur+ +d);if(v!==cur)cmd('SetBonus',{tournamentId:id,playerId:p,gameId:g,bonus:v}).catch(()=>{})});
}
function openScores(id){const t=S.tours[id];openModal('Úprava výsledků – '+t.name,`<div id="msc"></div><div class="row" style="margin-top:18px"><button class="btn" id="mdone">Hotovo</button></div>`);const m=$('modal');m.dataset.tour=id;m.querySelector('.mbox').style.width='min(1180px,100%)';const ref=()=>{const box=$('msc');if(!box)return;box.innerHTML=scoreTable(S.tours[id],true);bindScores(box,id)};m._refresh=ref;ref();$('mdone').onclick=closeModal}
function bindReg(link){  const rf=$('rf');if(!rf)return;{
    rf.querySelectorAll('#gp button').forEach(b=>b.onclick=()=>{rf.avatar.value=b.dataset.a;rf.querySelectorAll('#gp button').forEach(x=>{const on=x===b;x.classList.toggle('on',on);x.setAttribute('aria-pressed',on)})});
    rf.onsubmit=async ev=>{ev.preventDefault();const nick=rf.nick.value.trim();const ex=rf.dataset.id;
      if(Object.values(S.players).some(p=>p.nick.toLowerCase()===nick.toLowerCase()&&p.id!==ex)){toast('Tahle přezdívka už existuje');return}
      if(rf.avatar.value===''){toast('Vyber si avatara');return}
      const r=ex?await cmd('UpdatePlayerProfile',{playerId:ex,nick,avatar:+rf.avatar.value}):await cmd('CreatePlayer',{nick,avatar:+rf.avatar.value});const id=ex||r.data.id;
      const m=$('modal');m._onClose=null;closeModal();toast(ex?'Profil uložen':'Hráč zaregistrován');location.hash='hrac-'+id};
    $('delP')&&($('delP').onclick=()=>ask('Smazat hráče? Hráč se skryje, jeho výsledky zůstanou v historii.',async()=>{const pidd=rf.dataset.id;closeModal();await cmd('DeletePlayer',{playerId:pidd});location.hash='hraci'}))}
}


(()=>{const tip=document.createElement('div');tip.id='gtip';tip.setAttribute('role','tooltip');document.body.appendChild(tip);let cur=null;
  const show=el=>{cur=el;tip.textContent=el.dataset.tip;tip.classList.add('on');const r=el.getBoundingClientRect(),w=tip.offsetWidth,h=tip.offsetHeight;let x=r.left+r.width/2-w/2,y=r.top-h-8;if(y<6)y=r.bottom+8;x=Math.max(6,Math.min(innerWidth-w-6,x));tip.style.left=x+'px';tip.style.top=y+'px'};
  const hide=()=>{cur=null;tip.classList.remove('on')};
  document.addEventListener('mouseover',e=>{const el=e.target.closest('[data-tip]');if(el&&el!==cur)show(el);else if(!el&&cur)hide()});
  document.addEventListener('focusin',e=>{const el=e.target.closest('[data-tip]');if(el)show(el)});document.addEventListener('focusout',hide);
  addEventListener('scroll',hide,true);document.addEventListener('click',e=>{const el=e.target.closest('[data-tip]');if(el&&matchMedia('(hover:none)').matches){cur===el?hide():show(el)}else if(!el)hide()})})();
/* ---------- start ---------- */
route();
(async()=>{
  const [db,user]=await Promise.all([claude.use('db'),claude.use('user')]);
  S.db=db;S.user=user;
  if(user){S.admin=!!((await user.isOwner().catch(()=>false))||(await user.canEdit().catch(()=>false)));const cw=await user.can('data.write').catch(()=>null);S.uid=await user.id().catch(()=>null);S.canWrite=!!S.uid}
  if(!db){$('app').innerHTML='<div class="empty">Data nejsou dostupná – zkus stránku načíst znovu.</div>';return}
  try{const fl=sessionStorage.getItem('hl-flash');if(fl){sessionStorage.removeItem('hl-flash');setTimeout(()=>toast(fl),300)}}catch(e){}
  const to=setTimeout(()=>{if(S.loaded<4)toast('Data se načítají pomalu…')},10000);
  const mark=()=>{S.loaded++;if(S.loaded>=4)clearTimeout(to);rerender()};
  const coll=(name,key)=>{let first=true;db.collection(name).onSnapshot(s=>{const o={};s.docs.forEach(d=>{const x=d.data();if(x)o[d.id]={...x,id:d.id}});S[key]=o;if(first){first=false;mark()}else rerender()},()=>{if(first){first=false;mark()}})};
  coll('players','players');coll('games','games');coll('tournaments','tours');
  db.collection('proposals').onSnapshot(s=>{const o={};s.docs.forEach(d=>{const x=d.data();if(x)o[d.id]={...x,id:d.id}});S.props=o;promote();rerender()},()=>{});
  db.collection('votes').onSnapshot(s=>{const o={};s.docs.forEach(d=>{const x=d.data();if(x)o[d.id]=x});S.votes=o;promote();rerender()},()=>{});
  db.collection('jackpot').onSnapshot(s=>{const o={};s.docs.forEach(d=>{const x=d.data();if(x)o[d.id]={...x,id:d.id}});S.jack=o;rerender()},()=>{});
  let f4=true;db.doc('settings/main').onSnapshot(s=>{S.settings=s.data()||{};if(f4){f4=false;mark()}else rerender()},()=>{if(f4){f4=false;mark()}});
  if(S.admin)wplay.onMe(me=>{S.emails=me?.emails||{};rerender()});
})();
}
addEventListener('scroll',()=>document.querySelectorAll('.kpop').forEach(x=>x.hidden=true),{passive:true});document.addEventListener('click',e=>{if(!e.target.closest('.kmenu'))document.querySelectorAll('.kpop').forEach(x=>x.hidden=true);if(!e.target.closest('.ydd'))document.querySelectorAll('.ymenu').forEach(x=>x.hidden=true)});document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.ymenu,.kpop').forEach(x=>x.hidden=true)});
