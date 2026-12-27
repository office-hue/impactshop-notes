# Civil Admin privát profilpiszkozat

Érintett fájl a docs/bastion-guard-status.md kiadási bejegyzése.

A profil GET és POST útja a két éles képviselet saját fiókját és az aktív szervezetet ellenőrzi. Az éles Web a saját Sharity-munkamenettel és CSRF-ellenőrzéssel hívja a WordPresst. A piszkozat mentésekor a tulajdonosi jogosultság és a képviselet zárolt ellenőrzése előzi meg a verziózott írást. Az idegen és visszavont hozzáférés, az elavult verzió és a félbeszakadt mentés a fő kockázat. A Preview útja és a külön publikációs kapu megmarad.

## Rollback

A meglévő összeállító a profile.php modult az egyetlen MU-fájlba építi. A Bástya előd SHA-256 a7ac86d6db7912c967fa9c9ea9209d40b157f9306932b33844daa6a7ea37b7ad, a jelölt bc455a4118fc5043689a77b6810d4e6474a2208dfcacf47764756e752c6adcab. A gazda friss saját 0600 mentést, exact elődöt, fájlmódot és szabad zárat ellenőriz. Zárt telepítés után a jogosult operátor a wp sharity ngo-admin profile-pilot-schema --apply paranccsal hozza létre a privát táblát. A két aktív párhoz csak a közös Web-ellenőrzéssel nyitható a sharity_ngo_admin_profile_pilot opció 1 értéke. Visszaállításkor a saját opciót először zárjuk, majd az egyező jelöltből állítjuk vissza a mentett MU-t. A piszkozatok és a képviseletek megmaradnak.

## Smoke

A PHP csomag, képviselet, 7 Preview célhely, a saját izolált MySQL kétfiókos próba és a meglévő Preview teszt sikeres. A szintetikus próba a két saját mentést, az idegen és harmadik szervezet elutasítását, a verzióütközést, a visszavont jogosultságot és az OFF állapotot ellenőrizte. Élesben mindkét saját Civil Admin nézeten a saját szervezet, szerkesztő, mentési állapot és az idegen tiltás ellenőrzendő. A kézi próba saját piszkozat mentése és újratöltése. A publikus profil, Advice és riportok külön útjai zártak maradnak.
