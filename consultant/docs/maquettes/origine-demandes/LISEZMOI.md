# Demandes des franchisés · la colonne Origine

**Statut : maquette, en attente de validation.** Demande de Sam (18/12/2026, sur Pilotage › Demandes des franchisés) :
« rajouter l'origine dans le tableau (formulaire, réunion visio, …) ».

- `index.html` : avant / après côte à côte, et les origines.
- `avant.png`, `apres.png` : rendus par le CODE RÉEL du cockpit (`helpdesk-vals.js`, `helpdesk-tpl.js`, `helpdesk.css`) sur
  les demandes lues au panel le 15/11/2026 (`../helpdesk-franchises/donnees.json`). L'« après » ajoute la colonne, le
  filtre et le choix de la fiche par-dessus (`rendu.js`) : rien n'est encore codé.
- Refaire les captures : `php -S 127.0.0.1:8097 -t .` à la racine du dépôt, puis
  `node consultant/docs/maquettes/origine-demandes/capturer.cjs`.

## Les origines proposées

| Origine | D'où elle vient |
|---|---|
| Formulaire | la demande a sa ligne dans `con_hdk_demande` (écrite par `hdkSuivre` à l'envoi depuis le dashboard) |
| Réunion sur place | le panel rend `meeting_title` / `meeting_date` sur la demande |
| Réunion visio, Téléphone, E-mail, Visite | choisies sur la fiche (le panel ne les distingue pas) |
| TF Buddy | ni l'un ni l'autre : saisie dans l'ERP |
| Automatique | `area_key` = `webshop_billing_vat_conflict` (le panel la crée lui-même) |

Le choix de la fiche se garderait dans `con_hdk_demande` (colonnes `origine`, `origine_par`, `origine_le` ; une ligne
créée pour une demande qui n'en a pas) et l'emporte sur la déduction.

Illustration : les demandes 24, 22 et 20 sont rangées « Formulaire » et la 5 « Réunion visio » (le formulaire du
dashboard est arrivé après la lecture du 15/11).
