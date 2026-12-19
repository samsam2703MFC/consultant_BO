# Publication Facebook et Instagram par l'agent Community manager — écarts et choix (18/12/2026)

Spec de Sam du 18/12/2026 : « Module Marketing : publication FB et IG par l'agent Community manager ». Toute publication
passe par le community manager de Troop (MET-26), qui pose les questions une par une, prépare le contenu et le soumet à
validation ; rien ne part sur Meta sans approbation. Les maquettes avant / après sont venues d'abord
(règle de Sam), sur les écrans de référence qu'il envoie (écrans 1i, 1j, 1k de « Trooper : assistant IA mobile », pages
Video Feest et Story Feest de « Écrans LED Promotions Néerlandaises »).

## Choix de Sam (18/12/2026)

1. **Tables** : réutiliser le module Social, qui publie déjà. Pas de tables `mar_post*`. Trois ajouts seulement : la
   conversation de l'agent, la validation, les relevés J+1 / J+7.
2. **Validation** : elle s'applique aux posts préparés par cet agent dans le Marketing (approuver et programmer, corriger,
   refuser ; expiration à l'heure de publication prévue). L'espace boutique ne change pas (pas de validation du réseau
   pour les franchisés, décision du 04/12/2026).
3. **Vidéo écran vers story** : rendu sur le serveur de la régie (la scène rejouée en 1080 × 1920, navigateur sans écran
   et ffmpeg), MP4 H.264 rangé à côté de la source sur OVH S3, le stockage de la régie (pas Cloudflare R2).
   **Remplacé le 18/12/2026** (Sam : « ovh n'existe pas, tout est via la médiathèque, api tfbuddy ») : le MP4 reste sur
   le serveur de la régie et le Social le verse dans la médiathèque de TF Buddy, d'où Meta le reçoit par un lien signé.
4. **Références** : les maquettes avant / après partent des écrans Claude Design, lus depuis la session par les
   artefacts de Sam (`list_artifacts`, `list_files`, `read_file`) :
   - « Trooper : assistant IA mobile », fichier `project/Trooper SaaS Maquettes.dc.html` : **1j** (questions 1/2 : type,
     source, magasin), **1k** (questions 2/2 : réseaux, quand avec le meilleur créneau, boost « passe aussi par ta
     validation », « Voir l'aperçu »), **1i** (validation : écran 640 × 384 → story 1080 × 1920 côte à côte, où, compte,
     quand, « expire dans 6 h », Approuver et programmer / Corriger / Refuser, « Refus ou expiration : rien n'est publié »).
     Style de l'application Trooper (mobile 390 px) ; ses réponses rapides sont des pilules, à redessiner en rectangles
     aux coins arrondis (règle de Sam du 04/12/2026).
   - « Écrans LED Promotions Néerlandaises » : `Video Feest 01…07` et `Story Feest 01…07` (`fetes-video.jsx`,
     `story-fetes.jsx`), le modèle de mise en page écran → story.

5. **Maquette validée** (18/12/2026, « Coder la maquette ») : `marketing/app/docs/maquettes/publication-agent-cm/`.
6. **Créer ses animations** (18/12/2026, Sam : « je dois pouvoir créer aussi mes animations », « très important ») : la
   source « Mon animation » ; l'éditeur de film de la régie (assistant vidéo de campagne, étape 6 : scènes, calques photo,
   texte, prix, entrées animées) gagne un format Story 1080 × 1920 et « Publier en story ». La story est rendue par le même
   moteur de dessin que les écrans (`signage/public/js/scenes.js`, `drawScene`). Écrans a8 et a9 de la maquette.
   Plan : `docs/superpowers/plans/2026-12-18-publication-fb-ig-agent-cm.md`.

## Ce qui existe (à réutiliser)

| Besoin de la spec | Existant |
|---|---|
| Agent | Community manager de Troop (`trooper/src/caractere.php`, `TR_ROLES`, MET-26), appelé de serveur à serveur ; au siège : `api/social/src/assistantsiege.php`, `src/views/social/CreerPostSiege.tsx`, `TrooperSiege.tsx` |
| Réponses rapides | `[[choix: a \| b]]` de Troop, rendus en boutons |
| `mar_social_account` | `mar_sa_boutique` (`page_id`, `instagram_user_id`, `ad_account_id`, `conn_facebook`, `conn_instagram`, `verifie_le`) |
| `mar_post`, `mar_post_media` | `mar_sa_content` (type, texte, magasins, réseaux, date, `campagne_id`, statut ; story, carrousel, médias dans `data`) |
| Publication page par page, pas de double envoi | `mar_sa_publication` (`UNIQUE(content_id, shop_id, canal)`, `meta_id`, `code_erreur`, `essais`), file `publish.php` chaque minute, « Relancer » |
| `mar_post_boost` | `mar_sa_pub_post` (budget montré / réel, jours, rayon, `ad_id`), pub créée après la publication (`pubposts.php`) ; plafonds Troop : 5 €/jour, 200 €/mois par magasin |
| Meilleur créneau | `recommandations.php` (90 jours) |
| Campagne liée | `mar_sa_content.campagne_id`, `GET /operations/{bo-id}/rattache` ; `mar_campaign.cm_say` / `cm_avoid` |
| Clés Meta | `erp_cles` par `api/social/src/cles.php` seul |

## Ce qui manque

- La conversation à une question à la fois, gardée et reprise à la dernière question (nouvelle table ; pas
  `mar_sa_conversation`, déjà prise par les messages privés Instagram).
- La validation : valideur (le franchiseur ou un rôle marketing qu'il désigne), échéance = heure de publication, décision,
  motif ; notification du franchisé du magasin ; refus ou expiration : rien publié, rien payé ; le boost suit la même
  décision. Aujourd'hui « Approuver » ne fait que passer le statut à `Programmé` (`CalendrierView.tsx`).
- Les points d'entrée : « Nouvelle publication » et clic sur un jour dans le calendrier marketing (`src/views/CalendarView.tsx`,
  sans action de création) ; étape « publications » de l'assistant campagne (`CampaignBuilder.tsx`, absente) ; « Publier
  en story » dans la régie.
- Les relevés enregistrés à J+1 et J+7 (aujourd'hui `GET /meta/post-stats` lit en direct, rien n'est gardé).
- Story Facebook en vidéo (`publish.php` ne fait que l'image, `/photo_stories`).
- Côté régie : une liste des vidéos actives d'un magasin (`mar_sig_media` n'a pas de magasin ; les films sont surtout
  des scènes dessinées), le rendu serveur 9:16, ffmpeg.

## Écarts avec la spec, à garder en tête

- **Événement** : à vérifier dans l'API Graph au moment du code ; à notre connaissance, la création d'un événement de
  Page par l'API est fermée depuis 2018. Si c'est confirmé, le type « événement » devient un post qui l'annonce.
- **Écrans de la régie** : UHD (3840 × 2160 ou 2160 × 3840), pas 640 × 384 ; la mise en page 9:16 se fait par scène.
- **Durée d'une story** : la limite de Meta est à lire dans l'API au moment du code ; au-delà, découpe en plusieurs stories.
- **Instagram** : le siège garde Facebook et Instagram ; l'espace boutique reste sans Instagram (règle du 17/12/2026).
- **Chemins** : l'API Social est sous `/marketing/social/api/v1/social/…` (antérieure au standard) ; les nouvelles routes
  suivent le standard autant que la cohabitation le permet, l'écart est noté au registre (`docs/API_REGISTRY.md`).
- **Agents** : seul le community manager de Troop parle (pas d'ancien assistant).
