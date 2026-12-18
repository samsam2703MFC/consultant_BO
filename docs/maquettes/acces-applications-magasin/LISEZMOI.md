# Les applications des magasins derrière la connexion du magasin (maquette du 18/12/2026)

Demande de Sam (18/12/2026) : brancher les autres applications des franchisés sur la connexion du magasin
(téléphone, PIN, code SMS, 24 h), la même que le dashboard (`docs/maquettes/acces-dashboard-magasin`).
Proposition, rien n'est codé.

- `avant-1-pilotage-note-appareils.png` : Accès & usage aujourd'hui, une note liste les adresses des appareils.
- `apres-1-pilotage-applications.png` : le bloc « Les applications des magasins » la remplace. Il range chaque application
  en trois groupes : connexion du magasin, appareils du magasin (ouverts) et liens personnels (inchangés). En rouge : ce qui change.
- `apres-2-lien-du-courriel.png` : le lien d'un courriel (suivi des visites, audit des fournisseurs) quand la connexion
  est exigée. Il demande la connexion du magasin, puis rouvre la page.

Case « Exiger la connexion » décochée : rien ne change. Corrigé au passage : avec la case cochée, la caisse, la production
et la tablette d'autocontrôle se seraient bloquées, parce qu'elles lisent `/stores` et `/autocontrole/…`, deux adresses
absentes de la liste des appareils.

Captures : `apres.html` (`body[data-e="1|2"]`), photographiée avec Playwright.
