# 27b · Les filtres équivalents, encore en aplat : le liseré aussi ?

**Décision de Sam du 05/12/2026 devant la planche : « C : on laisse tout en aplat. »** Rien ne se code : `.db-ong button.on`,
`.rc-filtres button.on`, `.tl-j.on`, `.tk-chip.on`, `.dc-dd-hr button.on` et la barre de navigation sous 1 024 px gardent
leur aplat bordeaux ; la planche reste comme trace. Le liseré vaut pour `.filter.is-on` et les filtres des Tâches du
dashboard (décision 27).

**Rien n'est codé.** C'est le lot 3 de la décision 27 (`../27-filtre-choisi-lisere/NOTE.md`), que Sam n'a pas encore vu.
Les lots 1 et 2 sont codés (05/12/2026) : `.filter.is-on` et les filtres des Tâches du dashboard sont en liseré.

**Aujourd'hui** (`*-avant.png`). Trois familles de filtres disent encore « choisi » par l'aplat bordeaux de l'action
principale :

| Où | Règle | Écrans |
|---|---|---|
| Dashboard, barres `.db-ong` | `dashboard.css:13` | Primes, Temps morts, Benchmark, Moyenne / Total, Colorer par |
| Dashboard, Réclamations | `dashboard.css:1116` | « Mes réclamations » |
| Cockpit, application Tâches | `consultant/public/task/task.css:81`, `:307`, `:453` | jours et heures choisis |

**Proposé** (`*-apres.png`, `planche.png`). Les pages d'aujourd'hui, modifiées dans le navigateur par `capturer.cjs`
(constante `APRES`) : bordure bordeaux, fond à peine teinté, texte bordeaux. Deux adaptations :

- sur le plateau gris de `.db-ong` et sur le fond de l'application Tâches, le fond teinté est opaque (`#f9f4f4`, soit
  rgba .05 sur blanc) : transparent, il prendrait la couleur du plateau ;
- les boutons de `.db-ong` n'ont pas de bordure : le liseré y est un `box-shadow: inset 0 0 0 1px`. Rien ne bouge.

Le sélecteur segmenté `.db-ong--seg` (la vue choisie en blanc) n'est pas touché.

**La question : `.db-ong` est aussi la barre de navigation.** Sous 1 024 px, sans le rail, le dashboard range ses pages
dans une barre de la même classe (`dashboard.js:9183`, `dashboard.css:2790`). La règle `dashboard.css:13` vaut donc pour
les deux : changer le filtre change la navigation (dernière ligne de la planche). Je propose de **séparer** : une classe
propre à la navigation, pour qu'une règle de filtre ne la redessine plus sans qu'on l'ait voulu. Reste à dire ce qu'elle
devient, et ce n'est pas tranché :

- **1.** elle reste en aplat (rien ne change à l'écran) ;
- **2.** elle prend le liseré, comme les filtres (rendu sur la planche) ;
- **3.** elle prend le fond de l'entrée active du rail (`rgba(141, 29, 44, 0.08)`, texte bordeaux, sans bordure : §3 du
  design system), puisque c'est le rail en plus étroit. Non rendu.

**À coder si c'est oui.** `dashboard.css:13`, `:1116` et le commentaire `:4191` ; `docs/DESIGN_SYSTEM.md:585-586` (« un
`.db-ong` plein reste aux filtres d'une barre ») ; `task.css:81-82`, `:307`, `:453` ; la classe de la navigation
(`dashboard.js:9183`) selon la réponse. Tests de CSS comme pour les lots 1 et 2. Rien côté TF Buddy.

**Incertain.**

- Dans l'application Tâches, seul le jour de la Ligne du temps est rendu ; `.tk-chip` (l'assistant) et `.dc-dd-hr` (les
  heures du réseau) suivraient la même règle, sans capture.
- La même application garde des choix en aplat noir (`.tl-seg`, `.tk-seg`, `.pl-seg`) : hors de cette question.
- Données : celles du banc pour le dashboard, un cadre de tâches fictif servi par le script pour le cockpit.
