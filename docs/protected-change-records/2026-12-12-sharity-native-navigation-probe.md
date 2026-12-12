# Sharity natív HTTPS navigációs próba

Az új, ideiglenes `wp-content/mu-plugins/impactshop-sharity-guest-navigation-probe.php` egyetlen fiktív ChatGPT-kattintás célja. A fizikai WordPress gyökér és az app-prefix HTTPS-szerződés kizárólag stagingen működik. Az eldobható link nyers értéke az operátornál marad. A fájl a Bástya atomikus telepítésekor friss módosítási időt kap, a próba legfeljebb 600 másodpercig válaszol.

A fiktív source URL az első, ugyanezen hosthoz tartozó tesztlinket adja. Az aktivált első GET belső 303-at, a rövid hitelesített belső hop 200-at ad. A nyugtában csak a GET, navigate, document, user activation és prefetch logikai jelek szerepelnek. A tényleges navigáció jelhiánnyal ártalmatlan 200-as résznyugtát adhat. Passzív GET, HEAD és prefetch esetén nincs Location. Válaszfejlécek private no-store és no-referrer. A mérő nem használ WordPress-opciót, affiliate kódot, adatbázis-írást vagy külső hálózati kérést. A fejlécek böngészőjelek, személyazonosításra nem szolgálnak.

## Érintett fájl és smoke

Az új MU fájl mellett a `docs/bastion-guard-status.md` csak a saját kiadási védelmet rögzíti. A közös guard, hashleltár, régi route, termékfájl és üzleti tároló változatlan. Az exact staging sávban a két passzív kontroll 204/Location-hiányt jelent. Az egyetlen tényleges Marketing-kattintásnál a két stop, esetleges jelhiány és a végső bool-nyugta külön olvasandó vissza.

## Rollback

A meglévő exact-file kiadás az eredeti hiányt ellenőrzi és a saját manifestben rögzíti. A próba után az előző hiányra kell visszaállítani a fájlt az aktuális SHA ellenőrzésével. A befejezést a natív manifest és a fizikai hiány egyezése igazolja.
