# CLAUDE.md — signage/ (régie d'affichage des écrans des magasins · tables `mar_sig_`)

Lire aussi le `CLAUDE.md` de la racine. Le détail du fonctionnement est dans `README.md` de ce dossier.

- **Ce dossier** (ajouté le 09/12/2026, demande de Sam : « transfère repo signage dans le repo consultant_BO sous le
  dossier signage ») : la régie d'affichage, « Marketing en magasin ». Elle a eu son dépôt (`signage`, arrêté le
  20/11/2026), puis le dossier `signage/` du dépôt `marketing` ; l'historique des deux est repris ici.
- **Ce n'est pas du PHP** : Node.js ≥ 22.5 (`node:http`, `node:sqlite`), front Preact + HTM embarqué, aucun build.
  `signage` n'est pas dans `DEPOT_DOMAINES` et son `public/` n'entre pas dans le site assemblé
  (`shared/bin/assembler_public.php`) : c'est le service Node qui le sert.
- **Tables** : `mar_sig_*`, dans la base SQLite de la régie (`data/signage.db` sur le serveur) et sa copie MariaDB
  (`server/mirror.js`). Le préfixe reste celui du Marketing : on ne le renomme pas en changeant de dépôt
  (`server/prefixe.js` le pose au démarrage, `deploy/prefixe.mjs` sait revenir en arrière).
- **En ligne** : service systemd `signage`, `/var/www/signage`, derrière Apache à `/signage/` (et `/film`, les
  adresses des écrans). Secrets du serveur dans `/etc/signage/signage.env` ; un secret absent du dépôt garde la valeur
  du serveur.
- **Livraison** : `.github/workflows/deploy-signage.yml`, sur la branche de déploiement, dès que `signage/**` change —
  donc par l'avance rapide habituelle, sans ligne dans `shared/deploy.trigger`. Les fichiers déposés
  (`public/media`, `public/surprise`, `public/anim`) et `data/` ne sont jamais touchés par la copie.
- **Avec le module Marketing** (dépôt `marketing`) : par HTTP seulement. Le module affiche la régie dans un cadre
  (`VITE_SIGNAGE_BASE`, `/signage/` par défaut) ; la régie lui demande qui est connecté par sa route de session
  (`server/marketing-sso.js`). Aucun fichier de l'un n'est lu par l'autre.
- **Stories Facebook / Instagram** (18/12/2026, publication par le community manager du Marketing) : la régie
  rend un film à scènes en 1080 × 1920, MP4 H.264 (`server/story-render.js`, page `public/render-story.html`,
  table `mar_sig_story_render`), par `playwright-core` (Chromium dans `/opt/signage-chromium`,
  `PLAYWRIGHT_BROWSERS_PATH` de l'unité ; `SIG_CHROMIUM_PATH` pour un autre binaire) et ffmpeg (4 Mbit/s au plus : 30 Mo pour
  60 s), gardé sur le serveur (`data/stories/`, servi à `/signage/stories/<id>.mp4|jpg`) : le Social l'y reprend et le
  verse dans la médiathèque de TF Buddy (pas d'OVH, 18/12/2026). Routes `/api/v1/story-*`, ouvertes aussi à la session du Marketing. Format Story de l'éditeur et
  « Publier en story » : messages `regie:publier-story` / `regie:animation-prete` au Marketing
  (`public/js/story-link.js`). Détail : `README.md`.
- **Posts animés du Social** (18/12/2026) : `POST /api/v1/rendus-svg {svg, duree, largeur, hauteur}` → 202,
  `GET /api/v1/rendus-svg/<id>` : un SVG animé par CSS rejoué image par image (`currentTime`) et rendu en MP4 par la même
  file et les mêmes fichiers que les stories (`film_id` « svg »). Route **interne** : seulement depuis ce serveur, sans
  Apache (`X-Forwarded-For`, `X-Forwarded-Host`, `Forwarded` : 403). Détail : `README.md`.
- **Tests** : `npm ci && npm test` (109 contrôles, sur une base locale jetable) ; `npm run test:live` contre le
  serveur après livraison.
