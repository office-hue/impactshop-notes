# #2524 — Civil Admin W2 védett változási rekord

## Érintett fájlok

A W2 kiadási előkép a meglévő összeállítóval kerül a Civil Admin MU-ba. Az érintett védett állapotdokumentum a `docs/bastion-guard-status.md`. A kiadási csomag érintett moduljai a `report-publication.php`, `report-public-wire.php`, `report-private-wire.php`, `report-routes.php` és az összeállított `wp-content/mu-plugins/sharity-ngo-admin.php`.

Az elkülönített szintetikus kezelői ellenőrzés adhat `ready` vagy `held` állapotot. Az aktív NGO-képviselő a pontos riport- és kivonatrevízióhoz és az előnézet lenyomatához ad jóváhagyást. A sikeres jóváhagyással ugyanabban a műveletben válik olvashatóvá az anonim kivonat. Az olvasó csak az aktuális, közzétett és le nem járt kivonat megengedett mezőit adja. A visszavonás új revízió, a régi jóváhagyás ismétlésével a kivonat nem állítható vissza.

A fő kockázat elavult kivonat jóváhagyása, idegen képviselet vagy privát adatok közzététele, illetve az eltávolított kivonat újbóli megjelenése. Célzott ellenőrzés az elkülönített kezelői ellenőrzés, privát jóváhagyási és visszavonási út, anonim olvasás, W1 útvonalak és a kikapcsolt éles állapot. A meglévő állapotgépben a teljes `clear` jelzés emberi köztes lépés nélkül jut jóváhagyható állapotba. Adatvédelmi, tartalmi vagy jogi kivételhez kezelői döntés szükséges. A normál út szerveroldali ellenőrzési eredményének forrása még nyitott. A szintetikus CLI döntése a próba bemenete.

## Smoke ellenőrzés

A saját W2 csomag összeállított SHA-256 lenyomata `457d6eec51670d2e9e53291cec359773e836505d81bea25b1ce1997a00592c49`. A W1 PDF-fixture-rel 65 W0/W1 és további 54 W2 és állapotgép-ellenőrzés sikerült. A korábbi közös W2/W3 MU-n a W2 9 előkészítési és 23 életciklus-próbájának nyugtája `evt-88853a84-e163-4aa0-83c0-dfcf7e96356a`. Az új, kétügyes W2 native fixture helyi szintaxis-ellenőrzése sikerült, a natív futás függő.

A szintetikus kézi elfogadáson az NGO saját, tiszta ügyének előnézete látható, az anonim kártya jóváhagyásig üres. Másik ügyben a `hold` állapotnál nincs kivonatelőnézet. A saját pontos jóváhagyást követően a nyilvános kártya mutatja a forrástípust és a jóváhagyott kivonatot. Visszavonás után ugyanazon a kártyán a kivonat eltűnik.

## Visszaállítás (rollback)

Az elkülönített kiadási próba elődje a főági W1 MU `32bcb22ab1d11638c7a358dce73e9c42284fbb7035e6e0f335e91397b6aef757`. A meglévő, pontos mentést és fájlvisszaállítást használó Bástya-út szükséges, külön szintetikus adatbázis-mentéssel és olvasott séma- és adatparitással. Szükség esetén a forrásváltozás külön visszavonható. A próba és a forrás-előkép saját elkülönített határon belül marad.
