> **Original functional specification (2026-11-29).** Authoritative for behaviour; deliberate deviations
> are listed below. How it is implemented: [`DOMAIN.md`](DOMAIN.md) (model + command catalogue).
>
> **Deliberate deviations**
> 1. *First login sets a password for a passwordless player* → replaced by **admin-issued one-time claim
>    links** (anyone could otherwise take over a profile; owner decision).
> 2. *Firebase / third-party auth and database* → **self-hosted** Symfony auth + Postgres (owner: no third
>    parties). Passwords are hashed **server-side** (argon2id/bcrypt), never SHA-256 in a public collection;
>    the `emails` collection does not exist — e-mails live in the private `app_user` table.
> 3. *Self-registration* → the new player **waits for admin approval** (pending; owner decision).
> 4. *Offline / localStorage mode and the mobile prototype* (`openProto`, `.mobsim`) → **removed**.
> 5. *Writes as document merges from the browser* (`save(path, data, mode)`) → **intent commands**
>    (`POST /api/command/<Name>`) with every rule and server-owned value (seq, createdAt, jackpot fee
>    snapshot, payout amount, points bounds) enforced by the server.
> 6. *Live-table clock from each device's own clock* → **server clock** (devices apply the offset), so a
>    TV and phones agree.
> 7. *Password reset* (not in the spec) → added: "Zapomenuté heslo" e-mails a one-time link; admins can
>    also e-mail a claim link. Mail goes through the league mailbox `info@wplay.cz`.
> 8. *Login* → nickname from the list **or** e-mail ("Přihlásit se e-mailem"), because pending players
>    and an admin without a player are not in the list.
> 9. *Proposals* → at most 5 open proposals per player (abuse limit).
> 10. *Tie-break by bonuses as a per-tournament option (`tiebreakBonus`)* → **always on** (owner, 2026-11-30):
>     equal points are ranked by the number of bonuses, nothing else. The setting is gone; the stored
>     `tiebreakBonus` field of older tournaments is ignored. This also re-ranks ties in finished tournaments.

---

# Hrozen liga – funkční specifikace webu

Nov 29, 2026 · @Wantoo

## Přehled

Hrozen liga je web domácí pokerové ligy: eviduje turnaje, hráče a výsledky, počítá body, statistiky a výplaty a během večera slouží jako živý stůl s časovačem blindů. Jeden turnaj = večer s 5 hrami (variantami pokeru); v každé hře se hraje do vyřazení všech hráčů kromě vítěze.

| Položka | Současný stav |
|----|----|
| Technologie | Jeden soubor index.html (HTML + CSS + vanilla JS, bez frameworku a bez build kroku) |
| Soubory | index.html, av/a00–a19.webp (20 avatarů), img/auth.webp (obrázek přihlášení) |
| Písmo | Montserrat |
| Data | Dokumentová databáze se živými aktualizacemi (onSnapshot), API podobné Firestore |
| Routování | Hash: \#domu, \#zive, \#turnaje, \#turnaj-{id}, \#hraci, \#hrac-{id}, \#statistiky, \#hry, \#profil |
| Stav | Globální objekt S (players, games, tours, settings, jack, votes, props); při změně dat se stránka překreslí |
| Zápis | Helper save(path, data, mode) s režimy merge / set / del, zápisy do stejného dokumentu jdou v pořadí za sebou |

Navigace: Živý stůl · Turnaje · Hráči · Statistiky · Hry a jackpot · ikona profilu. Logo vede na úvodní stránku. U položky Živý stůl svítí tečka, když právě běží turnaj.

## Role a přihlášení

Web mají tři role. Veřejný náhled je bez přihlášení.

| Role | Co může |
|----|----|
| Návštěvník | Vidí vše (výsledky, statistiky, pravidla, živý stůl), nic nemění |
| Hráč (přihlášený) | Upravuje svůj profil (nick, avatar), hlasuje o nových hrách jen za sebe, navrhuje vlastní hry a upravuje své návrhy |
| Admin | Zakládá a maže turnaje, řídí živý stůl, zadává a opravuje výsledky, spravuje hráče, hry, jackpot a nastavení, vidí e-maily hráčů |

**Přihlášení** (okno ve dvou panelech, vlevo ilustrace, na mobilu skrytá):

1.  Přihlášení = výběr nicku + heslo.

2.  Existující hráč bez hesla si při prvním přihlášení nastaví e-mail a heslo a účet se spáruje s hráčem.

3.  Registrace je jen pro nové hráče a má 2 kroky: (1) nick + avatar z 20 obrázků, (2) e-mail + heslo. Obě okna mají stejnou velikost.

Heslo se dnes ukládá jako SHA-256(salt + heslo) do emails/{uid}. Pro vlastní hosting doporučuji nahradit to hotovou autentizací (např. Firebase Auth) a hesla v databázi vůbec nedržet.

## Datový model

Data jsou v 8 kolekcích. Vše je veřejně čitelné kromě emails.

| Kolekce / dokument | Pole | Zápis |
|----|----|----|
| players/{id} | nick, avatar (0–19), hidden, uid (párování s účtem), hasPw | admin; hráč svůj profil |
| games/{id} | name, order, bonus (název bonusu), rules (text pravidel), novinka, author | admin |
| tournaments/{id} | name, date, seq, createdAt, status (planned / live / done), league (počítat do ligy), playerIds\[\], gameIds\[\], levelMin, blinds (řetězec „10/20, 20/40, …“), buyIn, payout\[3\], jackpotFee, tiebreakBonus, scores{hráč:{hra:body}}, bonus{hráč:{hra:počet}}, live{…} | admin |
| tournaments.live | gameIndex, level, running, startedAt, remaining, times{hráč:počet}, timeout{p, until, resume} | admin |
| settings/main | liveId (právě hraný turnaj), jackpotFee, jackpotStart, paySplit2\[3\], payouts | admin |
| jackpot/{id} | pid, tid, amount, ts (výplaty jackpotu) | admin |
| votes/{uid} | pid, v{hra: 1 = ano, 0 = ne} | každý jen svůj dokument |
| proposals/{id} | name, bonus, rules, by, uid, ts (návrhy her) | přihlášený hráč |
| emails/{uid} | playerId, email, salt, pwHash | admin a vlastník účtu |

Smazaný hráč se jen skryje (hidden), aby zůstala historie výsledků.

## Úvodní stránka

Úvodní stránka shrnuje vybranou sezónu, kterou nahoru přepíná výběr roku (rozbalovací seznam let + „Všechna léta“; volba se pamatuje v prohlížeči a platí i pro Hráče a Statistiky).

1.  Nadpis, podtitul „All in or nothing“, výběr roku a řádek „sezóna · počet odehraných turnajů · počet hráčů“.

2.  Pokud právě běží turnaj, červená karta ŽIVĚ s odkazem na živý stůl.

3.  Tři karty: Hráč sezóny (nejvyšší úspěšnost), Král bodů (nejvíc bodů), Poslední turnaj (název + vítěz).

4.  Pořadí sezóny: tabulka TOP 8, pod ní odkaz „Všechny statistiky →“.

5.  Poslední turnaj: tabulka výsledků podle her + odkaz na detail.

6.  Hráči: karty v mřížce (na mobilu slider po jednom hráči) + odkaz „Všichni hráči →“.

Sekce odděluje mezera 100 px, linka a dalších 100 px.

## Živý stůl

Živý stůl je obrazovka, která běží během večera na televizi nebo notebooku: časovač, blindy, hráči a průběžné pořadí. Stav se synchronizuje přes databázi, takže ho všichni vidí živě na svých zařízeních.

**Obsah obrazovky**

- Hlavička: název turnaje, „Hra X z Y“ a řada her večera (dohrané s fajfkou, aktuální zvýrazněná). Na mobilu se hry zkracují (KL, PR, KI…).

- Název aktuální hry, odpočet levelu s pruhem průběhu (poslední minuta zvýrazněná) a tlačítko pauzy.

- Aktuální blindy, číslo levelu a další level.

- Karty hráčů: avatar, jméno, stav (ve hře / vyřazen · X b. / vítěz hry). Na mobilu se swipuje po jednom hráči.

- Postranní panel: průběžné pořadí turnaje s body, stav jackpotu, bank a výplaty.

- Režim celé obrazovky (kulatá ikona).

**Průběh hry (admin)**

1.  Časovač se spouští a pauzuje. Level se po uplynutí délky levelu (levelMin) sám posune na další blindy; na posledním levelu zůstane.

2.  Křížek u hráče otevře okno „Vyřadit ze hry“ s předvyplněnými body (počet už vyřazených hráčů, lze upravit +/−) a volbou bonusu (Ano/Ne + počet).

3.  Když zbude jeden hráč, rovnou se nabídne potvrzení vítěze (body = počet hráčů − 1).

4.  Po vítězi okno „Hra dohraná“ nabídne další hru (blindy se vrátí na 1. level a čas stojí). Po poslední hře nabídne „Ukončit turnaj“: turnaj dostane stav done a začne se počítat do statistik.

5.  Šipka u vyřazeného hráče ho vrátí do hry a smaže jeho body i bonus za tuto hru.

6.  **Time:** každý hráč má v jedné hře 2× time. Zastaví čas a na celou obrazovku ukáže odpočet 30 s s avatarem; po skončení (nebo tlačítkem „Rozhodnuto“) čas pokračuje.

**Když žádný turnaj neběží:** zobrazí se prázdný stůl s 50% průhledností a karta s posledním nedohraným turnajem, kterou admin spustí tlačítkem „Zahájit turnaj“. Ikona oka zapne demo: náhled s hráči z posledního turnaje, který běží jen lokálně a nic neukládá.

## Turnaje

Stránka Turnaje je seznam všech turnajů; zakládání a úpravy jsou jen pro admina.

**Seznam**

- Řádek: název, datum, stav (naplánovaný / živě / dohraný), počet hráčů, vítěz, ikona čisté postupky. Na mobilu je řádek na dva řádky.

- Klik na řádek ho rozbalí přímo v seznamu: tabulka výsledků, výplatní listina a odkaz na detail.

- U nedohraného turnaje tlačítko „Zahájit živě“.

- Menu ⋯: Zahájit živě · Nastavení · Upravit výsledky · Smazat (se závěrečným potvrzením). Nastavení funguje i u dohraných turnajů.

**Založení turnaje (okno)**

1.  Název a datum (dnes).

2.  Hry večera: výběr čipů s čísly pořadí; předvyplní se hry z minulého turnaje. Novinky jsou v nabídce, až když je schválí hlasování.

3.  Přítomní hráči (čipy s avatary).

4.  Délka levelu v minutách (výchozí 15) a blindy jako text oddělený čárkami (výchozí 10/20 … 2000/4000, nebo jako minule).

5.  Vklad 1000 nebo 500 Kč a přepínač rozdělení banku Automaticky / Vlastní.

6.  Výplatní listina: 1. místo, 2. místo, Výhra za hru (výpočet v sekci Výpočty).

7.  Zaškrtávací pole „Počítat do ligy“.

**Detail turnaje** je jen pro čtení: tabulka bodů hráč × hra s bonusy, celkové pořadí a výplatní listina se jmény vítězů. Úpravy jsou v oknech: **Nastavení** (název, datum, level, blindy, vklad, výplaty, liga) a **Upravit výsledky** (body a bonusy pro každého hráče a hru).

Pokud jde do živého režimu jiný turnaj, dřívější živý turnaj se vrátí do stavu naplánovaný.

## Hráči a profil hráče

Stránka Hráči ukazuje karty hráčů seřazené podle úspěšnosti ve vybrané sezóně. Admin tu přidává hráče tlačítkem „+ Nový hráč“.

**Karta hráče:** pořadí, odznaky (kulaté ikony s tooltipem), avatar, nick, úspěšnost v %, počet turnajů, výher a umístění na bedně. Hráč bez ligového turnaje má text „Zatím bez ligového turnaje“.

**Odznaky** (počítají se za sezónu):

| Odznak | Kdo ho dostane |
|----|----|
| Hráč sezóny | 1\. v pořadí (nejvyšší úspěšnost) |
| Král bodů | Nejvíc bodů |
| Železný muž | Nejvíc odehraných turnajů |
| Bonusový král | Nejvíc bonusů |
| Věčně druhý | Nejvíc druhých míst (alespoň 2) |
| Kat stolu | Nejvíc bonusů „Vyřazení“ |
| Specialista – hra / Lovec | Nejvyšší úspěšnost v dané hře (min. 3 odehraná kola) |
| Čistá postupka | Vyhrál jackpot |
| Série výher (s číslem) | Alespoň 2 výhry turnaje po sobě |

**Detail hráče:** avatar, nick, umístění v sezóně (adminovi i e-mail), odznaky s popisem, čísla (úspěšnost, turnaje, výhry, bedna, vyhrané hry, Ø bodů, bonusy), úspěšnost podle her (pruhy), vzájemné souboje (kdo skončil v turnaji výš, když hráli oba), bonusy podle typu a tabulka „Turnaj po turnaji“. „Upravit profil“ vidí admin a hráč sám u sebe.

## Statistiky

Statistiky počítají jen dohrané ligové turnaje ve vybrané sezóně. Sekce jdou v tomto pořadí:

1.  **Celkové pořadí**: tabulka všech hráčů (úspěšnost s pruhem, turnaje, výhry, bedna, body); u medailistů kulatá medaile.

2.  **Rekordy** (karty „číslo + hráč“): Nejlepší večer (% bodů v jednom turnaji), Nejvíc výher, Železný muž, Nejvíc vyhraných her, Bonusový král, Nejvíc druhých míst.

3.  **Specialisté na hry**: pro každou hru hráč s nejvyšší úspěšností (min. 3 odehraná kola), procenta a počet výher; na PC 3 karty na řádek, jméno vedle čísla.

4.  **Bonusy**: tabulka hráč × typ bonusu + Celkem + Na turnaj. Sloupce mají zkratky her (KL, DO, PR…) a plný název hry i bonusu je v tooltipu, takže tabulka nikdy neroluje do strany. Na mobilu karty se zkratkami.

5.  **Stupně vítězů**: karta za každý turnaj s prvními třemi místy.

Tooltipy jsou jeden globální prvek s pevnou pozicí (#gtip), aby se neořízly uvnitř karet. Na mobilu se ukazují klepnutím.

## Hry a jackpot

Stránka má nahoře jackpot, pod ním schválené hry a pod čarou návrhy her, o kterých se hlasuje.

**Jackpot za čistou postupku**

- Každý hráč přidá s každým novým turnajem příspěvek (výchozí 50 Kč, nastavitelné). Turnaj si výši příspěvku uloží při založení.

- Stav = počáteční stav + příspěvky všech turnajů − výplaty.

- Admin: „Padla čistá postupka!“ = výběr hráče a turnaje, vyplatí se celý aktuální jackpot. „Nastavení“ = příspěvek, počáteční stav, seznam výplat s možností smazat (peníze se vrátí do banku).

- Zobrazení: aktuální částka, kdo naposledy vybral, historie banku (3 poslední řádky + „Zobrazit vše“). Výherce dostane odznak a u turnaje se objeví ikona.

**Typy her**

- Každá hra je rozbalovací karta: název, štítek Novinka, název bonusu, kolikrát byla odehrána, kdo ji navrhl.

- Uvnitř jsou naformátovaná pravidla a u některých her animovaná ukázka (Double, Odhalená, Výměna, Předkrm, Mrtvá karta) s ovládáním předchozí / další / tečky / přehrát.

- Admin přidává a upravuje hry stejným editorem, jaký mají hráči pro návrhy.

**Formát textu pravidel** (prostý text, formátuje ho funkce fmtRules):

| Zápis                   | Zobrazí se jako                            |
|-------------------------|--------------------------------------------|
| Název = … (první řádek) | úvodní věta                                |
| 1., 2. …                | kroky se zlatými kroužky                   |
| → … nebo Popisek: …     | žlutý tučný kurzívní řádek se zlatou čárou |
| ! …                     | červený box (zákaz, varování)              |
| \+ …                    | zelený box (výhoda)                        |
| Bonus „Název“: …        | zlatý jednořádkový box přes celou šířku    |

Odstavce odděluje prázdný řádek.

**Novinky a hlasování**

- O hrách se štítkem Novinka a o návrzích hlasují hráči tlačítky Ano/Ne. Avatary hlasujících se ukazují na lince ano/ne. Každý hlasuje jen za sebe a druhým klikem hlas zruší.

- Schváleno = ano od většiny aktivních hráčů (⌊N/2⌋ + 1), zamítnuto = stejně mnoho ne.

- Schválený návrh se automaticky přesune mezi hry (stále se štítkem Novinka) a dá se vybrat do turnaje. Zamítnuté návrhy vidí jen admin.

## Profil uživatele a návrh vlastní hry

Ikona profilu v navigaci vede nepřihlášeného na přihlášení. Přihlášeného vede na stránku \#profil a v navigaci místo ikony ukazuje jen jeho avatar.

- **Profil:** změna nicku a avataru (výběr z 20 obrázků, po najetí myší se obrázek zvětší), seznam vlastních návrhů her se stavem hlasování.

- **Navrhnout vlastní hru:** okno s názvem hry, textem pravidel a samostatnými poli pro název bonusu a jeho popis. Panel nástrojů má tlačítka Krok (číslovaný krok) a Zvýraznění (→ řádek). Pod formulářem je živý náhled ve stejném formátu jako pravidla.

- Po uložení návrh jde do proposals a hned se o něm hlasuje. Autor svůj návrh může upravit, dokud není schválený.

- Modální okna se nezavřou, když tažení při označování textu skončí mimo okno.

## Výpočty

Všechny výpočty běží v prohlížeči z uložených bodů. Do databáze se ukládají jen body a bonusy za jednotlivé hry.

| Veličina | Pravidlo |
|----|----|
| Body za hru | Počet hráčů vyřazených před tebou: první vyřazený 0, vítěz n − 1 (n = počet hráčů turnaje). Admin může body ručně upravit. |
| Maximum za hru | n − 1; hra bez zápisu se do maxima nepočítá |
| Pořadí v turnaji | Podle součtu bodů; při shodě rozhoduje počet bonusů, při shodě i v bonusech sdílené místo. *(Doplněno vlastníkem 2026-11-30: platí vždy, volba tiebreakBonus zrušena.)* |
| Úspěšnost | Body / maximum všech odehraných her × 100 %. Hlavní kritérium ligy; při shodě rozhoduje počet výher turnajů. |
| Výhra / bedna | 1\. místo / 1.–3. místo v turnaji |
| Vyhraná hra | Body = n − 1 |
| Bonusy | Počet za hráče a hru; typ bonusu se bere z názvu bonusu hry |
| Ligové statistiky | Jen turnaje se stavem done, league ≠ false a ve vybraném roce; skrytí hráči se nezobrazují |

**Výplaty**

- Bank = vklad × počet hráčů.

- Automatický klíč: 43,3 % (1. místo) / 21,7 % (2. místo) / 35 % (výhry her). První dvě částky se zaokrouhlí na 50 Kč.

- Výhra za hru = 35 % banku / počet her, zaokrouhleno dolů na 10 Kč; zbytek jde k 1. místu.

- Příklad: 6 hráčů × 1000 Kč → 2600 / 1300 / 420 Kč za každou z 5 her.

- Režim Vlastní: procenta lze přepsat a poslední použitá vlastní procenta se uloží do nastavení.

- Ruční úprava částky za 1. nebo 2. místo přepočítá výhru za hru ze zbytku banku. Krok částek je 10 Kč. Pokud se rozdělení nerovná banku, zobrazí se „Zbývá z banku“.

## Mobilní verze

Mobilní verze se zapíná pod šířkou 760 px (@media (max-width:760px)) a nemá žádné vodorovné rolování stránky.

| Část | Na mobilu |
|----|----|
| Navigace | Burger menu, profil jako avatar vpravo |
| Tabulky výsledků | Karty hráčů se zkratkami her (KL, PR, KI…), hlavička karty podbarvená rgba(151,167,175,.15) |
| Seznam turnajů | Každý turnaj na dvou řádcích, rozbalení funguje stejně |
| Hráči (úvod i stránka Hráči) | Karta přes celou šířku, swipe po jednom |
| Živý stůl | Na střed, hráči swipe po jednom, zkratky her, kulatá ikona celé obrazovky |
| Výplatní listina | 3 sloupce |
| Rekordy a specialisté | Řádek „číslo + hráč“ |
| Bonusy, historie banku | Karty se zkratkami |
| Hry | Souhrn hry na 2 řádcích |
| Přihlášení | Bez ilustrace, větší avatary |
| Popisné texty | 13 px |
| Tooltipy | Klepnutím |

V kódu je i prototyp mobilu pro PC (openProto, třída .mobsim, CSS pravidla zdvojená s prefixem .mobsim). Tlačítko pro něj je skryté, pro produkci se dá celý smazat i s pravidly .mobsim.

## Offline režim a vlastní hosting

Stažený ZIP běží v offline režimu, který je jen náhled. Pro ostrý provoz je potřeba nahradit databázi a přihlášení.

**Offline režim (jak je to teď):** když stránka neběží v Claude, první \<script\> v index.html vytvoří náhradní window.claude:

- Data jsou snapshot z 29. 11. 2026 (11 turnajů, 10 hráčů, 10 her, nastavení), bez e-mailů, hlasů a návrhů.

- Změny se ukládají do localStorage (klíč hrozen-liga-offline). Lišta nahoře má tlačítko „Obnovit výchozí data“.

- Uživatel je vždy admin.

**Co aplikace od databáze potřebuje** (stačí tohle rozhraní implementovat nad Firebase / Supabase a vše ostatní zůstane):

| Volání | Význam |
|----|----|
| claude.use('db') | Vrátí objekt s doc(path) a collection(name) |
| doc(path).get() | { exists, data() } |
| doc(path).set(data) / .update(data) / .delete() | Zápis; update = hluboký merge |
| doc(path).onSnapshot(fn) | Živé sledování dokumentu (settings/main) |
| collection(name).onSnapshot(fn) | Živé sledování kolekce, { docs: \[{ id, data() }\] } |
| claude.use('user') | isOwner(), canEdit(), can('data.write'), id() – určuje admina a ID uživatele |

**Doporučený postup:**

1.  Vytvořit projekt ve Firebase (Firestore + Authentication s e-mailem a heslem).

2.  Napsat malou vrstvu window.claude nad Firestore podle tabulky. Vzorem je offline blok na začátku index.html.

3.  Přihlášení převést na Firebase Auth, řešit adminy přes seznam UID nebo custom claims a odstranit vlastní hashování hesel v emails.

4.  Nastavit bezpečnostní pravidla podle sloupce Zápis v Datovém modelu.

5.  Naimportovat data ze snapshotu (window.claude offline blok obsahuje JSON).

6.  Nasadit statické soubory (Firebase Hosting, Netlify, Vercel…). Potřeba je HTTPS, kvůli crypto.subtle a celé obrazovce.

Otevřené otázky: doména webu a kdo bude admin.
