# Civil Admin két szervezetes képviseleti kérelmezés

## Érintett fájlok

A `wp-content/mu-plugins/sharity-ngo-admin/representation.php` módosítását a meglévő összeállító építi a `wp-content/mu-plugins/sharity-ngo-admin.php` fájlba. A `docs/bastion-guard-status.md` rögzíti a kiadási utat. A képviseleti REST-kezelő az egyetlen módosított belépő. A tulajdonosi ellenőrzést és a nyitott kérelmek egyedi indexét a meglévő szolgáltatás biztosítja.

Az általános kapcsoló az összes aktív NGO-t elérhetővé tenné. A két egész azonosítóból álló lista a kérést még az adattár elérése előtt korlátozza. A kezelő csak a hitelesített személy saját kérelmét adja vissza. A döntés és a visszavonás operátori útja változatlan.

## Smoke

A `tests/sharity-ngo-admin-representation.test.php` ellenőrzi a két szervezet saját GET és POST útját, az ismétlést, a másik személy kizárását, a hibás listát, a harmadik szervezet elutasítását és a hiányzó tulajdonosi igazolást. A csomagteszt, a PHP-lint és az összeállító ellenőrzése sikeres.

Az éles ellenőrzés a kanonikus Sharity-belépés után a két kijelölt szervezet kiválasztását és a saját kérelem állapotát vizsgálja. A névtelen kérés 401, a listán kívüli szervezet hitelesített kérése 404. Az ügytár zárt állapota és a korábbi riportvégpontok ellenőrzendők. Az első valódi kérelmet a kijelölt képviselő indítja.

## Visszaállítás (rollback)

A kiadás előtti MU SHA-256 `5981f9f79184b5a5131d2c82c8f9cd236336dced0d2cabf81d8ec9ce293cbef8`. A jelölt SHA-256 `58de3541621a5771279247c2d8e5cb7d87f97115b5d7d4c2a9f673e5e6f0fa5e`. A gazda friss saját 0600 mentést és pontos elődazonosságot ellenőriz a Bástya kiadás előtt. Hiba esetén az egyező saját opciót visszazárja, a jelölt hashéről az elődöt visszaállítja, majd ellenőrzi a 0444 fájlmódot, az 0555 szülőt és a 503 `representation_disabled` választ. A már létrejött kérelmek megmaradnak.
