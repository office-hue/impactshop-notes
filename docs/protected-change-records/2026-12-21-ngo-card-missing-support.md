# Védett változásnapló – NGO Card hiányzó támogatási adat

## Protected files touched

- `wp-content/mu-plugins/impactshop-ngo-card.php` a megosztóoldal szövegét és metaadatait a ténylegesen elérhető támogatási összeghez és helyezéshez igazítja. Hiányzó összegnél a szervezet és a támogatási link jelenik meg mind a négy nyelven.
- A QR wallet nézet helyszíne, támogatási útja és megosztása megmarad. Ha az összeg és a helyezés is ismeretlen, a nézet kihagyja mindkét statisztikasort, a LinkedIn-leírás pedig a szervezet támogatását ajánlja.
- `wp-content/mu-plugins/impactshop-ngo-card.js` a beágyazott kártyán és az abból készülő PDF-ben elhagyja a hiányzó statisztikákat. A megosztóoldal a módosított böngészőszkript új verzióját tölti be.
- A hashjegyzék és a hozzá tartozó checksum az új PHP- és JavaScript-fájlt rögzíti.

## Smoke ellenőrzőlista

Az elkülönített fixture ugyanazt a PHP-sablont és böngészőszkriptet futtatja, mint a megosztóoldal. Ellenőrzi a négy nyelvet, a nyelvváltást, a metaadatokat, a natív és közösségi megosztást, a beágyazott változatokat, a PDF-et és a QR wallet nézetet. A korábbi összeg és helyezés, valamint a tényleges nulla összeg továbbra is megjelenik. A forrásjelölt az elérhető összeget és helyezést a meglévő Card-adatból olvassa.

Éles elfogadáskor a meglévő NGO és az új, összeg nélküli Card részlete, megosztóoldala, verziózott kódja és támogatási linkje ellenőrizendő. A rolloutra a meglévő Bástya fájlszintű eljárás érvényes.

## Rollback

A forrás-visszaállítás külön commitban történik. Élesben a telepített PHP és JS pontos utóhashére a saját kiadási mentésből kell visszaállítani, előbb a PHP-t, utána a JavaScriptet. Telepítéskor a sorrend JavaScript, majd PHP. Egyik művelethez sem szükséges katalógus- vagy adománysor módosítása.
