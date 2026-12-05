# Assistant IA : la jauge du budget IA du magasin — maquette (05/12/2026)

Demande de Sam, devant dashboard › Assistant IA (Corbais) : « mettre la jauge de token disponible (500 euros) par magasins ».

**Rien n'est codé.** L'« après » est dessiné dans la vraie page par `capturer.cjs` (HTML et CSS injectés) ; le magasin est
le « Magasin démo » des vidéos, les montants de la jauge sont fictifs.

| Avant | Après |
|---|---|
| `avant.png` | `apres-1-arrivee.png` : à droite du titre, « Budget IA ▬▬ reste 412 € sur 500 € » |
| | `apres-2-survol.png` : au survol, ce qui a été utilisé (questions, posts, publicité) |
| | `apres-3-bientot-epuise.png` : sous 20 %, le reste en or |
| | `apres-4-epuise.png` : épuisé, en bordeaux ; la question est fermée jusqu'au 1er du mois |

`planche.png` : les cinq l'une sous l'autre.

## Ce qui existe déjà

- Troop tient un budget **par boutique et par mois** : 500 € montrés, coefficient 5, donc 100 € de coût réel au plus
  (`trooper/src/boutiques.php`, `tr_btq_budget` ; réglages `boutique.budget_mois`, `boutique.coef`). La boutique ne voit
  que le montré. Il se lit de serveur à serveur (`/trooper/api/boutique.php`, op `budget`).
- Il compte aujourd'hui : les conversations du community manager (« Créer un post »), la rédaction « Avec Trooper » et
  la publicité des posts. Le module Social montre déjà ce budget dans « Budget pub ».
- **Les questions posées aux agents dans l'Assistant IA du dashboard n'y sont pas comptées** : elles partent avec la clé
  du cockpit (`panel/src/assistant_magasin.php`), leurs jetons sont gardés (`panel_aia_question`) mais aucun plafond ne
  les arrête.

## Ce que propose la maquette

- La jauge dans la tête de « Votre équipe aujourd'hui », à gauche de Bilan · Conversation : une barre fine, ce qui
  **reste** et le budget. Pas de badge : la couleur du texte et de la barre dit l'état (vert, or sous 20 %, bordeaux à zéro).
- Au survol, un petit tableau : questions aux agents, posts écrits avec Trooper, publicité des posts, utilisé ce mois.
- En euros montrés, jamais en jetons ni en coût réel.
- Le magasin lit sa jauge, il ne la règle pas (le budget et le coefficient restent au back office de Troop).

## À décider

1. **Ce que la jauge compte.** Recommandé : un seul budget IA par magasin — les questions de l'Assistant IA y entrent
   aussi (déclarées à Troop après chaque réponse, par l'op `conso` qui existe, au même coefficient). Sinon la jauge ne
   montre que les posts et la publicité, et ne bouge pas quand on pose une question sur cet écran.
2. **À zéro.** Recommandé : la question est fermée jusqu'au 1er du mois (comme le community manager aujourd'hui) ; les
   « à faire » des agents, qui viennent de règles sans modèle, restent.
3. **La place.** Recommandé : dans la tête de l'équipe (dessiné). À 1440 px la phrase « un clic : l'agent vous dit quoi
   faire » est coupée : je la raccourcirais (« un clic : quoi faire »).

## Refaire les captures

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
    php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
    node panel/docs/maquettes/assistant-jauge-budget/capturer.cjs <banc> && node panel/docs/maquettes/assistant-jauge-budget/planche.cjs
