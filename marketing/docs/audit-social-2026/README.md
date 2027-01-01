# Audit réseaux sociaux & budgets — 1er septembre → 31 décembre 2026

Conclusion de la collaboration avec **Collectif Marketing**. Livrable : `Audit-reseaux-sociaux-et-budgets-sept-dec-2026.pdf` (A4, 6 pages).

## Sources (aucune donnée inventée)

| Donnée | Source |
|---|---|
| Contenus publiés, portée, réactions, abonnés début/fin | *Atelier by — Bilan publicité — Août à décembre 2026.pdf* (Drive, agence), période 1er août → **14 décembre 2026** |
| Contenus par mois, septembre | Export Metricool de l'agence, 1–10 septembre (courriel du 11/09) |
| Dépenses publicitaires, prélèvements Google, honoraires, coupures, chronologie des décisions | Fil de courriels Atelier by ↔ Collectif Marketing, octobre → 24 décembre 2026 |
| Auteurs des posts | Modèle Brand Guard (`marketing/src/brand_guard.php`) + faits datés des courriels de décembre |

## Ce qui manque, et pourquoi

Trois trous sont nommés dans le PDF (pages 3 et 4) : le 15 → 31 décembre, les posts propres de Sombreffe et
Gosselies avec leur auteur, et les abonnés gagnés mois par mois. Ils demandent tous une lecture directe de l'API
Graph de Meta, que cette session ne pouvait pas faire (jetons dans `erp_cles` sur le serveur de production,
injoignable depuis le 19/12/2026 ; `graph.facebook.com` hors du réseau autorisé).

Routes à appeler pour les combler :

- `GET /{page-id}/published_posts?fields=id,created_time,message,admin_creator&since=&until=` — auteur par post, 15→31 déc.
- `GET /{ig-user-id}/media?fields=id,timestamp,media_type`
- `GET /{page-id}/insights?metric=page_daily_follows_unique,page_daily_unfollows_unique&period=day` — fenêtres de 93 jours max
- `GET /act_{id}/campaigns|adsets|insights` — dépenses de décembre

## Régénérer

```bash
cd marketing/docs/audit-social-2026
python3 -I construire.py   # écrit audit.html à partir des données de construire.py
node rendre.js             # rend le PDF A4 avec Chromium/Playwright
```

Les polices (Gotham, GC_Vank) sont lues dans `marketing/app/public/fonts/`. Les données chiffrées du document
vivent en tête de `construire.py` : c'est le seul endroit à modifier.
