# Maquettes — le manuel « L'équipe IA » (05/12/2026)

Demande de Sam (05/12/2026) : « faire un nouveau document dans les documents de formation dédié aux AI agents : une page
générale pour expliquer le fonctionnement, une page par agent pour expliquer ce qu'il fait (analyse, action…) ; fais-moi
les mock-ups à valider pour les premiers documents ; une fois tout en ligne et validé, créer une routine pour mettre à
jour tous les matins ».

**État : maquettes à valider. Rien n'est codé, rien n'est en ligne, aucune routine n'est créée.**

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
