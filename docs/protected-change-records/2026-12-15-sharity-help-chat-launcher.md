# Sharity ChatKit WordPress-indító

## Érintett fájl és koherencia

A `docs/bastion-guard-status.md` a `wp-content/mu-plugins/sharity-help-chat-launcher.php` kiadási feltételeit rögzíti. A bővítmény a meglévő WordPress-lábléc kiegészítése. A meglévő CTA, az Identity és a kapcsolódó REST-útvonalak forrása érintetlen. A három rögzített cél az anonim beágyazott Next-oldalra mutat.

## Rollback

A bővítmény önálló kapcsolója alapból kikapcsolt. A későbbi exact-file telepítés előképe fizikai hiány. A saját manifest és utólenyomat egyezésekor a fájl erre az állapotra állítható vissza.

## Smoke és kézi ellenőrzőlista

1. Az `app.sharity.hu` frontend láblécén ellenőrizd a vásárlási, az általános és a Profil célt. Kikapcsolt állapotban a jelenlegi CTA legyen elérhető.
2. Kattintás előtt ne induljon keretbetöltés. Nyitás után a tényleges CSP engedje a rögzített keretet, és az anonim munkamenet WordPress-cookie, referrer vagy személyes kérésadat nélkül induljon.
3. A `credentialless` keretet nem támogató böngészőben a jelenlegi CTA működjön. A helyi célteszt és PHP-lint sikeres, a páros Preview próba függőben van.
