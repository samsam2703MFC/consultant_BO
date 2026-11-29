# L'assistant de la semaine : le chiffre N-1 et la fourchette de budget (phase 1)

Date : 29/11/2026. Demande de Sam, sur l'assistant de la semaine de Mon équipe (étape 1, « Reprendre la semaine passée ? ») :
« reprendre n-1 + le coefficient de développement (rajouter les grosses commandes de l'année passée s'il y en a eu, pour
info) », puis « garder la semaine précédente », « le but étant vraiment d'avoir un CA et donc d'avoir une fourchette de
budget disponible, par semaine et par jour ». Maquettes : `panel/docs/maquettes/assistant-chiffre-n1/` (avant, après ;
variante A, le tableau, choisie ; « éviter les badges, c'est surchargé »).

## Pourquoi

Le but premier de Mon équipe : aider le franchisé à faire ses horaires. Aujourd'hui l'assistant mesure la semaine au
budget du mois réparti par jour (resObjectifsJours) : un chiffre posé au mois, pas ce que le magasin fait vraiment ce
jour-là. Le même jour l'an passé, porté par l'évolution récente du magasin, donne un CA par jour, et de ce CA une
fourchette d'heures disponibles.

## Ce qui est décidé

- **La base ne change pas** : « Reprendre la semaine passée » reste la première carte, chacun garde ses jours et ses heures.
- **Le CA d'un jour, dans l'assistant** = le CA du même jour l'an passé × le coefficient de développement.
  - Le même jour : 364 jours plus tôt (un lundi tombe sur un lundi). Le CA : comptoir + B2B, TTC, comme l'objectif et
    comme le CA des jours passés du planning (margin-heatmap du panel ; la copie de caisse à défaut).
  - Le coefficient (choix A de Sam) : le CA des 8 dernières semaines complètes ÷ leur N-1, sur les seules semaines qui ont
    les deux. Moins de 4 semaines comparables : 1,00, et l'écran le dit. Affiché « N-1 +6 % ».
  - Sans N-1 ce jour-là (Halle, ouvert en février 2026) : le budget du mois, comme aujourd'hui, et l'écran le dit.
- **La fourchette de budget** (choix de Sam : « N-1, de 17 % à 20 % ») : de la cible au palier rouge du réseau
  (personnelPaliers : 17 % et 20 % aujourd'hui, jamais écrits en dur) × le CA ÷ le coût moyen de l'équipe sur la semaine
  proposée. Par jour et pour la semaine, en heures (en euros au survol).
- **Les grosses commandes de l'an passé**, pour info : les tickets de 250 € TTC et plus du même jour N-1 (la copie de
  caisse), leur somme par jour ; le détail (heure, client, B2B) au survol. Rien n'est retiré du CA.
- **L'étape 1, carte « Reprendre la semaine passée »** : le tableau de la variante A remplace la rangée de vignettes.
  Quatre lignes (Heures prévues, Budget, CA (N-1 +6 %), Commandes N-1), sept jours et une colonne Semaine ; aucun badge,
  seule la couleur du texte parle : heures en vert dans la fourchette, en rouge au-dessus.
- **Le pied de l'assistant** : « CA de la semaine : 13 674 € (N-1 +6 %) · budget 148–174 h ».
- **Les étapes 3 (« Le chiffre ») et 4 (« Vérifier et créer »)** prennent ce même CA : les %, le budget à la cible, les
  heures de trop et les propositions.
- **Les temps morts** (Sam : « vérification avec les temps morts ») : les propositions de l'étape 3 retirent d'abord des
  heures dans les creux habituels du jour (ceux de la vue Jour : les 4 mêmes jours de semaine d'avant), et le disent.

## Comment

- Une lecture à part, sous l'option « Assistant de la semaine » : `GET /dashboard/equipe/semaine/chiffre?shop=&du=` →
  `{jours: [{date, dateN1, caN1, source, commandes: [{heure, montant, client, b2b}], creux}], coef: {valeur, semaines,
  ca, caN1, motif}, n1Motif, seuilCommande}`. Le N-1 et le coefficient par `shared/src/ventes_semaines.php` (vsPeriodes,
  vsLireMagasin, vsSomme) ; les commandes dans la copie de caisse (`transaction` ⨝ `client`) ; les creux par eqpTempsMorts.
- L'écran la lit avec la semaine passée ; si elle échoue, l'assistant marche comme aujourd'hui (budget du mois, sans tableau
  N-1). Le CA de l'assistant passe par une copie du planning où l'objectif des jours est remplacé : asBilan, asPropositions,
  asTrois et asQuatre ne changent pas de forme.
- La règle des propositions : à euros égaux ou non, un service dont les heures retirées tombent dans un creux habituel
  passe avant ; entre deux candidats dans un creux, le plus d'euros.

## Révision du 29/11/2026 : tout par l'API de TF Buddy

Sam : « tout est api tf buddy ». Le CA N-1 et le coefficient se lisent dans le relevé jour par jour de l'API (margin-heatmap),
sans repli sur la copie de caisse ; les grosses commandes, dans les tickets du jour (`/shops/{id}/transactions?date=`), la
société d'un client pro par `/shops/{id}/clients/{id}`. Aucune lecture de la base.

## Hors de cette phase

- **Le planning par section** (phase 2 : chaque section avec son chiffre, son budget et ses contraintes ; la production
  suit les ventes de ses catégories, le matin, « on veut vendre de jour »). Mesuré le 29/11/2026 : 30 à 42 % des ventes
  d'une semaine N-1 n'ont ni zone de production (catégorie) ni secteur (produit) ; le lien catégorie → section reste à
  régler avant.
- Le reste de Mon équipe (planning semaine, jour, mois) garde le budget du mois.
- La vidéo 02-07 (l'étape 1 filmée) est à retourner après la mise en ligne.

## Laissé au constructeur

- Le seuil des grosses commandes en constante (`EQP_GROSSE_CDE`, 250 € TTC).
- Les textes au survol, les arrondis (heures à la demi-heure, euros à l'unité).
