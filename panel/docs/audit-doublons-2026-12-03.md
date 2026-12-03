# Audit des doublons du dashboard magasin — 03/12/2026

Demande de Sam (03/12/2026) : « vérifie qu'il n'y a pas de double emploi dans tous ces modules et fonctions ».
Portée : les modules 1 à 12 du transfert de TF Buddy (`panel/src/*_tfb.php`, `achats`, `caisse`, `factures`, et leurs
écrans) face à ce que le dashboard avait déjà. Les trois cas graves ont été vérifiés dans le code.

## A. Double emploi fonctionnel

### Graves (vérifiés)

Décisions de Sam (03/12/2026) : 1 « Une seule voie », 2 « Un seul endroit : Livraison », 3 « Le Modèle alimente le
Plan ». **1 : fait** (`maquettes/assistance-une-voie/`). **2 : fait** (`maquettes/hors-zone-un-endroit/`).
**3 : fait** (`maquettes/modele-alimente-plan/`).
**4 à 9 : faits** (`maquettes/prix-un-ecrivain/`, `commandes-un-etat/`, `objectif-un-chiffre/`, `taches-une-liste/`,
`impayes-une-lecture/`, `campagnes-un-endroit/`).

| # | Doublon | Où | Le problème |
|---|---|---|---|
| 1 | **Demandes aux consultants** : Assistance › Mes demandes (module 11) et « ✉ Demande au bureau » de l'Assistant IA (15/11/2026) | `panel/src/assistance_tfb.php` (`/cases`) ; `consultant/src/helpdesk.php` (`ep_helpdesk_magasin`, `wr_helpdesk_magasin`), `dashboard.js` (helpdesk) | Les deux lisent et créent les mêmes demandes TF Buddy (`/cases`). Seule la Demande au bureau garde la ligne `con_hdk_demande` (passage du consultant, photos, urgence) : une demande faite depuis l'Assistance échappe au suivi du cockpit consultant. Comptes différents (cockpit pour l'une, magasin pour l'autre). |
| 2 | **Demandes de livraison hors zone** : Boutique en ligne › Demandes de livraison (module 9) et les demandes « hors zone » de Livraison › Bureaux | `boutique_tfb.php` (`webshop-delivery-interests`, statut `management_status`) ; `bureaux_dev.php` (copie `panel_bureau_dev`, source `hors_zone`) | La même demande, l'original dans TF Buddy et une copie au cockpit, chacune avec son statut, sans synchronisation. |
| 3 | **Production** : Modèle de la semaine et Retours (module 5, TF Buddy) à côté du Plan de production et de la Clôture du cockpit, dans la même page | `production_tfb.php` ; `production_flux.php` (`ceo_app_setting`) | Deux moteurs de « ce qu'il faut produire » (obligatoire à 1 pièce d'un côté, 2 de l'autre) et deux saisies de fin de journée (Clôture : reste et jeté ; Retours : rapprochement). |

### À corriger

4. **Le prix de vente s'écrit à deux endroits** : Produits › Tarifs (`produits_tfb.php`, compte du magasin, sans arrondi
   ni trace) et « Adapter mon prix de vente » (`prix_produit.php`, arrondi à 5 cents, trace `panel_prix_modif`). Même
   route TF Buddy (`PATCH /shops/{s}/products/{p}/price`).
   → fait (03/12/2026) : un seul écrivain, `pxpEcrire` (`prix_produit.php`), appelé par les deux écrans : arrondi aux
   5 centimes dit dans un aperçu, maximum du réseau (422), trace `panel_prix_modif` et journal, compte TF Buddy du
   magasin seul et le bon ; la même phrase et le même message ; un prix déjà au-dessus du maximum signalé dans Tarifs.
   `docs/maquettes/prix-un-ecrivain`.
5. **Commandes, Liste et Préparation** : deux sources TF Buddy pour les mêmes commandes (`client-orders` ;
   `franchise/dashboard`), deux états, « à produire » calculé deux fois ; le nombre au rail vient de la Liste.
   → fait (03/12/2026) : les deux lectures restent (aucune ne remplace l'autre sans perte), une règle les sert
   (`panel/src/commandes_etat.php`, `cmdEtat`) : même état, mêmes mots, même couleur, même « à préparer » ; « À produire »
   se compte sur les commandes à préparer ; l'état ne se change que dans la Préparation (la Liste y mène) ; le rail compte
   la vue ouverte, avec la même règle (`maquettes/commandes-un-etat/`).
6. **Objectifs** : Rapports › Objectifs (TF Buddy) à côté de l'« Objectif du jour » (budget du cockpit) et des cibles des
   coachs.
   → fait (03/12/2026) : l'objectif de chiffre d'affaires du mois de TF Buddy (seuil « atteint ») fait foi quand il existe ;
   l'Objectif du jour et chaque objectif de jour en sont la part du jour (profil du budget), sinon le budget du cockpit ; la
   source est dite ; les coachs inchangés (aucune cible sur le CA). `maquettes/objectif-un-chiffre/`.
7. **Tâches en retard** : le rappel de TF Buddy (module 8) répète en partie « À corriger » / « pas encore faite » de la page.
   → fait (03/12/2026) : une liste ; une tâche du rappel qui est dans une checklist du jour est montrée sur sa ligne
   (« en retard de … », la source en gris), le bloc ne garde que les autres ; aucune tâche deux fois ; un jeton d'un autre
   magasin est refusé (`btqBonMagasin`) avant l'appel à TF Buddy (`maquettes/taches-une-liste/`).
8. **Impayés d'un client** : Factures (`/unpaid-invoices`) et la fiche Client (`/clients/{id}/invoices`).
   → fait (03/12/2026) : la fiche lit et compte comme Factures (`facImpayees`, `facImpayesResume` : échu et à échoir à
   part ; le crédit utilisé en est le total) ; « Relancer… » ouvre la relance de Factures (`/dashboard/factures/relance`),
   « Ouvrir dans Factures » les impayés du client dans Émises ; `/clients/{id}/invoices` n'est plus lu.
   `docs/maquettes/impayes-une-lecture`.
9. **Campagnes du réseau** : la note de Mon marketing (application Marketing) et Campagnes locales (TF Buddy, en lecture).
   → fait (03/12/2026) : un seul endroit — Mon marketing montre les campagnes du réseau et leur note, puis les campagnes
   locales de TF Buddy (source en gris ; une campagne du réseau déjà décrite n'est pas répétée) ; l'onglet « Campagnes
   locales » est retiré (`?mk=campagnes` mène à la liste) ; le serveur écarte les campagnes d'une autre boutique et les
   supports destinés à d'autres boutiques seulement. `maquettes/campagnes-un-endroit/`.

### Acceptables (deux angles différents)

Caisse › Corrections et Rapports Jour/Mois ; Stock (matières, Achats) et Stock (produits finis, Produits) ; Supports et
Mon catalogue ; Rapports et Semaine/Mois/Année ; Factures et Trésorerie ; Caisse et ticket de fidélité ; Personnel
(intégré à Mon équipe) ; **Redevances** (module 12 : la Trésorerie n'avait rien sur les redevances).

## B. Doublons de code

| Gain | Doublon | Proposition |
|---|---|---|
| Fort | L'ossature JS recopiée dans les 11 écrans (`esc`, `tfb`, `json`, `vuExpire`, `get`/`post`, `refus`/`attente`, « Connecter le compte ») | un client commun dans `tfb-magasin.js` (`DashTfb.client(shop, api)`) |
| Fort | Deux familles d'appel à TF Buddy en PHP (`achTf`/`achLire`/`achEcrire` ; `btqMagasin`, `pstMagasin`) | un `panel/src/tfb_appel.php` : lire, écrire, sans magasin, échec, journal, document |
| Moyen | Refus « sans magasin » écrit quatre fois ; `caiEchec`/`facEchec`/`pdtEchec`/`ptfEchec`/`prpEchec` ; `cpgErreur`/`astErreur` ; six `*Journal` | une fonction chacun, dans `tfb_appel.php` |
| Moyen | Sept blocs « document » dans `shared/public/api/index.php` ; trois sorties CSV | une table de routes ; `dmCsv` seul ; `DashDoc.telecharger` exposé |
| Faible | `cpgHttps`/`astHttps`, `cpgDonnees`/`btqDonnees`/`achObjet`, `cpgDate`/`achDate`, six décodeurs de data-URL | garder un seul de chaque |
| Faible | `caisse.css` reprend 27 règles d'`achats.css` ; huit modules utilisent `.cai-*` | une feuille commune au préfixe neutre |

→ fait (03/12/2026) : le client commun `DashTfb.client` (14 écrans), `panel/src/tfb_appel.php` (appel, lecture, écriture, refus sans magasin, `tfaEchec`, `tfaErreur`, `tfaJournal` ; les anciens noms en enveloppes), la table des sept documents du routeur, `dmCsvSortie`, les `.hd-*` morts retirés ; sans effet visible (106 écrans au même HTML, `panel/docs/maquettes/mise-en-commun/`). Pas mis en commun, le comportement changerait : `cpgHttps`/`astHttps`, `cpgDonnees`/`btqDonnees`/`achObjet`, `cpgDate`/`achDate`, les décodeurs de data-URL, `btqEchec`/`pstEchec`, la feuille commune `caisse.css`/`achats.css` (détail dans le `LISEZMOI.md` de la maquette).

**Déjà fait (03/12/2026, module 12)** : la vérification « le jeton est celui de ce magasin » est une seule fonction
(`btqBonMagasin`, `btqShopDuJeton`), partagée par l'Assistance et les Redevances ; le contrôle de l'adresse Stripe
(`btqStripeUrl`) est partagé par la Boutique en ligne et les Redevances.

Aucune route n'est servie deux fois.

## C. Décisions de Sam (03/12/2026)

| # | Décision | Ce qui change |
|---|---|---|
| 1 | « Une seule voie » | Assistance › Mes demandes envoie par le helpdesk du cockpit (`wr_helpdesk_magasin` : la demande dans TF Buddy et sa ligne `con_hdk_demande`, passage, photos, urgence) ; « ✉ Demande au bureau » de l'Assistant IA ouvre l'onglet Assistance au lieu de son propre formulaire. |
| 2 | « Un seul endroit : Livraison » | L'onglet Demandes de livraison quitte la Boutique en ligne ; Livraison › Bureaux lit l'original de TF Buddy (`webshop-delivery-interests`) et y écrit le statut (`management_status`). |
| 3 | « Le Modèle alimente le Plan » | Le Plan de production part du Modèle de la semaine de TF Buddy ; la Clôture écrit aussi les Retours dans TF Buddy : une saisie, une règle (le nombre de pièces d'un obligatoire). |
| 4–9 | « Maquettes puis code » | Modules 13 et 14 d'abord ; puis une maquette avant/après pour chaque correction 4 à 9, et la mise en commun du code (partie B, sans effet visible) avant la mise en ligne. |
