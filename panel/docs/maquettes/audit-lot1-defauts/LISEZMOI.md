# Audit du dashboard, lot 1 : les trois défauts (29/11/2026)

Maquettes avant / après des trois défauts relevés par l'audit (`panel/docs/audit-dashboard-2026-11-29.md`, §5), à
valider avant tout code.

| Planche | Défaut | Ce qui change à l'écran |
|---|---|---|
| `planche-1-confidentialite.png` | Le navigateur d'un magasin reçoit les chiffres des autres magasins (noms, P&L, prénoms des vendeuses, tâches) | Fidélité › Cartes › « Le réseau » ne nomme plus les autres magasins ; le reste est identique |
| `planche-2-absence.png` | « Retirer de l'horaire de la semaine » se présente comme le bouton des absences et en efface le coût | L'infobulle et la confirmation du bouton |
| `planche-4-acces.png` | Le cockpit tourne en accès « ouvert » (13/11/2026) : sans connexion, l'API répond à tous, données des employés comprises ; la planche 1 ne joue qu'en accès fermé | La page de connexion (code du magasin) avant le dashboard |
| `planche-3-assistant.png` | L'assistant affirme, écrit en dur, qu'aucun client n'a la carte de fidélité | Rien : ce que l'assistant lit |

**Les captures « avant »** sont celles du vrai dashboard sur la fausse API des vidéos (`panel/tools/videos/`, magasin
démo, données fictives). **Les captures « après »** sont le même écran, modifié dans le navigateur pour la maquette :
le code n'a pas changé.

**Validé le 29/11/2026** : planche 1 (« Magasin A, B, C… » et la médiane), planche 2 (nouvelle infobulle), planche 3. Les
captures `absence-*-reel.png` sont celles du code modifié.

**Planche 4, décision du 29/11/2026 : l'accès reste ouvert (« laisser tel quel »).** La planche 1 n'est donc pas codée :
en accès ouvert, la garde de l'API ne s'applique pas et l'anonymisation n'aurait aucun effet. À reprendre si l'accès est
refermé (`COCKPIT_ACCES=console`) ; le relevé des routes concernées est au §5 de l'audit.
