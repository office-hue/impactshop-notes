# Tippjáték visszatérés a Profilból

## Érintett fájlok és koherencia

A jóváhagyott javítás a védett `wp-content/mu-plugins/impactshop-identity-panel.php` fájlban egyetlen pontos célt, a `https://sharity.hu/tippjatek` címet adja a meglévő Profil-visszatéréshez. A védett `impactshop-identity-panel.js` ugyanezt a célt viszi tovább a meglévő HTTPS-es `/profil/` sikeres művelete utáni PHP-bejegyzéshez. A natív, HTTPS-es `GET /profil/` sikeres befejezése a fix `https://sharity.hu/api/sharity/session/start?return_intent=tippjatek&profile_return=1` címre irányít. A webes indítás a meglévő `sajat-sharity` WordPress-intentet használja. Az oldalon belüli bejelentkezési átirányítás a külön webes javítás része.

A Saját Sharity, a Vásárlási Segéd és a Hatás Körök pontos visszatérése, a FactLens aláírt kontextusának elsőbbsége és a duplikált vagy tömbös query elutasítása megmarad. A változás a redirect célt érinti. A grant, süti, session, Profil- és Web Session API, fogadás, import, jutalom, pont és Offerwall feldolgozása változatlan. A Bástya mindkét futtatófájl lenyomatát követi a `docs/impactshop-guard-hashes.json` és `docs/impactshop-guard-hashes.sha256` fájlban.

## Kockázat és rollback

A hibás visszatérés belépési hurkot okozhat. Az új cél csak kanonikus hoston, a meglévő nyers query és pontos útvonal ellenőrzése után választható ki. Az ismeretlen, hibás és idegen cím a meglévő ágon marad. Az éles PHP-előkép `ac728ad901e6bb3ed19555e71181e8332cf83ffdbaebc976c11b239c12d4f171`, a hozzá tartozó JS-előkép `0cc537d0fad93b4238af9de8dcd45a48e9c825183c274f3d60885ad262fc4db5`. Mindkét fájl módja `0444`. Egy összehangolt kiadásban a Bástya előre elkészíti mindkét pontos 0600 mentést és manifestet, majd elődlenyomat-vizsgálattal először a PHP-t, utána a JS-t telepíti. A Profil a két fájl módosítási idejéből számítja a JS verzióját. A JS telepítése és saját visszaállítása után a közzétett asset verziójának és tartalmának egyezését ellenőrizni kell. A páros webes változat csak a két WordPress-fájl visszaolvasása után válthat. Hiba esetén a már kiadott elemeket fordított sorrendben kell visszaállítani, web, JS, PHP. A Bástya csak a saját pontos kiadott lenyomatból és megfelelő manifestből állít vissza.

## Smoke és kézi ellenőrzés

- A Profilból visszatérő Tippjáték pontos 303-as célja, a három meglévő cél és az aláírt FactLens-kontextus prioritása.
- Duplikált, tömbös, idegen hostú, porttal, eltérő queryvel vagy töredékkel megadott visszatérés és hiányzó resolver.
- Belépni próbáló, majd önként a Profilban hitelesítő játékos a Tippjátékra jut vissza. A második sikertelen hitelesítés lezárja a kört. A nyilvános meccslista, az Offerwall és a FactLens-linkek továbbra is elérhetők.
- A helyi böngészős fixture a Profil visszaállító gombjától a natív PHP 303-as döntéséig követi a termékfájlokat. A tényleges éles bejelentkezés külön, a két összeillő kiadással igazolható.

Helyben 169 visszatérési eset futott az éles FactLens-resolver byte-azonos másolatával. A Profil útvonal- és kódmentési teszt is átment. A teszt nem indított élő WordPress-munkamenetet.

A 39 célzott Playwright-ellenőrzésben a régi JS az új PHP mellett is elvesztette a Tippjáték célját. A két jelölt a visszaállító gombtól a pontos 303-as döntésig átment, a FactLens-kontextus és a hibás kérések ellenpróbáival együtt. A régi account-save böngészős fixture két meglévő próbája az éles előd JS-ével is időtúllépést adott. A natív kódmentési próba külön sikeres. A Bástya helyi próbája ellenőrizte a két mentést, az alkalmazási és visszaállítási sorrendet, a fájlmódokat és a gyorsítótár-verzió növekedését.
