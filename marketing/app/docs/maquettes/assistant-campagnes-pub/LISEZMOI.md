# Maquette — Créer et copier une campagne publicitaire, avec le Community manager (01/01/2027)

**Statut : rien n'est codé.** Maquette à valider avant d'écrire une ligne.

Demande de Sam, le 01/01/2027 : « Donne-moi les options possibles dans le module marketing. Dans le module
marketing, recrée-moi ou adapte-moi les 3 options possibles avec un assistant, si possible un assistant AI qui
m'aiderait à soit copier, soit créer, faire un système complet pour que je puisse créer moi-même pour les magasins
et pour la marque les campagnes publicitaires. »

| Écran | Ce qu'il montre |
| --- | --- |
| `1-avant-publicites.png` | **Écran réel**, « Publicités Meta ». Les campagnes de l'agence récupérées chez Meta, en złotys, chacune avec « Compte publicitaire impayé chez Meta ». Aucune ne se duplique : on peut seulement la mettre en pause, la relancer, l'arrêter, changer son budget. |
| `2-avant-assistant.png` | **Écran réel**, « Nouvelle publicité », étape 1. En bas, « Repartir d'une pub existante » → **« Aucune pub créée ici »**, grisé : la liste écarte les campagnes de l'agence (`a.origin !== 'meta' && a.spec`, `NouvellePub.tsx:1075`). |
| `3-apres-trois-options.png` | **Maquette** : l'entrée de l'assistant. D'abord **pour qui** — un magasin, plusieurs, ou la marque sur le compte réseau. Puis **trois chemins** : reprendre, copier telle quelle, ou partir d'une idée avec le Community manager. |
| `4-apres-reprendre.png` | **Maquette** : « Reprendre une campagne ». Celles de l'agence y entrent. Chaque ligne dit **ce qui se reprend** et, en rouge, ce que Meta ne rend pas. Dessous, le détail de ce que l'assistant récupère de PROMO_WEBSHOP. |
| `5-apres-community-manager.png` | **Maquette** : le Community manager (MET-26) pose **une question à la fois**, comme il le fait déjà pour la publication FB/IG. À droite, la campagne qui se dessine. Il atterrit à l'étape 6 « Vérifier et publier ». |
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
  sujet « galette des rois » ; les lignes « ce qui se reprend » — il faudra une sonde de plus pour savoir, campagne
  par campagne, ce que Meta rend vraiment de son ciblage.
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

## Les choix à faire

1. **Quel agent parle.**
   - A. *(maquette)* **Community manager (MET-26)** — c'est lui qui tient déjà Facebook dans ce module.
   - B. **Spécialiste marketing (MET-22)** — promotions, bundles, fidélité ; plus proche du sujet « promo produit ».
2. **Ce que devient « copier telle quelle ».**
   - A. *(maquette)* Un bouton **Dupliquer** sur une campagne récupérée de Meta : copie fidèle, en pause, mais elle
     revient comme une campagne importée — hors des contrôles du module et du Retour sur campagne.
   - B. Pas de copie native : tout passe par « Reprendre », donc par les contrôles.
   - C. Les deux, la copie fidèle servant de secours quand la structure de l'agence ne se transpose pas.
3. **Jusqu'où va l'agent.**
   - A. *(maquette)* Il **remplit l'assistant** et s'arrête à l'étape 6 : rien ne part sans vous.
   - B. Il peut aussi **créer la campagne en pause** chez Meta, à vous de la réveiller.
4. **Les montants.**
   - A. *(maquette)* Tout en **złotys**, la devise du compte, sans conversion.
   - B. Afficher aussi un équivalent en euros, avec un taux que vous fixez dans Paramètres.
5. **Qui a le droit de lancer une campagne.**
   - A. *(maquette)* Le **siège seul**.
   - B. Le siège, et le **magasin dans un plafond mensuel** — c'est la question déjà posée par la maquette
     `trooper-budget-pub` du 04/12/2026, restée ouverte.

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
