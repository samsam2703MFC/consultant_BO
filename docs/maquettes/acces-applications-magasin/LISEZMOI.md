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

## Après : le code (18/12/2026, « Valider et coder »)

- Serveur, `shared/src/acces.php` : `ACCES_MAGASIN_APPAREILS` (avec `/autocontrole/magasin`), `ACCES_APPAREILS_LECTURE`
  (`GET /stores`), `ACCES_CATALOGUE_TABLETTE` (la tablette du poste lit le catalogue avec son jeton), `accesRefusLien`
  (suivi et audit : le lien et la session du magasin du lien), `ACCES_APPLICATIONS` (la liste du Pilotage).
- Pages : la garde (`data-magasin`, `data-tablette`) sur le catalogue, le suivi et l'audit ; la page de connexion reste
  sur le volet Magasin pour elles.
- Captures du code réel : `docs/maquettes/acces-dashboard-magasin/code-8-pilotage-applications.png`. Le banc vérifie aussi
  où va chaque page (`capturer-code.cjs`, partie 9).
- Tests : `php shared/bin/tests_acces_magasin_tel.php` (partie « Les applications des magasins »).
