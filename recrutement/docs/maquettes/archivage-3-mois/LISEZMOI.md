# Archiver les dossiers sans mouvement depuis 3 mois — maquette

Sam, 02/01/2027 : « fais moi un audit complet, retire les candidats qui n'ont pas bougé depuis 3 mois,
pour tous les endroits » · « les mettre en archivé ».

L'audit : `recrutement/docs/audit-candidats-immobiles-2027-01-02.md`.

## Ce que montre `maquette.png`

À gauche ce que fait le CRM aujourd'hui, à droite ce que ferait l'archivage automatique. **Les deux côtés
sont une maquette** (HTML rendu avec le vrai `styles.css` du CRM), pas une capture de l'écran en
production : la session ne peut pas ouvrir le CRM connecté. Les nombres, eux, sont les **vrais** nombres
du serveur, relevés le 02/01/2027 en lecture seule : 111 dossiers ouverts, dont 34 sans mouvement depuis
plus de trois mois (32 d'entre eux sont déjà affichés comme « Dormants »). Les noms sont inventés.

Ce qui change :

- les puces du Parcours : « En cours » 79 → 77, « Dormants » 32 → 0, « Tous » 111 → 77,
  « Arrêtés » 100 → 134 ;
- les dossiers archivés quittent la liste de travail et rejoignent « Arrêtés », avec un badge
  **« Archivé · 3 mois sans geste »** dans sa colonne fixe, distinct du rouge d'un parcours arrêté à la
  main, et un bouton « Réactiver » ;
- le bilan de « ↻ Rafraîchir » annonce le nombre de dossiers archivés.

Rien ne part au candidat, rien n'est supprimé : `crm_candidates.auto_archived` passe à 1, une note le dit
sur la fiche, et « Réactiver » le ramène dans « En cours ».

## Refaire l'image

```
cd recrutement/docs/maquettes/archivage-3-mois
node captures.js
```

Playwright et Chromium sont déjà installés dans l'environnement de session.
