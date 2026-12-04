# Renvoyer une facture par Peppol — maquette (04/12/2026)

Sam : « je dois pouvoir renvoyer à Peppol ». Données fictives, banc (`capturer.cjs`). Validée le 04/12/2026 (« ok fait le ») et codée : voir « Code » plus bas.

## Ce qui bloque aujourd'hui

- Une facture **pas envoyée** ou **refusée** s'envoie déjà (« Envoyer par Peppol », « renvoyer » dans l'onglet Peppol).
- Une facture **déjà envoyée** ne se renvoie pas : pas de bouton, et le serveur répond 409 « déjà envoyée par Peppol ».
  Le panel TF Buddy fait de même (`peppol_status.twig` : bouton seulement si `was_sent_peppol !== 1`).
- En production (lecture seule, 2026) : aucune facture « en cours » ; le cas bloqué est donc bien celui des envoyées.

## Après

| Capture | Ce qui change |
|---|---|
| `avant-1-detail` / `apres-1-detail` | Émises › détail d'une facture envoyée : « Renvoyer par Peppol… » à côté de « Envoyer par e-mail » |
| `apres-2-confirmer` | la confirmation : elle arrivera **une seconde fois** dans le logiciel comptable ; à faire seulement si elle n'a pas été reçue, ou après correction de l'identifiant Peppol |
| `avant-2-onglet-peppol` / `apres-2-onglet-peppol` | Peppol › Envoyés : « renvoyer… » en gris sur chaque ligne, même confirmation |

## Règles prévues au code

- Le serveur garde le refus 409 pour une envoyée **sauf** avec `confirme: true` ; « en cours » reste refusé.
- Même chemin que l'envoi : `POST /invoices/{id}/send/peppol` (ou `/corrections/{id}/send/peppol`), le compte TF Buddy du
  magasin seul et le bon (`btqBonMagasin`), la facture relue après, journal « renvoyée ».
- Sans réponse : « issue incertaine, relisez », jamais rejoué.
- Les notes de crédit envoyées suivent la même règle.

## Inconnu

On ne sait pas si TF Buddy accepte un second envoi d'une facture déjà envoyée (pas d'essai en écriture sur l'API réelle).
S'il le refuse, son message est montré en clair et rien d'autre ne se passe.

## Code (04/12/2026)

`panel/src/factures.php` (action `peppol` : `confirme`, `renvoi`, le refus du renvoi en 422), `panel/public/dashboard/factures.js`
(`prenvoi`, la fenêtre, la case `moRecu` qui allume le bouton), tests `php panel/bin/tests_factures.php` (« renvoyer un document
déjà remis », six cas). Une différence avec la maquette : la case n'est pas cochée d'avance, le bouton ne s'allume qu'avec elle.
Captures du code au banc (`capturer-code.cjs`, écritures au TF Buddy simulé seulement) : `code-1-onglet-peppol`, `code-2-detail`,
`code-3-confirmer`, `code-4-renvoyee` (la facture repart « en cours d'envoi », relue ensuite).
