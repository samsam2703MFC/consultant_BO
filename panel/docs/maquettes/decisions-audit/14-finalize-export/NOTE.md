# 14 · Réclamation produit : ne plus appeler finalize-export (part 6, D13)

**Fait le 04/12/2026 : ne plus l'appeler pour un produit** (`panel/src/reclamations_magasin.php:726`, `rcAnnexer`). Le panel
et la spécification le disent tous les deux clairement. Rien ne change à l'écran : `apres.png` montre les requêtes.

**Question** : une réclamation PRODUIT envoie toujours `POST /material-complaints/{id}/finalize-export`
(`reclamations_magasin.php:627` puis `rcAnnexer`). Faut-il le garder ?

**Panel TF Buddy** (`repositories/Material/Complaint/MaterialComplaintRepository.php`) :
- `insert` (produit, l. 55-80) crée la réclamation puis envoie ses pièces, **jamais** `finalize-export` ;
- `insertNonProduct` et `retryNonProduct` (l. 83-120) l'appellent, après les pièces.

**Spécification de test** (`finalize-export`) : « Requires token shop and matching NON_PRODUCT complaint. Finalization queues
export and prevents later attachment changes. » Sinon, 400 `COMPLAINT_EXPORT_FINALIZATION_NOT_ALLOWED`. Le Swagger
d'atelierby liste la route, sans contrat.

**Options** :
- garder l'appel ;
- le retirer pour un produit, comme le panel.

**Recommandation : le retirer.** Pour un produit, l'appel est au mieux refusé (400), au pire il fige les pièces jointes. La
réponse n'est lue nulle part pour un produit.

**Code** :
- `rcAnnexer` appelle `finalize-export` seulement pour une réclamation hors produit, quand une pièce est passée
  (`$horsProduit && $n > 0`). Le chemin hors produit (`achats.php:1890, 1911`) ne change pas.
- La relance des photos d'une réclamation produit (`wr_reclamation_annexes`) ne finalise plus non plus.
- Tests : `consultant/bin/tests_reclamations.php:287-305` (produit : aucun finalize ; hors produit avec une pièce : un
  seul ; sans pièce : aucun ; 65 ok).

**Incertain** : rien n'a pu être essayé sur TF Buddy (c'est une écriture). On ne sait pas si son export d'une réclamation
produit à `contains_attachments` = 1 attend autre chose ; la spécification dit qu'il suit l'intégration active et les pièces.
