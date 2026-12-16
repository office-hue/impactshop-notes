# Dognet utolsó kattintás és pont-hozzárendelés

## Érintett fájl és hatás

A védett `wp-content/mu-plugins/impactshop-dognet-points.php` a hiányzó, `null` vagy üres `data1` helyett a `last_click_data1` mező SAT1-jelölőjét vizsgálja. A két mezőre ugyanaz a formátumellenőrzés vonatkozik. A nem üres hibás elsődleges mezőnél a hozzárendelés zárt marad. A javítás a Dognet-adaptert érinti. A vásárlási azonosító, revízió, jutalomszabály és ütemezés marad a meglévő szerződés szerint.

A kockázat a téves felhasználói hozzárendelés, a dupla pont és a kézi felülvizsgálati állapot elvesztése. A célzott SQL-próba függő tételnél nulla pontot, jóváhagyásnál egyszeri pontot, ismétlésnél nulla további pontot, korábbi kézi tételnél változatlan állapotot és egyenleget igazolt.

A követő javítás a capture előtt kihagyja az eredeti, pontosan ismétlődő P eseményt, ha az azonos gyökérhez és logikai azonosítóhoz már létezik a kézi, `attribution_missing` állapotú eredeti esemény üres token-lenyomattal. A tárolt nyers lenyomatnak is egyeznie kell. A módosult gazdasági adatokkal érkező P, a valódi A/D státuszváltás és az új rendelés a meglévő feldolgozáson megy tovább. Az adatbázis-olvasás hibájánál a legutolsó megerősített lap kurzora marad érvényben.

Az újabb javítás ugyanezt az ellenőrzést a nyers P sorra is alkalmazza, amikor az adapter `adjustment / dognet_sale_unverified` kategóriában tartja. Az eredeti kézi eseményhez továbbra is egyező gyökér, logikai azonosító és tárolt payload-lenyomat kell. A prioritás, a besorolás és a gazdasági jogosultság változatlan.

## Forrásellenőrzés

Az exact runtime Git-blob `aec85a60286cb4c7e5dc51d73156e7f7ab1cffe5`. A két tesztfájl az eredeti Payment javítással bájtra egyezik. PHP-lint 3/3 és a provider-adapter fixture sikeres. A független forrásreview nem talált leletet. A Payment izolált MySQL-nyugtája 44 sikeres célzott ellenőrzést igazol. A teljes SQL-próba a tesztkörnyezet `@@in_transaction` kompatibilitási eltérésénél megállt.

A követő jelölt runtime Git-blobja `ebd6cfa23e34b76eba200fe15aa6db704a26b471`. A független MySQL 9.5 és WPDB célpróba 53/53 sikeres. Az eredeti P-ismétlésnél nulla új esemény, várakozó tétel és ponttranzakció keletkezett, a kézi tétel bájtra azonos maradt. A módosult P és a későbbi A/D a meglévő kézi úton ment tovább, automatikus pontjóváírás nélkül. A későbbi külön rendelés és a kurzor is továbbhaladt. A Payment írásmentes éles nyugtája igazolta az eredeti függő esemény nyers és logikai egyezését.

A #357 squashon a Payment szintetikus `adjustment` próbája új eseményt talált. A javított adapterrel a helyi MySQL 8.4.13 és a WordPress 6.8.3 WPDB célpróbája 32 ellenőrzésen átment. Két teljes beolvasás után az eredeti kézi esemény teljes rekordja és a gyökér a verziójával együtt egyezett az előképpel. Új esemény, sorba állítás, újrapróbálkozás, pont, ponttranzakció és jutalomművelet száma nulla. A provider-fixture módosult összege továbbra is eljutott a capture-ig. Ez helyi forrásbizonyíték.

## Kiadás és rollback

A WordPress gazda külön felhatalmazással, tiszta főági előképből, az [egyfájlos production kiadási úton](../impactshop-deploy.md#rollback-truth) viheti ki a modult. A production preflight olvassa vissza a fájl SHA-256-át és írásvédelmét, a Dognet poll feltételét és cursorát, valamint a már kézi tétel állapotát és a pontegyenlegét. Az engedett poll- és cursorállapotot az írás előtt a gazda igazolja. A kiadás része az ellenőrzött távoli mentés, a compare-and-swap védelem és a PHP-lint. A kiadás után SHA, lint és `0444` visszaolvasás szükséges.

A forrás normál PR-reverttel állítható vissza. A távoli restore az exact release ID és az alkalmazott SHA-256 ellenőrzése után az eredeti fájlverziót és fájlmódot állítja vissza. Eltérő élő SHA esetén az állapotot vissza kell olvasni. A fájlrestore utáni pontledger-ellenőrzés a meglévő, írásmentes olvasó úton történik.

A követő forrás-PR külön telepítési jóváhagyást igényel. A telepítés előállapotában olvasd újra az igazolt kézi tétel státuszát és az eredeti P lenyomat egyezését. Eltérésnél az adott tételre nem alkalmazható a kihagyási bizonyíték. A poll és a kurzor állapotát csak olvasd vissza.

## Smoke és kézi ellenőrzőlista

A későbbi `identity_and_points` smoke során ellenőrizd a profil és a pontfelület elérhetőségét, a nyilvános jogosultsági határokat, valamint egy meglévő jóváírás és a kézi tétel állapotát a már meglévő auditnyugtákból. A kézi ellenőrzés során nyisd meg a profilt és a pontnézetet, és hasonlítsd össze a már rögzített egyenleget. Éles adatpróba, új pontjóváírás és tranzakcióismétlés külön felhatalmazást igényel. A jelen kiadási rekord csak a forrásállapotot igazolja. Import és payout OFF.
