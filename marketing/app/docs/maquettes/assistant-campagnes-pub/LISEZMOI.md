# Maquette — Créer et copier une campagne publicitaire, avec l'agent du marketing (01/01/2027)

**Statut : maquette validée et codée le 01/01/2027.** Sam a tranché : « Met 26 / créer en pause / siège ».

> **Corrigé le 01/01/2027, après le codage** : l'agent est le **Spécialiste marketing (MET‑22)**, pas le Community
> manager — « l'agent IA responsable marketing, pas le community manager. Le community manager rédige les posts et
> crée les designs suivant le design system. Le marketing décide quoi, quand et combien. » Les écrans `5-` et `6-`
> ci-dessous montrent donc le mauvais portrait et le mauvais nom ; l'avant/après de la correction est dans
> `../agent-marketing-campagnes-pub/`. Le reste de la maquette (les trois chemins, la reprise, la création en
> pause) est inchangé.

Les six écrans existent dans l'application : `NouvellePub.tsx` (l'entrée « Par quoi commencez-vous ? » et le bloc de
reprise), `PublicitesView.tsx` (le bouton de copie), `PanneauMktPub.tsx` (l'agent du marketing), et côté serveur
`api/social/src/pubreprise.php` et `api/social/src/pubagent.php`. Ce qui s'écarte de la maquette, et pourquoi, est
dit plus bas (« Corrigé le 01/01/2027, en codant »).

Demande de Sam, le 01/01/2027 : « Donne-moi les options possibles dans le module marketing. Dans le module
marketing, recrée-moi ou adapte-moi les 3 options possibles avec un assistant, si possible un assistant AI qui
m'aiderait à soit copier, soit créer, faire un système complet pour que je puisse créer moi-même pour les magasins
et pour la marque les campagnes publicitaires. »

| Écran | Ce qu'il montre |
| --- | --- |
| `1-avant-publicites.png` | **Écran réel**, « Publicités Meta ». Les campagnes de l'agence récupérées chez Meta, en złotys, chacune avec « Compte publicitaire impayé chez Meta ». Aucune ne se duplique : on peut seulement la mettre en pause, la relancer, l'arrêter, changer son budget. |
| `2-avant-assistant.png` | **Écran réel**, « Nouvelle publicité », étape 1. En bas, « Repartir d'une pub existante » → **« Aucune pub créée ici »**, grisé : la liste écarte les campagnes de l'agence (`a.origin !== 'meta' && a.spec`, `NouvellePub.tsx:1075`). |
| `3-apres-trois-options.png` | **Maquette** : l'entrée de l'assistant. D'abord **pour qui** — un magasin, plusieurs, ou la marque sur le compte réseau. Puis **trois chemins** : reprendre, copier telle quelle, ou partir d'une idée avec l'agent du marketing (libellé corrigé depuis : « avec le spécialiste marketing »). |
| `4-apres-reprendre.png` | **Maquette** : « Reprendre une campagne ». Celles de l'agence y entrent. Chaque ligne dit **ce qui se reprend** et, en rouge, ce que Meta ne rend pas. Dessous, le détail de ce que l'assistant récupère de PROMO_WEBSHOP. |
| `5-apres-community-manager.png` | **Maquette** : l'agent pose **une question à la fois**, comme le community manager le fait déjà pour la publication FB/IG. À droite, la campagne qui se dessine. Il atterrit à l'étape 6 « Vérifier et publier ». *(Portrait et nom corrigés depuis : c'est le Spécialiste marketing MET‑22 qui parle.)* |
| `6-apres-creee-en-pause.png` | **Maquette** : ce que l'agent rend. Il a créé chez Meta 1 campagne, 4 ensembles — un par magasin — et 4 publicités, **toutes en pause**. C'est le siège qui réveille. |
| `planche.png` | Avant et après, côte à côte. |

La deuxième option, « copier telle quelle », n'a pas d'écran à elle : c'est un bouton sur une ligne de la liste
des publicités, qui appelle la duplication native de Meta et rend une campagne **en pause**.

## Ce qui est vrai, et ce qui est un exemple

- **Vrai** : les écrans de l'« avant » (le Marketing servi en local, son API et l'API Social sur une base MariaDB
  montée par la recette du module — `api/social/bin/tests.php`, 1281 ok, 0 échec) ; le réseau en caisse, lu par la
  **vraie API TF Buddy** (`GET /public/shops`) : Halle, Corbais, Sombreffe, Gosselies ; les **noms et les dépenses**
  des campagnes de l'agence, lus chez Meta le 01/01/2027 (`bin/sonde_budgets_pub.php`) ; la devise du compte
  (**złotys**) ; son statut (`account_status` 3), que le module nomme déjà « impayé »
  (`SOC_COMPTE_STATUTS`, `metacampagnes.php:34`) ; le fait que l'assistant crée réellement campagne, ad set, créa et
  pub chez Meta (`socAdCreate`, `ads.php:195`).
- **Exemple** (posé pour la maquette) : les objectifs, les dates et les statuts attribués à chaque campagne de
  l'agence — la sonde n'a relevé que leur nom et leur dépense ; les montants proposés par l'agent (300 PLN) ; le
  sujet « galette des rois » ; le détail du public de PROMO_WEBSHOP.
- **Corrigé le 01/01/2027, en codant** : la maquette disait d'abord « public détaillé : non lisible ». C'était faux.
  L'import ne demande à Meta que `targeting{geo_locations}` — la zone lui suffit — mais la reprise demande le
  ciblage entier, et l'âge, le genre, les centres d'intérêt, les langues et les plateformes se reprennent vraiment.
  Ce qui reste à refaire est plus étroit : les publics enregistrés du compte de l'agence, et un dark post.
- Rien n'a été envoyé à Meta : le jeton est vide dans la configuration locale, et l'« avant » n'a fait aucun appel.

## Bon à savoir avant de choisir

- **Ce qui existe déjà et qu'on ne refait pas.** L'assistant « Nouvelle publicité » crée de vraies campagnes Meta :
  objectif ODAX, budget quotidien ou total, CBO/ABO, enchères, zone par rayon autour du magasin, centres d'intérêt,
  langues (un ad set par langue pour un magasin bilingue), variantes A/B/C, dark posts, formulaires de prospects,
  liens webshop par magasin avec UTM, répartition du budget **au prorata des ventes de la caisse sur 28 jours**, et
  les contrôles avant envoi (longueurs tronquées, version néerlandaise, lien testé en code 200, zones qui se
  chevauchent, DSA, budget minimum par ad set) plus l'estimation de diffusion de Meta.
- **La duplication existe, mais seulement entre vos pubs** : « Repartir d'une pub existante » et « Dupliquer pour
  {magasin} ». Elles ont besoin du `spec` de l'assistant ; une campagne de l'agence n'en a pas.
- **Magasins et marque** sont déjà deux chemins distincts dans le code (`account: 'boutique' | 'reseau'`) : un jeu
  complet par compte de boutique, ou une campagne sur le compte réseau avec un ad set par magasin.
- **Le compte est impayé.** Tant qu'il ne l'est plus, tout ce qui sera créé ou copié restera sans diffusion.
- **Le patron de l'agent existe** : `cmpublication.php` et `PanneauCm.tsx` font déjà « une question à la fois,
  déterministe, reprenable ». L'agent pour la pub s'y branche plutôt que d'inventer un mécanisme.

## Les choix, tranchés le 01/01/2027

| | Décision | Ce que ça veut dire |
| --- | --- | --- |
| **Quel agent parle** | **Spécialiste marketing, MET-22** (corrigé le 01/01/2027 ; « Met 26 » visait le poste marketing) | Même façon d'écrire et même mécanique de questions que le community manager, son portrait à lui. Le community manager garde les posts, les designs et le visuel de l'étape 4. |
| **Jusqu'où il va** | **Il crée la campagne en pause chez Meta** | Il ne s'arrête pas à l'étape 6 : il passe les contrôles, puis crée campagne, ensembles et publicités avec `status: PAUSED`. Le siège réveille. |
| **Qui a le droit** | **Le siège seul** | Pas de création depuis l'espace boutique ; la question du budget par magasin (`trooper-budget-pub`, 04/12/2026) reste fermée pour ce lot. |
| **La copie fidèle** | **Gardée** (non tranché, défaut) | Sam a demandé « les 3 options » : la duplication native Meta reste la deuxième. À dire s'il préfère s'en passer. |
| **Les montants** | **Złotys seuls** (non tranché, défaut) | La devise du compte, sans conversion — un taux inventé fausserait le total. À dire s'il veut un équivalent en euros avec son taux. |

Ce que « créer en pause » implique, et qui est déjà vrai dans le code : `socAdCreate` prend déjà
`'status' => $w['status'] ?? 'PAUSED'` — créer en pause est le défaut, pas une exception. L'agent n'ajoute donc
pas un pouvoir nouveau : il remplit le même `spec` et appelle le même chemin.

## Refaire les images

```bash
# base de test (une fois)
service mariadb start
mariadb -uroot -proot -e "CREATE DATABASE social_test CHARACTER SET utf8mb4"
cd marketing/app/api/social && SOCIAL_TEST_DSN='mysql:host=127.0.0.1;dbname=social_test' \
  SOCIAL_TEST_USER=root SOCIAL_TEST_PASS=root php bin/tests.php

# les trois serveurs
cd marketing/app && MAR_DEV_AUTH=1 MAR_DB_NAME=marketing_test … php -S 127.0.0.1:8000 -t api/public &
cd marketing/app/api/social && COCKPIT_DB_NAME=social_test … php -S 127.0.0.1:8090 -t public &
cd marketing/app && npx vite --port 5173 &

cd marketing/app/docs/maquettes/assistant-campagnes-pub
node capturer.cjs avant | apres | planche | tout
```

Le balisage des écrans « après » est dans `mk.cjs` ; il se pose dans la vraie page, donc le rail, l'en-tête et le
fil des étapes sont ceux du module, pas un dessin.
