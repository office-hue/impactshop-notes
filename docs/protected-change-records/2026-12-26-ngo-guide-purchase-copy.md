# Civil Impact Shop útmutató · vásárlási feltétel

## Érintett fájlok

Az `impact-shop-ngo.html` és az `impact-shop-ngo-en.html` egy-egy mondatban a kiválasztott szervezet részesedését az előre közölt feltételekhez, a teljesített vásárlás helyes hozzárendeléséhez és jóváhagyásához, valamint az igazolt szervezeti jogosultsághoz köti. A két sablon a `wp-content/mu-plugins/impactshop-ngo-guides/` könyvtárban található. A `docs/impactshop-guard-hashes.json` két bejegyzése és a `docs/impactshop-guard-hashes.sha256` kísérő összege követi a változást. A [feltételek 4.2–4.4. pontja](https://sharity.hu/legal/2026-11-03-r3/SHARITY-ASZF.pdf#page=2) alapján a LEGAL AI V. pontosított szövegpárja került a jelöltbe.

| Sablon | Előd SHA-256 | Jelölt SHA-256 |
| --- | --- | --- |
| HU | `445453dade0070c2b76d821ab0092d0ea02863278ba76859923d85579a528178` | `d9de5f9bd4f0c68b0dda010218a93f358920e904d917894d40ffa4b5f3ad79db` |
| EN | `12285412e0517d125d4c6010c150a5e8be6c3cbc948489922608ad4c81102950` | `2e1964022de498f0b5e1399b0cee6aba5e4110ff7fbb98411abeddeef2b82525` |

## Smoke

Helyben mindkét sablonban egyetlen sor változott. A HTML-elemek, a GYIK, a kifizetési szöveg és a hivatkozások egyeznek az előddel. A leltárban két hash változott. A két kísérő ellenőrzőösszeg egyezik. Kiadáskor a [magyar](https://app.sharity.hu/ngo-guides/impact-shop/) és [angol](https://app.sharity.hu/ngo-guides/impact-shop/?lang=en) oldal, a nyomtatás, az útmutatóadatok és a JYSK-riport védett kontrollja szükséges. A két nyelv eltérő állapota esetén a fájlpárt vissza kell állítani.

## Visszaállítás (rollback)

A főági forrásból a két sablonra külön kiadási azonosító kell. A Bástya ellenőrzi a friss elődöt, a 0600 mentéseket és a célmódokat. Részleges kiadásnál a saját telepített hashhez kötött visszaállítás fordított sorrendben történik. Utána mindkét előd hashét, módját és nyilvános tartalmát vissza kell olvasni.
