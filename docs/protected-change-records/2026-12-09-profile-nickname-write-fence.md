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
