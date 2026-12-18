# Sharity Profil – a meglévő fiók belépőűrlapja (2026-12-18)

Protected files touched: `wp-content/mu-plugins/impactshop-identity-panel.php`, `wp-content/mu-plugins/impactshop-identity-panel.js`, `docs/impactshop-guard-hashes.json`, `docs/impactshop-guard-hashes.sha256`. Smoke scope: `profile_identity_surface`, `identity_and_points`, `deploy_guard`, a meglévő belépés/mentés és visszatérés.

Kiindulás: Notes `4d8b8342`. A teljes `impactshop_identity_panel` shortcode `/profil/` belépőmezői nem tartoztak űrlaphoz, miközben ugyanazon az oldalon a kódmentés külön űrlap. A meglévő fiók belépője önálló, címkézett POST-űrlap lesz, stabil mezőazonosítókkal és `username` / `current-password` automatikus kitöltési jelöléssel. A kompakt shortcode változatlan.

- PHP: a Belépés űrlap a meglévő restore végpontra mutat, de a gomb az új kezelő csatlakozásáig tiltott. A mentési markup, a WP hooks, a REST route/permission, a backend credential, rate limit, pont, grant/session és redirect policy nem változik.
- JS: az egyetlen submit a DOM aktuális mezőértékeit olvassa és a meglévő `postWithNonce` hívást használja. A régi markup kattintása kompatibilis; folyamatban lévő vagy sikeres belépés nem indulhat újra. Hiba esetén a gomb újra használható. A locale overlay meglévő közvetlen label/h4 szelektorai az űrlapon is egyeznek.
- Kockázat és ellenőrzés: régi asset/új markup, kettős POST, véletlen natív navigáció, mobil címke/fókusz, Mentés és return változatlanság. A célzott `tests/impactshop-profile-copy.test.mjs` az eredeti PHP-t és JS-t használja, fiktív mezőértékekkel és elfogott HTTP-val. Fiókadat, éles login, üzleti írás vagy valós jelszókezelő-kiválasztás a helyi próbában nincs.

Helyi eredmény: 31/31 izolált Chromium-teszt, PHP és JS szintaxis, a Profil clarity/kódmentés/becenévzár és statikus Identity v2 kontrollja sikeres. A Profil-visszairányítás PHP-tesztje 145 esetet igazolt; a külső kanonikus resolver ezen a futáson nem futott. Az NGO olvasói nyugtáján az éles PHP és JS bájtra egyezik az exact kiindulással, mindkettő `0444`. Az Apple Jelszavak rendszerfelület és az éles betöltés nincs igazolva.

Kiadáskor a sole NGO Admin előbb olvassa vissza a PHP, JS és változatlan locale overlay exact éles előképét. Meglévő Bástya exact-file, privát backup és hash-CAS; előbb JS, utána PHP, hash/mód és statikus JS byte readback; külön staging/éles jóváhagyás és időablak. Rollback: előbb PHP, utána JS az exact saját backupból; byte- és módellenőrzés. A közös védelemhez nem nyúlunk.

Kézi UI ellenőrzés csak külön jóváhagyott kiadás után, elkülönített tesztprofillal: `/profil/`, „Belépés meglévő fiókba”, válassz mentett belépést és nézd meg, hogy a két mező itt töltődik ki, a külön Mentés érintetlen marad. Kattintással vagy Enterrel egyszer induljon a belépés, és a kezdő felületre a meglévő szabály szerint térjen vissza. Hibás kitöltésnél maradjon a lapon, és a gomb váljon újra elérhetővé. Ne küldj azonosítót vagy kódot a nyugtába.
