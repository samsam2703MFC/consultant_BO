# Réclamation : les photos en pièces jointes du panel (03/12/2026)

Sam, le 03/12/2026, sur la réclamation n° 62 (CMP-2-4062EA93D18B702C, Corbais, Cinnamon rolls) : « il manque les photos en
annexe ». `wr_reclamation_creer` (`panel/src/reclamations_magasin.php`) garde les photos au cockpit et n'en met que les
liens dans la description : au panel, la réclamation a 0 pièce jointe, et l'ERP de SLFood n'en reçoit aucune.

| Planche | Avant | Après (validé le 03/12/2026) |
|---|---|---|
| `planche.png` | Pièces jointes : 0 ; deux liens http au bas du texte | Pièces jointes : 2 (l'étiquette du carton, la boîte de 12) |

## La correction (faite le 03/12/2026, tests : `php consultant/bin/tests_reclamations.php`)

- Après `POST /material-complaints`, les photos partent en pièces jointes : `POST /material-complaints/{id}/attachments`,
  multipart, champ `attachments[]` — la route et le champ que l'app cuisine de TF Buddy emploie
  (`ThaiZu/TFB-Kitchen`, `src/app/Repositories/Complaint/ComplaintRepository.php`) ; refusé (4xx), une photo par envoi
  sous `attachments`. Puis `POST /material-complaints/{id}/finalize-export`, sa réponse rendue avec le résultat (`annexes.export`).
  Écart à la maquette : les liens RESTENT dans la description. Les pièces jointes ne s'envoient qu'une fois la réclamation
  créée, et le panel n'a pas de route pour réécrire son texte : sans les liens, un envoi raté laisserait le fournisseur
  sans aucune photo.
- La n° 62 : ses deux photos, déjà gardées au cockpit (`panel_reclamation_photo`), envoyées une fois de la même façon par
  `POST /fournisseurs/reclamation/annexes {id, shopId}` (refusé si le panel a déjà autant de pièces jointes que de photos).
- À vérifier sur la n° 62 juste après la mise en ligne : le nombre de pièces jointes relu au panel, et ce que l'ERP de
  SLFood en reçoit (le panel a aussi une route `finalize-export`, dont le contrat n'est pas publié).

## Le résultat sur la n° 62, et la suite (03/12/2026)

Mise en ligne (PR #456, diagnostic PR #459 : `GET /fournisseurs/reclamation/annexes?shop=&id=`), l'envoi a été fait deux fois
pour la n° 62 : `attachments` et `finalize-export` répondent 200 avec un corps `null`, et le panel ne garde **aucune** pièce
jointe (0, côté consultant comme côté boutique). Les 20 réclamations qui en ont (Gosselies, Sombreffe, sept.-oct.) les ont
reçues d'un client que ce dépôt ne voit pas. Les liens des deux photos restent au bas de la description et s'ouvrent.

Sam, le 03/12/2026 (« les deux ») : demander le contrat au développeur de TF Buddy (`message-tfbuddy.md`) et essayer
l'hypothèse de l'app cuisine. Rien ne change à l'écran ; ce qui part au panel :

| | Avant | Après |
|---|---|---|
| `POST /material-complaints` | sans `contains_attachments` | `contains_attachments` : 1 (une photo est obligatoire) |
| `POST …/finalize-export` | seulement si l'envoi des photos a répondu 2xx | toujours, même si l'envoi échoue : si le panel retient la réclamation en attendant ses photos, c'est cet appel qui la libère |
| Après l'envoi | « 2 photo(s) en pièces jointes » (le code HTTP seul) | le nombre de pièces jointes relu au panel (`gardees`) : « 2 envoyée(s), 0 gardée(s) au panel » |

À vérifier sur la prochaine réclamation déposée avec photos : `annexes.gardees` dans la réponse (et la ligne du journal) ;
la réclamation doit aussi arriver dans l'ERP de SLFood. Si `gardees` reste à 0, l'hypothèse tombe : attendre la réponse de
TF Buddy. La n° 62 ne peut plus recevoir ce drapeau (pas de route pour la modifier) ; la refaire créerait un doublon chez
SLFood.
