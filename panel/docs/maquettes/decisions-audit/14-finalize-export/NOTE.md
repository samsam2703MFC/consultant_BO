# 14 · Réclamation produit : ne plus appeler finalize-export (part 6, D13)

**Fait le 04/12/2026 : plus de `finalize-export` pour un produit** (`panel/src/reclamations_magasin.php:726`, `rcAnnexer`).
Le panel et la spécification le disent clairement. Rien ne change à l'écran : `apres.png` montre les requêtes.

**Question** : une réclamation PRODUIT envoie toujours `POST /material-complaints/{id}/finalize-export` après ses pièces
(`reclamations_magasin.php:631` puis `rcAnnexer`). Faut-il le garder ?

**Panel TF Buddy** (`repositories/Material/Complaint/MaterialComplaintRepository.php`) : `insert` (produit, l. 55-80) crée la
réclamation puis envoie les pièces, **jamais** `finalize-export`. `insertNonProduct` et `retryNonProduct` (hors produit,
l. 83-120) l'appellent après les pièces.
**Spécification de test** : « Requires token shop and matching NON_PRODUCT complaint. Finalization queues export and prevents
later attachment changes. » Sinon, 400 `COMPLAINT_EXPORT_FINALIZATION_NOT_ALLOWED`. Le Swagger d'atelierby n'a pas de contrat.

**Options** : garder l'appel, ou le retirer pour un produit, comme le panel.
**Recommandation : le retirer.** Pour un produit, l'appel est au mieux refusé (400), au pire il fige les pièces jointes. Sa
réponse n'est lue nulle part pour un produit.

**Code** :
- `rcAnnexer` ne finalise plus qu'une réclamation hors produit dont une pièce est passée (`$horsProduit && $n > 0`).
- Le chemin hors produit (`achats.php:1890, 1911`) ne change pas.
- La relance des photos d'un produit (`wr_reclamation_annexes`, `:822`) ne finalise plus non plus.
- Tests, `consultant/bin/tests_reclamations.php:287-305` : un produit, aucun finalize ; un hors produit avec une pièce, un
  seul ; sans pièce, aucun (63 ok).

**Incertain** : rien n'a pu être essayé sur TF Buddy (c'est une écriture). On ne sait pas si l'export d'une réclamation produit
avec `contains_attachments` = 1 attend autre chose ; la spécification dit qu'il suit l'intégration active et les pièces.
