# Tâches : une seule liste — point 7 de l'audit des doublons (03/12/2026)

Décision (recommandée, Sam : « fais tout ») : une liste. Le rappel des tâches en retard de TF Buddy est fondu dans la
liste de la page (une ligne par tâche, la source en gris) et ne montre à part que ce que la page ne montre pas déjà.
Aucune tâche deux fois. Sécurité : TF Buddy ne compare pas le magasin au jeton sur ses routes de tâches ; notre route
refuse un jeton d'un autre magasin (`btqBonMagasin`).

**Avant** : le bloc « En retard » (le rappel de TF Buddy, `/shops/{s}/task-reminders`) listait toutes les tâches en
retard en tête de la page ; deux d'entre elles étaient aussi, plus bas, « pas encore faite » dans leur checklist, et
leur checklist dans « À corriger ». La route ne contrôlait que le magasin de la réponse, pas celui du jeton.

**Après** :
- Une tâche du rappel pas encore faite qui est dans une checklist d'aujourd'hui (même n° de tâche ; sinon le même nom,
  s'il n'y en a qu'une) est montrée sur sa ligne : « en retard de 2 h » en rouge, puis « (rappel de TF Buddy, échéance
  …) » en gris ; sous le nom de la checklist, « 1 en retard ».
- Le bloc devient « En retard, hors des checklists du jour » et ne garde que les autres (ici, « Contrôle des dates (DLC)
  du comptoir ») ; il disparaît s'il n'en reste pas.
- Le rail compte les tâches du rappel, chacune montrée une fois dans la page ; l'infobulle le dit.
- `GET /dashboard/taches/retard` : un jeton d'un autre magasin → 403, rien ne part à TF Buddy ; sans le contrôle chargé,
  rien ne part non plus (tests : `php panel/bin/tests_personnel.php`, « Le bon magasin »).

| Avant | Après |
|---|---|
| `avant-1-page.png` (3 tâches dans le bloc) | `apres-1-page.png` (1 dans le bloc, « 1 en retard » sous deux checklists) |
| `avant-2-checklists.png` (« pas encore faite » seulement) | `apres-2-checklists.png` (la tâche en retard sur sa ligne) |

Les données sont **fictives** : les trois tâches en retard du banc (`personnel_sim.php`, n° 901 à 903) et les checklists
du jour servies par `capturer.cjs` (901 et 902 y sont, 903 non). Le reste est lu en production, en lecture seule.

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8121 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/taches-une-liste/capturer.cjs avant|apres

« avant » a été pris sur le code du commit 2b14d10 ; « après », sur ce commit. À vérifier sur des données réelles : que
le `task_id` du rappel est bien le `taskId` des checklists du jour (sinon le rapprochement se fait par le nom, et une
tâche non rapprochée reste dans le bloc : jamais perdue, au pire montrée à part).
