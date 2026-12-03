# Transfert du panel TF Buddy dans le dashboard — rapport final (03/12/2026)

Toutes les fonctions du panel TF Buddy sont reprises dans le dashboard du franchisé, module par module (1 à 14), puis
l'audit des doublons (1 à 9 et la mise en commun du code) et l'audit des envois de tfb-panel. Tout passe par l'API de
TF Buddy, jamais en SQL ; rien n'est gardé au cockpit hors des tables qui existaient. Écrans sobres, sans badge.

## 1. À traiter d'abord — sécurité

- **La fiche magasin de TF Buddy porte en clair le mot de passe de la boîte mail et la banque** (`/shops/{s}`, et la
  réponse de `/shops/{s}/products/waste`). Le dashboard ne la lit que par liste blanche (`dmMagasinDe`, `pdtPertes`) ;
  mais TF Buddy la sert à tout compte qui y a droit. **À corriger chez TF Buddy ; changer ce mot de passe.**
- **Routes de TF Buddy sans contrôle du magasin** (le magasin n'est pas comparé au jeton) : les rapports (ni magasin ni
  dates contrôlés), `GET /shops/{idShop}/owner/tasks`, `marketing-materials` (ne fait que `checkAuth` et renvoie les
  supports des autres magasins), les demandes et réunions de l'Assistance (URL présignée sans authentification, e-mails
  des demandeurs et participants exposés), les notifications et la recherche (portée), les factures. Le dashboard
  compare lui-même le magasin du jeton (`btqBonMagasin`) partout où il écrit ou lit ces données — **ajouté le 03/12 :
  Factures (écritures), Tâches en retard, Campagnes et Supports (filtrés), `ep_boutique_demandes` (remplacé)**.
- **Notifications** : XSS stockée possible par `innerHTML` dans le panel TF Buddy ; le dashboard ne montre que du texte.
- **Rejeu d'une écriture** (trouvé par l'audit des envois, **corrigé**) : une écriture du dashboard restée sans réponse
  était rejouée avec le compte consultant puis admin — un Peppol, un e-mail ou une relance pouvait partir deux fois, ou
  au nom du consultant. Désormais une écriture sans réponse est dite « incertaine » et n'est jamais rejouée.
- **tfb-panel lui-même** (rapport complet : `panel/docs/audit-envois-tfb-panel-2026-12-03.md`) : TLS non vérifié sur
  les appels qui portent le jeton et le mot de passe SMTP ; adresses tirées de l'en-tête `Host` (SSRF, retours Stripe) ;
  aucun contrôle de rôle ni de propriété sur Peppol, relances, commandes ; erreurs Peppol rendues en HTTP 200 ; CC/BCC des
  modèles non validés ; un secret en clair dans `core/config.php` ; `pwa-debug.php` montre le début des cookies.

## 2. Qui envoie Peppol (et le reste)

**Ni le cockpit ni tfb-panel : l'API de TF Buddy.** tfb-panel ne fait que relayer `POST /invoices/{id}/send/peppol` et
`/corrections/{id}/send/peppol`, sur un clic ; aucun envoi automatique vu, aucun cron. Au dashboard : Les chiffres ›
Factures › « Envoyer par Peppol » (Émises ou l'onglet Peppol), avec le compte TF Buddy du magasin ; contrôles en plus :
client B2B, déjà envoyée (409), participant Peppol inconnu, le bon magasin. E-mails de facture, d'offre, de commande,
relances, SMTP : relayés à l'API de même. Le code SMS de connexion et l'e-mail d'une demande de livraison partent de
l'API. Le fournisseur Peppol, la bibliothèque SMTP et le service SMS ne sont pas dans le dépôt tfb-panel.

## 3. Données à corriger (réseau)

- 11 produits sans prix ; **Spaghetti Bolognaise à 12,90 €, au-dessus de son maximum de 9,90 €** (désormais signalé en
  bordeaux, filtre « Au-dessus du maximum », Produits › Tarifs) ; la période **Glace** couvre toute l'année.

## 4. Défauts de TF Buddy relevés en reprenant les modules

- Module 7 : cibles sans mois → 500 (le dashboard envoie toujours le mois) ; objectifs écrits sans version (jamais
  appelé). Changer un téléphone, un PIN ou l'activité ferme les sessions.
- `PATCH delivery-interests` avec un id inconnu → 503.
- Module 9 : `stripe_return_url_invalid` ; `DELETE pickup-cutoffs` sans enveloppe ; la lecture des réductions par jour
  en double enveloppe.
- Module 10 : le CRM des campagnes n'est pas repris.
- Module 12 : l'URL de retour Stripe est fixée par TF Buddy ; `amount_due` mêle échu et à échoir (le dashboard sépare).
- Module 13 : appareils (liste blanche : ni identifiant, ni clé, ni PIN d'administration), modèles d'e-mail, routes de
  facturation ; « bc » de TF Buddy traduit « CCi » ; le modèle d'employé.
- Module 14 : SQL invalide sur le statut, pas de limite maximale, `POST read`, le nombre du badge, localStorage.
- Deux bugs serveur corrigés au module 7 ; PDF refaits au design system (e2a3903).

## 5. Les doublons (audit du 03/12/2026, décisions de Sam)

| # | Décision | Fait |
|---|---|---|
| 1 | Une seule voie vers le bureau (Assistance par le helpdesk du cockpit) | 4fc8940 |
| 2 | Hors zone : un seul endroit, Livraison › Bureaux, l'original de TF Buddy | 5879c0a |
| 3 | Le Modèle de la semaine alimente le Plan ; la Clôture valide les Retours ; obligatoire = 1 pièce | 2b14d10 |
| 4 | Le prix de vente : un seul écrivain (arrondi 5 c, maximum, trace), aperçu avant d'enregistrer | f4f0791 |
| 5 | Commandes : un état, un calcul (Liste et Préparation), l'état ne change que dans la Préparation | d0c0e98 |
| 6 | Un chiffre d'objectif du mois : celui de TF Buddy quand il existe, sinon le budget, la source dite | e12e8b8 |
| 7 | Tâches en retard : une seule liste | d0c0e98 |
| 8 | Impayés d'un client : une lecture (Factures), échu / à échoir, la relance de Factures | ae11fd4 |
| 9 | Campagnes : un seul endroit, Mon marketing | 8b72e62 |
| B | Mise en commun du code, sans effet visible | 3b11661 … 53b35e0 |

Chaque correction a ses captures avant / après dans `panel/docs/maquettes/<sujet>/`.

**Restes connus** : la Préparation compte 11 commandes du jour là où la Liste en compte 12 (un webshop au paiement en
attente) — le « à préparer » est le même ; l'Assistant IA, la vue Année et l'assistant de Mon équipe lisent encore le
budget du cockpit ; la colonne Crédit de la liste B2B vient de TF Buddy, la fiche des impayés ; « Adapter mon prix de
vente » écrit désormais avec le compte du magasin seul (avant : le compte du cockpit) ; le n° de tâche du rappel n'est
pas vérifié sur des données réelles (repli sur le nom) ; un rendu concurrent dans la recherche de Factures peut lever
une erreur de page (existait avant).

## 6. Audit des envois — corrigé au dashboard le 03/12

Plus de rejeu d'une écriture ; Factures refuse le jeton d'un autre magasin ; le refus Peppol d'une note de crédit se
lit sur sa ligne ; l'e-mail de commande de matières envoie le corps du panel. Encore ouverts au dashboard : la
génération des identifiants Peppol du magasin manque ; l'e-mail d'offre part de la boîte du cockpit ; une demande hors
zone envoie deux notifications (SMS du cockpit, e-mail de TF Buddy).

## 7. Mise en commun du code

Sans effet visible : même HTML sur les 106 écrans vérifiés (`panel/docs/maquettes/mise-en-commun/verifier.cjs`), tous
les tests verts. Un client JS commun (`DashTfb.client`, 14 écrans) ; une famille d'appel PHP (`panel/src/tfb_appel.php`,
qui garde la règle « une écriture sans réponse n'est jamais rejouée ») ; les sept routes de document en une table ; une
sortie CSV ; le CSS mort `.hd-*` retiré. Environ 520 lignes recopiées remplacées par une seule version. Laissés tels
quels, parce que leur comportement diffère : les contrôles d'adresse https, les déballages de réponse, les dates, les
décodeurs de data-URL, la feuille commune Caisse/Achats (détail : `maquettes/mise-en-commun/LISEZMOI.md`).

## 8. Mise en ligne

PR samsam2703MFC/consultant_BO#481 fusionnée dans `claude/new-session-deedox` (a585fde), branche de déploiement avancée
au même commit ; workflow « Deploy — Cockpit CEO » réussi (run 47193755728). Vérifié en ligne : le nouveau
`tfb-magasin.js` est servi, le Plan de production renvoie le Modèle (`modele`). Modules 1 à 7 : mis en ligne plus tôt
le même jour.
