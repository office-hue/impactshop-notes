# A Bástya ellenőrzőösszege a #362-es jóváhagyott leltárhoz

## Protected files touched

- `docs/impactshop-guard-config.sha256`
- `docs/impactshop-guard-hashes.json`
- `docs/impactshop-guard-hashes.sha256`

A #362 (`eff0ce2637328f4520c1e3cf05b4521b5c710b59`) felvette a
`scripts/sharity-ngo-catalog-enroll.php` és a
`scripts/sharity-ngo-catalog-reservation-schema.sql` fájlt a védett
leltárba. A JSON-hoz tartozó checksum a közvetlen előd lenyomatán maradt.
A #371 kiadása ezért a konfiguráció ellenőrzésénél megállt, távoli
fájlcsere előtt. A kiadó a companion fájl bájtjait is ellenőrzi a
hashleltárban. A szinkronizálás egy konfigurációs checksum, annak egyetlen
leltárbejegyzése és a leltár külső checksumja.

A kockázat téves digest rögzítése vagy a lánc részleges frissítése.
Ellenőrzési alap a #371 főági `2fc0edf2457d5e72a378660e1d49b4378c7fc80d`
revízió. A #362 leltár-JSON, az összes többi leltárbejegyzés, a guard- és
CI-kód, valamint a #371 magyar és angol HTML-je bájtazonos. A forrásváltozás
a kiadási előellenőrzést érinti. WordPress route, PHP, adatbázis és
kifizetési működés nem érintett.

## Rollback

A három fájl eredeti bájtjait a `2fc0edf2` főági revízió őrzi. Ha a
forrásjavítást vissza kell vonni, a három változást együtt kell revertálni
egy új PR-ben, az időközben érintett fájlok friss ellenőrzésével. Ettől a
korábbi checksum-blokk visszatér. A későbbi WordPress-kiadás a saját pontos
HTML-elődjeire állítható vissza a meglévő release-azonosítókkal.

## Smoke

- `deploy:checksum-verify`. A kiadó eredeti konfigurációolvasója elfogadja
  az új párt. A régi checksumot és a módosított JSON-t elutasítja.
- `deploy:guard-preflight`. A teljes leltár 190 fájljának hash-e egyezik,
  a régi manifest egyetlen eltérésként a companion fájlt jelzi. A meglévő
  detached exact-main regressziós teszt, a helyi protected-touch, a
  push-range commit-lane és a natív forrásaudit külön fut.
- A tényleges főági checkoutból a védett kiadás előellenőrzése külön
  visszaolvasandó. Kézi UI a forráslépéshez nem alkalmazandó. A külön
  tartalmi kiadás után mindkét nyilvános nyelven a kifizetési szakasz, a
  kapcsolódó GYIK és az ÁSZF-hivatkozás ellenőrizendő.
