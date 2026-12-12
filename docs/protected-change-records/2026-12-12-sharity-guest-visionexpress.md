# Sharity Business Agent vendéglink · Vision Express

A WordPress forrás egyetlen új MU fájlja az `impactshop-sharity-guest-link.php`. A Business Agent a beszélgetésben erősíti meg a civil szervezetet. A Sharity szerver csak jóváhagyott, aktív NGO-hoz állíthat ki linket az `ImpactShop_Sharity_Guest_Link::issue($ngoId)` hívással. A kibocsátó a szerveroldali integráció belépője. A Business Agenthez eljutó link forrását és frissítését az Impact Shop és a Hub gazdája köti be.

## Kötés és működés

- Egyetlen ajánlat. Vision Express (`visionexpress`), Dognet CID `223`, CHID `26081`, cél `https://www.visionexpress.hu/`. Az `impactshop_sharity_guest_visionexpress_v1` WP opció alapértelmezésben üres. Aktiváláskor az operátor kizárólag a jóváhagyott, kanonikus action-origin Dognet-base értéket állíthatja be, az eredeti `refid` egyezésének értékmentes visszaolvasásával. A handler csak ezt a szerveroldali kötést és az aktív NGO katalógust használja. A shop CSV lekérés nem része a kérésnek.
- A link HTTPS-példányhoz és pontos ajánlathoz kötött, legfeljebb 15 percig érvényes. Tudatos navigáció jeleinél `303` visz ugyanazon WP REST alapra, legfeljebb 60 másodperces külön handoffal. Ekkor nincs intentírás. Mindkét kéréshez `navigate/document/?1` kell, üres query és body mellett. HEAD, előnézet, előtöltés és hiányzó aktiválási jel esetén `204`, affiliate és intent nélkül.
- A második lépés ellenőrzi a meglévő binding sémát és a request-key egyedi indexét. Egy nonce-hoz egyetlen sor tartozhat. `302` csak a teljes tartós kötés visszaolvasása után jár. Egy pontosan azonos, még érvényes újraküldés ugyanazt a SAT1-et adhatja. Az egyszeri korrelációs sor mellett a külső hálózat több navigációt is láthat.
- Az elszámolás a meglévő readeren a SAT1 hash, a partner, a pontos channel, a redirected státusz és az eredeti numerikus NGO azonosító alapján olvas. A guest subject csak az adott handoffhoz tartozik. A forrás a meglévő affiliate-intent táblát használja és a meglévő megőrzési idővel ír. A `/go`, a Profil, a ponttermelő, a feloldási guard, valamint az import és a kifizetés forrása változatlan.

A navigációs fejlécek böngészőjelek. A chatbeli igen nem WP-hitelesítés, az aktiválási jel nem felhasználói azonosság és nem hitelesített botkizárás. A route-hoz kiadott hiteles Sharity-link a választást és a célkötést hitelesíti. A linkből az NGO-azonosító nem olvasható ki. A nyugtákban csak státuszok és egyezések szerepeljenek.

## Ellenőrzés és kiadás

A PHP fixture a két tényleges callbacket és a változatlan elszámolási resolvert futtatja, szintetikus WordPress- és adatbázis-adapterrel. Ellenőrzi a passzív út nulla írását, a két átirányítást, a módosított vagy lejárt választást, a példány- és `refid`-eltérést, az aktív NGO-t, a duplikált kulcsot, a bizonytalan readbacket és a változatlan pénzügyi olvasót. A fixture a Locationt vizsgálja és nem követi. Az Impact külön IAB loopback eredménye Chromiumban igazolta a két aktivált GET jeleit. A natív Business Agent publikus HTTPS és a mobil Safari továbbra mérendő.

A helyi futásokban 101 binding és 55 pénzügyi ellenőrzés sikerült. A régi affiliate és a Bástya regressziói is sikerültek. Eldobható helyi célon a tényleges jelölt PHP-t a meglévő release eszköz az eredeti hiányból `0444` módra telepítette és SHA-egyezés mellett visszaállította az eredeti hiányt. A szülő módja végig `0555` maradt a műveletek lezárásakor. Natív WordPress/MySQL kérés ezen a jelölten még nem futott.

A későbbi staging út a meglévő `https://app.sharity.hu/impactshop-staging` elkülönített WP/DB a Bástya exact-file kiadásával. A meglévő regressziós AJAX-nyugta ehhez a két navigációs fejléchez nem adott mérést. Külön staging sávban elsőként a cél hiánya és a saját opció OFF állapota olvasandó vissza, majd a pontos forráshash, mód és natív betöltés. A tényleges Hub próba előtt kell a két hopot megkülönböztető, izolált szintetikus bizonyíték. A passzív esetekben mindkét hopnál nulla sor és nulla külső kérés, az aktív esetben pontosan egy szintetikus kötés és egy egyező SAT1-hash kell. A mérést olyan támogatott böngészőúton szabad elindítani, amely a staging választ eléri és a második hop külső célját követés előtt tiltja. A próba után az opció OFF és az ideiglenes tesztlink érvénytelen. Új általános megfigyelő végpont nem része ennek a változtatásnak.

A partner új ChatGPT-forgalmi csatornájának jóváhagyása és a Hub linkforrása külön függőség. A technikai Payment-nyugta a SAT1 kötést fedi. Publikus kiadás vagy élő affiliate kattintás előtt külön jóváhagyás, meglévő szűk release sáv és pontos előd-readback szükséges.

## Visszaállítás

Az operátori OFF lépés a saját opció kiürítése az aktuális érték egyezésével és friss OFF visszaolvasással. Ez érvényteleníti a már kiadott linkeket is. Fájl-visszaállításnál a Bástya saját manifestjéből, a kiadott hash egyezése esetén az új út eredeti hiánya áll vissza. A pontos út hiányát, illetve a stock régi fájlok hash-eit vissza kell olvasni. A már létrejött szabályos intentek a meglévő megőrzési szabály szerint kifutnak.
