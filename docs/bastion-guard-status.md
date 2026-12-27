## 2026-12-27 — A Vision Express kupon folytonossága

A v2 partnerjegyzék önálló módosítása mellett a v1 hálózati gyorsítótár eredeti ellenőrzési ideje és kétórás lejárata megmarad. A teljes policy a frissítés írási védelmében továbbra is szerepel. A hálózati jog visszavonása azonnal elrejti az érintett kupont. A v2 jogosultság megszűnése lezárja az új olvasót.

## 2026-12-27 — Impact Shop, v2 kuponkatalógus

A három védett kuponolvasó lenyomata a helyi jelöltet követi. A v2 olvasás zárt. [Kiadási és visszaállítási feltételek](protected-change-records/2026-11-17-shopping-coupons.md).

## 2026-12-27 — Civil Admin #2524 zárt beszámolócsomag

A #2524 egyfájlos zárt kiadás a #378 profil elődjét őrzi. [Kiadási és visszaállítási rekord](protected-change-records/2026-12-27-civil-report-closed.md).

## 2026-12-27 — Civil Admin privát profilpiszkozat

A meglévő egyfájlos kiadás saját előddel, zárt sémalépéssel és külön kapcsolóval készül. [Kiadási és visszaállítási rekord](protected-change-records/2026-12-27-civil-profile-pilot.md).

## 2026-12-26 — Civil Admin kétfiókos kérelmezés

A két fiókhoz kötött GET és POST a meglévő egyfájlos kiadási útját használja. A [védett változási rekord](protected-change-records/2026-12-24-civil-admin-representation-pilot.md) tartalmazza a célpróbát és a visszaállítást.

## 2026-12-23 — #2524 zárt vállalati W3 előkép

A három szintetikus vállalati modul a meglévő egyfájlos Civil Admin Bástya-úton épül be. Az exact #374 előd, a célzott W3 wire és a visszaállítás a [védett változási rekordban](protected-change-records/2026-12-23-civil-admin-w3-company-closed.md) szerepel.

## 2026-12-22 — Civil Admin W2 anonim kivonat

A W2 elkülönített MU forrás-előkép és a W1 előd két pontos lenyomata a [védett változási rekordban](protected-change-records/2026-12-22-civil-admin-w2.md) található. Az ellenőrzés a jóváhagyási revíziót, az anonim mezőket és a visszavonás utáni zárást fedi. Az új natív fájl- és adatbázis-visszaállítást a külön próbában kell visszaolvasni.

## 2026-12-22 — Civil Admin privát beszámoló W1

A két W1 riportmodul a meglévő, egyfájlos Civil Admin Bástya-utat használja. A 66 natív WP és 19 összevont ellenőrzés, az exact MU-rollback és a szintetikus DB-visszaállítás igazolt. [Védett változási rekord](protected-change-records/2026-12-22-civil-admin-w1.md).

## 2026-12-21 — Civil Admin privát beszámoló W0

Érintett védett dokumentum a `docs/bastion-guard-status.md`. A bejegyzés a forrás-Draft ellenőrzési nyugtája.

A #2524 öt új forrásmodulja a meglévő összeállítóval kerül az egyetlen telepíthető \`wp-content/mu-plugins/sharity-ngo-admin.php\` fájlba. A fájl korábbi staging SHA-256 lenyomata \`94b62744922baffa27fd71e5b03f362d7189c4c5c5aa92d8d5234b936b251354\`, a jelölté \`f625ba4f269603b641c34eeafc51362e9068fcd9cb6956f3f366f275b78d9d99\`. A meglévő egyfájlos Bástya-eljárást használtuk az elkülönített próbán. A #369 Payment-fájl \`d668a2ea8fbc8eb6805e453bc028fc265011b5191baba4e1b15efee7bf851ef2\` lenyomata egyezett.

### Smoke

A natív szintetikus A/B próba saját hozzáférésre 200-at, idegen beszámolóra 404-et, visszavont munkamenetre és önálló WordPress-adminra 401-et adott. Az eredeti képviseleti ellenőrzés idegen szervezetnél 403-at adott. A W0-műveletek 21/21 ellenőrzése sikerült, a külön adatbázis-kapcsolat a 3. verziójú beküldött tesztesetet olvasta vissza. Küldés és külső hálózati hívás nem történt.

### Rollback

A pilot opció zárása után az ellenőrzés nyolc eredeti útvonalat és nulla riporterőforrást talált. A Bástya a jelölt SHA-ról a saját mentésből pontosan visszaállította az eredeti MU-fájlt. Az adatbázis-import és a 22 tábla 167 rendezett szintetikus sorának visszaolvasása sikerült. A sémaellenőrzés 21 táblán karakterkészlet- vagy oszlopdefiníciós eltérést jelzett, ezért a DB-visszaállítás elfogadása függőben van. Az eldobható tesztkörnyezet lezárult.

## 2026-12-15 — Sharity partnerprogramok feltételei

Az additív `impactshop-program-terms.php` a meglévő, egy fájlra korlátozott Bástya-utat használja. Az eredeti fizikai hiány, a saját manifest és lenyomat, a PHP-lint és a `0444` mód része a célzott elfogadásnak. Az egyetlen opció visszaállítását a fájl-visszaállítástól függetlenül a saját fizikai utólenyomat védi. [Kiadási és visszaállítási rekord](protected-change-records/2026-12-15-shopping-program-terms.md).

## 2026-12-15 — Civil Admin egyfájlos kiadás

A meglévő WordPress MU-belépő tartalmazza a #325 csomagot. A Bástya az egy fájl lenyomatát követi. Stagingen a betöltő előképe menthető és visszaállítható. Az éles előkép a fájl fizikai hiánya. [Kiadási és visszaállítási rekord](protected-change-records/2026-12-15-ngo-admin-one-file.md).

## 2026-12-15 — Sharity ChatKit WordPress-indító

Az új `sharity-help-chat-launcher.php` az `app.sharity.hu` frontend `wp_footer` hookján fut. A `sharity_help_chat_launcher_enabled` opció alapból kikapcsolt. Engedélyezve is csak kifejezett nyitáskor tölti be a három rögzített Sharity-keretcím egyikét, `credentialless` és `no-referrer` beállítással. Támogatás hiányában az eredeti felület és CTA érhető el. A WordPress-munkamenet és az oldal kérésadatai nem kerülnek a keretbe.

A helyi PHP-lint, a célteszt és a kódfájlok független felülvizsgálata kész. Az esetleges kiadás a meglévő egyfájlos Bástya-utat használja az exact előképpel, saját manifesttel, lenyomattal, PHP-linttel és `0444` móddal. [Preview-ellenőrzőlista és visszaállítás](protected-change-records/2026-12-15-sharity-help-chat-launcher.md).

## 2026-12-09 — Profil becenév írászár

A staging rollback/újrakiadás alatt az elkülönített írászár és a
safe-disable=1 végig megmaradt. Az éles webes betöltést a fence saját,
cookie nélküli natív AJAX-nyugtája igazolhatja a pontos Bástya readback
mellett; a forrás és a telepített állapot külön bizonyíték.

Új exact MU-fájl owner-, protected- és SHA-256-bejegyzéssel; a guard
mechanizmusa és a közös kapcsoló változatlan. A [műveleti rekord](protected-change-records/2026-12-09-profile-nickname-write-fence.md) írja le a külön telepítést és a Profil rollbackje alatti megőrzést.

## 2026-12-06 — Civil Admin profilközzététel, helyi forrás

A dedikált staging publikációs modul a Bástya meglévő exact-file útját használja. Az új `profile-publication.php` megelőzi a `profile.php` és a betöltő kiadását. A modul alapállapota OFF, a közzétett vetület elkülönített táblába kerül. Rollbackkor kapcsoló OFF, majd a betöltő áll vissza először. A táblát meg kell őrizni. A staging kiadás, a kapcsolók és az API/kártya/iframe smoke eredménye itt még nyitott. [Pontos scope és ellenőrzés](sharity-ngo-admin-representation.md#staging-profilközzététel)

## 2026-12-13 — Sharity Agent friss fiktív linkje

A rövid életű REST mérő két fiktív kérésre korlátozódik. Az exact-file Bástya ellenőrzi az absent előállapotot, a SHA/0444/lint egyezést és a fizikai visszaállítást. A #339 éles opciója a próba előfeltételeként hiányzik. [Mérési és rollback-rekord](protected-change-records/2026-12-13-sharity-rest-issuer-proof.md).

## 2026-12-12 — Natív HTTPS navigációs próba

Az új staging-only MU mérő legfeljebb 600 másodpercig ad belső bool-nyugtát. A meglévő exact-file Bástya védi az absent előállapotot, SHA/0444/lint visszaolvasást és a hiányra visszaállítást. A közös guard és a forgalmi kód változatlan. [Próba és visszaállítás](protected-change-records/2026-12-12-sharity-native-navigation-probe.md).

## 2026-12-12 — Sharity Business Agent vendéglink

Egy új MU fájl, alapból OFF. A meglévő affiliate runtime és a Bástya közös forrása/jegyzéke érintetlen. Az új fájl kiadási védelme a meglévő exact-file út: absent előállapot, saját SHA és manifest, PHP lint, 0444 readback, szükség esetén hash-kötött visszaút az eredeti hiányra. A staging/prod művelet külön engedélyezendő. Részletek: [Vision Express vendéglink](protected-change-records/2026-12-12-sharity-guest-visionexpress.md).

## 2026-12-04 — Civil Admin staging profilpiszkozat

A staging próbához az új `wp-content/mu-plugins/sharity-ngo-admin/profile.php` a meglévő Bástya egyfájlos útjára kerül. Az első kiadás az új fájlnál hiányt, a betöltőnél a visszaolvasott előző hash-t várja. Visszaállításkor a betöltő kerül vissza előbb. A verziózott piszkozat tábla visszaállításkor megmarad. A kiadott állapotot a release ID, a fájlhash és az OFF HTTPS-visszaolvasás igazolja a tényleges staging művelet után.

## 2026-11-19 — TT megerősített vásárlás, OFF forrásjelölt

Saját `feat/impactshop-tt-outbound-20261119` ág: fix VidaXL merchant link, TT POST a meglévő owner/NGO/UUID/COMMIT útban, immutable snapshot és frozen jóváhagyott retention; nincs új tábla/writer vagy aktiválás. Két egymást követő független tervaudit lezárult; WP kódreview két P2-je javítva és célzottan visszaellenőrizve (COMMIT fault célzása, cache-t megkerülő aktuális kapcsoló/review). PHP-lint, régi Dognet/CJ +60 TT eset,368 osztály-,178 TT-feed és232 baseline sikeres; affiliate Bástya és teljes hashleltár0drift/6negatív PASS. Csak a saját két runtime digest/checksum frissül. Valódi SQL NOT RUN, új DB/fullbuild a kb.19/20GB Air/Mini kapacitás mellett nem indult; nincs cleanup, remoteírás, credential-elhelyezés vagy provideraktiválás. Web pár célzottan tesztelt, külön review lezárva. Részletes fájl-, kiadás-, rollback- és UI-lista: `docs/protected-change-records/2026-11-17-tradetracker-coupon-reader.md` R2. DOCSYNC csak forrásjelölt, központi acceptance változatlan.

## 2026-11-17 — Partner pénzügyi adapter célzott forrásvédelme

Új `impactshop-partner-finance.php`, meglévő B aláírt collector handlerhez és rögzített tranzakciótulajdonoshoz kötve. A betöltés csak regisztrál, HTTP-writer nincs, DDL kizárólag explicit CLI-n és pénzügyi tranzakción kívül. A 39 pure és 55 valódi MariaDB-ellenőrzés része az unsigned művelet elutasítása, pontos számla/deviza/scope, változatlan eredeti NGO-kötés, közös cash-rész ütközése, immutable revízió és részleges séma zárt állapota. Két valódi folyamatból egy alkalmazott/egy előállapot-konfliktus; késői DB-triggerhiba az összes claim/jogosultság/vetület írását visszagörgette. Ezek szintetikus helyi forrásbizonyítékok, nem éles banki elfogadás.

A változatlan affiliate-runtime/boot meglévő Bástya-checkje sikeres. Az új writer egyetlen útja/saját hash-e, a config saját hash-e és a két külső checksum követi a meglévő leltárt; nincs más fájl újrahash-elése. Nincs új guardmodell, release-rendszer vagy CI. A pontos fájlra korlátozott meglévő release backup/CAS/visszaolvasás/0444 utat használ; telepítés még nem történt. A pénzügyi adatok visszaállítása naplótörlés helyett engedélyezés OFF + kompatibilis előre javítás. Scope és ellenőrzés: `docs/partner-reconciliation-job.md`.

## 2026-11-13 — JYSK többeszközös profilkapcsolat

Egy meglévő protected bridge saját grantkötéssel, explicit hozzáadó authsémával,
azonos subject-zárral; reward ABI/mapping megmarad. PHP301/private19/results19,
izolált MariaDB10.11.19 + target wpdb session61 sikeres, három authtábla
izolált dump/restore checksum-egyezés igazolt. Még nincs kiadás/aktiválás.
Scope, rollback és kézi UI: docs/protected-change-records/2026-11-13-jysk-profile-persistence.md.
Csak a bridge saját leltárhash-e és külső checksum frissül; guardmodell változatlan.

## 2026-11-12 22:00 Budapest — Watchdog megfigyelés aktivált, részleges éles elfogadás

PR278 merge `e4357f11`: az öt ellenőrzött MU-fájl exact-file CAS-kiadása és az explicit megfigyelésitábla-migráció megtörtént. A manager és a jutalmazási argumentumok változatlanok. A két monitor-konstans pontos konfiguráció-mentés/CAS/lint után aktív; a 12 producer-hook és 25 telepített forráskötés runtime-ellenőrzött. A három új pontforrás bizonyított lefedettségi kezdete 21:57:14 Budapest; a 22:00-s természetes központi futás valódi ponteseményt kanonikus jóváírással egyeztetett. Időzített/API forrás aktuálisan idle_verified, naplózási lefedettségi rés nincs. Ez nem UI- vagy p95-elfogadás.

Központi runtime: ai-agent Mini generáció17 / `34cf14d8`, ötperces ciklus; friss természetes heartbeat ACK. A webes p95 és a recorder p95≤5ms még nincs megfelelő természetes mintával elfogadva. VB szavazatfogadó, JYSK néhány üzleti/bizonylati ügy és folyamatos profil-session továbbra is külön nyitott; teljes rendszer-PASS nincs. A Mini ismét 20 GiB alatti szabad helye valódi kapacitási kockázat. Nincs tesztjutalom, replay vagy auth-kivétel. Scope, mentés és rollback: [változásrekord](protected-change-records/2026-11-12-reward-observations.md). Secretary: `wrk-watchdog-rewards-20261112`.

## 2026-11-12 — Default-off pontjutalom-megfigyelés

Új helper pontos védett út és identity_and_points smoke-hozzárendelés; a meglévő védelmek változatlanok. A három éles preimage-egyező producer minimális before/after hívása és saját helper/config digest frissül; nincs manager/retirement vagy más forrás újrahash-elés. A leltár forrásállapot, nem éles telepítés. Protokollstub +16 producer parity sikeres; izolált valódi MariaDB helper/exporter/index/32 párhuzamos próba sikeres.15ms saját statement-limit védi a recorder-sorzárat; éles UI/terhelés és tartós hibafolyam bizonyítása függő. Scope/rollback: docs/protected-change-records/2026-11-12-reward-observations.md.

Opcionális operátori konstans a már létező, tulajdonoshoz kötött loghoz; 6 izolált log-célteszt sikeres. A webes naplózás és az új bájtok visszaolvasásának bizonyítása még függő; nincs új journal vagy tárhelyírás.

## 2026-11-09 — Profil: régi Elementor fejléc

Meglévő profil-UI adapter és változatlan protected modell. Csak saját pluginhash/checksum frissül. Pontos profilgate, wp_head CSS, telepítési dialog-header megőrzés3 célzott böngészőesetben ellenőrzött. Auth/return/actionbar/PWA byte-ok változatlanok. Scope/rollback/UI: docs/protected-change-records/2026-11-09-profile-retired-header.md. Élő kiadás még nincs.

## 2026-11-09 — Profil: mobil/telepítési felület

Már védett profil-UI adapter, változatlan pwa_shell/mobile_shell_runtime modell. Csak saját pluginhash és külső checksum frissül, új guard/config/CI nincs.26 offline UI-eset és független review sikeres; natív PWA delegate egyetlen prompt, eredeti identity/actionbar/PWA byte-ok megmaradnak. Koherencia, érintett funkciók, kiadás, rollback és kézi UI: docs/protected-change-records/2026-11-09-profile-mobile-install-ui.md. Ez forrásbizonyíték; merge/deploy/éles elfogadás külön.

## 2026-11-09 — JYSK profilprefix és form-return

Csak saját bridge és identity-panel PHP érintett digestje frissül a review után;
nincs új guard, protected út vagy közös hash-újragenerálás. 224 bridge-állítás,
PHP code-save/lint és 8 Chrome-eset sikeres, független review nincs blokkoló.
Koherencia/kockázat/UI/rollback: 2026-11-09-jysk-profile-hint protected record.

## 2026-11-05 — Direct HUF saját forrásleltár

A 11 új donation modul/manifest a meglévő config/hash leltárba került.
Minden korábbi védett bejegyzés és guardlogika változatlan; nincs általános
újrahash-elés. Termékcommit: c40892f1. 9169 DB-, 461 CLI-, 356 HTTP- és
17 runtime-ellenőrzés, PHP lint és független review lezárva. Ez forráskész
állapot, nem telepítés vagy aktiválás. Scope/rollback/smoke:
`docs/protected-change-records/2026-11-05-sharity-direct-close.md`.

## 2026-11-04 — Szűrt Sharity nyelvi release, forrásjelölt

HU/EN/DE/FR és tájékoztató deviza a saját release-ágon; 69 böngészőteszt, 150 FX-állítás, 9 szintaxis-ellenőrzés sikeres. Pénzügyi/rangsorhunkok és idegen WIP megmaradnak. Nincs merge/telepítés/aktiválás. Scope, kockázat, rollback és UI-checklist: `docs/protected-change-records/2026-11-04-sharity-intl-ui-release.md`.

## 2026-10-31 — Additív napi marketingmérés: célzott védelmi bizonyíték

Új `impactshop-marketing-measurement.php` és `.js`; nincs meglévő protected
forrás/config/hash/CI/guard változás. A publikus guide renderelt HTML szűk,
jóváhagyott scriptbővítésének út/status/content-type kapuját PHP-stub és valódi
helyi HTTP echo+exit teszt védi. JYSK print/JSON, jogi guide, profil és affiliate
út nem kaphat injekciót. 54 PHP-check és5 JS/HTTP-teszt PASS; közös meglévő
protected-touch (csak a státuszdokumentumhoz rögzített override) és affiliate-bastion PASS. Ez a két új modul
célzott védelmi kiterjesztésének forrásevidenciája, nem éles hash-lock/telepítés.
Részletes határ/koherencia/kockázat/rollback/UI: `docs/marketing-daily-counts-2026-10-31.md`.

## 2026-10-29 — valós UI-handoff hiba célzott javítása

Meglévő két védett fájl: impactshop-boot.php és impactshop-netflix-shortcodes.php.
Az egyszeri saját-origin folytatás nem ad ownergrantot; Strictcookie és meglévő
tulajdonosi ellenőrzés marad. A CJredirect meglévő allowlistje nem bővül,
trackinghiány kontrollált hiba. Csak a két meglévő hash frissül; guardkód/config/CI
nem változik. Két független tervaudit korrekcióval, implementációreview és célzott
attributionfixture sikeres. Koherencia/kockázat/UI/rollback a meglévő protected recordban.
Javítás még nem merge-elt/telepített, valódi cookiehop UI-PASS nincs.

## 2026-10-29 — saját Impact Shop osztály, meglévő shared port megőrzése

A már védett pont/szint/decay fájlok byte-azonos éles/kanonikus másolatot
követnek, az Offerwall-port nem változik. A meglévő Impact Shop műveletek
új `sharity-points-impactshop-manager.php` fájlja ugyanabba a protected
config/hashlistába kerül; külső checksumok frissülnek. Guard-kód/model/CI
nem módosul. Helyi és CI ugyanazt a meglévő inventoryt használja.
Koherencia/kockázat/funkciólista/UI/rollback: a 2026-10-29 protected record.
118 tényleges SQL-check és célzott regressziók sikeresek; merge/deploy nincs.

## 2026-10-28 — saját JYSK eredmény/nyeremény forrásreview

Jóváhagyott egyfájlos bridge-bővítés, meglévő védett inventoryn belül.
Nincs új protected út vagy közös guardmodell. Előtte koherencia/kockázat/
funkciólista a notes és JYSK runbook elején. Két konkrét P2 javítva és külön
delta-review-val visszaellenőrizve: globális completion-receipt egyediség és
busy ACK téves sikere. Az érintett határokon nincs nyitott P0/P1/P2.
200 bridge +14 privát profil +19 pure eredmény +172 valódi izolált MariaDB
ellenőrzés PASS; nem production acceptance. UI checklist, backup/CAS/0444
és olvasást megőrző rollback a bridge runbookban. Csak a saját bridge digest
és a manifest checksum frissül; idegen fájlok hash-e változatlan.
Új merge/deploy/aktiválás nincs.

## 2026-10-28 — Signed profile return: bounded source correction

Only identity-panel PHP/JS and their source hashes/checksum change under the
approved plan. Signed resolver, native fallback, economic writers and remote
guard configuration unchanged. 36+42 completion and 25 browser cases PASS;
independent 6.1 Sol/high review closed without P0/P1/P2, including live-source
query-context compatibility. Planned exact-file PHP→JS rollout, reverse rollback.
No deployment or live acceptance claimed. See protected-change record.

## 2026-10-25 — Notes audit: valódi finding elsőbbsége, rollout visszaállítva

A #225 merge `cab09c88ad2a976a8b774798e685148ad3b4fc22` fája
`f5cf2fcb4c0f7c417efbfc50bd03c302c034e12f`; a required hosted CI sikeres,
protection nem változott. A következő Air-aktiválás saját natív canary-je
valódi hibát talált: hiányzó product manifest eldobta a már megtalált secretet.
A támogatott Air rollback és 37WT HEAD/index/WIP/source readback sikeres;
régi hook/config visszaállt, current nincs. Mini26WT érintetlen, nincs deploy.

A follow-up a megtalált content/product hibát megtartja: exit1 elsőbbséget
élvez a későbbi product-data/path/runtime unavailable előtt. Hiányzó adat
önmagában továbbra advisory, nem sikeres product-audit vagy DEV-kapu.
25/25 érintett supportfixture PASS (20.715s), benne 3 új kombinált negatív;
független main diffreview lezárt, további material finding nélkül.
Repair/rollback/öt tengely: `docs/notes-workspace-support-repair-2026-10-24.md`;
rekord: `docs/protected-change-records/2026-10-25-notes-audit-findings.md`.
Új forráspublikálás/CI/merge és csak utána új csomag+hostcanary szükséges.
A lentebbi 2026-10-24-i állapotok történetiek.

## 2026-10-24 — Notes stabil support repair: terv, még nem aktivált

Saját ág: `dev/retirement-notes-support-20261024`; exact base:
`7417e18bad21a31a781917003af7b8ea61335838` (#224), tree
`802bf7224b10cb2de8a807a60025e7b81802a7be`.
Egyszeri exact-commit fetch történt; nincs main-chase. Air 37 + Mini 26 régi
WT-ben nincs helyi helper, mindegyik régi staged/foreign-WIP guardot használ.
Ezért a korábbi forrásmerge nem teljes hookaktiválás.

Repair plan és pontos 13 fájlos kör:
`docs/notes-workspace-support-repair-2026-10-24.md`.
Stabil Notes-specifikus, verziózott csomag + explicit trusted tool-root;
adat/manifest/record mindig a cél-WT, nem a supportcsomag.
A négy product checker ellenőrzési logikája és forrása változatlan.
Elfogadás: tényleges secret/protected/foreign-WIP/affiliate/Impi/root-drift
pozitív-negatív fixture; default local működés változatlan.
Most nincs commit/push/CI-attempt, hostcsomag-/hookapply vagy termékdeploy.

Helyi forrásjelölt: 22/22 új izolált fixture PASS; a régi érintett suite 34/35,
majd az egyetlen szöveges no-PASS regresszió javítva és külön 1/1 PASS.
Négy Python AST + CI YAML parse + diff-check OK; négy productchecker byte-változatlan.
Manifest-nonobject/symlinkciklus unavailable/advisory, nem natív DEV-kapu.
Független main-review két konkrét lelete javítva: metadata-típus/ciklus és
shell-child Python importárnyékolás; markeríró targetmodul nem fut a valódi
protected/lane ellenőrzésnél. Ez nem az alábbi önreview megállapítása.
Részletes eredmény, trust-határ és öt tengelyű review a fenti repair planben.

## 2026-10-24 — DEV-kivezetés: helyi forrás, aktiválás nélkül

A kijelölt `dev/retirement-20261024` clone base-e
`bbf2345416fe4aa2f4b49c8f02e57fa4ceb1a77c`.
Az engine/capsule/selector/modell/admission/repin kényszer kivezetve;
a kompatibilitási belépő `retired/advisory`, nem permission vagy PASS.
Natív Git, opcionális saját hook/audit, explicit backup/CAS/rollback telepítő;
nincs központ/sibling írás, automatikus fetch, hosttelepítés vagy termékdeploy.
A WordPress/Hatás Körök/affiliate/guide/JYSK/identity védelem és tényleges
deploy/restore kód megmaradt. Részletek:
`docs/dev-retirement-2026-10-24.md`;
protected rekord: `docs/protected-change-records/2026-10-24-dev-retirement.md`.

Evidencia: 34/34 retirement fixture + 1 új célzott CI content-only fixture; öt deploy/rollback mockteszt;
affiliate tamper fixture; Impi source audit; helyi natív titokscan sikeres.
Az exact-file fixture saját hiányzó staging-guard warningja látható maradt.
Az implementációs tesztkörben nem futott staging SSH, Codex bridge, provider vagy host-apply.
Forráspublikálás külön jóváhagyott PR-útvonalon; merge és deploy nem engedélyezett.
Ez nem teljes repo-CI/repo-audit, kliensbetöltés vagy élő acceptance.
A korábbi DEV-engine/pin kapuleírások történetiek; a termékszabályokat
az aktuális saját forrásból kell alkalmazni.

## 2026-10-23 — Negatív parancsteszt: explicit adat, változatlan védelem

Failure notes-audit-test-literal-remote-write: a strict audit két idézett
tesztadat-sort távoli írásként jelölt. Nem futott push és nem lett audit-PASS.
A diagnózis után kizárólag a meglévő adapterteszt 11 esete váltott
JSON argumentumlistára; Python json/shlex csak a disposable forrást rendereli,
nem hajtja végre. Mind a 11 előállított parancssor bájtpontosan egyezik
a d4c40df1 előtti alakjával; valamennyi tiltási assertion megmaradt.
Az audit, deploy-besoroló és natív hook védelmei változatlanok, nincs bypass.

Ellenőrzés: 11/11 byte-egyezés, shell syntax/diff PASS; a teljes natív
adapter-fixture új futása PASS (session7630). A szűk, független
notes_literal_audit_fix, explicit gpt-6.1-sol/high forrásreview mind az öt
tengelyen lezárt, nincs nyitott source finding. Reviewolt teszt SHA-256:
1f69d205b14cee7d531eca018ec6db238ddcdfee3f9723c900fd21528169f015.
Ez nem általános shellbiztonsági bizonyíték és nem normál lifecycle receipt.

A d4c40df1 taskbind revision10 sikeres volt; Secretary read-only verified,
packet absent advisory. E javító checkpoint után ismét csak a HEAD-kötött
bind/audit/admission szükséges; változatlan client-suite nem indul újra.
Notes forráspublikálás/CI és Air/Mini hookaktiválás/canary még nincs lezárva.
Rollback: saját tesztadat-delta guarded revertje; régi pin/csomag megmarad.

## 2026-10-23 — Téves deploy-besorolás javítása és review-lezárás

A generic remote-write diagnosztikai címke többé nem végrehajtható parancs.
A tényleges távoli/provider parancsminták és a deploy-tiltás változatlanok.
A szűk scope-bővítést Arnold külön jóváhagyta (call_357a45a03c3946a9b6a1684ae5314d9a).
A teljes natív adapter shell-fixture sikeres, benne a valós safe-audit forrás
és 11 parancsminta negatív ellenőrzése. A módosított check-map 2/2 PASS;
most hét exact check-leaf van. A korábbi 107/107 más fájlhashhez tartozik,
változatlan részeit újrahasználjuk, nem állítunk új teljes-suite PASS-t.
Mind a policy-szelet, mind a classifier/regisztráció külön 6.1 Sol/high
öt tengelyű forrásreview-ja konkrét P1/P2 nélkül lezárult.
A natív protected source-admission, tiszta commit és CI külön hátravan.
A központi kétfájlos fázislista-bővítés helyben tesztelt, még nincs kiadva.
Nincs host-, hook-, pin- vagy provider-módosítás; teljes aktiválás nem történt.

## 2026-10-23 — T2 policy véglegesítés, helyi ellenőrzés

A Notes friss feladatainak forráspolicyja a mindkét hoston ellenőrzött PR1708
motorhoz kötött (fcd987b5 / 4252eacf); explicit v2, 6/6.1 routing és
műveletenkénti kockázati szabályok. Hat véges check-leaf választ érintett
teszteket; más termék útvonala nem kap általános DEV-suite-kötelezettséget.
A teljes lifecycle-client tesztfájl 107/107 esete sikeres (Node22.23.2,
42.850s); ez nem teljes repo-CI vagy host-canary. A különutas forrásreview folyamatban.
A valódi Secretary context --render írásmentesen ellenőrzött régi motorpint
és implementation-ready saját feladatot adott; packet absent advisory.
A központi T2 PR1709 merge 4099c5a4 igazolt, védelmei visszaálltak.
Notes T2 még helyi WIP: nincs új commit/push/merge, hook- vagy taskpin-módosítás.
Részletes binding, rollback és hátralévő kapuk a saját 2026-10-20-i tasktervben.

## 2026-10-21 — T2 célzott tesztválasztás: helyi source-ready

A tényleges delivery-policy öt véges DEV-ellenőrzést kapott; az örökölt
class/profile és git-diff-check változatlan. Két új contract fixture PASS;
a valódi motor path-resolverének 16 esete PASS, idegen termék- és suffix-utak
nem választják a DEV-suite-ot. Kért független 6.1 Sol/high delta-review: nincs
konkrét P1/P2. Ez nem teljes lifecycle-, CI-, telepítési vagy aktiválási PASS.
Secretary továbbra advisory, új receipt nincs; élő hook/task/policy-pin változatlan.
Részletek és hash-kötések: docs/dev-plans/dev-risk-scoped-notes-2026-10-20.md.


## 2026-10-21 — T2 hook-belépő és renderer: helyi, ellenőrzött forrás

A régi közvetlen installer helyén saját repohoz kötött, fagyasztott loader-bájtokat
ellenőrző belépő áll; nincs automatikus hook/config/alias vagy sibling írás.
Két entrypoint-teszt PASS (9 izolált Python-eset + valódi shell help); a hat-hookos
read-only renderer végső 8/8 fixture-je PASS (2.615s), a teljes meglévő paritáspróba
PASS az öt tiltott sibling/memória negatívval. A health-check korábbi általános
Node-név tiltása téves volt: a valódi foreign/memory tiltások maradnak.
Független kért 6.1 Sol/high review: a talált scripts-könyvtár-symlink P2 javítva,
külön sentinel-negatívval ellenőrizve és visszaolvasva; nincs nyitott P1/P2 ebben
a deltában. Ez nem teljes lifecycle-suite, CI, source publication vagy host PASS.
Pontos binding/diagnózis a saját tasktervben. T1/pinek és élő hookok változatlanok.
Következő: végleges T2 policy/check mapping és kiadási összekötés; Air/Mini
tranzakció/canary külön hátravan. Secretary advisory változatlan, receipt nincs.

## 2026-10-21 — T1 forrásmerge igazolva, T2 még nem aktív

[PR221](https://github.com/office-hue/impactshop-notes/pull/221) merge-elve: `2afced920b4087050b9d4587cf1cf34fd52bfbfd`,
tree `45e3ad68c2813e5e95551baf812dcbcba1e06d6c`; a candidate és a squash fa egyezik.
A kötelező candidate-CI sikeres, a teljes natív main-védelem változatlan;
nem történt bypass, kézi CI-újrafuttatás vagy termékdeploy. A központi pontos
fájlkör-kiegészítés PR1703-ban szintén merge-elve. A helyi T2-forrásmunka megmaradt,
a régi task-/motor-/policypinek nem változtak. Secretary context: writes:false,
verified motor, hiányzó packet advisory; normál lifecycle-publication PASS nincs.
Az új motor telepítése, T2 policy/hook/canary és teljes Bástya-elfogadás még hátra van.
Ez a lezáró DOCSYNC-bejegyzés helyi T2-WIP, még nem publikált dokumentációfrissítés.
A korábbi nyitott PR-ra vonatkozó sorok történetiek; a main-ablak felszabadult.

# Bastion Guard Status

Last updated: 2026-10-27

## 2026-10-27 — JYSK game additive bridge, default closed

New source perimeter: `wp-content/mu-plugins/impactshop-jysk-game.php`, isolated
`jysk-game/v1` namespace and six own tables. Real owner authorization, separate
subject/service keys, PKCE, nonce/response MAC, fixed point policy, durable
claim and per-event connection-owned lock extend the protected boundary.
Only the existing canonical manager may write global points. Its approved minimal
pseudo SQL/COMMIT/level fix follows proven live/base parity; unverified staging
transaction readiness blocks bridge awards by default. Legacy identity,
vote, Offerwall, guide and message source files are unchanged. No new scheduler,
provider or remote mutation. The extension source is not yet a deployed digest
lock or production manifest admission; those remain exact-release requirements.
Failure fixtures: bridge 178, private profile 14 scenarios, canonical managers
124 assertions. Private own JSON profile defaults closed; technical subject
gets a single shared lock and 35-point lifetime ceiling. Coherence,
risks, affected functions, backup/rollback and UI checklist:
`docs/jysk-game-bridge-2026-10-27.md`. Shared manager live/base hashes match via
Mini own S59 key to we040 with strict known hostkey alias; no remote mutation.

## T2 push-forrásellenőrzés — 2026-10-21

Helyi, nem commitolt T2 javítás: egyetlen audit-base resolver, hibás explicit
ref elutasítása, kötelező regular/nem symlink guardok Bash-futtatása, azonos
range továbbadása. A wrapper koordinációs és post-push writerhívása megszűnt;
a telepített natív hook saját koordinációs viselkedése NEM változott.
Hat célzott regresszió PASS; az utólag hozzáadott upstream/no-base eset külön
1/1 PASS. Ez nem új teljes client-suite vagy CI PASS. Két fixture-setup hibát
diagnosztizáltunk: hiányzó home/env visszaadás, majd hiányzó szintetikus fetch
refspec. Mindkettő célzott javítás után sikeres; valódi fetch nem történt.
Független, kért 6.1 Sol/high review a két shellfájlban és első hat fixture-ben
nem talált P1/P2 hibát. A későbbi upstream fixture nincs e review-val lefedve.
Secretary context: writes:false, retained engine verified, packet absent
advisory. A saját feladat pinje és a publikált T1 HEAD8b101fc3 változatlan.
A T1 PR221 korábban igazolt required CI-je zöld; T2 push/merge/host-aktiválás
nincs. Kiadás előtt a központi T2 exact scope-ba a safe-repo-audit.sh is kell,
valamint a végleges T2 plan/selector/check mapping és review. A központi
fagyasztott T1 csomagot nem módosítottuk. Nem állítunk teljes-rollout készültséget.

Last updated: 2026-10-21

## 2026-10-21 — Native v3 continuity compatibility checkpoint

Adapter/tests/DOCSYNC committed with normal hooks at
`13524ee4aee5e28d97bdc68c39141ae2db667724`, tree
`654c515e3434cd1ac2d5fa2238edbade801ba5e2`.
This protected checkpoint adds only the reviewed native v3 dispatch and this
status, with existing protected record/rollback/smoke inputs. Its exact guard
SHA-256 is `e749361a20557a54b3f60920bf4a0007f7c065dff442756907add91bdf9b56e7`.
The combined code was verified by 86/86 client cases and the legacy multi-active
fixture; independent five-axis review and readiness finding closure are in
continuity. Planning/context routes and no-v3 legacy behavior remain unchanged.
Explicit policy readiness, original pins and current identity are mandatory;
result never grants publication authority. No legacy marker is fabricated.

The required deploy_guard smoke labels map here to local guard preflight and
exact reviewed-source checksum verification only, NOT a product deployment or
live smoke. Guard inventories, shared installed hooks and root v1 policy stay
unchanged. Native source publication, central exact T1 path addition and later
Air/Mini/T2 acceptance remain pending. Rollback is guarded source revert,
preserving task pins/packages. Manual UI: N/A, no product/UI paths changed.

## 2026-10-20 — DEV Notes T1 source checkpoint

Implemented and independently five-axis-reviewed source:
`abd48f5bc3491c8c9f9df211804800b276358e16`, tree
`0b3c11b588d494660c0cce5420ac1305c3c373d4`.
The existing client now selects the exact committed-policy retained descriptor
for an unbound start, retains dispatcher-owned bound pins and exposes exact
read-only `context --render`. Git replacements cannot change policy authority;
known safe native recovery codes survive sanitization. Private fixtures guard
their metadata writes from ambient Git overrides.

Evidence: 65/65 pre-audit-repair integration cases, 12/12 targeted post-repair
cases, syntax/diff checks and a real read-only bound Secretary render with
unchanged lifecycle state. Three medium audit findings independently closed;
no full final-suite run, real fresh-start, installation or live smoke claimed.

Plan/rollback/preimage: `docs/dev-plans/dev-risk-scoped-notes-2026-10-20.md`,
`docs/protected-change-records/2026-10-20-dev-risk-scoped-notes.md`;
exact evidence: `docs/continuity/dev/2026-10-20-dev-risk-scoped-notes.md`.
Native guards, protected inventory/hash, shared hooks, old pins, active v1
policy and installed defaults remain unchanged. This is not a new product or
runtime module; no UI, provider or activation acceptance is implied.

## 2026-10-19 — Pre-push policy parity R1

The health check now enforces the already merged repo-local hook boundary
instead of requiring the removed sibling-memory integration. A disposable
fixture owns its absolute hook directory, requires a clean generated-hook PASS,
injects a forbidden sibling-memory command for a fail-closed negative, and
proves the bounded shared-hook/source snapshot unchanged. The hook generator,
shared hooks, product and live systems are unchanged.

## 2026-09-11 — Sharity profile canonical Elementor render filter

The remaining production AdSense widgets were Elementor `text-editor`
instances. Profile suppression now uses the canonical
`elementor/frontend/widget/should_render` boolean filter with two arguments;
the ineffective `before_render` setter path is removed. Exact AdSense widget
names and `html`/`text-editor` producer settings require an actual script,
`ins`, or narrow AdSense-host URL marker. Benign/explanatory text and control
routes remain untouched. Focused filter/order tests and maximum-bastion checks
are required; no provider, runtime, cron or watchdog authority is added.

## 2026-09-11 — Sharity profile AdSense hook order and marker precision

The exact Site Kit AdSense object callback is removed immediately in the early
profile suppression phase, before ordinary `template_redirect` callbacks can
execute; the late registry scan remains as a catch-up for late loaders.
Generic Elementor `html` settings require an actual script, `ins`, or narrow
AdSense-host URL marker. Plain explanatory/code-sample text is not suppressed.
The hook-order/negative hermetic contract, protected-touch and maximum-bastion
evidence are required; no auth/data/DB/cookie/shared dependency, provider,
runtime, cron or watchdog change is admitted. Live remeasurement remains
pending.

## 2026-09-11 — Sharity profile AdSense producer suppression

Production acceptance passed cache, cookie and identity isolation but reported
seven AdSense markers and desktop overflow/CLS. The maximum-protected profile
source now removes only the exact Site Kit AdSense object
`Google\\Site_Kit\\Modules\\AdSense::register_tag` from the
`template_redirect` callback registry after producer registration. Elementor
`html` widgets are disabled only when nested render settings contain the two
narrow AdSense signatures; exact AdSense widget names remain covered.

The hermetic contract covers positive and negative callback/widget cases,
root/control route boundaries, near misses and benign HTML. PHP lint, focused
profile contracts, guard verification, protected-touch and `git diff --check`
are required before checkpoint. This is source-only; no output-buffer rewrite,
auth/data/DB/cookie/shared dependency, provider, runtime, cron or watchdog
change is admitted. Live remeasurement and publication remain pending.

## 2026-09-11 — Sharity profile hidden push reservation specificity

The shared Playwright simulation measured desktop CLS `0.041389` and mobile
CLS `0.137899`; the remaining mobile shift was the hidden push block losing
its reserved height to the browser `[hidden]` rule. The narrow profile/data
role selector now uses `display:block !important` plus `visibility:hidden`.
The hidden attribute and JS/auth behavior remain unchanged. Mobile `<0.1`
remains unverified until staging remeasurement. See
`docs/protected-change-records/2026-09-11-sharity-profile-cls-hidden-push.md`.

## 2026-09-11 — Sharity profile responsive CLS reservations

The final bounded CLS refinement reserves exact profile-only async block
dimensions from staging: push `157px` desktop / `181px` mobile, points `265px`
desktop / `301px` mobile, votes `139px` and history `75px`. Hidden push uses
`display:block` plus `visibility:hidden`, matching the visible reservation.
The supplied timeline is desktop CLS `0.0413`, mobile `0.2506`, overflow `0`;
mobile `<0.1` remains unverified until a new staging measurement. No provider,
database, runtime, cron or watchdog mutation occurred. See
`docs/protected-change-records/2026-09-11-sharity-profile-cls-responsive.md`.

## 2026-09-11 — Sharity profile early asset enqueue

The second CLS follow-up keeps the profile-only min-height reservations and
corrects the earlier stylesheet timing defect: the normal
`wp_enqueue_scripts` flow now enqueues the already-registered inline profile
assets only for the canonical `/profil` route family, before `wp_head`.
Staging Playwright had measured mobile CLS `0.2585` and desktop `0.2704`, with
the largest desktop shift attributed to the late identity card stylesheet.
The `<0.1` target remains unverified until staging is remeasured. No provider,
database, runtime, cron or watchdog mutation occurred. See
`docs/protected-change-records/2026-09-11-sharity-profile-cls-early-enqueue.md`.

## 2026-09-11 — Sharity profile async layout reservation

The protected identity-panel inline CSS reserves only the profile points,
compact-summary and last-NGO blocks that otherwise change height after async
identity data arrives. This is a bounded layout-stability correction for the
staging Playwright finding (desktop CLS `0.064`, mobile CLS `0.326`); the
mobile `<0.1` target remains unverified until a new staging measurement.
Focused hermetic contract, syntax and existing profile checks pass. No
provider, database, runtime, cron or watchdog mutation occurred. See
`docs/protected-change-records/2026-09-11-sharity-profile-cls-stability.md`.

## 2026-09-11 — Sharity profile environment-aware route correction

The staging WordPress home is mounted below `/impactshop-staging`, unlike the
root-mounted production profile. The protected identity-panel route classifier
now removes only the exact `home_url('/')` path prefix before matching the
`/profil` family. The one-time code route and reveal-cookie path use that same
canonical helper; root behavior, query insensitivity, host/origin checks and
near-miss rejection remain unchanged. Hermetic route-path and existing profile
contracts pass. This is source-only; no provider, database, runtime, cron or
watchdog mutation occurred. See
`docs/protected-change-records/2026-09-11-sharity-profile-subdirectory-route.md`.

## 2026-09-10 — Sharity profile bootstrap REST/quota follow-up

The source-only Luna follow-up keeps the runtime scope to the two protected
identity files: `impactshop-boot.php` and `impactshop-identity-panel.php`.
The shared init/HTML cookie-touch predicate now rejects scalar, non-empty
`rest_route` queries and pretty `/wp-json` paths below a subdirectory while
preserving the earlier `impact_pseudo_id` query override. This does not disable
the public `GET /impact/v1/identity/profile` handler: its no-cookie path
intentionally owns exactly one pending issuance through the same common
prune/quota issuer. The owner issuer prunes only expired
pending rows with the indexed state/expiry predicate, at most 64 per issuance
transaction, and locks a bounded 257-row eligible set before enforcing the
256-row public automatic quota. Successful quota refusal commits pruning and
queues no token/cookie/global marker; verified restore bypasses only the public
quota and still prunes.

Hermetic behavior fixtures cover REST query/path exclusion, query compatibility,
bounded prune/preservation, public quota refusal, recovery bypass,
transactional rollback/safe-disable and supersession. Guard hashes and the
companion digest are refreshed for both runtime files. No IP/X-Forwarded-For,
cron, watchdog, provider, database, staging or production authority is added.
The exact schema-v1 admission record is
`docs/protected-change-records/2026-09-10-sharity-profile-bootstrap-quota.md`.

## 2026-09-10 — Sharity profile live-release staging follow-up

The staging runtime has the six profile CAS files deployed and the owner-policy
schema is read back as v2 on InnoDB. The runtime remains fail-closed with
`safe_disable=1`: WordPress exposes route methods as associative maps (for
example `POST => true`), while the previous self-test accepted only string and
integer method forms. The bounded source fix now uses one canonical method
helper for both runtime self-test and inventory, with exact callback checks and
hermetic associative-map coverage. Production is untouched; no production
database, source, provider, OPcache, cron or watchdog mutation occurred.

Terra/high additionally required whole-map rejection for mixed/indexed or
non-boolean entries and exact protected source admission. The follow-up closes
both with adversarial regression cases and a schema-v1 record covering the
four protected paths. The schema-v2 deploy-control profile and provider deploy
authority are unchanged; staging remains `safe_disable=1`.

## 2026-09-10 — Sharity profile summary closure — Luna checkpoint B

Remediation checkpoint: owner-grant issuance no longer mutates `$_COOKIE` in
the same request, restore retains the current valid grant until a later
two-cookie activation, and activation/renewal queue both cookie headers before
transactional DB mutation. Exact InnoDB engine readback, replacement-cookie
expiry compensation and safe-disable close the DB/browser ordering failure
paths. The canonical owner-policy manifest now maps every registry route to
method, effective policy, source and exact callback; runtime and token_get_all
inventory checks fail closed on any duplicate, method or callback drift.
VB2026 preserves pre-auth intent creation and the native exact Bearer service
authorization for selection writes. The identity-panel JS is the sole client
cache authority and invalidates profile state after restore. Guard hashes and
the protected inventory include the changed VB2026 source. No provider,
database, staging, production, push, PR, cron or watchdog operation occurred.

The follow-up keeps the debug-rotation registry entry absent-safe only when
`impactshop_ads_watch_debug_enabled()` is false, while registered debug routes
still require exact method/callback identity. Profile UI pseudo mutations are
active-state-only, failed pseudo-cookie binding restores/clears the correct
cookie with safe-disable on header failure, and VB2026 service bearer requests
use the validated header pseudo as their sole target principal.

The protected profile lane now includes the first-loaded
`000-impactshop-owner-policy.php` registry, the v2 pending/active grant
lifecycle and the environment-aware action-bar profile target. The registry
has exact owner-required, access-code-exchange, admin, service and explicit
public/read-only classifications; token_get_all inventory and runtime
route/method/callback self-test fail closed on drift. The protected inventory
and guard hashes include the new module and updated identity/action-bar bytes.
No provider, database, OPcache, staging, production, push, PR, cron or
watchdog operation was performed.

## 2026-09-10 — Sharity profile summary closure — Luna checkpoint A

The existing maximum-protected identity and AdSense sources now carry the
bounded profile-summary contract: additive `votes_available`/
`identity_state`, current-cookie SELECT-only vote read, fail-closed pseudo
bootstrap, shared `/profil` cache/privacy classifier and producer-level
AdSense/Site Kit/Elementor suppression. The focused static contract, PHP/JS
syntax and diff checks pass. No owner-policy registry migration, provider,
staging, production, schema execution, cron or watchdog authority was added.
See `docs/protected-change-records/2026-09-10-sharity-profile-summary-checkpoint-a.md`
and `docs/sharity-profile-summary-live-closure-luna-continuity-20260910.md`.

## 2026-09-10 — Multi-active worktree continuity control plane

Concurrent `impactshop-notes` worktrees now have a repo-local publication
contract. Registration preserves an explicit primary, writes both coordination
files under a repo-specific common-Git-dir lock with one generation ID, and
binds each publisher to its exact full HEAD, clean state and task-start evidence.
Legacy workspace files are read-only migration evidence; foreign-repo pointers
are ignored without mutation. The private directory/files use `0700`/`0600`.
Non-primary publication is a visible degraded state; stale HEAD, dirty tree,
generation drift, missing
evidence and lock contention fail closed. Worktree starters, guarded push and
generated hooks no longer discover or call sibling `ai-agent` memory/dependency
commands. The full control plane and its hermetic test are maximum-protected in
the deploy-guard group. No provider, VPS, runtime, cron or watchdog changed.

## 2026-09-10 — Sharity public portal redirects

The two retired donation-portal routes receive a new additive, production-only
MU-plugin owner ahead of the unchanged legacy guide handler. Exact host, path
and GET/HEAD matching, protected request exclusions, a fixed query-free `302`
destination and runtime fixtures constrain the change. The module is registered
in the protected inventory, digest and dedicated smoke group; exact-main CAS
release must install it as `0444` under the existing `0555` parent. Donation,
auction, guide, identity and economic writers are unchanged. No cron, Cronos or
watchdog is needed.

## 2026-09-09 — Sharity staging CAS source-admission profile

The DEV-v2 maximum bastion now recognizes one immutable, source-only admission
profile for the already reviewed Sharity staging CAS package. Admission requires
the exact seven protected CAS modifications, the exact six support paths, the
fixed plan and approval references, and a schema-v2 manifest containing the
contract-pinned SHA-256 map of all protected CAS Git blobs plus the reviewed
SHA-256 of an unchanged `.deploy.production.env`. Subsets, supersets,
same-path content mutation, rename/copy/delete, companion drift, evidence drift
and self-admission fail closed. Provider deployment remains false. The adapter,
contract, policy, CI
assertions and tests are themselves protected in the deploy-guard group. No
remote write, runtime activation, cron or watchdog was added.

## 2026-09-10 — Sharity NGO preference source adapter

The new NGO preference source adapter is retained as a `.php.off` additive
module and is not loaded by WordPress. Its narrow perimeter is recorded with
static and hermetic contract tests: exact HTTPS issuer origin/CSRF, exact BFF
redirect tuples, global policy catalog revision, no campaign fallback, and
redaction/default-off checks. Existing identity, selector, and VB2026 files are
unchanged and remain maximum protected. No client, secret, key, policy row,
schema execution, provider, cron, watchdog, staging, or production action
occurred; activation requires a later Sol release admission.

## 2026-09-09 — Sharity Profile SP1 owner grant

The existing identity PHP/JS surfaces remain maximum protected. Their candidate
digests and the `/profil` AdSense exclusion digest are pinned without expanding
the protected inventory or granting deploy authority. Profile mutation and code
issuance require the bound Secure/HttpOnly owner grant; account switching
revokes the prior grant before replacement. Focused static tests and the Terra
security re-review are green. Production remains blocked pending clean-main
exact-file release, live schema/browser verification and central protection of
the remaining pseudo-cookie mutation routes. Source admission is limited to the
repo-local exact protected-path manifest plus private base/HEAD/tree evidence;
the `ai-agent` node-only dependency check is not applicable and no sibling
worktree is used. No cron/watchdog was added.

## 2026-09-04 — DEV delivery v2 target adapter

The audited target-contract snapshot is digest-pinned. The maximum bastion
allows only exact-current-root inspection and private Git metadata evidence;
offline fixtures are explicitly read-only. No provider or deploy authority.

## 2026-09-04 — DEV delivery v2 base-binding correction

The adapter and DEV-context guard fail closed unless the base and HEAD are
exact 40-hex commit objects, HEAD has an exact tree object and the base-to-HEAD
diff succeeds. The existing CI validation job explicitly fetches and verifies
the PR base before passing it to both guards. Missing origin/main, non-SHA
input and non-governance content are negative-fixture blockers; no legacy PHP
release-engine bytes changed.

## 2026-09-04 — DEV delivery v2 P0 convergence

Rename/copy classification now evaluates both path endpoints. Full validation
is kept separate from source admission, and deploy-class changes remain
operator-review/source-blocked after successful evidence generation. Protected
non-deploy admission requires one changed, exact machine-readable change record
covering every protected endpoint plus a resolvable plan and operator approval
reference. Executable-content scanning is limited to script and workflow
surfaces so docs/tests fixtures cannot create deploy false positives.

## 2026-08-23 — Impi source-owner context projection

- The additive `impact-community-impi-source.php` MU-plugin and its non-secret
  authority policy are now maximum-bastion protected. The route is exact
  GET-only, default-off, pilot-allowlisted and requires a separate 64-character
  Impi credential plus bounded request ID.
- The response is a strict circle-only projection: 24 redacted activities at
  most, 4,000 bytes per body, no author/session/membership/profile/economic
  data, and no raw metadata. The source contains no SQL writer, publication
  route, browser fallback, provider mutation or cron/watchdog hook.
- PHP contract/redaction fixtures and the Python adversarial audit pass. The
  policy records Tamási and Győztesek Egyesülete as approved pilot names while
  numeric IDs and the secret remain runtime-only. Thirty days is a maximum
  retention bound, not an activation wait. Live activation remains a separate
  release admission after secret provisioning and exact source SHA review.
- Evidence: `docs/IMPI-SOURCE-OWNER-CONTEXT-2026-08-23.md`,
  `tests/impact-impi-source-context.test.php`,
  `scripts/impact-impi-source-bastion-audit.py`.

## 2026-03-26 19:45 — impact-community.php URL fix
- `ngo_admin_url` és `reset_url` dedikált `/ngo-admin/` route-ra állítva; a legacy `/impact-shop_ngo/` oldal többé nem kanonikus NGO admin belépési pont.
- Production nem érintett, PR #83 még nem merge-elt.

## Purpose
Ez a fájl a kötelező evidencianapló minden új modulhoz tartozó bástya/guard kiterjesztéshez.

## Kötelező szabály
- Minden új modul (`wp-content/mu-plugins/`, `wp-content/plugins/`, `mu-plugins/`, `scripts/`, `bin/`) esetén ebben a fájlban is frissítést kell rögzíteni ugyanabban a change setben.
- A strict pre-push audit ezt automatikusan ellenőrzi.

## Kiterjesztési napló
| Dátum | Modul | Guard kiterjesztés | Evidencia |
| --- | --- | --- | --- |
| 2026-10-19 | `scripts/git-health-check.sh` pre-push parity | The health check preserves strict audit, safe-audit and continuity requirements, positively proves repo-local generated hooks, and fails closed on sibling `ai-agent` or external `memory:*` patterns. The hermetic fixture cannot install into the shared hook directory. | `tests/install-hooks-policy-parity.test.sh`, `docs/protected-change-records/2026-10-19-impactshop-prepush-policy-parity-r1.md` |
| 2026-09-10 | Multi-active worktree coordination and continuity control plane | Explicit primary preservation, common-Git-dir namespace, `0700`/`0600` private evidence, read-only same-repo legacy migration, foreign legacy isolation, lock + atomic generation-bound snapshots, exact publisher branch/full-HEAD/clean evidence, fail-closed stale/dirty/generation/lock checks and repo-local hook/start/push boundary. The touched control-plane scripts, CI contract and two-repository hermetic test are maximum protected. | `tests/worktree-multi-active-continuity.test.sh`, `docs/impactshop-multi-active-continuity-sol-plan-2026-09-10.md`, `docs/protected-change-records/2026-09-10-impactshop-multi-active-continuity.md` |
| 2026-09-10 | `impactshop-sharity-public-portal-redirects.php` | Additív production-only redirect a két exact adomány-automata útvonalról a Sharity public főoldalra. Fix query-mentes 302, host/path/method allowlist, admin/REST/AJAX kizárás; protected inventory, SHA-lock és külön smoke group. | `tests/sharity-public-portal-redirects.test.py`, `docs/sharity-public-portal-redirects-sol-plan-2026-09-10.md`, `docs/protected-change-records/2026-09-10-sharity-public-portal-redirects.md` |
| 2026-09-09 | DEV-v2 Sharity staging CAS source profile | Egyetlen exact 13-path staging CAS csomagot protected source-ként ismer fel; schema-v2 record, production companion SHA-256, fix terv/approval, provider-denial és self-admission blokk kötelező. A control-plane fájlok a deploy-guard maximum-védett készletébe kerültek. | `tests/dev-delivery-v2-adapter.test.sh`, `docs/sharity-profile-deploy-control-source-bootstrap-sol-plan-2026-09-09.md`, `docs/protected-change-records/2026-09-09-sharity-profile-deploy-control-source-bootstrap.md` |
| 2026-09-04 | DEV delivery v2 source admission | The maximum-bastion adapter now treats scripts, workflows, deploy/config/guard and protected-inventory paths as protected; executable provider-deploy/remote-write content is deploy. It preserves classifier decisions and accepts protected/deploy source review only after exact base/HEAD/tree-bound repo-local commit-lane plus protected-touch evidence. Provider deploy remains false. | `scripts/dev-delivery-v2-adapter.sh`, `scripts/dev-context-policy-guard.sh`, `tests/dev-delivery-v2-adapter.test.sh`, `tests/dev-context-policy-guard.test.sh`, `docs/protected-change-records/2026-09-04-dev-delivery-v2-admission-hardening.md` |
| 2026-08-23 | `impactshop-sharity-affiliate-runtime.php`, `impactshop-boot.php` VB2026 source bind | Az exact `vb2026-autobanner` source a meglévő SAT1 perimeterbe került. Két külön exact-file tranzakció adott privát backupot, dupla CAS-t, staged PHP lintet, atomikus cserét, `0444` célokat, `0555` szülőt és SHA-kötött rollback inspectet. A retention tuple változatlan, postactivation admission `ADMITTED`; raw pseudo/data5 és gazdasági writerek továbbra is tiltottak. | `docs/protected-change-records/2026-08-23-vb2026-autobanner-canonical-affiliate-bind.md`, releases `20260823T092444Z-4ab348480ead-17e8ae00`, `20260823T092538Z-4ab348480ead-13d6733f` |
| 2026-08-21 | `impactshop-boot.php` Sharity Shopping production adapter | A 2026-08-19 óta source- és mutation-bástyával védett opaque `sat1` adapter exact merged-main fájlként productionre került. A live-before blob Git-historyhoz kötött, a teljes diff csak a három review-zott Shopping hunk; az exact-file release egy targetet, remote backup/CAS-t, PHP lintet, `0444` targetet, `0555` parentet és executable rollback inspectet bizonyított. A central retention watchdog exact mainre frissült, az affiliate postactivation admission release előtt és után `ADMITTED`; új guard/cron tuple nem kellett. | `scripts/sharity-affiliate-runtime-bastion-guard.sh`, `tests/sharity-affiliate-runtime-bastion.test.sh`, `docs/protected-change-records/2026-08-21-sharity-shopping-opaque-sat1-production-cutover.md`, release `20260821T145250Z-1716e6fc2761-6892b1d3` |
| 2026-08-20 | `scripts/impactshop-exact-release-remote.py`, `bin/impactshop-guard-rollback.sh`, `bin/deploy-wpcontent-map.sh`, `bin/impactshop-guard-preflight.sh` | A valós production kapu kizárólag clean named-main vagy clean detached `HEAD == origin/main`, kanonikus profile-os exact fájlhoz nyílik; named feature/stale detached állapot blokkolt. Privát remote manifest, lock, verified backup/absent truth, staged PHP lint, apply CAS, atomikus csere, SHA+`0444` relock és SHA-kötött executable rollback alkot egy tranzakciót. Broad write/delete változatlanul tiltott; az új engine, rollback, tesztek és CI max-protected inventoryba kerültek. | `tests/impactshop-exact-release-remote.test.sh`, `tests/impactshop-guard-preflight-detached.test.sh`, `tests/deploy-wpcontent-map-exact-file.test.sh`, `tests/impactshop-guard-rollback-truth.test.sh`, `docs/protected-change-records/2026-08-20-exact-release-admission.md`, `docs/impactshop-exact-release-admission-sol-plan-2026-08-20.md` |
| 2026-08-21 | `impactshop-hatas-korok-human-touch-route.php` | Additív, production-only 302 cutover az app Hatás Körök route-ról az új Sharity Human Touch felületre. Exact host/path/method, konstans query nélküli cél, REST/admin/AJAX/dev kizárás; legacy community, identity, VB2026 és writerek változatlanok. A modul protected inventory és SHA-lock alá kerül, exact release után 0444. | `tests/hatas-korok-human-touch-route.test.py`, `docs/protected-change-records/2026-08-21-hatas-korok-human-touch-route.md`, `scripts/hatas-korok-post-deploy-smoke.sh` |
| 2026-08-20 | `bin/impactshop-guard-deploy.sh` exact rollback handover | A merged-main no-write dry-run után a lokális `deploy-*` source snapshot és a remote exact release azonosító végleg szétvált. A wrapper snapshot ID-ból nem képez rollback parancsot; csak a sikeres exact apply adhat release ID + deployed SHA kötött runtime rollbackot. | `tests/impactshop-guard-rollback-truth.test.sh`, `docs/protected-change-records/2026-08-20-exact-release-admission.md` |
| 2026-08-20 | `scripts/impactshop-exact-release-remote.py` production interpreter contract | A remote engine változatlan fail-closed tranzakciós állapotgéppel Python 3.6.8-kompatibilis. Külön AST grammar/API guard tiltja az annotációs future importot, a beépített generikus és union szintaxist, valamint a 3.7-es `text=True` API-t. Az első inkompatibilis próbálkozás a prepare előtt állt le; a target és release könyvtár absent maradt. | `tests/impactshop-exact-release-remote.test.sh`, `docs/protected-change-records/2026-08-20-exact-release-admission.md` |
| 2026-08-20 | exact release max-protected parent window | A production `mu-plugins` tartós `0555` bástyamódja megmarad. A motor lock alatt csak a pontos, owner-owned és inode-azonos szülőn ad ideiglenes owner-write jogot; group/world-write, symlink, idegen owner és drift tiltott. Apply/rollback/failure után az eredeti mód visszaáll és ellenőrzött, a target `0444`. | `tests/impactshop-exact-release-remote.test.sh`, `docs/protected-change-records/2026-08-20-exact-release-admission.md` |
| 2026-08-20 | `bin/deploy-wpcontent-map.sh`, `bin/impactshop-guard-deploy.sh`, paired deploy env | A teljes mapping profil hálózat előtt fail-closed validálódik. A production real-write ág teljesen zárt; az exact-file dry-run egyetlen repo-owned, nem symlinkelt fájlt old fel, minden `--delete*` opciót eltávolít, checksumot kényszerít és sibling izolációt bizonyít. A guard csak létező, futtatható rollback scripthez ír gyors visszaállítási parancsot; enélkül a snapshotot lokális source evidenciaként nevezi meg és fenntartja a production write blokkot. A védett hash manifest új wrapper-digestje és checksumja repository-relatív, host/worktree útvonalat nem tárol. | `tests/deploy-wpcontent-map-exact-file.test.sh`, `tests/deploy-wpcontent-map-bastion.test.sh`, `tests/impactshop-guard-rollback-truth.test.sh`, `docs/protected-change-records/2026-08-20-exact-file-deploy-safety.md`, `docs/impactshop-exact-file-deploy-safety-sol-plan-2026-08-20.md` |
| 2026-08-19 | `bin/deploy-wpcontent-map.sh` | A hiányzó remote bastion manifest admission helyreállt fail-closed séma-, path- és SHA-256 validációval. A `DRY_RUN=1` most távoli írásmentes: nem hoz létre könyvtárat, nem futtat WP maintenance-et, és minden rsyncet no-write itemizálással végez. Mockolt SSH/rsync teszt védi az admission és no-mutation szerződést. | `tests/deploy-wpcontent-map-bastion.test.sh`, `docs/protected-change-records/2026-08-19-deploy-bastion-manifest-guard.md`, `docs/impactshop-deploy-bastion-manifest-sol-plan-2026-08-19.md` |
| 2026-08-19 | `impactshop-sharity-affiliate-runtime.php`, `impactshop-boot.php` | A default-off Sharity affiliate korrelációs lane maximális bástyavédelmet kapott: exact source gate, HMAC/hash-only séma, egyutas redirect transition, no-economic-writer tiltás, forrásguard és három negatív mutációs próba. A runtime és a minimális boot adapter bekerült a protected inventoryba és digest lockba; aktiválás külön merge/deploy/watchdog kapuhoz kötött. | `scripts/sharity-affiliate-runtime-bastion-guard.sh`, `tests/sharity-affiliate-runtime-bastion.test.sh`, `docs/protected-change-records/2026-08-19-sharity-affiliate-runtime.md`, `docs/sharity-affiliate-runtime-wp-sol-handover-2026-08-19.md` |
| 2026-07-09 | `wp-content/mu-plugins/impactshop-rest-totals.php` | Incident containment legacy touch a Dognet partner-facing invalid endpoint burst leállítására. A page-level conversions probing fail-closed tiltást kapott, a totals lane pedig a meglévő canonical `raw-transactions/filter` fallbackre esik vissza. Scope szűk maradt: response contract és aggregációs szemantika változatlan. | `docs/protected-change-records/2026-07-09-dognet-invalid-conversions-probing-disable.md`, `docs/dognet-invalid-endpoint-hotfix-2026-07-09.md`, `notes.md`, `system-status-snapshot.md` |
| 2026-07-01 | `wp-content/mu-plugins/zzz-impactshop-ui-lock.php` | Protected Impact Challenge maintenance hotfix: a UI lock guard most ideiglenes pause-lock runtimeot is hordoz. A live challenge route designos maintenance bannert kapott kattinthato FactLens VB2026 atvezeto linkkel, a napi aktivitasi es szavazasi akciok fail-closed modon befagyasztva maradnak, a REST `status` napi truthja nullazva van, a `tally` pedig a `2026-06-30 23:59:59` cutoff szerinti publikus vegeredmenyt adja vissza. A follow-up fix kulon rogzitett gyokeroka, hogy a donation pool es quarter truth nem az aktualis negyedevhez, hanem a cutoffbol levezetett quarter keyhez (`2026Q1`) kell kotodjon. | `docs/protected-change-records/2026-07-01-impact-challenge-pause-lock.md`, `docs/impactshop-notes-doc-sync-map-2026-06-23.md`, `notes.md`, `system-status-snapshot.md`, `.codex/reports/hotfix-sync/rollback_20260701T051021Z.sh`, `.codex/reports/hotfix-sync/rollback_20260701T051354Z.sh` |
| 2026-06-29 | `scripts/worktree-continuity-guard.sh` | Uj helyi continuity/guard helper az `impactshop-notes` runtime adapterben. A helper push elott ellenorzi a `worktree-active.json` marker, a `worktree-task-start-decision.json` artifact, valamint a workspace `ACTIVE_WORKTREE.md` / `ACTIVE_WORKTREES.md` snapshot paritasat, es fail-closed modon blokkol, ha a task-start decision eleve `blocked` vagy a snapshot truth hiányos. A pre-push hook, a `git wpush` wrapper, a readiness check es a git-health-check is ehhez lett hozzakotve. | `docs/worktree-continuity-guard.md`, `docs/impactshop-governance-system-plan-2026-06-16.md`, `docs/impactshop-notes-doc-sync-map-2026-06-23.md`, `notes.md`, `system-status-snapshot.md` |
| 2026-06-24 | `scripts/worktree-task-start.sh`, `scripts/worktree-readiness-check.sh` | Uj helyi runtime starter minimum az `impactshop-notes` repoban. A ket script a worktree-inditas canonical local belepojet adja: marker a git metadata alatt, `--resume` reuse, es explicit readiness contract a helyi doc-sync/governance anchorokra. Tudatosan N1 szelet, teljes drift/coordination enforcement nelkul. | `docs/impactshop-notes-doc-sync-map-2026-06-23.md`, `docs/impactshop-governance-system-plan-2026-06-16.md`, `notes.md`, `system-status-snapshot.md` |
| 2026-06-23 | `wp-content/mu-plugins/impactshop-vb2026-ngo-catalog.php` | Új, additív VB2026 NGO-katalógus source lane a Sharity oldalon. A modul csak olvasási célú, publikus katalógus és pseudo-azonosítóhoz kötött NGO-választási REST felületet ad, explicit slug-normalizálással, cache-elt CSV ingesttel és védett selection mentési peremmel; a VB2026 bridge oldalon ez a kanonikus Phase I forrás. | `docs/VB2026-SHARITY-NGO-CATALOG-AND-SELECTION-PLAN-2026-06-23.md`, `docs/VB2026-SHARITY-NGO-CATALOG-PHASE1-IMPLEMENTATION-PACK-2026-06-23.md`, `notes.md`, `system-status-snapshot.md` |
| 2026-06-14 | `impactshop-identity-panel.php`, `impactshop-identity-panel.js`, `docs/impactshop-guard-config.json`, `docs/impactshop-protected-files.json` | VB2026 profile-return source canonicalization: a protected identity runtime most mar kulon account-top es restore-fragment deeplinkkel dolgozik, es save/restore utan a FactLens `profile-return/complete` session-helyreallito hopjara ad vissza. A bridge source plugin a guard inventoryben explicit protected lane lett, az identity-panel runtime pedig ezzel egyutt kezelendo bastion-coupled felulet. | `docs/protected-change-records/2026-06-14-vb2026-profile-return-session-carry.md`, `notes.md`, `system-status-snapshot.md` |
| 2026-05-12 | `impactshop-action-bar.php` | Celozott hotfix: visszaallitva a nyelv/orszag selector (`sharity-slc`) a kanonikus main/prod lane-ben. Protected touch override alatt ment, dedikalt change record + rollback + smoke scope mellett. | `docs/protected-change-records/2026-05-12-impactshop-selector-restore-hotfix.md`, `notes.md`, `system-status-snapshot.md` |
| 2026-05-07 | `impactshop-ads-watch-intl-overlay.js`, `impactshop-identity-panel-intl-overlay.js`, `impactshop-ads-watch.php`, `impactshop-ads-watch.js`, `impactshop-identity-panel.php` | Tiszta release-worktree-ben kanonizalt intl runtime csomag a mar live-on validalt EN shop es EN challenge allapothoz. Az uj overlay assetek additiv `app-content` lane-ben kerultek be, a protected runtime touch kulon commitban ment at explicit change record + rollback + smoke scope mellett. | `docs/protected-change-records/2026-05-07-impactshop-intl-runtime-canonicalize.md`, `notes.md`, `system-status-snapshot.md` |
| 2026-04-29 | `impactshop-event-auction-widget.php`, `impactshop-event-auction-widget-jovonkvize-1.0.0.js` | Additiv uj modul a Jovonk Vize aukcios lane-hez. Protected legacy donation widget fajlokhoz ez a change set nem nyult. A ket runtime fajl celzott staging sync-kel kiment az `app-staging` peldanyra, a read-only vedelem visszazarva; public read lane, session-tokenes bidder regisztracio, tranzakcios bid lane, direkt backend admin close es Stripe winner-payment backend staging smoke-kal igazolt. A route-szintu admin REST smoke-ot jelenleg a staging capability-drift blokkolja (`manage_options` nem latszik egy usernel sem), a payment completion pedig elo Stripe kulcs miatt nem futott tovabb. | `wp-content/mu-plugins/impactshop-event-auction-widget.php`, `wp-content/mu-plugins/impactshop-event-auction-widget-jovonkvize-1.0.0.js`, `docs/jovonkvize-auction-widget-scaffold-2026-04-29.md`, `notes.md` |
| 2026-04-28 | `impactshop-event-donation-widget.php`, `impactshop-event-donation-widget-dev.js`, `impactshop-event-donation-widget-dev-1.7.2.js`, `impactshop-event-donation-widget-jovonkvize.js`, `impactshop-event-donation-widget-jovonkvize-1.7.2.js`, `impactshop-event-donation-widget.js` | Protected widget legacy touch explicit user approval mellett történt, mert a live URL-ek régi logikát szolgáltak és a dev/live parity nem volt additív új fájllal megoldható önmagában. Bastion-approved hotfix deploy ment production+staging környezetre, backup/manifests és rollback script generálással; cache flush és remote parity ellenőrzés lefutott. | `wp-content/mu-plugins/impactshop-event-donation-widget.php`, `wp-content/mu-plugins/impactshop-event-donation-widget-dev.js`, `wp-content/mu-plugins/impactshop-event-donation-widget-dev-1.7.2.js`, `wp-content/mu-plugins/impactshop-event-donation-widget-jovonkvize.js`, `wp-content/mu-plugins/impactshop-event-donation-widget-jovonkvize-1.7.2.js`, `wp-content/mu-plugins/impactshop-event-donation-widget.js`, `docs/protected-change-records/2026-04-28-jovonkvize-widget-ticket-mix-parity.md`, `.codex/reports/hotfix-sync/rollback_20260428T093909Z.sh` |
| 2026-04-26 | `impactshop-ads-watch.php`, `impactshop-click-tracking.php`, `impactshop-always-reward-flag.php.off` | Always-reward feature-flag rollout protected touch explicit bastion approval-lánccal futott (`IMPACTSHOP_BASTION_WRITE_ALLOW/APPROVAL/ALLOW_PATHS`), deploy előtt automatikus bastion backup és rollback script készült, deploy után read-only relock + cache flush lefutott. | `wp-content/mu-plugins/impactshop-ads-watch.php`, `wp-content/mu-plugins/impactshop-click-tracking.php`, `wp-content/mu-plugins/impactshop-always-reward-flag.php.off`, `.codex/reports/hotfix-sync/rollback_20260426T091837Z.sh`, `docs/protected-change-records/2026-04-26-always-reward-rollout.md` |
| 2026-04-16 | ads-watch.php Clear-Site-Data eltávolítás | `header('Clear-Site-Data: "cache"')` sor kikommentelve — a CF `override_origin` cache rule-lal kombinálva jQuery cached-404 kaszkádot okozott (IC teljesen leállt). CF cache rules #3 #4 frissítve `status_code_ttl` 4xx/5xx=0s kiegészítéssel (ruleset v7). Deploy: manuális `chmod 644 → scp → chmod 444` (444 védelem visszaállítva). Guard hash frissítve. | `wp-content/mu-plugins/impactshop-ads-watch.php`, `docs/impactshop-guard-hashes.json`, `.codex/logs/guard-events.log` |
| 2026-04-01 | JYSK riport canonical inventory lock | A JYSK riport route-család forrásfájljai most már nem csak live route és protected subtree szinten védettek, hanem explicit guard inventory és digest manifest alatt is állnak. A `impactshop-ngo-guides.php`, `jysk-riport.html` és `jysk-riport.data.json` külön bekerült a `docs/impactshop-guard-config.json` és `docs/impactshop-guard-hashes.json` kanonikus kontrollrétegébe, így a restore teljes source-of-truth szinten is lezárt. | `docs/impactshop-guard-config.json`, `docs/impactshop-guard-hashes.json`, `docs/protected-change-records/2026-04-01-jysk-report-route-restoration.md` |
| 2026-04-01 | JYSK riport source restoration | A korábban kivételes, auditált restore-ként visszahozott JYSK route-család forrása most már repo-tracked lane-ben is helyreáll. A `impactshop-ngo-guides.php` additive route map bővítést kapott a `/jysk-riport/` és `/jysk-riport.data.json` útvonalakra, valamint a dedikált `jysk-riport.html` és `jysk-riport.data.json` asset bekerült a repo forrásába. Ezzel a működő live restore többé nem csak szerverállapotként létezik, hanem kanonikus source lane-ből is újraépíthető. | `wp-content/mu-plugins/impactshop-ngo-guides.php`, `wp-content/mu-plugins/impactshop-ngo-guides/jysk-riport.html`, `wp-content/mu-plugins/impactshop-ngo-guides/jysk-riport.data.json`, `docs/protected-change-records/2026-04-01-jysk-report-route-restoration.md` |
| 2026-04-01 | Guard control-plane hardening + deploy-exception rule | A védelmi rendszer saját auditja három valós rést talált és foltozott be: a `guarded-push.sh` most már push előtt teljes guard-láncot futtat (`safe-repo-audit`, `check-protected-file-touch`, `check-commit-lane`, `memory:gate`); a `workflow-state.sh` worktree-ben a valódi git common dir alapján azonosítja a repót; az `impactshop-protected-files.json` pedig explicit protected körbe emeli a guard control-plane kulcsscriptjeit. Külön rögzítve lett az is, hogy ha a kanonikus guard deploy path maga hibásan van bekötve vagy hiányos, azt nem szabad kanonikus deployként eladni: csak szűk, auditált kivételes remote helyreállítás megengedett pontos fájllistával, előzetes backuppal, rollback scripttel, flush/smoke ellenőrzéssel és utólagos guard-path javítási kötelezettséggel. | `scripts/guarded-push.sh`, `scripts/workflow-state.sh`, `docs/impactshop-protected-files.json`, `docs/ai-assistant-canonical-policy.md`, `docs/impactshop-deploy.md` |
| 2026-04-01 | JYSK riport max-védett guide surface | A `jysk-riport` route-család (`/jysk-riport/`, `/jysk-riport/?print=1`, `/jysk-riport.data.json`) név szerint is bekerült a guide-rendszer max-védett perimeterébe. A machine-readable protected modell külön `guide_runtime` smoke csoportot kapott, így a guide és JYSK riport touch most már kötelező route/print/data smoke scope-pal mehet csak át. | `docs/impactshop-protected-files.json`, `docs/ai-assistant-canonical-policy.md`, `docs/pr-policy.md`, `docs/impactshop-deploy.md` |
| 2026-03-31 | Guard parity + review recheck hardening | Az általános védelmi modell most már kimondja, hogy a lokális guard és a GitHub oldali guard paritása kötelező, a protected env párok együtt kezelendők, a guarded push önálló belépési pont, a review-fix után pedig kötelező az új guard kör és a review threadek rendezése. A stale empty cache mintázat külön kockázati kategóriaként dokumentálva lett. | `docs/pr-policy.md`, `docs/impactshop-deploy.md`, `docs/ai-assistant-canonical-policy.md`, `docs/protected-file-change-checklist.md` |
| 2026-03-26 | Impact Challenge kanonikus baseline | Létrejött a teljes Impact Challenge rendszer kanonikus baseline-ja, amely egyetlen hivatkozási pontban rögzíti a védett scope-ot, a fizikai célállapotot, a regressziószabályt és a kötelező protected-file kapukat. A fő lokális runtime MU-plugin kör is visszazárva `0444` módra, így a guide rendszer mellett maga az Impact Challenge runtime is tényleges read-only célállapotot kapott. | `docs/impact-challenge-canonical-baseline.md`, `.codex/guard-snapshots/impact-challenge-lock-20260326-165338/`, `docs/ai-assistant-canonical-policy.md`, `docs/pr-policy.md`, `docs/impactshop-deploy.md` |
| 2026-03-26 | NGO guide teljes fáfa | A teljes guide készlet (`impactshop-ngo-guides.php` + `wp-content/mu-plugins/impactshop-ngo-guides/**`) bekerült a protected körbe; lokálban és productionön a guide-fájlok read-only, a guide-könyvtárak execute-only/read-only módra zárva. Guide tartalmat sem deploy, sem automatika nem írhat felül explicit engedély nélkül. | `docs/impactshop-guard-config.json`, `docs/impactshop-guard-hashes.json`, `docs/ai-assistant-canonical-policy.md`, `system-status-snapshot.md` |
| 2026-03-26 | `wp-content/mu-plugins/impactshop-cj.php` | A WordPress oldali autobanner + CJ bridge runtime rés bekerült a protected fájlkörbe; ezzel a runtime oldali autobanner/CJ láncban nincs azonosított nyitott pipeline-fájl a protected listán kívül. | `docs/impactshop-guard-config.json`, `system-status-snapshot.md` |
| 2026-03-26 | Impact Challenge teljes védelmi perem | A bástya védelem és a file-szintű írásvédettségi policy kiterjesztve a teljes Impact Challenge működési körre: ads-watch, auto-banner, offerwall, NGO selector/guides/card, identity, points engine, vote purchase, quarter-close, event donation widget, redirect/go bekötések, PWA és kapcsolódó route/pipeline modulok. Új alapelv rögzítve: elsődlegesen csak additív, új kódos fejlesztés engedett; meglévő védett kódhoz csak külön jóváhagyással és backup+rollback mellett szabad nyúlni. | `docs/impactshop-guard-config.json`, `docs/bastion-protection-extension-plan.md`, `docs/ai-assistant-canonical-policy.md` |
| 2026-03-25 | impactshop-boot.php: Dognet passthrough + impactshop-cj.php: merge logic | Meglévő impactall `mu-plugins parity` guard figyeli; nincs új guard, kód módosítás meglévő MU modulokon. | `system-status-snapshot.md` 2026-03-25, `notes.md` 2026-03-25, commit `60ee7235` |
| 2026-03-25 | sharity-meghatalmazas-adomanyigazolas.pdf | Statikus PDF, nincs futtatható kód. Csak olvasható (444). PHP-ból file_exists ellenőrzéssel csatolja a cert emailhez. | `impactshop-event-donation-widget.php` v1.5.2 |

| 2026-03-05 | Baseline policy bevezetés | Safe repo audit kötelezővé teszi az új modulok bastion frissítését | `scripts/safe-repo-audit.sh` |

| 2026-03-05 | Pre-push hook módosítás | Push-range audit (`--mode push`) bekapcsolva, dirty worktree miatti false block megszűnik | `scripts/install-hooks.sh`, `scripts/safe-repo-audit.sh` |

| 2026-03-05 | Identity panel nickname flow | Mentés után azonnali greeting + herowall szinkron, plusz fallback névfeloldás a Legacy API-ban | `wp-content/mu-plugins/impactshop-identity-panel.php`, `impactshop-identity-panel.js`, `impact-gamification.php` |

| 2026-03-05 | Vote purchase + quarter modulok | Új szavazatvásárlási és quarter-close modulok guard evidence-hez kötve | `wp-content/mu-plugins/impactshop-vote-purchase.php`, `wp-content/mu-plugins/impactshop-ads-watch-quarter.php`, `docs/pr-campaign-vote-pack-2026-03-05.md` |
| 2026-03-05 | Event donation + campaign utility modulok | Külső embed donation flow és utility modulok (redirect/dognet/backup) bastion naplózva | `wp-content/mu-plugins/impactshop-event-donation-widget.php`, `wp-content/mu-plugins/impactshop-impactad-redirect.php`, `wp-content/mu-plugins/impactshop-auto-banner-dognet.php`, `wp-content/mu-plugins/impactshop-fast-data-backup.php` |
| 2026-03-05 | Sharity Points admin+notification modulok | Új MU modulokhoz kötelező continuity evidence + strict audit gate fenntartás | `wp-content/mu-plugins/sharity-points-admin.php`, `wp-content/mu-plugins/sharity-points-notifications.php`, `docs/pr-points-admin-pack-2026-03-05.md` |
| 2026-03-05 | Content Consumption Guard dashboard | Új guard modul dokumentált bastion kiterjesztéssel, snapshot/summary kapcsolattal | `wp-content/mu-plugins/sharity-content-consumption-guard.php`, `conversation-summaries/437_conversation_summary.md`, `system-status-snapshot.md` |

| 2026-03-05 | NGO registry + selector modulok | Cégjelző sync és NGO selector/guides modulok guard evidence-hez kötve | `wp-content/mu-plugins/impactshop-cegjelzo.php`, `wp-content/mu-plugins/impactshop-ngo-selector.php`, `wp-content/mu-plugins/impactshop-ngo-guides.php` |
| 2026-03-05 | PWA + offerwall extension modulok | PWA shell/push + AyeT/article-quiz modulok bastion naplózással és continuity csomaggal | `wp-content/mu-plugins/impactshop-pwa.php`, `wp-content/mu-plugins/impactshop-pwa-push.php`, `wp-content/mu-plugins/impactshop-ayet-offerwall.php`, `wp-content/mu-plugins/impactshop-offerwall-article-quiz.php` |

| 2026-03-05 | Ledger + card request modulok | Új `mu-plugins/` modulok külön continuity gate-tel integrálva | `mu-plugins/impact-ledger.php`, `mu-plugins/impactshop-card-request.php`, `docs/pr-ledger-card-request-pack-2026-03-05.md` |

| 2026-03-05 | Asset + placeholder modulcsomag | MU image és fallback placeholder állományok is continuity gate alá vonva | `wp-content/mu-plugins/image/*`, `wp-content/mu-plugins/impact-arukereso-deeplink-fix.php.off`, `docs/pr-module-assets-pack-2026-03-05.md` |

| 2026-03-05 | MU vendor dependency bundle | Nagy third-party csomag külön PR-ban, continuity guard evidence kötelezően csatolva | `wp-content/mu-plugins/vendor/**`, `docs/pr-mu-vendor-bundle-pack-2026-03-05.md` |
| 2026-03-20 | Miele Jövőnk Vize gála widget | Új widget modulok: dev + éles (jovonkvize) JS, PHP Stripe limit 3.5M, guard evidence: system-status-snapshot.md 2026-03-20 | `wp-content/mu-plugins/impactshop-event-donation-widget-dev.js`, `wp-content/mu-plugins/impactshop-event-donation-widget-jovonkvize.js`, `wp-content/mu-plugins/impactshop-event-donation-widget.php` |
| 2026-03-24 | Impact Community (Hatás Körök) Sprint 1+2 | Két új MU modul: backend (`impact-community.php`) + SPA frontend (`impact-community-app.php`). Feature flag: `IMPACT_COMMUNITY_ENABLED`. DB: 7 tábla, REST: 11 endpoint, route: `/hatas-korok/` priority 4. Guard: nincsen külön guard script — a meglévő impactall `mu-plugins parity` guard figyeli a jelenlétet. | `wp-content/mu-plugins/impact-community.php`, `wp-content/mu-plugins/impact-community-app.php` |

| 2026-05-04 | JVK admin dashboard widget v0.3.9 | Új MU modul: `impactshop-event-admin-dashboard-widget.js` (IIFE, vanilla JS). 4 új admin REST endpoint a donation-widget-ben (`/admin/{slug}/transactions`, `/certificate/resend`, `/certificate/confirm`, `/certificate/download`), 1 új auction admin endpoint (`/admin/{slug}/bids`). DB migration: 3 cert_manual_confirmed* oszlop, schema 1.4.0. Smoke tesztek: unauthorized 403 ✓, transactions 200 ✓, cert confirm/download 200 ✓. Guard: meglévő impactall `mu-plugins parity` figyeli. | `wp-content/mu-plugins/impactshop-event-admin-dashboard-widget.js`, `wp-content/mu-plugins/impactshop-event-donation-widget.php` v1.4.0, `wp-content/mu-plugins/impactshop-event-auction-widget.php` v0.3.9 |

## 2026-03-26 — IC canonical restore (REVERT)
- impact-community.php + impact-community-app.php restored to 10c9930d canonical state
- /ngo-admin/ route és guard refactor revertelve
- ngo_admin_url → /impact-shop_ngo/ (kanonikus)
| 2026-05-05 | JVK auction close UX hardening | Lejarat utani azonnali CLOSED vizualis allapot + bid controls azonnali inaktivacio + public nonce-header fail-safe. Auto-close kimenet: nyertes nelkul `closed_unsold`. | `wp-content/mu-plugins/impactshop-event-auction-widget-jovonkvize-1.0.0.js`, `wp-content/mu-plugins/impactshop-event-auction-widget.php`, `wp-content/mu-plugins/impactshop-event-admin-dashboard-widget.js`, `wp-content/mu-plugins/impactshop-event-donation-widget.php` |

## 2026-08-23 — VB2026 autobanner exact-source perimeter

- [x] Boot and runtime accept exactly shopping-assistant and vb2026-autobanner.
- [x] A third or broadened source fails the mutation suite.
- [x] Dognet-only provider gate is unchanged.
- [x] Raw pseudo, provider token, destination URL and economic truth remain
  absent from the retained schema.
- [x] Mark-redirected still precedes click logging and redirect.
- [x] Unknown-shop logging remains privacy-redacted for both admitted sources.
- [x] No scheduler change; existing retention watchdog remains canonical.
- [x] Protected change and rollback checklist is recorded for exact-main release.
## 2026-09-01 — Impi source anonymous 404 maximum bastion

- The already protected `impact-community-impi-source.php` now hides both
  authorization-failure paths behind `404 context_not_found`.
- The hermetic contract test exercises both paths and the source bastion audit
  rejects any loss of the three required hidden-404 branches.
- Authenticated read schema, redaction, pilot allowlist, no-writer boundary and
  central ai-agent watchdog ownership remain unchanged.
# 2026-09-02: dev-context-policy-guard is maximum-bastion governed; protected
# and unknown paths fail closed and require operator review.
| 2026-09-03 | `impactshop-sharity-affiliate-runtime.php` UNice CJ canary | The existing opaque intent runtime adds one separately default-off, dual-auth UNice CJ adapter. Maximum source/mutation bastions pin the canonical session subject, trusted NGO, 256-bit one-use handoff, fixed Max Click path and sole opaque `sid`. Dognet boot/redirect and all economic writers remain unchanged; no scheduler was added. | `docs/protected-change-records/2026-09-03-impact-shopping-unice-cj-adapter.md` |
| 2026-09-03 | Protected clean-main hash reconciliation | Operator-approved reconciliation pins exactly the already-reviewed VB2026 boot artifact and PR #185 CI workflow artifact present on clean `origin/main`; provenance, two-file scope, mutation detection and exact-release preflight are mandatory. No runtime or CI behavior changed in this package. | `docs/protected-change-records/2026-09-03-protected-main-hash-reconciliation.md` |
| 2026-09-10 | Sharity staging CAS current-main repin | Maximum-protected source metadata binds the future CAS manifest/checksum blobs `a4863e43` / `b5fdeb82`, derived from `origin/main@44547312`, including its raw PR #197 CI workflow digest; provider, VPS, database and runtime authority remain denied. | `docs/protected-change-records/2026-09-10-sharity-profile-staging-cas-current-main-repin.md` |
| 2026-09-11 | Sharity Human Touch profile dock | A legacy nyolcgombos lebegő sáv helyett kétértelműség-mentes profilösszegző és meglévőfiók-belépési vezérlő; explicit profil- és belépési anchor, célzott regressziós smoke. Nincs grant-, séma-, cron- vagy watchdog-változás. | `docs/protected-change-records/2026-09-11-sharity-profile-human-touch-dock.md`, `docs/sharity-profile-summary-live-closure-luna-continuity-20260910.md` |
# 2026-09-11 — DEV v4 Stage B v2 bastion

The admission helper is source-only and fail-closed: pre-merge is v2-only,
unsafe nonlegacy capsules block, and post-merge base/contract identity is
verified. Provider/build/deploy/VPS/runtime/secret/cron/watchdog remain denied.

## 2026-09-13 — Sharity NGO preference v4.4 G2 governance

Protected source-only governance adds future-only S4/S5 selectors and a
base-owned dynamic PHP readiness evaluator. No `wp-content/`, provider, deploy,
VPS, secret, cron or runtime mutation occurred.

## 2026-10-14 — Impact Shop donation-points selector R1

The candidate adds one future-only, protected, Plan-ID-bound selector with an
exact 46-file write surface, `writeSurfaceMatch=exact` and base-owned
PHP/Git/static-test capability requirements. Candidate self-registration,
missing Plan ID, extra paths and file-name prefix collisions are
fail-closed in the affected admission suite, including staged-only collisions.
Global provider/build/deploy/VPS/
runtime/secret/scheduler permissions remain false. No product or live byte is
changed; the selector is inactive until a normal governance merge and a fresh
exact-main product lifecycle.

Sol/high verify-fix on frozen tree `57533da1…`: `fixed`; the original literal
prefix collision and the staged-only bypass are both closed. This is source
evidence only, not activation or release authority.

## 2026-10-23 — PR222 multi-active fixture javítás, jóváhagyott forrásmunka

Arnold call_a409168c52bc4d16a430e84f2a7f2456 jóváhagyása egy új T2-útvonalra:
`tests/worktree-multi-active-continuity.test.sh`. CI run40013184982 validate
hibája: a régi teszt automatikus hookírást várt a no-argument telepítőtől.
Repair: az írásmentes helpet hookhash/mód és lokális config előtte/utána
ellenőrzéssel vizsgáljuk; a valódi renderer hat képét név/digest/mód-validálás
után kizárólag disposable repo hookmappájába írja a fixture. A pre-push továbbra
continuityt ellenőrizzen, de ne végezzen koordinációs regisztrációt.
Minden korábbi multi-active, foreign-worktree, HEAD-, generation-, dirty- és
lock-negatív teszt megmarad. A véges hook-check mapping és saját terv ugyanazt
az egy tesztútvonalat kapja. Production installer, hook, guard nem módosul.
Koherencia/kockázat: kizárólag teszt és checkkiválasztás; nem lehet a fixture
írásából host-telepítési engedély. Backup a f5c01c05 Git-forrás; rollback saját
forrás-revert, taskpin/csomag és idegen WIP változtatása nélkül. UI nem érintett.
Célzott shell-fixture, mapping és központi exact-scope teszt, majd független
6.1 Sol/high review szükséges; az eredmény külön lezárásban, itt nem előlegezett PASS.
Nincs új push/CI/merge, védelemmódosítás, host/hook aktiválás vagy termékdeploy.

### Szűk fixture-javítás ellenőrzése lezárva

Teljes multi-active shell-fixture PASS; mapping2/2 PASS (54ms); központi
exact-path negatív1/1 és finite-delta1/1 PASS. Független, kért gpt-6.1-sol/high
notes_multi_active_delta_review öt tengelyen nem talált P1/P2-t; nem normál
régi pinelt lifecycle receipt. Fixture SHA256:
1a8ba6faa6fde2c936b9e118429621a9e4954861331ec9f547a0aa741566a26b.
Notes strict helyi audit PASS a jóváhagyott protected-change recorddal;
a record nélküli korábbi tiltás helyes, nem utólagos PASS. Secretary rendered,
writes:false, régi motor verified, packet absent advisory. Git diff-check PASS.
Kiadási commitok, új candidate-CI és élesítés külön hátravan; nincs live módosítás.

## 2026-10-23 — Risk-scoped DEV: Air és Mini aktiválva, élőben ellenőrizve

Ez új állapotbejegyzés; a fenti korábbi kiadási/engedélyezési státuszok
történeti tények maradnak. A T1/T2 forráskiadás és a kétgép-es aktiválás
lezárult; termékdeploy vagy adatbázis-migráció nem történt. A PR1708 motor
megmaradt, T2 miatt nem készült második motorcsomag.

A részletes forrás-/host-/hook-/canary-bizonyíték és a pontos indítási,
visszaállítási, illetve ismert advisory feltételek:
[központi aktiválási záróbejegyzés](https://github.com/office-hue/ai-agent/blob/main/docs/continuity/dev/2026-10-20-risk-scoped-target-bootstrap.md).
Az opcionális memóriahiány nem forrásmunka-blokk; hiányzó kötelező tény,
azonosság-, jogosultság- vagy integritáskockázat továbbra is blokkol.
Új feladat routingja v2 (explicit 6/6.1 + reasoning); régi feladatpin nem változott.
Secretary context-render mindkét hoston valós; hiányzó opcionális packet nem
PASS és nem engedély. A záró öt-tengelyű, külön kért 6.1 Sol/high review nem
talált blokkoló hibát; nem natív modell-végrehajtási vagy lifecycle receipt.

A jelen DOCSYNC csak a már ellenőrzött aktiválást rögzíti. Saját
commit/push/PR/merge állapotát a kiadási visszaolvasás igazolja, nem ez a szöveg.


## 2026-10-29 — egyszerűsített donation points candidate

Új termékmodulok védelme a meglévő config/hashlistában: sharity-points-money.php, sharity-points-impactshop-attribution.php, impactshop-dognet-points.php. A canonicalroot/mainBástya modell megmarad; nem készül új releaseguard. Tényleges local ellenőrzések és maradó host/provider feltételek a [terméktervben](dev-plans/impactshop-donation-proportional-points-source-r1-2026-10-13.md). Nincs ebből deploy/aktiválás állítás.

## 2026-10-29 — Partner insert-formátum javítás

Az API meglévő védett fájl; új modul/guard nincs. Csak az insert formátumlista és a megfelelő hash változik. 171 izolált SQL-check és provider-fixture sikeres; lane OFF. Koherencia/rollback/UI-checklist: `docs/partner-data-mapping.md`. Telepítési bizonyíték még nincs.

## 2026-11-02 — megerősített shopping indítás

Meglévő affiliate-runtime guard: a Dognet URL kizárólag az új, owner-hitelesített
shopping POST-ban engedett; régi ágban továbbra tiltott. Lane OFF, payload hash,
owner-recheck, kapcsolatvédelem és explicit CLI-migráció a célzott ellenőrzésben.
Guard és negatív suite sikeres. A három módosított runtime hash frissítve;
telepítési PASS nincs. Részletek: `protected-change-records/2026-11-02-shopping-purchase.md`.


## 2026-11-09 — nyolc JYSK NGO Card: additív katalóguskiegészítés

Saját `impactshop-ngo-card-directory.php` és47állításos offlinefixture; nincs legacy/VB/ledger/identity módosítás. Csak `card_directory=1` sikeres publikus katalógushívásra, teljes primaryforrás + pontos nativeapprovalhoz kötött nyilvános metadata. Saját blokk, nem globális guard-PASS; részletes authority/kiadás/rollback: `docs/ngo-card-directory-jysk-2026-11-09.md`. NativeCardok létrejöttek; új modul merge/telepítés és modern snapshotpublikáció még nincs igazolva.

## 2026-11-02 — NGO Card központi hírolvasó

Saját `feat/ngo-card-news-20261102` ág a d5ff78fe alapról. Additív GET-only
`impactshop-ngo-card-news.php`: meglévő központi opció/filter, tisztított 200
Unicode karakter és opcionális HTTPS-link, no-store/null eltávolítás. A régi
Card/admin, JYSK és pénzügyi működés változatlan. PHP lint és izolált 13 assertion
sikeres; nincs élő írás. Az új fájl a meglévő Bástya inventory/hash/modellben
szerepel; külön guard nincs. Forrásjelölt, PR/merge/telepítés még nincs.
Részletek: `docs/protected-change-records/2026-11-02-ngo-card-news.md`.


2026-11-04: NGO standalone shared-currency cookie correction updates only the impactshop-ngo-card.js source pin and checksum. No guard logic or foreign pin changes. Existing12 Chrome runtime tests pass; source/guard admission does not claim deployment or complete live UI acceptance. Protected record: docs/protected-change-records/2026-11-04-sharity-intl-ui-release.md.


2026-11-04: NGO saját telepítési API-alap és cacheverzió: csak két saját source-hash/checksum, idegen pin és guardlogika változatlan. 22 célzott teszt, majd 9 PHP-megosztóteszt sikeres; teljes éles elfogadás nincs. Scope/rollback: docs/protected-change-records/2026-11-04-sharity-intl-ui-release.md.
## 2026-11-09 — profilkód: célzott protected forráslezárás

Meglévő identity-panel PHP/JS és intl-overlay módosul a jóváhagyott incidensben.
Csak a két már leltározott identity-panel digest és a manifest-checksum frissül;
guardlogika és idegen hash nem változik. Az overlay pontos kiadási hashét is
rögzíti a kiadás. 28/28 offline böngészőteszt, PHP szerződés/route, 126 korábbi
return és 219 bridge-állítás; független review lezárva. Nem élő auth-PASS.
Protected files touched, rollback és smoke scope: a 2026-11-09-jysk-profile-code-save
change record. Meglévő tulajdonosi, nonce/origin és egyszeri reveal védelem marad.
Kiadási delta: az éles WordPress string v2 markerét a JS szűken elfogadja;
csak az identity JS digest és manifest-checksum követi a review-zott korrekciót.


## 2026-11-10 — Profil közös egyenlegolvasó

A két meglévő identity-panel protected fájl jóváhagyott szűk legacy touchja,
csak saját két digest frissítésével. Guard/identity policy és gazdasági writer
változatlan. Tényleges tesztek, korábbi fixture-hibák, koherencia, rollback és
kézi UI-lista: protected-change-records/2026-11-10-profile-canonical-balance.md.
Forrásmunka; éles egyenlegelfogadás és telepítés függő.

## 2026-11-09 — Profil UI integráció a jelenlegi v2 profilhoz

Végső helyi eredmény:21/21 UI-eset sikeres (37.173s), PHP plugin/fixture lint és profile-code-save szerződésteszt sikeres. Exact owner/hash/csoport/checksum és összes idegen digest/core byte-megőrzés igazolt; protected-touch és deploy-wpcontent-map-bastion fixture sikeres, diff-check tiszta. Commit/push/CI/deploy és éles elfogadás még nincs.

Saját feat/jysk-profile-ui-integration-20261109, alap580876b1. A kész donor három fájlja átvéve; új profilra szűkített MU-adapter, identity PHP/JS/overlay és actionbar/PWA érintetlen. Teszt az aktuális v2 generálás/reveal/natív save és JYSK nyers context szerint bővítve, élő profil/pont nélkül. Új exact owner/hash és meglévő PWA/mobile protected csoport; guardkód változatlan. Ellenőrzés, kockázat, rollback és kézi UI lista: docs/protected-change-records/2026-11-09-profile-ui-integration.md. Forrásmunka; ebből még nincs commit/push/merge/telepítés/éles acceptance.


## 2026-11-09 — Profil: régi országvezérlő elrejtése

A388bc972 alapról saját fix/profile-ui-preferences-20261109. Csak a profiladapter CSS-e és négy help-mondata változik; eredeti controller DOM/listenerek és minden core/actionbar/PWA byte marad.22/22 célzott offline UI-teszt és lint/diff sikeres. A live WP még legacy controller; az adapter szerződése egyezik a jelenlegi közös kulcsokkal és fieldwise preferenciákkal, amelyeket az élő Vásárlási Segéd Next-bundle is tartalmaz. Kizárólag saját pluginhash/manifestchecksum frissítve. Részletes bizonyíték, rollback és kézi lista: docs/protected-change-records/2026-11-09-profile-ui-country-removal.md. A forráscommit nem push/deploy vagy új éles acceptance.

## 2026-11-10 — régi keretek átvezetése, célzott modulvédelem

Az új impactshop-sharity-legacy-votes-retirement.php a meglévő owner/config,
protected modell és hashleltár pontos bejegyzését kapja. Guardlogika nem változik,
idegen hash nem frissül.31 actual-function +17 pure +27 fake-native +50 izolált
InnoDB-eset és háromtáblás restore sikeres; review lezárt. Éles hash-lock,
telepítés vagy migráció ebből nem következik. Koherencia/kockázat/rollback/UI:
docs/protected-change-records/2026-11-10-legacy-votes-transfer.md.

Jóváhagyott MyISAM-korrekció helyben kész: seal/snapshot BEGIN előtt,
immutable prepared manifest, applied hint nélkül; ledger+wallet+forrásnullázás
egy InnoDB-tranzakció. Hiányzó/sérült/olvashatatlan registry mellett csak
diagnózis, blokkolt apply.25 pure+27 fake-native+31 caller és100 MyISAM-options/
100 InnoDB-options natív ellenőrzés PASS; own options restore is tesztelt.
ON UPDATE timestamp és registry SQL-read lelet javítva, független review lezárt.
Saját tesztkonténer eltávolítva. Közös táblamotor és runtime-digest változatlan.
PR/merge/telepítés, seal és gazdasági átvezetés még nincs.

## 2026-11-10 — JYSK nyolc NGO: szűk felvételi forráscsomag

Saját feat/jysk-ngo-catalog-enrollment-20261110, alap8067f57b. A katalógusimporter és az új, WP-bootstrap nélküli plan/apply/status operátor közös natív DB-lockot és tranzakciót használ; pontos nyolcas, tartós ID/slug-foglalás, teljes batch ütközésvizsgálat és recovery. Meglévő identitás, JYSK/pont/szavazat/ledger nem írható át.124 izolált MariaDB/valódi-wpdb ellenőrzés,47 directory-állítás és principal-binding sikeres; két patchreview-lelet javítva, független visszaellenőrzés lezárva. Az új operátor a meglévő Bástya inventory/protected modellben szerepel, csak saját forrás- és kapcsolódó confighashek változnak; nincs guardlogika vagy engedélyszabály-módosítás. Forráskész, még nem merge-elt/telepített; éles ID-kiosztás és aktiválás nincs. A pontos live authority/referenciainventory és előállapot, külön apply-jóváhagyás hátravan. Rollback, tényleges tesztek és még nem futott UI/smoke: docs/protected-change-records/2026-11-10-jysk-ngo-catalog-enrollment.md.

## 2026-11-10 — JYSK foglalás: MyISAM-kompatibilitási korrekció

A #270 merge-elt, de nem telepített: élő wp_options MyISAM, ezért a korábbi InnoDB-követelmény megállítaná a szinkront. Arnold külön engedélyével saját fix/jysk-enrollment-myisam-options-20261110 ágban explicit, elkülönített InnoDB reservation SQL és arra kötött operator/importer készült. Nincs közös options/üzleti tábla átalakítás vagy automatikus migráció. 149 izolált valódi MariaDB-assertion sikeres MyISAM options mellett; két egymást követő korrigált tervaudit lezárult. A teljes enrollment CLI és tranzakciós író options-írásmentes; meglévő dataset-cache mellékhatás külön kezelt, sync-cache csak commit után. Független kódreview nyitott P1/P2 nélkül; teljes hashinventory/hat negatív checksum-eset és protected-touch sikeres. Forrás helyi, nem merge-elt/telepített; élő schema és ID-kiosztás nincs. Részletek, külön jóváhagyási sorrend és rollback: docs/protected-change-records/2026-11-10-jysk-ngo-catalog-enrollment.md.

## 2026-11-10 — JYSK inaktív katalógusütközés javítása

Csak a már védett importer pontos forráshash-e és az inventory checksumja követi a célzott javítást. Modell/config/guardlogika és idegen pinek változatlanok.168 izolált DB-állítás, független forrásreview; telepítés külön jóváhagyás. Koherencia/rollback/UI: docs/protected-change-records/2026-11-10-jysk-ngo-catalog-enrollment.md.

## 2026-11-12 — NGO-választó paritás: védett forráscsomag

A meglévő katalógus és affiliate runtime perimeter megmarad; csak két saját
forrásdigest és a manifest társ-checksum frissül. Új guard/config/helper nincs.
Explicit campaign+eligibility publikus projekció, tiltott választásnál disabled
UI, 401-only auth-intent, GET/zárolt POST percent-slug byte-paritás/128 limit.
PHP lint/projekció/affiliate/principal-binding, 6 inline-JS ág és affiliate
bastion tamper sikeres. Két saját forrásdigest, manifest-checksum és
protected-touch guard PASS; eredeti dirty dokumentumprefixek byte-egyeznek.
Ez nem élő smoke vagy release-engedély. Valódi WP
sanitize_title és kézi UI még függő. Pontos scope, backup/rollback és smoke tagek:
docs/protected-change-records/2026-11-12-ngo-selector-parity.md.


## 2026-11-16 — Impactshop binding és passzív Admitad ownership

50 szintetikus binding/migráció fixture, legacy affiliate/confirmed/state/provider/attribution/click-no-reward, affiliate Bástya és PHP lint sikeres; független review részleges migrációs lelete javítva és visszaellenőrizve. Valódi SQL/staging/UI nem futott. Az új `impactshop-admitad.php` exact host/path meta hook;5helyi ellenőrzés és lint sikeres, nincs outbound/cron/HTTP/pont writer. Új exact owner/hash/protected bejegyzés a meglévő inventoryban, nem guard-program változás. Részletes smoke/rollback/UI: `protected-change-records/2026-11-16-impactshop-shopping-binding.md` és `protected-change-records/2026-11-16-admitad-ownership.md`.


## 2026-11-16 – Shopping binding SQL és PR-kiegészítés

A korábbi SQL-hiány rendezve: saját eldobható MariaDB10.11.19 + a tényleges target hash-ellenőrzött wpdb forrásával binding40 és purchase53 valódi SQL-ellenőrzés PASS; szintetikus50 külön. Purchase fixture issued_at_utc sémadriftje három tesztsorban javítva, termék-hitelesítés változatlan. PR #282 source/push és kiválasztott CI sikeres az első headen; a SQL-kiegészítés új head/checkreadbacket kap. Merge, staging/UI, telepítés és aktiválás még nincs. Részletek/rollback: `docs/protected-change-records/2026-11-16-impactshop-shopping-binding.md`. Registry és idegen státusz/hash változatlan.


## 2026-11-16 – CJ megerősített fiók/NGO kiegészítés

A páros WP/web source explicit owner/NGO/confirmation szerződéssel elkészült. Vegyes verziójú régi GET P1 külön confirmed_cj_ready állapottal javítva; független review és végleges valódi SQL75 PASS, web64/typecheck/Shopping Bástya PASS. Régi Dognet/CJ szerződés és TTL megmarad, új CJ review/konfiguráció hiányában OFF. Csak a review-zott runtime digestje és checksumja frissült. Protected koherencia/rollback/UI: `docs/protected-change-records/2026-11-16-cj-confirmed-purchase.md`. Forrás még saját ág, nincs új CJ merge/deploy/activation.


## 2026-11-16 – Éles binding és kész CJ/Admitad shadow kiadási csomag

PR282 merged0ba3078d; a négy binding/runtime fájl staging+production exact-file telepített, explicit additív migráció kétszer visszaellenőrzött, mindkét readiness1. Meglévő aktiválási flagek változatlanok; SQL40/53 és CJ végleges SQL75 külön, nincs természetes konverziós elfogadás. Privát SQL-mentés és üres staging dump izolált restore-próbája megvan; prod adat nem került helyi gépre. Ownership production release20261116T140458Z-0ba3078de226-472aae0c, meta GET200/1tag; Admitad Under review.

A CJ explicit account/NGO source web PR2101 (64teszt/typecheck/Bástya), páros WP runtime és Admitad read-only shadow (alapból OFF) saját kiadási jelölt. Csak e két PHP exact digestje változik, nincs guard-program vagy idegen hash módosítás. Részletes koherencia/teszt/rollback/UI: `docs/protected-change-records/2026-11-16-cj-confirmed-purchase.md`. CJ új review-opció és Admitad API-konfiguráció nincs beállítva. TradeTracker prototípus nem integrált/merge-jelölt; tulajdonosi2FA/valódi SOAP szerződés kell.

Authority sequence3 44Dognet/1provider publikált, teljes CAS/artifact readback és éles health200/MCP ellenőrzött, lejár2026-11-23T14:47:28.627Z. CJ API400 a konfigurált publisher nevében jogosultsághiányt jelez, UNice nincs megújítva; enabled+lejárt CJ-review külön monitorhiba. Ez nem CJ live PASS. Secretary/DOCSYNC a rétegeket külön tartja; korábbi registry acceptance dátuma változatlan.

## 2026-11-17 – Shopping kuponfeed C1 forrásellenőrzés

Új additív `impactshop-coupon-feed.php`, defaultOFF, privát service-auth GET, explicit CLI és saját órás hook; a protected inventory az új fájllal és kizárólag a hozzá tartozó checksumokkal bővült. Legacy pénzügyi/affiliate/guide/JYSK/autobanner forrás változatlan. PHP lint és145 offline assertion PASS; teljes saját protected inventory0drift és6 izolált negatív checksum eset PASS. Független Sol/high review2P2 (UIresume és whitespace) javítás után célzott readbackkel lezárt. A mock nem DB/cron/production elfogadás. Stage/prod telepítés és provideraktiválás még nincs. Rollback/UI checklist: docs/protected-change-records/2026-11-17-shopping-coupons.md.

### Coupon REST router fix – 2026-11-17

Csak a saját couponfeed WP core `rest_route` kompatibilitása és célzott negatív tesztje változik;153 assertion PASS. Az egyetlen saját termékfájl hash-e célzottan frissítve; nincs rebaseline vagy guardkód-változás.


## 2026-11-17 – CJ coupon read seam / alapból OFF

Meglévő két protected fájl: `impactshop-cj.php` kizárólag additív, bounded új page metódus; `impactshop-coupon-feed.php` CJ read-only adapter, UTC, exact scope és meglévő cache/CLI/cron. A legacy CJ kód bájtra azonos; csak saját két digest és manifest-checksum változik, új guard/inventory/CI nincs. PHP lint,116+232offline assertion, teljes protected inventory0drift és6negatív eset PASS. Egyszeri írásmentes valós parser45/45rekord PASS; nem telepítés/policy/aktiválás. Koherencia, cooldown és Dognet snapshot-frissítési mellékhatás, rollback/UI: `docs/protected-change-records/2026-11-17-shopping-coupons.md`.


## 2026-11-17 – TradeTracker read-only oldalolvasó, saját forrás/OFF

Az új `impactshop-tradetracker.php` pontos saját védelmi bejegyzése az existing model/config/hash/checksum leltárban; guard-/CI-logika nem változik. Szerverhívó által adott credential, fix saját site és hivatalos SOAP1.2 host, session csak processzmemória, saját site/kampány kvalifikáció, teljes példány20call/60s/1MiB és8s/request. Betöltés0HTTP/hook/writer; nincs provider enable, pénzügyi/redirect/NGO ág. Offline valódi osztály323assertion és PHP-lint sikeres. A független Sol/high review egy P2 byte-budget hibáját javítottuk: következő HTTP előtt maradékellenőrzés és maradék+1 letöltési plafon; független readback és323assertion újrafuttatás sikeres, nincs fennmaradó konkrét P1/P2 ebben a javításban. A korábbi natív6HTTP200 külön kvalifikáció, nem új parser-live PASS. Részletes koherencia/hatás/QA/rollback/UI: `docs/protected-change-records/2026-11-17-tradetracker-coupon-reader.md`. Saját forrásjelölt, még nincs commit/merge/telepítés/aktiválás.


## 2026-11-18 – TT kuponfeed additív forrásdelta

Meglévő protected `impactshop-coupon-feed.php`, csak saját digest/checksum frissült.178TT+232Dognet/CJ offline és lint/inventory0drift+6negatív eset sikeres; független review P2 címkehiba javítva/readback. Új guard/inventory/release-rendszer nincs; pénzügyi/handoff ág változatlan. Még nem merge/telepítés/aktiválás. Koherencia, hatás, existing release, rollback és UI: `docs/protected-change-records/2026-11-17-tradetracker-coupon-reader.md`.
## 2026-11-18 — Sharity partner V2 és Direct EUR, saját forrásjelölt

Approver/exact-grant könyvelés; változatlan eredeti policy/claim/NGO-kötésű korrekció; bankfüggetlen provider-tranzakció tulajdon. A Direct kézi zárás azonos devizájú HUF/EUR pontos minor-stringekkel bővült. Két saját termékhash célzott frissítése; nincs széles rebaseline. Partner55, Direct25, CLI461, HTTP356 és affiliate Bástya tamper PASS. Valódi SQL, teljes WordPress-bootstrap és cél-PHP NOT RUN; nincs pénzügyi merge/deploy/aktiválás. A teljes pénzmozgási terv még nincs befejezve: cash-backed közös alap, paid-amplifier, TimeWall és teljes banki/Card-lefedettség nyitott forrásmunka is. Részletes scope/kockázat/rollback/UI: `docs/protected-change-records/2026-11-18-sharity-partner-finance-v2.md`.


## 2026-11-18 – TT kuponfeed default-OFF telepítés visszaolvasva

PR #293 merge `5b52787703a6555f00db3168ff77addb176d284a`; existing exact-file guard staging/prod feedkiadás, SHA/lint/betöltés/0444 és parent-visszazárás ellenőrzött. TT implemented=true, deOFF/not_checked; Dognet ON/complete/3cache-ajánlat/0upstream, config/policy változatlan, névtelen feed mindkét célon401. Staging1lassú preflight-warning, prod5/5OK; nincs új parser-live/TT aktiválási/kéziUI/teljesrendszer-PASS. [Kiadások, pontos rollback és nyitott feltételek](protected-change-records/2026-11-17-tradetracker-coupon-reader.md#2026-11-18--tt-kuponfeed-telepített-továbbra-off). A mergeablak felszabadult; credentialpersist/policy/enable/webbuild/pénzügyi változás nincs.
# 2026-11-19 — TT referencia-codec helyi delta

A meglévő `impactshop-tradetracker.php` két tiszta statikus metódusa veszteségmentes TT-safe reprezentációt ad a meglévő SAT1-nak; nincs új route/hook/HTTP/writer vagy aktiválás. A módosítás a jelenlegi protected-peremen belül marad, egyetlen saját runtime-digest és annak manifest checksum frissül; a protected fájllista és más digest változatlan. Meglévő osztályteszt368, TT feed178 és baseline232ellenőrzés/lint sikeres; teljes tényleges hashleltár0drift és6negatív eset sikeres. A külön Sol/high review konkrét P1/P2 nélkül lezárt, saját lint/diff-check/368osztálypróba sikeres; nincs új guard/CI vagy kiterjesztett pénzügyi scope. Koherencia/kockázat/mentés/rollback/függő kéziUI a `docs/protected-change-records/2026-11-17-tradetracker-coupon-reader.md` végén. Még nem telepített delta.


## 2026-11-19 — TT referencia-codec kiadva, továbbra OFF

PR #295 merge `db9a8712916904ebcbd7fff8f7a74332c188c5a8`; a szűk merge/fetch ablak felszabadult. Meglévő exact-file guarddal csak a TT-osztály került staging és production célra; új hash/lint/0444/betöltés és pontos 68 karakteres szintetikus roundtrip ellenőrzött. Preflight staging 4/4, production 5/5; config/policy és feed változatlan. Dognet ON/complete/3 cache-ajánlat/0 külső projekciós hívás, TT és CJ OFF, Admitad OFF/nincs adapter; névtelen REST mindkét célon 401. Ez telepített/betöltött codec, még nincs éles hívó, TT-aktiválás vagy vásárlási/elszámolási elfogadás. [Kiadási rekord, rollback és nyitott feltételek](protected-change-records/2026-11-17-tradetracker-coupon-reader.md#2026-11-19--tt-referencia-codec-telepítve-továbbra-off). Kézi UI függő, mentés megőrizve; központi DOCSYNC acceptance nincs előreléptetve.

## 2026-12-14 — Kereskedői ajánlatok saját WordPress-olvasója

Az új `sharity-shopping-merchant-offers.php` egy saját pillanatképet olvas GET-en, `no-store` válasszal. A meglévő exact-file kiadás az absent előképet, a saját manifestet, a lenyomatot és a fájlmódot ellenőrzi. Az operátori adatcsere és a hash-kötött fájlvisszaállítás külön művelet. [Kiadási határ és visszaállítás](sharity-merchant-offers.md).
