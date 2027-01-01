# Impact Shop #383 – Program és csatorna ellenőrzése a v2 katalógusban

## Érintett fájlok és hatáskör

Az Orchestrator a wrk-impactshop-coupons-plan-20261116 ügyön a helyi forrásjavaslatot kérte. A kiadás és a v2 megnyitása külön döntés. Az előd a 0275a11db99f4c7c91a5bc27a6e0f3273249a4a0 főági változat.

- A wp-content/mu-plugins/impactshop-coupon-feed.php fájlban az impactshop_coupon_v2_page a két forrás összevonása előtt ellenőrzi a jogosultságot. Az impactshop_coupon_v2_same_binding típushelyesen hasonlítja össze a három azonosítót. Az impactshop_coupon_v2_scope_allowed ugyanazt a döntést érvényesíti a hálózati és a kereskedői ajánlatokra.
- A docs/impactshop-guard-hashes.json kizárólag e PHP-fájl új kivonatát kapja meg. A docs/impactshop-guard-hashes.sha256 a teljes új jegyzéket hitelesíti. A védett fájllista és az ellenőrzési szabályok változatlanok.
- A tests/impactshop-coupon-feed.test.php mindkét nézetet a regisztrált végpont helyi másolatán ellenőrzi. A többi változás a feljegyzéseket és a működési tervet érinti.

## Koherencia és kockázat

Korábban a második forrás visszaadhatott egy olyan boltot, amelynek a jogosultsága hibás volt. A 4home és az Alza esetén a megfelelő Dognet-program és csatorna kötelező. Az egyezés önmagában nem ad közzétételi jogot. A jogosultsági sor lejárata a válasz érvényességét is korlátozza. Más partner önálló kereskedői jogosultsága megmarad.

Egy jól formált, de elutasított partner kimarad, az ép szomszéd látható, az eredmény részleges és összesítés nélküli. A hibás közös policy a validate_policy ellenőrzésén 503-at ad. A közös hármas eltérése 403-at ad. Sérült legacyDigest esetén a kereskedői sorok kiesnek. A külön érvényes hálózati forrás használható marad.

A v1 vetület, a háttérfrissítés, az adatírás és a végpont hitelesítése változatlan. Az alapból zárt v2 kapcsoló, a beállítások, az átirányítás, a pénzmozgás és a jutalmak érintetlenek. Hiányzó partnerjog vagy lejárt v2 adat továbbra sem pótolható kódból.

## Smoke és kézi ellenőrzőlista

- Helyben a PHP -n módjában futtatandó a célteszt a --absent, --off és --open kapcsolóval. A nyitott minta kizárólag fiktív. Ellenőrizni kell a téves programot, csatornát, tiltást, lejáratot, közös hibát és a két ép forrás visszaállását.
- Külön engedélyezett staging után a két v1 akciót és a kapcsoló változatlan állapotát ellenőrizni kell. Az ajánlatok és boltok nézetét csak jogosult szolgáltatáshívóval, érvényes jegyzék mellett szabad elfogadni. A zárt végpont zárva marad.
- Kézi ellenőrzéskor friss lapon, kézi újratöltés és partnerkattintás nélkül ellenőrizendő a két bolti kártya, az ismétlődés hiánya és a részleges állapot jelzése. Hibánál a teljes darabszám nem jelenhet meg.

## Kiadás és rollback

A forrásváltozás visszavonásakor a termékfájl és a leltárpár együtt áll vissza a pontos elődre. Kiadás csak külön jóváhagyással, a bin/impactshop-guard-deploy.sh támogatott útján, előbb stagingre, majd külön éles döntéssel történhet. Előtte ellenőrizni kell az eredeti fájl kivonatát és módját, valamint a saját mentést. Csak az igazolt, változatlan utóképről használható a bin/impactshop-guard-rollback.sh. Más változásnál megállás és állapotellenőrzés szükséges. A visszaállítás után a fájlvédelmet, a v1-et és a zárt v2-t ismét ellenőrizni kell. Lejárt vagy visszavont jogosultság nem állítható vissza.
