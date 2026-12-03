# Les documents du dashboard magasin, au design system (03/12/2026)

Demande de Sam (03/12/2026, pendant le transfert des modules TF Buddy) : « bien retravailler aussi les pdf et leur
output (niveau design system) ».

## Avant

Le dashboard tendait les PDF que TF Buddy rend, tels quels, dans un onglet anonyme (`blob:`) : chaque pièce avec sa
propre mise en page, ses polices et ses couleurs, sans nom de fichier.

## Après

- **Les pièces** sont composées au gabarit A4 des documents de gestion, version A (`docs/DESIGN_SYSTEM.md` §13.4) par
  `panel/src/doc_magasin.php`, depuis les données de TF Buddy, et imprimées par le moteur du cockpit (`rapPdfRendu` :
  wkhtmltopdf patché en production, Chromium en repli). Papier blanc, Gotham Light / Medium, le Ruby à trois endroits
  (filet d'en-tête, total dû, filet de l'encadré), l'état écrit en couleur de texte (ni pastille, ni badge), « Page n / N »
  au pied. Un tableau large (factures du mois, Contrôle) passe en paysage.
- **L'aperçu** (`panel/public/dashboard/doc.js`) : la pièce dans la page, son nom de fichier, Télécharger, Imprimer,
  Original TF Buddy, Fermer. Au téléphone, le fichier s'ouvre directement ; le CSV des mouvements se télécharge.

| Image | Pièce | Module |
|---|---|---|
| `doc-0-apercu.png`, `doc-0b-apercu-original.png` | l'aperçu au dashboard, notre version puis l'original TF Buddy (Factures › Émises) | tous |
| `doc-1-facture.png`, `doc-2-facture-nl.png` | facture (payée ; à payer, en néerlandais) | Factures |
| `doc-3-note-de-credit.png` | note de crédit : les lignes retirées, montants positifs « à déduire » | Factures |
| `doc-4-factures-du-mois.png` | factures du mois, paysage, état de chacune, notes de crédit | Factures |
| `doc-5-correction-de-vente.png` | correction de vente : rendu, mode, historique | Caisse |
| `doc-6-controle-caisse.png` | rapport du Contrôle : les paires de tickets semblables | Caisse |
| `doc-7-bon-de-commande.png` | bon de commande au fournisseur | Achats |
| `doc-8-demande-d-achat.png` | demande d'achat, avec le stock du moment | Achats |
| `doc-9-inventaire.png` | inventaire compté, écarts en couleur | Achats |
| `doc-10-tarif-fournisseur.png` | tarif d'un fournisseur, variations et prix annoncés | Achats |
| `doc-11-liste-des-prix.png`, `doc-12-liste-des-prix-b2b-nl.png` | liste des prix (clients ; entreprises en néerlandais) | Produits |
| `doc-13-periode.png`, `doc-14-pertes.png` | période de vente, pertes | Produits |

## Décisions (« fais tout » : les réponses recommandées, prises sans attente)

1. **Rien n'est inventé.** L'émetteur est la fiche du magasin dans TF Buddy (`/shops/{s}`), lue par liste blanche
   (`dmMagasinDe` : nom, raison sociale, adresse, TVA, IBAN, BIC, téléphone, Peppol). La fiche porte aussi le mot de
   passe de la boîte mail du magasin, en clair : il n'est jamais lu (testé). Une mention absente n'est pas écrite.
2. **Pièces légales.** Une facture ou une note de crédit dont une mention obligatoire manque (émetteur, adresse, TVA,
   client, numéro), ou dont les lignes ne retombent pas sur le total de TF Buddy (à 2 cents près), n'est pas recomposée :
   l'original TF Buddy est servi. La communication du paiement est le numéro de la facture, sauf si TF Buddy en donne une.
   Une note de crédit n'est recomposée que si elle est seule sur sa facture : les lignes « après corrections » de
   TF Buddy ne disent pas quelle note a retiré quoi.
3. **Le ticket de caisse reste celui de TF Buddy** : c'est la pièce du système de caisse enregistreur, elle ne se
   recompose pas. Un ticket facturé ouvre sa facture, recomposée.
4. **`original=1`** sert toujours l'original TF Buddy (le bouton de l'aperçu) ; `format=html` sert la page (contrôle).

## Images

`node panel/docs/maquettes/documents/capturer.cjs` (site assemblé sur 8098, banc sur 8099 ; en-tête du script). Le banc
rend une fiche de magasin fictive (`SRL Boulangerie Exemple`, TVA et IBAN factices) et un leurre de mot de passe qui ne
doit jamais sortir. Les pièces sont rendues ici par Chromium (wkhtmltopdf ne s'installe pas dans ce conteneur) ; la
feuille reste écrite pour wkhtmltopdf (tableaux, ni flexbox ni grid ni variables). Chromium sans écran n'affiche pas un
PDF dans une page : pour `doc-0*.png` seulement, le cadre de l'aperçu montre l'image de la page 1 de la même facture, là
où le navigateur montre son visionneur de PDF.
