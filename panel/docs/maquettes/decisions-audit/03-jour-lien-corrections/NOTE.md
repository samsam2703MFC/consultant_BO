# 03 · Jour : le lien vers les Corrections, toujours ou seulement s'il y en a (audit du 04/12/2026, part 1, point 10)

**Rien à coder : option B gardée** (le lien seulement s'il y a des corrections, `panel/public/dashboard/rapports.js:210`) ; le commentaire proposé plus bas n'est pas ajouté (consigne : une recommandation « garder » ne touche pas au code).

**La question.** Rapports › Jour montre « Voir les corrections faites ce jour-là » seulement s'il y a des corrections (`panel/public/dashboard/rapports.js:210`). Le montrer toujours ?

**Le panel TF Buddy.** Toujours : un bouton « Ouvrir les corrections filtrées » fixe dans l'en-tête de la carte du résumé (`views/report/sale/daily.twig:96`), adresse posée au chargement (`:182`, `created_from = created_to` = le jour), qu'il y ait des corrections ou non.

**Les options** (`planche.png`, un jour sans correction ; au banc, la réponse du jour est remise à « aucune correction » dans le script).
- **B** (aujourd'hui, `avant.png`) : pas de lien ; la phrase dit « Aucune correction. » et le tableau est à zéro.
- **A** (`apres-A.png`) : le lien toujours, à la même place. Il ouvre Caisse › Corrections sur ce jour : « … : 0 », « Aucune correction faite ce jour-là. » (`apres-A-ouvre.png`, l'écran réel).

**Recommandation : B, garder la règle.** Un lien qui mène à une liste vide est du bruit (écrans sobres) ; « Aucune correction. » répond déjà. Le Mois (point 4) et le lien du point 01 suivent la même règle : les trois restent cohérents. Caisse › Corrections reste à un clic dans le rail pour qui veut y aller quand même. Le panel le montre toujours parce que son bouton est fixe dans l'en-tête de la carte, pas par choix de contenu.

**Le plan de code.**
- B : rien à coder. Une ligne de commentaire à `rapports.js:209` qui assume la règle (« seulement s'il y en a, décidé le … ») pour qu'un prochain audit ne la reprenne pas.
- A : `rapports.js:210` et `:225` (le Mois, pour rester cohérent) : la condition devient `st.aller` seul. Pas de test PHP (affichage seul) ; `node --check rapports.js`.

**Incertain.** Quand TF Buddy ne rend pas le résumé du jour (`C` nul : refus, panne), le lien disparaît aussi avec B, même si des corrections existent ; avec A il resterait. Si ce cas compte, un entre-deux : montrer le lien quand `C` est nul. Pas vu sur les vraies données (`daily-summary` rend 401 au compte du cockpit par le proxy).

Captures : banc `127.0.0.1:8761`, données fictives, `deviceScaleFactor: 1` ; le lien de A est ajouté dans la page avec l'action réelle (`corr-jour`), dont le clic ouvre la vraie Caisse (`capturer.cjs`).
