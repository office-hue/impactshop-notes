# Impact Shop · a v2 kuponolvasó külön indítója

A #381 és #382 után a WordPress mindkét környezetében betöltődik a kuponolvasó. Az indító önálló kiadás. A staging és a production előképe külön ellenőrzött hiányzó fájl. A jelenlegi nyilvános kínálat négy kereskedői akció és egy Vision Express kupon. Az egyes ajánlatokra az eredeti lejáratok vonatkoznak.

## Érintett fájl és hatás

Az új `wp-content/mu-plugins/impactshop-coupon-v2-gate.php` a meglévő olvasó után töltődik be. A WordPressben az ismert kezelő jelenlétében állítja be a `SHARITY_COUPON_V2_ENABLED` kapcsolót. A korábban meghatározott érték elsőbbséget élvez. A meglévő `rest_api_init` regisztrálja a hitelesített POST végpontot. A szolgáltatási jogosultság, a partnerjegyzék, a kereskedői engedélyek, a v1 GET, az eredeti órás frissítés és a gyorsítótár szabályai érvényben maradnak.

A védett leltár az új fájlt a `docs/impactshop-protected-files.json`, `docs/impactshop-guard-config.json` és `docs/impactshop-guard-hashes.json` állományokban és a két kapcsolódó ellenőrzőösszegben rögzíti. A helyi célpróba a `tests/impactshop-coupon-feed.test.php` fájlban fut. Az átadás csak az indítóra korlátozódik. Az ismert kockázat a korai útregisztráció és a részleges listából eltűnő érvényes régi akció. A teljes közzététel feltétele a jóváhagyott csomag, a Web és a WordPress egyező jegyzéke és a régi ajánlatok felületi ellenőrzése.

## Smoke és ellenőrzőlista

A három külön PHP-folyamatban a hiányzó indító, a betöltött indító és a kifejezett OFF próbája fut. A nyitott állapotban a POST hitelesítést kér, 44/44 kötést elfogad, a hiányos listát elutasítja. A v1 négy érvényes akciója, a Vision Express egyszeri megjelenése, a sértetlen gyorsítótár és a szolgáltatói hívás nélküli olvasás minden állapotban ellenőrzendő. A lejárat, a visszavonás és a hiányzó jogosultság külön próbát kap.

Kézi ellenőrzés a [Vásárlási Segédben](https://sharity.hu/vasarlasi-seged#shopping-current-offers). Frissítsd az ajánlatokat, majd keresd meg az Alzát, a REGIO Játékot és a Vision Expresst. Az egyes akciók az eredeti feltételeikkel csak egyszer jelenjenek meg. Részleges eredménynél a jogosult korábbi akciókat is ellenőrizd. Az eltűnő érvényes ajánlat, ismétlődő tétel, lejárt találat vagy hibás kód megállítja a kiadást.

## Kiadás és rollback

Külön engedéllyel, csak a jóváhagyott főági fájlt telepítjük, először stagingre, majd productionre. A kanonikus guard mindkét helyen `absent` előddel, saját azonosítóval és feltételes cserével dolgozik. Az új fájl 0444, a szülő módja a kiinduló állapotnak felel meg. Az ellenőrzés a betöltött új PHP-folyamatra, a nyilvános felületre és a hitelesített szolgáltatási válaszra terjed ki. A nyitás külön döntést igényel.

Hibánál a saját azonosító és még egyező utólenyomat alapján a `bin/impactshop-guard-rollback.sh` állítja vissza a hiányzó fájlállapotot. Az új PHP-folyamatban ellenőrzendő a zárt v2, az eredeti v1 GET és a Vision. A katalógus és a policy visszaállítása külön, saját mentésből és aktuális jogosultsági ellenőrzéssel történik. Lejárt vagy visszavont ajánlat nem kerülhet újra a listára.
