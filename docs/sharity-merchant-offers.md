# Sharity kereskedői ajánlatok

A WordPress új, nyilvános, csak olvasó `GET /wp-json/sharity/v1/shopping/merchant-offers` útja egyetlen jóváhagyott pillanatképet ad vissza. A válasz HTTP 200 és `Cache-Control: private, no-store`. Az ajánlati és lefedettségi állapotot az adott kérés idején számítja.

| Állapot | Feltétel |
| --- | --- |
| `available` | Friss, teljes, érvényes pillanatkép legalább egy aktív ajánlattal |
| `none` | Friss, teljes, érvényes pillanatkép aktív ajánlat nélkül |
| `unavailable` | Hiányzó, lejárt, hiányos vagy hibás pillanatkép, illetve sikertelen olvasás |

A válasz öt mezője `schemaVersion`, `status`, `checkedAt`, `validUntil`, `offers`. A két dátum `unavailable` esetén null. Egy ajánlat kilenc mezője `id`, `merchantKey`, `merchantName`, `kind`, `benefitText`, `conditionsText`, `startsAt`, `endsAt` és `sourceUrl`. A `benefitText` legfeljebb 160 bájt. A `merchantKey` ASCII betűvel vagy számmal kezdődik, az engedélyezett további írásjelek azonosak a fogyasztóéval. A kezdő másodperc még bekerül, a záró másodpercben az ajánlat már kikerül. A pillanatkép `validUntil` határa kizáró.

## Frissítés és ellenőrzés

A kijelölt WordPress-operátor meglévő natív opcióművelete egészben írhatja a saját `sharity_shopping_merchant_offers_snapshot_v1` opciót `autoload=off` móddal. Az egyetlen pillanatképben `schemaVersion: 1`, `complete: true`, UTC-másodperces `checkedAt`, `validUntil` és `authorityExpiresAt`, egy `approvedSources` lista és az `offers` lista szerepel. Az `approvedSources` egy eleme `merchantKey`, `merchantName`, `merchantHost`, `sourceUrl`. Az `authorityExpiresAt` belső mező. A nyilvános `validUntil` a két lejárat közül a korábbi. Hiányzó vagy hibás lejáratnál és a határpillanattól a válasz `unavailable`. Ez a teljes, üres pillanatképre is érvényes. A futtató nem hív kereskedői vagy szolgáltatói hálózatot.

Az operátor a rögzítés előtt az ellenőrzött, aláírt partnerjegyzék azonosítóját és hostját használja. Az azonosító szövegét pontosan átveszi, szolgáltatói előtagot nem képez belőle. A tárolt `validUntil` a jóváhagyott felülvizsgálat és a hozzá tartozó aláírt jegyzék lejárata közül a korábbi időpont. Az `authorityExpiresAt` a pillanatképhez ténylegesen ellenőrzött, aláírt partnerjegyzék lejárata UTC-re normalizálva és egész másodpercre lefelé kerekítve. Új jegyzékből csak teljesen újraellenőrzött pillanatkép kaphat új lejáratot. Az ajánlat jóváhagyása az adott kereskedő pontos, tiszta HTTPS-oldalára vonatkozik. A bizonytalan vagy több rekordhoz köthető azonosítást vissza kell tartani. A PHP a jóváhagyási lista pontos párosítását ellenőrzi. Az eredeti partnerjegyzék aláírásának ellenőrzése a meglévő jegyzék olvasóján és a kiadási nyugtán történik. A listába csak nyilvános feltételszöveg kerülhet. A forrás privát adatai, kuponkódjai és követőlinkjei nem részei a válasznak.

A meglévő egyfájlos Bástya-művelet saját manifestet, előképet, SHA-256 egyezést, PHP-lintet és `0444` visszaellenőrzést használ. Friss előképként stagingen a fájl fizikai hiánya és élesben a telepített fájl pontos lenyomata szolgál. Stagingen hiányzó opciónál az olvasó `unavailable` állapotot ad.

A javítás éles telepítése előtt az operátor `0600` mentésben rögzíti az opció azonosítóját, nyers előképét és az autoload módot. Ha az eredeti jegyzék és az ahhoz tartozó pillanatkép igazolt, egy bájtpontos cserével beírja az `authorityExpiresAt` mezőt, és a régi olvasó által használt tárolt `validUntil` értéket is a korábbi határra állítja. Az opció azonosítójának, SHA-256 lenyomatának és autoload módjának visszaolvasása után a régi olvasón is ellenőrzi a rövidebb lejáratot. Ezután telepíthető a PHP-javítás. Fájlvisszaállításkor a gazda a saját Bástya-manifestje alapján állítja vissza a korábbi olvasót. A már igazolt, rövidebb adatlejárat ekkor érvényben marad. Az opció hibás cseréjének visszaállítása csak a saját pontos utólenyomatból végezhető. Igazolható kötés hiányában az új olvasó `unavailable` állapotot ad és a gazda újraellenőrzi a pillanatképet.

A helyi célteszt a PHPUnit nélküli `php tests/sharity-shopping-merchant-offers.test.php` paranccsal fut. Valódi kereskedői ajánlatot a forráscsomag nem tartalmaz.

## Szerkesztett MaiUtazás-ajánlat

Ugyanaz a GET egy opcionális `editorialOffer` objektumot is visszaad, ha a #19150 ajánlat megfigyelése még érvényes. A régi öt mező továbbra is az affiliate pillanatképet írja le. Az affiliate lista saját lejárata a szerkesztett rekord érvényességétől független.

A megengedett mezők `offerId` (`"19150"`), `sourceKind` (`"editorial"`), `publicationAllowed` (`true`), `merchant` (`"MaiUtazás"`), `kind` (`"sale"`), `code` (`null`), `sourceUrl` (a pontos közvetlen nyilvános ajánlati oldal), `benefitText`, `conditionsText`, `observedAt` és `validUntil`. A két időpont UTC egész másodperc. Az `observedAt` a közvetlen kereskedői ellenőrzés ideje. A `validUntil` a jóváhagyott újraellenőrzési határ, amelynek másodpercében az ajánlat eltűnik. A Web az ismeretlen értékesítési kezdetet és véget `null` értékkel vetíti. A beváltási időszak, ár és felár a kereskedővel egyező feltételszöveg része. A kiadási bemenethez friss ellenőrzési nyugta és konkrét technikai lejárat kell.

Mindkét adatfrissítés ugyanazon meglévő opciósor ellenőrzött cseréjét használja. Az operátor a dedikált, védett adatbázis-környezettel futtatja a `scripts/sharity-shopping-merchant-offers-option.php` eszközt. A `plan <affiliate|editorial> <bemenet.json>` olvas és tervlenyomatot ad. Az `apply <affiliate|editorial> <bemenet.json> <planSha256> <új-privát-mentés>` friss előképből újraszámol, rögzíti az eredeti opcióértéket 0600 móddal, egy feltételes cserét végez és visszaolvassa. Affiliate bemenetként az eredeti hét snapshotmező kell. Szerkesztői bemenetként a fenti objektum vagy visszavonáshoz JSON `null` kell. Mindkét ág megőrzi a másik adatát. Ütközésnél új előkép és terv kell. Bizonytalan írásnál új kapcsolatos natív visszaolvasás kell bármely további művelet előtt.

A környezeti változók `SHARITY_OFFERS_DB_HOST`, `SHARITY_OFFERS_DB_PORT`, `SHARITY_OFFERS_DB_NAME`, `SHARITY_OFFERS_DB_PREFIX`, `SHARITY_OFFERS_DB_USER` és `SHARITY_OFFERS_DB_PASSWORD`. A kiadás előtt a cél WordPress-példány és a meglévő `autoload=off` opciósor azonosságát az operátor igazolja. A fájlkiadás után az első adatkiadás előtt az anonim GET-en el kell fogadni az előd affiliate státuszát. Az új adatkiadás után külön ellenőrzendő az aktuális ajánlat, a feltételszöveg, a közvetlen link és a lejáratkori eltűnés a két chatben. A visszavonás az editorial mező célzott eltávolítása vagy a saját, igazolt utólenyomatról a mentett előkép visszaállítása. Ha közben a másik adatblokkot frissítették, annak aktuális értékét meg kell őrizni.

## Érintett fájl, smoke és rollback

A `docs/bastion-guard-status.md` változása az új, egyfájlos kiadás dokumentációja. A runtime csak a nyilvános ajánlati GET választ érinti. A kézi ellenőrzés a jóváhagyott staging snapshotnál a megfelelő kereskedő, a lejáratkori eltűnés és a tiszta üzleti forráscím megjelenését nézi. Kiürített vagy lejárt snapshotnál az ajánlati területnek el kell tűnnie. Az ellenőrzéshez elegendő a forráscím előnézete, kattintás nélkül.
