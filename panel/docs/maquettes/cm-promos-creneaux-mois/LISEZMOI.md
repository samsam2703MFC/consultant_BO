# Le community manager : promotions en cours, leurs créneaux, les posts du mois

Maquette du 12/12/2026. Sam : « il faut que le community manager lise les créneaux, c'est obligatoire comme données
sur les posts », « le community manager doit proposer si tu veux faire un post sur les promotions actuelles », « propose-moi
des posts sur tout le mois (que veux-tu pousser ? des promotions spécifiques, par exemple tous les jeudis ? un événement
spécial ? input pour créer le visuel) », « faire d'abord une maquette ».

Capture : `apres.png` (`node capturer.cjs`). Avant : `avant-brief.png` (le brief d'aujourd'hui).

## Aujourd'hui

- TF Buddy porte le créneau de chaque promotion (`schedule` : `day_of_week` 1 = lundi … 7, `time_from`, `time_to`).
  Le Marketing ne le lit pas : un post d'une promotion du week-end peut tomber un mardi, et le visuel ne le dit pas.
- Créneaux réels (sonde du 12/12/2026) : 5 promotions sur 92. #23 « Pistolekes en Sandwichke van de weekend » (Halle,
  samedi et dimanche, 6 h – 18 h), #12 « Croissant & Café » (Sombreffe, tous les jours 6 h – 8 h), #118 (vendredi
  6 h – 12 h, sur bon), #13 (lundi – vendredi 6 h – 18 h), #85 (tous les jours 6 h – 18 h). #119 Cannellonis & Baguette :
  aucun créneau, donc tous les jours.
- L'agent ne propose rien de lui-même ; le brief va de 1 à 3 semaines ; pas de texte libre ni d'événement.
- La date de fin du visuel n'a pas d'année (« tot 5 december » pour 2028).

## Proposé

1. **À l'ouverture**, le community manager dit les promotions qui valent aujourd'hui dans la boutique (dates et jour du
   créneau, lues dans TF Buddy) et propose : « Un post sur les promotions en cours », « Des posts pour tout le mois »,
   « Autre chose… ». À côté, le tableau des promotions en cours (quand, jusqu'au).
2. **« Tout le mois »** : une question à la fois — quoi pousser ; quelles promotions (elles gardent leurs jours) ; un
   rendez-vous fixe chaque semaine (« tous les jeudis : Cannellonis & Baguette ») ; un événement spécial (Quoi, Quand, une
   phrase facultative → le visuel) ; combien de posts par semaine. Le brief se remplit à droite, puis le calendrier du mois
   (quatre semaines), jours fermés compris.
3. **Les créneaux sont une donnée obligatoire du post** : une promotion à jours fixes ne se poste que ces jours-là ; le
   bandeau du visuel dit le créneau (« Elke zaterdag en zondag · van 6 tot 18 u ») ; les heures ne s'écrivent que si le
   créneau n'est pas la journée d'ouverture ; une date d'une autre année porte son année.
4. **L'événement** : un visuel composé à partir des trois champs du franchisé (traduits pour Halle), relu avant le post.

## Ce que cela demande

- Marketing (`api/social`) : `socPromotionNorm` garde `schedule` ; les jours proposés et le choix du jour d'un post
  respectent le créneau ; `socVaPeriode` / `SOC_VA_TEXTES` écrivent le créneau et l'année ; un brief « mois » (4 semaines,
  rendez-vous hebdomadaire, événement) ; un dessin « événement » ; les promotions en cours d'une boutique.
- Cockpit : le relais (`assistant_posts.php`, `AGP_CHAMPS`), l'ouverture du community manager, le brief (`IAB`), les tests.

## À décider

1. **Le texte de l'événement** : jusqu'ici, pas de texte libre ni d'événement dans les posts. Le franchisé écrit ici
   trois champs qui vont sur le visuel : d'accord ? (relu par le réseau comme les autres posts ; traduit pour Halle.)
2. **Les heures** : seulement quand le créneau n'est pas toute la journée (proposé), ou toujours ?
3. **L'horizon** : « tout le mois » = quatre semaines depuis lundi prochain (proposé), ou le mois civil ?
