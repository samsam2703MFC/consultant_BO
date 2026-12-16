# Médiathèque : les photos liées aux campagnes, aux promotions et aux gammes (maquette, 12/12/2026)

Sam : « il faut aussi avoir accès à la médiathèque et aux tags qui relient les photos aux campagnes et autres (mets ça en
place dans le Marketing) ». Capture : `apres.png` (`node capturer.cjs`). Rien n'est codé avant la validation.

## Aujourd'hui (relevé du code)

- La Médiathèque du Marketing (vue réseau, BRAND_ADMIN) lit `mar_media` / `mar_media_tag`, avec une copie de la
  médiathèque de TF Buddy relue toutes les dix minutes (`MediaTfbService::mirrorIfStale`). Une fiche rangée chez TF Buddy
  est en lecture seule ici (409).
- Étiquettes : moment, usage, produit, saison, libre (les `tag_ids` de TF Buddy). Aucun lien d'une photo à une campagne,
  une promotion ou une gamme ; une campagne ne garde que l'adresse de son image (`image_url`).
- Les posts (`api/social/src/mediateka.php`) choisissent la photo par produit seulement.

## Proposé

1. Trois liens de plus sur une photo : campagne du Marketing, promotion de TF Buddy, gamme ; un filtre « Liée à » dans la
   Médiathèque ; la fiche les montre et dit qui utilise la photo.
2. Une campagne montre ses photos ; son visuel se choisit parmi elles d'abord ; une photo choisie ailleurs y est liée.
3. La photo d'un post : celle liée à sa promotion, puis à la campagne en cours, puis celle du produit, puis le webshop.
4. Les liens sont des étiquettes de TF Buddy (« Campagne · … », « Promotion · n° … », « Gamme · … »), écrites par le
   compte admin du Marketing ; délier retire l'étiquette, rien n'est supprimé.

## À décider

1. Étiquettes de TF Buddy (proposé) ou liens gardés au Marketing seulement ?
2. Campagnes, promotions, gammes : faut-il aussi les événements ou les boutiques ?
3. Fiches de TF Buddy modifiables d'ici pour leurs liens et étiquettes (proposé) ?
4. Réseau seul (proposé) ?
