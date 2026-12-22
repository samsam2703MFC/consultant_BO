# TFB-Panel : un onglet « Commandes » dans l'export des ventes (22/12/2026)

**Validée (« Coder la maquette ») et codée le 22/12/2026**, ThaiZu/TFB-Panel, pull request 105. Données fictives. `carte-avant.png`, `carte-apres.png`, `onglet-commandes.png` / `.xlsx`
(écrit par le vrai `XlsxWriter` du panel : `php generer.php <autoload du panel> <sortie.xlsx>`).

- Un neuvième onglet. Les huit autres, les totaux et le CSV des lignes ne changent pas.
- Une ligne par commande prévue (`pick_up_datetime`) dans la période, encaissée ou non. Les annulées n'y sont pas.
- Pied : total, avec un ticket (déjà dans les ventes), sans ticket (pas dans les ventes).
- Source : `GET /shops/{id}/client-orders?date_from=&date_to=`, une lecture pour toute la période ; un 404
  `NO_ORDERS_FOR_PICKUP_DATE` veut dire « aucune commande ». Une lecture ratée se dit, elle ne donne pas un onglet vide.
- La commande porte l'identifiant du ticket, pas son numéro ni sa date : pris dans les tickets de la période, sinon lu
  ticket par ticket.
- État : la règle de `cmdEtat` (`panel/src/commandes_etat.php`), une commande encaissée dont l'heure est passée est remise.
- Mesuré sur deux magasins en décembre 2026 : `fulfilment_mode` vaut toujours « collect », donc pas de colonne retrait ou
  livraison. Aucun e-mail, téléphone ni adresse dans le fichier.
- Limite : l'export s'arrête à hier, donc les commandes à venir n'y sont pas.
