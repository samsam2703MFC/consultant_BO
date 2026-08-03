# L'Atelier By — Organisation de la base de données

*Doc de référence — 30 juillet 2026*

## 1. Une seule base pour les trois applications

Tout vit dans **une seule base MySQL : `atelierby_db`** (encodage `utf8mb4`), sur le serveur 185.180.206.46. Il n'y a pas une base par application : chaque application a son **préfixe de tables**, ce qui permet de croiser les données sans duplication.

| Préfixe | Application | Rôle |
|---|---|---|
| `fl_*` | **Franchise Landing** (`/franchise-landing/`) | Page publique : formulaire, carrousels |
| `crm_*` | **CRM Suivi Candidat** (`/crm/`) | Back office : consultants, parcours, documents, e-mails |
| `cd_*` | **Espace Candidat** (`/espace-candidat/`) | Portail du candidat + données partagées (emplacements) |

> À noter : `app/db/schema.sql` crée une base `atelier_candidat` — c'est la version **développement local** uniquement. En production, tous les imports se font dans `atelierby_db`.

**Le déploiement GitHub ne touche jamais la base.** Le workflow ne copie que le code ; toute modification de schéma passe par un import manuel dans phpMyAdmin (fichiers `.sql` du dépôt, voir §6).

---

## 2. `fl_*` — la page franchise (3 tables)

| Table | Contenu |
|---|---|
| `fl_leads` | Chaque envoi du formulaire de contact : nom, e-mail, téléphone, message, `zone` (emplacement choisi ou « En attente »), `zone_wish` (commune libre). **Trace brute jamais effacée** — c'est la sauvegarde de secours des candidatures. |
| `fl_photos` | Carrousel « En images » : chemin de l'image, légendes FR/NL, ordre, visibilité. Géré dans CRM → Paramètres. |
| `fl_videos` | Carrousel « En vidéo » : lien (YouTube/Vimeo/.mp4, vide = « Bientôt »), légendes FR/NL, ordre, visibilité. **Toujours entre 1 et 5 lignes** (règle appliquée par l'API). Géré dans CRM → Paramètres. |

Principe : **zéro hard code** — tout le contenu éditable de la landing vient de ces tables.

## 3. `crm_*` — le back office (18 tables)

**Parcours & candidats** (cœur du CRM) :
| Table | Contenu |
|---|---|
| `crm_stages` | Les étapes du parcours (nom, ordre, blocante ou non, e-mail d'étape, RDV associé) |
| `crm_stage_docs` | Documents requis par étape |
| `crm_candidates` | Les fiches candidats (nom, e-mail, zone, étape courante `stage_idx`, clôture… + saisie manuelle : `first_name`, `last_name`, `phone`, `lead_status`, `source`, `campaign_id`, `is_manual`, `notes_text`, `created_by`) |
| `crm_campaigns` | Campagnes marketing (nom, type, plateforme/source, dates, coût publicitaire `spend`) — reliées aux candidats manuels via `campaign_id` |
| `crm_notes` | Notes par candidat (privées ou visibles) |
| `crm_candidate_docs` | Documents reçus par candidat et par étape |
| `crm_zones` | Liste de zones du CRM (disponible / boutique / ciblée) |

**Accès & sécurité** :
| Table | Contenu |
|---|---|
| `crm_users` | Comptes consultants (bcrypt, rôle admin/consultant, actif ou révoqué) |
| `crm_login_log` | Journal de chaque connexion, échec, déconnexion (IP, navigateur) |

**Documents & publipostage** (modules 1, 3, 4) :
| Table | Contenu |
|---|---|
| `crm_doc_types` | Catégories (DIP, contrat, bail…) |
| `crm_doc_templates` | Modèles de documents avec variables |
| `crm_doc_variables` | Variables de chaque modèle |
| `crm_documents` | Documents générés ou téléversés (+ analyse IA : synthèse, champs, alertes) |
| `crm_template_files` | Annexes PDF fixes d'un modèle |
| `crm_stage_files` | Annexes PDF fixes envoyées avec l'e-mail d'une étape |

**Rendez-vous, messagerie, réglages** (modules 5, 6) :
| Table | Contenu |
|---|---|
| `crm_appointments` | RDV (dates, lieu, statut, synchronisation Google Calendar) |
| `crm_messages` | Journal des e-mails envoyés/reçus (SMTP/IMAP) et notes |
| `crm_settings` | **Clé/valeur** : SMTP, IMAP, clé API IA, modèles d'e-mails automatiques (accusé « 48 heures »…), etc. |
| `crm_push_subs` | Abonnements aux notifications navigateur (Web Push) |

## 4. `cd_*` — le portail candidat (14 tables)

| Table | Contenu |
|---|---|
| `cd_candidates` | **Comptes de connexion** au portail (e-mail unique + mot de passe bcrypt, niveau 1/2, progression) |
| `cd_journey_steps` / `cd_candidate_steps` | Les 8 étapes du parcours affichées + personnalisation par candidat |
| `cd_badges` / `cd_candidate_badges` | La collection de 9 badges + ceux gagnés |
| `cd_videos` / `cd_video_progress` | Vidéothèque du portail + progression de visionnage |
| `cd_documents` | Documents à lire/signer côté candidat (brochure, DIP…) |
| `cd_locations` | Épingles de la carte du **portail** (boutiques, zones) |
| `cd_opportunities` | ⭐ **Table partagée** — voir §5 |
| `cd_investors` | Partenaires investisseurs anonymisés |
| `cd_agenda_slots` / `cd_appointments` | Créneaux réservables + RDV pris depuis le portail |
| `cd_applications` | Formulaire de candidature détaillé (apport, expérience, motivation) |

## 5. Comment les trois applications se parlent

### La clé de liaison : **l'adresse e-mail**

Quand quelqu'un envoie le formulaire de la page franchise, l'API crée **trois enregistrements d'un coup** :

```
Formulaire landing
   │
   ├─► fl_leads          (trace brute, horodatée)
   ├─► cd_candidates     (compte portail auto-créé, Niveau 1)
   └─► crm_candidates    (fiche CRM à l'étape « Dossier reçu »)
```

Le même e-mail dans les trois tables permet de retrouver le candidat partout : `fl_leads.email` ↔ `cd_candidates.email` (UNIQUE) ↔ `crm_candidates.email` (indexé).

### La table pivot : `cd_opportunities` (une seule table, trois usages)

Conformément au principe « pas de table en plus », les emplacements servent aux trois fronts avec des colonnes-drapeaux :

| Colonne | Utilisée par | Effet |
|---|---|---|
| `kind`, `archived`, `photo`, `revenue`… | Portail candidat | Carrousel « Opportunités d'ouverture » |
| `on_landing` | Page franchise | Apparaît dans la liste déroulante « Emplacement souhaité » du formulaire (case « Sur le site » dans CRM → Emplacements) |
| `lat`, `lng` | Page franchise | Épingle sur la carte OpenStreetMap (champs Latitude/Longitude dans CRM → Emplacements) |

La page franchise n'affiche que les emplacements `kind='avail'` + `on_landing=1` + non archivés ; la carte n'affiche que ceux qui ont des coordonnées.

### ⚠️ Particularité du CRM : le cycle « /state »

Les tables du cœur du CRM (`crm_stages`, `crm_candidates`, `crm_notes`, `crm_candidate_docs`) sont **réécrites en bloc à chaque sauvegarde** de l'interface. Deux conséquences :

- les `id` de `crm_candidates` **changent à chaque sauvegarde** — c'est pourquoi les modules documents/RDV/messagerie référencent le prospect **par son nom** (colonne `prospect`), pas par id ;
- un garde-fou préserve les candidats créés en base entre-temps (ex. arrivés du formulaire pendant qu'un consultant travaillait), et un état incomplet est refusé (protection anti-écrasement).

Les tables des modules (documents, RDV, messagerie, réglages, `fl_*`, `cd_*`) sont **indépendantes** de ce cycle : rien ne les efface.

---

## 6. Les fichiers SQL du dépôt — qui fait quoi

**Installation initiale** (⚠️ destructifs : DROP + recréation + données de démo) :
| Fichier | Crée |
|---|---|
| `app/deploy/atelierby_db.sql` | Les 14 tables `cd_*` + seed (persona Thomas Lambert, 7 emplacements) |
| `app/crm/db/crm_schema.sql` | Les 18 tables `crm_*` + seed (8 étapes, comptes consultants) |
| `app/franchise/db/fl_schema.sql` | Les 3 tables `fl_*` (non destructif : `IF NOT EXISTS`) |

**Migrations incrémentales** (✅ rejouables sans risque, compatibles MySQL 8 **et** MariaDB) :
| Fichier | Ajoute |
|---|---|
| `app/db/integration.sql` | La liaison par e-mail entre les trois apps |
| `app/db/landing-zones.sql` | `on_landing` sur les emplacements + `zone`/`zone_wish` sur les leads |
| `app/db/landing-photos.sql` | Table `fl_photos` + les 6 diapositives de départ |
| `app/db/landing-videos.sql` | Table `fl_videos` + les 3 cartes de départ |
| `app/db/landing-map.sql` | `lat`/`lng` sur les emplacements + coordonnées des 7 emplacements seed |

`app/crm/db/migrations/001…008` : historique des modules CRM (déjà intégré dans `crm_schema.sql` pour une installation neuve). La migration `008_manual_candidates_campaigns.sql` (table `crm_campaigns` + colonnes candidat manuel) est **auto-appliquée par l'API** au premier appel — aucune étape phpMyAdmin nécessaire, le fichier reste fourni pour appliquer/tracer la migration à la main. `app/db/schema.sql` : version dev local (base `atelier_candidat`).

**Procédure d'import** : phpMyAdmin → sélectionner `atelierby_db` → onglet Importer → choisir le fichier. En ligne de commande, toujours préciser `--default-character-set=utf8mb4` (le client MariaDB est en latin1 par défaut, ce qui corromprait les accents).

## 7. Ce qui ne vit PAS en base

Les **fichiers** (photos d'emplacements, images du carrousel, PDF téléversés, annexes) sont stockés sur le disque du serveur sous `/crm/uploads/…` — la base ne garde que le **chemin** (colonnes `photo`, `src`, `file_path`). Le déploiement exclut ce dossier : rien n'est écrasé lors d'une mise à jour du code.

---

### Vue d'ensemble

```mermaid
flowchart LR
  subgraph LANDING["🌐 Franchise Landing"]
    FL[fl_leads<br/>fl_photos · fl_videos]
  end
  subgraph CRM["🗂 CRM (back office)"]
    CC[crm_candidates<br/>crm_stages · notes · docs]
    CS[crm_settings<br/>documents · RDV · messagerie]
  end
  subgraph PORTAIL["👤 Espace Candidat"]
    CD[cd_candidates<br/>parcours · badges · vidéos]
  end
  OPP[(cd_opportunities<br/>emplacements partagés<br/>kind · on_landing · lat/lng)]

  FL -- "e-mail" --> CC
  FL -- "e-mail" --> CD
  CC -- "e-mail" --> CD
  OPP --> LANDING
  OPP --> CRM
  OPP --> PORTAIL
```

*36 tables au total : 3 `fl_*` + 19 `crm_*` + 14 `cd_*`, dans l'unique base `atelierby_db`.*
