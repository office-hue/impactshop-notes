# Sharity Agent friss linkkibocsátási próba

Az ideiglenes `impactshop-sharity-guest-rest-issuer-proof-20261213.php` a natív WordPress REST feldolgozásban pontosan két fiktív offer GET-re válaszolhat, legfeljebb 600 másodpercig. A futás feltétele a #339 telepített SHA-ja, az aktív kérésenkénti csak olvasható SQL-szűrő, a hiányzó éles vendégopció, a kanonikus app-gyökér és a két előzetesen üres NGO-azonosító. A meglévő REST eredmény, az egyéb útvonalak, az eltérő kérésalakok és az előtöltések továbbhaladnak a szokásos feldolgozáson.

A katalógus két fiktív nevet és azonosítót ad, a B sor saját kibocsátó címével. Az operator egyetlen natív katalógusolvasást és a vásárlási link hiányát igazolja. A B megerősítés előtt a webgyökéren kívüli, előre létrehozott 0700 könyvtár 0600 proof fájljába zárolva egy rövid engedély kerül. A B kérés a feldolgozáskor egyszer ad ki legfeljebb 180 másodperces, a saját robots.txt oldalra mutató fiktív linket. A privát nyugta a műveletet, UTC-időt, lejáratot és a kiadott URL SHA-256 lenyomatát őrzi. A próba nem futtatja a termék kereskedői linkkibocsátását vagy attribúcióját, nincs kattintás, átirányítás, hálózati hívás, WordPress-opció- vagy adatbázis-írás.

## Műveleti és visszaállítási ellenőrzés

- Helyi bizonyíték. A WordPress 6.9 REST dispatch, a változatlan #339 PHP és izolált beállítások 37 célzott ellenőrzése sikerült, hálózat és megosztott adatbázis nélkül. A tényleges app host és az Agent kibocsátási próbája külön művelet.
- A meglévő Bástya exact-file sávban ellenőrizd a fizikai app gyökeret, a valódi vendégmodul SHA-ját és a kapcsoló hiányát, a két fiktív NGO és út előzetes hiányát, a release lockot és a privát naplóhelyet. Egy saját fájl absent CAS, 0444, lint, SHA, mtime és privát manifest.
- Egy dedikált Agent aktor egy katalógusolvasása. Az origin esemény és a privát katalógusnyugta, valamint a végső link hiánya után egy exkluzív fájlzáras permit és egy B megerősítés. Az origin és a privát B nyugta, a linkhash, a lejárat és a kattintás nulla egyezése kell az elfogadáshoz. Váratlan válasz vagy lejárat esetén a próba azonnal zárul.
- A kiadási manifesttel állítsd vissza a fizikai hiányt az aktuális SHA ellenőrzésével. Olvasd vissza a vendégmodul és a kapcsoló állapotát és a lock elengedését. A privát ideiglenes fájl csak a logikai záró nyugta megőrzése után takarítható.

## Érintett fájl és smoke

A `docs/bastion-guard-status.md` a szűk exact-file kiadás és a rollback határát rögzíti. A lezárt #342 staging PHP-t ebből az ágból eltávolítjuk. A fizikai staging fájl hiányát a korábbi rollback már igazolta. A mostani törlés forrásművelet.

## A #344 próba zárása

2026. december 13-án a natív Agent egy GET 200 kérést küldött a kanonikus katalógusra, és mindkét fiktív NGO-t helyesen adta vissza. A vásárlási link a megerősítés előtt hiányzott. A B megerősítés után a kibocsátóhoz nulla origin kérés érkezett, a privát nyugta csak katalógust és permitet tartalmazott, kibocsátási sor nem keletkezett. Kattintás és partnerforgalom nulla. A kliens és az origin közötti hiba oka nyitott.

A Bástya `sharity-guest344-rest-issuer-prod-20261213` rollback 13:13:31-kor fizikai hiányt, elengedett lockot és a #339 opció hiányát igazolta. A saját sink eltűnt, az értékmentes nyugta megmaradt. Ez a törlés csak a repo saját ideiglenes PHP-forrását és ezt a folytonossági nyugtát érinti.
