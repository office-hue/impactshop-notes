# Dognet első jelentés a rögzített vásárlási kötés alapján

## Érintett fájl és működés

A védett fájl a `wp-content/mu-plugins/impactshop-dognet-points.php`. A két Bástya-lenyomat ehhez a jelölthöz igazodik.

A Dognet poll első, függő vagy jóváhagyott jelentésének besorolását módosítjuk az elkülönített forráságban. A bemenet a hiteles Dognet-sor és a meglévő WordPress SAT1 intent. A kimenet a jelenlegi pontledger capture bemenete. A korábban lefagyasztott gyökér, a nyers Pending ismétlésgát, a kézi állapot és a pénzügyi számítás elsőbbsége megmarad. A Dognet jellegét, az eredeti kampányt, a csatornát és a stabil civilazonosítót az olvasó együtt vizsgálja.

A konkrét veszély az, hogy a mai boltlistából származó egyezés felülírhatja a vásárláskori állapotot. Hibás vagy hiányzó történeti kötés kézi ügy. Besorolás előtt csak olvasás történik. A jelenlegi pontledger eredeti profilhoz kötött tulajdonosi feltétele megmarad. A pontprofil nélküli vendég civil-elszámolása külön termékút. Új útvonal, választó, adatbázismigráció és visszamenőleges adatjavítás nem tartozik ehhez a változáshoz. A meglévő belépési ponton kell az új olvasót meghívni, mert a poll ott alkalmazza az aktuális kampányszűrést.

## Kiadás és rollback

A Bástya előképe a #368 forrásfa, a Dognet-adapter SHA-256 értéke `a86f7493aad18db99988335d85c7b78a54b07ae3a290a2719917a3b0448e2657`. Kiadás előtt a WordPress gazda összeveti az éles fájlt és módot, és megőrzi az ellenőrzött saját előképet. Visszaállítás csak a ténylegesen telepített jelölt SHA-jának egyezésekor, a mentett fájl és mód pontos visszatöltésével. Az ellenőrzés része a célzott PHP-lint, az éles mód és SHA visszaolvasása és a természetes poll passzív kontrollja. Régi tételek állapotát és egyenlegét a meglévő nyugtákból kell egyeztetni. A forrás és a WordPress kiadása külön státusz.

## Smoke és ellenőrzőlista

Szintetikus A és B bolt. A eredeti vásárlása a lista változása után azonos kampányhoz és csatornához kötődik. A hibás kampány, csatorna vagy NGO kézi marad. B működik, a már rögzített jóváhagyás ismétlésénél nincs új árfolyamhívás, a régebbi Pending és a puszta elutasítás nem jelent korrekciót. Élő elfogadáskor a meglévő profil- és pontnézet, az ismert rendezett tétel, az eredeti kézi eset és a normál Shopping választó ellenőrizhető. Új vásárlás, kézi poll és pontművelet kívül esik az ellenőrzésen.

A független review észrevétele után a sérelmes eredeti csatornához kötött last-click jelölővel ismét érkező, bájtra egyező régi Pending is átmegy a korábbi #359 ismétlésgát pontos gyökér-, logikai és payload-ellenőrzésén. Az ismétlés nulla új capture-t, az eltérő payload egy kézi capture-t adott a szintetikus pollban. Az adapter- és Dognet transport fixture sikeres. A natív könyvelési próba futása külön igazolandó.
