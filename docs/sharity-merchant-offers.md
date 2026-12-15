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

## Érintett fájl, smoke és rollback

A `docs/bastion-guard-status.md` változása az új, egyfájlos kiadás dokumentációja. A runtime csak a nyilvános ajánlati GET választ érinti. A kézi ellenőrzés a jóváhagyott staging snapshotnál a megfelelő kereskedő, a lejáratkori eltűnés és a tiszta üzleti forráscím megjelenését nézi. Kiürített vagy lejárt snapshotnál az ajánlati területnek el kell tűnnie. Az ellenőrzéshez elegendő a forráscím előnézete, kattintás nélkül.
