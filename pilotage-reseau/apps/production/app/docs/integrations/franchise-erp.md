# ERP ↔ franchise : mise en route et recette

Pour la personne qui fait la bascule. Adapté des documents de l'ERP d'origine à nos commandes, migrations et noms ; ses
chemins (`migration_proposals/…`, lignes `docker exec`) ne valent pas ici. Détail des tables : [docs/db/README.md](../db/README.md).

## Qui parle à qui

| Échange | Départ | Chez nous |
|---|---|---|
| Commandes des boutiques | l'ERP les demande, toutes les 5 min ou « Pobierz » | `Bin/poller.php` |
| Réclamations | idem ; réponse envoyée dès la décision, ou par la file si `complaints.shop_queue` = 1 (0 par défaut ; demande le contrat 3 côté franchise, voir [db/README](../db/README.md), migration 293) | `Bin/poller.php`, `Bin/worker_outbox.php` |
| Livraison (WDT, palettes) | file d'attente après « Wyślij dzień » | `Bin/mail_dispatch.php` (ou `Bin/shipments_retry.php` à la main) |
| Préparation, puis réception | toutes les heures | `Bin/shipments_retry.php --statuses` |
| Tarif publié par le kreator cen | au jour prévu | `Bin/mail_dispatch.php` |
| Prix du jour d'une boutique | seulement au téléchargement du cennik ogólny | aucune tâche |

Chaque boutique a son adresse et sa clé dans la fiche du client. Sans clé, ou client inactif (`/clients`) : rien n'est demandé.

## Côté franchise d'abord

Le schéma et le code de la franchise passent **avant** l'ERP, sur une copie des bases la première fois. Une API plus ancienne
peut prendre une livraison groupée pour une seule commande : ne jamais lui envoyer la première. Migrations attendues dans la
base de TFB-Api, dans cet ordre (vérifier celles déjà passées, ne pas les rejouer) :

1. `2026_10_30_erp_application_connection`, `2026_10_30_supplier_price_sync`, `2026_10_30_price_sync_monitoring` (catalogue et prix)
2. `2026_11_02_shipment_versions`, `2026_11_16_shipment_pallets` (livraisons versionnées, palettes)
3. `2026_12_16_order_progress` (préparation ; demande le droit TRIGGER, contrôler avec `SHOW TRIGGERS`)
4. `2026_12_22_grouped_deliveries` (livraisons groupées, réception par palette)

Ne pas passer l'ancienne `2026_10_30_erp_price_schedule`. Puis déployer API, Admin, Panel et Kitchen ; l'ERP en dernier.

## Côté ERP

1. Couper les envois : Ustawienia › Parametry, `system.auto_send` = 0. Boutiques, prix et e-mails
   automatiques s'arrêtent ; seuls partent encore les e-mails qu'une personne met en file elle-même.
2. Sauvegarder la base, puis `php Bin/tfb_migrate.php plan` et `apply` (la livraison le fait seule). Pour la franchise : 280
   (livraisons versionnées et groupées), 281 (e-mail WZ), 282 (réclamations par palette), 284 (historique), 290 (langue des clients).
3. Le statut 6 doit être libre ou déjà « Przyjęte przez sklep » : `SELECT id, name FROM customer_order_status_type WHERE id = 6;`
4. Lire les files avant de rallumer : `php Bin/shipments_retry.php --inspect`, Stan wysyłek (`/communication/outbox`) et

```sql
SELECT status, COUNT(*) FROM communication_message GROUP BY status;

-- WDT portant plusieurs commandes de la boutique : à regarder un par un si la livraison était en route pendant la bascule
SELECT id_wdt, COUNT(DISTINCT reference) AS commandes, GROUP_CONCAT(DISTINCT reference) AS numeros
FROM customer_order WHERE id_wdt IS NOT NULL AND reference <> '' GROUP BY id_wdt HAVING COUNT(DISTINCT reference) > 1;
```

5. Arrêter les tâches cron de l'ERP d'origine : deux ERP ne doivent jamais lire ni envoyer pour les mêmes boutiques.
   L'ERP qui s'en occupe a `shops.collector` = `tak` (ou `auto` hors cohabitation), l'autre `nie` (Ustawienia › Parametry).
6. Remettre `system.auto_send` = 1. En cohabitation, suivre d'abord « Bascule » dans `deploy/SERVEUR_LOCAL.md`.

### Tâches cron

Écrites par `deploy/server.sh` dans `/etc/cron.d/production-erp-mail` ; ne rien ajouter à la main.

| Fréquence | Commande | Condition |
|---|---|---|
| 5 min | `Bin/mail_dispatch.php` (e-mails, livraisons, prix publiés) | toujours |
| 5 min | `Bin/poller.php`, `Bin/worker_outbox.php` | `shops.collector` : `tak`, ou `auto` hors cohabitation |
| 1 h | `Bin/shipments_retry.php --statuses`, `Bin/franchise_checks.php` | idem |

Les quatre tâches des boutiques sont dans le cron dès que `deploy/boutiques.reconnect` existe, sur chaque serveur ; le réglage
`shops.collector` est lu à chaque passage (`App\Core\ShopCollector`) et affiché sur « Zamówienia » et « Stan wysyłek ». Avec `nie`,
les boutons « Pobierz zamówienia » et « Pobierz nowe » sont refusés aussi.

Chaque tâche passe par `Bin/cron.php` : heure et nom de la tâche dans le journal (`/var/log/production-erp-mail.log`, une semaine
par fichier, 8 gardées), un seul passage à la fois, dernier passage dans `n_job_state`. Une tâche qui ne passe plus est signalée
aux administrateurs sur « Dzisiaj » (`App\Services\Cron\CronHealthService` ; liste et délais : `CronSchedule`).

`Bin/pricelist_sync.php` ne fait plus rien : supprimer un ancien cron qui l'appelle. Envoi réel des e-mails : `MAIL_DELIVERY_MODE`
(`log_only`, `redirect`, `live`).

## Recette (« Próba odbiorowa »)

Sur une boutique d'essai et une boîte mail d'essai, jamais sur des données réelles.

- [ ] **Commande** : créée dans la boutique, elle arrive dans l'ERP une seule fois, même après deux « Pobierz ».
- [ ] **Boutique inactive** : « Aktywny » coupé → plus de commandes ni de réclamations ; rallumé → elles reprennent.
- [ ] **Livraison groupée** : trois commandes, un WDT, deux palettes, le même produit sur les deux → un seul message dans
      Stan wysyłek, une seule livraison en cuisine, produit payant et gratuit sur deux lignes.
- [ ] **Étiquette** : le code scanné est le numéro de palette du WDT (`document_wdt_product.id_palette`).
- [ ] **Correction** : WDT corrigé puis renvoyé depuis l'archive, avant réception → même livraison, nouvelle version.
- [ ] **Première palette reçue** avec 14 cartons sur 15 et une réclamation → stock + 14, WDT bloqué, réclamation dans
      `/franchise-complaints` après le passage suivant.
- [ ] **Deuxième palette** manquante puis retrouvée → réclamation fermée, pas effacée ; déjà traitée → contrôle à la main.
- [ ] **Double réception** : deux terminaux sur la même palette → un seul mouvement de stock.
- [ ] **Statut** : après l'heure suivante, l'archive montre « Przyjęte przez sklep » et la commande n'est plus modifiable.
- [ ] **Coupure réseau** pendant « Wyślij dzień » → l'expédition reste enregistrée, le message part au passage suivant.
- [ ] **Client hors réseau** : e-mail WZ seulement si la case est cochée, dans la langue du client (`/communication/templates`,
      type « Wysyłka zamówienia »), avec le bon WZ joint.
- [ ] **Prix** : le cennik ogólny exporté avec ce client donne les prix du jour de la boutique ; boutique coupée → message, pas de fichier.
- [ ] **Catalogue et prix du réseau**, si la connexion au réseau est configurée : un produit et une date sur deux boutiques, dès
      aujourd'hui, à une date future, corrigé puis annulé ; les fiches recettes ne changent de coût qu'à la réception.

## En cas de problème

- Remettre `system.auto_send` = 0. Ne supprimer aucune table, clé ni ligne de file. Après une première réception, ne pas
  revenir à une API sans blocage de palettes.
- Ligne restée « processing » : vérifier d'abord dans la boutique si le message est arrivé, puis
  `php Bin/shipments_retry.php --recover-reviewed-id=N`.
- E-mail au résultat incertain : regarder le dossier « envoyés » de la boîte avant de le relancer.
- Passages récents : `SELECT job_name, scope_key, started_at, status, result_json FROM cron_runs ORDER BY id DESC LIMIT 20;`

Pas vérifié depuis ce dépôt : l'API et les applications de la franchise, le scan de vraies étiquettes, plusieurs terminaux en
charge. La recette ci-dessus est là pour ça.
