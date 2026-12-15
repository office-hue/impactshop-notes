# Sharity partnerprogramok feltételei

Az `impactshop-program-terms.php` a már felülvizsgált programfeltétel-eseményeket tárolja az `impactshop_program_terms_v1` nevű privát, `autoload=off` WordPress-opcióban. Emberi felülvizsgálatra szánt email-jelölteket az Impact IV külön intake-ja ad. A bővítménynek két natív WP-CLI belépője van. A WordPress HTTP-útvonalai, az ajánlati snapshot, az affiliate átirányítás, az árképzés és az elszámolás a meglévő feldolgozást használják.

## Operátori szerződés

- `wp impactshop program-terms status` a státuszt, a fizikai opció bájtjainak SHA-256 lenyomatát és az események számát adja. A fizikai hiány revíziója `absent`.
- `wp impactshop program-terms apply < reviewed-event.json` egyetlen JSON-eseményt fogad. A gyökérmezők `schemaVersion` (1), `expectedRevision` (aktuális kisbetűs SHA-256 vagy `absent`) és `event`. Az azonos esemény megismétlése nem hoz új rekordot. Elavult revízió vagy eltérő tartalommal újrahasznált eseményazonosító esetén a művelet elutasítja a kérést.
- Az esemény mezői `id` (kisbetűs SHA-256), `providerKey`, `programRef`, `publisherSiteId`, `partnerKey`, `market`, `effectiveFrom` és `kind`. A UTC `effectiveUntil` opcionális és kizáró. A `commission_pct` esemény `basisPoints` mezője 0 és 10 000 közötti egész. A `pause` és a `termination` nem kap díjmezőt.
- Az `IMPACTSHOP_PROGRAM_TERMS_APPROVED_BINDINGS` alapértelmezésben üres. A saját WordPress-konfigurációban jóváhagyott `providerKey`, `programRef`, `publisherSiteId`, `partnerKey` és `market` ötösnek egyeznie kell az eseménnyel. Az Impact IV a jogosult partnerfelületen igazolja az ötöst. Az email-export és a JSON önállóan nem ad jóváhagyást. A parancs nyugtája csak a művelet állapotát és az opció revízióját tartalmazza.

## Kiadás és visszaállítás

A fájl elkülönített staging és éles előképe fizikai hiány. A saját Bástya-manifestben rögzített SHA, PHP-lint és `0444` mód ellenőrzendő. Elsőként az üres konfiguráció és a fizikai opcióhiány visszaolvasása szükséges. A staging próba saját fiktív programhoz használ jóváhagyott ötöst. Éles adatírás előtt a kijelölt WordPress-operátor a pontos régi opciót vagy a hiányát `0600` mentéssel rögzíti. Adat-visszaállítás csak a saját pontos utólenyomatból végezhető. A fájl visszaállítása a saját kiadott lenyomatból fizikai hiányra történik.

A napi futtató külön hozzáférést igényel, amelynek telepített jogosultsága kizárólag erre az opcióra terjedhet ki. Az első éles művelethez a ténylegesen jogosult kiadói felületről származó egyezést külön kell visszaolvasni. A telepítés, az éles esemény és a napi futtató függőben van.

## Elfogadás

A `php tests/impactshop-program-terms.test.php` célteszt az eltérő kiadói és programpárokat, az időpont- és díjmezőket, az elavult revíziót, az ismétlést és a privát státuszválaszt fedi. Stagingen a `status` először `absent`, majd a szintetikus alkalmazás és ismétlés után azonos revízió és egy esemény. A rossz publisher site vagy másik program elutasítása után a revízió egyezik az előzővel. A Vásárlási Segédben a meglévő ajánlatnézet betölt, és a partnerprogram-esemény nem jelenik meg a felhasználói felületen.

A helyi, üres WordPress 6.9/InnoDB környezetben a natív WP-CLI 2.12 az üres jóváhagyási listát és az idegen kiadót elutasította. Az első saját írás sikeres volt, az ismétlés megtartotta a revíziót. Két egyidejű, azonos előképet megadó író közül pontosan egy járt sikerrel. Egyetlen programfeltétel-opció jött létre kikapcsolt autoloaddal, a külön ajánlati opció hiányzott a próba után is.
