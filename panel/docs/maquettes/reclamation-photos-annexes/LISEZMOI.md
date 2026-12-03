# Réclamation : les photos en pièces jointes du panel (03/12/2026)

Sam, le 03/12/2026, sur la réclamation n° 62 (CMP-2-4062EA93D18B702C, Corbais, Cinnamon rolls) : « il manque les photos en
annexe ». `wr_reclamation_creer` (`panel/src/reclamations_magasin.php`) garde les photos au cockpit et n'en met que les
liens dans la description : au panel, la réclamation a 0 pièce jointe, et l'ERP de SLFood n'en reçoit aucune.

| Planche | Avant | Après (proposé) |
|---|---|---|
| `planche.png` | Pièces jointes : 0 ; deux liens http au bas du texte | Pièces jointes : 2 (l'étiquette du carton, la boîte de 12) |

## La correction proposée

- Après `POST /material-complaints`, les photos partent en pièces jointes : `POST /material-complaints/{id}/attachments`,
  multipart, champ `attachments[]` — la route et le champ que l'app cuisine de TF Buddy emploie
  (`ThaiZu/TFB-Kitchen`, `src/app/Repositories/Complaint/ComplaintRepository.php`). Les liens ne restent dans la
  description que si cet envoi échoue.
- La n° 62 : ses deux photos, déjà gardées au cockpit (`panel_reclamation_photo`), envoyées une fois de la même façon.
- À vérifier sur la n° 62 juste après la mise en ligne : le nombre de pièces jointes relu au panel, et ce que l'ERP de
  SLFood en reçoit (le panel a aussi une route `finalize-export`, dont le contrat n'est pas publié).
