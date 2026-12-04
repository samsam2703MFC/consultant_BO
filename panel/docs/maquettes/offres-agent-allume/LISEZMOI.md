# Le Spécialiste vente allumé par défaut — avant / après (04/12/2026)

Sam : « allume le Spécialiste vente dans les dashboards franchisés section offre ». Le poste (Vendre › Offres,
`panel/src/offres_agent.php`, maquette `../offres-agent-commercial/`) était **éteint par défaut** : chaque magasin devait
l'allumer lui-même. Il s'allume maintenant en **« Prépare, vous validez »** chez chaque magasin qui n'a jamais choisi de mode.

| | Avant (le code en ligne) | Après |
|---|---|---|
| Capture | `avant-1-offres.png` | `apres-1-offres.png` |
| La bande | « Éteint : il ne prépare rien et n'envoie rien » | à valider 2, relances prévues 3, à appeler 0, converties 0 sur 0 |
| La colonne Suivi | absente | 412 et 411 : « relance à valider » (première, SMS) ; 416, 415, 414 : « relance lun. 07/12 » |

Ce qui change, et ce qui ne change pas :
- **Qui** : un magasin sans ligne dans `panel_offre_agent` (il n'a jamais touché au sélecteur). Un magasin qui a choisi
  « Éteint » le reste ; un magasin sans boîte reliée attend qu'elle le soit (sans boîte, le poste ne peut rien).
- **Quand** : à l'horloge de la boîte (toutes les 10 minutes, `oaCron` → `oaAllumerReseau` sur les magasins ouverts du
  réseau), ou dès que le magasin ouvre ses offres, la boîte ouverte (`oaRoute`). Une seule fois par magasin : le journal dit
  « Éteint → Prépare, vous validez (allumé par défaut) ».
- **Ce qui part** : rien sans le magasin. En « Prépare, vous validez », l'envoi, les relances et les réponses attendent son
  « Envoyer ». Comme un allumage à la main, il part de maintenant : les offres créées avant ne sont pas envoyées ; celles
  en cours (30 jours au plus) ont leurs relances, à valider (412 et 411 ici).
- **Pas « Relance seul » par défaut** : les relances des offres déjà en cours partiraient seules aux clients, au nom de
  chaque magasin, dès la prochaine fenêtre (9 h – 19 h). Ce choix reste au magasin (le sélecteur, ou Réglages).
- **Coût** : chaque magasin allumé et relié lit sa réception à chaque passage de l'horloge ; l'IA ne lit que les e-mails
  d'un client d'une offre en cours ; un SMS ne part que validé.

Le banc : celui du poste (`../offres-agent-commercial/`, section « Code » de son `LISEZMOI.md`) ; `semer_agent.php`, puis le
suivi et le réglage du magasin 3 vidés (il n'a jamais choisi). L'avant est servi par le code en ligne (une copie de la
branche par défaut, port 8403), l'après par le nouveau (port 8402) ; `BANC_PASS=… node capturer.cjs` (l'avant d'abord :
l'après allume le poste en base). 8 vérifications, « tout est vérifié ». Données FICTIVES.

Tests : `php panel/bin/tests_offres_agent.php` (77, deux fois de suite sur la même base : « Allumé par défaut » et le
dashboard d'un magasin qui a choisi « Éteint »).
