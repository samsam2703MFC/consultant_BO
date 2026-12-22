# Maquette : une période dans l'export des ventes de TFB-Panel (22/12/2026)

Sam, 22/12/2026 : « je dois pouvoir faire un range de xxx à xxx ». Suite de `../export-ventes-jour-tfb-panel`. **Validée (« Coder la maquette ») et codée le 22/12/2026**, ThaiZu/TFB-Panel, pull request 104 (`code-en-cours-1920.png`).

- La carte « Export des ventes » : « Du » et « Au » à la place de « Journée ». Hier des deux côtés par défaut : le même fichier qu'aujourd'hui.
- 31 jours au plus, jusqu'à 400 jours en arrière, aujourd'hui exclu. TF Buddy ne rend les tickets que jour par jour, puis chaque ticket
  un par un : la page lit un jour à la fois et dit « Jour 6 sur 14 ».
- Un seul fichier, les huit onglets. Une colonne Date en tête de Tickets, Lignes (et du CSV) et des corrections de Mouvements de caisse ;
  les autres onglets font la somme de la période.
- Résumé : le total rapproché de la somme des rapports de caisse, les jours en écart nommés ; la comparaison se fait aux mêmes jours de
  semaine juste avant (une semaine : J-7 ; deux semaines : J-14).
- Un jour sans vente compte pour rien et n'arrête pas l'export. Un jour illisible l'arrête, et la page dit lequel : pas de fichier incomplet.

Captures : `node capturer.cjs <page rendue> <TFB-Panel/public>`.
