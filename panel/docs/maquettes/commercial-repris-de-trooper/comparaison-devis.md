# Devis pro : Trooper (A) contre tableau de bord L'Atelier (B)

Lecture seule. Sources : dépôt WSB (generique/trooper, generique/backoffice/php-api) et dépôt consultant_bo (panel, commercial). "non vérifié" = pas vu dans le code.

## 1. Résumé

- Trooper est un vrai moteur de devis : prix pro par produit, TVA par produit ou catégorie, remises plafonnées, paliers de volume et de fidélité, numérotation, mentions légales, PDF A4 en 4 langues, contrôles avant envoi. Tout est calculé en entiers (centimes, points de base).
- L'Atelier a une "offre" de prix : lignes avec remise par ligne, client B2B, PDF rendu par TF Buddy en 5 langues, conversion en commande, envoi par e-mail et relances par l'agent Troop. Tout passe par l'API "Client offers" de TF Buddy ("only api").
- Ce que Trooper a en plus se concentre sur la règle de prix (prix pro, plafond de remise, paliers) et sur les contrôles avant envoi. Ces règles n'existent pas du tout côté L'Atelier.
- Ce que L'Atelier a en plus : conversion en commande, marge sur coût de recette, envoi et relances, PDF officiel TF Buddy. Trooper s'arrête à "Accepté" (aucune commande créée).
- Contrainte forte : tout ajout qui doit vivre dans l'offre est limité aux champs de l'API TF Buddy. Les règles de prix peuvent se faire côté tableau de bord (réglages du cockpit) sans toucher à TF Buddy, à condition de ne pas les stocker dans l'offre.

## 2. Ce que Trooper a en plus

| Fonction | Trooper (fichier) | L'Atelier aujourd'hui (fichier) | Intérêt | Où dans le tableau de bord | Effort | Dépendance |
|---|---|---|---|---|---|---|
| Prix pro par produit, jamais de repli sur le public | `prix_pro_cents`, `wsm_ai_devis_prix_tarif` (agenci_devis_regles.php, agenci_produits.php) ; tarif pro ou public par client (agenci_devis.php) | Prix saisi à la main par ligne (`pu`), pas de grille pro vue dans offres.js. Le client a un drapeau B2B, sans tarif associé | Haut | Offres, formulaire, à la sélection d'un client B2B : pré-remplir `pu` | M | TF Buddy : où vit le prix pro est non vérifié (l'API produits expose-t-elle un prix pro ?) |
| Plafond de remise sans accord, accord d'un responsable | `plafonds` sans_accord / avec_accord, `immediate_max_pct`, `accord_membre_id`, contrôle `remise_accord` (agenci_devis_regles.php) | Remise par ligne libre, bornée seulement à 0-100 % ou au prix d'une pièce (`remiseHors`, offres.js) | Haut | Offres, formulaire : alerte au-delà d'un plafond réglé par le siège | S | Aucune (règle côté cockpit, l'offre reste inchangée) |
| Paliers : remise de volume et fidélité récurrente | `volume {pct, seuil_cents}`, `fidelite {pct, des_mois}`, récurrence par livraison, total au mois (agenci_devis_regles.php) | Rien vu. Seule remise : par ligne | Moyen | Offres, bloc "total" | M | Aucune pour le calcul. La remise globale ne rentre pas dans l'offre TF Buddy (remise par ligne seulement, non vérifié ailleurs) |
| TVA par produit, par catégorie, puis défaut ; ventilation par taux | `wsm_ai_devis_tva`, TVA par taux avec répartition de la remise au plus grand reste (agenci_devis_regles.php) | TVA lue de TF Buddy par ligne (`tax_val_perc`, offres_client.php l.109), affichée en marge. Pas de contrôle de TVA manquante, ventilation par taux dans l'aperçu non vérifiée | Faible | Aperçu A4 de l'offre | S | TF Buddy (la TVA vient de lui, non modifiable ici) |
| Livraison offerte au-delà d'un seuil, TVA des frais | `livraison {offerte_des_cents, frais_cents, tva_bp}` (agenci_devis_regles.php) | Frais de livraison saisis à la main (`livraison.frais`, offres.js) | Moyen | Réglages d'offres : seuil et frais par défaut | S | Aucune |
| Validité du devis et état "expiré" | `validite_jours`, `valide_jusqu`, état affiché `expire` (agenci_devis.php, devis_atelier.php) | Pas de date de validité vue dans l'offre. États : en cours, convertie, archivée (offres.js ETATS) | Moyen | Liste et onglets d'offres | S | TF Buddy : champ de validité non vérifié dans l'API ; `event_day` existe (jour de l'événement) |
| Conditions de paiement, prix fermes, texte par défaut traduit | `paiement`, `prix_fermes_mois` (agenci_devis_regles.php) | Un champ libre `conditions` (offres_client.php l.130) | Faible | Texte par défaut des conditions | S | Aucune |
| Numérotation par préfixe et année | `wsm_ai_devis_inserer`, numéro `D0001` (agenci_devis.php l.287-312) | Numéro = id TF Buddy ("Offre n° 411"), non modifiable | Faible | Aucun (imposé par TF Buddy) | L | TF Buddy (bloquant) |
| Mentions légales de l'entreprise (raison, adresse, TVA, IBAN) en en-tête et pied | `entreprise.php`, `wsm_ai_firma_mentions`, contrôle `mentions_manquantes` | Non vérifié : le PDF vient de TF Buddy, son contenu légal n'est pas vu ici | Moyen | Page à vérifier avec TF Buddy avant tout ajout | S | TF Buddy (PDF rendu par eux) |
| Document A4 dans la charte du client, "Bon pour accord" signé | `devis_rendu.php`, `devis-imprimer.php`, `@page A4` | Aperçu A4 "version A" du design system dans le tableau de bord, mais PDF officiel = TF Buddy (`/offers/{id}/document`) | Faible | Aucun | L | TF Buddy (le PDF n'est pas à nous) |
| Contrôles avant "Prêt" (prix changé, produit retiré, TVA manquante, client incomplet, total nul, périmé) | `wsm_ai_devis_controles` (agenci_devis_regles.php) | Seul contrôle vu : client et produit requis pour le PDF (offres.js l.499) | Haut | Offres : liste de contrôles avant envoi / conversion | M | Aucune (lecture de l'offre et des produits) |
| Statuts du devis | brouillon, prêt, envoyé, accepté, refusé, expiré ; un devis envoyé se fige (`wsm_ai_devis_passages`) | en cours, convertie, archivée. Suivi d'envoi et réponse dans le fil de l'agent (offres.js l.178+) | Faible | Déjà couvert en partie par le fil Troop | M | TF Buddy (champ `status`) |
| Plusieurs lignes "option" hors total | ligne `option`, `options_ht` | Non vérifié | Faible | Formulaire d'offre | M | TF Buddy (structure des lignes) |
| Produits importés en CSV avec prix pro, TVA et promotions | `agenci_produits.php` (import CSV, promotions) | Produits lus de TF Buddy (`promos-magasin/produits`), sans import | Faible | Aucun | L | TF Buddy (catalogue) |

## 3. Ce que L'Atelier a en plus

- Conversion en commande dans TF Buddy (heure de retrait, employé qui prépare) : Trooper s'arrête à "Accepté" (devis_atelier.php).
- Marge de l'offre ligne par ligne, avec coût de recette et objectif réseau 40/60 % (margeBloc, offres.js).
- Envoi par e-mail avec PDF joint, depuis la boîte du magasin ; le Spécialiste vente de Troop envoie, relance (2 fois), suit les réponses et prépare l'appel. Trooper n'a que "Marquer envoyé" à la main, l'envoi est prévu en lot 2 (plan lot 1).
- Remise par ligne, calculée comme le panel TF Buddy (pourcentage ou euros par pièce).
- Offre à un particulier ou à un B2B, avec client lu et créé dans TF Buddy ; création depuis un e-mail reçu ; création depuis la fiche Entreprises B2B de clients.js.
- PDF rendu en FR, NL, EN, IT et PL (TF Buddy) ; Trooper rend FR, PL, EN, NL.
- Commercial siège : tarifs et conditions par offre et par magasin (`sm_offre`), commandes d'échantillon, gains du commercial (commercial_gains.php). Rien de comparable côté Trooper.
- Quand l'offre est liée à une commande réelle, la suite (préparation, caisse) est dans TF Buddy : aucune saisie en double.

## 4. Recommandations

1. Plafond de remise avec accord du siège (haut, S) : c'est la règle de gouvernance la plus simple, elle vit dans les réglages du cockpit et ne touche pas TF Buddy.
2. Contrôles avant envoi ou conversion (haut, M) : prix hors grille, client incomplet, produit sans coût, remise au-delà du plafond. Cela réutilise le calcul de marge déjà présent.
3. Prix pro pré-rempli pour un client B2B (haut, M) : à lancer seulement après avoir vérifié avec TF Buddy si l'API produits expose un prix pro ; sinon grille tenue dans le cockpit.

## Non vérifié

Contenu légal du PDF TF Buddy (mentions, IBAN) ; champ de validité de l'offre dans l'API ; ventilation TVA par taux dans l'aperçu A4 ; lignes "option" ; existence d'un prix pro dans l'API produits ; commercial.php (sm_offre) lu seulement en tête, son usage détaillé n'a pas été suivi. Le plan lot 1 de Trooper annonce l'envoi, l'acceptation en ligne et le suivi pour le lot 2 : leur présence dans le code n'a pas été vérifiée.
