# Assistant IA : l'équipe des agents — maquette (04/12/2026)

Demande de Sam : dans `dashboard/?shop=2&vue=assistant`, « présenter tous les agents, leur fonction et leur humeur (pour le
magasin) ; on clique, il propose des to-do adaptés au franchisé. Fais un mock + screenshot et on décide après ».

**Rien n'est codé.** L'« après » est dessiné dans la vraie page par `capturer.cjs` (HTML et CSS injectés).

| Avant | Après |
|---|---|
| `avant.png` : les quatre assistants (Mr. Pierre, Le Coach, Coach Vente, Le Professeur) et la question | `apres-a-vignettes.png` : **A**, les 12 agents en vignettes, au-dessus de « Poser une question » |
| | `apres-a-clic.png` : A, un clic sur Contrôle qualité : ses trois choses à faire, chacune avec son bouton |
| | `apres-b-tableau.png` : **B**, les mêmes 12 agents en tableau (une ligne par agent) |

`apres-a-vignettes-page.png` et `apres-a-clic-page.png` : la page entière.

## Ce que montre la maquette

- Les agents sont les 12 postes de Trooper (`TR_ROLES`, `trooper/src/caractere.php`), avec leurs portraits (5 humeurs par
  poste, `trooper/public/trooper/metiers/`). Sous chaque nom : ce qu'il suit pour le magasin, son humeur (la couleur du texte
  seule, pas de badge), et la phrase qui dit pourquoi.
- Triés du moins content au plus content : ce qui demande une action est en haut à gauche.
- Un clic ouvre, sous la grille, ce que l'agent propose de faire au magasin, dans l'ordre, avec le bouton qui mène à la bonne
  page (Tâches, Contrôles…), « Lui poser une question » et « Ajouter à mes tâches ».
- Les quatre assistants d'aujourd'hui restent dessous, sous « Poser une question ».

## Les chiffres : ce qui est lu, ce qui est estimé

Lus en production le 04/12/2026 vers 19 h 20, en lecture seule, pour Corbais (magasin 2) :

- objectif du jour : 5 573 € pour 4 643 €, soit 120 % (`/exploitation/jour`) ; salaires du jour 32,5 % du CA HT ; invendus
  « rien déclaré au panel » ;
- semaine : 23 398 € contre 25 845 € l'an passé, −9,5 % ; panier 15,77 € (`/exploitation/reseau?periode=semaine`) ;
- tâches du 03/12 : 0 faite sur 13, 13 obligatoires manquées (`/taches/classement`) ;
- photos de contrôle de décembre : 4 notées 1 sur 5 le 04/12 (trois comptoirs, l'étiquetage en chambre froide), 9 en attente
  d'avis, 39 non rendues du 1er au 3 (`/controles/qualite?m=2026-12`). Les trois « à faire » du clic en viennent.

Estimé par moi, à confirmer au code :

- **l'humeur par magasin**. Trooper garde déjà un score et une humeur par magasin dans chaque mesure
  (`tr_jauge_mesurer`, `magasins`), mais son back office m'est fermé (401) : je n'ai pas pu les lire. Les humeurs de Contrôle
  qualité, Assistant de direction et Directeur financier sont recalculées avec l'échelle d'origine de Trooper ; celles
  d'Assistant technique, Spécialiste R.H., Spécialiste vente et Responsable production sont mon estimation ;
- **cinq postes n'ont pas de chiffre par magasin** aujourd'hui (marketing, community manager, acheteur, formateur, animateur
  réseau) : la maquette montre l'humeur et la phrase **du réseau** (lues sur l'accueil de Trooper), en gris, précédées de
  « Réseau : ».

## À décider

1. A (vignettes) ou B (tableau).
2. Les cinq postes sans mesure par magasin : l'humeur du réseau en gris (comme dessiné), les cacher, ou leur donner d'abord
   une question par magasin.
3. D'où viennent les « à faire » : des règles, sans Claude (les questions les plus basses du poste, immédiat et gratuit), ou
   rédigés par Claude à chaque clic (plus riches, quelques secondes, un coût par clic).
4. « Ajouter à mes tâches » : à garder ou non (il faut dire où la tâche va).

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
    node panel/docs/maquettes/assistant-agents/capturer.cjs
