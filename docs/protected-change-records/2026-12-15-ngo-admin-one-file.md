# Civil Admin egyfájlos WordPress-kiadás

## Érintett fájlok

- A `wp-content/mu-plugins/sharity-ngo-admin.php` ugyanaz a WordPress MU-belépő. A #325 tíz eredeti komponensét az előző betöltési sorrendben tartalmazza. A WordPress egyszer tölti be. A stagingen meglévő komponenskönyvtárból a csomag semmit sem tölt be.
- A `scripts/build-sharity-ngo-admin.py` a meglévő tíz modulfájlból ellenőrzi a csomagot. Regeneráláshoz a `--write` kapcsolót add meg. Az ellenőrzés jelzi a forráskészlet vagy az összeállított fájl eltérését.
- A `tests/sharity-ngo-admin-package.test.php` a top-level fájlt kétszeri `require_once` hívással nyitja meg a jelen lévő régi modulok mellett. Ellenőrzi a REST-regisztrációt, a kikapcsolt képviseleti végpontot és a Mini döntés olvasásának hitelesítési feltételét.
- A `docs/impactshop-guard-hashes.json` és a `docs/impactshop-guard-hashes.sha256` az egyetlen telepítendő PHP-fájl lenyomatát követi. A `docs/bastion-guard-status.md` rögzíti az új csomag kiadási határát. A képviselet, a kézi erős hitelesítés, az ügytárolás és a Mini döntési szabályai a meglévő forrásbájtokból származnak. A mellékletek saját, webrooton kívüli tárhelyet használnak.

## Smoke és elfogadás

Helyben futtasd a `python3 -B scripts/build-sharity-ngo-admin.py`, a `php -l wp-content/mu-plugins/sharity-ngo-admin.php`, a `php tests/sharity-ngo-admin-package.test.php` és a `php tests/sharity-ngo-admin-representation.test.php` parancsot. A csomag stagingen a régi mappa jelenlétében is egyetlen bejegyzést ad minden REST-útvonalhoz. Kikapcsolt képviseletnél 503 és `private, no-store`, konfigurálatlan Mini olvasónál 404 az elvárás. A publikációs, küldési és pénzügyi beállítások a kiadás előtti állapotukban maradnak.

Az aktiválás előtt az elkülönített staging A és B szintetikus fiók a saját szervezetét olvashatja, a másik ügyére irányuló kérése elutasítandó. A kézi döntési próbán az aktuálisan kijelölt operátor a meglévő újrahitelesítést használja. Az A exact saját revízió, a függő B és a tiltott keresztátadás olvasási nyugtája szükséges. A próba körében a levélküldés és a publikálás kikapcsolva marad.

## Kiadás és rollback

Staging cél a `/home/sharityh/app-staging` alatt a régi betöltő helye. A visszaolvasott előkép SHA-256 értéke `a66b60eab3e3f2777f1e93066ebcc1db549b55c003575449cfa6fdf90822ddb2`. A saját Bástya-manifesthez tartozó 0600 mentés után atomikusan cseréld a fájlt. Ellenőrizd a `0444` módot, a lenyomatot, a szülő módját és a fenti olvasásokat. Eltéréskor a saját kiadott lenyomatból állítsd vissza a régi betöltőt. A staging alkönyvtár a régi előképpel újra használható.

Éles cél a `/home/sharityh/app` alatti azonos fájlnév. A staging elfogadása és az önálló éles ablak előtt olvasd vissza az éles fájl fizikai hiányát és a szülő védettségét. Az exact Bástya-kiadás az egy 0444 PHP-fájlt helyezi el. A visszaállítás a saját telepített lenyomatból fizikai hiányra állítja vissza az eredeti állapotot. Az ellenőrzött csomag SHA-256 értéke `b65bcacaae2b78c2fdd3fc234d70e455013ca6cbf29d99fb0ea61f1a59adce6c`. A forráskiadást külön kell igazolni az aktiválástól.
