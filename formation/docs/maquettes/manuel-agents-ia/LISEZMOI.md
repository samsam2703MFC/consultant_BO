# Maquettes — le manuel « L'équipe IA » (05/12/2026)

Demande de Sam (05/12/2026) : « faire un nouveau document dans les documents de formation dédié aux AI agents : une page
générale pour expliquer le fonctionnement, une page par agent pour expliquer ce qu'il fait (analyse, action…) ; fais-moi
les mock-ups à valider pour les premiers documents ; une fois tout en ligne et validé, créer une routine pour mettre à
jour tous les matins ».

**État (05/12/2026) : en ligne (PR #540, puis la correction du libellé « … du réseau et ? »). La routine du matin n'est
pas créée : elle vient après la validation de la version en ligne par Sam.**

En ligne, le manuel montre le réglage réel du back office de Troop, qui diffère du code sur quelques points (les poids du
Spécialiste R.H. et du Community manager, le food cost du Directeur financier, une question reformulée) : c'est voulu.

Réponses de Sam aux maquettes : « 1a, 2 pour tout le monde, 3 oui, 4 français et néerlandais », puis « fais un tableau
avec ce que les assistants ont comme fonction principale et ce qu'ils doivent faire ».

1. Un 7e manuel du catalogue des manuels, comme sur les maquettes.
2. Pour tout le monde : chaque agent a sa page pour le magasin, puis « Au siège » (ce qu'il suit, ce qu'il doit faire,
   ses points de contrôle, son rapport au PDG).
3. La routine du matin publie seule un changement de fait (une question, un seuil, un « à faire ») ; elle ne demande Sam
   que pour un agent nouveau ou une page à réécrire.
4. Français et néerlandais.
5. Le tableau « Qui fait quoi » : agent · sa fonction principale · ce qu'il doit faire.

## Conception (ce qui a été codé)

**Le manuel n'a pas de texte à lui : il se lit là où les agents sont réglés.** Deux autres voies ont été écartées : un
fichier de contenu généré chaque matin (le manuel aurait un jour de retard sur un seuil changé, et chaque mise à jour
serait une mise en ligne), et des pages écrites à la main (elles vieillissent sans que personne le voie).

- **Troop** rend ses postes tels qu'ils sont réglés : op `manuel` de son entrée de serveur à serveur
  (`trooper/src/equipe_boutique.php`, `tr_eqb_manuel`) — la fiche validée, les questions, leurs points, leurs poids,
  l'échelle. Rien de technique n'en sort (routes, outils, séries de graphique retirés).
- **La Formation** assemble : `GET /formation/equipe-ia` (`formation/src/equipe_ia.php`) = la réponse de Troop (gardée
  10 minutes ; Troop muet : la dernière lue, et la page le dit) + les règles du dashboard (l'« à faire » d'une question, le
  bouton, les relances des offres).
- **Le catalogue** dessine : `catalogue.js` (`blocsEquipeIntro`, `blocsEquipeTableau`, `blocsAgent`), classes `.ia-*`.
- **Le néerlandais** : une traduction par texte français (`formation/data/formation/equipe-ia/nl.json`, 337 textes, à
  relire), puis la table `for_equipe_ia_texte`, que la routine écrit par `PUT /formation/equipe-ia/textes` sans mise en
  ligne. Un texte neuf se lit en français tant qu'il n'est pas traduit ; la réponse le nomme (`aTraduire`).

Les quatre points « à confirmer » des maquettes :

1. Les valeurs sont celles du back office de Troop, lues à chaque ouverture.
2. « Changer un prix, un planning ou une commande à votre place » : vérifié outil par outil dans `amOutils`
   (`panel/src/assistant_magasin.php`) — aucun n'écrit ; `appel_offres` prépare un brouillon que le franchisé envoie.
3. La capture de la rangée est remplacée par les douze portraits : aucun chiffre d'un magasin dans le manuel.
4. Le néerlandais est là.

## Le manuel a suivi une nouveauté le jour même

Pendant la mise au point, l'Assistant IA a reçu le rapport au clic de quatre agents et de nouvelles fonctions
(`panel/src/assistant_rapports.php`, `AGT_RAPPORTS`). Le manuel les a pris sans réécriture : les fonctions viennent
d'`AGT_AGENTS`, et « son rapport pour votre magasin » liste les libellés que le dashboard rend lui-même quand aucune
source ne répond (`eiaRapportMagasin`). Seules quatre traductions étaient à ajouter : c'est le travail de la routine.

## Les vraies pages

`pages/` : sept captures des pages codées (32 pages A5 en tout, FR et NL). Pour les refaire depuis le code :

    php formation/docs/maquettes/manuel-agents-ia/apercu.php /tmp/equipe-ia
    node formation/docs/maquettes/manuel-agents-ia/apercu.cjs /tmp/equipe-ia/site /tmp/equipe-ia/doc.json /tmp/equipe-ia/sortie fr

`apercu.cjs` dit, page par page, la place qui reste (`!` : la page déborde). L'aperçu montre les valeurs d'origine du code,
pas le réglage du serveur.

## Décidé après les captures (Sam, 05/12/2026 : « go and push online, 2 oui, 3 corrige, 4 ok, 5 corrige le nom des agents en néerlandais »)

- **Le dépliant** a sa page 9 « L'équipe IA » (9 pages A4, « Manuel n sur 7 »).
- **La fiche du Contrôle qualité chez Troop** : « la formation du personnel passe au formateur » (elle disait « au
  recruteur », l'ancien nom du Spécialiste R.H. ; le Formateur est le poste de la formation). Version du code : si le PDG
  a écrit sa propre version de ce champ au back office, c'est elle qui reste.
- **Le néerlandais** : accepté tel quel.
- **Le nom des agents** est traduit dans la version néerlandaise (Kwaliteitscontrole, Technisch assistent,
  Directieassistent, Hr-specialist, Verkoopspecialist, Productieverantwoordelijke, Financieel directeur,
  Marketingspecialist, Community manager, Aankoper, Opleider, Netwerkanimator) ; la page de l'agent rappelle le nom que
  l'écran du dashboard montre. Ses questions toutes prêtes et les boutons restent en français, comme à l'écran.

---

*Ce qui suit décrit les maquettes du matin, telles qu'elles ont été validées.*

| Capture | Ce qu'elle montre |
|---|---|
| `1-couverture-sommaire.png` | un 7e manuel du catalogue des manuels : la couverture (Abricot, texte Ruby, quatre portraits) et le sommaire (la page générale, puis les douze agents) |
| `2-page-generale.png` | « Comment fonctionne l'équipe », deux pages A5 : la rangée, les cinq humeurs, d'où vient le score, magasin ou réseau, le clic, la question, ce qu'un agent ne fait jamais |
| `3-pages-agents.png` | une page par agent, le même plan pour les douze ; ici Contrôle qualité et Spécialiste vente |

`maquette.html` : les trois planches, sur la vraie feuille du catalogue (`public/formation/catalogue/catalogue.css`) et
les vrais portraits de Troop. `node capturer.cjs` refait les captures et dit, page par page, la place qui reste (un
nombre négatif : la page déborde). Rien n'est lu au serveur. Le QR code de la couverture est un dessin, pas un vrai code.

## Le plan d'une page d'agent

Portrait, nom, code du poste, ce qu'il suit · sa mission · **ce qu'il mesure, ce qu'il propose** (un tableau : la
question, son point haut, son point bas, son poids, l'« à faire » et la page que le bouton ouvre) · **ce qu'il fait
seul** · à lui demander (ses trois questions toutes prêtes) · ce qu'il ne fait pas · la date de la dernière passe.

Sobre : pas de badge, pas de bande sur un bord ; des tableaux, la couleur du texte dit l'état.

## D'où vient chaque texte (rien d'inventé)

| Sur la page | Lu dans |
|---|---|
| les douze agents, ce qu'ils suivent, leur code, leurs trois questions, qui répond avec quoi | `panel/src/assistant_agents.php` (`AGT_AGENTS`, les quatre règles de l'en-tête) |
| l'« à faire » d'une question et la page ouverte ; « rien » quand le magasin n'y peut rien | `AGT_ACTIONS`, `AGT_ACTIONS_OUINON`, `agtAFaire` (trois au plus, la plus basse d'abord) |
| les questions mesurées, point haut, point bas, poids | `trooper/src/jauges.php` (`TR_JAUGES_DEFAUT`), `trooper/src/controles_auto.php` (`TR_CONTROLES_GRAINE`, poids 1 par défaut) |
| l'échelle des cinq humeurs (115, 105, 95, 85 %), la mesure gardée 10 minutes | `TR_ECHELLE_DEFAUT`, `TR_JAUGE_CACHE` |
| la mission, ce qu'il ne fait pas | `trooper/src/formation_postes.php` (`TR_FICHES` : `mission`, `limites`), dits pour un magasin |
| ce que fait seul le Spécialiste vente | `panel/CLAUDE.md` › Vendre › Offres (`src/offres_agent.php`) |
| la capture de la rangée | `panel/docs/maquettes/assistant-agents/ombre-apres-survol.png` (le banc) |

## À confirmer avant de coder

1. **Les valeurs du code ou celles du back office de Troop.** Les questions, leurs points et leurs poids se règlent au
   back office de Troop (en base). La maquette montre les valeurs d'origine du code ; la version en ligne peut en différer.
2. **« Changer un prix, un planning ou une commande à votre place »** (page générale, « ce qu'un agent ne fait jamais ») :
   à vérifier outil par outil dans `amOutils` avant de l'écrire au manuel.
3. La capture de la page générale montre un chiffre de Corbais du jour du banc : dans le manuel, une capture sans chiffre
   d'un magasin.
4. Le néerlandais : les autres manuels sont en FR et NL ; la maquette n'est qu'en français.
