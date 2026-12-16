# Mon catalogue · les pages libres, « Passer à 14 pages » et le vrai résultat du retrait

16/12/2026. Sam : « j'avais déjà enregistré en 14 pages après suppression mais il a pas enregistré », puis « Maquette avec
la reco ». Le catalogue : « Fêtes de fin d'année » d'Atelier by Berlo - Corbais (catalogue 18).

## Ce qui s'est passé (relu en ligne, transaction annulée, rien d'enregistré)

Sonde `marketing/app/api/bin/sonde-retrait-pages.php --id=18` (`.github/workflows/sonde-retrait-pages.yml`, run 49914064194) :

- Le catalogue a 16 pages, **calculées** (pas fixées). Pages 11 et 14 libres : la 11 met la présentation d'Épiphanie à
  gauche (page paire), la 14 complète le nombre pair.
- **« Passer à 14 pages »** (Validation) envoie `{ pageCount: 14 }`. Le Marketing ignore un nombre de pages envoyé quand il
  est calculé (`CatalogueService::update`, `if ($auto) $pageCount = $pageCountBefore;`) : 16 → 16, sans erreur, sans message.
- Retirer la présentation d'Épiphanie et la page libre 11 : 16 → 14, Épiphanie garde sa page (relu).
- La barre du retrait annonce toujours « N → N − 2 » ; le Marketing recompose les pages libres (Halle, relu plus tôt :
  deux pages de part et d'autre d'une présentation, 14 → 14 et 2 pages libres de plus, une présentation laissée seule).

## La maquette

`avant-apres.png` (de `avant-apres.html`) ; `avant-validation.png` est la capture de Sam.

1. **Validation** : un seul point « 2 pages libres : 11 et 14 », qui dit pourquoi ; « Passer à 14 pages › » ouvre la mise
   en page avec la paire qui y mène déjà choisie (ici la page libre 11 et la présentation d'Épiphanie). Pas de paire
   possible : pas de bouton.
2. **La barre du retrait** dit le résultat calculé par le Marketing (un aperçu, rien d'enregistré) : le vrai nombre de
   pages, les pages libres qui restent ou s'ajoutent, et la gamme qui perd sa présentation. Si le catalogue ne raccourcit
   pas, elle le dit et propose « Retirer quand même ».
3. **Une gamme sans page perd sa présentation** (elle passe dans `gammesSansPresentation`).

Le cas 2 « après » (p. 3 et p. 13 : 16 → 12, 1 page libre en p. 10) est calculé selon la règle de rangement, pas relu en
ligne : l'aperçu du serveur le dira.

## À décider

| | Question | Reco |
|---|---|---|
| 1 | « Passer à 14 pages » ouvre la mise en page avec la paire qui y mène | oui |
| 2 | Une gamme sans page perd sa présentation | oui |
| 3 | Le même geste (aperçu, phrases) dans l'assistant du Marketing | oui |
