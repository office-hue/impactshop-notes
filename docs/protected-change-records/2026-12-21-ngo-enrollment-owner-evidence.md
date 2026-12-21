# Védett változásnapló – új NGO tulajdonosi nyilatkozata

## Protected files touched

A `scripts/sharity-ngo-catalog-enroll.php` külön, kifejezett bemenetet fogad a konkrét új szervezetet azonosító tulajdonosi döntéshez. A privát bizonyíték az eredeti jóváhagyási eseményt és a négy szervezetazonosító mezőt tartalmazza. A pontos fájllenyomat az operátori terv részévé válik, és az alkalmazás újra ellenőrzi.

Az alapértelmezett forrás a meglévő történeti totals ellenőrzése. A katalogizálási, jóváhagyási, ledger-, ID-, slug-, név-, adószám- és honlapellenőrzések mindkét módban lefutnak. A WordPress runtime és a telepített SQL-séma változatlanul használható.

A `docs/impactshop-guard-hashes.json` és a `docs/impactshop-guard-hashes.sha256` kizárólag az operátor új lenyomatát és a jegyzék checksumját rögzíti.

## Smoke ellenőrzőlista

A helyi visszaolvasás ellenőrzi az explicit JSON-bizonyítékot és annak pontos hashét, az alapértelmezett történeti ágat, az eltérő szervezetazonosságot, a sérült vagy hiányzó döntést és az egyidejű két bizonyítékmód elutasítását. Az éles felvételhez a jóváhagyott terv, az egyszeri végrehajtás és az új kapcsolaton végzett `status` szükséges.

## Rollback

A forrás-visszaállítás külön commit. Ha az operátori felvétel már sikeres, a kiadott azonosító és a foglalás megőrzése mellett az eredeti operátorbájttal és a pontos tervvel futtatható a saját `retire`. A forrás-visszaállítás a ve040 runtime fájljait nem módosítja.
