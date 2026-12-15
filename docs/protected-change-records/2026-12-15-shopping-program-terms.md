# Sharity partnerprogramok feltételei

## Érintett fájl és koherencia

A `docs/bastion-guard-status.md` a privát WordPress operátori bővítmény kiadási bizonyítékát rögzíti. A saját `wp-content/mu-plugins/impactshop-program-terms.php` lenyomata `0193e93c4e2bbff8c91cb8cd7611761d13b3d50081aa52391e36946cbff20425`. Az egyetlen adatírási pont az `impactshop_program_terms_v1` opció. Az idegen partner vagy kiadó a konfigurációs egyezésnél áll meg. A párhuzamos módosítást a fizikai előképhez kötött csere kezeli. [Adat- és műveleti szerződés](../sharity-shopping-program-terms.md).

## Rollback

Az új bővítmény előképe fizikai hiány. A fájl a saját kiadott lenyomatából és manifestjéből állítható vissza erre az állapotra. Az opció külön `0600` előképmentést kap, és a saját aktuális utólenyomat egyezésekor állítható vissza. A pontos éles ablak és az igazolt első partnerprogram-jóváhagyás a telepítés előfeltétele.

## Smoke és kézi ellenőrzőlista

Szintetikus WordPressen a `status` először fizikai hiányt jelez. Egy saját, jóváhagyott esemény azonos revízióval újraolvasható. Az eltérő kiadó hibát kap, az előző revízió megmarad. A Vásárlási Segéd meglévő ajánlati felülete betölt. A helyi WP-CLI/InnoDB próba átment. A staging és az éles elfogadás függőben van.
