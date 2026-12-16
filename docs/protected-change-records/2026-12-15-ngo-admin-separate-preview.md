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

## 2026-12-16 — Szintetikus, csak olvasó ügypróba

A `synthetic_read_only` mód az elkülönített, HTTPS-en kiszolgált `ngo-preview.sharity.hu` hosthoz, a staging környezettípushoz, az egyező home/siteurl értékekhez, a `sharityh_ngo_preview` adatbázishoz és az `ngoprv_` prefixhez kötött. A REST kapu a Preview-kötés hibájánál zár. Csak az advice hatókör, lista és részletek GET-je, valamint a saját `prepare` GET és `start` / `exchange` POST jut a meglévő kezelőkhöz. A kapu kéréstípus-váltásnál, üzleti műveletnél és mellékletúton 404-et ad. Az advice réteg is ellenőrzi az olvasási módot, a tényleges adatbázist, a két fiktív tulajdonost, az aktív grantot és a képviseletet. A Webnek visszaadott hatókör `can_write: false`.

A közös staging és éles intake útvonalakon a korábbi szerződés érvényes. A profil séma-CLI-nél a közös staging célőr marad. A védett Preview kiadásakor az elérési korlátot a WordPress REST-kapuján kívül is igazolni kell, beleértve a közvetlen origin-hozzáférést. A Preview-only páros Web/BFF jelölt külön átadás.

Protected files touched: `wp-content/mu-plugins/sharity-ngo-admin.php`, `docs/impactshop-guard-hashes.json`, `docs/impactshop-guard-hashes.sha256`. Smoke scope: `deploy:guard-preflight`, `deploy:checksum-verify`. A forráspróba nem futtat távoli guardot.

Az elkülönített adatbázis induló előképe üres. A bootstrap előtt a zárt HTTPS 403, a védett gyökér és a tiltó fájl byte-azonossága visszaolvasandó. Kizárólag erre az adatbázisra jogosult kapcsolat, az eredeti adatbázisnév, a prefix és az InnoDB-kapuk ellenőrzése után a meglévő sémaelemek szükségesek a handoffhoz, a sessionhöz, az owner granthoz, a képviselethez és az ügyolvasáshoz. A két fiktív katalógussor, aktív képviselet, grant és saját ügy eldobható. A próba nem igényel profilközzétételi sémát vagy éles adatot.

Helyi elfogadás: két saját lista/részlet, két keresztügy és az idegen case ID saját útvonalon, hiányzó vagy visszavont grant, hibás host/DB/prefix, módosító és mellékletút tiltása, ügysorok byte-paritása. A megőrzött intake, handoff, képviselet és profil próbák a módosított csomagon futnak. A valódi böngészős ellenőrzés a két külön fiktív munkamenettel a védett Preview-on következik. A tényleges döntési újrahitelesítés külön művelet.

Rollback. A Web-kötés visszavonása után az eredeti zárt kiszolgálást és a hiteles HTTPS 403-at olvasd vissza. Vond vissza a saját grantokat és munkameneteket, majd csak a nyugtázott, változatlan exact célokból állítsd helyre a hiányzó fájlok és az üres saját adatbázis előképét. A DNS/TLS és az ACME-könyvtár megmarad. A következő tényleges bootstrap külön jóváhagyott sávban fut.
