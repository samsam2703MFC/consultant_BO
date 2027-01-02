# Audit réseaux sociaux & budgets — 1er septembre → 31 décembre 2026

Conclusion de la collaboration avec **Collectif Marketing**. Livrable : `Audit-reseaux-sociaux-et-budgets-sept-dec-2026.pdf` (A4, 7 pages).

## Sources (aucune donnée inventée)

| Donnée | Source |
|---|---|
| **Posts Facebook, par page et par mois, et leur auteur** | **Lecture directe chez Meta** (`published_posts`, auteur par `admin_creator`), 1er sept. → 31 déc. 2026, six Pages, 240 posts. Relevé du 01/01/2027 par `marketing/app/api/social/bin/sonde_posts_periode.php` |
| **Dépense publicitaire Meta, par mois et par campagne** | **Lecture directe chez Meta** (`act_…/insights`), 1er sept. → 31 déc. 2026, en zlotys. Relevé du 01/01/2027 par `marketing/app/api/social/bin/sonde_budgets_pub.php` |
| Contenus Instagram, portée, réactions, abonnés début/fin | *Atelier by — Bilan publicité — Août à décembre 2026.pdf* (Drive, agence), 1er août → **14 décembre 2026** |
| Dépense Google Ads, prélèvements, honoraires, coupures, chronologie | Fil de courriels Atelier by ↔ Collectif Marketing, octobre → 24 décembre 2026 |

Les chiffres mesurés vivent en tête de `construire.py` : `MESURE` (une ligne par Page : posts par mois, puis
posts par auteur et par mois) et `META_MOIS` / `META_CAMPAGNES` pour la publicité. Les totaux — 240 posts,
148 à la main, 61 Metricool, 31 application du réseau, 12 534,67 PLN — sont recalculés à partir de là,
jamais écrits en dur.

**Les montants Meta sont en zlotys et ne sont pas convertis.** Le compte publicitaire est facturé en PLN.
Les euros de l'agence ne sont pas la conversion de ces zlotys : les taux qu'ils impliquent varient d'un mois
à l'autre (4,6 puis 5,0 PLN/€), donc le périmètre diffère. Ne pas les additionner.

## Ce que « qui a posté » veut dire

Meta rend le champ `admin_creator` : **l'application** qui a publié, jamais la personne.

- **Metricool** — l'outil de programmation de Collectif Marketing ;
- **l'application du réseau** — l'application Meta d'Atelier by, celle du module Social ;
- **aucune application** — publié à la main depuis Facebook par quelqu'un ayant les droits sur la Page.
  Meta ne dit jamais qui. Un post que l'agence aurait fait à la main compte ici.

## Ce qui manque encore

Trois choses, nommées dans le PDF (pages 1, 4 et 6), toutes lisibles chez Meta :

- les contenus **Instagram du 15 au 31 décembre** ;
- les **abonnés gagnés mois par mois** — `GET /{page-id}/insights?metric=page_daily_follows_unique,page_daily_unfollows_unique&period=day`, fenêtres de 93 jours au plus ;
- la **dépense Google Ads** : le module n'a plus de jeton développeur Google depuis le 09/09/2026 et le compte
  n'est pas reconnecté (`Paramètres → Google`), donc les chiffres Google restent ceux de l'agence.

Les sondes tournent par GitHub Actions (`sonde-posts-periode.yml`, `sonde-budgets-pub.yml`), en SSH sur la copie
déployée de l'API Social, la seule qui ait les accès Meta. Lecture seule. Le journal du job porte les
tableaux ; le détail post par post est dans l'artefact, qui s'efface au bout de 14 jours.

## Régénérer le PDF

```bash
cd marketing/docs/audit-social-2026
python3 -I construire.py   # écrit audit.html
node rendre.js             # rend le PDF A4 avec Chromium/Playwright, + apercu-*.png de contrôle
```

Les polices (Gotham, GC_Vank) sont lues dans `marketing/app/public/fonts/`. Après toute modification,
vérifier qu'aucune page ne déborde : chaque `section.page` doit avoir `scrollHeight == clientHeight`.

Deux pièges vérifiés : aucune page ne doit déborder (`scrollHeight == clientHeight` sur chaque
`section.page`), et `pdffonts` ne doit montrer que Gotham et GCVANK — la flèche `→` n'existe pas dans
Gotham et faisait retomber le texte sur une police de secours ; les intervalles s'écrivent avec un tiret
demi-cadratin `–`.
