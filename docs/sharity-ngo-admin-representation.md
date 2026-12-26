# NGO Admin – WordPress-képviselet

Az első csomag már létező, aktív NGO katalógusbejegyzéshez köt egy igazolt Sharity-fiókot. A böngésző kérheti a képviseletet és visszaolvashatja a saját kérelmét. Jóváhagyásról és visszavonásról WordPress-operátor dönt. Az új szervezet felvétele és a portál felülete következő munkacsomag.

## Szerződés

- `GET` és `POST /wp-json/sharity/v1/ngo-admin/representation/<ngo_id>`. A pozitív azonosító az útvonalból érkezik. A szerver a képviselőt az `ImpactShop_Sharity_Web_Session::authenticate_request()` által igazolt, élő tulajdonosi munkamenetből állapítja meg. A kérés törzsében vagy queryben küldött személy és szervezet nem mérvadó.
- Sikeres válasz `ok`, `ngo_id`, `request_id`, `state` mezőkkel. Az állapot `none`, `pending` vagy `active`. Ismételt kérelem a nyitott rekordot adja vissza. Visszavonás után új kérés nyitható, a lezárt döntés megmarad. A válaszok `private, no-store` fejléccel érkeznek.
- A szerveroldali `sharity_ngo_admin_require_representation()` aktuális munkamenetből ellenőrzi az aktív szervezeti kötést. A hívó felel a konkrét üzleti művelet jogáért és a visszavonással szembeni írási sorrendért. A segédfüggvény visszatérési értéke élő ellenőrzés, tárolt döntésként vagy későbbi írás engedélyeként nem használható.
- A régi Körök-regisztráció más jogkört kezel. A portál képviselete nem keletkezik korábbi körtagságból.

## Átvétel és rollback

A modul alaphelyzetben OFF. A láthatóságot a `sharity_ngo_admin_representation_enabled` WordPress-opció `1` értéke nyitja. A tervezett staging-sorrend a két belső modul, a betöltő, a `wp sharity ngo-admin representation-schema --apply`, majd két fiktív szervezet belépett próbája. A séma kompatibilitási eltérésnél leáll. A futó HTTP-út nem végez sémamódosítást.

Az operátor az ellenőrzött szervezeti csatornán kapott kérelemazonosítót és a kanonikus NGO-t egyezteti a képviselővel. A `representation-approve <request-id> --ngo=<ngo-id> --apply` és `representation-revoke <request-id> --ngo=<ngo-id> --apply` a `wp --user=<operator> sharity ngo-admin` alatt fut. Jogosult WordPress-operátor és az adott site szükséges. A visszavonás kikapcsolt webes elérés mellett is működik.

### Két szervezetes kérelmezés

A `sharity_ngo_admin_representation_enabled` opció pilotértéke két mezőt tartalmaz. A `pairs` a 102-es és 28-as szervezethez egy-egy különböző, igazolt szerveroldali fiókhivatkozást rendel. A `phase` értéke `read` vagy `request`. A korábbi számlista és a hibás párosítás 503 választ ad. Az általános `1` kapcsoló és az ügytár `pilot` módja külön szerződés.

Az útvonal először a tulajdonosi munkamenetet, majd az URL és a saját fiók egyezését ellenőrzi. Az idegen pár 404 `ngo_unavailable` választ kap az adattár elérése előtt. A saját GET aktív katalógussort igényel. A `can_request` akkor igaz, ha a fázis `request`, nincs nyitott kérelem és nincs visszavont előzmény. A `read` fázisban a saját POST 403 `read_only`. A kérelmezés aktív szervezetnél egyszer nyit függő sort, ismétléskor ugyanazt adja vissza. Visszavont előzménynél a pilotban az új POST 404. A Web az azonos eredetű kérést és a CSRF-egyezést ellenőrzi, a WordPress a hitelesített munkamenetet fogadja.

Az operátor az aktív katalógust, a nyitott kérelem egyedi indexét, a korábbi ügyeket és az opció hiányát ellenőrzi. Az igazolt párokat kizárólag helyben, felülírás nélkül állítja be `read` fázisban. Mindkét saját GET és mindkét fordított tiltás után csak az egyező előképből vált `request` fázisra. Visszazáráskor kizárólag az egyező saját értéket távolítja el. A kérelmek megmaradnak.

A WP-CLI 2.12 az `[--apply]` szintaxist kapcsolóként ismeri fel. Mindhárom parancs a futtatáskor is ellenőrzi a kapcsoló meglétét, ezért az elhagyása esetén adatbázismódosítás előtt leáll.

## Staging Preview belépés

A `sharity-ngo-admin-preview.php` a dedikált staging adatbázisban, két fiktív tulajdonossal és az aktuális Preview kiadási rekordban visszaolvasott pontos HTTPS-originnel futtatható. A privát, ideiglenes `sharity_ngo_admin_preview_auth` beállítás tartalmazza az `origin`, `key` és `owners` mezőket. A kulcs csak az adott Preview futás és a WordPress staging között használható.

A böngésző a staging saját oldaláról küldi el a belépési űrlapot, így a WordPress meglévő szigorú tulajdonosi sütije a szerverhez ér. A külön Preview-kódot PKCE, originhez kötött állapot és rövid lejárat védi. A kód felhasználása és a natív formátumú munkamenet létrehozása ugyanabban az adatbázis-tranzakcióban történik. Új próbához két külön szintetikus böngészőkörnyezet és a ténylegesen betöltődött Preview ellenőrzése szükséges.

A belépőűrlap `strict-origin` szabálya megőrzi a staging `Origin` fejlécet a POST-on, és a `Referer` fejlécből kihagyja az aláírt URL útvonalát és paramétereit. Az űrlap Content Security Policy beállítása a staging saját eredetét és a konfigurált Preview visszatérési címét engedi. A Preview-ba visszairányító válasz `no-referrer` szabályt küld.

A próba végén először a Preview konfigurációját kell lezárni, majd a pontosan azonosított próbakódokat, munkameneteket és szintetikus tulajdonosi rekordokat eltávolítani. A képviseleti funkció staging OFF állapotát HTTPS-en vissza kell olvasni. Fájlvisszaállításhoz a Bástya saját release ID-je és a kiadott hash szükséges.

## Staging profilpiszkozat

A `GET` és `POST /wp-json/sharity/v1/ngo-admin/profile/<ngo_id>` a staging Preview két fiktív tulajdonosának aktív képviseletéhez kötött. A `sharity_ngo_admin_preview_auth` meglévő staging opció `ngo_ids` mezőjébe a pontos két fiktív kanonikus azonosító kerül egész számokként. A webes Preview ugyanazt a két azonosítót kapja. A `POST` az olvasott `version` és a teljes `draft` értékét várja. Verzióütközéskor HTTP 409 és a friss piszkozat érkezik. A mentés és a visszavonás ugyanazon InnoDB-képviseleti sor zárolásán rendeződik.

A piszkozat mezői a bemutatkozás, a meglévő logó és borítókép HTTPS-címe, valamint legfeljebb három HTTPS-link. A Preview a piszkozat megtekintésekor nem kér le külső képet. A közös katalógus nem kap írást. Az izolált MySQL-próba ugyanazon meglévő `sharity-ngo-admin-preview-mysql.test.php` futás részeként ellenőrzi a verziót, az elkülönítést és a mentés közben véglegesített visszavonást.

Staging kiadáskor a meglévő Bástya egyfájlos útján először a `sharity-ngo-admin/profile.php` kerül fel, utána a `sharity-ngo-admin.php` betöltő. Az új táblát a dedikált staging REST kontextusban a `wp sharity ngo-admin profile-schema --apply` készíti elő. A staging próba után a Preview opció és a képviselet visszaáll OFF-ra. Fájlvisszaállításkor a betöltő kerül vissza először, a piszkozat tábla megmarad. Szintetikus tesztadat takarításakor csak az igazolt fixture-azonosítók törölhetők.

A védett érintett fájl `docs/bastion-guard-status.md`, amely az új modul meglévő kiadási útját rögzíti. A státuszbejegyzés rollbackje ennek a bejegyzésnek a visszavonása. A célzott staging smoke a két fiktív NGO belépését, saját piszkozatmentését, elavult verzióját, visszavonását és az OFF állapotot ellenőrzi. Az új tábla és a két fájl a meglévő képviseleti és Bástya útvonalakat használja. Az éles katalógus és a fizetés kívül esik a kiadási célon.

## Staging profilközzététel

A profilmentéstől elkülönülő `POST /wp-json/sharity/v1/ngo-admin/profile/<ngo_id>/submit` a mentett pozitív `version` értéket várja. Meglévő Preview munkamenet, aktív képviseleti sor és egyező két-NGO határ kell. Az operátor a dedikált staging site-on, jogosult `--user` mellett olvassa és rögzíti a pontos döntést.

```text
wp sharity ngo-admin profile-publication-schema --apply
wp --user=<operator> sharity ngo-admin profile-review <ngo-id>
wp --user=<operator> sharity ngo-admin profile-publish <ngo-id> --slug=<slug> --version=<version> --representation=<representation> --revision=<revision> --apply
wp --user=<operator> sharity ngo-admin profile-unpublish <ngo-id> --revision=<revision> --apply
```

A `sharity_ngo_admin_profile_publication_ngo_ids` kizárólag két különböző pozitív staging NGO egész azonosítóját tárolja. A külön `sharity_ngo_admin_profile_publication_enabled` alapállapota OFF. Az OFF kikapcsolja az olvasást és a jóváhagyást. A tételes operátori visszavonás OFF állapotban is működik a megőrzött engedélylistán, hiányos lista mellett zár. Az engedélylista csak a próbaadatok visszavonását követően távolítható el.

A `GET /wp-json/sharity/v1/ngo-public-profile/<ngo_id>?slug=<slug>` sikeres válasza hét mezőből áll: string `ngo_id`, `slug`, pozitív egész `revision`, szöveges vagy null `introduction`, `logo_url`, `cover_url` és legfeljebb három HTTPS-címet tartalmazó `links`. A két képmező ebben a körben mindig null. Képcímet tartalmazó piszkozat jóváhagyása `profile_media_not_approved`, amíg a jóváhagyott médiaváltozat változatlansága és visszavonhatósága nincs igazolva. A 404 az aktív vetület hiánya vagy eltérő kötés, a 503 forráshiba. Valamennyi modulválasz `Cache-Control: no-store`. A GET a külön publikációs rekordot és az aktív, jóváhagyott slughoz tartozó katalógusazonosságot olvassa.

Az érintett védett dokumentum a `docs/bastion-guard-status.md`. A bejegyzés csak a Bástya meglévő kiadási útját dokumentálja. A helyi forrás az új `profile-publication.php`, a saját `profile.php` és a betöltő. Kiadáskor az új modul kerül fel először, majd a profilfájl és a betöltő. A rollback előtt a publikációs kapcsoló OFF, a betöltő áll vissza először, és az új tábla megmarad. A fájlonkénti kiinduló hash, mentés, release ID és az új hash külön visszaolvasandó. A két NGO-s staging smoke a privát és függő állapot láthatatlanságát, a külön képviseleteket, az aktív JSON/kártya/iframe egyezését és az azonos URL-en olvasott visszavonást ellenőrzi. A szűk kézi UI próba a két fiktív NGO profilját, a modern embedet és a legacy kártya változatlan elérhetőségét fedi le.

A helyi belépő a `tests/sharity-ngo-admin-preview-mysql.test.php` dedikált loopback MySQL/MariaDB-példányon. A `SHARITY_NGO_ADMIN_PUBLICATION_EVIDENCE=1` csak előre rögzített, fiktív HTTP-bizonyítékot ad ki a helyi REST-tesztkiszolgálóból. A staging WordPress HTTP- és védett Card Preview próbája külön művelet.

A Bástya meglévő egyfájlos kiadásán a scope kizárólag a három új PHP-fájl. Kiadás előtt a célfájlokra külön előállapot és mentési terv szükséges. Visszaállításkor először az opciót kell kikapcsolni, majd a pontos saját release ID és kiadott hash alapján kezelni a fájlvisszaállítást. A képviseleti döntések és visszavonások megőrzendők.

Helyi próba `php tests/sharity-ngo-admin-representation.test.php`. Az izolált MySQL/MariaDB próba `SHARITY_NGO_ADMIN_TEST_PORT=<izolált port> php tests/sharity-ngo-admin-representation-mysql.test.php`. A második próba a repo helyi MySQL-fixture hozzáférését használja, és kizárólag a saját véletlenszerű nevű adatbázisában hoz létre adatot. 2026. december 2-án a próba elkülönített, loopbackre kötött MySQL Community Server 8.4.11 példányon sikeres volt. Ellenőrizte a séma ismételt alkalmazását, a hiányos egyedi index elutasítását, az ismételt kérelmet, a másik képviselő és NGO kizárását, az inaktív szervezet elutasítását, a döntések megőrzését és a visszavonás utáni új kérelmet. A Bástya éles telepítési visszaolvasása és a belépett staging próba külön követendő.

## Privát szakértői ügyiktatás

Az új WordPress-ügytár alapállapotban zárt. Az első csomag saját ügyet és mellékletet tárol, valamint az iktatás első időpontját rögzíti. Az esetleges későbbi válaszadás, értesítés, a szintetikus éles mód és a lezárt ügyek megőrzési feladata külön változás.

A `/wp-json/sharity/v1/ngo-admin/advice` útvonal csak az igazolt tulajdonos saját szervezetazonosítóját és az ügytár módját adja vissza. A `/{ngo_id}/cases` alatt az üres `POST` kéréshez 16–80 karakteres `Idempotency-Key` fejléc kell. A megőrzött ügy ismételt létrehozása ugyanazt a privát ügyazonosítót adja. A lejárt piszkozat a takarítás előtt 409-et ad, törlése után ugyanez a kulcs új piszkozatot hozhat létre. Az `/{case_id}/files/{slot}` útvonal a három, változatlanul hagyható hely egyikére `application/octet-stream` kérésben legfeljebb 3 MiB TXT, PDF, JPEG vagy PNG fájlt fogad. A fájl élő képviselettel, ellenőrzött tulajdonosi jogosultsággal, letöltésként érhető el.

Az `/{case_id}/submit` JSON-törzsében a `category` mező értéke `legal`, `finance`, `sales` vagy `marketing`, a `question` legfeljebb 12 000 UTF-8 bájt, az `attachments` pedig `slot` és `sha256` párok listája. Az iktatás az ellenőrzött fájlok teljes listáját rögzíti. Eltérő lista vagy másodlagos módosítás HTTP 409. Azonos beküldés ugyanazt az időpontot adja vissza. Minden saját válasz `private, no-store`. Visszavonás után az új képviseleti rekord sem fér hozzá a korábbi ügyhöz.

Helyi elfogadásnál az izolált MySQL porttal fut a `php tests/sharity-ngo-admin-advice-mysql.test.php`. A korábbi képviseleti próbák a regressziós ellenőrzések. Az új táblákat az elkülönített célon a `wp sharity ngo-admin advice-schema --apply` készíti elő. A tárhelyhez a `SHARITY_NGO_ADVICE_FILE_ROOT` kanonikus, alkalmazás által írható, 0700 módú könyvtárat vár. A gazda ellenőrzi, hogy azt egyik vhost sem szolgálja ki. A nyers HTTP fogadás és naplózás feltételei a valós ügyfogadás előtt ellenőrzendők.

Az `intake` értéket az új `sharity_ngo_admin_advice` opció `mode` mezője kezeli, a `participants` két külön `[ngo_id, representation_id]` párt tartalmaz. Amíg az egész pilot előfeltételei függők, ez az opció az éles rendszeren kikapcsolt állapotban marad. A meglévő képviseleti opció `pilot` értéke az ügytárra korlátozza az új ellenőrzést. A korábbi általános kérés és profil csak a saját eddigi feltételeivel működik. Visszazáráshoz az ügytár beállítása OFF-ra tehető, a táblák és fájlok megőrzésével. Az egy napnál régebbi be nem küldött piszkozatokhoz a korlátozott köteget feldolgozó `wp sharity ngo-admin advice-purge-drafts --apply` belépő tartozik. A későbbi aktiváláshoz a gazdának ütemeznie és próbálnia kell ezt a meglévő üzemeltetési úton.

## Szakértői döntés és portálos átadás

A döntés és levélfeladás saját kapcsolója alapállapotban zárt. Az új táblák külön WP-CLI lépéssel készülnek el, `wp sharity ngo-admin advice-delivery-schema --apply`. A korábbi ügytár sémája és adatai megmaradnak.

A WordPress JARVIS-döntési lapja egy konkrét ügyazonosítóhoz tartozik. A lapot a `sharity_ngo_admin_advice_operator` beállításban kijelölt WordPress-felhasználó láthatja a `sharity_ngo_advice_decide` jogosultsággal. Jóváhagyás, javításra visszaadás és elutasítás csak POST-tal, az ügyre, műveletre, verzióra és teljes tartalomlenyomatra kötött WordPress-nonce-szal végezhető. A `sharity_ngo_advice_recent_auth` szerveroldali illesztőnek az aktuális WP-munkamenethez és felhasználóhoz kötött, legfeljebb ötperces erős hitelesítést kell igazolnia. A pilotgazda valódi illesztőjének átvétele külön lépés. Alapbeállításban döntéshez nincs igazolás.

A megbízható WordPress-oldali hívók a `sharity_ngo_admin_advice_record_review()`, `sharity_ngo_admin_advice_decision_readback()`, `sharity_ngo_admin_advice_publish()` és `sharity_ngo_admin_advice_send_notice()` függvényeket használhatják. A Mini hitelesített kapcsolatának és a JARVIS operátori értesítésének bekötése következő csomag. A függvények a régi ügyet az eredeti képviselethez és tulajdonosi jogosultsághoz kötik. Az ügylet és a válaszverzió pontos azonosságát írás előtt ellenőrzik. A portál csak a ténylegesen átadott szöveget, forrásokat és időpontot adja vissza.

A portálos átadás a jóváhagyott verziót és az NGO-nak szóló egyetlen értesítési szándékot közös tranzakcióban rögzíti. A `sharity_ngo_admin_advice_contacts` privát WP-opció az eredeti képviseleti rekordhoz rendeli az ellenőrzött `email`, `version`, `verified_by` és `verified_at` mezőket. Érvényesített címzett hiányában az átadás sikerülhet, az értesítés függő helyett visszatartott állapotot kap. Cím- vagy verzióváltozás és a feladás lefoglalása előtt visszavont jogosultság esetén az adott értesítés nem jut el a levélküldőhöz. A levél csak a bejelentkezést kérő portál címét tartalmazza.

Az `attempted` és `ambiguous` állapot kézi egyeztetést igényel. A küldő ezeket újra nem veszi fel. A `wp_mail` sikerjelzése az átvevő levelezőrendszerig terjed, a tényleges postaládás átvételt a címzett igazolja. Visszazáráskor a döntési és a levélkapcsoló külön leállítható. A megőrzött ügyek, a korábban átadott válaszok és a kézbesítési állapotok megmaradnak.

A célzott MySQL-próba két fiktív NGO-val és helyettesített levélküldővel fut a meglévő `tests/sharity-ngo-admin-advice-mysql.test.php` belépőn. Az éles hitelesítés, a címzetti igazolás, a bejövő JARVIS-levélszűrés és a tényleges levelezés külön átvétel.

### Mini szolgáltatáskapcsolat

A `/wp-json/sharity/v1/ngo-admin/advice-mini/{ngo_id}/{case_id}` útvonal csak az üres `GET /decision` és a `revision`, `digest` JSON-törzsű `POST /publish` kérést kezeli. A `SHARITY_NGO_ADVICE_MINI_SITE` és `SHARITY_NGO_ADVICE_MINI_KEY` együtt nyitja meg a szolgáltatást. Környezetenként külön telepítésazonosító és külön, véletlen 64 karakteres kisbetűs hex kulcs szükséges. A kulcs csak a WordPress és Mini konfigurációba kerül. A kérés HMAC-aláírása a telepítéshez, módszerhez, REST-útvonalhoz, időbélyeghez és a nyers törzs lenyomatához kötött. Az elfogadott időeltérés 60 másodperc. Minden válasz `no-store`.

Az átadás feltétele a pontos revízió, a lenyomat, az aktív NGO-képviselet és a konfigurált operátor öt percen belüli jóváhagyása. A WordPress ezt az adatbázis-íráskor is ellenőrzi. Az operátor a lejárt döntést az ugyanahhoz a revízióhoz és előző döntési időhöz kötött űrlapon, friss erős hitelesítéssel újíthatja meg. A Mini csak döntési állapotot olvas és átadást kérhet. A levélfeladás továbbra is a külön WordPress-útvonal feladata.

Visszazáráskor a Mini kulcsának elvétele zárja a kapcsolatot. A döntési kapcsoló OFF állása az átadási tranzakciót is blokkolja. A korábbi ügyek, döntések és átadások megmaradnak.
