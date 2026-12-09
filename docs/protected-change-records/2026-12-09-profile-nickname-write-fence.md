# #326 – rollback alatt is zárt becenévmentés

- Érintett fájl: `wp-content/mu-plugins/impactshop-profile-nickname-write-fence.php` és a meglévő Bástya owner-, protected- és hash-inventory egyetlen új bejegyzése. Külön MU-fájl, nem a Profil PHP része. Nem változtatja az owner-policy kapcsolót, a jogosultságokat, az endpoint-regisztrációt vagy a tárolást.
- Az `a171cb18` előd és az `a7c84c27` kiadás egyetlen `POST /impact/v1/identity/profile` kezelője a becenévmentés. A HeroWall-frissítés és az update esemény ennek járulékos következménye. A GET, belépés, kódkezelés, visszatérés és Szabadság mód külön művelet. WordPress a metódus és regisztrált útvonal kiválasztása, valamint a natív védelem után, közvetlenül a handler előtt adja a 503/no-store választ az exact POST-ra. Az előző jogosultsági elutasítások megmaradnak. Nem támaszkodik URL-formára, profilállapotra vagy callback névre.
- Érintettségi határ: nincs pont-, szavazat-, referral-, grant-, kód-, cron- vagy szolgáltatóváltozás. A becenévolvasó és a többi művelet nem változik. A fence csak az ismert hibás írót zárja; a későbbi javított író visszaengedése külön, célzott döntés.
- Rollback: először a külön új MU-fájl exact, igazolt hiányból és élő visszaolvasással; a Profil fájljaihoz addig nem szabad nyúlni. Ha a fence első telepítése elbukik, csak a saját előállapotát állítsa vissza, a #326 ne induljon. Sikeres fence után a #326 rollbackjében a fence-t **nem** szabad eltávolítani; a mentett Profil fájlok csak saját exact ID+CAS alapján állíthatók vissza. Közös safe-disable változatlan. Az új fájl és az archivált rollback anyag megőrzendő.
- Smoke: izolált, aktív WordPressben régi/új/régi Profil PHP ugyanazzal a fence-szel, jogosult becenév POST 503/0 írás, jogosulatlan natív elutasítás, GET és a belépési/kódmentési/szabadság út érintetlen. Stagingen a korlátozó guard ON marad, ott a valódi fájl-visszaállítást és a fence túlélését olvassuk vissza. Élesen előre elfogadott tesztmunkamenet kell: régi belépési anchor, visszaléptetés és Szabadság mód GET/állapot; nincs Szabadság toggle, pont- vagy szavazatírás. Éles elfogadást csak hozzátartozó nyugta bizonyíthat.
- Helyi fejlesztés: egy Hermes–Nous szintetikus draftrész hasznosítva; a fixture hibáit és a végső prioritást a Profil gazdája javította. Nincs új build/dependency vagy Bástya mechanizmus.

## Protected hash-szinkron a #329 után

A staging kiadó a `5d4a5986` forráson, WordPress-írás előtt megállt: a
hash-jegyzék a már jóváhagyott guard config és annak checksum-fájlja régi
lenyomatát tartalmazta. Érintett protected fájlok:
`docs/impactshop-guard-hashes.json` (két rekord) és
`docs/impactshop-guard-hashes.sha256` (külső checksum).
A config, kiadó, fence, #326 runtime, route, kapcsoló és adat nem változik.
A forrás-visszaút a hash-checkpoint visszavonása; ez ismét blokkolná ezt a
kiadást, WordPress-fájlt nem állít vissza.

Ellenőrzés: teljes protected inventory a deploy tényleges hash-ellenőrzőjével,
mindkét checksum és exact fence-hash. Staging elfogadás: az NGO Admin a külön
fence jelenlétét a Profil PHP visszaállítása előtt, után és újrakiadása után
visszaolvassa; három kísérő fájl változatlan, közös safe-disable=1. A hash-only
javításhoz nincs UI-változás. A #326 kiadás felületi ellenőrzőköre változatlan:
belépési hivatkozások, visszatérés és Szabadság mód állapota.

## Webes betöltési próba személyes munkamenet nélkül

A bástya fájlhash és a PHP CLI lint nem igazolja a webes betöltést. A
becenévzár saját MU-fájlja ezért a valódi `muplugins_loaded` eseménynél a
**ténylegesen regisztrált, azonos closure** meglétét és prioritását tudja
igazolni. A meglévő dispatch-tiltás, a közös guard, az owner-policy,
a kódmentés, belépés, pontok és Szabadság mód szerződése nem változik.
Érintett kiadási inventory: `docs/impactshop-guard-hashes.json` és
`docs/impactshop-guard-hashes.sha256`. Nincs új komponens, cron, route,
AJAX action, felhasználó, titkos kulcs, adatok vagy debug-kimenet.

Egyetlen natív, action és query nélküli HTTPS HEAD a production
`/wp-admin/admin-ajax.php` vagy a dedikált staging-egyenérték útjára,
az exact `app.sharity.hu` vhoston, natív core scripthez kötve. A kérés
nem tartalmaz sütit, hitelesítést, nonce-t vagy törzset. A külön
`X-ImpactShop-Nickname-Fence-Challenge` mező 32 lowercase hex karakter,
új és nem titkos. Siker: 204, `Cache-Control: private, no-store, max-age=0`,
üres body, és az `X-ImpactShop-Nickname-Fence-Proof` értéke az
`impactshop-nickname-fence-v1:` + aktuális challenge SHA-256-a. A
frissességjel nem hitelesítés: régi válasz ne legyen elfogadható, a
hitelességet az exact vhost, TLS, backend és az aktuális Bástya/CAS
readback biztosítja. Origin/cél- vagy cache-eltérés, másik challenge,
nem pontos válasz vagy timeout: STOP, újrapróbálás helyett readback.

A probe nem bootstrapolja kézzel a plugint, és a normál init/REST előtt
kilép. Hiányzó fence vagy levágott header a core action nélküli ágra
esik, **nem** a Profil GET/HEAD-re (utóbbi pending grantet hozhat létre).
Natív izolált WP 6.9/MySQL próba (fence SHA `150876ef…d642`): az exact
HEAD két útalakja 204/challenge/no-store, Set-Cookie és SQL-írás nélkül;
fence nélkül és levágott/hibás headerrel action nélkül 400 és 0 SQL-írás.
Az összesített futás megállt az idegen, nem üres action kontrollon:
a normál `admin_init` három opcióírást végzett, pozitív probe-jel nélkül.
Ezért élőben a query/action hiányát a valódi PHP belépésig és az azonos
docroot/web-PHP útvonalat előre igazolni kell. Az SSH fájl-readback erre
nem elég; nincs éles próba függő provider-visszaolvasással. A shared
staging guard végig ON.

Rollback/staging: exact saját Bástya manifest és visszaolvasott előd.
A staging próba sikertelenségekor a saját korábbi fence SHA
`31f2581b…79f05` visszaállítható és a #326 runtime érintetlen marad.
Productionben új fence a korábbi igazolt hiányból; hibás telepítésnél csak
a saját érintett célra van visszaút és #326 nem indul. Pozitív betöltési
nyugta után a #326 négylépéses exact kiadás és annak teljes rollbackje
alatt a fence megmarad. Kézi UI checklist: érvényes régi belépési
hivatkozások és visszatérési cél; a Szabadság mód látható státusza.
Személyes munkamenet, élő visszatérés/kattintás és Szabadság toggle nincs
ebben a betöltési próbában; natív funkcionalitásra az izolált Mini
bizonyíték külön érvényes.
