# Védett változásnapló – az operátori NGO-kártya hivatalos neve

## Protected files touched

A `wp-content/mu-plugins/impactshop-ngo-card.php` a szűrt kártyaadat előállításakor és olvasásakor a jelenleg látható operátori rekord nevét használja. A `docs/impactshop-guard-hashes.json` és a `docs/impactshop-guard-hashes.sha256` ehhez a PHP-fájlhoz rögzíti az új lenyomatot.

Az élő címtárban a név és az URL-azonosító egyezett a törzzsel. A Card természetesen képződött részletében az URL-azonosító egyezett, a név eltért. A régi feloldó az URL-azonosítóval azonosra normalizálódó hivatalos nevet helyettesíthette egy korábbi megjelenített névvel. A javítás a törzshöz köti a megjelenített nevet. Az adatforrás és a PHP-fogyasztó kapcsolata megmarad.

A megjelenített név a Card részletében, megosztóoldalán és az ezeket olvasó beágyazásokban változhat. Az olvasás csak névváltozásnál vagy a már kezelt visszavonásnál számolja újra az adatkészlet lenyomatát. A frissességi időpontok, támogatási adatok és URL-ek megmaradnak. A természetes előállítás meglévő mentési útja változatlan.

## Smoke ellenőrzőlista

- Izolált ellenpróba a régi névfeloldásra és az eltérő eltárolt név helyreigazítására. Ellenőrizni kell a többi kártyát, a valódi összeget, az ismeretlen összeget, az eredeti frissességi időket és a visszavont szervezet szűrését.
- A kiadásnál a védett PHP SHA-ja, fájlmódja, tulajdonosa és a mentés lenyomata ellenőrzendő. Éles adatpróba a már természetesen meglévő cache alapján indulhat.
- Kézi ellenőrzésnél az Egylet megosztóoldalának fejlécében és a kártya címében a teljes hivatalos név olvasható. A támogatási út a meglévő szervezethez vezet. Egy korábban elérhető másik kártyán a korábbi név és az eredeti támogatási adat jelenik meg.

## Rollback

A forrás-visszaállítás külön commit. A fájlszintű kiadás visszaútja a saját pontos utóhashre ellenőrzött PHP-mentés visszaállítása a meglévő Bástya eljárással.
