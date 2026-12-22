# #2524 — Civil Admin W1 védett változási rekord

Az érintett fájlok a `docs/bastion-guard-status.md` és a GitHub modulvédelme alá eső `wp-content/mu-plugins/sharity-ngo-admin.php`, `report-routes.php`, `report-private-wire.php` és `report-private-store.php`. A három forrásmodul útja `wp-content/mu-plugins/sharity-ngo-admin/`.

## Hatókör, kockázat és smoke

A két privát riportmodul a meglévő összeállítóval kerül az egyfájlos Civil Admin MU-ba. Az elkülönített `report_stage` körben a W0 képviseleti és ügyverzió-védelem fogja közre a PDF feltöltését és letöltését, az offline tervezetet és annak lenyomathoz kötött jóváhagyását. A beküldés külön művelet. A PDF webrooton kívüli privát tárolóba kerül. A szintetikus tervezethez a pontos fájllenyomat, az időszak és a fiktív NGO-közlés egyezése kell. A W0 szerződéspróba ellenőrzi a W1 kapcsoló nélküli útvonalakat.

Az elsődleges kockázat az idegen vagy visszavont hozzáférés, a kiszivárgó bizonylat és az elavult verzió jóváhagyása. A szintetikus natív körben 66 WordPress REST és 19 összekötött Web–WordPress ellenőrzés sikerült. Saját hozzáférés 200, idegen 404, visszavont vagy önálló WordPress-admin 401. A próba ellenőrizte a bájtazonos PDF-letöltést, a feltöltés és a jóváhagyás újrajátszását, az elavult kérést, az eltérő periódus kizárását és a külön beküldést. A külső hívások és küldések száma nulla.

A W1 MU SHA-256 `32bcb22ab1d11638c7a358dce73e9c42284fbb7035e6e0f335e91397b6aef757`. A saját Bástya-mentésből visszaállított W0 MU SHA-256 `f625ba4f269603b641c34eeafc51362e9068fcd9cb6956f3f366f275b78d9d99`, módja `0444`. A 22 táblás, 167 soros szintetikus adatbázis sémája és adatai egyeztek. A nyers MySQL sémakiírás 120 helyen expliciten jelölte a már korábban érvényes karakterkészletet. A Payment-fájl lenyomata egyezett, a próbakör lezárult.

A szintetikus előnézetben kézzel ellenőrizhető a saját ügy megnyitása, a PDF privát letöltése, az E1 forráshely megjelenése, a jóváhagyás piszkozatállapota és a külön beküldés. Az éles képviseleti és Impact Shop elfogadás külön függő.

## Rollback

A szintetikus fájlcserét a meglévő Bástya a saját W1 jelöltről a mentett W0 elődre állította vissza. A próba adatbázisa külön mentésből állt vissza. A forrás visszavonása szükség esetén külön, szűk PR-ban történik a W1 diff visszavonásával. A tárolót és az éles fájlt érintő művelethez külön gazdai jóváhagyás szükséges.
