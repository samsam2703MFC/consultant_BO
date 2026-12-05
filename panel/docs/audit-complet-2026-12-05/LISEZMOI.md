# Audit complet du dashboard magasin — 05/12/2026

Demande de Sam (05/12/2026) : « faire un audit complet et profond (sous-fonction, fonction, sous-formulaire, formulaire) :
que tout est fonctionnel, au bon design system… tester toutes les fonctions, chercher les bugs, les améliorations ».

Le dashboard magasin (`/dashboard`) et ses applications (`/production`, `/tablette`, `/employee`, `/resultat-mobile`,
`/bureau`) ont été découpés en neuf parts. Pour chacune, toutes les fonctions ont été essayées, le code relu et l'écran
comparé au design system. La méthode est dans `METHODE.md`.

Moyens de vérification :
- au banc : TF Buddy simulé, données fictives, chaque écriture lue à son arrivée ;
- sur les vraies données : en lecture seule (GET), toute autre méthode bloquée avant de partir ;
- les tests de chaque part.

Aucune écriture n'est partie vers TF Buddy ni vers le cockpit en ligne. Les captures du dépôt viennent toutes du banc.

## Les neuf parts

| Part | Rapport | Fonctions | ok | Bloquants | Majeurs | Mineurs | Design | Améliorations |
|---|---|---|---|---|---|---|---|---|
| 1. La journée (Opérationnel, Tâches, Commandes, Production) | `1-la-journee.md` | 216 | 172 | 0 | 2 | 5 | 7 | 9 |
| 2. Mon équipe | `2-mon-equipe.md` | 164 | 122 | 4 | 3 | 11 | 7 | 6 |
| 3. Les chiffres (Rapports, Trésorerie, Semaine, Mois, Année) | `3-les-chiffres.md` | 130 | 102 | 4 | 1 | 5 | 4 | 5 |
| 4. Caisse et Factures | `4-caisse-factures.md` | 174 | 132 | 1 | 4 | 8 | 5 | 9 |
| 5. Vendre : Analyse, Produits, Promotions, Concurrence | `5-analyse-produits.md` | 208 | 167 | 2 | 1 | 7 | 5 | 5 |
| 6. Clients, Offres, Livraison | `6-clients-offres-livraison.md` | 282 | 247 | 0 | 4 | 8 | 8 | 8 |
| 7. Achats | `7-achats.md` | 182 | 141 | 3 | 3 | 10 | 9 | 6 |
| 8. Marketing | `8-marketing.md` | 200 | 153 | 0 | 4 | 17 | 7 | 9 |
| 9. Transversal (rail, barre du haut, accès, Réglages, téléphone) | `9-transversal.md` | 216 | 162 | 1 | 1 | 8 | 13 | 6 |
| **Total** | | **1 772** | **1 398** | **15** | **23** | **79** | **65** | **63** |

Les correctifs du 04/12/2026 tiennent dans toutes les parts : aucune régression.

## Les bloquants (15)

**Sécurité et accès**
- 2 · B4 · Les fiches de l'équipe (numéro national, IBAN, photo de la carte d'identité) se lisaient sans connexion.
  **Corrigé et en ligne le 05/12/2026** : 401 sans identité, 403 pour un autre magasin.
- 9 · B1 · Un numéro de magasin décimal ou booléen dans le corps JSON passe la garde d'accès.
- 7 · B3 · Sans `shop`, la liste des réclamations rend celles de tout le réseau à une session de magasin.

**Écritures avec le compte du cockpit**
- 3 · B5 · « Ajouter un frais » et « Annuler cet ajout ».
- 5 · B2 · « + Relevé terrain » de la page Concurrence.

**Chiffres faux**
- 2 · B1 · Une prolongation de maladie recompte le salaire garanti depuis le premier jour.
- 2 · B2 · L'assistant de la semaine sort du budget le coût payé d'une personne absente.
- 2 · B3 · Fiche › Heures et coût : les absences payées disparaissent.
- 3 · B1 · Le CA d'un jour et d'un mois n'est pas le même partout.
- 3 · B2 · Le P&L hors TVA retire une TVA trop haute.
- 3 · B3 · Un montant tapé « 1.234,56 » devient 1,23 €.
- 5 · B1 · Le food cost compte comme connus des coûts de recette incomplets : au magasin 3, du 01 au 04/12, 40,8 % à
  l'écran pour au moins 46,4 %.
- 7 · B1 · Une réclamation est chiffrée au prix d'achat d'un autre magasin.
- 7 · B2 · Reçues : « Valeur reçue HT » montre la valeur commandée tant que le détail est fermé.

**Saisie perdue**
- 4 · B1 · Revenir sur un client déjà ouvert (Factures) lui fait perdre ses tickets cochés, son délai et sa remise : la
  facture partait à 14 jours sans remise pour un client à 30 jours et 5 %.

## Les majeurs (23)

| Part | Point |
|---|---|
| 1 | B1 Double clic sur Enregistrer : deux affectations · B2 Tâches au téléphone : la page s'élargit |
| 2 | B5 « Retirer de l'horaire » supprime aussi les services passés · B6 Le budget compte les heures à 0 €/h · B7 La matrice de départ écrase sans confirmer |
| 3 | B4 Les documents de transfert ne sont jamais refaits dès 1 000 € (« 5 824.73 », espace des milliers) |
| 4 | B2 Recherche par n° de ticket : presque tout sort · B3 Un clic qui suit une saisie est perdu · B4 Facture composée sans prix unitaire HT ni remise · B5 Le Contrôle accepte le compte d'un autre magasin |
| 5 | B3 Fiche ouverte depuis Développement : « + » et « − » mettent le prix à 0,05 €, et il s'écrit |
| 6 | B1 « Passer en entreprise » écrit les conditions avec le compte du consultant · B2 Valider un bureau perd les champs saisis · B3 La recherche de Livraison perd la frappe · B4 Le premier clic sur « Vérifier la TVA » est perdu |
| 7 | B4 Une saisie suivie d'un clic est perdue · B5 La première lettre de la TVA et du nom passe à la fin · B6 Une lecture de la fiche matière appelle `/recipes/{id}/flatten`, une écriture de TF Buddy |
| 8 | B1 Le retour de Stripe mène à une page absente · B2 Une date tapée au clavier devient l'an 0002 · B3 L'échec du PDF du Bon de commande est caché · B4 Le Bon de commande tombe : `/bon/produits` met 22 à 25 s pour un délai de 25 s |
| 9 | B2 `POST /helpdesk/magasin` renvoie la demande après un échec, même sans réponse |

## Ce qui revient d'une part à l'autre

| Défaut | Où |
|---|---|
| Un re-rendu pendant l'événement perd la frappe ou le clic | 4 B3 · 6 B2, B3, B4 · 7 B4, B5 · 8 B2, B5, B7 |
| Une écriture avec le compte du cockpit | 3 B5 · 5 B2 · 6 B1 |
| Le jeton d'un autre magasin pas refusé en lecture | 4 B5 · 9 B9 |
| Un montant mal lu (milliers, virgule) | 3 B3, B4 · 5 B7 · 8 B17 |
| « Aujourd'hui » en UTC | 3 B6 · 8 B14 · 9 B10 |
| Pluriels et élisions (« 1 promotions », « de octobre ») | 2 B17 · 3 B8, B10 · 5 B8, B9 · 8 B9, B15 |
| Échap ne ferme pas | 5 B4 · 9 B5 |

## Les correctifs

Sam (05/12/2026) : « Pour le moment effectue tout sauf Stripe ». Tout ce que l'audit a trouvé est corrigé, part par part,
sauf ce qui touche Stripe (part 8 : B1, B10). Les améliorations qui demandent un choix sont « à décider ». Chaque part a
son rapport de correctifs et ses captures avant / après, prises au banc : `correctifs/`.
