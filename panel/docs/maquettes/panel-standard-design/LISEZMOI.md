# Le panel TF Buddy (TFB-Panel) au design system commun (22/12/2026)

**À valider avant de coder.** Demande : « comment peux-tu adapter le UX de panel comme notre standard webshop et consultant ».
Vraies vues du panel, données fictives : `commandes-avant-apres.png`, `rapport-avant-apres.png`.

| | Panel aujourd'hui | Webshop | Consultant (`docs/DESIGN_SYSTEM.md`) |
|---|---|---|---|
| Fond | beige `#EAE4DC` | beige `#EAE4DC` | papier `#faf7f2` |
| Titres | Vank | Vank | Gotham 26 px |
| Boutons | pilules | rectangles arrondis | rectangles arrondis, 8 px |
| Bande de couleur | menu, chiffres clés | aucune | aucune |

**Proposé : le standard Consultant**, le panel étant un outil de travail.

1. **Le socle** : `tokens.css`, `ui.css` et les feuilles `franchise-ui/` ; les pages qui les chargent suivent.
2. **Page par page** : 49 vues ont leur propre bloc `<style>`, avec des couleurs en dur. D'abord Commandes, Rapports, Produits, Clients.
3. **Le menu** (à part, sa propre maquette) : le rail commun n'a pas de sous-menus, le panel en a jusqu'à trois niveaux.

Pas touché : données, adresses, libellés, comportements, documents imprimés. Après chaque étape : `docs/design-system/` du panel à jour.
`apres.css` : le style proposé. Refaire : `php generer.php <TFB-Panel> <autoload avec Twig> <pages>`, puis `node captures.cjs <TFB-Panel/public> <pages> <logo> <sortie>`.
