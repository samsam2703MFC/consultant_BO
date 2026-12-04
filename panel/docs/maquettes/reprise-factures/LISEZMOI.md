# Reprise des Factures et de Peppol (04/12/2026)

Audit : `panel/docs/audit-reprise-2026-12-04/factures-peppol.md` (lot 1, E19, la part Factures de §1).
Captures au banc seulement (TF Buddy simulé, données fictives : `clients-panel/banc/factures_sim.php`), 1440 × 940.
`avant-*` : le code de départ (8e1d31cc) sur le même banc ; `apres-*` : ce code. Script : `capturer.cjs`
(`node capturer.cjs avant|apres <port> <dossier>`, la session du cockpit simulée, aucune requête hors du banc local).

## Fait

| Réf. | Ce qui change | Captures |
|---|---|---|
| Cause 2 (participants) | L'onglet Peppol lit `GET /shops/{s}/peppol-participants` : « inscrit · 0208:… » en gris, ou en bordeaux « pas inscrit : aucune facture ne peut partir » et « Inscrire le magasin » (`POST` même chemin, corps `[]`, puis relu). Tant qu'il n'est pas inscrit, aucun bouton d'envoi ; le serveur refuse aussi (422, « Inscrire le magasin »). | avant-1 / apres-1, apres-3, apres-4 |
| Cause 3 (entreprise) | Avant l'envoi : la fiche de l'entreprise (`GET /shops/{s}/clients/{c}`) — `peppol_identifier` (forme `0208:` + 10 chiffres), `peppol_verified`, rue, code postal, ville (ou l'adresse de facturation entière). Ce qui manque est dit sur la ligne et dans le détail, en bordeaux, avec « compléter la fiche » (Clients › Entreprises B2B, la fiche ouverte) ; l'envoi est refusé avant l'appel (422, `manques`, `fiche`). `pclManques` n'est pas touché. | apres-1, apres-2, apres-6 |
| Diagnostic, refus lisible | `facPeppolRaison` : R008 sur StreetName/CityName/PostalZone → « L'adresse de l'entreprise est vide (rue, ville, code postal) : complétez la fiche. » ; RECIPIENT_NOT_IN_PEPPOL → « Le destinataire n'est pas inscrit sur Peppol… » ; R008 sur EmbeddedDocumentBinaryObject → le PDF joint ; R120 → une ligne ; R003 → la référence ; sinon le message court de TF Buddy, jamais le JSON. | avant-1 (JSON brut) / apres-1 |
| Cause 4 (repli) | Toutes les écritures des Factures passent par `tfaEcrireMagasin` (nouveau, `tfb_appel.php`) : le compte du magasin seul, jamais le consultant ni l'admin ; `btqBonMagasin` et l'employé du jeton (`sub`) avant l'appel ; un 401 dit « session expirée ». Les autres modules gardent `tfaEcrire`. | — (serveur) |
| Cause 5 (état) | `facPeppolEtat` : un statut d'échec l'emporte sur `was_sent_peppol` ; un ancien `peppol_error` ne compte plus si l'envoi a réussi depuis ; PENDING/SENDING… (et tout statut inconnu) → « en cours d'envoi », sans bouton. Après le POST : la réponse lue (un refus dans un 200), puis la facture relue (`?with_corrections=1`) : son état fait foi ; relue encore 10 s plus tard. Délai 120 s ; sans réponse (code 0) : 202 « issue incertaine… relisez dans un instant », jamais renvoyé. | apres-5 |
| Cause 6 (part) | 409 `PANEL_CONTEXT_CHANGED` → « la session TF Buddy a changé de magasin : reconnectez… ». | — |
| Cause 7, absente (référence, bon) | Détail : « Référence : … ajouter/changer » (`PATCH /invoices/{id} {reference_comment}`). Différés : « bon » d'un ticket (`PATCH /transactions/{t} {order_ref}`). | apres-6, apres-14, apres-15 |
| Absente : destinataire | « Destinataire : … corriger » : nom, adresse, TVA (`PATCH /invoices/{id}` `consignee_*`), « Vérifier (VIES) » par `/dashboard/clients/tva` (la route de Clients). Figé une fois la facture remise ou en cours par Peppol. | apres-8 |
| Absente : note de crédit complète | Prix, quantité, remise par ligne, « retirer » / « remettre », « Ajouter un produit » (`/shops/{s}/products/available`, clé `id|prix|tva`) ; `desired_lines` = l'état final ; refusée si elle augmente la facture. | avant-9 / apres-9 |
| Absente : entreprises aux impayés | Émises › « Impayés des entreprises » (`/shops/{s}/unpaid-invoices/clients`, puis les impayés de chacune, `facImpayesResume`) : l'échu en bordeaux, « voir », « relancer… ». | apres-10 |
| Absente : toutes les factures d'un client | Les factures d'un client : « À payer » ou « Toutes ses factures » (`/shops/{s}/clients/{c}/invoices`). | apres-11 |
| Absente : remise par produit d'un différé | « remises » d'un ticket différé (`PATCH /transactions/{t}/products [{id_product, item_discount_value}]`). | apres-12, apres-13 |
| Absente : remarque d'un ticket | « remarque » d'un ticket à facturer, différé ou d'une facture (`PATCH /transactions/{t} {id, remark}`). | apres-12, apres-6 |
| Absente : PDF après « Établir » | Le PDF s'ouvre dans l'aperçu commun (`DashDoc.ouvrir`). | — |
| E19 | `dmMagasinDe` : l'identifiant Peppol du magasin vient de `peppol_identifiers` (`?include=peppol_identifiers`, le premier actif), plus de `peppol_id`. | — (le document) |

Ce que le navigateur reçoit, sans effet visible : `peppolErreur` est un texte traduit (plus le texte brut de TF Buddy) et
`peppolFiche` dit si la fiche est à compléter ; une écriture sans réponse rend 202 `{incertain, texte, relire}` au lieu
d'une erreur 502 ; le résumé porte `peppolEncours`.

## Pas fait

- **Accept-Language** : l'en-tête part de `shared/src/panel_api.php` (partagé, hors du domaine) ; à ajouter là.
- **Cause 6, le changement de magasin** (`POST /panel/auth/switch-shop`) : il vit dans `tfb_magasin.php` (connexion du
  compte du magasin), hors de ce lot ; le 409 est seulement dit en clair.
- **12 (ZIP des factures) et 13 (PL/IT)** : du confort, non trivial (le ZIP est un binaire à relayer ; les langues
  touchent le gabarit des documents).
- Le banc ne sert pas `peppol_identifiers` dans `/shops/3` (banc.php, partagé) : E19 se vérifie par les tests.
