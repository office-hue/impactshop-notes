# #2524 Civil Admin W3 vállalati olvasás zárt forrás-előképe

## Érintett fájlok

A meglévő összeállító a `report-company-fixture.php`, `report-company-authority.php` és `report-export.php` modulokat a `wp-content/mu-plugins/sharity-ngo-admin.php` fájlba építi. A védett helyi állapotnapló a `docs/bastion-guard-status.md`. A #374 W2 közzétételi modulja változatlan.

A szintetikus `GET /wp-json/sharity/v1/company-reports/{scope,annual}?year=YYYY` a meglévő aktív munkamenethez és a cég, év, NGO-kör, kijelölési revízió szerződéséhez kötött. A szűrt éves snapshot a kijelölés pontos revíziójához tartozik. Az előzetesen ellenőrzött szintetikus döntés auditja és a kijelölés egy tranzakcióban készül, ismétléskor ugyanaz a revízió olvasható vissza. A revokáció új tombstone. A fő kockázat az idegen vagy elavult kijelölés használata és a részleges auditírás. A csomag csak az elkülönített szintetikus tárolót és olvasót tartalmazza. A későbbi éles döntési forrás, a postaláda, a küldősor és a közös Web külön átadáson áll.

## Smoke

A csomag SHA-256 lenyomata `5981f9f79184b5a5131d2c82c8f9cd236336dced0d2cabf81d8ec9ce293cbef8`. A builder, a PHP-lint, a meglévő nyolc zárt route, a 135 csomagolt W0–W3 és a 34 elkülönített SQLite írópróba ellenőrzött. Az író vizsgálatában a függő kézbesítési sor kiadás és visszavonás alatt is változatlan. Az új pontos WordPress/MySQL futás és a Web-pár függő. A korábbi nyugta `evt-caa20907-4f64-4bed-913a-6dd8167f98de` szűrt szintetikus DTO-ja átvehető az olvasói próbához.

A külön jóváhagyott páros próbában A a saját éves nézetet és az új revízióhoz tartozó CSV-t látja. A másik élő szintetikus munkamenet és a visszavont szerep elutasítandó. A korábbi CSV a revízióváltás után 409. Ismétléskor egy audit és egy kijelölési revízió marad. Ellenőrizni kell a zárt W2 útvonalakat, a ki nem választott NGO rejtettségét, valamint a nulla postaláda-, dispatch-, küldés- és egress változást.

## Visszaállítás (rollback)

Az előd az exact #374 `ded3d641acf979b3b0769811047d0988c3f9c85e` MU, SHA-256 `457d6eec51670d2e9e53291cec359773e836505d81bea25b1ce1997a00592c49`. Az elkülönített próba erre az elődre áll vissza, külön szintetikus DB-mentéssel és séma-, valamint adatparitással. Élő kiadás és éles hozzáférés külön döntést igényel.
