# Réunion opérationnelle visio — maquette (18/12/2026)

Demande de Sam : la checklist « Point consultant / franchisé en visio : soutien opérationnel et moral, en 10 questions »
et ses tâches, comme checklist principale de la réunion hebdomadaire en visio de 45 min.

| Avant | Après |
|---|---|
| ![avant](avant-types.png) | ![après](apres-types.png) |

Captures du vrai écran Franchisés › Types de visite (`node consultant/docs/maquettes/reunion-visio/capturer.cjs`).
Le type est une donnée (`type.json`) : l'écran est le code du dépôt, inchangé. Les numéros TF Buddy sont des exemples.

## Ce qui change

- Un 9e type livré, **Réunion opérationnelle visio** (`reunion_visio`) : visio, 45 min, annoncée, tous les profils,
  formulaire du helpdesk à Oui (le franchisé encode ses problèmes avant, sur la page du lien), rapport automatique à Non.
- Sa checklist : les 10 questions, mot pour mot, en 4 modules (Ses problèmes 3, Opérationnel 3, Charge et moral 3,
  Repartir avec des solutions 1). Réponse en texte libre : rien ne compte dans le score. Traduites en néerlandais.
- Ses tâches du consultant (Gestion consultant, à la planification) :
  - J−1 : relire le compte rendu et les actions du dernier point ;
  - J−1 : relire les demandes ouvertes du helpdesk du magasin ;
  - pendant : les 10 questions dans l'ordre, partir de ce que vit le franchisé, pas des chiffres ;
  - pendant : les 10 dernières minutes, les actions (qui fait quoi, pour quand) ;
  - J : terminer et envoyer le compte rendu aux participants ;
  - J+2 : faire ce que j'ai promis à la question 10.

## Ensuite

1. Code : le type dans `vcTypesDefaut()` (`consultant/src/visites_cadre.php`), son banc, la mise en ligne.
2. TF Buddy : l'action « visites-types-tfb » (essai, puis ECRIRE) crée la checklist « Visite · Réunion opérationnelle
   visio » et ses 10 tâches de visite. Les 8 autres types ont déjà leur formulaire : rien n'y change.
3. L'hebdomadaire : le cadre de chaque magasin compte par mois ou par trimestre. Soit « 4 par mois » (rien à coder),
   soit un choix « par semaine » ajouté au cadre.
