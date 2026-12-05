# « ↻ Relire » relit tout l'Opérationnel, photos comprises

## Demande

Sam, 05/12/2026, devant la ligne « 0 photo · 16 notées … · panel : connexion API refusée (HTTP 401) » du contrôle
qualité de l'Opérationnel : « rajouter un bouton refresh ou dans le refresh du dashboard faire un reload de tout le
dashboard, de toutes les sections de l'opérationnel », puis « parfait qu'il relise les photos aussi ».

## Pourquoi

Le bouton « ↻ Relire » existe, mais il ne relit pas tout :

- sur l'Opérationnel, les photos du contrôle qualité ne se relisent qu'au quart d'heure (`opCharger`) ;
- onze lectures passent par une réponse que le serveur garde de 90 secondes à 10 minutes (`_cache`, `rcServi`) ;
- les autres pages gardent en mémoire ce qu'elles ont lu : seul F5 les relit.

## But, et ce qui n'en fait pas partie

- But : un clic relit tous les blocs de l'Opérationnel, photos comprises, sans la réponse gardée, et les autres pages
  se relisent à leur ouverture.
- Hors sujet : le compte consultant refusé par TF Buddy. Tant qu'il l'est, les photos du panel ne reviennent pas.
- À ne pas faire : vider l'écran pendant la relecture ; alourdir la relecture automatique des deux minutes.

## Approches

1. **Un second bouton « Tout relire »** à côté du premier. Écarté : deux boutons pour le même geste, et un écran plus
   chargé.
2. **Recharger la page entière** (comme F5). Écarté : l'écran se vide, les saisies en cours se perdent, les scripts se
   retéléchargent.
3. **Le même bouton relit tout** (choisi par Sam : « parfait qu'il relise les photos aussi »). Rien ne change à l'écran.

## Conception (un seul fichier : `panel/public/dashboard/dashboard.js`)

- `relireTout()` remplace le geste de `[data-recharger]`. Une fois par minute au plus, la relecture est complète ; un
  clic plus tôt relit comme aujourd'hui.
- Relecture complète : chaque lecture de la page ouverte part avec `rafraichir=1` (`avecNeuf`), que le serveur connaît
  déjà (routeur `routeGardee`, `ep_exploitation_jour`). Sauf les longues séries : les 30 mois de ventes, les mois de la
  frise, les seuils, la note Google (`NEUF_SAUF`).
- Photos : `opCharger` appelle `cqRelire()` (liens neufs, une fois par minute au plus) pendant une relecture complète.
- Autres pages : ce qui est en mémoire (`S.aux`, `S.res`, `S.st`) est marqué « à relire » (`S.vieux`). Les chiffres
  restent affichés ; la page les relit une fois à son ouverture, par la voie ordinaire.
- Les modules qui lisent eux-mêmes (Commandes, Clients, Achats…) gardent leur « Relire » propre, inchangé.
- La relecture automatique (deux minutes) ne change pas. Rien ne change au serveur.

## Vérification

- Mesures avant / après sur le vrai code, devant un serveur simulé : `panel/docs/maquettes/relire-tout/` (planche,
  `mesurer.cjs`, `autres-pages.cjs`, `prototype.diff`).
- À ajouter avec le code : un test de source dans `panel/bin/` (le bouton appelle `relireTout`, `opCharger` relit les
  photos en relecture complète, la relecture automatique n'y passe pas).

## Laissé à qui code

Le nom des variables ; l'endroit du test.
