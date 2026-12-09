# Tippjáték natív belépés egy fiktív profilhoz

## Érintett fájl és hatás

Az `impactshop-identity-panel.php` az egyfiókos próba meglévő Profil és handoff GET-jein a pontos operátori engedélyhez köti a járulékos takarítás kihagyását. Az egyszeri foglalás a natív véletlen azonosítóhoz és tulajdonosi granthoz kötődik. A megfelelő Web Session forrás külön repóban kezeli a handoff és beváltás azonos foglalását.

A normál owner-hitelesítés, kvóta, lejárat, kódmentés, pontszabály és a #326 profilfelülete változatlan. Az előzetes pont- és ajánlási hookok csak a hiteles operátori próbánál vagy a saját, megjelölt próbaprofilnál maradnak el. A jelölés önmagában nem korlátozza az idegen profilt. A funkció alapból zárt, az éles linket, importot, jutalmat és kifizetést ez a forrás nem kezeli.

## Kockázat és rollback

A MyISAM foglalás és az InnoDB grant külön írás. Bizonytalan válasznál csak exact saját readback és célzott lezárás következhet. A meglévő súlyos DB-hibára vonatkozó vészleállítás megmarad. Ha az opt-in érvényes foglalás nélkül nyitva lenne, a Web Session beváltása 503-at adhat. A mintát csak visszaolvasott exact foglalás után lehet megnyitni. Lezáráskor a saját kérelmek kifutása és visszavonása után az opt-in zárása előzi meg a foglalás törlését. Egy később külön engedélyezett kiadásnál a Bástya az exact élő elődöket menti, majd eredeti hash/mód és saját telepített hash alapján állít vissza. A forrás visszaútja a két kapcsolódó forrásváltozás célzott visszavonása.

## Smoke és kézi ellenőrzés

- Elkülönített körben egy fiktív profil natív belépése, saját grant és session, hibás vagy ismételt kérés elutasítása, pont és szavazat változatlansága, idegen lejárt és aktív rekordok egyezése és saját lezárás.
- Az engedélyezett próba előtt a normál Profil és kódmentés, a Körök-visszatérés, az eredeti FactLens-link, valamint az import/jutalom állapota. A tesztprofilon kívüli szereplő előtt a próba zárva marad.
- A korábbi Mini WP/MySQL ellenőrzés az éles elődön futott végig. Az ezen a főági jelölten módosult korai ellenőrzés külön célzott tesztet kapott. Éles vagy közös staging művelet nem történt.
