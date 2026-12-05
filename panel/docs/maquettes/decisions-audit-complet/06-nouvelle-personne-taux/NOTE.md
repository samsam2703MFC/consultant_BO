# 06 · Mon équipe › Nouvelle personne : le taux horaire, facultatif

**Codé le 05/12/2026 : tel que proposé** (Sam : « 6 ok »). Le champ « Taux horaire (facultatif) » sous « Contrat »
(`panel/public/dashboard/personnel.js:85`), contrôlé avant l'envoi, et l'état final de la fenêtre (`creer`, `:109` ;
`clore`, `:56`). Au serveur, `wr_personnel_creer` (`panel/src/personnel_tfb.php:276`) : le taux contrôlé par la fonction
commune avec la fiche, `tfaTauxHoraire` (`panel/src/tfb_appel.php:193`, appelée par `eqfCorpsPatch`), 400 avant toute
lecture s'il est faux ; la création par `tfaEcrireMagasin` (sans réponse : 504, « issue incertaine, relisez l'équipe »,
rien de rejoué) ; puis `PATCH /employees/{id}` {money_per_hour} (`:303`), le compte du magasin seul ; la réponse gagne
`taux` (`ecrit`, `refuse`, `incertain`), jamais la valeur ; le journal : « taux horaire modifié ». L'identifiant lu dans
`id`, `id_employee`, `inserted_id`, à la racine ou sous `data` (`pstIdCree`, `:255`). Tests : `panel/bin/tests_personnel.php`
(29 cas de plus, 137 en tout). Au banc : `ETAPE=code` de `capturer.cjs` → `code.png`, `code-requetes.png` (les deux écritures reçues,
dans l'ordre), `code-echec.png` (le taux refusé par le TF Buddy simulé, `GET /banc/personnel-refus-taux`). Reste
incertain : l'identifiant que rend le vrai `POST /employees` (sans lui, « mettez-le dans sa fiche »).

**Décision de Sam.** `| 06 | 2 | A1, taux horaire dans Nouvelle personne | oui : un champ facultatif, écrit juste après la
création, compte du magasin |`

**Aujourd'hui** (`avant.png`). La fenêtre (`panel/public/dashboard/personnel.js`, `rendNouvelle`, `creer`) n'a pas de
taux. `wr_personnel_creer` (`panel/src/personnel_tfb.php:252`) envoie `POST /employees` avec le corps de
`pstCorpsCreation` (`:131`), sans `money_per_hour`. Le taux se met ensuite dans la fiche : `wr_equipe_personne`
(`panel/src/equipe_fiche.php:191`), `eqpBonMagasin` puis `eqpEcrire('PATCH', '/employees/{id}')`, le taux validé par
`eqfCorpsPatch` (`:150` : un nombre de 0 à 100, 2 décimales). D'ici là, la fiche dit « pas de taux au panel : son coût
ne compte pas ».

**Le panel TF Buddy** (`/home/user/TFB-Panel`, `858a51c`) fait de même, en deux temps, avec le compte connecté.

- Créer : `views/employee/new.twig:191-201` (`id_shop`, `name`, `surname`, `display_name`, `phone`, `phone_country`,
  `lang_code`, `employment_type`, `pin`, `workstations` ; pas de taux), `:206` `POST /ajax/employees` →
  `controllers/Employee/EmployeeController.php:55-67` → `repositories/EmployeeRepository.php:24-28` : `POST /employees`.
- Le taux : `views/employee/overview.twig:1036-1052` (`saveSalary`) : `PATCH /ajax/employees/{id}` avec
  `{ money_per_hour: <nombre ≥ 0> }` → `EmployeeController.php:79-91` → `EmployeeRepository.php:36-38` :
  `PATCH /employees/{id}`.
- Le compte : `core/ApiClient.php:36-44`, `Authorization: Bearer` + le jeton de la session connectée (le magasin).

**Proposé** (`apres.png`, `requetes.png`, `apres-echec.png`, `planche.png`).

- Sous « Contrat », un champ **« Taux horaire (facultatif) »**, aide « en €/h ; sans taux, son coût ne compte pas »,
  même saisie que la fiche (15,80 ou 15.80, de 0 à 100). Vide : rien ne change, une seule écriture.
- Rempli : il est contrôlé avant la création (faux : « Le taux horaire doit être un nombre (par exemple 15,80). », rien
  ne part). La personne créée, le serveur envoie dans la même route `PATCH /employees/{id}` avec `money_per_hour` seul,
  le compte du magasin seul (`tfaBonMagasin`, déjà contrôlé en tête de route, puis `tfaEcrireMagasin`). `requetes.png` :
  les deux écritures reçues par le TF Buddy simulé, parties par les routes d'aujourd'hui.
- Ce que dit la fenêtre :

| La création | Le taux | La fenêtre |
|---|---|---|
| faite | écrit | se ferme : « Inès Martin est dans l'équipe (TF Buddy). » (comme aujourd'hui) |
| faite | refusé | reste, champs grisés, « Fermer » : « Inès Martin est dans l'équipe (TF Buddy). Son taux horaire n'a pas pu être enregistré : mettez-le dans sa fiche. » (`apres-echec.png`) |
| faite | sans réponse | reste, « Fermer et relire » : « Inès Martin est dans l'équipe (TF Buddy). Son taux horaire : issue incertaine, relisez sa fiche. » |
| refusée | pas envoyé | « Rien n'est créé : … » (comme aujourd'hui) |

  Rien n'est renvoyé : « Créer dans TF Buddy » n'est plus proposé une fois la personne créée.
- Le taux, comme un secret : la réponse de la création ne rend qu'un état (`taux` : `ecrit`, `refuse`, `incertain`),
  jamais la valeur ; le journal, s'il en dit un mot, dit « taux horaire modifié » sans la valeur. La fenêtre ne garde
  que ce qui y a été tapé, comme le formulaire de la fiche, jusqu'à sa fermeture.

**Ce que fait la fiche aujourd'hui avec le taux.** Le journal nomme le champ sans la valeur (`equipe_fiche.php`, fin de
`wr_equipe_personne`) et `tfaEcrireMagasin` ne journalise pas le corps : la règle est gardée. Mais la route de la fiche
rend la fiche relue, `personne.taux` compris (vérifié au banc), et la liste de l'équipe comme le planning l'affichent :
« ne revient jamais au navigateur » ne vaut que pour la réponse de la création, telle que proposée ici.

**À coder.**

- `panel/public/dashboard/personnel.js` : `nouvelle` (`v.taux`), `rendNouvelle` (le champ), `creer` (contrôle, envoi de
  `taux`, lecture de `r.taux`), l'état final de la fenêtre (comme `F.incertain` dans `acces`), `brancher`.
- `panel/src/personnel_tfb.php`, `wr_personnel_creer` : lire `taux` avec la validation de la fiche (les lignes du taux
  de `eqfCorpsPatch`, sorties dans une fonction commune) ; 400 avant `POST /employees` s'il est faux ; après la création
  et avec son identifiant, `tfaEcrireMagasin('PATCH', '/employees/' . $id, ['money_per_hour' => …])` ; la réponse gagne
  `taux` (l'état).
- TF Buddy : `POST /employees` (inchangé) puis `PATCH /employees/{id}`, le compte du magasin seul. Aucune lecture de plus.

**Tests.** `panel/bin/tests_personnel.php` : sans taux, une seule écriture et la réponse d'aujourd'hui ; avec taux,
`POST` puis `PATCH` (`money_per_hour` seul), dans cet ordre, le même jeton ; taux faux : 400, aucune écriture ; `PATCH`
refusé : `ok`, `taux: refuse`, rien de rejoué ; `PATCH` sans réponse : `taux: incertain`, rien de rejoué ; la valeur
n'est ni dans la réponse ni dans le journal ; le jeton d'un autre magasin : refus avant toute écriture. Au banc :
`capturer.cjs` (il contrôle que le TF Buddy simulé a reçu les deux écritures, dans l'ordre).

**Incertain.**

- **L'identifiant rendu par le vrai `POST /employees`.** Le cockpit lit `id` ou `id_employee` (`personnel_tfb.php:268`),
  le panel `inserted_id`, `id` ou `data.id` (`new.twig:215`) ; le banc rend `data.id`. Si le réel rend `inserted_id`,
  le cockpit n'a pas l'identifiant et le taux ne peut pas partir (la fenêtre dirait « mettez-le dans sa fiche »). À lire
  dans la spécification de TF Buddy ; une création réelle est une écriture, pas faite ici.
- Le vrai `POST /employees` accepte-t-il `money_per_hour` ? Inconnu : le panel ne l'envoie jamais. Les deux temps sont
  le chemin du panel.
- **Vu en passant, même fenêtre.** La création part par `pstMagasin`, pas par `tfaEcrireMagasin` : sans réponse de TF
  Buddy, la fenêtre dit « Rien n'est créé : TF Buddy refuse la nouvelle personne : HTTP 0. » alors que la personne
  existe peut-être. À corriger avec ce point (« issue incertaine, relisez l'équipe »).
- Les mots proposés reprennent la phrase d'aujourd'hui (« est dans l'équipe ») plutôt que « créée » : pas d'accord à
  faire selon la personne.
- Inès Martin, son PIN et son taux sont fictifs. Le TF Buddy simulé garde le corps du `PATCH` dans son état
  (`banc-personnel.json`, dans `TMPDIR`) ; le script remplace la valeur dès la lecture.
