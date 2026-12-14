# Sharity kereskedői ajánlatok

A WordPress új, nyilvános, csak olvasó `GET /wp-json/sharity/v1/shopping/merchant-offers` útja egyetlen jóváhagyott pillanatképet ad vissza. A válasz HTTP 200 és `Cache-Control: private, no-store`. Az ajánlati és lefedettségi állapotot az adott kérés idején számítja.

| Állapot | Feltétel |
| --- | --- |
| `available` | Friss, teljes, érvényes pillanatkép legalább egy aktív ajánlattal |
| `none` | Friss, teljes, érvényes pillanatkép aktív ajánlat nélkül |
| `unavailable` | Hiányzó, lejárt, hiányos vagy hibás pillanatkép, illetve sikertelen olvasás |

A válasz öt mezője `schemaVersion`, `status`, `checkedAt`, `validUntil`, `offers`. A két dátum `unavailable` esetén null. Egy ajánlat kilenc mezője `id`, `merchantKey`, `merchantName`, `kind`, `benefitText`, `conditionsText`, `startsAt`, `endsAt` és `sourceUrl`. A `benefitText` legfeljebb 160 bájt. A `merchantKey` ASCII betűvel vagy számmal kezdődik, az engedélyezett további írásjelek azonosak a fogyasztóéval. A kezdő másodperc még bekerül, a záró másodpercben az ajánlat már kikerül. A pillanatkép `validUntil` határa kizáró.

## Frissítés és ellenőrzés

A kijelölt WordPress-operátor meglévő natív opcióművelete egészben írhatja a saját `sharity_shopping_merchant_offers_snapshot_v1` opciót `autoload=off` móddal. Az egyetlen pillanatképben `schemaVersion: 1`, `complete: true`, UTC-másodperces `checkedAt` és `validUntil`, egy `approvedSources` lista és az `offers` lista szerepel. Az `approvedSources` egy eleme `merchantKey`, `merchantName`, `merchantHost`, `sourceUrl`. A nyilvános olvasó az opciót változtatás nélkül olvassa. A futtató nem hív kereskedői vagy szolgáltatói hálózatot.

Az operátor a rögzítés előtt az ellenőrzött, aláírt partnerjegyzék azonosítóját és hostját használja. Az azonosító szövegét pontosan átveszi, szolgáltatói előtagot nem képez belőle. A `validUntil` legfeljebb a következő jóváhagyott keddi vagy pénteki felülvizsgálatig érvényes, az aláírt jegyzék korábbi lejáratát is figyelembe véve. Az ajánlat jóváhagyása az adott kereskedő pontos, tiszta HTTPS-oldalára vonatkozik. A bizonytalan vagy több rekordhoz köthető azonosítást vissza kell tartani. A PHP a jóváhagyási lista pontos párosítását ellenőrzi. Az eredeti partnerjegyzék aláírásának ellenőrzése a meglévő jegyzék olvasóján és a kiadási nyugtán történik. A listába csak nyilvános feltételszöveg kerülhet. A forrás privát adatai, kuponkódjai és követőlinkjei nem részei a válasznak.

A staging/éles forráskiadás külön ablakban használja az egyfájlos Bástya-utat, absent előképpel, saját manifesttel, SHA-256 egyezéssel, PHP-linttel és `0444` visszaellenőrzéssel. Az első olvasási próba üres opcióval `unavailable`. Adatváltás előtt a WordPress-operátor az aktuális pontos előképet ellenőrzi és megtartja. Sikeres csere után az opcióazonosság, az autoload és a nyilvános válasz visszaolvasandó. Adat-visszaállításkor a gazda a saját aktuális érték egyezése esetén teszi vissza a mentett értéket, vagy az eredeti hiányt. Fájlvisszaállításkor a saját kiadott lenyomat és manifest adja a fizikai visszaállítást. A két meglévő kuponút külön marad.

A helyi célteszt a PHPUnit nélküli `php tests/sharity-shopping-merchant-offers.test.php` paranccsal fut. Valódi kereskedői ajánlatot a forráscsomag nem tartalmaz.

## Érintett fájl, smoke és rollback

A `docs/bastion-guard-status.md` változása az új, egyfájlos kiadás dokumentációja. A runtime csak a nyilvános ajánlati GET választ érinti. A kézi ellenőrzés a jóváhagyott staging snapshotnál a megfelelő kereskedő, a lejáratkori eltűnés és a tiszta üzleti forráscím megjelenését nézi. Kiürített vagy lejárt snapshotnál az ajánlati területnek el kell tűnnie. Az ellenőrzéshez elegendő a forráscím előnézete, kattintás nélkül.
