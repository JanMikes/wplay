// End-to-end smoke test of the real UI against a running stack (see `make e2e` / CI job "e2e").
// Every run uses fresh nicknames, so it can run repeatedly against the same database.
// Needs an admin account: E2E_ADMIN_EMAIL / E2E_ADMIN_PASSWORD (created by `make e2e`).
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const BASE = process.env.BASE_URL || 'http://web';
const OUT = process.env.OUT_DIR || 'out';
const ADMIN = process.env.E2E_ADMIN_EMAIL || 'e2e-admin@example.test';
const ADMIN_PW = process.env.E2E_ADMIN_PASSWORD || 'e2e-admin-pass';
const RUN = Date.now().toString(36).slice(-5);
const REG = 'Reg' + RUN, KUB = 'Kub' + RUN;
mkdirSync(OUT, { recursive: true });

const errors = [];
const browser = await chromium.launch();
const ctx = async (width = 1280, height = 860) => {
  const c = await browser.newContext({ viewport: { width, height } });
  const p = await c.newPage();
  p.on('console', m => { if (m.type() === 'error') errors.push(`console: ${m.text()}`); });
  p.on('pageerror', e => errors.push(`pageerror: ${e.message}`));
  p.on('response', r => { if (r.status() >= 500) errors.push(`HTTP ${r.status()} ${r.url()}`); });
  p.on('requestfailed', r => { if (!/ERR_ABORTED|NS_BINDING_ABORTED/.test(r.failure()?.errorText || '')) errors.push(`request failed: ${r.url()} ${r.failure()?.errorText}`); });
  pages.push(p);
  p.on('request', r => { const u = new URL(r.url()); if (u.origin !== new URL(BASE).origin) errors.push(`third-party request: ${r.url()}`); });
  return p;
};
const shot = (p, n) => p.screenshot({ path: `${OUT}/${n}.png` });
const toast = async p => (await p.locator('#toast').textContent()) || '';
const assert = (c, m) => { if (!c) throw new Error(m); };
let failed = 0;
const pages = [];
const step = async (name, fn) => {
  try { await fn(); console.log('ok  ', name); }
  catch (e) {
    failed++; console.log('FAIL', name, '-', e.message.split('\n')[0]);
    for (const [i, p] of pages.entries()) await p.screenshot({ path: `${OUT}/FAIL-${name.replace(/\W+/g, '_')}-${i}.png` }).catch(() => {});
  }
};
// openModal() focuses its first field 40 ms after opening; typing before that races the focus move.
const modal = async (p, sel) => { await p.waitForSelector(sel); await p.waitForFunction(() => document.querySelector('#modal .mbox')?.contains(document.activeElement)); };
const reloadAfter = (p, fn) => Promise.all([p.waitForEvent('load'), fn()]);

// ---- anonymous visitor ----------------------------------------------------
const anon = await ctx();
await step('home renders for anonymous visitor', async () => {
  await anon.goto(BASE + '/');
  await anon.waitForSelector('.logo', { timeout: 10000 });
  await shot(anon, '01-home-anon');
});
await step('games catalogue + rules', async () => {
  await anon.goto(BASE + '/#hry');
  await anon.waitForSelector('.gm');
  assert(await anon.locator('.gm').count() >= 6, 'expected seeded games');
  await anon.locator('.gm summary').nth(1).click();
  await anon.waitForSelector('.gm[open] .rules');
  await shot(anon, '02-hry');
});
await step('anonymous cannot see admin controls', async () => {
  await anon.goto(BASE + '/#turnaje');
  await anon.waitForTimeout(300);
  assert(await anon.locator('#newT').count() === 0, 'new tournament button visible to anonymous');
});
await step('self-registration -> pending', async () => {
  await anon.goto(BASE + '/#profil');
  await anon.click('#regMe');
  await modal(anon, '#af');
  await anon.fill('#af [name=nick]', REG);
  await anon.click('#apick button[data-a="4"]');
  await anon.click('#aNext');
  await anon.fill('#af [name=email]', `${REG.toLowerCase()}@example.test`);
  await anon.fill('#af [name=pw]', 'regpass123');
  await anon.fill('#af [name=pw2]', 'regpass123');
  await reloadAfter(anon, () => anon.click('#af .s2 button.ablock'));
  await anon.waitForSelector('text=čeká na schválení');
  await shot(anon, '03-pending');
});

// ---- admin ------------------------------------------------------------------
const adm = await ctx();
await step('wrong password is refused', async () => {
  await adm.goto(BASE + '/#profil');
  await adm.click('#logMe');
  await modal(adm, '#af');
  await adm.click('#lgMode');                                 // the admin has no player: sign in by e-mail
  await adm.fill('#af [name=loginEmail]', ADMIN);
  await adm.fill('#af [name=pw]', 'definitely-wrong');
  await adm.click('#lgBtn');
  await adm.waitForFunction(() => /Špatná/.test(document.querySelector('#toast')?.textContent || ''));
});
await step('admin login', async () => {
  await adm.fill('#af [name=pw]', ADMIN_PW);
  await reloadAfter(adm, () => adm.click('#lgBtn'));
  await adm.waitForSelector('#logout');
});
await step('admin approves the pending registration', async () => {
  await adm.goto(BASE + '/#hraci');
  const row = adm.locator('.card', { hasText: 'Čekají na schválení' });
  await row.waitFor();
  await shot(adm, '04-pending-admin');
  await row.locator('div.row', { hasText: REG }).locator('[data-approve]').click();
  await adm.waitForSelector(`.pcard:has-text("${REG}")`);
});
await step('admin creates a player', async () => {
  await adm.click('#newP');
  await modal(adm, '#rf');
  await adm.fill('#rf [name=nick]', KUB);
  await adm.click('#gp button[data-a="12"]');
  await adm.click('#rf button.btn');
  await adm.waitForURL(/#hrac-/);
});
let claimUrl = '';
await step('admin issues a claim link', async () => {
  await adm.click('#claimP');
  await adm.waitForSelector('#clurl');
  claimUrl = await adm.inputValue('#clurl');
  assert(/#claim-[A-Za-z0-9_-]{20,}$/.test(claimUrl), 'claim url ' + claimUrl);
  claimUrl = claimUrl.replace(/^https?:\/\/[^/#]+/, BASE);   // links use DEFAULT_URI, the test browser uses BASE
  await adm.click('#clx');
});
await step('admin creates a tournament', async () => {
  await adm.goto(BASE + '/#turnaje');
  await adm.click('#newT');
  await modal(adm, '#tf');
  await adm.fill('#tf [name=name]', 'E2E ' + RUN);
  await adm.click(`#tf .chip[data-p]:has-text("${REG}")`);
  await adm.click(`#tf .chip[data-p]:has-text("${KUB}")`);
  await shot(adm, '05-new-tournament');
  await adm.click('#tf button.btn:has-text("Založit turnaj")');
  await adm.waitForURL(/#turnaj-/);
});
await step('live table: start clock', async () => {
  await adm.click('#goLive');
  await adm.waitForURL(/#zive/);
  await adm.waitForSelector('.pc');
  // Click like a mouse at the button's centre: a paused (half-transparent) timer once covered the play button.
  const press = async () => { const b = await adm.locator('.pbtn').boundingBox(); await adm.mouse.click(b.x + b.width / 2, b.y + b.height / 2); };
  await press();
  await adm.waitForSelector('#ltimer:not(.paused)', { timeout: 5000 });
  await adm.waitForFunction(() => { const a = document.querySelector('#ltimer')?.textContent; return new Promise(r => setTimeout(() => r(a !== document.querySelector('#ltimer')?.textContent), 1300)); });
  await press();                                              // pause
  await adm.waitForSelector('#ltimer.paused', { timeout: 5000 });
  await press();                                              // play again from the paused state
  await adm.waitForSelector('#ltimer:not(.paused)', { timeout: 5000 });
  await shot(adm, '06-live');
});
await step('live table: knockout + winner -> next game', async () => {
  await adm.locator('.xbtn:not(.undo):not(.ok)').first().click();
  await adm.click('#ef button.btn:not(.ghost)');              // knocked out
  await adm.waitForSelector('#ef');                            // winner popup opens by itself
  await adm.click('#ef button.btn:not(.ghost)');              // confirm winner
  await adm.waitForSelector('#ngy');
  await shot(adm, '07-next-game');
  await adm.click('#ngy');
  await adm.waitForFunction(() => /Hra 2 z/.test(document.querySelector('.sbh')?.textContent || ''));
});
await step('live table: time call', async () => {
  await adm.locator('button.tbtn').first().click();
  await adm.waitForSelector('.tov');
  await shot(adm, '08-time');
  await adm.click('[data-l=timeend]');
  await adm.waitForSelector('.tov', { state: 'detached' });
});
await step('finish tournament -> counts in stats', async () => {
  const id = await adm.evaluate(async () => (await (await claude.use('db')).doc('settings/main').get()).data().liveId);
  await adm.goto(BASE + '/#turnaj-' + id);
  await adm.click('#finish');
  await adm.waitForFunction(() => /ukončen/.test(document.querySelector('#toast')?.textContent || ''));
  await adm.goto(BASE + '/#statistiky');
  await adm.waitForSelector('.ltab');
  await shot(adm, '09-stats');
});
await step('jackpot payout', async () => {
  await adm.goto(BASE + '/#hry');
  await adm.click('#jWin');
  await adm.locator('#jf label.chip').first().click();
  await adm.click('#jf button.btn:not(.ghost)');
  await adm.waitForFunction(() => /vyhrává/.test(document.querySelector('#toast')?.textContent || ''));
});

await step('equal points: more bonuses ranks higher', async () => {
  const id = await adm.evaluate(async ([a, b]) => {
    const st = await (await fetch('/api/state')).json();
    const pid = n => st.docs.find(d => d.c === 'players' && d.data.nick === n).id;
    const games = st.docs.filter(d => d.c === 'games').slice(0, 2).map(d => d.id);
    const [pa, pb] = [pid(a), pid(b)];
    const t = (await wplay.cmd('CreateTournament', { name: 'Tie ' + a, date: '', gameIds: games, playerIds: [pa, pb], league: false, levelMin: 15, blinds: '10/20', buyIn: null, payout: [null, null, null] })).data.id;
    const rec = (p, g, points, bonus) => wplay.cmd('RecordGameResult', { tournamentId: t, playerId: p, gameId: g, points, bonus });
    await rec(pa, games[0], 1, 0); await rec(pb, games[0], 0, 1);   // 1 : 1 points, b has one bonus
    await rec(pa, games[1], 0, 0); await rec(pb, games[1], 1, 0);
    return t;
  }, [REG, KUB]);
  await adm.goto(BASE + '/#turnaj-' + id);
  const rank = n => adm.locator('tr', { hasText: n }).locator('.medal').first().textContent();
  await adm.waitForSelector(`tr:has-text("${KUB}") .medal`);
  assert((await rank(KUB)).trim() === '1' && (await rank(REG)).trim() === '2', `ranks ${await rank(KUB)} / ${await rank(REG)}`);
});

// ---- claimed player on a phone ----------------------------------------------
const phone = await ctx(390, 844);
await step('claim link: set e-mail + password', async () => {
  await phone.goto(claimUrl);
  await modal(phone, '#cf');
  await phone.fill('#cf [name=email]', `${KUB.toLowerCase()}@example.test`);
  await phone.fill('#cf [name=pw]', 'kubpass1234');
  await phone.fill('#cf [name=pw2]', 'kubpass1234');
  await reloadAfter(phone, () => phone.click('#cf button'));
  await phone.waitForSelector('#profEdit');
  await shot(phone, '10-claimed');
});
await step('claim link is single-use', async () => {
  const other = await ctx();
  await other.goto(claimUrl);
  await other.waitForFunction(() => /neplatný/.test(document.querySelector('#toast')?.textContent || ''));
  await other.context().close();
});
await step('player proposes a game and votes', async () => {
  await phone.click('#propNew');
  await modal(phone, '#pf');
  await phone.fill('#pf [name=name]', 'Hra ' + RUN);
  await phone.fill('#pf [name=rules]', 'Testovací hra.\n\n1. Krok jedna.');
  await phone.click('#pf button.btn:has-text("Odeslat")');
  await phone.waitForURL(/#hry/);
  const card = phone.locator('details.gm', { hasText: 'Hra ' + RUN });
  await card.locator('summary').click();
  await card.locator('[data-vote$="|1"]').click();
  await phone.waitForFunction(r => [...document.querySelectorAll('details.gm')].some(d => d.textContent.includes('Hra ' + r) && /ANO [1-9]/.test(d.textContent)), RUN);
  await shot(phone, '11-vote');
});
await step('player cannot open admin-only actions', async () => {
  await phone.goto(BASE + '/#turnaje');
  await phone.waitForTimeout(300);
  assert(await phone.locator('#newT').count() === 0, 'player sees new tournament button');
  const r = await phone.evaluate(async () => {
    try { await wplay.cmd('UpdateJackpotSettings', { fee: 1, start: 999999 }); return 'written'; }
    catch (e) { return e.code; }
  });
  assert(r === 'invalid_argument', 'player command UpdateJackpotSettings: ' + r);
});
await step('player changes the own password', async () => {
  await phone.goto(BASE + '/#profil');
  await phone.click('#pwChange');
  await modal(phone, '#cpf');
  await phone.fill('#cpf [name=cur]', 'kubpass1234');
  await phone.fill('#cpf [name=pw]', 'kubpass-changed');
  await phone.fill('#cpf [name=pw2]', 'kubpass-changed');
  await phone.click('#cpf button.btn:not(.ghost)');
  await phone.waitForFunction(() => /Heslo změněno/.test(document.querySelector('#toast')?.textContent || ''));
});
await step('forgotten password: e-mail link resets the password', async () => {
  const mailpit = process.env.MAILPIT_URL || 'http://mailpit:8025';
  const to = `${KUB.toLowerCase()}@example.test`;
  const other = await ctx();
  await other.goto(BASE + '/#profil');
  await other.click('#logMe');
  await modal(other, '#af');
  await other.click('#lgForgot');
  await modal(other, '#fgf');
  await other.fill('#fgf [name=email]', to);
  await other.click('#fgf button.btn:not(.ghost)');
  await other.waitForFunction(() => /poslali jsme/.test(document.querySelector('#toast')?.textContent || ''));
  let link = null;
  for (let i = 0; i < 20 && !link; i++) {
    const list = await (await fetch(`${mailpit}/api/v1/search?query=${encodeURIComponent('to:' + to)}`)).json();
    const msg = list.messages?.find(m => /nové heslo/.test(m.Subject));
    if (msg) link = (await (await fetch(`${mailpit}/api/v1/message/${msg.ID}`)).json()).Text.match(/https?:\/\/\S+#claim-[A-Za-z0-9_-]+/)?.[0];
    if (!link) await other.waitForTimeout(300);
  }
  assert(link, 'reset e-mail not found in Mailpit');
  await other.goto(link.replace(/^https?:\/\/[^/#]+/, BASE));
  await modal(other, '#cf');
  await other.fill('#cf [name=pw]', 'kubpass-new-1');
  await other.fill('#cf [name=pw2]', 'kubpass-new-1');
  await reloadAfter(other, () => other.click('#cf button'));
  await other.waitForSelector('#profEdit');
  await other.context().close();
});
await step('logout', async () => {
  await phone.goto(BASE + '/#profil');
  await reloadAfter(phone, () => phone.click('#logout'));
  await phone.goto(BASE + '/#profil');
  await phone.waitForSelector('#logMe');
});

await browser.close();
const unexpected = errors.filter(e => !/invalid_argument|status of 40[13]/.test(e));
if (unexpected.length) console.log('Unexpected browser errors:\n  ' + unexpected.join('\n  '));
console.log(failed || unexpected.length ? `E2E FAILED (${failed} steps)` : 'E2E PASSED');
process.exit(failed || unexpected.length ? 1 : 0);
