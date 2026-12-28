# Le lien « Comptoir » dans le dashboard du magasin

28/12/2026, Sam : « prépare la maquette avant / après du lien Comptoir ». Maquette seulement : rien du code n'est
changé. Le vrai dashboard et la vraie page `/comptoir/`, l'API simulée des vidéos (jeudi 19/11/2026 à 15:40) ; le
changement est appliqué à `dashboard.js` en mémoire (`PROPOSE` de `capturer.cjs`). Données et photo **fictives** (la
photo est un dessin).

| Fichier | Ce qu'il montre |
|---|---|
| `1-ordinateur-avant-apres.png` | le rail aujourd'hui, puis avec « Comptoir » après Production |
| `2-ordinateur-page.png` | un clic : la page s'ouvre dans le dashboard |
| `3-telephone-avant-apres.png` | le menu « Plus » avant et après, puis la page |
| `tablette-page.png` | sans rail (561 à 1 023 px) : un onglet, sans nombre comme les autres |

## Ce qui change

- **Seulement pour un magasin qui a une caméra réglée.** Sans caméra : ni entrée, ni onglet, ni ligne, ni résultat dans
  « Aller à une page… ».
- **Le nombre du rail** : les alertes sans réponse. Aucune alerte, aucun nombre. Une caméra muette depuis 15 minutes
  n'alerte plus.
- **Au téléphone** : « enfourner 20 » en rouge, comme l'alerte dans la page ; à plusieurs, « 2 alertes ».
- **La page** s'ouvre dans le dashboard, sans date.
- Une lecture de plus à l'ouverture du dashboard (`GET /dashboard/comptoir/etat`), pour tous les magasins.

## À décider

1. **Le nom.** « Comptoir » désigne déjà les ventes en magasin (« Objectif comptoir », le canal « Comptoir »). Gardé ici,
   c'est le mot de Sam ; l'autre choix : « Caméra ».
2. **« Envoyer au stock » au téléphone.** La règle : au téléphone on lit, à l'ordinateur on écrit. Recommandé : répondre à
   l'alerte, Réserve, Recompter et Contrôler au téléphone (on est près du four) ; « Envoyer au stock », qui écrit dans TF
   Buddy, à l'ordinateur seulement. La maquette montre la page actuelle, avec le bouton.

## À faire en codant

- **Un module, pas un cadre** : la maquette pose la page dans un cadre. Le code : `DashComptoir`, partagé avec
  `/comptoir/`, avec `relire()` (le bouton ↻), sans minuteur ni écouteur qui restent quand on quitte la page ; la classe
  `.ct` de `comptoir.css` est déjà prise au dashboard, à renommer.
- **Le nombre vit** : relu toutes les 2 minutes quand l'onglet est visible (comme `bmCompter`), au retour sur l'onglet,
  avec « Relire » et après chaque réponse ; une lecture ratée garde le dernier état et se retente ; le rail et « Plus »
  se redessinent seuls, sans couper une saisie. La maquette ne lit qu'une fois.
- **La notification** : `comptoir_camera.php` ouvre `../comptoir/?shop=`, qui remplace le dashboard. La passer à
  `./?shop=…&vue=comptoir`.
- **`?vue=comptoir` sans caméra** : revenir à l'Opérationnel, une fois l'état lu.
- **Deux défauts du module livré le 28/12/2026** : la page n'envoie pas le compte TF Buddy du magasin (`X-TFB-Jeton`),
  « Envoyer au stock » ne marche donc que dans les 5 minutes qui suivent un passage au dashboard ; et `ep_cam_etat` rend
  encore les alertes d'une caméra muette, contre la conception (à corriger au serveur, pas seulement au rail).

Vu au passage, hors de ce sujet (lu dans le code, pas essayé en ligne) : les notifications de stock (`push.php`,
`push_stock.php`) écrivent `dashboard/?shop=`, qui depuis `/dashboard/` mène à `/dashboard/dashboard/`, donc à l'accueil
du cockpit.

Régénérer : `node panel/docs/maquettes/lien-comptoir/capturer.cjs` (13 vérifications).
