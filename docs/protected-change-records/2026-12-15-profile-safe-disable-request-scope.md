# Profil vészkapcsoló és a REST-önellenőrzés

## Érintett fájlok

A `wp-content/mu-plugins/000-impactshop-owner-policy.php` fájlban a `rest_api_init` meglévő önellenőrzése a hiányzó REST-szerver esetén az adott kérésben elutasítja a védett Profil-műveleteket. Új kérésnél a natív ellenőrzés újra lefut. A hibás REST-szerverobjektum, a hiányzó kötelező útvonal és az eltérő metódus vagy callback továbbra is beállítja a tartós tiltást. A kézi kapcsoló, a konfigurációs felülbírálás, az Identity tranzakciói és a natív admin-, szolgáltatói és publikus route-jogok megmaradnak.

A meglévő kapcsoló sikeres tartós bekapcsolásakor a szervernapló rögzíti a rögzített listából vett okkódot és az UTC-időt. Az okkód az érvénytelen szerverobjektumot, a hiányzó útvonalat vagy az eltérő kezelőt jelzi. A többi hívásnál `unclassified`. Az előző éles esemény kiváltó oka igazolatlan.

A `tests/impactshop-owner-policy-runtime.test.php` a tényleges MU-fájl hívásait futtatja, a `tests/impactshop-owner-policy-inventory.test.py` követi a megmaradó tartós hibakezelési ágat. A Bástya leltárában kizárólag az egy érintett PHP-fájl lenyomata frissül.

## Rollback

A jelölt futtatófájl SHA-256 lenyomata `0b5f582322b2cf8342d764d4c6e8a16294e054c737b02ae94fe58b564d7afa68`. Az ellenőrzött éles előkép `370608ba08bf75ec537846669f67f81bf45b863c55b0ac47b96a52a86372705c`. Az elkülönített éles ablakban ellenőrizd az előképet, a Bástya zárát és a kapcsoló állapotát. A PHP-fájl Bástya-mentése és előképvizsgált cseréje után olvasd vissza a lenyomatot, a PHP-lintet, a `0444` módot és a szülő védelmét. Eltérésnél a saját kiadott lenyomatból állítsd vissza az egy korábbi fájlt a hozzá tartozó manifesttel. Az opció visszaolvasása önálló lépés. A fájlkiadás és a rollback nem igényel opcióírást.

## Smoke és kézi elfogadás

- Helyi PHP-próba a hiányzó szerver alatti, egy kérésre korlátozott elutasításra, a következő kérés belépési útjára, a tartós védelmet kiváltó esetekre, a változatlan szolgáltatói és adminjogra, valamint a hibás és ismétlődő írás naplózására.
- Kiadás után a normál Profil-belépés engedélyezett, üres adatos ellenőrzése, majd a Profil gazdájánál a jogosult tesztmunkamenet belépése és az engedélyezett visszatérés. A tartós tiltás bekapcsolását és a hibás REST-leltárt csak elkülönített tesztben ellenőrizzük.
- A statikus leltárteszt a kiinduló és a jelölt forráson ugyanott, az Identity-ben már engedélyezett `app.sharity.hu` címre vonatkozó régi állításon áll meg.
