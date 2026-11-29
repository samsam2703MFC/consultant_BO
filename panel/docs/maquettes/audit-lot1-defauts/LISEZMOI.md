# Audit du dashboard, lot 1 : les trois défauts (29/11/2026)

Maquettes avant / après des trois défauts relevés par l'audit (`panel/docs/audit-dashboard-2026-11-29.md`, §5), à
valider avant tout code.

| Planche | Défaut | Ce qui change à l'écran |
|---|---|---|
| `planche-1-confidentialite.png` | Le navigateur d'un magasin reçoit les chiffres des autres magasins (noms, P&L, prénoms des vendeuses, tâches) | Fidélité › Cartes › « Le réseau » ne nomme plus les autres magasins ; le reste est identique |
| `planche-2-absence.png` | « Retirer de l'horaire de la semaine » se présente comme le bouton des absences et en efface le coût | L'infobulle et la confirmation du bouton |
| `planche-3-assistant.png` | L'assistant affirme, écrit en dur, qu'aucun client n'a la carte de fidélité | Rien : ce que l'assistant lit |

**Les captures « avant »** sont celles du vrai dashboard sur la fausse API des vidéos (`panel/tools/videos/`, magasin
démo, données fictives). **Les captures « après »** sont le même écran, modifié dans le navigateur pour la maquette :
le code n'a pas changé.
