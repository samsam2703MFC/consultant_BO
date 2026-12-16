# DIP : traduction néerlandaise ajoutée au DIP français officiel — conception

Date : 16/12/2026 · Demande du client (Sam) dans la session du même jour.

## Intention

Le client : « lors de la génération du DIP, je dois pouvoir avoir l'option : rajouter le DIP en néerlandais avec la note
(ceci est la traduction de notre DIP original et officiel). Ça doit être une case à cocher, et il rajoute alors tout le
dossier en néerlandais à un dossier en français. Le DIP en néerlandais doit toujours être étiqueté : c'est une traduction
du DIP original en français. »

Puis, à la question « pour un candidat néerlandophone, le DIP officiel devient-il toujours le français ? » : **« Oui, FR
toujours officiel »**. Façon de construire retenue : **A — FR puis NL, à la suite, dans la même fenêtre**.

Pourquoi : le DIP est le document légal (art. X.26 s. CDE). Une seule version fait foi, le français ; un candidat
néerlandophone reçoit en plus, pour sa lecture, une traduction intégrale qui le dit sur chaque page.

## Ce qui existe aujourd'hui (16/12/2026)

- Fenêtre « Générer » (`recrutement/app/crm/web/src/GenererDossier.tsx`) : sélecteur FR | NL (`langDoc`), réglé
  d'office sur la langue de la fiche (`langDocDe(cand.lang)`). Le DIP et toutes ses annexes ont un corps NL relu
  (`bodyNl`, version 69 du 12/12/2026). Générer enregistre chaque document (`saveDocument`, colonne `crm_documents.lang`)
  puis fait produire son PDF par le serveur (`preparerPdf`).
- Passer en NL recharge des contenus propres à la langue : valeurs proposées (dates en toutes lettres, état civil, lieu
  de remise…), carte de la zone, annexe 6 du réseau, guides (`lireGuideHtml`), libellés de l'annexe 8 et du budget
  (cache des traductions). C'est pourquoi on ne rend pas les deux langues en même temps (façon B écartée).
- Une mention fixe sait déjà s'insérer sur la page de garde et en tête du DIP : `mentionRevision` (version adaptée).
- Les annexes d'un DIP le rejoignent à la lecture (`dossiersDe`, `DocumentsGeneres.tsx`) : principal du même modèle
  généré juste avant, même étape, 10 minutes au plus.
- Plusieurs endroits prennent « le DIP le plus récent » : `AssistantContrat.tsx` (`dossierDip`, PDF du DIP pour
  DocuSign), `DocumentsGeneres.tsx` (`dernierDip`), `legal_suivi` (`api/lib/legal.php` : date « DIP généré »). Après
  ce changement, le plus récent serait la traduction NL.
- Pied de page des PDF : `docpdf_pied_html` (`api/lib/docpdf.php`) — paraphe et « n / N ».
- Verrou : un DIP remis (DocuSign ou scan déposé) ne se régénère plus (`dip_verrou`, 409), sauf version adaptée
  (`revision`).

## Buts

1. Dans « Générer » d'un DIP, une case **« Ajouter le DIP en néerlandais (traduction) »**, cochée d'office quand la
   fiche du candidat est en NL, décochée sinon.
2. Un clic sur « Générer » produit d'abord le **dossier FR complet** (DIP, page de garde, annexes), puis le **dossier NL
   complet** (les mêmes documents, même n° de DIP, mêmes valeurs retenues), chaque document NL marqué traduction.
3. Chaque document NL porte, **dans le néerlandais et sans exception** :
   - sur la page de garde et en tête du DIP, un encadré ;
   - en pied de **chaque page** de chaque PDF (DIP et annexes), une ligne courte ;
   - « (vertaling) » dans son nom.
4. Le DIP **officiel** = toujours le dossier FR. L'assistant franchisé, DocuSign, le suivi des contrats et la liste des
   documents du candidat prennent le FR, jamais la traduction.
5. Un bouton **« Ajouter la traduction NL »** sur un dossier DIP FR déjà généré **et pas encore remis** (décision du
   client, 16/12/2026 : « avant la remise ») : il produit le dossier NL sans regénérer ni toucher au FR. Une fois le DIP
   remis (verrou), le bouton n'apparaît plus : la traduction se décide en cochant la case au moment de générer. Raison :
   le rendu repart des données du jour (annexe 6, zone, budget) ; après la remise, il pourrait ne plus correspondre au
   français reçu par le candidat.

## Non-buts

- Pas de traduction automatique : les textes NL sont ceux des modèles relus ; une valeur restée en français reste
  signalée comme aujourd'hui (bandeau « textes restés en français »).
- Pas d'anglais.
- Rien ne change pour les autres documents (contrat de franchise généré seul à l'étape Signature, contrat d'associé,
  avenants, pacte, convention de prêt) : hors périmètre. Le projet de contrat **annexe 7 du DIP** est, lui, dans le
  dossier NL comme toute annexe.
- Les DIP NL déjà générés avant ce changement ne sont ni renommés ni requalifiés.

## Anti-buts (échec même si ça « marche »)

- Un document NL sans la mention, sur une seule page.
- La traduction chargée dans DocuSign, comptée comme « DIP généré / remis » ou prise par l'assistant à la place du FR.
- Le FR modifié, regénéré ou déverrouillé par l'ajout de la traduction.
- Un DIP NL généré seul comme document officiel (plus possible pour un DIP).

## Le texte de la mention (fixe, relu, jamais d'IA)

Proposition à faire valider par le client et son avocat avant la mise en ligne :

- Encadré (page de garde et tête du DIP), NL : « Dit document is een vertaling van ons oorspronkelijk en officieel
  precontractueel informatiedocument (PID), opgesteld in het Frans. Alleen de Franse versie is rechtsgeldig; bij
  verschil tussen beide versies primeert de Franse tekst. »
- Pied de chaque page, NL : « Vertaling — alleen de Franse versie van het PID is officieel. »

Le client a écrit la note en français (« ceci est la traduction de notre DIP original et officiel »). **Décision du
constructeur, à confirmer** : la mention est en néerlandais (la langue du lecteur) ; on peut ajouter la phrase française
sous l'encadré si le client le souhaite. La phrase « bij verschil primeert de Franse tekst » est un ajout proposé, non
demandé : à garder ou retirer selon l'avocat.

## Façons de construire envisagées

- **A — FR puis NL, à la suite, dans la même fenêtre (retenue par le client).** Le FR est généré et enregistré ; la
  fenêtre bascule d'elle-même en NL, attend la même condition « tout est lu » que le mode express (`pretAGenerer`), puis
  génère le NL avec la mention. Réutilise toute la machinerie existante ; l'aperçu NL et ses alertes restent visibles ;
  deux séries de PDF (environ le double du temps). En cas d'échec du NL, le FR reste enregistré et « Ajouter la
  traduction NL » relance le NL seul.
- **B — rendre chaque document dans les deux langues en un passage.** Écartée : refonte de la fenêtre qui produit le
  document légal (carte, réseau, guides, budget, aménagement chargés par langue), risque de régression élevé.
- **C — produire la traduction côté serveur.** Écartée : le rendu des documents est fait dans le navigateur.

## Ce que le client a décidé

- Case à cocher dans la génération du DIP ; tout le dossier NL ajouté au dossier FR.
- Le FR est toujours l'officiel, même pour un candidat néerlandophone.
- Le NL est toujours étiqueté traduction.
- Façon A.

## Ce que j'ai décidé (à relire par le client)

- **Deux dossiers, deux PDF** : « … - DIP » (FR, celui qui se signe) et « … - DIP (vertaling) » (NL). Pas un PDF
  unique FR + NL : DocuSign et la remise portent sur le FR seul.
- Case cochée d'office pour une fiche NL, décochée sinon ; le choix n'est pas retenu d'une fois à l'autre.
- Pour un DIP, le sélecteur FR | NL ne choisit plus la langue du document enregistré : il ne sert qu'à l'aperçu. Les
  autres modèles gardent leur comportement actuel.
- Nom d'un document NL : son nom NL habituel suivi de « (vertaling) ».
- **E-mail de l'étape DIP au candidat** : le dossier FR part toujours ; la traduction NL part AUSSI quand elle existe,
  sans jamais remplacer le FR. Aujourd'hui `stage_document_attachments` (`api/index.php`) ne joint que le dernier
  document par modèle (« la dernière ») : la règle devient « le dernier FR officiel, plus la dernière traduction ».
- **Pièces déposées du Registre légal** (extrait KRS, comptes d'Asima, certificats, études) jointes au dossier NL : ce
  sont des originaux, pas des traductions — elles ne reçoivent PAS la ligne « Vertaling » (ce serait faux). Elles sont
  couvertes par l'encadré de la page de garde, qui dit que la traduction porte sur le texte du PID. La ligne de pied va
  sur chaque page de chaque document que le CRM a rendu en NL.
- **Mode express** (« ↻ Mettre à jour » de l'assistant franchisé) : la case y vaut aussi ; deux PDF se téléchargent,
  le FR d'abord ; si la passe NL attend ou échoue, la fenêtre reste ouverte avec le FR déjà classé et « Ajouter la
  traduction NL ».
- **Version adaptée** (période 3, DIP déjà remis) : elle se génère avec la case, comme à la première génération ; le
  dossier NL adapté porte les deux mentions. C'est la seule génération NL possible après la remise, et elle se fait
  dans le même geste que le FR adapté (mêmes données du jour pour les deux).

## Comment (orientation pour le constructeur)

- **Cache des PDF** : la clé du PDF préparé doit changer avec la marque `traduction` (le pied diffère).
- **Marquer la traduction** : une colonne `crm_documents.traduction` (TINYINT, 0/1, auto-migration comme `lang`),
  posée par `POST /documents` (`traduction: true`). Un DIP NL ancien (avant ce changement) reste à 0 : c'est le seul moyen
  de distinguer « DIP NL officiel d'avant » et « traduction d'aujourd'hui ».
- **Mention dans le corps** : comme `avecRevision` — encadré inséré dans la page de garde (`dip-page-garde`) et après le
  `<h1>` du DIP, pour les documents NL quand la génération est une traduction.
- **Pied de chaque page** : `docpdf_pied_html` reçoit la ligne de traduction quand le document est marqué traduction
  (lu sur la ligne `crm_documents`) ; elle s'imprime sur toutes les pages, page de garde comprise, à côté du paraphe et du
  « n / N » — vérifier que le pied ne déborde pas (règle « Impressions PDF soignées » : PDF relus page par page avec
  `pdftoppm`, moteur de production wkhtmltopdf). L'aperçu à l'écran et « Imprimer » du navigateur montrent au moins
  l'encadré.
- **Regroupement** : `dossiersDe` ne rattache une annexe qu'à un principal de **même langue et même marque traduction**
  (sinon les annexes NL pourraient rejoindre le DIP FR, générés à moins de 10 minutes d'écart). Même règle dans la
  requête SQL de `legal_suivi`.
- **Le DIP officiel** : partout où l'on prend « le DIP » d'un candidat — `AssistantContrat.tsx` (`dossierDip`),
  `DocumentsGeneres.tsx` (`dernierDip`), `legal_suivi` (DIP généré), le PDF chargé pour DocuSign, le verrou
  (`dip_verrou` ne doit pas être déclenché par la traduction) — exclure `traduction = 1`. La liste des documents du
  candidat montre le dossier NL sous le FR, étiqueté « Traduction NL ».
- **Ajouter la traduction NL plus tard** (DIP pas encore remis seulement) : ouvre « Générer » sur le DIP en NL avec les
  valeurs retenues du candidat (`lireDocValeurs`), ne génère que le NL. Le verrou s'applique comme pour le FR : DIP
  remis = refusé (409 `dip_verrou`), à l'écran comme au serveur.
- Textes fixes dans le code (FR / NL), relus, comme `mentionRevision`.
- Mettre à jour `recrutement/CLAUDE.md` (section DIP) une fois livré.

## Laissé au constructeur

- Le découpage du code de génération en deux passes (fonction commune FR / NL ou boucle), tant que le FR est enregistré
  avant que le NL commence.
- La présentation exacte de la case (style du CRM : texte 400, case simple, info-bulle pour l'explication, pas de
  paragraphe d'aide — règles de `recrutement/CLAUDE.md`).
- Le message de fin (« DIP FR + traduction NL générés · N documents »).
- Les tests (au moins : regroupement FR / NL dans `dossiersDe`, sélection du DIP officiel, pied du PDF avec et sans
  traduction).
