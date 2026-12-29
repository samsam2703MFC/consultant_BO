# Proposer un horaire à partir des fiches

Date : 29/12/2026. État : **validé par Sam le 29/12/2026 (« Coder la maquette »), codé le même jour**, pas en ligne. Maquettes : `panel/docs/maquettes/proposition-horaire/`.

## Pourquoi

Le but premier de Mon équipe : aider le franchisé à faire ses horaires. L'assistant de la semaine part aujourd'hui de la
semaine passée, de la matrice ou de rien ; il ne sait pas qui veut quoi. Sam veut encoder les conditions de chacun sur sa
fiche, puis recevoir un horaire construit sur le CA, le jour et ces conditions.

## Les façons de faire

| | Ce que c'est | Pour | Contre |
|---|---|---|---|
| **A (proposée)** | un calcul fixe, dans l'assistant de la semaine, comme troisième base | mêmes données, même horaire ; un « jamais » ne peut pas être forcé ; chaque trou a sa raison ; rien au budget IA | il faut décrire les créneaux à tenir |
| B | le modèle d'IA écrit l'horaire | souple | deux demandes, deux horaires ; peut passer outre un « jamais » ; payant |
| C | reprendre la semaine passée et y signaler les conditions pas tenues | petit | ne construit jamais un horaire ; répète les défauts de la semaine passée |

Choix de Sam : à confirmer avec la maquette (elle montre A).

## Ce que Sam a décidé

- Toutes les conditions sont sur la fiche de la personne.
- L'horaire suit le CA et le jour.
- Une personne peut être seule au comptoir **si sa fiche le dit**.

## Ce que je propose

**La fiche, onglet « Horaire »** (Mon équipe › la personne)
- Disponibilités : 7 jours × matin, après-midi, chacun « oui », « à éviter » ou « jamais ». Un service qui commence avant
  midi est du matin.
- Heures par semaine (de, à), jours par semaine, week-ends par mois.
- Seul·e au comptoir, ouvrir, fermer : oui ou non.
- De préférence avec, jamais avec ; une remarque.
- Les disponibilités partent de celles que la personne a cochées dans l'app employés. Le magasin les corrige ; ensuite un
  changement dans l'app est signalé dans l'onglet, il n'écrase rien.
- Une fiche pas remplie n'est pas « jamais » : la personne est disponible partout, mais pas seule au comptoir, et
  l'assistant dit combien de fiches sont vides.
- On ne demande jamais la raison d'une condition. « Jamais avec » ne sort pas du dashboard du magasin.

**Les créneaux à tenir**
- Le comptoir : au moins une personne de l'ouverture à la fermeture.
- La production (boulangerie, pâtisserie, snack) : les heures tenues d'habitude ce jour-là, sur les 4 mêmes jours d'avant.
- Les renforts : aux heures où il y a le plus de tickets, tant que le budget d'heures du jour le permet.
- Le CA et le budget sont ceux de l'assistant (N-1 × coefficient, de la cible au palier rouge).

**Le placement**
- Jamais forcé : le poste, « jamais », les absences, seul·e au comptoir, ouvrir, fermer, « jamais avec », le maximum
  d'heures et de jours, les week-ends, 11 h de repos entre deux services, un service par jour.
- Au mieux, dans cet ordre : le minimum d'heures, « à éviter », le poste principal, « de préférence avec », le partage des
  week-ends et des fermetures.
- Personne ne convient : le créneau reste vide, avec la raison pour chaque personne du poste. « Choisir quelqu'un » laisse
  le franchisé passer outre, sauf une absence.
- Les règles du travail à temps partiel, des étudiants et des mineurs : à valider avec le secrétariat social avant la mise
  en ligne. L'écran ne dit nulle part que l'horaire est légal.

**L'assistant** : première carte « Proposer un horaire », puis les étapes d'aujourd'hui. Marquer un absent refait l'horaire.
Rien ne part dans TF Buddy avant la dernière étape.

**Le Spécialiste R.H.** : « Propose-moi l'horaire … » lit ce même calcul, le résume et ouvre l'assistant dessus. Il n'invente
ni ne change aucun service.

## Comment

- Une table `panel_equipe_souhait` (magasin, employé, conditions, date, auteur), chiffrée comme le profil de l'app.
- Un module `panel/src/equipe_horaire.php` : les créneaux, le placement (fonctions sans lecture, testables), la fiche.
- Tout se lit par l'API de TF Buddy ; l'écriture reste `POST /dashboard/equipe/semaine/creer`, avec le compte du magasin.
- Une option « Proposer un horaire » dans Mon équipe › Options, éteinte par défaut, comme les autres.
- Tests : chaque règle « jamais forcé » a le sien, plus « mêmes données, même horaire » et « un trou dit pourquoi ».

## Après la relecture

- Ce qui ne se lit pas (planning d'un jour, absences, conditions) arrête la proposition et le dit ; une fiche illisible n'est
  pas « libre partout ».
- Un férié légal est signalé ; le magasin dit s'il ferme. Une autre fermeture exceptionnelle n'est pas connue du calcul.
- L'étape « Le chiffre » et « à revoir » respectent les mêmes règles du comptoir que le calcul.

## Hors de cette étape

- Que l'employé écrive ses autres conditions dans l'app (il garde ses disponibilités).
- Les horaires coupés dans l'horaire proposé.
- Un horaire sur plusieurs semaines d'un coup.
