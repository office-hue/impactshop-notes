# Sharity natív HTTPS navigációs próba

Az új, ideiglenes `wp-content/mu-plugins/impactshop-sharity-guest-navigation-probe.php` egyetlen fiktív ChatGPT-kattintás célja. A fizikai WordPress gyökér és az app-prefix HTTPS-szerződés kizárólag stagingen működik. Az eldobható link nyers értéke az operátornál marad. A fájl a Bástya atomikus telepítésekor friss módosítási időt kap, a próba legfeljebb 600 másodpercig válaszol.

A fiktív source URL az első, ugyanezen hosthoz tartozó tesztlinket adja. Az aktivált első GET belső 303-at, a rövid hitelesített belső hop 200-at ad. A nyugtában csak a GET, navigate, document, user activation és prefetch logikai jelek szerepelnek. A tényleges navigáció jelhiánnyal ártalmatlan 200-as résznyugtát adhat. Passzív GET, HEAD és prefetch esetén nincs Location. Válaszfejlécek private no-store és no-referrer. A mérő nem használ WordPress-opciót, affiliate kódot, adatbázis-írást vagy külső hálózati kérést. A fejlécek böngészőjelek, személyazonosításra nem szolgálnak.

## Érintett fájl és smoke

Az új MU fájl mellett a `docs/bastion-guard-status.md` csak a saját kiadási védelmet rögzíti. A közös guard, hashleltár, régi route, termékfájl és üzleti tároló változatlan. Az exact staging sávban a két passzív kontroll 204/Location-hiányt jelent. Az egyetlen tényleges Marketing-kattintásnál a két stop, esetleges jelhiány és a végső bool-nyugta külön olvasandó vissza.

## Rollback

A meglévő exact-file kiadás az eredeti hiányt ellenőrzi és a saját manifestben rögzíti. A próba után az előző hiányra kell visszaállítani a fájlt az aktuális SHA ellenőrzésével. A befejezést a natív manifest és a fizikai hiány egyezése igazolja.

## Az első kérés diagnosztikai nyugtája

A korábbi natív kattintás első kérése 204-gyel zárult, a pontos navigációs jel nem maradt a hozzáférési naplóban. Az új delta az érvényes, kanonikus, staging `start` GET öt logikai mezőjét rögzíti az eredeti elágazás előtt. A passzív GET és az előtöltés eredménye változatlan. HEAD, hamis kulcs, alias, másik host vagy lejárt mérő nem ír nyugtát.

Az operátor a kattintás előtt a webgyökereken kívüli `/home/sharityh/tmp` alatt saját `0700` alkönyvtárat és benne egy üres, normál `0600` `request-flags.log` fájlt készít elő. A Bástya release manifest külön, a saját release-könyvtárban marad. A plugin csak létező nem szimbolikus fájlba ír, fájlzár alatt legfeljebb 32 rövid sort. Egy sor állandó markerből és öt booleánból áll. A nyugtában nincs időbélyeg, URL, kulcs, IP, cookie vagy nyers fejléc. Az origin kéréssorrend és a szűk műveleti sáv adja a korrelációt. WordPress-opció, adatbázis, guard vagy hitelesítési feltétel nem változik. A Bástya rollback után az eldobható log és privát locator takarításra kerül; az érték nélküli kivonat és a release-manifest megmarad.

## Normál Chrome összehasonlítás

Egy normál Chrome-os, fiktív ChatGPT-kattintáshoz új eldobható challenge és külön Bástya release tartozik. A privát napló ugyanazon fix útvonalát az eredeti hiány ellenőrzése után, üres fájllal kell előkészíteni. A forrásolvasás és a kattintás közötti baseline, az öt jel és az origin státusz együtt értékelhető. A kiadás végén az eredeti fizikai hiányt vissza kell állítani.

## A PHP és a WordPress REST jeleinek összevetése

Ugyanaz a kanonikus staging start GET egyetlen privát sorban adja a PHP környezet és a WordPress REST összevetését. A mode, dest és user mezőknél 0 a hiányzó, 1 az egyező, 2 a jelen lévő, de eltérő jel. A cél (dest) mezőben 3 a szabványos `empty` kategória. A GET és a prefetch eredménye logikai. A PHP környezet a webszerveren már áthaladt kérés állapota. A Chrome kimenő kérésével csak az ugyanazon kérésből megfigyelt, engedélyezett mezők vethetők össze. A válaszágak, az időkorlát, a privát napló helye és a rollback változatlan.

## Elkülönített HTTPS és worker kontroll

Az ideiglenes mérés saját, véletlen staging útvonalcsaládot használ. A HTTPS tesztlapon az operátor előbb visszaolvassa a gyökér worker állapotát, majd csak a próba pontos scope-jára regisztrál egy fetch-kezelő nélküli workert. A közvetlen link és a natív Agent link ugyanarra az inert első végpontra mutat. A végpont az első sikeres navigációt csak a saját Fiktív bolt oldalra irányítja. A próba után az operátor ellenőrzi a saját regisztráció megszűnését és bezárja a saját lapokat. A gyökér worker, a vendégút kódja és a staging fájlkiadás visszaállítása változatlan.

## A #332 terméklogikájának szintetikus böngészős próbája

A staging mérő kizárólag érvényes, nem hitelesített saját kérésnél hívja a változatlan #332 offer, start és continue műveleteit. A teszt saját útvonalát és a szintetikus civil szervezetet a kérés idejére köti a modulhoz. A futás a közös WordPress-adatbázis helyett a webgyökéren kívül előkészített saját SQLite-fájlba rögzíti az egyetlen szintetikus kötést. A teszttároló egyetlen sort enged atomikusan, az azonos handoff a meglévő sorra mutat. A MariaDB viselkedését a korábbi külön natív próba bizonyítja.

A második termékválaszt a kliens soha nem kapja meg. Csak az exact szintetikus NGO, program, csatorna és SAT1-hash visszaolvasása után készül új válasz a saját Fiktív bolt címmel. A host kiadás, a saját worker és a privát SQLite-fájl külön ellenőrzéssel állítható vissza.
