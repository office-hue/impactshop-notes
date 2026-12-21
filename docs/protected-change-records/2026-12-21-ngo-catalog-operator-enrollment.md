# Védett változásnapló – egyedi NGO-katalógusfelvétel

## Protected files touched

- `wp-content/mu-plugins/impactshop-vb2026-ngo-catalog.php` védi a kézi foglalást a következő teljes CSV-beolvasáskor és átadja az igazolt Card-identitást.
- `wp-content/mu-plugins/impactshop-ngo-card.php` a normál approved Card ághoz kapcsolja az aktív törzsazonosságot, a pénzügyi értékeket továbbra is a meglévő forrásokból olvassa.
- `scripts/sharity-ngo-catalog-enroll.php` és `scripts/sharity-ngo-catalog-reservation-schema.sql` a szűk operátori tervet, végrehajtást, visszaolvasást és visszavonást, illetve a külön InnoDB foglalást biztosítja.
- `docs/impactshop-guard-config.json`, `docs/impactshop-protected-files.json`, `docs/impactshop-guard-hashes.json` és `docs/impactshop-guard-hashes.sha256` a meglévő védett kiadási utat köti a pontos fájlokhoz.

Az elkülönített Dognet metadata-előd a már telepített, főági forrásazonos előd élő hashét rögzíti. A művelet a guard-manifestre és annak külső checksumjára korlátozódik. A Dognet runtime és gazdasági adatok érintetlenek.

## Rollback

A forrás-visszaállítás külön commit. Éles felvétel előtt a támogatott Bástya út a saját új utóhashre ellenőrzött exact fájlmentésből állít vissza. Éles felvétel után az operátor a rögzített terv és eredeti író teljes lenyomatával vonja vissza a saját rekordot. Az aktivitás, a listázás és a választás megszűnik, a foglalás és a történeti ID megmarad. Az importert a foglalást értő verzión kell tartani. A legacy JYSK-foglalási tábla külön marad.

## Smoke ellenőrzőlista

Az izolált MariaDB célpróba ellenőrzi a régi import és JYSK-nyolcas változatlanságát, a három új rekord együttes commitját, a hibás írás rollbackjét, az ID-, slug-, név-, adószám- és korábbi foglalások ütközését, valamint a következő teljes CSV-frissítést az aktív és visszavont szervezetnél. A Card ellenőrzése kitér a fennmaradó gyorsítótárra és az ismeretlen összegre.

A tényleges saját éles sáv után a natív katalógus ID és slug, a vásárlási választó, a Feladatok, a közös alap és a natív Card-részlet egyszeri visszaolvasása szükséges. A természetes snapshot tartalmazza ugyanazt az ID-t és részletet. Szavazat, kedvezményezett-váltás, pénzügyi tétel vagy új felhasználói képviselet nem része a célpróbának. A tervezett felületek teljes adatárama a [részletes tervben](../dev-plans/ngo-catalog-registration-and-projection-2026-12-21.md) szerepel.
