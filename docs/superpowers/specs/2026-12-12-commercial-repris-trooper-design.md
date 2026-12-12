# Ce que le tableau de bord reprend de l'agent Commercial de Trooper : conception (12/12/2026)

Maquette validée par Sam le 12/12/2026 (« Coder les deux ») : `panel/docs/maquettes/commercial-repris-de-trooper/`
(`apres-bureaux.png`, `apres-offre.png`, LISEZMOI). Comparaisons : `comparaison-*.md` du même dossier.

## Pourquoi

Le franchisé ne voit pas ses leads Meta de bureaux dans le tableau de bord (il les suit dans l'ERP et par SMS), et la
remise d'une offre est libre de 0 à 100 %. Trooper (dépôt WSB) a résolu les deux : une liste unique des demandes, et un
plafond de remise avec accord. On reprend ces deux idées dans les écrans de L'Atelier, branchées sur ses données ; on ne
branche pas le code de Trooper (copie de référence dans `trooper/commercial/`).

## Buts

1. **Vos demandes de bureaux** (Livraison › Bureaux, en tête) : les leads Meta du magasin et les demandes du
   questionnaire réunis, en trois groupes (à traiter, en cours, en ligne depuis 30 jours), trois chiffres, une phrase de
   Troop, quatre étapes en traits par demande, « Ouvrir ».
2. **Le plafond de remise** (Vendre › Offres) : un plafond du réseau ; une offre dont une ligne le dépasse ne part pas
   au client sans l'accord du siège ; « Avant d'envoyer » dit au franchisé ce qui manque.
3. **Les accords au siège** (portail Commercial) : la liste des demandes d'accord, « Accorder » ou « Refuser » (avec un
   motif), le réglage du plafond, une pastille dans le rail.

## Non-buts

- Rien n'est écrit dans TF Buddy en plus d'aujourd'hui ; ni l'offre ni le PDF de TF Buddy ne changent.
- Aucun changement aux leads (attribution, relances SMS, ERP) : le cockpit garde tout. Le tableau de bord lit.
- Pas de prix pro pré-rempli (à vérifier d'abord dans l'API produits de TF Buddy), pas de paliers de volume.
- Pas de traduction : le tableau de bord est en français.

## Règles

### Les demandes de bureaux

- Sources : `mar_md_lead` du magasin (leads Meta, `shop_id`), `panel_bureau_dev` du magasin (questionnaire), reçus
  depuis 60 jours. Les lignes légères de `shared/src/trooper_bureaux.php` (`tbxLead`, `tbxDemande`) sont réutilisées.
- Étape (1 à 4 : reçue, contactée, bureau créé, en ligne ; 0 : perdue ou refusée) et groupe : les règles de Trooper
  (`trooper/commercial/generique/backoffice/php-api/agenci_bureaux.php`, `wsm_ai_bureaux_etape`, `wsm_ai_bureaux_groupe`),
  portées sur les champs du cockpit. Un lead « à attribuer » n'est d'aucun magasin. Une demande hors zone reste dans son
  bloc existant (« Demandes hors zone »), pas ici.
- Retard : l'échéance `tbxRetard` (les seuils du cockpit, relanceH et escaladeH) ; passée, la ligne dit « pas vue depuis
  N h » en orange (le texte du design system `--prize-ink`).
- La phrase de Troop : rien quand rien n'attend ; une demande : « {Société} attend depuis {durée} : un appel aujourd'hui. » ;
  plusieurs : « {n} demandes attendent : {A} depuis {durée}, {B} depuis {durée}. » (les deux plus anciennes).
- « Ouvrir » : un lead Meta ouvre un tiroir avec ses coordonnées et ses réponses (le magasin de la session seulement,
  sinon 404) et « Ouvrir dans l'ERP » si le lien existe ; une demande du questionnaire ouvre le tiroir qui existe déjà.

### Le plafond et l'accord

- Le plafond : réglage `offres_plafond_remise` (pour cent, 15 par défaut, de 0 à 100), le même pour tout le réseau.
- La remise d'une ligne en pour cent : le montant de remise de la ligne sur quantité × prix (couvre « % » et « € / pièce »).
- Une offre en cours est **en attente d'accord** si sa plus forte remise dépasse le plafond et qu'aucun accord
  « accordé » ne couvre cette remise (accordé pour un pourcentage au moins égal).
- La demande d'accord part toute seule à la création ou à la modification d'une offre qui dépasse le plafond, et à la
  main (« Demander l'accord du siège ») sur une offre existante. Une seule demande en attente par offre.
- Tant qu'elle attend : Troop ne prépare pas l'envoi, « Envoyer » répond 409, le PDF répond 409 avec la raison.
- « Avant d'envoyer » (formulaire et fiche d'une offre) : client complet (B2B : TVA et adresse ; particulier : e-mail
  ou téléphone), chaque produit a son coût, remise dans le plafond (ou l'état de l'accord), marge face à l'objectif du
  réseau (`seuils.food`, 40 %). Seule la remise bloque ; le reste informe.
- « À corriger » (le résumé de la page) liste aussi les offres qui attendent un accord ou dont l'accord est refusé.
- Le siège (toute session du siège) accorde ou refuse, avec un motif pour un refus. Le franchisé voit l'état dans
  « Avant d'envoyer ». Pas de SMS : la pastille du portail Commercial.

## Approches

1. **Reprendre les idées dans les écrans de L'Atelier** (choisie) : deux blocs dans des écrans en service, leurs
   données, leur design system. Le plus court chemin vers un outil utilisé.
2. Brancher le code de Trooper (son moteur, ses tables `wsm_ai_*`) dans le cockpit : deux catalogues, deux outils de
   devis, deux listes de bureaux pour chaque magasin. Écartée à la comparaison.
3. Ouvrir l'espace Trooper depuis le tableau de bord (lien) : autre design, autres données, rien pour la remise.

## Choix faits par Claude (Sam peut les changer)

- Plafond 15 %, unique pour le réseau, réglable au portail Commercial.
- L'accord est donné par le siège dans le portail Commercial, sans SMS.
- La demande d'accord part avec « Créer l'offre » (la maquette montrait le bouton dans le formulaire : une offre doit
  exister dans TF Buddy pour qu'on demande son accord).
- Le PDF est retenu pendant l'attente, comme l'envoi par Troop.
- Le chiffre « commandes de ces bureaux » de la maquette n'est pas repris (il faudrait lire les commandes par bureau
  dans TF Buddy) ; « En ligne depuis 30 jours » montre la date de mise en ligne.
- La sous-ligne d'une demande montre le code postal (le cockpit ne garde pas le nombre de personnes).
