# Tippjáték visszatérés a Profilból

## Érintett fájl és koherencia

A jóváhagyott javítás a védett `wp-content/mu-plugins/impactshop-identity-panel.php` fájlban egyetlen pontos célt, a `https://sharity.hu/tippjatek` címet adja a meglévő Profil-visszatéréshez. A natív, HTTPS-es `GET /profil/` sikeres befejezése a fix `https://sharity.hu/api/sharity/session/start?return_intent=tippjatek&profile_return=1` címre irányít. A webes indítás a meglévő `sajat-sharity` WordPress-intentet használja. Az oldalon belüli bejelentkezési átirányítás a külön webes javítás része.

A Saját Sharity, a Vásárlási Segéd és a Hatás Körök pontos visszatérése, a FactLens aláírt kontextusának elsőbbsége és a duplikált vagy tömbös query elutasítása megmarad. A változás a redirect célt érinti. A grant, süti, session, Profil- és Web Session API, fogadás, import, jutalom, pont és Offerwall feldolgozása változatlan. A Bástya csak ennek a futtatófájlnak a lenyomatát követi a `docs/impactshop-guard-hashes.json` és `docs/impactshop-guard-hashes.sha256` fájlban.

## Kockázat és rollback

A hibás visszatérés belépési hurkot okozhat. Az új cél csak kanonikus hoston, a meglévő nyers query és pontos útvonal ellenőrzése után választható ki. Az ismeretlen, hibás és idegen cím a meglévő ágon marad. Egy külön engedélyezett éles kiadás előképe az `ac728ad901e6bb3ed19555e71181e8332cf83ffdbaebc976c11b239c12d4f171` SHA-256 és `0444` mód. A Bástya a saját kiadási azonosítóhoz kötött mentésből, a kiadott lenyomat egyezésekor állítja vissza. A páros webes változat visszaállítása megelőzi a WordPress-fájl visszaállítását. A forrásból ez a célzott módosítás külön visszavonható.

## Smoke és kézi ellenőrzés

- A Profilból visszatérő Tippjáték pontos 303-as célja, a három meglévő cél és az aláírt FactLens-kontextus prioritása.
- Duplikált, tömbös, idegen hostú, porttal, eltérő queryvel vagy töredékkel megadott visszatérés és hiányzó resolver.
- Belépni próbáló, majd önként a Profilban hitelesítő játékos a Tippjátékra jut vissza. A második sikertelen hitelesítés lezárja a kört. A nyilvános meccslista, az Offerwall és a FactLens-linkek továbbra is elérhetők.
- A helyi célteszt a natív PHP visszatérést méri. Böngészős elfogadás és tényleges éles bejelentkezés külön, a két összeillő változattal igazolható.

Helyben 169 visszatérési eset futott az éles FactLens-resolver byte-azonos másolatával. A Profil útvonal- és kódmentési teszt is átment. A teszt nem indított élő WordPress-munkamenetet.
