# La roue › Réglages TF Buddy — module 13 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; les captures du code tiennent
lieu de maquette).

Repris des réglages du panel TF Buddy (dépôt ThaiZu/tfb-panel : Ustawienia › Urządzenia, Drukarka etykiet, Ustawienia
sprzedaży, Szablony e-mail ; Mój profil ; Subskrypcja). Serveur : `panel/src/reglages_tfb.php` (et `wr_tfb_pin` dans
`panel/src/tfb_magasin.php`) ; écran : `panel/public/dashboard/reglages.js` + `.css`, une page sans date
(`?vue=reglages&rg=<onglet>`), ouverte depuis la **roue** : trois groupes avant « Cet appareil ».

| Groupe de la roue | Entrée | Onglet | Repris de TF Buddy |
|---|---|---|---|
| Magasin | Appareils | Appareils | `GET/PUT /panel/shops/{s}/order-printer` : la caisse qui imprime les commandes en ligne |
| | Imprimante d'étiquettes | Imprimante d'étiquettes | `GET/PUT /shops/{s}/product-label-printing/settings` : l'appareil, les reçus automatiques |
| | Paramètres de vente | Paramètres de vente | `/shops/{s}/product-menu-availability` (jours des menus), `/shops/{s}/combined-product-settings` (prix L, XL, XXL) |
| Messages de TF Buddy | Facture, Offre, Commande de matières, Relances | Modèles | `GET /shops/{s}/email-templates?type&locale`, `PATCH /email-templates/{id}` |
| Compte | Mon profil | Mon profil | `GET/PATCH /employees/{id}`, `/panel/auth/change-pin` |
| | Abonnement | Abonnement | `/panel/billing/{status, invoices, portal-session, checkout-session, reconcile}` |

## Tranché (03/12/2026, « fais tout »)

1. **Dans la roue, pas au rail** : ce sont des réglages, rarement touchés. Une page, six onglets ; chaque entrée de la
   roue ouvre le sien (un modèle de message, son type).
2. **Le compte TF Buddy du magasin seul, et le bon** (`btqBonMagasin`) ; rien n'est gardé au cockpit.
3. **Appareils** : la liste blanche (`rglAppareilDe`) ne laisse passer ni l'identifiant de connexion, ni le mot de passe,
   ni la clé, ni le PIN d'administration, ni le jeton d'un appareil. Seule une caisse du magasin, relue, imprime les
   commandes. Les appareils ne se créent ni ne se modifient d'ici (voir plus bas).
4. **Modèles** : le texte de TF Buddy est montré en texte (jamais son HTML) ; le magasin n'écrit que ses champs — CC,
   CCi (cinq adresses au plus) et son complément (4 000 caractères, les variables du modèle seulement), envoyé en HTML
   échappé. L'identifiant patché est celui du modèle relu, jamais celui du navigateur.
5. **Mon profil** : lu par liste blanche (`rglProfilDe` : ni PIN, ni mot de passe, ni jeton, ni taux horaire) ; la
   langue de TF Buddy ; le **PIN** se change avec l'actuel (quatre chiffres, ni identiques ni en suite), ne fait que
   passer vers TF Buddy (`/dashboard/tfb/pin`), n'est ni gardé ni journalisé ni rendu, et l'écran ne le réécrit jamais.
   TF Buddy ferme les autres sessions de la personne ; celle du dashboard reçoit ses nouveaux jetons.
6. **Abonnement** : la licence (active, essai, en retard, expirée) ; les factures **du magasin et de l'abonnement
   seuls** (`package_code = sklep`, `external_id` = le magasin) ; « Gérer l'abonnement » (portail de Stripe) ou
   « S'abonner » (paiement), adresses suivies seulement chez `billing.stripe.com` / `checkout.stripe.com` en https ; au
   retour, « Vérifier » (`reconcile`) puis la licence relue.
7. Pas de nombre au rail, rien au téléphone.

## Captures du code

`capturer-code.cjs` (le vrai dashboard, magasin 3, le module sur le banc `reglages_sim.php`, **personnes et sociétés
fictives**, Stripe simulé) : `code-0-roue`, `code-1-appareils`, `code-1b-appareils-enregistre`, `code-2-etiquettes`,
`code-2b-etiquettes-enregistre`, `code-3-vente`, `code-4-modele-facture`, `code-4b-modele-enregistre`,
`code-4c-relance-ferme-nl`, `code-5-profil`, `code-5b-pin-change`, `code-6-abonnement`, `code-6b-abonnement-actif`,
`code-7-sans-compte`. Le script vérifie qu'aucun leurre (identifiant, clé, PIN, taux) n'apparaît à l'écran.

## Côté TF Buddy (pour le rapport final)

- `GET/POST /shops/{id}/devices` et `PATCH /shops/{shopId}/devices/{deviceId}` ne vérifient pas que le magasin est
  celui de l'appelant ; le PATCH ignore le magasin du chemin (mise à jour par l'identifiant seul), peut écrire le mot de
  passe en clair, `id_shop`, les jetons et la clé ; les réponses portent `refresh_token`, `admin_pin`,
  `device_connection_key`.
- `GET /shops/{shopId}/email-templates` n'a aucune authentification (et crée le modèle à la volée) ;
  `PATCH /email-templates/{id}` : jeton seul, sans contrôle du magasin ni validation, 204 même sans modèle — un magasin
  pourrait changer le modèle d'un autre par son identifiant. Les anciennes routes `/email-template` sont cassées (méthode
  ou classe absente).
- `/panel/billing/invoices` et `/licenses` lisent avec les identifiants de l'instance, sans filtre par magasin : les
  factures des autres magasins et des autres formules reviennent (le panel les filtre dans le navigateur). Les routes de
  facturation ne font que `checkAuth` ; les POST de facturation du panel n'ont pas de CSRF.
- `GET /shops/{idShop}/owner/profile` transmet fs.* sans liste blanche, sans contrôle du magasin.
- Le modèle employé du panel reçoit `password`, `pin`, `refresh_token`, `money_per_hour` de `GET /employees/{id}`.
- La traduction française rend « bc » par « CCi », comme « bcc ».

Tests : `php panel/bin/tests_reglages.php`.
