**Fait le 04/12/2026 : option 3, le délai se lit** (`panel/src/clients_panel.php:1219-1229`, `:1237-1240` ; `panel/public/dashboard/clients.js:259`, `:1679` ; `clients.css:113`)

# 07 · Clients › Entreprises : le délai de paiement

**Question.** Le délai d'une entreprise part par `PATCH /clients/{id}` : faut-il une autre route, ou retirer le champ ?

**Le panel TF Buddy.** Son nouvel écran Entreprises le montre sans le modifier (`views/b2b/clients/index.twig:1890`) ;
`openInfoEdit` et l'enregistrement (`:2103-2135`) n'envoient pas `payment_terms`. Son ancien écran (`Client/b2b`,
`b2b.view.php:341`) l'envoie par `PATCH /clients/{id}`, comme le cockpit. La spécification : `/clients/{id}` « rejette les
champs commerciaux du magasin », `payment_terms` n'est pas dans `ClientGlobalUpdateInput` ; ni `/shops/{s}/clients/{id}`,
ni `/panel/shops/{s}/b2b/clients/{id}` ne le prennent. Seul `POST /clients` (création) l'accepte.

**Options.** 1 : garder `/clients/{id}`. 2 : une autre route (aucune trouvée). 3 : le lire, comme le panel.

**Recommandation : 3.** La spécification ferme la route ; le délai se choisit déjà à chaque facture différée (Factures,
prérempli de ce délai, `term_payment`).

**Code.** La fenêtre « Données de base » : « Délai de paiement : 14 jours · se choisit à chaque facture différée », plus
de champ. Le serveur (`modifier`) ne prend plus `delai` : seul, 422 qui le dit, rien n'est envoyé. Avec le différé ou la
remise, les coordonnées partent par le compte du magasin seul, comme quand le délai les accompagnait. Tests
(`panel/bin/tests_clients_reprise.php:142`, `:148`, `:181-187`) ; 82 vérifications.

**Incertain.** L'ancien écran du panel l'écrit encore par `/clients/{id}` : TF Buddy l'accepte peut-être (non essayable
sans écriture réelle). « Passer en entreprise » (`clients_panel.php:1283`) l'envoie toujours, hors de ce point. La
spécification de test de `/panel/…/b2b/clients/{id}` ne liste pas non plus `personal_discount_percent`.
