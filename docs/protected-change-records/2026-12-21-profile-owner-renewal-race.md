# Profil: egyidejű munkamenet-megújítás

Érintett fájlok: `wp-content/mu-plugins/impactshop-identity-panel.php`, `docs/impactshop-guard-hashes.json`, `docs/impactshop-guard-hashes.sha256`. Smoke scope: `identity_and_points`, `route:profil`, `flow:profile-return-account`, `flow:profile-return-restore`, védett kiadási előellenőrzés és checksum.

## Hiba és határ

Két már hitelesített saját munkamenet-kérés ugyanabban a másodpercben ugyanazt a két időbélyeget számíthatja. Miután az első frissítette a sort, a második zárolva már a kívánt állapotot találhatja, így az UPDATE nulla módosított sort ad. A korábbi kód a valódi hibával azonosan tartós közös tiltást állít be. A helyi célteszt ezt a régi forrásban reprodukálja. A 2026-12-21-i éles esemény kiváltójával nincs naplóból igazolt egyezés.

`wp-content/mu-plugins/impactshop-identity-panel.php`, az `impactshop_identity_owner_authorized()` által hívott `impactshop_identity_owner_renew_coupled()`: csak a hiba nélküli nullás eredményt fogadja el, és csak akkor, ha a már zárolt, saját aktív, vissza nem vont sorban **mindkét** pontos céldátum egyezik. Ezután kötelező a meglévő közös, pontos SQL-visszaolvasás és sikeres commit. A közös owner-policy, a kézi tiltás, a belépési nonce/kód/eredet, a tulajdonosi egyezés, valamint a grant kiadása, aktiválása és visszavonása változatlan. Az izolált szigorú út megtartja a tiltást SQL-hiba, eltérő sor, hibás visszaolvasás vagy commit esetén. Nem módosul UI, redirect, cron, pont, import vagy más üzleti írás.

## Elfogadás és kiadás

- `php tests/impactshop-profile-owner-renewal.test.php`: a termelési PHP valós függvényeinek izolált, szkriptelt `wpdb` válaszai; rendes megújítás, azonos másodperces 0-row, egyetlen eltérő cél, SQL-hiba és hibás nullás eredmény, hiányzó zárolt sor, hibás visszaolvasás/commit, jogosulatlan és kézi tiltás. Nem natív MariaDB-bizonyíték.
- `php tests/impactshop-owner-policy-runtime.test.php`, a strukturális route/callback leltár, PHP lint és hash-check. A tárolóréteg nulla változott soros szemantikáját külön, eldobható natív fixture igazolhatja: két azonos céldátumú megújítás, valódi SQL-kontroll, majd mindkét dátum és a retesz visszaolvasása. Élesben nem idézünk elő hibát.
- Kiadás a szokásos független review és CI után, az NGO Admin sole íróval, a meglévő staging → éles Bástya exact-file úton, privát mentés és megfelelő élő előd esetén. Éles előd SHA `88cba1f9…b961c`, jelölt SHA `0a883a0b…0760c1`. Stagingen saját szintetikus fiók; élesben fájl/engedély hash, természetes Watchdog kapupróba, retesz értékmentes visszaolvasása. Sem globális reset, sem kézi tiltás módosítása nincs a kiadás részeként. Rollback: csak a saját release manifesttel és aktuális utóhashsel exact PHP-restore; a közös opció és a már meglévő munkamenetek érintetlenek.
- Kézi UI: a jóváhagyott saját tesztfiókkal a normál Profil-belépés után legyen olvasható a Profil, és a rendes visszatérési link a várt oldalra vezessen. Egy meglévő másik engedélyezett owner GET továbbra is csak a saját adatait adhatja. Az elkülönített negatív próba nem engedhet jogosulatlan kérést. Éles normál profilteszt, staging és deploy ebben a forrásnyugtában nem történt.
