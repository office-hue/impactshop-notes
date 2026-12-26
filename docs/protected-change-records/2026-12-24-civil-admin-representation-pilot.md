# Civil Admin két szervezetes képviseleti kérelmezés

## Érintett fájlok

A `wp-content/mu-plugins/sharity-ngo-admin/representation.php` és a mellette lévő `representation-store.php` módosítását a meglévő összeállító építi a `wp-content/mu-plugins/sharity-ngo-admin.php` fájlba. A `docs/bastion-guard-status.md` rögzíti a kiadási utat. A képviseleti REST-kezelő az egyetlen módosított belépő. A tulajdonosi ellenőrzést és a nyitott kérelmek egyedi indexét a meglévő szolgáltatás biztosítja.

Az általános kapcsoló az összes aktív NGO-t elérhetővé tenné. A pilot a két külön személyt a saját szervezetéhez köti. A fő kockázat az idegen ügyhöz hozzáférés és a korai beadás. A közvetlen REST-kezelő a párt az adattár előtt vizsgálja. Az aktív katalógust és a visszavonást a beszúrás is ellenőrzi. A döntés és a visszavonás operátori útja változatlan. Az ügytár és a riportok a saját kapcsolóikat használják.

## Smoke

A `tests/sharity-ngo-admin-representation.test.php` ellenőrzi a két saját GET és POST útját, az ismétlést, a fordított párok kizárását, a hibás beállítást, a harmadik szervezet elutasítását, az olvasási fázist és a hiányzó tulajdonosi igazolást. A csomagteszt és az összeállító ellenőrzése sikeres. A `tests/sharity-ngo-admin-representation-mysql.test.php` elkülönített adatbázison ellenőrzi a nyitott sort, az ismétlést, az inaktív szervezetet és a visszavonást.

Élesben előbb a kanonikus Sharity-belépés és a két saját tulajdonosi egyezés szükséges. A két saját állapot és a két fordított 404 ellenőrzésekor a beadási gomb rejtett. A kérelmezés megnyitása után csak saját, igényelhető állapotnál jelenik meg a gomb. A névtelen kérés 401. Az ügytár zárt állapotát, a riportvégpontokat és a Shopot is ellenőrizni kell. Az első valódi kérelmet a kijelölt képviselő indítja.

## Visszaállítás (rollback)

A kiadás előtti MU SHA-256 `5981f9f79184b5a5131d2c82c8f9cd236336dced0d2cabf81d8ec9ce293cbef8`. A jelölt SHA-256 `a7ac86d6db7912c967fa9c9ea9209d40b157f9306932b33844daa6a7ea37b7ad`. A gazda friss saját 0600 mentést és pontos elődazonosságot ellenőriz a Bástya kiadás előtt. Hiba esetén az egyező saját opciót visszazárja, a jelölt hashéről az elődöt visszaállítja, majd ellenőrzi a 0444 fájlmódot, az 0555 szülőt és a 503 `representation_disabled` választ. A már létrejött kérelmek megmaradnak.
