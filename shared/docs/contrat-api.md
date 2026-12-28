# Cockpit CEO — contrat API et mapping base de données

Le HTML ne contient plus aucune donnée métier. Tout passe par `api.js`, qui appelle
un endpoint par écran, normalise la réponse, et l'expose au composant. Si l'API ne
répond pas, `data.js` (jeu de démonstration) prend le relais et `p.source` vaut `demo`.

- Base d'URL : `window.COCKPIT_API_BASE`, défaut `/api/cockpit`
- Format : JSON, `Content-Type: application/json`, montants en euros (nombres, pas de chaînes)
- Dates : `YYYY-MM-DD`. Pourcentages : nombres en points (`32` = 32 %), sauf `margePct` (ratio 0–1)
- Granularité des réels : **mensuelle**
- Timeout client : 4 s, les 19 endpoints sont appelés en parallèle

---

## `GET /carte-sources` et `POST /connecteurs/{code}/test`

**La carte** dit d'où vient ce que chaque écran affiche. Elle est lue dans le
**code**, pas dans une liste tenue à la main — une liste à la main ment dès la
semaine suivante. `shared/bin/carte_sources.php` découpe chaque fonction `ep_*` et
regarde ce qu'elle appelle (`Db::`, `PanelApi::`, `ErpApi::`, `GoogleApi::`,
`Anthropic::`, `ScoutingOsm::`), puis écrit le résultat dans `ceo_app_setting`
sous `carteSources`. Cron quotidien à 3 h 40, et un passage au déploiement.

Quatre catégories : `base` (la base seule), `api` (une API extérieure seule),
`mixte` (les deux), `calcule` (ni l'une ni l'autre — un calcul pur). La réponse
porte `jours`, l'âge de la carte : une carte de trois semaines ne décrit plus
le code d'aujourd'hui.

**Le test** — `POST /connecteurs/{code}/test` — fait un **vrai appel**, pas une
relecture de réglage : une clé peut être présente et refusée. Le résultat
s'écrit dans `ceo_connecteur` comme n'importe quel geste.

| connecteur | ce que le test fait |
|---|---|
| `panel` | authentification, **puis** lecture de `/shops` — un jeton valide ne prouve pas que les données suivent |
| `erp` | `ErpApi::tester()` |
| `google` | une recherche de lieu, la requête la moins chère de l'API |
| `anthropic` | **aucun appel** : une proposition de note se facture. On dit si la clé est là, rien de plus |

## Les notifications push — `GET /push/cle`, `POST /push/abonnements`, `POST /push/essai`

Le Web Push sans dépendance : PHP 8 + OpenSSL. Deux normes assemblées dans
`shared/src/push.php` — **VAPID** (RFC 8292) pour dire qui envoie, et le **chiffrement
`aes128gcm`** (RFC 8291) pour que le service de push transporte sans lire.

Les clés VAPID vivent dans `ceo_app_setting` sous `pushVapid`, générées à la
première demande. **Les changer invalide tous les abonnements** : le navigateur
lie chaque abonnement à la clé publique qu'on lui a donnée.

- `GET /push/cle` → `{ pret, cle, abonnements }`, ou `{ pret: false, motif }`
  quand PHP n'a pas `openssl_pkey_derive`, `hash_hkdf` ou `aes-128-gcm`.
- `POST /push/abonnements` ← `{ shop, endpoint, p256dh, auth }`. Un même
  appareil qui se réabonne garde son endpoint : la ligne est mise à jour.
- `DELETE /push/abonnements` ← `{ endpoint }`.
- `POST /push/essai` ← `{ shop }` → `{ abonnements, envoyes, retires, erreurs }`.

Table `ceo_push_abonnement` (créée à la volée) : `shop_id`, `endpoint` (unique),
`p256dh`, `auth`, `agent`, `cree_le`, `vu_le`, `echecs`. Un envoi qui rend
**404 ou 410** retire l'abonnement : l'appareil ne reviendra pas.

L'envoi est fait par `consultant/bin/push_stock.php`, en cron toutes les quinze minutes de
5 h à 20 h. Il retient dans `ceo_app_setting` (`pushStock:<id>`) la liste des
références en alerte au passage précédent et **ne notifie que les nouvelles** —
sans cela, chaque passage rappellerait les quatre-vingt-quinze ruptures de la
veille. Le premier passage d'un magasin n'envoie rien : il pose l'état.

## `GET /ventes/stock`

L'inventaire matière d'**un** magasin. `/centrale/stock` fait la même lecture
pour tout le réseau et tronque à 600 lignes : sur 2 100 références, un magasin
peut y passer entier à la trappe. Le dashboard d'un magasin a besoin du sien,
complet.

Source : `/shops/{id}/material-inventory` (API panel). Une référence jamais
comptée n'est **pas** « à zéro », elle est **absente** — elle n'est pas rendue.

Une référence est **en alerte** quand son stock est négatif (écart de caisse ou
de comptage) ou sous le minimum journalier : les deux appellent un geste.
`manque` dit de combien il faut recharger pour repasser au minimum. Les alertes
sortent en tête, les plus creuses d'abord.

```json
{
  "shop": "2", "references": 128,
  "alertes": 3, "ruptures": 2, "negatifs": 1,
  "dernierComptage": "2026-09-14 18:22:00", "quand": "2026-09-15T14:02:11+02:00",
  "lignes": [
    { "ref": "Beurre doux 82 %", "categorie": "Matières premières",
      "stock": -2.5, "mini": 12, "unite": "kg", "modif": "2026-09-14 18:22:00",
      "alerte": true, "manque": 14.5 }
  ]
}
```

## `GET /caisse/semaine`

Ouvertures, fermetures et reports de caisse d'un magasin, sur une semaine.
Sert la page **Caisse** (`consultant/public/caisse/`, entrée de rail « Caisse ↗ »).

Paramètres : `shop` (requis), `date` (n'importe quel jour ; la semaine va du
lundi au dimanche qui le contiennent), `rafraichir=1` (relit tout).

Sources, TFBuddy seul, avec le compte consultant :

| Donnée | Route TFBuddy |
|---|---|
| Services du jour : ouverture, fermeture, employés, `initial_cash` → `fond`, `final_cash` → `final` (total déclaré), `left_cash_for_next_day` → `laisse`, `is_closed` → `ferme` | `GET /shops/{id}/owner/daily-shifts?date=` |
| Caisse de chaque service (`caisse`) | `GET /daily-shifts/{id}` → `id_device` |
| Nom des caisses — **seuls l'identifiant et le nom sont gardés**, la route rend aussi les secrets de la caisse | `GET /shops/{id}/devices` |
| Recette, moyens de paiement, espèces, versements, dépôts | `GET /shops/{id}/reports/sales/daily/cash-flow/csv?date=` (export comptable, CSV) |
| Retraits | **aucune route de lecture** |

Les services vont du dimanche d'avant au lundi d'après : le report qui entre
dans la semaine, et l'ouverture qui suit le dernier soir. Une journée close
(avant-hier ou plus ancienne) se lit une fois et se garde
(`ceo_app_setting`, `caisseJ:{shop}:{jour}`) ; aujourd'hui et hier se relisent.

```json
{
  "shop": { "id": 2, "nom": "Corbais" },
  "du": "2026-11-02", "au": "2026-11-08",
  "jours": ["2026-11-02", "…", "2026-11-08"],
  "caisses": [ { "id": 11, "nom": "Boulangerie" }, { "id": 9, "nom": "Traiteur" } ],
  "services": [ { "id": 3422, "jour": "2026-11-08", "caisse": 11,
    "ouv": "2026-11-08 05:44:12", "ferm": "2026-11-08 18:01:30",
    "fond": 12.0, "final": 5474.69, "laisse": 547469.0,
    "parOuv": "…", "parFerm": "…", "ferme": true } ],
  "comptable": { "2026-11-08": { "recette": 6645.97, "especes": 200.7, "versements": null, "depots": null,
    "moyens": [ { "nom": "Bancontact", "compte": "580010", "montant": 6262.77 } ] } },
  "lacunes": [ { "jour": "2026-11-09", "quoi": "export comptable illisible" } ],
  "lu": "2026-11-09T19:00:00+01:00",
  "sources": { "services": "…", "comptable": "…", "retraits": "…" }
}
```

Un jour gardé depuis une semaine voisine (le dimanche d'avant, le lundi d'après)
l'est sans son export comptable ; dans sa propre semaine, il est relu, et une
relecture en bord de semaine ne remplace jamais un export déjà gardé.

La vue **Reports** de la page (le registre du mois) n'a pas de route à elle :
elle lit les semaines du mois une à une sur cette route et les assemble.

Les caisses viennent dans l'ordre du total déclaré de la semaine (la plus
grosse d'abord). `versements` / `depots` à `null` : rien de saisi ce jour-là.

Les **règles de contrôle** se calculent dans la page (`jourCaisse()`,
`jourMagasin()` de `consultant/public/caisse/caisse.js`), une seule définition :

| Point | Règle | Gravité |
|---|---|---|
| Report rompu | fond du premier service du jour ≠ laissé du dernier service de la veille, même caisse — sauf si le laissé vaut 100 × ce fond (virgule oubliée la veille : lien « ≈ », rien de compté deux fois) | à corriger |
| Virgule oubliée | laissé > 1 000 € et = 100 × le fond du service suivant (15 566 → 155,66 €) : le compte des espèces prend le montant corrigé | à corriger |
| Montant impossible | laissé > 1 000 € sans correction possible (« 100 × le total déclaré » quand c'est le cas) | à corriger |
| Service jamais fermé | non fermé, avant hier | à corriger |
| Fermeture sans montant | fermé avec un total déclaré à 0 | à vérifier |
| Fermée puis rouverte | deux services de jour sur la même caisse | à vérifier |
| Rouverte après la fermeture | ouvert après 17 h, refermé le lendemain | à vérifier |

« Sorti du tiroir sans trace » = fonds d'ouverture + espèces encaissées −
versements − dépôts − laissé pour demain (corrigé quand la virgule oubliée se
lit au service suivant) ; non calculable si un laissé est impossible ou si une
caisse est encore ouverte. Les retraits n'entrent pas
dans le compte : TFBuddy ne les relit pas.

## `GET /caisse/jour`

Les tickets **payés en espèces** d'une journée, un par un. Sert la carte « Les
espèces, ticket par ticket » de la vue Jour de la page Caisse.

Paramètres : `shop` (requis), `date` (requis, un jour passé ou aujourd'hui),
`rafraichir=1`.

Source : la liste des tickets du jour, `GET /shops/{id}/transactions?date=`
(un appel, tous les tickets). Chaque ticket porte `id_device` (la caisse),
`id_employee`, `id_payment_type`, le montant et l'heure. **TFBuddy ne dit nulle
part quel `id_payment_type` est l'espèce** : le type est calé chaque jour sur
l'export comptable du même jour, en comparant le total des tickets de chaque
type au montant de chaque moyen nommé (« Espèce », « Bancontact »…).
- Rapprochement à 1 € près : `exact`, et la correspondance s'apprend pour tout
  le réseau (`ceo_app_setting.caissePaiements`).
- À 2 % près : `approché`.
- Sinon, ce qui a été appris : `appris`.
- Sinon : `introuvable`.

Les noms des vendeuses viennent de `GET /shops/{id}/employees`, dont on ne garde
**que l'identifiant et le nom affiché** : la route rend aussi les secrets de
chaque employé.

```json
{
  "shop": 2, "jour": "2026-11-08", "nTickets": 863,
  "especes": { "type": 1, "calage": "exact", "n": 25, "totalTickets": 200.7, "totalExport": 200.7, "ecart": 0 },
  "paiements": [ { "id": 2, "nom": "Bancontact", "calage": "exact", "n": 700, "total": 6262.77 } ],
  "tickets": [ { "id": 460900, "heure": "2026-11-08 06:02:10", "caisse": 9, "caisseNom": "Traiteur",
    "employe": 17, "vendeuse": "…", "montant": 4.0, "pro": false, "facture": false, "corrige": false } ],
  "le": "2026-11-09 19:50"
}
```

Une journée close (avant-hier ou plus ancienne) se garde
(`caisseT:{shop}:{jour}`) : seuls les tickets en espèces et les totaux par type
sont conservés. La page trace, par caisse, ce qu'il y a dans le tiroir au fil de
la journée : le fond d'ouverture, plus chaque ticket en espèces. Les retraits,
que TFBuddy ne relit pas, n'y sont pas.

## `GET /ventes/mensuel`

Le CA mois par mois d'un magasin. Sert la **valeur du magasin** du dashboard.

**Le panel d'abord, sur toute la fenêtre** (depuis le 09/11/2026) :
`/consultant/shops/sales-kpis` bornée au mois, un appel par mois pour tout le
réseau (`vmPanelMois()`). Les mois clos depuis plus de trois mois sont gravés
dans `ceo_app_setting.vmPanel` et relus une fois par mois au plus ; les trois
derniers mois clos se relisent à chaque appel. Au plus douze lectures neuves
par appel : la première ouverture remplit le gros de la fenêtre, les suivantes
complètent.

Les copies ne servent plus que de **repli**, pour un mois que le panel n'a pas
servi :

| source | ce qu'elle a | ce qui lui manque |
|---|---|---|
| `mac_shop_monthly_pnl` (copie du P&L) | les mois clos jusqu'au dernier | aucune ligne en 2025, en retard sur les mois récents |
| `transaction` (copie de la caisse) | 2025 | s'arrête au 14 juillet 2026 |

Chaque mois dit d'où il vient (`source` : `panel`, `pnl` ou `caisse`).
`tickets` vient du panel quand il le donne, sinon de la caisse ; `jours` vient
toujours de la caisse.

Paramètres : `shop` (requis), `mois` (1 à 60, 24 par défaut).

Le **mois en cours est exclu** : incomplet, il tirerait toute moyenne vers le
bas jusqu'à son dernier jour. Les mois sans rien sont rendus quand même, `ca`
à `null` — un trou doit se voir, pas se combler tout seul.

```json
{
  "shop": "4",
  "du": "2024-09", "au": "2026-08",
  "source": "route vivante du panel (23 mois), copie du P&L quand le panel n’a pas le mois (0), ventes de caisse sinon (0) — mois en cours exclu",
  "mois": [
    { "mois": "2024-09", "ca": null, "source": null, "tickets": 0, "jours": 0 },
    { "mois": "2026-02", "ca": 6506.85, "source": "panel", "tickets": 612, "jours": 7 }
  ]
}
```

`jours` compte les jours distincts où au moins un ticket a été passé : il dit
qu'un mois à 6 507 € sur 7 jours est un mois d'ouverture et non un mois raté.

## Formation · Standards (SOP) — les SOP du réseau (`formation/src/sop.php`)

Une section du module Formation (`formation/public/formation/`, groupe « Standards (SOP) », et chaque partie du Manuel opératoire).
Les SOP vivent dans nos tables (`for_sop`, contenu de chaque version dans `for_sop_version`) ; chaque texte est
un objet `{fr, nl}`. `partie` : la partie du Manuel opératoire (`preouverture`, `ouverture`, `operationnel`,
`formation`), réglée ou déduite du moment (`partieReglee`). Statut d'une personne face à une SOP : `non`, `lu`, `quiz`, `vu`, `a_revoir` (une version
publiée « à revalider » est venue après). État d'une langue : `origine`, `relue`, `a_relire`.

**Cockpit** (session si l'auth intégrée est activée) :

| Route | Rôle |
|---|---|
| `GET /formation/sop/liste` | `{dossiers, sops[], totaux}` — chaque SOP : code, famille, poste, statut, version, `trad`, `competence`, titres, `progression {vu, quiz, lu, aRevoir}` (réseau) |
| `GET /formation/sop/fiche/{id}?shop=` | la SOP + `contenu` (sections, étapes, points critiques, quiz avec `bonne`, corrections, remarques), `versions[]`, et avec `shop` : `equipe[]` (statut par personne) |
| `GET /formation/sop/fiche/{id}/versions/{v}` | le contenu d'une version publiée |
| `GET /formation/sop/fiche/{id}.pdf?langue=fr\|nl` | une SOP en PDF (page imprimable sans moteur PDF) |
| `GET /formation/sop/competences?shop=&rafraichir=1` | `panel {liste, source, indispo?}`, `competences[]` rattachées, `magasins[]` (taux, `parCompetence`), avec `shop` : `magasin {equipe[] × compétences, aVoirFaire[]}` |
| `GET /formation/sop/equipe?shop=` · `PUT /formation/sop/equipe/{shop}/{emp}` | les personnes (panel) ; `{postes[], valideur, langue}` |
| `GET /formation/sop/fil?shop=` | lectures, quiz, « vu faire » des 14 derniers jours |
| `GET /formation/sop/manuel?langue=` · `GET /formation/sop/manuel.pdf?langue=&dossier=` | toutes les SOP, contenu compris, et leur PDF (complet ou par famille) |
| `PUT /formation/sop/fiche/{id}` | publier une version : `{contenu, note, revalider, trad: {fr, nl}}` → `{version, aRevoir}` ; refus 400 si un texte manque dans une langue |
| `PATCH /formation/sop/fiche/{id}` | réglages sans nouvelle version : `competence {id, nom} \| null` (compétence du panel, `GET /competencies`), `partie` (ou `null` : déduite), `trad {fr\|nl: relue\|a_relire}`, `statut`, `poste`, `moment` (`ouverture\|journee\|apres-midi\|fermeture` ou `null` « au besoin », 400 sinon ; noté au journal), `dossier`, `code` |
| `POST /formation/sop/fiche` | nouvelle SOP `{code, dossier, type, poste, titre {fr, nl}, objectif?, moment?, contenu?}` (v1.0, à valider). Avec `contenu` (l'assistant de création, 06/11/2026) : la SOP entière d'un seul envoi — `pour`, `duree`, `sections[{titre, etapes[{numero, titre, texte, critique, photo, video}]}]`, `points_critiques`, `quiz` ; au moins une étape avec son texte ; le NL peut manquer (« à relire ») |
| `POST /formation/sop/photo` | une photo d'étape `{data: "data:image/jpeg\|png\|webp;base64,…"}` (8 Mo au plus, reconnue à sa signature, réduite à 1600 px en JPEG par GD) → `{photo: "u/<nom>.jpg", url}` ; gardée dans `public/uploads/sop/` |
| `GET /formation/sop/photo/{nom}` | une photo envoyée (publique, comme celles du dépôt) |
| `POST /formation/sop/importer` | range les SOP de `formation/data/formation/sops/` absentes de la base (n'écrase rien) |

**Tablette du poste** (ouvertes sans session du cockpit ; depuis le lot 5, chacune EXIGE la session de l'appareil —
PIN du magasin, voir § Formation · Tablettes des magasins — sinon **401** `{error, code: "appareil", appareil: true}` ;
le magasin est celui de cette session, le `shop` envoyé par la page est ignoré ; chaque écriture porte en plus un PIN
vérifié au panel ou un jeton signé de 4 h, valable seulement sur une tablette de son magasin) :

| Route | Rôle |
|---|---|
| `GET /formation/sop/tablette/init?poste=` | magasin (celui de l'appareil), personnes (sans PIN), SOP du poste · 409 tablette sans boutique du panel |
| `POST /formation/sop/tablette/identifier` | `{employe, pin}` → `{jeton, personne, suivi}` · 403 PIN incorrect · 429 après 5 essais (10 min) |
| `GET /formation/sop/tablette/moi?jeton=` | où en est la personne, SOP par SOP |
| `GET /formation/sop/tablette/sop/{id}` | la SOP en vigueur, FR et NL, quiz sans les réponses |
| `POST /formation/sop/tablette/lu` | `{jeton, sop}` |
| `POST /formation/sop/tablette/quiz` | `{jeton, sop, reponses[]}` → `{score, total, reussi, faux[]}` · 409 sur une SOP à valider |
| `POST /formation/sop/tablette/vu` | `{sop, employe, valideur, pin, decision: vu\|pas_encore, note}` — seule la responsable valide, jamais soi-même, quiz de la version exigé → `{statut, competence {nom, acquise, vues, total, panel {ok, deja?, erreur?}}}` — une compétence acquise est cochée au panel (`PUT /employees/{id}/competencies`, relue) |
| `PUT /formation/sop/tablette/langue` | `{jeton, langue}` |

## Formation · La formation continue — `formation/src/formation_continue.php` (22/11/2026)

Une FC = une ligne de `for_sop` (type `FC`, `categorie`, `statut` brouillon | a_valider | publiee, `photos_jours`) ; un
dossier par boutique (`for_fc_dossier`). Détail : `formation/docs/formation.md` § « La formation continue ».

| Route | Corps / paramètres | Réponse |
|---|---|---|
| `GET /formation/continue` | — | `{formations:[{id, code, titre, categorie, categorieLib, statut, statutLib, version, produit, photosJours, etapes, boutiques, validees, avancementMoyen, diffuseLe}], categories, statuts, types:{initiale, recyclages, lesDeux, continue, contenus}, magasins}` |
| `GET /formation/continue/{id}` | — | la ligne + `contenu`, `formations`, `postes`, `dossiers:[vue]`, `journal` |
| `POST /formation/continue` | `{titre:{fr, nl?}, categorie, objectif?, contenu?, produit?, photosJours?, formations?, postes?, aValider?}` | 201 `{ok, id, code, statut}` · 400 |
| `PATCH /formation/continue/{id}` | `{categorie?, statut?, produit?, photosJours?}` | `{ok, formation}` · 404 · 422 |
| `POST /formation/continue/{id}/diffuser` | `{shops?, echeance?, photosDu?}` | `{ok, diffusees:[shop], deja}` · 409 si pas validée |
| `GET /formation/continue/franchises?consultant=` | — | `{franchises:[{shop, nom, court, consultants, formations, aValider, enRetard, avancement, valideesMois}], consultants, consultant, reperes}` |
| `GET /formation/continue/franchise?shop=` | — | `{shop, nom, dossiers:[vue], aVenir, categories}` |
| `GET /formation/continue/dossier?id=` | — | la vue + `contenu` (version de la boutique), `modele`, `journal` |
| `PUT /formation/continue/dossier` | `{id, contenu?: {…}\|null, assignes?, echeance?, note?}` | `{ok, dossier}` · 409 si validée |
| `POST /formation/continue/dossier/avis` | `{photo, avis: conforme\|a_refaire, commentaire?}` | `{ok, dossier}` |
| `POST /formation/continue/dossier/valider` | `{id, mot?, forcer?}` | `{ok, archive:{id, titre}\|null, dossier}` · 409 pas terminée (sans `forcer`) ou déjà validée |
| `POST /formation/continue/dossier/renvoyer` | `{id, motif?}` | `{ok, dossier}` |
| `GET /formation/continue/photo?id=` | — | la photo (cockpit) |
| `GET /formation/continue/magasin?shop=` | — | `{nouveautes:[{id, code, titre, categorie, categorieLib, date, nouveau, lien}], nouveautesTotal, dossiers:[vue], reperes:{enRetard, enCours, aValider, validees, photoDuJour}, equipe}` · 403 magasin hors session |
| `GET /formation/continue/magasin/formation?shop=&id=` | — | la vue + `contenu` (version de la boutique) ; la première lecture pose `ouvert_le` · 404 hors de la boutique |
| `POST /formation/continue/magasin/avancement` | `{shop, id, personne, lu?, quiz?, vu?}` | `{ok, dossier}` (une personne nouvelle s'ajoute) |
| `POST /formation/continue/magasin/mise-en-place` | `{shop, id, annuler?}` | `{ok, dossier}` |
| `POST /formation/continue/magasin/photo` | multipart `shop, id, photo` (jpg, png, webp, heic ; 12 Mo) | `{ok, dossier}` · 409 sans photo demandée, déjà conforme ou validée |
| `GET /formation/continue/magasin/photo?shop=&id=` | — | une photo du dossier de cette boutique |

La vue d'un dossier : `{id, shop, magasin, fc, code, titre, categorie, categorieLib, statut, statutLib, retard, echeance,
assignes, adapte, adaptation:{note, par, le, contenu}, avancement:{pct, equipe, photos, complet}, photos:{jours,
conformes, refusees, manquantes, enAttente, du, fin, grille:[{jour, etat, photo, commentaire}], complet}, equipe,
miseEnPlace, termineLe, validation:{par, le, mot, archive}, diffuseLe, nouveau, version}`. `/formation/continue/magasin`
est dans `ACCES_FRANCHISE`. Le Professeur : outils `dossier_formation`, `formation_lire` (fcProfesseurDossier,
fcProfesseurLire). Tests : `php formation/bin/tests_formation_continue.php`.

## Formation · Tablettes des magasins — une seule tablette, PIN du magasin (`formation/src/tablettes.php`, lot 5, 06/11/2026)

Le PIN du MAGASIN ouvre l'appareil (session gardée : jeton envoyé en en-tête `X-Tablette`, ou cookie `ceo_tablette`
HttpOnly, SameSite=Lax) ; le PIN de l'employé signe ensuite (routes de la tablette du poste ci-dessus). Doc :
`formation/docs/formation.md` § Tablettes des magasins.

**Appareil** (publiques, avant l'authentification) :

| Route | Rôle |
|---|---|
| `GET /formation/sop/tablette/appareil[?shop=]` | ouvert : `{ouvert: true, magasin {id, nom, shop}, autreShop}` (`autreShop` : le lien demandait une autre boutique) · fermé : `{ouvert: false, prechoix {shop, nom} \| null}` (nom de la tablette active de cette boutique) |
| `POST /formation/sop/tablette/appareil/ouvrir` | `{pin}` (6 chiffres) → `{ok, jeton, magasin {id, nom, shop}}` + cookie · **401** `code: pin` (inconnu) / `archive` · **429** `code: essais` (5 erreurs par adresse IP en 15 min) / `suspendu` (10 erreurs en tout par heure ou 50 par jour) |
| `POST /formation/sop/tablette/appareil/fermer` | la session de cet appareil est révoquée, cookie effacé → `{ok}` |

**Gestion** — depuis le lot 6 (06/11/2026), chaque route EXIGE le **code de gestion** dans l'en-tête `X-Code-Gestion` **quand un code est configuré**
(sans code configuré, la gestion est ouverte : décision du client du 06/11/2026 ; la liste rend `codeExige: false`)
(en plus de la session du cockpit si l'authentification est activée ; en production elle ne l'est pas, et la liste
porte les PIN). Le code se compare à temps constant à la configuration (`TABLETTES_CODE`, puis `config.php ›
tablettesCode`). Refus, AVANT tout traitement (rien n'est lu ni écrit) :

| Cas | Réponse |
|---|---|
| code non configuré sur le serveur | aucun refus : la gestion est **ouverte** (06/11/2026 ; avant : 403 `gestion_fermee`) |
| en-tête absent | **403** `{error, code: "code_attendu"}` (pas compté comme un essai) |
| code faux | **403** `{error, code: "code_gestion"}`, après 0,4 s, compté (table `for_tablette_gestion_essai`, adresse IP hachée) |
| 5 codes faux par adresse en 15 min | **429** `{error, code: "essais"}` — même avec le bon code |
| 10 codes faux en tout par heure, ou 50 par jour | **429** `{error, code: "suspendu"}` — noté au journal une fois par heure, sans code |

Ces essais sont à part de ceux du PIN du magasin : ils ne bloquent ni l'ouverture ni l'usage des tablettes. Chaque
écriture rend la liste entière (forme de `GET`) et se journalise (« Formation », projet « Tablettes ») SANS le PIN :

| Route | Rôle |
|---|---|
| `GET /formation/tablettes` | reprend d'abord les magasins du CRM absents, puis `{magasins[{id, nom, shopId, boutique, pin, pinLe, archive, creeLe, creePar, reprisCrm, appareils[{id, appareil, creeLe, vuLe}], aujourdhui, memeBoutique}], boutiques[{id, nom}], crmDisponible, reprise {le, reprises[{id, nom, pinGarde, raison, sansBoutique, archive}], dejaLa} \| null, essais {ip15min, heure, jour}}` |
| `POST /formation/tablettes` | `{nom, shopId?}` → tablette créée avec un PIN neuf · 422 nom vide ou boutique illisible |
| `PATCH /formation/tablettes/{id}` | `{nom?, shopId? (null = aucune), archive?}` — clé absente = inchangée ; archiver déconnecte ses appareils · 404 · 422 |
| `POST /formation/tablettes/{id}/pin` | nouveau PIN (unique, ni `000000` ni suite) ; tous ses appareils sont déconnectés → `+ deconnectes` |
| `DELETE /formation/tablettes/appareils/{id}` | cet appareil devra retaper le PIN du magasin |
| `POST /formation/tablettes/reprise-crm` | reprend les lignes de `crm_mo_magasins` (même base) pas encore reprises (`crm_id`), même PIN quand il est lisible et libre → `+ bilan {disponible, reprises[], dejaLa}` |

## Formation · Manuel du réseau — le référentiel commun (`formation/src/referentiel.php`, 06/11/2026)

Le référentiel v25 (8 domaines, 36 sous-catégories) est la colonne vertébrale ; chaque SOP est un **standard** rangé
dans une sous-catégorie et étiqueté par phases et postes. Le CRM lit `GET /formation/ref` par `nl_cockpit_get` (même
accès que `/formation/v25`). Doc : `formation/docs/formation.md` § Manuel du réseau.

**`GET /formation/ref`** — le contrat de lecture :

```json
{
  "version": "2026-11-06T10:00:00+00:00",
  "phases":  [{"cle": "preouverture", "fr": "Pré-ouverture", "nl": "Vóór de opening"}],
  "postes":  [{"code": "P3", "fr": "Opérateur Vente", "nl": "Medewerker verkoop"}],
  "domaines": [{"code": "D5", "fr": "Opérations & Production", "nl": "Operaties & productie",
    "souscats": [{"cle": "D5.3", "fr": "Production", "nl": "Productie", "description": "…",
      "competences": ["C-PROD.Pain"], "formations": ["FO-07"], "checklists": ["AC-08"]}]}],
  "standards": [{"id": "eclairs", "code": "SOP-CUI-ECL-01", "fr": "Éclairs et choux", "nl": "Eclairs en soezen",
    "statut": "publiee", "version": "1.0", "souscat": "D5.3", "phases": ["preouverture", "operationnel"],
    "postes": ["P1", "P5"], "competences": ["C-PROD.Pâtisserie"], "formations": ["FO-08"], "checklists": [],
    "moment": "ouverture", "lien": "#/sop/eclairs"}],
  "formations":  [{"code": "FO-08", "fr": "Formation Pâtisserie technique", "nl": null, "controleur": "…", "frequence": "…",
    "phases": ["pre"], "postes": {"P1": "O", "P7": "R"}, "famille": "production", "competences": ["C-PROD.Pâtisserie"]}],
  "phasesFormation": [{"cle": "pre", "fr": "Pré-ouverture", "court": "Pré-ouverture", "nl": "Vóór de opening", "description": {"fr": "…", "nl": "…"}}],
  "famillesFormation": [{"cle": "production", "fr": "Production", "nl": "Productie"}],
  "competences": [{"code": "C-PROD.Pâtisserie", "famille": "C-PROD", "fr": "Pâtisserie technique", "nl": null,
    "description": "…", "formation": "FO-08", "standards": ["eclairs"],
    "panel": {"id": 123, "nom": "…", "etat": "valide"}}],
  "plans": [{"code": "PF-VEND", "fr": "Plan Vendeur / Vendeuse"}],
  "manques": {"competencesSansStandard": ["C-BARISTA.Espresso"], "standardsSansCompetence": [], "standardsSansSouscat": []},
  "formationUrl": ""
}
```

- `version` : date de la dernière écriture dans le référentiel (standards, sous-catégories, correspondances).
- `nl` vaut `null` quand il n'y a pas de texte néerlandais. Les libellés NL des phases, postes, domaines et
  sous-catégories sont à relire.
- `statut` d'un standard : `publiee`, `a_valider` ou `brouillon` (repris du CRM, pas encore relu — le CRM peut le masquer).
- `crmUrl` (19/11/2026) : l'adresse du CRM pour le QR code « suivre sa formation » du manuel de pré-ouverture : le
  réglage `crmFormationUrl` (l'adresse exacte de l'application) s'il est posé, sinon l'origine de `rec_api_url`
  (erp_cles), sinon vide.
- `GET /formation/ref/fiches` (19/11/2026) : les fiches techniques des produits pour le manuel « Fiches techniques » :
  `{produits: [{id, ref, nom, categorie, groupe, gamme: standard|saison|aucune, saisons, prix, dlvHeures, fiche}], total,
  manquent, erreurs}`. `fiche` résume la fiche technique du panel (`/products/{id}/technical-sheet/raw`, comme
  l'application cuisine) : ingrédients, étapes, emballage, compétences, allergènes, conservation, durée de vie, remise en
  température ; `null` si elle n'a pas pu être lue. Lues par lots (20 s par appel) et gardées six heures dans le dossier
  privé : tant que `manquent` > 0, rappeler. `?rafraichir=1` relit tout. `GET /formation/ref/fiches/photo/{id}` redirige
  vers la photo signée du panel (valable une heure, redemandée à chaque fois).
- `lien` : relatif au module Formation (`<base du module>/` + `lien` ouvre la fiche). `formationUrl` : le chemin du
  module (réglage `formationUrl`, sinon `config.php › formationUrl`, sinon `FORMATION_URL`), vide s'il n'est pas réglé.
- `panel.etat` : `valide` (choisie par une personne), `certain` (proposée automatiquement, sans ambiguïté), `propose`
  (à trancher), `aucun`. `panel.id` et `panel.nom` ne sont remplis que pour `valide` et `certain` : seules celles-là
  servent à cocher au « vu faire ».
- `?detail=1` (écrans du Cockpit) ajoute, sans rien retirer : `nlRelu` (domaines, sous-catégories) ; `type`, `trad`,
  `nbEtapes`, `partie`, `competencePanel` (standards) ; `partie`, `attendu` (formations) ; `checklistsConnues`,
  `competencesNonDecrites`.

| Route | Rôle |
|---|---|
| `GET /formation/ref` | le contrat ci-dessus |
| `PUT /formation/ref/standards/{id}` | `{souscat?, phases?, postes?, competences?, formations?, checklists?}` — clé absente = inchangée ; `souscat: null` retire. Chaque code est contrôlé contre le v25 (sous-catégories de `for_ref_souscat`, 4 phases, P1–P12, 56 compétences, 53 formations, checklists citées par les sous-catégories) → **422** `{error, invalides: {cle: [codes]}}` ; 404 standard inconnu → `{ok, standard}` |
| `PUT /formation/ref/formations/{FO-xx}` | `{phases: ['pre' \| 'ouv' \| 'con', …]}` (liste vide permise : la formation ne paraît plus dans le portail) → `{ok, code, phases}` ; 422 phase inconnue ou `phases` absent, 404 formation inconnue du v25. Journalisé |
| `GET /formation/ref/correspondance?rafraichir=1` | `panel {total, source, indispo, motif, lueLe}`, `lignes[]` (code, famille, fr, description, formation, `standards[{id, titre}]`, `etat`, `panel {id, nom}`, `score`, `propositions[{id, nom, score}]`, `tranche`, `majLe`, `majPar`), `liste[]` (compétences du panel et les codes qui y sont reliés), `couverture {valide, certain, propose, aucun, total, panelRelies, panelTotal, sansStandard}`, `auto` (bilan quand la table vide vient d'être proposée) |
| `PUT /formation/ref/correspondance/{code}` | `{panelId: id}` → `valide` (l'id doit exister dans la liste du panel, sinon 422) ; `{panelId: null}` → `aucun` (tranché). Code URL-encodé (`C-PROD.P%C3%A2tisserie`) ; 404 code inconnu du v25 |
| `POST /formation/ref/correspondance/proposer` | `{rafraichir?}` — relance la proposition automatique ; une ligne tranchée (`valide`, `aucun` choisi) n'est jamais réécrite → `{certain, propose, aucun, gardees, panel}` ; 503 si le panel est illisible |
| `PUT /formation/ref/souscats/{cle}` | `{nl?, description?}` — un NL enregistré ici passe « relu » ; 422 NL vide ou > 160 caractères |
| `POST /formation/ref/importer-crm` | reprend les procédures de `crm_mo_procedures` (même base) en SOP `brouillon` (id `crm-<id>`, source `crm:<id>`, idempotent), sauf AC-01, AC-02, AC-03 → `{disponible, reprises[{id, code, titre, souscat}], dejaLa[], ignorees[{…, raison}], photosNonReprises}` ; `disponible: false` quand la table n'est pas dans la base |
| `POST /formation/ref/importer-panel` | (lot 6) reprend les procédures opérationnelles du panel (`GET /operational-procedures`, puis chacune comme `GET /formation/procedure` : sections, pièces) en SOP `brouillon` — id `panel-<id>`, source `panel:<id>`, code `TFB-<id>` ; idempotent : pas reprise quand elle est déjà un standard (id, source, code `TFB-<id>` d'une reprise du CRM, ou SOP de même titre) ; une section vide ou à « 1 » est sautée ; phase = partie réglée dans le cockpit, sinon déduite (« Formation… », « Contrôle continu » → formation, le reste → opérationnel) ; sous-catégorie déduite du nom de la sous-catégorie puis de la catégorie du panel, sinon vide → `{disponible, reprises[{id, code, titre, souscat, phase, etapes}], dejaLa[{…, raison}], ignorees[{…, raison}], erreurs[{…, raison}], aClasser[{id, code, titre, categorie}]}` ; `disponible: false` + `message` sans compte du panel ; **502** quand la liste des procédures est illisible |

Chaque écriture est journalisée (`ceo_journal_entry`, type « Formation »).

**Les deux guides (lot 4b, `formation/src/referentiel_guides.php`)** — le Cockpit est l'éditeur du Guide pré-ouverture et du
Guide des formations et compétences ; le CRM les lit dans la même réponse. `GET /formation/ref` gagne trois clés
(rien n'est retiré du contrat ci-dessus) :

```json
{
  "preouverture": {"sections": [{"cle": "admin", "type": "points", "fr": "Démarches administratives et légales",
    "nl": "Administratieve en wettelijke stappen", "intro_fr": "Avant d’ouvrir…", "intro_nl": "Vóór de opening…",
    "points": [{"cle": "bce", "fr": "Inscription à la BCE (guichet d’entreprise)", "nl": "Inschrijving in de KBO (ondernemingsloket)",
      "qui": "franchise", "j": 90, "preuve_fr": "Extrait BCE", "preuve_nl": "Uittreksel KBO"}]}]},
  "blocs": [{"n": 7, "fr": "Production technique", "nl": "Technische productie", "role": "Formateur métier", "role_nl": "Vakopleider",
    "fo": "FO-03, FO-07, FO-08, FO-09, FO-12", "heures": 48,
    "items": [{"id": "C-PROD.Pain", "fr": "Pain et boulangerie technique", "nl": "Brood en technische bakkerij",
      "dfr": "Pétrissage, hydratation…", "dnl": "Kneden, hydratatie…", "fo": "FO-07", "phase": "pre", "bloq": true, "poles": true,
      "critere_fr": "Trois fournées de la gamme signature sans défaut…", "critere_nl": "Drie bakken…", "critere_propose": true,
      "renouvellement": 0, "heures": "", "fiche": "", "fiche_nom": "", "video": "", "profils": ["gerant"]}]}],
  "poles": {"fr": ["Finition", "Respect de la fiche technique", "Rapidité", "Propreté", "Organisation"],
    "nl": ["Afwerking", "Naleving van de technische fiche", "Snelheid", "Netheid", "Organisatie"], "repere": 4}
}
```

- Les textes de ces trois clés sont toujours des chaînes (`""` = pas de texte ; pas de `null`).
- `preouverture.sections[]` dans l'ordre du guide ; `type` : `points` (qui, échéance, preuve) ou `contacts` (le
  libellé = le rôle, `preuve_*` = le contact). `cle` d'une section ou d'un point : stable, jamais renommée (le CRM y
  relie ses points de countdown ; la section `admin` compte les démarches d'un dossier). `qui` : `franchise`,
  `atelier`, `ensemble`, `formateurs`. `j` : jours avant l'ouverture (entier, de −60 à 400) ou `null` (sans date).
- `blocs[]` : les 11 blocs dans l'ordre (`n` = 1…11, la variable `formateur_<n>` du guide imprimé), `heures` prévues
  (nombre). `items[]` dans leur ordre : `id` = le code `C-…` (compétence) ou `FO-…` (formation), clé des validations
  des formateurs dans le CRM. `phase` : `pre` (pré-ouverture), `ouv` (ouverture), `con` (continu). `bloq` : bloquante
  pour l'attestation ; `poles` : notée sur les 5 pôles. `critere_fr` / `critere_nl` = le critère « Réussi si… » en
  vigueur : l'accepté (réécrit), sinon la proposition — `critere_propose: true` tant qu'il n'est pas accepté.
  `renouvellement` en mois (0 = aucun), `heures` (texte libre), `fiche` et `video` (https, sinon `""`), `profils`
  parmi `gerant`, `vendeur`, `etudiant`, `multi`.
- `poles` : cinq noms par langue et le `repere` du réseau (0 à 5, 0 = aucun) tracé sur les graphiques.
- `?detail=1` ajoute : `majLe`, `majPar` (sections, blocs, points), `heures_semis` (blocs), `critere_prop_fr`,
  `critere_prop_nl`, `semis` (`{phase, bloq, poles, renouvellement, profils}` du départ) (points), `guidesReprise` (bilan
  de la reprise des réglages du CRM), `guidesQui`, `guidesProfils`.
- `version` tient compte des écritures dans les deux guides.

| Route | Rôle |
|---|---|
| `PUT /formation/ref/preouverture` | `{sections: [{cle, type, fr, nl, intro_fr, intro_nl, points: [{cle, fr, nl, qui, j, preuve_fr, preuve_nl}]}]}` — le guide ENTIER, dans son ordre (remplace tout, dans une transaction). Une `cle` vide reçoit une clé neuve tirée du libellé ; une clé existante est gardée. **422** `{error, invalides: [messages]}` (rien n'est écrit) : guide vide, section ou point sans libellé français, `qui` inconnu, `j` hors de −60…400, plus de 20 sections ou de 60 points par section → `{ok, sections}` |
| `PUT /formation/ref/blocs/{n}` | `{fr?, nl?, role?, role_nl?, fo?, heures?, ordre?: [ids]}` — clé absente = inchangée ; `ordre` = les points du bloc, chacun une fois, dans leur nouvel ordre ; 422 `invalides {cle: [..]}` ; 404 bloc inconnu → `{ok, bloc}` |
| `POST /formation/ref/blocs/{n}/items` | `{id, fr, nl?, dfr?, …}` — un point de plus, à la fin du bloc (`id` : lettres, chiffres, point, tiret ; 60 caractères) ; 409 si l'`id` existe déjà → `{ok, item}` |
| `POST /formation/ref/blocs/{n}/accepter` | accepte d'un coup les critères encore proposés du bloc → `{ok, acceptes}` |
| `PUT /formation/ref/items/{id}` | `{fr?, nl?, dfr?, dnl?, fo?, phase?, bloq?, poles?, critere_fr?, critere_nl?, accepter?, renouvellement?, heures?, fiche?, fiche_nom?, video?, profils?, bloc?}` — clé absente = inchangée. `critere_fr` non vide = critère accepté (réécrit), vide = retour à la proposition ; `critere_nl` seul exige un critère accepté ; `accepter: true` accepte la proposition telle quelle ; `bloc` déplace le point à la fin d'un autre bloc. `fo` : `FO-<n>` ou vide ; `fiche`, `video` : https seulement ; `renouvellement` 0…60 ; 422 `invalides {cle: [..]}` ; 404 → `{ok, item}`. `{id}` URL-encodé (`C-PROD.P%C3%A2tisserie`) |
| `DELETE /formation/ref/items/{id}` | retire un point (les validations déjà faites dans le CRM gardent la leur) → `{ok, id}` |
| `PUT /formation/ref/poles` | `{fr?: [5], nl?: [5], repere?}` — un nom vide reprend celui de départ ; `repere` de 0 à 5 ; 422 → `{ok, poles}` |

Chaque écriture des deux guides est journalisée (`ceo_journal_entry`, type « Formation »).

**Effets sur les routes des SOP** : chaque SOP rendue par `/formation/sop/*` porte `classement {souscat, phases,
postes, competences, formations, checklists}` ; chaque personne de la tablette porte `postesV25` ; `PATCH
/formation/sop/fiche/{id}` accepte `statut: brouillon` ; un brouillon n'est ni dans `tablette/init`, ni lisible par
`tablette/sop/{id}` (404), ni dans `manuel` / `manuel.pdf`. `POST /formation/sop/tablette/vu` rend en plus
`competences[{code, nom, acquise, vues, total, panel {id, nom, etat} | null, coche {ok, deja?, erreur?} | null}]` : les
codes `C-…` de la SOP acquis et reliés au panel y sont cochés ; `competence` garde la même forme (le premier code
acquis et relié, sinon l'ancienne compétence du panel de la SOP en repli).

## 1. Endpoints

| Clé | Endpoint | Alimente |
|---|---|---|
| `meta` | `GET /meta` | en-tête, marque, utilisateur, exercice, seuils |
| `leviers` | `GET /referentiels/leviers` | pastilles levier, Paramètres |
| `kpis` | `GET /referentiels/kpis` | listes KPI des assistants |
| `emailTemplates` | `GET /referentiels/email-templates` | relances, Paramètres |
| `projTemplates` | `GET /referentiels/con_project-templates` | assistant Nouveau projet |
| `stores` | `GET /stores?statut=tous` | tous les écrans magasins |
| `perf` | `GET /stores/perf?granularite=mois&annees=2025,2026` | Tableau, Heatmap, Objectifs, Suivi budget, Marge |
| `budgets` | `GET /stores/budgets?exercice=2026` | Suivi budget magasin, cumul réseau |
| `targets` | `GET /targets` | Objectifs de CA (1/3/5 ans) |
| `consultants` | `GET /consultants` | Tâches consultants, Reporting |
| `suppliers` | `GET /fournisseurs` | Tâches consultants |
| `projects` | `GET /projects` | Projets, Tâches consultants |
| `reporting` | `GET /reporting` | Reporting automatisé |
| `journal` | `GET /journal` | Journal |
| `products` | `GET /products/scoring?periode=AAAA-MM` | Scoring produits |
| — | `GET /scouting/reseau` | Magasins du réseau (Développement commercial, Prospection) : position (fiche Google, ou pointée dans l'Étude de faisabilité du CRM) et CA réel des douze derniers mois clos ; `panier` : panier moyen TTC du réseau et par magasin (même source que l'écran Exploitation, mois en cours, gardé un jour) |
| — | `GET /ventes/stats?shop=&vue=&date=` | Les heures de la période, le top de chaque heure, et `categories[]` : CA, coût matière, marge brute, taux, part, `groupe`, et `produits[]` de chaque catégorie (id, nom, q, v, c, m, taux, part dans la catégorie) — la liste groupe › catégorie › produit du dashboard magasin. `bundles` (10/10/2026) : les produits de la catégorie « Bundle », groupe « Bundle & Promotion », vendus sur la période. Il donne `{n, pieces, ca, taux, part, lignes[{id, nom, cat, q, v, prix, c, m, taux, heures{h: q}, premiere, derniere}]}`, trié par quantité. Le dashboard opérationnel l'affiche à côté des ventes par catégorie, sans colonne d'heures, avec la composition lue dans la recette du bundle (`/analyse/produits/recette`). `GET /exploitation/bundles/sonde` lit en lecture seule les promotions bundle et buy X get Y du panel (`/admin/promotions/...`) : au 10/10/2026, le compte API reçoit 403. |
| — | `GET /ventes/stats/reseau?vue=jour\|semaine\|mois&date=` | Les ventes de produits de tout le réseau (04/11/2026), sous le tableau des magasins du Résultat. `produits[]` : `{id, pid, nom, cat, groupe, portion, q, v, prix, m, taux, vChiffre, vSans, nSans, part, magasins[{s, q, v, m}]}` — une portion (½, ¼) est une ligne à part (`id` = « produit:portion », `portion: true`), `m` et `taux` sur les ventes chiffrées, `nSans` = magasins où le produit est vendu sans coût. `magasins[]` : `{shop, nom, jours, joursLus, instantanes, joursManquants, ca, refs, sansCout[{id, nom, cat, q, v}], nSansCout, caSansCout}`. `totaux` : `{refs, portions, q, ca, m, taux, vChiffre, nSansCout, caSansCout}` ; `lecture` : `{complet, ticketsLus, rechiffres, secondes}`. Relevés gravés lus tels quels ; les autres jours relus dans un budget commun (1 500 tickets, 45 s), le plus récent d'abord et magasin par magasin ; un relevé périmé sert quand le budget est épuisé (`instantanes`). Ventes sans coût rechiffrées à la recette du moment (`svRechiffrer`). Les bundles restent dans leur catégorie. |
| — | `GET /historique/ventes` | (siège seul) L'historique des ventes sur 18 mois, que lit l'assistant du dashboard (14/11/2026, `panel/src/historique_ventes.php`) : `{depuis, jusqua, joursParMagasin, avancement (%), complet, magasins[{magasin, joursLus, depuis, jusqua, tickets, ticketsSansLignes}]}`. Tables `panel_hist_jour` (un jour-magasin lu : tickets, CA, part pro), `panel_hist_heure` (le même, heure par heure) et `panel_hist_produit` (produits vendus heure par heure : quantité, ventes TTC, part pro), remplies depuis les tickets du panel (`/shops/{id}/transactions?date=` puis `/transactions/{id}?include=products`). Moisson de nuit : `panel/bin/historique_moisson.php` (cron `/etc/cron.d/cockpit-historique`, toutes les dix minutes de 20 h à 6 h, 4 000 appels et 8 minutes au plus par passe), d'hier vers le passé. |
| — | `POST /historique/ventes/moisson {budget?}` | (siège seul) Une passe forcée : 1 500 appels et 50 s au plus. Rend `{ok, joursFaits, appels, echecs, joursRestants, plusAncienLu, secondes, etat}`. |
| — | (relevé des tickets `svP{shop}:{date}`) | Lu une fois par jour et par magasin, la journée en cours relue toutes les dix minutes. Depuis le 05/10/2026, la relecture est **incrémentale** : le relevé garde ses tickets (`ids`), la liste du jour se relit (un appel) et seuls les tickets nouveaux se lisent (un appel chacun) ; mesuré avant, 298 tickets relus à Corbais, 8 s. Un ticket déjà lu qui a disparu de la liste (annulé) fait tout relire. `produits.ticketsLus` compte les tickets lus pendant l'appel. |
| `fbRegles` | `GET /referentiels/facebook-regles` | Contrôle posts Facebook — pack de règles |
| `fbPosts` | `GET /facebook/posts` | Contrôle posts Facebook — posts, écarts, décisions |

### `/meta`

```json
{
  "reseau": { "nom": "L'Atelier by", "sousTitre": "Cockpit CEO — Réseau" },
  "utilisateur": { "initiales": "GB", "nom": "G. Baert", "role": "CEO · admin" },
  "aujourdhui": "2026-07-31",
  "dateLabel": "Vendredi 31 juillet 2026",
  "periodeLabel": "Données : juillet 2026",
  "exercice": 2026,
  "moisLabels": ["Jan","Fév","Mar","Avr","Mai","Juin","Juil","Août","Sep","Oct","Nov","Déc"],
  "seuils": { "food": 32, "labour": 33, "overhead": 13.5, "royalties": 3, "financieres": 2.2 },
  "contribOuverture": 210000,
  "notes": { "objectifsOuverture": "Dont contribution attendue de l'ouverture de Knokke (oct.–déc.) : env. 210 k€." }
}
```

### `/stores`

```json
[{ "id": "cha", "code": "BXL-CHA", "nom": "Bruxelles — Châtelain", "fr": "M. Lambert",
   "zone": "Bruxelles", "status": "Ouvert", "opened": "2019-03", "valT": 920000, "panier": 11.8 }]
```

`status` ∈ `Ouvert` | `En ouverture` | `Fermé`. Seuls les `Ouvert` entrent dans les cumuls réseau.

### `/stores/perf` — une ligne par magasin et par mois

```json
[{ "storeId": "cha", "annee": 2026, "mois": 7,
   "ca": 96600, "caBudget": 102900, "margeNette": 15200, "margePct": 0.158,
   "tickets": 8181, "panierMoyen": 11.81,
   "foodCostPct": 31.4, "labourCostPct": 32.8, "overheadPct": 13.2, "valorisation": 861000 }]
```

`mois` est 1–12. Un mois non encodé : ligne absente, ou valeurs réelles à `null` avec `caBudget` renseigné.

`caTheoriqueAn` = chiffre d'affaires annuel théorique issu de l'étude de marché du point de vente
(potentiel de la zone de chalandise), indépendant du budget validé avec le franchisé. Le client le
répartit sur les mois au prorata de la saisonnalité du budget et le compare au réel et au budget.
`etudeMarche.date` date la dernière étude ; une étude de plus de 24 mois est signalée comme à
rafraîchir.

### `/stores/budgets` — le budget validé par le consultant

```json
[{ "storeId": "cha", "exercice": 2026, "moisEncodes": 7, "moisTotal": 12,
   "dernierEncodage": "2026-08-04", "panierEngagement": 12.74,
   "caTheoriqueAn": 1620000,
   "etudeMarche": { "date": "2025-09-15", "source": "Étude de marché — zone de chalandise 10 min",
                    "potentielMenages": 4850 },
   "charges": [
     { "poste": "Matières premières", "levier": "food-cost", "pctBudget": 32, "champReel": "food" },
     { "poste": "Rémunérations & charges sociales", "levier": "labour-cost", "pctBudget": 33, "champReel": "labour" },
     { "poste": "Services & biens divers", "levier": "overhead-cost", "pctBudget": 13.5, "champReel": "overhead" },
     { "poste": "Royalties", "levier": "", "pctBudget": 3, "champReel": null },
     { "poste": "Charges financières", "levier": "", "pctBudget": 2.2, "champReel": null }
   ] }]
```

`champReel` désigne le champ de `/stores/perf` qui porte le réel du poste ; `null` = le poste
suit le CA au pourcentage budgété. L'ordre du tableau `charges` est l'ordre affiché.

### `/stores/budget-notes` — les annotations mensuelles d'un exercice

`GET /stores/budget-notes?shop=cha&exercice=2026`

```json
{ "shop": "cha", "exercice": 2026,
  "auteurs": ["franchise", "consultant", "marque"],
  "mois": { "6": { "franchise":  { "texte": "Chantier de voirie devant la boutique tout le mois.",
                                   "par": "M. Dupuis", "le": "2026-07-02 09:14:00" },
                   "consultant": { "texte": "…", "par": "S. Verhoeven", "le": "2026-07-08 16:40:00" } } } }
```

Le tableau du suivi budget dit CE QUI s'est passé, jamais POURQUOI : un mois à −24 % se lit
autrement selon qu'on tenait la caisse, qu'on est passé en visite ou qu'on a lancé la campagne.
D'où **trois voix par mois**, une par intervenant, et une impression qui les emporte.

`mois` est un objet indexé par numéro de mois (`"1"` … `"12"`) ; **les mois sans annotation sont
absents**, et une annotation vide n'est jamais rendue — un texte vide est une annotation effacée,
pas une annotation blanche. `par` et `le` peuvent valoir `null` sur une ligne écrite avant que
l'auteur ne soit connu.

Écriture : `POST /stores/budget-note` avec `{ shop, exercice, mois, auteur, texte, par }`.
`auteur` ∈ `franchise | consultant | marque`, `mois` ∈ 1–12, `texte` plafonné à 2 000 caractères ;
**un texte vide SUPPRIME la ligne**. Rend `{ ok: true, texte, par, le }`. Le serveur écrit
`con_shop_month_note` (clé `shop_id, year, month, auteur`) et crée la table au premier appel si
elle manque — une installation qui n'a pas repassé `schema.sql` répond donc normalement.

### `/exploitation/notes` — la note du jour d'un magasin

`GET /exploitation/notes?shop=2&date=2026-09-28`

```json
{ "shop": "2", "jour": "2026-09-28",
  "note": { "jour": "2026-09-28", "texte": "Kermesse de l'école en face, file dès 7 h.", "par": "Sophie", "le": "2026-09-28 13:05:00" },
  "semaine": { "du": "2026-09-28", "au": "2026-10-04", "notes": [ { "jour": "2026-09-28", "texte": "…", "par": "Sophie", "le": "…" } ] },
  "n1":      { "du": "2025-09-29", "au": "2025-10-05", "notes": [ { "jour": "2025-10-03", "texte": "Four 2 en panne toute la matinée.", "par": null, "le": "…" } ] } }
```

Le dashboard journalier dit ce qui s'est passé en chiffres ; la note dit pourquoi. `semaine` est
la semaine du lundi au dimanche qui contient `date`, avec toutes ses notes (celle du jour comprise) ;
`n1` est la même semaine **décalée de 364 jours** — le même jour de semaine, comme les ventes face
au N-1 partout ailleurs. `note` vaut `null` sans note ce jour-là. `par` est un prénom libre, `null`
si la note n'est pas signée.

Écriture : `POST /exploitation/note` avec `{ shop, jour, texte, par }`. Une note par magasin et par
jour ; `texte` plafonné à 2 000 caractères, `par` à 120 ; **un texte vide SUPPRIME la note**. Rend
`{ ok: true, note: { jour, texte, par, le } }` (ou `{ ok: true, vide: true }`). Le serveur écrit
`panel_shop_day_note` (clé `shop_id, jour`) et crée la table au premier appel si elle manque.

### `/marketing/objectifs-produits` — l'objectif en pièces d'une campagne, magasin par magasin

`GET /marketing/objectifs-produits?campagne=12&date=2026-10-19` (sans `campagne` : celle en cours à la date, sinon la
dernière commencée ; `date` sert aux tests, aujourd'hui par défaut)

```json
{ "date": "2026-10-19", "campagnes": [ { "id": 12, "nom": "Tartes aux pommes", "debut": "2026-10-01", "fin": "2026-10-31", "statut": "En cours" } ],
  "campagne": { "id": 12, "nom": "…", "debut": "…", "fin": "…" },
  "produits": [ { "id": 1043, "nom": "Pommes Tranches", "categorie": "Tartes" } ],
  "magasins": [ { "id": "5", "nom": "Atelier by Harmonie - Sombreffe",
                  "clientsMois": { "clients": 4312, "periode": "septembre 2026", "source": "mois" },
                  "objectif": 500,
                  "bilan": { "objectif": 500, "vendu": 214, "ceJour": 9, "pct": 42.8, "attendu": 59.3, "etat": "retard",
                             "reste": 286, "ilFaut": 26, "rythme": 13.2, "projection": 359,
                             "jours": { "ouverts": 27, "passes": 16, "restants": 11, "calendrier": 31 },
                             "parProduit": [ { "id": 1043, "nom": "Pommes Tranches", "q": 96 } ],
                             "parJour": { "2026-10-01": 12 }, "manquants": 0, "aSuivre": false } } ],
  "reseau": { "objectif": 2150, "vendu": 1320, "ceJour": 60, "pct": 61.4, "attendu": 59.3, "etat": "avance", "rythme": 82,
              "ilFaut": 75.5, "projection": 2222, "enRetard": 2, "avecObjectif": 4,
              "parProduit": [ … ], "cumul": [ { "date": "2026-10-01", "jour": 88, "cumul": 88 } ] } }
```

Les ventes sont les **tickets gravés jour par jour** pour le dashboard (`svP…`) : un produit compte s'il est dans
la liste de la campagne, quel que soit le magasin. `attendu` est linéaire sur les **jours ouverts** (un jour passé
est ouvert s'il a vendu ; un jour à venir suit le rythme de semaine des quatre dernières). `etat` ∈ `sans`
(pas d'objectif) · `atteint` · `avance` (≥ attendu) · `clous` (attendu − 8 points) · `retard`. `rythme` : moyenne
des sept derniers jours ouverts clos ; `projection` = vendu + rythme × jours restants ; `ilFaut` = reste ÷ jours
restants. `clientsMois` est une information pour poser l'objectif : le dernier mois clos encodé, sinon les trente
derniers jours gravés ; `null` si rien n'est connu. `magasins` liste **tous les magasins actifs** ;
`horsPerimetre: true` marque ceux que le module marketing n'a pas mis dans la campagne — l'objectif s'y
pose quand même, et c'est l'objectif posé qui fait foi pour le dashboard.

`GET /marketing/catalogue?q=pomme` — la recherche du multiselect : `{ q, mois, produits: [ { id, nom, categorie, volume } ] }`,
`volume` étant ce que le réseau a vendu le dernier mois clos (tranches déjà gravées ; 0 si inconnu). Deux
caractères au moins ; 80 résultats au plus, par catégorie puis volume.

Écriture : `PUT /marketing/campagnes/{id}/produits` avec `{ produits: [ { id, nom, categorie } ], objectifs: { "5": 500, "3": "" } }`.
Chaque clé absente laisse l'autre intacte ; **la liste des produits remplace la précédente** ; un objectif vide ou
nul **efface** la ligne. `?journal=0` pour les écritures automatiques. Tables `mar_campagne_produit`
(clé `campagne_id, product_id`) et `mar_campagne_objectif_produit` (clé `campagne_id, shop_id`), créées au premier appel.

`GET /exploitation/objectifs-produits?shop=5&date=2026-10-19` — la jauge du dashboard magasin : `{ shop, date,
campagnes: [ { id, nom, debut, fin, produits, …bilan } ] }`, une entrée par campagne en cours ce jour-là où le
magasin a un objectif et la campagne des produits ; vide sinon. Même `bilan` que ci-dessus, sans `parJour`.

### `/creux` et `/promo` — les jours creux : la carte, le catalogue des mécaniques, les promotions

`GET /creux?shop=5&semaines=4` (`jusqua=YYYY-MM-DD` pour les tests) — la carte jour de semaine × heure d'un magasin
sur ses N dernières semaines pleines (lundi → dimanche), lue dans les heures gravées (`svH…`) :

```json
{ "shop": "5", "nom": "Atelier by Harmonie - Sombreffe", "semaines": 4, "du": "2026-08-31", "au": "2026-09-27", "joursLus": 24,
  "ouverts": { "2": true, "3": true }, "moyenne": 188.8, "seuil": 0.7, "heures": [6, 7, …, 18],
  "cells": { "2:14": { "ca": 74.1, "tk": 7.2, "n": 4 } },
  "blocs": [ { "jours": [2, 3, 4, 5], "heures": [14, 15, 16, 17], "heureDe": 14, "heureA": 17, "nom": "Mardi, Mercredi, Jeudi, Vendredi, 14 – 18 h",
               "caH": 80.6, "tkH": 8.1, "panier": 10.0, "part": 43, "potentiel": 3542, "cases": 16 } ],
  "midi": { "tkH": 18.2, "panier": 15.8 },
  "reseau": [ { "id": "4", "nom": "Atelier by - Halle", "moyenne": 187.2, "bloc": { … } } ],
  "sections": { "matin": "Matin (avant 11 h)", … }, "leviers": { "trafic": { "nom": "Trafic", "quoi": "…", "kpi": "…" }, … } }
```

Une case est la moyenne des jours ouverts de ce jour de semaine (un jour compte s'il a vendu). `blocs` : les creux
détectés (en semaine si au moins trois jours sont sous le seuil, samedi, dimanche ; heures 8 – 17 contiguës sous
`seuil × moyenne`). `potentiel` = ce que rapporterait par mois le créneau remonté à 70 % de la moyenne du magasin
(× 4,3 semaines). `reseau` : le creux principal de chaque magasin actif, sur sa propre moyenne.

`GET /promo/mecaniques` — le catalogue, semé depuis `shared/src/data/promo_mecaniques.json` (24 fiches) si la table est vide :
`{ mecaniques: [ { id, code, levier, type, nom, regle, habitude, sections: ["apres-midi"], jours: ["lun", …],
declencheur: ["c:Tartes"], article: ["p:1045|Pommes Crème"], offre, prix, remisePct, margeMin, mesure, canaux: [],
caisse, note, margeGarde, actif, ordre, majLe, majPar, enCours } ], leviers, sections, jours, types, offres, canaux }`.
`enCours` : combien de promotions en cours s'en servent. Les sélecteurs : `g:Nom` (groupe), `c:Nom` (catégorie),
`p:<id>|<libellé>` (produit) — la partie après `|` n'est qu'un libellé.

Écritures du catalogue : `POST /promo/mecaniques` (création, corps = la fiche), `PUT /promo/mecaniques/{id}` (`?journal=0`
pour ne pas journaliser), `POST /promo/mecaniques/{id}/dupliquer` → `{ ok, mecanique }`, `DELETE /promo/mecaniques/{id}`
(**409** si une promotion en cours s'en sert : on désactive à la place), `PUT /promo/mecaniques/ordre { ids: [] }`.

`GET /promo/recherche?q=pom` — la barre de recherche des multiselects : `{ q, resultats: [ { sel, nom, type, info } ] }`,
`type` ∈ groupe · catégorie · produit, groupes et catégories d'abord. Deux caractères au moins.

`GET /promo/propositions?shop=5&levier=panier&jours=2,3,4,5&hde=14&ha=17` — les mécaniques actives du levier qui
s'appliquent aux sections du créneau, chiffrées pour le magasin sur ses tickets gravés (`svP…`) des quatre dernières
semaines, mêmes jours, mêmes heures :

```json
{ "fenetre": { "du": "2026-08-31", "au": "2026-09-27", "joursLus": 16, "manquants": 0 }, "ticketsLus": 1600,
  "propositions": [ { "mecanique": { … }, "jourOk": true,
      "article": { "parJour": 28, "caParJour": 61.4, "refs": 1, "margePct": 78.3, "prixMoyen": 2.4 },
      "declencheur": { "parJour": 3, "refs": 1 },
      "chiffres": { "prix": 6.5, "remisePct": 14, "margeApres": 78.3, "margeEur": 5.1, "seuilParJour": 5.8, "margeGardee": true },
      "attache": { "taux": 41.2, "mois": "août 2026" } } ] }
```

`margePct` vient des coûts de recette gravés avec les tickets (null si inconnus) ; `seuilParJour` : les ventes en plus
qu'il faut chaque jour pour payer la remise sur ce qui se vend déjà ; `attache` (si le module croisements est là) :
la part des tickets du déclencheur qui contiennent déjà l'article, le dernier mois clos, sur la section du créneau.

`GET /promo?shop=5&date=2026-09-28` (sans `shop` : tout le réseau) — les promotions et leur effet :
`{ promos: [ { id, shop, magasin, mecaniqueId, levier, type, nom, regle, jours: [2, 3], heureDe, heureA, du, au,
declencheur, article, offre, prix, remisePct, canaux, note, cible, ref: { caH, tkH, jours }, statut, active,
effet: { caH, tkH, joursLus, deltaCaPct, deltaTkPct, parJour: { "2026-09-15": { caH, tkH } }, verdict, verdictLib } } ], leviers }`.
La **référence est gelée à l'adoption** : les quatre semaines d'avant `du`, mêmes jours, mêmes heures. `effet` compare
le créneau depuis `du` à cette référence ; `verdict` ∈ `tot` (moins de 5 jours lus) · `garder` (ΔCA ≥ 8 %) · `ajuster`
(≥ −3 %) · `arreter`. `statut` ∈ brouillon · en_cours · terminee · arretee.

`POST /promo` — adopter : `{ shop, mecaniqueId, nom, levier, type, regle, jours: [2, 3, 4, 5], heureDe: 14, heureA: 17,
du, au, declencheur: [], article: [], offre, prix, remisePct, canaux: [], note, cible, statut }` → `{ ok, promo }` (avec sa
référence calculée). `PUT /promo/{id}` change `statut`, `note`, `cible`, `canaux`, `nom`, `regle`, `au` ;
`DELETE /promo/{id}` n'efface qu'un brouillon. Tables `mar_promo_mecanique` et `mar_promo`, créées au premier appel.

`GET /exploitation/promos?shop=5&date=2026-09-29` — la carte du dashboard magasin : `{ shop, date, promos: [ { …,
ceJour, effet, creneau } ] }`, les promotions en cours dont la période couvre la date ; `ceJour` dit si ce jour de
semaine est un jour du créneau.

### `/exploitation/temps-morts` — les temps morts du dashboard magasin

`GET /exploitation/temps-morts?shop=5&date=2026-10-30&seuil=10` — l'onglet « Temps morts » du dashboard. Un temps mort :
un trou d'au moins `seuil` minutes (5, 10 ou 15 ; 10 par défaut) entre deux tickets qui se suivent, entre le premier et
le dernier ticket du jour. Mesuré sur l'heure de chaque ticket (`insert_timestamp` de la liste
`/shops/{id}/transactions?date=`) ; tous les tickets comptent, comptoir et pro. Un ticket à `isole` minutes ou plus du
suivant en début ou en fin de journée est écarté (`isoles`, `ecartes` en secondes depuis minuit). Les heures des tickets
se gravent sous `tmT{shop}:{date}` (`{ q, t: [secondes…], pro }`) : une journée close ne se relit plus, la journée en
cours toutes les dix minutes ; 24 listes au plus lues par appel, `manquants` dit ce qui reste.

```json
{ "shop": 5, "date": "2026-10-30", "seuil": 10, "seuils": [5, 10, 15], "isole": 45,
  "jour": { "date": "2026-10-30", "etat": "lu", "ferme": false, "tickets": 126, "isoles": 2, "debut": "07:03", "fin": "17:50",
            "ouvert": 648, "nb": 18, "mort": 307, "pct": 47.5, "plusLong": { "min": 37.2, "de": "15:04", "a": "15:41" },
            "heures": { "7": { "ouvert": 57.0, "mort": 33.6, "pct": 59.0, "nb": 2, "tk": 15 } },
            "ticks": [25380, 25740], "trous": [[25380, 26100]], "ecartes": [18600, 68018] },
  "habitude": { "dates": ["2026-10-23", "2026-10-16", "2026-10-09", "2026-10-02"], "jours": 4, "nb": 21.0, "mort": 339,
                "ouvert": 719, "tickets": 137, "pct": 47.1, "plusLong": 37.5 },
  "semaine": { "du": "2026-10-26", "au": "2026-11-01",
               "jours": [ { "date": "2026-10-26", "etat": "lu", "nb": 18, "mort": 284, "pct": 45.3, "…": "…" },
                          { "date": "2026-11-08", "etat": "avenir" } ],
               "moyenne": { "jours": 7, "nb": 16.1, "mort": 271, "ouvert": 621, "tickets": 134, "pct": 43.7, "plusLong": 37.2 } },
  "semainePrecedente": { "du": "2026-10-19", "au": "2026-10-25", "moyenne": { "jours": 7, "nb": 18.3, "…": "…" } },
  "manquants": 0, "source": "…" }
```

`etat` d'un jour : `lu`, `encours` (aujourd'hui), `ferme` (moins de deux tickets), `nonlu` (le panel n'a pas répondu),
`avenir`. Minutes : `ouvert`, `mort` ; `pct` = minutes mortes ÷ minutes entre le premier et le dernier ticket ; par heure,
`nb` compte les trous qui y commencent et `tk` les tickets. Les moyennes (`habitude`, `semaine.moyenne`,
`semainePrecedente`) ne prennent que les journées closes ; `plusLong` y est le plus long trou de la période.

### `/exploitation/pro` — les clients pro (B2B) du dashboard magasin

`GET /exploitation/pro?shop=5&date=2026-09-29` — ce que les tickets du panel disent des ventes aux sociétés. Un ticket
porte `is_client_b2b`, `will_be_invoiced`, `deferral_payment` : rien d'autre que l'API du panel (ni la table client, ni
le webshop). Un ticket sans client pro est une vente comptoir. **Aucun nom de compte ne sort** : le panel range sous
« société » des noms de personnes, l'écran ne montre que l'heure et le montant de chaque ticket pro (demande du
03/10/2026). Le relevé ne garde qu'une clé de compte (`c{id_client}` quand le ticket porte l'identifiant, sinon
`h{empreinte du nom}`) pour compter les sociétés servies.

```json
{ "shop": 5, "date": "2026-09-29",
  "jour": { "ca": 4828.39, "tickets": 300, "caPro": 269.99, "ticketsPro": 4, "societes": 3, "panierPro": 67.5, "panierComptoir": 15.4,
            "part": 5.6, "aFacturer": 240.82, "differes": 1, "heures": { "8": [111.0, 2] },
            "liste": [ { "heure": "07:13", "montant": 83.4, "facture": true, "differe": false } ] },
  "mois": { "du": "2026-08-31", "au": "2026-09-29", "jours": 26, "manquants": 0, "caPro": 7980.68, "ca": 108619.68, "part": 7.3,
            "ticketsPro": 65, "tickets": 6600, "panierPro": 122.78, "societes": 9, "ticketsSansCompte": 0 },
  "serie": [ { "j": "2026-08-31", "ca": 4120.5, "caPro": 310.2, "tickets": 280, "ticketsPro": 3 } ],
  "appels": 1, "source": "…" }
```

`jour` est `null` si les tickets du jour ne sont pas lus (panel muet). `mois` couvre les 30 jours jusqu'à la date, sur les
jours lus ; `manquants` compte les jours sans lecture, `serie[].ferme` marque un jour sans ticket. `aFacturer` additionne
les tickets pro marqués à facturer ; `differes` compte ceux en paiement différé. `jour.societes` et `mois.societes`
comptent les comptes distincts (par clé, jamais par nom) ; `mois.ticketsSansCompte`, les tickets pro sans client
identifiable. Les jours gravés avant le 03/10/2026 portent encore le nom sous la clé : il ne sort pas, et un jour en
cours se regrave à la lecture suivante.

Le pro d'un jour se lit dans la **liste** des tickets (`/shops/{id}/transactions?date=`, un appel par jour et par magasin)
et se grave sous `b` dans le relevé du jour (`svP{shop}:{date}`), à côté des produits : la moisson des tickets le pose au
passage, le cron complète les jours gravés avant cette lecture (`vpMoisson`, 40 listes par battement), le dashboard en
relit au plus 8 à la demande. Un jour en cours se relit toutes les dix minutes.

**Le split pro / comptoir dans Résultat.** `GET /exploitation/jour` ajoute à chaque magasin ouvert et au réseau
`caPro`, `ticketsPro`, `panierPro`, `caComptoir`, `ticketsComptoir`, `panierComptoir`, `partPro` (et `proMagasins` au
réseau). La liste des tickets du jour part dans le même lot parallèle que le reste, sauf si le relevé `svP` l'a déjà.
Le comptoir est le CA de la ligne moins le pro. `GET /exploitation/periode` (semaine, mois) ajoute les mêmes champs
plus `proJours` (jours ouverts de l'étendue), `proJoursLus` et `proComplet` : le pro additionne les jours lus (relevés
gravés, complétés par au plus 30 listes lues en parallèle, les plus récentes d'abord) ; le comptoir et la part ne sont
rendus que si tous les jours ouverts sont lus. Les champs valent `null` quand rien n'est lu.

**Le panier moyen hors clients pro (21/10/2026).** Le dashboard magasin montre, classe et compare un panier sans les
tickets pro (TVA valide) : `panierRetenu` = CA comptoir ÷ tickets comptoir, et `panierBase` = `comptoir` ; tant que le
pro de la journée ou de l'étendue n'est pas lu en entier, `panierRetenu` = le panier total et `panierBase` = `total`.
`panier` reste le total (clients manquants sur le CA total, PDF, cockpit). Portés par chaque magasin et le réseau de
`/exploitation/jour` (réseau : comptoir seulement si tous les magasins ouverts sont lus) et de `/exploitation/periode` ;
par `j7` (`caComptoir`, `ticketsComptoir` au même moment, `caComptoirJour`, `ticketsComptoirJour`, `panierRetenu`,
`panierRetenuJour`, `panierBase`) ; par chaque jour de `/ventes/tendance` (`panierComptoir`, `panierBase`) ; par chaque
heure et `totaux` de `/ventes/stats` ; par chaque période et son `n1` de `/ventes/semaines?…&pro=1` (`caComptoir`,
`ticketsComptoir`) ; par les mois d'un magasin de `/stores/perf?…&pro={shop}` (`caComptoir`, `ticketsComptoir`,
`panierRetenu`, `panierBase`) et les trimestres de `/plan`. Le dashboard ne range jamais un panier `comptoir` à côté
d'un panier `total` : deux côtés lus, hors pro ; sinon les deux pro compris.



### `GET /exploitation/pro/detail` — la feuille « Ventes B2B » : les tickets pro d'un jour, avec les sociétés (06/11/2026)

    ?shop=4&date=2026-11-06

Demande de Sam (06/11/2026, maquette `panel/docs/maquettes/b2b-commandes-mobile`, écran 2) : un appui sur la jauge B2B de
l'onglet Opérationnel ouvre le détail, **avec le nom des sociétés**. La règle du 03/10/2026 (l'heure et le montant
seulement) est levée pour cette feuille : depuis le 11/10, un ticket n'est pro que si la fiche du client porte une TVA
valide. Le nom se lit sur la fiche du panel (`/shops/{id}/clients/{id}` : `company_name`, sinon le nom de la personne),
gardé un jour sous `vpNom:{shop}` ; le relevé gravé (`svP…`) ne garde toujours que la clé de compte. Pro = `is_client_b2b`
ET TVA valide, comme la jauge ; les tickets marqués pro sans TVA valide restent au comptoir (`sansTva`). Un jour : la liste
des tickets du jour (un appel, qui grave aussi le pro du jour), puis chaque ticket pro avec ses articles
(`/transactions/{id}?include=products`, en parallèle) ; la réponse est gardée dix minutes (un jour clos : un jour) sous
`vpDet:{shop}:{date}`.

    { shop, date,
      tickets: [ { heure, societe | null, compte, montant, montantApresRemise, remisePct | null, facture, differe, articles,
                   lignes: [ { nom, cat, q, pu, total } ] | null } ],
      jour: { ca, tickets, caPro, caProApresRemise, ticketsPro, societes, part, panierPro, panierComptoir, aFacturer, factures, differes: { n, ca } },
      categories: [ { cat, ca } ],   ce que les sociétés achètent, du plus gros au plus petit
      sansTva: { tickets, ca }, remise: { tickets, ca }, lus, cache? }

**La remise personnelle des tickets différés (09/11/2026, Natan à Halle : « elle s'affiche dans b2b avec le montant hors
réduction »).** Un ticket pro en paiement différé est gravé en caisse sans la remise personnelle du client
(`personal_discount_percent` de sa fiche) : le panel la déduit à la facture (`generate-deferral`,
`include_personal_discount` ; `personal_discount_value` par ligne dans `/transactions/deferral/invoice-pending`). Le B2B
montre ce que le client paiera : `montantApresRemise` = montant × (1 − remise), `caProApresRemise`, et `part`,
`panierPro`, `aFacturer`, `differes.ca` sur ce montant ; `montant` et `caPro` restent ceux de la caisse, et le comptoir
(`panierComptoir`) se calcule toujours avec eux. La remise se lit sur la même fiche que la TVA, gardée avec elle dans
`vpTva:{shop}` ([tva, lu le, remise]) ; un verdict gardé avant le 09/11 se relit une fois. Une fiche sans le champ, ou
illisible : rien n'est déduit. Même règle dans le relevé pro (`vpFiltreTva` : [5] = montant remise déduite, `remise`) et
partout où il se lit : `vpSplit` et `/exploitation/pro` (`caProApresRemise`, `remisePro`, `liste[].montantApresRemise`),
`exJ7` (`caProApresRemise`, `caProApresRemiseJour`, `heures[].proApresRemise`), `heuresPro[].caApresRemise`, la part B2B
habituelle. La jauge B2B, sa courbe et la fiche « Clients pro » montrent le montant remise déduite ; la jauge du
comptoir est inchangée.

La feuille montre le jour regardé et le même jour la semaine d'avant, un onglet chacun (Sam, 06/11/2026 au soir : « 5
vendredis » est retiré, `&vue=semaines` avec lui ; les onglets ne portent plus de montant).

### `/production/plan` — la gestion de production (module franchisé)

Demande du 03/10/2026, maquettes `panel/docs/maquettes/gestion-production`. Écran : **cockpit, rail ERP franchisé ›
Gestion de production** (sous-menu : Plan du jour, Suivi et recuissons, Paramètres ; `#/production-plan`,
`#/production-suivi`, `#/production-parametres`), un magasin et un jour choisis dans la barre (‹ › Aujourd'hui,
Demain, jusqu'à sept jours devant). L'écran charge la page du dashboard en mode intégré
(`dashboard/?embed=1&shop=&date=&onglet=plan|suivi|params` : ni entête ni onglets) — la même page servira telle
quelle côté franchisé. Le dashboard magasin n'a plus d'onglet Production (ni Campagne, ni Plan d'action).

Les lignes du plan portent `groupe` (la section : le groupe de la catégorie au panel), `prix` (prix de vente du
magasin, `products/available`, la moyenne du réseau à défaut) et `ca` = pièces à sortir × prix ; chaque cuisson,
`total.ca` et `total.sansPrix`. L'écran range section › catégorie › produit, avec le sous-total de chaque catégorie,
le total de chaque section et le total de la cuisson, en pièces, plaques et CA.

`GET /production/plan?shop=4&date=YYYY-MM-DD` (aujourd'hui par défaut, jusqu'à 7 jours devant) :

```json
{ "shop": 4, "date": "2026-10-03", "jourSemaine": 6,
  "params": { "cuissons": [ { "id": "c1", "nom": "Matin", "de": "06:00", "a": "11:00", "pct": 50, "daypart": 1 } ],
              "regles": { "semaines": 6, "securite": 10, "minPlaques": 1, "seuilRecuisson": 80, "seuilTrop": 140, "avance": 45, "commandes": true, "webshop": true },
              "enregistre": true, "maj": "…" },
  "categories": [ { "cle": "16100", "nom": "Viennoiserie Ind.", "groupe": "Viennoiserie", "parJour": 280, "ventesParCuisson": { "c1": 84, "c2": 11 },
                    "cuissons": ["c1", "c2"], "plaque": 12, "limite": "10:30", "auto": false } ],
  "dayparts": [ { "id": 1, "nom": "Matin", "de": "06:00", "a": "11:00" } ],
  "base": { "semaines": 6, "jours": ["2026-09-26", "…"], "lus": ["…"], "fermes": [], "manquants": [], "piecesParJour": 651 },
  "plan": [ { "id": "c1", "k": 1, "nom": "Matin", "de": "06:00", "a": "11:00", "pct": 50, "panel": true, "four": "05:15",
              "lignes": [ { "pid": 1610006, "nom": "Croissant", "cat": "Viennoiserie Ind.", "prevJ": 65, "h": { "6": 9.1 }, "zone": ["00:00", "11:00"],
                            "part": 66.7, "prevu": 47.7, "cmd": 20, "ws": 0, "stock": 0, "aCuire": 67.7, "plaque": 12, "plaques": 6, "sortie": 72, "fait": null } ],
              "total": { "pieces": 721, "plaques": 74, "prevu": 435, "cmd": 36, "ws": 0, "stock": 0, "categories": 12 } } ],
  "commandes": [ { "heure": "08:30", "canal": "compt", "webshop": false, "montant": 91, "lignes": [ { "pid": 1610006, "nom": "Croissant", "q": 20, "cuisson": "c1" } ], "cuissons": ["c1"], "sansDetail": false } ],
  "suivi": { "maintenant": "10:00", "cuisson": { "id": "c2", "four": "10:15" }, "lignes": [ { "pid": 1610006, "produit": 72, "vendu": 52, "jete": 0, "prevuMaintenant": 48,
             "ecart": 8.3, "stock": 20, "jusqua": "19:00", "besoin": 19, "couverture": 105, "plan": 24, "verdict": "tient", "aEnfourner": 0, "plaques": 0 } ],
             "total": { "aEnfourner": 132, "plaques": 10, "plan": 193, "planPlaques": 16, "ecart": 6.2 } },
  "faits": { "c1": { "1610006": 72 } } }
```

**Le calcul.** La prévision d'un produit = la moyenne, heure par heure, des `semaines` derniers mêmes jours de la
semaine (les tickets du panel gravés par le module des ventes, `svP{shop}:{jour}` ; une portion compte pour sa
fraction de la pièce ; un jour sans ticket est écarté). Pour chaque cuisson cochée d'une catégorie : part = % de la
cuisson ÷ somme des % des cuissons cochées ; à cuire = prévision du jour × part × (1 + sécurité) + commandes (comptoir,
clients pro) + webshop dont le retrait tombe dans sa zone (de l'ouverture de sa période — minuit pour la première —
à l'ouverture de la cuisson cochée suivante) − stock estimé (sorti à la cuisson précédente, ou ce qui a été validé,
− ventes prévues jusqu'à l'ouverture), arrondi à la plaque (au moins `minPlaques`). Four = ouverture − `avance`.

**Le suivi** (le jour même) : avant la prochaine cuisson (la première dont la période n'est pas ouverte), pour chaque
produit concerné : stock = sorti aux cuissons d'avant − vendu (tickets du jour, relus toutes les dix minutes) − jeté
(`/shops/{id}/products/waste`) ; besoin = prévision de maintenant jusqu'à la cuisson suivante de la catégorie (la
fermeture s'il n'y en a plus) × (1 + sécurité) + commandes à retirer d'ici là ; couverture = stock ÷ besoin. Verdict :
`tard` (après la dernière recuisson de la catégorie), `trop` (couverture ≥ `seuilTrop`), `tient` (≥
`seuilRecuisson`), sinon `recuire` : `aEnfourner` = besoin − stock, arrondi à la plaque.

**Les défauts** : les cuissons = les périodes de vente du panel (`/admin/sales-dayparts/active`, six heures en cache) ;
moins de quatre et une dernière période d'au moins quatre heures → elle se coupe en deux, la seconde moitié étant
une cuisson locale ; parts 50 / 25 / 15 / 10. Une catégorie non réglée est cochée pour les cuissons qui captent au
moins 20 % de ses ventes (`auto: true`) ; boissons, épicerie, B2B et bundles : rien. Caches : `ppBase:{shop}:{date}:{N}`
six heures quand tous les jours sont lus, `ppCmd:{shop}:{date}` dix minutes (jamais le client : produit et quantité).

**Écritures** (le franchisé, depuis l'écran) :

- `POST /production/plan/params` `{ shop, params: { cuissons, categories, regles }, par? }` — une à six cuissons, horaires
  croissants sans chevauchement, parts à 100 % (± 0,5), plaque 1–500, dernière recuisson `hh:mm`, règles bornées ;
  422 avec le motif sinon. Enregistré sous `ppParams:{shop}`.
- `POST /production/plan/fait` `{ shop, date, cuisson, lignes: { pid: pièces } }` — ce qui a été enfourné à une
  cuisson (« Valider la cuisson ») ; la cuisson suivante part de là. Enregistré sous `ppFait:{shop}:{date}`.

**Ce que le panel ne donne pas** (mesuré le 03/10/2026) : les reports de la veille (le stock de départ vaut zéro) ;
`/shops/{id}/statistics/production-planning` ne rend que la journée entière (aucun mode horaire accepté) ; **les
articles des commandes** : `products` est vide dans la liste comme dans la commande seule (`/client-orders/{id}`),
`/client-orders/{id}/products` répond 404 et `/franchisee-shop/{id}/client-orders/{date}/products` 500. Une commande
retirée est dans les tickets (`id_transaction`), donc dans les ventes et la prévision ; une commande à venir s'affiche
(`sansDetail: true`, heure, canal, montant) sans changer le plan tant que le panel n'en joint pas les articles —
le calcul les prendra d'office le jour où `products` sera rempli.

### L'app employés (`/employee`) — « App worker »

L'application mobile des employés (TFB-Employee), hébergée par le cockpit sous `/consulant_bo/employee/`
et liée depuis le rail, ERP franchisé › **App worker ↗** (demande du 06/10/2026). Elle ne parle pas
à l'API du cockpit : elle appelle l'API du panel (`panelApi.base`) avec les identifiants de
l'employé (`POST /employees/authenticate`, puis `/employees/{id}`, `/employees/{id}/tasks`,
`/employees/{id}/schedule`, `/shops/{id}`). Code dans `panel/apps/employee`, détails dans
`panel/apps/employee/LISEZMOI.md`. Aux couleurs et à la typo de la marque. Seule exception : l'onglet
**Primes** lit le cockpit (`GET /ventes/moi`, ci-dessous) avec le jeton d'employé.

### Les primes dans l'app worker — `GET /ventes/moi`, `GET /ventes/primes-reglages`, `POST /ventes/primes-app`

Demande du 06/10/2026, refondue le 14/10/2026 (`panel/docs/maquettes/primes-epure/`, variante A) : dans l'onglet
**Primes** de l'app employés, **chaque carte est une prime**, un target, une catégorie de produits ou une
promotion du panel, avec **une récompense** réglée par l'admin, 50 € par défaut. Le classement à la Strava
est dans un menu déroulant. Plus de texte d'explication. Code : `panel/src/primes.php` (le calcul) et
`panel/src/primes_app.php` (la liste, les promos, les moyennes, les cartes).

| Prime | Type | Mesure | Qui gagne la récompense | Réglage |
|---|---|---|---|---|
| Ventes croisées | target | ses tickets à **2 lignes ou plus** (deux produits différents ; trois croissants font une ligne) **dont une au moins de la catégorie choisie** (`categorie`, un menu déroulant des catégories du catalogue ; vide : toutes), en % de ses tickets, sur les jours moissonnés | chaque vendeuse dont le taux du mois atteint la **cible du magasin** (sinon celle du réseau), 30 tickets au moins | la récompense et la catégorie dans la liste ; `POST /ventes/croisees {cibleDefaut, cibles: {shop: pct ou ""}, minTickets}` |
| Objectif magasin | target | l'atteinte de l'**objectif du mois** (le budget, `con_shop_month_perf`, sinon le CA théorique), en projection pour le mois en cours | chaque personne du magasin au planning, au-dessus de `heuresMin`, si l'atteinte dépasse `pct` (100 % par défaut) | dans la liste : `pct`, `heuresMin` |
| Catégories : **Queen of Tartes**, **Queen of Quiches**… | categorie | le nombre de **pièces** d'une famille (un motif sur la catégorie ou le nom : `tarte`, `quiche`) vendues dans le mois à son nom (`q[cle]` de la moisson) | la **1re du magasin**, `minPieces` au moins ; à égalité, moins de tickets gagne. Plus de couronne du réseau payée | dans la liste : `lib`, `motif`, `minPieces` (six au plus ; la clé vient du libellé et ne change plus) |
| Promos du panel | promo | les **bundles vendus** (le produit du bundle, une ligne du ticket) ou les pièces des produits d'une offre « X achetés + Y offerts », sur les **seules dates** et dans les **seuls magasins** de la promotion (`qp[cle]`) | la **1re du magasin** de la promo, `minPieces` au moins | une promo se crée depuis la liste des promotions du panel (`GET /ventes/primes-promos`) ; six au plus |
| Bats ton record (inchangé) | target | lignes par ticket face à son record 12 mois | 100 € par dixième dès le 2e, 3 au plus | `POST /ventes/record` (onglet Targets & primes) |
| Meilleure vendeuse (inchangé) | classement | score = CA ÷ (heures + 20) × créneau | 1re du magasin 75 €, 1re du réseau 150 € | `POST /ventes/primes-montants` (onglet Targets & primes) |
| **Note Google** (14/10/2026, à la place du coefficient) | target | la note de la fiche Google du magasin (`mar_avis_fiche`, la Réputation), face au seuil (`seuil`, 4,5 par défaut) | quand la note est **au seuil ou au-dessus**, chaque personne du magasin au planning, au-dessus de `heuresMin`, gagne la récompense (**25 €** par défaut, la sienne, pas la récompense par défaut) ; en dessous, rien | dans la liste : `seuil`, `heuresMin`, `montant`, le payeur. `POST /ventes/prime-google` n'existe plus |

- `POST /ventes/primes-app {recompense, liste: [{type: target|categorie|promo, cle, lib, actif, montant,
  classement, icone, …}]}` : la liste des primes (`ceo_app_setting.ventePrimesApp`). Les trois targets (`croisees`,
  `objectif` : `pct`, `heuresMin` ; `croisees` : `categorie` ; `google` : `seuil`, `heuresMin`, 25 € par défaut,
  éteinte au départ si l'ancien coefficient l'était) sont toujours là, dans cet ordre ; une catégorie porte `motif` et `minPieces` ; une promo
  nouvelle arrive avec sa référence `ref: {source: api|catalogue, id}`, que le cockpit relit dans la liste des
  promotions (`primesPromos`) : rien de ce que le navigateur envoie sur ses produits n'est cru, une promo déjà
  là garde ce qu'elle avait. `classement` : la prime a sa liste dans le menu déroulant de l'app. Au premier
  appel, la liste se déduit des réglages d'avant (`venteConcoursTQ` → catégories, au montant de leur couronne
  du magasin ; `ventePrimeMagasin.heuresMin`). **Qui paie** chaque prime : `payeur: marque|magasin|sponsor`
  et `sponsor` (son nom ; un sponsor sans nom reste à la marque) ; `externes: {record, meilleure}` dit qui paie
  ces deux-là. `icone` : le chemin d'une icône déposée (`uploads/primes/<hex>.<png|webp|jpg|svg>`, rien d'autre
  n'est gardé), sur chaque prime et sur `externes.record`, `externes.meilleure` ; sans icône, l'app met l'emoji.
  `sms: {actif}` : le **SMS à la réussite** (plus bas). Au journal ; les fiches du mois en cours se recalculent.
- `POST /ventes/primes-icone {data}` (14/10/2026) : une icône en data-URL, PNG, WebP ou JPEG (16 px au moins) ou
  SVG, **1 Mo au plus**. Un SVG n'entre que sans script, gestionnaire d'événement, objet embarqué ni entité, et
  si ses liens restent dans le fichier (`#id`) ou sont des images `data:` (`primesSvgSain`). Elle est écrite sous
  `public/uploads/primes/` avec un nom tiré au hasard ; la réponse `{ok, icone}` donne le chemin que la liste
  garde ensuite (`POST /ventes/primes-app`). 413 si trop lourde, 415 si le format est refusé, 422 si illisible.
  Le `.htaccess` sert ces SVG avec une CSP qui les empêche d'exécuter quoi que ce soit, même ouverts seuls.
  Écran : ERP franchisé › Marketing franchisé › Primes de l'app worker (`#/primes-app-worker`), un clic sur la tuile d'une prime (✕ : retour à l'emoji).
  `POST /ventes/prime-magasin` et `POST /ventes/concours` n'existent plus.
- `GET /ventes/primes-promos[?frais=1]` : les promotions qu'une prime peut suivre, gravées une heure
  (`primesPromos3`) : `{api, compte: admin|consultant|null, erreurs: [{chemin, code, erreur}], liste: [{source: api,
  sorte: bundle|xy|quantite|remise, id, nom, prix, du, au, shops[], ids[], composants[], prime: {cle, actif} | null}]}`.
  **L'API promotions du panel, et elle seule** (16/10/2026) : `/admin/promotions/bundles`, `buy-x-get-y`, `quantity`,
  `scheduled-product-discount`, chacune `?status=ACTIVE&limit=100` (nom, `valid_from`/`valid_to`, `shop_ids`, prix
  `bundle_promotion.bundle_price` ; produits : `items`, `eligible_product_ids`, `reward_product_ids`,
  `trigger/reward.product_ids` ; le produit d'un bundle est son `product_id`, sinon le produit du catalogue qui porte
  son nom). Un brouillon (`status` ≠ ACTIVE) est écarté. Plus de repli sur les bundles du catalogue, et une prime de
  promo « catalogue » d'avant n'est plus gardée. **Ces routes sont sous `/admin`, l'API consultant n'en a aucune** :
  elles se lisent avec le **compte admin ERP** (`ErpApi`, `POST /admin/auth/login`, Paramètres → Compte admin ERP) ;
  sans lui, le compte consultant en repli reçoit 403 — `compte` et `erreurs` le disent, la liste est vide.
  La liste de l'API ne porte que des compteurs : la **fiche** de chaque promotion (`/admin/promotions/{sorte}/{id}`) est
  lue aussi — `items[].id_product` (bundle), `trigger/reward.products|product_ids`, et les **catégories visées**
  (`trigger/reward.categories[].name`, « Cookies ») relues dans le catalogue par leur nom (sous-catégorie, sinon
  catégorie). Un bundle de l'API sans produit à lui se compte par ses articles. `shop_ids` de la liste peut être un
  texte (« 4,5 »). `GET /ventes/primes-promos/sonde` (lecture seule) rend la forme brute : clés, 1er élément, sa fiche.
  `GET /ventes/promos/sonde-portions?shop=4[&q=tarte]` (17/10/2026, lecture seule) : où le panel décrit les portions
  d'un produit — les clés « portion » de /shops/{id}/products/available, les fiches produit plausibles de l'API
  (consultant et admin), la table `product_portion` de la base. Pour l'assistant des promotions « sur une part ».
  `GET /ventes/promos/sonde-fiche?q=test[&sorte=buy-x-get-y]` (17/10/2026, lecture seule) : toutes les promotions de la
  sorte, **tous statuts** (`promotions: [{id, nom, statut}]`), et pour celles dont le nom contient `q` (trois au plus) la
  ligne de la liste et la fiche brute (`trouvees: [{item, fiche: {code, corps}}]`) — pour relire une promotion créée à la
  main dans le panel avant que l'assistant « Nouvelle promotion » du magasin n'en écrive une.
- **Deux familles de primes** (16/10/2026). `famille: marque` (défaut) : posée par la marque, payée par la marque
  ou un sponsor (`payeur: magasin` demandé sur une prime de la marque revient à la marque), visible de chaque
  franchisé. `famille: magasin` : la prime promo qu'un **franchisé** pose pour **son** magasin — `shop` (un seul), la
  promotion ne compte que ses ventes (`promo.shops = [shop]`), `payeur: magasin` imposé ; clé `pm{shop}z…` (une même
  promotion du panel peut porter la prime de la marque `pb15` et celle d'un magasin `pm4zb15`). Six au plus par
  magasin (six promos de la marque à part). Une promotion du panel prise par un franchisé doit tourner dans son
  magasin (422 sinon). Réenregistrée, une prime garde sa famille. Cockpit : carte « Primes de la marque et des
  sponsors » et carte « Primes des franchisés » (filtre par magasin, « + Nouvelle prime du magasin ») ; dans les
  promotions du panel, une promotion d'un seul magasin propose « + prime du magasin ».
- `GET /ventes/primes-catalogue[?frais=1]` (16/10/2026) : pour la barre de recherche de l'assistant « Nouvelle prime
  promotion » : `{groupes: [{nom, n}], categories: [{nom, groupe, n}], produits: [{id, nom, cat, grp}]}` (le catalogue
  de la production, `pwaId` = l'identifiant des lignes de tickets ; gardé une heure, `primesCatalogue`).
- **Argent ou cadeau, sponsor, description** (16/10/2026). Chaque prime peut porter `cadeau: {nom, valeur?}` (un voucher,
  un voyage… ; il ne compte pas en euros : `magasin` à 0 dans les configs, le titre gagné porte `cadeau` et 0 €),
  `description` (une ligne), et pour un sponsor `sponsorLogo` (un dépôt comme une icône), `sponsorSite` (http·s, complété
  en https), `sponsorTexte` (une ligne). `primesAppInfosDe(cle)` les donne à chaque carte de l'app : `cadeau`,
  `description`, `payeur`, `sponsor: {nom, logo, site, texte} | null`. Une carte au seuil ou sur objectif est gagnée au
  titre (pas au montant). Fiche v9. Assistant, étape « Qui gagne » : 💶 Argent / 🎁 Cadeau (nom, valeur facultative),
  « Offerte par » (marque ou sponsor : nom, logo réduit à 256 px sans recadrage, site, une ligne) ; étape 4 : la ligne
  de description. App : toucher un carré (ou une ligne d'un mois à venir) ouvre la fiche de la prime — à gagner, la
  description, qui l'offre (logo, site), qui gagne, la période, « Voir le classement » ; le détail d'une ligne de target
  montre aussi « à gagner » et « offerte par ».
- **La ligne de description de chaque prime et les indications** (17/10/2026). Les targets (ventes croisées, objectif,
  Google) gardent leur `description` comme toute prime ; `externes.record` et `externes.meilleure` aussi (une ligne,
  160 caractères). Le cockpit la règle dans la fenêtre « Modifier » (« Description dans l'app », avec un exemple par prime :
  « Toujours proposer un produit en plus », « Demande un avis 5★ aux clients contents »…). Fiche v10, sur les cartes :
  `google.avis5` — les avis 5★ qu'il manque pour que la moyenne atteigne le seuil, k ≥ n(s − a)/(5 − s), 0 si tenu, null
  sans note ou pour un seuil de 5 (`primesAvis5Manquants`) ; `croisees.manque` — les ventes croisées qu'il lui manque si
  chaque ticket qui vient en est une, k ≥ (r·t − c)/(1 − r) (`primesManqueCroisees`) ; `objectif.manqueCa` — le CA qu'il
  manque au magasin pour son objectif du mois (null mois clos ou sans objectif). L'app les montre sous la description,
  dans le détail d'une ligne et dans la fiche : « 💡 Il manque 57 avis 5★ pour atteindre 4,5 ★ ».
- **Les conditions, un interrupteur chacune** (17/10/2026). La fenêtre « Modifier » range les conditions dans un bloc
  « Conditions pour toucher la prime » : le minimum d'heures au planning (objectif, Google), le minimum de tickets (ventes
  croisées, `venteCroisees.minTickets`), le minimum de pièces (catégorie). Coupée, la condition vaut 0 : pour les heures,
  `heuresMin: 0` paie sans regarder le planning (`googlePrime`, `primesMagasinMois` : plus de « sous le minimum », la
  part même sans heures au planning). Le tableau et le règlement PDF ne la citent plus. L'app ne montre plus la ligne
  « Tes heures » dans le détail de l'objectif et de Google ; le motif « sous 20 h » reste quand la condition joue.
- **La période d'une prime** (16/10/2026) : une catégorie ou un target (ventes croisées, objectif, note Google) porte
  `du` / `au` (AAAA-MM-JJ, l'un ou l'autre ou aucun ; à l'envers, remis dans l'ordre) ; une promo a les dates de sa
  promotion. Une prime compte et s'affiche dans **chaque mois que sa période touche**, nulle part ailleurs : le mois
  calculé (`primesAppMois`, posé par la fiche, le mois à venir et les primes du mois) lit une prime hors période comme
  éteinte (`primesAppEntree`, `primesAppDuType`) ; les réglages et l'enregistrement lisent la liste telle quelle.
  Cockpit : l'assistant (catégorie) propose « Tous les mois, sans fin » ou « Entre deux dates », la fenêtre de réglage
  des targets « Du » / « Au » ; le tableau montre la période et « à venir » / « terminée » face au mois en cours.
- **Sur objectif** (16/10/2026) : deux règles de plus pour une prime promo, posées par l'assistant. `regle: magasin` —
  une **prime pour le magasin** : quand le **total du magasin** sur les produits et la période atteint son objectif, la
  récompense est **une seule somme pour le magasin**, partagée à parts égales (au centime) entre ses vendeuses du mois
  (niveau `equipe`, `montantMag` la somme, `partage` entre combien ; l'app montre la somme « magasin », puis la part) ; `regle: vendeuse` — chacune qui atteint **son** objectif
  (`objVend` : l'objectif du magasin ÷ ses vendeuses, arrondi au-dessus ; niveau `objectif`). L'entrée porte
  `objectifs: {magasin: pièces}`, `vendeuses: {magasin: moyenne}`, `objVend`, `pct` (la hausse demandée), `n1: {magasin:
  pièces l'an dernier}` ; sans objectif, 422. Le classement des promos porte `shop` et `totalMag` ; la carte de l'app
  (`objPcs`, `moiPcs`) : pour « magasin », la jauge est le total du magasin face à son objectif, « dont toi X pcs » en
  dessous ; pour « vendeuse », ses pièces face au sien.
- `GET /ventes/primes-reference?ids=1,2&du=&au=&shops=4,5` (16/10/2026, l'assistant) : par magasin, les pièces vendues de
  ces produits sur la même période l'an dernier (`n1` ; `/shops/{id}/statistics/sales/product-category-groups`, gardé par
  `apTranches2`), à défaut au rythme des 28 derniers jours ramené à la période (`recent`) ; `ref`, `source: n1|recent`.
  L'assistant (étape « Qui gagne ») en fait le tableau : l'an dernier, l'objectif (+ x %, modifiable magasin par
  magasin), les vendeuses (moyenne des `primes-moyennes`), l'objectif par vendeuse.
- **Le tableau des primes ne s'édite plus** (16/10/2026) : seul l'interrupteur actif / éteint, enregistré tout de suite
  (`POST /ventes/primes-app`). « Modifier » rouvre l'assistant (une promo : tout prérempli, sa clé gardée) ou la fenêtre
  de réglage (target, catégorie, Bats ton record, meilleure vendeuse : ses réglages, qui paie, son icône ; « Supprimer »
  pour une catégorie ou une promo). « + prime » d'une promotion du panel ouvre l'assistant, la promotion choisie.
  **Un seul assistant pour créer** (16/10/2026) : « + Nouvelle prime » demande d'abord la sorte — **Promotion** (des
  produits sur une période) ou **Catégorie** (chaque mois, tous les magasins, les produits dont le nom contient un mot :
  le `motif`, une expression sans majuscules, avec la liste des produits du catalogue qu'il trouve ; la 1re de chaque
  magasin gagne). « Modifier » une catégorie rouvre l'assistant, sa clé gardée ; la fenêtre de réglage ne sert plus
  qu'aux targets, au record et à la meilleure vendeuse. Une promo du cockpit rouverte part avec `refaire: true` et sa nouvelle sélection
  dans `promo_neuve` : le serveur la relit en produits (même identifiant, même clé ; 422 si elle ne donne aucun produit).
- **L'icône dans l'assistant** (16/10/2026) : à l'étape « Nom & aperçu », un emoji (dessiné en PNG de 128 px) ou une
  photo (recadrée au carré par le centre, réduite à 128 px, coins arrondis), faits dans le navigateur ; à la création,
  `POST /ventes/primes-icone` d'abord, puis la prime avec le chemin rendu (`icone`).
- **L'assistant « Nouvelle prime promotion »** (cockpit, Marketing franchisé → Primes de l'app worker, 16/10/2026) enregistre par
  `POST /ventes/primes-app` une entrée `{type: promo, ref: {source: cockpit}, lib, montant, minPieces, regle:
  premiere|seuil, payeur, sponsor, promo: {source: cockpit, sel: [{t: groupe|categorie|produit, v, lib}], du, au,
  shops[]}}` (une sous-catégorie : `v` = « catégorie\0sous-catégorie »). Le serveur relit les produits de la
  sélection dans le catalogue (`primesSelIds`, jamais les identifiants du navigateur), tire l'identifiant, et la clé
  devient `pk…`. La moisson relit la sélection chaque jour (un produit ajouté à la catégorie compte). `regle` vaut
  aussi pour les promos du panel : `premiere` (la 1re du magasin gagne, comme avant) ou `seuil` (chaque vendeuse à
  `minPieces` pièces ou plus gagne la récompense ; la carte de l'app vise alors le seuil, `repereType: cible`).
- `GET /ventes/primes-moyennes?n=1|3|6` : par magasin (et `reseau`), la moyenne mensuelle des n derniers
  mois clos, depuis les jours moissonnés (`prMoy{mois}`, un jour) et les KPIs du mois (`pvCa`) :
  `{vendeuses (30 tickets au moins dans le mois), tickets, ticketsVendeuse, ticketMoyen, lignesTicket,
  croisees, atteinte (CA ÷ objectif), pieces: {cle: par vendeuse}, cible}` ; `promos: [{cle, lib, du,
  magasins: {shop: pièces par vendeuse depuis le début}, reseau}]`. Écran : Marketing franchisé › Primes de l'app worker,
  « Moyennes par magasin », la cible de ventes croisées de chaque magasin en face, « caler sur la moyenne +
  n pts », export CSV.
- `GET /ventes/primes-reglages` : `{app (la liste, externes, sms), smsConfigure, categories (le menu déroulant des
  ventes croisées : les catégories du catalogue, sans les bundles), magasin, croisees, concours, google: {actif,
  seuil, montant, heuresMin, notes: {shop: note}}, record, meilleure, magasins, m, lib}`. La colonne « Moyenne
  réseau » de la note Google en tire la note moyenne et le nombre de magasins au seuil. Écran : ERP franchisé › Marketing franchisé › **Primes de l'app worker** (16/10/2026, avant : Équipe & ventes › Paramètres ; la liste des primes, les promotions du panel,
  les moyennes par magasin ; il s'ouvre même si le classement n'a pas pu être calculé).
- **Un mois à venir** (16/10/2026) : `m` peut aller jusqu'à trois mois en avance (`PRIMES_MOIS_A_VENIR`). La fiche est
  alors celle des primes prévues (`primesAVenir`) : `aVenir: true`, `acquis: 0`, `enJeu` la somme des récompenses,
  `cartes: [{cle, type, emo, icone, lib, montant, max, etat: avenir, objectif, unite, regle, du, au, heuresMin?,
  minTickets?}]` — les targets actives, Bats ton record, la meilleure vendeuse, et les promos dont la période touche
  le mois dans le magasin de la personne (l'objectif est celui de son magasin) ; pas de classement, rien de compté.
- `GET /ventes/moi?m=AAAA-MM` depuis l'app worker : la route est ouverte avant la session du
  cockpit, pour une identité prouvée. Soit l'**identité signée** par l'app (`X-Worker-Emp`,
  `X-Worker-Nom` en base64, `X-Worker-Jour`, `X-Worker-Sign` = HMAC-SHA256 de `emp|nom|jour` avec
  le secret que les deux déduisent du même `shared/config/config.php`, le jour ou la veille), soit le
  **jeton d'employé** (`Authorization: Bearer …` ou `X-Employee-Token`), dont l'identifiant (`sub`)
  est confirmé par le panel (`GET /employees/{id}` avec ce même jeton, vérifié une fois par dix
  minutes). Sans cela, 401. La personne se retrouve par son identifiant, sinon par son nom
  d'affichage ; le personnel vient de la table locale **et** du panel (`/shops/{id}/employees`, gravé
  une heure). Inconnue partout : 404 avec le nom reçu. Depuis le cockpit (session),
  `GET /ventes/moi?emp=&m=` ou `?nom=` montre la même fiche. Réponse : `{emp, m, lib, enCours, magasin: {id, nom},
  cartes: [{cle, type: target|categorie|promo|classement, emo, icone (le chemin de l'icône déposée, sinon ""),
  lib, montant (la récompense ; le record : son plafond, max), gain, etat: gagne|tete|rang|att|vide, val,
  unite: pct|pcs|lpt|score|note, cible, ecart, jauge, repere, rang, sur, premier: {nom, q, moi}, second,
  minPieces, avis (la note Google), motif: pas_compte|sans_vente (le mois est compté, aucun ticket à son nom)|pas_objectif|pas_note|heures|pas_classee|pas_record|
  min_tickets|null, classement, jauge, repere, repereType, repereVal, repereJour}], classements: [{cle, lib, type,
  emo, icone, unite: pieces|taux, magasin[],
  reseau[], nMag, nRes}] (les dix premières et la personne, avec le nom du panel et la localité : le seul
  endroit qui porte des noms), acquis, enJeu (= aPortee), google: {actif, note, avis, seuil, recompense,
  heuresMin, atteint, sousMin, montant}, montants: {croisees, record, meilleure, concours, promo, magasin,
  google}, heures, aujourdhui, briques: {croisees, record,
  meilleure, concours, promos, google}, prime: {objectif, ca, atteinte, projection, atteinteProj, paliers: [{pct,
  montant, atteint, manque, parJour, vous, equipe}], palier, sousMin, vous, equipe, personnes},
  collection, semaines12}`. `acquis` = ce que le mois donnerait s'il finissait comme ça (la 1re d'une
  catégorie ou d'une promo compte), la note Google comprise ; `enJeu` = la récompense de chaque carte. La
  **demi-jauge** d'une carte (16/10/2026, `primesCarteJauge`) : `jauge` = où elle en est aujourd'hui, `repere` =
  l'objectif à atteindre, tous deux en % d'une échelle qui part de 0 (de seuil − 1 à 5 pour la note Google) ;
  `repereType` : `cible` (target), `seuil` (note Google), `passer` (la 1re du magasin + 1, catégories, promos,
  meilleure vendeuse), `garder` (elle est 1re : le chiffre de la 2e), `min` (personne n'a vendu : le minimum de
  pièces) ; `repereVal` le chiffre à atteindre. L'objectif du magasin en cours de mois porte `aDate`
  (l'atteinte à date), `jour`, `cibleJour` (où en être au jour J, au prorata des jours), `repereJour` (sa
  position), `avance` (aDate − cibleJour) ; `val` reste la projection. Les **catégories** n'ont plus de jauge à
  l'écran mais un podium : `podium` = `[{rang, nom, q, moi}]`, les trois premières du magasin (elle à la 3e ligne,
  à son rang, quand elle est plus loin ; vide pour une promo ou un target) ; `pour1` = les pièces qu'il lui faut
  pour être 1re (dépasser la 1re, le minimum compris), `avance1` = son avance sur la 2e quand elle mène. Les targets se lisent en barre (16/10/2026) :
  `barre` = la valeur sur une échelle où l'objectif (`repereVal`) est toujours à 75 % (de 0 ; de seuil − 1 pour la
  note Google ; bornée à 100), `barreJour` = le jour J sur la même échelle (pour une catégorie, le trait est ses pièces + `pour1`, ou la 2e quand
  elle mène, le minimum quand elle est seule), `actif` = la prime est activée (carte
  gagnée ou en tête ; objectif du magasin en cours de mois : le CA encaissé a passé l'objectif). La fiche porte `v`
  (sa forme, 8 au 16/10/2026) : un cache d'une autre forme est recalculé, un déploiement ne sert pas une fiche d'avant. La page **Statistiques** de l'app lit la
  même fiche, ses chiffres à elle seule : briques (ticket moyen `meilleure.panier`, lignes par ticket
  `record.lt`, ventes croisées, CA, CA par heure, tickets, places), aujourdhui, collection, et `semaines12`, dont
  chaque semaine porte depuis le 16/10/2026 `panier` (son CA ÷ ses tickets), `lignesTicket`, et `mag` / `res` :
  la vendeuse moyenne de son magasin et du réseau la même semaine, `{taux, lignesTicket, tickets, panier,
  caHeure}` (`tickets` = tickets par vendeuse qui a vendu ; `panier` = CA ÷ tickets des ventes par vendeuse ;
  `caHeure` = CA ÷ heures planifiées de celles qui ont vendu ; jamais un nom). Cache `primesS12v4:{emp}`, les
  moyennes `primesS12moy` (une heure, pour tout le monde). Les
  briques, la collection et les douze semaines nourrissent l'Accueil de l'app. Mis en cache 15 minutes
  (mois en cours) ou un jour (mois clos) par personne ; `&frais=1` recalcule.
- `GET /ventes/primes-mois?m=` : tout le monde sur un mois (le dernier mois clos par défaut) :
  `magasins[] {id, nom, objectif, ca, atteinte, atteinteProj, palier: {pct, montant}, eligibles, equipe, cible,
  google: {note, seuil, montant, atteint, eligibles, equipe}}`, `personnes[] {id, nom, shopId, magasinNom, heures,
  tickets, croisees: {taux, montant}, record, meilleure, concours: {pieces, titres, montant}, promo: {pieces,
  titres, montant}, magasin, google, total, parPayeur, parPayeurApp}`, `totaux` (avec `google` et `parPayeur` :
  `{marque, magasin, "sponsor:Nom"}`), `magasins[].parPayeur`, `concours`, `promos: {actif, liste[]}`, `google`,
  `enregistre`.
  Écran : Équipe & ventes › Résultats (« Payé par : … »). **« Enregistrer les primes »** (`POST /ventes/primes
  {m}`) grave en plus, sous `appWorker`, les primes de l'app de chacune (ventes croisées, catégories, promos,
  objectif magasin, note Google ; identifiants, montants et `parPayeur`, jamais de nom) et une ligne de
  journal par personne primée, qui dit qui paie. Puis, si le **SMS à la réussite** est activé, chaque personne
  primée reçoit un SMS (« Bravo Léa ! Octobre : 100 € de primes gagnées (Ventes croisées, Queen of Quiches). »),
  une fois par mois (`primesSms{mois}`) : `appWorker.sms: {actif, configure, envoyes, echecs, sansNumero}`, et
  une ligne de journal. La réussite est alors acquise, pas une projection. Le numéro vient de la fiche
  (`franchisee_employee.phone`, sinon `/shops/{id}/employees` du panel, gardé à part : `pvEmployesTel`), mis au
  format +32. Le fournisseur : Twilio, réglé dans `config/config.php › sms` (`sid`, `token`, `expediteur`) ou
  `TWILIO_SID`, `TWILIO_TOKEN`, `SMS_EXPEDITEUR` (`shared/src/sms.php`) ; sans lui, rien ne part, l'écran et le journal
  le disent.
- **Les franchisés, sans primes** (07/11/2026, Sam : « les franchisés n'ont pas le droit aux primes ; ils peuvent être
  dans les stats ») : une personne dont la fiche du panel porte `franchise_role = franchisee` (`/shops/{id}/employees`,
  gardé dans `pvEmployes` v2 ; `venteEstFranchise`) garde ses ventes, ses heures et sa mesure prime par prime, et ne
  touche rien : chaque montant de sa fiche (`/ventes/moi`) tombe à zéro, `acquis` et `enJeu` à 0, `franchise: true`,
  chaque carte `etat: vide`, `motif: franchise`. Il ne concourt pas : la 1re du magasin (catégorie, promo), la meilleure
  vendeuse (`venteGagnantes`, aussi pour « Enregistrer les primes ») et les grands prix vont à la première de l'équipe ;
  ses pièces comptent dans le total du magasin, la somme d'une prime « pour le magasin » se partage sans lui ; il n'entre
  pas dans l'enveloppe de l'objectif ni de la note Google (`eligibles`) ; les classements de l'app (les courses aux
  primes) ne le montrent pas. `primes-equipe` le garde dans `vendeuses[]` avec `franchise: true`, sans le compter dans
  `primes[].vendeuses` ; `primes-mois` lui met `franchise: true` et un total de 0. Les calculs gardés d'avant (fiche,
  équipe, mois, année, collection) se recalculent : `PRIMES_FICHE_V` 13.
- `GET /ventes/primes-equipe?shop=&m=` (23/10/2026) : l'équipe d'un magasin face à ses primes, pour la page
  franchisé (`#/primes?shop=4`, « Où en sont tes vendeuses ») et l'onglet Primes du dashboard magasin
  (`dashboard/?shop=4&vue=primes`, à lire seulement, 30/10/2026) : `primes[] {cle, lib, type, base,
  montant, max, cadeau, unite, regle, payeur (marque | magasin | sponsor), sponsor, mode, taux, fixe, duree,
  vendeuses, gagnees}` — celles de Mes primes, dans leur ordre — et `vendeuses[] {id, nom, heures, tickets,
  acquis, enJeu, cases: {cle: {etat, gain, val, cible, record, rang, sur, ecart, pour1, avance1, motif, niveau,
  clients, nouveaux}}}`, triées par acquis. `niveau` : le chemin fait vers l'objectif, de 0 à 100 (l'objectif du
  magasin sur sa projection du mois). Les vendeuses : au planning du magasin ou avec des tickets à leur nom ; la
  fiche de chacune en léger (`primesMoi(…, leger)` : sans compteur du jour, collection ni douze semaines, jamais
  gravée). Mois en cours ou clos (`m` à venir → le mois en cours) ; cache `primesEq{shop}:{m}`, dix minutes (un
  jour, mois clos), vidé avec les fiches quand un réglage change ; `&frais=1` recalcule. 404 si le magasin est
  inconnu. Des noms de vendeuses, jamais de clients (B2B : un nombre de clients).
- `GET /ventes/primes-annee?y=[&shop=]` (24/10/2026) : l'année des primes, du réseau ou d'un magasin — mois par
  mois de janvier (au plus tôt `PRIMES_AN_DEBUT`, 2026-01) au mois en cours, les montants des primes du mois
  (`primesMoisTous`) prime par prime : `mois[] {m, lib, enCours, total (réseau seulement), motif}`, `primes[] {cle,
  lib, payeur, sponsor, total, fois (mois gagnés, toutes vendeuses), gagnantes}` dans l'ordre de l'app,
  `personnes[] {id, nom, shopId, magasinNom, total, mois (mois primés), cases: {cle: {montant, fois}}}` triées par
  total, `magasins[] {id, nom, total, gagnantes, cases: {cle: {montant, fois, gagnantes}}}` (réseau seulement),
  `total`. Un titre sans euros (un cadeau) compte gagné à 0 €. Les clients pro, prime par prime (`b2b.parCle` des
  primes du mois). Cache `primesAn{y}` : une heure (une année close : un jour), vidé avec les fiches ; `&frais=1`
  recalcule. Écrans : la page franchisé (« Où en sont tes vendeuses » › Année), l'onglet Primes du dashboard magasin (› Année) et la page admin (« L'année des
  primes », par magasin ou par vendeuse, les mois en barres).
- `GET /ventes/primes-api[?frais=1]` (24/10/2026) : l'API du module (`panel/src/api_module.php`, écran `#/api`, rail ›
  Application employé › API du module) — l'inventaire de ce que le module des primes et l'application employé
  appellent, et l'état de chaque route à l'instant. `sources[] {cle (cockpit, panel, erp, base, sms), nom, hote, unite,
  resume, dit, n, etat (ok, lent, alerte, erreur : le pire de ses routes), compte {ok, lent, neutre, alerte, erreur,
  ecriture, pas}, note, groupes[] {nom, routes[] {id, m, r, dit, pages (admin, franchise, app), garde, etat {niveau,
  texte}}}}`, `pages`, `quand`, `ms`. Les sondes ne font que lire : les GET du panel (compte consultant ; une route
  réservée au jeton de la personne qui répond 401/403 est « neutre ») et de l'ERP admin, menés de front, quatre à la
  fois, 8 s chacun ; une ligne lue par table ; le compte Twilio relu (jamais de SMS) ; pour le cockpit, l'âge des
  calculs gardés (`mot_cache.maj`). Les écritures sont listées, jamais appelées. Le magasin et la personne pris pour
  exemple ne sortent pas. Cache `apiModule`, une minute ; `&frais=1` resonde. L'inventaire est vérifié par
  `panel/bin/tests_primes.php` : chaque route du cockpit existe au routeur, chaque appel de l'application au panel y figure.
- La moisson des lignes par ticket (`pvL{shop}:{jour}`, version 3) compte `c` (les tickets à deux lignes ou
  plus), `cc` ces mêmes tickets par catégorie de produits qu'ils contiennent (`k` : le jour les compte), `q`
  les pièces par famille — les catégories (motif) et les **promos** (leurs identifiants de produits,
  `promoFamilles`) — et `tq` en tout, par vendeuse ; `f` liste les familles comptées ce jour-là. Avec une
  catégorie de ventes croisées réglée, `c` se lit dans `cc` partout (le mois, les semaines, les moyennes, le
  compteur du jour) et les jours sans `k` depuis le mois d'avant se recomptent.
  Le complément du cron (`pvCroiseesComplement`, 1 500 tickets par heure) recompte les jours des versions
  d'avant **et** les jours qui n'ont pas une famille qu'ils doivent porter (`pvFamillesRequises` : une
  catégorie depuis le mois d'avant, une promo sur ses dates et ses magasins). `pvCroiseesMois` rend aussi
  `qp`, les pièces de chaque promo sur ses seules dates et ses seuls magasins. `pvE{shop}:{jour}` grave les
  ventes du jour par vendeuse ; le compteur du jour lit ses seuls tickets (`pvLJ{shop}:{emp}`, dix
  minutes) ; le CA d'un magasin jour par jour se grave (`pvJ{shop}:{jour}`).
- L'app (`panel/apps/employee`, route `/primes`, `PrimesService`) appelle le cockpit à
  `COCKPIT_API_URL` (déduit de son adresse, sinon `EMPLOYEE_COCKPIT_API`) avec le jeton de la session.
- Tests sans base ni réseau : `php bin/tests_primes.php`.

### `/task/*` — le cadre des tâches du panel (l'application `/task`)

Une application à part, `/task/?checklist={id}` (rail : Franchisés › Suivi journalier › **Cadre des
tâches ↗**). Elle lit les checklists du cadre opérationnel du panel et leurs tâches, et crée de deux
façons : la **duplication** rapide (cocher des tâches, changer nom, jours, heure, fréquence,
obligatoire, photo requise, checklist) et l'**assistant** en quatre étapes (1. la checklist :
nouvelle, existante ou aucune ; 2. ses tâches : nouvelles ou copiées de tâches existantes, avec des
réglages communs à appliquer à toutes les lignes ; 3. qui les fait — niveaux de poste — et qui les
contrôle ; 4. l'aperçu, puis la création). Les deux passent par le même moteur (`tkConstruire`).
Les corps de `POST /tasks` et `POST /operational-framework/checklists` du panel ne sont pas
documentés (« contracts are not inferred ») : une copie reprend les champs de son modèle tels que
`GET /tasks` les rend (`subcategory_id`, `workstation_id`, `name`, `description`, `day_of_week`,
`execution_time`, `frequency`, `is_mandatory`, `priority`, `requires_photo`), avec leurs types (1/0
ou vrai/faux, `04:00` ou `04:00:00`) ; une tâche nouvelle prend les types d'une tâche existante ;
une checklist nouvelle envoie `name`, `description`, `workstation_id`, `execution_time` (et
`is_active` si les checklists le portent), aux types d'une checklist existante ; les jours et la
fréquence se choisissent parmi les valeurs que le panel emploie déjà. `consultant/src/task_cadre.php`.

| Route | Rôle |
|---|---|
| `GET /task/cadre` | `sopLiens` {taskId: [{sopId, code, titre, etape}]} (les tâches reliées à une étape de standard) ; `checklists[]` {id, nom, description, poste, heure, taches[] {taskId, ordre, note}, brut} (les tâches EN PAUSE comprises : `GET /operational-framework/checklists?include=tasks`, car `…/{id}/tasks` ne rend que les actives ; une checklist n'a pas d'état actif au panel, l'écran la dit « en pause » quand toutes ses tâches le sont) ; `taches[]` {id, nom, description, jour, heure, frequence, obligatoire, photo, priorite, actif, section, categorie, sousCategorie, brut} ; `horsChecklist[]` ; `niveaux[]` {id, nom, poste} ; `options` {jours[], frequences[]} ({valeur, nb}) ; `creees[]` (créées depuis cet écran) ; `erreurs` ; `api` {compte: cockpit\|admin, base, configure}. Lit `/tasks`, `/operational-framework/checklists` et `…/{id}/tasks`, `/position-levels`. |
| `GET /task/taches/{id}` | la tâche brute, ses contrôleurs (`/tasks/{id}/controllers`) et les niveaux de poste qui la portent (`/levels/{id}/tasks`, `/position-levels/{id}/tasks`). |
| `POST /task/apercu` | rien n'est envoyé : la liste des copies et, pour chacune, les appels exacts au panel. Corps : `{modeles: [taskId], checklistId, nom: {remplacer, par, ajouter}, jours: [valeur], unParJour, heure: "HH:MM", frequence, obligatoire, photo, niveaux, controleurs, extra: {}}` — un champ `null` ou absent garde la valeur du modèle. Rend `items[]` {modeleId, nom, jour, heure, existe (id d'une tâche identique : même nom, jour, heure), operations[] {quoi, methode, chemin, corps}}, `aCreer`, `avertissements[]` (modèle quotidien auquel on impose un jour sans changer la fréquence, modèle sans niveau de poste). |
| `POST /task/creer` | même corps (+ `seulementPremiere` pour un essai) : pour chaque copie, `POST /tasks`, puis `POST /operational-framework/checklists/{id}/tasks {task_id, sort_order}` (après la dernière tâche), `POST /levels/{niveau}/tasks {task_id}` (ou `/position-levels/…`, là où le modèle est rattaché), `POST /tasks/{id}/controllers` (les identifiants du contrôleur du modèle). S'arrête au premier refus de `POST /tasks` ; une tâche qui existe déjà n'est pas recréée. Chaque appel rend `ok`, `code`, `reponse`, `erreur`. Trace dans `con_cadre_cree` et au journal. |
| `GET /task/structure` | pour l'assistant : `sousCategories[]` {id, nom, categorie, section, nb} (la structure du cadre — `/operational-framework/structure/sections`, `…/categories`, `…/categories/{id}/subcategories` — complétée par celles que portent les tâches) et `postes[]` {id, nom} (`/operational-framework/workstations`). |
| `POST /task/assistant/apercu` | rien n'est envoyé. Corps : `{checklist: {mode: "nouvelle", nom, description, posteId, heure, modeleId, extra} \| {mode: "existante", id} \| {mode: "aucune"}, lignes: [{modeleId?, nom, description?, sousCategorieId?, jours[], unParJour, heure, frequence, obligatoire, photo, priorite, garderNiveaux, garderControleurs}], niveaux: [id], routeNiveaux?, controleursDe?, extra: {}}`. Une ligne sans `modeleId` exige `sousCategorieId`. Rend `checklist` {mode, id, nom, operation (la création, si nouvelle)}, `routeNiveaux` (la route de rattachement que le panel emploie le plus), `items[]` {mode: `creer` \| `ajouter` (tâche identique existante, ajoutée à la checklist) \| `rien` \| `doublon`, nom, jour, heure, modeleId, modeleNom, existe, operations[]}, `aCreer`, `aAjouter`, `avertissements[]`. Une checklist nouvelle dont le nom existe déjà est reprise, pas recréée. |
| `POST /task/assistant/creer` | même corps (+ `seulementPremiere` : la checklist et la première tâche) : la checklist d'abord, puis chaque tâche (création, checklist, niveaux, contrôleurs) ; arrêt au premier refus. Rend aussi `creees`, `ajoutees`, `arret`. |
| `GET /task/sop/{id}/proposition` | **checklist depuis un standard** (Formation › fiche SOP › « Créer les contrôles de ce standard », qui ouvre `#/checklists?sop={id}`) : rien n'est écrit. `sop` {id, code, titre, poste, moment, objectif, version, codesChecklists} ; `checklist` : la checklist du panel dont le code (en tête de nom, « CP-07 — … ») est au classement de la SOP, sinon une nouvelle « code — titre » avec l'objectif, le poste de travail (par le nom du poste de la SOP) et la première heure citée par ses sections ; `lignes[]` : une par étape **critique** (repli : les points critiques) {nom (titre de l'étape, sans son heure), description (texte + « (Standard …, étape …) »), etape, section, photo (l'étape a une photo de référence), photoRef, heure (celle de l'étape, sinon de sa phase)} ; `reference` {id, nom, checklist} : la tâche dont viennent `sousCategorieId`, `niveaux` et `controleursDe` (la première de la checklist, ou d'une checklist du même poste de travail, sinon de la première checklist qui porte des tâches — signalé) ; `avertissements[]`. L'assistant s'ouvre avec ces lignes ; chaque ligne porte `sop: {id, etape}` et le corps `sopId` : à la création, le lien tâche ↔ étape entre dans `for_sop_tache`, et le code d'une checklist nouvelle dans le classement de la SOP. |
| `GET /task/sop/{id}/controles` | **les contrôles d'un standard** (la carte « Contrôles au panel » de la fiche SOP) : `checklists[]` {id, code, nom, heure, nbTaches} dont le code est au classement (ou est celui de la SOP) ; `codesSansChecklist[]` (cités, pas encore au panel) ; `taches[]` {id, nom, jour, heure, frequence, photo, obligatoire, actif, absente, checklist, checklistId, etape, stats {notes, moyenne, nc, conformite, derniere, dernierNc {date, shopId, magasin, note, commentaire}}} — les tâches de ces checklists et celles reliées à une étape (`for_sop_tache`), avec les avis des 30 derniers jours (`mac_task_review`, non-conformité = note sous le seuil `signalement`) ; `totaux` {taches, notes, conformes, nc, conformite} ; `seuil`, `depuis`, `erreurs[]`. |
| `PATCH /task/checklists/{id}` | `{nom?, description?, posteId?, heure?, apercu?}` → `PATCH /operational-framework/checklists/{id}` (PUT si le panel ne connaît pas PATCH), le corps reprenant les champs actuels de la checklist. |
| `PATCH /task/checklists/{id}/actif` | `{actif}` : **mettre en pause ou réactiver toutes les tâches d'une checklist** (vue Document, l'interrupteur du titre). Une checklist du panel n'a pas d'état actif : ni champ, ni route ; `PATCH …/checklists/{id}` ignore `is_active`. Ses tâches : `GET /operational-framework/checklists/{id}?include=tasks` (en pause comprises). `PATCH /tasks/{id}/active` **inverse** l'état et répond 500 même quand il l'a changé : il n'est appelé qu'une fois, pour les seules tâches dans l'autre état, puis `GET /tasks` est relu. Rend `taches[]` {id, avant, bascule, code, actif (relu), ok, erreur?}, `refus` (HTTP 502 et `error` si une tâche n'a pas l'état voulu). Une tâche aussi rangée dans une autre checklist y change aussi. |
| `DELETE /task/checklists/{id}` | `DELETE /operational-framework/checklists/{id}` ; ses tâches restent. Une checklist créée depuis cet écran part telle quelle ; une autre seulement avec `?confirmer=` = son nom exact au panel. |
| `PATCH /task/taches/{id}` | `{nom?, description?, jour?, heure?, frequence?, obligatoire?, photo?, priorite?, actif?, apercu?}` → `PATCH /tasks/{id}` avec les seuls champs changés, `actif` : `PATCH /tasks/{id}/active` sans corps, et seulement si la tâche est dans l'autre état — la route **inverse** l'état et répond 500 même quand elle l'a changé (openapi du panel) ; `GET /tasks` est relu et la réponse porte `actif`, l'état relu (`ok` faux s'il n'est pas celui voulu). `apercu: true` rend les appels sans les envoyer. |
| `DELETE /task/taches/{id}` | `DELETE /tasks/{id}` (vue Document : « Modifier la tâche » › « Supprimer la tâche… », 13/11/2026). Une tâche créée depuis cet écran (`con_cadre_cree`) part telle quelle ; une autre seulement avec `?confirmer=` = son nom exact au panel (409 s'il diffère, 404 si elle est introuvable, 403 sans `confirmer`). `?checklists=43,12` (10 au plus) : les checklists où l'écran la voit — son nom s'y lit quand `GET /tasks` (toutes pages) ne la rend pas, une tâche en pause. L'écran relit le cadre ensuite et dit si le panel la montre encore dans une checklist. |
| `PATCH /task/taches` | **le même réglage sur plusieurs tâches** (vue Document, « toute la checklist ») : `{ids: [taskId] (200 au plus), champs: {jour?, heure?, frequence?, obligatoire?, photo?}}`. `/tasks` est lu une fois, puis chaque tâche part comme `PATCH /task/taches/{id}` ; on continue après un refus. Rend `ok`, `refus`, `resultats[]` {id, ok, erreur} (HTTP 502 et `error` s'il y a un refus). |
| `POST /task/qui` | `{ids: [taskId]}` (200 au plus) : pour chaque tâche, `fait[]` {id, nom, poste, route} (les niveaux de poste qui la portent) et `controle[]` {id, type: self\|position, positionId, nom} (`GET /tasks/{id}/controllers`) ; `choix` {niveaux[] {id, nom, poste, posteId}, postes[] {id, nom, type}} (`/position-levels`, `/positions`). Lecture seule. |
| `POST /task/qui/modifier` | une opération : `{taskId, ajouterNiveau}` → `POST /{route}/{niveau}/tasks {task_id}` (la route que le panel emploie le plus) ; `{taskId, retirerNiveau, route}` → `DELETE /{route}/{niveau}/tasks/{taskId}` ; `{taskId, ajouterControleur: {type: self\|position, positionId}}` → `POST /tasks/{id}/controllers {controller_type, position_id}` ; `{taskId, retirerControleur}` → `DELETE /tasks/{id}/controllers/{id}`. Rend la ligne `qui` relue. |
| `GET /task/nomenclature` | **la nomenclature des checklists** (08/11/2026, `shared/src/checklists_codes.php`) : un code « zone.moment.numéro » (1.1.01), le même au panel (« 1.1.01 · Ouverture de la boutique »), dans Formation (le code de la fiche) et dans les SOP (leur classement) ; le nom se traduit (fr, nl, en). Rend `nomenclature` {zones[], moments[], checklists[] {code, fr, nl, en, ex[], panel}}, `points[]` {ou: panel\|fiche\|lien\|souscat, code, id, quoi, etat: fait\|afaire\|bloque, pourquoi?, changements?, avant?}, `totaux`, `structure[]` (fusion, partage, suppression : à faire au panel). Lecture seule. |
| `POST /task/nomenclature/appliquer` | `{apercu?}` : exécute les points « à faire » — `PATCH /task/checklists/{id}` au panel (nom, heure, zone, « (ex …) » ajouté à la description), le code et le titre des fiches de Formation (une nouvelle version « précision » quand la fiche en a une), les liens des SOP (`for_sop.checklists`) et des sous-catégories (`for_ref_souscat.checklists`). Idempotent ; un refus n'arrête pas les autres points. Formation accepte désormais les codes de la nomenclature et traduit un ancien code (AC-01 → 1.1.01). |
| `POST /task/ranger` | **ranger une tâche dans une checklist** (vue Document, « Ranger → AC-01 ▾ » sur une tâche qui n'est dans aucune checklist) : `{taskId, checklistId, reactiver?, niveaux?: [{id, route}], controleurs?: [{type: self\|position, positionId}]}`. `POST /operational-framework/checklists/{id}/tasks {task_id, sort_order}` (après sa dernière tâche ; 409 si elle y est déjà) ; s'il passe, `PATCH /tasks/{id}/active` si `reactiver`, puis un rattachement par niveau et un `POST /tasks/{id}/controllers` par contrôleur (ceux de la checklist que la tâche n'a pas, calculés par l'écran). Rend `ok`, `ordre`, `operations[]`, `qui` (HTTP 502 et `error` s'il y a un refus). |
| `POST /task/qui/lot` | **plusieurs** de ces opérations d'un coup (vue Document : une liste cochée, pour une tâche ou toute sa checklist) : `{ops: [{taskId, …}]}` (400 au plus). La route des rattachements se choisit une fois, les tâches touchées sont relues une fois à la fin ; on continue après un refus. Rend `ok`, `refus`, `operations[]` (chacune avec `taskId`, `ok`, `code`, `erreur`), `qui` (HTTP 502 et `error` s'il y a un refus). |
| `POST /task/connexion` | `{phone, password}` → `POST /panel/authenticate` : `{jeton, renouvellement, expire}`. Pour les routes que le compte consultant du cockpit n'a pas le droit d'écrire. Le jeton reste dans l'onglet (`sessionStorage`) et revient dans l'en-tête `X-Panel-Jeton` ; rien n'est gardé au serveur. `POST /task/connexion/renouveler {renouvellement}` → `POST /panel/refresh`. |

### `/production/flux/*` — l'application Production du magasin (`/production`)

Une application à part, `/production/?shop=4&date=YYYY-MM-DD&page=params|plan|suivi|cloture`
(`&embed=1` sans en-tête : c'est elle que le rail du cockpit intègre, ERP franchisé › Gestion de
production, quatre pages). Le jour se choisit dans la barre des jours de la page : d'hier à J+7
pour le plan, les sept derniers jours pour la validation et la clôture, toute autre date au
calendrier ; intégrée, la page renvoie le jour au cockpit (`postMessage({pfDate})`), qui le garde
d'une page du rail à l'autre. Le flux de la journée, en quatre pages :

| Page | Lecture | Écriture |
|---|---|---|
| 1. Paramètres | `GET /production/flux/params?shop=` | `POST /production/flux/params` `{shop, gp: {cuissons, categories, regles}, flux: {jours, obligatoires, veille, garde, stockMin, ajusterJ7, modePeu}, par}` |
| 2. Plan de production | `GET /production/flux/plan?shop=&date=` (jusqu'à J+7) | — |
| 3. Validation et suivi | `GET /production/flux/suivi?shop=&date=` (jusqu'à aujourd'hui) | `POST /production/flux/valider` `{shop, date, cuisson, lignes: {pid: pièces}, par}` |
| 4. Clôture | `GET /production/flux/cloture?shop=&date=` | `POST /production/flux/cloture` `{shop, date, lignes: {pid: {report, jete, reste, compte}}, par}` |
| 5. Fours et équipe | `GET /production/flux/fours?shop=&date=` (jusqu'à J+7) | `POST /production/flux/fours` `{shop, fours: [{id, nom, plaques, chauffe}], categories: {cat: {four, temp, duree, parPlaque}}, operateurs: [{id, nom, de, a}], etapes: {cat: [étape]}, etapesProduits: {pid: [étape]}, par}` ; `POST /production/flux/fours/simuler` (même corps + `date`) : les deux Gantt sans rien écrire |

**Hors du cockpit, la page Suivi seule** (demande du 06/10/2026) : `/production/?shop=4&date=…`
ouvre toujours le suivi, sans les étapes (`page=` est ignoré) ; Paramètres, Plan, Clôture et Fours
restent dans l'écran Gestion de production du cockpit (`&embed=1`).

- **Durée de vie** (demande du 06/10/2026, maquette C) : chaque produit est **short life** (S, vendu
  le jour même), **medium life** (M, se garde 2 à 3 jours) ou **long life** (L, une semaine et plus).
  Elle se règle par catégorie, avec des exceptions produit. Rangée dans `pfParams:{shop}` sous
  `vie: {cat: {catCle: S|M|L}, prod: {pid: S|M|L}}` : seulement ce qui s'écarte de la proposition.
  Proposition par catégorie : long life pour ce qui se garde au lendemain (`flux.garde`) et la
  biscuiterie, les cookies, les cakes, l'épicerie, la confiserie ; medium life pour les pains, tartes,
  tartissières, quiches, entremets à partager, salades et plats ; short life pour le reste
  (viennoiserie, petite boulangerie, sandwichs, wraps, pâtisserie et entremets individuels). Par
  produit : brownies et brookies en long life. Ordre : le réglage du produit, puis la proposition
  du produit, puis la catégorie (son réglage, sinon sa proposition).
  - `GET /production/flux/suivi` porte sur chaque produit `vie`, `vieCat` (celle de sa catégorie),
    `vieAuto` (la proposition propre au produit, ou null), `vieProd` (le réglage du produit, ou null),
    `vieExc` (il s'écarte de sa catégorie), et `vie: {categories: [{cle, nom, groupe, vie, defaut,
    regle, produits, exceptions}], maj}` : les catégories suivies ce jour.
  - `cases[]` : l'heure entamée porte aussi `v`, ce qui s'y est déjà vendu (son `prev` ne couvre que
    le reste de l'heure) ; vendu + prévu = la vente attendue de l'heure.
  - `prevH: {heure: pièces}` : la prévision de chaque heure de la journée, passées comprises (la
    même que `cases[].prev` pour une heure à venir entière).
  - `POST /production/flux/vie` `{shop, cat: {catCle: S|M|L|null}, prod: {pid: S|M|L|null}, par}` :
    la pose depuis le suivi, sans toucher au reste des réglages ; null revient à la proposition ;
    `flux.enregistre` reste faux pour un magasin qui n'a posé qu'elle. L'enregistrement des
    Paramètres la garde. 400 sans magasin ; 422 pour une valeur hors S, M, L, un produit ou une
    catégorie invalide, ou rien à poser.
  - L'écran : trois onglets. Short et medium life gardent le suivi heure par heure ; le « trop »
    devient « Jeté ce soir » (short) ou « Se garde demain » (medium). Le long life se lit en stock :
    vendu par jour (`moyJ`, sinon `prevJ`), le stock face à 3 jours de vente, les jours de stock,
    « Sous le stock » quand il ne dépasse pas son stock minimum de recuisson (0 sans réglage) ; le
    conseil est la cuisson déjà prévue aujourd'hui, sinon de quoi tenir 3 jours. Le S · M · L sous
    chaque produit pose son exception ; « Régler par catégorie » ouvre le réglage des catégories.
    L'onglet suit l'adresse (`&vie=S|M|L`).
  - La clôture : un produit medium ou long life se garde par défaut (`lignes[].garde`, `lignes[].vie`),
    comme une catégorie « se garde » ; un short life se jette.

- **Par jour de la semaine** (`flux.jours[1..7]`) : le nombre de cuissons du jour (les n premières
  cuissons du magasin, leurs parts ramenées à 100 %) et la **production minimum de la 1re cuisson**
  en % de la journée : la 1re cuisson est relevée à ce minimum, les suivantes réduites d'autant.
  Une catégorie qui ne cuisait qu'à une cuisson absente ce jour-là passe à la dernière du jour.
- **Obligatoires** (`flux.obligatoires[pid] = {jours, min}`) : planifiés les jours cochés, au moins
  `min` pièces en 1re cuisson, même sans vente dans la base. Par défaut : l'assortiment obligatoire
  du cockpit (`con_prod_product.must`), tous les jours, son minimum (`qmin`, sinon 2).
- **Préparées la veille** (`flux.veille`, catégories ; la viennoiserie par défaut) : le plan d'un jour
  porte la colonne « à préparer pour demain matin » = la 1re cuisson du lendemain (base des mêmes
  jours que le lendemain). **Se garde** (`flux.garde` ; biscuits, cakes, épicerie, boissons par
  défaut) : la clôture propose de les garder, le reste se jette.
- **Heure maximum de vente** (`flux.heureMax`, `{pid: "HH:MM"}`, demande du 04/10/2026, « pistolet
  11:00 ») : le produit ne se vend plus après cette heure. Sa prévision s'arrête là (l'heure entamée
  au prorata) ; seules les cuissons dont la vente ouvre avant elle le portent (la 1re au moins), chacune
  pour ce que le produit vend dans sa période, la dernière gardée prenant aussi les commandes retirées
  plus tard ; à J−7, une dernière vente juste avant l'heure n'est pas « trop peu » ; le stock minimum de
  recuisson s'arrête à cette heure. Vide = toute la journée ; une heure hors de 00:01–23:59 est refusée
  (422). Le plan la rend par produit (`lignes[].heureMax`), l'écran la montre « ≤ 11 h » à côté du nom ;
  Paramètres › 4 · Les produits : colonne « Vendu jusqu'à ». `POST /production/flux/heure-max`
  `{shop, heureMax: {pid: "HH:MM" | "" | null}, par}` la pose ou la retire (vide ou null) pour quelques
  produits sans toucher au reste des réglages : un magasin qui n'a rien enregistré garde ses réglages
  proposés (`flux.enregistre` reste faux). 422 pour une heure invalide, rien d'écrit.
- **Poids de J−7** (`gp.regles.poidsJ7`, 0 à 100, 40 par défaut, demande du 04/10/2026) : le même
  jour de la semaine passée pèse ce pourcentage de la prévision, les autres jours lus de la base
  se partagent le reste ; à 0, la moyenne simple (toutes les semaines pareil). `base.poidsJ7` :
  le poids appliqué (`null` quand c'est la moyenne simple : poids 0, J−7 pas lu ou fermé).
- **Comptoir et commandes** (demande du 03/10/2026) : les commandes ne sont pas des ventes
  comptoir. Le panel ne joint aucun article aux commandes (`/shops/{id}/client-orders`, `products`
  vide) ; ils sont dans le ticket de la commande (`id_transaction`), souvent payé avant le jour du
  retrait. La prévision part du comptoir seul : les tickets de chaque jour de la base moins ceux
  des commandes encaissées ce jour-là, à l'heure de leur ticket (`base.commandes.retirees`, pièces
  par jour retirées en moyenne). Les commandes POS et webshop retirées le jour planifié
  s'ajoutent ensuite à la cuisson de leur heure de retrait (`commandes` : `pos`, `webshop`, `ca`,
  `pieces`, `sansDetail` = à payer au retrait, articles encore inconnus ; par ligne
  `commandesJour = {pos, webshop}`). Les tickets de commande lus se gardent (`ppTk:{shop}`).
- **Plan** : par produit (section › catégorie › produit, triés par volume), vendu à J−7 au comptoir
  (`j7.magasin` : tickets moins ceux des commandes), webshop et commandes POS retirées ce jour-là
  (`j7.webshop`, `j7.commandes`, articles de leur ticket ; nombre et montant dans `j7.webshop`,
  `j7.commandes` en tête) ; la prévision comptoir du jour ; le
  report de la veille (la clôture d'hier, déduite de la 1re cuisson) ; à produire par cuisson
  (`c[id] = {sortie, plaques, plaque, stock, prevu, fait, zone, ajustJ7, cmd, ws}`), le total, le CA au prix du magasin.
- **Parts de cuisson par catégorie** (`gp.categories[cat].parts = {idCuisson: %}`, demande du
  03/10/2026 : « les tartes, 30 matin, 30 midi, 30 après-midi ») : la production du jour de la
  catégorie se répartit selon ces parts (au prorata si elles ne font pas 100) ; `cuissons` en
  découle (les parts non nulles). Sans parts propres (`null`), la catégorie suit les parts de la
  journée et le minimum de la 1re cuisson ; avec, le minimum ne s'y applique pas. Un jour à moins de
  cuissons, la part d'une cuisson absente va à la dernière cuisson de la catégorie qui reste.
- **Step de production** (`gp.categories[cat].plaque`, les pièces par fournée ; `steps` = `[1, 8, 20]`
  proposés, un autre nombre reste permis, `null` = à l'unité) : la production et la proposition J−7
  s'arrondissent à ce step. **Stock minimum de recuisson** (`flux.stockMin[cat]`, pièces) : en
  dessous, le suivi annonce un manque et conseille de recuire (jusqu'à la limite de la catégorie).
- **J−7, trop ou trop peu** (demande du 03/10/2026) : par produit, `j7.derniere` (l'heure du
  dernier ticket), `j7.poubelle` (le jeté du panel, ou de la clôture de J−7 si plus grand ; `null`
  non lu), `j7.manque` (la prévision entre la dernière vente et la dernière vente du magasin,
  `j7.derniereVente`), `j7.verdict` `peu` (épuisé avant la fermeture) | `trop` (poubelle) |
  `mixte` | `juste` | `aucune` (pas vendu) | `null` (tickets pas lus), `j7.plus` (arrondi au step
  supérieur) et `j7.moins` (arrondi au step inférieur), `step`. La
  proposition vise le besoin de J−7, `j7.besoin` = `j7.vendu` + manqué, face à `j7.plan` (le plan
  du jour avant ajustement) : `plus` = ce qui manque au plan pour l'atteindre, `moins` = ce qui le
  dépasse, au plus la poubelle (pas de double compte quand la prévision est déjà sous J−7). Avec
  `flux.ajusterJ7` (oui par défaut), la proposition en tient compte : `plus` s'ajoute à la cuisson
  qui couvre l'heure du manque (la dernière à défaut), `moins` se retire en partant de la dernière
  cuisson (un obligatoire garde un step en 1re cuisson) ; `ajustJ7` = ce qui a été appliqué. Avec
  `flux.modePeu = 'stock'`, le trop peu relève plutôt le stock minimum de recuisson du produit
  (`stockMin` de la ligne, repris par le suivi).
- **Suivi** : une cuisson met ses pièces en vitrine à l'ouverture de sa période (validé, sinon le
  plan). Pour chaque produit, `cases[]` heure par heure : passé = report + sorti − vendu (tickets),
  à venir = stock actuel + cuissons à venir − prévision (l'heure entamée au prorata). `manque`
  (première heure projetée sous zéro et le déficit), `verdict` rupture | manque | trop | ok,
  `conseil` (pièces et plaques à recuire), `stockMin` (le seuil de recuisson du produit).
- **Moyenne vendue au suivi** (demande du 04/10/2026) : chaque produit porte `moy` (`{heure:
  pièces}`, une valeur par heure de `heures`) et `moyJ` (la journée) : la moyenne simple de ce
  qui s'est vendu au comptoir les mêmes jours des semaines lues (6 par défaut, réglage
  `semaines`), sans les commandes (les articles de leur ticket sortent de la base), portions
  ramenées à la pièce. Ce n'est pas la prévision : celle-ci pondère J−7 (`poidsJ7`) et coupe à
  l'heure maximum de vente. `base.joursLus` liste les jours de la moyenne, `base.commandesRetirees`
  dit si les commandes ont pu être lues. La base de prévision la garde à côté du profil (`moy`,
  cache `gpBase7:…`). Pour comparer, chaque produit porte aussi `vc` (`{heure: pièces}`, le vendu au
  comptoir de chaque heure passée ou entamée, sans les commandes ; null pour une heure à venir) et
  `vcJ` (la journée) ; `vendu` reste la vitrine, commandes retirées comprises. À l'écran, tout le
  tableau de surveillance est en nombres entiers (l'API garde une décimale) ; sous chaque produit,
  la ligne « moy. 6 dimanches » (le jour suit la date) donne la moyenne de chaque heure ; la case
  « moyenne par heure » la masque. La ligne « vendu comptoir » s'ajoute avec sa case (décochée par
  défaut), le vendu en vert à 25 % au-dessus de la moyenne, en orange à 25 % en dessous.
- **Suivi et clôture** : la vitrine se vide du comptoir et des commandes retirées (à leur heure de
  retrait) ; le ticket d'une commande payée pour un autre jour n'en sort rien.
- **Fours** (demande du 03/10/2026) : les fours du magasin (1 à 6 ; `plaques` = plaques par
  fournée) et, par catégorie, la cuisson : `four` (`null` = hors four), `temp` (°C), `duree` (min
  par fournée), `parPlaque` (pièces par plaque) ; proposés d'après le nom et la section
  (`auto`) tant que rien n'est enregistré (`pfFours:{shop}`). `gantt.fours[].fournees[]` : pour
  chaque cuisson du plan, les plaques de chaque catégorie (pièces ÷ pièces par plaque, au-dessus),
  regroupées par four et par réglage, la plus chaude d'abord, en fournées de la capacité du four,
  enchaînées pour sortir à l'ouverture de la vente sans recouvrir la cuisson précédente
  (`debut`, `fin`, `temp`, `duree`, `plaques`, `capacite`, `categories`, `retard` en minutes) ;
  `occupation` (min), `utilisation` (% : minutes de cuisson sur la plage de production, de la 1re
  heure « au four » à la dernière ouverture de vente, `fenetre` ; plus de 100 % = le four ne suffit
  pas), `remplissage` (% : plaques enfournées sur la capacité des fournées), `horsFour`, `retards`,
  `axe` (heures du Gantt), `entree` (par cuisson, les pièces de chaque catégorie : l'écran recalcule
  le Gantt avec des fours ou des réglages pas encore enregistrés, bouton « Rafraîchir le Gantt »).
- **Grouper par température** (demande du 03/10/2026) : une fournée réunit les catégories d'un four
  à la même température ; chacune sort à sa durée (`categories[].sortie`), la fournée dure la plus
  longue. La plus chaude d'abord, mais un four commence par la température où il est resté ;
  changer de température coûte la chauffe du four (`fours[].chauffe`, 0 à 120 min, 10 par défaut ;
  `fournees[].chauffe`), comptée dans l'occupation. Chaque catégorie d'une fournée porte ses `produits` ([nom, pièces], dans l'ordre
  des fournées) : les feuilles de cuisson de la journée (une page par cuisson, four par four)
  et la page de chaque four à l'impression.
- **Répartir sur les fours** : `four = '*'` (proposé pour toute catégorie qui passe au four) : les
  plaques d'une même température, fournée pleine par fournée pleine, au four qui la sortirait le
  plus tôt (sa charge de la cuisson face à sa fenêtre libre avant l'ouverture, chauffe comprise :
  le four déjà à cette température passe devant) ; ajouter un four et « Rafraîchir » répartit.
- **Étapes et opérateurs** (demande du 03/10/2026) : une étape = `{nom, quand: avant|apres, minutes,
  par: plaque|piece|lot, op}` ; par catégorie (`etapes`, proposées tant que rien n'est enregistré,
  `etapesAuto`) et propres à un produit (`etapesProduits`, elles remplacent celles de sa catégorie).
  Les opérateurs : `{id, nom, de, a}` (service). `equipe` : par opérateur, ses tâches (`debut`,
  `fin`, `etape`, `nom`, `qte`, `par`, `minutes`, `quand`, `cuisson`, `retard` = minutes après
  l'ouverture de la vente pour une finition, `horsService`), `charge` (min), `service` (min),
  `utilisation` (%) ; `aAttribuer` (étapes sans opérateur), `heures` (minutes de travail du jour),
  `retards`, `horsService`, `axe`. Avant cuisson : au plus tard pour finir à l'entrée au four (à
  l'ouverture de la vente hors four) ; après cuisson : au plus tôt dès la sortie ; les étapes d'un
  même produit se suivent dans leur ordre, même à deux opérateurs. Une catégorie finie après
  cuisson sort du four d'autant plus tôt (`fournees[].cible`). Chaque tâche porte `pieces` et
  `produits` ([nom, pièces], du plus produit au moins produit) : l'écran en tire l'impression par
  poste, une page A4 par four et par opérateur (fournées ou tâches dans l'ordre, détail des
  produits, case à cocher, signature).
- **Sonde** : `GET /production/flux/sonde?shop=&date=` (lecture seule, des comptes et des noms de
  champs, jamais un client) : les commandes du jour, encaissées ou non, les routes du panel essayées
  pour leurs articles, la part des tickets pro qui sont des commandes ; `&liste=1` : la taille et
  les bornes de la liste des commandes. `champsClient` : les noms des champs du client d'une
  commande (jamais leurs valeurs).
- **Commandes d'un produit** (demande du 04/10/2026) : `GET /production/flux/commandes?shop=&date=`
  rend les commandes retirées le jour planifié et à J−7, non annulées :
  `{date, j7, clientsLus, nomsComplets, commandes: [{jour, heure (retrait), id (n° de commande),
  canal (compt = POS, cc = webshop, liv = webshop livré), statut, client, pro, montant,
  lignes: [[pid, pièces]], sansDetail}]}`. Les articles sont ceux des tickets déjà lus pour le plan
  (`ppTk:{shop}`). Le client se relit au panel à chaque appel et ne s'écrit nulle part : une société
  garde son nom ; une personne sort en « Prénom N. », en entier seulement quand l'API exige une
  session (`nomsComplets`) ; jamais de téléphone ni d'e-mail. Panel muet : les commandes du plan
  sans client (`clientsLus: false`). Un nom tout en capitales sort écrit comme un nom. L'écran du
  plan les lit au premier produit déplié : un clic sur un produit commandé ce jour-là ouvre sous
  sa ligne l'heure de retrait, le client et la quantité de ce produit, rien d'autre.
- **Validation** : le même enregistrement que l'écran historique (`ppFait:{shop}:{date}`, `c[cuisson]`),
  plus qui et quand (`v[cuisson] = {le, par}`).
- **Clôture** : reste = report d'hier + sorti − vendu − jeté déjà déclaré au panel ; `report`
  (gardé pour demain) devient le stock de départ du plan du lendemain (`pfCloture:{shop}:{date}`).
  Rien n'est écrit au panel : ce qui se jette est à encoder en caisse.
- **Comptage réel à la clôture** (demande du 04/10/2026) : le panel n'a aucune route pour la
  production réelle ni pour le stock de fin de journée (26 routes sondées, seule la poubelle répond ;
  les mouvements de production de la caisse ne vivent que dans la copie de la base, arrêtée au 13/07).
  Le reste calculé repose donc sur le sorti validé, sinon sur le plan. L'équipe peut compter la
  vitrine : `POST /production/flux/cloture` accepte par produit `compte` (0 à 5 000, vide ou null =
  pas compté, 422 sinon) et rend `comptes`. `GET` rend par ligne `compte`, `ecart` (compté − reste
  calculé) et `sortiReel` (compté + vendu + jeté déclaré − report d'hier : la production que le
  compté laisse supposer), et en totaux `compte`, `comptes`, `ecart`, `valeurEcart` (au prix de
  vente). À l'écran, une saisie du compté répartit la ligne (gardé pour une catégorie « se garde »,
  jeté sinon) ; « Tout garder », « Tout jeter » et « Proposition » partent du compté quand il existe.
- **Dernière vente à la clôture** (demande du 04/10/2026) : `GET` rend par ligne `derniere` (l'heure
  entamée du dernier ticket du produit au comptoir, les tickets des commandes retirés ; null si
  rien au comptoir), `derniereA` (`"HH:MM"`, la minute de ce ticket, quand le relevé la porte et
  qu'elle tombe dans la même heure ; null sinon), `venteApres` (ce que le produit vend d'habitude
  après cette heure, sur son profil, jusqu'à la dernière vente du magasin ou à son heure maximum de
  vente), `epuise` (`venteApres` ≥ 1 et vitrine vide : compté 0, sinon reste calculé 0) et
  `heureMax`. En tête : `derniereVente` et `derniereVenteA` (le dernier ticket du magasin), et en
  totaux `epuises`. La minute vient du relevé des tickets (`svP{shop}:{date}`, champ
  `d: {pid: "HH:MM"}`), gravé à la lecture du jour depuis le 04/10/2026 ; un jour relevé avant ne
  donne que l'heure. À l'écran : la colonne « Dernière vente » après « Vendu », « 16:42 » ou
  « 16 h », en orange avec « épuisé » ; une tuile « Vides avant la fin » compte ces produits et la
  vente perdue estimée. Le compté saisi recalcule « épuisé » sans recharger.

### `/exploitation/semaine-jours` — la semaine jour par jour (dashboard téléphone, onglet Semaine)

Demande du 04/10/2026 : le dashboard magasin au téléphone passe en trois onglets, Exploitation,
Contrôle et Semaine (maquette A « les feux », `panel/docs/maquettes/dashboard-3-onglets/`). L'onglet
Semaine montre un damier jour × mesure. Le chiffre, l'objectif et le résultat de chaque jour
viennent déjà de `/exploitation/jour?date=` (`magasins[].semaine`) ; cette route ajoute ce qui ne se
lit que jour par jour.

`GET /exploitation/semaine-jours?shop=4&date=YYYY-MM-DD` — la semaine (lundi → dimanche) de la date :

```json
{ "shop": 4, "du": "2026-09-28", "au": "2026-10-04",
  "jours": [ { "date": "2026-10-03", "futur": false, "aujourdhui": false,
               "controles": { "rendus": 8, "total": 11, "notes": 7, "nc": 0, "aControler": 1, "sansPhoto": 1,
                              "manquent": ["Photo du comptoir - Biscuiterie", "…"],
                              "sansPhotoNoms": ["Photo du comptoir - Traiteur"] },
               "poubelle": { "pieces": 76, "cout": 36.2 } }, … ] }
```

- **Contrôles** : les tâches obligatoires du panel ce jour-là (`/pwa/tasks?date=&shop=`, une tâche
  dont le panel ne dit pas qu'elle est facultative compte), comptées comme l'onglet Contrôle :
  rendues **avec leur photo**, notées, non conformes (note sous le seuil, 4), à contrôler, et les
  noms de celles qui manquent. Depuis le 06/10/2026, une tâche cochée sans photo n'est plus rendue :
  elle se compte à part (`sansPhoto`, `sansPhotoNoms`), ni rendue ni manquante. Le dimanche 4/10 à
  Halle passe ainsi de 9 rendus sur 11 à 0 sur 11, 9 cochés sans photo. Le dashboard applique la
  même règle (tuile Contrôles du téléphone, lignes « Tâches du jour » et « Contrôles en photo »).
  Gardées cinq minutes pour aujourd'hui, une demi-heure pour un jour passé
  (`dsCtrl2:{shop}:{date}`) : les notes du consultant arrivent après coup.
- **Poubelle** : les pièces jetées déclarées et leur coût net, comme `/exploitation/invendus` sur un
  jour (mêmes caches `inv:{shop}:{d}:{d}`, les jours manquants lus au panel en parallèle).
- Les jours à venir sont rendus vides (`futur: true`, `null`), sans appel au panel ; un jour dont le
  panel n'a jamais répondu : `controles: null`.

Côté écran, les couleurs suivent des seuils réunis dans `MA` (public/dashboard/dashboard.js) : chiffre
≥ 100 % de l'objectif vert, ≥ 90 % orange ; résultat ≥ 15 % des ventes vert, ≥ 5 % orange ; matière
≤ 35 % vert, ≤ 45 % orange ; main-d'œuvre ≤ 20 % vert, ≤ 25 % orange ; poubelle ≤ 1,5 % du chiffre
vert, ≤ 3 % orange ; contrôles tous rendus vert, ≥ 80 % orange ; clients ≥ 95 % de J−7 vert, ≥ 85 %
orange. Une journée en cours ne passe pas au rouge : gris tant qu'elle n'est pas finie.

### `/exploitation/invendus` — les invendus et la poubelle

`GET /exploitation/invendus?shop=4&date=2026-10-02` (le jour), `?shop=4&du=&au=` (la semaine, le mois), sans `shop` le
réseau magasin par magasin (`?periode=jour|7|30` pour le cockpit : `magasins[]` avec `ca` et `part` = coût ÷ CA lu en
une fois sur `/consultant/shops/sales-kpis`, `produits[]` additionnés d'un magasin à l'autre — trente au plus, avec
`parMagasin` — `parMotif` du réseau, et `reseau` : `cout`, `part`, `pieces`, `caPerdu`, `declarent` sur `magasins`).
L'écran cockpit **Magasins › Invendus et poubelle** (`#/invendus-poubelle`) le lit tel quel. Source unique, mesurée le 03/10/2026 : `GET /shops/{id}/products/waste?date_from=&date_to=`
du panel, qui rend par produit les pièces jetées (`waste_qty`), le coût de recette de ces pièces (`recipe_waste_gross`,
**TTC** : 0,725 € le croissant pour 0,684 € net), la valeur de vente perdue (`ca_waste_net`) et le motif dominant
(`top_reason` : `expiration`, `damage`, `tasting`, `quality`). Le filtre par motif n'existe pas (mesuré : `reason=`
ignoré), seul le motif dominant d'un produit est connu.

```json
{ "shop": 4, "magasin": "Atelier by - Halle", "lu": true, "declare": true, "date": "2026-10-02",
  "pieces": 41, "cout": 89.83, "coutBrut": 95.23, "caPerdu": 297.96, "references": 2, "coutSource": "panel",
  "produits": [ { "pid": 1300017, "nom": "Sandwich (10 + 5)", "categorie": "Petite Boulangerie", "pieces": 27, "cout": 80.26, "coutBrut": 85.08,
                  "caPerdu": 274.16, "motif": "expiration", "motifLib": "fin de journée", "motifPieces": 27, "vendus": 30, "taux": 47.4 } ],
  "parMotif": [ { "motif": "expiration", "lib": "fin de journée", "pieces": 41, "cout": 89.83 } ],
  "report": { "dispo": false, "motif": "Les reports au lendemain ne se lisent pas dans le panel : …" }, "source": "…" }
```

`lu` est faux quand le panel ne répond pas (rien n'est alors retranché du résultat) ; `declare` est faux quand la
réponse est vide — mesuré : Corbais et Sombreffe ne déclarent rien, Halle et Gosselies déclarent. `cout` est le coût
de production **net** : le coût de recette du panel pour ce magasin × pièces quand il existe et tient face au brut
(entre 70 % et 100 %), sinon le brut ÷ 1,06. Mesuré : le panel rend un brut de 0 sur un tiers des références de
Gosselies (Couque au Beurre, Pain Doré…) : elles sont prises au coût de recette actuel (`auCatalogue`), et celles qui
n'ont de coût nulle part comptent zéro et sont comptées (`sansCout`). `caPerdu` : la valeur du panel quand il la
chiffre, sinon pièces × prix de vente du magasin (`perduCatalogue`) — mesuré : sur une fenêtre d'un jour le panel
rend 0,00 là où la semaine rend 274,16 € pour les mêmes pièces. En vue Jour, `vendus` et `taux` (jetées ÷ (jetées +
vendues)) viennent du relevé gravé des ventes du jour, sans lecture de plus. Cache `inv:{shop}:{du}:{au}` : dix minutes quand la fenêtre
touche aujourd'hui ou hier, six heures sinon ; un panel muet ressert la dernière lecture.

**Les reports au lendemain** (« carryover ») n'ont pas de route de lecture : la caisse les écrit comme une production du
matin (`POST /product-movements`, motif `carryover`, lu dans le journal `product_movement` de la base partagée qui
s'arrête à la mi-juillet) et le document OpenAPI du panel (`/swagger/openapi.json`, 933 routes) n'en expose aucune
lecture. L'écran le dit (`report.motif`) plutôt que de les inventer.

**Le détail des saisies** (demande du 09/10/2026) : `GET /exploitation/invendus/detail?shop=4&date=` (ou `&du=&au=`) rend,
pour un magasin, le même total par produit que la carte (`produits`, `pieces`, `cout`, `caPerdu`, `references`,
`parMotif`) et chaque saisie de caisse — `saisies[]` : `le`, `heure`, `operateur` (nom court « Prénom N. » pris sur
`/shops/{id}/employees`, gardé un jour sous `inv:ops:{shop}`), `operateurId`, `pid`, `produit`, `categorie`, `pieces`,
`motif`, `motifLib`, `source` — dans l'ordre du temps, avec `saisiesPieces`, `parOperateur[]` et `parHeure[]`. Les
saisies viennent du journal `product_movement` de la base partagée (`movement_type = 'WASTE'`), le seul endroit qui
porte l'heure et l'opérateur : le panel ne rend qu'un total par produit (mesuré le 09/10/2026 : ni `group_by`, ni
route de mouvements, ni « evidence » sous `/shops/{id}`). `journal` dit jusqu'où il va (`derniere`, gardée dix minutes
sous `inv:journal:{shop}`), s'il couvre la fenêtre (`couvre`) et, sinon, pourquoi les saisies manquent (`motif`) —
mesuré : il s'arrête au 14/07/2026 pour chaque magasin. Le dashboard magasin l'ouvre dans une modale depuis la ligne
« − Invendus et poubelle » du P&L court et depuis la carte « Invendus et poubelle ». La réponse porte aussi
`remarques[]` (ci-dessous) et `motifsQualite` (`quality`, `damage`).

**Agir sur un problème de qualité** (demande du 09/10/2026). Sur une ligne au motif `quality` ou `damage`, la modale
propose deux actions. `GET /exploitation/invendus/actions?shop=4&date=&pid=` rend de quoi les préparer :
`recette.lignes[]` (les matières du produit, par `rpApi`), `reclamation` (`candidates[]` : les matières de la recette
qui sont chez un fournisseur réclamable, `acheteFini` quand la recette n'a qu'une matière — un produit acheté fini —,
`matieres[]`, `fournisseurs[]`, `livraisons[]`, `motifs[]` et `motifSuggere`, pris sur les références réclamables
gardées dix minutes sous `rc:refs:{shop}` ; `indispo` quand le compte consultant manque), `producteur` (qui a déclaré
la production de la référence ce jour-là dans le journal, `null` sinon), `operateurs[]` (id, nom court) et
`remarques[]` déjà faites sur ce produit ce jour. La réclamation part par `POST /fournisseurs/reclamation`, la même
route que le téléphone (sans photo ; au téléphone, un lien ouvre le formulaire complet déjà rempli). La remarque va à
`POST /equipe/remarques` `{shop, employeId | employeNom, texte, le, heure, pid, produit, pieces, motif, saisieId,
auteur}` → `{ok, id, remarque}` (422 sans texte ou sans personne), gardée dans `con_operateur_remarque` — les
évaluations des opérateurs — et journalisée (« Équipe »). `GET /equipe/remarques?shop=4[&employe=][&du=&au=]` les
relit (`remarques[]`, `parOperateur[]`).

**Dans le P&L.** `GET /exploitation/jour` et `GET /exploitation/periode` portent sur chaque magasin et sur le réseau
`invendus` (coût net, `null` si le panel est muet), `invendusPct`, `invendusPieces`, `invendusDeclare`,
`invendusSource`, et le résultat les retranche : `net = CA − coût matière − invendus − main-d'œuvre − frais généraux`
(demande du 03/10/2026). Rien de déclaré vaut zéro ; un panel muet ne retranche rien et le dit. La série du mois
(`serie[].net`) ne les porte pas : une fenêtre par jour coûterait trente lectures par magasin.

### `/planogramme/standard` — le comptoir standard : un seul plan, ses moments, ses rotations

Un seul plan pour tous les magasins. La géométrie est fixe (`consultant/src/plano_std.php`) : 25 sections de 30 cm, sections 1–2 =
caisse ; zones `z0` sec mortex blanc (1–8), `z1` frigo (9–12), `z2` sec mortex (13–16), `z3` frigo (17–20), `z4` sec
table bois (21–25) ; niveaux `e3` top picking, `e2`, `e1b` étage 1 arrière, `e1a` étage 1 avant (les frigos et la table
bois n'ont que l'étage 1) — 66 emplacements. Les produits viennent du catalogue (API panel) ; un emplacement porte **un
produit par moment** de la journée : `matin` (jusqu'à 10 h), `midi` (11–14 h), `aprem` (dès 15 h), les mêmes heures que les
ventes du dashboard. Un produit « toute la journée » tient les trois moments.

`GET /planogramme/standard?date=2026-09-20` (sans `date` : aujourd'hui ; `GET /planogramme` est un alias) :

```json
{ "date": "2026-09-29",
  "layout": { "sections": 25, "largeurCm": 30, "caisse": [1, 2],
              "zones": [ { "id": "z1", "nom": "Frigo sandwichs", "nomDefaut": "Frigo", "type": "frigo", "mat": null, "de": 9, "a": 12 } ],
              "niveaux": [ { "k": "e3", "nom": "Étage 3", "court": "É3", "sub": "Top picking · 10 cm", "cm": 10 } ],
              "periodes": [ { "k": "matin", "nom": "Matin", "court": "M", "de": 0, "a": 10 } ] },
  "emplacements": [ { "cle": "3|e2", "section": 3, "niveau": "e2", "zone": "z0", "journee": false, "moments": 2,
      "occupants": [ { "periodes": ["matin", "aprem"], "journee": false, "ref": "1610006", "nom": "Croissant", "groupe": "Viennoiserie",
                       "qte": 24, "photo": null, "crop": null, "du": "2026-09-29", "par": "CEO", "le": "2026-09-29 19:12:15" },
                     { "periodes": ["midi"], "journee": false, "ref": "1620004", "nom": "Mini - Rhubarbe", "qte": 18, "…": "…" } ],
      "ref": "1610006", "nom": "Croissant", "qte": 24, "…": "le produit principal (celui qui tient le plus de moments)" } ],
  "totaux": { "emplacements": 66, "remplis": 65, "partages": 1, "sansQuantite": 2, "unites": 924 },
  "modifie": { "le": "2026-09-29 19:12:20", "par": "CEO" }, "enVigueurDepuis": "2026-09-29", "source": "…" }
```

`qte` est ce que l'emplacement contient plein ; c'est elle qui fait les rotations. `photo` est une photo déposée au
cockpit (sinon la photo de la recette du panel), `crop` son recadrage carré `{x, y, s}`.

**Écrire** (chaque écriture rend le plan complet, comme le `GET`) :

| Route | Corps | Effet |
|---|---|---|
| `PUT /planogramme/standard/emplacement` | `{section, niveau, periodes?, ref, nom?, groupe?, qte?, crop?}` | pose `ref` sur les moments `periodes` (`"journee"` ou absent = les trois, sinon `["midi"]`, `["matin","aprem"]`…). Les produits déjà là cèdent ces moments et gardent les autres ; un produit déjà posé ailleurs n'est pas retiré. |
| idem | `{section, niveau, periodes?, qte?, crop?}` sans `ref` | règle le produit qui tient exactement ces moments, ou le seul qui les croise ; `409` si l'emplacement est ambigu ou vide. |
| idem | `{section, niveau, periodes?, ref: null}` | vide l'emplacement sur ces moments. |
| `POST /planogramme/standard/photo` | `{section, niveau, periodes?, data}` | photo en data-URL (jpeg, png, webp, 6 Mo) ; `data: ""` revient à la photo du panel. |
| `PUT /planogramme/standard/zone` | `{zone: "z1", nom}` | renomme une zone (vide = nom par défaut). |
| `POST /planogramme/standard/vider` | `{confirmer: true}` | vide tout le plan (historique gardé). |

**Historique.** Chaque ligne a `du` / `au`. Changer de produit ou de quantité ferme la ligne en cours à la veille
(`au`) et en ouvre une nouvelle datée du jour ; une ligne ouverte le jour même est modifiée sur place. La photo et le
recadrage se modifient sur place. `?date=` relit le plan d'un jour passé ; les rotations d'un jour lisent le plan de ce
jour-là.

`GET /planogramme/standard/photos?refs=1610006,1620004` — la photo de recette du panel par référence, téléchargée une
fois sous `uploads/plano/panel/` : `{ "photos": { "1610006": { "url": "uploads/plano/panel/1610006.jpg", "nom": "…" } },
"restants": 0 }`. 24 références par appel ; `restants` dit combien il en reste à télécharger.

`GET /planogramme/standard/ventes?jours=14` — les unités vendues au comptoir par référence sur le réseau (le sélecteur de
produits les classe par ventes).

**Les rotations.** `GET /planogramme/rotations?shop=2&jours=7&au=2026-09-28` (`shop=reseau` pour tous les magasins ;
`jours` 7, 14 ou 30 ; `au` par défaut hier) :

```json
{ "du": "2026-09-22", "au": "2026-09-28", "jours": ["2026-09-22", "…"], "simulation": false, "appels": 0,
  "periodes": [ { "k": "matin", "nom": "Matin", "court": "M", "de": 0, "a": 10 } ], "sansQuantite": ["8|e3"],
  "magasins": [ { "id": "2", "nom": "Atelier by Berlo - Corbais", "court": "Corbais",
      "ouverts": ["2026-09-22"], "nonLus": [], "fermes": [], "sansB2b": ["2026-09-26"], "comptoir": 0.74, "horsComptoir": 29.5,
      "sections": { "5": { "zone": "z0", "capacite": 74, "jours": { "2026-09-22": 0.85, "2026-09-26": null }, "moyenne": 1.04 } },
      "emplacements": { "3|e2": { "ref": "1610006", "qte": 24, "vendus": { "2026-09-22": 31 }, "vendusMoyen": 29.4, "rotation": 1.62,
          "blocs": [ { "ref": "1610006", "periodes": ["matin", "aprem"], "journee": false, "qte": 24, "jours": { "2026-09-22": 22 },
                       "vendusMoyen": 21.0, "rotation": 0.88 } ] } } } ],
  "reseau": { "sections": { "5": 1.04 }, "comptoir": 0.74 }, "source": "…" }
```

- **Ventes comptées.** Les unités vendues au comptoir, relevé horaire du panel (`svP`). Le B2B est retiré : les unités
  des tickets pro (`pb` dans le relevé) sont ôtées produit par produit, au prorata de chaque heure. Un jour dont le pro
  n'est pas encore lu (`sansB2b`) est laissé hors de la moyenne ; le cron le complète (`svB2bMoisson`, « produits pro »
  dans la sortie de `svCron`).
- **Rotation d'un produit** = unités vendues pendant les heures de ses moments ÷ `qte`. Celle d'un emplacement =
  la somme de ses produits ; celle d'une section = la moyenne des emplacements pondérée par leur capacité
  (`qte` × moments tenus / 3) ; celle du comptoir, idem sur tout le plan.
- **Plan lu.** Chaque jour se calcule avec le plan en vigueur ce jour-là. Si aucun plan n'existait sur la fenêtre,
  le plan actuel sert de simulation (`simulation: true`) ; `plan=actuel` force ce mode.
- `comptoir` : la rotation moyenne du comptoir du magasin sur ses jours lus (au réseau : la moyenne des magasins) ;
  `horsComptoir` : la part (en %) des unités vendues au comptoir qui sont des produits absents du plan.

**La proposition d'après les ventes.** `GET /planogramme/standard/proposition?jours=28&rotation=1.5` (`jours` 14, 28
ou 56 ; `rotation` 1, 1,5, 2 ou 3) propose, emplacement par emplacement et moment par moment, les produits et les
quantités d'après les ventes moyennes au comptoir :

- **Structure gardée.** Chaque emplacement garde sa famille : le groupe du produit qui l'occupe aujourd'hui (un
  emplacement libre prend celle de son voisin d'étage). La proposition ne déplace ni le frigo ni la boulangerie.
- **Ventes.** Unités vendues au comptoir (clients pro retirés) pendant les heures du moment, en moyenne par magasin et
  par jour ouvert lu sur la fenêtre (relevés `svP` gravés, aucun appel au panel).
- **Choix.** Dans chaque famille et pour chaque moment, les meilleures ventes prennent les emplacements. Un produit en
  place ne sort que pour un produit qui vend nettement plus (au moins 30 % et une demi-unité par magasin et par moment
  de plus) ; les nouveaux prennent les emplacements les plus visibles (étage 1 avant, arrière, étage 2, étage 3). Un
  lissage garde le produit du moment voisin quand l'écart ne compte pas. Hors comptoir : boissons chaudes, bundles, B2B,
  extras, glaces et yaourts. Les obligatoires ne sont pas forcées : celles que les ventes laissent dehors sont listées.
- **Quantité.** Ventes moyennes du moment ÷ `rotation`, arrondie au-dessus, entre un minimum de présentation
  (3 / 4 / 4 : étage 3 / 2 / 1) et un plafond (15 / 30 / 50). Un produit sur plusieurs moments prend la quantité de son
  moment le plus fort.

Réponse : `emplacements[]` (`cle`, `famille`, `actuel[]`, `propose[]` avec `periodes`, `qte`, `vendus` par moment,
`plafonne`, `faible`, `obligatoire`, et `statut` : `identique`, `quantite`, `change`, `libre`), `resume` (`changes`,
`quantites`, `identiques`, `unitesActuel`, `unitesPropose`, `faibles`), `entrants[]`, `sortants[]`, `absents[]` (meilleures
ventes sans place et pourquoi), `obligatoires` (`exigees`, `placees`, `dehors[]`), `joursLus`, `regle`.

`POST /planogramme/standard/proposition` — `{jours, rotation, cles: ["3|e1a", …]}` recalcule la proposition avec les
mêmes paramètres et l'applique aux emplacements donnés (les `identique` sont sautés), avec l'histoire du plan : ce qui
change aujourd'hui ferme la version d'hier. Rend le plan (comme `GET /planogramme/standard`) et `appliques`.

**Le montage en magasin (tablette).** La page `planogramme/?shop=2` montre le plan zone par zone au moment de la journée
(choisi à l'heure de la tablette). `GET /planogramme/standard/montage?shop=2&date=2026-09-29` →
`{ "zones": { "z0": { "photo": "uploads/plano/montage/…jpg", "auteur": "Tablette", "quand": "2026-09-29 07:42:10" } } }` ;
`POST /planogramme/standard/montage` `{shop, zone: "z0", date?, data, auteur?}` pose la photo de la zone montée
(`data: ""` la retire). La tâche du panel « Photo du comptoir - <zone> » est retrouvée par le nom de la zone.
`GET /visites/conformite` lit ce plan : emplacements tenus, zones photographiées montées le jour même.

### `/production/saisons` et `/production/obligatoire` — l'assortiment obligatoire, toute l'année ou par saison

Une référence obligatoire l'est **toute l'année**, ou **pendant une saison** : une gamme saisonnière du panel (Noël,
Automnale, Saint-Nicolas…), récurrente chaque année (seuls le jour et le mois comptent, la fin est comprise). Pendant
sa saison elle est exigée comme les autres ; hors saison elle n'est ni exigée ni comptée manquante. Une gamme qui
couvre l'année (Standard, B2B) n'est pas une saison. Un produit n'est **saisonnier** que s'il est dans une gamme
saisonnière et dans aucune gamme permanente.

Les dates des gammes viennent de la base partagée (`product_availability_period`) ; leur contenu (quels produits)
seulement de l'API du panel (`/product-availability-periods/{id}/products`, la table de liaison de la base est
vide), lu pour toutes les gammes et gardé 12 h (réglage `assortimentGammes`). Une gamme que le panel ne rend pas
garde sa dernière lecture réussie.

`GET /production/saisons[?date=2026-09-29][&rafraichir=1]` :

```json
{ "aujourdhui": "2026-09-29",
  "saisons": [ { "id": 8, "emoji": "🎄", "nom": "Noël & Nouvel An", "nomPanel": "🎄 Gamme Noël & Nouvel An (Décembre-Janvier)",
                 "debut": "11-01", "fin": "01-15", "recurrente": true,
                 "fenetre": { "du": "2026-11-01", "au": "2027-01-15", "ouverte": false, "jours": 33 },
                 "produits": ["4100001", "4100002"], "lu": true, "alerte": null, "obligatoires": 4 } ],
  "permanentes": [ { "id": 14, "emoji": "🥖", "nom": "Standard", "produits": 363 } ],
  "obligatoires": { "annee": 12, "parSaison": { "6": 4, "8": 4 }, "exigibles": 16, "saisonInconnue": 0 },
  "alertes": [ "🍦 Glace commence le 04/01 alors que son nom dit « avril » : jour et mois inversés au panel ?" ],
  "contenuLe": "2026-09-29 20:09:59", "contenuSource": "api", "source": "…" }
```

Les saisons ouvertes d'abord (celle qui ferme le plus tôt en tête), puis celles qui ouvrent. `fenetre` est la saison
en cours, sinon la prochaine ; `jours` compte jusqu'à la fermeture (ouverte) ou l'ouverture (fermée). `alertes` signale
une date de début dont le jour et le mois semblent inversés par rapport au nom, une gamme dont le panel ne rend pas
les produits, et les obligatoires rattachées à une saison disparue (plus exigées).

`PUT /production/obligatoire/{ref}` — `{ "must": true, "saison": 8 | null, "qmin": 4 }` : ne touche que l'obligatoire,
sa saison et son minimum (la fiche de production n'est pas réécrite). `saison: null` = toute l'année ; une gamme
permanente vaut toute l'année ; une saison inconnue → `422`. `must: false` retire la référence (minimum et saison
remis à zéro). `qmin` absent garde le minimum en place ; hors de 0..9 999 → `422`. Réponse :
`{ ok, ref, must, qmin, saison, exigible, saisonFenetre }`. Depuis le 19/11/2026, `PUT /production/produit/{ref}` (la
fiche) ne touche plus l'obligatoire : cette route-ci est la seule qui l'écrit (voir « Le produit : une seule source »).

**Le catalogue** (`GET /production/catalogue`) ajoute à chaque produit : `saisons` (gammes saisonnières du produit),
`standard` (il est aussi dans une gamme permanente), `saisonnier`, `saison` (celle de son obligatoire, ou `null`),
`exigible` (obligatoire exigée aujourd'hui) et `saisonFenetre` ; `periods` porte les noms des gammes quand la base ne
les donne pas.

**Les visites** (`GET /visites/conformite`) ne comptent que les obligatoires exigées : au dernier jour de vente pour
l'assortiment, aujourd'hui pour les obligatoires sans place au comptoir. `assortiment` ajoute `saisonnieres` (exigées
de saison) et `horsSaison` (obligatoires de saison non exigées à cette date).

### `/formation/*` — le module Formation (`/formation`) et le manuel opératoire (31/10/2026)

Le référentiel RH du panel — postes (`/positions`), niveaux ou sous-postes (`/position-levels`),
compétences, formations, procédures opératoires, base de connaissances — lu avec le compte
consultant. `GET /formation/referentiel` (tout, `_cache=600`),
`GET /formation/liens` (procédures, formations et ressources de chaque compétence, `_cache=900`),
`GET /formation/competence|niveau|procedure|formation|ressource?id=`, `GET /formation/sonde?chemin=` (test d'une route du référentiel,
liste blanche), `GET /formation/pdf?type=poste|niveau|procedure&id=` (PDF du panel relayé),
`GET /formation/config` (`{cockpitUrl}` : l'adresse du « Retour au cockpit » du rail, config.php, ou null). Sans
compte panel : `503 {indispo, raison}`. Chaque réponse porte `appels[]` (code HTTP, lignes, durée
de chaque lecture du panel). Les routes `/career-*` du panel sont déclarées en 500 dans son
swagger : les postes passent par `/positions`. Détail, constats et sécurité : `formation/docs/formation.md` ;
les 237 routes : `formation/docs/formation-routes.md`.

Écritures (toutes relues au panel, journalisées, caches corrigés) : `POST|DELETE /formation/niveau/{nid}/competences[/{cid}]`,
`POST /formation/competence/{cid}/liens {type, id}`, `DELETE /formation/competence/{cid}/liens/{type}/{id}`,
`POST /formation/competences`, `PATCH|DELETE /formation/competences/{cid}`, `POST /formation/postes {code: P12|P9}` (créer dans le panel un poste
du référentiel v25 et son niveau ; rend `{ok, deja, poste{id, nom}, niveau{id, nom}, appels}`). Réponse `{ok, deja?, …l'état relu, appels[]}` ; un refus du panel
ou un écart à la relecture : `502 {ok: false, error, appels}`.

Parcours compétences (`/formation/parcours/`, 31/10/2026) : **retiré le 06/11/2026** — les routes `/parcours*` répondent `404`
(« route inconnue ») ; les tables `ceo_parcours` et `ceo_parcours_etape` sont effacées (voir docs/formation.md, « Parcours retiré »).
Retirées le même jour avec l'écran *Compétences des équipes* : `GET /formation/equipe`, `PUT|DELETE /formation/employe/{eid}/competences/{cid}`,
`PUT /formation/employe/{eid}/poste` → `404`.
Manuel opératoire (1er nov. 2026) : `GET /formation/manuel` rend `{parties: [preouverture, ouverture, operationnel, formation],
procedures{id: {partie | null, videos[{url, titre}], majLe}}, formationsDefaut{FO: partie}, formations{FO: partie}}` (réglages du
cockpit ; sans ligne, la partie d'une procédure se déduit de la section du panel, celle d'une formation de src/data/manuel_formations.json) ;
`PATCH /formation/manuel/formation/{FO} {partie?: cle | null, supports?: [{url, titre, etape: 0-9 | null}]}` (null = répartition par défaut ;
clé absente = inchangée ; supports https, vingt au plus) ; `GET /formation/manuel` rend aussi `supports{FO: [...]}` ; `PATCH /formation/manuel/procedure/{id} {partie?: cle | null, videos?: [{url, titre}]}` (clé absente = inchangée ; https
seulement, dix vidéos au plus ; 422 sinon). Rien n'est écrit au panel. Depuis le lot 6 (06/11/2026), l'écran « Manuel en ligne »
qui les lisait est retiré ; ces routes restent (Référentiel › Procédures et la fiche d'une formation s'en servent, la reprise
`POST /formation/ref/importer-panel` y lit la partie et les vidéos de chaque procédure), comme `GET /formation/referentiel` et
`GET /formation/procedure`, que le CRM lit.
`GET /formation/carte` (carte des métiers, à garder en cache côté écran : `_cache=300`) rend `{chemin{metiers[{id, nom, cle, libelle,
maitrise, maitriseCompetences, niveaux[{id, nom, nouvelles, total, avecFormation, personnes}]}], tronc[], entrepreneur[], reseau[{id, nom}]},
polyvalence{competences, metiers[{cle, libelle, niveau, competences, personnes}], paliers{3,2,1,0}, avecCompetences}, effectifs{actifs,
sansPoste, places, magasins}, manques{sansFormation, sansProcedure, competences, niveauxVides[]}}` — des comptes, aucun nom de personne.
Détail : `formation/docs/formation.md`.

### `/tablette/book` et `/tablette/photos` — les données de la tablette des vendeuses

La tablette « Book vendeuses » (`panel/public/tablette/`, application compilée du dépôt `pwa_sales_tablet`) lit ses produits,
catégories et saisons au BO ; le reste (allergènes UE, FAQ, services, réflexes de vente, statistiques) reste embarqué.
Code : `panel/src/tablette.php`. Le lien d'un magasin est `tablette/?shop=<id>` (+ `&lang=nl`, `&prices=0`) ; la tablette
garde `shop` sur l'appareil.

`GET /tablette/book?shop=4[&ensemble=comptoir|tout][&rafraichir=1]` (sans `shop`, ou magasin inconnu : le réseau) :

```json
{ "schema": 1, "version": "27f01940c216303f7932a9a5042b07d5d5d4f188", "genereLe": "2026-10-02T09:12:00+02:00",
  "shop": { "id": "4", "nom": "Halle" }, "ensemble": "comptoir",
  "book": {
    "categories": [ { "id": "g-viennoiserie", "n": ["Viennoiserie", "Viennoiserie"] } ],
    "seasons": [ { "id": "s8", "img": "img/s/christmas-new-year-range.png", "m": [11, 12, 1], "n": ["Noël & Nouvel An", ""],
                   "dates": ["1er novembre au 15 janvier", "1 november t/m 15 januari"], "tip": ["", ""] } ],
    "products": [ { "id": "1610006", "cat": "g-viennoiserie", "season": "s8", "img": "uploads/tablette/1610006-640c.jpg",
                    "price": 1.3, "unit": ["pièce", "stuk"], "best": true, "name": ["Croissant", ""], "desc": ["", ""],
                    "pitch": ["", ""], "ingr": ["", ""], "al": ["gluten", "oeufs", "lait"], "tr": [], "alKnown": true,
                    "trKnown": false, "alRaw": "", "diet": null, "keep": ["Conservation : Comptoir Frigo - 1 (2°C – 4°C).", ""],
                    "dlc": 1, "cross": ["1700012"], "crossLine": ["", ""],
                    "combos": [ { "avec": ["Boissons chaudes", ""], "quand": ["Matin (avant 11 h)", "Ochtend (voor 11 u)"],
                                  "nom": ["", ""], "cible": 7.5, "ids": [] } ] } ] },
  "manque": { "total": 98, "photos": 39, "nl": 98, "allergenes": 43, "descriptions": 98 },
  "photosRestantes": 12,
  "sources": { "produits": "…", "photos": "…", "best": "…", "saisons": "…", "allergenes": "…" } }
```

- **Textes** : paires `[FR, NL]`, `""` quand le néerlandais n'existe pas (la tablette affiche alors le français). Seuls
  les noms de groupes ont un néerlandais (brouillon `TB_GROUPES_NL`, à faire valider) et les saisons dont le panel porte
  un alias `nl`. `pitch`, `ingr`, `tip`, `crossLine` sont vides : aucune source n'existe.
- **Vente additionnelle** (`combos`, `cross`) : les combos du réseau (écran Croisements, table `con_combo`) dont le
  produit fait partie de A — même règle que l'écran : groupe, catégorie ou produit exacts. Pour chacun : `avec` = B en
  toutes lettres (« (groupe) » retiré), `quand` = le moment (`matin`, `midi`, `apresmidi` ; vide = toute la journée),
  `nom` = le surnom du combo (vide quand ce n'est que « A × B »), `cible` = la target d'attache en % (ou `null`), `ids`
  = les produits de B présents au book, meilleures ventes d'abord, 4 au plus, le produit lui-même exclu (vide quand B
  est hors comptoir, comme les boissons). `cross` = ces produits réunis, sans doublon. Sans combo : `[]`.
- **Produits** : `ensemble=comptoir` (défaut) = les produits du planogramme standard + ceux des gammes saisonnières
  ouvertes ou qui ouvrent sous 45 jours + les obligatoires exigées ; planogramme vide → tout le catalogue actif.
  `tout` = tout le catalogue actif. `id` = l'id produit du panel (`pwaId`). Triés par catégorie puis par nom.
- **Catégories** : le groupe du BO (`product_category_group`, le premier quand la catégorie en a deux), sinon la
  catégorie ; `id` = `g-` + le nom sans accents. Dans l'ordre Viennoiserie, Boulangerie, Pâtisserie, Tartes, Quiches,
  Traiteur, Biscuiterie, Épicerie, Boissons, Fêtes & Occasions, Bundle & Promotion, B. 2 B., puis les autres.
- **Saisons** : celles de `/production/saisons` (actives, ni permanentes ni terminées), dans l'ordre du calendrier (date
  de début). `id` = `s` + l'id de la gamme ; `m` = ses mois, du premier au dernier, Nouvel An passé ; `dates` écrites en
  toutes lettres ; `img` = une illustration embarquée dans la tablette choisie par mot-clé du nom (Noël, Saint-Nicolas,
  Épiphanie, Saint-Valentin, Pâques, Fête des mères, Glace/Estivale, Automne, Hiver), sinon `""`. `season` d'un produit
  = sa gamme ouverte, sinon celle qui ouvre le plus tôt ; la clé est absente s'il n'en a aucune au book.
- **`price`** : le prix réseau du catalogue (`prix` : saisi au BO, sinon moyenne des boutiques, sinon prix conseillé),
  `null` s'il n'y en a pas. **`unit`** : le poids de la fiche (`600 g`, `1,2 kg`), sinon `pièce`/`stuk` pour un produit
  vendu à la pièce, sinon vide. **`best`** : les 8 meilleures ventes au comptoir du magasin sur 28 jours (relevés
  quotidiens `svP`, aucun appel au panel), parmi les produits du book ; sans magasin ou sans vente relevée, celles du
  réseau. **`diet`** : `"vege"` si `product.is_vegetarian`, sinon `null` (aucun indicateur vegan n'existe).
  **`keep`** : le lieu de stockage et sa consigne, puis la réchauffe, en français (« Conservation : Comptoir Frigo - 1
  (2°C – 4°C). Réchauffer 10 min à 180 °C. ») ; jamais la seule température (4 °C par défaut, pain compris). La base
  partagée ne porte que l'id du lieu de stockage : son nom et sa consigne (`storage_name`, `storage_description`)
  viennent de `GET /products` du panel — une lecture pour tout le catalogue, gardée 24 h (`ceo_app_setting`
  `tablettePanelProduits`) ; la réchauffe du panel quand elle est > 0, sinon celle de la base. Panel muet : la dernière
  liste lue, sinon la base seule. Mesuré le 02/10/2026 : 49 des 98 produits du comptoir ont un lieu de stockage nommé au
  panel (les autres pointent des `id_storage` 1, 2, 5, 24 que le panel ne nomme pas). **`dlc`** : jours entiers,
  arrondis vers le bas à une heure près (1 444 min = 1) ; moins de six heures, ou inconnue → `0` (« immédiat »). Durée
  du catalogue du BO, sinon `product.shelf_life_minutes`, sinon celle du panel (`GET /products`).
- **Allergènes** : `al` ne porte que les 14 identifiants UE (`gluten`, `crust`, `oeufs`, `poisson`, `arach`, `soja`,
  `lait`, `noix`, `celeri`, `moutarde`, `sesame`, `sulfites`, `lupin`, `mollusques`). Deux sources, dans l'ordre :
  1. **`product.allergene`**, s'il se lit EN ENTIER comme une liste d'allergènes nommés (français, néerlandais ou
     anglais) : il fait foi, `alKnown: true`, `alRaw` = le texte. Mesuré le 02/10/2026 : vide partout.
  2. Sinon **la recette du produit au panel** (`product.id_recipe`, à défaut celui de `GET /products`) :
     `GET /recipes/{id}`, ses sous-recettes `GET /subrecipes/{id}` (récursivement, 6 niveaux au plus, chacune une
     fois — `GET /recipes/{id}` d'une sous-recette rend `200 []`), et chaque matière première `GET /materials/{id}`
     (seule la fiche détaillée porte `allergens: [{id, code, name}]`, pas la liste `/materials`). Le référentiel est
     `GET /allergens` du panel (les 14 codes UE, id → code) : un allergène se reconnaît par son id, puis par son code ;
     `cereals_gluten` → `gluten`, `crustaceans` → `crust`, `eggs` → `oeufs`, `fish` → `poisson`, `peanuts` → `arach`,
     `soybeans` → `soja`, `milk` → `lait`, `nuts` → `noix`, `celery` → `celeri`, `mustard` → `moutarde`,
     `sesame_seeds` → `sesame`, `sulphur_dioxide_sulphites` → `sulfites`, `lupin` → `lupin`, `molluscs` → `mollusques`
     (table en dur seulement si le référentiel n'a jamais pu être lu). Les emballages (catégorie de matière
     « … (Emballage) » ; `is_part_of_package` vaut 0 même pour eux et n'est pas lu) ne comptent pas, sauf s'ils portent
     des allergènes. `al` = l'union des allergènes des matières. **`alKnown: true` seulement si** tout l'arbre a été lu
     et date de moins de 24 h, qu'il compte au moins une matière hors emballage, que CHAQUE matière porte une liste
     non vide dont chaque allergène est reconnu (id dans le référentiel, code cohérent, l'un des 14), et que
     `product.allergene` est vide. **Une liste vide veut dire « jamais saisie », pas « sans allergène »** (mesuré : les
     œufs, le beurre, les fromages et le sel du traiteur ont une liste vide). Sinon `alKnown: false`, `al` garde les
     allergènes connus (la tablette les montre « contient », le reste « à vérifier ») et `alRaw` dit pourquoi, en
     français : « Allergènes non renseignés au panel pour : Fondant chocolat. », « Recette du panel pas encore lue en
     entier. », « Recette introuvable au panel. », « Recette du panel sans matière première. », « Allergène du panel
     non reconnu : … » — précédé du texte de `product.allergene` s'il en a un qu'on ne sait pas lire.
  3. Sans recette : `al: []`, `alKnown: false`, `alRaw` = « Pas de recette au panel. ».

  `alRaw` est vide quand `alKnown` vient de la recette. Les traces n'existent nulle part : `tr: []`,
  `trKnown: false`. **`alKnown: false` interdit à la tablette d'afficher le produit « sans » un allergène.**
  Recettes, sous-recettes, matières et référentiel sont gardés 24 h par entrée (`ceo_app_setting`
  `tabletteAllergenes` = `{reference: {codes, le}, recettes: {id: {nom, materiaux: [{id, nom, cat}], sous, le}},
  sousRecettes: {…}, materiaux: {id: {nom, cat, allergenes: [{id, code}], le}}}`, entrées inutilisées oubliées après
  30 jours). Chaque calcul du book relit au panel ce qui manque ou a plus de 24 h, six requêtes de front, 8 s au plus
  (`GET /products` à part, 6 s au plus) : ce qui n'est pas lu à temps reste « à vérifier » et sera lu au calcul suivant
  — un book ainsi incomplet (ou calculé panel muet) ne se garde que 30 minutes au lieu de six heures. Le temps qui
  reste relit d'avance les entrées de 18 à 24 h (heure étalée par entrée), pour que le cache n'expire jamais d'un bloc.
  Un premier calcul à froid (~220 lectures pour les 98 produits du comptoir) en demande deux. Une panne du panel ne
  casse jamais le book : les allergènes déjà connus restent « contient », tout le reste passe « à vérifier ».
- **`img`** : la vignette `uploads/tablette/<ref>-640c.jpg`, sinon la photo du panel `uploads/plano/panel/<ref>.<ext>`,
  sinon `""` ; chemins relatifs à la racine publique du BO. Les vignettes sont carrées (640 × 640, moins si l'original
  est plus petit ; JPEG 80) : une photo qui ne l'est pas est posée entière au milieu, ses bords prolongés jusqu'au
  carré — la tablette montre les photos en carré, sans rien couper. Elles se font à
  la lecture, 40 au plus et en 3 s au plus par appel ; la tablette ne déclenche jamais de téléchargement au panel.
- **`manque`** : par produit du book — sans photo, sans nom néerlandais, allergènes à vérifier (`alKnown: false`,
  partiels compris), sans description ; `total` = produits à qui il manque au moins une des quatre. **`photosRestantes`** : photos à lire au
  panel (jamais lues, fichier perdu, absence notée il y a plus de sept jours) + vignettes pas encore faites — ce que
  `POST /tablette/photos` ferait.
- **`sources`** : une phrase par source (`produits`, `photos`, `best`, `saisons`, `allergenes`) — ce qui a été lu, ou
  pourquoi c'est vide. `produits` dit la couverture de `keep` et `dlc` (« conservation : 49/98 (dont 48 depuis le
  panel) ») ; `allergenes` compte les produits complets, partiels, sans allergène connu et sans recette, nomme les
  matières sans allergènes saisis qui bloquent le plus de produits, et dit ce qui a été lu au panel (référentiel
  `/allergens`, cache, lectures, temps, lectures remises). Une source muette laisse ses champs vides et le dit ici ; le
  book répond quand même `200`.
- **Cache** : le book est calculé une fois pour six heures (`ceo_app_setting` `tabletteBook:<shop|reseau>:<ensemble>`),
  trente minutes si ses lectures au panel n'ont pas abouti ; `rafraichir=1` le recalcule (et relit au panel les
  recettes, matières et fiches de plus de 24 h, pas les autres). Les photos sont relues à chaque appel : une photo arrivée change `version`, que la tablette
  compare pour se recharger. `version` = sha1 du contenu de `book`.
- **Erreur** : catalogue illisible ou vide → `500` `{ "erreur": "book indisponible : …" }` (la tablette garde ses données
  d'exemple) ; base injoignable → `503` du contrôleur frontal (`{ "error": … }`).

`POST /tablette/photos` — `{ "shop": "4" | null, "ensemble"?: "comptoir" | "tout" }` → `{ "faites": 40, "restants": 69,
"manquantes": 78 }`. Pour les produits du book de ce magasin : au plus 24 photos de recette lues au panel (même chaîne
et même table `con_plano_std_photo` que le planogramme, mais la recette est lue par l'`id_recipe` du catalogue,
`PanelApi::recipePhotos`, sans passer par l'assortiment d'un magasin), téléchargées sous `uploads/plano/panel/`, puis
leurs vignettes (80 au plus, 25 s au plus). `faites` = références traitées par l'appel (photo lue, absence notée pour
sept jours, ou vignette faite) ; `restants` = ce qu'un appel suivant ferait encore ; `manquantes` = produits toujours
sans photo. L'écran BO rappelle tant que `restants > 0`. Sans compte panel configuré alors qu'il reste des photos à
lire → `503` `{ "error": "compte API du panel non configuré…", "faites", "restants", "manquantes" }`. La tablette ne
l'appelle jamais.

### `/tablette/objectifs` — les objectifs de l'accueil de la tablette

`GET /tablette/objectifs?shop=4[&date=2026-10-02][&rafraichir=1]` (sans `shop`, ou magasin inconnu : le réseau,
`shop: null` ; `date` absente, future ou illisible → aujourd'hui). Code : `panel/src/tablette_objectifs.php`.

```json
{ "schema": 1, "genereLe": "2026-10-02T20:15:00+02:00", "date": "2026-10-02", "shop": { "id": "4", "nom": "Halle" },
  "ca": { "semaine": { "du": "2026-09-28", "au": "2026-10-04", "realise": 7472.3, "objectif": 13962.82, "attendu": 9255.18 },
          "mois":    { "du": "2026-10-01", "au": "2026-10-31", "realise": 3572.45, "objectif": 61000, "attendu": 3694.64 } },
  "venteAdd": { "semaine": { "parTicket": 2.41, "cible": null, "tickets": 482 },
                "mois":    { "parTicket": 2.38, "cible": null, "tickets": 121 } },
  "sources": { "ca": "Résultat › Semaine et › Mois du BO (…) ; semaine : objectif au budget validé ; …",
               "venteAdd": "Articles par ticket = lignes de caisse ÷ tickets (…) ; semaine : 4/4 jours moissonnés ; …" } }
```

- **`ca`** : les chiffres de Résultat › Semaine et › Mois (`GET /exploitation/periode`, ceux du dashboard magasin), pas
  recalculés. Semaine = lundi → dimanche qui contient `date` ; mois = son mois calendaire. `realise` = CA **TTC**
  encaissé (ventes caisse après remise : `ca` du margin-heatmap du panel, = `income` du daily-summary, taxe comprise) du
  début de l'étendue jusqu'à `date` incluse. `objectif` = celui de l'étendue entière : le budget validé du mois
  (`con_shop_month_perf.revenue_budget`), à défaut le CA théorique de l'étude (`ca_theorique`), réparti jour par jour par
  la pondération réseau sur les jours où le magasin ouvre — une semaine à cheval sur deux mois prend chaque jour dans le
  budget de son mois. `attendu` = la part de cet objectif des jours jusqu'à `date` comprise. Pour une `date` passée,
  réalisé et attendu se relisent dans les `jours` de Résultat (quelques centimes d'arrondi). Réseau : la ligne `reseau`
  de Résultat (objectif et attendu sur les seuls magasins qui en ont un). `objectif`/`attendu` `null` : pas de
  pondération adoptée, ou ni budget ni CA théorique ; les trois `null` : ventes non lues, vue en panne, magasin inactif.
- **`venteAdd`** — « articles par ticket » (décision du 02/10/2026), la mesure de Ventes › primes, lue dans la moisson
  horaire des tickets du panel (`/transactions/{id}?include=products`, gravée par jour et par magasin :
  `ceo_app_setting` `pvL<magasin>:<jour>`, voir `panel_ventes.php`) ; aucun appel au panel. Une **ligne** = un produit
  encaissé sur le ticket, quelle que soit sa quantité (trois croissants sur une ligne comptent 1) ; tous les tickets du
  magasin, clients pro compris. `parTicket` = total des lignes ÷ total des tickets (pas une moyenne de moyennes), arrondi
  à 0,01, du lundi ou du 1er jusqu'à `date` incluse — **la moisson s'arrête à la veille** : la journée en cours n'y est
  jamais, et un jour pas encore moissonné manque (rien avant le 01/08/2026). `tickets` = les tickets de cette base (`0`
  si les jours lus n'en ont aucun, `null` si aucun jour n'est lu ; `parTicket` est alors `null`). Réseau = tous les
  magasins actifs. `cible` = la target cross-selling du magasin (`ceo_app_setting.venteCrossTargets`, en lignes par
  ticket, la dernière posée au plus tard le mois de `date` — posée par `POST /ventes/cross-target {shop, target, m}`,
  aucun écran du BO ne la règle aujourd'hui) ; `null` sans target, et toujours `null` pour le réseau (les targets se
  posent par magasin).
- **`sources`** : `ca` = la définition, puis, par vue, la source de l'objectif de CE magasin (budget validé, CA théorique,
  partiel s'il manque un mois) ou pourquoi c'est `null`, et l'heure du calcul ; `venteAdd` = la définition de la ligne,
  les jours moissonnés sur les jours attendus par vue (jours-magasin pour le réseau), la cible ou son absence.
- **Cache** : Résultat lit tout le réseau au panel (~12 s pour les deux vues, mesuré) : elles se calculent une fois pour
  tous les magasins, avec la moisson (une requête groupée), et se gardent 10 min (`ceo_app_setting` `tabletteObjectifs:<date>`), 1 min si une source a manqué ;
  un verrou MySQL sérialise les calculs. Sous PHP-FPM, un calcul complet de moins de 2 h est servi aussitôt et recalculé
  après la réponse ; ailleurs, l'appel qui trouve le cache expiré attend le calcul. `rafraichir=1` recalcule.
- **Erreur** : `500` `{ "erreur": "objectifs indisponibles : …" }` ; une vue en panne laisse ses champs à `null` et le dit
  dans `sources.ca`, l'autre répond ; une moisson illisible laisse `venteAdd` à `null` et le dit dans `sources.venteAdd`.

### `/tablette/remarques` — les remarques des clients saisies sur la tablette

Une vendeuse note au comptoir ce qu'un client a dit ; la tablette l'envoie, l'écran BO « Tablette vendeuses » les
montre (carte « Remarques des clients ») avec une bascule « Traitée ». Code : `panel/src/tablette_remarques.php` ; table
`panel_tablette_remarque`, créée au démarrage par `installer.php` (`ensureTabletteRemarques`) et dans `shared/sql/schema.sql`.
Contrat figé avec la tablette (`pwa_sales_tablet`, `src/data/remarks.ts`). **Accès** : l'API est ouverte (auth
désactivée en production, comme tout le cockpit) et ces routes n'ajoutent aucun contrôle — le plafond par magasin et
par jour borne ce qu'un appel abusif peut remplir. Même origine que le BO : la tablette est servie depuis
`panel/public/tablette/`, aucun en-tête CORS n'est posé.

`POST /tablette/remarques` (la tablette) — `{ "id": "<uuid>", "shop": "4" | null, "type": "compliment" | "suggestion" |
"reclamation", "texte": "…", "langue": "fr" | "nl", "saisieLe": "2026-10-02T18:40:12+02:00" }` →
`201` `{ "ok": true, "id": "<uuid>" }` ; déjà reçue → `200` `{ "ok": true, "id", "doublon": true }`.

- **Idempotence** : `id` (8-4-4-4-12 hexadécimal, rangé en minuscules) est la clé primaire. Le doublon est reconnu avant
  toute autre règle : un renvoi n'est jamais refusé, même plafond atteint.
- **`400` `{ "erreur": "…" }`** (définitif, la tablette jette la remarque) : `id` absent ou mal formé, `type` hors des
  trois, `texte` vide ou de plus de 1 000 caractères (compté après retrait des espaces de bord ; les caractères de
  contrôle, hors retours à la ligne et tabulations, sont retirés). Seules ces trois erreurs du corps rendent `400`.
- **Le magasin ne fait jamais perdre une remarque** : `null` ou `""` = sans magasin ; un `shop` qui n'est pas un magasin
  connu (`shops`, sinon `ceo_shop`) est accepté (`201`) et gardé sans magasin (`shop_id` NULL), la valeur reçue rangée
  telle quelle dans `shop_brut` (32 caractères au plus) — l'écran BO l'affiche « magasin inconnu (<valeur>) ».
- **Corrigé plutôt que refusé** : `langue` autre que `nl` → `fr` ; `saisieLe` absente, illisible, d'avant 2024 ou dans le
  futur → l'heure de réception. Les dates sont rangées dans le fuseau du serveur.
- **`429` `{ "erreur": "trop de remarques pour ce magasin aujourd’hui (200 au plus par jour)" }`** : 200 remarques déjà
  reçues ce jour (heure de réception) pour ce magasin ; les remarques sans magasin et celles d'un magasin inconnu
  comptent ensemble pour un magasin. La tablette réessaie.
- **`5xx`** : base injoignable (`503` du contrôleur frontal) — la tablette garde la remarque et réessaie.
- **Journal** : une ligne par remarque reçue (`Tablette`, `Remarque client`, le magasin, le type, la longueur et la
  langue — pas le texte du client). L'adresse IP de l'appel est gardée dans la table, jamais rendue.

`GET /tablette/remarques?shop=4&jours=30` (l'écran BO) → `{ "remarques": [ { "id", "shop": { "id": "4", "nom": "Halle" }
| null, "shopBrut": null | "99", "type", "texte", "langue", "saisieLe": "2026-10-02T18:40:12+02:00", "recuLe": "…",
"traitee": false, "traiteeLe": null | "…" } ], "total": 7, "nonTraitees": 5 }`. `shopBrut` (ajout au contrat, lu par le
BO seul) = le magasin envoyé quand il n'était pas connu, alors `shop: null`. Sans `shop` : tous les magasins, et les
remarques sans magasin ou d'un magasin inconnu (seule cette vue les montre). Période : saisies depuis minuit il y a `jours` jours (défaut 30, 366 au plus). Tri : `saisieLe`
décroissante. `remarques` en porte au plus 1 000 ; `total` et `nonTraitees` comptent toute la période. `nom` = le nom
court du magasin. `shop` mal formé → `400` ; magasin inconnu → liste vide.

`PATCH /tablette/remarques/{id}` (l'écran BO) — `{ "traitee": true | false }` → `200` `{ "ok": true }` ; pose ou efface
`traitee_le`, et journalise (`CEO`, `Remarque client`) quand l'état change. `traitee` absent ou non booléen → `400` ;
id inconnu ou mal formé → `404` `{ "erreur": "remarque inconnue" }`.

### `/scoring` — le scoring du trimestre : quatre postes de cinq points par magasin

`GET /scoring?trimestre=2026-T3` (sans `trimestre` : le trimestre en cours) :

```json
{ "trimestre": { "cle": "2026-T3", "annee": 2026, "n": 3, "mois": [7, 8, 9], "du": "2026-07-01", "au": "2026-09-30", "arrete": "2026-09-28",
                 "clos": false, "enCours": true, "court": "T3 2026", "lib": "T3 2026 — juillet → septembre", "prec": "2026-T2", "suiv": "2026-T4" },
  "trimestres": [ { "cle": "2026-T3", "lib": "…", "enCours": true } ],
  "postes": { "google": { "nom": "Note Google", "regle": "…" }, "taches": { … }, "msp": { … }, "budget": { … } },
  "magasins": [ { "id": "5", "nom": "Atelier by Harmonie - Sombreffe", "court": "Sombreffe", "fr": "Harmonie", "rang": 1,
      "postes": { "google": { "v": 4.8, "note": 4.8, "avis": 69, "le": "2026-09-14 19:07", "gele": false },
                  "taches": { "v": 0, "part": 0, "faites": 0, "attendues": 1068, "jours": 89, "manquees": 356, "joursZero": 89 },
                  "msp":    { "v": 4.25, "obtenu": 68, "maximum": 80, "rubriques": { "Accueil": "17 / 20" }, "commentaire": "…", "fichier": "uploads/scoring/msp/5-2026-T3.pdf", "par": "Sam", "le": "2026-09-18 10:12" },
                  "budget": { "v": 4.49, "ratio": 89.8, "ca": 144790, "budget": 161280, "mois": 3 } },
      "total": 13.54, "n": 4, "sur": 20, "etoiles": 3.39,
      "prec": { "total": 17.4, "n": 4, "etoiles": 4.36, "postes": { "google": 4.8, "taches": null, "msp": 4, "budget": 4.72 } }, "delta": -0.97 } ],
  "reseau": { "sur20": 11.4, "magasins": 4, "complets": 3, "etoiles": 2.85 },
  "sources": { "obligatoires": 9, "obligatoiresLues": "2026-09-29", "obligatoiresChecklists": ["CQ-02"], "googleSynchro": "2026-09-14 19:07" },
  "rapport": { "id": 12, "actif": true, "copies": [ "ceo@…" ], "carnet": { "5": 2, "4": 0 }, "smtp": true } }
```

Les règles : **Google**, la note de la fiche (`mar_avis_fiche`) telle quelle, **gelée** dans `con_scoring_google` à chaque
lecture du trimestre en cours — un trimestre clos relit ce qui a été gelé. **Tâches**, la moyenne des journées relevées
(`con_tache_jour`) : un jour vaut la part des tâches rendues (une tâche notée vaut sa cote / 5), et un jour où une tâche
**obligatoire** manque vaut 0 ; obligatoire = le drapeau `is_mandatory` du panel (rendu `obligatoire` par `/pwa/tasks`), que le
relevé quotidien garde jour par jour (`con_tache_jour.obligatoire`) ; pour les jours relevés avant cette colonne, la liste des
tâches connues obligatoires (cumulée jour après jour dans le réglage `scoringObligatoires`) s'applique. Le réglage
`scoringChecklistsObligatoires` (vide par défaut) ajoute au besoin des checklists entières par préfixe. **Client mystère**, `obtenu / maximum × 5`.
**Budget**, le CA des mois du trimestre face à leur budget (`/stores/perf`, la fonction `ep_perf`) : 100 % = 5, 90 % = 4, 80 % = 3,
70 % = 2, 60 % = 1, 50 % et moins = 0, au prorata entre deux paliers ; un mois sans budget ne
compte pas, aucun mois budgété : poste sans donnée. Le total est **toujours sur 20** (`sur`) : un poste `v: null` vaut 0
et se dit (`n` = postes renseignés) ; `etoiles` = total ÷ 4 ; le classement suit le total.

`GET /scoring/msp?shop=5` — l'historique des rapports client mystère d'un magasin (tout le réseau sans `shop`) : `{ msp: [ … ] }`.

`POST /scoring/msp` — `{ shop, trimestre, obtenu, maximum, rubriques: { "Accueil": "17 / 20" }, commentaire, par,
fichier: "data:application/pdf;base64,…" }` → `{ ok, msp }`. Réencoder remplace ; le PDF (8 Mo au plus) est gardé s'il
n'est pas renvoyé, sous `public/uploads/scoring/msp/<shop>-<trimestre>.pdf`. `DELETE /scoring/msp/{id}` efface le rapport et
son PDF. Tables `con_scoring_msp` et `con_scoring_google`, créées au premier appel.

`GET /scoring/rapport?trimestre=2026-T3&shop=5&format=html|pdf` — le rapport A4 : la page réseau (podium, tableau, lecture,
règles) puis une page par magasin (sans `shop`) ou celle du magasin demandé. `html` s'imprime depuis le navigateur ;
`pdf` passe par le moteur du serveur (501 s'il manque).

`POST /scoring/envoyer` — `{ trimestre, essai?: "adresse" }` : chaque magasin dont le carnet du reporting (ligne
`scoring-trimestre`, `dest_par_magasin`) porte une adresse reçoit le classement réseau et sa page en PDF, plus son rapport
client mystère s'il est joint ; les `destinataires` de la ligne reçoivent le document complet. `essai` envoie le premier
magasin à cette seule adresse, sans journal. Réponse : `{ ok, resume, magasins: [ { magasin, statut: envoye|sans-adresse|echec|erreur, envoyes, note } ], copies, runId }`.
Le cron du reporting fait la même chose le **1er jour de chaque trimestre à 8 h** pour le trimestre révolu (`scoringCron`).

### `/analyse/produits` — la fiche d'une référence : un magasin seul, le tableau, la moyenne par jour

    GET /analyse/produits?mois=1|3|6|12        la grille « Par référence » (semaines jusqu'à 6 mois, mois à 12)
    GET /analyse/produits?mois=6&pid=1540001   l'an dernier de la référence, mêmes tranches décalées d'un an

La réponse de la grille porte aussi, depuis le 05/10/2026, `bornes` (`[[du, au], …]`, une par
tranche) et `jours` (le nombre de jours de chaque tranche ; la dernière s'arrête à aujourd'hui).
La fiche d'une référence (**Produits › Où ça se vend › Par référence**, clic sur une ligne) :

| Choix | Ce qu'il fait |
|---|---|
| Tous les magasins, ou un magasin | un magasin seul face à la moyenne réseau (en pointillé) et à l'an dernier ; l'axe se recale sur eux, chaque point se lit au survol ; un clic sur la carte du magasin fait de même, un second revient à tous |
| Courbe ou Tableau | le tableau des quantités : une ligne par magasin montré, la moyenne réseau, l'an dernier, et pour un magasin seul son écart à la moyenne en %, tranche par tranche ; le total (ou la moyenne par jour) juste après le nom |
| Total ou Moyenne par jour | chaque tranche divisée par ses jours : la semaine en cours, incomplète, ne plonge plus ; la colonne de tête devient la moyenne par jour de toute la période |

La tranche en cours porte un astérisque et la note dit combien de jours elle compte. Les cartes
des magasins disent aussi la moyenne par jour de la période.

**Jour par jour** (demande du 05/10/2026 : « les 6 derniers mercredis d'un magasin, pour évaluer
les promotions ») :

    GET /analyse/produits/jours?pid=1540001&jour=3&n=6   les 6 derniers mercredis (jour 1 = lundi … 7 = dimanche ; n de 2 à 12, 6 par défaut)
    GET /analyse/produits/jours?pid=1540001&n=14         les 14 derniers jours (n de 7 à 28, 14 par défaut)

Réponse : `{ pid, nom, cat, jour, n, dates: [YYYY-MM-DD…], libelles: ["mer. 30/09"…], enCours
(le dernier jour est aujourd'hui), magasins: [{id, nom}], parShop: {sid: [pièces | null]},
reseau: [moyenne des magasins lus ce jour-là], promos: [{id, shop, nom, du, au, statut, heures,
jours: [index dans dates], surProduit}], muets }`. Mêmes lectures que la grille
(product-category-groups), une par magasin et par jour, gravées une fois le jour clos ; `null` =
le panel n'a pas répondu pour ce magasin ce jour-là. Les promotions sont celles des jours creux
(`mar_promo`, hors brouillons) actives ce jour-là, dans leurs jours de la semaine ;
`surProduit` quand un de leurs articles nomme la référence.

Dans la fiche, « Semaines | Jours » : en Jours, « Tous les jours » ou un jour de la semaine, et
le nombre de jours. Un magasin seul porte une bande jaune sur ses jours de promotion ; tous les
magasins, une marque de leur couleur sous l'axe. Le tableau surligne les cases en promotion.
« L'effet des promotions sur cette référence » : pour chaque promotion, la moyenne de ses jours
face aux autres jours de la série (sans promotion, sans le jour en cours), en %, et ce que les
autres magasins ont fait ces mêmes jours ; l'écart net en points retire la tendance du réseau.

### `GET /analyse/developpement/magasin` — l'onglet Produits du dashboard magasin : est-ce que ça se développe ? (11/11/2026)

    GET /analyse/developpement/magasin?shop=4

Demande du 11/11/2026, maquette **I « les tuiles »** retenue (`panel/docs/maquettes/onglet-produits-simple/`). L'onglet
**Produits** du dashboard magasin (après Année) répond à une question : le magasin, chaque catégorie, chaque produit
se développe-t-il ? Une seule comparaison, en chiffre d'affaires : **les 6 dernières semaines closes face aux 6
d'avant**.

```json
{ "shop": 4, "magasin": "Atelier by - Halle",
  "semaines": { "tranches": ["S34", "…", "S46"], "bornes": [["2026-08-17", "2026-08-23"], "…"], "jours": [7, "…", 3],
                "muettes": [], "complet": true },
  "regle": { "avant": [0, 5], "apres": [6, 11], "seuil": 8, "peu": 24 },
  "total": { "v": [12400.55, "…"], "q": [4140, "…"], "evo": { "avant": 11971.49, "apres": 13397.38, "qAvant": 4251, "qApres": 4847,
             "pct": 11.9, "verdict": "monte", "depuis": null } },
  "groupes": [ { "nom": "Viennoiserie", "n": 21, "v": ["…"], "q": ["…"], "evo": { "pct": 14.7, "verdict": "monte", "…": "…" } } ],
  "produits": [ { "id": 1610006, "nom": "Croissant", "cat": "Viennoiserie Ind.", "groupe": "Viennoiserie", "v": ["…"], "q": ["…"],
                  "evo": { "…": "…" }, "prix": 1.8, "prixEncaisse": 1.78, "marge": 59.7, "margeSemaine": 416.1, "margeMotif": null } ] }
```

- **`semaines`** : les 12 semaines closes et la semaine en cours (lundi → dimanche, la dernière coupée à
  aujourd'hui). Ce sont les mêmes tranches gravées que la fiche d'un produit ou d'une catégorie
  (`/shops/{id}/statistics/sales/product-category-groups`, lues une fois closes). `muettes` liste les semaines que le
  panel n'a pas rendues ; `complet` est faux si l'une d'elles fait partie des 12 comparées.
- **`evo`** (du total, de chaque catégorie, de chaque produit) : chiffre et pièces **par semaine**, avant et après ;
  l'écart `pct` ; le `verdict` :
  - `monte` à partir de + 8 %, `baisse` à partir de − 8 %, `stable` entre les deux ;
  - `nouveau` si les 6 semaines d'avant pèsent moins de 15 % des 6 dernières, ou si les 3 premières sont vides et
    qu'elles en pèsent moins de la moitié ;
  - `arrete` si les 6 dernières pèsent moins de 15 % des 6 d'avant, ou s'il n'y a eu aucune vente sur les 3 dernières
    semaines ;
  - `peu` sous 24 pièces sur les 12 semaines.
  `depuis` donne la première semaine vraiment vendue d'un nouveau, ou la dernière vente d'un arrêté.
- **`groupes`** : les catégories de « Ventes par catégorie », c'est-à-dire la première partie du groupe du catalogue
  (« Autres » sans groupe). Elles sont classées du plus gros chiffre sur 12 semaines au plus petit, avec `n` produits
  vendus ; une catégorie sans chiffre est écartée.
- **`produits`** : chaque produit vendu, classé au chiffre. Le catalogue du magasin (`products/available`) donne :
  - `prix`, le prix de vente TTC de la pièce entière ;
  - `marge`, la marge brute au coût de la recette du jour, (prix HT − coût) ÷ prix HT ;
  - `margeSemaine`, la marge par pièce × les pièces par semaine des 6 dernières semaines.

  Une recette qui coûte plus que le prix, ou moins de 5 % de celui-ci, n'est pas crue : `marge` est null et
  `margeMotif` vaut « recette à vérifier ». `prixEncaisse` est le prix moyen encaissé sur les 6 dernières semaines.
- Les catégories et les produits portent `v` (chiffre) et `q` (pièces) pour les 13 tranches.
- Lecture seule ; aucun autre magasin n'est lu. Elle répond 400 sans `shop` et `indispo` sans compte panel. Le
  dashboard la demande avec `_cache=900`.
- Test du calcul, sur les ventes réelles de Halle : `php tests/developpement/run.php`.

**L'écran.** Il commence par une phrase (« ▲ + 12 %, le magasin se développe : 13 397 € par semaine contre
11 971 € »), puis les 13 semaines en colonnes : les 6 d'avant en clair, les 6 dernières en foncé, l'en cours
hachurée. Vient ensuite une tuile par catégorie : verte si elle monte, ocre si elle baisse, avec la flèche, le chiffre
par semaine, le nombre de produits et les petites colonnes. Un clic sur une tuile ouvre la fenêtre de la catégorie :
sa flèche, ses semaines, ses produits (prix, pièces par semaine, évolution, 12 semaines ; les 12 premiers, puis tous).
Un clic sur un produit le déplie :
- le prix de vente ;
- la quantité par semaine, avant → maintenant ;
- la marge, en % et en € par semaine ;
- ses pièces de chaque semaine ;
- le bouton « Fiche complète », qui ouvre la fiche existante (12 semaines, prix face au réseau, recette).

Échap ou la croix ferme la fenêtre. Au téléphone, l'adresse `?vue=produits` retombe sur le jour, comme les autres
onglets du bureau.

Limite connue : en S40, la caisse a renommé les tartes (« Tartes » → « Tartes – Ø 28 cm », noms néerlandais remplacés
par des noms français). Dans la catégorie Tartes, les anciennes références paraissent donc « arrêtées » et les
nouvelles « nouvelles ». Le total de la catégorie, lui, est juste. Pour les relier, il faudrait une table de
correspondance (voir `panel/docs/maquettes/onglet-produits-developpement/LISEZMOI.md`).

### `/tresorerie/*` — l'onglet Trésorerie du dashboard magasin : le plan de trésorerie semaine par semaine (14/11/2026)

    GET  /tresorerie/references?shop=4&debut=2026-11-16
    GET  /tresorerie/plan?shop=4
    GET  /tresorerie/budget?shop=4&debut=2026-11-16
    POST /tresorerie/plan  { "shop": "4", "version": 3, "donnees": { … } | null }

Demande du 14/11/2026 : un module **Trésorerie** dans le dashboard magasin, sur le modèle « Plan de trésorerie —
L'Atelier By » (Sombreffe, tiré de son fichier Excel), avec la reprise des chiffres de l'année passée, du budget
validé et de ce qui a été fait. Fiche : `panel/docs/maquettes/tresorerie/LISEZMOI.md`. Code : `panel/src/tresorerie.php`,
`panel/public/dashboard/tresorerie.js` et `tresorerie.css`. Tests : `php bin/tests_tresorerie.php`.

**Les repères** (`GET /tresorerie/references`, lourd : le dashboard le demande avec `_cache=600`, `rafraichir=1` sur
« ↻ Relire »). `debut` est le premier lundi du plan (un autre jour est ramené à son lundi ; absent : le lundi proposé,
voir plus bas). Le plan va jusqu'au dernier lundi de l'année où tombe `debut` + 26 semaines (ouvert le 16/11/2026 :
jusqu'au 27/12/2027, dimanche 02/01/2028, 59 semaines comme le modèle).

```json
{ "shop": "4", "aujourdhui": "2026-11-14", "debut": "2026-11-16", "fin": "2027-12-27", "dernierJour": "2028-01-02",
  "semaines": [ { "du": "2026-11-16", "n1": 12469.65, "budget": 13791.04, "budgetSource": "budget", "budgetProfil": "n1",
                  "budgetJours": 7, "realise": null, "complet": false } ],
  "mois": [ { "ym": "2026-11", "realise": 28863.07, "complet": false, "avantPlan": 28863.07, "n1": 58303.6,
              "budget": 60900, "budgetSource": "budget" } ],
  "tendance": { "semaines": 13, "ca": 168091.6, "n1": 154896.55, "pct": 8.5 },
  "budgets": [ { "annee": 2026, "fiche": true, "valideLe": "2026-01-20", "moisBudget": 12, "moisTheorique": 0, "total": 684400 } ],
  "taux": { "matiere": 40, "personnel": 33, "fraisGeneraux": 13.5, "matiereDuBudget": true },
  "charges": [ { "categorie": "Frais d’occupation", "poste": "Loyer", "pct": 7, "matiere": false } ],
  "sources": ["panel"], "premiereVente": "2024-11-03" }
```

- **Ventes** : CA TTC encaissé de chaque jour, le panel (`margin-heatmap`, `vsPanelJours`, mois clos gravés), la copie
  de caisse pour un mois que le panel n'a pas. Une lecture couvre tout : de janvier de l'année d'avant le plan (ou deux
  ans avant son premier mois) à aujourd'hui.
- **`semaines`** : une par lundi du plan. `n1` = la même semaine décalée de 364 jours (un lundi face à un lundi),
  entière et passée, sinon null. `realise` = le CA de la semaine à ce jour (null si elle n'a pas commencé) ; `complet`
  = la semaine est close : l'écran prend alors le réalisé à la place de la prévision. `budget` = la somme des budgets
  de ses jours (voir ci-dessous), extrapolée à sept jours quand quatre au moins sont budgétés (`budgetJours`), null
  sinon ; `budgetProfil` = `n1`, `n2` ou `egal`.
- **Budget d'un jour** : le budget du mois (`con_shop_month_perf.revenue_budget`, à défaut `ca_theorique`, comme
  `/visites/budget`) réparti au profil des mêmes jours 364 jours plus tôt, à défaut 728, à défaut à parts égales. Un
  profil ne sert que s'il est entièrement passé et qu'au moins dix de ses jours ont vendu ; un jour fermé l'an passé
  reçoit zéro.
- **`mois`** : de janvier de l'année du premier lundi à décembre de celle du dernier. `n1` = le mois civil entier un an
  plus tôt (passé, sinon null) ; `avantPlan` = le réalisé des jours du mois qui précèdent le premier lundi (l'écran y
  ajoute les ventes du plan : l'atterrissage du mois).
- **`tendance`** : les 13 dernières semaines closes face à leur N-1 (celles qui ont les deux, 4 au moins), le repère de
  la croissance à appliquer à l'année passée.
- **`budgets`** : chaque exercice du plan, sa fiche (`con_shop_budget`), sa date de validation, ses mois budgétés ou au
  CA théorique. **`taux`** : `seuilsCharges()` (matière de Budget › Paramètres, personnel et frais généraux de la table
  KPI). **`charges`** : les postes de `budgetCharges` à taux non nul (le % validé, à défaut le % réseau ; `matiere` =
  la catégorie que la marge brute retranche).

**Le plan** (`GET /tresorerie/plan`) : `{ shop, plan, version, majLe, debutPropose }`. `plan` = null tant que rien n'est
enregistré (version 0) ; `debutPropose` = le lundi de la semaine, ou le suivant le samedi et le dimanche. Le plan est
le format `v: 2` de `tresorerie.js` :

```json
{ "v": 2, "debut": "2026-11-16", "base": "budget", "croissance": 0, "startCash": 8250, "coussin": 5000, "plafond": 0.4,
  "ventes": { "2026-11-23": 16000 }, "ponct": {}, "reel": { "2026-11-16": 9120 },
  "fournisseurs": [ { "id": "k…", "nom": "Fournisseur A", "mode": "pct", "pct": 0.35, "fixe": 0, "montants": { "2026-11-16": 4800 } } ],
  "paiements": [ { "id": "k…", "libelle": "Loyer", "cat": "Frais fixes", "montant": 4600, "freq": "Chaque mois", "sem": 2,
                   "debut": "", "fin": "", "note": "" } ],
  "hors": [ { "id": "k…", "libelle": "Factures fournisseurs impayées", "montant": 12000, "note": "" } ] }
```

Les tables par semaine sont indexées par le lundi (`reel` : le solde du dimanche de cette semaine). Un fournisseur
s'estime, les semaines sans montant tapé, en `pct` des ventes prévues ou en montant `fixe` par semaine (`mode`, 14/11/2026). `forces` = les montants saisis
au double-clic dans le plan pour UNE semaine (`{ "Personnel": { "2026-12-07": 20500 }, "march": { … } }` — une catégorie
ou `march` pour les marchandises) : ils remplacent le calcul de cette semaine-là seulement ; une case vidée revient au
calcul. `base` = `budget`
ou `n1` ; `croissance` en % appliqué à l'année passée. Facultatifs, gardés tels quels : `magasin` (pour quel magasin le
plan a été fait : l'import dans un autre demande confirmation), `source` (d'où il vient, affiché après l'import),
`startCashNote` (l'aide du cash de départ, effacée dès qu'un solde est tapé). L'écran ne propose plus d'import (14/11/2026) ; les
chiffres de l'ancien fichier de Sombreffe, tirés du modèle, ne sont pas versés dans ce dépôt public.

**L'écriture** (`POST /tresorerie/plan`) : `version` = celle qu'on a lue. Le plan change (`version` + 1, `majLe`), ou
**409** sans rien écrire si un autre écran l'a enregistré entre-temps — la réponse porte alors le plan tel qu'il est
(`{ error, plan, version, majLe }`) ; l'écran le dit et propose de le reprendre. `donnees: null` efface le plan
(« Repartir de zéro »). 422 : format autre que `v: 2`, premier jour qui n'est pas un lundi, plus de 15 fournisseurs, 50
paiements ou 50 dettes, plus de 600 000 octets. Table : `panel_tresorerie_plan` (`shop_id`, `donnees` JSON, `version`,
`maj_le`), créée au premier appel, au préfixe du portail Pilotage.

**Accès** (src/acces.php) : `/tresorerie` est un écran de magasin (`ACCES_FRANCHISE`). Chaque franchisé a son propre
plan : connecté par le code de son magasin ou par la console, il ne lit et n'écrit que le plan de **ses** magasins
(`shop` de l'adresse et du corps vérifiés, 403 sinon) ; le siège les voit tous.

**Budget & étude** (`GET /tresorerie/budget`, lecture seule, gardé par `_cache=600` ; 14/11/2026, maquette B
retenue) : pour les exercices du plan, ce que le cockpit tient sur CE magasin seulement — rien ne s'y modifie.

```json
{ "shop": "4", "annees": [2026, 2027],
  "exercices": [ { "annee": 2026, "fiche": true, "valideLe": "2026-01-20", "panierEngagement": 11.5, "caTheoriqueAn": 684000,
                   "etude": { "date": "2024-06-01", "source": "Étude d’implantation", "potentielMenages": 5200, "potentielMaturite": 900000,
                              "anneeExploitation": 2, "monteeEnRegime": { "a1": 65, "a2": 76, "a3": 88 }, "annexe": null },
                   "saisonnalite": [7, 7, 8, 9, 8, 8, 7, 7, 8, 9, 9, 13], "saisonnaliteSource": "etude",
                   "mois": [ { "mois": 1, "budget": 52200, "theorique": 51300 } ], "moisBudget": 12, "moisTheorique": 12,
                   "totalBudget": 684000, "totalTheorique": 672600 } ],
  "charges": [ { "categorie": "Occupation", "poste": "Loyer", "pctValide": 7, "pctReseau": 6, "matiere": false } ],
  "paliers": [ { "nom": "Marge brute", "droite": "cat:Matière" }, { "nom": "Disponible pour rémunération", "droite": "tout" } ],
  "reel": [ { "ym": "2026-01", "ca": 50100.5, "matiere": 38.4, "personnel": 29.1, "fraisGeneraux": 12.9, "marge": 8.2 } ],
  "taux": { "food": 40, "labour": 33, "overhead": 13.5 }, "liens": { "crm": "https://…" } }
```

- **`exercices`** : `con_shop_budget` (fiche, `validated_on`, étude de marché) et `con_shop_month_perf` (chaque mois
  `revenue_budget` et `ca_theorique`, un zéro n'étant pas un budget). Sans saisonnalité d'étude, la courbe du réseau
  (`saisonnaliteReseau`, `saisonnaliteSource: "reseau"`).
- **`charges`** et **`paliers`** : `budgetCharges` (Budget › Paramètres, aligné sur le Compte de résultat du CRM), le
  « % validé » et le « % réseau » de chaque poste ; `liens.crm` : où les modifier (`bcEtat().modifier`).
- **`reel`** : le P&L mensuel de Résultat (`ep_perf`, comme `/stores/perf`) relu pour ce seul magasin, de janvier de
  l'année d'avant le plan au mois en cours ; marge nette en %.

**L'écran** (onglet Trésorerie, après Année) : le modèle, onglet pour onglet — Plan (routine du dimanche, décision des
4 semaines à venir, repères, cash de fin de semaine, la grille semaine par semaine, pilotage, dettes hors plan),
Fournisseurs, Paiements, Mode d'emploi — plus **Budget & étude** (14/11/2026, il remplace « N-1, budget, réalisé ») :
pour l'exercice choisi, mois par mois : l'étude (saisonnalité, CA théorique), le budget (CA, réalisé, atteinte, N-1,
évolution, atterrissage), les charges du budget en euros (taux × CA au budget, à défaut l'étude) jusqu'à la marge brute
et au disponible pour la rémunération, le P&L réel face aux taux (matière du budget, repères de la table KPI) ; enfin
l'étude (potentiel, montée en régime, saisonnalité) en carte ; la validation du budget se lit dans la section budget et sur le bouton de l'année (la carte des exercices et la note sous le tableau sont retirées le 14/11/2026). Un mois N-1
où le magasin n'était pas encore ouvert tout le mois est marqué ‡ et sort de l'évolution. Dans la grille du plan, sous
« Encaissements », trois lignes de repère (un repère absent : un tiret et son motif) ; une case calculée se saisit au
double-clic pour sa seule semaine (`forces`). Un plan neuf est proposé sans être enregistré : base des ventes (le budget
s'il couvre au moins la moitié des semaines que couvre l'année passée), coussin de 40 % d'une semaine de ventes, un
fournisseur au taux matière du budget, un paiement mensuel par poste de charges du budget (hors matière et
amortissements) et la paie au taux personnel si le budget n'en a pas ; le solde de départ, la TVA, l'ONSS et les dettes
restent à saisir. Chaque saisie s'enregistre 0,7 s plus tard ; l'entête ne montre ni l'état d'enregistrement ni de
bouton (14/11/2026 : « enlève Enregistré, Repartir de zéro, Importer un plan, Exporter CSV ») — seul un échec
d'enregistrement s'affiche, avec « Réessayer ». Au téléphone, `?vue=tresorerie` retombe sur le jour, comme les autres
onglets du bureau.

### `/analyse/produits/magasin` — la fiche d'un produit dans le dashboard d'un magasin

    GET /analyse/produits/magasin?pid=3210004&shop=4&mois=1|3|12

Demande du 06/10/2026 (maquette B, « seulement le magasin actif ») : dans le dashboard magasin,
un clic sur un produit de la liste des catégories (groupe › catégorie › produit) ouvre une modale
à deux onglets. **Aucun autre magasin n'y est nommé ni chiffré à part** : le réseau n'est qu'un
repère anonyme.

```json
{ "pid": 3210004, "shop": 4, "nom": "Cookie Chocolat Lait", "cat": "Cookies",
  "semaines": { "tranches": ["S29", "…", "S41"], "bornes": [["2026-07-13", "2026-07-19"], "…"], "jours": [7, "…", 2],
                "magasin": [3, 12, "…", 8], "reseau": [25, 22, "…", 7], "anDernier": [56.3, "…"], "muettes": [], "magasins": 4 },
  "prix": { "mois": 1, "periode": "septembre 2026", "du": "2026-09-01", "au": "2026-09-30",
            "magasin": { "q": 116, "qm": 116, "ca": 290, "p": 2.5, "ec": -7.7, "v10k": 22.56, "rel": 9.8, "auMed": 24.26, "peu": false },
            "reseau": { "med": 2.71, "min": 2.5, "max": 2.9, "volMoyen": 21.06, "volMin": 12.28, "volMax": 32.41, "magasins": 4 } },
  "prixMotif": null }
```

- **`semaines`** — les 12 dernières semaines closes et la semaine en cours (lundi → dimanche, la
  dernière coupée à aujourd'hui) : `magasin` ses pièces, `reseau` la moyenne par magasin des
  magasins lus cette semaine-là, `anDernier` la moyenne par magasin l'an dernier (la même lecture
  que la fiche « Où ça se vend »). Mêmes tranches gravées que la grille `/analyse/produits`.
- **`prix`** — sur le dernier mois clos (`mois=1`), 3 ou 12 : le prix encaissé du magasin, son écart
  au prix réseau (`ec`), son volume à taille égale (`v10k`, pièces pour 10 000 € de chiffre) et son
  écart aux autres (`rel`), ce qu'un alignement au prix réseau changerait par mois (`auMed`) ; le
  réseau : prix médian, bornes de prix et de volume, volume moyen, nombre de magasins. Même calcul
  que `/analyse/prix-volume`. `null` avec `prixMotif` quand le produit n'est vendu que par un
  magasin, est hors comparaison ou n'est pas vendu par ce magasin sur la période.
- 400 sans `pid` ou `shop` ; 404 pour un magasin inconnu ou fermé. Lecture seule. Le dashboard la lit
  avec `_cache=900`.

L'écran : onglet **Ventes · 12 semaines**, la courbe du magasin face à la moyenne du réseau, ses
chiffres (pièces, par semaine, 6 dernières semaines face aux 6 d'avant, face au réseau) et le
tableau semaine par semaine ; onglet **Prix face au réseau**, le nuage prix encaissé × volume à
taille égale avec le seul point du magasin, coupé en quatre par le prix réseau et le volume moyen,
la plage du réseau en fond, ses chiffres à côté, et le choix dernier mois, 3 mois, 12 mois. Échap,
la croix ou un clic hors de la modale la ferment. Au téléphone, une feuille plein écran.

### `/analyse/prix-volume` — le prix encaissé de chaque magasin, face à ce qu'il vend

    GET /analyse/prix-volume?mois=1      le dernier mois clos (défaut)
    GET /analyse/prix-volume?mois=3      les trois derniers mois clos
    GET /analyse/prix-volume?mois=12     les douze derniers mois clos

L'écran **Produits › Où ça se vend › Prix × volume** : une ligne par référence vendue dans au
moins deux magasins, une colonne par magasin. Même source que la grille « Par référence »
(`/shops/{id}/statistics/sales/product-category-groups`, par mois, gravé une fois clos) : la
tranche porte les pièces ET le chiffre de chaque magasin, le prix encaissé en sort.

```json
{ "mois": 1, "du": "2026-09-01", "au": "2026-09-30", "periode": "septembre 2026",
  "magasins": [{ "id": "2", "nom": "Atelier by Berlo - Corbais", "court": "Corbais",
                 "taille": 121505, "plusBas": 93, "plusHaut": 31 }],
  "categories": ["Pain", "Quiches"],
  "comparables": 213, "prixDiff": 190, "ecart10": 150,
  "refs": [{ "pid": 812, "nom": "Pain 10 Céréales", "cat": "Pain", "med": 3.15, "min": 2.9, "max": 3.9,
             "ecart": 34.5, "diff": true, "ca": 6222,
             "mag": { "2": { "q": 469, "qm": 469, "ca": 1829.1, "p": 3.9, "ec": 23.8,
                             "v10k": 38.6, "rel": -65.1, "auMed": -351.75, "peu": false } } }],
  "muets": 0 }
```

- **`p`** — prix encaissé : chiffre ÷ pièces, remises comprises. Ce que le client paie, pas le
  tarif affiché.
- **`med`** — prix réseau : la médiane des magasins qui en ont vendu au moins 5 sur la période
  (tous, s'il n'y en a pas deux). `peu` marque un magasin sous ce seuil.
- **`v10k`** / **`rel`** — volume à taille égale : pièces pour 10 000 € de chiffre du magasin
  (`taille`), et l'écart en % à la moyenne des autres magasins qui vendent la référence.
- **`auMed`** — ce qu'un alignement sur le prix réseau changerait, en € par mois, à volume
  constant (positif : le magasin vend sous le réseau).
- **`diff`** — prix différents : au moins 2 % ET 5 centimes entre le plus bas et le plus haut
  (la règle de l'Analyse magasin ; en dessous, c'est le bruit des remises). `plusBas` /
  `plusHaut` comptent, parmi elles, les références où le magasin a le prix le plus bas / haut.
- Hors comparaison : catégories `Bundle…` et `Extra…`, frais de livraison, dépannage, sacs, et
  tout prix encaissé sous 0,30 €. Les catégories désactivées au catalogue sont déjà retirées
  par la lecture des tranches.
- Mois clos seulement : le prix d'un mois entamé bouge encore. Lecture seule.

### `/magasin/analyse` — l'étape Prix lue chez le panel

`GET /magasin/analyse?shop=&mois=3|6|12` (Magasins › Analyse magasin). Le **levier 3** (prix
sous le réseau) lit les mêmes tranches que `/analyse/prix-volume` sur les `mois` derniers
**mois clos** ; les autres leviers lisent encore la caisse locale. Mêmes règles qu'avant (au
moins 2 % et 5 centimes sous la médiane des autres magasins ayant vendu ≥ 5 pièces, gain à
volume constant), le volume se compare à taille égale. `levier3.source` dit d'où viennent les
prix (`panel · d’avril 2026 à septembre 2026 (mois clos)`, ou `caisse locale · …` en repli).
Quand la caisse locale n'a rien sur la période, la réponse porte `motif` **et** `levier3` avec
`prixSeul: true` : l'écran garde l'étape Prix.

### `/fournisseurs/reclamation` — les réclamations du dashboard au téléphone, avec photos

`POST /fournisseurs/reclamation` (inchangé : `shopId, idMatiere, sku, idFournisseur, idUnite,
quantite, idLivraison, motif, action, texte`) accepte deux champs de plus :

- **`photos`** — jusqu'à 4 data-URL (JPEG, PNG, WebP ; 6 Mo chacune). La route de création du
  panel (`POST /material-complaints`) ne prend que du texte : les photos sont posées par le
  cockpit sous `public/uploads/reclamations/`, sous un nom aléatoire, et leurs **liens** sont
  ajoutés à la description envoyée au fournisseur (« Photos (2) : http://…/uploads/reclamations/3-… »)
  — il les ouvre sans compte. Enregistrées avant l'envoi, effacées si le panel refuse ;
  rattachées ensuite à la réclamation (`panel_reclamation_photo`). La réponse rend `photos`.
- **`auteur`** — le prénom de qui signale ; ajouté en fin de description (« — signalé par … »).

`GET /fournisseurs/reclamations?shop=3&mois=12` ne rend que les réclamations du magasin, et
chaque ligne porte `photos` : les chemins des photos prises depuis le dashboard.

### `/fournisseurs/matiere-code` — le code-barres d'un carton, appris au premier scan

Le panel ne porte **aucun code-barres** sur ses matières (`/shops/{id}/materials` et
`/material-suppliers/{id}/materials` n'ont ni EAN ni GTIN ; `connected-materials` porte
seulement `supplier_sku`). Le scan de l'étiquette (onglet Réclamation du dashboard au téléphone)
reconnaît donc le produit :

1. par ce que le cockpit a **appris** (`panel_matiere_code`, servi dans
   `GET /fournisseurs/reclamation-refs` sous `codes` : `{ "05412345678908": "63", … }`) ;
2. sinon par le **SKU du fournisseur** quand le code-barres le porte (Code128 `1002343`) ;
3. sinon le produit est choisi une fois à la main, et le lien est retenu :

`POST /fournisseurs/matiere-code` `{ code, idMatiere, shopId?, sku?, nom? }` → `{ ok, code, idMatiere }`.
`code` : 3 à 64 caractères imprimables — le GTIN (01) pour une étiquette GS1 (le lot et la date
changent d'un carton à l'autre, pas le GTIN), sinon l'EAN, sinon le texte lu. Le dernier choix
l'emporte (corriger un produit mal reconnu réécrit le lien).

La lecture se fait **sur le téléphone**, sur la photo (zxing-wasm, `assets/vendor/zxing/`) : le
site est servi en http, où ni la caméra en direct ni `BarcodeDetector` ne sont permis. Pour une
étiquette GS1, le lot (10), la DLC (17), la DDM (15/16) et la date de fabrication (11/13) partent
dans la description (« Étiquette : lot L2409A · DDM 31/12/2026 · GTIN 05412345678908 »), et la
photo de l'étiquette est jointe.

### Le scan en direct et l'adresse https

La caméra en direct (`getUserMedia`) n'est permise qu'aux pages sécurisées. Le serveur est déjà
servi en https sur son IP — **https://185.180.206.46/consulant_bo/** — avec un certificat
Let's Encrypt d'adresse IP que le certbot du serveur gère et renouvelle (hors de ce dépôt ;
`shared/bin/deploy.sh`, étape 5a, n'y touche pas et vérifie seulement que le dashboard y répond). En
http, l'écran garde le scan par photo et propose la même page en https.
Dans le viseur, le flux est lu réduit (1 280 px, vite) ; au premier code lu, l'image pleine est
relue plus fort et ses codes s'ajoutent (le long GS1-128 du lot et des dates y est attrapé).
Un EAN-13 et le GTIN (01) d'une même étiquette ont la même clé : le GTIN sur 14 chiffres.

### `/pwa/tasks/heatmap/mois?obligatoires=1` — les tâches obligatoires seules

Le dashboard magasin ne montre que les tâches **obligatoires** (`obligatoire` du panel) : le jour
(carrousel des contrôles en photo, bloc des tâches, cellule du téléphone) filtre `/pwa/tasks` côté
écran ; la semaine et le mois passent `obligatoires=1`, qui écarte les lignes dont le panel dit
qu'elles sont facultatives (une ligne relevée avant le drapeau, `NULL`, est gardée). Les contrôles
de formation (CQ-F…) restent dans Contrôle des tâches du cockpit.

### `/products/scoring` — une ligne par référence vendue sur la période

```json
[
  { "id": "vi1", "nom": "Croissant pur beurre", "categorie": "Viennoiserie",
    "volume": 48200, "prix": 1.35, "coutUnit": 0.47, "tendVol": 1.04, "magasins": 9 }
]
```

`volume` = unités vendues sur le réseau (magasins ouverts) pour la période ; `prix` = prix de
vente TTC moyen constaté ; `coutUnit` = coût de revient matière + emballage ; `tendVol` = ratio
de volume vs même mois N-1 (1,04 = +4 %) ; `magasins` = nombre de magasins ouverts ayant vendu la
référence sur la période (le taux de pénétration est `magasins / magasins ouverts`, calculé côté
client à partir de `/stores`). Le client calcule CA réseau, marge unitaire, marge brute, rang par
catégorie (CA décroissant) et les trois notes du score — l'API n'envoie que les mesures brutes.

### Champs projet ajoutés

`famille` (obligatoire) classe le projet dans le kanban : `Produits`, `Services`,
`Organisation & coûts`, `Développement réseau` (table de référence `ceo_project_famille`). Le
statut reste un champ à part, affiché sur la carte. Chaque tâche accepte deux champs optionnels
`desc` (texte libre) et `budget` (montant € affecté à l'étape) ; à défaut le client affiche la
quote-part du budget projet. Saisie franchisé (CA réel, clients, panier moyen déduit) :
`PUT /stores/{id}/perf/{annee}-{mois}` avec `{ ca, tickets, charges: [{poste, montant}] }` — le panier
moyen n'est jamais transmis, il vaut toujours `ca / tickets` ; les ratios food/labour/overhead sont
recalculés serveur (`montant / ca`).

Écran Encodage du budget — routes d'écriture : `PUT /stores/{id}/budget?exercice=AAAA` avec le corps
`{ caMensuel: [12 nombres], caTheoriqueMensuel: [12 nombres], panierEngagement,
etudeMarche: {date, source, potentielMenages, potentielMaturite, anneeExploitation,
monteeEnRegime: {a1: 70, a2: 80, a3: 90}, saisonnalite: [12 pourcentages],
annexe: {nom, url, taille, date}},
charges: [{poste, levier, pctBudget, pctTheorique}] }`
(`caTheoriqueAn` = somme de `caTheoriqueMensuel` ; le CA théorique de l'exercice vaut
`potentielMaturite × monteeEnRegime[annéeExploitation]`, réparti par `saisonnalite`)
(`caTheoriqueAn` = somme de `caTheoriqueMensuel`, calculée côté serveur). Le fichier d'annexe passe par `POST /stores/{id}/budget/annexe` (multipart) qui renvoie
`{nom, url, taille, date}` à replacer dans `etudeMarche.annexe`.
Le serveur écrit `con_shop_budget` + `con_shop_month_perf.ca_budget`
et journalise l'opération (`ceo_journal_entry`, type `Budget`).

Chaque tâche accepte aussi `magasinId` (optionnel, `null` = tâche réseau) : une tâche est rattachée
à un projet et, si elle porte sur un point de vente précis, à un magasin. L'écran Tâches filtre sur
ce champ et l'affiche sur la ligne. `POST /projects/{id}/tasks` et `PATCH /projects/{id}/tasks/{taskId}`
acceptent `magasinId`.

Routes d'écriture projets : `PATCH /projects/{id}` (`famille`, `statut`),
`PATCH /projects/{id}/tasks/{taskId}` (`done`, `magasinId`, `note`), `PATCH /projects/{id}/milestones/{index}` (`reel`).

### Validation d'une tâche consultant

Une tâche n'est plus seulement cochée, elle est **notée**. La note porte à la fois la conformité
et la gravité — il n'y a donc pas de champ « gravité » à côté :

| Note | Niveau | Effet |
|---|---|---|
| 5 | Exemplaire | clôture |
| 4 | Conforme | clôture |
| 3 | Non conforme — mineur | clôture **+ signalement** |
| 2 | Non conforme — majeur | clôture **+ signalement** |
| 1 | Non conforme — critique | clôture **+ signalement** |

Chaque tâche de `/projects` porte désormais `note` (1..5, `null` = rendue mais pas encore
validée — c'est ce qui alimente le groupe « À valider »), `valideePar`, et `signalement` (le
dernier signalement de la tâche, ou `null`).

`PATCH /projects/{id}/tasks/{taskId}` accepte `{ note, famille, type, commentaire, copie, par }`.
La note, la clôture et le signalement sont écrits dans **une seule transaction** : une tâche close
dont le signalement s'est perdu en route est pire que les deux ensemble. Deux refus en `422` :
une note hors `1..5`, et une note sous le seuil sans `famille` ni `type`.

Les cinq niveaux, le seuil et le référentiel famille → type viennent de `GET /meta`, clé
`signalement` (réglage `ceo_app_setting`, modifiable par `PUT /parametres/signalement`) :

```json
{ "seuil": 4,
  "niveaux": [{ "n": 5, "nom": "Exemplaire", "couleur": "#C9A227", "aide": "au-dessus de l'attendu" }],
  "familles": [{ "nom": "Livrable", "types": ["Incomplet", "Non conforme au brief"] }] }
```

**Une seule source.** Aucun libellé ni couleur n'est recopié dans le JavaScript : le jour où
« mineur » devient « à surveiller », il ne change qu'ici. Les mêmes cinq niveaux servent au panel
consultant (`pwa_consultant`) pour les tâches boutique — un « majeur » doit vouloir dire la même
chose des deux côtés, sinon les chiffres ne s'additionnent pas. Le référentiel famille/type, lui,
est propre à chaque application.

### `GET /pwa/tasks/nc` — les non-conformités d'une journée ou d'une période

    ?shop=4&date=2026-09-13        une journée (la veille, sous la vue Jour)
    ?shop=4&du=2026-09-07&au=…     une période (sous les vues Semaine et Mois)

Ce que le **dashboard magasin** lit : les tâches d'une boutique notées sous le
seuil sur la fenêtre demandée, avec leur motif. Tout vient de `mac_task_review` — aucun appel au panel, la
journée est révolue donc figée. Le barème part avec la réponse : la page n'a pas à lire `/meta`
pour nommer une gravité.

```json
{ "shopId": "4", "date": "2026-09-13", "seuil": 4,
  "niveaux": [{ "n": 1, "nom": "Non conforme — critique", "couleur": "#8D1D2C" }],
  "notees": 18,
  "nc": [{ "taskId": "101", "jour": "2026-09-13",
           "tache": "Contrôle Qualité – Températures frigo vitrine",
           "note": 1, "comment": "Frigo vitrine relevé à 9 °C à 16 h.",
           "consultant": "K. Moreau", "releveeLe": "2026-09-13 16:20",
           "recidive": 3,
           "suite": { "jour": "2026-09-14", "note": 4, "conforme": true },
           "valideeLe": null, "valideePar": null }],
  "semaine": [{ "jour": "2026-09-07", "nc": 1, "notees": 16, "releve": true }],
  "indispo": false }
```

- **non-conformité** = `rating < seuil`, ou `is_accepted = 0` pour un avis venu d'un panel qui
  aurait un autre seuil. `notees` compte toutes les tâches notées, conformes comprises : sans le
  dénominateur, « cinq écarts » ne veut rien dire.
- **`recidive`** : le nombre de journées où la MÊME tâche était déjà non conforme sur les sept
  jours précédents, bornes comprises. `null` en dessous de deux.
- **`tache`** : le référentiel `todo_task`, à défaut le relevé quotidien `con_tache_jour`, à
  défaut l'identifiant — jamais un nom inventé.
- **`suite`** : la PREMIÈRE note posée sur la même tâche après ce jour-là, `null` s'il n'y en a
  pas eu. C'est elle qui dit si l'écart a été repris, et quand — sans elle, la liste des
  non-conformités d'un mois ne serait qu'un palmarès des reproches. La vue Jour ne s'en sert pas :
  elle lit le devenir de la tâche dans la journée en cours, plus riche (rendue sans note, pas
  rendue du tout).
- **`semaine`** : la série des sept derniers jours, renseignée **seulement** pour une journée.
  Sur une période, le compte de la période est déjà l'échelle.
- **`indispo`** : `mac_task_review` absente. L'écran se tait alors, il n'invente pas un zéro.
- **`retours`** (08/11/2026, seulement avec `&retours=1`) : les derniers avis du contrôleur sur la
  fenêtre, conformes compris, les plus récents d'abord, quarante au plus —
  `{ taskId, jour, tache, note, comment, consultant, le, nc }`. L'onglet **Tâches** du dashboard
  magasin les montre sur trente jours (« Retours du contrôle qualité »), avec la `suite` de `nc`
  pour dire si un écart a été repris.

Ce que la MÊME tâche est devenue depuis ne vient PAS d'ici : le dashboard le lit dans
`/pwa/tasks?date=<aujourd'hui>`, qu'il charge déjà.

**Le dashboard ne fait que regarder.** Il n'écrit rien sur les tâches : noter (`POST
/pwa/tasks/review`), contresigner (`POST /pwa/tasks/validate`) et relancer se font dans
**Contrôle des tâches**, l'écran qui porte la responsabilité de l'avis. Une contresignature
déjà posée s'affiche ici — c'est un fait à connaître, pas une commande à actionner.

### Le détail des ventes : noms, catégories et portions lus chez le panel

Mesuré à Halle le 03/10/2026 : une demi-tarte « Frangipane & Pommes - 1/2 »
vendue n'apparaissait pas dans « Ventes par catégorie ». La ligne de ticket
portait le nom de la caisse du magasin (« Frangipanes & Appels », en
néerlandais), la copie locale de la base ignorait ce produit créé depuis son
extraction (donc « Sans catégorie »), et la portion comptait comme une pièce
au coût d'une pièce entière. Trois règles, toutes en direct depuis l'API :

- **Le catalogue** (`svCatalogue`) : `/shops/{id}/products/available` de
  chaque magasin du compte, le nom réseau (`base_name`) et la catégorie
  (`base_category_name`), une lecture par heure gardée dans `ceo_app_setting`
  (`svCatalogue`), la dernière lecture servie si le panel se tait. La copie
  locale de `product` ne comble que les références que le panel ne liste plus.
- **Les portions** (`svPortion`) : une ligne de ticket avec
  `id_product_portion` est une ligne à part, clé « produit:portion »
  (`6700284:77`), nom « Frangipane & Pommes — 1/2 »
  (`product_portion_label`), coût = coût de la pièce × `portion_fraction`
  du `manufacturing_cost_snapshot` (sinon le type `ONE_HALF`, `ONE_QUARTER`…,
  sinon le libellé « 1/3 »), ou le coût chiffré par le panel quand la pièce
  n'a pas de recette connue. Les lecteurs qui raisonnent par pièce
  (planogramme, objectifs produits, jours creux, bundles) ramènent la portion
  à son produit par `(int)` de la clé.
- **Les noms** (`svNomProduit`) : à l'affichage, le nom du catalogue remplace
  celui de la ligne de ticket, la portion conservée — y compris pour les
  journées gravées avant cette règle.

Les tickets d'une journée close restent gravés tels qu'ils ont été lus : une
journée lue avant cette règle garde ses portions fondues dans la pièce, et
n'est relue que si on efface son gravé.

**Le catalogue, les catégories et les prix, en direct** (`panelCatalogue`) :
une lecture par heure, gardée dans `ceo_app_setting` (`panelCatalogue`),
compose les groupes (`/product-category-groups`), les catégories
(`/product-categories`, le nom réseau `base_name`) et les produits de chaque
magasin du compte (`/shops/{id}/products/available` : nom réseau, catégorie et
ses groupes quand la ligne les porte, prix pratiqué `portion_price` par
magasin, prix conseillé, recette, DLV, poids, marge attendue). Dessus :
`catalogueCategories` (les groupes manquants comblés par la table de liaison
de la copie, seule à les porter sinon), `cataloguePrix` (la moyenne des
magasins, `cataloguePrixMagasin` pour un seul), la liste du référentiel
(`/production/catalogue`, sur `panelCatalogueComplet` : les produits de chaque
catégorie, `/product-categories/{id}/products`, lus en parallèle, pour garder
les références qu'aucun magasin ne propose en ce moment, `dispo` = false), la fiche produit (`/products/{id}` d'abord), les
recherches de produits (`/marketing/catalogue`, `/promo/recherche`) et la
catégorie de chaque produit du scoring. La copie locale (`product`,
`product_category`, `shop_product`) ne sert plus que si le panel se tait.

**Le coût matière, aussi en direct** (`catalogueCouts`, `coutsPanelMagasin`) :
le panel d'abord — `recipe_cost_net` de `/shops/{id}/products/available`, le
coût de CE magasin pour le détail de ses ventes, la moyenne des magasins du
compte pour les écrans réseau (scoring, référentiel, prix × volume) — en mémo
une heure (`coutsPanel` : ts, couts, parMagasin), la dernière lecture servie
si le panel se tait. Les recettes de la copie locale (`recipe_cost`) ne
comblent plus que les références que le panel ne chiffre pas, et le disent
dans `source` (« … (copie locale) »). La saisie du cockpit garde la main en
aval, comme avant.

### Le coût matière du P&L quand le panel ne le chiffre pas

Mesuré à Halle le 03/10/2026 : dès qu'un produit vendu n'a pas de coût de
recette, le panel rend `margin_value` (margin-heatmap) et `material_cost`
(hourly-distribution) nuls, `margin_status` COST_INCOMPLETE — et le P&L
lisait un coût matière de 100 %, une marge brute de 0. Désormais
(`svMatiereJour`) : le coût matière d'une journée se recompose depuis les
tickets, la somme des coûts de recette des lignes vendues (le coût du panel
pour ce magasin, la portion à sa fraction), les lignes sans coût prenant leur
CA au taux des lignes connues. `coutMatiereSource` le dit sur le résultat du
jour (« recettes vendues · estimé, x % du CA avec coût connu »), la série du
mois, la semaine et la rentabilité font de même sur les journées gravées, les
heures des stats de vente aussi (`matiere.source`). Sans tickets lus, le
coût reste inconnu, jamais zéro.

### `GET /exploitation/jour` — les clients de J−7 au même moment

Chaque magasin porte `j7` : `{ date, moment, tickets, ca, ticketsJour, caJour, mb, mbJour,
heures: [{ h, tickets, ca }] }`, le même jour de la semaine d'avant lu dans ses heures
gravées. Quand la journée regardée est aujourd'hui, `tickets` et `ca` s'arrêtent à l'heure
qu'il est (`moment`, l'heure en cours comptée au prorata des minutes) ; une journée close
prend J−7 entière et `moment` est nul. Depuis le 08/10/2026, `mb` est la marge brute de J−7
arrêtée au même moment (ventes moins matière des heures gravées, `null` dès qu'une heure
vendue n'a pas sa matière), `mbJour` celle de la journée entière, et `heures` les ventes de
J−7 heure par heure (toutes les heures, pas seulement celles d'avant `moment`). Le dashboard
en fait le duel de l'onglet Opérationnel (jauge à deux pistes, cumul heure par heure, tableau
chiffre par chiffre) et compare les vignettes de la vue Jour à J−7 à la même heure quand la
journée regardée est aujourd'hui. Nul si J−7 n'est pas lu.

### `GET /analyse/produits/recette` — la recette d'un produit, pour l'onglet « Recette & marge » (08/10/2026)

`GET /analyse/produits/recette?pid=2300010&shop=4[&rafraichir=1][&colonnes=1]` rend la recette du produit **par l'API du
panel d'abord** (le soir du 08/10/2026, « api only », « du changement à chaque édition de prix ») : `/products/{pid}`
donne la recette (`id_recipe`, gardé 24 h), `/shops/{shop}/recipes/{recette}/cost` le coût que le panel calcule pour ce
magasin aux prix du jour, sous-recettes dépliées (`elements` emboîtés, type `sub-recipe` puis `ingredient`, quantités
déjà ramenées à la recette dans `required_quantity`, `price_net` par unité de base, `price_source` LOCAL ou MISSING,
`calculated_req_price_net`, fournisseur, `cost_net`, `cost_status`, `missing_materials`). Relu passée la minute
(`recetteCout:<recette>:<shop>`). Une matière MISSING dans ce magasin est prise au prix médian des autres magasins
(`/shops/{id}/materials`, `prixSource` « autre magasin »), comme le faisait la copie. La réponse porte `api: true`,
`cout.complet`, `cout.manquants` et `lu`. Le dashboard fait alors le coefficient, la marge et les paliers sur ce coût
du jour (`total`), le coût gravé avec les tickets restant affiché en repère. **Depuis le 04/12/2026 (erreur 5 de l'audit
de reprise, `panel/docs/audit-reprise-2026-12-04/`), tout se lit par l'API** : la copie SQL des tables de TF Buddy, son
cache de 24 h (`recetteProduit:<pid>:<shop>`) et `&colonnes=1` sont retirés ; quand TF Buddy ne répond pas, la réponse
porte `indispo: true` et son `motif`. Ce qui suit sur la copie locale (tables, `colonnes`, `recipe_cost`) est l'historique
d'avant cette date. Tables mesurées le 08/10/2026 : `product.id_recipe` → `product_recipe` (nom,
`yield_quantity`, `id_unit`, `is_subrecipe`) → `product_recipe_material_connection` (`parent_recipe_id`,
`child_ingredient_id` ou `child_recipe_id`, `quantity`) → `material` (`id_category` → `material_category`, `id_unit`
→ `unit` : `name`, `smaller_unit_name`, `conversion_factor`) → `shop_material_price_list` (`base_unit_price_net`
par matière et magasin, le plus récent, sinon celui d'un autre magasin) ; `recipe_cost` (`calculated_cost_net` par
recette et magasin, le plus récent, sinon `id_shop` 0). `&colonnes=1` (diagnostic, sans cache) ajoute les listes de
colonnes, les lignes brutes et les coûts bruts :

```json
{ "pid": 2300010, "nom": "FlipFlap - Thon", "recette": { "id": 573, "nom": "FlipFlap Thon", "rendement": 1 },
  "cout": { "net": 3.91, "source": "recette du magasin (copie locale)" },
  "lignes": [ { "nom": "Thon à l’huile", "cat": "Conserves", "qte": 70, "unite": "g", "prixUnite": 26.43, "prixParUnite": "kg",
                "cout": 1.85, "part": 47.3, "sous": null, "type": "matiere" },
              { "nom": "Huile", "qte": 20, "unite": "ml", "cout": 0.08, "sous": "Mayonnaise maison", "type": "matiere", "…": "…" } ],
  "total": 3.71, "complet": false, "sansPrix": 1, "nLignes": 8, "source": "copie locale du panel : …", "colonnes": { "…": "…" } }
```

- Les sous-recettes sont dépliées (4 niveaux au plus, chacune une fois), leurs lignes au prorata de la quantité
  demandée divisée par le rendement de la sous-recette (`sous` = son nom) ; une sous-recette sans ligne lisible
  vaut son coût gravé. Le coût d'une ligne = quantité × prix de base de la matière (`prixSource` : magasin, réseau,
  autre magasin) ; une matière sans prix garde sa quantité, `cout` null et `motif`, et `complet` passe à faux.
  `hypothese` dit dans quelle unité les quantités ont été lues : `base` (kg, l) ou `petite` (g, ml) quand le total
  des lignes s'approche davantage de la référence ainsi ; la référence (`reference`) est `&cout=` quand le dashboard
  passe le coût de la pièce gravé avec les tickets, sinon `cout.net`. Les lignes sont triées par coût ; `part` se
  lit sur le total chiffré.
- `cout.net` : `recipe_cost` du magasin, sinon du réseau (id_shop 0), sinon la moyenne des magasins, divisé par le
  rendement de la recette, avec `type` (`price_type` de la copie : `net`, `custom`…). Le dashboard lit de son côté
  le coût de la pièce gravé avec les tickets (la ligne cliquée) : c'est lui qui fait la marge et le coefficient de
  la modale, et il ne montre `cout.net` qu'à défaut de coût gravé. Mesuré le 08/10/2026 à Halle : la recette 244
  (FlipFlap - Thon) porte un `recipe_cost` `custom` de 0,79 € daté du 12/07/2026 quand les autres magasins et les
  tickets disent 3,73 à 3,91 €, et la recette ligne à ligne donne 3,87 € (13 lignes, prix d'un autre magasin pour
  les matières sans prix à Halle).
- Les colonnes de la copie n'ont jamais été cartographiées en entier : chaque table est lue par
  `information_schema` et les colonnes retenues sont dites dans `colonnes` (quantité, unité, prix, sous-recette…).
  `sansRecette: true` quand le produit n'a pas de recette, `indispo: true` avec `motif` quand la copie ne porte pas
  les lignes.
- La modale produit du dashboard (vue Jour, clic sur un produit de « Ventes par catégorie ») porte un troisième
  onglet « Recette & marge » : la jauge du coefficient (prix encaissé ÷ coût de recette, zones de l'échelle des
  marges : rouge sous × 1,67, orange jusqu'à × 2,5, vert au-delà ; repères de la catégorie, du magasin du jour et
  de l'objectif = 100 ÷ seuil matière), la recette et son split, la marge en cascade (matière, main-d'œuvre et
  frais généraux aux seuils du P&L, résultat par pièce) et le produit face à sa catégorie, au magasin, au prix
  réseau et à l'objectif. La ligne cliquée porte `data-fc` (coût matière du jour) et `data-fcat` (catégorie).
- Le prix de vente se tape (08/10/2026) : dans la carte du coefficient, un champ « Prix de vente » (prix encaissé
  par défaut, pas de 5 centimes par les boutons ou les flèches) recalcule la pièce à chaque frappe : le coefficient,
  son verdict, le repère qui se déplace sur la jauge (un repère gris garde le prix encaissé), la marge brute, le
  résultat par pièce aux seuils, l'écart face au prix réseau, le chiffre en plus sur les pièces vendues du jour à
  volume égal, la cascade de marge et une pastille « prix testé » dans l'en-tête. Sous l'axe, « Le prix pour y
  arriver » : chaque palier de la jauge (le prix réseau, marge 40 %, sa catégorie, marge 60 %, le magasin du jour,
  l'objectif) en raccourci = coût de recette × coefficient, arrondi aux 5 centimes supérieurs, qui remplit le champ.
  « Remettre » revient au prix encaissé. Tout se passe dans la modale : rien n'est écrit, ni au panel ni au serveur ;
  changer le prix de vente reste une action du panel.
- Chaque ligne de matière de la recette se déplie d'un clic (08/10/2026, « api only, from swagger ») sur la fiche de
  la matière lue par `GET /analyse/matieres/fiche` (ci-dessous) : ce magasin, le prix conseillé, le réseau, le
  fournisseur, puis le tableau des magasins (prix par kg, écart face au repère) et celui des fournisseurs (colis, prix
  par kg, valable depuis, prochain prix, écart face au prix du magasin).

### `GET /analyse/matieres/fiche` — la fiche d'une matière première, API du panel seulement (08/10/2026)

`GET /analyse/matieres/fiche?mid=327&shop=4[&rafraichir=1][&sonde=1]` ne lit que l'API du panel, jamais la copie
locale (demande : « api only, from swagger »). Routes du swagger (`/swagger/openapi.json`) mesurées le 08/10/2026 :

- `/shops/{id}/materials`, pour chaque magasin actif du cockpit (table `shops`) : `base_unit_price_net` (le prix du
  magasin par unité de base), `suggested_base_unit_price_net` (prix conseillé : rempli pour 1 matière sur 631),
  `reference_unit_price_net`, `unit_name`, `category_name`, `vat_rate`, `source_type` (CENTRAL, OPEN),
  `integrated_supplier`. Une lecture par magasin, gardée 24 h (`ceo_app_setting` `matieresApi:<shop>`), 10 minutes
  pour le magasin demandé (un prix changé au panel doit se voir vite) ; `lu.magasin` dit l'heure de cette lecture et
  « Relire » dans la modale passe `&rafraichir=1`, qui relit tout ;
- `/material-suppliers` (7 fournisseurs, la centrale de type CENTRAL), puis par fournisseur `/catalog-mappings`
  (`material_id` ↔ `catalog_product_sku`, `package_size`, `package_unit`, `units_per_pack`), `/connected-materials`
  (`supplier_sku`) et `/materials` ; gardés 24 h pour le réseau (`fournisseursMatieres2`) ;
- `/material-suppliers/{f}/shops/{s}/price-lists/current` et `/latest` : la liste de prix du fournisseur pour le
  magasin, par colis et DATÉE (`price_net`, `package_size`, `package_unit`, `vat_rate`, `valid_from`,
  `franchisee_material_name`, `is_active`, `is_mapped`). Lues seulement pour les fournisseurs qui portent la matière,
  gardées 24 h (`listePrix:<f>:<s>`). Le prix par unité de base = `price_net ÷ (package_size × units_per_pack)`,
  vérifié par `&sonde=1` sur les matières liées de Halle (SLFood 178/264 exacts, les autres étant d'anciennes listes ;
  centrale 1/1 ; Rawette 16/16 ; CDT 20/20).

```json
{ "mid": 63, "nom": "Baguette Tradition 500 g.", "cat": "Petite Boulangerie", "uniteBase": "pcs", "par": "pce", "facteur": 1,
  "tva": 6, "sourceType": "CENTRAL", "conseille": null, "reference": null, "repere": 1.4656, "repereNom": "médiane du réseau",
  "magasin": { "id": "4", "court": "Halle", "prix": 1.4656, "sansPrix": false, "absente": false, "ecart": 0 },
  "reseau": [ { "id": "4", "court": "Halle", "ceMagasin": true, "lu": true, "prix": 1.4656, "ecart": 0 }, { "…": "…" } ],
  "stats": { "n": 4, "min": 1.4656, "max": 1.4656, "med": 1.4656 },
  "fournisseurs": [ { "id": "1", "nom": "SLFood", "centrale": true, "via": "catalogue", "sku": "1003021", "colis": { "prix": 26.38, "taille": 18, "unite": "pcs", "parColis": 1, "tva": 0 },
                     "parUnite": 1.4656, "depuis": "2026-09-04", "enVigueur": true, "ecart": 0, "prochain": { "prix": 25.65, "parUnite": 1.425, "depuis": "2026-10-09" } } ],
  "source": "API du panel : …" }
```

- Les prix sont exprimés par kg quand l'unité de base est le gramme (`facteur` 1000, `par` « kg »), par l pour le
  ml, par pièce sinon. `repere` = prix conseillé, sinon prix de référence, sinon médiane du réseau ; `ecart` en %.
- `magasin.sansPrix` : le magasin porte la matière à 0 (le thon à Halle) ; `absente` : il ne la porte pas.
  `fournisseurs` vide : aucun fournisseur du panel ne porte la matière (le thon, acheté librement).
- `prochain` : la liste `latest` quand elle vaut plus tard que `current`, dans le futur, à un autre prix.
- La recette de la modale est chiffrée par l'API (`/analyse/produits/recette`, sans copie locale depuis le 04/12/2026) :
  quand le prix du jour diffère de celui que la recette a pris, la fiche le dit en note.
- Le panel ne porte pas le prix d'achat de la centrale chez ses propres fournisseurs : `/material-suppliers/{f}/raw-materials`
  et `/price-history` n'ont que trois matières d'essai. Le « prix centrale » montré est donc le prix de sa liste pour le
  magasin.
- 400 sans `mid` ou `shop`, 503 sans compte panel, 404 matière inconnue de l'API, 502 magasin illisible et matière
  inconnue partout.

### Dashboard magasin : l'onglet « Opérationnel » (06/10/2026)

Depuis le 10/10/2026, l'ordinateur n'a plus d'onglet « Jour » : Opérationnel montre toute la journée. Une adresse `?vue=jour` ouvre Opérationnel. Le téléphone garde ses onglets Exploitation et Contrôle.

Premier onglet du dashboard, au bureau comme au téléphone, ouvert par défaut quand l'adresse ne
donne pas de vue (`/dashboard/?shop=4`, ou `vue=ops`). Au téléphone, il est le premier des quatre
onglets du bas (Opérationnel, Exploitation, Contrôle, Semaine), en une colonne : les mêmes tuiles,
la vitrine en liste courte, les heures, l'équipe et les cuissons en lignes, les photos du jour, le
P&L court et les catégories, les cartes et le stock. La journée en cours, centrée sur le terrain,
relue toutes les deux minutes sur aujourd'hui :

| Bloc | Lecture |
|---|---|
| Maintenant : l'heure de Bruxelles, les ventes face à J−7 à la même heure, l'objectif, la vitrine, l'équipe en poste, la prochaine cuisson | `/ventes/stats?vue=jour`, `/exploitation/jour`, `/production/flux/suivi` (`_cache=90`) |
| Ventes par catégorie (liste ou treemap) et P&L court de la journée, main-d'œuvre comprise | les cartes de la vue Jour |
| La journée : l'équipe, le four, la vitrine, les commandes de 04:00 à 20:00 ; les ventes au comptoir de chaque heure face à la moyenne des 6 derniers mêmes jours | `/exploitation/jour` (planning), `/production/flux/suivi`, `/exploitation/canaux` |
| La vitrine en trois onglets de durée de vie (06/10/2026), short, medium et long life, chacun avec le niveau actuel de marchandises : pièces et valeur en vitrine (`stock` × `prix`), puis face à ce qui se vendra encore aujourd'hui (la prévision des heures à venir, `cases[].prev`) pour short et medium, ou en jours de vente (`moyJ`, sinon `prevJ`) pour le long life, et les alertes. Short et medium : vide, va manquer, jeté ce soir ou se garde demain, à recuire. Long life : le stock face à 3 jours de vente, les jours de stock, sous le stock ou en stock, la cuisson prévue ou de quoi tenir 3 jours. Short life (06/10/2026) : la prévision de chaque heure de toute la journée (`prevH`, passées comprises), en petit le vendu des heures passées et de l'heure entamée (`cases[].v` ; vert bien au-dessus du prévu, orange bien en dessous), les heures à venir teintées du stock projeté (`cases[].q` : bas, vide), le prévu du jour ; medium life de même. Les trois onglets se lisent en dépliant catégorie (`groupe`) › sous-catégorie (`cat`) › produit, chaque niveau avec ses chiffres (short et medium : ses heures ; long life : son stock face à 3 jours de vente, ses jours de stock), ses alertes et ce qu'il faut recuire, tout replié au départ ; au téléphone, le même dépliant (une bande d'heures par ligne en short et medium). Les références en ordre repliées | `/production/flux/suivi` (`vie`, `cases`) |
| Les contrôles en photo | le carrousel de la vue Jour |
| Commandes clients, non-conformités d'hier, poubelle, promotions | `/ventes/commandes`, `/pwa/tasks/nc`, `/exploitation/invendus`, `/exploitation/promos` |
| Le stock du magasin, en liste déroulante : les alertes d'abord, puis tout l'inventaire par catégorie | `/ventes/stock` |

Les ventes par heure se lisent sur `/ventes/stats` (tickets). Celles de `/exploitation/jour`
viennent de margin-heatmap, qui avance du décalage de Bruxelles du jour (2 h l'été, 1 h l'hiver,
mesuré face à hourly-distribution) : depuis le 06/10/2026, le serveur les ramène à l'heure locale
(`hmHeureLocale`) pour la série `heures`, le chiffre attribué à chaque personne en poste et la
dernière heure de la projection ; les profils horaires bâtis avant sont effacés une fois
(`profilHeureV` = 2) et se rebâtissent à l'heure locale. Le tiroir du stock montre désormais toute la liste
dans toutes les vues, pas seulement les références en alerte.

### `_cache=N` — une lecture gardée à la demande (06/10/2026)

Toute lecture `GET` peut demander `_cache=N` (secondes, 900 au plus) : le serveur la garde N
secondes (`ceo_app_setting`, clé `rcG:` + md5 du chemin et des paramètres triés), la sert
périmée jusqu'à 2 × N secondes en la refaisant en arrière-plan, et la refait pendant l'appel
au-delà — le même mécanisme que le Résultat ci-dessous. Une erreur, un 4xx ou un `indispo` ne
se gardent pas ; une liste repart sans le champ `cache` ; `rafraichir=1` force le calcul.
`/exploitation/jour` et `/periode` gardent leur propre cache. Le dashboard magasin la demande
pour ses lectures lentes qu'il ne relit pas après une écriture :

| Lecture | Gardée |
|---|---|
| ventes des 30 mois, 6 semaines, record, tâches du mois, rentabilité | 10 min |
| tendance, canaux, offres, invendus, non-conformités | 5 min |
| stock, tâches du jour, commandes, notifications | 2 min |

Pas les photos des contrôles (leurs liens expirent), ni les notes, objectifs, promotions et pro
(rapides, et écrits depuis le dashboard).

Chaque réponse JSON porte l'en-tête standard `Server-Timing` : `charge` (le code, avec l'état
d'opcache), `schema` (la vérification des tables) et `calcul` (la réponse), en millisecondes.
La vérification des tables ne se fait plus qu'une fois par version du code : l'empreinte des
sources (nom, date, taille) est gardée dans `ceo_app_setting` (`schemaVu`) ; un déploiement la
change, et une table ou une colonne manquante pendant un appel l'efface (l'appel suivant
revérifie tout).

### `GET /exploitation/jour` et `/exploitation/periode` — le calcul gardé (04/10/2026)

**Le P&L hors TVA (16/11/2026, `shared/src/pnl_ht.php`, maquette `panel/docs/maquettes/frais-tva`).** Le P&L du jour, de la semaine
et du mois se lit hors TVA. Le CA encaissé reste TTC (`ca`, `realise` : objectifs, panier, écarts) ; les champs du P&L
se rapportent au CA hors TVA :
- `caHt` (et `realiseHt` sur une étendue) = CA × (1 − TVA ÷ TTC des tickets) ; `tva`, `tvaPart` (% du TTC), `tvaSource`.
  La TVA vient des tickets du jour (`tax_amount_after_discount` de `/shops/{id}/transactions?date=`, la liste déjà lue
  pour le split pro : le relevé `svP{shop}:{jour}` porte désormais `b.tva` et `b.caT`, le TTC des tickets dont la TVA
  est lue), sinon de la caisse gravée (`con_verif_ca` : `caisse_tva` ÷ `caisse_ttc`), sinon du taux habituel du magasin
  sur huit semaines, sinon de 6 % (vente à emporter alimentaire) ;
- `coutMatiere` (inchangé : coût de recette, ou CA − `margin_value` du panel), `margeBrute` = `caHt` − `coutMatiere` ;
- `overhead` = frais du jour × (hors TVA ÷ saisi) des frais du mois (onglet Frais) ; `overheadSaisi`, `overheadTva`,
  `fraisSource`, `fraisAIndiquer` (postes sans choix, comptés tels que saisis) ;
- `net` = `margeBrute` − invendus − main-d'œuvre − `overhead` ; tous les `…Pct` en % de `caHt` ; `pnlBase` = `ht`.
- La série du mois (`serie[]`) et la semaine (`semaine[]`) de `/exploitation/jour` portent `caHt`, leur `net` hors TVA
  et `netPct` en % de `caHt`. Le réseau : `caHt`, `tva`, les `…Pct` sur la somme des `caHt`.
- La carte « Ventes par catégorie » (16/11/2026, « le coefficient doit être calculé sur le net, pas le brut ») : la Liste et
  le Treemap se lisent hors TVA. `GET /ventes/stats` porte, pour chaque catégorie et chaque produit, `vHt` (le CA sans la
  TVA du produit : `tax_value_percent` du catalogue, gardé `phTvaP:{shop}` six heures ; à défaut la part habituelle du
  magasin), `mHt` (= `vHt` − coût de recette), `tauxHt`, et pour la catégorie `vChiffreHt`, `vSansHt`. Le coefficient de la
  carte = CA hors TVA ÷ coût, comme celui du catalogue. Le total se cale sur `caHt` et `margeBrute` du P&L. Les champs TTC
  (`v`, `m`, `taux`) restent : les onglets Promotions et Portions et la fiche produit comparent des prix de caisse.
- Le dossier PDF du mois et la tablette (`vbPnlLigne` : `ca` = la base des %, `caTtc`, `horsTva`) suivent.

### `GET /exploitation/frais` et `POST /exploitation/frais/tva` — l'onglet Frais (16/11/2026)

Code : `panel/src/frais.php` (les routes), `shared/src/pnl_ht.php` (le calcul, partagé avec le siège).
`GET /exploitation/frais?shop=4[&mois=AAAA-MM][&rafraichir=1]` : les frais du mois tels que le panel les rend
(`/shops/{id}/owner/costs?period=AAAA-MM`, gardés `phF:{shop}:{mois}` une heure, six pour un mois passé ; la forme de la
réponse n'étant pas documentée, liste à la racine ou sous `items`, `costs`, `lines`, `data`, `rows`), face au choix de
chaque poste : `lignes[]` {`poste`, `cle`, `type`, `montant`, `tva` (true, false, null = à indiquer), `taux`, `ht`,
`tvaMontant`, `aIndiquer`, `majLe`, `majPar`}, `saisi`, `ht`, `tva`, `part` (hors TVA ÷ saisi), `postes`, `aIndiquer`,
`aIndiquerEur`, `lu`, `luLe`, `jour` {`saisi`, `ht`} (les frais que le panel alloue à aujourd'hui), `taux` (0, 6, 12, 21).

`POST /exploitation/frais/tva {shop, poste, tva, taux}` : le choix d'un poste, gardé d'un mois à l'autre dans
`panel_frais_tva` (clé : magasin et libellé en minuscules ; `tva_comprise` 1, 0 ou NULL, `taux`, `maj_le`, `maj_par`).
`tva: true` sans taux vaut 21 %, `false` sans taux 0 %, `null` remet le poste à indiquer ; taux entre 0 et 30 %. Le
Résultat gardé d'aujourd'hui part périmé (servi, refait en arrière-plan). Le panel n'est pas modifié. Routes sous
`/exploitation` : un franchisé n'y lit et n'y écrit que ses magasins.

**Le poste d'une ligne (21/11/2026).** Le poste est la `description` de la ligne au panel (le libellé saisi :
« Comptable », « royalties »), sinon sa catégorie (`cost_name`) ; la catégorie reste en `type`, sous le poste. Avant, le
poste était la catégorie : un frais « Comptable » s'affichait « Autres charges d'exploitation », s'additionnait aux autres
frais de la catégorie, et la TVA choisie pour « Comptable » ne s'y appliquait pas. Un poste sans choix propre prend celui
de sa catégorie (les choix faits avant restent valables). La garde `phF:` porte une version (`v`) : une lecture faite avec
l'ancienne règle se refait.

### `POST /analyse/produits/prix` — « Adapter mon prix de vente » (21/11/2026)

Demande : « rajouter un bouton (adapter mon prix de vente) », « post dans erp ». Code : `panel/src/prix_produit.php` ;
écran : la fiche produit du dashboard magasin, onglet Recette & marge, sous le verdict du prix testé (`ficheAdapter`) ;
tests : `php panel/bin/tests_prix_produit.php`.

`POST /analyse/produits/prix {shop, pid, prixHt[, apercu][, aPerte]}` : le prix testé (hors TVA, la pièce entière) devient le
prix de vente du magasin au panel. Le serveur lit la ligne du produit (`/shops/{id}/products/available` : TVA,
`portion_price`, `max_portion_price`, `portion_size`), calcule le prix TTC arrondi aux 5 centimes les plus proches
(celui de la portion pour un produit divisible) et l'écrit par `PATCH /shops/{s}/products/{p}/price {portion_price}`
(ou le format réglé `ppmFormat_prix`), puis le relit (`/shops/{s}/products/{p}`).

- `apercu: true` : rien n'est écrit ; rend `{ok, apercu, tva, part, avant, avantPiece, ecrit, pieceTtc, pieceHt, max,
  change, erreur, bloque, perte, perteTexte}` — l'écran montre ce plan avant « Confirmer ce prix ».
- Sous le coût de la recette (05/12/2026, décision 17 de l'audit complet ; pareil pour `POST /dashboard/produits/{prix|portion}`) :
  au-dessus du plancher mais sous le coût complet de la recette, le plan porte `perte` (hors TVA, par pièce ou par portion)
  et `perteTexte` (« marge négative : −0,10 € par pièce ») ; l'écriture exige `aPerte: true` (la case « Je vends ce produit
  à perte »), sinon 409 `{error, bloque: perte}` et rien n'est envoyé. Sans coût complet : ni `perte`, ni case.
- Écriture : `{ok, resultat: ok|sans_effet, message, relu, …le plan}` ; 422 au-dessus du maximum du réseau, sans TVA, pour un prix trop bas,
  sans changement ou un `prixHt` hors de ]0 ; 10 000] ; 503 sans compte du panel ; 404 si le produit n'est pas dans la liste du magasin ; 400 pour une portion
  (« produit:portion ») ; 502 avec le motif quand le panel refuse.
- Au-dessus du maximum du réseau (`bloque: max`), l'écran propose « Demander au réseau de relever le maximum » :
  une demande au bureau par la route du helpdesk déjà en place (`POST /helpdesk/magasin`, domaine `sales`, titre
  « Prix maximum à relever : … », le prix demandé, le maximum, le prix en caisse, le coefficient) — le dossier au
  panel (`POST /cases`), le SMS au bureau et la liste « Demandes des franchisés » du cockpit. Le prix ne change pas.
- Chaque envoi est gardé dans `panel_prix_modif` (`shop_id`, `produit_id`, `produit`, `avant_ttc`, `apres_ttc`,
  `prix_ht`, `tva`, `http`, `resultat`, `message`, `cree_le`, `cree_par`).

### `POST /exploitation/frais/ajout` et `POST /exploitation/frais/annuler` — ajouter un frais au panel (21/11/2026)

Demande : « rajouter un frais (faire un formulaire) et que ce frais se reporte sur toute l'année ». Code :
`panel/src/frais.php` ; écran : l'onglet Frais (`rendFrais`, carte « Ajouter un frais ») ; tests : `php panel/bin/tests_pnl_ht.php`.

`POST /exploitation/frais/ajout {shop, nom, type, montant, base, mois, repeter, tva, taux}` crée le frais au panel
(`POST /shops/{id}/costs`), une ligne par mois : `repeter` `mois` (le mois seulement), `fin` (de ce mois à décembre),
`annee` (janvier → décembre de l'année de `mois`). `base` `mois` : `montant` chaque mois ; `total` : `montant` réparti au
centime, le dernier mois prend l'arrondi. `type` : l'identifiant d'un type de frais du panel (`/costs`, rendu par
`GET /exploitation/frais` sous `types`, gardé un jour dans `phTypes`). `mois` : de l'année passée à l'année prochaine.
`tva`/`taux` (facultatifs) : le choix « TVA comprise » du nouveau poste, comme `/exploitation/frais/tva`.

- **La forme des frais au panel** (lue le 21/11/2026 par `panel/tools/sonde_frais.php`, workflow `sonde-frais.yml`,
  lecture seule) : `/costs` rend les 9 catégories `{id, name}` ; une ligne du magasin (`/shops/{id}/costs?period=`, liste)
  est `{id, id_shop, id_cost, date: AAAA-MM-01, amount: "700.00", description, cost_name}` ; `/owner/costs?period=`
  rend `{period, total, items: [{id, date, amount, description, cost_name}]}`. `cost_name` est la catégorie,
  `description` le libellé saisi. **Aucun champ de TVA** : la TVA d'un poste reste au cockpit (`panel_frais_tva`).
- **Le corps** reprend les champs d'une ligne déjà saisie au magasin (le mois de l'ajout puis les trois d'avant) : le
  libellé dans `description` (sinon `name`, `label`, `title`), jamais `cost_name` ; sans ligne lue, la forme ci-dessus
  `{id_shop, id_cost, date, amount, description}`. Chaque ligne couvre son mois, jamais plus.
- **L'identifiant.** La création ne rend pas l'identifiant de la ligne : la relecture le retrouve (même libellé, même
  montant, la plus récente des lignes qu'aucun autre ajout ne tient) ; à défaut, l'annulation le cherche au même moment.
- **Le report par le panel.** Le mois qui suit le premier est relu (`/owner/costs?period=`) avant et après la première
  création : s'il porte le frais une fois de plus, le panel le reporte de lui-même et rien d'autre n'est créé
  (`reporteParLePanel`, les mois suivants marqués `parLePanel`).
- **Un refus** du panel (code, message, `errors`) remonte mois par mois (`mois[].erreur`) ; les mois suivants ne partent
  pas. Rien de créé : HTTP 502 et `error`.
- **La réponse** : `ok`, `lot`, `poste`, `crees`, `mois[]` {`mois`, `montant`, `ok`, `id` (la ligne au panel, si rendue),
  `erreur`, `vu` (le panel la montre à la relecture), `parLePanel`}, `reporteParLePanel`, `annulable`, `champs` (les noms
  des champs envoyés), `gabarit` (une ligne lue a servi de modèle).
- Les frais gardés des mois touchés (`phF:`), et pour les mois passés les frais du jour gravés (`dsJ:`, `dsM:`) et le P&L
  mensuel (`pnlM:`), se relisent ; le Résultat d'aujourd'hui part périmé.

Chaque ligne créée est gardée dans `panel_frais_ajout` (`shop_id`, `lot`, `mois`, `poste`, `montant`, `panel_id`,
`cree_le`, `cree_par`, `annule_le`). `GET /exploitation/frais` rend sous `ajouts` les ajouts des 90 derniers jours, non
annulés (huit au plus : `lot`, `poste`, `du`, `au`, `n`, `montant`, `le`, `par`, `annulable`).

`POST /exploitation/frais/annuler {shop, lot}` supprime au panel les lignes de l'ajout (`DELETE /shops/costs/{id}`) et les
marque annulées ; seulement celles du magasin de la requête. Une ligne dont le panel n'a pas rendu l'identifiant est à
supprimer au panel (`sansId`). Réponse : `ok`, `annules`, `sansId`, `refus[]` {`mois`, `erreur`}.

**Main-d'œuvre de la semaine et du mois (10/10/2026).** `/exploitation/periode` additionne le coût du personnel de chaque jour tel que le panel l'alloue (`/shops/{id}/statistics/daily-summary` : `employee_cost`, et `shop_cost` pour les frais). `/pnl?period=month` rend le personnel cumulé du 1er à aujourd'hui, pas le mois entier. Le répartir sur les 31 jours d'octobre donnait 1 257,69 € pour Halle au 10/10 au lieu d'environ 3 900 €. Ce cumul ne sert plus qu'en repli, divisé par les jours ouverts écoulés. Un jour lu deux jours plus tard est gardé (`dsJ:{magasin}:{jour}`). `labourSource` dit d'où vient le chiffre. Le tableau « Le duel, chiffre par chiffre » de l'onglet Opérationnel ne garde que CA, clients et panier.

**Dashboard magasin, Semaine et Mois (10/10/2026).** Plus de barre du stock (elle reste dans Opérationnel). « Ta place dans le réseau » classe le B2B (`caPro`, la part `partPro` dessous) à la place des messages du panel, qui ne sont plus lus.

**Calendrier et sélecteur de période (10/10/2026).** Le calendrier de la semaine et du mois suit le bouton CA / Atteinte / Clients : chiffre, couleur, jauge vers l'objectif (trait à 100 %), titre et légende. Les clients se jugent face à l'objectif clients (objectif CA du jour ÷ panier moyen de la période). La journée en cours est hachurée, non jugée. Au bureau et sur tablette, une frise remplace le champ date : la semaine active du lundi au dimanche en Opérationnel et en Semaine, ses flèches passant d'une semaine à l'autre (`/exploitation/periode?vue=mois` du ou des mois touchés ; en Semaine, un clic sur un jour l'ouvre en Opérationnel), 12 mois en Mois et 4 trimestres en Trimestre (`/stores/perf?granularite=mois`). Chaque période est un bouton avec son chiffre ; la case du jour regardé prend le CA en direct de la page.

**Ventes par catégorie = P&L court (10/10/2026).** Le Total de la carte reprend le CA et la marge brute du P&L de la journée. La somme des produits lus dans les tickets peut être un peu plus basse (lignes de caisse sans produit, remises sur ticket, arrondis) : l'écart s'affiche sur une ligne « Non ventilé ». Quand des catégories n'ont pas de coût dans les tickets (en gris), leur marge tombe aussi dans cette ligne.

**À compléter (10/10/2026).** `GET /ventes/stats` renvoie `aCompleter` : ce qu'il faut remplir pour que les catégories collent au P&L.
- `lignes` : chaque ligne de caisse sans produit (`type: "ligne"`, heure `mn`, libellé de caisse `nom`, `q`, `v`) et chaque écart entre le total d'un ticket et la somme de ses lignes (`type: "ticket"`, une remise sur le ticket entier quand `v` est négatif). Le relevé des tickets `svP{shop}:{date}` les garde dans `sp`. Un relevé qui ne les porte pas encore se relit une fois en entier : aujourd'hui, ou un jour passé ouvert en vue jour.
- `nLignes`, `caLignes`, `caTickets` : le compte et les montants. `detail` vaut `false` si un jour de la période n'a pas encore son `sp`.
- `sansCout`, `nSansCout`, `caSansCout` : les produits vendus sans coût de recette, à chiffrer dans le panel.
Sous « Ventes par catégorie », la carte « À compléter pour des chiffres justes » montre deux vignettes avec leur liste déroulante : « Ventes sans produit » (à rattacher à un produit dans la caisse ; le reste de l'écart = arrondis ou tickets pas encore lus) et « Produits sans coût » (un clic ouvre la fiche du produit).

**Tickets pas encore lus (11/10/2026).** Mesuré à Halle le 11/10 : la carte annonçait « Ventes sans produit 45 € » avec « 0 ligne sans produit ». Les 45,40 € étaient un ticket de 11:17, six lignes toutes rattachées à un produit, passé après la dernière lecture des tickets (le relevé du jour se garde dix minutes, l'heure par heure aussi, chacun de son côté).
- `svProduitsJour(..., $attendu)` : `/ventes/stats` passe pour aujourd'hui le nombre de tickets de l'heure par heure. Un relevé du jour qui en a lu moins se complète tout de suite, les nouveaux tickets seulement, une fois par minute au plus.
- `aCompleter.ticketsLus` (tickets des relevés de la période) et `aCompleter.luA` (aujourd'hui, l'heure de la dernière lecture, `HH:MM`).
- La carte : « Ventes sans produit » vaut les lignes sans produit et les remises sur ticket des relevés, pas l'écart entier. Le reste de l'écart se lit « X € de N tickets pas encore lus, dernière lecture à HH:MM ». Des tickets pas encore lus seuls ne montrent pas la carte.
- « Non ventilé » nomme ce qu'il contient : produits sans coût, lignes sans produit et remises, tickets pas encore lus (lecture de HH:MM).

**Bundles et marges partielles dans « Ventes par catégorie » (10/10/2026).** A : un bundle se range dans la catégorie du produit que nomme sa recette (« 2 Cookies » → « Cookies »), au prix du bundle et avec sa marge ; un bundle mixte se partage au prorata du coût de ses lignes (`svBundleCats`, recette lue à l'API du panel, partage gardé 24 h dans `bdlCat:{pid}:{shop}`). Sa ligne produit porte `bundle` : `{de, n, prix, part}`. Sans produit reconnu dans sa recette, il reste dans « Bundle ». La carte « Bundles vendus » ne change pas. B : chaque catégorie garde la marge de ses produits chiffrés : `c`, `m` et `taux` portent sur `vChiffre` ; `nSans` et `vSans` comptent ses produits sans coût, nommés sur sa ligne. Une catégorie n'affiche « ? » que si aucun de ses produits n'est chiffré. « Non ventilé » ne garde que la marge des produits sans coût, estimée par le P&L.

**En-tête et duel (10/10/2026).** Le sous-titre « Dashboard magasin · période · en direct » et la ligne « face à samedi dernier · clients · panier · au rythme de la journée » sont retirés.

**Recettes relues passées 10 secondes (10/10/2026).** La recette d'un produit au panel (`recetteDuProduit:{pid}`) et son coût pour le magasin (`recetteCout:{rid}:{shop}`) se gardent 10 s (`RP_SEC_RECETTE`), le partage des bundles aussi. `/ventes/stats` rechiffre les ventes sans coût des tickets au coût de la recette du moment (`svRechiffrer` : recettes et coûts lus en parallèle, 30 produits au plus, pièces entières) : une recette créée ou complétée au panel sort le produit de « Produits sans coût » à la relecture suivante, sans relire les tickets. La fiche produit relit sa recette quand elle a plus de 10 s.

**L'équipe du jour : chaque personne, heure par heure (20/10/2026, maquette A choisie par Sam).** Un clic sur une ligne du tableau (ou sur la barre de la personne dans la frise) déplie sous elle **une case par heure de son poste** : ce qu'elle a vendu (une barre à l'échelle de sa meilleure heure, €, tickets, panier, sa part des ventes du magasin dans l'heure), ses cuissons à l'heure du four, « production » quand le magasin ne vend pas encore (si elle tient un poste de production), « aucune vente à son nom », « pas encore de vente » pour l'heure en cours, « à venir » ensuite. En tête : la production jusqu'aux premières ventes du magasin, la vente ensuite, qui était au comptoir avec elle, l'heure de lecture des tickets. Un second clic sur la ligne la replie. Nouveau : `GET /exploitation/equipe-heures?shop=4&date=AAAA-MM-JJ` → `{personnes: {nom: {h6: [ca, tickets], …}}, sansNom, lu}` — la liste des tickets du jour au panel (`/shops/{id}/transactions?date=`, le vendeur `id_employee` nommé comme au planning, l'heure `insert_timestamp`, le montant), lue au premier dépliage pour ce seul magasin, gardée dix minutes (un jour lu le lendemain est clos et se garde : `eqH{magasin}:{date}`), relue avec le bouton de rafraîchissement.

**L'heure par heure : les articles par ticket (20/10/2026, demandé par Sam).** Chaque case horaire dit aussi le nombre moyen d'articles par ticket de la personne dans l'heure (« 2,4 art./ticket »). La liste des tickets du jour ne porte pas les articles : chaque ticket se relit avec ses lignes (`/transactions/{id}?include=products`), une seule fois — gardé ticket par ticket (`eqA{magasin}:{date}`), vingt secondes de lecture par passage ; le dashboard relit tant que ça avance (cinq fois au plus) et dit « articles : lecture… » en attendant. Un article = la quantité d'une ligne produit ; une ligne au poids (quantité non entière) compte pour un ; les lignes sans produit ne comptent pas. `GET /exploitation/equipe-heures` rend désormais `{personnes: {nom: {h6: [ca, tickets, articles, tickets aux articles lus]}}, aLire}` ; le relevé n'est gardé (`eqH…`, forme `v` 2) qu'une fois tous les articles lus.

**L'équipe du jour : les tickets à la minute (20/10/2026).** `GET /exploitation/equipe-heures` rend en plus `noms` et `tickets: [[minute du jour, rang du vendeur dans noms (-1 sans vendeur), montant, articles ou null]]` (relevé `eqH…` forme `v` 3). Le dashboard ne déplace aucun ticket : chaque vente reste au compte de qui l'a encaissée (une réattribution à la personne seule en vente a été essayée puis retirée le même jour, à la demande de Sam).

**L'e-mail « pointages suspects » de fin de journée (20/10/2026, demandé par Sam).** Une vendeuse seule au comptoir qui ne s'identifie pas à la caisse encaisse au compte de la session ouverte. Le dashboard laisse chaque ticket où il est ; le soir, le magasin reçoit le constat. Un cas = au moins 3 tickets encaissés au compte de quelqu'un qui n'est pas en poste à cette minute (parti, pas encore arrivé, pas au planning comme « Caisse 2 », ou sans vendeur) pendant qu'une seule personne était en vente (poste vente, caisse ou comptoir ; tout le monde si le planning ne dit pas de poste) ; dix minutes de grâce autour d'un poste ; deux personnes en vente = pas de cas. La phrase : « X (planning 13:00–18:30) était la seule personne en vente, mais n'a pas pointé à la caisse : de 13:12 à 18:09, 34 tickets (392,10 €) ont été encaissés au compte de Y, dont le poste se terminait à 13:00 » (« n'a pas toujours pointé » si elle a quelques tickets à son nom pendant ce temps). Une ligne du reporting (code `pointages-suspects`, quotidien, 21 h, par magasin) : carnet de la ligne, sinon celui de l'affiche du mois ; les destinataires réseau de la ligne reçoivent un récapitulatif de tous les magasins concernés. Un magasin n'est servi qu'une fois par jour (`psMailEnvoyes`) ; pas de planning ou pas de tickets lus = rien. « Générer » montre le récapitulatif sans rien envoyer. Le planning vient de `/exploitation/jour` (identifiant et horaires de chacun), les tickets de `/shops/{id}/transactions?date=` (vendeur et minute). `panel/src/pointages_mail.php`, `panel/bin/tests_pointages.php`.

**Promotions › Édition : « Tous les magasins » (30/10/2026, demande de Sam).** La liste Magasin de l'assistant propose en tête « Tous les magasins — une promotion réseau » (choix de Sam : UNE promotion au panel plutôt qu'une copie par magasin). `POST /exploitation/promos-magasin` reçoit alors `tous: true` : la « Buy X Get Y » s'écrit au panel avec `shop_scope_type: "ALL_SHOPS"` et `shop_ids: []` (le périmètre des promotions de la marque), créée inactive, relue (`shop_scope_type` relu `ALL_SHOPS`, sinon l'écart « tous les magasins » la laisse inactive), puis activée. `shop` n'est plus que le magasin dont l'assistant a lu les produits et les prix (exclusions d'office, portions) ; le coefficient du lot se vérifie dans chaque magasin ouvert (`shops.active = 1`), le plus serré gardé. Refusés (422, rien au panel) : un brouillon réseau (le cockpit ne saurait pas le reprendre : pas de « Garder en brouillon »), un bon (ses codes et ses clients sont ceux d'un magasin : « Avec un bon » grisé), une promotion déjà enregistrée (`id` : elle reste à son magasin, on la duplique). Une fois écrite, c'est une promotion « Tout le réseau » du Tableau d'analyse, avec celles de la marque (`src: "marque"`, `shops: null`) : elle se modifie au panel, ou se duplique — le cockpit ne la rouvre pas. La réponse porte `demande.tous: true`. Verrou d'envoi : `cockpit-promo-magasin-reseau`.

**Code mort retiré (19/11/2026, demande de Sam, `shared/docs/audit-rail.md` § 5).** Routes retirées, sans appelant : `GET /produits/utilisation`, `/produits/utilisation/magasin`, `/produits/utilisation/jamais`, `/produits/utilisation/jamais.pdf` ; `GET`, `POST /scoring/msp` et `DELETE /scoring/msp/{id}` (le client mystère s'encode par `POST /suivi/msp`) ; `GET /reporting`, `PATCH /reporting/reports/{id}`, `POST /reporting/reports/{id}/send`, `PATCH /reporting/alerts/{id}` (le Reporting vit sous `/rapports`). `POST /msp` (Visites) n'a plus de repli dans `con_msp` : sans le module Suivi, `503`. `GET /franchises/fiche` perd `terrain.app`. Les tables restent.

**Le produit : une seule source ; l'assortiment proposé : un seul calcul ; l'inventaire : un seul pourcentage (19/11/2026, demande de Sam, `shared/docs/audit-rail.md` § 4 et § 6).** (1) Le panel fait foi pour le prix, le coût matière et la durée de vie : `GET /production/catalogue` les lit au panel (prix pratiqué en boutique, sinon prix conseillé ; recette ; `shelf_life_minutes`) et rend à part ce que la fiche du cockpit en avait saisi, plus lu (`saisieCockpit: {prix?, mat?, dlv?}` ou `null`) ; le score (`produitLigne`), la fiche d'une référence, la marge par produit et la tablette des vendeuses ne lisent plus `con_prod_product.prix|mat|dlv`. `PUT /production/produit/{ref}` n'écrit plus que la fabrication (`prep`, `cuisson`, `fin`, `bmin`, `bmult`, `four`, `profil`) ; `must`, `qmin`, `prix`, `mat`, `dlv` reçus sont ignorés. L'obligatoire ne s'écrit que par `PUT /production/obligatoire/{ref}` (`aoEcrireObligatoire`) : l'Assortiment et la Structure de gamme ; le Catalogue le montre et mène à l'Assortiment, la référence cherchée. `is_mandatory_assortment` du panel reste en lecture (le PATCH du panel ne l'accepte pas). (2) `POST /products/pareto.pdf` prend `structure` (calcul de la Structure de gamme, `sgProposition`, règles et décisions du réseau) pour « L'assortiment proposé » ; `classiques`, `parSaison`, `saisons`, `saisonsLues` sont ignorés et `ppPropositions` est retiré ; sans `structure`, le PDF le dit. (3) `GET /stock/inventaires/ecart` : `totaux.justesse` est désormais la matière expliquée, la même que Vérification › Matières ↔ recettes (`src/inventaires_taux.php` : `invTauxAjoute`, `invTaux`, `invTauxTon`, seuils `INV_TAUX_SEUILS` 3 / 6 %), sur toutes les matières chiffrées ; `totaux` gagne `justesseTon`, `sortiPos`, `couvert` et perd `rapportVenduSorti` et `justesseBrute` ; `INV_CACHE_V` passe à 6 (l'historique se recalcule). Tests : `php bin/tests_catalogue.php` (20), `php bin/tests_verification.php` (145).

**Le rail réorganisé : une question, une entrée (19/11/2026, demande de Sam : « beaucoup de vues se ressemblent, on fait double emploi »).** Audit complet et décisions : `shared/docs/audit-rail.md`. Le rail passe de 63 entrées, 11 sections et 5 sous-menus à 34 entrées et 8 sections, sans sous-menu : Pilotage, Franchisés, Vérification, Produits, Marque & marketing, Outils magasin, Administration, Applications (les pages ↗). Les lectures d'une même question deviennent des onglets (`GROUPES`, `app.js`) : Tâches & contrôles (avec l'Entraînement de l'IA), Visites (avec le Fil du franchisé), Budget, Équipe & ventes, Présence Google (Avis | Visibilité), Flux & poubelle (avec Invendus), Matières & inventaires, Promotions, Primes, Paramètres, Journal & diagnostic (avec API du module primes et Sources des visites). Le client mystère ne s'encode plus que dans Visites › Client mystère (`#/parametres/mystere` et `#/client-mystere` y mènent, l'onglet de Paramètres est retiré). Aucune adresse, route ou table ne change ; le dashboard magasin n'est pas touché.

**Promotions : la création sort du dashboard magasin, section Promotions au rail du cockpit (26/10/2026, maquette A de `marketing/docs/maquettes/promotions-cockpit`, choisie par Sam).** Le rail a un menu **Promotions** au même niveau que Produits (entre Produits et Marque & marketing), deux entrées : **Édition** (`#/promotions/edition?shop=4`) et **Tableau d'analyse** (`#/promotions`). L'Édition charge l'assistant « X achetés + Y » du dashboard tel quel, dans un cadre (`dashboard/?embed=promos&shop=4&ouvrir=…` : `nouvelle`, `bon`, `p21` pour reprendre ou modifier, `dup:mag:p21`, `dup:panel:12`, `codes:p21`) ; le magasin s'y choisit dans l'entête (une promotion enregistrée reste à son magasin), le cadre écrit au panel par les mêmes routes (`/exploitation/promos-magasin…`) et prévient le cockpit par `postMessage` (`enregistree`, `magasin`, `tableau`, `haut`, `etat`). Le Tableau d'analyse lit `GET /promotions/reseau` (ci-dessous). Le **dashboard du magasin ne crée plus rien** : son onglet Promotions se lit — la liste, « Où les promotions sont utilisées », le coefficient, les codes d'un bon — sans « + Nouvelle promotion », « + Nouveau bon », ni Reprendre, Modifier, Dupliquer, Supprimer, ni la bascule du bon. L'onglet Promotions d'Analyse magasin (lecture seule) est retiré : `#/promotions` ouvre le Tableau d'analyse. L'API ne distingue pas qui écrit (un mot de passe commun) : la règle vit dans les écrans.

**Promotions du magasin : le panel relu à l'ouverture de l'onglet (21/10/2026, demandé par Sam).** Une promotion créée ou changée directement au panel ne se voyait dans l'onglet qu'après les dix minutes de la lecture gardée. À chaque ouverture de l'onglet, la liste gardée s'affiche d'abord, puis le dashboard relit le panel (`GET /exploitation/promos-magasin?shop=&frais=1`) et remplace la liste dès que la relecture arrive (jamais par une lecture plus ancienne : `luTs`). En tête : « relu au panel à HH:MM » et un bouton « ↻ relire le panel ». La réponse porte `lu` (HH:MM), `luTs`, `luJour`. Une relecture demandée se contente d'une lecture de moins de 20 secondes (`PV_RELU_RECENT`) : deux onglets ouverts ensemble ne relisent pas deux fois le panel. Les fiches que la liste du panel ne rend pas se lisent ensemble, quatre de front (`ErpApi::getParallele`, qui refait le jeton sur un 401 et ne relance que les requêtes refusées), au lieu d'une à une — mesuré sur un faux panel à 0,3 s la fiche : 12 fiches en 1,2 s au lieu de 3,6 s.

**Promotions : la structure de l'API du panel (21/10/2026, demandé par Sam).** La documentation publique du panel (Swagger : `https://atelierby.tfbuddy.com/api/documentation/`, spécification `…/api/documentation/api.php`, OpenAPI 3, 933 routes) décrit les « Buy X Get Y » ainsi : `trigger` et `reward` portent `quantity`, `product_ids`, `category_ids`, `excluded_product_ids` ; une cible produit est un entier **ou `{id_product, id_product_portion}`** — la portion d'un produit se vise par son numéro ; une catégorie ne porte pas de portion ; `category_targets` / `portion_scope` n'y figurent plus. Une promotion se modifie par **`PATCH …/{id}`** (pas de PUT documenté). `status` : `DRAFT`, `ACTIVE`, `INACTIVE` (le cockpit garde `INACTIVE` pour ses brouillons) ; nouveaux : `activation_mode: VOUCHER_ONLY`, `voucher_campaign_id`. Le cockpit suit : (1) une portion visée part produit par produit, `product_ids: [{id_product, id_product_portion}]`, et une catégorie choisie avec une portion part en ses produits du magasin qui ont cette portion (hors exclusions) — `category_ids` vide ; un produit choisi sans cette portion au panel se dit (422) avant tout envoi ; (2) les portions de chaque produit se lisent à `/products/{id}/portions` (compte admin, sinon consultant ; type `ONE_QUARTER`/`ONE_HALF`, fraction 0,25/0,5 ou libellé « 1/4 »), sinon dans la table `product_portion`, et se gardent un jour (`pmPortions`) ; (3) modifier et activer : `PATCH` (corps complet), `PUT` en repli si le panel répond 404/405 ; (4) la relecture compare les produits avec leur portion (« 12:77 ») et reconnaît la portion d'une promotion relue par le numéro de ses portions (½, ¼ dans l'assistant). La sonde `GET /ventes/promos/sonde-portions?shop=4&q=tarte` lit aussi `/products/{id}/portions` et `/shops/{magasin}/products/{id}/portions/prices`, et dit ce que le cockpit en retient (`retenu`).

**Fiche franchisé : l'onglet Documents (22/10/2026, demandé par Sam).** Un troisième onglet de Fiche & scoring, à côté de « Ce magasin » et « Le réseau » : les documents du magasin choisi — rapports de réunion, contrats de mise à disposition, autres pièces —, par sorte, les plus récents d'abord. On dépose un ou plusieurs fichiers (PDF, Word, Excel, PowerPoint, OpenDocument, photos, texte, e-mails ; 25 Mo au plus, ou moins si PHP le limite) avec une sorte, un titre (sinon le nom du fichier), la date du document et une note ; on ouvre (un PDF ou une image s'affiche, le reste se télécharge), on télécharge, on retire (la ligne et le fichier). Routes : `GET /franchises/documents?shop=` → `{documents: [{id, sorte, sorteLib, titre, nom, mime, octets, date, note, deposeLe}], sortes, maxOctets, extensions}` ; `POST /franchises/documents` en **multipart** (`shop, sorte, titre, date, note, fichiers[]`) → `{ajoutes, refuses: [{nom, motif}]}` ; `GET /franchises/documents/fichier?id=[&telecharger=1]` sort le fichier lui-même ; `DELETE /franchises/documents?id=`. Les fichiers vivent sous `public/uploads/documents/{magasin}/` (préservé par le déploiement) sous un nom tiré au hasard, et un `.htaccess` y refuse tout accès direct : un contrat ne se lit que par l'API. Table `con_doc`. `consultant/src/documents.php`, `consultant/bin/tests_documents.php`. **Le mail « matériel mis à disposition »** (maquette validée par Sam le 22/10/2026) vit dans cet onglet, bloc « Courriers au franchisé » : matériel mis à disposition à l'état neuf ; l'entretien (nettoyage, courant, périodique) et toutes les pièces qui cassent (remplacement, réparations) à la charge du franchisé. Avant l'envoi : la liste du matériel (facultative), le contrat joint (un document « Contrat de mise à disposition » du magasin, le plus récent par défaut, ou sans pièce jointe), le destinataire (les adresses que les carnets des rapports connaissent pour ce magasin, ou une adresse saisie), et l'aperçu du mail tel qu'il partira. Envoyé, il est rangé dans la sorte « Courrier envoyé » (en PDF quand le serveur sait en faire, sinon en HTML), avec le destinataire et la pièce jointe en note. Routes : `GET /franchises/documents/mail-materiel?shop=[&materiel=&contrat=]` → `{sujet, html, adresses, contrats, smtp}` ; `POST /franchises/documents/mail-materiel {shop, a, materiel?, contrat?}` → `{ok, a, sujet, copie}` (un contrat de plus de 10 Mo est refusé : trop lourd pour un e-mail).

**Le coffre-fort du franchisé (22/11/2026, demandé par Sam ; `consultant/src/coffre.php`, plan et maquettes `consultant/docs/maquettes/coffre-fort/`).** Une boutique, un coffre : une page du dashboard (`?vue=coffre`, « Mon coffre-fort » épinglé tout en bas du rail, et tout en bas de chaque onglet sans rail), un tableau à onglets — Tout · Contrat & DIP · Légal · Formation · Rapports de visite · Finances · Courriers & réunions. Le coffre **rassemble** : les documents de `con_doc` cochés « dans le coffre » (`visible_franchise`, 0 pour tout ce qui précède le coffre) et les rapports de visite envoyés (`con_visite.rapport_envoye_le`, ouverts dans « Mon suivi »). Décisions de Sam : le DIP, le contrat… sont **déposés par le consultant** (onglet Documents, sortes `dip`, `contrat_franchise`, `avenant`, `implantation`, `legal`, `formation`, `finances` en plus des quatre d'avant) ; pas de connexion imposée (le coffre suit le réglage `acces`) ; le magasin dépose ses pièces **légales** ; pas d'envoi au comptable, mais un document du coffre se joint à un mail de la Boîte mail.

| Route | Corps / paramètres | Réponse |
|---|---|---|
| `GET /coffre/magasin?shop=` | — | `{shop, nom, onglets:[{cle, nom, n}], documents:[{id, onglet, sorte, sorteLib, titre, note, date, echeance, etat:{cle: depose\|valide\|renouveler\|expiree, texte, jours}, deposePar, deposeLe, deposeRole, nom, mime, octets, nouveau, traces:[{qui, role, comment, le}]}], visites:[{id, le, type, typeCode, consultant, envoyeLe, envoyePar, luLe}], reperes:{nouveaux, aRenouveler:[…], contrat}, suivi, depot:{sorte, maxOctets, extensions}}` · 400 sans magasin · 403 magasin hors session |
| `GET /coffre/magasin/fichier?shop=&id=[&telecharger=1][&apercu=1]` | — | le fichier, s'il est de cette boutique ET dans son coffre (sinon le même 404) ; l'ouverture est notée dans `con_coffre_acces` (pas l'aperçu) |
| `POST /coffre/magasin/document` | multipart : `shop`, `titre?`, `date?`, `echeance?`, `note?`, `fichiers[]` (10 au plus) | `{ok, ajoutes:[…], refuses:[{nom, motif}]}` — une pièce **légale** du magasin ; le `shop` revérifié contre la session (`cofShopOk`) · 413 trop lourd · 422 rien de rangé |
| `PATCH /franchises/documents` (siège) | `{id, coffre?: bool, echeance?: 'AAAA-MM-JJ'\|null}` | `{ok, document}` — met au coffre, en retire, règle l'échéance ; journalisé · 404 · 422 |
| `POST /franchises/documents` (siège) | + `echeance?`, `coffre` (`'1'` par défaut, `'0'` hors du coffre) | inchangé ; chaque ligne porte en plus `echeance`, `coffre`, `deposePar`, `deposeRole`, et dans `GET /franchises/documents` `ouvertures:{n, dernier}` (ce que le magasin en a ouvert) |
| `POST /dashboard/boite/envoyer` | + `coffre: [ids]` (5 au plus) | les documents lus au serveur dans le coffre de CETTE boutique, joints, la pièce jointe notée ; un document d'une autre boutique fait échouer l'envoi |

Une pièce avec une échéance passe « à renouveler » 60 jours avant (`COF_RENOUVELER_J`). « Nouveau » : un document que le **magasin** n'a pas encore ouvert, un rapport pas encore lu. `/coffre/magasin` est dans `ACCES_FRANCHISE`. Tests : `php consultant/bin/tests_coffre.php`.

**Les grandes dates du coffre et leur assistant (22/11/2026, Sam : « un bouton avec les grandes dates — triennats des contrats de bail et autres ; un assistant lorsque j'importe un document » ; `consultant/src/coffre_dates.php`).** Une grande date oblige la boutique à agir ou change ses droits : fin d'un triennat du bail et dernier jour pour donner congé, fenêtre de la demande de renouvellement, fin du bail ou du contrat, échéance d'une assurance, d'une autorisation, indexation du loyer. Table `con_coffre_date` (boutique, document d'origine, sorte, `le`, `fin` d'une fenêtre, note, source `assistant|calcul|manuel`, qui, rôle) ; les échéances des documents du coffre (`con_doc.echeance`) s'y ajoutent d'office, en lecture. L'**assistant** lit le document (PDF et photos tels quels, Word et OpenDocument par leur texte ; 20 Mo au plus) par `Anthropic::documentJson` (sortie structurée, le modèle du réglage) et **propose** — rien ne se range sans confirmation. Pour un bail commercial, le modèle relève la prise de cours, la durée et le préavis ; les dates se **calculent** au serveur (`cofBailDates`, règle générale : congé du preneur 6 mois avant la fin de chaque triennat, renouvellement du 18e au 15e mois avant la fin ; une note rappelle de vérifier le bail).

| Route | Corps | Réponse |
|---|---|---|
| `GET /coffre/magasin/dates?shop=` | — | `{shop, aujourdhui, bientotJours, sortes:[{v, nom}], dates:[{id\|null, sorte, sorteLib, titre, le, fin, note, source: assistant\|calcul\|manuel\|document, docId, docTitre, docCoffre, par, role, etat:{cle: passee\|encours\|bientot\|avenir, jours}, modifiable}]}` |
| `POST /coffre/magasin/dates` | `{shop, dates:[{sorte, titre, le, fin?, note?, docId?, source?}] (30 au plus), echeanceDoc?:{docId, le}, titreDoc?:{docId, titre}, depuis?:'cockpit'}` | `{ok, ajoutees, refusees:[…], document:['échéance'?, 'titre'?], dates}` — une même date (document, sorte, jour) ne se range qu'une fois ; un document hors de portée n'est pas relié ; `depuis` ne compte que sans session |
| `DELETE /coffre/magasin/dates?shop=&id=` | — | `{ok, dates}` — un magasin ne retire que ce qu'il a rangé · 403 · 404 |
| `POST /coffre/magasin/assistant` | `{shop, id}` | `{ok, docId, nom, docTitre, genre, genreLib, titre, resume, remarques, propositions:[{cle, sorte, sorteLib, titre, le, fin, note, source: calcul\|assistant, extrait, page, etat, deja, coche}], echeanceDoc:{actuelle, proposee}\|null, titreDoc:{actuel, propose}\|null, modele}` · 404 document hors de portée (un magasin : son coffre ; le siège : la boutique) · 422 fichier illisible · 502 le modèle n'a pas lu |

`GET /coffre/magasin` porte en plus `reperes.dates:{n, bientot, prochaine}` (le bouton « Grandes dates » du dashboard).

**Coffre v2 : les pièces attendues (22/11/2026, liste validée par Sam ; maquettes `consultant/docs/maquettes/coffre-fort-v2/`).** Ce que chaque coffre doit contenir (`COF_PIECES`, 16 pièces) : `dip`, `contrat`, `annexes`, `implantation` (Contrat & DIP, le consultant) ; `statuts`, `bce`, `assurance_rc`, `assurance_incendie`, `bail`, `afsca`, `permis_env` (Légal, le franchisé) ; `formation_initiale` (le consultant), `formation_continue` (d'office, l'archive d'une formation continue validée) ; `analyse`, `budget`, `redevances` (Finances, le consultant). Un document s'y rattache par `con_doc.piece` ; les sortes `dip`, `contrat_franchise`, `avenant`, `implantation` le font d'elles-mêmes.

| Route | Corps | Réponse |
|---|---|---|
| `GET /coffre/magasin?shop=` | — | + `pieces:{liste:[{cle, onglet, nom, qui: franchise\|siege\|auto, etat: recue\|renouveler\|expiree\|manquante\|exclue, n, doc:{id, titre, date, echeance, etat, deposePar}\|null, exclue:{par, le}\|null}], completude:{a, b}, parOnglet:{onglet:{a, b}}}` ; chaque document porte `piece`, `pieceNom` ; ce que le magasin a déposé n'est pas « nouveau » pour lui |
| `POST /coffre/magasin/document` | + `piece?` (une pièce de l'onglet Légal) | inchangé |
| `POST /coffre/magasin/piece` | `{shop, piece, exclue: bool, depuis?:'cockpit'}` | `{ok, pieces}` — « pas concernée » (`con_coffre_piece_exclue`) ou réintégrée ; le magasin, pour les pièces qu'il dépose · 403 · 422 pièce inconnue |
| `POST /coffre/magasin/dates` | + `pieceDoc?:{docId, piece}` | la pièce du document (un magasin : une pièce de l'onglet Légal) ; `document` peut dire `pièce` |
| `POST /coffre/magasin/assistant` | — | + `pieceSuggeree:{cle, nom, onglet}\|null` (la pièce reconnue par le modèle) |
| `POST /franchises/documents`, `PATCH /franchises/documents` (siège) | + `piece?` | `GET /franchises/documents` rend en plus `pieces` (le catalogue) |

Le dashboard (coffre.js v2) : l'état du coffre (complétude, à traiter, prochaine grande date), la frise des 12 mois, les dossiers et leurs pièces attendues, l'aperçu en tiroir, la fenêtre de dépôt avec l'assistant ; « Joindre à un e-mail » ouvre la Boîte mail avec le document en pièce jointe (`intention.ecrire.coffre`). Le dashboard (coffre.js) et le cockpit (onglet Documents) lancent l'assistant sur le premier document lisible d'un dépôt. Tests : `php consultant/bin/tests_coffre_dates.php`.

**Le CA net d'un mois, tous les magasins, par e-mail (22/10/2026, demandé par Sam : « net pas brut »).** En tête de Reporting automatisé, une carte d'envoi ponctuel : le mois (le mois clos par défaut, douze au choix), le CA net hors TVA de chaque magasin et du réseau, la TVA, le TTC et les tickets, un destinataire et « Envoyer par e-mail ». Net = TTC après remise − TVA, ticket par ticket (`total_gross_amount_after_discount` − `tax_amount_after_discount` des tickets du panel, `/shops/{id}/transactions?date=`), tous les tickets, clients pro compris. Une journée close se lit une fois (`caNet{magasin}:{jour}`) ; le mois se lit par lots de vingt-cinq secondes, l'écran relit tant que ça avance. L'e-mail ne part qu'un mois entièrement lu, avec la TVA de chaque ticket, et seulement à une adresse que le cockpit connaît (destinataires des rapports, compte SMTP — la règle des dossiers). Routes : `GET /rapports/ca-net?mois=AAAA-MM` → `{magasins: [{shopId, nom, brut, tva, net, tickets, jours, joursLus, sansTva}], reseau, aLire, complet, adresses, smtp, moisDispo}` ; `POST /rapports/ca-net/envoyer {mois, a}` (409 tant que le mois n'est pas lu ou qu'un ticket n'a pas de TVA, 422 pour une adresse inconnue). `consultant/src/ca_net_mois.php`, `consultant/bin/tests_ca_net.php`.

**Résultat › Évolution magasin : ventes Tout | Comptoir | B2B (13/11/2026, demande de Sam).** L'onglet gagne la bascule « ventes : Tout | Comptoir | B2B » d'Analyse réseau, combinée à Trafic clients / Chiffre d'affaires et Par jour ouvert / Total (`evCanal`). B2B = les tickets des clients pro à TVA valide (`vpTvaValides`) ; comptoir = le total moins le B2B. En B2B, la courbe passe en bleu, le trafic devient les commandes pro, la 3e tuile la part du CA face au plafond de 40 % ; en Tout, « dont B2B » et une colonne Part B2B. `GET /ventes/evolution` pose sur chaque mois et sur son `n1` **`pro`** `{clients, ca, joursLus}` : le pro de ses jours vendus, lu au relevé des tickets du panel (`svP{shop}:{jour}`, `vpLu`) depuis `SV_DEBUT`, à la copie de caisse avant (`transaction` ⨝ `client.is_b2b`, un mois clos que la copie couvre gravé brut sous `vsPro{shop}:{AAAA-MM}`, le filtre TVA réappliqué à chaque lecture) ; un jour du mois en cours sans relevé se lit (8 listes au plus par magasin). La réponse gagne `sourcePro`. Un mois dont `joursLus` ne couvre pas `jours` sort des courbes Comptoir et B2B, la légende le dit. Code : `vsProJours`, `vsProSomme`, `vsProCopie` (`shared/src/ventes_semaines.php`), `evVals` / `evGraphe` (`app.js`), `tplResultatEvolution` ; tests `php bin/tests_evolution_pro.php` ; maquette et captures : `marketing/docs/maquettes/evolution-canaux/`.

**Résultat › Année : les clients mois par mois face à l'an passé (24/10/2026, maquette A choisie par Sam).** Entre la trajectoire cumulée et le tableau des magasins, une carte **Clients par mois — 2026 face à 2025** : un graphique ligne sur les douze mois (l'exercice en trait plein bordeaux, l'an passé en pointillé gris, la bande entre les deux bleue devant, orange derrière), l'écart de chaque mois en pastille (vert dès +3 %, rouge dès −3 %), trois chiffres (clients de l'année à date, l'an passé sur la même période, l'écart) et la bulle de chaque mois au survol (clients, jours ouverts, clients par jour, écart). Des puces choisissent le réseau ou un magasin ; un clic sur une ligne du tableau aussi (un second revient au réseau), et le tableau gagne une colonne **Clients vs 2025**. Le réseau compte tous les magasins ou, bouton « constant », ceux qui ont un N-1 (l'écart à périmètre constant s'affiche aussi à côté de l'écart total). Le mois en cours est prolongé au rythme de ses jours lus (pointillé, point creux) ; son écart reste à date. Un mois d'ouverture n'est pas relié (Halle, février 2026 ; Sombreffe, avril 2025) ; une fermeture se signale sous la pastille (« 2025 : 7 j fermés »). Lecture : `GET /ventes/reseau?vue=annee&date=AAAA-12-31&_cache=600`. Pour la courbe de l'an passé sur l'année complète, `/ventes/semaines` et `/ventes/reseau` (vues `mois` et `annee`) donnent à chaque période **`n1Mois`** (`tickets`, `jours`, `ca`, `source`, ou `null`) : le mois civil N-1 entier, y compris pour le mois en cours et les mois à venir, hors des totaux ; `n1` reste arrêté au même jour servi. Code : `clients-annee-vals.js`, `clients-annee-tpl.js` ; maquettes : `marketing/docs/maquettes/clients-annee-n1/`.

**Résultat › Année : le panier moyen face à l'an passé (24/10/2026, demande de Sam).** La carte des clients prend un bouton **Clients | Panier moyen**. En panier, le même graphique ligne trace le panier du mois (CA ÷ clients) de l'exercice face au même mois de l'an passé, l'écart de chaque mois en pastille, et trois chiffres : panier de l'année à date, celui de l'an passé sur la même période, l'écart en euros et en % (avec, pour le réseau, l'écart à périmètre constant). Le panier du réseau est le CA total ÷ les clients totaux (chaque magasin pesé par ses clients) ; le mois en cours se lit à date (point creux, sans prolongement), face aux mêmes jours de l'an passé ; l'an passé se trace sur douze mois (`n1Mois.ca` ÷ `n1Mois.tickets`). Les puces, la colonne du tableau (**Panier vs 2025**) et la bulle suivent la mesure choisie. Aucune lecture de plus : `ca` et `tickets` de `/ventes/reseau?vue=annee` suffisent.

**Résultat › Année : les articles par ticket face à l'an passé (24/10/2026, demande de Sam).** Troisième position du bouton de la carte : **Clients | Panier moyen | Articles / ticket**. Les articles par ticket du mois (pièces vendues ÷ clients) de l'exercice face au même mois de l'an passé, mêmes pastilles, mêmes trois chiffres, même colonne (**Articles vs 2025**) ; le réseau pèse chaque magasin par ses clients, le mois en cours se lit à date. Les pièces viennent du relevé des ventes du panel (`/consultant/shops/sales-kpis`, `products`) : `GET /ventes/reseau?…&articles=1` pose `articles` sur chaque période d'un magasin, sur son `n1` et sur son `n1Mois` (un appel au panel par fenêtre pour tout le réseau, les fenêtres closes gravées — `vsArticlesFenetres`, `vsArticlesLignes`, partagées avec `/ventes/semaines?…&articles=1`, qui gagne `n1Mois.articles` en vues mois et année). L'écran ne la lit qu'au premier clic sur « Articles / ticket ». Une pièce non lue (ou à zéro face à des clients) retire le magasin du rapport de ce mois, elle ne compte pas pour zéro.

**Dashboard magasin, vue Année : le trafic de l'année face à l'an passé (26/10/2026, demande de Sam).** Une section **Le trafic — 2026 face à 2025** avant la heatmap des mois : la carte de Résultat › Année pour le magasin, dessinée comme celle des douze semaines (même sélecteur Clients | Panier moyen | Articles par client, gardé à part dans `db.anm`). Les douze mois, l'exercice en trait plein, l'an passé en pointillé sur le mois civil entier (`n1Mois`) — les mois à venir sont les mois à battre —, la bande bleue au-dessus du N-1, orange en dessous, l'écart de chaque mois en pastille, et trois tuiles : l'année face à l'an passé (mois comparables), le mois en cours face aux mêmes jours, le meilleur mois. Le mois en cours : les clients se prolongent au rythme de ses jours servis, panier et articles se lisent à date. Un mois d'ouverture n'est pas relié ; sans N-1, la courbe reste seule et le motif se lit dans la tuile. Une lecture, vue Année seulement : `GET /ventes/semaines?shop=&vue=annee&date=AAAA-12-31&articles=1` (`_cache=600`, clé `an12`).

**L'e-mail « contrôle qualité non réalisé » de 19:00 (20/10/2026, maquette validée par Sam).** Une ligne du reporting automatisé, semée au premier chargement de l'écran Rapports : code `cq-non-realise`, quotidien, 19 h, par magasin — heure, activation et carnet d'adresses s'y règlent comme les autres. Au passage du cron horaire de 19 h, chaque magasin qui a des contrôles obligatoires ce jour-là et **aucune** photo (aucune tâche notée ni à contrôler ; « cochée sans photo » ne compte pas) reçoit un e-mail : le constat (« 0 photo sur N contrôles attendus »), le mot (« Bonjour, nous vous informons que les tâches de contrôle qualité n'ont pas été réalisées aujourd'hui… »), les contrôles attendus (tâche par tâche jusqu'à huit, par checklist au-delà), le mois en calendrier (une case par jour : contrôles faits avec photo sur attendus — réalisé, partiel, aucun, aucun contrôle prévu, pas encore relevé, à venir) et un bouton vers les contrôles du jour au dashboard. Un magasin avec au moins une photo, ou sans contrôle prévu, ne reçoit rien. Panel muet : aucun envoi. Adresses : le carnet de la ligne, sinon celui de l'affiche du mois. Un magasin n'est servi qu'une fois par jour, envoi à la main compris (`cqMailEnvoyes`) ; « Générer » montre l'e-mail d'un magasin concerné sans rien envoyer. Le lien du bouton garde l'adresse publique du cockpit vue par un navigateur (`cqMailBase`), le cron appelant par 127.0.0.1. Le mois se lit dans le relevé des tâches (`con_tache_jour`, tâches obligatoires), la journée en direct (`/pwa/tasks`).

**Le relevé des tâches : les tâches notées restent obligatoires (20/10/2026).** `/pwa/tasks` ne donnait pas aux tâches déjà notées le drapeau `obligatoire` du panel : le relevé les gardait « facultatives » (0) et le mois des tâches obligatoires (dashboard magasin, `?obligatoires=1`) les perdait — des jours faits paraissaient moins faits. Les tâches notées portent maintenant le drapeau du panel (`null` s'il ne le dit pas), le relevé garde `NULL` pour « inconnu », et les tâches notées déjà relevées à 0 repassent à `NULL`, une fois (`tachesNoteeObligReset`). Le scoring n'en dépend pas (une tâche notée est faite).

**Dashboard magasin, vue Opérationnel : l'équipe du jour (20/10/2026, maquette D choisie par Sam).** Dans « La journée », chaque barre de l'équipe se clique (et un bouton « L'équipe du jour ») : sous la carte s'ouvre **L'équipe du jour, à HH:MM**, une ligne par personne, la personne cliquée surlignée, rangée par ventes à l'heure de vente — planning (services du jour réunis, heures prévues), heures faites à l'heure qu'il est (le planning écoulé, pas une pointeuse), **vendu** et tickets (le vendeur sur le ticket), **par heure** (ses ventes ÷ les heures de son poste où le magasin a vendu : une boulangère qui cuit avant l'ouverture n'est pas pénalisée), panier et articles par client, **produit** (les cuissons dont l'heure de four tombe dans son poste, seulement si elle tient un poste de production : boulangerie, four, production, cuisine, pâtisserie, labo), **coût** (son taux horaire au panel × ses heures faites ; un franchisé est dit « hors P&L ») et **coût / ventes** ; les ventes faites par quelqu'un hors du planning ont leur ligne, et la ligne Magasin totalise. Un second clic sur la même barre, ou ×, referme. Côté serveur, `GET /exploitation/jour` porte pour chaque magasin `vendeurs: [{nom, ca, tickets, articles}]`, lu à `/shops/{id}/statistics/sales/employees/{date}` (null si la route ne répond pas : l'écran le dit et garde heures et coûts). Au passage, la lecture des douze semaines (`s12|`) retrouve sa garde côté serveur (`_cache=600`), perdue au passage de six à douze semaines.

**Dashboard magasin au téléphone : Contrôle allégé, « sur l'objectif » (20/10/2026, demande de Sam).** L'onglet **Contrôle** ne garde que les contrôles en photo et le bouton « Réclamer un produit au fournisseur » : le verdict, les tuiles (commandes, stock, poubelle…) et la note du jour en sortent (la note reste dans Exploitation). Le libellé de l'écart devient « d'avance sur l'objectif » / « sur l'objectif à ce jour » (vue Semaine au téléphone, « … % de l'objectif à ce jour »), et « en avance / en retard sur l'objectif » dans les tuiles Écart du trimestre et de l'année : « l'attendu » (l'objectif au prorata des jours servis) ne se disait pas.

**Dashboard magasin, douze semaines : clients, panier moyen, articles par client (19/10/2026, demande de Sam).** Un sélecteur à trois positions sur la section des douze semaines : **Clients** (tickets), **Panier moyen** (CA ÷ tickets), **Articles par client** (pièces vendues ÷ tickets) — la même courbe face au N-1, la même bande, les mêmes pastilles et tuiles (douze semaines : le rapport des sommes sur les semaines qui ont un N-1 ; la semaine en cours face au N-1 aux mêmes jours ; la semaine la plus haute). Le choix se garde dans le navigateur (`db.s12m`). Les pièces : `GET /ventes/semaines?…&articles=1` ajoute `articles` à chaque période et à son `n1`, lues à `/consultant/shops/sales-kpis` (`products`, un appel par fenêtre pour tout le réseau, une fenêtre close gravée `vsA:du|au`). Sans pièces lues, la vue Articles le dit. Les écarts arrondis à zéro s'écrivent « 0 % » (plus « −0 % »), ici et dans Résultat › Trafic clients.

**Dashboard magasin, vue Semaine : les douze dernières semaines face au N-1 (19/10/2026, demande de Sam).** La section « Les six dernières semaines » devient **« Les douze dernières semaines — clients, face au N-1 »**, la courbe de Résultat › Trafic clients pour un magasin : `GET /ventes/semaines?shop=&date=&n=13`, les douze semaines closes en courbe (2026 en trait plein, la même semaine un an plus tôt en pointillé, la bande entre les deux bleue au-dessus du N-1, orange en dessous), l'écart de chaque semaine en pastille (bleu, orange, gris autour de zéro), et trois tuiles : douze semaines face au N-1 (les semaines qui ont un N-1), la semaine en cours face au N-1 aux mêmes jours servis (hors de la courbe, qu'elle ferait plonger) — ou, pour une semaine passée, cette semaine face au N-1 —, la meilleure semaine.

**Résultat › Trafic clients : 12 semaines face au N-1 (19/10/2026, maquettes « A + B » choisies par Sam).** L'onglet « Analyse réseau » devient **Trafic clients** (même place, même clé `reseau`) ; ses étendues s'appellent 12 semaines, 6 mois, Année. En semaines, il lit `GET /ventes/reseau?vue=semaine&n=13` (`n` va désormais jusqu'à 13, pour `/ventes/semaines` aussi) et montre les **douze semaines closes** : la semaine en cours, servie un jour ou deux, ferait plonger la courbe et fausserait les cumuls — elle reste dans l'onglet Semaine. La courbe du réseau compare des **magasins comparables** (ceux qui ont un N-1 : `ticketsComp` face à `n1.tickets`), avec une bande entre les deux courbes, bleue au-dessus du N-1, orange en dessous (des couleurs que les daltoniens distinguent, comme les pastilles d'écart et « Qui fait l'écart » de l'onglet). Nouveau, **la carte des écarts** : une ligne par magasin, une colonne par semaine (ou par mois), l'écart au N-1 écrit dans chaque case et coloré, le réseau en tête, le magasin qui décroche le plus en premier, « — » sans N-1 ; un clic sur un magasin ouvre sa courbe face au N-1 sous la carte (un second clic ou × la referme). Le tableau magasin par magasin se range lui aussi du plus gros recul au plus gros gain. Rien d'autre ne change au serveur.

**Boutons et listes : des rectangles aux coins arrondis (18/10/2026, demande de Sam).** Dans la console, le dashboard magasin, Production, Planogramme et Marketing, les boutons, les listes déroulantes, les champs, les onglets et les filtres ne sont plus des pilules : `border-radius: 999px` devient `8px` (les boutons des onglets segmentés, dans leur cadre, `6px`). Les petites étiquettes gardent presque leur forme (8 px sur 18 à 20 px de haut). Restent ronds : les interrupteurs (Obligatoire, envois de la newsletter, filtres du planogramme), les pastilles et points de couleur, les compteurs du rail. Les applications à part (employés, tablette, assistant) ne changent pas. Rien ne change au serveur.

**Catalogue : le 20/80 à imprimer (18/10/2026, demande de Sam).** Le bouton « ⎙ PDF 20/80 » du Catalogue imprime, en paysage, les références qui font ensemble 80 % du chiffre du réseau sur la période du score (Mois clos, Trimestre, 12 mois), la plus grosse d'abord. Page 1 : leur nombre face à toute la gamme, leur chiffre, leur marge nette pondérée, la courbe de Pareto, puis le tableau — rang, référence, catégorie, chiffre, part, cumul, volume, prix moyen, marge nette, score, décision, obligatoire. Puis **le 20/80 de chaque catégorie** : les références qui font 80 % du chiffre de leur catégorie, deux catégories par rangée. Puis **l'assortiment proposé** (demande de Sam : « à part les produits 20/80, 6 classiques + 2 de saison pour chaque catégorie ») : dans chaque catégorie, son 20/80 se garde d'office ; s'y ajoutent les 6 classiques (dans aucune gamme saisonnière seule, `saisonnier` du catalogue) au meilleur score de la période, vendues sur la période, et, pour chaque saison du panel (`/production/saisons`), les 2 saisonnières de sa gamme au meilleur score **sur les 12 derniers mois** (`/products/scoring?fenetre=annee`, lu à la demande : leur saison y est, quelle que soit la période de l'écran) ; une saisonnière de deux gammes sert les deux saisons. Le reste sort de la proposition (les obligatoires qui en sortent sont dites) ; une référence retenue que le score dit « Effacer » est une place à remplacer, une place sans classique vendue reste libre. Mise en page (refaite le 18/10/2026, « illisible, non compréhensible ») : une fiche par catégorie, en quatre colonnes qui se lisent de gauche à droite — 1 À garder (avec sa part du chiffre de la catégorie), 2 Les 6 classiques, 3 Deux produits par saison (la saison, ses dates, ses deux produits), 4 À retirer (obligatoire aujourd'hui, jamais vendu, de saison mais pas dans les deux meilleurs) —, une légende en tête et le total en une phrase ; en gros caractères, sans score brut ni emoji (le moteur PDF du serveur les imprime mal). Ensuite, **le prix et le volume magasin par magasin**, pour ces références : combien le magasin en vend, son prix encaissé face au prix réseau (la médiane, en %), combien il en vend plus cher et moins cher (2 % et 5 centimes d'écart au moins), son volume à taille égale (`rel` de `/analyse/prix-volume`), ce que coûterait l'alignement au prix réseau (€ sur la période) et celles qu'il ne vend pas. Enfin, référence par référence : le prix réseau, l'écart entre magasins et, pour chaque magasin, le prix (en couleur hors du prix réseau), les pièces et ▲/▼ face à la moyenne. Les prix sont ceux de `/analyse/prix-volume` sur la même étendue (`mois` 1, 3 ou 12). L'écran envoie ses lignes, le serveur met en page : `POST /products/pareto.pdf` `{periode, periodePrix, seuil, caTotal, totalRefs, courbe[101], magasins[{id, nom}], lignes[{nom, cat, ca, vol, prix, mn, score, decision, oblig, med, ecart, mag{id: {p, q, rel, auMed}}}], refs[{k, nom, cat, ca, mn, score, decision, oblig, saisonnier, saisons[], scoreAn, caAn}], saisons[{id, nom, du, au}], saisonsLues, classiques: 6, parSaison: 2}` (`refs` : toute la gamme ; sans `refs`, ni 20/80 par catégorie ni proposition) → `application/pdf` (`catalogue-20-80-AAAA-MM-JJ.pdf`) ; 422 sans ligne, 501 sans moteur PDF (`php bin/tests_catalogue.php`).

**Catalogue : rang, saison, tri par colonne (18/10/2026, demande de Sam).** La liste gagne trois colonnes : **Rang** — le rang au chiffre d'affaires sur toute la gamme (« 4 / 230 ») —, **Rang catégorie** — le rang dans sa catégorie (« 1 / 18 »), une colonne à part qui se trie aussi —, ceux du score (`pdCalcule` : `rangGlobal`, `rang`) — et **Saison** — les gammes saisonnières du panel où la référence est vendue (`saisons` du catalogue, noms et emoji de `/production/saisons`), « seulement en saison » quand elle n'est dans aucune gamme permanente. Un filtre « Toutes les saisons / Hors saison / une saison » rejoint la barre d'outils. Chaque en-tête porte une flèche : un clic trie la colonne, un second inverse, les cases vides restent en bas ; une question remet son ordre. L'export CSV porte la saison et les deux rangs. « ↺ Réinitialiser » (visible dès qu'un filtre est posé) remet la recherche, la catégorie, la saison, la question et le tri.

**« Nécessaire » fondu dans « Obligatoire », la marge nette, la part des ventes (18/10/2026, demandes de Sam).** Il ne reste qu'une case, **Obligatoire** : imposée en boutique (l'assortiment obligatoire, son minimum, le plan de production) et toujours gardée au score (décision « Garder », `pdCalcule` lit `must` au catalogue). À la première requête qui suit la mise en ligne, `aoFusionNecessaire()` (appelée par `ensureInstalled`) rend obligatoire toute l'année, sans minimum, chaque référence cochée « nécessaire » (une obligatoire de saison reste ce qu'elle est), note chaque passage au journal (« Assortiment obligatoire ») et remet `con_prod_revue.necessaire` à zéro — une fois pour toutes (`php bin/tests_assortiment.php`). La route `PUT /products/{id}/necessaire` est retirée ; les PDF d'arbitrage et de catégorie disent « obligatoire ». Dans le Catalogue, un interrupteur **Obligatoire** sur chaque ligne (un clic, sans ouvrir la fiche ; retirer se confirme) et la case de la fiche écrivent `PUT /production/obligatoire/{ref}`. La **marge nette** est (prix de vente moyen − coût matière première) ÷ prix de vente moyen, en % — celle du score — dans la liste, la fiche et l'export. La colonne **Part des ventes** : le chiffre de la référence ÷ celui de toutes les références du réseau, sur la période du score.

**Le Catalogue refondu : quatre questions, une liste, une fiche (18/10/2026, maquette « A + D » choisie par Sam).** `#/catalogue` n'a plus d'onglets. En tête, quatre questions, chacune avec son chiffre, qui filtrent la liste (un second clic retire le filtre) : **Que retirer de la gamme ?** (les références à la décision « Effacer » du score), **Où vend-on moins que le réseau ?** (le manque à gagner réseau par mois, `/produits/manque`), **Les prix sont-ils tenus ?** (les références dont le prix encaissé varie de 10 % ou plus entre magasins, `/analyse/prix-volume`), **Qu'est-ce qui décroche ?** (−15 % ou pire : la 2e moitié des derniers mois face à la 1re, réseau entier, `/analyse/produits`). Puis une seule liste : Référence, Prix, Marge nette (prix de vente moyen − matière première, en %), Volume, Part des ventes, Score, Magasins, Tendance, Décision, Obligatoire — plus le manque par mois ou l'écart de prix quand la question le demande. Un clic ouvre la fiche à droite : **Magasins** (pièces face à la moyenne, prix encaissé face au prix réseau, manque à gagner là où elle manque), **Marges** (prix catalogue et encaissé, coût matière, marges brute et nette, commission, ce qui fait le score), **Dans le temps** (la courbe réseau, la tendance), **Fiche** (la fiche de production en lecture). Les gestes d'avant y restent : revue ★, Obligatoire, « Score en détail · projets · arrêt » (la fenêtre du scoring : envoyer aux projets, arrêter le produit), « Fiche de production » (la fenêtre d'édition), la perte par magasin ; la barre d'outils garde la période du score, les seuils Garder / Modifier (enregistrés pour le réseau), le PDF d'arbitrage, le PDF de la catégorie et un export CSV. Les lectures détaillées s'ouvrent de la fiche ou de la question, sans onglet, avec un retour « ‹ Catalogue » : une référence magasin par magasin (`#/analyse-produits`, la courbe jour par jour et l'effet des promotions), Prix × volume, Dans le temps, Manque à gagner. Retirés : les écrans Scoring, Sous seuil et Par magasin (`#/scoring`, `#/sous-seuil`, `#/usage-catalogue` mènent au Catalogue) et l'ancienne liste des fiches. **Assortiment obligatoire** devient un onglet de **Comptoir · planogramme** (onglets Comptoir, Assortiment obligatoire). Rien ne change au serveur.

**Produits : le Catalogue réunit les lectures d'une référence (18/10/2026, demandes de Sam).** Le rail Produits a deux entrées. **Catalogue** (`#/catalogue`) a neuf onglets : Fiches, Scoring, Sous seuil, Par référence, Par magasin, Manque à gagner, Prix × volume, Dans le temps, Assortiment obligatoire. Scoring et Sous seuil viennent de « Gamme · scoring », Par référence, Par magasin, Manque à gagner et Prix × volume de « Où ça se vend » (qui quitte le rail), Dans le temps de son entrée ; chaque onglet garde son écran, son contenu et la phrase d'explication de son ancien écran. **Comptoir · planogramme** (`#/planogramme`) sort du Catalogue et redevient une entrée du rail, sous Produits. Les adresses ne changent pas et ouvrent l'onglet du Catalogue : `#/scoring`, `#/sous-seuil`, `#/analyse-produits`, `#/usage-catalogue`, `#/manque-a-gagner`, `#/prix-volume`, `#/analyse`. Les badges : au Catalogue, les références que le scoring propose d'effacer ; au Comptoir, les obligatoires sans place au comptoir. La recherche du rail trouve aussi les écrans tenus en onglets (« Scoring produits · Produits · Catalogue »). Rien ne change au serveur. *(Remplacé le 18/10/2026 par le Catalogue en une liste et sa fiche, ci-dessus.)*

**Gestion consultant et Plan de développement retirés de la console (18/10/2026, demande de Sam).** Les deux écrans quittent la console, code compris : Gestion consultant (`#/gestion-consultant` — planning du consultant, tâches de toutes sources, réseau consultants × magasins, cadre de visite et types de visite) et Plan de développement (`#/plan-developpement` — rampe de l'étude, engagement de l'année, actions, rituel trimestriel et son PDF). Leurs entrées du rail (« Suivi de terrain › Gestion consultant », « Magasins › Plan de développement ») disparaissent, avec leurs gabarits, leurs valeurs et leurs styles (`.gc-*` propres à l'écran ; ceux que la fiche franchisé partage restent). Les anciennes adresses mènent ailleurs (`App.ADRESSES_RETIREES`) : `#/gestion-consultant`, `#/taches-consultants` et `#/taches` à Fiche & scoring, `#/plan-developpement` à Résultat. Le dashboard magasin garde sa carte « Les annotations du trimestre » (`GET /plan`) sans le lien vers le cockpit ; l'application visites ne renvoie plus au cockpit pour régler les types et le cadre de visite. Rien ne change au serveur : `/consultants/gestion`, `/visites/cadre`, `/consultants/taches`, `/plan`, `/plan/*` et `/plan.pdf` restent, comme leurs tables. La console ne lisait ces routes qu'à l'ouverture des écrans : rien ne sort du chargement.

**Promotions du magasin : le panel seul (18/10/2026, demande de Sam : « API seule, plus de copie »).** Le cockpit ne garde plus rien des promotions du magasin : la liste `promosMagasin` de `ceo_app_setting` n'est plus lue ni écrite (ce qui y reste n'est plus utilisé). Une promotion du magasin est une « Buy X Get Y » du panel réservée à ce seul magasin (`SELECTED_SHOPS`, `shop_ids: [magasin]`) : active, elle est **en caisse** ; inactive, c'est un **brouillon**. Le dashboard la lit au panel (`pvRegles()`, la liste gardée 10 minutes et mise à jour à chaque écriture du cockpit) ; « Enregistrer » l'écrit au panel (POST pour créer, PUT pour modifier — créée inactive, relue, activée), « Garder en brouillon » fait la même écriture laissée INACTIVE, « Supprimer » un brouillon est un `DELETE` au panel. Plus d'états « Enregistrée · pas encore en caisse » ni « Renvoyée par la marque » : un panel qui refuse ne crée rien (502, l'assistant reste ouvert avec l'erreur) ; créée mais pas activée, elle reste au panel comme brouillon (`panelErreur`). Le numéro d'une promotion du magasin est celui du panel (`id: "p21"`, `panelId: 21`). La console (Analyse magasin › Promotions) lit au panel les promotions réservées à un seul magasin, en lecture seule, avec le coefficient du lot d'aujourd'hui : plus de « Réessayer au panel », « Mise en caisse ✓ » ni « Rendre » (les routes `POST /promos-magasin/{id}/panel` et `PATCH /promos-magasin/{id}` sont retirées). La liste du panel se lit **page après page** puis aux numéros qui suivent le plus grand, jusqu'à trois absents de suite (`pvListe()`) : « Test » n° 21 et « Test 2 » n° 22, en caisse, manquaient à la liste lue d'un coup — et donc à la reconnaissance des promotions dans les tickets. La sonde `GET /ventes/promos/sonde-fiche` rend `numerosLus`, tous les numéros que le cockpit lit.

**Contrôle des tâches : plus de contrôle par exception (18/10/2026, demande de Sam).** Toute photo rendue est à noter, une photo obligatoire comprise, quelle que soit la moyenne des contrôles passés : plus de tâche « maîtrisée » masquée. `GET /pwa/tasks` ne porte plus `taches[].maitrise` ni `totals.masquees`, et `totals.aControler` / `aValider` comptent toutes les photos non notées. Retirés : `PUT /taches/maitrise` (Rouvrir, contrôle permanent), `maitriseReglages()` et `maitriseEtats()`, la création de `ceo_task_maitrise` et du réglage `maitrise` à l'installation (la table et le réglage déjà en base restent, plus lus). À l'écran (`#/controle-taches`) : plus de badge ni de filtre « Maîtrisées », plus de bandeau « contrôle(s) maîtrisé(s) » ni de bouton Rouvrir ; l'application visites montre toutes les tâches du jour, et la loupe photo du dashboard magasin perd sa ligne « Tenue ».

**Les promotions du magasin (17/10/2026).** Le dashboard magasin a un onglet **Promotions** (sur ordinateur) : le magasin du dashboard (`?shop=`), lui seul, la liste des promotions qui touchent le magasin (celles de la marque, lues au panel, et les demandes du magasin) rangée par statut — Actives, À venir, À valider, Brouillons, Terminées, Toutes — et par sorte, avec une recherche ; « + Nouvelle promotion » ouvre l'assistant « X achetés + Y » en cinq étapes (une catégorie ou des produits, des exclusions, offert / prix fixe / remise € / remise %, le moins cher d'abord, du … au …, créneaux de la semaine, répétable et nombre maximal par ticket), avec le récapitulatif, le **calculateur de coefficient du lot** (×2 en repère, non bloquant, le cas le plus serré nommé) et le ticket de ce cas. Pas de validation : « Enregistrer la promotion » l'enregistre aussitôt (sous ×2 aussi, depuis le 18/10/2026) ; la marque la met en caisse ou la renvoie avec un mot (console, Analyse magasin › Promotions). Lecture et écriture : `/exploitation/promos-magasin` (ci-dessous).

**Commandes et canaux, au mois (17/10/2026).** Dans le dashboard magasin, vue Mois, la carte « Commandes et canaux » a quatre tuiles : Comptoir (hors clients pro), Clients pro — B2B, Click & collect, Livraison. Chacune porte la courbe de ses six derniers mois (le mois en cours projeté, en pointillé) et l'écart au mois d'avant aux mêmes dates (« +44 % vs sept. ») ; un clic ouvre son cumul du mois face au mois d'avant, avec la fin de mois au rythme actuel, et un second clic le referme. Lecture : `GET /exploitation/canaux-mois` (ci-dessous). Les vues Jour et Semaine ne changent pas. Tests : `php bin/tests_canaux.php`.

**Les posts au portail social (17/10/2026).** Les posts Facebook, Instagram et LinkedIn se créent, se valident et se publient dans le portail social (`/social`, dépôt `samsam2703MFC/social`). Le portail Marketing perd son circuit des posts : plus de rédacteur (Créer › Post), ni de Valider, ni de Publier, ni des paramètres Publication et Agent de contrôle. Il garde Tableau de bord, **1 · Planifier** (campagnes et newsletters, calendrier), **2 · Newsletter**, **3 · Mesurer** (newsletters, avis Google, posts sauvages) et Paramètres (API et tables, charte, pages, avis) ; le rail, le tableau de bord, les campagnes et le calendrier mènent au portail social (« + Post ↗ », « Préparer un post ↗ »). Les anciennes adresses `onglet=valider|publier|social` et `onglet=creer&vue=post` y mènent (avec `?shop=`, à l'espace franchisé `social/franchisee/?shop=`) ; `onglet=creer` est la newsletter. Dans la console, le hub Marketing : « + Post » ouvre `social/SA Post.dc.html`, la porte « Vue franchisé » l'espace franchisé du magasin, la tuile Posts le portail social ; `#/controle-posts-facebook` mène à `/social/`. Au serveur, `mhAFaire()` (`GET /marketing/hub`, `aFaire`) ne liste plus de post ni de campagne « sans prise de parole » (les posts du portail social ne s'y voient pas) ; le canal `social` du hub reste lu, les routes `/marketing/social/*` et `/marketing/publication/*` restent.

**Fiche & scoring allégée (16/10/2026).** La fiche n'a plus que deux lectures, Ce magasin et Le réseau. Retirés : le parcours de visite (Agenda, Checklist, Fin de visite · météo et l'habillage tablette), les tuiles Dernière visite, Prochaine visite, Plans d'action, Client mystère et Météo du franchisé, les colonnes Dernière visite et Plans ouverts du réseau, et le lien « Visites ↗ » du rail. La console ne lit plus `/consultants/checklists` ni `/franchises/meteo` (les routes restent au serveur). Le poste Client mystère reste dans le scoring : il s'encode dans Paramètres › Client mystère (`#/client-mystere`, le formulaire de l'ancien écran) ; « modifier » sur le poste du bandeau y mène, le magasin choisi. Remarques opérateurs est retiré (`#/remarques-operateurs` mène à la fiche, dont la tuile Remarques · 30 j garde le détail par opérateur).

**Fiche & scoring (16/10/2026).** Fiche franchisé et Scoring du trimestre ne font qu'une entrée, « Fiche & scoring » (`#/fiche-franchise`), qui s'ouvre sur « Ce magasin » : le scoring du trimestre en bandeau (note sur 20, étoiles, rang, écart au trimestre précédent, les quatre postes avec leur détail, rapport A4), « Commencer la visite » et « Encoder le client mystère », puis la santé du magasin et ses deux volets. « Le réseau » réunit le classement du trimestre (`GET /scoring`) et le benchmark (`GET /franchises`) dans une seule table, avec le choix du trimestre, le rapport A4, l'envoi aux magasins, les règles et le carnet d'envoi. « Client mystère » est le formulaire d'encodage de l'ancien écran. La visite garde ses trois étapes (Agenda, Checklist, Fin de visite · météo). `#/scoring-trimestre` mène au réseau (ou au client mystère s'il était ouvert). Rien de nouveau au serveur.

**Résultat reprend Performance (16/10/2026).** Résultat a sept onglets : Jour, Semaine, Mois, Année, 3 et 5 ans, Marge & coûts, Analyse réseau (Trafic clients depuis le 19/10/2026). Année et 3 et 5 ans montrent la trajectoire (l'ancien Objectifs, horizon 1 an ou 3/5 ans — le sélecteur d'horizon change d'onglet), Marge & coûts l'ancien onglet du même nom ; le mois clos (Performance par magasin et les trois tableaux de douze mois) se lit sous l'onglet Mois, sous « Le dernier mois clos ». Mêmes lectures qu'avant (`/stores/perf`, `/stores/budgets`, `/targets`…), rien de nouveau au serveur. Performance n'a plus d'entrée : `#/performance` mène à Résultat, `#/magasins` à l'onglet Mois, `#/objectifs` à Année, `#/marge` à Marge & coûts.

**Marketing : une entrée, deux portes (16/10/2026).** Le rail « Marque & marketing » n'a plus qu'une entrée Marketing (`#/marketing`), à la place de « Module Marketing ↗ » et « Campagnes ». Onglet Aujourd'hui : l'espace marque (portail `marketing/`, + Campagne → `assistant/`, + Post et + Newsletter → `marketing/?onglet=creer`), la vue franchisé (`marketing/?shop={id}`, lien à copier), les chiffres par canal et la liste « à faire » de `GET /marketing/hub` (la même lecture que le tableau de bord du portail ; publication réelle éteinte et newsletter en mode test signalées). Les onglets Campagnes, Calendrier, Budget × Campagnes, Objectifs produits et Mesure restent ceux de la console. Le badge du rail compte les posts à traiter.

**Jours creux retiré de la console (16/10/2026).** L'écran (carte jour × heure, assistant de promotion, promotions adoptées, catalogue des mécaniques) quitte la console ; `#/jours-creux` mène à Résultat. Les routes `/creux` et `/promo/*` et les tables `mar_promo`, `mar_promo_mecanique` restent : l'analyse produits marque toujours les promotions sur ses courbes. Les promotions ne partaient pas en caisse : rien ne change en magasin.

**Console : production, prospection, centrale d'achat, offres et canaux sortis (16/10/2026).** Gestion de production quitte la console : l'application `production/` ouverte seule montre ses cinq pages en onglets (`?page=params|plan|suivi|cloture|fours`, Suivi par défaut) — elle ne montrait que le Suivi depuis le 06/10. Prospection quitte la console : `prospection/` prend la mise en page bureau au-delà de 900 px (carte, calcul, export CSV), la mise en page téléphone en dessous. Posts Facebook, Newsletter et Newsletter magasin quittent la console : le portail `marketing/` les tient (même module newsletter.js, mêmes routes). Calendrier et Campagnes restent : le portail ne supprime pas une campagne et n'envoie pas la note aux franchisés. La centrale d'achat (Commandes, Demande de prix, Campagnes commerciales, Facturation magasins, Paramètres › Centrale d'achat, et ses cartes de Paramètres › Général : rappel fournisseur, relance « commande à valider », journal des envois) et Offres et canaux sont retirés. Les routes `/centrale/*` restent au serveur ; `consultant/bin/rapports_cron.sh` n'appelle plus `/centrale/commandes/mail/cron`. La commission de marque (`caParams().commissionMarquePct`) garde sa valeur et sert toujours la marge nette du catalogue, mais ne se règle plus depuis la console. Les anciennes adresses ouvrent l'application qui a repris l'écran (`App.ADRESSES_SORTIES`) ; celles de la centrale et d'Offres et canaux mènent à Résultat. La console ne charge plus au démarrage `/exploitation`, `/marketing/social/regles`, `/marketing/social/posts`, `/marketing/brand-guard/stats` ni `/marketing/brand-guard/pages`.

**Prospection : export CSV (16/10/2026).** L'écran Prospection (bureau) exporte ma liste en CSV (« ⤓ Exporter (CSV) », point-virgule, BOM pour Excel) : lieu, type, genre, offre, adresse, téléphone, site, distance, taille, zoning, statut, visite, action à suivre et sa date, note. Il remplace l'export de Développement commercial.

**Console consultant allégée (16/10/2026).** Écrans retirés, code compris : Leviers (`analysemag`), Tâches consultants, P&L magasins (Exploitation), Heatmap mensuelle, Suivi de production, et la vue « Commandes » morte de la centrale. Leurs adresses mènent là où vit leur contenu : `#/taches-consultants` → Gestion consultant, `#/pl-magasins` et `#/heatmap` → Résultat (la heatmap reste sous Résultat › Mois), `#/analyse-magasin` → Équipe & ventes. Routes retirées, sans appelant : `GET /magasin/analyse`, `/magasin/analyse.pdf` (`src/analyse_magasin.php` supprimé), `/exploitation/magasin`, `/production/suivi`. Gestion de production : une entrée de menu au lieu de cinq, les cinq étapes en onglets (mêmes adresses `#/production-*`). Prospection : une seule entrée ; Développement commercial et Prospection mobile y sont fondus (`#/developpement-commercial` et `#/prospection-mobile` → `#/prospection`, lien du téléphone et « copier le lien » dans l'en-tête). L'export CSV de Développement commercial n'a pas d'équivalent dans Prospection. L'écran ne lit plus `/scouting/demarchage` pour rien : le module Prospection lit ses lieux lui-même.

**Analyse magasin sans l'onglet « Leviers » (16/10/2026).** L'écran Analyse magasin garde trois onglets : Équipe & ventes, Panier · croisements, Réputation. L'entrée « Analyse magasin » du rail ouvre Équipe & ventes ; l'ancienne adresse `#/analyse-magasin` (et l'identifiant `analysemag`) y mène aussi. Le code de l'écran Leviers reste en place, sans entrée.

**Marque & marketing allégée (05/11/2026, Sam).** La section du rail ne garde que Fonds & Royalties. Retirés du cockpit : les liens Marketing ↗ (/marketing/) et Marketing en magasin ↗ (/signage/) — les deux applications restent sur le serveur — et l'écran Projets de développement avec tout ce qui y menait : sa fiche, l'assistant « Nouveau projet », l'envoi « → Envoyer aux projets » du scoring produit, les « templates de projet par axe » des Paramètres et les projets dans la recherche (les tâches y restent et mènent à Suivi › Tâches). L'adresse #/projets retombe sur Résultat. Côté serveur rien ne change : `/projects` et ses routes d'écriture répondent toujours, les projets et leurs tâches restent en base (les tâches servent au suivi et aux relances).

**Jauge des secteurs : couleurs communes aux trois vues (05/11/2026).** Les 7 secteurs qui pèsent le plus dans l'une des vues (tout, comptoir ou B2B) ont une teinte, la même partout ; un secteur habituel garde la sienne (Pâtisserie, Boulangerie, Traiteur, Viennoiserie, Fêtes, Quiches, Tartes), les autres prennent les teintes libres. En B2B, « Bundle & Promotion » (le Lunch, 35 % du chiffre B2B du 1er au 5 novembre) n'est plus plié dans « Autres ».

**Ventes par produit — tout le réseau : comptoir et B2B séparés (05/11/2026).** Dans l'en-tête de la jauge, « ventes : Tout | Comptoir | B2B » : le classement, la jauge des secteurs, les étoiles des 20 % et les chiffres d'en-tête se lisent sur le canal choisi. B2B = les lignes des tickets des clients pro à TVA valide (même règle que le split comptoir / pro du Résultat, `vpTvaValides`) ; comptoir = le reste. Le relevé des tickets `svP{shop}:{jour}` grave désormais `pbv` : {clé de compte: {clé de ligne (« produit:portion » pour une portion): [q, valeur]}} — la valeur des lignes pro, que `pbc` (quantités) ne portait pas. Un relevé d'avant se complète en ne relisant que ses tickets pro (`svProduitsB2b`) : à la demande par `/ventes/stats/reseau` dans son budget de temps, et au cron (`svB2bMoisson`, du plus récent au plus ancien) ; la journée en cours se relit une fois en entier. `/ventes/stats/reseau` rend pour chaque produit `pro: {q, v, m, vChiffre}` (marge au coût de la ligne au prorata des pièces), par magasin `pq`, `pv`, `pm`, et `totaux.proQ`, `totaux.proCa`, `magasins[].proJoursLus|proJoursManquants`, `lecture.proComplet`. Le comptoir est calculé dans le navigateur (total − B2B).

**Ventes par produit — tout le réseau : l'étoile des 20 % (04/11/2026).** Une petite étoile suit le nom des produits qui font partie des 20 % de produits du réseau qui font le plus de chiffre sur la période (classés par CA, produit et portions ensemble, arrondi au produit supérieur), y compris quand un secteur filtre le tableau. La légende sous les onglets dit la part du chiffre qu'ils font vraiment (au 1er–4 novembre : 63 produits sur 313, 67 % du CA). En vue Catégories, la ligne dit combien de ses produits portent l'étoile. Seuil : `TOP_PCT` dans `rnVals`.

**Ventes par produit — tout le réseau : produits regroupés et jauge des secteurs (04/11/2026).** Un produit et ses portions (½, ¼…) ne font plus qu'une ligne : les pièces se comptent en équivalent pièce entière (fraction lue dans le libellé « — 1/2 »), le sous-titre détaille les formats (24 entières · 14 × ½ · 12 × ¼), le prix moyen est le CA ÷ ces pièces entières ; la ligne s'ouvre sur « Par format » puis « Par magasin ». L'onglet « Portions » devient « Divisibles » (les produits vendus aussi en portions). En tête de carte, une jauge des secteurs (groupe du catalogue, 7 secteurs en couleur, le reste plié dans « Autres ») mesurée en CA ou en pièces ; un clic sur un secteur filtre le tableau, « Tout le réseau » revient. La couleur suit le secteur (palette validée), reprise devant chaque produit. Calcul côté navigateur sur `/ventes/stats/reseau`, sans changement d'API.

**Résultat : le réseau sous le tableau des magasins (04/11/2026).** Dans `#/resultat`, onglets Jour, Semaine et Mois, trois cartes suivent le tableau des magasins, sur la période de l'onglet (le jour choisi, sa semaine, son mois) :
« Ventes par produit — tout le réseau » (`/ventes/stats/reseau`) — trois vues : produits, catégories, portions (une portion montre aussi les ventes de la pièce entière) ; tri par CA, pièces ou marge brute ; recherche ; une ligne s'ouvre sur le détail magasin par magasin (pièces, prix moyen, CA, part, marge, taux), une catégorie sur ses produits ; 25 lignes, puis « Voir les N ».
« Promotions et bundles — ce qu'elles rapportent dans le réseau » (`/exploitation/offres` sans `shop` : `periode=jour&date=` au Jour, `date=&du=&au=` en Semaine et Mois) — les offres en lignes, les magasins en colonnes avec leur verdict, le total réseau et la marge pondérée par le CA de la fenêtre de chaque magasin.
« Produits sans coût — magasin par magasin » — chaque magasin, ses produits vendus sans coût de recette (à chiffrer dans le panel), leur CA et leur part de ses ventes ; « tout déplier » ouvre toutes les listes.
Les deux lectures partent quand le tableau des magasins est arrivé et passent par `_cache=300` ; ⟳ les relit (`rafraichir=1`). L'offre réseau rend désormais, par ligne, `caJour`, `depuis`, `marge` et, par magasin, `marge` et `depuis` ; son `kpi` ajoute `caPeriode`, `pieces` et `marge`.

**La vitrine, ce qui va manquer (10/10/2026).** Au bureau et sur tablette, la carte « La vitrine » (Opérationnel) montre d'abord ce qui va manquer. Une liste déroulante par durée de vie, fermée au départ, résume dans son en-tête : combien vont manquer, combien cuire, les ventes à sauver ; au bout de l'en-tête, trois petits carrés de filtre discrets, propres à chaque durée de vie, avec leur nombre : rouge « Vide maintenant », orange « Va manquer », vert « En ordre » (éteint au départ). Un clic sur un carré filtre cette durée de vie seule et l'ouvre. Short et medium life : un produit manque quand il n'y en a plus au bout d'une heure alors que la prévision de l'heure suivante en demande (et au moins une demi-pièce d'ici la fermeture) ; la ligne, sur une seule ligne, porte à gauche une micro-vignette discrète avec l'heure de la rupture (rouge pâle : vide ; cadre orange : va manquer ; vide : en ordre ; long life : le stock), le reste du texte en infobulle, puis sa journée heure par heure (vert, orange, rouge ; pâle à venir), les pièces et les euros qui manqueront, et combien en mettre dans la prochaine cuisson. Long life : le stock face à trois jours de vente, et ce qu'il faut refaire. Un clic ouvre la fiche de stock du produit. Données : `/production/flux/suivi`. Le téléphone garde l'ancienne vitrine.

**La fiche de stock de La vitrine (10/10/2026).** Un clic sur une ligne de La vitrine ouvre la fiche de stock du produit, la réponse d'abord : « Recuire N pièces dans la cuisson de 14:00 » (ou maintenant) avec son calcul, à vendre d'ici la fermeture − en vitrine − déjà prévu = à recuire, ou « Pas de recuisson » avec ce qui restera ce soir ; long life : de quoi tenir trois jours de vente. À vendre d'ici la fermeture : la prévision des derniers mêmes jours (`prevH`), l'heure entamée au prorata. En vitrine : `stock`, jamais sous zéro (un stock négatif au panel veut dire des ventes au-delà des sorties déclarées, la fiche le signale). Déjà prévu : les lignes du produit dans les cuissons à venir non validées (`cuissons[].lignes[].sortie`). À recuire : l'arrondi supérieur de ce qui manque, à un quart de pièce près, pour finir la journée au plus juste. Le graphique de la journée heure par heure : la moyenne vendue des derniers mêmes jours (`moy`), le vendu d'aujourd'hui (`vc`), la vitrine au bout de chaque heure (`cases[].q`), les cuissons du jour, et la vitrine à venir avec la recuisson proposée. À droite, les cuissons du jour, la proposition, et la journée sans et avec recuisson. Un lien ouvre la fiche du produit. La carte suit le même calcul : « vide maintenant » veut dire la vitrine à zéro et encore à vendre (une rupture du matin réapprovisionnée ne compte plus), « va manquer » la première heure à venir où elle sera vide, et le « + N » à recuire est celui de la fiche.

**Contrôle des tâches : toutes les photos du jour (10/10/2026).** Le rail des photos du cockpit (`#/controle-taches`) garde les tâches maîtrisées (contrôle par exception) : leur photo s'affiche, badge « maîtrisée », moyenne et date de re-contrôle, avec un filtre « Maîtrisées ». La liste « à noter » les écarte toujours. Une tâche maîtrisée non rendue reste hors du rail. *(Remplacé le 18/10/2026 : plus de contrôle par exception, toute photo est à noter.)*

**`/stores/perf` et la caisse locale (10/10/2026).** Les mois d'avant juillet 2026 sans P&L mensuel (Halle de février à juin) viennent de la caisse locale, qui ne bouge plus. Sa lecture se garde six heures (`perfTx:{année}`) et sert encore quand la requête dépasse ses 6 secondes : la frise des mois ne montre plus « pas de vente » pour ces mois quand la page charge beaucoup en même temps.

**Ventes d'une catégorie sur 12 semaines (10/10/2026).** `GET /analyse/categories/magasin?shop=4&niveau=categorie|groupe&nom=Tartes` renvoie `semaines` : `tranches`, `bornes`, `jours`, `magasin` et `reseau` en euros (le réseau : la moyenne par magasin), `magasinQ` et `reseauQ` en pièces, `muettes`, `magasins` ; avec `groupe` (le groupe d'une catégorie) ou `categories` (les catégories du groupe que le magasin a vendues). Mêmes tranches que la fiche produit ; la catégorie d'un produit est celle du catalogue. Dans « Ventes par catégorie », chaque groupe et chaque catégorie porte un petit (i) discret : il ouvre la seule courbe, en chiffre d'affaires ou en pièces, sans déplier la ligne.

Mesuré le 04/10/2026 : `/exploitation/jour` faisait ~45 appels au panel (tous les magasins, le
classement réseau du dashboard en a besoin), 15 à 60 s à chaque affichage ; `/exploitation/periode`
10 s. Le calcul se garde désormais dans `ceo_app_setting` (`exJour:{date}`,
`exPer:{vue}:{date}` : `{le, ttl, r}`), pour tous les appelants :

| Réponse | Fraîche pendant |
|---|---|
| jour, aujourd'hui | 3 min |
| jour, hier | 15 min |
| jour, avant | 1 h |
| semaine ou mois en cours | 5 min |
| semaine ou mois clos | 1 h |
| une réponse du panel a manqué (« sans réponse ») | 1 min |
| `indispo` | pas gardée |

Chaque réponse porte `cache: {le, age, frais, relu}`. Périmée de moins d'une demi-heure, elle
part tout de suite (`frais: false, relu: true`) et le serveur la recalcule en arrière-plan :
après la réponse sous PHP-FPM ; sinon (le serveur en ligne tourne sous mod_php, mesuré le
04/10/2026) par une requête à lui-même, `http://127.0.0.1/…/api/cockpit/exploitation/…&fond=1`,
qu'il n'attend pas (la route continue seule, `ignore_user_abort`) — pas pendant un calcul en
cours, pas deux fois par minute (`rcRelance:{clé}`), et si elle est refusée (une
authentification), le calcul se fait pendant l'appel. Le dashboard relit une réponse `relu` une
fois, trente secondes plus tard. Plus vieille qu'une demi-heure, ou sans cache, la réponse se
calcule pendant l'appel, sous verrou MySQL : des appels simultanés attendent le même calcul.
`?rafraichir=1` force un calcul neuf (le bouton « mettre à jour » du cockpit, qui affiche
l'heure du calcul, `cache.le`). Le PDF du mois ne part jamais d'un calcul périmé. Le cron
horaire des rapports recalcule le jour, la semaine et le mois d'aujourd'hui (`resultat` dans sa
réponse). Les appels au panel partent en file, six de front : dès qu'une réponse arrive, la
requête suivante part (`PanelApi::getParallele`), au lieu de paquets qui attendaient chacun
leur appel le plus lent.

### `/frais-fixes*` et `POST /exploitation/frais/poste` — la structure de marque des frais (05/12/2026)

La marque donne les postes de frais (groupes, postes, TVA de chaque poste, repère de chaque groupe en % du CA hors TVA) ;
le magasin ne remplit qu'eux ; le siège vérifie, corrige, rattache ou efface. Les montants restent dans TF Buddy et là
seulement. **Les postes sont des types de frais de TF Buddy** (Sam, 05/12/2026 : pas de liste en double) : un poste
d'un mois, ce sont les lignes de `/shops/{s}/costs?period=` dont la description (à défaut le type) porte le nom du poste
(`phCle`), un libellé qu'il cumule (`aussi`) ou un de ses anciens noms, et celles qui ont son type (`id_cost`) sans
nommer un autre poste — le nom d'abord (`ffNomDeLigne`, la même règle au cockpit, au dashboard et dans le P&L).
**Standardiser** (Sam, 05/12/2026) : un poste porte `aussi: [{nom, vu}]`, les libellés qui comptent dans ce poste dans
tous les magasins (un libellé est à un seul poste et n'est le nom d'aucun ; 422 sinon). Structure : réglage `fraisStructure`
`{brouillon, publie, publieLe, publiePar}` (`shared/src/frais_structure.php`). Trace des corrections et vérification :
`con_frais_fixes_corr`, `con_frais_fixes_verif`. Module `consultant/src/frais_fixes.php`, siège seul.

- `GET /frais-fixes[?mois=AAAA-MM]` (défaut : le dernier mois clos) →
  `{mois, moisLib, clos, taux, types, structure: {edition, brouillon, publiee, publieLe, publiePar, tenus}, magasins:
  [{id, nom, lu, caHt, vue, verif}], indispo?}`. `types` : les types de frais de TF Buddy (`GET /costs`) ; `tenus` :
  `{idPoste: idType}`, le type que tient chaque poste publié. `vue` (`ffVue`) : `groupes[{id, nom, repere, ht, remplis,
  pct, haut, postes[{id, nom, tva, taux, montant, ht, lignes, cumul, corrige?}]}]` (`cumul` : `[{nom, montant}]`, ce que
  le poste additionne ce mois-ci par libellé du magasin, dès qu'une ligne ne porte pas son nom ; vide sinon), `postes`, `remplis`, `aRemplir`, `saisi`, `ht`, `tva`, `caHt`,
  `pct`, `repere`, `haut`, `hors[{id, description, type, typeNom, date, montant}]`, `horsTotal`. `verif` :
  `{le, par, aJour}` (`aJour` faux quand un montant a changé depuis). `aReecrire` (par magasin) : le nombre de lignes
  du mois qui comptent dans un poste sans en porter exactement le nom et le type. Sans structure publiée, aucun frais
  n'est lu.
- `PUT /frais-fixes/structure {structure}` garde le brouillon ; `POST /frais-fixes/structure/publier {structure}` le
  publie (au moins un poste retenu ; 422 sinon) et rend en plus `crees: [nom]`, `renommes: ["avant → après"]`. Publier
  donne à chaque poste retenu son type de frais dans TF Buddy, avec le compte du cockpit, sur la liste relue
  (`GET /costs`) : le type qui porte déjà son nom est repris ; sinon le type que le poste tenait est renommé
  (`PATCH /costs/{id} {name}`) ; sinon il est créé (`POST /costs {name}`). Jamais deux types du même nom (après une
  création sans réponse ou sans numéro, la liste est relue), aucun type supprimé, le `type` envoyé par l'écran ignoré.
  TF Buddy refuse ou se tait : 502, ou 504 `{incertain: true}`, rien n'est publié ; ce qui est déjà créé est dit, mis au
  journal et repris à la publication suivante. Un poste renommé garde ses anciens noms.
- `POST /frais-fixes/structure/reprendre {structure, mois}` : le brouillon complété des postes vus chez Halle puis
  Sombreffe sur le mois et les deux d'avant (`ajoutes`). Un libellé qui ressemble à un seul poste (`ffRessemble` : les
  mots de l'un sont tous dans l'autre, sans accents ni pluriel, quelques synonymes) lui est proposé en `aussi`
  (`cumules`) au lieu de faire un poste. Lecture seule : rien n'est gardé, rien n'est écrit dans TF Buddy.
- `POST /frais-fixes/cumuler {libelle, poste[, shop]}` (« Toujours », depuis une ligne hors structure) : le libellé
  s'ajoute au `aussi` du poste dans la structure publiée (et dans le brouillon s'il s'y prête). Le libellé d'un poste pas
  retenu : ce poste disparaît. Déjà cumulé ailleurs : 409 ; nom d'un poste retenu : 422. Rien n'est écrit dans TF Buddy.
- `POST /frais-fixes/reecrire {shop, mois}` : chaque ligne du mois qui compte dans un poste sans en porter exactement
  le nom et le type les prend dans TF Buddy (`PATCH /shops/costs/{id}`, compte du cockpit) ; montant et date inchangés,
  hors structure intact. Le mois est relu avant ; 60 lignes au plus par appel → `{reecrites, reste}`. Refus : 502 ;
  sans réponse : 504 `{incertain: true}` ; les deux avec `reecrites` et l'arrêt à cette ligne. L'écran appelle la route
  magasin par magasin et mois par mois (le mois en cours et les douze d'avant) et s'arrête au premier refus.
- `POST /frais-fixes/corriger {shop, mois, poste, montant}`, `/rattacher {shop, mois, ligne, poste}`,
  `/effacer {shop, mois, lignes}` : écrits dans TF Buddy **avec le compte du cockpit** (Sam, 05/12/2026 ; l'exception à
  la règle des Frais du dashboard, qui n'écrivent qu'avec le compte du magasin). Le mois est relu avant ; effacer une ligne qui
  n'est plus hors structure : 409 `{relire: true}`. Sans réponse de TF Buddy : issue incertaine, rien n'est renvoyé.
- `POST /frais-fixes/verifier {shop, mois, verifie}` : la marque « vérifié » du mois, au cockpit seul.

Côté magasin, quand une structure est publiée, `GET /exploitation/frais` rend en plus `structure` : `{lu: false}` si
TF Buddy n'a pas rendu les lignes, sinon `{lu, clos, nLignes}` et la vue ci-dessus **sans** `hors`, `horsTotal`,
`lignes` ni trace de correction (le magasin ne voit que ses postes). `POST /exploitation/frais/poste {shop, mois, poste,
montant}` pose le montant d'un poste (vide ou 0 : le poste redevient à remplir) avec le compte TF Buddy du magasin seul
(`X-TFB-Jeton`) : la ligne est créée au 1er du mois, au type et au nom du poste, ou modifiée ; plusieurs lignes d'un même
poste sont réunies sur la plus ancienne. Les gestes libres (`/exploitation/frais/ajout`, `/annuler`, `/modifier`,
`/supprimer`, `/tva`) répondent alors 409 `{structure: true, relire: true}` ; `/copier` reste ouvert. La TVA des postes
de la structure remplace les choix du magasin dans le P&L court (`phChoix`). Tests :
`php consultant/bin/tests_frais_fixes.php`.

### `GET /exploitation/canaux` — par où passent les commandes : comptoir, click & collect, livraison

    ?shop=4&date=2026-10-02            un magasin, la journée
    ?shop=4&du=2026-09-28&au=2026-10-04   un magasin, une période (la semaine, le mois du dashboard)
    ?periode=jour|7|30&date=…          le réseau, magasin par magasin (sans shop)

La source est double et mesurée : les **commandes du panel**
(`/shops/{id}/client-orders?date_from=`, gardées dix minutes dans
`ceo_app_setting` sous `coCmd:{shop}:{du}`, sans rien de nominatif — quand,
canal, montant, articles, statut, encaissée) et la **caisse** (les heures
gravées, `svHeuresJours`). Une commande est **webshop** si `is_webshop` est
posé ou si `fulfilment_mode` parle de livraison ; livraison si
`fulfilment_mode` contient `deliv`, `livr`, `ship` ou `office`, sinon click &
collect. Une commande non webshop est une précommande au comptoir : elle
n'entre pas dans le split. Une commande annulée (`non_collection_id_reason`)
est ignorée. Le statut se lit dans `order_status` et `issuing_timestamp` :
à préparer, en préparation (`accepting_timestamp`), prête
(`completion_timestamp`), en route, remise (click & collect) ou livrée —
une commande encaissée en caisse (`id_transaction`) compte remise, mesuré à
Halle : le panel la laisse « new ».

**Le comptoir = tickets caisse − les commandes webshop encaissées en caisse**
(`id_transaction` posé) ; une commande payée en ligne s'ajoute au CA du jour.
Les clients pro restent dans le comptoir (le dashboard les dit « dont »).

Depuis le 21/11/2026, un magasin à la journée retire d'un jour **le webshop payé dans la caisse de ce jour-là**, quel
que soit le jour du retrait (`coCaisseCommandes`) : un click & collect payé en ligne le vendredi pour le samedi est dans
la caisse du vendredi, pas dans celle du samedi. La liste des tickets de chacun des 14 jours
(`/shops/{id}/transactions?date=`) se lit une fois ; seuls les tickets qui paient une commande lue sont gardés
(`ceo_app_setting`, `coTxJ1:{shop}:{jour}`), un jour lu après sa fin ne se relit plus, la journée en cours toutes les
dix minutes. Un jour dont les tickets ne se lisent pas, la semaine, le mois et le réseau gardent la règle d'avant :
le webshop encaissé dont le retrait tombe ce jour-là.

Un magasin :

    { shop, date,
      jour:     { joursLus, caisse, tickets, comptoir, cc: {n, ca}, liv: {n, ca}, webshop, encaisse, total, part },
      serie:    [ { j, lu, caisse, tickets, comptoir, cc, liv, ccN, livN } × 14 ],
      quatorze: { webshop, total, cc: {n, ca}, liv: {n, ca} },
      liste:    [ { heure, canal: compt|cc|liv, articles, montant, statut, encaissee, differe, pro } ],   toutes les commandes du jour, précommandes au comptoir comprises
      caisseCmd: [ { heure, canal, montant, pro, retrait } ] | null,   les commandes payées dans la caisse du jour (21/11/2026)
      j7:       { date, liste: [ { heure, canal, montant, statut, encaissee, pro } ], caisseCmd },   le même jour la semaine d'avant (18/11/2026)
      nWebshop, aPreparer, demain: { n, ca }, indispo, source }

Une période (`du`, `au`, 62 jours au plus) rend `periode` à la place de
`jour` (le même bloc, plus `du`, `au`, `joursEcoules`), `serie` jour par jour
sur toute la période (les jours à venir sans caisse, mais avec les commandes
déjà prises), `parJour` (commandes, comptoir, click & collect, livraison, à
préparer), `parSemaine` au-delà de quinze jours (bornée à la période),
`liste` jusqu'à sept jours, `nCommandes`, `aPreparer` (dues et ouvertes) et
`aVenir` (prises pour plus tard).

`indispo` est vrai quand le panel n'a pas répondu : le split retombe sur la
caisse seule, le dashboard garde alors la carte « Comptoir et clients pro ».
Le réseau rend `magasins[]` (le même bloc sans `serie`, plus `shop`, `nom`)
et `reseau` (comptoir, cc, liv, webshop, total, part, `livrent` et `vendent`
= combien de magasins livrent, vendent en ligne).

`encaissee` (06/11/2026) : la commande porte un ticket caisse (`id_transaction`). La ligne « Commandes du jour » de
l'onglet Opérationnel en compte les commandes à vérifier : une précommande au comptoir remise sans ticket, une commande
pas remise dont l'heure de retrait est passée.

**Le ruban des canaux (18/11/2026, maquette C de `panel/docs/maquettes/comptoir-webshop`).** Un magasin, la journée, rend
deux choses de plus :

    liste[]: { …, differe, pro }          pro : la commande d'un client des tickets pro du jour, ou réglée en différé
    j7:      { date, liste: [ { heure, canal, montant, statut, encaissee, pro } ] }   le même jour la semaine d'avant

`pro` se lit sans appel de plus : un client des tickets pro gravés du jour, à TVA valide (`vpLu`, comme le CA pro du
Résultat du jour), ou une commande rapprochée d'un ticket différé (`coDifferesDuReleve`). `j7.liste` porte les
commandes du jour J−7, déjà lues avec les 14 jours ; rien de nominatif.

Le dashboard en tire, sous la jauge du comptoir (`opRuban`), trois colonnes face à J−7 à la même heure :
- **les commandes** prises au comptoir ;
- **le webshop** : click & collect et livraison, encaissés ou payés en ligne ;
- **la vente directe** : la valeur de la jauge moins les commandes encaissées en caisse.

Les règles du calcul :
- une commande compte quand elle est vendue, c'est-à-dire encaissée ou remise ;
- une commande `pro` reste à la jauge B2B ;
- aujourd'hui comme à J−7, ne comptent que les commandes dont l'heure de retrait est passée à l'heure de la jauge ;
  celles d'après se disent « à venir » sous leur colonne (21/11/2026) ;
- la vente directe retire de la jauge les commandes **payées dans la caisse du jour** (`caisseCmd`, hors `pro`), à
  l'heure de leur ticket, celles qui se retirent un autre jour comprises. Une commande payée d'avance (en ligne, au
  comptoir la veille) n'est plus retirée de la caisse de son retrait, qui ne la contient pas.

Le 21/11/2026 à Halle, samedi à 07:59 : la jauge du comptoir faisait 332 € ; une précommande de 8,30 € et quatre
click & collect (335,40 €, à retirer de 09:30 à 16:30), tous payés les jours d'avant, en étaient retirés : « Comptoir
0 € · 0,0 % », − 100 % face à samedi dernier. Avec `caisseCmd` : comptoir 332 €, − 20,2 % ; webshop « 4 à venir ».

`caisseCmd` vaut `null` quand les tickets du jour ne se lisent pas : le dashboard retire alors les commandes vendues et
encaissées dont le retrait est passé, la règle d'avant.

Tests : `php bin/tests_canaux.php`.

### `GET /exploitation/commandes/detail` — la feuille « Commandes du jour » : comptoir, webshop, rapprochées de la caisse (06/11/2026)

    ?shop=4&date=2026-11-06

Demande de Sam (06/11/2026, maquette `panel/docs/maquettes/b2b-commandes-mobile`, écran 3) : vérifier le CA en commandes, le
détail en modale, comptoir et webshop. Les commandes dont le retrait (ou la livraison) tombe ce jour-là
(`coCommandes`, la lecture gardée dix minutes), chacune rangée par ce qu'elle apporte au CA du jour :

| `etat` | | |
|---|---|---|
| `caisse` | encaissée en caisse ce jour-là | ticket du jour : déjà dans les tickets |
| `differe` | réglée en paiement différé (09/11/2026) | le ticket différé du même client ce jour-là : dans les tickets, facturée plus tard |
| `avant` | encaissée en caisse un autre jour | payée à la commande : dans le CA de ce jour-là |
| `ligne` | webshop remise ou livrée sans ticket caisse | payée en ligne : s'ajoute aux tickets (la règle de `/canaux`) |
| `attente` | pas remise, l'heure de retrait passée | pas retirée, pas encaissée |
| `avenir` | pas remise, l'heure de retrait à venir | |
| `sans` | précommande au comptoir remise au panel sans ticket caisse | à vérifier |

Le panel ne joint aucun article aux commandes : ils se lisent dans le ticket qui l'encaisse
(`/transactions/{id_transaction}?include=products`, en parallèle), qui donne aussi le jour et l'heure de l'encaissement.
Pour une commande `sans`, le ticket du jour sans commande, du même montant, le plus proche de l'heure de retrait (une
heure au plus) est proposé (`candidat`) : la même vente, encaissée sans lien ? Rien de nominatif ne sort.

    { shop, date, maintenant: "18:38" | null,
      commandes: [ { heure, canal: compt|cc|liv, statut, montant, etat, articles, ticket: { date, heure, differe? } | null,
                     lignes: [ { nom, cat, q, pu, total } ] | null, candidat?: { heure, montant }, montantCaisse? } ],
      total: { n, ca }, comptoir: { n, ca }, webshop: { n, ca, cc: { n, ca }, liv: { n, ca } },
      etats: { caisse|differe|avant|ligne|attente|avenir|sans: { n, ca } },
      dansCa,        caisse + differe + ligne : ce que les commandes apportent au CA du jour
      caisseJour,    les tickets du jour (heures gravées), null s'ils ne sont pas lus
      lus }          commandes dont le ticket a été lu
    { shop, date, indispo: true, motif }   le panel ne rend pas les commandes

**Le paiement différé (09/11/2026, Natan à Halle : « la commande en paiement différé reste en pas retiré »).** Un
client pro emporte sa commande, la caisse fait un ticket en paiement différé (`deferral_payment`) qu'une facture réglera
plus tard ; le panel ne pose pas ce ticket sur la commande (`id_transaction` vide, statut inchangé) : elle restait
`attente`. Une commande du jour sans ticket lié (`attente`, `avenir`, `sans`) dont le client est connu (`id_client`)
se rapproche d'un ticket différé du jour sans commande (`coApparierDifferes`) : le même bon de commande (`po_hash`)
d'abord quand les deux le portent, sinon le même client, le ticket le plus proche de l'heure de retrait ; un ticket ne
règle qu'une commande. Elle passe `differe`, ses articles se lisent dans le ticket, et `montantCaisse` dit le montant
du ticket quand il diffère de la commande : le ticket différé est en caisse **sans** la remise personnelle du client,
que le panel déduit à la facture (`generate-deferral`, `include_personal_discount`). La commande garde son montant.
Un ticket pro réglé au comptoir ne règle pas une commande non liée. `coCommandes` garde pour cela `cli` (`id_client`)
et `po` (`po_hash`) ; sa clé de mémo devient `coCmd3:`. La ligne « Commandes du jour » de l'onglet Opérationnel
(`/exploitation/canaux`, `liste[].differe`) fait le même rapprochement sur le relevé pro gravé du jour (sans appel) :
une commande réglée en différé n'est plus « à vérifier », ni « à préparer ».

### `/dashboard/commandes/*` — la page Commandes : webshop, comptoir, bureau, liées aux tournées (24/11/2026)

La page Commandes du dashboard (La journée › Commandes, `commandes.js`, maquettes `panel/docs/maquettes/commandes-tournees/`,
A et B retenues sur un interrupteur abricot). Serveur : `panel/src/commandes_tournees.php`. Ouvert à une session de magasin
(`/dashboard`), pour son magasin ; le `shop` de la requête et du corps est vérifié.

    GET    /dashboard/commandes/jour?shop=&date=       la journée (défaut : aujourd'hui)
    GET    /dashboard/commandes/periode?shop=&du=&au=  la semaine ou le mois (31 jours au plus), face à la période d'avant
    GET    /dashboard/commandes/tfb?shop=&date=        les tournées, le hub et la préparation de TF Buddy, résumés (lecture, diagnostic)
    POST   /dashboard/commandes/affecter               {shop, commande, date, tournee: id | 0 (aucune tournée), site?}  → TF Buddy (`delivery-assignments`)

Retirées le 03/12/2026 (les tournées sont celles de TF Buddy, rail › Livraison) : `GET …/bureaux`, `POST|PUT|DELETE
…/tournees`, `POST …/tournees/bureaux`.

**Les commandes** se lisent au panel à chaque appel (`/shops/{id}/client-orders?date_from=&date_to=`, le jour et le
lendemain), sans être gardées : elles portent le nom du client (la société d'un client pro ; pour un particulier, le
prénom et l'initiale du nom). Canal : **bureau** si `office_offer_id` ou `id_client_department` est posé, ou si
`fulfilment_mode` dit `office` ; **webshop** si `is_webshop` ; sinon **comptoir**. Une commande annulée
(`non_collection_id_reason`) ne compte pas. État : `fait` (remise ou livrée : `issuing_timestamp`, `picked_up`, ou
encaissée en caisse et l'heure passée), `prete` (`completed`), `prep` (`in_production`), `nonretiree` (`unpicked`), sinon
`afaire` ; l'heure de la remise ne se montre que si le panel l'a notée à ± 90 min de l'heure prévue. Paiement :
`caisse` (encaissée), `enligne` (`payment_status` paid), `facture` (client à paiement différé, « Sur facture · 14 j »),
`attente`, `aencaisser`.

**Les tournées** sont celles de TF Buddy depuis le 03/12/2026 (Sam : « lire TF Buddy » ; avant : `panel_tournee*` au
cockpit, tables restées en base, ni lues ni écrites). Elles se lisent le jour regardé (`delivery-routes?date=` et
`delivery-hub`, par `livTourneesPourCommandes` de `panel/src/livraison.php`) : une tournée inactive ou fermée ce jour-là
n'y est pas ; ses arrêts sont ses sites dans l'ordre, chacun avec ses bureaux (ou le site seul s'il n'en a pas) ; son
retour : la fin du créneau du jour + 30 min, sinon le départ + 2 h. Une commande est dans une tournée quand TF Buddy l'y
a mise (`assignments`, `mode: "manuel"`) ; sinon elle va d'elle-même dans la tournée de son bureau qui roule ce
jour-là et dont la fenêtre (départ − 60 min → retour + 30 min) couvre son heure (`mode: "auto"`), et une commande que
TF Buddy compte à livrer sans tournée est « à placer » (`sansTournee`). `source: "tfbuddy"`, `tfb: {ok, refus, motif}`
dit si les tournées ont pu se lire (sans elles, les commandes restent, sans tournée).

La journée :

    { shop, panel (les commandes du panel ont-elles été lues), motif, coupure: "16:00", date, maintenant (HH:MM, aujourd'hui seulement),
      commandes: [ { id, jour, heure, canal: webshop|comptoir|bureau, livraison (le panel dit « livrée »),
                     client: {id, nom, pro}, note, montant, statut, fait (HH:MM | null), paiement: {code, lib},
                     tournee (id | null), mode: auto|manuel|hors|null, arret (n | null), sansTournee } ],
      tournees: [ { id, nom, depart, retour, livreur, vehicule, jours, etat: terminee|route|prep|afaire|vide,
                    commandes: [id…] (dans l'ordre des arrêts), bureaux: [{client, nom, consigne, commande: id | null}],
                    sansCommande, total: {n, ca} } ],   les tournées qui roulent ce jour
      totaux: { total, webshop, comptoir, bureau, livrer, retirer: {n, ca}, aPreparer, sansTournee },
      demain: { date, coupure, ouvert (avant 16:00), commandes: {n, ca}, tournees: [{id, nom, depart, bureaux: [{client, nom, commande: bool}]}] } | null,
      toutes: [ les tournées du magasin, avec leurs bureaux ] }

La semaine et le mois (24/11/2026, « faire une vue semaine et mois (en plus) ») : les commandes de la période et de la
période d'avant (la même longueur, juste avant) en une lecture du panel ; chaque jour se range comme la journée (les
tournées qui roulent ce jour-là, le choix du magasin, la fenêtre de la tournée).

    { shop, panel, motif, du, au, aujourdhui,
      jours:    [ { date, total, webshop, comptoir, bureau, livrer, retirer: {n, ca}, sansTournee } ],
      totaux:   { total, webshop, comptoir, bureau, livrer, retirer: {n, ca}, sansTournee },
      avant:    { du, total, webshop, comptoir, bureau: {n, ca} },   la période d'avant
      tournees: [ { id, nom, depart, retour, livreur, vehicule, jours, bureaux (leur nombre), roule (jours roulés),
                    parJour: { date: {n, ca, servis (bureaux servis)} } (les jours où elle roule), total: {n, ca} } ],
      bureaux:  [ { client, nom, tournees: [id…], parJour: { date: {n, ca} }, total: {n, ca}, dernier } ],   les bureaux des
                tournées et les clients qui commandent par le canal bureau, le plus gros d'abord ; un bureau sans commande reste, à 0
      toutes:   [ les tournées du magasin, avec leurs bureaux ] }

Tests : `php panel/bin/tests_commandes.php`.

### `/dashboard/livraison/*` — Livraison : tournées, sites de livraison, bureaux, clients des bureaux (03/12/2026)

Le groupe Livraison du rail, sous La journée (`livraison.js`, maquette `panel/docs/maquettes/rail-livraison/`, validée le
03/12/2026) : les quatre onglets de la page Tournées du panel TF Buddy. Serveur : `panel/src/livraison.php`. Ouvert à une
session de magasin, pour son magasin. Tout se lit et s'écrit dans TF Buddy (`/panel/shops/{s}/franchise/…`, le compte du
magasin d'abord, comme Clients) ; rien n'est gardé au cockpit. Les champs des lignes, que le swagger laisse libres, sont
ceux du panel TF Buddy (dépôt ThaiZu/tfb-panel : `delivery-hub.js`, `delivery-route-builder.js`).

    GET  /dashboard/livraison?shop=&date=              les quatre pages (`delivery-routes?date=`, puis `delivery-hub`)
    POST /dashboard/livraison/site-tournee             {shop, date, site, tournee (0 : aucune)}       → `delivery-routes/wizard` (`move_from_route_id`)
    POST /dashboard/livraison/bureau-site              {shop, bureau, site (0 : détaché)}             → `delivery-hub/office-site`
    POST /dashboard/livraison/tournee                  {shop, date, id, tournee: {…}, horaires?: […]} → `wizard` (arrêts gardés), `schedule-save`, `schedule-delete`
    POST /dashboard/livraison/tournee-effacer          {shop, date, id}                               → `delivery-routes/delete`
    POST /dashboard/livraison/itineraire               {shop, date, tournee}                          → `delivery-routes/preview` (avec ses horaires)
    POST /dashboard/livraison/fermeture                {shop, id?, date, tournee?, type, raison}      → `delivery-hub/closure-save`
    POST /dashboard/livraison/fermeture-effacer        {shop, id}                                     → `delivery-hub/closure-delete`
    POST /dashboard/livraison/site                     {shop, date, id?, nom, adresse, cp, ville, acces, placeId, lat, lng, bureau?, tournee?}
                                                       → `delivery-sites/save` ; un nouveau site avec `tournee` : `delivery-routes/wizard` seul
    POST /dashboard/livraison/site-effacer             {shop, date, id}                               → `delivery-sites/delete`
    POST /dashboard/livraison/membre                   {shop, client, champs: {name, surname, email, phone, …}} → `delivery-hub/member-save`
    POST /dashboard/livraison/membre-statut            {shop, client, bloque?, b2b?}                  → `delivery-hub/member-status`
    POST /dashboard/livraison/membre-bureau            {shop, client, bureau, departement?, retirer?} → `delivery-hub/membership`
    POST /dashboard/livraison/membre-livraison         {shop, client, actif, lien?}                   → `delivery-hub/office-delivery`
    POST /dashboard/livraison/affecter                 {shop, commande, tournee (0 : aucune), date, site?} → `delivery-assignments`

La lecture :

    { ok, compte, date, depot,
      tournees: [ { id, version, nom, court, couleur, actif, depart, jours: [1…7], vehicule, livreur, retour, maxCommandes, maxBureaux,
                    coutFixe, coutKm, codes, depot, sites: [id…] (l'ordre des arrêts), horaires: [{id, tournee, jour, de, a, limite, avant, max}],
                    ferme, roule (ce jour-là), commandes (affectées ce jour-là), max (du jour) } ],
      sites:    [ { id, version, nom, adresse, cp, ville, acces (min), actif, bureaux: [id…], lat, lng } ],
      bureaux:  [ { id, nom, societe, statut, ville, cp, tva, site, lien (office_site), liens: [{id, site, actif}], personnes } ],
      membres:  [ { id (client), prenom, nom, email, tel, societe, tva, rue, num, cp, ville, bureaux: [{bureau, dep}], livre, bloque, b2b, actif,
                    commandes, total, derniere } ],
      departements: [{id, nom, bureau}], fermetures: [{id, tournee | null (toutes), date, type, raison}],
      affectations: [{id, commande, tournee, site, retrait, perime}], commandes: [{id, client, retrait, bureau, sites, candidats}],
      clients: [{id, nom, email, tel}] (pour « Ajouter une personne »), hub: {ok, motif} }

Sans le hub (`hub.ok` faux : TF Buddy ne l'a pas ouvert, `DELIVERY_HUB_MIGRATION_REQUIRED`), les tournées et les sites
restent, sans horaires, fermetures ni personnes ; « Modifier » n'envoie alors pas d'horaires (rien ne s'efface). Chaque
écriture relit d'abord ce qu'elle change (la version que TF Buddy exige, l'ordre des arrêts) : l'écran n'envoie que des
numéros. Une version dépassée ou une limite franchie : 409, `{error, relire: true}`, la page se relit. Un refus de droit :
celui de Clients (`pclRefusDit`). **Un nouveau site dans sa tournée** (03/12/2026, maquette
`panel/docs/maquettes/livraison-assistants/` validée : « 1 cacher les inactives, 2 dernier arrêt ») : `site` sans `id`,
avec `tournee` (une tournée active), part en un seul `delivery-routes/wizard` : la tournée (son `id`, sa `version`), ses
arrêts relus dans l'ordre, et le nouveau site en dernier, sans `id` (le swagger décrit les arrêts avec les champs de
`delivery-sites/save` ; un arrêt sans `id` est un site créé). Si TF Buddy refuse, rien n'est créé. Une tournée absente
ou inactive, ou un arrêt qu'on ne relit pas (le `wizard` remplace tous les arrêts) : 409, `{error, relire: true}`, rien
n'est envoyé. Réponse : `{ok, tournee (son nom), rang (la place du site)}`. Sans `tournee`, `delivery-sites/save` comme
avant (ce point de TF Buddy n'a pas de champ tournée). « Nouvelle tournée » est l'assistant de « Créer une tournée »
(`POST /dashboard/clients/tournees`), ouvert sans bureau en cours ; « Ajouter un bureau » et la fiche d'un bureau, ceux de
Clients (`/dashboard/clients/bureaux*`). Tests : `php panel/bin/tests_livraison.php`.

### `/dashboard/clients/*` — Vendre › Clients : particuliers, entreprises B2B, bureaux, analyse B2B (25/11/2026)

Depuis le 03/12/2026, l'onglet Bureaux est dans le rail, Livraison › Bureaux ; ses routes (`/dashboard/clients/bureaux*`) ne changent pas.

Le module « Klienci » du panel TF Buddy dans le dashboard (`clients.js`, maquettes `panel/docs/maquettes/clients-panel/`).
Serveur : `panel/src/clients_panel.php`. Ouvert à une session de magasin (`/dashboard`), pour son magasin ; le `shop`
de la requête et du corps est vérifié. Tout se lit et s'écrit dans TF Buddy par trois comptes : le compte TF Buddy du magasin s'il est connecté (`/dashboard/tfb/*`,
en-tête `X-TFB-Jeton`), le consultant (PanelApi), l'admin (ErpApi), chacun essayé quand le précédent est refusé (401,
403, 404 d'un magasin non couvert) ; rien n'est
gardé, sauf la liste des clients d'un magasin un quart d'heure (`pclClients:{shop}:{b2b|b2c}`) et les mois clos du
relevé des tickets pro (`pclMois:{shop}:{AAAA-MM}`). Les champs secrets d'une réponse (mot de passe, hachage, jeton, PIN,
IBAN…) ne sortent jamais.

    GET  /dashboard/clients/particuliers?shop=&q=&filtre=remise&frais=1   {total, trouves, clients: [{id, nom, tel (en partie), email (bool), ville, cp, remise, cree}] (50 au plus), avecRemise, lu}
    GET  /dashboard/clients/entreprises?shop=&frais=1                     {source: panel|base, entreprises: [{id, nom, tva, ville, email, tel, score, type, mode, n12, ca12, panier,
                                                                          dernier, premier, cycle, recurrence, differe, credit: {actif, limite, utilise, pct, alerte} | null, manques: [nom|adresse|tva|contact]}],
                                                                          total, incompletes, panel (le refus, si source = base), releve: {jours, lus, texte}}
    GET  /dashboard/clients/fiche?shop=&id=                               {client (les champs de la fiche, sans secret), b2b, manques, profil: {score, type, mode, creditActif, creditLimite, statut, depuis},
                                                                          factures: {n, impayees, impaye, liste}, credit, commandes | null, releve: {ca, n, premier, dernier, cycle}}   404 : pas un client du magasin
    POST /dashboard/clients/client {shop, action, id?, entreprise?, champs}
         creer      particulier : surname et phone obligatoires (name, email, street, street_number, zip, city, comment)   → POST /shops/{s}/clients
                    entreprise (entreprise: true) : tax_number (BE0123456789) ; TF Buddy complète par VIES et rattache au magasin
         modifier   PATCH /clients/{id} (name, surname, company_name, tax_number, adresse, phone, email, comment, peppol_identifier)
         profil     PATCH /shops/{s}/clients/{id} {score A–D, type standard|vip|restaurant|hotel|wholesale|other, mode delivery|pickup|both, creditActif, creditLimite}
         entreprise le geste du panel : PATCH /clients/{id} {is_b2b: 1, name: null, surname: null, tax_number, company_name, can_deferral, payment_terms, personal_discount_percent}
         supprimer  DELETE /clients/{id} — seulement un client né dans ce magasin (id_main_shop), 409 sinon
    POST /dashboard/clients/tva {shop, tva}                                {trouve, source, existe, rattache, societe}   (POST /shops/{s}/clients/vat-lookup, puis POST /vies/lookup)
    GET  /dashboard/clients/analyse?shop=&annee=&mois=                     {source: panel|releve|null, kpi: {ventes, tickets, panier, clients, part, factures: {v, mom, yoy}}, graphique: [{mois, ventes: [année, année−1], tickets, clients, part}],
                                                                          ca, memesJours, couverture, panel (le refus), texte}
    GET  /dashboard/clients/bureaux?shop=&chemin=[&query=…]                {ok, data} | {ok: false, refus, motif, texte}   relais de /panel/shops/{s}/offices{chemin}
    POST /dashboard/clients/bureaux {shop, methode, chemin, corps}         écriture des bureaux (onboard, sites, delivery-settings, members/invite, invite…)
    POST /dashboard/clients/bureaux/pdf {shop, bureau, type: poster|cards|brochure, corps}   le PDF que TF Buddy rend, tel quel

Avant toute écriture sur un client, le module relit `/shops/{s}/clients/{id}` : un client d'un autre magasin répond 404.
Les chemins des bureaux suivent la liste blanche du panel (`OfficeService::read` / `write`) ; tout autre chemin : 400.

**L'accès** (mesuré le 24/11/2026) : les routes `/shops/{s}/clients…`, `/clients/{id}` et `/vies/lookup` répondent
aux comptes du cockpit ; celles sous `/panel/shops/{s}/…` (`b2b/clients`, `b2b/dashboard`, `offices…`) les refusent (404
`ORDER_NOT_FOUND`). Le module les tente à chaque lecture ; refusées : les entreprises viennent de
`/shops/{s}/clients?type=b2b`, avec la fréquence, le CA et le cycle sur 12 mois lus dans le relevé des tickets pro
(`consultant/src/ventes_pro.php`, pro = fiche avec une TVA valide) ; le score, le type, le mode et le crédit viennent
de la fiche (`/shops/{s}/clients/{id}` → `profile`), le crédit utilisé des factures impayées ; l'analyse B2B est
calculée sur le même relevé : un mois en cours se compare aux mêmes jours du mois d'avant et de l'an dernier. Les
bureaux n'ont pas de repli : l'écran dit ce qui manque. Demande à TF Buddy : R1 de
`panel/docs/livreur/CAHIER_DES_CHARGES_TFBUDDY.md`.

### `/dashboard/tfb/*` — le compte TF Buddy du magasin : téléphone, PIN, code SMS (25/11/2026)

Sam : « all should work either with admin, consultant or shop token ». Les routes du panel sous `/panel/shops/{s}/…`
(entreprises B2B, bureaux, analyse B2B, livraisons) ne répondent qu'à un employé du magasin connecté. Le dashboard ouvre
cette connexion, celle du panel (`panel/src/tfb_magasin.php`, écran `tfb-magasin.js`) ; la session (12 h) reste dans le
navigateur, le cockpit ne garde ni le PIN ni les jetons et ne les journalise pas (le Journal note seulement la connexion réussie, « connexion au panel TF Buddy depuis le dashboard »).

    POST /dashboard/tfb/connexion   {shop, phone, pin}            → {etape: "sms", challenge, texte} | {etape: "ok", jetons}   (POST /panel/auth/login)
    POST /dashboard/tfb/confirmer   {shop, challenge, code}       → {ok, jetons: {acces, renouvellement, expireAcces, expireSession}}   (POST /panel/auth/confirm)
    POST /dashboard/tfb/sms         {shop, challenge}             → {ok}   (POST /panel/auth/resend)
    POST /dashboard/tfb/renouveler  {shop, renouvellement}        → {ok, jetons} | 401 {error, expire}   (POST /panel/auth/refresh)
    POST /dashboard/tfb/deconnexion {shop, renouvellement}        → {ok}   (POST /panel/auth/logout)
    GET  /dashboard/tfb/etat?shop=                                → {recu, par: entete|cookie|null, entete, cookie, expire, tfbuddy: {code, erreur}}
                                                                    le contrôle d'après connexion : le jeton arrive-t-il, TF Buddy l'accepte-t-il (liste des bureaux) ?

Le jeton d'accès part dans l'en-tête **`X-TFB-Jeton`**, doublé d'un cookie court `tfb_jeton_{shop}` (5 min, SameSite=Strict,
Secure ; 26/11/2026 : le jeton n'arrivait pas au serveur après la connexion), des appels de Clients (`/dashboard/clients/*`) et de Commandes
(`/dashboard/commandes/*`) ; le navigateur le renouvelle 45 s avant son échéance (un seul renouvellement à la fois : TF
Buddy fait tourner le jeton de renouvellement). Le serveur l'impose à PanelApi le temps d'un appel
(`PanelApi::$jetonImpose`). L'ordre des comptes : pour une route `/panel/…`, le magasin, puis le consultant, puis
l'admin ; pour les autres, le consultant, l'admin, puis le magasin. Un jeton du magasin refusé en 401 : la réponse porte
`magasinExpire: true`, le navigateur oublie la session et propose de se reconnecter.

**Les refus de connexion** (25/11/2026) : les limites sont celles de TF Buddy, le cockpit n'ajoute aucune pause. Un refus rend
`{error, code}` (le message lisible, avec le code de TF Buddy entre parenthèses, et ce code seul) : `PANEL_AUTH_LIMIT` (429, trop
d'essais pour ce téléphone ou depuis l'adresse du serveur du cockpit, la même pour tous les magasins), `PANEL_AUTH_RESEND_WAIT`
(60 s entre deux SMS ; `connexion` rend alors `attente: true`), `PANEL_CODE_INVALID` (code incorrect, expiré ou déjà utilisé :
5 minutes, 5 essais), `PANEL_INVALID_CREDENTIALS` (téléphone ou PIN incorrect, ou accès inactif), `PANEL_AUTH_INPUT` (téléphone
au format international), `PANEL_SMS_UNAVAILABLE`, `PANEL_AUTH_UNAVAILABLE`. Le navigateur garde le code SMS en cours 5 minutes
dans l'onglet (`sessionStorage`, `tfb-challenge:{shop}`) : rouvrir la fenêtre, ou redonner le même téléphone après
`attente`, reprend sa saisie au lieu de renvoyer un SMS ; « renvoyer le code » attend la fin d'un compte à rebours de 60 s.

### `/dashboard/bureaux-dev*` et `/bureau-questionnaire/{jeton}` — les bureaux en développement, le questionnaire du magasin (26/11/2026)

Sam : « relier directement une nouvelle personne et un nouveau bureau (development) ou par après je peux valider le
bureau », puis « fais aussi un questionnaire directement (1 par magasin) qui crée directement aussi un voucher »
(`panel/src/bureaux_dev.php`, Clients › Bureaux, page publique `panel/public/bureau/`). Une demande naît du questionnaire
public ou du dashboard et crée tout de suite dans TF Buddy, avec les comptes du cockpit : la personne (client du
magasin), la société si un numéro de TVA est donné (client B2B), le bon de bienvenue si le magasin en a choisi un (le code
commun de la campagne, ou un code personnel d'une utilisation au nom de la personne). Le bureau ne se crée qu'à la
validation, avec le compte TF Buddy du magasin (les routes `/panel/shops/{s}/offices` n'ouvrent qu'à lui) ; il lui faut
une société B2B, donc un numéro de TVA.

    GET  /bureau-questionnaire/{jeton}       PUBLIC (avant la garde) → {magasin, titre, message, bon: texte | null} | 404
    POST /bureau-questionnaire/{jeton}       PUBLIC {prenom, nom, email, tel, societe, tva?, adresse, cp, ville, personnes?, jours?, remarque?, accord, site_web (piège)}
                                             → {ok, magasin, bon: {code, texte} | null} | 422 {error, manque} | 429 (5 réponses / heure / appareil)
    GET|POST /bureau-questionnaire/m/{shop}  PUBLIC, le lien court « …/bureau/?m=2 » (26/11/2026, « Use please id shop and no slug ») : le numéro
                                             d'un magasin ouvert du réseau (2 : Corbais) ; le même questionnaire (créé ouvert s'il n'existait pas),
                                             fermé avec lui ; il se devine, d'où au plus 40 réponses par jour et par magasin (pour les deux liens)
    POST …/{jeton}/tva, …/m/{shop}/tva       PUBLIC {tva} → {tva, verifiee, valide, societe, rue, numero, cp, ville} (VIES ; 20 par heure et par appareil ;
                                             rien d'autre ne sort : ni si la société est cliente, ni ses contacts)
    GET  /dashboard/bureaux-dev?shop=        → {demandes: [{id, source, statut: a_valider|cree|refuse|hors_zone|reprise, personne, donnees, clientId, societeId, bon, erreurs, officeId, le}],
                                                questionnaire: {jeton, actif, promo, titre, message}, promos: [{id, nom}], lienCourt: "2"}
    POST /dashboard/bureaux-dev              {shop, donnees, bon}   une demande saisie au dashboard (l'accord n'y est pas demandé) ; sans
                                             appelant d'écran depuis le 27/11/2026 (le bouton « Nouveau bureau en développement » est retiré)
    POST /dashboard/bureaux-dev/questionnaire {shop, actif, promo, titre, message, regenerer}   (regenerer : un nouveau jeton, l'ancien lien meurt)
    POST /dashboard/bureaux-dev/valider      {shop, id, statut: active|pending, nom, tva, route_id}
                                             → {ok, officeId} | 422 (TVA manquante) | 409 (déjà traitée) | refus du compte du magasin
    POST /dashboard/bureaux-dev/refuser      {shop, id}

**Les demandes hors zone** (27/11/2026, Sam : « la base sont les tournées webshop, et toutes les delivery interest vers TF
Buddy » ; « il faut une copie de toutes les demandes sur le cockpit (développement bureau) »). La demande « Ma zone n'est
pas dans la liste » des deux pages Livraison au bureau (landing atelierby.be, landing du webshop) part dans TF Buddy
(`POST /webshop/shops/{n}/delivery-interest {request_key, postalCode, city, company, headcount, email}`) ; le cockpit en
garde une copie dans `panel_bureau_dev` (source et statut `hors_zone`, traitée dès l'arrivée : effacée après 90 jours), au
magasin que le visiteur a choisi (la boutique la plus proche, calculée sur la page). Deux actions par demande (27/11/2026,
Sam : « deux actions, Créer le bureau et la poubelle », puis « la création du bureau doit être cet assistant : Ajouter un
bureau ») : « Créer le bureau » ouvre l'assistant « Ajouter un bureau » (sept étapes) pré-rempli (nom du bureau = société,
segment Entreprise, e-mail du responsable, code postal et commune du site ; la société choisie si elle est déjà cliente,
sinon « Ajouter la société » à l'étape 1) ; le bureau créé, la demande hors zone passe au statut `reprise` (`office_id`)
et quitte la liste (« Ouvrir le bureau »). La poubelle efface la copie.

    POST /bureau-hors-zone                   PUBLIC {shop, cp*, commune, societe, effectif, email*, origine: landing|webshop, distance (km),
                                             tfbuddy: ok|refus (webshop), request_key ([A-Za-z0-9]{8,64}), langue, site_web (piège)}
                                             → {ok, saved: true, magasin, shop, tfbuddy: ok|refus} | 422 {error, manque} | 429 (5 / heure / appareil,
                                             60 / jour / magasin). landing : le cockpit garde la copie puis transmet à TF Buddy ; webshop : la page a
                                             déjà envoyé à TF Buddy et poste la copie en text/plain (navigator.sendBeacon, sans lire la réponse).
                                             Le même request_key dans la journée met à jour la même copie.
    POST /dashboard/bureaux-dev/renvoyer     {shop, id}   une copie que TF Buddy n'a pas prise, renvoyée (même request_key) → {ok, tfbuddy} | 502
    POST /dashboard/bureaux-dev/reprendre    {shop, id, office_id}   le bureau créé par l'assistant : la demande hors zone ouverte passe
                                             « reprise » → {ok, officeId} | 422 (office_id manquant) | 404 (pas ouverte, ou d'un autre magasin)
    POST /dashboard/bureaux-dev/effacer      {shop, id}   la poubelle : la copie effacée du cockpit (l'original reste dans TF Buddy) → {ok} | 404
                                             (une ligne qui n'est pas une demande hors zone de ce magasin)
    GET  /dashboard/bureaux-dev/tournees?shop= → {ok, tournees: [{id, nom, zone, principale, detail, jours[1–7], de, a, limite, preavis, creneaux[]}]}
                                             les tournées que le webshop publie (GET /webshop/shops/{n}/delivery-zones et /{id}) : « Ce que voient
                                             vos clients » dans Clients › Bureaux

**Les SMS des formulaires bureaux** (28/11/2026, Sam : « un SMS envoyé lors d'un formulaire envoyé, au GSM du franchisé et
au mien » ; « paramètre dans consultant BO, rail dashboard ») : chaque nouvelle inscription par le formulaire en six étapes
et chaque nouvelle demande hors zone (pas un nouvel essai) envoie un SMS au GSM du franchisé (réglage du magasin, au
dashboard) et au siège : les destinataires de « SMS au bureau » du cockpit (Demandes des franchisés), quand ce réglage est
allumé (Sam : « A ») — le cockpit est en accès ouvert, aucun numéro du siège n'est lu ni réglé depuis le dashboard. Un SMS
(alphabet des SMS, 160 caractères) : `{magasin} : nouvelle inscription bureau | demande hors zone - {société}, {cp commune},
{n} pers. Dashboard > Clients > Bureaux`, sans e-mail, lien ni numéro (même tapés dans ces champs). Au plus 10 formulaires
notifiés par jour et par magasin ; l'envoi part après la réponse, par le fournisseur en place (`smsPartir` : SMSAPI, sinon
Twilio ; sans fournisseur, rien ne part ni ne se note) — `panel/src/sms_formulaires.php`. Le réglage : dashboard › Paramètres
› Alertes SMS.

    GET  /dashboard/sms-formulaires?shop=    → {fournisseur, magasin: {actif, numero}, siege: {actif}, aujourdhui, max: 10}
    POST /dashboard/sms-formulaires          {shop, actif, numero} → l'état | 422 (numéro invalide) | 403 (un champ `siege` :
                                             les numéros du siège se règlent au cockpit) ; le numéro gardé au format +32…
    POST /dashboard/sms-formulaires/essai    {shop} → {ok, envoyes, echecs, plafond} | 422 (sans fournisseur en place, sans numéro) | 429

**Le formulaire en six étapes** (26/11/2026, Sam : « faire le formulaire et le générateur de lien par shop dans l'onglet
bureau » ; maquette `panel/docs/maquettes/bureau-formulaire/`). Le corps public : `prenom, nom, fonction, tel, langue (fr|nl|en),
email, tva, pays, societe, secteur (corporate|retail|horeca|event), bureau, emailFact, factRue, factNum, factBoite, factCp,
factVille, bonCommande, paiement (company|person), logo (data-URL png|jpeg|webp ≤ 300 000 car.), adresse, cp, ville, batiment,
etage, personnes, remarque, jours[], de, a, remise (qr|signature|dropoff), services[], collegues[{nom, email}] (30 au plus),
accord*, recontact, nouvelles, site_web (piège)`. **Aucun mot de passe** (le cockpit est servi en http) : le serveur crée le
compte webshop (`POST /clients/auth/register`, route publique de TF Buddy, `id_main_shop` = le magasin) avec un mot de passe
jetable tiré sur place, ouvre une fois la session (`/clients/auth/login`, le `client_id` du jeton), puis demande à TF Buddy
l'e-mail qui fait choisir le sien (`/clients/auth/password/reset/request`, lien d'une heure). Un e-mail ou un téléphone déjà
connu (409) : le compte existe, la personne est cherchée parmi les clients du magasin. Si un bureau ACTIF a déjà cette TVA
dans ce magasin, la personne le rejoint aussitôt avec sa session (`POST /webshop/offices/search`, puis `/{id}/join`) : la
demande passe `rejoint`, sans validation. Réponse : `{ok, magasin, bon, compte: cree|existant|null, rejoint: nom du bureau|null, bureau}`.

**Le générateur de liens** (Clients › Bureaux, en tête de « Bureaux en développement ») : le lien `…/bureau/?m={shop}` du
magasin, son QR (téléchargé en PNG de 1024 px), Copier, Ouvrir, Réglages et bon ; le siège (ou l'accès ouvert) choisit
n'importe quel magasin (`magasins: [{id, nom}]` dans la réponse de `GET /dashboard/bureaux-dev`).

Valider : la société si elle manque (celle que `vat-lookup` connaît déjà, sinon `POST /shops/{s}/clients {vat_number}`), puis `POST /panel/shops/{s}/offices/onboard`
(facturation, secteur, remise, créneau, jours, logo, contact, site avec bâtiment, étage et consignes, services, collègues invités : `send_membership`)
(`request_key` `bdv-{id}` : une validation rejouée ne crée pas un second bureau), le site (avec sa tournée), puis
`POST …/offices/{id}/members {client_id}` relie la personne. Tables `panel_bureau_questionnaire` (un par magasin, le jeton
de 32 caractères hexadécimaux) et `panel_bureau_dev` (les demandes ; effacées 90 jours après traitement ; l'adresse IP
n'y est qu'en empreinte). Tests : `php panel/bin/tests_bureaux_dev.php`.

### `GET /exploitation/canaux-mois` — chaque canal mois par mois, et le cumul du mois face au mois d'avant (17/10/2026)

`?shop=4&mois=2026-10&n=6` (`n` de 2 à 12, 6 par défaut ; un mois futur est ramené au mois en cours). Pour la carte
« Commandes et canaux » du dashboard magasin en vue Mois : quatre canaux (le comptoir hors clients pro, les clients
pro — B2B, le click & collect, la livraison), la courbe des six derniers mois de chacun, l'écart au mois d'avant aux
mêmes dates et, au clic sur un canal, son cumul du mois face au mois d'avant.

    { shop, mois, precedent: "2026-09", proDepuis: "2026-08-01", indispo, source,
      historique: [ { m: "2026-05", jours, enCours, joursLus, joursEcoules, comptoir, tickets, pro, proJours, ticketsPro,
                      cc, ccN, liv, livN, total } × n ],          // du plus ancien au mois choisi
      jours: { courant:   [ { j, lu, comptoir, tickets, pro, ticketsPro, cc, ccN, liv, livN } ],   // jusqu'à aujourd'hui
               precedent: [ … le mois d'avant entier … ] } }

- `comptoir` = la caisse moins les commandes webshop encaissées en caisse, **clients pro compris** (comme
  `/exploitation/canaux`) : le comptoir hors pro, c'est `comptoir − pro`.
- `pro` = les tickets des sociétés à TVA valide, gravés depuis `SV_DEBUT` (01/08/2026) ; `null` quand aucun jour du
  mois n'est gravé (avant août, notamment) — inconnu, pas zéro. `proJours` dit combien de jours sont gravés.
- Le mois choisi et celui d'avant se lisent jour par jour (la caisse heure par heure, gravée ; les tickets pro gravés,
  10 jours au plus relus au panel) ; les mois plus anciens prennent la caisse du mois (`statistics/sales/kpis`, gardée
  une fois le mois clos) et le pro des seuls jours déjà gravés. Une seule lecture des commandes du panel
  (`client-orders` depuis le premier mois, gardée dix minutes) ; une commande à venir ne compte pas.
- Au dashboard, le mois en cours se projette au rythme des jours lus (`valeur ÷ joursLus × jours` ; le webshop sur
  `joursEcoules`).

### `/exploitation/promos-magasin` — les promotions « X achetés + Y » du magasin, au panel (17/10/2026 ; panel seul depuis le 18/10/2026)

Pour l'onglet **Promotions** du dashboard magasin (sur ordinateur) : la liste des promotions qui touchent le magasin et
l'assistant en cinq étapes (Nom → Ce qu'on achète (X) → Ce qu'on reçoit (Y) → Période → Vérifier et
enregistrer), calqué sur le formulaire « Buy X Get Y » du panel. Les promotions du magasin **vivent au panel, et
seulement là** (18/10/2026) : une « Buy X Get Y » réservée à ce seul magasin (`SELECTED_SHOPS`, `shop_ids: [magasin]`),
active = en caisse, inactive = brouillon. Le cockpit n'en garde rien (ci-dessous, « L'écriture au panel »).

`GET /exploitation/promos-magasin?shop=4`

    { shop, erreurPanel, source: "panel", regles: { coefMin: 2, joursMax: 366, enMemeTemps: 2 },
      panel: [ { id, nom, type: "buyxgety"|"bundle", texte, statut, etat: "active"|"a_venir"|"terminee"|"inactive",
                 du, au, reseau, magasins, x, y, recompense } ],     // celles de la marque qui touchent le magasin
      demandes: [ { id: "p21", panelId: 21, shop, shops: [4], statut: "brouillon"|"en_caisse",   // celles du magasin, relues au panel
                    nom, description, x: { q, cats: [{id, nom}], prods: [{id, nom}], exclus: [{id, nom}] },
                    y: { q, type: "FREE"|"FIXED_PRICE"|"FIXED_AMOUNT_DISCOUNT"|"PERCENTAGE_DISCOUNT", valeur, cats, prods, exclus },
                    du: "2026-10-20 07:00", au, creneaux: [ { jours: [6, 7], de: "15:00", a: "18:00" } ],
                    repetable, maxParTicket } ] }

- `panel` vient de `pvRegles()` (la liste buy-x-get-y du panel et ses fiches, gardée 10 min) ; `x`, `y` et
  `recompense` sont ceux de `pvNormaliser()` (`{q, p, c, x, portion}` — `portion` : ONE_HALF | ONE_QUARTER quand toutes
  les cibles du côté portent cette `portion_scope`, sinon null) et servent au bouton « Dupliquer » et au coefficient.
- Le coefficient de marge (18/10/2026) : la colonne « Coef. du lot » et sa modale se recalculent dans le navigateur
  avec `/exploitation/promos-magasin/produits` (prix HT et coûts de recette d'aujourd'hui), pour les promotions du
  magasin comme pour celles de la marque (X achetés + Y ; pas les bundles). La modale montre le cas le plus serré, puis
  « produit par produit » le pire lot de chaque produit visé. Rien n'est gardé de l'enregistrement : le coefficient est
  toujours celui d'aujourd'hui.
- `demandes` vient des mêmes règles (`pvNormaliser()` porte aussi `description`, `duH`/`auH` à la minute, `creneaux`
  regroupés depuis `schedule`, `repetable`, `maxParTicket`) ; les noms des produits et catégories manquent quand le panel
  ne les rend pas — le dashboard les complète avec la liste du magasin.

`GET /exploitation/promos-magasin/canaux?shop=4&jours=30` (7 | 30) — où les promotions s'appliquent (18/10/2026) :

    { shop, jours, du, au, erreur,
      promos: [ { id (n° au panel | "x" = remise non reconnue), nom, type, texte,
                  compt: { n, r, t }, cc: { n, r, t }, liv: { n, r, t } } ],      // n = fois, r = remise, t = tickets
      parJour: [ { j, lu, compt: { n, r }, web: { n, r } } ], total: { compt, cc, liv },
      joursSans: [jours pas encore lus], commandes: bool, enLigne: { cc, liv } }

- Les tickets à remise gravés (`svP<shop>:<jour>`, `r`) passent par la reconnaissance des promotions (`pvTicket`). Un
  ticket est du webshop quand une commande du panel (`coCommandes`, ligne `tx` = `id_transaction`) porte sa transaction :
  click & collect ou livraison selon la commande ; sinon comptoir. Une commande payée en ligne n'a pas de ticket :
  comptée dans `enLigne`, ses promotions ne se lisent pas encore. `commandes: false` = commandes illisibles, tout au comptoir.
- La sonde des commandes payées en ligne (18/10/2026, lecture seule) : `GET /ventes/promos/sonde-commandes?shop=4[&jours=14]`
  rend les comptes (commandes, webshop, payées en ligne, encaissées au magasin), les clés d'une commande et de ses lignes,
  les chemins des remises et du paiement, deux commandes payées en ligne en exemple et ce que rendent les routes de détail
  d'une commande (consultant, admin) — rien de nominatif (noms, e-mails, téléphones, adresses, notes retirés, `pmSondePropre`).
- Le dashboard (onglet Promotions, « Où les promotions sont utilisées ») : une barre par promotion, en nombre ou en
  remise €, son coefficient de marge (le bouton de la liste), et le jour par jour, comptoir en bas, webshop au-dessus.
- Une promotion vaut pour le magasin qui l'écrit, lui seul (17/10/2026) : `shops` vaut `[shop]`, un `shops` envoyé est ignoré,
  et une promotion ne se modifie que depuis son magasin (404 sinon).

`POST /exploitation/promos-magasin` `{ shop, id?, action: "brouillon"|"envoyer", nom, description, shops, x, y, du, au,
creneaux, repetable, maxParTicket }` — `id` : « p21 », la promotion n° 21 du panel (une autre que celle du magasin :
404). Rien ne s'écrit sans le compte admin du panel (503). `envoyer` vérifie les règles (sinon **422** `{ error: "à
compléter", erreurs: [phrases], coef }`), sort ce qui ne se chiffre pas, puis écrit au panel : créée (POST) ou modifiée
(PUT …/{panelId}) INACTIVE, relue, activée → `{ ok, demande: {…, statut: "en_caisse"}, coef, exclusAuto, panelErreur:
null }`. **Pas de validation** de la marque. `brouillon` : la même écriture laissée INACTIVE (ce que le panel exige —
nom, X, Y, dates — est demandé ; un brouillon ne compte pas dans les deux à la fois) ; refusé à une promotion en caisse
(409). Le panel refuse : **502** `{ error }`, rien n'est créé ; créée mais pas activée (un écart à la relecture, une
activation refusée) : 200 avec `panelErreur`, `statut: "brouillon"` (inactive au panel). Un envoi à la fois par magasin
(verrou : un double clic ne crée pas deux promotions, 409 sinon). Le dashboard propose Reprendre, Dupliquer et Supprimer
sur un brouillon, Modifier et Dupliquer en caisse. Les valeurs de l'avantage se saisissent TTC, comme en caisse.

`DELETE /exploitation/promos-magasin?shop=4&id=p21` — un brouillon du magasin se supprime au panel (`DELETE
/admin/promotions/buy-x-get-y/21`) ; en caisse, 409 ; un panel qui ne supprime pas (405) : 409, elle y reste inactive.

`GET /exploitation/promos-magasin/produits?shop=4` — ce que l'assistant chiffre, la liste même que le serveur relit à
l'envoi : `{ shop, produits: [ { id, nom, catId, cat, prixTtc, prixHt, tva, cout, source: "magasin"|"reseau"|null } ],
nMagasin, nReseau, nSansCout }`. Le coût est celui de la recette **pour ce magasin** (`/analyse/produits/coefficients`) ;
le panel rend 0 tant qu'il ne l'a pas calculé pour lui (17/10/2026 : un magasin entier sans coût) — le coût du réseau
prend alors la place (`catalogueCouts()` : la moyenne des magasins du compte, sinon la recette de la copie locale),
`source: "reseau"`, et l'assistant le dit. Un produit sans coût nulle part, ou sans prix, n'est pas chiffré et se nomme
(`sansCout`, `sansPrix`) ; à l'enregistrement, il sort de la promotion (`exclusAuto`).

Côté marque, jusqu'au 26/10/2026 — la console, Magasins › Analyse magasin › Promotions : `GET /promos-magasin[?statut=en_caisse|brouillon]`
(la route reste ; l'écran est remplacé par le Tableau d'analyse, `GET /promotions/reseau` ci-dessous) — lecture seule, au panel : les promotions réservées à un seul magasin (même forme que `demandes`, la plus récente
d'abord, avec `coef` : le coefficient du lot aux prix et coûts d'aujourd'hui), `noms` (les noms courts des magasins),
`erreurPanel` et `regles`. L'écran trie par statut (En caisse, Brouillons, Toutes), montre la règle, le magasin, la
période, le coefficient et son cas le plus serré, et ouvre le dashboard de chaque magasin sur son onglet Promotions.

`GET /promotions/reseau?jours=30` (7 | 30, `&frais=1` : les règles du panel relues) — le **Tableau d'analyse** du cockpit
(26/10/2026, `marketing/src/promos_reseau.php`) : toutes les promotions du panel, celles de la marque et celles réservées à un magasin,
et ce qu'elles ont fait dans les tickets déjà lus de chaque magasin ouvert (`svP…` : les tickets à remise, reconnus par
`pvTicket`, comme l'onglet Promotions des ventes). Lecture seule ; le cockpit la demande avec `_cache=300`.

Le Tableau d'analyse a deux vues (26/10/2026, maquette A avec le détail de C de `marketing/docs/maquettes/promotions-utilisation`,
choisie par Sam) : **Qui utilise quoi**, par défaut — une ligne par promotion utilisée sur la période ou en caisse, une
colonne par magasin ; la case dit ce que la promotion pèse dans le CA du magasin (`v` du magasin ÷ son `ca` ; ou dans le
CA général, `÷ total.ca`, en €, en fois), « 0 » en caisse sans vente, « · » pas dans ce magasin ; à droite son % du CA
général ; sous la matrice la carte de chaque magasin (ses promotions, barres à la même échelle), un clic sur un magasin
y mène — et **Toutes les promotions (liste)**, la liste d'avant. Tout se calcule au cockpit avec `parMagasin` et `ca` :
la route ne change pas.

```
{ jours: 30, du: "2026-09-27", au: "2026-10-26",
  promos: [{ id: 21, src: "mag" | "marque", shop: 4 | null, shops: [4] | null (tout le réseau), nom, type: "xy" | "bundle",
             etat: "en_caisse" | "a_venir" | "brouillon" | "inactive" | "terminee", du: "2026-10-14 00:00", au,
             texte: "2 achetés, le 3e offert", canaux: null | ["comptoir"] | ["webshop"], seuil, bon: bool, creneaux,
             repetable, maxParTicket, coef: { lot: 2.99, magasin, x, y } | null,
             fois, tickets, v (ventes : ce que le client paie pour les pièces en promotion), r (remise), web (fois au webshop),
             parMagasin: { "4": { fois, v, r } } (la marque seulement) }],
  magasins: [{ id, nom, ca (ventes des jours lus), lus, sans (jours pas lus), commandes (commandes du webshop lues) }],
  total: { fois, tickets, v, r, web, ca }, nonReconnue: { fois, r },
  lu: "10:42", luTs, luJour, erreurPanel, regles: { coefMin: 2 } }
```

L'état : une promotion du magasin active au panel est en caisse (inactive : brouillon) ; celle de la marque suit
`pmEtatPanel` ; une période passée la termine, une période à venir l'annonce. Une promotion terminée avant la fenêtre et
sans effet dedans n'y est pas. Le coefficient se calcule pour les « X + Y » pas terminées, sur leurs magasins (tout le
réseau : les magasins ouverts). Un ticket encaissé d'une commande du webshop (`coCommandes`, sa transaction) compte au
webshop. Tests : `php bin/tests_promos_reseau.php`.

Les règles du magasin, imposées au serveur :

- une date de fin, **un an au plus** (366 jours ; 14 jours jusqu'au 18/10/2026) ; la fin après le début, pas déjà passée.
  L'étape Période de l'assistant a des durées rapides — 1 semaine, 1 mois, 1 an — qui remplissent les deux dates ;
- **deux promotions à la fois au plus**, magasin par magasin (les promotions en caisse — actives au panel) ;
- le **coefficient du lot**, affiché avec ×2 en repère — il **ne bloque plus** (18/10/2026) : sous ×2, la promotion
  s'enregistre et part au panel, en rouge dans la liste et la modale. Prix payé HT ÷ coût matière pour x pièces d'un produit de X et y pièces
  d'un produit de Y, la récompense sur la pièce la moins chère, le cas le plus serré de toutes les paires (une paire où
  le produit de X est aussi dans Y et moins cher ne se présente pas en caisse), dans chaque magasin couvert, avec ses
  prix et coûts de recette (`/analyse/produits/coefficients`). Le navigateur fait le même calcul à chaque frappe. Un
  produit sans coût de recette n'est pas chiffré (`sansCout`) : il sort de la promotion à l'enregistrement.

**L'écriture au panel (17/10/2026).** Le format est celui de la fiche relue sur la promotion test « 10 + 2 »
(`GET /admin/promotions/buy-x-get-y/19`) : `{ name, description, promotion_type: "BUY_X_GET_Y", status, priority: 100,
is_exclusive: false, valid_from, valid_to ("AAAA-MM-JJ HH:MM:SS"), is_repeatable, max_applications_per_transaction,
shop_scope_type: "SELECTED_SHOPS", activation_mode: "AUTOMATIC", shop_ids: [shop], schedule: [{day_of_week, start_time,
end_time}], trigger: {quantity, product_ids, category_ids, excluded_product_ids}, reward: {…, type, value,
selection_strategy: "CHEAPEST"} }` (`ErpApi::ecrire`, compte admin du panel). Les créneaux : `schedule: [{day_of_week,
time_from, time_to}]` (18/10/2026 — le panel refusait `start_time`/`end_time` : « schedule.0.time_from is required ») ;
l'heure avec secondes, sans si le panel refuse le format. Rien ne part en caisse sans avoir été relu :
1. `POST /admin/promotions/buy-x-get-y` en **INACTIVE** (ou `PUT …/{id}` quand un premier envoi l'a déjà créée,
   `panelId`) ;
2. `GET …/{id}` : la fiche relue est comparée à l'envoi (nom, magasin, dates, répétable, X et Y — quantités, produits,
   catégories, exclusions —, type et valeur, nombre de créneaux) ;
3. `PUT …/{id}` en **ACTIVE** (sinon `PATCH {status}`), relue ACTIVE → `statut: "en_caisse"`, `panelId`. Un brouillon
   s'arrête à l'étape 2. La fiche relue remplace la promotion dans les règles gardées (`pvRetenir()`).
**Les produits qui ne se chiffrent pas sortent d'office** (17/10/2026, `pmExclureNonChiffres`) : à l'enregistrement, un
produit visé sans coût de recette (ni du magasin ni du réseau) ou sans prix au panel quitte la promotion — choisi par sa
catégorie, il passe dans les exclusions (`excluded_product_ids` au panel) ; choisi un à un, il quitte la liste —, et
`exclusAuto` les nomme. Le coefficient se calcule sur le reste ; si plus rien ne se chiffre (une liste vidée),
l'enregistrement est refusé (422, les noms sortis dits). Depuis le 18/10/2026, le coefficient ne retient plus l'envoi au panel. Un refus : rien n'est
créé (502). Un écart, une activation refusée : la promotion reste inactive au panel (un brouillon) et `panelErreur` dit
l'erreur du panel et ses champs refusés, ou l'écart. Le format des créneaux (`schedule`) est vérifié à la relecture.

**Les portions (17/10/2026).** Chaque côté (X, Y) peut viser une variante : `portion` = `ONE_HALF` (½) ou `ONE_QUARTER`
(¼), sinon toutes les variantes. Au panel, chaque cible la porte (`category_targets: [{id_category, portion_scope}]`,
`product_targets: [{id_product, portion_scope}]`), au format relu sur « 4 Quarts + 1 Gratuit » (n° 2) ; la relecture
vérifie que la portion est reprise, sinon la promotion reste inactive. Le coefficient compte l'article à sa fraction de la
pièce (prix et coût proportionnels) : « 4 quarts achetés, le 5e offert » vaut le coefficient de la pièce ÷ 1,25. Une
récompense à prix fixe ou en euros s'applique à la part. La caisse compte les articles de la portion visée : une ½ n'y
est pas deux quarts (le panel ne pondère pas les portions entre elles).

Un **verrou par promotion** (fichier, `flock`) empêche deux envois simultanés de la même promotion (double clic, console et
dashboard en même temps) de créer deux promotions au panel ; le second relit le numéro gardé par le premier.

Tests : `php bin/tests_promos.php` (un panel en doublure : création, relecture, activation, refus, créneaux non repris,
reprise par PUT, activation par PATCH, portions).

**Le bon de réduction (24/10/2026, `marketing/src/promos_bons.php`).** Une promotion du magasin peut ne s'appliquer en caisse
qu'avec un code : l'étape 5 de l'assistant, « Bon de réduction » (Nom → X → Y → Conditions → **Bon** → Période →
Vérifier), et le bouton « + Nouveau bon » de l'onglet, qui ouvre l'assistant sur cette étape puis enchaîne sur la
promotion liée. Au panel, un bon = une campagne (`/admin/voucher-campaigns`) rattachée à la promotion, passée en
`activation_mode: "VOUCHER_ONLY"` (sans bon : `AUTOMATIC`, comme avant). **Rien en local** : la campagne, ses codes et
leurs clients vivent au panel, relus à la demande ; le numéro de la campagne n'est jamais pris du navigateur.

`POST /exploitation/promos-magasin` accepte `bon` (absent ou `{on: false}` : promotion automatique) :

    bon: { on: true, cible: "code"|"uniques"|"clients",
           code: "NOEL24",           // cible code : 4 à 20 lettres, chiffres, tirets ; vide = généré
           limite: 50,               // cible code : utilisations au plus, toutes confondues ; vide = sans limite
           nombre: 100, prefixe: "NL",   // cible uniques : 1 à 500 codes d'une utilisation, préfixe de 0 à 8 signes
           clients: [ { id, nom } ] }    // cible clients : 1 à 100 clients du magasin, un code personnel chacun

- `code` : un code pour tous (campagne SHARED, `shared_code`) ; `uniques` : N codes générés par lots de 100
  (`codes/generate`, 8 signes) ; `clients` : campagne UNIQUE `requires_customer`, un code par client (`POST …/codes`
  avec `id_customer`, une utilisation). Un bon incomplet : **422** avec les autres manques (`erreurs`).
- L'ordre d'écriture, celui que l'essai du 24/10/2026 a validé (dépôt WebShop, `VOUCHERS_ERP.md`) : la promotion écrite
  inactive et relue → la campagne créée en brouillon avec ses codes → rattachée (`PUT …/promotion`,
  `confirm_activation_mode_change`) → à l'envoi seulement, la promotion activée, puis la campagne (`PATCH /{id}` —
  `PATCH /status` refuse une campagne UNIQUE), relue `configuration_complete`. Un refus en route : la promotion reste
  inactive (`panelErreur`), rien ne passe en caisse. `brouillon` laisse le bon hors service.
- La campagne n'a pas de début (le panel compare les débuts en UTC) et finit avec la promotion (`valid_to`). Une
  distribution qui change (code → clients, …) fait un nouveau bon : l'ancien passe INACTIVE et se détache — le panel
  ne supprime pas une campagne. Des clients retirés : leurs codes passent DISABLED ; des clients ajoutés : un code chacun.
- La réponse porte `bon` relu (forme de `GET …/bon` ci-dessous) ; `demandes[].bon` vaut `{campagne}` quand la
  promotion est en `VOUCHER_ONLY`, null sinon. La liste montre une puce « bon » et une colonne « Bon » (lien « codes »).

`GET /exploitation/promos-magasin/clients?shop=4&type=b2b|particulier&q=dup[&frais=1]` — les clients du magasin, lus au panel,
pour choisir ceux du bon (29/10/2026 : « un client B2B ou un client normal, rattaché au magasin ») :

    { shop, type, total, trouves, nB2b, nParticuliers, lu: "09:50", ms,
      clients: [ { id, nom, soc, personne, tva, ville, b2b, ailleurs, contact } ] }   // 30 au plus, triés par nom

- `type=b2b` : les comptes B2B du magasin (`GET /shops/{shop}/clients?type=b2b`) ; `nom` est la société, `personne`
  le nom de la personne, `tva` le n° de TVA. Sans texte, la liste se parcourt (les 30 premiers par nom).
- `type=particulier` : ses particuliers (`?type=b2c` — le panel lit toute autre valeur que `b2b` comme B2C) ; deux
  lettres au moins. `ailleurs` : le client est rattaché au magasin mais son magasin principal (`id_main_shop`) est un autre.
- Sans `type` : les deux (la forme d'avant). `total` : les clients du ou des types lus ; `trouves` : ceux qui
  répondent au texte, avant la coupe à 30 ; `nB2b` / `nParticuliers` : null pour le type non lu.
- Le texte cherche le nom, la société, l'e-mail, le téléphone, la ville, le code postal, la TVA et le code client. Un
  numéro (« BE 0123.456 », « 0470 12 34 ») se compare en chiffres seuls, et sans son zéro de tête (le panel garde les
  téléphones au format international). Un client fusionné (`merged_into_id`), bloqué ou inactif n'est pas proposé.
- `contact` est un e-mail ou un téléphone montré à moitié (« j…@exemple.be »), pour distinguer deux homonymes.
- La lecture au panel, mesurée par la sonde du 29/10/2026 (`marketing/tools/sonde_clients_bon.php`) : `limit` n'est tenu
  qu'avec `offset` (sans lui, tout vient d'un coup — 8 641 clients et 10 Mo au magasin 2) et les B2B viennent devant ;
  avant le 29/10, le bon s'arrêtait à 2 000 lignes (au magasin 2, 1 294 des 7 935 particuliers se trouvaient).
- Le cockpit lit chaque type d'un seul tenant (`?type=b2c` : 7 935 particuliers en 2,2 s, +53 Mo au plus haut — la
  limite de mémoire PHP relevée à 512 Mo s'il le faut ; seize pages de 500 l'une après l'autre prenaient 8,1 s). Les
  pages (`limit` + `offset`, la première seule puis quatre de front) restent le repli : lecture d'un tenant refusée,
  ou compte rond (multiple de 50 : le panel aurait coupé).
- La liste réduite se garde **une heure** dans `ceo_app_setting` (`pbClients:{shop}:{type}`). `lu` : l'heure de la
  lecture au panel (« Liste du panel lue à 09:50 · relire ») ; `frais=1` relit le panel (un client créé en caisse
  entre-temps). `ms` : la durée de la réponse. L'écran lit les particuliers d'avance dès que « Des clients »
  s'affiche, et montre le nombre de chaque type sur son bouton. Panel illisible : 502.

Dans `GET …/bon` ci-dessous, chaque code porte aussi `b2bClient` (true, false, ou null quand le client n'est plus au
magasin).

`GET /exploitation/promos-magasin/bon?shop=4&id=p21` — le bon de la promotion, relu au panel :

    { ok, bon: { campagne, promotion, nom, statut, actif, cible, code, limite,
                 codes: [ { id, code, statut, client, nomClient, b2bClient, usages, limite } ],   // 600 au plus
                 nCodes, nActifs, utilisations, complete, manque: [missing_requirements] } }

Les codes sont en clair : le magasin les remet à ses clients (bouton « Copier les codes »). Une promotion d'un autre
magasin, ou sans bon : 404 ; compte admin absent : 503.

`POST /exploitation/promos-magasin/bon` `{ shop, id: "p21", actif }` — la bascule de la liste : le bon activé (la
promotion doit être en caisse, sinon **409**) ou mis hors service (`PATCH …/status` INACTIVE, `PATCH /{id}` en repli) ;
la promotion reste telle quelle. Rend `{ ok, bon }` relu ; un refus du panel : 502 `{ error }`.

Tests : `php bin/tests_bons.php` (un panel en doublure qui refuse comme le vrai, `PATCH /status` sur une UNIQUE
compris : les trois distributions, l'ordre d'écriture, changement de distribution, clients ajoutés et retirés,
brouillon, promotion ou bon refusés, bascule, un autre magasin).

### `GET /exploitation/offres` — ce que les promotions et les bundles rapportent

    ?shop=4&date=2026-10-02&periode=7      un magasin, les 7 derniers jours
    ?shop=4&du=2026-09-28&au=2026-10-04    un magasin, la semaine ou le mois du dashboard
    ?periode=jour|7|30&date=…              le réseau : les offres en lignes, les magasins en colonnes
    ?date=…&du=…&au=…                      le réseau sur la semaine ou le mois du Résultat (04/11/2026)

Deux familles d'offres, une ligne chacune :

- **bundle** : un produit dont la catégorie du panel s'appelle « Bundle &
  Promotion » (`svCategories`, nom contenant `bundle` ou `promotion`), lu dans
  les tickets jour par jour (`svProduitsJour`, le cache `svP{shop}:{j}`) sur
  les 35 derniers jours : les 7 derniers, et les 4 semaines d'avant comme
  référence. `delta` = pièces par jour lu sur 7 jours face à la référence ;
  `marge` et `coef` (CA ÷ coût matière) sur 7 jours. Le temps de lecture est
  borné (35 s pour un magasin, partagé entre les magasins en vue réseau) : un
  jour non lu l'est à la lecture suivante, `kpi.joursLus` le dit.
- **promo** : une promotion des jours creux (`mar_promo`, en cours ou finie
  depuis moins de 30 jours), avec l'effet de `jcEffet` : `delta` = CA/h du
  créneau face à la référence gelée au lancement, `deltaTk` pour les clients.
  Le CA de la ligne est celui du créneau sur la période.

    { shop, date, periode,
      offres: [ { type: bundle|promo, id, nom, regle, canaux, depuis, au?, statut?, levier?,
                  periode: {pieces, ca}, auj: {pieces, ca}, sept: {pieces, ca},
                  marge, coef, spark[7], delta, deltaTk?, verdict: tot|garder|ajuster|arreter, verdictLib, mot } ],
      kpi: { ca, caJour, pieces, caPeriode, part, marge, bundles, promos, aAjuster, joursLus, ticketsLus } }

La **fenêtre** (`fen` : du, au, jours, lus) porte la marge, la tendance
(`spark`, une barre par jour) et le delta : la période dès qu'elle fait sept
jours, sinon les sept derniers jours ; la référence est toujours les 28 jours
qui la précèdent. `periodeJours` dit combien de jours de la période sont lus.

Le verdict d'un bundle : **trop tôt** sous 5 jours vendus sur la fenêtre ;
**garder** à partir de +8 % face à la référence ; **ajuster** entre −3 % et
+8 % ; **arrêter** sous −3 %. Sans référence (bundle nouveau), c'est la marge
qui tranche : garder à 50 % et plus, ajuster dessous. Le réseau rend
`offres[]` fusionnées par type et nom (`magasins: {shop: {pieces, ca, verdict,
verdictLib, mot, delta}}`, `pieces`, `ca` totaux), `magasins[]` avec leur
`kpi`, et un `kpi` réseau.

Qui les lit : le dashboard magasin en vues Jour, Semaine et Mois (les cartes
« Commandes et canaux », qui remplace « Comptoir et clients pro » dès que les
commandes sont lues, et « Promotions et bundles — ce qu'elles rapportent » ;
au téléphone, les tuiles Webshop et Offres du mur) et le cockpit, Marque &
marketing › **Offres et canaux** (`#/offres-canaux`), sur la journée, 7 ou
30 jours.

### `/pwa/tasks` — l'heure prévue et les checklists du jour (08/11/2026)

Deux champs de plus, pour l'onglet **Tâches** du dashboard magasin (rien ne change pour les autres
lecteurs) :

- **`shops[].taches[].heure`** : l'heure prévue de la tâche (`execution_time` du panel, `HH:MM`),
  `null` si le panel ne la dit pas ;
- **`shops[].checklists`** : les checklists du jour de la boutique, `[{ id, nom, heure }]`, lues dans
  `/consultant/shops/{id}/checklists?date=` que l'écran appelait déjà. Une tâche se range sous
  chaque checklist dont le nom figure dans son champ `checklist` (une tâche citée par deux
  checklists compte dans les deux) ; le code `1.1.01` du nom donne le qui et le quand
  (`shared/src/checklists_codes.php`).

L'onglet lit `/pwa/tasks?shop=&date=` pour chaque jour de la semaine regardée (la bande du haut),
`/pwa/tasks/photos` pour le jour regardé (vignettes et zoom, repères du contrôleur compris) et
`/pwa/tasks/nc?du=&au=&retours=1` sur trente jours. **Faite** : rendue, et rendue AVEC sa photo
quand la tâche en demande une ; cochée sans la photo demandée, elle se montre à part (« cochée sans
photo ») et ne compte pas. Les pourcentages ne comptent que les tâches obligatoires.

### `GET /pwa/tasks/photos` — les photos d'une journée, en une lecture

    ?shop=3&date=2026-09-24

Ce que lit le carrousel **« Les contrôles en photo »** du dashboard magasin (vue Jour, bureau et
téléphone) : le franchisé qui n'est pas au magasin voit ce que l'équipe a montré et ce que le
consultant en a dit. `/pwa/tasks/detail` rend UNE tâche ; lu tâche par tâche, un comptoir de
seize contrôles coûtait seize fois la même chaîne d'appels. Ici chaque niveau part une fois, de
front : checklists et tâches du jour, avancement de chaque checklist (il porte `attachment_id`),
puis les URL signées.

```json
{ "shopId": "3", "date": "2026-09-24", "validite": 1200,
  "photos": [{ "taskId": "1210", "photo": "https://…r2.cloudflarestorage.com/…?X-Amz-Expires=1200…",
               "checklist": "CQ-02 — Contrôle qualité d'ouverture.",
               "reperes": [{ "n": 1, "x": 0.3274, "y": 0.2511, "l": 0.4067, "h": 0.5433, "niveau": 3, "txt": "Assortiment" }],
               "avis": { "note": 3, "accepte": false, "comment": "1. [mineur] Assortiment",
                         "consultant": "Sam Verheyden", "le": "2026-09-24 13:55" } }],
  "checklists": { "1212": "CQ-02 — Contrôle qualité d'ouverture." },
  "api": { "configure": true, "erreur": null } }
```

- **`photos`** : seulement les tâches qui ont une photo. Le reste de la journée (non rendues,
  clôturées sans photo, heures, personnes) vient de `/pwa/tasks?date=`, que la vue Jour
  lit déjà — la page croise les deux par `taskId`.
- **`validite`** : les URL signées expirent (secondes). La page relit la route au-delà de
  quinze minutes, et dès qu'une image refuse de se charger.
- **`avis`** et **`reperes`** sont locaux (`mac_task_review`, `con_task_annotation`) : ils ne
  dépendent pas du panel.
- **`checklists`** : le nom de la checklist de chaque tâche du jour, photo ou non — `/pwa/tasks`
  ne le porte pas pour une tâche déjà notée.
- Lecture seule. Noter, poser un repère ou contresigner restent dans **Contrôle des tâches**.

**Le cockpit la lit aussi** : la page Tâches › Contrôle (`#/controle-taches`)
montre, par défaut, chaque boutique en photos — la même bande que le dashboard
(`assets/css/controles-photo.css`, partagé) : la photo, l'heure, la pastille
d'état, qui l'a rendue, les écarts d'abord, les non rendues en fin de piste ;
filtres par état dans l'en-tête de la boutique. Sous chaque photo à contrôler,
la **note rapide** : les niveaux au-dessus du seuil (4 Conforme, 5 Exemplaire),
en un clic, sans commentaire ni repère — même `POST /pwa/tasks/review` que le
volet, avec les identifiants lus dans `/pwa/tasks/detail` ; « Noter… » ouvre le
volet pour le reste (photo en grand, repères, commentaire, niveaux sous le
seuil). Une lecture par boutique et par journée,
relue passé quinze minutes (les URL expirent à vingt) ; la bascule
« Liste » redonne le tableau et ses colonnes.

**L'application visites aussi** : dans le contrôle guidé du consultant, l'étape
« Les contrôles en photo » (après la photo du jour) montre la même bande pour
la boutique visitée — `GET /pwa/tasks?date=&shop=` (le paramètre `shop`
limite les appels au panel et les lignes à cette boutique) et
`GET /pwa/tasks/photos?shop=&date=`, dont chaque photo porte désormais
`checklistId` et `completionId`. La note rapide 4 / 5 y part dans la file
hors ligne comme toute écriture, avec `role: consultant` et `auteur` : le
serveur consigne alors le consultant dans `consultant_name` (avis terrain) et
laisse les colonnes `owner_*` à la direction. La photo en grand (loupe) porte
la fiche, la note rapide et ‹ ›. L'étape est faite quand plus rien n'attend
une note.

### `/rayons/photos` — la photo type de chaque rayon

Le comptoir tel qu'il doit être, pour juger la photo rendue par comparaison.
Un rayon est le nom que le panel écrit après « Photo du comptoir - »
(Viennoiseries, Traiteur, Épicerie…) ; sa clé est ce nom réduit (minuscules,
sans accent, tirets) : « Pains & Boulangerie » → `pains-boulangerie`. Les neuf
rayons du panel sont toujours listés, dans l'ordre du comptoir ; les rayons
ajoutés suivent par ordre alphabétique (`consultant/src/rayons_photos.php`).

`GET /rayons/photos` :

```json
{ "rayons": [{ "cle": "viennoiseries", "nom": "Viennoiseries", "photo": "uploads/rayons/viennoiseries-20261030101500.jpg",
               "consigne": "Croissants alignés par trois rangs, corbeille pleine", "par": "Sam", "le": "2026-10-30 10:15:00",
               "defaut": true }],
  "total": 9, "poses": 1, "source": "…" }
```

`PUT /rayons/photos` — `{ nom, data?, consigne?, retirer? }`. Seuls les champs
présents changent : `data` (data-URL JPEG, PNG ou WebP, 6 Mo au plus ; `""`
retire la photo), `consigne` (600 caractères ; `""` la retire), `retirer: true`
efface la ligne (un rayon du panel revient sans photo, un rayon ajouté
disparaît). `{ nom }` seul ajoute un rayon. Rend la liste, comme le `GET`.
Journalisé. Table `con_rayon_photo` ; fichiers sous `uploads/rayons/`, un nom
neuf à chaque dépôt.

Le rapprochement d'un libellé avec son rayon tolère le pluriel et un nom
raccourci, à la frontière d'un mot : « Photo du comptoir - Viennoiseries » et
le point de checklist « Comptoir viennoiserie » → Viennoiseries, « Comptoir
pains » → Pains & Boulangerie, « Comptoir tartes et sablés » → Tartes ; mais
« Tartelettes » ne prend pas « Tartes ».

Où elle s'affiche :

- **Cockpit, Tâches › Contrôle** : la carte repliable « Photos types des
  rayons » (le back office : une tuile par rayon — photo à choisir, réduite à
  1600 px avant l'envoi, consigne, retrait — l'ajout d'un rayon, et les rayons
  vus aujourd'hui dans le panel sans photo type, à ajouter d'un clic) ; sur le
  rail, chaque carte de comptoir met la photo type À CÔTÉ de la photo rendue,
  jamais dessus (la carte prend deux places) ; dans le volet de
  notation, la colonne « Photo type · <rayon> » en face de la photo en boutique,
  la consigne dessous, et le dépôt direct si elle manque.
  `GET /pwa/tasks/detail` porte `rayon` (`cle`, `nom`, `photo`, `consigne`)
  pour une photo de comptoir — chemin local, à part de `photoRef`, que le
  rapport PDF et l'assistance IA téléchargent.
- **Application visites, contrôle guidé** : `GET /visites/app` porte
  `rayons[]`. L'étape « Les contrôles en photo » ouvre « Les comptoirs
  attendus » (la bande des photos types), chaque carte de comptoir montre la
  photo type à côté de la photo rendue, et la loupe les met côte à
  côte (« 📐 Photo type » les sépare), la consigne sous le titre. Dans le
  module Planogramme, chaque point « Comptoir … » montre « Attendu : <consigne> »
  et le bouton « 📐 Photo type ».
- **Application de contrôle sur tablette** (`controle/?id=u8`, le même module
  en mode `tablette`) : tout ce qui précède, dans l'étape « Contrôles photo »
  et les étapes de checklist. La loupe et la photo en grand passent au-dessus
  de la barre du haut et de la barre des étapes.
- **Cockpit, Contrôles qualité du mois** : la modale de notation d'une photo
  de comptoir met la photo type à côté de la photo rendue, et « Attendu » en
  tête de la colonne de notation.

**Le contreseing de la direction part chez TFBuddy** (depuis le 09/11/2026).
`POST /pwa/tasks/validate` appelle d'abord
`POST /consultant/shops/{shop}/task-reviews/{review}/validate { validated }`,
puis met à jour le miroir `mac_task_review`. `POST /pwa/tasks/review` fait de
même quand c'est la direction qui note : elle contresigne d'office. Le
consultant en visite (`role: consultant`) ne contresigne pas.
L'identifiant de l'avis n'est pas rendu par `POST …/task-reviews` : il se lit
dans l'avancement de la checklist (`tacheRevueIdTfb()`). Comme son nom de champ
n'est pas documenté, plusieurs écritures sont acceptées : `review_id`,
`review.id`, `reviews[]`…
Les deux réponses portent l'état de la transmission : `tfbuddy` pour
`validate`, `tfbuddyValidation` pour `review`, avec `{ ok, reviewId?, motif? }`.
Si l'identifiant n'est pas trouvé, `motif` liste les champs que portait la
ligne d'avancement. L'écran Contrôle dit « validé dans le cockpit, pas chez
TFBuddy » au lieu de laisser croire à une validation faite à la source.

### Qui fait autorité sur quoi

Le cockpit vit dans la base du panel. Certaines données lui appartiennent, la
plupart non — et pour celles-là, la table `ceo_*` n'est qu'un **repli
d'installation autonome**, vide sur une base réelle.

| Donnée | Source d'autorité | Repli local |
|---|---|---|
| Magasins | `shops` | `ceo_shop` (miroir, rempli à la volée pour les clés étrangères) |
| Consultants | `user_membership` ⨝ `user_profile` (`app = 'CONSULTANT'`, actifs) | `con_consultant` |
| Destinataires des rapports | `user_membership` ⨝ `user_profile` (actifs, avec e-mail) | `con_person` |
| CA / marge mensuels | `mac_shop_monthly_pnl` | `con_shop_month_perf` |
| Tickets, panier moyen | `transaction` | — |
| Catalogue produits | `mar_sig_products`, `transaction_product` | `con_product` |
| Leviers, KPI, positions | `of_tag`, `kpi`, `position` | créées si absentes |
| **Budget encodé** | **`con_shop_month_perf`** | — (donnée propre au cockpit) |
| **Validation des tâches** | **`con_project_task`, `con_task_issue`** | — (donnée propre au cockpit) |
| Projets, jalons, coûts | `con_project*` | — (données propres au cockpit) |
| Fournisseurs | `con_supplier` | — (aucune table partagée équivalente) |

**Le jeu de démonstration ne se charge jamais tout seul.** `shared/sql/seed.sql` est
gardé derrière `seed: true` (config) ou `COCKPIT_SEED=1` ; par défaut une base
neuve reste vide, prête pour les vraies données.

**Rien n'est écrit en dur côté écran.** Les échéances proposées par les
assistants sont relatives à la date du jour, l'intervenant proposé est le
premier intervenant réel, et les liens de rapport partent de l'adresse d'où
l'application est servie.

### `GET /stores/perf` — d'où vient chaque colonne

Trois sources, fusionnées par (magasin, année, mois) :

| Champ | Source | Remarque |
|---|---|---|
| `ca`, `margeNette`, `margePct`, `labourCostPct`, `overheadPct` | `mac_shop_monthly_pnl` | table partagée avec le panel |
| `tickets`, `panierMoyen`, et `ca` de repli | `transaction` | ventes caisse de l'exercice courant |
| **`caBudget`, `caTheorique`** | **`con_shop_month_perf`** | **le budget encodé — aucune autre table ne le porte** |

La troisième passe n'est pas facultative : ni `mac_shop_monthly_pnl` ni
`transaction` ne connaissent le budget. Sans elle, l'encodage était écrit en
base et jamais relu, et tous les écrans qui comparent au budget — suivi budget,
heatmap, objectifs de CA — affichaient un objectif vide **sans lever la moindre
erreur**. Le défaut ne se voyait qu'en présence des tables partagées : sans
elles, l'endpoint tombait dans son repli, qui lisait le budget correctement.
C'est-à-dire qu'il marchait partout sauf en production.

Un mois **budgété sans réel** est rendu, avec `ca: null` : « budget 80 k, rien
encaissé » est une information, pas une ligne à masquer.

### Suivi des tâches — traitement et reporting semaine / mois

`GET /taches/suivi?periode=semaine|mois` (défaut `mois` ; 7 ou 30 jours glissants) :

```json
{ "periode": "semaine", "depuis": "2026-08-08",
  "validees": 12, "moyenne": 4.08,
  "repartition": { "5": 3, "4": 6, "3": 2, "2": 1, "1": 0 },
  "ouverts": 2, "traites": 4,
  "signalements": [ { "id": 7, "tacheId": "t12", "tache": "…", "projet": "…",
                      "owner": {"t":"c","id":"c1"}, "note": 2,
                      "famille": "Délai", "type": "Rendu hors délai",
                      "statut": "vu", "ouvert": true,
                      "creeLe": "…", "vuLe": "…", "closLe": null } ],
  "parIntervenant": [ { "owner": {"t":"c","id":"c1"}, "validees": 5, "moyenne": 4.2, "ouverts": 1 } ] }
```

Deux règles de lecture qui ne se devinent pas :

1. **La période porte sur la date de VALIDATION** (`con_project_task.validated_at`),
   pas sur `done_on` qui est la livraison. Une tâche rendue en mars et jugée en
   août appartient au suivi d'août — la borner sur la livraison la ferait
   disparaître de tout suivi utile.
2. **Les signalements ouverts remontent tous**, quelle que soit leur date. Un
   signalement de trois semaines qui traîne doit apparaître dans le suivi de la
   semaine : c'est même le premier à devoir sauter aux yeux, et une borne de
   date l'aurait masqué.

`PATCH /task-issues/{id}` avec `{ statut, commentaire, par }` — cycle
`nouveau` → `vu` → `traite`, et retour possible à `nouveau`.

| Statut | Effet |
|---|---|
| `vu` | pose `seen_at` — **ne clôt pas**. Voir n'est pas régler. |
| `traite` | pose `closed_at` et `closed_by`, et **exige un commentaire** (`422` sinon) : clore sans dire ce qui a été fait, c'est perdre l'information que le suivi cherchait à produire. |
| `nouveau` | rouvre, et laisse une trace au journal. |

Un statut hors de ces trois valeurs est refusé en `422`. Chaque transition
écrit une ligne dans `ceo_journal_entry`.

```sql
ALTER TABLE con_project_task ADD COLUMN validated_at DATETIME NULL;
```

**Aucune migration à lancer à la main.** `ensureValidation()` (`shared/src/installer.php`) pose les deux
colonnes, la table `con_task_issue` et le réglage `signalement` au démarrage, sur une base neuve
comme sur une base déjà en service — `schema.sql` et `seed.sql`, eux, ne repassent jamais sur une
installation existante. Pour information, l'équivalent manuel :

```sql
ALTER TABLE con_project_task ADD COLUMN note TINYINT NULL;
ALTER TABLE con_project_task ADD COLUMN validated_by VARCHAR(80) NULL;
-- + la table con_task_issue (voir sql/schema.sql)
```

```sql
ALTER TABLE con_shop_budget ADD COLUMN ca_theorique_an DECIMAL(12,2) NULL;
ALTER TABLE con_shop_month_perf ADD COLUMN ca_theorique DECIMAL(12,2) NULL;
ALTER TABLE ceo_shop_budget_charge ADD COLUMN pct_theorique DECIMAL(5,2) NULL;
ALTER TABLE con_shop_budget ADD COLUMN etude_date DATE NULL;
ALTER TABLE con_shop_budget ADD COLUMN etude_source VARCHAR(160) NULL;
ALTER TABLE con_shop_budget ADD COLUMN etude_potentiel_menages INT NULL;
ALTER TABLE con_shop_budget ADD COLUMN etude_potentiel_maturite DECIMAL(12,2) NULL;
ALTER TABLE con_shop_budget ADD COLUMN annee_exploitation TINYINT NULL;
ALTER TABLE con_shop_budget ADD COLUMN montee_regime JSON NULL;   -- {"a1":70,"a2":80,"a3":90}
ALTER TABLE con_shop_budget ADD COLUMN saisonnalite JSON NULL;     -- 12 pourcentages
ALTER TABLE con_shop_budget ADD COLUMN etude_annexe JSON NULL;     -- {"nom","url","taille","date"}

-- Annotations mensuelles du suivi budget (créée aussi au vol par ensureBudgetNotes()) :
CREATE TABLE IF NOT EXISTS con_shop_month_note (
  shop_id VARCHAR(8) NOT NULL, year SMALLINT NOT NULL, month TINYINT NOT NULL,
  auteur VARCHAR(12) NOT NULL,          -- franchise | consultant | marque
  texte TEXT NULL, maj_par VARCHAR(120) NULL, maj_le DATETIME NULL,
  PRIMARY KEY (shop_id, year, month, auteur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE con_project ADD COLUMN famille VARCHAR(40) NOT NULL;
ALTER TABLE con_project_task ADD COLUMN description TEXT NULL;
ALTER TABLE con_project_task ADD COLUMN budget DECIMAL(10,2) NULL;
ALTER TABLE con_project_task ADD COLUMN shop_id VARCHAR(8) NULL;   -- magasin de rattachement (NULL = réseau)
ALTER TABLE con_project_task ADD CONSTRAINT fk_task_shop FOREIGN KEY (shop_id) REFERENCES ceo_shop(id);
```

### `/targets`

```json
{ "ca": { "h1": { "an": 2026, "cible": 7400000 },
          "h3": { "an": 2028, "cible": 11500000, "note": "Hypothèse : {ouvertures} ouvertures d'ici 2028…" },
          "h5": { "an": 2030, "cible": 18000000, "note": "…" } },
  "expansion": { "h1": { "an": 2026, "cible": 2, "reel": 1 } },
  "caMoyenOuverture": 820000 }
```

`note` accepte les jetons `{ouvertures}` et `{caMoyen}`, substitués côté client.

### `/projects`

```json
[{ "id": "p1", "nom": "Gamme snacking été", "statut": "En cours", "prio": "Haute",
   "debut": "2026-03-02", "fin": "2026-09-15", "axes": ["Ventes"], "leviers": ["trafic","food-cost"],
   "budget": 24000, "valeurEst": 62000, "valeurReal": null, "kpis": ["CA réseau"],
   "jalons": [{ "nom": "Étude gamme & pricing", "cible": "2026-04-10", "reel": "2026-04-08" }],
   "couts":  [{ "poste": "Agence", "prevu": 9000, "reel": 9400 }],
   "taches": [{ "id": "t1", "nom": "Fiches techniques", "owner": { "t": "c", "id": "c1" },
                "due": "2026-08-14", "done": null }] }]
```

`owner.t` : `c` = consultant, `s` = fournisseur ; `owner.id` référence `/consultants` ou `/fournisseurs`.

### `/referentiels/facebook-regles` — le pack de règles de l'agent

```json
{
  "seuil": 4,
  "familles": [
    { "nom": "Charte de marque", "types": ["Marque absente", "Casse de marque", "Hashtag de marque absent", "Magasin non identifié", "Ton non conforme"] },
    { "nom": "Mentions légales", "types": ["Conditions de promotion absentes", "Règlement de concours absent", "Allégation santé", "Superlatif non justifié"] }
  ],
  "regles": [
    { "code": "marque-absente", "nom": "Marque citée", "famille": "Charte de marque",
      "type": "Marque absente", "gravite": 3, "actif": true, "aide": "Le post doit nommer la marque du réseau." }
  ]
}
```

`gravite` ∈ 1 (mineur) | 2 (majeur) | 3 (critique). Les `params` de chaque règle
(mots déclencheurs, seuils de longueur, domaines autorisés, lexique…) restent
côté serveur : le client n'a pas à connaître le détail du moteur, seulement ce
qu'il affiche. Les **cinq niveaux de notes ne sont pas ici** — ce sont ceux de
`meta.signalement`, une seule échelle de conformité pour les tâches consultants
et pour les posts.

Le client renvoie le pack **entier** par `PUT /parametres/fbControle`
(`{ "valeur": { … } }`) quand le CEO active ou désactive une règle : le serveur
stocke un réglage, pas un delta.

### `/facebook/posts` — les posts soumis, leur contrôle et leur décision

```json
[{
  "id": "fb03", "magasinId": "gnd", "magasin": "Gand — Korenmarkt",
  "auteur": "J. De Smet", "format": "Carrousel",
  "message": "Grand concours de rentrée à L'Atelier by Korenmarkt !…",
  "lien": null,
  "medias": [{ "nom": "panier-1.jpg", "type": "image", "alt": "Panier gourmand", "largeur": 1440, "hauteur": 1440 }],
  "publierLe": "2026-08-03 11:30", "soumisLe": "2026-07-30 16:05",
  "statut": "a_valider",
  "agent": { "note": 1, "resume": "1 écart — plus grave : critique · Mentions légales",
             "le": "2026-07-30 16:05", "passages": 1 },
  "ecarts": [{ "id": 7, "code": "concours-reglement", "regle": "Règlement de concours",
               "famille": "Mentions légales", "type": "Règlement de concours absent",
               "gravite": 3, "message": "Jeu-concours sans règlement cité ni lien vers celui-ci.",
               "extrait": "concours", "statut": "ouvert" }],
  "decision": { "note": null, "famille": null, "type": null, "commentaire": null, "le": null, "par": null },
  "publie": { "le": null, "fbId": null }
}]
```

`statut` ∈ `brouillon` | `a_controler` | `a_valider` | `valide` | `refuse` | `publie`.
`magasinId` à `null` = post réseau (l'ancrage local n'est alors pas exigé).

`agent.note` est la **proposition** du moteur, `decision.note` la décision
**signée** par un humain ; les deux sont distinctes et affichées comme telles —
l'écart entre elles mesure le calibrage du pack de règles. `statut` d'un écart
∈ `ouvert` | `ignore` | `corrige` ; un écart `ignore` reste renvoyé mais sort du
calcul de la note.

**Calcul de la note** (sur les écarts non ignorés) :

| Écarts retenus | Note | Niveau |
|---|---|---|
| aucun | 5 | Exemplaire |
| 1 ou 2 mineurs | 4 | Conforme — détails signalés |
| 3 mineurs et plus | 3 | Non conforme — mineur |
| au moins un majeur | 2 | Non conforme — majeur |
| au moins un critique | 1 | Non conforme — critique |

---

### `/scouting` — parti dans le CRM (31/10/2026)

L'écran « Scouting — où ouvrir » a quitté le cockpit : il vit dans le CRM
(dépôt `atelier-espace-candidat`, Développement → Étude de faisabilité), avec
ses routes `/scouting/*` sous l'API du CRM, sur la même base (`ceo_scouting_*`,
`ceo_app_setting`). Le contrat de ces routes y est tenu (`CLAUDE.md`,
« Portail Recrutement & Développement »). Restent ici `GET /scouting/reseau`
et `GET /scouting/demarchage`, lus par Développement commercial et Prospection.

### `/prospection/{shop}` — la liste de démarchage du magasin, au serveur

Ce que le franchisé fait de chaque lieu relevé par `/scouting/demarchage` : dans ma liste, visite datée,
retour, note (part au CRM marketing), et l'**action à suivre** décidée sur place avec sa date. Une seule
réserve, lue par la page de la Prospection, dans le portail Commercial depuis le 19/11/2026 :
`/commercial/prospection/?shop={id}` (bureau et téléphone ; l'ancienne `/consulant_bo/prospection/` y renvoie), et par
le portail lui-même (Ma semaine, Suivi des offres). Table `sm_prospect` (clé magasin + id OSM), code
`commercial/src/prospection.php`. Les routes ne changent pas ; depuis le portail, elles passent par
`/commercial/api/cockpit/prospection/…`.

```json
{ "shop": "2", "n": 3, "lieux": { "n123456": { "coche": true, "visite": "2026-09-19", "retour": "rdv", "note": "Devis 40 pers.",
                                               "action": "devis", "actionLe": "2026-09-25", "le": "2026-09-19", "nom": "École de Blanmont" } } }
```

- `retour` ∈ `''` | `rappeler` | `rdv` | `interesse` | `refus` | `client` ; `action` ∈ `''` | `mail` | `test` | `devis` | `rappel` | `passer` | `commande` ;
  `offre` = le type d'offre choisi pour ce lieu (vide = celui de son genre).
- `GET /prospection/offres` → `{ offres: [{ id, nom, pitch, contenu, genres (regex sur le libellé du genre), familles[], depense, commandes, part }] }` :
  le **type d'offre par client** — un hôpital ne prend pas la même chose qu'une maison communale. Onze offres (plateau bureau, petit-déjeuner
  d'équipe, collations d'école, pause soignants, réceptions communales, pause formation, café après cérémonie, après-match, fêtes et
  locations de salle, petit-déjeuner d'hôtel, pause du personnel) avec leur argument, leur contenu et les hypothèses du calcul de CA. `PUT /prospection/offres` `{ offres: [{ id, depense?,
  commandes?, part?, nom?, pitch?, contenu? }] }` règle le catalogue pour tout le réseau (`ceo_app_setting.prospectionOffres`).
- `PUT /prospection/{shop}` `{ lieux: { id: { coche?, visite?, retour?, note?, action?, actionLe?, nom? } } }` : fusion champ par
  champ (400 lieux par appel au plus) ; une ligne vidée disparaît. Rend les lignes relues.

### `/newsletter` — campagnes email + SMS, marque et franchisés (mode test)

`GET /newsletter?role=brand|{shopId}`. Le rôle est porté par la requête, comme le dashboard porte son magasin :
le serveur applique les droits du rôle demandé et ne les élargit jamais. **Mode test** : aucun envoi ne part ;
les bases et leurs comptes (`sources`, `segments[].count`) sont un jeu d'essai tant que les vraies bases clients
ne sont pas raccordées — la réponse le dit (`test: true`).

```json
{ "test": true, "role": "2", "canSend": true, "domaine": "latelier.by", "smtp": false,
  "moi": { "id": "2", "nom": "Corbais", "kind": "franchise", "senderName": "L'Atelier By Corbais", "email": "", "status": "unverified", "canSend": true },
  "magasins": [ … ], "sources": [{ "id": "indiv", "table": "tfb_customers", "name": { "fr": "Clients individuels", "nl": "…", "en": "…" }, "count": 4210, "optin": 3480 }],
  "segments": [{ "id": "tous-2", "src": "indiv", "shop": "2", "name": { "fr": "…" }, "rule": { "fr": "…" }, "rules": { "magasin": "2", "produit": null, "periode": "365", "panier_min": null }, "count": 1248, "split": [886, 318, 44] }],
  "campagnes": [{ "id": 1, "name": "Tarte diamant — Corbais", "segment": "tous-2", "langs": ["fr", "nl"], "templateId": "gagne", "channel": "both", "subjects": { "fr": "…" },
                  "sendMode": "manual", "trigger": null, "sendAt": "2026-09-12 08:30:00", "maxVouchers": 30, "sender": "2", "status": "sent",
                  "stats": { "sent": 1248, "open": 599, "click": 237, "vouchers": 22, "revenue": 1184 }, "exemple": true, "createdBy": "brand" }],
  "chiffres": { "optin": 6934, "envoisMois": 2, "vouchers": [58, 100] } }
```

- Vue **marque** (`brand`) : tous les magasins, segments et campagnes. Vue **magasin** : ses segments (`shop` = lui ou `""`),
  ses campagnes (créées par lui ou parties de son adresse), son magasin seul dans `magasins`.
- `magasins[].status` ∈ `verified` | `warmup` | `unverified` ; `canSend` : la marque autorise ou bloque l'envoi du franchisé.
- `POST /newsletter/campagnes` `{ role, name, segment, langs[], templateId, channel, subjects{}, bodies{}, sms{}, headlines{}, ctas{}, sendMode, trigger?, date, time, maxVouchers?, sender, testSent?, status?, lien? }`
  → `{ ok, campagne }`. Franchisé : refusé si bloqué (403), segment d'un autre magasin (403), mode `auto` (403), expéditeur autre que le sien (403).
- **Le lien du bouton (29/10/2026, `mar_nl_campagne.lien`).** Demande de Sam : « un lien magique à mettre dans la newsletter,
  webshop.atelierby.be ». Chaque campagne peut porter l'adresse où mène son bouton (`lien`, rendu dans `campagnes[].lien`) :
  `https`/`http`, 500 signes au plus, sinon **422**. `{{code}}` (ou `{{code_promo}}`) y devient le voucher du destinataire,
  encodé ; sans voucher, le paramètre reste vide. Vide : le lien commun (`nlLienWebshop`, sinon le cockpit), comme avant.
  Le lien type, celui que propose l'assistant (« Webshop · Corbais », étape Texte) :
  `https://webshop.atelierby.be/?shop=2&mode=collect&voucher=TUBIZE2` — le webshop lit `shop`, `mode` et `voucher` à
  l'ouverture (`parseDeepLink()`, dépôt WebShop) : le magasin est choisi et le code arrive saisi au panier, le client
  l'applique et le serveur du webshop le vérifie. **Le webshop n'accepte que ses propres bons** (table `ws_vouchers` ; dépôt
  WebShop, `VOUCHERS_ERP.md` §4) : ni les codes de la newsletter (`mar_nl_voucher`), ni ceux d'un bon de promotion du magasin
  écrit à l'ERP (`promos_bons.php`). Le code du lien est donc celui d'un bon créé au webshop.
  Le bouton d'un vrai envoi passe toujours par le clic suivi (`/newsletter/c/{token}`), qui redirige vers ce lien ; un mail de
  test (sans jeton) y mène tout droit. Tests : `php bin/tests_newsletter.php`.
- `DELETE /newsletter/campagnes/{id}` : brouillon ou programmée ; une campagne envoyée reste (409). Franchisé : les siennes seulement.
- `POST /newsletter/segments` (marque seule) `{ name, src, shop, product, period, minBasket, count, rule }` → `{ ok, segment }` ; la règle est gardée en `rules_json`.
- `PUT /newsletter/magasins/{id}` `{ role, senderName?, email?, status?, canSend? }` : le franchisé ne touche qu'à son nom et son adresse ;
  le statut suit l'adresse (domaine de la marque = vérifié) et la marque peut le fixer ; `canSend` marque seule.
- `POST /newsletter/test` `{ role, subject }` → `{ ok, simule: true }` : journalisé, rien ne part.
- Tables : `mar_nl_magasin`, `mar_nl_source`, `mar_nl_segment`, `mar_nl_campagne` (créées et semées par `ensureNewsletter()` ; les magasins
  suivent `ep_stores()` à chaque démarrage). Les modèles (copy FR/NL/EN, SMS) vivent dans le module front `assets/js/newsletter.js`.

**Le moteur** (`marketing/src/newsletter_envoi.php`) — contacts, envoi, suivi, horloge :

- `POST /newsletter/contacts/import` (marque) `{ source, shop?, lot?, csv }` : CSV avec en-tête (`email` requis ; `prenom`, `nom`, `langue`,
  `magasin`, `telephone`, `optin`, `optin_sms`, `dernier_achat`, `panier`, `produits`, `anniversaire`, `cree_le`) → `{ nouveaux, misAJour, ignores, lot, contacts }`.
  Une base qui a des contacts compte pour de vrai (`sources[].reel`, `segments[].reel`) ; sinon le jeu d'essai reste.
  `GET /newsletter/contacts/lots`, `DELETE /newsletter/contacts/lots/{lot}`.
- `PUT /newsletter/reglages` (marque) `{ dispatch?, testAdresses?, domaine? }`. `dispatch: true` exige un SMTP configuré ;
  tant qu'il est faux, **rien ne part** (mode test), la réponse de `/newsletter` porte `test: true`.
- `POST /newsletter/test` `{ subject, body, headline, cta, templateId, lang, sender, voucher, lien? }` : le mail rendu part aux adresses de test
  (`nlTestAdresses`, sinon l'expéditeur SMTP), même en mode test → `{ ok, simule, adresses, erreur }`.
- `POST /newsletter/campagnes/{id}/envoyer` : la date passe à maintenant et l'horloge passe ; `POST /newsletter/tick` (marque) : l'horloge à la demande.
- `GET /newsletter/cron?jeton=…` (`nlJeton`, cron toutes les 5 minutes par `marketing/bin/newsletter_cron.sh`) : campagnes dues par lots de 100 par minute
  (500 par passage), statut `sched → live → sent` ; automatisations évaluées une fois par jour (`dormant45` : dernier achat il y a 45 jours
  exactement ; `birthday` : J-3 ; `firstOffice` : compte office créé il y a 2 jours ; `third` : deux mails déjà reçus ; `season` : J-7 avant la
  date de la campagne). Jamais deux mails au même contact le même jour, jamais deux fois la même campagne.
- Suivi, routes publiques : `GET /newsletter/o/{token}` (pixel), `GET /newsletter/c/{token}` (clic → redirection vers le lien de la campagne, son `{{code}}` remplacé par le voucher de l'envoi ; sinon `nlLienWebshop` ou le cockpit),
  `GET /newsletter/u/{token}` (désinscription en un clic). Les stats d'une campagne envoyée viennent de `mar_nl_envoi` (`stats.reel`).
- Vouchers : codes uniques (8 caractères, `mar_nl_voucher`) générés au départ jusqu'à `maxVouchers` ; `POST /newsletter/vouchers/{code}/utiliser` les encaisse.
- Non branchés, et dits tels quels dans Paramètres : SMS (aucun fournisseur), Stripe. La déclinaison sur les réseaux (LinkedIn, Instagram,
  Slack) du brief a été retirée de l'assistant, qui compte quatre étapes : segment, template, texte, envoi.
- Page franchisé hors cockpit : `newsletter/?shop={id}` (même module, rôle = magasin).

### `/visites` — l'application terrain (consultant, franchisé, admin)

Une PWA (`visites/`) sur le téléphone du consultant et de l'admin, et les onglets
« Campagne » et « Plan d'action » du dashboard magasin pour le franchisé ; rien
dans le rail. Le
serveur relit l'existant (CA `/exploitation/jour`, Google `/reputation`,
non-conformités `/pwa/tasks/nc`, push, SMTP) et porte ce qui n'existait pas :
la visite, ses points, ses photos, le plan d'action à trois acteurs, le
rapport mystery shopper, l'effectif. Rôle par lien : `?role=consultant&id=u8`,
`?shop=3` (franchisé), `?role=admin`.

| Route | Rôle | Ce qu'elle rend ou fait |
|---|---|---|
| `GET /visites/app?role=&id=&shop=` | tous | tout ce que l'application affiche : `boutiques[]` (feu, motifs, `ca`, `google`, `plano`, `equipe`, `msp`, `plansOuverts`, dernière et prochaine visite), `visites[]` (−90 j … +21 j), `points[]`, `photos[]`, `plans[]`, `msp{}`, `equipe{}`, `checklist[]`, `causes{}`, `seuils{}`, `frequence{}`, `reseau{}`. Le franchisé n'a que sa boutique. |
| `GET /visites/boutique/{shop}` | tous | ce qui coûte un appel au panel (`nc`) et l'historique 3 mois : `visites[]` terminées, `plansParMois`, `planoParVisite[]`, `photosJour[]`, `msp[]`, `equipe`. |
| `GET /visites/synthese` | admin | la synthèse du jour : `compteurs`, `boutiques[]`, `escalades[]`, `actions[]`, `consultants{}`. Envoyée par mail le matin si `seuils.mails` et `seuils.mailSynthese`. |
| `GET /visites/reglages` | admin | checklist, seuils, fréquences, état de l'horloge, adresse du cron. |
| `GET /visites/conformite?shop=` | tous | ce que le cockpit sait du comptoir sans rien ressaisir : `planogramme` (emplacements dessinés et tenus, %, comptoirs photographiés montés aujourd'hui, obligatoires sans place) et `assortiment` (références obligatoires vues en caisse sur la fenêtre calée sur la dernière vente, manquantes nommées). Une source absente rend son `motif`, pas un chiffre. |
| `GET /visites/campagnes?shop=` | tous | les campagnes marketing de la boutique (du J−60 au J+30, hors brouillon / annulée / archivée), chacune avec les clients face au N-1 et à l'objectif : `statut` (avenir, encours, close), `jourCourant` / `nbJours`, `pct` (le « + x % » du coefficient d'objectif de la campagne, `objective_coef_pct`, lu à sa fiche au module Marketing depuis le 21/11/2026), `clientsA1` (les clients de l'an dernier sur la période, source `n1` ou `budget`), `clientsPrevus` = N-1 × (1 + pct) et `objectifJour` (seulement si un `pct` existe), `reel` et `n1Ecoule` (cette année et N-1 aux mêmes jours de semaine, −364 j, jusqu'à aujourd'hui), `caReel`, `caN1`, `objectifCA` (`mar_campagne_objectif`), `budget` et `clientsBudget` (budget / panier, pour dire « objectif à fixer » avec un chiffre), `serie[]` jour par jour `{date, tickets, n1}`. Calcul `viCampagneCalcul`, gardé 20 min par boutique (`viCamp|{shop}`, `force=1` pour recalculer). |
| `GET /visites/kpi/{shop}[?rafraichir=1]` | tous | **KPI et santé du magasin** (tablette du consultant, 26/10/2026) : `caEtp` (les trois derniers mois clos : `mois[]` `{mois, lab, ca, etp, caEtp, reseau, rang, sur}`, `seuil` de la Table KPI `ca-etp`, `heuresEtp`) — CA du mois (pvKpisMois) ÷ ETP planifiés (ep_stores_etp), le réseau = CA total ÷ ETP totaux des magasins qui ont les deux, un mois sans planning sans ETP deviné ; `structure` (les trois derniers mois clos : `categories[]` `{categorie, ca, part, partReste, ecart}` en % et en points, `ca`, `caReste`, `autres`, `moisLus` / `moisDemandes`) — `/consultant/shops/category-sales` un appel par mois pour tout le réseau, gravé (`vkCat:{AAAA-MM}`), le reste du réseau sans les entrées techniques. `canaux` (26/10/2026, les mêmes trois mois clos : `magasin` et `reste` `{ca{comptoir, b2b, cc, liv}, total, parts{…} en %, proSansTva, b2bAvecSansTva}` — les tickets des clients marqués pro sans TVA valide restent au comptoir, chiffrés à part avec la part B2B qu'ils donneraient, `reste.magasins`, `jours` / `joursLus`, `webshop`, `b2bMax` — le réglage `b2bMax` des visites, 40 —, `b2bStatut` ok, proche (à moins de 5 points), au-dessus, `motif`) — les jours dont la caisse est gravée (`svP{shop}:{jour}` : CA de tous les tickets, tickets des clients pro à TVA valide = B2B), le webshop (`coCommandes` : retrait = click & collect, livraison = livraison bureau), comptoir = caisse − B2B − commandes du webshop encaissées en caisse ; le reste du réseau sans les magasins au webshop muet. `manques[]` nomme un bloc incomplet (relu dans 5 min ; `canaux` quand le webshop du magasin n'a pas répondu). Gardé une heure (`vkKpi2:{shop}`), servi périmé six heures pendant le recalcul. L'année face à l'an passé et les six leviers, la tablette les lit aux routes du dashboard magasin (`/ventes/semaines?shop=&vue=annee&articles=1&_cache=900`, `/leviers/magasins?annee=&mois=&_cache=900`) et les dessine avec les cartes du dashboard, partagées dans `assets/js/cartes-magasin.js` (style tablette : `assets/css/cartes-magasin.css`). Code : `consultant/src/visites_kpi.php`, tests `consultant/bin/tests_visites_kpi.php`. |
| `GET /visites/taches/{shop}[?mois=AAAA-MM][&n=12]` | tous | **Les tâches du magasin mois par mois** (tablette, étape « Contrôles photo », 26/10/2026) : `mois[]` les n derniers mois (3 à 12, le plus récent d'abord) `{mois, lab, enCours, demandees, faites, jours, pct, notees, sous, moyenne}` — demandées et faites du relevé quotidien du panel (`con_tache_jour`, journées révolues : le mois en cours jusqu'à hier), notes du contrôle qualité (`mac_task_review` : notées, sous le seuil `signalement.seuil`, moyenne) ; `choisi` (d'office le mois en cours, ou le précédent s'il n'a encore rien) et `taches[]` ses tâches notées sous le seuil ou refusées `{jour, tache, note, commentaire, controleur, releveeLe, recidive, suite}` (ep_pwa_tasks_nc). Lu dans la base du cockpit seulement. |
| `GET /visites/outils/{shop}` | tous | **Les outils de gestion** (tablette, en tête du temps « Analyse », 17/11/2026, `consultant/src/visites_outils.php`) : `lu{}` ce que le cockpit lit tout seul, par outil — `tresorerie` (`panel_tresorerie_plan` : dernière mise à jour, soldes réels des quatre derniers dimanches), `commandes` (la lecture du panel gardée par Commandes et ventes, `cmdApi:{shop}`, sinon `client_order` : commandes sur 30 jours, passées encore ouvertes), `taches` (`con_tache_jour` sur 30 jours, notes de `mac_task_review`), `soir` (`panel_revue_soir` : soirs clôturés sur 30), `fournisseurs` (`material_order` : commandes sur 30 jours — le panel n'a pas de route) — chacun `{etat: ok\|att\|ko\|null, texte}`, absent si rien n'est lisible ; `rappel` (le texte de la marque). Le verdict part avec la visite : `PUT /visites/{id}` `{ outils: { items: { outil: { v: ok\|part\|ko\|na, com, lu } }, rappelLu } }` → `con_visite.outils` (JSON, `viOutils` : score sur 100, suivi 1, en partie ½, pas suivi 0, sans objet hors calcul) ; le rapport (`suOutilsHtml`), le courriel (`{outils_titre}`, `{outils}`, `{rappel}`), l'écran du bureau et la page du franchisé (`outils`) le reprennent |
| `GET /visites/budget/{shop}[?rafraichir=1]` | tous | **Le CA face au budget** (tablette, étape « KPI et santé du magasin », 26/10/2026) : `periodes{semaine, mois, trimestre, annee}` arrêtées à la VEILLE (`arrete`, le dernier jour clos), chacune `{lab, du, au, realise, attendu, objectif, ecartPct, manque, atteintePct, source, sansBudget[], incomplet, statut, reseau, rang, sur, motif?}`. Semaine et mois : les chiffres de Résultat (`ep_exploitation_periode`, la lecture du jour coupée à la veille ; un lundi la semaine passée, un 1er le mois passé) — réalisé = CA TTC encaissé, attendu = la part du budget des jours écoulés (pondération réseau des jours d'ouverture). Trimestre et année : les mois clos (CA `pvKpisMois` face au budget entier) plus le mois de la veille (Résultat) ; un mois clos sans budget ou sans vente sort des deux côtés (`sansBudget`, ses numéros), un mois clos non lu laisse l'étendue sans chiffre (`incomplet`, relu dans 5 min). Budget = `con_shop_month_perf.revenue_budget`, à défaut `ca_theorique` (`source` budget, theorique ou mixte). `ecartPct` = réalisé ÷ attendu − 1 ; `statut` ok (≥ 0), proche, sous (plus de `seuil` % sous l'attendu — le réglage `caOrange` des visites, 10 par défaut), sans (pas d'attendu) ; `rang` / `sur` parmi les magasins qui ont un écart sur la même étendue, `reseau` = Σ réalisés ÷ Σ attendus − 1. `sous[]` liste les étendues à justifier (le jour n'y entre jamais). Depuis le 26/10/2026 : l'étendue `jour` (la veille, Résultat du jour : CA face à l'objectif du jour) et, sur chaque étendue, le **mini P&L** `pnl` `{du, au, ca, coutMatiere(Pct), margeBrute(Pct), invendus(Pct), labour(Pct), overhead(Pct), net(Pct), avecInvendus, mois?, motif}` — jour, semaine et mois tels que Résultat (net = marge brute − invendus − personnel − frais généraux, à date) ; trimestre et année = les mois clos du P&L mensuel (`ep_perf`, sans les invendus) et le mois en cours de Résultat, un poste inconnu un mois restant inconnu ; `seuilsPnl` (food, labour, overhead de la Table KPI). Gardé 30 min (`vkBud:{shop}`), servi périmé 6 h. Code : `consultant/src/visites_kpi.php`, tests `consultant/bin/tests_visites_kpi.php`. |
| `GET /visites/cron?jeton=` | cron | l'horloge : escalade auto des P0 dépassés, rappels J-1 (18 h) et jour J (7 h), synthèse (7 h). Une fois par jour chacune (`visitesCron`). |
| `POST /visites` | consultant, admin | planifier : `client_id`, `shop`, `consultant`, `prevu_le`, `debut_h`, `duree_min`, `motif` (reguliere, asap, due, revisite), et depuis le 09/12/2026 `mode` (`sur_place` par défaut, `visio` ; il ne compte que pour un type `au_choix` : un type `sur_place` reste sur place, un type `visio` est en visio) et `visio_lien` (adresse http(s) de 500 caractères au plus, facultative). Refus 422 : « Une visio est toujours annoncée » (mode visio avec un type ou une annonce qui ne l'est pas) et « Lien de visio invalide ». Rejouable : même `client_id`, même visite. La visite garde, gelée à sa création, la checklist de son type (`con_visite.checklist`) ; un changement de type tant qu'elle est planifiée ou confirmée la gèle à nouveau. |
| `PUT /visites/{id}` | consultant, admin | `statut` (planifiee, confirmee, en_cours, terminee, annulee), créneau, et la review : `sentiment` 1..5 (énergie de l'équipe), `execution` (standards, raccourcis, ecarts), `clients` (satisfaits, mitiges, insatisfaits), `causes[]` (production, equipe, decor, prix, appro, accueil, hygiene, autre), `diagnostic` (pourquoi, vu et mesuré), `reco` (lue par le franchisé, reprise dans la synthèse), `positif`, `notes`, `budgetCa` (26/10/2026 : le CA sous le budget, noté avec le franchisé — `{pourquoi, pistes[3], horizon: mois|trimestre, echeance, ecarts{étendue: %}, arrete}` ; le serveur ajoute `qui`, `le`, `complet` ; null efface ; colonne `con_visite.budget_ca`, relu dans la visite et dans le rapport, section « Le chiffre face au budget »). `{id}` est l'identifiant ou le `client_id`. Depuis le 09/12/2026 il accepte aussi `mode` et `visio_lien` (mêmes refus 422 que `POST /visites`). Changer le mode ou le lien d'une visite planifiée ou confirmée met l'invitation du consultant à jour (courriel « Mise à jour », `LOCATION`) ; si l'ordre du jour est déjà parti, il repart au franchisé, à jour (date, heure, lien de visio ; un seul courriel même si la visite a aussi bougé), sinon il partira à J−n avec le lien. Il n'existe pas de `GET /visites/{id}` : une visite se relit par `GET /visites/app` (toutes les visites de la fenêtre), par la réponse de `POST /visites` et de `PUT /visites/{id}` (`visite`), et par `GET /suivi/preparation?visite=` et `GET /suivi/rapport?visite=` (`visite`). Lue ainsi, la visite rend `mode`, `visioLien` (null sans lien) et `checklist` (celle gelée à la création, null avant le lot). Le rapport automatique (lot 3, 10/12/2026) : un champ du rapport proposé par l'IA (`propose`) que la tablette écrit avec une autre valeur est validé au nom de `qui` (`valide`, `par`, `le`), comme dans `PUT /suivi/rapport/{id}` ; écrit vide (`''`, `[]`, `null`, sentiment 0 — la tablette qui termine renvoie son état local), il garde la proposition et reste `propose` (revue finale du lot 3 : vider n'est pas corriger). |
| `DELETE /visites/{id}` | admin | effacer une visite (11/11/2026, demande de Sam), à n'importe quelle étape : la visite, ses réponses (`con_visite_point`), ses photos (`con_visite_photo` et leurs fichiers sous `uploads/visites/`, y compris les photos de correction des points nés pendant elle), ses points et leur historique (`con_visite_action`, `con_visite_action_evt`), les tâches de son type (`con_consultant_tache`), son enregistrement (lot 3 : sa ligne de `con_visite_transcription` et son dossier d'audio). Une photo de cette visite qui servait de preuve à un point d'une autre visite est détachée (`photo_id` à NULL), le point reste. Une visite à venir (planifiée ou confirmée, aujourd'hui ou plus tard) est d'abord annulée comme par `PUT statut annulee` : l'agenda du consultant reçoit l'annulation, le franchisé d'une visite annoncée qui avait reçu l'ordre du jour est prévenu. → `{ ok, efface {id, shop, court, reponses, photos, points, taches}, suite }` ; 404 si inconnue. Journalisé. Sans retour possible : l'écran demande confirmation. |
| `GET /visites/remise-a-zero` | admin | (19/11/2026, Sam : « mettre à zéro, effacer toutes les visites, c'étaient des tests ») le compte de la remise à zéro, sans rien toucher : `compte` {visites, parStatut{}, magasins, du, au, rapports (déjà envoyés), reponses, photos, points, taches, missions} et `confirmer: "EFFACER"`. Écran : Qui fait quoi, carte « Remettre les visites à zéro ». |
| `POST /visites/remise-a-zero` | admin | `{ confirmer: "EFFACER", attendu: <compte.visites>, qui }` — efface TOUTES les visites, comme `DELETE /visites/{id}` pour chacune (réponses, photos et leurs fichiers sous `uploads/visites/`, y compris les corrections de leurs points, points et historique, tâches `con_consultant_tache`, missions du helpdesk `con_hdk_mission`, transcriptions `con_visite_transcription` et dossiers d'audio), en une transaction, **sans prévenir personne** : ni annulation d'agenda, ni courriel au franchisé. Restent les points nés hors visite (détachés d'une photo effacée), le client mystère, le fil, les réglages, le journal ; le compteur des numéros de visite continue. 400 sans le mot ; 409 si le nombre a changé depuis le compte (`compte` à jour rendu). → `{ ok, efface {…compte, fichiers}, reste }`. Journalisé. Banc : `consultant/bin/tests_visites_remise.php` (SQLite). |
| Le score de la visite (26/10/2026, maquette A) | — | `viScore` (src/visites_questions.php) et `scoreDe` (visites.js), la même règle : sur 100, Σ poids × réussite / Σ poids sur les questions qui comptent et ont une réponse (conforme 1, écart 0, une note au prorata (note − 1) / 4, un pourcentage pour sa valeur ; hors score le texte libre, « ne compte pas », N/A, sans réponse ; les obligatoires `oblig_…` comptent ensemble pour une question). Pas de score pour un suivi ou une revisite. Figé dans `con_visite.score` (JSON : score, n, modules[] {id, nom, nom_nl, score, n}, le) quand la visite se termine, et recalculé si une réponse arrive ensuite ; `viVisiteLigne` le rend. Comparé à la dernière visite terminée **du même type**. `GET /suivi/rapport` rend `score` {actuel, precedent {id, le, score}} ; le rapport au franchisé (4 langues) porte le bloc « Score de la visite » sous l'en-tête. La tablette ne le montre qu'à l'étape Fin, avant les signatures (visite précédente → cette visite, module par module, FR ou NL). |
| `PUT /visites/{id}/points` | consultant | `points[]` : `ref`, `module`, `libelle`, `etat` (ok, ko, na), `note` 1..5, `valeur` (% planogramme), `commentaire`, `causes[]`, `reponse` (26/10/2026 : le code d'un choix unique, la liste des codes d'un choix multiple, un nombre, un texte — colonne `con_visite_point.reponse`, JSON). La tablette pose aussi `etat` d'après la réponse (un choix marqué écart, un nombre hors des bornes : ko), si bien que les points faits, les écarts, les revisites et les points à travailler se lisent comme avant. Idempotent par (visite, ref). |
| `POST /visites/photos` | tous | `client_id`, `shop` ou `visite_id`, `ref`, `plan_id`, `genre` (jour_facade, jour_interieur, jour_arriere, point, avant, apres, correction, msp, signature — le franchisé, sig_consultant — le consultant (26/10/2026) ; les deux signatures vont côte à côte dans le rapport, jamais dans ses photos), `data` (data-URL ≤ 2 Mo, JPEG/PNG/WebP), `prise_a`, `lat`, `lng`. Fichier sous `uploads/visites/{shop}/`. |
| `POST /visites/{id}/accord` | consultant, admin | (10/12/2026, lot 3, rapport automatique, `consultant/src/visites_audio.php`) `{ par }` : l'accord d'enregistrement du franchisé, horodaté (`con_visite.enreg_accord_le` maintenant, `enreg_accord_par` ≤ 120 caractères). Rejoué, la première heure et le premier nom restent (`deja: true`). → `{ ok, deja, visite }` ; 404 visite inconnue ; 422 « Qui donne l’accord ? » (`par` vide) et « Cette visite n’a pas de rapport automatique ». Journalisé une fois. |
| `POST /visites/{id}/audio?segment=&index=` | consultant, admin | (10/12/2026, lot 3) une tranche d'audio en **corps brut** (`Content-Type: audio/webm`, `audio/ogg` ou `audio/mp4`, paramètres comme `;codecs=opus` admis), 5 Mo au plus. `segment` : `[a-z0-9]{1,16}` (une session d'enregistrement : une tablette rechargée en ouvre un nouveau ; la tablette le nomme `s<numéro><une lettre et 3 caractères tirés au sort>`, `s1k2x9`, pour que deux appareils ou une tablette qui a perdu son compteur n'en ouvrent jamais deux du même nom — revue finale) ; `index` : 0 à 99999. Rangée hors web sous `prive/visites-audio/<visite>/<segment>-<index sur 5 chiffres>.<ext>` (réglage `visitesAudioDossier`). Une tranche déjà reçue → 200 `{ ok, deja: true, fichier }` sans rien réécrire. Pose `con_visite_transcription.derniere_tranche_le` ; la première tranche crée la ligne au statut `enregistrement`, une tranche en retard ne change jamais le statut (`a_transcrire`, `echec`). Une fois la transcription faite (`transcrite`, `brouillon`) ou l'audio effacé (`audio_efface_le`), une tranche répond 200 `{ ok, ignoree: true, raison }` sans rien écrire. → `{ ok, fichier, octets }` ; 404 ; 409 « Pas d’accord d’enregistrement pour cette visite » (ou visite sans rapport automatique), aucun fichier ; 413 trop lourde ; 415 sorte refusée ; 422 segment, index illisibles, tranche vide, ou segment `f<n>` (réservé au fichier déposé). |
| `POST /visites/{id}/audio/fin` | consultant, admin | (10/12/2026, lot 3) `{ segments: { s1k2x9: 63, s2b7q3: 6 } }` : le nombre de tranches de chaque segment → `con_visite_transcription.segments_attendus`, ajoutés à ceux déjà attendus (le `f1` d'un fichier déposé et les segments d'une autre tablette sur la même visite y restent, 12/12/2026) ; tant qu'un segment reçu n'a pas sa fin, la visite n'est pas transcrite (au plus 2 h après la dernière tranche). → `{ ok, segments }` ; 404 ; 409 sans accord ; 422 segments absents ou illisibles. |
| `POST /visites/{id}/audio/fichier?depot=&index=&total=` | consultant, admin | (10/12/2026, lot 3 ; en morceaux depuis la revue finale du lot) le repli de la visio (« Déposer un fichier audio » de la carte Visio de `controle/`, Task 6 ; « Enregistrer l’appel » y passe, lui, par `audio?segment=&index=` comme la tablette, le son de l’onglet et le micro mélangés). Un export de visio pèse 30 à plusieurs centaines de Mo : l'écran le découpe en morceaux de 5 Mo au plus (`Blob.slice`), envoyés l'un après l'autre en **corps brut** (`Content-Type` `audio/*` ou `video/mp4` ; extension d'après `VA_FICHIER_EXT`, variantes comprises — `audio/x-aac`, `audio/vnd.dlna.adts`, `audio/aiff`, `audio/x-ms-wma`… — ; une autre sorte `audio/*` prend l'extension tirée de son nom, `vaFichierExt`, et part à Scribe en `application/octet-stream`, 11/12/2026 : avant, `.audio` annoncé `audio/webm`). `depot` : `[a-z0-9]{1,16}`, tiré au sort par l'écran pour ce dépôt ; `total` : 1 à 99999 ; `index` : 0 à `total` − 1. Mêmes règles qu'une tranche : 5 Mo au plus, un morceau déjà reçu → 200 `{ ok, deja: true, fichier }` sans rien réécrire. Rangé en segment `f1` (`f1-<index sur 5 chiffres>.<ext>`), mis bout à bout à la transcription ; `segments_attendus.f1` = `total`. Un autre `depot` qui commence (morceau 0) remplace le fichier déposé avant lui (ses morceaux effacés, statut `enregistrement` jusqu'à ce que le nouveau soit complet) ; un morceau d'index > 0 d'un dépôt ainsi remplacé répond 409 `{ error: « Un autre fichier a été déposé pour cette visite pendant l’envoi : celui-ci n’est pas gardé. », remplace: true }` sans rien écrire (11/12/2026 : deux dépôts en même temps s'effaçaient l'un l'autre ; un verrou par visite sérialise les morceaux) ; quand les `total` morceaux sont là, statut `a_transcrire`, et `audio_efface_le`, `essais`, `erreur` remis à zéro (un nouvel audio). Après la transcription (`transcrite`, `brouillon`, ou l'audio effacé), un morceau d'index > 0 d'un dépôt inconnu répond 200 `{ ok, ignoree: true, raison }` sans rien écrire (un nouveau dépôt commence toujours par le morceau 0). → `{ ok, fichier, octets, recus, total, complet }` ; 404 ; 409 sans accord, ou dépôt remplacé (`remplace`) ; 413 morceau trop lourd, ou fichier trop lourd (`total` × 5 Mo au-delà du réglage `visitesAudioFichierMo`, 1 Go par défaut : « fichier trop lourd : 1 Go au plus », dès le premier morceau, rien d'écrit, 11/12/2026) ; 415 sorte refusée ; 422 dépôt, index, total illisibles, `total` différent de celui du dépôt en cours, ou morceau vide. L'écran dit « <nom> · envoi… 3 / 12 », puis « reçu, transcription en cours » seulement quand le dernier morceau répond `complet` (sinon « le fichier n’est pas arrivé en entier : déposez-le de nouveau », ou, `ignoree`, « la transcription de cette visite est déjà faite… »), ou le message du serveur (`error`). |
| `GET /visites/app` · rapport automatique | tous | (10/12/2026, lot 3) chaque visite rend `rapportAuto` (booléen, figé à la création : celui de son type, que ni un autre type ni un type modifié ne changent) et `enreg` `{ accordLe, accordPar, statut, tranches }` (`statut` et `tranches`, le nombre de fichiers reçus, seulement après l'accord ; sinon `null` et 0). |
| `GET /visites/audio/cron?jeton=` | cron | (10/12/2026, lot 3, `consultant/bin/visites_audio_cron.sh`, toutes les 5 minutes, jeton `visitesJeton`) l'horloge de la transcription : **une** visite par passage, la plus ancienne prête (`vaPrete` : un fichier déposé, `a_transcrire`, la visite n'étant plus `en_cours` — en cours, 12 h après le dépôt (revue finale : un brouillon écrit avant « terminer » serait repassé par les champs vides de la tablette) ; ou visite terminée avec toutes les tranches des segments attendus ; ou fin jamais reçue : dernière tranche il y a plus de 2 h pour une visite qui ne tourne plus, plus de 12 h pour une visite encore `en_cours`). Chaque segment (`f1`, puis `s1…`, `s2…` par numéro, puis par la part tirée au sort ; un ancien nom `s1` avant les autres de son numéro), ses tranches mises bout à bout, part à ElevenLabs Scribe (`shared/src/elevenlabs.php` : `POST {elevenlabsUrl}/v1/speech-to-text`, `model_id` scribe_v2, `diarize`, `tag_audio_events` false, sans `language_code`, `keyterms` : magasin, franchisé, qui a donné l'accord, consultant, produits de la checklist ; clé `erpCle('elevenlabs_api_key')`). Gardé dans `con_visite_transcription` : `texte`, `segments` (par locuteur `{locuteur: "s1:speaker_0", debut, fin, texte}`, décalés de la durée des segments d'avant), `locuteurs`, `langue`, `duree_s`, `modele`, `cout_usd` (0,40 $ l'heure), statut `transcrite` ; puis le dossier d'audio est effacé (`audio_efface_le`, posé seulement si l'effacement a réussi ; sinon la purge le reprend et le pose). Un échec : `essais` + 1 et `erreur` ; au deuxième, statut `echec`, journalisé, l'audio attend la purge. Puis, dans le même passage, le brouillon de la plus ancienne visite `transcrite` (`vaBrouillon(int $visite)`, lot 3, tâche suivante), puis la purge : le dossier d'une visite qui n'existe plus, et celui dont le dernier fichier a plus de `visitesAudioJours` jours (7). Un seul passage à la fois (`GET_LOCK`). → `{ ok, transcrite (id ou null), resultat {ok, erreur}, brouillonDe, brouillon {ok, erreur}, purges }` ; 403 jeton invalide. |
| `POST /plans` | consultant, admin | un plan ou `plans[]` : `client_id`, `shop` ou `visite_id`, `ref`, `titre`, `detail`, `priorite` (P0, P1, P2), `assigne` (franchise, equipe, consultant, admin), `echeance`, `campagne_id` (la campagne que l'action sert, en pastille sur l'action). Push au franchisé. |
| `PUT /plans/{id}` | tous | `statut` + `role` : transitions permises par rôle (franchisé : ouvert/reprendre → attente ; admin et consultant : attente → valide ou reprendre, valide → ferme, ouvert → escalade, …), `retour` (à reprendre), `escalade_motif`, `photo_client_id`, et le contenu (`campagne_id` compris) pour consultant et admin. 409 si le passage est refusé. Push à qui de droit. |
| `POST /msp` | consultant, admin | `shop`, `mois` AAAA-MM, `rubriques{}` (/20), `total`, `commentaires`, `fichier` (data-URL PDF ≤ 8 Mo). Un rapport par boutique et par mois. |
| `PUT /equipe/{shop}` | consultant, franchisé | `effectif`, `prevu`, `departs`, `releve_le`. |
| `PUT /visites/reglages` | admin | `checklist[]` (modules produit, hygiene, visuel, planogramme, assortiment, msp, avec `nom_nl` ; questions `ref`, `libelle`, `libelle_nl`, `aide`, `aide_nl`, `photo`, `type` — etat (OK / Écart / N/A), ouinon, note, pct, nombre (`min`, `max`, `unite`), choix et multi (`choix[]` {code, fr, nl, ko}), texte ; sans type, `pct` vaut pourcentage — ; `score` (compte dans le score, vrai par défaut, jamais pour le texte) et `poids` 1 à 3 — normalisées par `consultant/src/visites_questions.php`), `seuils{}`, `frequence{shop: jours}`, `photos{}` (27/10/2026 : les questions des photos du jour, module fixe `photos` — `jour_facade`, `jour_arriere`, `jour_interieur`, ni ajoutées ni retirées ; même forme de question, photo toujours attendue ; réglage `visitesPhotos`, commun à tous les types de visite). La réponse à une photo s'écrit comme un point (`PUT /visites/{id}/points`, `module: photos`, `ref` = le genre) ; elle compte dans le score (en tête) et ses écarts vont au rapport comme ceux de la checklist. `GET /visites/app` rend `photosQuestions{}`, `GET /visites/reglages` `photos{}`. `GET /visites/app` rend la checklist typée, complétée du néerlandais livré là où le français est d'origine, `typesReponse` et `langues{shop: fr\|nl\|en\|de}` (la langue du magasin, Qui fait quoi sinon sa région) : la tablette ouvre la checklist dans cette langue, FR \| NL en tête de l'étape. Le cadre de visite (`PUT /visites/cadre`, types) prend les mêmes questions. |
| `PUT /visites/reglages` · formulaire | admin | (10/12/2026, lot 2 des visites) quand la Régulière a son formulaire TF Buddy (`visitesTypes`, `formulaire`), `checklist` ne s'écrit plus ici : renvoyée telle que reçue (la liste standard de `GET /visites/reglages`, ou la checklist résolue de `GET /visites/app`), elle passe sans rien écrire ; changée, l'envoi entier est refusé en 422 « Le formulaire de la Régulière se règle dans Types de visite », rien n'est écrit. Photos du jour, charte, seuils et fréquences restent réglables (la tablette n'envoie alors plus `checklist`). Un point `type` `aucune` (« sans réponse ») ne compte jamais dans le score (`viReussite`, `scoreDe`) ni dans les écarts. |
| `PUT /visites/reglages` · `charte{}` | admin | (31/10/2026) la **charte de communication** : module fixe `charte` (`nom`, `nom_nl`, `points[]`), un support de communication par question — affiches, leaflets, bâches, billboard, vitrophanie, chevalet, PLV, menu board, emballages, tenues, supports hors charte. Les supports s'ajoutent, se retirent et se renomment (`ref`, `libelle`, `libelle_nl`, `aide`, `aide_nl`, `score`, `poids`, `lieu` : `ext` au tour de l'extérieur, `int` à l'intérieur) ; le type est toujours `ouinon` et la photo toujours exigée (`photoExigee`) ; `pasIci` (vrai par défaut, faux pour « Aucun support hors charte ») propose la troisième réponse « Pas ce support ici », écrite `etat` na : sans photo, hors score, ni écart ni point proposé ; `commentaireNon` (toujours vrai) : un Non sans commentaire laisse le support à remplir à la tablette — le commentaire part avec l'écart dans le rapport et le point proposé — `viCharteNormalise`, réglage `visitesCharte`, les supports livrés tant qu'il n'existe pas ; vide, le module sort des visites. Rendu par `GET /visites/app` (`charte`) et `GET`/`PUT /visites/reglages`. Ajouté à toute visite qui n'est ni un suivi ni une revisite ; à la tablette, deux étapes (dehors, dedans) qui ne se remplissent qu'avec, pour chaque support, la photo ET Oui / Non. Les réponses s'écrivent comme des points (`PUT /visites/{id}/points`, module `charte`) : elles comptent dans le score, un Non part dans le rapport et dans les points proposés. |
| `POST /visites/tick` | admin | l'horloge tout de suite (`force` : sans attendre l'heure). |

Feu tricolore (`seuils`, la première règle qui s'applique) : 🔴 P0 ouvert
plus de `p0Jours`, Google sous `googleCible − googleRouge`, planogramme sous
`planoRouge`, rubrique MSP sous `mspAlerte` ; 🟡 P0 ou P1 ouvert, Google sous
la cible, deux avis ≤ 2/5 sur 30 jours, planogramme sous `planoOrange`, visite
due (fréquence par boutique), CA sous −`caOrange` % seulement si `caSeul` ;
🟢 sinon.

Tables : `con_visite`, `con_visite_point`, `con_visite_photo`,
`con_visite_action`, `con_visite_action_evt`, `con_msp`, `con_equipe_releve` ;
réglages `visitesChecklist`, `visitesSeuils`, `visitesFrequence`,
`visitesJeton`, `visitesCron`. Abonnements push : `shop_id` = la boutique
(franchisé), `c:{consultant}` ou `admin`.

Écrans du consultant : la fiche de visite ouvre le **contrôle guidé**
(`#controle/{id}`), un seul écran vertical, étape après étape, rangées en six
temps depuis le 26/10/2026 — extérieur, intérieur, suivi de projet, analyse,
développement, météo et fin (détail : `consultant/docs/suivi-franchises.md`) ; chaque étape
se replie une fois faite. Le franchisé n'a pas de page à part : deux onglets de son dashboard magasin
montent le module, en **consultation**. « Campagne » (`?vue=campagne`, écran
`v_campagne`) : la carte « Objectif de campagne » (clients, N-1, objectif, la
trajectoire cumulée, le CA, les autres campagnes en une ligne), rien d'autre.
« Plan d'action » (`?vue=actions`, écran `v_plans`, où mènent
les notifications push) : la liste des actions à faire puis des fermées, la
campagne qu'une action sert en pastille, ce que le consultant a vu, l'historique
des visites. Pas de photo ni de changement de statut depuis ces onglets : ils
restent au consultant et à l'admin.

Hors ligne (module `assets/js/visites.js`) : la lecture `/visites/app` est
gardée en IndexedDB ; chaque écriture porte un `client_id`, est appliquée à
l'écran, mise en file et rejouée au retour du réseau ; les photos sont
réduites sur l'appareil (bord long 1600 px, JPEG 0,7, EXIF retiré) avant
d'entrer dans la file.


### `/verification/recettes` — les recettes douteuses ou manquantes (Vérification, lot 1, 31/10/2026)

Plan : `consultant/docs/plan-verification.md` § 3.5 ; maquette : `consultant/docs/maquettes/verification/e.png` ; code :
`consultant/src/verification.php`, écran `#/verification/recettes` (`verification-vals.js`, `verification-tpl.js`,
`verification.css`) ; tests : `php bin/tests_verification.php`.

`GET /verification/recettes[?rafraichir=1]` applique dix règles, magasin par magasin, aux produits vendus des
trente derniers jours (aujourd'hui exclu) et rend la liste classée par CA concerné. Lecture seule : rien n'est écrit
au panel. L'analyse est gardée une heure (`ceo_app_setting` `vfAnalyse`) ; `rafraichir=1` la recalcule et lit
jusqu'à 16 recettes de plus (`VF_BUDGET_DEMANDE`). Le cron horaire (`/rapports/cron`, champ `verification`) en
lit 120 par passage (`VF_BUDGET_CRON`) : le panel ne tient que quatre lectures de front.

Sources :

- les ventes : les tickets gravés par la moisson (`svP{magasin}:{jour}`, `p[heure][produit ou produit:portion] =
  [nom, quantité, CA TTC, coût]`), jamais relus ici ; une portion compte pour son produit ;
- `/shops/{id}/products/available` : `id_recipe`, `recipe_cost_net`, `portion_price_net` (sinon le TTC ÷ TVA),
  `is_divisible`, `portion_size`, la catégorie — prix de la pièce entière = prix de la portion ÷ `portion_size` ;
- `/shops/{id}/recipes/{recette}/cost`, lu UNE fois par recette (dans le magasin qui la vend le plus) et gardé
  24 h (`vfRec:{recette}`) : `elements` (sous-recettes dépliées sur 4 niveaux), `required_quantity`, `unit_name`,
  `price_net`, `calculated_req_price_net`, `yield_quantity`, `cost_net`, `cost_complete` ;
- `/shops/{id}/materials` (par `mfMatieresApi`) : `base_unit_price_net` de chaque matière dans chaque magasin ;
- `/shops/{id}/material-inventory`, gardé 6 h (`vfStock:{magasin}`) : les matières en stock (`current_quantity`
  > 0, `exist_in_inventory`), pour les matières jamais en recette.

Les règles (`VF_REGLES`) :

| Code | Nom | Se déclenche quand |
|---|---|---|
| `sans` | Pas de recette | le produit vendu n'a pas d'`id_recipe` (ou n'est dans aucun products/available) |
| `form` | Formule sans ses produits | une formule ou promotion (voir plus bas) vendue sans recette : un seul article sur le ticket, ses produits n'y sortent pas et leur matière quitte le stock sans vente. Ils doivent y figurer, chacun à prix réduit (promotion `BUNDLE_PROMOTION` du panel : `bundle_price`, articles) — demande du 31/10/2026 |
| `vide` | Recette vide | la recette lue n'a aucune ligne |
| `prix` | Matière sans prix | une matière de la recette n'a pas de prix (ou pas de ligne) dans `/materials` d'un magasin qui vend le produit |
| `inv` | Coût invraisemblable | `recipe_cost_net` du magasin à 0, ou ≥ prix HT, ou sous `production.coutRatioMin` (5 %) du prix HT |
| `reseau` | Coût hors norme du réseau | plus de 40 % d'écart à la médiane des AUTRES magasins (deux au moins) |
| `unite` | Unité suspecte | coût hors des bornes ET une ligne pèse plus de la moitié du coût ET ×1000 ou ÷1000 de cette ligne ramène la pièce entre 5 % et 80 % du prix HT |
| `rend` | Rendement à zéro | `yield_quantity` vaut 0 (vide = 1, comme partout dans le cockpit) |
| `port` | Portion sans fraction | `is_divisible` = 1 et `portion_size` vide, nul ou ≥ 1 |
| `orph` | Matière jamais en recette | en stock, employée par aucune recette vendue — jugée seulement quand 95 % des recettes sont lues ; emballages, hygiène et entretien écartés (`VF_HORS_RECETTE`) |

**Formules et promotions** (31/10/2026 : gardées dans la liste, un interrupteur devant la liste les masque) : la
catégorie du produit ou le groupe de sa catégorie contient « bundle », « promo » ou « formule » (products/available,
sinon `panelCatalogueComplet` pour les produits qu'aucun magasin ne propose plus) ; ou le nom a la forme d'une offre
(`VF_FORMULE_NOM` : « 2 Cookies », « 2x Merveilleux », « 5 +1 | … », « Sandwich (10 + 5) », « Promotie … »). Chaque
ligne porte `formule` ; `couverture.horsFormules` est la même couverture sans elles, `couverture.formules` leur CA.

Une même pièce ne porte que l'explication la plus précise : `vide`, `unite` ou `prix` effacent `inv` et `reseau` ;
`inv` efface `reseau`. La couverture compte, dans le CA des trente jours, ce qui passe par une pièce sans aucune règle
(une recette pas encore lue compte, mais `caARelire` le dit).

```json
{ "lignes": [ { "cle": "prix:2500003", "regle": "prix", "nomRegle": "Matière sans prix", "pid": 2500003, "rid": 580, "mid": null,
                "nom": "Merveilleux", "cat": "Entremets - Individuel", "detail": "2 matières sans prix à Sombreffe : Sucre glace, Blancs d’œufs.",
                "ca": 1980.0, "magasins": ["Sombreffe"], "shops": ["5"], "depuis": "2026-09-20", "formule": false },
              { "cle": "orph:m950", "regle": "orph", "pid": null, "mid": 950, "nom": "Sucre perlé", "ca": 0, "valeur": 11.2, "…": "…" } ],
  "total": 37,
  "couverture": { "caTotal": 126850.0, "caFiable": 118730.0, "caManquant": 8120.0, "caARelire": 0, "pct": 93.6, "partTop10": 72, "produits": 35,
                  "horsFormules": { "caTotal": 118076.0, "caFiable": 109956.0, "pct": 93.1, "…": "…" }, "formules": { "ca": 8774.0, "produits": 1 } },
  "parRegle": { "sans": 8, "form": 1, "vide": 3, "prix": 8, "inv": 5, "reseau": 4, "unite": 3, "rend": 2, "port": 2, "orph": 2 },
  "regles": [ { "code": "sans", "nom": "Pas de recette", "explication": "…" } ],
  "recettes": { "vendues": 312, "lues": 312, "orphJugees": true, "aLire": 0, "luesCePassage": 0, "complet": true },
  "corrigees": { "n": 4, "depuis": "2026-10-10" },
  "magasins": [ { "id": "4", "nom": "Halle", "joursLus": 30 } ],
  "periode": { "du": "2026-10-01", "au": "2026-10-30", "jours": 30 },
  "seuils": { "coutRatioMin": 0.05, "ecartReseau": 40, "partUnite": 0.5 },
  "lienRecette": "", "lu": "2026-10-31T18:40:00+01:00", "cache": { "le": "…", "age": 120 }, "source": "…" }
```

- Sans compte panel : `{ "indispo": true, "motif": "…", "lignes": [], "total": 0 }`.
- `lienRecette` : le réglage `verifLienRecette` (`ceo_app_setting`), une adresse du panel avec `{rid}` — vide par
  défaut, l'écran montre alors « recette 580 » ; posé, il devient « Ouvrir au panel ↗ ».
- Le registre `con_verif_recette` (créé au premier appel) : `cle`, `regle`, `product_id`, `material_id`, `nom`,
  `detail`, `ca_30j`, `magasins`, `premier_vu`, `dernier_vu`, `resolu_le`. Un signalement qui disparaît d'une analyse
  COMPLÈTE (toutes les recettes lues) est noté résolu ce jour-là ; `corrigees` compte ceux des trente derniers jours.
- La liste est pour le CEO seul (décision du 31/10/2026) : l'écran l'exporte en CSV, il ne l'envoie pas.

`GET /verification/recettes/sonde?shop=4[&pid=]` (lecture seule, pour mesurer) : les clés d'une ligne de
products/available et celle du produit demandé, sa recette telle que `/cost` la rend (trois premières lignes), une
ligne de `/materials` et de `/material-inventory`, et la dernière erreur du panel.


`GET /verification/recettes/fiche?pid=[&shop=]` (31/10/2026) : la recette d'un produit, ouverte au clic sur son nom dans
la liste — `recette` (`nom`, `rendement`, `total`, `luDans`, `lignes[]` : `mid`, `nom`, `q`, `u`, `cout`, `sous`, `part`,
`prixMagasins` {magasin : prix | null (sans prix) | "inconnu"}), `magasins[]` (`cout`, `prixHt`, `coef`, `food`,
`divisible`, `part`), `signalements[]` (les lignes de la liste pour ce produit), `lienPanel`. Lecture seule. Le lien
mène à la page produit du panel, `/panel/products/{pid}` (mesuré : la route existe, `/panel/recipes/{id}` rend 404) ;
le réglage `verifLienRecette` (avec `{pid}`) le remplace. La correction depuis le cockpit attend la mesure du format
de `PATCH /recipes/{id}` : la sonde rend désormais `recetteBrute` (`/recipes/{id}`) et `produitBrut` (`/products/{id}`).

`GET /verification/recettes/source?chemin=` (04/12/2026, pour l'outil `recette_produit` de Troop : la recette d'un produit
pour un nombre de pièces) : lecture seule, un relais vers le panel avec le compte du cockpit, pour trois chemins et rien
d'autre (`VF_SOURCE_CHEMINS`) — `/shops/{id}/products/available` (les produits du magasin, réduits à `id`, `name`,
`base_name`, `category_name`, `id_recipe`, `is_active`, `grouped_allergens` : ni prix, ni stock, ni coût),
`/shops/{id}/recipes/{recette}/cost` (rendement, lignes, sous-recettes) et `/recipes/{recette}` (ses étapes). Réponse :
`{chemin, data}` ; 400 pour tout autre chemin (jamais `/recipes/flatten`, qui reconstruit les index, ni la liste
`/recipes`), 502 si le panel ne rend rien, 503 sans compte du panel. Le calcul (trouver le produit, multiplier les
quantités) est chez Troop (`trooper/src/recettes.php`), pas ici.

### `/verification/recettes/*` — corriger d'ici (Recettes à corriger, 13/11/2026)

Code : `consultant/src/verification_correction.php` (préfixe `vrc`) ; écran : `verification-correction-vals.js`,
`verification-correction-tpl.js` ; tests : `php bin/tests_verification_correction.php` (faux panel). Session du cockpit
seulement (CEO).

Le cockpit **écrit au panel** avec son compte consultant. Les routes d'écriture du panel n'ont pas de contrat dans le
swagger (« runtime routes ») : chaque écriture lit l'objet (`GET /recipes/{id}`, `/subrecipes/{id}`, `/products/{id}`,
`/product-portions/{id}`), ne change que la clé visée dans la forme lue (la liste `materials` ou `subrecipes` entière, une
quantité changée ; `yield_quantity` ; `id_recipe` ; `portion_size`), envoie **les seules clés changées** en `PATCH` sur le
même chemin, puis relit et constate. Résultats : `ok` (relu), `sans_effet` (2xx, mais la relecture ne montre pas le
changement), `refuse` (4xx/5xx, message du panel), `local` (rien au panel).

| Route | Corps / paramètres | Rend |
|---|---|---|
| `POST /verification/recettes/corriger` | `{geste, apercu?, cle?, pid?, nom?, shop?, rid?, …}` — gestes : `quantite` (`mid`, `sous?`, `q` ou `facteur`), `recette` (`changements[]` : `{type: qte\|retirer\|ajouter\|rendement, objet: recette\|sousRecette, id, cle: m12\|s7, q?, n?, mid?, source?}`), `rendement` (`n`), `copier` (`source`), `rattacher` (`rid`), `portion` (`fraction`), `prix` (`mid`, `prix`), `recalculer`, `horsRecette` (`cle` orph:…) | `apercu` : `{apercu, resume, ecritures[{methode, route, corps, annulable}]}` sans rien écrire ; sinon `{ok, ecritures[ligne du registre], liste}` — `liste` = l'analyse recalculée (même forme que `GET /verification/recettes`), `null` si rien n'a pris |
| `POST /verification/recettes/annuler` | `{id}` | réécrit le corps inverse par la même route, relit ; `{ok, ecritures, liste}` |
| `GET /verification/recettes/registre[?pid=]` | — | `{lignes[{id, le, geste, pid, nom, objet, objetId, methode, route, resume, http, resultat, resultatNom, message, coutAvant, coutApres, annulable, annuleDe, annulePar}], liens, formatPrix}` |
| `GET /verification/recettes/edition?rid=&pid=` | — | `{ok, objets[{type, id, nom, rendement, cleRend, modifiable, cles, lignes[{cle, mid, nom, q, u, cleQte, coutPiece}], sous[{cle, id, nom, q, u}]}], matieres[{mid, nom, u, source}], modeles[{rid, nom, recette, lignes}], coutPiece, luDans, liens}` |
| `GET /verification/recettes/candidats?nom=` | — | `{candidats[{rid, nom, score, libre, pareil}], recettes, motif}` (liste `GET /recipes` gardée 24 h) |
| `PUT /verification/recettes/liens` | `{produit, recette, sousRecette, matiere, portion, formatPrix?{methode, route, corps}}` | modèles d'adresse du panel (`{pid}`, `{rid}`, `{mid}`, `{sid}`, `{sous}`), réglage `verifLiens` ; route du prix, réglage `vrcFormatPrix` |

**Mesuré le 13/11/2026** (sonde en ligne, recette 489 « Wrapps - Poulet & Parmesan ») : `GET /recipes/{id}` rend `{id,
name, id_product, materials[], subrecipes[], preparation_types, preparation_steps, *_photo_path}`. Une ligne de matière :
`{connection_id, id (la matière), quantity ("2.00", en texte), waste_amount_perc, name, id_unit, unit_name, category_name}` ;
une ligne de sous-recette : `{connection_id, id (la sous-recette), quantity, name, id_unit, unit_name}`. **Pas de
rendement** dans la recette (seul `/cost` rend `yield_quantity`) : le geste `rendement` refuse alors d'écrire et renvoie au
panel. Une ligne reprise d'une autre recette (ajout, copie) part **sans son `connection_id`**. `GET /products/{id}` porte
`id_recipe` (le geste `rattacher`).

**Règle `tarif`** (14/11/2026) : « prix en retard sur le fournisseur ». `vfRefFournisseurs` lit, pour chaque magasin, la liste
de prix EN VIGUEUR du premier fournisseur lié qui chiffre la matière (même lecture que `vmpOptions`) ; un écart de plus de
`VF_ECART_TARIF` (10 %, décidé le 14/11 ; 2 % au départ) au prix du magasin signale le produit, avec `corr {sid, magasin, matieres[{mid, nom, u, prix, ref,
fournisseur, depuis, shops (les magasins en retard au même prix de référence), alignes}], coutAvant, coutApres}`. Le geste
proposé est `prix` (les magasins en retard, au prix du fournisseur). Le coût qui entre dans la médiane du réseau (règle
`reseau`) est le coût au prix du fournisseur : un magasin à jour n'est plus « hors norme » parce que d'autres sont en retard.

`GET /verification/recettes` porte en plus `liens` (les modèles d'adresse) et, sur chaque ligne, `corr` : ce qu'il faut
pour proposer le geste (`unite` : `mid`, `matiere`, `sous`, `facteur`, `q`, `u`, `coutAvant`, `coutApres` ; `prix` : `sid`,
`magasin`, `matieres[{mid, nom, u, propose (médiane des autres magasins), min, max}]` ; `port` : `sid`, `fraction` lue
dans le nom, `cout` ; `reseau` : `sid`, `magasin`, `cout`, `mediane` ; `rend` : `cout`). Les matières marquées « hors
recette » (réglage `vfHorsRecette`) ne remontent plus. Mesuré le 13/11 : au panel, `/panel/products/{id}`,
`/panel/recipes`, `/panel/subrecipes` et `/panel/materials` existent (renvoi à la connexion) ; les pages de détail d'une
recette ou d'une matière ne se devinent pas (le panel rend 200 pour toute adresse) : elles se règlent dans le registre.

### `GET /verification/recettes/matieres` — les matières des recettes et leur prix de référence (14/11/2026)

Code : `consultant/src/verification_matieres_prix.php` (préfixe `vmp`) ; écran : la bascule « Matières premières » de Recettes à
corriger (`verification-prix-vals.js`, `verification-prix-tpl.js`, style `vm-`) ; maquette `consultant/docs/maquettes/matieres-reference`.
Lecture seule, gardée dix minutes (`vmpTable`, oubliée à chaque prix écrit) ; `?rafraichir=1` relit.

Rend `lignes[]` : `{mid, nom, cat, source (CENTRAL|OPEN…), uniteBase, par (kg|l|pce), facteur, nRecettes, ca,
recettes[{pid, nom, ca, q (par pièce, unité de base), cout {magasin: coût de la pièce}}], magasins[{id, nom, lu, prix
(par unité de base), ecart (% à la référence), ref}], options[{type: fournisseur|conseille|reference|mediane, id, nom,
centrale, listeLue, enVigueur, colis {prix, taille, unite, parColis}, depuis, conversion (g|ml quand le colis se compte en
pièces), prixMagasins {magasin: prix par unité de base}, parPieceMagasins}], drapeaux {sansPrix, ecart, sansFournisseur,
unite, emballage, conversion}}`, `compteurs`, `magasins`, `recettes {vendues, lues}`, `seuilEcart` (10 %), `formatPrix`.

Le prix d'un fournisseur vient de sa liste de prix **en vigueur pour le magasin** (`price-lists/current`, prix du colis
÷ taille × unités par colis), ramené à l'unité de la matière (un colis en kg pour une matière en g : ÷ 1000). Un colis
en pièces pour une matière en grammes ne donne pas de prix : l'écran demande le poids d'une pièce. L'écriture passe par
`POST /verification/recettes/corriger {geste: prix, mid, prix (par unité de base), shops: [...]}` : une écriture par
magasin, relue ; un prix qui en remplace un autre s'annule (l'ancien repart), un premier prix non.

### `/verification/recettes/matiere` — la fiche d'une matière, modifiable (14/11/2026)

Code : `consultant/src/verification_matiere_edition.php` (préfixe `vmx`) ; écran : `verification-fichemat-vals.js`,
`verification-fichemat-tpl.js` (style `vx-`), ouvert au clic sur une matière de la bascule « Matières premières » ;
maquette `consultant/docs/maquettes/fiche-matiere`. Décision du 14/11 : **tout modifiable, pour tout le réseau**.

- `GET ?mid=` : `{ok, mid, nom, champs[{cle, lib, type (texte|categorie|unite|valeurs|nombre|tva|oui|allergenes|prix),
  valeur, modifiable, valeurs}], cles, unite, par, facteur, refs {categories, unites, allergenes, tva}, ligne (la ligne de
  /verification/recettes/matieres : magasins, fournisseurs, recettes), liens}`. Un champ n'est `modifiable` que si
  `GET /materials/{id}` le rend : on n'écrit pas une clé devinée. Les valeurs proposées pour type et source sont celles
  vues dans les matières des magasins. Références : `/material-categories`, `/units`, `/allergens`,
  `/countries/BE/materials/vat-rates` (gardées 24 h).
- `POST {mid, apercu?, champs: {clé: valeur}, magasins: {magasin: prix par unité de base}}` : les champs changés partent
  en `PATCH /materials/{id}` (seules les clés changées, dans la forme lue : allergènes en objets, en identifiants ou en
  texte ; booléens en 0/1 si le panel les rend ainsi), relus et constatés ; puis les prix des magasins (geste `prix`).
  Si les paramètres ne prennent pas, les prix ne partent pas. Le prix général est `reference_unit_price_net`, le prix
  conseillé `suggested_base_unit_price_net` (par unité de base). « Annuler » remet l'avant (même route).
- **La TVA** (14/11/2026) : mesuré en ligne, `GET /materials/{id}` ne la rend pas. Elle se lit et s'écrit sur
  `/materials/{id}/vat-rates` (ligne du pays `BE` : `country_code`, `vat_rate`) : `POST` avec la ligne lue, son seul taux
  changé, puis relue ; « Annuler » repose l'ancien taux. Si la route ne répond pas, la TVA reste en lecture.

### `/verification/recettes/references` et `/pertes-lignes` — références et pertes des matières, pour tout le réseau (26/11/2026)

Recettes à corriger › Matières premières › *Références et pertes (réseau)* (`consultant/src/verification_references.php`,
écran `verification-refs-*.js` ; l'écran : `consultant/docs/maquettes/matieres-reference/LISEZMOI.md`). Lien direct :
`#/verification/recettes?vue=refs&recette={nom ou numéro}`.

    GET  /verification/recettes/references[?rid=|?q=]   → {ok, rid, nom, lignes, compteurs, …} | {ok:false, motif, choix?:[{rid, nom}]}
         chaque matière de la recette (sous-recettes dépliées), ou de toutes les recettes déjà lues : son prix dans chaque
         magasin, sa référence et sa perte au panel, et la proposition — prix = la moyenne des magasins qui la chiffrent
         (prix local ou fournisseur, pas une référence), sinon le prix de marché de consultant/src/data/prix_reference_be.json ;
         perte = celle du fichier, sinon une perte courante par famille de matière, sinon l'actuelle
    POST /verification/recettes/references {lignes:[{mid, prix (€ par kg, l ou pièce), perte (%), aligner?}], rid?, apercu?, sansEffet?, compte?}
         → apercu : {apercu:true, resume, ecritures:[{resume, route, corps}], erreurs}
         → sinon  : {ok, ecritures, effet (food cost relu avant / après par magasin), pertes, erreurs}
         PATCH /materials/{id} {reference_unit_price_net, waste_amount_perc}, relu, noté au registre des corrections
         (« Annuler » remet l'avant) ; `aligner` : un magasin dont le prix propre s'écarte de la référence la reprend
         (POST /materials/{id}/manual-price, geste `prix`, au registre) ; `sansEffet` : sans relire les coûts (lots de
         toute la carte). « Rien à changer » quand le panel porte déjà ces prix et ces pertes.
    POST /verification/recettes/pertes-lignes {depuis, lot (15), apercu?, compte?}
         → {ok, apercu, total, depuis, fin, suivant: N | null, …}
         une tranche des recettes de la carte (GET /recipes) : dans chaque recette et sous-recette, la ligne d'une matière
         qui porte une perte au panel prend cette perte (le coût d'une recette ne lit que la perte de sa ligne) ; l'écran
         enchaîne les tranches jusqu'à `suivant: null`.

`compte: "admin"` : le compte administrateur du cockpit (Paramètres › ERP ; case de l'écran), ou un jeton administrateur du panel dans `X-Panel-Jeton`. Les prix d'achat des magasins ne sont jamais
écrasés par la référence : au panel, le prix d'un magasin passe avant elle.

### `/autocontrole/*` — l'autocontrôle qualité des produits : la tablette, les grilles, la fiche produit, la visite (24 et 26/11/2026)

`consultant/src/autocontrole.php` (règles testées par `php consultant/bin/tests_autocontrole.php`). Pages : la tablette
`autocontrole/?shop=` (`&produit=` ouvre un produit, `&essai=1` enregistre à part, `&role=` : `equipe`, `manager`,
`franchise`, `consultant`), le siège `autocontrole/grilles.html`, l'onglet **Qualité** de la fiche produit du cockpit,
l'étape « Le contrôle qualité de 3 produits » de la visite du consultant (la tablette dans un cadre, `&visite=&cadre=1`).
Accès : `/autocontrole/magasin/…` au franchisé (son magasin) ; le reste au siège.

    GET  /autocontrole/magasin/produits?shop=            les produits du magasin et leur grille
    GET  /autocontrole/magasin/produit?shop=&produit=    la grille du produit, ses étapes, son planogramme, son historique, ses défauts récurrents
    POST /autocontrole/magasin/controles {shop, produit, fournee, pieces, auteur, role?, visite?, reponses, photos{etape: data-URL},
         decision, prevenir, reclamer, essai, client_id?}
         le bilan et la décision suggérée sont recalculés au serveur sur la grille publiée ; 422 s'il reste un critère
         obligatoire sans réponse ou une photo obligatoire manquante ; `visite` : la visite doit être celle de ce magasin
         (404 inconnue, 422 autre magasin), le rôle vaut alors `consultant` par défaut ; un même `client_id` rejoué rend le
         contrôle déjà enregistré (`deja: true`)
    GET  /autocontrole/magasin/visite?shop=&visite=      {visite: {id, le} | null, controles} — les contrôles d'une visite (26/11/2026)
    GET  /autocontrole/magasin/photos/{id}               une photo de contrôle (au magasin du contrôle et au siège)
    GET|PUT /autocontrole/grilles · POST /autocontrole/grilles/publication   le brouillon des grilles, sa publication aux tablettes
    GET  /autocontrole/controles?shop=&jours=30&essais=0 les contrôles du réseau ou d'un magasin (92 jours au plus, 500 lignes), et les défauts récurrents
    GET  /autocontrole/produits/{pid}                    l'onglet Qualité (26/11/2026) : la grille du produit (par mots-clés ou forcée),
         ses critères mesurés (valeurs de la grille et du produit), son standard, sa photo de référence qualité et celle du
         catalogue, ses contrôles des 30 derniers jours (hors essais)
    PUT  /autocontrole/produits/{pid} {categorie: '' | clé, surcharges: {clé: {cible, tolerance, minimum}}, photo: data-URL | null | absent}
         le réglage du produit, effectif tout de suite (une cible va avec sa tolérance ; photo rangée dans
         uploads/autocontrole/, null la retire) ; noté au Journal

Tables `con_aq_controle` (dont `visite_id`, 26/11/2026) et `con_aq_photo`. Les contrôles d'une visite entrent dans son rapport.

### `/verification/flux` et `/verification/fuites` — l'audit des flux et les fuites par magasin (Vérification, lot 2, 31/10/2026)

Code : `consultant/src/verification_flux.php` ; écrans `#/verification/flux` et `#/verification/fuites`
(`verification-flux-vals.js`, `verification-flux-tpl.js`) ; tests : `php bin/tests_verification.php`.

Une journée d'un magasin, produit par produit, est celle de la **clôture de la Production** : `ep_production_flux_cloture`
est appelée telle quelle (les mêmes chiffres que l'écran Clôture). Gravée par jour (`ceo_app_setting` `vxJ:{shop}:{jour}` :
`l[]` = `p` produit, `n` nom, `c` catégorie, `g` groupe, `x` prix, `k` se garde, `v` durée de vie, `s0` gardé d'hier,
`so` sorti, `ok` cuissons validées, `vd` vendu, `jd` poubelle déclarée, `r` invendu gardé, `co` compté ; `enr` clôture
enregistrée, `cv`/`cu` cuissons validées / à valider), avec la signature de `ppFait` et des deux `pfCloture` : une
validation faite après coup la fait recalculer ; les sept derniers jours se recalculent une fois par jour. Le cron horaire
(`/rapports/cron`, champ `verification` « flux : … ») remplit les cinq dernières semaines par lots de 40 journées ; un
écran calcule au plus 20 secondes et dit ce qui reste (`manquants`).

```
disponible = gardé d'hier + sorti (cuissons validées, sinon le plan)
non expliqué = disponible − vendu − poubelle déclarée − invendu gardé      (au prix de vente ; en % du disponible)
```

**Mesuré ou estimé.** Une pièce est mesurée quand toutes ses cuissons du jour sont validées. `mesure` = la part du
disponible mesurée ; sous 50 % (`VX_MESURE_MIN`), le verdict est « Non mesuré » et l'écart est un **écart au plan** (gris),
pas une fuite. Relevé du 31/10/2026 : aucun magasin ne valide ses cuissons ni n'enregistre sa clôture. Verdicts sur une
période mesurée : « À regarder » (non expliqué > 6 %), « Poubelle haute » (> 9 %), « Vendu plus que produit » (écart
négatif au-delà de 3 % : cuissons ou entrées non saisies), « À suivre » (> 3 %), « Tout s'explique ».

`GET /verification/flux?vue=jour|semaine|mois&date=AAAA-MM-JJ[&shop=]` : semaine = lundi → dimanche, mois = 1er → dernier
jour, l'un et l'autre arrêtés à hier ; le jour peut être aujourd'hui (relu toutes les dix minutes). Une lecture (`reseau`,
chaque magasin, chaque jour, chaque catégorie, chaque produit) porte : `pcs` et `eur` (`garde0`, `prod`, `dispo`, `vendu`,
`poubelle`, `invendu`, `nonExpl`), `taux` (en % du disponible), `tons`, `mesure`, `verdict` {`ton`, `nom`, `pourquoi`},
`jours`, `cuissonsValidees`, `cuissons`, `clotures`, `comptes`. Réponse : `magasins[]` (avec `parJour[]`), `reseau`,
`manquants`, `calculesCePassage`, `seuils` ; avec `shop` : `categories[]` ; avec `shop` et `vue=jour` : `produits[]` et
`journee` {`clotureEnregistree`, `cuissonsValidees`, `cuissons`, `poubelleLue`}.

`GET /verification/fuites?vue=&date=` : `magasins[]`, chacun avec `categories[]` dans **le même ordre pour tous**
(groupe, puis nom ; une catégorie que le magasin ne vend pas reste, vide), chaque catégorie avec `produits[]` ; la même
lecture que ci-dessus. Gardé d'hier et gardé pour demain sont les sommes des journées : sorti = gardé d'hier + produit −
gardé pour demain, delta = sorti − ventes − poubelle = la somme des non-expliqués des jours. `matrice[]` : catégories ×
magasins (et réseau).

### `/verification/evolution` — la base quotidienne, semaine par semaine (Vérification, lot 3, 31/10/2026)

Code : `consultant/src/verification_base.php` ; écran `#/verification/evolution` (`verification-evol-vals.js`, `-tpl.js`) ;
maquette `consultant/docs/maquettes/verification/f.png` ; tests `consultant/bin/tests_verification.php` (section lot 3). Lecture seule.

**La table `con_verif_jour`** (clé `shop_id`, `jour`) — des agrégats calculés par le cockpit, jamais une copie des
sources :
- l'audit des flux de la journée (lot 2) : `dispo_eur`, `vendu_eur`, `poubelle_eur`, `invendu_eur`, `nonexpl_eur`,
  `mesure_eur` (la part du disponible venue de cuissons validées), au prix de vente ; `dispo_pcs` … `nonexpl_pcs` ;
  `lignes`, `cuissons_validees`, `cuissons`, `cloture`, `comptes`, `flux_le`. Écrit par `vxJour` dès qu'une journée est
  calculée, et par `vjRattrape` (cron horaire, `vxCron`) pour les journées gravées absentes ou plus récentes que la ligne ;
- la couverture des recettes (lot 1) : `recettes_ca_total`, `recettes_ca_fiable`, `recettes_signalees`, `recettes_le` —
  la photo du jour, par magasin, prise par `vfCron` quand toutes les recettes sont lues.

`GET /verification/evolution[?semaines=12]` (4 à 26) : semaines ISO, la dernière étant celle d'hier.
- `semaines[]` : `cle` (`2026-44`), `num` (`S44`), `du`, `au` ;
- `magasins[]` : `id`, `nom`, `series` et `comparaison` ; `reseau` : `series` et `comparaison` ;
- `series` : `poubelle`, `nonExpl`, `invendu`, `mesure` (en % du disponible, somme des journées sur somme des
  disponibles), `recettes` (CA fiable / CA, en %), `estime` (vrai quand moins de 50 % du disponible est mesuré : produit =
  plan) et `jours` — un tableau par indicateur, une valeur (ou `null`) par semaine ;
- `comparaison` : par indicateur, `null` (moins de deux semaines renseignées) ou {`avant`, `apres`, `ecart` (points),
  `sens` : `mieux` | `moins bien` | `stable` (moins de 0,3 point), `semaines` : le nombre de semaines moyennées de chaque
  côté, au plus 4} — moins de poubelle, de non expliqué et d'invendu, c'est mieux ; plus de mesuré et de recettes fiables,
  aussi ;
- `indicateurs[]` {`code`, `nom`, `hautMieux`}, `base` {`lignes`, `premier`, `dernier`, `fluxLe`, `recettesLe`,
  `magasins`, [`erreur`]}, `seuils` {`nonExpl` [3, 6], `poubelle` [6, 9], `mesureMin` 50}, `lu`, `source`.

### `/verification/matieres` — matières ↔ recettes (Vérification, lot 4, 31/10/2026)

Code : `consultant/src/verification_matieres.php` (moteur : `invEcart` de `consultant/src/inventaires.php`) ; écran `#/verification/matieres`
(`verification-matieres-vals.js`, `-tpl.js`) ; maquettes `c.png` et `g-matieres.png` ; tests `consultant/bin/tests_verification.php`
(section lot 4). Lecture seule.

Une **semaine** est une paire d'inventaires **consécutifs relevés en direct** (`r…` : le cockpit relève le stock du panel
toutes les cinq minutes ; la copie locale s'arrête à la mi-juillet) ; un inventaire partiel (moins de la moitié des
matières d'un comptage habituel) ne borne pas de semaine. Calculée une fois (≈ 5 s, `invEcart`), gardée sous
`vmP:{shop}:{de}:{a}` quand ses tickets sont complets, et écrite dans **`con_verif_inventaire`** (clé `shop_id`, `de`, `a` ;
`de_at`, `a_at`, `jours`, `debut_eur`, `entrees_eur`, `fin_eur`, `sorties_eur`, `ventes_eur`, `poubelle_eur`,
`sorti_pos_eur`, `couvert_eur`, `manquant_eur`, `excedent_eur`, `matieres`, `calcule_le`). Le cron horaire (`vmCron`)
calcule les semaines manquantes (45 s au plus) ; la route calcule à la demande dans 25 s.

Par matière : consommé réel `s` = début + entré (commandes validées à la réception) − fin ; expliqué `e` = ventes ×
recette aplatie + poubelle déclarée × recette ; écart = `s − e` (quantité, % de `s`, € au prix d'achat moyen HTVA).
**Cause** (`vmCause`, dans l'ordre) : `recette` si un ordre de grandeur sépare `s` et `e` (≥ 6) ; `tolerance` sous le
seuil (`verifTolerances` : `{unite: {pce: 3, g: 8, ml: 8}, categorie: {…}}`) ou pour une pièce / moins de 5 € ; `entree`
si `s ≤ 0` ou `e > s` (stock monté sans commande validée, ou recette surdosée) ; `recette` si `e = 0` ou si un produit
qui l'emploie est dans « Recettes à corriger » ; `poubelle` si rien de jeté déclaré ; sinon `horsCaisse`.
**Matière expliquée** = Σ min(e, s) ÷ Σ s sur les matières sorties (€) ; seuils 3 % / 6 % d'écart.

`GET /verification/matieres` (réseau) : `magasins[]` {`id`, `nom`, `dernierInventaire`, `ageInventaire`,
`inventaireEnRetard` (> 8 jours), `semaines`, `aCalculer`, `de`, `a`, `jours`, `lecture` {`totaux`, `verdict`,
`attribution`, `categories`, `sansEntree`}}, `reseau` (les magasins lisibles), `reseauSans`, `matrice[]` (catégories ×
magasins, même ordre), `tolerances`, `seuils`, `causes`.
`GET /verification/matieres?shop=&semaines=1|4[&de=&a=]` : `semaines[]` {`de`, `a`, `deAt`, `aAt`, `jours`}, `periode`,
`lecture` {`totaux` (`debut`, `entrees`, `fin`, `sorties`, `ventes`, `poubelle`, `explique`, `ecart`, `manquant`,
`excedent`, `explication`, `ecartPct`, `ton`), `verdict`, `attribution` {`manque`[], `depasse`[]} ({`code`, `nom`, `eur`,
`n`, `exemples`}), `categories[]` (avec `matieres[]`), `matieres[]` ({…, `ecartPct`, `ecartEur`, `tolerance`, `cause`,
`pourquoi`, `produits`}), `sansEntree`, `nEntreeManquante`}, `sansRecette[]`, `caSansRecette`, `horsInventaire`, `notes`.

L'Évolution (`/verification/evolution`) gagne l'indicateur `matiere` : Σ `couvert_eur` ÷ Σ `sorti_pos_eur` de
`con_verif_inventaire`, rangé à la semaine de l'inventaire de fin.

### `/verification/ca` — le chiffre d'affaires (Vérification, lot 5, 31/10/2026)

Code : `consultant/src/verification_ca.php` ; l'écran `#/verification/ca` est retiré du cockpit le 19/11/2026 (l'adresse
mène à l'accueil) ; la route et le cron restent : `con_verif_ca` sert le P&L HT (`shared/src/pnl_ht.php`) ; maquette `d.png` ;
tests `consultant/bin/tests_verification.php` (section lot 5). Lecture seule.

**La caisse fait référence** : les tickets du panel, jour par jour (`caNet{magasin}:{jour}` : `b` TTC après remise, `t`
TVA, `n` tickets — le relevé du CA net, `cnMois`, lu dans 20 s à la demande, chaque heure par le cron). Se lisent en
écart (montant, % de la caisse, ton : ≤ 1 % vert, ≤ 4 % orange) :
- **P&L** : `/consultant/shops/{id}/pnl/daily` (`revenue`, TTC), sommé sur les jours où la caisse est lue (gardé
  `vcPnl:{shop}:{mois}`, 24 h pour un mois clos, 1 h sinon) ;
- **redevances** : la base de calcul du Fonds (`fondsRoyaltiesCalcul` : `sales-kpis` × taux de la fiche), une fois le mois
  lu en entier, avec le dû (`vcRed:{mois}`, 1 h) ;
- **attendu par la matière** : sur les semaines de `con_verif_inventaire` closes dans le mois, à entrées validées et
  complètes (excédent « vendu sans être sorti » sous le quart des ventes),
  R = (consommé − poubelle) ÷ ventes, au coût ; attendu = caisse × R ; écart = caisse ÷ attendu − 1.

À part : `sansProduit` (lignes de ticket sans produit, `svP…['sp']` type `ligne`), `remises` (remises sur le ticket
entier), `corrections` ([nombre, € TTC] des corrections de ventes après encaissement du mois — mesuré le 31/10 :
`/shops/{id}/sales-corrections` rend `items[]` {`correction_number`, `status`, `original_insert_timestamp`, `gross_delta`,
`tax_delta`, `net_delta`, `created_at`, `cancelled_at`, `employee_name`} et ignore le filtre de dates, le mois se choisit
sur `created_at`, les annulées écartées ; chacune devient un jour à regarder), `anomalies` (toujours `null` :
`/panel/sales-anomalies` répond 403 « Shop context required » au compte consultant). **Jours à regarder** : P&L ≠ caisse de 20 € ou plus,
lignes sans produit ≥ 30 € (ou trois lignes), remises sur le ticket entier ≥ 30 €, correction après encaissement.

`GET /verification/ca[?mois=AAAA-MM][&shop=]` (le mois d'hier par défaut) : `mois`, `du`, `au`, `enCours`, `aLire`,
`magasins[]` {`id`, `nom`, `caisse` {`ttc`, `ht`, `tva`, `tickets`, `joursLus`, `jours`, `complet`}, `pnl`, `redevances`
(+ `active`, `du`), `attendu` (+ `semaines`), `matiere`, `recettesFiables`, `sansProduit` {`eur`, `n`}, `remises`,
`corrections`, `anomalies`, `verdict`, `joursARegarder[]` {`date`, `ton`, `eur`, `type` pnl|divers|remise, `texte`},
`nJoursARegarder`}, `reseau`, `shopJours` (le magasin des jours à regarder : demandé, ou le premier à regarder),
`historique[]` (le réseau mois par mois depuis août : `caisse`, `pnl`, `attendu`, `recettes`, `complet`), `seuils`.
`GET /verification/ca/sonde?shop=&mois=` : la forme brute des routes de corrections, d'anomalies et de rapports.

**La base quotidienne du CA** : `con_verif_ca` (clé `shop_id`, `jour` ; `caisse_ttc`, `caisse_tva`, `tickets`, `pnl`,
`sans_produit_eur`, `sans_produit_n`, `remises_ticket_eur`, `calcule_le`), écrite par le cron (`vcCron`) pour chaque jour
clos du mois en cours (et du précédent les cinq premiers jours).

### `/verification/mouvements` — les mouvements d'un produit ou d'une matière sur une période (31/10/2026)

Demande du 31/10 : « pouvoir prendre un produit et avoir tous les mouvements pendant une période ». Code :
`consultant/src/verification_mouvements.php` ; écran `#/verification/mouvements` (`verification-mouvements-vals.js`, `-tpl.js`) ;
tests `consultant/bin/tests_verification.php`. Lecture seule. Un clic sur une matière de « Matières ↔ recettes » l'ouvre ici, sur
la même semaine d'inventaire.

`GET /verification/mouvements/liste?shop=` : `magasins[]`, `produits[]` {`id`, `nom`, `cat`, `q` (vendus en 30 jours)}
— ceux du relevé des tickets et des journées de l'audit des flux —, `matieres[]` {`id`, `nom`, `cat`, `unite`, `n`} —
celles du relevé du stock (`con_stock_releve`) ; gardé une heure (`vmoListe:{shop}`).

`GET /verification/mouvements?shop=&p=ID&du=&au=` (un **produit**, neuf semaines au plus ; par défaut la semaine d'hier et la précédente, du lundi) : `jours[]`
{`date`, `calcule`, `auPlan`, `garde0`, `prod`, `mesure` (cuissons validées), `dispo`, `vendu`, `ca`, `poubelle`, `garde`,
`compte`, `nonExpl`, `heures` {h: pièces}} — les journées gravées de l'audit des flux (`vxJ:`, calculées dans 15 s si
elles manquent) et les tickets heure par heure (`svP`, portions ramenées à la pièce) ; `totaux` ; `matieres[]` (la recette
aplatie : `parPiece`, `theorique` = (vendu + poubelle) × recette, `mouvements[]`, et la fiche de stock jour par jour `jours[]` / `totaux` comme pour une matière — consommation de tous les produits qui l'emploient) ; `journal[]` {`date`, `h` (matin, 07h…,
05:01, soir), `type` (garde0, prod, vente, poubelle, garde, nonExpl, stock:livraison|entree|inventaire|effacement|correction),
`q`, `texte`}, trié dans l'ordre du jour.

`GET /verification/mouvements?shop=&m=ID&du=&au=` (une **matière**) : `jours[]` {`date`, `stockMatin`, `livre` (livraisons validées), `entree` (à la main), `corrige`, `ventes`, `poubelle` (× recette),
`inventaire` {`compte`, `avant`, `ecart`}, `theorique`, `stockSoir`, `mouvements[]`}, `totaux` {`stockDebut`, `livre`,
`corrige`, `inventaires`, `ecartInventaires`, `theorique`, `stockFin`}, `produits[]` (ceux qui l'emploient, vendus ou
jetés : `parPiece`, `vendu`, `poubelle`, `consomme`), `journal[]`. Un mouvement relevé {`at`, `type`, `avant`, `apres`,
`delta`} : une rafale montante est une livraison validée, une rafale où des quantités baissent un inventaire ; un
inventaire qui suit une remise à zéro se lit face au solde effacé (ce que le panel attendait) ; un mouvement isolé est une
entrée ou une correction à la main.

L'écran (demandes du 31/10 : un tableau par semaine, puis « inverser les colonnes pour voir les écarts entre les semaines ») montre **une colonne par mouvement** (la vitrine, puis le stock de chaque matière) : « Semaine par semaine », une ligne par semaine avec, sous chaque chiffre, l'écart à la semaine d'avant ; puis « Jour par jour », une ligne par jour et un total par semaine. + ce qui entre, − ce qui sort. Produit : gardé d'hier (le matin), + produit (« plan » si la cuisson n'est pas validée), − vendu (l'heure par heure au survol), − poubelle déclarée, − gardé pour demain, = non expliqué ; puis le stock du panel de chaque matière de sa recette. Matière : stock du matin, + livraison validée, + entrée à la main, +/− correction, +/− inventaire (écart au stock attendu, compté), − ventes × recette, − poubelle × recette, = stock du soir. Le total d'une semaine somme les flux et reprend le stock du premier matin et du dernier soir.

## 2. Mapping base de données → écran → champ

### Tables existantes réutilisées (`franchise_buddy_db`)

| Table | Colonnes | Endpoint | Écran · champ |
|---|---|---|---|
| `of_tag` | `id, name, color` | `/referentiels/leviers` | pastilles levier partout · `slug` = slug(`name`), `nom`, `color` |
| `kpi` | `id, name, unit, target, seuil_bas, seuil_haut, levid` | `/referentiels/kpis`, `/meta.seuils` | assistants (liste KPI) · Marge & coûts (seuils food/labour/overhead) |
| `position` | `id, app_type, name` (`app_type='CONSULTANT'`) | `/consultants` | Tâches consultants · rôle de l'intervenant |
| `formation`, `checklist`, `todo_task` | — | non utilisés par le cockpit | (périmètre Manuel Opératoire) |

Les seuils du cockpit viennent de `kpi.seuil_haut` pour les codes food / labour / overhead ;
`meta.seuils` est la projection de ces lignes.

### Tables à créer (DDL proposé)

Toutes les tables propres au cockpit portent le préfixe `ceo_`. Les tables réutilisées du
Manuel Opératoire (`of_tag`, `kpi`, `position`) gardent leur nom d'origine — elles ne sont
pas créées par le cockpit, seulement lues.

```sql
-- Points de vente
CREATE TABLE ceo_shop (
  id            VARCHAR(8) PRIMARY KEY,
  code          VARCHAR(16) NOT NULL UNIQUE,
  name          VARCHAR(120) NOT NULL,
  franchisee    VARCHAR(120) NOT NULL,
  zone          VARCHAR(60) NOT NULL,
  status        ENUM('Ouvert','En ouverture','Fermé') NOT NULL DEFAULT 'Ouvert',
  opened_on     DATE NULL,
  valuation_target DECIMAL(12,2) NULL,
  basket_ref    DECIMAL(6,2) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Réel mensuel encodé par le franchisé (une ligne par magasin et par mois)
CREATE TABLE con_shop_month_perf (
  shop_id       VARCHAR(8) NOT NULL,
  year          SMALLINT NOT NULL,
  month         TINYINT NOT NULL,
  revenue       DECIMAL(12,2) NULL,   -- ca
  revenue_budget DECIMAL(12,2) NULL,  -- caBudget (issu de con_shop_budget_month)
  net_margin    DECIMAL(12,2) NULL,
  tickets       INT NULL,
  basket_avg    DECIMAL(6,2) NULL,
  food_pct      DECIMAL(5,2) NULL,
  labour_pct    DECIMAL(5,2) NULL,
  overhead_pct  DECIMAL(5,2) NULL,
  valuation     DECIMAL(12,2) NULL,
  encoded_at    DATETIME NULL,
  PRIMARY KEY (shop_id, year, month),
  FOREIGN KEY (shop_id) REFERENCES ceo_shop(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Budget validé une fois par exercice avec le consultant
CREATE TABLE con_shop_budget (
  shop_id       VARCHAR(8) NOT NULL,
  fiscal_year   SMALLINT NOT NULL,
  validated_on  DATE NULL,
  validated_by  INT NULL,              -- position.id du consultant
  basket_target DECIMAL(6,2) NULL,
  months_total  TINYINT NOT NULL DEFAULT 12,
  PRIMARY KEY (shop_id, fiscal_year),
  FOREIGN KEY (shop_id) REFERENCES ceo_shop(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE con_shop_budget_month (
  shop_id       VARCHAR(8) NOT NULL,
  fiscal_year   SMALLINT NOT NULL,
  month         TINYINT NOT NULL,
  revenue_budget DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (shop_id, fiscal_year, month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE con_shop_budget_line (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  shop_id       VARCHAR(8) NOT NULL,
  fiscal_year   SMALLINT NOT NULL,
  label         VARCHAR(120) NOT NULL, -- poste
  levid         INT UNSIGNED NULL,     -- of_tag.id
  pct_budget    DECIMAL(5,2) NOT NULL,
  real_field    VARCHAR(20) NULL,      -- food | labour | overhead | NULL
  sort_order    SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Objectifs réseau 1/3/5 ans
CREATE TABLE con_network_target (
  horizon       ENUM('h1','h3','h5') PRIMARY KEY,
  target_year   SMALLINT NOT NULL,
  revenue_target DECIMAL(14,2) NOT NULL,
  openings_target TINYINT NULL,
  openings_real TINYINT NULL,
  note          TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Projets, jalons, coûts, tâches
CREATE TABLE con_project (
  id VARCHAR(8) PRIMARY KEY, name VARCHAR(200) NOT NULL,
  status ENUM('À lancer','En cours','En retard','En pause','Terminé','Abandonné') NOT NULL,
  priority ENUM('Basse','Moyenne','Haute') NOT NULL DEFAULT 'Moyenne',
  starts_on DATE, ends_on DATE, budget DECIMAL(12,2), value_est DECIMAL(12,2), value_real DECIMAL(12,2)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE con_project_levid  (project_id VARCHAR(8), levid INT UNSIGNED, PRIMARY KEY (project_id, levid));
CREATE TABLE con_project_milestone (id INT AUTO_INCREMENT PRIMARY KEY, project_id VARCHAR(8), name VARCHAR(200), target_on DATE, done_on DATE NULL);
CREATE TABLE con_project_cost   (id INT AUTO_INCREMENT PRIMARY KEY, project_id VARCHAR(8), label VARCHAR(120), planned DECIMAL(12,2), actual DECIMAL(12,2));
CREATE TABLE con_project_task (
  id VARCHAR(10) PRIMARY KEY, project_id VARCHAR(8) NOT NULL, name VARCHAR(200) NOT NULL,
  owner_kind ENUM('c','s') NOT NULL, owner_id VARCHAR(10) NOT NULL,
  shop_id VARCHAR(8) NULL,
  due_on DATE NOT NULL, done_on DATE NULL, reminded_on DATE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Journal + reporting
CREATE TABLE ceo_journal_entry (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, happened_at DATETIME NOT NULL,
  actor VARCHAR(80) NOT NULL, kind VARCHAR(40) NOT NULL, project VARCHAR(200) NULL, message TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE con_report_schedule (
  id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160) NOT NULL, frequency VARCHAR(30) NOT NULL,
  recipients TEXT NOT NULL, next_run DATE NULL, format VARCHAR(10) NOT NULL DEFAULT 'PDF', active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE ceo_app_setting (`key` VARCHAR(60) PRIMARY KEY, value TEXT NOT NULL);
```

`ceo_app_setting` porte tout ce que `/meta` renvoie hors référentiels (libellés réseau, exercice
courant, contribution attendue des ouvertures, notes).

```sql
-- Catalogue et ventes mensuelles par référence (alimente /products/scoring)
CREATE TABLE con_product (
  id            VARCHAR(24) PRIMARY KEY,
  nom           VARCHAR(120) NOT NULL,
  categorie     VARCHAR(60)  NOT NULL,
  actif         TINYINT(1)   NOT NULL DEFAULT 1
);

CREATE TABLE con_product_month_sales (
  product_id    VARCHAR(24) NOT NULL,
  annee         SMALLINT    NOT NULL,
  mois          TINYINT     NOT NULL,
  volume        INT         NOT NULL,          -- unités vendues, réseau
  nb_magasins   SMALLINT    NOT NULL,          -- magasins ouverts ayant vendu la référence
  prix_moyen    DECIMAL(8,2) NOT NULL,         -- prix de vente TTC moyen
  cout_unitaire DECIMAL(8,2) NOT NULL,         -- matière + emballage
  PRIMARY KEY (product_id, annee, mois),
  FOREIGN KEY (product_id) REFERENCES con_product(id)
);
```


```sql
-- Contrôle des posts Facebook des magasins
CREATE TABLE mar_social_post (
  id               VARCHAR(16) PRIMARY KEY,
  shop_id          VARCHAR(8)   NULL,          -- NULL = post réseau
  author           VARCHAR(120) NOT NULL,
  format           VARCHAR(20)  NOT NULL,      -- Photo | Carrousel | Vidéo | Texte | Lien | Événement
  message          TEXT         NOT NULL,
  link             VARCHAR(400) NULL,
  medias_json      JSON         NULL,          -- [{"nom","type","alt","largeur","hauteur"}]
  planned_at       DATETIME     NULL,
  submitted_at     DATETIME     NOT NULL,
  status           ENUM('brouillon','a_controler','a_valider','valide','refuse','publie') NOT NULL DEFAULT 'a_controler',
  agent_note       TINYINT      NULL,          -- proposition de l'agent
  agent_summary    VARCHAR(400) NULL,
  agent_ran_at     DATETIME     NULL,
  agent_runs       SMALLINT     NOT NULL DEFAULT 0,
  note             TINYINT      NULL,          -- décision humaine
  decision_famille VARCHAR(60)  NULL,          -- obligatoire sous le seuil / en cas de refus
  decision_type    VARCHAR(80)  NULL,
  decision_comment TEXT         NULL,
  decided_at       DATETIME     NULL,
  decided_by       VARCHAR(80)  NULL,
  published_at     DATETIME     NULL,
  fb_post_id       VARCHAR(64)  NULL,          -- id Facebook, quand la publication sera branchée
  CONSTRAINT fk_fbpost_shop FOREIGN KEY (shop_id) REFERENCES ceo_shop(id)
);

CREATE TABLE mar_social_ecart (
  id         BIGINT AUTO_INCREMENT PRIMARY KEY,
  post_id    VARCHAR(16)  NOT NULL,
  rule_code  VARCHAR(40)  NOT NULL,
  rule_name  VARCHAR(120) NOT NULL,
  famille    VARCHAR(60)  NOT NULL,
  type       VARCHAR(80)  NOT NULL,
  gravite    TINYINT      NOT NULL,            -- 1 mineur | 2 majeur | 3 critique
  message    VARCHAR(400) NOT NULL,
  extrait    VARCHAR(200) NULL,
  status     ENUM('ouvert','ignore','corrige') NOT NULL DEFAULT 'ouvert',
  created_at DATETIME     NOT NULL,
  CONSTRAINT fk_finding_post FOREIGN KEY (post_id) REFERENCES mar_social_post(id) ON DELETE CASCADE
);
```

Les écarts sont **réécrits à chaque contrôle** : ils décrivent le texte tel
qu'il est, pas son historique (le journal, lui, garde la trace). Seul
`status = 'ignore'` est reporté d'un contrôle au suivant, par `rule_code` — une
dérogation accordée ne se rejoue pas à chaque passage de l'agent. L'id d'un
écart change donc au recontrôle.

`tendVol` est calculé côté API : `volume(annee, mois) / volume(annee-1, mois)`.

-- Scouting commercial (tables communes avec l'Étude de faisabilité du CRM)
CREATE TABLE ceo_scouting_tile (
  sector      TINYINT UNSIGNED PRIMARY KEY,    -- secteur Overpass 0–8
  fetched_at  DATETIME NOT NULL,
  payload     MEDIUMTEXT NOT NULL              -- JSON { t, c, b, p } déposé par le navigateur
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ceo_scouting_competitor (
  osm_id         VARCHAR(20) PRIMARY KEY,      -- n123 / w456 / r789
  name           VARCHAR(200) NOT NULL DEFAULT '',
  commune        VARCHAR(120) NOT NULL DEFAULT '',
  arrondissement VARCHAR(60)  NOT NULL DEFAULT '',
  rating         DECIMAL(2,1) NULL,
  reviews        INT UNSIGNED NULL,
  rating_source  ENUM('google','manuel') NULL,
  comment        VARCHAR(200) NULL,
  updated_at     DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ceo_scouting_candidate (
  id             BIGINT UNSIGNED PRIMARY KEY,  -- horodatage client (ms)
  name           VARCHAR(200) NOT NULL,
  commune        VARCHAR(120) NOT NULL,
  arrondissement VARCHAR(60)  NOT NULL,
  province       VARCHAR(60)  NOT NULL,
  lat            DECIMAL(9,6) NOT NULL,
  lng            DECIMAL(9,6) NOT NULL,
  households     INT UNSIGNED NOT NULL,
  market         INT UNSIGNED NOT NULL,
  emprise        DECIMAL(5,4) NOT NULL,        -- ratio 0–1
  revenue        INT UNSIGNED NOT NULL,        -- CA annuel TTC estimé
  score          TINYINT UNSIGNED NOT NULL,
  shops          SMALLINT UNSIGNED NOT NULL,
  strong         SMALLINT UNSIGNED NOT NULL,
  revenue_m2     INT UNSIGNED NOT NULL,
  created_at     DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ceo_scouting_population (
  ins         CHAR(5) PRIMARY KEY,             -- code NIS
  population  INT UNSIGNED NOT NULL,
  imported_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Les hypothèses du modèle sont une ligne de `ceo_app_setting` (`scoutingParams`),
écrite par l'Étude de faisabilité du CRM. La clé Google du connecteur de
Paramètres (ligne `google`, `PUT /parametres/google-cle`) lui sert de repli
quand le CRM n'a pas sa propre clé ; elle n'est jamais renvoyée à l'écran.

```sql
### Écran → tables

| Écran | Tables |
|---|---|
| Tâches consultants | `con_project_task`, `con_project`, `ceo_shop`, `position`, `of_tag` |
| Tableau des magasins | `ceo_shop`, `con_shop_month_perf` |
| Heatmap mensuelle | `ceo_shop`, `con_shop_month_perf`, `con_shop_budget_month` |
| Objectifs de CA | `con_network_target`, `con_shop_budget_month`, `con_shop_month_perf`, `ceo_app_setting` |
| Suivi budget magasin | `con_shop_budget`, `con_shop_budget_month`, `con_shop_budget_line`, `con_shop_month_perf` |
| Marge & coûts | `con_shop_month_perf`, `kpi` (seuils) |
| Projets | `con_project`, `con_project_milestone`, `con_project_cost`, `con_project_task`, `con_project_levid` |
| Reporting | `con_report_schedule`, `ceo_shop`, `position` |
| Scoring produits | `con_product`, `con_product_month_sales` |
| Contrôle posts Facebook | `mar_social_post`, `mar_social_ecart`, `ceo_shop`, `ceo_app_setting` (clé `fbControle`) |
| Journal | `ceo_journal_entry` |
| Paramètres | `of_tag`, `kpi`, `ceo_app_setting`, `ceo_shop` |

---

## 3. Écritures (assistants et actions du cockpit)

Les écrans qui écrivent aujourd'hui en mémoire attendent ces routes :

| Action | Route |
|---|---|
| Nouveau projet (assistant 4 étapes) | `POST /projects` |
| Nouvelle tâche (assistant 3 étapes) | `POST /projects/{id}/tasks` |
| Changement de statut projet | `PATCH /projects/{id}` |
| Relance d'une tâche | `POST /tasks/{id}/reminder` |
| Modification d'un seuil ou d'un modèle d'email | `PUT /parametres/{key}` |
| Soumission d'un post Facebook au contrôle | `POST /facebook/posts` |
| (Re)passer l'agent de contrôle sur un post | `POST /facebook/posts/{id}/controle` |
| Décision du CEO (valider / refuser) ou publication déclarée | `PATCH /facebook/posts/{id}` |
| Écarter, rouvrir ou clore un écart | `PATCH /facebook/posts/{id}/ecarts/{ecartId}` |
| Activation/désactivation d'une règle de contrôle | `PUT /parametres/fbControle` |

Toute écriture doit aussi produire une ligne `ceo_journal_entry` (l'écran Journal en dépend).

### Le cadre de visite, la gestion des consultants, l'agenda Google (09/10/2026)

Module `consultant/src/visites_cadre.php`. Chaque visite a un **type** (la liste déroulante du planning) : sa durée, le
profil de consultant qu'il demande, sa checklist (modules et points, même forme que la liste standard) et ses
tâches à faire avant, pendant et après. Le **cadre** dit, par magasin, combien de visites de chaque type par mois
ou par trimestre, par quel profil, par quel consultant. Les **tâches du consultant** vivent dans
`con_consultant_tache` : celles que le type génère à la planification (une par tâche du type, `client_id`
`v{visite}:{n}`, échéance J−n / J / J+n) et celles qu'il se donne. Colonnes ajoutées à `con_visite` :
`type_code` (défaut `reguliere`), `ics_seq` ; schéma 2 du cadre (09/12/2026, `VC_SCHEMA`) : `mode` VARCHAR(10) NOT NULL défaut `sur_place`, `visio_lien` VARCHAR(500) NULL, `checklist` MEDIUMTEXT NULL (la checklist du type, gelée à la création). Schéma 3 (10/12/2026, lot 3) : `rapport_auto` TINYINT NOT NULL défaut 0 (le `rapportAuto` du type, figé à la création), `enreg_accord_le` DATETIME NULL, `enreg_accord_par` VARCHAR(120) NULL ; table `con_visite_transcription` (`consultant/src/visites_audio.php`, une ligne par visite : `statut` enregistrement \| a_transcrire \| transcrite \| brouillon \| echec, `segments_attendus`, `derniere_tranche_le`, `texte`, `segments`, `locuteurs`, `langue`, `duree_s`, `cout_usd`, `modele`, `brouillon`, `essais`, `erreur`, `audio_efface_le`, `cree_le`, `maj_le`). Le courriel d'annonce a la variable `{visio}` (4 langues) et, lot 3 (10/12/2026, `suEnregistrementPhrase`), `{enregistrement}` sous elle : pour une visio d'une visite à `rapport_auto`, le paragraphe qui annonce l'enregistrement avec l'accord demandé au début de l'appel, vide sinon (un texte réglé sans elle la reçoit après `{visio}`, `suAvecEnregistrement`) ; l'invitation ICS met le lien en LOCATION et « Visio : <lien> » dans DESCRIPTION, la page du franchisé montre « En visio : <lien> » (`prochaine.visio`). Réglages : `visitesTypes`, `visitesCadre`, `visitesProfils`,
`visitesConsultantProfil` ; la checklist du type « Régulière » reste `visitesChecklist`, un seul réglage lu aux
deux endroits. Les types livrés : reguliere (23 points), production (14), hygiene (12), msp (8), bilan (10),
ouverture (19), suivi (dynamique : les plans d'action ouverts), revisite (dynamique : les points non conformes de
la dernière visite).

| Route | Ce qu'elle rend ou fait |
|---|---|
| `GET /visites/cadre?mois=` | `types[]` (code, nom, duree, profil, profilNom, actif, dynamique, annoncee, mode, rapportAuto, checklist[], taches[] {quand, delai, libelle}, points, nbTaches), `cadre[]` (id, shop, type, nb, par, profil, consultant, consultantNom, auto), `attendu[]` (le cadre face au réel du mois : attendu, faites, planifiees, aPlanifier, derniere, prochaine), `profils[]`, `consultants[]` (avec profil), `magasins[]`. |
| `PUT /visites/cadre` | `types[]` (la régulière avec `checklist` écrit `visitesChecklist`), `cadre[]`, `profils[]`, `consultantProfil{id: code}`. Rend la lecture. Depuis le 09/12/2026 chaque type porte `mode` (`sur_place` par défaut, `visio`, `au_choix`) et `rapportAuto` (booléen, faux par défaut, sans effet avant le lot 3). Un type nouveau peut porter `copieDe` (le code d'un type existant) : il prend sa checklist et ses tâches. Un type envoyé sans `checklist` ou sans `taches` garde les siennes. Un `mode` inconnu devient `sur_place`. Refus 422 : « Une visio est toujours annoncée : <nom du type> » (type `visio` non annoncé) et « Type absent de l’envoi : <code> » (un type existant omis de `types[]`). Un envoi refusé n'écrit rien. |
| `PUT /visites/types/{code}/formulaire` | Siège seul (10/12/2026, lot 2 des visites, `consultant/src/visites_tfb.php`). `controles[]` ordonnés : `{tache: id TF Buddy \| null, module, moduleNom?, nouvelle: {nom, nomNl, ref, photo (aucune, facultative, obligatoire), reponse (aucune ou un type de réponse), choix, min, max, unite, score, poids, description} \| null}`. Écrit dans TF Buddy, par le compte du cockpit : la structure « Visites › Visites › <module> » pour les tâches à créer ; les tâches nouvelles (`POST /tasks` sans fréquence, jour, heure ni niveau ; priorité 3 ; photo requise si `obligatoire`), inscrites dans `con_controle` dès leur création (une `ref` ou un même nom de tâche de visite dans le même module reprend la tâche : une relance ne crée rien en double) ; le néerlandais (`PATCH /tasks/{id}/name-aliases`) ; la checklist « Visite · <nom du type> » (créée, son numéro écrit aussitôt dans le type, ou renommée avec son corps complet relu) ; les lignes ajoutées et retirées, puis `POST …/tasks/reorder` avec la liste entière ; relue. Le type reçoit `formulaire` `[{tache, module, nom lu}]` seulement si l'ordre relu est celui demandé. Une tâche du magasin n'est jamais modifiée. `moduleNom` : le nom tapé d'un module créé à l'écran (« Propreté » pour `proprete`), la sous-catégorie TF Buddy se cherche et se crée par ce nom, accents compris ; le réglage `visitesTfbModules` ne garde qu'un nom que TF Buddy a (celui de la sous-catégorie trouvée ou créée, ou relue une fois le formulaire écrit ; un module dont toutes les tâches existent et sans sous-catégorie n'en garde aucun) : une demande refusée (422, 424) n'en garde aucun, et une relance au nom corrigé crée la sous-catégorie sous ce nom-là ; et les lectures (checklist résolue, `GET /visites/controles`) le rendent ; un module livré ou déjà nommé garde son nom. Rend `{ok, checklist, operations[], relu[], type}` ; 409 « Écritures dans TF Buddy fermées : … » tant que la porte (`visites_tfb_test.php`) n'a pas conclu « invisible » (réglage `visitesTfbOuvert`), rien d'écrit ; 404 code inconnu, 422 type dynamique ou contrôle illisible, 424 `{error, operations[], checklist, relu[]}` quand TF Buddy refuse ou n'a pas l'ordre demandé (424 et non 502 : le client du cockpit rejoue une fois un PUT qui reçoit 502, 503 ou 504). |
| `GET /visites/controles` | Siège seul (10/12/2026, lot 2 des visites, `consultant/src/visites_tfb.php`). Chaque tâche que le cockpit garde (`con_controle`) ou qu'un formulaire de type contient : `{controles: [{tache, ref, nom, nomNl, module, moduleNom (le nom gardé du module, sinon celui des checklists livrées), magasin (pas une tâche de visite), photo (aucune, facultative, obligatoire ; obligatoire si la tâche demande la photo), photoRequise, reponse (aucune ou un type de réponse), choix, min, max, unite, score, poids, types: [nom du type…], introuvable (absente du cache ou en pause)}], lu, ecrituresOuvertes}` triés par module puis par nom. Les tâches : le cache d'un jour (`vtTaches`). `ecrituresOuvertes` (10/12/2026) : faux tant que la porte n'a pas conclu (réglage `visitesTfbOuvert` absent) ; l'assistant des types grise alors « Écrire dans TF Buddy ». |
| `GET /visites/taches-tfb?q=&type=` | Siège seul (10/12/2026, lot 2). Au plus 20 tâches du cache (sans réseau) dont le nom contient `q`, sans accents ni casse, les actives d'abord : `{taches: [{tache, nom, nomNl, actif, photoRequise, sousCategorie, frequence, magasin, dejaDans (module du formulaire du type `type` qui la contient, ou null)}], q, type}`. |
| `GET /visites/checklists-tfb?q=` | Siège seul, lecture seule (10/12/2026, assistant des types ; ouverte porte fermée). Au plus 20 checklists de TF Buddy dont le nom contient `q` (sans accents ni casse), par nom, hors celles « Visite · » : `{checklists: [{checklist, nom, taches (celles que la liste porte, 0 sinon), quand (l'heure que TF Buddy rend, vide sinon)}], q}`. 424 `{error}` si TF Buddy refuse la lecture. |
| `GET /visites/checklists-tfb/{id}/taches?type=` | Siège seul, lecture seule (10/12/2026). Les tâches de la checklist dans son ordre : `{checklist, nom, taches: [{tache, nom, nomNl, actif, photoRequise, sousCategorie, frequence, magasin, dejaDans, photo, reponse, introuvable}], type}`. `photo` / `reponse` : ceux de `con_controle` si la tâche y est, sinon `obligatoire` si TF Buddy demande la photo (`aucune` sinon) et `etat`. Une tâche absente du cache relit le cache une fois, puis `introuvable: true`. 424 `{error}` si TF Buddy refuse, 404 si la checklist n'est pas dans sa liste. |
| `PUT /visites/controles/{tache}` | Siège seul (10/12/2026, lot 2). `{photo, reponse, choix, min, max, unite, score, poids, module?, nom?, nomNl?}`, un champ absent garde sa valeur (un `moduleNom` envoyé est ignoré : la tâche est seulement rangée, aucun nom de module n'est gardé) ; nettoyé par `viPointNormalise` (sans réponse : score faux, poids 1). Tâche du magasin : seuls les réglages du cockpit s'écrivent ; un nom, un néerlandais ou une photo obligatoire qui changent TF Buddy → 422 « Tâche du magasin : nom et photo se changent dans TF Buddy. », une photo sous obligatoire quand la tâche demande la photo → 422 « La tâche TF Buddy demande la photo » ; sans ligne, elle en reçoit une (`ref` t<id>, module demandé, d'un formulaire ou de sa sous-catégorie). Tâche de visite : le néerlandais (`PATCH /tasks/{id}/name-aliases`), puis le nom et la photo requise (`PATCH /tasks/{id}` avec son corps complet relu) partent dans TF Buddy avant la base. Rend `{ok, controle, operations[]}` ; 404 tâche inconnue, 422, 424 `{error, operations[]}` quand TF Buddy refuse, sans rien écrire dans `con_controle` ; 409 porte fermée (`visitesTfbOuvert` absent) pour un changement qui partirait chez TF Buddy, rien d'écrit (les réglages du cockpit seuls passent). |
| `POST /visites/controles` | Siège seul (10/12/2026, lot 2). `{nom, nomNl, module, moduleNom?, photo, reponse, choix, min, max, unite, score, poids, ref?, description?}` : la structure « Visites › Visites › <module> », la tâche de visite (`POST /tasks`, comme le formulaire d'un type), sa ligne `con_controle` inscrite dès la création, son néerlandais ; ajoutée à aucun type. 201 `{ok, controle, operations[]}` ; 422 demande illisible ; 409 `{error, tache}` une tâche de visite de même `ref`, ou de même module et même nom, existe ; 409 `{error}` porte fermée (`visitesTfbOuvert` absent), rien d'écrit ; 424 `{error, operations[]}` quand TF Buddy refuse (après la création, `tache` en plus). |
| `GET /consultants/gestion?consultant=u6&mois=2026-10` | l'écran Gestion consultant : `consultant`, `consultants[]`, `visites[]` du mois ±6 jours (tous consultants, `mienne`, `typeNom`, `magasin`, `points{total,faits,ko}`, `google` le lien « Ajouter à Google Agenda »), `plans[]` ouverts, `taches[]` (ouvertes, du mois, faites ce mois), `cadre[]` (= attendu), `boutiques[]` (feu, dernière et prochaine visite), `reseau[]` (consultant × magasin : dernière, prochaine, responsable ; visites du mois, tâches ouvertes et en retard), `helpdesk` (les cas du panel quand il répond), `agenda` (`ics`, `webcal`, `invitations`, `smtp`, `notePanel`). `consultant=tous` pour le réseau ; sans paramètre, le compte connecté (`consultantIdCompte`). |
| `POST /consultants/taches` | `titre`, `consultant` (sinon le compte), `shop`, `echeance`, `detail`, `source` (perso…), `visite_id`, `client_id` (rejouable). |
| `PUT /consultants/taches/{id}` | `statut` (a_faire, en_cours, fait, annule — `fait_le` posé), `titre`, `detail`, `echeance`, `shop`. |
| `GET /consultants/{id}/visites.ics?jeton=` | le flux iCalendar du consultant (−60 j … +180 j, hors annulées), **sans session** : le jeton de l'adresse (`vcIcsJeton`, HMAC du jeton des visites) est sa clé. Google Agenda s'y abonne (« À partir de l'URL ») et le relit toutes les 12 à 24 h. |
| `POST /visites` | accepte `type` (code) ; la durée vient du type si elle n'est pas donnée ; la réponse porte `suite` : `taches` créées, `invitation` (`envoye`, `motif`, `a`). |
| `PUT /visites/{id}` | accepte `type` ; déplacée (date, heure, durée, consultant, type) → les tâches ouvertes du type suivent, `ics_seq` + 1, invitation « Mise à jour » ; annulée → tâches annulées, invitation CANCEL ; terminée → les tâches « pendant » faites, note VISIT déposée au panel si `seuils.notePanel`. |
| `PUT /visites/{id}/points` | le module est un code court (celui de la checklist du type), plus seulement ceux de la liste standard. |
| `GET /visites/app` | en plus : `types[]`, `cadre[]`, `taches[]` (celles des visites servies), `consultants[].profil`, `boutiques[].derniereVisite.type` et `prochaineVisite.type`. |

Seuils ajoutés (`visitesSeuils`) : `invitations` (vrai : l'invitation .ics part au consultant à chaque visite
planifiée, déplacée, annulée — SMTP requis), `notePanel` (faux : à la clôture, une note de type VISIT est
déposée dans le panel, type « Visite » de `notePanelDeposer`). `viFrequence` lit le cadre quand il est réglé
(30 / visites par mois), la fréquence en jours reste le repli.

### Les franchisés — évaluation et suivi (09/10/2026)

Module `consultant/src/franchises.php`. Rien n'est ressaisi : tout est lu là où il vit, une source qui ne répond pas rend
son `motif`.

| Route | Ce qu'elle rend |
|---|---|
| `GET /franchises` | `magasins[]` : feu, motifs, `responsable` (le consultant du cadre), `journalier` (`mois` {atteinte, ca, budget, pro, proLus, proJours} : le CA du mois face au budget attendu à date et la part du CA pro, d'après `/exploitation/periode?vue=mois` ; scoring du trimestre courant, tâches sur 30 jours `pct` et `joursObligManques` d'après `con_tache_jour` et les obligatoires du scoring, invendus 7 jours `part` du CA seulement avec sa `cible`, `revues` (points moyens des tâches notées sur 30 jours `moyenne`, `nc`, `mineures`, `majeures`, `critiques`), `reclamations` (réclamations fournisseur sur 30 jours `n` et `ouvertes` sans réponse), note Google, CA de la semaine), `terrain` (dernière et prochaine visite, plans ouverts et P0, planogramme de la dernière visite, dernier client mystère encodé, lignes de cadre). `_cache=600` conseillé. |
| `GET /franchises/fiche?shop=` | la fiche : `feu`, `consultants[]` du cadre, `journalier` (`mois` {ca, budget, attendu, atteinte en %, ecart, tickets, panier, pro {part, ca, tickets, panier, joursLus, jours, complet, max 40, alerte 35}, jours[]}, `tachesJour` les revues du jour, `taches` 30 jours avec `jours[]` {jour, f, t, oblig}, `invendus` {part, cible} — rien d'autre, le détail reste sur l'écran Invendus et poubelle —, `revues` {moyenne, notees, parNote[], nc, mineures, majeures, critiques, infractions[] {jour, tache, note, niveau, niveauNom, comment, recidive, suite}} d'après `mac_task_review` (toute tâche notée sous le seuil du barème `signalement`), `reclamations` {n, ouvertes, acceptees, refusees, montant, parFournisseur[], dernieres[] (5), lignes[] (toutes, 60 au plus)} d'après `ep_fournisseurs_reclamations`, `objectifs` {produits[], campagnes[]}, `remarques` {n, parOperateur[], dernieres[]}, `google`, `ca`), `terrain` (`visites` {derniere avec points et ecarts, prochaines, mois, historique}, `plans`, `cadre`, `msp`, `mspVisites`, `conformite` (`vcConformiteMagasin`), `scoring`, `plano`, `equipe`, `app`), `journal[]` (visites terminées, événements des plans d'action, remarques, client mystère, 60 jours, `volet` journalier ou terrain). Depuis le 24/10/2026, la page du franchisé `suivi/?shop=&jeton=` en reprend le volet journalier et le journal par `GET /suivi/franchise` ; `dashboard/suivi.html?shop=` redirige vers elle. |

| `GET /consultants/checklists?consultant=&shop=` | les checklists **des consultants** seulement, rien que l'API du panel : `consultants[]` {id = membership, nom, poste, niveau, moi} d'après `/panel/consultants` ; `choisi` (le compte du cockpit par défaut) ; `checklists[]` {id, nom, description, poste de travail, heure, taches[] {id, nom, description, section, categorie, sousCategorie, frequence, jour, heure, obligatoire, priorite, photoRequise, note, faitPanel}} : les checklists du cadre opérationnel (`/operational-framework/checklists` et `…/{id}/tasks`) qui portent des tâches du poste, puis « Tâches du poste » pour le reste ; les tâches du compte viennent de `/consultant/tasks?date=` avec leur état (`faitPanel`), celles d'un autre consultant de `/levels/{niveau}/tasks` sans état ; `saisies` {taskId: {etat, commentaire, panel, le, par}} : ce qui est rempli aujourd'hui pour ce magasin. |
| `POST /consultants/checklists` | le formulaire de visite : `{ shop, consultant, consultant_nom, moi, checklist_id, checklist_nom, panel, taches: [{task_id, nom, etat: fait | pas_fait | na, commentaire}] }` → `{ ok, enregistrees, panelEnvoyees, panelRefusees, saisies }`. Gardé par magasin, jour, consultant et tâche (`con_consultant_checklist`, mis à jour si la tâche est remplie de nouveau). Une tâche « fait » du compte du cockpit part au panel (`POST /consultant/tasks/{id}/mark-as-done` avec le commentaire), une fois par jour : le panel compte une complétion par jour, pas par magasin. 422 sans magasin, sans consultant ou sans tâche remplie. |
| `GET /franchises/meteo?shop=` | la météo du franchisé, lue par le consultant seulement (elle n'est pas dans `/franchises/fiche`, que lit la page du franchisé) : `echelles` (moral, envie, equipe, relation, finances — comment il se sent financièrement —, de 1 orage à 5 soleil), `retardsTypes` (codes des paiements en retard), `derniere`, `meteos[]` {le, consultant, moral, envie, equipe, relation, finances, payeATemps (true, false ou null si pas demandé), retards[], retardsLib[], retardsInfo, envies, demandes[] {texte, tacheId, statut, faitLe}, inquietudes, note}, `tendance[]` (12 dernières, chronologique, avec finances et payeATemps), `demandesOuvertes`. |
| `POST /franchises/meteo` | `{ client_id, shop, le?, moral, envie, equipe, relation, finances, paye_a_temps: 1 ou 0, retards: [atelier, fournisseurs, loyer, salaires, impots, banque, autre], retards_info, envies, demandes: [texte] ou texte une par ligne, inquietudes, note, taches: true }` → `{ ok, meteo, taches }`. Chaque demande devient une tâche du consultant (`con_consultant_tache`, source `perso`, échéance J+7) sauf `taches: false`. Idempotent par `client_id`. 422 si le magasin manque, si tout est vide, ou si `paye_a_temps` vaut 0 sans `retards_info` (le détail est obligatoire). `retards` et `retards_info` ne sont gardés que si `paye_a_temps` vaut 0. Table `con_franchise_meteo` (colonnes `finances`, `paye_a_temps`, `retards`, `retards_info` ajoutées le 28/10/2026 si elles manquent). |

Le cockpit : section « Franchisés · évaluation et suivi » du rail — Fiche franchisé, Scoring du trimestre, puis
La fiche suit la visite en cinq étapes : 1 Agenda (les visites des 14 jours, le choix du magasin), 2 Checklist (les
checklists du consultant, puis la liste des tâches et le formulaire), 3 Santé du magasin (CA du mois face au budget,
part B2B, scoring, ses postes Google et Tâches, infractions mineures, météo, puis les deux volets et le journal),
4 Benchmark réseau, 5 Fin de visite (la météo : comment se sent le franchisé). Sur tablette, la fiche devient l'application du consultant, comme la PWA Visites : en-tête d'app (☰, logo, magasin, relire, page du franchisé, initiales), en-tête d'étape avec ‹ et « étape n / 5 », barre des 5 étapes fixe en bas. `?app=consultant` force ce mode à toute largeur, ouvre la fiche et pose le manifeste `consultant.webmanifest` (installable sur l'écran d'accueil, sans service worker). Sur ordinateur, rien ne change. Le rail :
deux sous-menus (Suivi journalier et opérations : tâches et contrôles photo, objectifs, remarques
opérateurs, note Google, reporting — l'entrée Invendus et poubelle est revenue sous Magasins, le suivi du
franchisé ne gardant que la part des invendus dans le CA et les réclamations fournisseur ; la fiche et la page
du franchisé lisent en trois niveaux : la tuile KPI dit le chiffre, dépliée elle montre son détail, « Tout voir »
ouvre une modale sur la liste complète — infractions, réclamations, tâches jour par jour, plans d'action ; Suivi de terrain : gestion consultant, visites, client mystère, conformité
du comptoir). Écrans nouveaux : `#/gestion-consultant`, `#/fiche-franchise`, `#/remarques-operateurs`
(`GET /equipe/remarques`). Les anciennes adresses restent valables.

### `GET /analyse/pnl/mois` — le P&L mois par mois d'un magasin, depuis le P&L quotidien du panel (09/10/2026)

`GET /analyse/pnl/mois?shop=4&du=2026-02&au=2026-10[&tous=1][&jours=1][&rafraichir=1]`. Le panel ne sert le P&L
mensuel que pour le mois courant, mais son P&L quotidien (`/consultant/shops/{id}/pnl/daily?date_from&date_to`)
sert le passé : un appel par mois et par magasin (`tous=1` : chaque magasin actif), en parallèle, agrégé en
`ca`, `matiere`, `labour`, `overhead`, `resultat` avec leurs parts du CA, les jours servis et les jours avec ventes.
Mesuré le 09/10/2026 : `material` et `result` sont à zéro sur presque tous les jours (le panel ne porte pas la
matière, cf. ticket T5a) ; `labour` et `overhead` sont ce que le franchisé encode. Les mois clos se gardent 24 h
(`pnlMois:<shop>:<mois>`), `jours=1` joint le détail par jour. Né pour le dossier investisseur de Halle.

### `GET /dossiers/fichiers` et `POST /dossiers/fichiers/envoyer` — les dossiers déposés dans `consultant/docs/dossiers/` et leur envoi en pièces jointes (09/10/2026)

Un dossier déposé est un sous-dossier de `consultant/docs/dossiers/` du dépôt (livré sur le serveur avec le reste), nommé en
slug `a-z0-9-`, avec un `dossier.json` facultatif : `titre`, `objet` (sujet du courriel), `resume` (texte du
courriel, paragraphes séparés par une ligne vide). Premiers dossiers : `halle-2026-10`, le dossier investisseur de
Halle (PDF 14 pages A4, français puis néerlandais, + classeur Excel ; `generer.py` et `classeur.py` sont les générateurs, ils ne se joignent pas), et `halle-produits-2026-10`, la liste des produits de Halle avec leur coefficient (PDF + Excel).

`GET /dossiers/fichiers[?dossier=halle-2026-10]` → `{dossiers: [{dossier, titre, objet, fichiers: [{nom, type,
octets, modifie}], octets}], adressesConnues: [...], smtp: bool, source}`. Seuls les `.pdf`, `.xlsx`, `.docx`,
`.csv`, `.png`, `.jpg` sont joignables. 404 sur un `dossier=` inconnu.

`POST /dossiers/fichiers/envoyer` `{dossier, a[, copies: [...], fichiers: [noms], objet, message]}` envoie les
fichiers du dossier (tous, ou ceux de `fichiers`) en pièces jointes par la machine SMTP du cockpit (`Smtp::envoyer`),
avec une page de garde HTML (titre, message, liste des pièces). Le destinataire `a` et les `copies` doivent être
des adresses que le cockpit connaît déjà (`adressesConnues` : destinataires des rapports de `con_rapport`, compte
et expéditeur SMTP) — pas de relais ouvert. Réponse `{ok: true, dossier, titre, a, copies, objet, pieces: [{nom,
octets}], octets, via: 'smtp', envoye}`. Refus : 404 dossier inconnu ou aucun fichier joignable, 400 adresse
invalide, 403 adresse inconnue du cockpit, 413 pièces cumulées au-delà de 20 Mo, 503 SMTP non configuré, 502 le
serveur SMTP refuse (`error` porte `Smtp::$lastError`). Chaque envoi, réussi ou refusé par le serveur, laisse une
ligne `ceo_journal_entry` (kind `dossier`, project = le slug).

### `GET /analyse/produits/coefficients` — chaque produit d'un magasin avec son coefficient, sa catégorie et son groupe (09/10/2026)

`GET /analyse/produits/coefficients?shop=4[&inactifs=1][&sonde=1]`. API du panel seulement : `/shops/{id}/products/available`
(prix pratiqué `portion_price` / `portion_price_net`, TVA, coût de recette du jour `recipe_cost_net` / `recipe_cost_gross`,
catégorie en objet avec `price_coefficient` et `groups`, `is_divisible` / `portion_size`), `/product-categories` (coefficient
cible `price_coefficient`, atelier de production) et `/product-category-groups` (le groupe, la famille : Tartes, Traiteur…).
Le coefficient est **prix HT de la pièce entière ÷ coût de recette net** (un produit divisible vendu à la portion : prix de la
portion ÷ `portion_size`). Zones de l'onglet « Recette & marge » : `ko` sous × 1,67 (marge brute < 40 %), `att` sous × 2,5,
`ok` au-delà, `mu` sans coût ni prix, `ab` recette à vérifier (coût au-dessus du prix ou sous 5 % de celui-ci, la règle de vraisemblance du P&L ; hors des médianes) ; objectif du réseau × 3,13 (matière 32 %). Un produit dont la catégorie n'a pas de groupe prend sa catégorie pour groupe. Réponse : `{shop, magasin, court, n, nChiffres,
coefMedian, zones{ok,att,ko,mu}, seuils{ko,att,objectif,food}, produits: [{id, nom, catId, cat, groupe, atelier, secteur, vie,
actif, webshop, divisible, part, tva, prixTtc, prixHt, conseille, cout, coutTtc, coef, coefTtc, margePct, foodPct, margeHt,
zone, cible, ecartCible, prixCible, prixObjectif, recette, stock}], categories: [{id, nom, groupe, atelier, cible, n, nChiffres,
coefMedian, coefMin, coefMax, zones}], groupes: [{nom, n, nChiffres, coefMedian, coefMin, coefMax, zones}], lu, source}`, produits
triés par groupe, catégorie, nom ; les produits inactifs sont écartés sauf `inactifs=1`. `prixCible` et `prixObjectif` : le prix
TTC de la pièce qui atteindrait la cible de sa catégorie, ou l'objectif du réseau, aux 5 centimes supérieurs. Relu à chaque
appel. 400 sans `shop`, 503 sans API, 502 quand le panel ne rend aucun produit. `sonde=1` rend les premières lignes brutes.

### MétaDonnée — formulaires Meta et Instagram → ERP du franchisé (28/10/2026)

Sous-menu « MétaDonnée » du rail (ERP franchisé), maquette A : quatre écrans `mdFormulaires`, `mdMapping`,
`mdLeads`, `mdSms`, un module (`marketing/public/assets/js/metadonnee.js`), un serveur (`marketing/src/metadonnee.php`). Tables
créées à la première utilisation : `mar_md_form` (formulaires, suivi, magasin, mapping), `mar_md_lead` (un lead
Meta, son état côté cockpit, son statut relu dans l'ERP, ses SMS), `mar_md_shop` (SMS du magasin),
`mar_md_journal` (le cycle). Réglages : `mdReglages` (erp, sms, meta, cp), `mdMeta` (`source` des clés, ID de
l'application et de la Page, adresse de rappel, jeton de vérification, bilan de la dernière connexion), `mdMetaSecret`,
`mdMetaJeton`, `mdMetaJetonCrm`, `mdSmsJeton` (jamais renvoyés), `mdCycle`, `mdJeton` (horloge).

**Clés Meta : celles du CRM** (30/10/2026). Par défaut (`source` « crm »), l'ID et la clé secrète de l'application,
l'ID et le jeton de la Page sont ceux du CRM candidat, relus à chaque appel dans la base partagée — `crm_settings`
(`meta_app_id`, `meta_app_secret`, `meta_page_id`, `meta_page_token`), complété par `meta_connexion` (`app_id`,
`app_secret`, `page_id`, `page_token`, puis `system_token`), la table que le CRM publie pour Social & Ads. Rien n'y
est jamais écrit : si le jeton du CRM est celui de l'utilisateur système, le jeton de la Page qu'en tire « Connecter
et tester » est gardé dans `mdMetaJetonCrm` (`{de: sha256 du jeton du CRM, jeton}`), oublié dès que le CRM change le
sien. Avec les clés du CRM, l'application est la sienne : son adresse de rappel n'est jamais prise, le Cockpit relève
(mode `releve`). `source` « cockpit » : les clés saisies à l'écran (`mdMeta`, `mdMetaSecret`, `mdMetaJeton`).

**Lectures**

- `GET /metadonnee` — tout ce que les quatre écrans lisent : `statut` (meta — `source` `crm`|`cockpit`, `crm`
  (`{le}` : dernière publication du CRM, `null` sans CRM dans la base), configuré, Page, mode `webhook`|`releve`,
  dernière connexion —, erp, sms, smtp, cron), `reglages`, `champs` (les champs de l'ERP et leur règle), `besoins`, `statuts`, `formulaires[]`
  (questions avec dernière réponse et suggestion, mapping enregistré ou `null`, `mappingSuggere`, `valeurs`,
  `champsNeufs`, leads 30 j, `fb`/`ig`, `ignores`), `magasins[]` (SMS et chiffres 30 j), `resume`, `journal`.
- `GET /metadonnee/leads?filtre=tous|pas_vus|retard|a_attribuer|a_corriger|attente|contactes|connectes|perdus&shop=&form=&q=&jours=30&limite=150`
  → `{filtre, comptes, total, leads[]}`.
- `GET /metadonnee/leads/{id}` → `{lead, reponses[{key,label,valeur,champ}], payload, journal}`.
- `GET /metadonnee/cron?jeton=` — l'horloge (bin/metadonnee_cron.sh, chaque minute).

**Écritures**

- `PUT /metadonnee/meta` `{source?: crm|cockpit, appId?, pageId?, secret?, jeton?, rappel?}` — d'où viennent les clés
  (changer de source efface le bilan de la dernière connexion) ; les clés propres (un secret vide n'efface rien).
  `POST /metadonnee/meta/connecter` — « Connecter et tester » : `{ok, etapes[{titre, ok, detail}], meta}` ; l'adresse
  de rappel de l'application n'est prise que libre (ou déjà la nôtre), en https sur un nom de domaine, et jamais avec
  les clés du CRM.
- `POST /metadonnee/formulaires/relire` — les formulaires de la Page (`/{page}/leadgen_forms`, questions comprises).
  Un nouveau formulaire arrive NON suivi, magasin suggéré.
- `PUT /metadonnee/formulaires/{id}` — `{suivi?, affectation?: magasin|cp, shopId?, mapping?: {question: champ|ignorer}, valeurs?: {question: {réponse: code}}, par?}`.
  Enregistrer le mapping libère les leads qui l'attendaient (`liberes`).
- `POST /metadonnee/formulaires/{id}/rattrapage` `{jours}` — l'historique d'un formulaire (90 j au plus chez Meta).
- `POST /metadonnee/apercu` `{formId, mapping, valeurs, leadId?}` — ce qui partirait, sans rien envoyer : `{route, payload, manques, avertissements, consentement, magasin}`.
- `PUT /metadonnee/leads/{id}` `{shopId, envoyer?}` — attribution à la main (puis envoi).
- `POST /metadonnee/leads/{id}/envoyer` — renvoyer à l'ERP (idempotent). `POST /metadonnee/leads/{id}/sms` — relancer le gérant.
- `POST /metadonnee/tick` — le cycle tout de suite. `PUT /metadonnee/reglages` `{erp?, sms?, meta?, cp?, smsJeton?}`.
- `PUT /metadonnee/magasins/{id}` `{smsOn, smsTel, smsNom, escaladeEmail}`. `POST /metadonnee/sms/test` `{tel}`.
- **Tester les connexions** : `POST /metadonnee/sonde` (lecture seule : Meta, ERP, SMSAPI `GET /profile`, SMTP, horloge),
  `POST /metadonnee/erp/test` (la route des statuts répond-elle ?), `POST /metadonnee/erp/essai` `{shopId}` (un lead
  **TEST** envoyé pour de vrai puis relu — réponses brutes à l'écran ; il reste dans l'ERP, à y supprimer).

**Arrivée des leads** : le flux du CRM, recopié. Webhook PUBLIC `GET|POST /metadonnee/meta/leads` (hub.challenge avec
le jeton de vérification ; signature `X-Hub-Signature-256` avec la clé secrète, sinon 403 ; réponse immédiate puis
lecture du lead en trois jeux de champs, comme `fl_meta_traiter`) — quand l'application est au Cockpit. Sinon (son
webhook va au CRM) : relève des formulaires suivis toutes les 2 min sur un jour. Filet horaire sur 3 jours dans les
deux cas. Un lead d'un formulaire non suivi n'est pas lu : il est seulement compté.

**À créer côté panel (atelierby.tfbuddy.com/api/v1, compte consultant)** — les routes sont des réglages
(étape 2 → Connexion ERP) ; défauts :

`POST /consultant/leads` — idempotent sur `meta_lead_id` (un second envoi rend 409 ou 200 avec le même `id`) ;
400/422 = refus sur le contenu (le cockpit ne rejoue pas, le consultant corrige) ; 5xx = rejoué (5 min, 10, 20… 6 h).

```json
{ "meta_lead_id": "1234567890", "shop_id": 12,
  "source": { "channel": "meta_leadgen", "platform": "ig", "form_id": "9001", "form": "Lunch au bureau — Gosselies",
              "page": "L'Atelier by Gosselies", "campaign": "Lunch Charleroi · oct.", "ad": "Carrousel lunch", "received_at": "2026-10-28T10:24:00+01:00" },
  "company": { "name": "Fiduciaire Delvaux & associés", "zip": "6041", "city": "…", "vat": "…", "address": "…" },
  "contact": { "first_name": "Claire", "last_name": "Mertens", "email": "c.mertens@…", "phone": "+32476123456", "role": "Office manager" },
  "lead":    { "headcount": 35, "need": "daily_lunch", "wanted_date": "2026-11-04", "consent": true, "note": "Nous avons 3 végétariens" } }
```
Réponse attendue : `{"id": "L-20488", "status": "new"}` (aussi lu sous `data`, `lead` ; `lead_id`, `reference` ; `statut`, `state`).
Un lead d'essai porte `"test": true` et `meta_lead_id` `TEST-…`.

`GET /consultant/leads?ids=L-20488,L-20489` → une liste (à la racine ou sous `data`/`items`/`leads`) de
`{id, meta_lead_id, status, seen_at, contacted_at, connected_at}`. `status` : `new`, `seen`, `contacted`
(ou `quote`, `meeting`, `trial`), `office_created`, `office_connected` (ou `won`, `converted`), `lost`
(ou `cancelled`) — les équivalents français (`nouveau`, `vu`, `contacte`, `bureau_cree`, `bureau_connecte`, `perdu`)
sont lus aussi. « Bureau connecté » = le bureau a son compte au webshop (office + tournée validés).
**La modale d'une catégorie en deux onglets (10/10/2026, maquette A).** Le (i) d'un groupe ou d'une catégorie ouvre deux onglets. « 12 dernières semaines » : la courbe du magasin face à la moyenne par magasin du réseau, la tendance du magasin en pointillé (droite des moindres carrés sur les semaines closes) et, sous l'axe, l'écart de chaque semaine à la précédente (▲▼ %) ; à côté, la tendance des 4 dernières semaines closes face aux 4 d'avant, la même pour le réseau, la pente par semaine, la meilleure et la plus faible semaine, la semaine en cours, l'écart au réseau . Le tableau des sous-catégories a été retiré (10/10/2026). « La journée · 6 h – 18 h » : les ventes de chaque heure du jour choisi (bleu) face à la moyenne des 6 derniers mêmes jours (gris), l'heure en cours au trait rouge ; à côté, le vendu, la moyenne à la même heure, l'écart, l'heure forte, la part d'avant midi et celle d'habitude, une journée moyenne. CA ou pièces. Plus de tableau de chiffres : un clic sur une semaine ou une heure montre ses valeurs dans une mini-vignette (un second clic la retire ; la fiche produit aussi). Nouveau `GET /analyse/categories/journee?shop=&niveau=groupe|categorie&nom=&date=` : `{date, jourNom, maintenant (le jour même), jours (les mêmes jours lus), manquants, heures: [{h 6…17, ca, q, moyCa, moyQ}]}`, lu dans les relevés de tickets (`svProduitsJour`), un jour sans aucune vente au magasin ne compte pas dans la moyenne.

**Tablette (10/10/2026).** Sous 760 px, les vignettes des jours de la frise gardent le montant entier (sans « € » ni « obj. »). La jauge de l'objectif du jour : quand le jour, J−7 ou la projection dépasse l'objectif, l'échelle s'allonge jusqu'au plus haut et l'objectif devient un repère sur les deux pistes, son montant sous l'axe à sa place ; le trait « journée écoulée » se place sur l'objectif au prorata de la journée.

**Fiche produit sans tableau, « Ta place dans le réseau » dans l'Opérationnel (10/10/2026).** La fiche produit perd son tableau des semaines : un clic sur un point de la courbe montre ses valeurs dans la mini-vignette (pièces du magasin, du réseau). La zone cliquable de chaque semaine passe au-dessus des points, pour qu'un doigt posé sur un point ouvre la vignette (modale des catégories aussi). Le bandeau « Ta place dans le réseau » (chiffre d'affaires, clients, panier moyen, marge brute, B2B) s'affiche dans l'Opérationnel juste au-dessus de l'objectif du jour, sur la journée comme en vue Jour.

**Fiche produit, onglet Prix et Recette & marge (10/10/2026).** L'onglet « Prix face au réseau » montre le prix de vente en caisse du magasin (`portion_price_gross` de products/available, le prix pratiqué) à côté du prix encaissé, et les autres magasins : en gris et nommés dans le nuage (un clic sur un point : prix de vente, prix encaissé, pièces pour 10 000 €, pièces vendues), et en liste sous le côté (magasin, vente, encaissé, pièces pour 10 000 €). `GET /analyse/produits/magasin` porte `prix.magasins` : `[{nom, moi, p, v10k, q, brut}]` et `prix.magasin.brut`. Les lignes d'explication sont retirées (onglet 1 : « en pièces ; un grand magasin vend plus… » ; Prix : « prix encaissé = chiffre ÷ pièces… » ; Recette & marge : « une pièce vendue aujourd'hui · coût de recette… »). Une recette d'une seule ligne (le produit acheté tel quel, 100 % du coût) n'a plus de liste déroulante. L'axe des pièces de la courbe des 12 semaines prend un pas rond au-delà de 60 (une catégorie compte des milliers de pièces).

**`GET /ventes/tickets?shop=&date=&cat=` (ou `&q=`) (10/10/2026).** Les tickets d'un jour qui portent une catégorie (ou un mot du nom d'un produit), ligne par ligne, pour lire une promotion ou une remise : `{ticketsDuJour, ticketsLus, tickets: [{id, heure, total, remiseTicket, bon, pro, lignes: [{pid, nom, cat, vise, q, pu, remise, total, portion}]}]}`. Lecture seule, rien n'est gardé ; ni client, ni vendeur, ni remarque.

**Mode de service (11/10/2026).** `&service=0` garde les tickets d'un mode de service, toutes leurs lignes (`vise: true`). Seuls ces tickets se lisent. Chaque ticket porte `service` (l'`id_serving_method` de la liste du panel), la réponse aussi. Mesuré à Halle du 1er au 11/10 : 0 = sur place (le compte colle heure par heure à `eat_in_qty` de l'heure par heure), 2 = à emporter ; 21 tickets sur place sur 1 659. Avec `cat` ou `q`, le filtre s'ajoute : les tickets du mode, la ligne visée seulement.

**Pro = TVA valide (11/10/2026).** Un ticket ne compte pro que si le panel le marque client pro (`is_client_b2b`) ET que la fiche du client porte un numéro de TVA valide (`client.tax_number` ; BE : clé modulo 97 ; autre pays de l'UE : forme). Mesuré à Halle le 11/10 : 6 tickets marqués pro pour 469,20 €, une seule fiche avec TVA (114,50 €), cinq sans TVA ni nom de société.
- `vpTvaValides(shop, clés)` : le verdict par client, lu à la fiche (`/shops/{id}/clients/{id}`) et gardé dans `vpTva:{shop}` (six heures s'il est bon, une heure sinon : une fiche complétée au panel compte dans l'heure). Une fiche illisible garde l'avis du panel ; un ticket sans identifiant de client n'est pas pro.
- Le relevé `b` gardé dans `svP{shop}:{date}` reste l'avis brut du panel ; `vpFiltreTva` le filtre à la lecture (`vpLu`, `vpJour`, `vpGraveListe`, donc le Résultat, le split pro / comptoir, la règle des 40 %, les clients manquants au comptoir). Jours passés compris : une fiche complétée fait revenir ses tickets au pro.
- `GET /exploitation/pro` : `jour.sansTva` (le jour) et `sansTva` (les 30 jours) `{tickets, ca}` = ce qui est marqué pro au panel sans TVA valide, compté au comptoir. La carte « Clients pro » le dit : « N tickets marqués pro sans TVA valide… à compléter dans le panel ».
- Les pièces pro (production, planogramme) : le relevé garde `pbc` = les pièces pro client par client ; `svPbValide` n'en garde que les clients à TVA valide. Un relevé d'avant sans `pbc` se range client par client au cron (`svB2bMoisson`) ou à la demande, faute de budget il garde son `pb`. Un relevé du jour sans `pbc` se relit une fois en entier.
- `GET /ventes/tickets` : `pro` suit la même règle. Les commandes du plan de production aussi (`pro` = client pro à TVA valide, ou département de société).

**Lignes retirées du dashboard (11/10/2026, demande de Sam).** « Pas déclenchées : … » sous les promotions de Bundles vendus ; le sous-titre des sources du P&L (« matière : coût des recettes vendues · personnel : … · frais généraux : … », jour, semaine et mois) ; le sous-titre « ce qui manque dans la caisse et le panel · la ligne « Non ventilé » ci-dessus » de la carte À compléter. Dans la fiche produit, onglet Recette & marge : la source de la recette (« API du panel : /shops/{magasin}/recipes/{recette}/cost… », toujours dans `source` de la réponse) et la note du coefficient « ce que le prix fait de la matière : prix de vente ÷ coût de recette ». Les paliers « Le prix pour y arriver » (marge 40 %, sa catégorie, le prix réseau, marge 60 %, le magasin aujourd'hui, objectif) sont retirés aussi : trop d'information ; le prix se tape toujours dans la carte du coefficient. Les pastilles d'en-tête des fiches (`.fi-chip`) passent en rectangles aux coins arrondis de 4 px. Dans Opérationnel : la mention « ventes encaissées, pro compris » (« tickets encaissés, pro compris » en Clients) à droite de la carte Heure par heure, et au téléphone la ligne de renvoi « Le P&L, les ventes par catégorie, les promotions et les portions : Exploitation › · Les photos, les commandes, le stock et la poubelle : Contrôle › » ; les onglets du bas y mènent. Puis toutes les petites phrases des sections d'Opérationnel : les sous-titres du duel chiffre par chiffre (« à la même heure, puis la journée entière de la semaine passée »), d'Heure par heure (« le cumul d'aujourd'hui face à… »), de La journée (« de 04:00 à 20:00 · le trait rouge… »), de La vitrine (« à HH:MM · prévision des 6 derniers… », « ce qui est sorti du four face à… »), des Ventes par catégorie (« groupe › catégorie › produit · barre… · couleur… · coef… », et ceux des onglets Treemap, Promotions et Portions) et des Bundles vendus (« la journée · catégorie Bundle ») ; la règle de chaque durée de vie à côté de « N réf. » ; la puce de source de l'objectif (« budget du mois · profil des … ») et celle sans objectif ; « en direct · relu toutes les 2 min » sous l'heure ; « à encoder à la fermeture » et « pas de promotion posée pour aujourd'hui » ; « · face aux 6 derniers … » du titre des ventes au comptoir et « en euros, au prix de vente, hors commandes » de sa légende ; « une case par heure · cadre noir… » de la légende de la vitrine et l'aide « ▸ un clic ouvre la sous-catégorie… » ; « les écarts d'abord · un clic ouvre la photo en grand » sous les contrôles en photo. La raison de la cloche barrée du stock passe en infobulle. Aussi : « la journée · anonyme » sous « Ta place dans le réseau » (reste le nombre de magasins et les 🏆) ; l'aide « à chiffrer dans le panel… » et « à rattacher à un produit dans la caisse » d'À compléter ; dans le P&L, la source sous chaque ligne (« recettes vendues · estimé… », « mesure », « coût de production des pièces jetées ») : restent les seuils, les pièces jetées et « rien déclaré au panel ». `coutMatiereSource`, `labourSource` et `overheadSource` restent dans la réponse. Dans le cockpit, écran Résultat : le sous-titre de la page (« La journée, la semaine et le mois du réseau, face à l'objectif… Ouvrez une ligne pour le détail du magasin. ») et la phrase de chaque onglet (Jour, Semaine « l'objectif, ce qui est fait, ce qui reste… », Mois, Analyse réseau). Un écran au sous-titre vide n'affiche plus de ligne vide sous son titre. Les invitations « Ouvrez une ligne… » sous les tableaux Jour, Semaine et Mois et la note de source sous le tableau Semaine et Mois sont retirées aussi.

**Pondération des jours et caches du Résultat (11/10/2026).** Adopter une pondération (`POST /exploitation/ponderation-jours`) périme tout calcul gardé avant l'heure d'adoption (`adopteLe`) : `/exploitation/jour` et `/exploitation/periode` (rcServi) le servent alors comme périmé (`cache.frais` faux, `cache.relu` vrai) et le recalculent aussitôt, et le calcul des objectifs de la tablette n'est plus frais. Les objectifs du jour, de la semaine et du mois du dashboard, du cockpit et de la tablette suivent donc la nouvelle pondération dès l'affichage suivant, au lieu d'attendre la fin du cache (jusqu'à une heure pour un jour passé). Restent les chiffres, les états (« 🏆 objectif atteint », la prochaine cuisson) et les clés de couleur des légendes.

**Main-d'œuvre, frais généraux et marge nette des mois passés (11/10/2026).** Le tableau « mois par mois » de la vue Année (`GET /stores/perf`) lisait la main-d'œuvre, les frais généraux et la marge nette dans `mac_shop_monthly_pnl`, une copie du P&L mensuel du panel qui ne porte que juillet et août 2026 (août : frais généraux à 111,9 % du CA). Mesuré : le résumé quotidien du panel (`/shops/{id}/statistics/daily-summary?date=`) rend `employee_cost` et `shop_cost` pour tout jour passé.
- `resCoutsPeriode(shop, du, au, budget)` additionne les jours, gravés dans `dsJ:{shop}:{date}` une fois clos (resJoursPanel) ; `manque` = les jours encore sans chiffre.
- `/stores/perf` : pour chaque mois de l'année, `labourCostPct` et `overheadPct` = Σ jour ÷ CA du mois ; `margeNette` = CA − food cost − main-d'œuvre − frais généraux, `margePct` en fraction ; `coutsSource` = « panel, jour par jour ». 120 lectures au plus par requête ; un mois incomplet reste vide avec `coutsManque`.
- Le cron (`svCron` → `resCoutsMoisson`, 400 lectures par battement) remplit l'année d'avance.
- `/exploitation/periode` lit aussi les jours des mois passés : le P&L d'un mois passé a son résultat net.
- Le sous-titre « marge, labour et overhead connus depuis juillet 2026, food cost depuis janvier » est retiré.
- **API seule** (même jour, demande de Sam : « pas de table locale, API only ») : `/stores/perf` ne lit plus aucune copie locale du panel. Magasins : `/consultant/shops`. CA, tickets, panier : `/shops/{id}/statistics/sales/kpis` du mois (`pvKpisMois`, lus en parallèle par `pvKpisMoisLot`, gardés une fois le mois clos). Food cost : la heatmap de marge. Main-d'œuvre et frais généraux : le résumé quotidien, les deux années demandées (la plus récente d'abord), une somme gardée par mois clos et complet (`dsM:{shop}:{AAAA-MM}`). Seul le budget vient encore d'une table, celle du cockpit (`con_shop_month_perf`, saisi dans le cockpit). Sans réponse du panel : `[]`, plus de repli local. Le cron remplit l'année en cours et la précédente. Un jour clos se grave dès que le panel répond, même sans planning : sans vente ni planning (fermé, avant l'ouverture) il compte 0 € ; vendu sans planning, il rend la main-d'œuvre du mois inconnue (`sansPlanning`, le tableau affiche « — » avec le nombre de jours en bulle, les frais généraux restent). Un mois encore en lecture affiche « … ».

**Le P&L mensuel du panel (11/10/2026).** `/stores/perf` lit la main-d'œuvre et les frais généraux de chaque mois dans `/consultant/shops/{id}/pnl/monthly?from=AAAA-MM&to=AAAA-MM` (24 mois au plus ; sans `from`/`to` la route répond 422) : un appel par magasin (`resPnlMensuel`, une année par appel — mesuré : 22 mois d'un coup ne répondent pas pour trois magasins sur quatre —, gardé dans `pnlM:{shop}`, le mois en cours relu passée l'heure). Le mois en cours prend le cumul jour par jour à date (resCoutsPeriode) : le P&L mensuel y compte les frais du mois entier face au CA à date (Halle, 11/10 : 68,9 %). Le poste `material` y vaut 0 : le food cost vient de la heatmap. Recoupé à Halle avec le résumé quotidien additionné : septembre 9 477,50 € contre 9 458 € de personnel, 13 042,65 € de frais des deux côtés. Les jours vendus sans planning (relevé jour par jour gravé par le cron, lu sans appel) posent `sansPlanning` : le tableau affiche la main-d'œuvre du panel suivie d'un « ! » rouge, la bulle dit combien de jours manquent.

Les autres routes de coûts, mesurées par la sonde : `/costs` (les 9 types de frais), `/shops/{id}/costs?period=AAAA-MM` et `/shops/{id}/owner/costs?period=AAAA-MM` (les lignes de frais du mois : loyer, énergie, assurances… et leur total, 13 042,65 € à Halle en septembre). `/costs/{id}` répond 500 au panel (« CostRepository::getById() » absent de leur code).

**Sonde des coûts du panel (11/10/2026).** `GET /exploitation/couts/sonde?shop=4[&mois=AAAA-MM]` : le contrat Swagger des routes de coûts du panel (`/costs`, `/costs/{id}`, `/shops/{id}/costs`, `/shops/costs/{id}`, `/shops/{id}/owner/costs`, `/consultant/shops/{id}/pnl/monthly`, `/consultant/shops/pnl/monthly`, `/consultant/shops/pnl-summary`) et ce qu'elles rendent pour le magasin, en lecture seule. Ni mot de passe, ni jeton, ni coordonnées ; listes coupées à 15 éléments.

**Tickets et commandes (11/10/2026).** Chaque ticket de `GET /ventes/tickets` porte `refCommande` (une référence de commande sur le ticket) et `source` (la source de la liste du panel). `&commandes=1` lit en plus les commandes clients des quatorze jours d'avant (`/shops/{id}/client-orders?date_from=`, une lecture) et pose `commande` sur chaque ticket qui en encaisse une : `{canal: compt | cc | liv, retrait, passee}`, null sinon ; la réponse porte `commandesLues`.

**Tickets avec client (11/10/2026).** `&client=1` garde les tickets rattachés à un client du panel (`id_client` dans la liste), pro ou particulier, toutes leurs lignes. Chaque ticket porte `client`, `facture` (`will_be_invoiced`), `differe` (`deferral_payment`) et `pro` (`is_client_b2b`). Jamais le nom ni l'identifiant du client. Chaque ticket porte aussi `fiche` : la fiche du client relue au panel (`/shops/{id}/clients/{id}`, une lecture par client), réduite à `{lue, tva, valide, pays, pro, societe, compte}` (`vtFicheClient`) : un numéro de TVA est-il présent (au panel : `client.tax_number`), valide (BE : clé modulo 97 ; autre pays de l'UE : forme seulement, `valide` null), le préfixe pays, le drapeau pro de la fiche, un nom de société oui ou non, et le rang anonyme du client dans la réponse pour compter les clients. La réponse porte `champsFiche`, les noms des champs de la fiche, jamais leurs valeurs. Le drapeau pro suit la fiche du client au panel : mesuré le 10/10 sur 400 tickets, 6 tickets pro tous facturés, et 3 tickets facturés à un client particulier, comptés au comptoir.

**Promotions du panel reconnues dans les tickets (10/10/2026, maquette B3 · 3).** `GET /ventes/stats` renvoie `promos` :

- `regles[]` : chaque promotion déclenchée sur les jours lus. Champs : `{id, nom, type (buyxgety | bundle | remise), texte, statut, fois, tickets, q, v, r}`. Elles sont triées par ventes. L'id `x` regroupe les remises de ligne qu'aucune promotion n'explique.
- `autres[]` : les promotions qui valent pour le magasin mais n'ont rien donné.
- `produits` : `{clé produit : {id promotion : [pièces, ventes, remise, fois]}}`. La clé est celle de `categories[].produits[].id` (« pid » ou « pid:portion »).
- `tickets`, `v`, `q`, `r` : les totaux.
- `joursLus`, `joursSans` : les jours lus avant le relevé des remises sont sans promotions.
- `erreur` : le compte admin du panel est absent ou muet.

Les règles se lisent avec le compte ADMIN du panel (`ErpApi`). La source est `/admin/promotions/buy-x-get-y?limit=100`, puis le détail de chaque règle. Ce détail donne les produits et catégories qui déclenchent et qui reçoivent, plus le type et la valeur de la récompense. Pour un bundle, il donne les articles et leur prix remisé. Les règles sont gardées 10 minutes dans `pvRegles`. Le code est dans `marketing/src/promos_ventes.php`.

La lecture des tickets (`svP{shop}:{jour}`) garde `r`, la liste des tickets à remise de ligne, en entier : `[{t, mn, l: [[clé, pid, q, prix unitaire, remise, total]]}]`. Un relevé sans `r` se relit une fois pour aujourd'hui, ou pour un jour passé ouvert seul.

Une ligne remisée se rattache à la règle dont la récompense explique la remise au centime :

| Type de récompense | Remise par pièce |
|---|---|
| FIXED_PRICE | prix − valeur |
| FIXED_AMOUNT_DISCOUNT | valeur |
| FREE | prix |
| PERCENTAGE_DISCOUNT | prix × valeur ÷ 100 |

Quand deux règles expliquent la même remise, une règle ACTIVE passe avant une inactive, puis la priorité du panel départage. Les pièces qui déclenchent se prennent dans le même ticket : d'abord le reste de la ligne remisée, puis les lignes sans remise des produits ou catégories qui déclenchent.

À Halle le 10/10, sur 10 tickets :

| Promotion | Fois | Pièces | Ventes | Remise |
|---|---|---|---|---|
| 2 Cookies ! | 6 | 12 | 35,40 € | 1,80 € |
| 3 Cookie's ! | 3 | 9 | 23,70 € | 4,20 € |
| Brood | 1 | 2 | 23,40 € | 1,40 € |
| **Total** | **10** | | **82,50 €** | |

C'est 2,8 % du CA. Lecture seule.

Le dashboard affiche ces promotions à deux endroits :

- **Ventes par catégorie.** Un onglet « Promotions » à côté de Liste et Treemap, gardé dans `localStorage` (`db.cVue`). Il montre :
  - un bandeau : part du CA en promotion, remises, tickets avec une promotion, une pastille par promotion avec ses fois ;
  - l'arbre groupe › catégorie › produit, avec une ligne par promotion sous chaque produit. Seuls les groupes touchés y sont, du plus promu au moins promu. Le premier groupe et sa première catégorie sont ouverts. Les autres groupes tiennent sur une ligne « Sans promotion ».
- **Bundles vendus.** Le bloc « Les promotions » donne pour chaque promotion :
  - son poids dans le CA complet : ventes ÷ CA de la journée ;
  - son poids dans chaque catégorie touchée : ventes dans la catégorie ÷ CA de la catégorie.

  Les promotions actives pas déclenchées sont listées en bas. Sous 600 px, les lignes s'empilent.

La sonde `GET /exploitation/bundles/sonde?admin=1&detail=11-18` lit ce détail.

**Portions (10/10/2026, maquette A + la colonne « reste » de B).** `GET /ventes/stats` ajoute deux choses :

- sur chaque produit des catégories vendu en part (id « pid:portion ») : `portion: {lib, f}`. C'est le libellé lu dans le nom (« 1/4 ») et la fraction de la pièce entière (0,25), via `svPortionDuNom`. `f` vaut null quand le libellé ne dit pas la fraction ;
- `portions.prix` : `{pid : prix de la pièce entière}` au catalogue du magasin, pour les produits vendus en parts (`cataloguePrixMagasin`).

Le dashboard ajoute un onglet « Portions » à côté de Promotions dans Ventes par catégorie. On y voit seulement les catégories qui vendent en parts.

Le bandeau donne quatre chiffres :
- la part du CA vendue en portions ;
- le nombre de pièces entières vendues ;
- le CA par pièce entière ;
- les pièces encore en parts.

Le tableau va de la catégorie au produit, avec ces colonnes :
- une barre en pièces entières, une couleur par taille ;
- une colonne par taille présente : Entière, ½, ¼… ;
- « En entières » : Σ fraction × pièces ;
- « Reste » : la dernière pièce coupée moins les parts vendues. C'est une estimation : rien ne restait de la veille et rien n'a été recoupé ;
- le CA et le CA par pièce entière.

Le prix entier d'un produit vient des entières vendues, sinon du catalogue. Les produits vendus seulement entiers tiennent sur une ligne.

À Halle le 10/10 :

| Mesure | Valeur |
|---|---|
| CA tartes et quiches vendu en portions | 59 % |
| Pièces entières vendues | 30 ¼ |
| CA par pièce entière | 24,46 € |
| Pièces encore en parts | 7 ¾ |

**Téléphone : les vues réparties entre les onglets (10/10/2026).** Chaque onglet a son rôle, sans doublon :

| Onglet | Ce qu'il porte |
|---|---|
| Opérationnel | Le direct : l'objectif face à J−7, les quatre tuiles, le duel, l'heure par heure, la vitrine, la journée (équipe et cuissons), et deux renvois en bas. |
| Exploitation | Les chiffres de la journée : les tuiles, le P&L court, les ventes par catégorie (Liste, Treemap, Promotions, Portions), les bundles et les promotions. |
| Contrôle | Inchangé : les photos, les contrôles, les commandes, le stock, la poubelle, la réclamation et la note. |
| Semaine | Inchangé. |

Le P&L, les catégories et les bundles ont quitté Opérationnel. Les photos, les mini-cartes commandes et poubelle et le stock aussi : Contrôle les portait déjà.

Sous 560 px, rien ne défile de côté, sauf le carrousel des photos. Les tableaux gardent ces colonnes :

| Tableau | Colonnes |
|---|---|
| Liste | catégorie, CA, taux de marge |
| Promotions | produit, ventes en promo, part |
| Portions | produit, pièces entières, reste, CA |

Les autres réglages du téléphone :
- la grille horaire de la vitrine tient dans la ligne ;
- la date de l'en-tête est courte : « aujourd’hui · sam. 10 oct. ».

Vérifié à 390 et 360 px : aucune page ne défile de côté.

**Téléphone : une donnée, un seul onglet (11/10/2026).** Le passage du 10/10 laissait des KPI en double d'un onglet à l'autre. Chaque chiffre du jour ne se lit plus qu'à un endroit :

| Donnée | Où | Retiré de |
|---|---|---|
| CA face à l'objectif et à J−7 | Opérationnel, la jauge | duel d'Opérationnel, tuile CA d'Exploitation |
| Clients, panier face à J−7 | Opérationnel, le duel | tuile Clients d'Exploitation |
| Les heures | Opérationnel, la courbe | ventes au comptoir heure par heure d'Opérationnel, tuile Heure par heure d'Exploitation |
| Vitrine, équipe, cuissons | Opérationnel, leurs cartes | les quatre tuiles d'Opérationnel |
| Résultat, matière, main-d'œuvre, coût de la poubelle | Exploitation, le P&L court | tuiles Résultat, Matière, Main-d'œuvre, Invendus |
| Rang dans le réseau, canaux | Exploitation, deux tuiles | — |
| Déclaration de la poubelle, photos, contrôles, commandes, stock | Contrôle | — |
| CA jour par jour de la semaine | Semaine, les barres | la ligne « Chiffre / obj. » du damier |

Le verdict d'Exploitation se juge toujours sur toutes les mesures. Le bureau ne change pas : `opDuelTable(D, {sansCa})` n'est appelé sans le CA qu'au téléphone.

**Téléphone : La vitrine compacte (11/10/2026).** Dans l'onglet Opérationnel, la carte passe de 672 à 386 px à Halle :
- les onglets S, M et L tiennent en deux lignes, le niveau puis les alertes. La phrase et la valeur en euros passent dans l'infobulle, la jauge reste au bureau ;
- chaque section tient sur une ligne : nom, pièces en vitrine, à recuire, état ;
- la grille des heures ne s'affiche qu'à l'ouverture de la section.

Bureau et tablette inchangés : seuls la branche téléphone d'`opVitrine` et `opArbre` changent, avec du CSS sous 560 px.

**Téléphone : La journée compacte (11/10/2026).** Dans l'onglet Opérationnel, `opJourneeMob` remplace les lignes une à une par une frise de la journée. La carte passe de 302 à 195–210 px à Halle.

- **L'équipe :** une barre fine par personne au planning, le nom dedans :
  - vert : en poste ;
  - gris : a fini ;
  - cadre : arrive plus tard ;
  - bleu gris : un jour passé.
- **Le trait rouge :** l'heure actuelle.
- **Les cuissons :** un repère à l'heure du four sous la frise, puis une ligne de pastilles « 05:15 Matin 897 ». La couleur dit l'état :
  - vert : validée ;
  - orange : à valider ;
  - cadre : à venir.

  Seule la prochaine cuisson dit dans combien de temps elle part.
- **L'en-tête :** les heures au planning et le nombre de personnes en poste.
- **Le détail :** les heures exactes, les pièces et la plage de cuisson sont dans l'infobulle.

Le bureau et la tablette gardent leurs cartes.

**Contrôle des franchisés sur tablette (12/10/2026).** Page `controle/` : l'application Visites montée en mode tablette (`CockpitVisites.mount(…, { role: 'consultant', tablette: true })`), installable (manifest, service worker de portée `/controle/`). Aucune route nouvelle : la lecture reste `GET /visites/app`, les écritures restent celles de l'app Visites (`POST /visites`, `PUT /visites/{id}`, `PUT /visites/{id}/points`, `POST /visites/photos`, `POST /plans`), par la même file hors ligne. L'accueil n'a pas de barre de menu : les boutiques avec leur date de contrôle (en cours, prochaine visite planifiée, ou à planifier) et, par une bascule, l'agenda en calendrier du mois. Une boutique ouvre le contrôle : une étape à l'écran, les étapes du contrôle guidé dans la barre du bas (photo du jour, contrôles photo, chiffres, un module de checklist par étape, constat, plan d'action et fin de visite), chacune avec son état et ses écarts. Les points se notent en OK / Écart / N/A. Consultant : `?id=u8` une fois, gardé sur l'appareil. Correction au passage : l'étape « chiffres » est marquée lue quand on la quitte (elle l'était à la sortie de l'étape d'avant depuis l'ajout des contrôles photo).

**Météo du franchisé (12/10/2026).** La visite porte `meteo` (1 orage, 2 pluie, 3 nuageux, 4 éclaircies, 5 grand soleil ; `null` sans avis), colonne `con_visite.meteo` ajoutée à chaud. `GET /visites/app` la rend sur chaque visite, `PUT /visites/{id}` l'accepte (hors 1..5 : `null`). Elle se choisit à la dernière étape du contrôle, « Plan d'action et fin de visite », et part avec « Terminer ». Le résumé « Vu sur place » et la carte boutique de la tablette rappellent la dernière.

**Contrôles qualité du mois (12/10/2026).** `GET /controles/qualite?m=YYYY-MM[&shop=ID]` : chaque contrôle photo du mois, magasin par magasin et jour par jour, lu à l'API du panel (`/consultant/shops/{id}/tasks?date=`, une lecture par magasin et par jour, quatre de front ; tâches à photo exigée ou avec pièce jointe). Ligne : `shopId`, `shop`, `date`, `taskId`, `tache`, `checklist`, `checklistId`, `completionId`, `heure` (prévue), `fait` (heure faite), `photo` (booléen), `note` (1..5 du panel, `review_rating`), `commentaire` (`review_comment`), `noteLe`, `etat` = la note, sinon `a_noter` (photo sans note), `en_attente` (aujourd'hui sans photo) ou `non_rendue` (journée passée sans photo). Rendus aussi : `niveaux` et `seuil` du barème `signalement` (Exemplaire, Conforme, non conforme mineur, majeur, critique), `magasins`, `manque` (journées pas encore lues : l'écran relit) et `lus`. Rien de nominatif : ni qui a fait, ni qui a noté. Chaque journée est gardée (`cqmJ:{id}:{date}`) cinq minutes pour aujourd'hui, une demi-heure pour hier, six heures avant ; une note posée par `POST /pwa/tasks/review` efface la journée concernée. Écran cockpit « Contrôles qualité du mois » (Franchisés › Suivi journalier et opérations) : KPI, puces par niveau, tableau par magasin, liste des contrôles ; une ligne ouvre la photo en modale (`GET /pwa/tasks/detail`, URL fraîche) où l'on peut noter, motif obligatoire sous « Conforme ».

### `GET /marketing/hub` — le module Marketing, tous les canaux en une lecture (13/10/2026)

`GET /marketing/hub[?shop={id}]` (`marketing/src/marketing_hub.php`), lu par la page `marketing/`. Réseaux sociaux, emailing et
campagnes vivaient dans quatre sections du rail ; la lecture les pose côte à côte **sans rien recalculer à sa façon** :
campagnes = la liste du module Marketing, par son API (depuis le 21/11/2026), emailing = `mar_nl_campagne` avec les statistiques de
`GET /newsletter` (`nlStatsReelles` d'abord), réseaux sociaux = `GET /facebook/posts`, charte = `bgStatsPeriode(30)` de
`/marketing/brand-guard/stats` plus les posts **sauvages** des 30 derniers jours (`mar_bg_controle.sauvage = 1`), qu'aucun
écran ne listait. Sans `shop` : la vue de la marque. Avec `shop` : les posts du magasin, ses newsletters (créées par lui ou
parties de son adresse), les campagnes RÉSEAU et celles qui le couvrent (leurs boutiques, `shop_ids` de la liste du module) — jamais un brouillon de la
marque —, sa ligne de la charte. `shop` vaut un id de boutique (`[\w-]{1,16}`) ; `brand` ou `reseau` reviennent à la marque.

Réponse : `{genere, aujourdhui, shop, magasin, magasins: [{id, nom, franchise}], campagnes, emailing, social, charte, aFaire}`.
Chaque canal porte `dispo` : **une table absente rend `{dispo: false, raison}` pour ce canal seul**, jamais un 500 qui
emporterait les autres. Module Marketing muet : le canal campagnes rend `{dispo: false, raison: "le module Marketing ne
rend pas les campagnes : …"}`.

- `campagnes` : `{liste: [{id, nom, typeId, type, typeCouleur, reseau, nBoutiques, statut, statutNom, statutTexte,
  statutFond, debut, fin, budget, depense, image, phase}], chiffres: {total, enCours, aVenir, terminees, brouillons, budget,
  depense}}`. `phase` se lit aux dates, pas au libellé du statut : `brouillon` (statut draft, cancelled, canceled ou archived,
  quelles que soient les dates), `a_venir`, `en_cours`, `terminee`, `sans_date`. Budget et dépense ne comptent pas les brouillons.
- `emailing` : `{liste: [{id, nom, objet, statut, canal, mode, declencheur, envoiLe, expediteur, testEnvoye, exemple, envoyes,
  ouvertures, clics, vouchers, reel}], role, test, smtp, chiffres: {total, exemples, programmees, automatisations, envoyeesMois,
  envoyes, ouvertures, clics, tauxOuverture, tauxClic, optin}}`. Les campagnes d'exemple (`exemple = 1`) restent dans la liste
  mais **sortent des chiffres** ; `exemples` dit combien. `optin` = contacts `mar_nl_contact` opt-in non désinscrits, `null`
  tant qu'aucun contact n'est importé.
- `social` : `{liste: [posts de GET /facebook/posts], parStatut, chiffres: {total, aTraiter, aPublier, publiesMois, refuses,
  noteMoyenne}, regles: {seuil, familles, niveaux, formats, marque, hashtag}}` — de quoi décider sans second appel (familles
  d'écart obligatoires sous le seuil ou en cas de refus) et pré-remplir un post avec la marque et le hashtag de la charte.
- `charte` : `{stats: {jours, controles, tauxConformite, scoreMoyen, sauvages, topRegles, boutiques}, sauvages: [{id,
  magasinId, boutique, statut, score, texte, message, lien, publieLe, quand, ecarts: [{libelle, gravite, correction}]}],
  charteVersion, meta}`.
- `aFaire` : `[{canal: campagne|email|social|charte|avis, niveau: urgent|normal, titre, detail, cible: {onglet:
  plan|creer|valider|publier|mesurer, post?, campagne?, vue?}}]` (l'onglet est l'étape du flux où se fait le geste), l'urgent d'abord, 40 au plus. Post à valider (marque seulement ; urgent s'il sort sous 48 h), post à contrôler,
  post validé dont la date est passée sans être marqué publié (urgent : sans son id Facebook, Brand Guard le prendra pour un
  sauvage), post refusé depuis moins de 14 jours (vue magasin), posts sauvages, newsletter programmée sous 7 jours sans envoi
  test, newsletters programmées en mode test, campagne encore en brouillon qui démarre sous 14 jours. Et la seule règle qui lit
  les trois canaux : **une campagne en cours, ou qui démarre sous 7 jours, sans aucun post (hors refusés) ni aucune newsletter
  datés dans sa période**. Depuis le 13/10/2026 un post (`mar_social_post.campagne_id`) et une newsletter
(`mar_nl_campagne.campagne_id`) se rattachent à leur campagne : le rattachement compte d'abord, les dates seulement pour
un contenu rattaché à rien. Et deux règles de la publication : **publication en échec** (urgent) et post validé dont
l'heure est passée sans aucune publication.

**Le flux (13/10/2026).** Chaque post porte aussi `reseaux` (`["facebook","instagram","linkedin"]`), `campagneId` et
`publications: [{id, reseau, statut: programme|en_cours|publie|erreur|annule, prevuLe, publieLe, lien, externeId, erreur,
tentatives}]` ; `social.publication` vaut `{reelle, auto, reseaux: {facebook, instagram, linkedin}}` (accès configuré
ou non, jamais un secret) ; chaque newsletter porte `campagneId`. `POST /marketing/newsletter/campagnes` accepte
`campagne` (l'id de la campagne de rattachement).

Écritures : la page appelle les routes de chaque canal, inchangées (`POST /facebook/posts`, `PATCH /facebook/posts/{id}`,
`PATCH …/ecarts/{id}`, et la newsletter qui écrit elle-même). Une seule extension : **`POST /facebook/posts/{id}/controle`
accepte `{soumettre: true}`**, qui fait sortir un brouillon (statut `a_controler`, `submitted_at` à maintenant, ligne de
journal) avant le contrôle — sans elle, un post enregistré en brouillon ne pouvait plus jamais être soumis.

**La page `marketing/`** — état au 13/10/2026 : un rail à gauche, comme celui du cockpit (la vue réseau ou magasin, les
étapes et leurs compteurs, les sous-vues de l'étape ouverte, les paramètres, les liens ; un tiroir sous 900 px), un
tableau de bord (la chaîne des étapes, « À faire », les 14 prochains
jours) puis cinq étapes, **1 · Planifier** (campagnes et leurs contenus, calendrier), **2 · Créer** (post : campagne,
réseaux, visuel téléversé, aperçu, prêt ? par réseau ; newsletter), **3 · Valider** (contrôle, décision, refusés),
**4 · Publier** (réseau par réseau, programmé, publiés maintenant, annulés ; tout ce qui est programmé) et
**5 · Mesurer** (résultats par canal et par campagne, avis Google, posts sauvages), et les paramètres (publication, API
et tables, agent, charte, pages, avis). Adresse : `marketing/?shop=&onglet=plan|creer|valider|publier|mesurer|parametres
&vue=calendrier|newsletter|avis|sauvages&mois=AAAA-MM&p=publication|sources|agent|charte|pages|avis` ; les anciens
`onglet=campagnes|calendrier|social|email` mènent à l'étape correspondante. *Première version, pour mémoire* : six onglets — vue d'ensemble (un chiffre par
canal, à faire, les 14 prochains jours), calendrier (campagnes en bandes, newsletters et posts au jour, filtre par canal ;
une liste au téléphone), campagnes (avec leurs prises de parole, « Préparer un post », l'assistant de campagne), réseaux sociaux
(rédaction avec aperçu, contrôle, décision, publication avec l'id Facebook, sauvages, la charte sur 30 jours), emailing (le
module `newsletter.js` monté tel quel, rôle `brand` ou le magasin), paramètres (règles de l'agent, charte, pages, cible des
avis, API et tables). Adresse : `marketing/?shop=&onglet=vue|calendrier|campagnes|social|email|parametres&mois=AAAA-MM
&vue=a_traiter|a_publier|publies|refuses|brouillons|sauvages|tous|avis&p=sources|agent|charte|pages|avis`. Comme la newsletter,
le rôle n'est pas vérifié côté serveur : la vue magasin est une vue, pas un droit.

### `GET /marketing/sources` — les API et les tables du module Marketing (13/10/2026)

`GET /marketing/sources` (`marketing/src/marketing_sources.php`), lu par l'onglet Paramètres → « API et tables » de `marketing/`.
Comme la carte des sources, **lu dans le code** : seule la liste des routes que la page appelle est déclarée
(`MS_ROUTES` — 34 routes au 13/10/2026, la page et le module newsletter qu'elle monte ; `shared/bin/tests.php` vérifie que chaque fonction
existe et que le routeur l'appelle). Chaque route est suivie de fonction en fonction (6 niveaux au plus, sans
l'installateur), et l'on relève les tables nommées dans le SQL (`FROM`, `JOIN` ⇒ lue ; `INSERT`, `UPDATE`, `DELETE`
⇒ écrite ; `CREATE`, `ALTER` ⇒ créée ; `ON DUPLICATE KEY UPDATE col` n'est pas une table) et les API **réellement
appelées** (`PanelApi::…`, `ErpApi::…` = TFBuddy ; `MetaGraph::http|posts|resoudrePage…`, `GoogleApi::…`,
`Anthropic::…`, `Smtp::envoyer` ; un `statut()` ou `configured()` ne sort pas du serveur et ne compte pas).
`wr_param_put`, qui sert tous les réglages, est déclaré à part : pour nos deux clés il n'écrit que `ceo_app_setting`.

Réponse : `{genere, base, baseLue, apis, routes, tables, liees, limites}`.
- `apis` : `[{id: base|panel|erp|meta|google|anthropic|smtp, nom, famille: locale|tfbuddy|externe, hote, quoi,
  configure, routes: ["MÉTHODE /chemin"]}]` — l'état vient des `statut()` des clients, jamais un secret.
- `routes` : `[{methode, chemin, fonction, fichier, quoi, existe, fonctions, apis, tfbuddy, locale, tables: [{nom,
  mode: lecture|ecriture|creation}]}]`. `tfbuddy` : la route appelle le panel ou l'ERP ; `locale` : rien ne sort du
  serveur (base et calcul).
- `tables` : `[{nom, origine: portail|tfbuddy|module|cockpit, origineNom, ecrite, routes, existe, lignes}]`. Origine :
  une table du registre `MAR_TABLES` = portail ; un autre `mar_*` = module marketing autonome (base partagée) ; une table créée par `src/` ou `shared/sql/schema.sql` = cockpit ; le reste =
  base partagée TFBuddy (`shops`…). `existe` et `lignes` (estimées par InnoDB) viennent d'`information_schema`,
  `null` si la base ne répond pas.
- `registre` : `[{nom, famille, quoi, ancien}]` — les tables du portail et leur nom d'avant le 13/10/2026.
- `liees` : l'assistant de campagne (dans le module Marketing autonome, `/marketing/`, API `mar_api_url` ; la copie
  de son API dans le cockpit, `/api/v1/marketing`, est retirée le 21/11/2026) et les écrans du cockpit.

**Avis Google dans `/marketing/hub` (13/10/2026).** Nouveau canal `avis` : `{cible, reseau, magasins, connecteur:
{configure, raccordes, derniereSynchro, etat, erreur}}`, c'est `GET /reputation` tel quel (en vue magasin, sa seule
ligne ; le réseau reste en comparaison). `aFaire` y ajoute `canal: avis` : fiche Google à raccorder, note sous la
cible (avec le nombre d'avis 5★ à obtenir), avis non relus depuis plus de 7 jours (connecteur configuré seulement).

**Visibilité Google (relevé des fiches et des rangs ; lu par l'audit Google du module Social).**

| Route | Accès | Corps | Réponse |
|---|---|---|---|
| `GET /visibilite` | siège ou jeton de service | — | le relevé Google des boutiques (fiche, écarts, rangs) ; au jeton de service, sans la clé `connecteur` |
| `GET /visibilite/cron?jeton=` | jeton de l'horloge (`visibiliteJeton`) | — | relit toutes les fiches et tous les rangs (lundi 06:40, `marketing/bin/visibilite_cron.sh`) ; `{ok:false, raison}` sans clé Google |

**Règles de l'agent : les paramètres ne se perdent plus (13/10/2026).** `PUT /parametres/fbControle` reçoit le pack
tel que `/referentiels/facebook-regles` le sert, c'est-à-dire **sans** `params` : activer une règle enregistrait des
règles sans mots, sans domaines, sans seuils — « Conditions de promotion » ne relevait plus rien. `fbRegles()` reprend
désormais, règle par règle, les paramètres absents du défaut livré (`fbReglesDefaut()`) ; ceux qu'on a posés restent.
Un réglage déjà abîmé est réparé à la lecture.

### Tables des consultants et des visites : un seul préfixe, `con_` (26/10/2026)

Tout ce que le suivi des franchisés possède passe sous `con_` (`consultant/src/con_tables.php`, `CON_TABLES`) ; seul le préfixe
change, le reste du nom reste : `ceo_visite_point` → `con_visite_point`.

| Famille | Tables (`con_…`, ancien nom `ceo_…`) |
|---|---|
| Visites | `con_visite` (dont `mode`, `visio_lien`, `checklist` depuis le 09/12/2026), `con_visite_point`, `con_visite_photo`, `con_visite_action`, `con_visite_action_evt`, `con_equipe_releve` |
| Consultant | `con_consultant_tache`, `con_consultant_checklist`, `con_franchise_meteo`, `con_consultant`, `con_consultant_visit` |
| Client mystère et scoring | `con_msp`, `con_scoring_msp`, `con_scoring_google` |
| Tâches du jour | `con_tache_jour`, `con_tache_jour_etat` |

**Migration** : `conMigrer()`, appelée par `ensureInstalled()` juste après `marMigrer()`, avant toute création de
table ; mêmes règles que `mar_` (ci-dessous) : une seule instruction `RENAME TABLE`, une nouvelle table vide recréée trop
tôt cède la place à l'ancienne pleine, deux tables pleines ne bougent pas et le journal le dit. Ce qui a été fait est
gardé dans `ceo_app_setting` (`conMigration` : date, tables renommées, effacées, conflits) et se lit dans l'écran
« Sources et API ». `shared/bin/deploy.sh` (COCKPIT_WIPE / COCKPIT_RESET) efface aussi ces seize tables, nommées une à une.

**Retour arrière** — avant de redéployer l'ancienne version, dans la base (retirer de la liste une table absente :
`RENAME TABLE` échoue en entier sinon ; `con_consultant_checklist` n'existe que si la checklist du cadre a servi) :

```sql
RENAME TABLE
  con_visite TO ceo_visite, con_visite_point TO ceo_visite_point, con_visite_photo TO ceo_visite_photo,
  con_visite_action TO ceo_visite_action, con_visite_action_evt TO ceo_visite_action_evt, con_equipe_releve TO ceo_equipe_releve,
  con_consultant_tache TO ceo_consultant_tache, con_consultant_checklist TO ceo_consultant_checklist, con_franchise_meteo TO ceo_franchise_meteo,
  con_consultant TO ceo_consultant, con_consultant_visit TO ceo_consultant_visit, con_msp TO ceo_msp,
  con_scoring_msp TO ceo_scoring_msp, con_scoring_google TO ceo_scoring_google, con_tache_jour TO ceo_tache_jour,
  con_tache_jour_etat TO ceo_tache_jour_etat;
```

### Tables du portail Marketing : un seul préfixe, `mar_` (13/10/2026)

Tout ce que le portail possède passe sous `mar_`, rangé par famille (`marketing/src/marketing_tables.php`, `MAR_TABLES`). Les
tables du module marketing autonome (`mar_campaign`, `mar_campaign_type`… en anglais) ne changent pas.

| Nouveau nom | Ancien nom |
|---|---|
| `mar_social_post` | `ceo_fb_post` |
| `mar_social_ecart` | `ceo_fb_finding` |
| `mar_social_publication` | — (nouvelle : une publication par post et par réseau) |
| `mar_bg_controle` / `mar_bg_page` / `mar_bg_regle` | `brand_guard_checks` / `brand_guard_pages` / `brand_guard_rules` |
| `mar_nl_magasin`, `_source`, `_segment`, `_campagne`, `_contact`, `_envoi`, `_voucher` | `ceo_nl_…` (même suffixe) |
| `mar_avis_fiche` / `mar_avis` | `ceo_shop_reputation` / `ceo_shop_review` |
| `mar_campagne_annexe` / `mar_campagne_annexe_type` | `ceo_mkt_annexe` / `ceo_mkt_annexe_type` |
| `mar_campagne_mesure`, `_releve`, `_snapshot`, `_objectif`, `_objectif_produit`, `_produit` | `ceo_campagne_…` (même suffixe) |

**Migration** : `marMigrer()`, appelée par `ensureInstalled()` avant toute création de table, au premier appel qui
suit le déploiement. Ancienne présente et nouvelle absente : renommée. Nouvelle présente mais vide (recréée trop tôt) et
ancienne pleine : la vide disparaît, l'ancienne est renommée. Les deux pleines : rien, une ligne de journal le dit.
Tous les renommages partent en **une seule** instruction `RENAME TABLE` (atomique ; données, index et clés étrangères
suivent). Une panne n'empêche pas le cockpit de répondre : l'empreinte du schéma n'est pas posée, l'appel suivant
réessaie. Une installation neuve crée directement les nouveaux noms.

**Retour arrière** (redéployer l'ancienne version ne suffit pas : elle recréerait des tables vides) — avant de
redéployer, dans la base :

```sql
RENAME TABLE
  mar_social_post TO ceo_fb_post, mar_social_ecart TO ceo_fb_finding,
  mar_bg_controle TO brand_guard_checks, mar_bg_page TO brand_guard_pages, mar_bg_regle TO brand_guard_rules,
  mar_nl_magasin TO ceo_nl_magasin, mar_nl_source TO ceo_nl_source, mar_nl_segment TO ceo_nl_segment,
  mar_nl_campagne TO ceo_nl_campagne, mar_nl_contact TO ceo_nl_contact, mar_nl_envoi TO ceo_nl_envoi,
  mar_nl_voucher TO ceo_nl_voucher,
  mar_avis_fiche TO ceo_shop_reputation, mar_avis TO ceo_shop_review,
  mar_campagne_annexe TO ceo_mkt_annexe, mar_campagne_annexe_type TO ceo_mkt_annexe_type,
  mar_campagne_mesure TO ceo_campagne_mesure, mar_campagne_releve TO ceo_campagne_releve,
  mar_campagne_snapshot TO ceo_campagne_snapshot, mar_campagne_objectif TO ceo_campagne_objectif,
  mar_campagne_objectif_produit TO ceo_campagne_objectif_produit, mar_campagne_produit TO ceo_campagne_produit;
```

(Retirer de la liste une table absente de la base : `RENAME TABLE` échoue en entier sinon. `mar_social_publication`
et les colonnes `reseaux` / `campagne_id` peuvent rester : l'ancienne version les ignore.)

**Les adresses** : les API du portail vivent sous `/api/cockpit/marketing/…` — `/marketing/social/posts…`,
`/marketing/social/regles`, `/marketing/newsletter…`, `/marketing/avis…`, `/marketing/publication…`, à côté de
`/marketing/brand-guard…` et `/marketing/hub|sources`. Les anciennes restent servies, réécrites avant le routage
(`MAR_ALIAS`, `marCheminCanonique()`) : `/facebook/posts` → `/marketing/social/posts`, `/referentiels/facebook-regles`
→ `/marketing/social/regles`, `/newsletter` → `/marketing/newsletter` (les mails déjà partis portent
`/newsletter/o|c|u/{token}`), `/reputation` → `/marketing/avis`. Deux écritures de réglage ont leur adresse :
`PUT /marketing/social/regles` (= `PUT /parametres/fbControle`) et `PUT /marketing/avis/cible`
(= `PUT /parametres/reputationCible`).

### Publication Facebook, Instagram, LinkedIn (13/10/2026)

`marketing/src/social_publication.php`, avec `MetaGraph::publierPage|publierInstagram|instagramDePage` et `LinkedInApi`. Mise en
service, droits et jetons : `marketing/docs/publication-reseaux.md`.

- `POST /marketing/social/posts/{id}/publier` `{quand: maintenant|programme, reseaux?}` → `{ok, publications}`.
  409 si la publication réelle est éteinte ou si le post n'est pas validé. Contrôle préalable par réseau
  (`spPreparer`) : un réseau qui ne passe pas est annulé avec sa raison et les autres partent ; 422 si aucun ne
  passe, ou si un réseau demandé nommément (`reseaux`) ne passe pas — rien n'est parti.
- `DELETE /marketing/social/posts/{id}/publier` : annule ce qui est programmé ou en échec.
- `GET /marketing/publication/cron?jeton=` (`socialJeton`) : publie ce qui est dû, retente une erreur après 15 minutes
  (3 essais), 20 par passage. Ne fait rien si la publication réelle est éteinte. Appelé par `marketing/bin/social_cron.sh`.
- `GET /marketing/publication/etat` : `{reglages: {reelle, auto, pageMarque, linkedinOrganisation, linkedinVersion},
  meta, linkedin, pages, reseaux, compteurs, cronDernier, base}` — l'existence des jetons, jamais leur valeur.
- `PUT /marketing/publication/reglages` : 422 si `reelle` sans aucun accès configuré.
- `POST /marketing/publication/tester` `{reseau}` et `POST /marketing/publication/media` `{data, nom?}` (JPEG, PNG ou
  WebP, 8 Mo ; rendu `{url, chemin, largeur, hauteur, poids, avertissements}`).
- Écritures existantes : `POST /marketing/social/posts` accepte `reseaux` et `campagneId` ; une **validation**
  (`PATCH …/{id}` à `valide`) programme le post si « Programmer à la validation » est coché ; « marqué publié » à la
  main annule ce qui était programmé.

### Scouting — le plan d'expansion par province (parti dans le CRM le 31/10/2026)

Le plan d'expansion (FR / NL) suit l'écran du Scouting dans le CRM (dépôt
`atelier-espace-candidat`, Développement → Étude de faisabilité, `POST
/scouting/plan.pdf` sous l'API du CRM, `scouting-plan-i18n.js`,
`scoutingPlanLib`). Son contrat y est tenu.

### `GET /leviers/magasins?annee=AAAA&mois=M` — les six leviers, magasin par magasin (21/10/2026, demande de Sam)

Une réponse, deux écrans : la carte « Les six leviers » de Résultat › Mois (Tableau des magasins) et les six tuiles du
dashboard magasin en vue Mois. Un chiffre ne peut donc pas différer de l'un à l'autre. `_cache=900` accepté (les deux
écrans le demandent). Mois futur → le mois en cours ; mois invalide → 400.

**La carte partagée (`assets/js/cartes-magasin.js`, dashboard magasin et tablette), 26/10/2026** : deux vues, « Le
mois » (les six tuiles, sans les petites courbes, retirées) et « L'évolution de l'année » (`data-levvue="annee"`, qui
remplace le cumul ; un `cumul` gardé par un navigateur ouvre l'évolution). L'évolution se lit dans `serieMois` et
`magasins[].serie` : une ligne par levier (trafic, récurrence, food, labour, overhead — Google n'a pas de série
mensuelle), une barre fine par mois de l'année colorée aux seuils (`seuils`, le trafic face à la moyenne des autres
magasins ce mois-là), le meilleur et le pire mois, le mois en cours et son statut, la moyenne des mois lus face à celle
des autres magasins sur les mêmes mois. Un mois `horsNorme` (food) est hachuré et écarté de la moyenne, du meilleur et
du pire. Rien de neuf côté serveur.

Sources, aucune nouvelle :

| Levier | Mesure | Source |
|---|---|---|
| Trafic | clients (tickets) — **par jour** au mois, total au cumul | P&L mensuel (`ep_perf`, `/stores/perf`) |
| Récurrence | — (`vide: true`, laissée vide pour l'instant) | — |
| Expérience client | note Google · avis | `mar_avis_fiche` (aujourd'hui) ; `mac_google_rating_snapshot` (relevé mensuel du panel, pour un mois passé et le N-1) |
| Food / Labour / Overhead cost | % du CA | P&L mensuel (`ep_perf`) |

Réponse :

- `leviers[]` — `{cle, nom, type, couleur, mesureMois, mesureCumul, vide}` dans l'ordre du référentiel (`ep_leviers`).
- `annee`, `mois`, `moisEnCours`, `jours` (jours comptés : à date si le mois est en cours), `cumulAu` (dernier mois clos
  du cumul, `null` en janvier en cours), `seuils` (les seuils actifs de la Table KPI : `trafic-clients`, `note-google`,
  `food-cost-pct`, `labour-pct`, `overhead-pct`), `serieMois` (les douze mois des courbes), `googleN1Des` (le premier
  mois qui aura un N-1 de la note Google).
- `magasins[]` — `{id, nom, ville, franchise, ouverture, mois, cumul, horsNorme, serie}` :
  - `mois.trafic {v, n1, delta (%), ecartReseau (%), niveau}` — la pastille du trafic suit l'écart au réseau ;
  - `mois.food|labour|overhead {v, n1, delta (pt), niveau, nonSaisi?}` — `nonSaisi` : le mois a un P&L mais ce coût à 0 % ;
  - `mois.xp {v, avis, n1, delta, niveau}` ; `mois.ouverture` : le mois d'ouverture, partiel, ne se compare pas ;
  - `cumul.moisComparables[]`, `cumul.trafic {v, comp, n1, delta}`, `cumul.food|labour|overhead {v, comp, n1, delta,
    moisCompares, niveau}` — `v` sur tous les mois, `comp` vs `n1` sur les seuls mois comparables les deux années ;
  - `horsNorme[] {mois, v}` — food cost à plus de 15 points de la médiane du magasin, à vérifier au P&L ;
  - `serie.{trafic, food, labour, overhead}[12]` — `null` au mois d'ouverture ou sans P&L.
- `reseau.mois` / `reseau.cumul` — trafic (moyenne par magasin au mois, total au cumul), coûts pondérés au CA,
  `comp` vs `n1` à périmètre constant ; note Google pondérée par le nombre d'avis.

Règles : comparer à mois égaux, toujours. L'ouverture vient de Scouting › Magasins du réseau (au mois près), sinon de
l'année du panel. Des frais généraux à 0 % ne sont pas saisis : ils ne se comparent pas et sortent de la moyenne du
réseau. Les pastilles : vert sous l'alerte, orange entre alerte et critique, rouge au-delà, dans le sens du KPI.
**22/10/2026 — Objectifs de CA et Suivi budget « à date ».** Le réel du mois en cours s'arrête à aujourd'hui (`/stores/perf`, API du panel) ; sa cible ne compte plus que les jours écoulés (`partMois` : jour / jours du mois, 1 pour un mois clos). Les colonnes disent « Réel au 22/10 » (ou « Réel à fin septembre » quand le dernier mois lu est clos) au lieu de « fin juil. » écrit en dur. Projection : le reste de l'année part des jours restants du mois en cours. Suivi budget : cumul, écart par magasin et écart du mois en cours sur la même règle ; plus de juillet figé (`slice(0, 7)`, `i <= 6`). `/meta.aujourdhui` ne recule plus sous la date du serveur : la base de démonstration posait `2026-07-31`.

**22/10/2026 — `/stores/perf` manqué au chargement.** Chaque lecture du chargement a 20 s ; au-delà (ou sur une erreur), `perf` valait `null` et les écrans de l'année (Objectifs, Marge, Mois) affichaient des zéros partout, budgets compris, sans le dire. `perfAssure()` relit alors `/stores/perf` sans délai imposé, une fois ; l'onglet Année tourne pendant la lecture, et l'écran Objectifs affiche « lecture en cours », ou « pas pu être lus » / « aucun chiffre » avec un bouton Relire.

**23/10/2026 — Promotions : les nouveaux paramètres du panel, la sonde des champs.** Demande de Sam : adapter l'assistant des promotions du dashboard magasin aux nouveaux paramètres de l'API (seuil de ticket déclencheur, webshop ou comptoir…). La documentation publique (`api.php`, relue le 23/10/2026) est identique à celle du 21/10 (même empreinte) : ni seuil de ticket ni canal n'y figurent, sur aucun des quatre types (`buy-x-get-y`, `scheduled-product-discount`, `quantity`, `bundles`) ; `pvNormaliser` ne garde que les champs connus. Pour voir ce que le panel rend vraiment : `GET /ventes/promos/sonde-champs[?shop=4]` (lecture seule) relit les six promotions les plus récentes de chaque type (et celles du magasin), aplatit leurs champs (« trigger.product_ids[].id_product », type et exemple de valeur) et rend `nouveaux` (ni documentés ni lus par le cockpit, `PM_CHAMPS_CONNUS`) et `conditions` (ce qui ressemble à un seuil, un montant ou un canal), plus la liste générale `/admin/promotions` si elle existe. Rien de nominatif (`pmSondePropre`).

**23/10/2026 — Promotions : maquette de l'étape « Conditions du ticket » (à valider).** Dans l'assistant du dashboard magasin, derrière `&conditions=1` dans l'adresse (sans lui, rien ne change : cinq étapes, ni canal ni seuil envoyés) : une étape 4 avec le canal (`canal` : `tous` | `comptoir` | `webshop`), le seuil du ticket (`seuil`, € TTC avant remise, null = sans seuil) et la règle du ticket (répétable, nombre maximal, venue de la Période) ; leurs étiquettes dans le récapitulatif et la liste ; le ticket d'exemple dit ce qu'il manque au lot pour atteindre le seuil. Le serveur ne les écrit pas encore au panel : leurs noms dans l'API restent à lire avec `sonde-champs`.

**23/10/2026 — Promotions : la liste en tableau, une information par colonne (Sam : proposition B, avec les colonnes Comptoir et Webshop de C).** Colonnes par défaut : Promotion, Origine (magasin / marque), Le client achète, Il reçoit, Comptoir, Webshop, Seuil, Début, Fin, Statut, Coef. ; « Colonnes » ajoute Sorte, Créneaux, Par ticket, N° au panel (le choix est gardé dans le navigateur, `db.pmCols`) ; les actions (Reprendre, Modifier, Dupliquer, Supprimer le brouillon) passent dans le menu « ⋯ » de la ligne. Le canal et le seuil se lisent au panel par `pvConditions` sous leurs noms plausibles (seuil : `minimum_basket_value`, `min_order_amount`, `min_ticket_amount`, `threshold_amount`… ; canal : `sales_channels`/`channels` en liste, `is_pos`/`is_webshop`/`webshop_only` en booléens) — `canaux` null quand rien ne restreint la promotion (comptoir et webshop cochés), `seuil` null sans seuil ; les noms réels restent à confirmer par `sonde-champs`. La liste reçoit aussi le lot d'un bundle (`bundle.items`, `bundle.prix`), les créneaux et la règle du ticket des promotions de la marque.

**23/10/2026 — Promotions : l'étape « Conditions du ticket » en ligne (maquette validée par Sam).** L'assistant passe à six étapes pour tous (plus d'interrupteur `&conditions=1`). Le corps envoyé porte `canal` (`tous` | `comptoir` | `webshop`) et `seuil` (€ TTC avant remise, null = sans seuil, 1 000 € au plus) ; `pmPropre` les garde. Au panel (`pmConditionsCorps`) : sous les noms relus sur une promotion du panel qui en porte (`pmChampsAppris`, depuis `pvConditions` : la clé du seuil, la clé du canal et ses jetons, « POS », « WEBSHOP »…) ; tant qu'aucune n'en porte, sous les noms plausibles (`PM_CLES_SEUIL` : `min_order_amount`, `minimum_order_value`, `min_ticket_amount` ; `PM_CLES_CANAL` : `sales_channels`, `channels`, jetons `POS` / `WEBSHOP`). Rien n'est ajouté pour une promotion sans conditions, sauf pour effacer celles qu'elle avait. La relecture compare (`pmConditionsEcarts`) : si le panel ne reprend pas le seuil ou le canal, la promotion reste inactive au panel (un brouillon) et l'écart se dit — elle ne passe jamais en caisse sans ses conditions.

**23/10/2026 — Promotions : plus de limite à deux en même temps ; le prix final à l'étape Y.** Demande de Sam : la règle « 2 promotions du magasin en même temps au plus » est retirée (`PM_EN_MEME_TEMPS`, `regles.enMemeTemps` et le contrôle de `pmErreurs` supprimés) ; l'étape Période dit seulement, pour information, quelles autres promotions du magasin sont en caisse sur ces dates. À l'étape Y (ce que le client reçoit), l'encadré « Prix final pour le client » donne, produit par produit, le prix normal TTC, le prix final avec l'avantage et la remise, puis le lot du cas le plus serré (le même que « Sur le ticket ») ; il se recalcule à chaque frappe, et « ↻ Recalculer » relit les prix du magasin (`/exploitation/promos-magasin/produits`). Corrigé au passage : la durée de l'étape Période (devenue l'étape 5) se met de nouveau à jour pendant la saisie des dates.

**23/10/2026 — Promotions : la valeur Y depuis un prix final, et les moyennes d'une catégorie.** Demande de Sam : à l'étape Y, « Ou depuis le prix final » — le prix TTC du lot entier (X + Y) ou d'une pièce Y ; la valeur se calcule pour le type choisi (prix fixe = le prix de la pièce Y ; remise € = prix normal − ce prix ; remise % arrondie au %), « Offert » passe en prix fixe sauf pour un prix nul ; changer de type garde le prix final et recalcule la valeur ; une valeur saisie à la main efface le prix final. Pour une catégorie (ou plusieurs produits), le calcul prend la moyenne (`pmMoyenne`) : prix de vente moyen et coût d'achat moyen des produits visés qui ont un prix (et un coût), à la fraction de la portion. L'encadré « Prix final » ajoute la ligne Moyenne et le lot moyen avec son coefficient sur la moyenne (prix payé HT moyen ÷ coût d'achat moyen) ; le coefficient du cas le plus serré reste celui qui s'affiche partout ailleurs. Rien ne change côté serveur : la valeur calculée part comme une valeur saisie.

**23/10/2026 — Promotions : « Tout le temps », plus de durée maximale.** Demande de Sam : un bouton « Tout le temps » dans les durées rapides de l'étape Période (et dans « Remplir un exemple ») pose le début 99 ans en arrière (00:00) et la fin 99 ans devant (23:59). La règle « un an au plus » (`PM_JOURS_MAX`, `regles.joursMax`) est retirée : seule la date de fin reste obligatoire (« Donnez la date de fin »), et le bouton la remplit. Une période « tout le temps » se dit ainsi partout (récapitulatif, Vérifier, message d'enregistrement) ; dans la liste, un début à plus de 90 ans en arrière s'affiche « toujours », une fin à plus de 90 ans devant « sans fin ». Au panel, ces dates partent telles quelles ; si le panel ne les garde pas, la relecture le dit (début, fin) et la promotion reste inactive.

**23/10/2026 — Promotions : « Tout le temps » raccourci.** Le panel refuse « depuis 99 ans, pour 99 ans » (1927 → 2125). « Tout le temps » pose désormais le début aujourd'hui à 00:00 et la fin au 31/12/2037 à 23:59 (`PM_TOUJOURS_AU`) : les dates du panel s'arrêtent au début de 2038, comme un TIMESTAMP — c'est la fin la plus lointaine sûre. Une fin au 31/12/2037 ou après s'affiche « sans fin » (liste, récapitulatif, Vérifier, message d'enregistrement).

**23/10/2026 — Dashboard Opérationnel : la jauge du comptoir seul, la jauge du B2B dessous (maquette A, Sam) ; Heure par heure séparé ou combiné.** Le B2B (tickets `is_client_b2b`) faussait la jauge du jour. `/exploitation/jour` ajoute, par magasin : `heuresPro` [{h, ca, n}] (le pro d'aujourd'hui heure par heure, `exHeuresPro`), `partProHabituelle` / `partProJours` (le CA pro sur le CA des quatre derniers mêmes jours dont le relevé est gravé, `exPartProHabituelle`, sans appel au panel) ; `j7` ajoute `caPro` (au même moment), `caProJour`, `ticketsPro`, `ticketsProJour` et `heures[].pro` / `proN` (le relevé pro gravé de J−7, null s'il n'est pas lu). Le dashboard (`opDuelSplit`) : la jauge du haut compte le comptoir seul (CA − CA pro, J−7 de même), face à l'objectif du jour moins la part B2B habituelle ; la projection suit le comptoir. Dessous, la jauge du B2B (`opDuelPro`) : aujourd'hui et J−7 au même moment (la journée de J−7 en hachuré), à sa propre échelle, face à sa part de l'objectif (le trait) ; absente pour un magasin sans B2B. Le B2B pas encore lu : une seule jauge, comptoir et pro ensemble, comme avant. Heure par heure : « Comptoir et pro séparés » (le comptoir et le pro d'aujourd'hui, en pointillé ceux de J−7 ; le pro en paliers ; l'objectif comptoir et la part B2B habituelle) ou « Combinés » (une ligne par journée, comme avant) ; le choix est gardé (`db.opPro`) ; sans B2B, pas de bascule. Le tableau chiffre par chiffre reste sur le total.

**23/10/2026 — Promotions : plus de noms de champs devinés pour le seuil et le canal (bogue signalé par Sam).** Le panel ignorait les noms plausibles (`min_order_amount`, `minimum_order_value`, `min_ticket_amount`, `sales_channels`, `channels`) : à l'enregistrement, la promotion restait inactive (brouillon, « le panel ne reprend pas le seuil »), elle se rouvrait sans seuil ni canal (le panel ne les avait pas gardés), et l'enregistrer de nouveau la passait en caisse sans eux. `PM_CLES_SEUIL` et `PM_CLES_CANAL` sont retirés : `pmConditionsCorps` n'écrit le seuil et le canal que sous les noms relus sur une promotion du panel qui en porte (`pmChampsAppris`). Tant qu'aucune n'en porte, une demande avec un seuil ou un canal restreint est refusée (422, `pmConditionsInconnues`) avant toute écriture au panel ; « comptoir et webshop, sans seuil » passe comme avant. `GET /exploitation/promos-magasin` rend `regles.conditions` {seuil, canal} (booléens : le nom est connu). L'assistant grise « Comptoir seulement », « Webshop seulement » et « À partir d'un montant » quand le nom manque, avec l'avertissement « Pas encore disponible… créez-en une au panel avec un seuil et un canal » ; ils s'activent d'eux-mêmes dès qu'une promotion du panel en porte. Pour lire les noms réels : `GET /ventes/promos/sonde-champs?shop=4`.

**23/10/2026 — Dashboard Opérationnel : le P&L court sous le duel, plus de bundles.** Demande de Sam : « Le P&L court de la journée » passe juste sous « Le duel, chiffre par chiffre » ; « Ventes par catégorie » prend ensuite toute la largeur. La carte « Bundles vendus » (ses quatre tuiles Vendus, CA bundles, Part du CA, Marge brute, son tableau et la liste des promotions en dessous) est retirée, au bureau comme au téléphone (onglet Exploitation) : double emploi avec l'onglet Promotions des ventes par catégorie. `bundlesCarte`, `bundlesDe` et `promoBundles` sont supprimés ; `/ventes/stats` rend toujours `bundles`, et un bundle rangé dans une catégorie garde son étiquette dans la liste.

**23/10/2026 — Production : la page « Validation et suivi » retirée, et « Production ↗ » du rail.** Demande de Sam. L'application `production/` garde quatre onglets : Paramètres, Plan de production, Clôture, Fours ; sans `?page=` (ou avec l'ancien `?page=suivi`), elle s'ouvre sur le Plan. Partent avec la page : la validation des cuissons à la sortie du four (`POST /production/flux/valider` n'a plus d'écran) et le réglage de la durée de vie S · M · L par catégorie et par produit (`POST /production/flux/vie`, idem) ; les réglages déjà posés restent. La lecture `GET /production/flux/suivi` reste : la vitrine du dashboard magasin la lit. Le rail de la console perd « Production ↗ » (qui s'ouvrait sur cette page) ; l'ancienne adresse d'écran `production-suivi` mène au Plan. Le dashboard magasin perd les liens « suivi de production › » de la vitrine.

**23/10/2026 — Dashboard Opérationnel : les quatre vignettes du bas retirées.** Demande de Sam : « Commandes clients » (en retard, à venir, demain), « Hier » (non-conformités, photos notées), « Poubelle » et « Promotions » ne s'affichent plus sous les contrôles en photo (`opMinis` et les styles `.op-mini*` supprimés). Les lectures restent (les commandes nourrissent la frise de La journée ; la poubelle, le P&L).

**07/11/2026 — Dashboard Opérationnel : « Heure par heure » s'arrête à 20 h.** Demande de Sam : « 20 h 21 h 22 h 23 h 24 h, retire ». La courbe (CA, Clients, Panier) allait jusqu'à 24 h dès qu'une des deux journées portait une heure du soir, même vide. L'axe s'arrête désormais à 20 h (`OP_H_FIN`). Une vente plus tardive reste comptée : en CA et en Clients, le cumul la rabat sur la dernière heure (19 – 20 h), le total de la journée ne change pas ; en Panier, les heures du soir ne se dessinent plus, mais le panier de la journée les compte. Passé 20 h, le trait « maintenant » n'est plus tracé. Les étiquettes de fin : celle de la courbe la plus haute au-dessus de son point, l'autre dessous.

**23/10/2026 — Console : la page Marketing (« Aujourd'hui », `#/marketing`) et son entrée du rail retirées.** Demande de Sam. Partent le hub (ses portes, ses chiffres par canal, sa liste « à faire »), sa lecture de `GET /marketing/hub` côté console (`mhCharge`, `valsMktHub`, `tplMktHub`) et l'adresse `#/marketing` (elle ouvre l'accueil). « Marketing ↗ », l'application /marketing/, reste dans le rail quand elle y est. Les onglets de campagne de la console (Campagnes, Budget × Campagnes, Objectifs produits, Mesure) restent à leur adresse (`#/campagnes`…), sous le titre « Campagnes », sans entrée dans le rail. L'API `/marketing/hub` reste.

**23/10/2026 — Console : les onglets de campagne retirés.** Demande de Sam (« garde Marketing ↗, retire les onglets de campagne »). Partent de la console : Campagnes (liste et calendrier, la note de campagne, le formulaire, `#/campagnes`, `#/calendrier`), Budget × Campagnes (`#/budget-campagnes`) et Mesure (`#/mesure-campagnes`) — leurs écrans, leurs lectures côté console et leurs gabarits ; ces adresses ouvrent l'accueil. Restent : « Marketing ↗ » (l'application /marketing/) dans le rail ; Objectifs produits (`#/objectifs-produits`), qui garde son entrée « Objectifs » du rail (Franchisés › Suivi journalier et opérations) et le lien de la fiche franchisé ; Types de campagne dans Paramètres. Les API `/marketing…` côté serveur restent, comme l'assistant de campagne (/assistant/).

#### Récurrence — le taux de retour des clients PWA (23/10/2026, demande de Sam)

`/leviers/magasins` porte désormais la Récurrence (`consultant/src/recurrence_pwa.php`) : parmi les clients de l'app identifiés à
la caisse d'un magasin sur la période (fiche client du panel : `pwa_user`), la part venus au moins deux jours
différents — la définition « taux de fidélisation » du panel consultant, restreinte aux clients PWA. Tickets pro exclus.

- Champs : `magasins[].mois.recurrence`, `magasins[].cumul.recurrence`, `reseau.mois|cumul.recurrence` =
  `{v (%), n1, delta (pt), niveau, pwa, revenus, identifies, inconnus (fiches pas encore lues), partTickets (% des
  tickets faits par les clients PWA), joursLus, jours, complet}` ; `serie.recurrence[12]` ; `recurrence {debut, kpi}`.
- `v` reste `null` tant que la période n'est pas entièrement relevée (`complet: false`) : jamais un taux sur une partie
  des jours. Le réseau compte un client une fois, ses jours de passage dans tous les magasins.
- Relevé : `con_pwa_jour` (jours-magasins lus), `con_pwa_visite` (client × jour × magasin, l'identifiant seul, jamais
  le nom), `con_pwa_client` (statut de la fiche, relu tous les 30 jours pour un client PWA, 7 sinon). Les listes de
  tickets (`/shops/{id}/transactions?date=`) se relisent au cron horaire (`rpCron`, 80 listes et 120 fiches au plus
  par battement, du plus récent au 1er janvier) ; une liste lue pour le pro du dashboard (`vpGraveListe`) se relève au
  passage ; la requête relit le jour en cours et quelques jours manquants. La copie de la base du panel (arrêtée au
  14/07) n'est pas lue.
- Seuils : ceux d'un KPI dérivé de la Table KPI « `pwaRevenus` ÷ `pwaClients` » (deux mesures ajoutées au formulaire,
  le mois en cours) ; sans lui, pas de pastille.
- N-1 : le relevé commençant au 1er janvier 2026, le premier N-1 viendra en 2027.
- Répartition (23/10/2026) : chaque cellule porte `repartition {sansApp, statutInconnu, fidelite, connectes, webshop,
  canaux {source_channel: n}}` des clients identifiés en caisse dont la fiche est lue (le réseau compte un client une
  fois). De la fiche : `source_channel`, `last_login_at` renseigné ou non (jamais la date), `webshop_user`. Les fiches
  lues avant ces colonnes se relisent.
- Tous les clients identifiés (23/10/2026, demande de Sam après le premier relevé : aucun client PWA identifié en
  caisse) : la valeur de la colonne devient le taux de retour de TOUS les clients identifiés en caisse, hors pro. La
  cellule : `{v, n1, delta, niveau, clients, revenus, partTickets, pwa {v, n1, delta, niveau, clients, revenus,
  partTickets}, inconnus, joursLus, jours, complet, repartition}` ; `serie.recurrence` suit le taux de tous les
  clients identifiés. Seuils : KPI dérivé `clientsRevenus ÷ clientsIdentifies` (et `pwaRevenus ÷ pwaClients` pour le
  taux PWA, `seuils.recurrencePwa`) ; `recurrence {debut, kpi, kpiPwa}`.

**23/10/2026 — Rail de la console : le menu « Application employé ».** Demande de Sam : le rail est le bac à sable du dev, qui exportera d'ici les trois pièces de l'application employé vers l'intégrateur de l'ERP. Le menu « Application employé » réunit la **page admin** (`primesApp`, section marque : les primes de la marque et des sponsors, les promotions, les moyennes), la **page franchisé (magasin)** (`primesApp`, section franchisé : les primes que chaque franchisé pose pour son magasin) et **Application ↗** (`employee/auth`, la connexion de l'app : horaire, tâches, primes, profil). Il remplace « App worker ↗ » et le sous-menu « Primes · module app worker » d'ERP franchisé (qui garde Prospection ↗ et Tablette vendeuses) ; le lien direct « Mes primes dans l'app ↗ » se fond dans « Application ↗ » (les primes sont un onglet de l'app). Une entrée de premier niveau du rail peut désormais poser un état en plus de l'écran (`c[4]`), comme un enfant de sous-menu.

**23/10/2026 — Promotions : la « destination » (SHOP, WEBSHOP, BOTH) et le seuil de déclenchement.** Demande de Sam : vérifier si l'API des promotions reçoit la destination et le seuil. La documentation publique (`api.php`, relue le 23/10/2026 à 16:46) est identique à celle du matin (même empreinte `5b57f425…`) : aucun champ de seuil ni de canal sur les promotions ; le seul « minimum_order_value » est l'exemple d'un paramètre global (`/admin/global-params/{key}`, le minimum de commande du webshop), pas une condition de promotion. `pvConditions` reconnaît désormais aussi un canal en **une seule valeur** sous `destination`, `destinations`, `sale(s)_destination`, `order_destination` (« SHOP » = comptoir, « WEBSHOP » = webshop, « BOTH »/« ALL » = les deux — qui apprend le nom du champ et son jeton sans rien restreindre), et le seuil sous `trigger_amount`, `min_trigger_amount`, `trigger_threshold`… ; `pmConditionsCorps` écrit alors une valeur (`destination: "WEBSHOP"`) et non une liste. La sonde `GET /ventes/promos/sonde-champs` range aussi `destination`, `declench…` et `trigger_…` parmi les conditions. Rien ne s'écrit tant qu'aucune promotion du panel ne porte ces champs (pas de nom deviné) ; la relecture vérifie toujours ce que le panel a gardé.

**23/10/2026 — Promotions : la sonde complète et la documentation du cockpit.** Demande de Sam (« fais une sonde et crée ta documentation »). `GET /ventes/promos/documentation?shop=4` (`marketing/src/promos_doc.php`) rend une page : pour chaque sorte (buy-x-get-y, bundles, quantity, scheduled-product-discount, voucher-campaigns), chaque champ relu sur les fiches du panel — type, fréquence, exemple, documenté ou non (`PD_DOCUMENTES`, tiré de la spécification publique), s'il ressemble à un seuil ou un canal — et ce que le cockpit y comprend (`pvConditions`, `pmChampsAppris`) ; `&format=json` en JSON. `&essai=1` ajoute l'essai d'écriture : une promotion « X + Y » de test (DRAFT, VOUCHER_ONLY, datée du 01/01/2020, « SONDE COCKPIT — à supprimer », le magasin seul) est créée avec les noms de seuil (`PD_ESSAI_SEUIL`, une valeur par nom) et de destination (`PD_ESSAI_CANAL`) plausibles, relue, puis supprimée ; refusée, elle est retentée avec le seuil seul, le canal seul, puis sans rien (témoin) — quatre créations au plus ; une promotion de test qui n'a pas pu être supprimée est nommée. Rien de nominatif (`pmSondePropre`). La documentation écrite est `marketing/docs/api-promotions.md` : ce que dit la spécification publique, sorte par sorte (routes, champs, types, valeurs permises), ce qu'elle ne dit pas (seuil, destination), le Swagger officiel en erreur (il charge `atelier.tfbuddy.com/documentation/api.php`), la sonde et la façon dont le cockpit lit, écrit et relit les conditions.

**23/10/2026 — Promotions : le seuil et la destination trouvés au panel (`minimum_receipt_gross`, `sales_channel_scope`).** La sonde du soir (19:18, magasin 4) a relu deux champs absents de la documentation : `minimum_receipt_gross` (sur toutes les fiches « X + Y » et le bundle, vide partout — le minimum du ticket TTC) et `sales_channel_scope` (« BOTH » ou vide). `pvConditions` les reconnaît : un champ de seuil vide donne quand même son nom ; `sales_channel_scope` est un canal à une seule valeur. **Le seuil s'écrit** désormais (« À partir d'un montant » actif, envoyé sous `minimum_receipt_gross`, relu). **Le canal** ne s'écrit que du côté dont la valeur exacte a été relue sur une promotion du panel (`pmCanalEcrivable` : nom connu, et pour un champ à une valeur, le jeton de ce côté) — « BOTH » seule est connue : « Comptoir seulement » et « Webshop seulement » restent grisés, le serveur refuse (422) en nommant le champ. `regles.conditions` rend `seuil`, `canal`, `comptoir`, `webshop` et `noms {seuil, canal}` ; l'avertissement de l'étape 4 dit ce qui manque et comment le débloquer (une promotion du panel « comptoir seulement » ou « webshop seulement »). « Avant remise » disparaît des textes du seuil (rien ne le confirme pour `minimum_receipt_gross`). L'essai d'écriture de `GET /ventes/promos/documentation` : le produit se cherche dans `product_ids`, `product_targets` ou `products[]` de douze fiches ; une valeur n'est gardée que si elle revient identique (colonne « Revenu autrement ») ; il essaie `minimum_receipt_gross` et `sales_channel_scope`, puis les valeurs du canal (WEBSHOP, ONLINE, WEB ; POS, SHOP, STORE, IN_STORE). `marketing/docs/api-promotions.md` tient ce qui a été relu.

**24/10/2026 — Les adresses de la console sans tiret.** Demande de Sam (« réorganiser le nav bar pour ne pas avoir de - dans les liens »). Chaque écran a une adresse d'un mot, ou la page puis sa sous-page : `#/primes` (page admin) et `#/primes?shop=4` (page franchisé), `#/fiche`, `#/fiche/scoring`, `#/equipe` (Analyse magasin), `#/budget/encodage`, `#/budget/parametres`, `#/catalogue/analyse`, `#/catalogue/prix`, `#/catalogue/manque`, `#/objectifs/produits`, `#/suivi/taches`, `#/suivi/controles`, `#/suivi/mois`, `#/qualite`, `#/invendus`, `#/tablette`, `#/brandguard`, `#/parametres/scoring`, `#/parametres/campagnes`, `#/parametres/mystere`, `#/parametres/kpi`, `#/journal/usage` (`App.ADRESSES`). Les anciennes adresses à tiret (`App.ADRESSES_ANCIENNES` : `#/primes-app-worker?shop=4`, `#/fiche-franchise`, `#/budget-encodage`…) ouvrent toujours le bon écran — le magasin compris — et la barre se remet aussitôt sur la nouvelle. Les routes de l'API (`/analyse/prix-volume`…) ne changent pas.

**23/10/2026 — Primes de l'app worker (`#/primes-app-worker`) : optimisé pour le bureau.** Demande de Sam. Sur un écran large (≥ 1 200 px), chaque prime tient sur une ligne en colonnes alignées sous un en-tête par groupe — Prime, Ce qui compte, Qui gagne, Réseau, Récompense, Payée par (`.prl-*` dans `assets/css/app.css`, grille CSS ; la liste en trois lignes reste en dessous de 1 200 px) ; l'écran va jusqu'à 1 560 px au lieu de 1 180 ; « + Nouvelle prime » et « + Prime B2B » montent dans l'en-tête de leur section (marque et franchisés), « Enregistrer » ne paraît que s'il y a un changement. `app.js`, `templates.js` et `app.css` sont repris de la version en ligne avant le changement (le module Primes d'une autre session, #32).

### Primes app worker — la page d'un magasin, tous les déclencheurs pour ses primes (23/10/2026, demande de Sam)

**Adresse** : `#/primes-app-worker?shop=3` ouvre le panneau des primes du magasin 3 ; l'id se change à la main dans la
barre d'adresse (un id inconnu liste les magasins). Sans `?shop`, la page admin (marque, primes de tous les franchisés,
promotions, moyennes). « Page franchisé » du rail rouvre le dernier magasin valide. Un lien « ?shop=3 » avant l'ancre
(PR #33) passe dans l'ancre au chargement. Sur un écran large, les primes du magasin se lisent en colonnes comme sur
la page admin, la colonne des moyennes titrée « Ce magasin ».

**Page du magasin** : les primes de la marque et des sponsors qui y tournent (à lire, avec la moyenne et l'objectif du
magasin) ; les siennes (posées et payées par le magasin) ; ses chiffres face au réseau ; les promotions du panel qui y
tournent (une prime du magasin en un geste).

**La page en volets** (31/10/2026, demande de Sam : « réorganiser la page en toggle, au-dessus créer une nouvelle
prime ; à l'ouverture, l'avancement des vendeuses, la marque et le magasin bien séparés, et pour chacune le cumul et ce
qui est déjà atteint » ; refaite le jour même, plus sobre : « c'est moche »). « + Créer une nouvelle prime » est sur la
ligne des onglets (le choix de la sorte). Dessous, une carte blanche « Où en sont tes vendeuses », repliée à l'ouverture (son total en une ligne)
(son titre la replie) : une ligne de l'équipe — ce qui est atteint face à ce qui est en jeu, une barre en deux couleurs,
la marque, le magasin et les vendeuses primées — puis le tableau. Ses colonnes se rangent en deux familles, chacune sous
son intitulé souligné de sa couleur — **la marque** (et ses sponsors) en rubis, **le magasin** en ambre (`payeur:
magasin`) — un filet entre les deux ; la couleur ne vit que sur ces traits, les pastilles et les barres, jamais en aplat.
Une prime d'équipe (objectif CA, note Google) le dit sous son nom. Après le nom, la colonne **Cumul** de chaque vendeuse :
atteint / en jeu (la somme des `gain` de ses cases, et de `max(montant, gain)` de chaque prime où elle compte ; un mois
clos : gagné / possible), la barre marque + magasin, la part de chacune ; elle trie le tableau. Sur un écran large
(≥ 1 000 px), le nom et le cumul restent en place quand les primes défilent. Tout en haut de la page (au-dessus de l'équipe), **les chiffres du magasin**, toujours
visibles, en tuiles : la valeur du magasin, l'écart au réseau (▲ / ▼, en % ou en points pour un pourcentage), la valeur du
réseau (1, 3 ou 6 mois). Puis un seul volet replié, **« Paramètres »** (`S.prFrOuv.parametres`) : ouvert, ses quatre
parties se suivent en tableaux, sans volet dans le volet — les primes du magasin, les fiches à imprimer et à envoyer, les
primes de la marque et des sponsors, les promotions du panel (un tableau : promotion, sorte, dates, portée, produits,
prime). Les fiches de l'équipe (« Mon profil ») ont quitté la page le 31/10/2026 ; leurs routes restent. La vue Année range ses colonnes de la même façon, le total après le nom.
**Les primes d'équipe en frise** (31/10/2026, demande de Sam : « les primes pour le magasin qui sont communes doivent être
en frise horizontale au-dessus du tableau, comme dans l'application mobile ») : l'objectif CA et la note Google — de la
marque, ou du magasin (`cible` de base `objectif` ou `google`) — sortent des colonnes. Au-dessus du tableau, « Le magasin,
ensemble » : un anneau par prime (la couleur de sa famille, vert une fois atteinte), sa valeur commune (projetée tant que
le mois court), l'objectif, ce que chacune touche, ce qu'il reste ; puis les éligibles et celles sous le minimum
d'heures — la forme du dashboard magasin. Elles comptent toujours dans le cumul de chacune. Dans l'année : un anneau par
prime d'équipe, les mois où le magasin y est arrivé, et ce qui a été versé à l'équipe.
Rien ne change côté API (`/ventes/primes-equipe`, `/ventes/primes-annee`).
Depuis le 25/11/2026, l'anneau de l'année compte les mois **clos** gagnés sur les mois clos : chaque case de
`/ventes/primes-annee` porte `foisClos` à côté de `fois` (le mois en cours n'y compte pas ; avant, l'anneau pouvait dire
10 / 10 malgré un mois manqué, ou dépasser 100 %).

**Fiches à imprimer et à envoyer** (31/10/2026, demande de Sam : « les PDF peuvent être imprimés de la page édition prime,
avec envoi par mail à l'équipe » ; `panel/src/primes_fiches.php`, voir `panel/docs/primes/LISEZMOI.md`). Un volet de la page d'un
magasin : le mode d'emploi du franchisé et l'affiche de l'équipe (FR, NL), trois PDF servis par le cockpit
(`assets/primes/`), ouverts dans un onglet pour l'impression ; puis l'envoi de l'affiche.

| Méthode | Route | Rend |
|---|---|---|
| GET | `/ventes/primes-fiches/equipe?shop=` | `{shop, smtp, fiches: [{cle, lib, present}], equipe: [{emp, nom, email}]}` — les personnes de « Les fiches de l'équipe », l'adresse **masquée** (`j•••@gmail.com`) ou `null`. Lu seulement quand le volet s'ouvre (il déchiffre les profils). |
| POST | `/ventes/primes-fiches/envoyer` | `{shop, langues: [fr\|nl], emps: [id]}` → `{envoyes: [noms], sansAdresse: [noms], echecs: [{nom, motif}]}` ; 409 sans SMTP réglé (rien ne part), 400 sans magasin, langue ou destinataire. Un courrier par personne cochée, jamais de copie : l'affiche en pièce jointe (une par langue), le lien direct vers l'app, le prénom ; deux langues : le texte dans les deux. Au journal (`Primes`). |

L'adresse d'une personne : celle de « Mon profil » (`coordonnees.email`), sinon celle du panel recopiée au profil
(`panel.email`). Le cockpit ne montre jamais l'adresse en clair.

**Les primes d'un magasin** (`famille: magasin`, `payeur: magasin`, six de chaque sorte au plus) — `POST
/ventes/primes-app` les reçoit dans la liste, comme les autres :

| Sorte | `type` | Réglages |
|---|---|---|
| Promotion | `promo` | produits (panel ou cockpit), période, qui gagne (1re, seuil, objectif magasin, objectif vendeuse), montant ou cadeau |
| Catégorie | `categorie` + `shop` | mot du nom des produits, période, qui gagne (`regle` : `premiere` ou `seuil`), minimum de pièces, montant ou cadeau |
| Ventes croisées | `cible` + `base: croisees` + `shop` | `cible` (%), `minTickets`, montant ou cadeau, période |
| Objectif CA | `cible` + `base: objectif` + `shop` | `pct` de l'objectif du mois, `heuresMin`, montant ou cadeau, période |
| Note Google | `cible` + `base: google` + `shop` | `seuil` (★), `heuresMin`, montant ou cadeau, période |
| Clients pro · B2B | `b2b` + `shop` | `mode` (fixe ou %), `taux` ou `montant`, `duree`, `plafond`, `min`, période (voir Prime B2B) |

Clés : `k{shop}z…` (catégorie), `t{shop}z…` (target), `pm{shop}z…` (promo) — gardées à chaque réenregistrement.

**Calcul** (`primesCiblesMagasin`, `concoursReglages($shop)`) : un target du magasin se gagne par chaque vendeuse de ce
magasin — ventes croisées : son taux du mois (la même vente croisée que la marque) ≥ cible et assez de tickets ; objectif
CA : l'atteinte du magasin (projetée tant que le mois court) ≥ % et ses heures ; note Google : la note de la fiche ≥ seuil
et ses heures. Un cadeau se gagne sans euros. Une catégorie du magasin ne classe que ses vendeuses. Les montants entrent
dans « Mes primes » (cartes `type: target`, `base`, `duMagasin: true`), le mois clos, les primes du mois de tous (colonne
« Targets du magasin », `totaux.cibles`), l'enregistrement (`cibles`, payé par le magasin) et le SMS.

### Module Motivation : les tables sous `mot_`, et les grands prix de l'année (23/10/2026, demande de Sam)

**Les tables.** Les données des primes passent de `ceo_app_setting` à des tables du module :

- `mot_reglage` reçoit les réglages, les primes enregistrées et les SMS envoyés ;
- `mot_cache` reçoit les caches ;
- `panel_mot_grand_prix` reçoit les grands prix.

La reprise se fait une fois, à la première lecture. Aucune route ne change. Le détail est dans
`panel/docs/module-motivation.md`.

**`GET /ventes/grands-prix[?shop=3]`** rend :

- `{annee, aujourdhui, shop, shopNom, defis, max, magasins}` ;
- `liste` : chaque grand prix, `{id, portee, shop, shopNom, defi, defiLib, emo, regle, titre, lot, valeur, payeur,
  sponsor, sponsorSite, photo, seuil, seuilSorte, du, au, actif}`, plus son classement. Le classement porte `saison`
  `{etat, part, joursRestants}`, `classement` (les dix premiers : `{rang, id, nom, shop, magasin, valeur, txt,
  detail}`), `enCourse`, `horsSeuil`, `seuilCourant`, `motif`, `jusqua` et `grave`. Avec `shop`, il porte aussi
  `ici`, la mieux classée du magasin dans un grand prix de la marque.

**`POST /ventes/grands-prix`** prend `{id?, portee, shop, defi, titre, lot, valeur, payeur, sponsor, sponsorSite,
photo, seuil, du, au, actif}` et répond `{ok, id}`. Il répond 422 avec `error` si le grand prix ne tient pas. Les
règles :

- le magasin de l'année est réservé au réseau ;
- un sponsor doit avoir un nom ;
- la saison se compte en mois entiers, deux ans au plus ;
- douze grands prix en cours au plus par étage.

`{id, actif}` seul ne touche que l'interrupteur.

**`POST /ventes/grands-prix/retirer {id}`** retire un grand prix.

**Dans l'app des vendeuses (23/10/2026).** Sur le mois en cours, `GET /ventes/moi` (et sa voie par jeton) porte
`grandsPrix[]` : `{id, defi, portee, titre, lot, valeur, payeur, sponsor, sponsorSite, photo, du, au, etat, part,
joursRestants, seuil, seuilSorte, seuilCourant, unite, moi: {rang, valeur} | null, manque: {n, sorte} | null,
enCourse, top: [{rang, nom, lieu, valeur, moi}], magasin}`.

- On y trouve ceux de la marque et ceux du magasin de la vendeuse : en cours, à venir, ou finis depuis moins de 45
  jours.
- `unite` vaut `eur_h`, `pct`, `pct_signe`, `eur_ht` ou `eur`.
- Une erreur de calcul n'empêche pas la fiche d'être servie ; elle part au journal PHP.
- Le classement se garde quinze minutes (`grandsPrixCl…` dans `mot_cache`).
### Le suivi des franchisés (24/10/2026)

Module `consultant/src/suivi.php` : le circuit d'une visite, de l'ordinateur à la tablette et retour, et ce que le franchisé en
reçoit. Réglages `suiviRegles` (qui fait quoi, droits, délais, ce que voit le franchisé) et `suiviModeles` (les
courriels, par code et par langue fr, nl, en, de). Les types de visite (`visitesTypes`) portent `annoncee`.

| Route | Ce qu'elle rend ou fait |
|---|---|
| `GET /suivi/tableau?consultant=&semaine=` | `kpis` {visitesSemaine, aPreparer, surTablette, aAdapter, urgent, urgentTxt, envoyesMois, lusMois, points, p0, retard, corrections} ; `cartes` {preparer, tablette, adapter, envoye} — une carte par visite {id, shop, court, feu, type, typeNom, annoncee, le, h, consultant, consultantNom, statut, dossier {points, blocs}, prepDu, prepRetard, prepEnvoyeeLe, odjEnvoyeLe, nonFaite, proposes, ouverts, termineLe, delai {limite, resteH, depasse}, envoyeLe, luLe, relanceLe} ; `franchises[]` (feu, responsable, `responsableId` et `langue` / `langueNom` des courriels — proposés d'office par l'assistant Visites, derniere, rapport, points, prochaine, cadre du mois, scoring) ; `points[]` les plans ouverts ; `corrections[]` les photos à valider (avant, apres, commentaire, recuLe, attenteH, horsDelai, valide) ; `delais`, `consultants`, `semaine` {du, au, decalage} ; `nonSignees[]` (19/11/2026, `suNonSignees`) les visites pas encore signées sur la tablette (aucune photo `signature` ni `sig_consultant`), 300 au plus, les plus récentes d'abord — {id, shop, court, groupe : `avenir` \| `cours` \| `passee` (date passée, jamais faite) \| `terminee` (terminée sans signature, brouillon du rapport au bureau), le, h, type, typeNom, annoncee, consultant, consultantNom, statut, commenceLe, termineLe, prepEnvoyeeLe, odjEnvoyeLe, reponses, photos} : l'onglet « Non signées » de l'assistant les ouvre ou les efface (`DELETE /visites/{id}`). |
| `GET /suivi/preparation?visite=` | `visite`, `magasin`, `type`, `types` (avec `annoncee`), `dossier[]` {cle, titre, lignes[], motif, alerte, interne, inclus} assemblé tout seul (santé, points ouverts, tâches et contrôles photo, scoring, client mystère et comptoir, météo interne), `prep` {blocs, points[] {ref, libelle, odj, source}, note, figeLe}, `annoncee`, `roles`, `prepDu`, `tablette` {envoyeeLe}, `odj` {auto, prevuLe, envoyeLe, adresse, source, langue, langueNom, sujet, texte}. |
| `PUT /suivi/preparation/{id}` | `{ blocs: {cle: bool}, points: [{libelle, odj}], annoncee, type, note, envoyer, odj }`. `envoyer: true` fige le dossier et le pousse sur la tablette (notification) ; `odj: true` envoie l'ordre du jour maintenant (visite annoncée seulement) → `odjEnvoi` {envoye, a, motif}. 409 si la visite est terminée ou annulée. |
| `GET /suivi/rapport?visite=` | le brouillon de la tablette, relu au bureau : `magasin` {id, nom, court, ville, fr (le franchisé : l'exploitant du magasin, vide sans lui)}, `contenu` {phrase (sans phrase écrite, la phrase par défaut `suRapportPhraseDefaut`, la même dans le courriel, le PDF, l'aperçu et la page du franchisé), positif, sentiment, execution, clients, causes[], diagnostic, reco}, `checklist` {ok, total, na, ecarts[]}, `plans[]` {id, titre, detail, priorite, echeance, statut, inclus, modifiable}, `photos[]` {id, chemin, genre, inclus}, `delai`, `roles`, `envoi` {a, source, langue, copies[], envoyeLe, envoyePar, luLe, smtp, dernier, sms {actif, tel, source, copies[], fournisseur, dernier}}, `apercu` {sujet, texte}. Le rapport automatique (lot 3, 10/12/2026, `consultant/src/visites_audio.php`) : `transcription` {statut, segments[] {locuteur, debut, fin, texte}, locuteurs {voix: rôle} (rôles donnés par l'IA avec le brouillon, `con_visite_transcription.brouillon`), duree (s), langue, audioEffaceLe, derniereTrancheLe (la dernière tranche reçue, ou le dépôt du fichier : d'où comptent les 24 h avant « pas de brouillon »)} ou `null` (sans rapport automatique, sans accord, rien reçu) ; `brouillon` (la clé du rapport : {champ: {valeur, passages[], statut propose \| a_cote \| valide, par, le}}) ou `null` ; `envoiBloque` (`vaEnvoiBloque` : `null` si l'envoi est libre, sinon « <n> champs proposés à valider » — « 1 champ proposé à valider » —, ou « transcription en cours » : accord donné, statut ni `brouillon` ni `echec`, dernière tranche il y a moins de 24 h ; accord donné sans rien reçu : libre) ; `sansBrouillon` (vrai : `echec`, ou 24 h sans brouillon après la dernière tranche, ou rien reçu — « pas de brouillon : à rédiger à la main »). |
| `PUT /suivi/rapport/{id}` | `{ phrase, positif, sentiment, execution, clients, causes, diagnostic, reco, plans: [{id, inclus, titre, detail, priorite, echeance}], photos: {id: bool}, valides: [champ], repris: [champ], qui }` : le bureau adapte. Le brouillon de l'IA (lot 3, 10/12/2026) : `valides` valide les champs nommés tels qu'ils sont, `repris` met la proposition (`a_cote`) dans le champ et le valide ; un champ `propose` écrit avec une autre valeur que la proposition est validé aussi (corriger un champ proposé le valide ; renvoyer la valeur proposée ne valide rien ; l'écrire vide — `''`, `[]`, `null`, sentiment 0 — non plus : il garde la proposition et reste `propose`, revue finale du lot 3) — chaque fois `statut` `valide`, `par` = `qui`, `le` = maintenant. La visite est relue dans une transaction (verrouillée sous MySQL) ; la clé `brouillon` est celle du serveur : un corps qui en porte une, ou `null`, ne l'écrit ni ne l'efface. Chaque clé est facultative : une clé absente ne change rien (un point ou une photo absents gardent leur inclusion) ; le cockpit n'envoie que ce qui a changé depuis l'ouverture de l'écran (10/12/2026). → `{ ok }` + la vue du rapport. |
| `POST /suivi/rapport/{id}/envoyer` | `{ renvoyer? }` : les plans cochés passent `propose → ouvert`, les autres `interne` ; le PDF (si le moteur répond), le courriel dans la langue du magasin avec les copies, la notification au magasin, le journal, et au premier envoi seulement (11/11/2026) le SMS au franchisé dans sa langue avec le lien de sa page, puis sa copie à chaque numéro de `regles.sms.copie` (si le SMS du franchisé est parti) → `{ ok, ouverts, internes, envoi {envoye, a, copies, pdf, motif}, sms {envoye, motif, a, lisible, source, langue, via, copies[] {nom, envoye, motif}, le} | null }` + la vue du rapport. 409 si déjà envoyé (sauf `renvoyer`, qui ne renvoie que le courriel). Le garde-fou du rapport automatique (lot 3, 10/12/2026) : tant que `envoiBloque` n'est pas `null` (un champ proposé par l'IA pas validé, ou la transcription en cours), 409 `{ error: <raison> }` (« 2 champs proposés à valider », « transcription en cours ») et rien ne part ni ne change ; la décision et le passage à `envoye` se font sur la visite relue dans une transaction. |
| `GET /suivi/rapport/apercu?visite=` | `{ html, langue }` : le rapport tel que le franchisé le reçoit (signature comprise). |
| `GET /suivi/msp` | les passages du client mystère (`con_scoring_msp`, un par passage, rangé dans son trimestre) : `magasins[]` {dernier, precedent, historique, plans, suiteVisite, prochaine}, `rubriques`, `seuil`, `kpis` {moyenne, sur, sur5, moyennePrec, alertes[], points, p0, releves, corriges}. |
| `POST /suivi/msp` | `{ shop, passage_le, obtenu, maximum, rubriques: {nom: note}, commentaire, fichier (data:application/pdf…), montrer, suites: { points: [{titre, priorite}], controle, tache } }` : un seul encodage ; ses suites ouvrent des points chez le franchisé (échéance selon P0 / P1 / P2), ajoutent le contrôle à la visite suivante, donnent une tâche au responsable → `{ ok, msp, suites }`. Les notes se lisent « 17 / 20 », « 8,5/10 » ou 17. |
| `GET /suivi/regles` | `regles`, `magasins[]` {regle {prepare, adapte, envoie, corrections, copie[], email, tel, langue, responsable}, adresse, telephone {tel, source} (le GSM des alertes de leads quand `regle.tel` est vide), langueDefaut, cadre}, `personnes[]` {droits {preparer, visiter, adapter, envoyer, valider, regler}}, `types[]` {code, nom, annoncee}, `modeles` {code: {nom, quand, vars, textes {langue: {sujet, corps}}, modifie {langue: bool}}}, `langues`, `smtp`, `smsFournisseur` (smsapi, twilio ou null), `kpis`. `regles.sms` {actif, copie[] {nom, tel}}. |
| `PUT /suivi/regles` | `{ magasins (dont `tel`, le GSM du franchisé), droits, admins, delais, voit, sms: {actif, copie: [{nom, tel}]}, types: {code: annoncee}, modeles: {code: {langue: {sujet, corps} ou {reset: true}}} }` : chaque clé est facultative. Un GSM illisible : 422. Depuis le 09/12/2026, `types{code: annoncee}` refuse en 422 « Une visio est toujours annoncée » un type dont le mode est `visio` mis à `false`, sans rien écrire. |
| `POST /suivi/modeles/apercu` | `{ code, langue, sujet, corps }` → `{ sujet, html, texte }` avec des valeurs d'exemple. |
| `POST /suivi/modeles/essai` | `{ code, langue, a }` : le modèle enregistré part à l'adresse d'essai. |
| `GET /suivi/lien?shop=` | le lien de la page du franchisé (`url`, `chemin`), son adresse, sa langue, le courriel qui l'envoie, ce qu'il voit. |
| `POST /suivi/lien/envoyer` | `{ shop }` : le lien part au franchisé, dans sa langue. |
| `GET /suivi/sources` | (26/10/2026) le rapport « Sources et API », lu dans le code (`SS_ROUTES` : les 60 routes du module, suivies de fonction en fonction, `SS_PROFONDEUR` niveaux, les fonctions passées par leur nom comprises) et dans la base, rien n'est gardé : `routes[]` {ecran, methode, chemin, fonction, quoi, panel[] {m, chemin}, erp[], con[] / tfbuddy[] / cockpit[] {nom, mode lecture\|ecriture}, installe[] (créées au besoin), externes[]}, `chemins[]` (les chemins du panel et de l'ERP, paramètres nommés `{shop}`, `{date}`, `{query}`, et les routes qui les emploient), `registre[]` (les tables `con_` : lignes exactes, ancien nom, `champs[]`, `ddl`), `directes[]` (les tables TFBuddy lues sans API : la route existante `existe`, celle à ouvrir `propose`, colonnes), `autres[]`, `manquantes[]` (par table `con_` : `ressource`, `cle`, `endpoints[]` {m, chemin, dit, corps} — lister, lire, créer, modifier, supprimer, ou lister / écrire / retirer pour une clé composée, dépôt multipart et lien signé pour les photos), `migration` (le réglage `conMigration`), `limites`. Tests : `consultant/bin/tests_suivi.php`. |

**Routes publiques** (sans session du cockpit ; la clé est le jeton du magasin, `HMAC('suivi:'+shop, visitesJeton)` sur
24 caractères — changer `visitesJeton` invalide tous les liens) :

| Route | Ce qu'elle rend ou fait |
|---|---|
| `GET /suivi/franchise?shop=&jeton=` | ce que voit le franchisé selon `voit` : `points[]` (sans les proposés ni les internes, avec `retour` quand le bureau a renvoyé), `valides[]` du mois, `rapports[]` (envoyés seulement ; les visites d'avant le suivi en version courte), `prochaine` (annoncée seulement, avec ses sujets), `msp[]` (montrés seulement), `scoring` {trimestre, total, sur, etoiles, rang, magasins, prec, postes}, `journalier` (repris de l'ancienne page « Mon suivi », gardé 5 min : taches, tachesJour, revues, invendus, reclamations, objectifs, remarques, google, ca, comptoir — les mêmes lectures que `/franchises/fiche`), `journal[]` (60 jours, sans les points proposés ou internes, les rapports encore brouillons, les passages client mystère non montrés). 403 si le jeton ne correspond pas. |
| `POST /suivi/franchise/correction` | `{ shop, jeton, plan, data (photo), commentaire }` : le point passe `attente`, l'admin est notifié. 409 si le point n'attend pas de correction, ou si `client_id` est déjà celui d'une photo d'un autre magasin ou d'un autre point (rien de cette photo n'est rendu). |
| `POST /suivi/franchise/photo-visio` | `{ shop, jeton, visite, ref, data (photo), client_id }` (lot 2, 10/12/2026) : une photo à envoyer avant une visio, enregistrée comme une photo de la tablette (`con_visite_photo`, `genre` `avant_visio`, `point_ref` = `ref`, `par` `franchise`). Les points à photo sont ceux de la checklist gelée de la visite (`photo` ou `photoExigee`, `suPhotosAvantVisio`) ; ils sont dans `prochaine.photos` [{ref, libelle (langue du magasin), recue}] et `prochaine.photosAvant` (la veille de la visite) de `GET /suivi/franchise`. 403 si le jeton ne correspond pas ; 404 visite d'un autre magasin ou inconnue, point qui n'est pas à photo ; 409 visite pas en visio ou déjà faite ; rejouée avec le même `client_id`, par le même magasin pour la même visite et le même point, la même photo (`deja: true`) ; un `client_id` déjà reçu pour un autre magasin, une autre visite ou un autre point → 409, sans rien de cette photo. |
| `POST /suivi/franchise/lu` | `{ shop, jeton, visite }` : la date de lecture du rapport. |

**Courriels** : `annonce` (à J−n, `delais.odjJours`, visites annoncées), `deplacee` et `annulee` (si l'ordre du jour
était parti), `rapport` (à l'envoi), `relance` (rapport pas lu après `delais.relanceLuJours`), `lien`. L'horloge des
visites (`viHorloge`, `consultant/bin/visites_cron.sh`) envoie les ordres du jour, rappelle ou envoie tel quel les rapports en
retard (`delais.rapportTard`) et relance les rapports pas lus. Un rapport dont l'envoi est bloqué (`envoiBloque`, lot 3 :
brouillon de l'IA non relu ou transcription en cours) n'est jamais envoyé tel quel : il reçoit les rappels (`rappel1`, puis
`rappel2` 24 h plus tard), dont le texte dit « brouillon non relu » et la raison.

`voit` : rapports, points, prochaine, msp, scoring, journalier, journal — tout est vrai par défaut. `dashboard/suivi.html?shop=`
(l'ancienne page « Mon suivi ») redirige vers `suivi/?shop=&jeton=&apercu=1` pour une session du cockpit (par
`GET /suivi/lien`) ; sans session, elle dit au franchisé de demander son lien.

**Le cockpit** : dans « Franchisés · évaluation et suivi », après Fiche & scoring, le sous-menu **Suivi des
franchisés** remplace « Suivi de terrain » : `#/franchises` (vue d'ensemble, préparer, adapter et envoyer, points et
corrections, planifier une visite par `POST /visites`), `#/franchises/tablette` (l'application `controle/?id=`),
`#/franchises/mystere`, `#/franchises/page` (aperçu de `suivi/?shop=&jeton=&apercu=1`), `#/franchises/quifaitquoi`.
Le sous-menu **Budget** (Suivi budget, Encodage du budget, Paramètres du budget) quitte Magasins. `GET /suivi/tableau`
rend aussi `types` (les types de visite, avec `annoncee`), pour le formulaire de planification. Sur la tablette, le
contrôle gagne le dossier du bureau, la checklist du consultant, les points proposés, la météo (le temps d'un toucher
gardé sur `con_visite.meteo`, puis le détail facultatif `POST /franchises/meteo`) et la fin de visite signée.

### Le fil du franchisé (19/11/2026)

Module `consultant/src/fil_franchise.php`, écran Franchisés › Suivi des franchisés › Fil du franchisé (`#/franchises/fil?shop=`).
Tables du portail : `con_fil_entree` (une note, une photo, une capture, un appel : magasin, date, texte, étiquettes,
fil, épinglée, auteur), `con_fil_piece` (ses images, dans le dossier privé sous un nom tiré au hasard),
`con_fil` (un problème de gestion et sa suite : ouvert le, résolu le, par quelle entrée). **Au cockpit seulement**
(19/11/2026, Sam : « le franchisé ne doit rien voir », « seulement via le cockpit ») : session du siège, aucune route
ouverte au franchisé (`shared/src/acces.php`), rien vers sa page, ses courriels, son rapport ni la tablette de visite.

| Route | Ce qu'elle rend ou fait |
|---|---|
| `GET /fil/magasins` | `magasins[]` {id, nom, court, consultant, mois {gestion, surveiller, bonne}, semaines[12] (`g`, `s`, `b`, `n` ou vide, `+v` une visite), premiereSemaine, derniereSemaine, filsOuverts, dernier, prochaine {le, consultant}}, `tags`. |
| `GET /fil?shop=&annee=` | `entrees[]` du plus récent au plus ancien : les siennes {id `n…`, type note·photo·capture·appel, le, texte, tags[], fil, epingle, auteur, pieces[{id, genre, url}]}, les visites {id `v…`, titre, statut, consultant, score figé, delta, photos, points[{titre, priorite, statut, echeance}]}, les rapports envoyés {id `r…`, lu}, le client mystère {id `m…`, score sur 100} ; `fils[]` {id, titre, ouvert, de, resolu, resoluPar, jours, entrees}, `prochaine`, `annees`, `tags`. Les demandes du helpdesk se lisent à part : `GET /helpdesk/magasin?shop=`. |
| `POST /fil/entrees` | `{ shop, texte, tags[], le?, type? (appel), fil?, ferme?, titreFil?, epingle?, auteur?, pieces: [{genre: photo·capture, data: data-URL}] }` — 8 pièces de 6 Mo au plus, JPEG, PNG ou WebP ; rien n'est écrit si une pièce est refusée. Un « Problème de gestion » sans fil en ouvre un (`filOuvert`) ; `ferme` sur un fil le résout à la date de l'entrée. |
| `PUT /fil/entrees/{id}` | `{ texte?, tags?, le?, type?, fil?, ferme?, epingle?, pieces?, retirer: [id] }`. Une entrée qui quitte le fil qu'elle fermait le rouvre. |
| `DELETE /fil/entrees/{id}` | l'entrée, ses pièces et leurs fichiers ; le fil qu'elle fermait se rouvre ; un fil sans entrée disparaît. |
| `POST /fil/fils/{id}` | `{ titre?, resolu? }` : renommer, résoudre (aujourd'hui) ou rouvrir un fil. |
| `GET /fil/pieces/{id}` | le fichier de la pièce, tel quel (pas en JSON). |

Le dossier de la visite (`GET /suivi/preparation`) porte un bloc `fil` (`cockpit: true`) : les entrées épinglées depuis
la dernière visite faite, en rappel au bureau ; il n'est jamais figé dans le dossier envoyé sur la tablette
(`suDossierTablette`).

### Fidélité — le programme et la récurrence des clients (24/10/2026, demande de Sam)

Écran **ERP franchisé › Fidélité** (`#/fidelity`) — **retiré du cockpit le 19/11/2026** (l'adresse mène à l'accueil ; les
routes ci-dessous restent, le dashboard du magasin lit les profils publiés). Il avait deux onglets : le **Programme** (maquette C de
`marketing/docs/maquettes/fidelite`) et les **Clients** (maquette B). Serveur : `marketing/src/fidelite.php`.

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/fidelite?shop=&mois=` | `{test, source, ref, magasins[], missions[], regles[], stats:{regles:{id:{txt,n,cls}}, budget:{cout, ca, pct, plafond, tickets, points, nouveaux, hypotheses}}, profils[], maintenant}` — les règles (`{id, bloc, type, params, shop, actif, ordre}`), ce que chacune a donné sur les 30 derniers jours, le budget estimé, trois clients types (médianes des habitués, réguliers, occasionnels) pour le simulateur. |
| GET | `/fidelite/clients?shop=&mois=` | `{test, source, ref, magasins[], missions[], kpis:{actifs, actifsPrec, retour30, nouveauxPrec, montes, descendus, ca30, tickets30, panier}, rf:{lignes, colonnes, cases[5][5], segments[5][5]}, segments[], mixMoyen[6], transitions:{ordre, noms, m[5][5]}, retourSpontane:{7,14,21,30,45,60}}`. |
| GET | `/fidelite/programme` | (25/11/2026) le programme tel que l'expliquent les documents remis aux franchisés — le Recrutement l'imprime dans l'annexe 2 du Guide pré-ouverture : `{seuilEuros, tousLes, validite, bons[], superBon:{valeur, provisoire}|null, multiplicateurCase, palier:{points, valeur}|null, saisons:[{id, nom, du, aValider, bons[], semaines:[{titre, sous, fete}]}]}` (la carte à points et le bingo, `marketing/src/fidelite_bingo.php`). Ni client, ni campagne de l'ERP, ni note interne. Lisible avec le jeton de service (`X-Service-Token`, `erpRouteIntegration`). |
| GET | `/fidelite/types-clients` | (10/12/2026) les types de clients qu'une campagne du Marketing peut viser (étape « Cible ») : les profils actifs de Fidélité › Profils clients puis « À risque » et « Endormis » (dernier passage) — `{types:[{cle, nom, couleur, famille: profil|recence, condition, clients}], fenetre, memoire, au, clients, profilsMajLe}`. `cle` = le nom sans accent (« fidele »), stable tant que le profil n'est pas renommé. `clients` = clients reconnus en caisse sur la mémoire, journées déjà lues seulement (aucun appel au panel). Ni nom ni coordonnée. Lisible avec le jeton de service (`X-Service-Token`, `erpRouteIntegration`). |
| POST | `/fidelite/regles` | `{regles:[{id?, type, params, shop, actif, supprimer?}], qui}` — publie en une transaction ; une règle invalide refuse tout l'envoi (422 type inconnu, règle unique retirée ou doublée, magasin inconnu ; 404 règle introuvable). Journalisé (`Fidélité`). |

**Règles** (`mar_fid_regle`, posées une fois sur table vide : le programme de la maquette C). Blocs et types :
`gain` — `base` {euros, points} (unique, toujours active), `panier` {min, points} ; `multi` — `creneau` {mult, jours[0=lundi…6], de, a, famille, pourquoi},
`gamme` {mult, gamme, du, au}, `anniversaire` {mult, jours} ; `recoit` — `jauge` {points, valeur, validite} (unique), `tampons` {nom, unite, n, recompense, couleur},
`declencheur` {evenement: inscription | visite2 | anniversaire | visiteN | panier | parrainage | absence, n, recompense:{type: bon | points | produit, valeur, libelle}, validite} ;
`garde` (uniques) — `plafond` {points}, `cumul`, `unbon`, `expiration` {mois, preavis}, `exclus` {dates}, `budget` {pct du CA des clients carte}.
`shop` = "" pour tout le réseau. Le serveur ramène chaque valeur dans ses bornes (`fidNormalise`).

**Visites** (`mar_fid_visite` : `client_ref`, `shop_id`, `visited_at`, `montant`, `mission` pain | petitdej | lunch | gouter | occasion | bureau, ou NULL → déduite du
montant et de l'heure). Vide, les deux lectures calculent sur un **jeu d'essai** généré (7 700 clients, 150 jours, tirage fixe) et le disent (`test: true`) ; dès
qu'une visite y est déposée, tout se calcule sur les vraies. Segments à la date de lecture : nouveau (1re visite < 30 j), puis la grille — visites par mois
(moyenne 90 j) × jours depuis la dernière visite : habitué (8+, < 7 j), à risque (2+ par mois, 21–45 j), régulier (2+ par mois, < 21 j), occasionnel (moins de 2),
endormi (> 45 j). « D'un mois à l'autre » compare l'état à J−30.

**À brancher** : le flux des visites carte (PWA ou panel) vers `mar_fid_visite` ; la PWA qui lit ces règles (ses cartes et sa jauge vivent dans
`pwa_loyalty_card` / `pwa_loyalty_config`, réglées aujourd'hui par `/franchisor/loyalty-*` du webshop) ; les ventes par gamme ; le suivi des parrainages.
Le budget repose sur trois hypothèses dites à l'écran (bons utilisés à 65 %, produits pris à 85 %, 2,50 € le produit offert).

### Le profil de l'employé — « Mon profil » de l'app (30/10/2026, demande de Sam)

L'employé encode lui-même, dans l'app (`/me`), six fiches et la photo de sa carte d'identité (maquette validée :
`panel/docs/maquettes/profil-employe`). Le cockpit les garde chiffrées dans `panel_mot_profil` (`panel/src/profil_employe.php`) ; le
franchisé les lit sur la page franchisé des primes (« Les fiches de l'équipe »). Le panel n'est jamais écrit : un
prénom, un nom, un téléphone ou un e-mail changé dans l'app est gardé ici et signalé « à reporter ».

| Méthode | Route | Qui | Rôle |
|---|---|---|---|
| GET | `/ventes/moi/profil?panel=` | l'app (identité signée de « Mes primes », ou jeton d'employé confirmé par le panel), avant la session | `{emp, profil:{identite, coordonnees, urgence, paie, tenue, dispo, panel}, carte:{recto, verso}, complet, manque:{clé: libellé}, corrections:{clé: valeur du panel}, masque:false}`. `panel` : base64 du JSON `{prenom, nom, telephone, email}` connu du panel, lu pour compter ce qui manque, jamais gardé. 401 sans identité. |
| POST | `/ventes/moi/profil` | l'app | `{section: identite \| coordonnees \| urgence \| paie \| tenue \| dispo, valeurs:{…}, panel?}` → la même réponse. 422 `{error, erreurs:{champ: motif}}` si un champ ne passe pas (numéro national : 11 chiffres et modulo 97 ; IBAN : longueur du pays et modulo 97 ; téléphone : 8 à 15 chiffres, le 0 belge devient +32 ; naissance entre 14 et 100 ans ; tailles XS…3XL ; pointure 30 à 50) — rien n'est alors enregistré. 400 section inconnue. |
| POST | `/ventes/moi/profil/carte` | l'app | `{face: recto \| verso, data: base64 ou data:…}` — JPEG, PNG ou WebP, 6 Mo au plus (l'app réduit à 1600 px). 422 sinon. |
| GET | `/ventes/equipe/profils?shop=` | le cockpit (session) | `{shop, fiches:[{emp, nom, complet, manque:[libellés], corrections:[libellés], maj}]}` — tout le magasin, même qui n'a encore rien rempli (0 %), le moins rempli d'abord. |
| GET | `/ventes/equipe/profil?emp=[&voir=1]` | le cockpit | La fiche d'une personne (même forme que `GET /ventes/moi/profil`, plus `nom`). Numéro national et IBAN masqués (`85.07.30-•••.••`, `BE68 •••• •••• 7034`) ; `voir=1` les rend en clair et l'écrit au journal (`Profil`). |
| GET | `/ventes/equipe/profil/carte?emp=&face=` | le cockpit | La photo, déchiffrée (`Cache-Control: private, no-store`) ; l'ouvrir s'écrit au journal. 404 sans photo. |

Ce qui manque compte 16 éléments : prénom, nom, naissance, nationalité ; téléphone, e-mail, adresse ; contact
d'urgence ; statut, numéro national, IBAN ; t-shirt, veste, pointure ; disponibilités ; carte (recto et verso). Le
prénom, le nom, le téléphone et l'e-mail du panel comptent comme remplis. Tests : `php bin/tests_profil.php`.

### `GET /ventes/moi/planning?du=&au=` — le planning de l'app employé, lu à la route du planning (31/10/2026, demande de Sam)

« /employee/schedule est faux, il ne relaie pas via les API planning. » L'app lisait `GET /employees/{id}/schedule`
du panel avec le jeton de la personne ; le cockpit lit le planning par `GET /shops/{id}/schedule`, la route du
planning que le panel sert en production (`panel/src/planning_sync.php`). L'app demande maintenant ses services au cockpit
(`panel/src/planning_moi.php`), même voie que « Mes primes » (identité signée par l'app, avant la session).

| Méthode | Route | Rôle |
|---|---|---|
| GET | `/ventes/moi/planning?du=AAAA-MM-JJ&au=AAAA-MM-JJ` | `{emp, du, au, services:[{id_schedule, id_employee, work_date, start_hour, end_hour, id_shop, shop_name}], source, muets:[sid], garde:[sid]}` — les services de la personne seule, sans nom ni téléphone ; `shop_name`, le nom court du magasin (« Corbais » pour « Atelier by Berlo - Corbais », comme le cockpit). 401 sans identité ; 400 si une date manque ou est illisible, si `au < du`, ou au-delà de deux mois. |

Comment : les magasins actifs, lus de front à `GET /shops/{id}/schedule` (la route rend tout l'historique ; seule la
fenêtre de six semaines avant à dix semaines après aujourd'hui est gardée, cinq minutes, dans `mot_cache`
« planShop:<id> »). Un magasin muet sert sa dernière lecture (jusqu'à six heures, `garde`), sinon la table locale
`franchisee_employee_schedule` que la synchro horaire remplit depuis la même route (`muets`) ; un jour hors de la
fenêtre vient aussi de la table. Dans la fenêtre, la route fait foi : un service effacé au panel ne revient pas de la
table. Sans réponse du cockpit, la page Planning de l'app le dit au lieu d'afficher une semaine vide.
Tests : `php bin/tests_planning_moi.php`.

### Le pointage des vendeuses — arrivée et départ depuis l'app (01/11/2026, demande de Sam) — retiré le 19/11/2026

**Retiré le 19/11/2026 (demande de Sam).** L'app employé (l'Accueil, `/pointage`, Profil › Mes pointages), la borne
(`/borne`), la caisse et la page Pointages du cockpit ne pointent plus : `panel/src/pointage.php` est supprimé et les
routes ci-dessous répondent 404. Les tables `panel_mot_pointage` et `panel_mot_borne` restent, avec leurs lignes (jamais
de `DROP`). Ce qui suit décrit ce qui existait.

« Dans leur application, un clock in / clock out : on pousse le bouton, la caméra s'ouvre pour scanner le QR code ;
avec le listing des pointages dans le profil, in / out en fonction de leur shift. » Maquette validée :
`panel/docs/maquettes/pointage-app`. Serveur : `panel/src/pointage.php` ; tables `panel_mot_pointage`, `panel_mot_borne`.

**Le QR code** est affiché par une **borne** : `borne/?b=<jeton>` (page statique `panel/public/borne/`), ouverte sur la
tablette du magasin avec le lien que le cockpit donne (page Pointages). Il porte un lien vers l'app,
`employee/pointage?c=ATP1:<magasin>:<tranche>:<signature>` — l'appareil photo du téléphone ouvre donc aussi l'app —,
change toutes les 30 secondes, vaut 90 secondes et ne sert que pour son magasin (HMAC, clé `pointage.key` dans le
dossier privé). Sous le QR, un code à six chiffres pour une caméra qui ne marche pas.

| Méthode | Route | Qui | Rôle |
|---|---|---|---|
| POST | `/ventes/moi/pointage` | l'app (identité signée), avant la session | `{lu}` (texte du QR, lien `…?c=`, ou six chiffres) → `{sens: arrivee \| depart \| deja, pointage}`. Un pointage ouvert (moins de 16 h) → le départ ; sinon l'arrivée, rattachée au service du jour : dès 30 min avant, en retard au-delà de 5 min, « hors planning » sans service. Deux scans en moins de 2 min = un. 422 `{motif: illisible \| faux \| expire \| trop_tot, a_partir_de?}`. |
| GET | `/ventes/moi/pointages?du=&au=` | l'app | `{jours:[{date, prevus:[{debut, fin, shop, shop_name}], pointages:[…]}], totaux:{pointe_min, prevu_min, a_verifier}, ouvert}` (deux mois au plus). Un pointage : `{id, jour, shop, shop_name, entree, sortie, sortie_par, prevu, arrivee: a_l_heure \| retard \| hors_planning, retard_min, duree_min, etat: en_service \| fait \| non_pointe \| a_valider}`. |
| POST | `/ventes/moi/pointage/depart` | l'app | `{id, heure}` — un départ oublié : après l'arrivée, dans les 16 h, pas dans le futur ; il attend la validation (`a_valider`). 422 sinon. |
| GET | `/pointage/borne?b=` | la borne (son jeton), avant la session | `{shop, magasin, nom, qr, code, reste, periode, heure}` ; 404 pour un jeton inconnu ou retiré. |
| GET | `/ventes/equipe/pointages?shop=&du=&au=` | le cockpit (session ; sans écran depuis le 19/11/2026) | Les pointages d'un magasin (le premier sans `shop`), avec le nom de chacun et `valide_par` ; `magasins`, `bornes`. |
| POST | `/ventes/equipe/pointages/valider` | le cockpit (sans écran depuis le 19/11/2026) | `{id, refuser?}` — valide un départ déclaré (ou le refuse : il redevient « non pointé »). Au journal. |
| GET / POST | `/pointage/bornes?shop=` / `/pointage/bornes` | le cockpit | La liste des bornes (sans jeton) ; `{shop, nom}` crée une borne et rend son `jeton` une seule fois (gardé haché). Au journal. |
| POST | `/pointage/bornes/retirer` | le cockpit | `{id}` — le lien ne marche plus. Au journal. |
| POST | `/pointage/borne/pointer` | la caisse (sa clé), avant la session | `{b, emp}` — la caisse pointe une personne dont ELLE a vérifié le PIN (le PIN ne quitte pas la caisse) : l'arrivée ou le départ au magasin de la clé, mêmes règles que l'app, `par = pin`. Rend `{sens, pointage, nom}` ; 422 `{motif: trop_tot, a_partir_de}` ; 403 pour le lien d'un écran ; 404 clé inconnue ou retirée ; 400 sans `emp`. |

**La caisse** (01/11/2026, Sam : « le prompt pour Szymon, le dev du POS ») : une borne a une `sorte` — `ecran` (le
lien de la page, visible sur la tablette : QR seulement) ou `caisse` (une clé gardée dans la configuration de la
caisse : QR, et pointage au PIN). La page Pointages crée l'une ou l'autre. `GET /pointage/borne` et
`POST /pointage/borne/pointer` répondent aux autres adresses (CORS `*`, `OPTIONS` → 204) : la clé voyage dans la
requête, jamais dans un cookie. La consigne pour la caisse : `panel/docs/consignes/caisse-pointage-szymon.md` (en anglais).

Côté app : `GET|POST /pointage` (la caméra : BarcodeDetector, sinon jsQR 1.4.0 servi par l'app), `GET /me/pointages`
(la semaine face au planning), `POST /me/pointage/depart` ; la carte de l'Accueil. Côté cockpit : la page
**Pointages** (`#/pointages`) est retirée le 19/11/2026 avec tout le pointage ; l'adresse mène à l'accueil. Tests :
`php bin/tests_pointage_app.php` (supprimé avec le pointage).

**Tablette ouverte (06/11/2026).** `GET /formation/sop/tablette/init`, `GET /formation/sop/tablette/sop/{id}` et
`POST /formation/sop/tablette/quiz` ne demandent plus la session de l'appareil : la tablette est ouverte et la même pour
tous les magasins. Sans appareil ouvert, `init` rend `magasin: null`, `personnes: []` et toutes les SOP (hors brouillons).
`quiz` sans `jeton` : corrigé, rien n'est enregistré (`exercice: true`). Une étape peut porter `video` (https). Les autres
routes de la tablette (identifier, lu, vu, langue) gardent la session de l'appareil.

## Benchmark concurrents (src/benchmark.php)

Client du module Benchmark de TFBuddy (`/api/v1/shops/{shopId}/benchmarks/*`, 18 opérations, jeton consultant du panel). Deux familles saisonnières, un référentiel chacune (`src/data/benchmark_<famille>.json`) : `cougnou` (comparé au kilo) et `galette` (prix ramené à notre Ø 24 cm, à surface égale). Rapports de référence : `consultant/docs/benchmarks/cougnou-2026-11.md`, `consultant/docs/benchmarks/galette-2026-11.md`.

| Besoin | Route |
|---|---|
| Vérifier les routes Benchmark en lecture | `GET /benchmarks/verification?shop=4` → `{ ok, etapes: [{ etape, methode, route, ok, code, ms, note }], alertes, resume }` |
| … avec un cycle d'écriture sur un concurrent témoin, supprimé ensuite | `POST /benchmarks/verification` `{ shop?, ecrire: true }` |
| Poser un relevé dans TFBuddy (idempotent, étiquette `[cockpit:<famille>:<date>]`) | `POST /benchmarks/{cougnou\|galette\|tout}/semer` `{ simuler?: true par défaut, magasins?: [2,3,4,5] }` |
| Rapport d'une famille (prix comparable, position, contrôles web, rang Google si clé) | `GET /benchmarks/{cougnou\|galette}/rapport` (`web=0` sans les contrôles web) ; en HTML : `GET /benchmarks/{cougnou\|galette}/rapport.html` |
| Routine (lundi 7 h, toutes les familles ; jeudi 7 h, celles en saison : cougnou 1/11–6/1, galette 1/12–20/1) | `GET /benchmarks/cron?jeton=…` (jeton des rapports ; `forcer=1`), appelée par `consultant/bin/rapports_cron.sh` |
| Destinataires, poids de notre cougnou, magasins | `PUT /benchmarks/reglages` `{ destinataires?: string[], taille?: { cougnou: g, galette: cm }, magasins?: { id: nom } }` → réglage `benchmark` |

Table : `con_benchmark_snapshot (pris_le, shop_id, sujet ∈ analyse|cougnou|galette, contenu JSON)`. Ligne de commande : `php bin/benchmark.php verifier|semer|rapport|routine`. Tests hors ligne : `php bin/tests_benchmark.php`.

### La revue du soir — réglage et sondes (08/11/2026)

L'assistant de gestion du soir du dashboard magasin (pas une checklist du panel : l'équipe ne le voit pas). Son
réglage s'édite au cockpit, **Checklists › Revue du soir** (`public/task/?vue=soir`), et vit dans
`ceo_app_setting` sous `revueSoir`. Code : `panel/src/revue_soir.php`.

    GET  /soir/config                 { config, defaut, sondes[] }
    PUT  /soir/config                 enregistre { heure, checklists, raisons[], points[] } — journal « Revue du soir »
    GET  /soir/sonder?shop=4&date=…   évalue les points « auto » actifs (&point=stock : un seul, actif ou non)

Un **point** : `{ id, actif, type: 'auto'|'question', sonde, params, icone, titre, question, reponses: [{ t, ok }] }`.
`ok` dit si la réponse compte comme « en ordre ». Un point `auto` ne pose sa question que si sa sonde ne dit pas
« en ordre » ; une `question` est posée chaque soir.

Les **sondes** (ce qu'elles lisent — route du cockpit ← appel au panel — et quand c'est en ordre) :

| Sonde | Cockpit | Panel | En ordre quand |
|---|---|---|---|
| `invendus` | `/exploitation/invendus?shop&date` | `GET /shops/{id}/products/waste` | des pertes sont déclarées ce jour-là |
| `stock` | `/ventes/stock?shop` | `GET /shops/{id}/material-inventory` | dernier comptage ≤ `jours` (7) |
| `commandes` | `/ventes/commandes?shop` | `GET /shops/{id}/client-orders` | commandes passées encore ouvertes ≤ `max` (0) |
| `photos` | `/pwa/tasks?shop&date` | `/consultant/shops/{id}/tasks` + `…/progress` | photos rendues ≥ `min` % (100) |
| `taches` | `/pwa/tasks?shop&date` | idem | tâches obligatoires faites ≥ `min` % (80) |
| `nc` | `/pwa/tasks/nc?shop&du&au` | aucun (`mac_task_review`) | chaque non-conformité des `jours` (30) derniers jours reprise |

Chaque point « auto » porte **sa** route du cockpit (`cockpit`) et **son** appel au panel (`panel`), modifiables au
cockpit (variables `{shop}`, `{date}`, `{du}`), avec un bouton **Tester** : `POST /soir/tester { point, shop, date }` lit
la route du cockpit (code, durée, aperçu de la réponse), appelle le panel (idem) et donne le verdict de la sonde — sur
ce qui est saisi, même pas enregistré. Deux GET, rien n'est écrit. Le verdict lit la route du **cockpit** ; l'appel au
panel sert à vérifier que le panel répond (la route du cockpit appelle le panel elle-même). Une route du cockpit doit
être relative, lue en GET, et ne pas viser `/soir/` ; refusée à l'enregistrement sinon.

Réponse de `/soir/sonder` : `points[] = { id, titre, sonde, cockpit, panel, revenue, etat: 'ok'|'ko'|'inconnu',
texte, valeur, ms }`. `revenue = false` : la donnée n'est pas revenue (panel muet, route en erreur) — l'assistant
pose alors la question au lieu d'affirmer quoi que ce soit.

**La revue d'un soir, côté dashboard magasin (08/11/2026, maquette M3).** Bouton « 🌙 Revue du soir » (barre du haut
au bureau, entête au téléphone ; « à faire » le jour même passé l'heure du réglage, « en cours », « faite ✓ »). Une
question à la fois : le résumé et « qui fait la revue », une checklist pas finie par écran (les raisons rapides),
les points vérifiés en ordre en un écran vert, un écran par point de gestion à expliquer ou par question, un mot pour
demain, la clôture.

    GET /soir/revue?shop=4&date=…            { heure, raisons, checklists: { taches, faites, liste[{ nom, code, titre,
                                               heure, faites, total, manquent[], pasFaites[{ tache, heure,
                                               etat: 'pasFaite'|'photo' }] }], qui[] }, points[{ …, sonde }], revue }
    GET /soir/revue?shop=4&date=…&leger=1    { heure, revue } — l'état du bouton, sans sonder
    PUT /soir/revue                          { shop, date, par, reponses: { point: { r, c } }, checklists: { nom: { r, c } },
                                               demain, cloturer, rouvrir } — enregistrée à chaque réponse ; 409 si clôturée

Table `panel_revue_soir` (id_shop, jour, par, reponses JSON, statut encours|cloturee, maj_le, cloture_le), créée à la
première lecture. La clôture s'inscrit au journal (« Revue du soir »).

**Les tâches pas faites, et la caisse sans écart (19/11/2026).** Chaque checklist pas finie porte `pasFaites[]` : ses
tâches obligatoires pas faites (40 au plus), rangées à l'heure prévue (sans heure à la fin), avec ce qui manque —
`pasFaite` (pas rendue) ou `photo` (cochée sans la photo demandée). `manquent[]` (les mêmes noms) reste pour un écran
ouvert avant la mise en ligne. L'écran les montre partout : le nombre de tâches pas faites dans le résumé et par
checklist, la liste d'emblée sur l'écran de chaque checklist (huit, puis « + N autres »), avant « Pourquoi ? », et à la
fin sous chaque checklist pas finie (la première tuile dit « N / T » pas faites, comme la tuile de la gestion). Le point **caisse** devient
« Caisse clôturée » — « La journée est-elle clôturée dans la caisse ? » (Oui, clôturée · Pas encore) : le monnayeur
compte l'argent, il n'y a ni fond de caisse à compter ni écart à noter. Un réglage enregistré avant (`version` 1) dont la
caisse parlait encore d'écart est lu avec la caisse sans écart (`rsMigrer`), jusqu'à ce qu'il soit réenregistré au
cockpit (`version` 2). Tests : `php bin/tests_revue_soir.php`.

### Dashboard › Mon catalogue — relayé au portail Marketing (14/11/2026)

Onglet « Mon catalogue » du dashboard magasin (`panel/public/dashboard/catalogue.js`, `catalogue.css`) : le franchisé crée
ses catalogues imprimés (assistant en cinq étapes depuis le 15/11/2026 : catalogue, gammes, présentation, validation, export PDF — voir plus bas). Les
catalogues vivent dans le **Marketing** ; le cockpit n'en garde rien et ne lit aucune table `mar_` : il relaie à
l'API d'intégration du Marketing (`src/catalogues_magasin.php`), en ajoutant le jeton de service, que le navigateur
ne voit jamais. La boutique est celle de la session (`shared/src/acces.php`) : un magasin ou un franchisé n'a que les
siens (`?shop=` choisit parmi eux, sinon 403) ; le siège désigne le magasin regardé par `?shop=`. Le corps ne porte
jamais de boutique (champs filtrés).

    GET    /dashboard/catalogues?shop=                 → {mar}/v1/integration/marketing/shops/{shop}/catalogues?perPage=100&sort=-updatedAt
    GET    /dashboard/catalogues/produits?shop=        → …/catalogue-products
    GET    /dashboard/catalogues/medias?shop=&page=&q= → …/catalogue-media?perPage=24&page=&filter[name][like]=q
    POST   /dashboard/catalogues?shop=                 → …/catalogues      {title, source{kind gamme|choix, ref : une gamme ou 1 à 8 gammes}, format, pageCount, langs, products, pages, offers, showAvailability}
    GET|PUT|DELETE /dashboard/catalogues/{id}?shop=    → …/catalogues/{id} (PUT : title, format, pageCount, langs, products, pages, status, printQty, offers, showAvailability, gammeBlocks, gammesOk, presentations)
    GET    /dashboard/catalogues/{id}/document?shop=&lang=fr|nl
    POST   /dashboard/catalogues/{id}/impression?shop= {lang} → …/print-links (lien signé 48 h vers la page d'impression du Marketing)

**L'assistant du franchisé** (15/11/2026, client : « côté franchisé c'est un assistant : choix du catalogue, ensuite les
gammes, la présentation, validation et exportation PDF » ; maquettes B1-B4 ; contrat du Marketing v1.4) — cinq étapes :
1 · **Catalogue** (un catalogue de la marque reçu — « Le prendre tel quel » ou « L'adapter à ma boutique » —, un des miens,
ou « ＋ Nouveau catalogue ») · 2 · **Gammes** (gammes, puis produits par catégorie, promotions, disponibilité) ·
3 · **Présentation** (pages, en-têtes, gabarits, place libre) · 4 · **Validation** (les points calculés par le Marketing,
« x sur n vus », leurs gestes, « Valider mon catalogue ») · 5 · **Export PDF** (chez un imprimeur : PDF imprimeur ; sur
mon imprimante : livret A4 ; format, langue FR / NL / FR + NL, quantité, « Marquer imprimé · N ex. » ; puis Diffuser :
QR du catalogue en ligne, PDF léger, affiche A4 / A3). Un catalogue de la marque pris tel quel saute les étapes 2 et 3
(verrouillées). Pas de commande groupée « par la marque » (pas décidée).

    GET    /dashboard/catalogues/marque?shop=                    → …/brand-catalogues?perPage=50 (prêts ou imprimés, préparés pour ma boutique)
    GET    /dashboard/catalogues/marque/{id}[/document?lang=]    → …/brand-catalogues/{id}[/document] (MA version : mes produits, mes prix, mon QR)
    PUT    /dashboard/catalogues/marque/{id}/reception {status: pris}  → …/reception (« Le prendre tel quel », idempotent ; 409 s'il est déjà adapté)
    POST   /dashboard/catalogues/marque/{id}/adaptation          → …/adaptations (une copie à moi ; 201 puis 200 la même)
    POST   /dashboard/catalogues/marque/{id}/impression {lang}   → …/print-links (lien signé 48 h de MA version)
    GET    /dashboard/catalogues[/marque]/{id}/verifications?lang=      → …/checks
    PUT    /dashboard/catalogues[/marque]/{id}/verifications/{code} {seen} → …/checks/{code}
    POST   /dashboard/catalogues[/marque]/{id}/imprime {quantity}       → …/prints (la charte publiée est figée pour ce catalogue)
    GET|POST /dashboard/catalogues[/marque]/{id}/lien                   → …/public-links (POST : nouveau lien, l'ancien révoqué)

**Le bon de commande** (25/11/2026, client : « conditions par magasin – contenu exact de ce qu'il y a dans le
catalogue », puis « cadre vide à remplir, délai boutique sous chaque catégorie » ; contrat du Marketing v1.20) —
étape 5, « Ce que j'imprime » › « Le bon de commande » : une feuille A4 au contenu exact de mon catalogue (produits,
prix, remises et offres avec leurs dates, disponibilité par catégorie), FR / NL / FR + NL, sur mon imprimante ou chez
l'imprimeur (traits de coupe). Mes conditions se règlent une fois pour tous mes bons ; le Marketing les lit. Sans
conditions, le cadre s'imprime vide, à remplir à la main.

    GET    /dashboard/catalogues/conditions?shop=               → …/order-conditions (configured false : rien de réglé)
    PUT    /dashboard/catalogues/conditions?shop=               → …/order-conditions {minDelay {value, unit hours|days} | null,
           depositPct, holidayDeadlines [{for, until}], pickup, delivery {enabled, radiusKm, feeCents}, note {fr, nl}}
    GET    /dashboard/catalogues[/marque]/{id}/bon?shop=&lang=  → …/{catalogues|brand-catalogues}/{id}/order-form

Le PDF du bon : le lien d'impression du catalogue (`…/impression`) ouvert avec `&bon=fr|nl|fr,nl` (et `&mode=printer`).

Le lien d'impression s'ouvre avec `&mode=printer` (PDF imprimeur), `&mode=livret` (livret A4, catalogue A5), `&mode=proof`
(PDF léger) ou `&affiche=A4|A3&l={jeton du lien permanent}` (affiche), ajoutés par l'écran. Le QR et l'affiche mènent au
catalogue en ligne du Marketing (`{public}/catalogue/?l=…`), qui suit la dernière version du catalogue.

Réponses du Marketing relayées telles quelles (`{success, data, meta}` ou `{success:false, error:{code, message,
details}}`, même code HTTP) — sauf un 401 du Marketing (jeton refusé), rendu en 502 avec un message qui le dit, et un
204, rendu en 200 `{success:true, data:null}`. Le cockpit répond lui-même, au même format : 503 `DEPENDENCY_UNAVAILABLE`
(adresse ou jeton non réglés), 502 (Marketing injoignable ou réponse illisible), 422 (magasin absent).

**8, 12 ou 16 pages** (14/11/2026, client : « 8, 12 ou 16 pages, dont les pages 1-2, l'avant-dernière et la dernière
sont du template du catalogue fait par le franchiseur » ; contrat du Marketing, `docs/openapi/catalogues.yaml` v1.1) :
`pageCount` ∈ {8, 12, 16} (défaut 8 ; autre valeur → 422 — élargi ensuite à tout nombre pair de 8 à 16, voir plus
bas) à la création et au PUT. Quatre pages viennent de la Charte des
catalogues de la marque, verrouillées : couverture (1), page 2, avant-dernière, dernière — aucun champ pour elles. `pages`
= exactement `pageCount − 4` pages intérieures `{layout, category}` : plus courte, complétée de pages vides ; plus longue,
422 ; `[]` = répartition automatique sur ce nombre. Changer `pageCount` sans `pages` ajoute des pages vides ou retire
celles de la fin si elles sont vides — sinon 422 `CATALOGUE_PAGES_NOT_EMPTY` (rien n'est écrit ; l'écran propose alors de
répartir automatiquement). `…/catalogue-products` rend aussi `pageCounts: [8, 12, 16]`. Le document rend `pageCount`
pages : `cover`, `brand` (`slot: page2` : titre, texte, image), pages intérieures, `brand` (`slot: penultimate`), `back`.
Étape 2 de l'écran : produits par catégorie en accordéons, chaque produit par un interrupteur.

**Pages par 2, présentations de gamme, gabarits, place libre** (14/11/2026, client : « rajouter une page, c'est
toujours par 2 », « une page de présentation (seule ou avec liste de produits), templates et layout ; chaque gamme doit
avoir son illustration », « choisir à chaque fois 2-3 possibilités », « s'il y a de la place, une photo (de la
médiathèque) ou une illustration » ; contrat du Marketing v1.2) : `pageCount` = tout nombre **pair** de 8 à 16
(`pageCounts: [8, 10, 12, 14, 16]` ; 9, 11, 18… → 422) ; l'écran : « − 2 pages · N pages · ＋ 2 pages » (+ 2 = deux pages
intérieures vides en fin ; − 2 = la règle ci-dessus, refus `CATALOGUE_PAGES_NOT_EMPTY` et « Répartir automatiquement »).
Une page intérieure est `{layout, category, template?, gamme?, text?, textNl?, filler?, fillerMediaId?}` — `layout` ∈
`vedette · grille · liste · presentation · presentation_liste` (`layouts`), `template` ∈ `A · B · C` (`templates`,
absent = A), `gamme` obligatoire pour une présentation (une de `gammes`), `text` / `textNl` 400 caractères,
`filler` ∈ `photo · illustration` (`fillers`) avec `fillerMediaId` pour une photo (une de `/medias`). Le relais ne
filtre que le premier niveau du corps : `pages` part tel quel, le Marketing valide (422 `VALIDATION_FAILED`, champ
nommé, `pages[i].template`…). Le document rend des pages `presentation` (`title`, `text`, `imageUrl`, `drawing`,
`drawingUrl`, `products`) et, sur les pages `products`, `template`, `gamme`, `drawingUrl` (dessin de la gamme dans
l'en-tête), `room`, `fillable` (une rangée entière libre), `filler` `{kind, imageUrl, drawing, drawingUrl}`. Étape 3
de l'écran : par page, type (5 vignettes), gabarit (3 vignettes), gamme, catégorie, texte FR / NL d'une présentation,
« Place libre : Rien · Photo · Illustration » quand il reste une rangée libre (photo choisie dans la médiathèque,
`/medias`) ; étape 4 et PDF : le même rendu que le Marketing (`catalogue.js` reprend `CataloguePages.tsx`).

**Promotions, bundles et disponibilité** (14/11/2026, client : « rajouter les bundles et promotions (via API) et les
appliquer dans une vignette dans la catégorie », puis « rajouter aussi les données de disponibilité » ; contrat du
Marketing v1.3) : `…/catalogue-products` rend `offers` (les promotions ACTIVES de TFBuddy qui valent pour la boutique —
bundles, « X achetés = Y », promotions de quantité, remises programmées que TFBuddy dit actives pour elle —, chacune
`{id: « bundle-12 », type, erpId, name, badge « Bundle » · « 2+1 » · « 3 pour 2 » · « −20 % », deal, period,
categoryId, productIds, categoryIds, priceCents, oldPriceCents, products[{id, name, imageUrl, quantity}],
moreProducts}`), `offersError` (TFBuddy illisible : la raison) et, sur chaque produit, `availability {periods[{id,
from, to}] (JJ/MM), leadHours}`. Le relais laisse passer deux champs de plus à la création et au PUT : `offers`
(`[{type, id, on}]`, `type` ∈ `bundle · buyXGetY · quantity · scheduledDiscount` — les choix explicites ; une offre
absente est cochée d'office si elle touche un produit coché ; une offre que TFBuddy ne rend pas pour la boutique → 422
`offers[i].id`) et `showAvailability` (booléen, vrai par défaut). Au document, une page de produits porte des produits
ET des vignettes `kind: offer` (une case de la page de la catégorie de leur premier produit, comptée dans la capacité
du gabarit) ; un produit porte `oldPriceCents` + `promo {label, period}` (remise programmée : prix barré) et
`availability` (« du 1/12 au 6/12 · sur commande 48 h », NL « van 1/12 tot 6/12 · op bestelling 48 u » ; `null` :
rien de connu ou éteint) ; alerte `PROMOTIONS_UNREADABLE` quand TFBuddy ne rend pas ses promotions (rien n'est alors
inventé). Écran, étape 2 : sous les produits, « Promotions et bundles » (une ligne par offre — badge, nom, produits,
période, où elle va, prix — et son interrupteur) puis « Afficher la disponibilité » ; enregistrés avec les produits.
Étapes 3-4 et PDF : vignette d'offre (badge bordeaux, photos de ses produits, prix et ancien prix barré, période), prix
barré et disponibilité sous le prix — le rendu de `CataloguePages.tsx` (`offreCarte`, `prixHtml`).

**Une catégorie = sa page, en-têtes illustrés, grandes vignettes** (14/11/2026, client : « quand je rajoute une
catégorie, la catégorie est sur une page avec son illustration (2 ou 3 possibilités de montrer le titre et
l'illustration) et 3-4 possibilités de montrer les produits », puis « pas de scroll bar latérale » ; contrat du Marketing
v1.4) : l'étape 2 enregistre `products` **sans** `pages` (plus de `pages: []`) — le Marketing garde la mise en page et
donne SA page à une catégorie ajoutée (interrupteur « toute la catégorie » d'une catégorie sans produit coché, ou
produits cochés un à un) : une page vide reprise, sinon `pageCount` + 2 (16 au plus ; l'écran dit « N pages
ajoutées »), sinon rien ne bouge (au document `CATEGORY_NO_PAGE`, « plus de place : 16 pages » ; à l'étape 3, la
catégorie sans page est nommée). Une catégorie retirée laisse sa page vide (jamais retirée en silence). « Répartir
automatiquement » (`pages: []`) donne une page à chaque catégorie. Une page de produits porte `header` ∈ `titre`
(défaut, absent) · `bandeau` · `grande` (`headers` de `…/catalogue-products` ; autre valeur → 422 `pages[i].header`)
et `layout` peut valoir `mosaique` (grandes vignettes 2 × 2, 4 produits). Au document, `header` et `drawingUrl` =
l'illustration de la catégorie (dessin de sa famille, sinon de la gamme, sinon `null`). Étape 3 : par page de produits,
« Titre + pictogramme · Bandeau illustré · Grande illustration » (3 vignettes) à côté du gabarit, type parmi 6
vignettes ; étape 4 et PDF : le rendu de `CataloguePages.tsx` (`Heading`, `cat-grid--mosaique`). Plus de défilement
interne (liste des photos de la médiathèque) : la page entière défile.

**Pleine page** (17/11/2026, client : « une possibilité de produit pleine page, 1 seul produit et sa promotion ») :
`layout: pleine` (1 produit) et le champ de page `product`, le produit que la page montre seul (Marketing v1.8 ;
seulement avec `pleine`, sinon 422 `pages[i].product`). Le Marketing le réserve à sa page avec sa promotion (la
première vignette cochée qui le contient) ; sans `product`, le premier de sa catégorie ; absent de la version :
`PAGE_PRODUCT_MISSING`. Étape 3 : 7e dessin « Pleine page · 1 produit et sa promo », puis la liste « Le premier de la
catégorie » + les produits choisis de la catégorie, et la ligne « « X » seul sur la page · avec sa promotion « Y » ».
Passer à une autre mise en page retire `product`. Le dashboard passe au Marketing l'hôte de sa page
(`X-Forwarded-Host`) : les dessins du document (en-tête, repli des vignettes) s'ouvrent dans le navigateur au lieu de
pointer vers 127.0.0.1.

**L'assistant de mise en page** (17/11/2026, Sam : « la mise en page sous forme d'assistant, catégorie par catégorie
sélectionnée ; la dernière page est la mise en page finale, où l'on déplace une catégorie en drag and drop » ; « code
comme les maquettes », `panel/docs/maquettes/assistant-mise-en-page`). L'étape 3 a des sous-étapes : une par catégorie choisie
à l'étape 2 (dans son ordre), puis « Mise en page finale ». Une catégorie : 4 mises en page (1 vedette + 4 · 2 par
largeur · 1 par largeur · 2 grandes) avec le nombre de pages que chacune donne (rouge au-delà de 2), les aperçus de ses
pages côte à côte, « un produit seul sur une page, avec sa promotion » (une pleine page avant les autres, son produit),
gabarit et catégorie manuscrite. Choisir refait les pages de la catégorie à la place des anciennes ; les pages libres
(sans produit, ni présentation) font la place, sinon le catalogue prend 2 pages de plus (16 au plus, dit). La mise en
page finale : les pages dans l'ordre en blocs (une catégorie et ses pages, présentation, Notre sélection, pages libres),
qui se glissent par ⠿ (ou ‹ ›) ; les pages de la marque restent fixes ; nombre de pages (sans retirer une page qui
porte des produits), format, langues ; « Réglages page par page » ouvre la liste détaillée d'avant (place libre, gamme,
présentations, répartition automatique). Rien ne part avant « Validation » : un seul `PUT` (pages, format, langues, et
`pageCount` s'il a changé). Le produit d'une pleine page est relu (`adopter`) et renvoyé (`pagesCorps`). À chaque
catégorie, sous le résumé, la liste de ses produits (photo, nom, prix) avec un interrupteur montré · caché : le choix de
l'étape 2, enregistré avec les pages (`products`) ; le dernier montré reste.

**Feuilleter** (17/11/2026, Sam : « un catalogue à feuilleter en simulation dans l'export en PDF, pour être sûr que
tout est bien à sa place »). En tête de l'étape 5, le document (`…/document`, la langue choisie) comme imprimé et plié :
la couverture seule à droite, les doubles pages (2-3, 4-5…), la dernière seule à gauche. La page tourne autour du pli
(3D, sans animation si le système le demande) ; ‹ ›, les flèches du clavier, un clic sur la page de gauche ou de droite,
les pastilles des doubles pages ; « Agrandir » l'ouvre en grand (Échap ferme). Rien n'est lu en plus : le document de
l'étape.

**Couverture et dernière page** (17/11/2026, Marketing v1.9) : l'aperçu reprend la police et la couleur du titre et du
sous-titre de la couverture (`titleFont`/`titleColor`, `subtitleFont`/`subtitleColor` : Vank · Gotham · Playwrite DEVA,
rubis · abricot · or · crème · encre · blanc, choisis dans la charte), et à la dernière page l'e-mail de la boutique
(ERP) et son second téléphone (`DocShop.email`, `.phone2`). Le QR mène au webshop direct de la boutique quand la charte
le porte ; son logo remplace celui de la charte (`charter.logoUrl` du document).

**Disponibilité en pied de page, image d'une vignette, en-tête gamme puis catégorie** (14/11/2026, client : « la
disponibilité en dessous de page en footer (par catégorie) » ; « insert picture from médiathèque » ; « commencer avec le
nom de la gamme et son illustration, ensuite catégorie produit (possibilité ou pas en lettres manuscrites), ensuite les
produits ») : au document, chaque page de produits (et présentation avec liste) porte `availabilityFooter` — une ligne
composée par le Marketing, imprimée en pied de page ; la disponibilité n'est plus imprimée sous le prix (les vignettes
de promotions gardent leur période) ; « Afficher la disponibilité » (`showAvailability`) commande ce pied. `offers[i]`
accepte `mediaId` (une image de `/medias` : réseau ou ma boutique ; une autre → 422 `offers[i].mediaId` ; `null` la
retire ; rendu `{type, id, on, mediaId}`) ; au document la vignette porte `imageUrl`, qui remplace les photos de ses
produits. Étape 2 : « Image · Changer · Retirer » sur chaque offre (la grille de la médiathèque sous la ligne). Une page de
produits porte `gammeTitle` (la gamme de la page, sinon celle du catalogue que portent ses produits ; `null` sans gamme),
`gammeImageUrl`, `drawingUrl` (son illustration ; sans gamme, le dessin de la famille), `title` (la catégorie, en
sous-titre), `script` (catégorie en lettres manuscrites : `pages[i].script` booléen, 422 sinon) et `familyDrawingUrl`
(dessin de la famille, pour les vignettes sans photo — plus de cercle vide). Étape 3 : « Catégorie manuscrite Non · Oui »
par page. Police manuscrite : Playwrite DE VA, déjà livrée avec le design system (`assets/ds/fonts`), déclarée
`CmScript` dans `catalogue.css`.

**Gamme par gamme** (27/11/2026, contrat du Marketing v1.23) : un catalogue porte `gammeBlocks` (la liste ordonnée des
gammes, null : pages libres comme avant), `gammesOk` et `presentations` ; le relais laisse passer les trois au `PUT` (le
dashboard ne les envoie pas : un enregistrement des pages les garde, et le Marketing range les pages par blocs). Au
document, une page `presentation` porte `design` (photos cadrées `x`/`y`/`zoom`, disposition `une` · `deux` · `mosaique` ·
`pleine`, `title` / `kicker` / `text` stylés — police, taille en points, graisse, couleur, alignement —, `background`
couleur ou photo avec voile, `gammeColor`) ; null : la présentation d'avant (gabarits A · B · C). Une page de produits
`free: true` est une page libre intercalée (la photo ou l'illustration de la gamme voisine, sans titre). Le dashboard les
dessine comme le Marketing (`presentationDesign`, `pageLibre`, `catalogue.js` ; classes `cat-pd*`, `cat-free*`) ; son
aperçu local de l'étape 3 reprend le `design` du document par gamme, remplit les pages libres en dernier (`fillBlocks`)
et donne à une page libre vide l'illustration que le document a choisie. À la mise en page finale, une présentation emmène les
pages de sa gamme (‹ › et glisser-déposer) ; l'enregistrement envoie alors `gammeBlocks` dans le nouvel ordre (la route
de la boutique l'accepte) et relit le document. La présentation elle-même (photos, textes, fond) se règle dans le
Marketing : le dashboard le dit au survol, et ne montre plus les champs de texte d'une présentation gamme par gamme.
Police des pages : `CmPrint` 400 = Gotham Book (`assets/ds/fonts/Gotham_Book.otf`, comme le Marketing ; Gotham_Regular
est en réalité du Black).

Réglages : `mar_api_url` (erp_cles, portail `commun` ; ex. `https://<hôte>/marketing/api`, l'adresse du module
`…/marketing` est acceptée), à défaut `marketingApi` de `shared/config/config.php` ; jeton `erp_jeton_service` (erp_cles).

### Dashboard › Marketing — les QR codes et la « Note Google » du rail (03/12/2026, 05/12/2026)

Code : `panel/src/qr_magasin.php` (aiguillé par `dmRoute`, `panel/src/dashboard_marketing.php`) ; tests :
`php panel/bin/tests_qr_codes.php`. Sous `/dashboard` : une session de magasin n'y lit que son magasin (`shared/src/acces.php`),
et chaque route exige `shop` (400 « shop manquant »). Lectures seules ; rien n'est gardé.

    GET /dashboard/marketing/qr-codes?shop=    → {magasin: {id, nom, ville}, webshop: {url}, google: {maps, avis, note, nbAvis} | null, raison}
    GET /dashboard/marketing/note-google?shop= → {note, avis, cible}   (tables de réputation absentes : {indispo: true, raison, note: null, avis: 0, cible})

Depuis le 05/12/2026 (décision 22 de l'audit complet) les deux lisent la fiche Google d'UN magasin
(`reputationFiche`, `shared/src/endpoints.php` : sa ligne de `mar_avis_fiche`, puis le magasin dans `shops`, à défaut
`ceo_shop`), sans écriture ; la réponse des QR codes est restée la même à l'octet. `note` : la note de la fiche (`null`
sans fiche, ou si le magasin n'est pas ouvert), `avis` : son nombre d'avis, `cible` : la note visée par le réseau
(`reputationCible`, 4,5 par défaut). `GET /marketing/avis` (la réputation de tout le réseau, `ep_reputation`) reste au
Marketing et au siège ; le rail du dashboard ne la lit plus.

### `GET /marketing/ticket/client` — la fiche produits du ticket de caisse (21/11/2026)

Code : `marketing/src/ticket_client.php` ; page : `ticket/?t={boutique}-{transaction}-{clé}` (`marketing/public/ticket/`) ;
tests : `php marketing/bin/tests_ticket_client.php`.

- `GET /marketing/ticket/client?t={boutique}-{transaction}-{clé}[&lang=fr|nl]` : **publique**, sans session. La clé
  (6 caractères d'un HMAC de la boutique et de la transaction) ouvre ce ticket et lui seul ; sinon 404 « ticket
  introuvable ». Rend la boutique, sa langue, la transaction et, par produit, les champs que la page affiche — jamais
  de coût, de marge ni de stock. Sources : la transaction (`/shops/{s}/transactions/{t}`), la fiche technique, le
  catalogue FR et NL de la boutique, la spécification des fournisseurs (composition gardée seulement si elle est dans
  la langue de la page) ; fiches et catalogues gardés six heures. La langue suit le code postal (Flandre : nl), ou le
  réglage `ticketLangues`.
- Siège (session) : `GET /marketing/ticket/essai/boutiques`, `…/essai/jour?shop=&date=` (les transactions du jour et
  leur lien signé), `…/essai/lien?shop=&transaction=`, `…/essai/specifications[?matiere=]` (ce que les catalogues des
  fournisseurs ont rendu) ; écran : `ticket/essai/`.
- Réglages facultatifs (`ceo_app_setting`) : `ticketWebshopUrl`, `ticketAvisUrls`, `ticketApplicationUrl`, `ticketLangues`.

## Portail Commercial — `/commercial/…` (19/11/2026, commercial/src/commercial.php, tables `sm_`)

La page `/commercial/` appelle `api/cockpit/commercial/…` à côté d'elle (alias Apache vers ce routeur). Routes du siège.

| Route | Rend / fait |
|---|---|
| `GET /commercial/config` | `{magasins[{id, nom, zone[]}], secteurs[{id, nom, pitch, contenu}], modeles, reglages, smtp{configure, expediteur}, cockpit, aBrancher}` |
| `GET /commercial/tableau?jours=30` | par magasin : nouveaux et anciens clients pro (TVA valide), commandes, CA HT estimé, bureaux du portail ; `semaines[]` (clients du portail, autres) ; `aSuivre[]` |
| `GET /commercial/leads?jours=&shop=&famille=` | les leads de MétaDonnée par magasin (`a_traiter`, `contacte`, `cree`, `connecte`, `perdu`) et la liste, avec `clientId` si le bureau existe |
| `GET\|POST /commercial/clients`, `PUT /commercial/clients/{id}` | les bureaux et clients du portail ; le POST (assistant) crée au besoin le bon (`bonCreer {avantage, jours}`) et envoie la bienvenue (`envoyer`) |
| `GET /commercial/clients-panel?shop=` | les clients pro vus au magasin sur 90 jours (clé `c{id}`, nom, dernière commande), pour rattacher un bureau |
| `GET\|PUT /commercial/offres` | prix, conditions et état de chaque type d'offre par magasin (`{offre, shopId, prix, conditions, statut}` ; prix vide : retirée) |
| `GET\|POST /commercial/bons`, `PUT /commercial/bons/{id}` | le registre des bons (code, magasin, avantage, validité, envoyés, utilisés, actif) |
| `GET /commercial/catalogues?shop=`, `POST /commercial/catalogues/lien` | les catalogues du magasin (relais du Marketing) ; le lien public d'un catalogue pour l'e-mail |
| `GET /commercial/modeles`, `PUT /commercial/modeles/{id}/{fr\|nl}` | les modèles d'e-mail (`bienvenue`, `offre`, `catalogue`, `echantillon`, `relance`) ; corps vide : modèle d'origine |
| `POST /commercial/apercu`, `POST /commercial/envoyer`, `GET /commercial/envois` | l'e-mail rendu (§13.6) ; l'envoi depuis l'expéditeur réglé (hello@atelierby.be), noté dans `sm_envoi` |
| `GET\|POST /commercial/echantillons`, `PUT /commercial/echantillons/{id}` | les échantillons (`contenu` : `[{id, q}]` du catalogue du magasin, ou `[{produit, q}]` à la main) ; `commander` : la commande dans le système du magasin (TF Buddy `POST /client-orders`, « ÉCHANTILLON COMMERCIAL », offerte, `commande` = son numéro) ; `envoyer` : l'e-mail au magasin (adresse de sa fiche au panel) |
| `GET /commercial/catalogue-magasin?shop=` | les catégories et les produits du magasin (TF Buddy `GET /shops/{id}/products/available`) : nom, prix, coût de la recette, livrable au bureau |
| `GET /commercial/equipe-magasin?shop=` | l'équipe du magasin (qui accepte la commande d'échantillon dans TF Buddy) : `employes[]`, `dernier` (le dernier choisi pour ce magasin) |
| `DELETE /commercial/echantillons/{id}/commande` | annule la commande TF Buddy de l'échantillon (`DELETE /client-orders/{n}`) |
| `POST /commercial/echantillons/{id}/photos`, `GET\|DELETE /commercial/echantillons/photos/{id}` | la photo de l'échantillon reçu (`photos: [{data}]`, data-URL JPEG, PNG ou WebP, 6 Mo) ; l'échantillon passe à « reçu » ; le fichier sort tel quel (dossier privé) |
| `GET /commercial/suivi?du=` | par secteur et par magasin : offres et catalogues envoyés, échantillons, convertis, clients ; listes de démarchage de Prospection |
| `GET /commercial/gains?mois=AAAA-MM` | les gains : par client (1re commande, règle, commandes, HT, gain), par secteur, plancher et complément, historique de 6 mois |
| `GET /commercial/semaine?du=` | la semaine du lundi au samedi : `rdv[]`, `enRetard[]`, `candidats[]` (leads à traiter, bureaux et clients, lieux de Prospection à rappeler), `magasins[]` (rendez-vous, dégustations, téléphone, appel au franchisé), `echantillons{}` |
| `POST /commercial/rdv`, `PUT /commercial/rdv/{id}`, `POST /commercial/rdv/{id}/confirmer` | un rendez-vous (visite, appel, e-mail, bon, échantillon, devis, rappel après la 1re commande, bureau) ; la confirmation part par e-mail (modèle `rdv`) ; `confirmation` ∈ `envoyee`, `confirme`, `sans_reponse`, `refuse` |
| `PUT /commercial/semaine/franchise` | `{shopId, du, ok, note}` : l'appel au franchisé de la semaine, validé |
| `GET /commercial/mobile?jour=` | l'app de terrain : `aujourdhui[]`, `enRetard[]`, `aVenir[]`, `listes` (issues, faits, réponses à l'offre, motifs, suites et leurs délais) |
| `POST /commercial/cr`, `GET /commercial/cr?client=` | le compte rendu d'un contact : `{rdvId?, clientId?, prospect, shopId, issue, faits[], offre, offreStatut, motif, suite, suiteLe, note}` ; le rendez-vous passe à « fait », la suite crée le suivant |
| `GET /commercial/trouver?q=&cp=` | le magasin d'un bureau : par son code postal (codes des zones, `cps` des réglages) ; par son nom, cherché dans Google Places (adresse, code postal) quand la clé Google est réglée |
| `GET /commercial/alertes` | les pastilles du rail : `leads` (leads Meta à traiter), `bureaux` (bureaux dont le compte webshop n'est pas encore connecté) |
| `GET /commercial/formulaires`, `PUT /commercial/formulaires/{id}`, `POST /commercial/formulaires/{id}/historique` | les formulaires Meta de MétaDonnée (`recrutement` : candidats ou franchisés, pas un bureau) ; les suivre (affectation par code postal) ; relire 90 jours |
| `GET /commercial/commissions?mois=` | la commission commerciale à prélever à chaque franchisé avec ses royalties du mois (taux de départ, HT) : magasin, montant, détail par client |
| `GET /commercial/simulation?secteur=&personnes=&depense=&commandes=&ht=` | ce que rapporte un client sur un an à la règle de son secteur : CA HT par mois (estimé comme Prospection, ou donné), gains mois par mois, part du franchisé et de la marque |
| `GET /commercial/formulaires/modele?langue=`, `POST /commercial/formulaires/creer` | le formulaire Meta « Lunch au bureau » (FR) ou « Lunch op kantoor » (NL) : l'aperçu, puis la création sur la Page (`POST /{page}/leadgen_forms`, jeton de MétaDonnée), relu par MétaDonnée |
| `POST /commercial/formulaires/{id}/actif` | `{ actif }` : un formulaire « Lunch au bureau » archivé chez Meta (inactif) ou réactivé ; les autres formulaires : 403 |
| `GET /commercial/formulaires/pub?langue=fr\|nl` | la publicité « Lunch au bureau » : `texte`, `titre`, `description`, `bouton`, `videos[]` (`mp4`, `affiche`, 9:16 et 4:5, servies à `/commercial/meta/`), `apercu` (le formulaire tel que Meta le montre : `accueil`, `questions[]` avec `choix` et `prerempli`, `confidentialite`, `merci`) ; NL : Halle (`magasin`) |
| `PUT /commercial/reglages` | `{gains{defaut, secteurs, plancher, tva}, expediteur, signature, webshop, zones}` |

**Les gains** (`smGainsCalcul`) : un client du portail rattaché à son compte du panel ; ses commandes à partir de son entrée
au portail ; trois paliers depuis sa 1re commande — `taux1` % jusqu'au mois `mois1` (20 %, 1), `taux2` % jusqu'au mois `mois2`
(10 %, 3), `taux3` % jusqu'au mois `duree` (5 %, 12 ; 0 = sans fin) ; une commande sous `min` € HT ne rapporte rien ; une règle par
secteur au besoin ; sous le `plancher` mensuel, le complément est payé. Le taux de départ est à la charge du franchisé
(`departFranchise`), prélevé avec ses royalties ; le reste, à la charge de la marque. L'objectif (`objectif`, 5 000 € HT par
mois apportés), le coût mensuel du commercial (`cout`) et le ROI de la marque ((retour − coût) ÷ coût, le retour étant le CA HT
ou la marge `marge` %). Tests : `php commercial/bin/tests_commercial.php`.


## Formation · La recherche de « Formations et suivi » (22/11/2026)

Sam : « tomber sur l'accueil de la formation, sans le rail, et une méga search bar sur tout le catalogue » (maquettes
`formation/docs/maquettes/formations-et-suivi-v2/`). La page « Formations et suivi » du dashboard s'ouvre sur l'accueil du
module Formation (la phrase et le tableau Formation · Manuel · SOP · Checklist), sous une barre de recherche sur tout le
catalogue ; le dossier de formation (formation continue) reste à un clic. `formation/src/formation_recherche.php`.

| Route | Corps | Réponse |
|---|---|---|
| `GET /formation/recherche` | — | `{genere, catalogues:[{cle: fo\|man\|std\|chk\|res\|fc, nom, couleur, encre, contour, manuel, n}], types:{Article, SOP, …}, docs:[{id, cat, type, code, titre, objectif, pour, texte, etapes:[{titre, critique}] (4 au plus), nbEtapes, photo, poste, moment, acces, statut, categorie}], formations:[{code, titre, famille, postes, phases, competences}], domaines:[{code, titre, souscats}]}` |

`docs` : les documents du Manuel publiés et à valider (jamais les brouillons) et les formations continues publiées ;
`texte` : le texte des étapes et des points critiques (6 000 caractères au plus), pour chercher dedans. `/formation/recherche`
est dans `ACCES_FRANCHISE`. La page cherche dans le navigateur (sans accents ni capitales : titres, codes, objectifs,
étapes) ; un document s'ouvre en tiroir par la route publique de la tablette (`GET /formation/sop/tablette/sop/{id}`).
Tests : `php formation/bin/tests_formation_recherche.php`.

## Formation · Médiathèque : les vidéos filmées (26/11/2026, formation/src/mediatheque.php, table `for_mediatheque_video`)

Le catalogue des manuels (`#/videos`) range les vidéos en collections : *Utilisation du dashboard* (le registre
`panel/public/dashboard/videos/videos.json`, rien ici), puis les quatre collections des vidéos filmées : `production`
(Production), `vente` (Vente et comptoir), `hygiene` (Hygiène et sécurité), `ouverture` (Ouverture et fermeture), noms
en FR et NL. Une vidéo filmée s'ajoute dans le portail de formation, rail › **Médiathèque** › Gérer les vidéos : en
fichier (MP4, MOV ou WebM, 2 Go au plus, vérifié par sa signature) ou en lien (YouTube, Vimeo, Google Drive, adresse
https d'un fichier vidéo). Le rail du portail mène aussi à chaque collection du catalogue (« Toute la médiathèque ↗ »,
« Production ↗ »…). Adresses du catalogue : `#/videos/c/<collection>[/<catégorie>]` (`dashboard` pour la première),
`#/videos/v/<id>` (une vidéo filmée : `m<id>`), `#/videos/<page du dashboard>`.

| Route | Qui | Corps | Réponse |
|---|---|---|---|
| `GET /formation/mediatheque/liste` | magasins et siège | — | `{ok, collections:[{cle, nom:{fr,nl}}], adresse, videos}` — les vidéos publiées |
| `GET /formation/mediatheque` | siège | — | la même chose, brouillons compris |
| `POST /formation/mediatheque/videos` · `PUT …/videos/{id}` | siège | `{collection, categorie, titre, titreNl?, resume?, resumeNl?, source: fichier \| lien, fichier?, url?, affiche? (JPEG en data-URL, 3 Mo), dureeS?, publie?, ordre?}` ; en modification, une clé absente reste inchangée | `{ok, video}` ; 422 : collection inconnue, titre manquant, source autre que fichier ou lien |
| `DELETE /formation/mediatheque/videos/{id}` | siège | — | la vidéo, son fichier et son affiche |
| `POST /formation/mediatheque/envoi` | siège | `{nom, taille}` | `{jeton}` — un fichier temporaire, hors du site |
| `PUT /formation/mediatheque/envoi/{jeton}?depuis=N` | siège | les octets (4 Mo au plus par morceau) | `{recu}` |
| `POST /formation/mediatheque/envoi/{jeton}/fin` | siège | — | `{fichier, taille}` — rangé dans `uploads/formation/videos/`, servi tel quel par Apache |

Une vidéo rendue : `{id, collection, categorie, titre, titreNl, resume, resumeNl, source, fichier, taille, url, lien:
{type: youtube | vimeo | drive | fichier, id} | null, affiche, dureeS, duree, publie, ordre, creeLe, majLe, par}`.
Tests : `php formation/bin/tests_mediatheque.php`.

## Formation · Le manuel « L'équipe IA » (05/12/2026, formation/src/equipe_ia.php, table `for_equipe_ia_texte`)

Le 7e manuel du catalogue (`#/m/equipe-ia`) : les agents de l'Assistant IA du dashboard, pour le magasin et au siège. Le
manuel n'a pas de texte à lui : la route assemble le réglage des postes chez Troop (op `manuel` de son entrée de serveur
à serveur, gardée 600 s ; Troop muet : la dernière réponse lue, `ancien: true`) et les règles du dashboard.

| Route | Qui | Corps | Réponse |
|---|---|---|---|
| `GET /formation/equipe-ia` (`?rafraichir=1` relit Troop) | magasins et siège | — | `{agents, humeurs, garde, pente, aFaireMax, nl, aTraduire, passe, luLe, ancien}` ; 503 `{error}` si Troop n'a jamais été lu |
| `PUT /formation/equipe-ia/textes` | siège | `{textes: [{fr, nl}], par?, resume?}` (400 textes, 600 caractères chacun au plus ; `textes` vide : la passe seule) | `{ok, ecrits, passe: {le, par, resume}}` |

Un agent : `{id, code, nom, fonction, suit, moteur: coach | vente | manuel, demandes[3], portraits{1..5}, version, mission,
doit[], limites, questions[], siege: {controles[], rapportTitre, rapport[]}, echelle{1..5: {de, a}}, offres | null,
rapportMagasin[]}` (`rapportMagasin` : les libellés des lignes de son rapport propre au magasin, `AGT_RAPPORTS` ; vide sans rapport). Une
question : `{sorte: chiffre | ouinon, texte (dite au magasin), siege, haut, bas, unite, poids, objectif, pourMagasin,
faire: {texte, bouton} | null, heure, previent: {cas: oui | non, action: notification | sms, a: pdg | franchise | numero} | null}`.
`nl` : `{texte français: néerlandais}` pour les textes de la réponse ; `aTraduire` : ceux qui n'en ont pas (lus en français).
Les `demandes` d'un agent et le libellé d'un bouton restent en français : c'est ce que l'écran du dashboard montre ; son `nom` se traduit.
Tests : `php formation/bin/tests_equipe_ia.php`.

## Formation · Examens théoriques (26/11/2026, formation/src/examens.php, tables `for_exam_*`)

Client : « créer les examens théoriques concernant la marque et les autres thèmes de ce que le franchisé doit savoir avant
d'ouvrir ; en faire une routine, car ça va évoluer » ; maquette validée (CRM, `docs/maquettes/examens-theoriques/`). Les
questions s'écrivent ICI (Portail de formation › Examens théoriques, `#/rfexamens`) ; l'examen se passe dans l'application
du candidat franchisé (CRM, onglet Compétences › Examen théorique) ; le résultat reste dans le dossier du CRM. Candidats
franchisés seulement (pour le moment).

Tables : `for_exam_theme` (code, nom FR / NL, ordre, questions tirées, seuil %, actif) · `for_exam_question` (code
`Q-<thème>-NNN`, thème, type qcm · vf · multi · situation, énoncé / explication FR + NL, choix JSON `[{fr, nl, bon}]`,
bloquante, source type · ref · lib, empreinte et extrait de la source au jour de la validation, statut brouillon · validee
· a_revoir · ecartee, version, avant / après d'une source changée) · `for_exam_releve` (chaque relecture). Dix thèmes
semés une fois (MAR, CON, HYG, PRO, VEN, FID, GES, PER, OUV, OUT ; 10 questions, 80 %) et la première banque reprise une
fois de `formation/data/formation/examens/questions.json` (189 questions, en BROUILLON, français seulement).

| Route | Accès | Corps | Réponse |
|---|---|---|---|
| `GET /formation/examens` | siège | — | thèmes et compteurs, questions, dernière relecture, réglages, statistiques du CRM |
| `PUT /formation/examens/themes/{code}` | siège | `{nom:{fr, nl}, tirees (1-40), seuil (50-100), actif}` | `{ok}` |
| `POST /formation/examens/questions` · `PUT …/{id}` | siège | la question | la question (une question validée modifiée reste validée, version + 1 ; source changée = empreinte reposée) |
| `DELETE /formation/examens/questions/{id}` | siège | — | 409 si elle a été validée (l'écarter) |
| `POST /formation/examens/questions/{id}/statut` · `POST /formation/examens/valider` | siège | `{statut}` · `{ids}` | valider pose l'empreinte de la source |
| `PUT /formation/examens/reglages` | siège | `{rapportA}` | adresses du rapport mensuel (`examensRapportA`) |
| `POST /formation/examens/releve` | siège | `{proposer}` | « Relire maintenant » |
| `GET /formation/examens/banque` | jeton de service | — | `{themes:[{code, nom:{fr,nl}, tirees, seuil, ordre}], questions:[{code, version, theme, type, enonce:{fr,nl}, choix:[{fr,nl,bon}], explication:{fr,nl}, bloquante, source:{type,ref,lib}}]}` — thèmes actifs qui ont au moins une question validée (un thème vide n'est pas servi : il bloquerait l'examen), questions VALIDÉES (avec les bonnes réponses : le CRM corrige côté serveur) |
| `GET /formation/examens/releve-auto` | jeton de service | — | la relecture mensuelle, seulement si aucune n'a eu lieu ce mois-ci (`{fait:false, raison}` sinon) |

**La routine** : une question validée porte l'empreinte (sha1 du texte normalisé) de sa source — `contrat` = l'article
du contrat de franchise lu au Recrutement avec les conditions du réseau (`GET /v1/integration/recrutement/sources-examen`
du CRM : `{articles:{"8.2":{titre, texte}, "4.5.2":…, "annexe 17":…, "annexe 18":…}}`), `sop` = la version en vigueur
d'un standard, `fidelite` = les règles du programme (sans les saisons) ; `guide` / `autre` : pas d'empreinte. La
relecture (`exReleve`) : source changée → la question passe « à revoir » (avant / après gardés) et quitte la banque
jusqu'à sa revalidation ; le modèle (`Anthropic::json`) propose jusqu'à deux questions nouvelles par source changée (huit
sources au plus), en BROUILLON ; le rapport part par e-mail aux adresses réglées (Sam et Pierre). Déclenchée chaque jour
à 06:20 par `/etc/cron.d/cockpit-rapports` → `formation/bin/examens_cron.sh` (jeton de service lu en base), qui ne relit
qu'une fois par mois ; aussi « Relire maintenant » et l'ouverture de l'écran si la dernière relecture a plus de 35 jours.
Statistiques du CRM (`GET /v1/integration/recrutement/examens-stats`) : par question posée et réussie (entraînements et
examen final), dossiers ouverts et réussis.

## Formation · Suivi franchisé — routes d'intégration avec le CRM (12/12/2026 ; plan 4, 16/12/2026)

Les routes du Suivi franchisé (`formation/src/suivi_franchise/routes.php`, `sfRouteIntegration`) que le CRM appelle
avec le jeton de service (`X-Service-Token` = `erp_jeton_service`, 401 `{"error":"jeton de service"}` sans lui), sous
`/formation/suivi-franchise/integration/…`. Le CRM les appelle par le serveur lui-même (`sf_cockpit`, CRM
`lib/sf_cockpit.php` : 8 s pour une lecture, 15 s pour une écriture). Avant la migration 008 : 503 `{"error":"migration"}`
(sauf `etat`). Procédure de la bascule : `formation/docs/BASCULE-SUIVI-FRANCHISE.md`.

| Route | Corps | Réponse |
|---|---|---|
| `GET integration/etat` (plan 4) | — | `{actif, migration, crmUrl}` — servi éteint (`sf.actif` ≠ 1) et avant la migration, sans lire de table `for_*` ; admis dans la liste blanche `erpRouteIntegration` (`shared/src/erp_cles.php`). Le précontrôle du CRM avant de basculer. |
| `POST integration/dossiers` | `{candId, nom, email, telephone, lang, oppId, ville, consultant, signeLe, crmUrl}` | `{id, cree, pin, lien, countdownId}` — le passage de relais, idempotent sur `candId` (rejoué : le même dossier, `cree` faux, le même PIN). 409 `inactif` (`sf.actif` ≠ 1), 409 `crm_url` (adresse publique du CRM inconnue ; `crmUrl` la pose), 409 `homonyme`, 409 `countdown_existant`, 422 `candidat`, 503 `occupe` (verrou du nom). |
| `GET integration/dossiers/{cand}` | — | `{id, etape, etapeNom, etapeIdx, total, ouverture, joursRestants, statut, lien}` ou 404. `id` (le n° du dossier, plan 4) : le lien signé du CRM ouvre `#dossier?id=<id>`. |
| `PUT integration/dossiers/{cand}` | `{nom?, email?, telephone?, lang?, statut?, motif?, par?}` | `{ok, id}` — l'identité (un renommage fait suivre countdown, formation, examen, guides) ; 404 sans dossier, 409 `homonyme`, 422 `nom` / `email` / `lang`, 503 `occupe`. `statut` (`arrete` \| `ouvert`, plan 4 final) : « Arrêter » / « Rouvrir » une fiche passée au CRM — le dossier prend cet état comme par le geste du cockpit (motif, note au fil du cockpit), SANS rappeler le CRM → `{ok, id, statut, change}` (`change` faux : déjà dans cet état) ; 422 `statut`, 422 `motif` (arrêt sans motif), 409 `abouti` (arrêter un dossier abouti). |
| `DELETE integration/dossiers/{cand}[?nom=<nom>][&rgpd=1]` | — | `{ok}` — le dossier et tout ce qui s'y rattache. Sans dossier pour ce candidat : 404, ou, avec `?nom=` (plan 4, l'effacement RGPD du CRM), les lignes rangées sous ce nom (countdown, suivi de formation ajouté à la main) sont effacées → `{ok, sansDossier: true}`, 409 `homonyme` si un dossier porte ce nom (rien n'est effacé). `rgpd=1` (l'effacement RGPD seulement) : dans la même transaction, les traces du Suivi franchisé au journal du cockpit (`ceo_journal_entry`, acteur `suivi-franchise`) qui portent le nom — ou un ancien nom du dossier (traces `dossier_renomme`) — en projet ou en message deviennent « candidat effacé », et la trace de l'effacement ne porte pas le nom. Sans `rgpd` (remise au DIP, recommencer) : le journal ne change pas. |
| `GET integration/guide/{cand}` | — | `{points, lien, pin, ouverture, consultant: {nom, email, telephone}}` ou 404 — le Guide pré-ouverture et le pack de signature du CRM ; `consultant` (plan 4) : le consultant du countdown et son contact affiché (`''` quand il manque). |
| `GET integration/formateurs/{cand}` | — | `{blocs: {n: nom}}` ou 404 — les formateurs désignés du dossier. |
| `GET integration/emplacement/{opp}` | — | `{ouverture, countdownId}` (null, null sans countdown) — le Réseau du CRM. |
| `POST integration/passe` | `{force?}` | `{actif, countdown, guides}` — les rappels du countdown et des renouvellements (cron du cockpit, toutes les 5 minutes) ; `actif: false` et rien ne part tant que `sf.actif` ≠ 1. |

Route de la page du Suivi franchisé (session du siège, pas le jeton), ajoutée au plan 4 :
`POST /formation/suivi-franchise/dossiers/{id}/premier-mail` `{apercu?, email?, sms?, objet?, corps?, smsTexte?}` — le
premier e-mail du suivi (étape 0), après la bascule : `apercu` rend la composition `{mail, sms}` ; sinon l'envoi, l'étape
n'avance pas, la vue du dossier et `envois {mail, sms}`. 404 `introuvable`, 409 `arrete` / `abouti`, 409 `premier_deja`
(déjà parti, ou dossier plus à l'étape 0), 422 `canal`, 503 `occupe`. Seuls les dossiers reçus par le passage de relais
(`for_sf_dossiers.recu_le`) montrent la carte « Premier e-mail du suivi » (`premierMail.aEnvoyer` de la vue).

Les deux applications passent par `/formation/suivi-franchise/app/…` et `/formation-app/…` (`sfRoutePublique`, sans
session ; 503 `{"error":"suivi_franchise_eteint"}` tant que `sf.actif` ≠ 1, jamais 401) : en direct par
`/suivi-franchise/api/…`, ou par le relais du CRM (`/crm/api/app/*`, `/crm/api/formation-app/*`, réglage
`sf_apps_cockpit` du CRM) — seulement GET, POST, DELETE et HEAD, 20 s d'attente (45 s pour `/app/projet`,
`/formation-app/rapport`, `/formation-app/attestation`).

## Comptoir · la caméra (28/12/2026, panel/src/comptoir_camera.php, comptoir_photos.php, tables `panel_cam_*`)

**La caméra** — `POST /comptoir-camera/photo` : l'image en corps brut, ou un fichier de formulaire. Jeton de la caméra dans
l'en-tête `X-Camera-Jeton` ou en mot de passe HTTP. JPEG, PNG ou WebP, 12 Mo au plus. 202 reçue ; 401 jeton inconnu ; 413 trop
lourde ; 422 pas une image ; 429 trop de photos en attente. L'horloge (`GET /comptoir-camera/cron?jeton=`) la lit ensuite.

**Le magasin** — `/dashboard/comptoir/…`, `shop` obligatoire :

| Route | Rôle |
|---|---|
| `GET etat` | chaque bac : quantité (null sans comptage depuis 15 min), attendu, visuel, manque prévu, alertes, fournées |
| `GET photo?releve=` | la photo d'un relevé (JPEG) |
| `POST fournee` `reserve` `recompter` `controle` | `{shop, bac, quantite}` |
| `POST repondre` | `{shop, alerte, reponse: four|non, quantite}` |
| `GET stock?bac=` | le stock de TF Buddy, ce qui le remplacerait, et la clé d'envoi (compte TF Buddy du magasin) |
| `POST stock` | `{shop, bac, quantite, attendu, attenduInit, attenduMouvement, cle, confirme}` ; une clé ne sert qu'une fois |

**Le siège** — `/comptoir-camera/…` :

| Route | Rôle |
|---|---|
| `GET reglages`, `PUT reglages` | caméras, bacs, mesure ; règles et modèle |
| `GET produits` | le catalogue |
| `POST cameras`, `PUT cameras/{id}` | ajouter, renommer, arrêter |
| `POST cameras/{id}/jeton` | un nouveau jeton, montré une fois |
| `GET`, `POST cameras/{id}/photo-reglage` | la voir ; en envoyer une (`photo`, data-URL) ou demander la prochaine |
| `POST cameras/{id}/proposer` | l'IA propose les bacs, sans rien enregistrer |
| `PUT cameras/{id}/bacs` | le mappage entier ; un bac absent est éteint |
| `POST bacs/{id}/essai` | l'IA compte, sans rien enregistrer |
| `GET bibliotheque`, `GET bibliotheque/{produit}` | les photos par produit |
| `POST bibliotheque/{produit}` | `{nombre, visuel, raison, montree}` et `photo`, `lecture` ou `bac` |
| `PUT`, `DELETE exemples/{id}`, `POST exemples/{id}/essai`, `GET exemples/{id}/photo`, `GET lectures/{id}/photo` | corriger ou valider, retirer, vérifier, voir |
