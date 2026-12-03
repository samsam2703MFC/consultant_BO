# Mon marketing · Campagnes locales et Mon catalogue · Supports marketing — module 10 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; les captures du code tiennent
lieu de maquette).

Repris du panel TF Buddy (dépôt ThaiZu/tfb-panel) : « Campagnes » de la franchise (`views/franchise-campaign/*`,
`public/assets/js/franchise-campaign*.js`, l'assistant `builder` et ses dix étapes, les libellés de
`resources/lang/page/fr/franchise_campaign.json`) et « Supports marketing » (`marketing-materials`). Serveur :
`panel/src/campagnes_tfb.php` ; écran : `panel/public/dashboard/campagnes.js` + `.css`, branché dans `dashboard.js` :
deux onglets dans Mon marketing (`?mk=campagnes`, à côté de la note de campagne) et deux dans Mon catalogue
(`?ct=supports`, à côté du catalogue).

| Écran | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| **Campagnes locales** · liste | `GET /franchise/campaigns` | les campagnes du réseau et celles du magasin (les siennes d'abord), filtrées par statut, public, portée et recherchées ; « Nouvelle campagne locale » |
| · fiche | `GET /franchise/campaigns/{id}` + `…/builder` | le cadrage, le suivi (budget, alloué, dépensé, classement des boutiques, entonnoir, leads), le brief en lecture |
| · assistant | `POST /franchise/campaigns`, `…/analysis`, `…/{id}/images` | les étapes de l'assistant, chaque champ de la définition de TF Buddy, l'analyse des ventes et les objectifs proposés, la photo, l'aperçu des visuels ; enregistrer à chaque étape (brouillon), puis publier |
| **Supports marketing** | `GET /shops/{s}/marketing-materials`, `/marketing-material-types` | les supports du siège : type, recherche, visible / à venir / expiré, « Ouvrir » |

## Tranché (03/12/2026, « fais tout »)

1. **Pas d'entrée nouvelle au rail** : les campagnes sont un onglet de Mon marketing, les supports un onglet de Mon
   catalogue, comme le plan du transfert le prévoit.
2. **Les campagnes avec le compte TF Buddy du magasin seul** ; sans lui, l'écran demande de le connecter et rien ne part.
   Les supports se lisent avec le compte du magasin s'il est là, sinon avec celui du cockpit (lecture seule) ; un 404
   de TF Buddy veut dire « aucun support ».
3. **Une campagne du réseau ne s'écrit jamais** : le serveur relit la campagne avant chaque écriture (et avant une photo)
   et refuse (403) si elle n'est pas au magasin. La version lue part avec l'écriture ; un 409 de TF Buddy est dit
   « modifiée entre-temps, relisez ».
4. **L'assistant suit la définition de TF Buddy** (`builder`) : étapes, champs, types, bornes, options et références ; les
   libellés sont ceux du panel en français. Le brief envoyé ne garde que les champs de la définition (et les colonnes
   connues des lignes). Les règles du panel sont reprises : choisir un produit remplit libellé, prix, marge et catégorie ;
   la remise ne peut dépasser la marge ; ôter un produit ôte ses objectifs ; « Particuliers » vide les clés de leads ;
   la boutique est toujours le magasin (le champ est caché).
5. **Le CRM des campagnes est retiré** : `create_crm_leads` est caché, la génération de leads n'est pas reprise.
6. **Listes blanches** : les références (boutiques, produits, catégories, secteurs, clients) ne rendent que id, libellé,
   boutique, secteur, catégorie, prix de base et marge — jamais l'e-mail ni le téléphone d'un client ; un support ne rend
   que ses champs à lui, jamais les fiches des boutiques que TF Buddy y joint ; les liens et les images ne sont rendus
   qu'en https.
7. La photo : PNG, JPEG ou WebP, 7,1 Mo au plus, sur une campagne déjà enregistrée.
8. Rien au téléphone, pas de nombre au rail.

## Captures du code

`capturer-code.cjs` (le vrai dashboard, magasin 3, le module sur le banc `campagnes_sim.php`, **sociétés, adresses et
personnes fictives**) : `code-1-liste`, `code-1b-brouillons`, `code-2-fiche` (et `code-2b-fiche-page-entiere`),
`code-3-assistant-cadrage`, `code-4-analyse`, `code-5-remise-sur-marge`, `code-6-recapitulatif` (et
`code-6b-recapitulatif-page-entiere`), `code-7-enregistree`, `code-8-nouvelle-nom-manquant`, `code-9-nouvelle-offre`,
`code-10-brouillon-enregistre`, `code-11-reseau-lecture`, `code-12-supports`, `code-13-sans-compte`.

## Côté TF Buddy (pour le rapport final)

- `GET /shops/{id}/marketing-materials` ne fait que `checkAuth` : pas de contrôle du magasin, tout jeton lit les supports
  de toute boutique.
- Sa réponse joint les fiches d'autres boutiques (e-mail, téléphone, représentant) ; le dashboard ne les rend pas.
- Le CRM des campagnes (`create_crm_leads`, la génération de leads) n'est pas repris.

Tests : `php panel/bin/tests_campagnes.php`.
