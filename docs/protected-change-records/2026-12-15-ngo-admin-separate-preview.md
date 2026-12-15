# Civil Admin elkülönített WordPress Preview

## Érintett fájlok és működés

- A `wp-content/mu-plugins/sharity-ngo-admin-preview.php` a REST `prepare`, `start` és `exchange` lépéshez ugyanazt a WordPress-kötést használja. A `prepare` űrlap célja, a `start` Origin-ellenőrzése és az `exchange` adatbázis-ellenőrzése a visszaolvasott célból származik.
- A jelenlegi `sharityh_ngo_stage`, `stg_` és `https://app.sharity.hu/impactshop-staging` kötés megmarad. A külön cél `sharityh_ngo_preview`, `ngoprv_` és `https://ngo-preview.sharity.hu`. Utóbbihoz a webhely és a WordPress címe egyezik, a WordPress környezettípusa `staging`.
- Az adott Vercel Preview-hoz kötött szolgáltatáskulcs, a két fiktív tulajdonos és az érvényes owner grant ellenőrzése megmarad. Az ügy-, képviseleti és publikációs modulok, az éles #351 MU-csomag, a levelezés és a Mini-kapcsolat változatlan.
- A `tests/sharity-ngo-admin-preview-target.test.php` hét esetben ellenőrzi a kötést. A próba az űrlap célját, az idegen Origin elutasítását és az érvényes tulajdonosi bizonyíték követelményét is ellenőrzi. Mindkét fájl PHP-lintje, a #351 csomag ellenőrzése és a képviseleti regressziós próba átment.

## Kiadás és visszaállítás

A tárhely gazdája igazolja a külön zárt HTTPS-címet, saját gyökérkönyvtárat, üres adatbázist és a csak erre az adatbázisra jogosult fiókot. A webes gazda ugyanerre a WordPress-címre köti a védett Preview-t. Ha a két környezet bármelyik értéke eltér, a próbát meg kell állítani.

Az elkülönített WordPressen a célfájl előképe fizikai hiány. A támogatott telepítési út igazolja a célpontot, a mentési nyugtát, a módokat és a fájl SHA-256 lenyomatát. A jelölt lenyomat `1728f605fc24a7e746ffb2df9806dcd26af60d08c1312d29f9277b451e55b655`. Visszaállításkor először a saját Preview-kötést kell visszavonni, majd az érvényesítéshez létrehozott saját munkameneteket lezárni. A telepített fájl csak a saját pontos lenyomatából állítható vissza fizikai hiányra. A tárhely gazdája ellenőrzi az eldobható ügyek és a saját tesztkörnyezet lezárását.

## Kézi elfogadás

A webes gazda a védett Preview `/ngo-admin` oldalán két külön fiktív tulajdonossal ellenőrzi, hogy saját ügyet mindkét fél meg tud nyitni, a másik ügyére pedig 404 érkezik. A kijelölt WordPress-operátor a tényleges döntési lapon friss újrahitelesítést végez. Az A ügy pontos jóváhagyott revíziója, a függő B ügy és a tiltott keresztátadás külön visszaolvasást kap. A teszt idején a levélküldés és a publikálás kikapcsolva marad. A valódi Preview és a kézi döntési próba még függőben van.
