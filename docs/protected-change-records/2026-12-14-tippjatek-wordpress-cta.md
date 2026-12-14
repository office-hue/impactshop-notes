# Tippjáték a WordPress gyorsműveleti sávban

A WordPress Tippjáték-gombja a kanonikus `https://sharity.hu/tippjatek` címre mutat. A jelenlegi Notes forrás kezelt nyelvi listája és a Profil önálló dekorátora elfogadja ezt a címet. A meglévő FactLens-címhez tartozó kezelés megmarad. A változás a nyilvános WordPress sávot és a `/profil/` oldal linkdekorálását érinti, azonosítási, SSO-visszatérési, eredmény-, jutalom-, import- vagy adatírási változás nélkül.

A 2026. december 14-i éles `/impactshop/` HTML egyetlen `tip-game` hivatkozása `https://factlens.eu/factlens/vb-prod/` volt. Az éles sáv eltér a Notes főági változatától. A kiadási bemenetet a pontos `7d64aca58cd3bf5d3321be7504ca9186ebfcffc8` sávblobon kell előállítani. Ellenőrizni kell a kiinduló SHA-256-ot, majd abban csak a `$tip_game_url` egyetlen értékadását kell a kanonikus címre cserélni. A Notes főági sáv teljes fájlja ehhez az éles előképhez nem használható.

| Pontos fájl | Éles előkép SHA-256 | Célzott payload SHA-256 |
| --- | --- | --- |
| `impactshop-action-bar.php` | `f05af5bf0c6112e78bc701637217e8ad3ffabba3ac4843f955856146e15fabfd` | `f7b8f0ca8e49d779a38a539ada7309ee9c7fb7412fada013ed6b1d505a69a201` |
| `impactshop-profile-ui.php` | `e2c188618f341f531c84008334bbbb296f3b1e84238e62cbed6f272164ff3b21` | `832917932bed954fe3442014f246105822c4083fc7bad482fd6cdcb18f5fd3d9` |

## Kiadás és rollback

A két forrás hashét a guard-jegyzék követi. Az éles sáv pontos, eltérő payloadját a táblázat rögzíti. A nyelvi igazítással érdemes kezdeni, utána következik az élő sáv egyetlen URL-cseréje. Mindkét fájlhoz saját Bástya-manifest, előképmentés és CAS kell. Visszaállításkor először a sáv, majd a Profil-dekorátor saját kiadott hashéből áll vissza, fordított sorrendben.

Telepítés után az Impact Shopban és a Profil nézetben ellenőrizendő az egyetlen Tippjáték-hivatkozás és a kanonikus cél. Helyben magyar és egy másik elérhető nyelv, valamint eltérő pénznem mellett is ellenőrizendő, hogy a Profil a meglévő módon továbbadja a választást. A többi menüpont, a meglévő FactLens-visszatérés, az SSO-paraméterek és a vendég Profil-belépő marad a már igazolt szerződésen. A forrásváltozás önmagában még nem staging vagy éles elfogadás.

## Célzott ellenőrzés

Érintett fájlok a táblázat két PHP modulja és az ezekhez tartozó hash-jegyzék. A futtatott izolált PHP-fixture az exact éles előképen előállított payloadot és a Notes sávot is ellenőrizte. Mindkét dekorátor tényleges JavaScriptje megőrizte a nyers queryt, a fragmentet és a korábbi FactLens-ágat, miközben az új címhez továbbadta a locale-t. PHP lint, guard-jegyzék checksum és diff ellenőrzés sikerült. A teljes Chrome-teszt nem futott. A régi statikus dockteszt az alaprevízión is a korábbi nav-markupot várja.

A staging és éles smoke sorrendje a közös mobil sáv megjelenése, a Tippjáték-link kattinthatósága az Impact Shopban és a Profil oldalon, a beleegyezési réteg, az örökölt pool-felület, valamint a PWA-telepítő belépők ellenőrzése. A főoldal, az Impact Challenge és az Impact Shop csak meglévő shell-regressziós cél. A staging és az éles smoke még függőben van.
