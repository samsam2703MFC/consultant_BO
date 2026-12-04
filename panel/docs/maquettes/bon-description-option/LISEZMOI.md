# Bon de commande : avec ou sans la description — maquette

**Statut : proposée le 04/12/2026, à valider.**

Demande du 04/12/2026 (Sam), juste après la mise en ligne de la description au catalogue et au bon (Marketing v1.30,
`docs/maquettes/catalogue-descriptions`) : « dans la génération du bon de commande (ils ont l'option toggle) avec ou sans
informations ».

| | |
|---|---|
| `page-avant-apres.png` | la page **Bon de commande** du dashboard (rail › Marketing) : à gauche aujourd'hui, à droite avec la ligne **Description** sous le titre, son interrupteur ici sur « Sans la description », et l'aperçu qui suit |
| `bon-avec-sans.png` | le bon A4 imprimé : avec la description (aujourd'hui, et le réglage par défaut) les 13 produits de Noël prennent deux feuilles ; sans, une seule |

La vraie page (`panel/public/dashboard/bon.js` ; après : `outils/bon-apres.patch`), avec dans son cadre la vraie page
d'impression du Marketing v1.30 (en ligne). Le bon est composé par le vrai code du Marketing
(`CatalogueOrderFormService::previewShopForm`) sur les produits de Gosselies lus dans TF Buddy le 04/12/2026 et les textes de
`consultant/docs/fiches-noel/plan_fiches.json` ; « sans » : le même bon, les descriptions retirées. Les jours de retrait, le
délai et l'acompte sont un exemple. Retirés de l'aperçu : deux avertissements dus à la simulation (promotions non simulées,
charte absente de la base de test). Refaire : `outils/composer.php`, `outils/capturer.js`, `outils/planche.py`.

## Ce qui changerait

- **La page Bon de commande** : une ligne « Description » sous le titre, un interrupteur « Avec la description du webshop »
  / « Sans la description ». Par défaut : avec (comme depuis la v1.30). L'aperçu suit tout de suite ; le choix se garde avec
  le bon (« Enregistrer », comme les langues) et vaut pour le PDF et l'impression, en FR comme en NL.
- **Le Marketing** garde ce choix avec le bon de la boutique (`mar_shop_order_form`, une colonne, migration) et compose
  le bon sans les descriptions quand il est éteint (aperçu, PDF). OpenAPI v1.31. Le relais du cockpit
  (`src/catalogues_magasin.php`, `/dashboard/catalogues/bon`) laisse passer le champ.

## À décider

- **Le bon d'un catalogue** (Mon catalogue › un catalogue › étape 5 › Le bon de commande, et Marketing › Imprimés) : le
  même interrupteur, ou la description toujours imprimée ? Ce bon accompagne un catalogue qui montre déjà chaque
  description sous sa photo.

## Vu en préparant la maquette

- Dans TF Buddy, trois produits de Noël de Gosselies ont un prix webshop de 0 € (Réveillon – Cheesecake Citron & Fruits de
  Bois, Réveillon – Chocolat, Zakouskis) : ils s'impriment « 0,00 € » sur le bon.
