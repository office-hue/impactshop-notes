# Civil Impact Shop útmutató — 2026. december 22.

A magyar és angol útmutató az általános negyedéves elszámolás csatornánkénti 5 000 Ft-os küszöbét, a jogos egyenleg továbbvitelét, a megszűnéskori teljes elszámolást és az egyedi reklámkampány eltérését pontosítja. A kapcsolódó GYIK a vásárlás partneri feltételét a szervezet kifizetési küszöbétől elkülönítve írja le. Mindkét nyelv az [ÁSZF 6.3–6.5. pontjára](https://sharity.hu/legal/2026-11-03-r3/SHARITY-ASZF.pdf#page=3) hivatkozik.

| Sablon | Éles előd SHA-256 | Kiadási jelölt SHA-256 |
| --- | --- | --- |
| `impact-shop-ngo.html` | `36ad5c32388a828825ef7d595f6fce5019ac630cd546e30df03768a0d5ab423c` | `445453dade0070c2b76d821ab0092d0ea02863278ba76859923d85579a528178` |
| `impact-shop-ngo-en.html` | `a411989f73d87776555c03115488972ca730a0bf95195670969d3502f19fa2a3` | `12285412e0517d125d4c6010c150a5e8be6c3cbc948489922608ad4c81102950` |

A két kiadási jelölt az éles előd jóváhagyott kifizetési és GYIK szakaszaiból készült. A `eb16ae242bbf1661f071efe0a7a5c81119d2627f` főági előd még kiadatlan magyar és angol havi elszámolási és szintbónusz-megfogalmazásai az elődben és külön megőrzött diffben érhetők el. A kifizetési folyamathoz tartozó aktív kód, egyenleg és tranzakció változatlan.

Kockázat a két nyelv eltérő publikált állapota. Forrásművelet előtt a főági alapot, a két exact jelöltet és a Bástya-manifest két hashét kell visszaolvasni. A meglévő production release csak exact merged main fájlra nyílhat. A két élő előd és a privát 0600 mentések visszaolvasása után kizárólag a két sablon a fájlcsere célja. A helyi, külön gyökéren végzett kétfájlos előkészítés, csere és CAS-visszaállítás sikeres, a `0444` fájlmód és `0555` szülőmód visszaállt. Élő kiadás és restore függő.

Kiadási smoke. A [magyar útmutató](https://app.sharity.hu/ngo-guides/impact-shop/) és az [angol útmutató](https://app.sharity.hu/ngo-guides/impact-shop/?lang=en) eredeti útvonalán a rövid összefoglaló, a kifizetési rész, a GYIK és a kattintható ÁSZF-hivatkozás ellenőrzendő. Részleges hiba esetén kizárólag a saját kiadott hashhez kötött mentés állítható vissza, fordított sorrendben, a két régi fájl és útvonal újbóli visszaolvasásával.
