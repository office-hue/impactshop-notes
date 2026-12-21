# Választható civil szervezetek a vendég Shopping útvonalon

## Érintett fájl és szerződés

Az `impactshop-sharity-affiliate-runtime.php` egy új publikus GET-et regisztrál
a `/wp-json/sharity/v1/shopping/selectable-ngos` útvonalon. A kezelő egy
SELECT-ben olvassa a `vb2026` aktív kampánysorhoz tartozó aktív, listázható és
választható szervezetek stabil ID-ját, kanonikus slugját és törzsbeli nevét.
A rendezés numerikus ID szerint történik. A válasz teljes listát ad, legfeljebb
10 000 sorral. A 10 001. találat, az üres eredmény, a forrás- vagy rekordhiba,
a hiányos időadat és az ID- vagy slugduplikáció 503-at ad. A kezelő saját
művelete egyetlen SELECT, amely sem sessiont, sem importot nem indít.

A sikeres válasz `schemaVersion: 1`, `sourceAt`, `validUntil`, `ngos`
mezőket ad. Az ID decimális szöveg, a három jogosultsági jelző igaz. A
`sourceAt` a SELECT adatbázisideje UTC-ben, egész másodperccel. A
`validUntil` öt perccel későbbi és a BFF által használható lekérdezési
ablakot jelöli. A szerződés az upstream CSV frissességéről külön állítást
nem tesz. A válasz HTTP-cache szabálya `private, no-store`.

A nyilvános válaszban az igazolt örökölt idézőjelpár javítása csak a
megjelenített nevet érinti. A név eleji U+0084 és a szóközzel folytatódó
U+0094 pár a Windows-1252 megfelelője szerint U+201E és U+201D lesz.
A név többi karaktere és az adatbázisban tárolt név megmarad. Egyéb
tiltott Unicode vezérlő-, formázó vagy HTML-határoló karakter esetén 503
érkezik. A szigorú BFF-ellenőrzés változatlan.

A régi fiókos `/shopping/ngos` és az aktiválás a saját session-szerződés
szerint működik. Az aktiváló tranzakció aktív ID-t és kanonikus slugot köt.
Az új BFF a választáskor és a belépésből visszatérve friss jogosultságot
ellenőriz. A publikus lista NGO-jogosultságot ad a megjelenítéshez,
a partneri és vásárlási feltételek ellenőrzése külön szerződés.

## Kockázat és ellenőrzés

A REST kérés a WordPress szokásos bootstrapján megy át. A meglévő bootstrap
a katalógusséma hiányakor migrációt, illetve hiányzó affiliate séma vagy
ütemezés esetén a megfelelő meglévő karbantartást indíthatja. A kiadási
célpróba előfeltétele a ténylegesen működő séma és cron előállapotának
írásmentes ellenőrzése. A forrásváltozás a REST kezelőre és a regisztrációra
korlátozódik. Az import, cron, cookie, session, átirányítás, ledger,
szavazat, pont és provider futtató a meglévő forráson marad.

A helyi PHP fixture a regisztrált névtelen route-ot, a pontos DTO-t,
a megőrzött slugot, UTC-t, a 10 000-es határt és a hibás eseteket igazolta.
A SELECT szűrését és numerikus sorrendjét külön SQLite `query_only`
fixture futtatta, változatlan írásszámlálóval. Az affiliate funkcionális
és Bástya regresszió szintén átment.

A névjavítás célpróbája 247 rekordos szintetikus listával ellenőrzi a
javított idézőjelpárt, a normál ékezetes neveket, a Curling publikus
azonosítóját és a tiltott karakterek 503 válaszát. A próba az egyetlen
változatlan SELECT-et és a forrásadatok érintetlenségét is ellenőrzi.
A #2529 szigorú BFF-projekciója a korábbi választ elutasította, a javított
válaszból a javított név, egy normál név és a Curling azonosítója
egyaránt kereshető volt.

## Smoke és UI ellenőrzőlista

A későbbi kiadási célpróba a védett stage-en külön ellenőrzi a névtelen HTTP
200/no-store teljes listát, a forrásidőt, a Curling azonosítóját és a fiókos
választó szokásos működését. Hibás vagy hiányzó fixture-forrásnál 503 a
várt eredmény. A BFF integráció után a bejelentkezés előtt nyitott Shopping
választóban keressük meg a szervezetet, majd a védett tesztfiókos visszatéréskor
ellenőrizzük a friss kiválaszthatóságot. A finance, redirect és provider
kiadás nem része ennek a forráscsomagnak.

## Rollback

A forrásváltozás önálló commitként visszaállítható. A későbbi
Bástya fájlszintű kiadásnál az eredeti PHP-t privát 0600 mentésből kell
visszatenni a saját kiadott hash egyezésekor, majd az eredeti 0444 fájl
és a fiókos olvasó visszaolvasása következik. A forráscsomaghoz
WordPress-séma és adatmódosítás nem tartozik.
