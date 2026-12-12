# Cahier des charges — Évolution de l'application de gestion des prospects (workflow par étapes)

**Version :** 1.0 · **Date :** 24/07/2026 · **Type :** Évolution fonctionnelle d'un existant

---

## 1. Contexte et objectif

L'application dispose déjà d'un **workflow par étapes** (« étapes ») pour le suivi d'un prospect immobilier. Ce cahier des charges décrit **six nouveaux modules** à greffer sur ce workflow existant :

1. **Publipostage & contrats** — génération automatique de documents à partir de modèles et de variables de fusion.
2. **Signature électronique** — envoi des documents en signature via l'API DocuSign *(phase 2)*.
3. **Lecture & interprétation de documents** — lecture et analyse (IA) des documents, notamment PDF, par prospect ou en masse.
4. **Lexique documentaire** — bibliothèque organisée par type de document (document officiel, DIP, contrat, bail, location…).
5. **Rendez-vous & Google Calendar** — création de RDV depuis une étape, avec tags des participants requis (consultant, propriétaire…) et rattachement automatique des e-mails/personnes concernées.
6. **Messagerie intégrée au CRM** — boîte mail complète accessible depuis le CRM, avec enregistrement d'un e-mail en PDF et classement à la bonne étape, exploitable pour la gestion et la recherche documentaire.

**Principe directeur :** chaque module doit s'intégrer **au niveau de l'étape** du parcours prospect. Une étape peut déclencher un document, un RDV ou une demande de signature, et sait *qui* doit être impliqué.

---

## 2. Terminologie

| Terme | Définition |
|---|---|
| **Prospect** | Contact/dossier suivi dans l'application. |
| **Étape** | Jalon du workflow attaché à un prospect (existant). |
| **Modèle de document** | Gabarit réutilisable contenant des variables de fusion (ex. contrat, DIP, bail). |
| **Variable de fusion** | Champ dynamique remplacé par une donnée du prospect lors de la génération (ex. `{{nom_prospect}}`). |
| **DIP** | Document d'Information Précontractuelle. |
| **Publipostage** | Fusion d'un modèle avec les données d'un ou plusieurs prospects pour générer les documents finaux. |
| **Participant requis** | Personne devant être présente à un RDV, identifiée par un rôle/tag (consultant, propriétaire/owner…). |

---

## 3. Module 1 — Publipostage & contrats

### 3.1 Besoin
Permettre de rattacher des **contrats et documents** au workflow, générés automatiquement par **publipostage** (fusion modèle + données du prospect), avec la possibilité, **au sein d'une étape**, d'**ajouter un document** et d'**ajouter/gérer des variables**.

### 3.2 Fonctionnalités
- **Bibliothèque de modèles** : créer/importer des modèles de documents (formats attendus : `.docx`, `.pdf` éditable, HTML). Chaque modèle est typé (voir Module 4 : DIP, bail, contrat de location…).
- **Ajouter un document à une étape** (« add document ») : associer un ou plusieurs modèles à une étape donnée du workflow.
- **Ajouter une variable** (« add variable ») : définir les champs de fusion et les mapper vers les données du prospect (nom, adresse, dates, montants, référence du bien…). Variables système (date du jour, utilisateur courant) et variables personnalisées.
- **Génération / publipostage** :
  - **Individuel** : générer le document pour **un prospect**.
  - **En masse** : générer pour **plusieurs prospects** sélectionnés (traitement par lot).
- **Prévisualisation** avant génération (contrôle du rendu et des variables résolues).
- **Stockage** : le document généré est classé automatiquement dans le Lexique (Module 4) et rattaché au prospect + à l'étape.
- **Gestion des variables manquantes** : si une variable requise n'a pas de valeur, alerter et bloquer/signaler avant génération.

### 3.3 Règles de gestion
- Un modèle peut contenir des variables obligatoires et optionnelles.
- Un document généré conserve un lien vers son modèle source (traçabilité de version).
- Le publipostage de masse produit un journal (succès/échecs par prospect).

### 3.4 Critères d'acceptation
- Je peux créer un modèle, y insérer des variables, l'associer à une étape.
- Depuis une étape, je génère le document d'un prospect avec toutes les variables correctement résolues.
- Je peux lancer une génération pour N prospects et récupérer N documents + un rapport de traitement.

---

## 4. Module 2 — Signature électronique (DocuSign) — *Phase 2*

### 4.1 Besoin
Après génération, envoyer les documents en **signature électronique** via l'**API DocuSign**. Ce module est explicitement prévu **en seconde phase**, après le publipostage.

### 4.2 Fonctionnalités
- **Envoi en signature** : depuis un document généré (Module 1), créer une enveloppe DocuSign avec le(s) signataire(s).
- **Signataires** : renseignés automatiquement depuis les participants/personnes rattachés à l'étape (prospect, consultant, propriétaire…).
- **Suivi de statut** : envoyé / consulté / signé / refusé / expiré, remonté dans l'étape du prospect.
- **Récupération du document signé** : archivage automatique dans le Lexique (Module 4) une fois complété.
- **Rappels & relances** automatiques (paramétrables).

### 4.3 Règles de gestion / intégration
- Authentification via l'API DocuSign (OAuth), gestion sécurisée des jetons.
- Webhook DocuSign pour la mise à jour du statut en temps réel.
- L'avancement de l'étape peut être conditionné à l'obtention de la signature (règle optionnelle).

### 4.4 Critères d'acceptation
- Depuis un document généré, je lance une demande de signature aux bons signataires sans re-saisir leurs coordonnées.
- Le statut de signature est visible dans l'étape et se met à jour automatiquement.
- Le document signé est archivé et rattaché au prospect.

---

## 5. Module 3 — Lecture & interprétation de documents

### 5.1 Besoin
Pouvoir, **pour un prospect** ou **pour l'ensemble des documents**, **lire** un document et l'**interpréter** — en particulier lorsqu'il s'agit d'un **PDF** (contenu non structuré).

### 5.2 Fonctionnalités
- **Lecture / extraction** du contenu texte des documents (PDF natif et **PDF scanné via OCR**).
- **Interprétation (IA)** : extraction structurée d'informations clés (parties, dates, montants, durée de bail, conditions…) et **synthèse** du document.
- **Portée** :
  - **Par prospect** : lire/analyser les documents d'un dossier précis.
  - **Global / en masse** : analyser tous les documents (ou un ensemble filtré) — ex. recherche d'une clause, d'une échéance.
- **Restitution** : résumé lisible, champs extraits (potentiellement réinjectables comme variables — lien avec Module 1), et alertes (ex. date d'échéance détectée).

### 5.3 Règles de gestion
- Journaliser la source (document + prospect) de chaque information extraite.
- Les données extraites peuvent alimenter des variables de fusion ou des rappels/RDV.
- Confidentialité : traitement conforme aux règles de protection des données (documents contractuels sensibles).

### 5.4 Critères d'acceptation
- J'ouvre un PDF d'un prospect et j'obtiens le texte + une synthèse et les champs clés.
- Je lance une analyse sur l'ensemble des documents et je retrouve, par exemple, tous les baux dont l'échéance tombe dans les 3 mois.

---

## 6. Module 4 — Lexique documentaire (bibliothèque organisée)

### 6.1 Besoin
Organiser l'ensemble des documents comme un **Lexique**, structuré par **type de document** : **document officiel**, **DIP**, **contrat**, **location**, **bail**, etc.

### 6.2 Fonctionnalités
- **Catégories / types de documents** (taxonomie configurable) :
  - Document officiel
  - DIP (information précontractuelle)
  - Contrat
  - Location
  - Bail
  - *(extensible)*
- **Classement automatique** : tout document généré (Module 1) ou signé (Module 2) est rangé dans sa catégorie et rattaché au prospect concerné.
- **Recherche & filtres** : par type, prospect, étape, date, statut (brouillon / généré / envoyé / signé).
- **Vue par prospect** et **vue transverse** (tous les documents d'un même type).
- **Versionnage** : conserver l'historique des versions d'un document.

### 6.3 Règles de gestion
- Chaque document porte au minimum : type, prospect, étape d'origine, statut, date, auteur, lien vers modèle source.
- La taxonomie est administrable (ajout/renommage de types) sans développement.

### 6.4 Critères d'acceptation
- Je retrouve rapidement « le bail du prospect X » et « tous les DIP du trimestre ».
- Un document nouvellement généré apparaît automatiquement dans la bonne catégorie du Lexique.

---

## 7. Module 5 — Rendez-vous & intégration Google Calendar

### 7.1 Besoin
Lorsqu'une **étape** implique un **rendez-vous**, permettre de le créer via une **intégration Google Calendar**, avec un **tag des participants requis** (qui doit être présent : **consultant**, **propriétaire/owner**, etc.). Dans l'étape, les **e-mails sont reliés aux personnes** devant être présentes, pour l'envoi automatique des invitations.

### 7.2 Fonctionnalités
- **Marquer une étape comme « nécessite un RDV »**.
- **Tags de participants requis** par étape/RDV : rôles configurables (consultant, propriétaire/owner, prospect, autre personnel…).
- **Rattachement e-mail ↔ personne** : chaque rôle/participant est relié à l'adresse e-mail de la personne concernée, utilisée comme invité de l'événement.
- **Création de l'événement Google Calendar** depuis l'étape : titre, date/heure, lieu/visio, description, et **invitations envoyées automatiquement** aux e-mails des participants requis.
- **Proposition de créneaux** (optionnel) et **synchronisation bidirectionnelle** du statut (accepté/refusé, modifié, annulé) vers l'étape.
- **Rappels** automatiques avant le RDV.

### 7.3 Règles de gestion
- Un RDV est toujours rattaché à une étape et à un prospect.
- Les participants requis proviennent des tags de l'étape ; leurs e-mails alimentent la liste d'invités.
- Une étape peut rester bloquée/en attente tant que le RDV n'est pas confirmé (règle optionnelle).
- Authentification Google (OAuth) et gestion des droits d'agenda.

### 7.4 Critères d'acceptation
- Depuis une étape « visite du bien », je crée un RDV : consultant + propriétaire + prospect sont invités automatiquement à leurs bonnes adresses e-mail.
- Le statut du RDV (accepté/refusé) et ses modifications se reflètent dans l'étape.

---

## 8. Module 6 — Messagerie intégrée au CRM

### 8.1 Besoin
Intégrer une **boîte mail complète directement dans le CRM**, accessible via une **icône « mail »**. Elle centralise la correspondance (notamment les **e-mails des prospects/candidats**), permet d'**enregistrer un e-mail en PDF** et de le **rattacher à la bonne étape** via un formulaire/liste déroulante, et sert à la **gestion et à la recherche documentaire**.

### 8.2 Fonctionnalités
- **Boîte mail complète dans le CRM** : icône « mail » ouvrant une messagerie fonctionnelle (lecture, envoi, réponse, transfert, dossiers), synchronisée avec le compte e-mail de l'utilisateur (IMAP/SMTP ou API Gmail/Outlook).
- **Intégration des e-mails entrants** : réception et affichage des e-mails, y compris les **demandes des prospects/candidats**.
- **Rapprochement automatique e-mail ↔ prospect** : proposer le rattachement d'un e-mail au dossier prospect correspondant (via l'adresse de l'expéditeur).
- **Enregistrer sous PDF** : convertir un e-mail (et ses pièces jointes) en PDF depuis la messagerie.
- **Classement à la bonne étape** : au moment de l'enregistrement, un **formulaire avec liste déroulante** permet de choisir le **prospect** et l'**étape** de destination ; le PDF est alors rangé dans le Lexique (Module 4) et rattaché à l'étape.
- **Recherche documentaire** : les e-mails/PDF enregistrés sont indexés et interrogeables comme les autres documents (Modules 3 & 4).

### 8.3 Règles de gestion
- Un e-mail enregistré porte les métadonnées : expéditeur, destinataire(s), date, objet, prospect et étape de rattachement.
- L'enregistrement en PDF conserve les pièces jointes (rattachées ou fusionnées selon paramétrage).
- Confidentialité et droits d'accès : la messagerie respecte les autorisations utilisateur (un consultant ne voit que ses dossiers autorisés).
- Le contenu enregistré alimente la lecture/interprétation IA (Module 3) et la recherche transverse.

### 8.4 Critères d'acceptation
- Depuis l'icône « mail » du CRM, j'accède à une boîte mail complète et je lis un e-mail d'un prospect.
- J'« enregistre sous PDF » cet e-mail, je choisis le prospect et l'étape via une liste déroulante, et le PDF apparaît au bon endroit du Lexique.
- Je retrouve cet e-mail lors d'une recherche documentaire sur le dossier.

---

## 9. Vision transverse (comment les modules s'articulent dans une étape)

Au sein d'une **étape** du parcours prospect, on doit pouvoir :

1. **Ajouter un document** (modèle + variables) → **générer** par publipostage (Module 1) ;
2. l'**envoyer en signature** aux bonnes personnes (Module 2, phase 2) ;
3. **lire/interpréter** les documents reçus ou existants du prospect (Module 3) ;
4. retrouver tout, classé par type, dans le **Lexique** (Module 4) ;
5. **planifier un RDV** avec les participants requis, invités automatiquement par e-mail (Module 5) ;
6. **traiter et enregistrer la correspondance** depuis la messagerie intégrée, en rattachant les e-mails/PDF à l'étape (Module 6).

Le fil conducteur : **l'étape connaît les personnes concernées** (rôles + e-mails), ce qui alimente à la fois les signataires (Module 2), les invités aux RDV (Module 5) et le rapprochement des e-mails (Module 6).

---

## 10. Priorisation proposée

| Priorité | Module | Note |
|---|---|---|
| P1 | Module 1 — Publipostage & contrats | Fondation (add document / add variable). |
| P1 | Module 4 — Lexique documentaire | Nécessaire au classement des documents générés. |
| P2 | Module 5 — RDV & Google Calendar | Dépend des rôles/e-mails par étape. |
| P2 | Module 6 — Messagerie intégrée | Alimente le Lexique et la recherche ; rapprochement e-mail ↔ prospect. |
| P2 | Module 3 — Lecture & interprétation PDF | Peut réutiliser les champs comme variables. |
| P3 | Module 2 — Signature électronique (DocuSign) | Explicitement prévu en phase 2. |

---

## 11. Points à confirmer avec le métier

- Liste exacte et nommage des **types de documents** du Lexique (au-delà de : officiel, DIP, contrat, location, bail).
- Liste des **rôles/participants** possibles pour les RDV (au-delà de consultant et propriétaire).
- Format(s) de **modèle** privilégié(s) pour le publipostage (`.docx` recommandé pour l'édition, PDF pour le figé).
- Règles conditionnant l'**avancement d'une étape** (signature obligatoire ? RDV confirmé obligatoire ?).
- Périmètre de l'**analyse en masse** des documents (volumétrie, filtres attendus).
- **Fournisseur de messagerie** à intégrer (Gmail, Outlook/Exchange, IMAP générique) et mode de synchronisation (temps réel ou périodique).
