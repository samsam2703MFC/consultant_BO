# Export des ventes du jour — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [x]`) syntax for tracking.

**Goal:** chaque matin, le franchisé reçoit par e-mail un Excel de la journée de la veille (8 onglets), réglé dans
Paramètres › Mails et automatisations.

**Architecture:** un module `panel/src/export_ventes.php` (préfixe `evj`) : une partie pure (calcul, feuilles, CSV,
e-mail) et une partie qui lit TF Buddy (tickets, lignes, personnel, catalogue, corrections, Z) ; un écrivain XLSX
sans dépendance (`panel/src/xlsx.php`, ZipArchive). Le réglage vit dans `panel_auto_reglage` (`auto = export_ventes`),
le journal dans `panel_boite_journal` ; l'horloge est `amCron` ; les routes sont celles de la boîte (verrou inchangé).

**Tech Stack:** PHP 8, ZipArchive, JS du dashboard (`automatisations.js`).

**Spec:** `panel/docs/maquettes/export-ventes-jour/LISEZMOI.md` (validée par Sam le 16/12/2026 : « Valider et coder »).

## Global Constraints

- Tout se lit par l'API de TF Buddy, rien n'est gardé (ni tickets ni fichier) ; aucune requête SQL sur les tables de TF Buddy.
- Clients : nom et numéro seulement, jamais e-mail ni téléphone.
- Envoi depuis la boîte du magasin (`bmEnvoyer`, pièce jointe), une fois par jour (`panel_boite_journal`, clé `export_ventes:AAAA-MM-JJ`).
- Heure d’envoi entre 05:00 et 08:00 (défaut 06:00, la maquette), pour la veille ; jusqu'à 12:00 l'horloge réessaie.
- Format `xlsx` (défaut) ou `xlsx_csv` (l'Excel + `Lignes-…csv`, `;`, virgule décimale, BOM UTF-8).
- Fichier `Ventes-<magasin court>-AAAA-MM-JJ.xlsx`. Écran sobre : la couleur du texte dit l'état, pas de badge.
- Questions 3 et 4 de la maquette : réponses par défaut (06:00 la veille ; pas d'ajout dans Rapports › Jour).

## Review Focus

1. Un ticket dont les lignes ne se lisent pas : les totaux restent ceux de la liste, le Résumé le compte (« N tickets sans détail »).
2. Les tickets ne retombent pas sur le Z, ou le Z ne se lit pas : l'e-mail et le Résumé le disent, le fichier part.
3. Un jour sans ticket : rien ne part, le journal dit « aucune vente ».
4. TF Buddy muet à l'heure : rien n'est journalisé, l'horloge réessaie ; à 11:30 et après, l'échec est journalisé une fois.
5. Un texte avec `&`, `<`, des accents, un nom de vendeuse inconnu (« Vendeur n° 145 ») : le XLSX reste valide.

---

### Task 1: L'écrivain XLSX

**Files:** Create `panel/src/xlsx.php` ; Test `panel/bin/tests_export_ventes.php`

**Interfaces — Produces:** `xlsxClasseur(array $feuilles): string` (les octets). Une feuille :
`['nom' => string(≤31), 'titre' => string, 'note' => string, 'entetes' => list<string>, 'lignes' => list<list<scalar|null>>,
'formats' => list<'txt'|'eur'|'int'|'pct'|'pct0'|'dec'>, 'largeurs' => list<int>, 'total' => ?list, 'apres' => list<list>]`.
Rangées 1 titre, 2 note, 3 en-têtes ; volet figé en A4, filtre auto sur l'en-tête et les lignes ; `apres` : des rangées
libres après le total (un intertitre = rangée d'une seule chaîne commençant par `§`).

- [x] Test : le classeur s'ouvre (ZipArchive), contient `xl/worksheets/sheet1..N.xml`, `xl/workbook.xml` nomme les feuilles ;
  un nombre est `<v>` sans `t="s"`, une chaîne `&<é` sort échappée ; `eur` porte le format `#,##0.00 "€"`.
- [x] Implémenter (chaînes en ligne `t="inlineStr"`, styles : défaut, en-tête, €, entier, %, % 0, titre, note, total, total €, total %, intertitre).
- [x] Vérifier : `php panel/bin/tests_export_ventes.php` ; ouvrir l'exemple dans LibreOffice (`soffice --convert-to pdf`) sans erreur.

### Task 2: Le calcul et le fichier (pur)

**Files:** Create `panel/src/export_ventes.php` (partie pure) ; Test `panel/bin/tests_export_ventes.php`

**Interfaces — Produces:**
- `evjDonnees(array $in): array` — `$in` : `jour`, `tickets` (la liste brute de `/transactions?date=`), `details` (id → ticket brut avec `products`),
  `employes` (id → nom), `catalogue` (adPrixCatalogue), `categories` (pid → catégorie), `groupes` (catégorie → famille),
  `corrections` (liste brute de `/sales-corrections`), `z` (?float), `caJ7` (?float), `ticketsJ7` (?int).
  Rend `tickets`, `lignes`, `parVendeuse`, `parHeure`, `parProduit`, `parClient`, `paiements`, `corrections`, `resume`.
- `evjFeuilles(array $d, string $magasin, string $jourLib): array` — les 8 feuilles de la maquette, dans l'ordre.
- `evjCsvLignes(array $d): string` ; `evjMail(array $d, string $magasin): array{0:string,1:string}` (objet, texte) ;
  `evjNomFichier(string $magasin, string $jour, string $ext): string`.
- Règles : paiement = `caiPaiementDe($detail['payment'])` sinon `caiPaiement(id, differe)` ; HT d'une ligne = TTC ÷ (1 + taux de la ligne,
  sinon du catalogue, sinon `tvaCaHtLigne`) ; coût et marge par produit = `daMarge` (un coût manquant sort de la marge et du food cost) ;
  écart au Z = Σ tickets − Z, rapproché si |écart| < 0,01.

- [x] Tests (données inventées) : totaux = Σ tickets ; ticket sans détail compté ; client = nom + numéro seulement (aucune clé `email`/`phone`
  du brut ne passe) ; vendeuse inconnue « Vendeur n° 145 » ; écart au Z et Z absent dans le texte de l'e-mail ; CSV `;` et virgule ; 8 feuilles nommées.
- [x] Implémenter, vérifier, commit.

### Task 3: Lecture de TF Buddy, réglage, horloge, routes

**Files:** Modify `panel/src/export_ventes.php`, `panel/src/automatisations.php` (amCron, amLire), `panel/src/boite_mail.php` (bmRoute)

**Interfaces — Produces:**
- `evjLire(int $sid, string $jour): array` → `['ok' => true, 'd' => données]` | `['ok' => false, 'motif' => string]` | `['ok' => true, 'vide' => true]`.
- `evjFichiers(array $d, string $magasin, string $jour, string $format): list<array{nom,type,contenu}>`.
- `evjReglage(string $shop): array` (`actif`, `heure`, `format`, `destinataires`) ; `evjValider(array $actuel, array $b): array{0:?array,1:?string}`.
- `evjTourner(string $shop, array $c, array $g, ?int $maintenant = null): array` ; `evjLireEcran(string $shop): array`.
- Routes (boîte ouverte) : `GET|POST /dashboard/boite/export-ventes`, `POST …/export-ventes/essai {jour?}`,
  `GET …/export-ventes/fichier?jour=&format=xlsx|csv` (le fichier, hier par défaut, jamais aujourd'hui ni à venir).
- amCron : deux exports au plus par passage. amLire : `export` (le réglage et les 30 derniers envois).

- [x] Tests purs : `evjValider` (heure hors bornes, format inconnu, adresse invalide, 10 destinataires au plus) ; `evjTourner` avec
  un `maintenant` avant l'heure (attente), après midi (rien), journal déjà écrit (déjà).
- [x] Implémenter ; `python3 panel/tools/dashboard-api-index.py` ; commit.

### Task 4: L'écran

**Files:** Modify `panel/public/dashboard/automatisations.js`, `panel/public/dashboard/automatisations.css`

- [x] La ligne « Export des ventes du jour » en tête de la liste et sa section (Quand, À qui, Le fichier, Télécharger ce jour, Envoyer un essai,
  Enregistrer ; Aperçu de l'e-mail avec les chiffres de la veille s'ils sont lus, sinon un exemple ; Ce qui est parti), comme la maquette.
- [x] Capture du code au même cadre que la maquette (`capturer.cjs code`), comparée à `apres-automatisations.png`.
- [x] Documenter dans `panel/CLAUDE.md` et le `LISEZMOI.md` de la maquette ; tests du dépôt ; commit et push.
