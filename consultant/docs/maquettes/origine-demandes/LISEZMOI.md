# Demandes des franchisés · la colonne Origine

**Statut : validée (« Code la colonne Origine », 18/12/2026), codée.** Demande de Sam (18/12/2026, sur Pilotage › Demandes
des franchisés) : « rajouter l'origine dans le tableau (formulaire, réunion visio, …) ».

## Le code (18/12/2026)

- Serveur, `consultant/src/helpdesk.php` : `HDK_ORIGINES`, `hdkOrigineDeduite` et `hdkOrigineVue` (fonctions pures),
  `hdkOrigines` (lecture de `con_hdk_demande`), les champs `origine`, `origineNom`, `origineDeduite`, `originePar`,
  `origineLe` de chaque demande et la liste `origines` de `GET /helpdesk/demandes` ; `POST /helpdesk/demandes/{id}/origine`
  `{origine, shop?, ref?}` (vide : la déduction revient), journalisé avec qui l'a choisie. Colonnes ajoutées à
  `con_hdk_demande` : `origine`, `origine_par`, `origine_le`.
- Écran : `helpdesk-vals.js`, `helpdesk-tpl.js` (colonne après « Réf. », filtre « Toutes les origines », choix sur la
  fiche : « Déduite : … » ou une origine), `shared/public/assets/css/helpdesk.css` (`.hd-or`, `td.hd-orc`). Le
  rectangle passe de 92 à 104 px : « Réunion sur place » débordait.
- Tests : `php consultant/bin/tests_helpdesk.php` (section « L'origine des demandes ») ; sur la page de rendu,
  `node consultant/docs/maquettes/origine-demandes/verifier.cjs` (colonne, filtre, fiche, ce qui part au cockpit,
  aucun débordement).
- `reel.png` : le code réel, rendu par `rendu.html` sur les demandes du 15/11 mises dans la forme que rend le serveur.
  `avant.png` et `apres.png` restent la maquette validée.

- `index.html` : avant / après côte à côte, et les origines.
- `avant.png`, `apres.png` : la maquette, rendue le 18/12 par le code du cockpit d'alors sur les demandes lues au panel
  le 15/11/2026 (`../helpdesk-franchises/donnees.json`), l'« après » avec la colonne, le filtre et le choix ajoutés
  par-dessus.
- Refaire la capture du code réel (`reel.png`) : `php -S 127.0.0.1:8097 -t .` à la racine du dépôt, puis
  `node consultant/docs/maquettes/origine-demandes/capturer.cjs`.

## Les origines proposées

| Origine | D'où elle vient |
|---|---|
| Formulaire | la demande a sa ligne dans `con_hdk_demande` avec ses photos (`photos` non nul : écrite par `hdkSuivre` à l'envoi depuis le dashboard ; les lignes que posent la date limite, les relances ou l'origine n'en ont pas) |
| Réunion sur place | le panel rend `meeting_title` / `meeting_date` sur la demande |
| Réunion visio, Téléphone, E-mail, Visite | choisies sur la fiche (le panel ne les distingue pas) |
| TF Buddy | ni l'un ni l'autre : saisie dans l'ERP |
| Automatique | `area_key` = `webshop_billing_vat_conflict` (le panel la crée lui-même) |

Le choix de la fiche se garde dans `con_hdk_demande` (colonnes `origine`, `origine_par`, `origine_le` ; une ligne
créée, sans photos, pour une demande qui n'en a pas) et l'emporte sur la déduction. Ordre de la déduction : Automatique,
Formulaire, Réunion sur place, TF Buddy.

Illustration : les demandes 24, 22 et 20 sont rangées « Formulaire » et la 5 « Réunion visio » (le formulaire du
dashboard est arrivé après la lecture du 15/11).
