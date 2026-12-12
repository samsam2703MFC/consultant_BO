# L'Atelier By — Espace Candidat (MySQL · PHP · React)

Full-stack implementation of the **Espace Candidat Franchisé** portal, built to run
entirely from your own server (LAMP-style): **MySQL** database, **PHP** JSON API, and a
**React** single-page front end. Recreated pixel-for-pixel from the Claude Design
prototype (`project/Espace Candidat.dc.html`).

Persona/demo data: **Thomas Lambert**, candidate for Brabant wallon. The portal has two
states — **Niveau 1 (Découverte)** and **Niveau 2 (Candidat validé)** — driven by the
candidate's `level` in the database and by completing the candidature form.

```
app/
├── db/schema-reference.sql  Structure of the production database (generated, no data, no DROP)
├── api/                 PHP JSON API  (deploy under <docroot>/api)
│   ├── index.php        front controller / router
│   ├── db.php           PDO connection
│   ├── config.php       DB creds + settings (env-overridable)
│   └── .htaccess        routes /api/* → index.php
├── web/                 React + Vite source
│   ├── src/             app, views, components, lib
│   └── public/          static assets (fonts, img) — source of truth
└── public/              BUILD OUTPUT (generated) — deploy as the document root
```

## What's implemented

All 8 views of the prototype, both access states, and every interaction:

- **Tableau de bord** — 8-step journey tracker, "prochaine action", completion bar,
  N1 "Découverte" section, 6 module tiles (N1-accessible on top, N2-locked below),
  interlocutor card.
- **Mes badges** — 9-medallion collection (line-art SVG, no emoji), earned/locked state.
- **Vidéothèque** — player + playlist, `vidéo → quiz → badge` flow (quiz awards *Connaisseur*).
- **Carte des emplacements** — Belgium map, shop/available/target pins, detail cards
  (available locked in N1), + 7-project opportunities carousel.
- **Investisseurs** — 3 partner cards + live financing simulator (locked overlay in N1).
- **Mes documents** — status pills, DIP legal note, N2-locked documents.
- **Agenda** — day-grouped slot picker with booking confirmation, Discovery Day (N2).
- **Fiche profil** — candidature **form** in N1; completing it validates the dossier,
  awards the *Candidat Validé* badge and flips the whole portal to **Niveau 2**.

A discreet **Démo** toggle (bottom-right) switches Niveau 1 / 2 for presentations
(mirrors the prototype's Tweaks `startLevel`; backed by `POST /api/demo/level`).

## Live preview

A static demo (seeded data, no backend — the front end runs against a bundled
mock API) is published to GitHub Pages so the UI can be viewed without a server:

**https://samsam2703mfc.github.io/atelier-espace-candidat-preview/**

Both Niveau 1 / 2 states (via the demo toggle, bottom-right), all views, and the
form/quiz/booking interactions work client-side. Build it yourself with:
`cd web && VITE_MOCK=1 npm run build`.

## Quick start — Docker (recommended)

The entire stack (MySQL + PHP/Apache + built SPA) runs with one command:

```bash
cd app
docker compose up --build
# open http://localhost:8080
```

`docker compose` builds the React app, serves it with PHP/Apache, starts MySQL, and
auto-loads `db/schema-reference.sql` (structure only, no data) on first boot; create the first
admin account with `php tools/premier-compte.php <email> "<Name>"` (DB_* env vars). Override defaults with
env vars `WEB_PORT`, `DB_PASS`. Stop with `docker compose down` (add `-v` to wipe the DB).

This is also the deploy path for your own server: `git clone`, then
`docker compose up -d --build` behind your reverse proxy / TLS terminator.

---

The manual (non-Docker) setup below is equivalent, for hosts without Docker.

## 1. Database

```bash
mysql -u root -p atelierby_db < db/schema-reference.sql
php ../tools/premier-compte.php admin@example.be "First Admin"
```

Creates every table that is missing (it never drops anything). `db/schema-reference.sql` is
GENERATED from production by `tools/schema-reference.php` (workflow « Schéma de référence ») —
regenerate it rather than editing it. The code still creates and migrates its own tables at
run time. `premier-compte.php` creates the first admin (only when `crm_users` is empty) and
prints a random password.

## 2. API configuration

`api/config.php` reads these environment variables (with local-dev fallbacks):

| Var            | Default           | Purpose                                     |
| -------------- | ----------------- | ------------------------------------------- |
| `DB_HOST`      | `127.0.0.1`       | MySQL host                                  |
| `DB_PORT`      | `3306`            |                                             |
| `DB_NAME`      | `atelier_candidat`|                                             |
| `DB_USER`      | `root`            |                                             |
| `DB_PASS`      | *(empty)*         |                                             |
| `CORS_ORIGINS` | `http://localhost:5173` | dev only; same-origin in prod         |
| `DEMO_MODE`    | `1`               | `1` auto-logs candidate #1 (no login screen). Set `0` to require auth. |

Set them via Apache (`SetEnv DB_USER …`), php-fpm pool config, or the system env.

## 3. Front end

```bash
cd web
npm install
npm run build      # → outputs the deployable SPA to ../public
```

For local development with hot reload (proxies `/api` to the PHP server on :8899):

```bash
# terminal 1 — PHP API
cd api && DB_USER=root php -S 127.0.0.1:8899 index.php
# terminal 2 — Vite dev server (http://localhost:5173)
cd web && npm run dev
```

## 4. Deploy (single document root)

Point your Apache/Nginx **document root at `app/public/`** and place the API under it:

```
<docroot>/            ← contents of app/public/ (index.html, assets/, fonts/, img/)
<docroot>/api/        ← contents of app/api/
```

- Apache: `mod_rewrite` must be enabled; `api/.htaccess` routes `/api/*` and the SPA is
  served statically. Add a fallback so client routes return `index.html` (the app is a
  single URL, so this is optional here).
- The front end calls the API at the absolute path `/api` (override with the
  `VITE_API_BASE` build-time env var if you mount it elsewhere).

The app is fully self-hosted: Gotham fonts and product imagery are served from your
server (no external CDNs, no third-party requests).

## Notes

- **Photos** in the opportunities carousel are placeholders ("Glissez une photo"); wiring
  real uploads would need a small `POST /api/opportunities/{id}/photo` endpoint + storage.
- **Fonts**: Gotham is a licensed family shipped with the design bundle; ensure your
  licence covers self-hosting before going to production.
- **Auth**: `DEMO_MODE=1` skips login for the demo. For real candidates, add a login form
  that sets `$_SESSION['candidate_id']` (candidates + bcrypt hashes are already in the DB).
