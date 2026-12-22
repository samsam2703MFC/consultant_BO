# Le menu du panel TF Buddy (TFB-Panel) au dessin du rail commun (22/12/2026)

**À valider avant de coder.** Vraies vues du panel, données fictives : `inventaires-avant-apres.png`, `clients-avant-apres.png`, `mobile-avant-apres.png`.

Le rail commun (`docs/DESIGN_SYSTEM.md` §8) n'a pas de sous-menu. Le panel a 65 pages sur trois niveaux : à plat, la liste serait trop longue.
**Proposé** : le dessin du rail commun, avec des rubriques qui se plient.

1. **Trois groupes** : Au quotidien, Gestion, Aide et réglages. L'ordre et le nom des rubriques ne changent pas.
2. **Deux niveaux au lieu de trois** : Inventaires, Rapports de vente, Factures et Modèles d'e-mail deviennent une seule entrée ; leurs 16 pages, des onglets sous le titre.
3. **Tableau de bord** ouvre directement sa seule page.
4. **Haut et pied fixes**, seules les rubriques défilent. En haut : logo, magasin, recherche. En bas : nom, rôle, « Se déconnecter » ; le nom ouvre « Mon profil ». Le compte quitte la barre du haut.
5. **Libellés** : « Disponibilité à la vente » et « Périodes de disponibilité », en polonais sur la plupart des pages, sont traduits.

Pas touché : les pages, leurs adresses, les droits, la recherche d'une page, les écrans PWA.
Le nom du magasin : à lire dans la session ou, à défaut, le contexte magasin (`PanelShopContext`) ; à confirmer en codant.

Refaire : pages de `../panel-standard-design/generer.php`, puis `node captures.cjs <TFB-Panel/public> <pages> <logo> <sortie>`.
