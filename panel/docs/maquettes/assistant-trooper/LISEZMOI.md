# Trooper dans l'Assistant IA — maquette (09/12/2026)

Demande de Sam : intégrer Trooper (`/trooper/`) dans l'Assistant IA du dashboard. L'agent choisi dans la frise du haut
est dans une boîte qui prend 1/3 de la largeur, le résultat de son travail est à côté, sur 2/3. Dans la même veine, Trooper
passe dans le consultant BO, sous deux entrées : « Assistant IA › Paramètres » (tout son back office) et « Assistant IA de
la marque » (l'équivalent de `/trooper/` d'aujourd'hui, dans le panneau du consultant). « Fais-moi 3/4 mocks screenshot,
ensuite on décide. »

**Rien n'est codé.** Les maquettes sont dessinées dans les vraies pages, servies en local, par `capturer.cjs` (HTML et CSS
injectés). Le dashboard tourne sur la fausse API des vidéos : « Magasin démo », des chiffres fictifs, et l'équipe que le
vrai code calcule sur une fausse réponse de Troop. Le cockpit tourne avec un siège simulé, sans données. Troop est sa vraie
page et son vrai back office, sur une base SQLite vide. Les chiffres du réseau (maquette 3) et le panier des 8 semaines
(maquettes 1 et 2) sont fictifs.

| Avant | Après |
|---|---|
| `avant-dashboard.png` : Assistant IA, Spécialiste vente choisi (à faire, rapport, question dessous) | `apres-1-dashboard-agent-a-droite.png` : **A**, la boîte de l'agent à droite (1/3), le résultat à gauche (2/3), après une question |
| | `apres-2-dashboard-agent-a-gauche.png` : **B**, la même chose en miroir : l'agent à gauche, le résultat à droite |
| | `apres-2b-dashboard-arrivee-sur-agent.png` : B au clic sur l'agent, avant toute question : à droite, ses « à faire » et son rapport |
| `avant-cockpit.png` : le cockpit, « Assistant · agents » dans Outils magasin | `apres-3-cockpit-assistant-de-la-marque.png` : **Assistant IA › Assistant de la marque** |
| `avant-troop.png` : Troop à part, à `/trooper/` | (Troop dans la boîte de gauche de la maquette 3) |
| `avant-troop-backoffice.png` : le back office de Troop, à part, à `/trooper/admin/` | `apres-4-cockpit-parametres.png` : **Assistant IA › Paramètres** |

## Ce que montrent les maquettes

**Dashboard (1, 2, 2b)**
- La frise des douze agents ne change pas : les portraits avec leur humeur, la jauge du budget IA.
- Un clic sur un agent ouvre deux boîtes à la place du panneau actuel.
- La boîte de l'agent (1/3) contient :
  - son portrait, son humeur et ce qu'il suit ;
  - la conversation : l'agent ouvre par son constat, dans le ton de Troop ;
  - ses questions toutes prêtes ;
  - la saisie, avec le micro de Troop.
- Le résultat (2/3) a trois onglets :
  - **Sa réponse** : un graphique et des actions avec le bouton qui mène à la bonne page ;
  - **À faire** : les « à faire » d'aujourd'hui ;
  - **Son rapport** : le rapport d'aujourd'hui.
- À l'arrivée sur un agent (2b), l'onglet « À faire » est ouvert.
- « Bilan · Conversation » disparaît : la conversation est toujours visible, dans la boîte de l'agent.

**Cockpit (3, 4)**
- Un groupe **Assistant IA** en tête du rail, avec trois entrées :
  - **Assistant de la marque** ;
  - **Agents des magasins** : la page « Assistant · agents » d'aujourd'hui, sortie d'Outils magasin ;
  - **Paramètres**.
- Assistant de la marque (3) :
  - en haut, la frise des douze postes, à l'humeur du réseau ;
  - à gauche (1/3), Troop tel qu'il est aujourd'hui : le robot, la bulle, le micro, Trooper · Questions · Mémoire ;
  - à droite (2/3), le travail de l'agent choisi : sa réponse, son rapport du matin, les questions en cours, la mémoire.
  - Le salut est celui de Troop : « Hello, on est à xx % de l'objectif aujourd'hui ».
- Paramètres (4) : tout le back office de Troop dans la page du cockpit.
  - Ses sections deviennent des onglets : Accès · Personnes · Budget · Postes · Rapports · Humeurs · Danses · Moteur et
    clés · Activité.
  - « Moteur et clés » regroupe les Réglages de Troop d'aujourd'hui (`/trooper/#reglages`).
  - La bande des postes et les fiches restent comme elles sont.

## Décidé (Sam, 09/12/2026 : « 2. à faire, 3 oui, 4 montrer, oui, oui »)

- 1 : **B**, l'agent à gauche, le résultat à droite.
- 2 : « À faire » ouvert à l'arrivée sur un agent.
- 3 : la voix de Troop pour les magasins, comptée dans le budget IA de 500 € (aux prix d'ElevenLabs, le community manager aussi).
- 4 : **a)** le cockpit montre Troop, son code reste dans `trooper/`.
- 5 : `/trooper/` reste (le téléphone du PDG).
- 6 : « Assistant · agents » passe dans le groupe Assistant IA, sous le nom « Agents des magasins ».

Conception : `docs/superpowers/specs/2026-12-09-assistant-trooper-design.md`.

## À décider (les questions posées)

1. **Dashboard : A ou B ?** Dans A, l'agent est à droite et le résultat à gauche. Dans B, l'agent est à gauche et le
   résultat à droite. Ma recommandation : **B**. On lit de gauche à droite : on pose la question, puis on lit le résultat.
   L'agent reste aussi sous l'agent choisi dans la frise quand celui-ci est à gauche.
2. **À l'arrivée sur un agent**, quel onglet du résultat ouvrir : « À faire » (2b), son rapport, ou rien tant qu'on n'a
   pas posé de question ?
3. **Le micro au dashboard** : faut-il la voix de Troop (ElevenLabs) pour les magasins, ou seulement l'écrit ? La voix a
   un coût par réponse, compté dans le budget IA de 500 € du magasin.
4. **Cockpit : où vit Trooper ?** C'est la question qui compte le plus. Le 04/12/2026, il a été décidé que Trooper devient
   un socle indépendant et multi-clients, dans le dépôt WSB (`trooper/`), et que L'Atelier By en sera le client n°1.
   Mettre son back office **dans** le cockpit irait à l'inverse. Deux façons de faire :
   - **a)** le cockpit **montre** Troop. C'est ce que dessinent les maquettes 3 et 4. Troop garde son code et son
     adresse ; le cockpit l'encadre, avec son rail et ses onglets, et le passage au socle ne change rien ;
   - **b)** on **déplace** le code de Troop dans le cockpit, ses pages refaites dans l'application du consultant. C'est
     plus intégré, mais cela se défait au passage sur le socle WSB.

   Ma recommandation : **a**.
5. **`/trooper/` au téléphone** : faut-il garder l'adresse (l'application du PDG, avec le micro), ou ne passer que par le
   cockpit ?
6. **Agents des magasins** : faut-il sortir « Assistant · agents » d'Outils magasin pour la mettre dans le groupe
   Assistant IA, comme dessiné ?

Remarque : les suggestions de Troop (« Pourquoi le magasin D ? ») sont encore des pilules arrondies, son style
d'aujourd'hui. Si Troop entre dans le cockpit, elles deviendront des rectangles aux coins arrondis, comme partout ailleurs.

## Refaire les captures

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
    TROOPER_CONFIG=<banc>/config.php php -S 127.0.0.1:8098 -t trooper/public &
    php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
    node panel/docs/maquettes/assistant-trooper/capturer.cjs <banc> 'troop_s=<session locale>'

`<banc>/config.php` est une base SQLite vide pour Troop (voir `trooper/tests/e2e_trooper.php`). La session locale est une
personne « PDG (banc) » posée dans cette base, pour ouvrir le back office. Rien n'est lu ni écrit en ligne.

## Code (09/12/2026, « ok valide, code-le »)

Codé selon la variante B et les décisions ci-dessus ; captures prises au banc, sur le vrai code (rien en ligne).

| Capture | Ce qu'elle montre |
|---|---|
| `code-1-arrivee.png` | Dashboard › Assistant IA : un agent choisi dans la frise, l'agent à gauche (1/3), « À faire » ouvert à droite (2/3). |
| `code-2-reponse.png` | Après une question : le fil à gauche, « Sa réponse » à droite, « Écouter » sous la réponse. |
| `code-3-budget-epuise.png` | Budget du mois épuisé : ni micro ni « Écouter », la question fermée, la phrase au-dessus de la saisie. |
| `code-4-cockpit-marque.png` | Cockpit › Assistant IA › Assistant de la marque : la page de Troop en cadre, un poste choisi dans la frise. |
| `code-5-cockpit-parametres.png` | Cockpit › Assistant IA › Paramètres : le back office de Troop, ses sections en onglets (Budget). |

- Dashboard : `panel/public/dashboard/dashboard.js` (`iaTroop`, `iaTqAgent`, `iaTqResultat`, `iaJouer`, `iaMicro`) et
  `dashboard.css` (`.ag-d.tq`, `.tq-*`, jetons seulement) ; le relais de la voix `panel/src/assistant_voix.php`.
- Troop : la voix et l'écoute des boutiques comptées, l'op `voix_agent` (`trooper/src/boutiques.php`) ; le mode cadre de
  la page et du back office (`?cadre=cockpit`).
- Cockpit : le groupe Assistant IA (`shared/public/assets/js/app.js`, `templates.js`), `tro_url` d'erp_cles.

Refaire les captures du code (mêmes serveurs que plus haut) :

    node panel/docs/maquettes/assistant-trooper/capturer-code.cjs <banc>
    node panel/docs/maquettes/assistant-trooper/capturer-code-cockpit.cjs 'troop_s=<session locale>'

Au banc, Troop (8098) est servi au navigateur sous l'adresse du cockpit (8099/trooper/…) : en ligne, les deux sont sur
le même serveur, et les cadres ne parlent au cockpit que par `postMessage`, de la même origine.
