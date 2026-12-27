# Civil Admin · #2524 zárt beszámolócsomag

Érintett fájl a docs/bastion-guard-status.md kiadási bejegyzése. A forrás a report-evidence.php, report-routes.php és report-store.php modul, az összeállított sharity-ngo-admin.php és a sharity-ngo-admin-preview-mysql.test.php célpróba.

A privát szöveges beszámoló a meglévő profilhoz kötött aktív képviseletet és külön riportjogot igényel. Lezárt állapotban a riportútvonalak nem regisztrálódnak. A támogatási olvasó izolált CLI tesztadatbázisra korlátozott. A fő kockázat az idegen hozzáférés, a késői jogosultságvesztés, a hibás összeg és az aktív profil sérülése. A két tétellánc közös indulása külön döntés. Az evt-f19b9f5e… kizárólag zárt telepítésre szól.

## Rollback

A #378 előd bc455a4118fc5043689a77b6810d4e6474a2208dfcacf47764756e752c6adcab, a jelölt 15cd405c3598ed2626724e0a1e4bb6bea5ae371aa6de3d1d8bc2d1a55d9bf98c. A meglévő egyfájlos MU-kiadás előfeltétele a szabad zár, a friss 0600 mentés, a 0444/0555 mód, az egyező előd, a két aktív képviselet és a zárt riportbeállítások. Eltérésnél a saját utóképről a korábbi MU áll vissza, majd a profil és a kapcsolók újra ellenőrizendők. Nincs sémamódosítás, új jogosultság vagy adatírás.

## Smoke

A csomag összeállítása, PHP ellenőrzés, képviselet, önálló csomag, 50 riport-, 26 folyamat- és 7 célhelypróba sikeres. A változatlan izolált 47+37+10 és a 22 szűrt válasz nyugtája az evt-1d977da0… és az evt-dd44767d… eseményben szerepel. Élesben a betöltött MU egyezése, a két saját profil, a zárt riport, a hiányzó támogatási olvasás, az idegen tiltás és az anonim 401/404 ellenőrzendő. Kézi ellenőrzéskor a két saját Civil Admin nézeten a profilszerkesztő látható, a riport nem nyitható meg. Mentés és küldés nélkül ellenőrizhető.
