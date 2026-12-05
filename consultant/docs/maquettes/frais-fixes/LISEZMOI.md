# Frais fixes : vérifier et corriger les frais de chaque magasin (maquette, 05/12/2026)

Demande de Sam : « dans le dashboard consultant je dois avoir un poste où je vérifie (et corrige) les frais fixes de chaque
magasin ; certains postes sont obligatoires (structure de marque : comptable, loyer, électricité, crédit…), les autres sont
des frais que le franchisé peut utiliser pour baisser sa base taxable mais ne rentrent pas dans les frais (exploitation d'une
franchise type) ; fais-moi un screenshot mockup et ensuite on décide ». **Rien n'est codé, rien n'est décidé.**

| Fichier | Ce que c'est |
|---|---|
| `a-reseau.png` | Vérification › Frais fixes, onglet Réseau : les postes obligatoires en lignes, les magasins en colonnes ; sous chaque montant sa part du CA (verte jusqu'au repère, rouge au-dessus), « non saisi » en rouge ; puis ce qui est hors structure, à classer, saisi au panel, et l'état de la vérification |
| `b-magasin.png` | l'onglet d'un magasin (Halle) : chaque ligne saisie par le franchisé, son classement (un poste obligatoire, hors structure, à classer), le montant retenu (corrigé : l'ancien barré) ; à droite le total par poste obligatoire face au repère |

Il n'y a pas d'« avant » : l'écran n'existe pas dans le cockpit (les frais se voient seulement dans le dashboard du magasin,
Les chiffres › Frais, `panel/src/frais.php`).

**Données** : le CA de novembre 2026 de chaque magasin est réel (`/shops/{id}/statistics/sales/kpis`, TTC, lu le 05/12/2026).
**Les lignes de frais sont des exemples** : `/costs` et `/shops/{id}/costs` rendent 401 depuis la session cloud. Les repères
sont ceux du modèle de charges d'origine du cockpit (`shared/src/installer.php`) ; en ligne, le modèle vient du CRM.

À décider : la liste des postes obligatoires et leurs repères ; où va une correction (cockpit seul, ou ligne du franchisé
dans TF Buddy) ; ce que « hors structure » change dans le P&L ; la place dans le rail ; HT ou TTC.

## V2 (05/12/2026) : la marque donne la structure, le franchisé la remplit, avec la TVA

Sam : « rajouter le fait que la marque donne la structure et [les franchisés] doivent remplir (partir sur la base de Halle
complétée avec Sombreffe) et je corrigerai dans le formulaire ; rajouter la gestion de la TVA comme dans le dashboard
franchisé ». **Rien n'est codé, rien n'est décidé.**

| Fichier | Ce que c'est |
|---|---|
| `v2-a-structure.png` | cockpit, onglet Structure : le formulaire de la marque. Chaque poste (nom modifiable, type TF Buddy), « dans la structure » oui ou non, TVA comprise et taux par défaut, le repère par groupe, et chez qui le poste a été vu (Halle, Sombreffe) ; « Publier aux magasins » |
| `v2-b-franchise.png` | dashboard du magasin, Trésorerie › Frais : le formulaire publié. Un montant par poste et par mois, la TVA comme aujourd'hui (comprise ? taux, hors TVA, TVA), « à remplir » en rouge ; dessous, « Mes autres frais », hors structure |
| `v2-c-magasin.png` | cockpit, onglet d'un magasin : ce que le franchisé a saisi, sa TVA, le hors TVA, et le montant retenu (corrigé : l'ancien barré) ; la part du CA hors TVA de chaque groupe face au repère |
| `v2-d-reseau.png` | cockpit, onglet Réseau, hors TVA : un groupe par ligne, les magasins en colonnes, les postes à remplir, la vérification |

L'« avant » du côté franchisé : l'écran Frais d'aujourd'hui, `panel/docs/maquettes/reprise-reglages/apres-1g-frais-decembre-copie.png`
(des lignes libres, un libellé et un type choisis par le franchisé). Les écrans du cockpit n'existent pas.

**Données** (`donnees2.js`) : le CA hors TVA de novembre 2026 de chaque magasin est réel (somme de `sales_net` de
`/shops/{id}/statistics/sales/product-category-groups`, lue le 05/12/2026). **Les postes et les montants sont des exemples** :
les vraies lignes de Halle et de Sombreffe ne se lisent pas depuis la session cloud (401) ; le brouillon de la structure se
fera sur le serveur du cockpit, à partir de leurs lignes.

À décider : la liste des postes et des groupes (Sam la corrige dans le formulaire) ; où va une correction du consultant
(cockpit seul, comme dessiné, ou la ligne dans TF Buddy) et si le franchisé la voit ; si le franchisé peut changer la TVA
d'un poste de la structure ; ce que deviennent ses lignes d'aujourd'hui à la publication ; ce que « hors structure » retire
des P&L.

## V3 (05/12/2026) : les réponses de Sam, dessinées

Sam : « 1. dans le cockpit franchisé ils ne pourront remplir que les postes retenus par la marque ; 2. la TVA est seulement
pour que les frais soient calculés HT par rapport au CA HT ; 3. aligne ; 4. ce qui est hors structure, je les effacerai à la
main via le consultant dashboard ; 5. oui, pour le départ c'est bon ». **Rien n'est codé.**

| Fichier | Ce que c'est |
|---|---|
| `v3-a-structure.png` | la structure : les postes retenus, et dessous les postes vus chez Halle ou Sombreffe « pas retenus » (le franchisé ne peut pas les saisir) |
| `v3-b-franchise.png` | le franchisé ne remplit que les postes retenus : plus de « Mes autres frais », plus d'« Ajouter un frais ». La TVA n'est plus un choix : elle vient de la structure (« 21 % comprise », « sans TVA ») et ne sert qu'à donner le hors TVA et la part du CA hors TVA |
| `v3-c-magasin.png` | le cockpit, un magasin : le montant se corrige dans la colonne Retenu ; dessous, les lignes de TF Buddy hors structure, à rattacher à un poste ou à effacer |
| `v3-d-reseau.png` | le réseau : la ligne « Lignes hors structure, à effacer » par magasin |

Dessiné sans que Sam l'ait dit, à confirmer : la correction du consultant remplace le montant dans TF Buddy (le franchisé la
voit, son montant reste barré au cockpit) ; la TVA d'un poste se règle dans la structure seulement, la même pour tous les
magasins ; « aligne » = à la publication, une ligne de TF Buddy qui porte le nom d'un poste s'y rattache seule, les autres
restent « hors structure » jusqu'à ce que Sam les rattache ou les efface ; les écritures du cockpit dans TF Buddy (corriger,
effacer) partent avec le compte du cockpit, alors que les Frais du dashboard n'écrivent qu'avec le compte du magasin
(règle du 05/12/2026).

Refaire les captures : `php -S 127.0.0.1:8099 -t .` à la racine du dépôt, puis `node consultant/docs/maquettes/frais-fixes/capturer.cjs`.

## Codé (05/12/2026), sur la branche de travail, pas en ligne

Sam, après la v3 : « 1. seulement le poste à compléter ; 2. oui ; 3. ok ; 4. oui » — le franchisé ne voit que le poste à
compléter, sans mention d'une correction de la marque ; la TVA ne se règle que dans la structure ; « aligne » comme
dessiné ; corriger et effacer depuis le cockpit écrivent dans TF Buddy avec le compte du cockpit.

| Fichier | Ce que c'est |
|---|---|
| `code-a-structure.png` | le cockpit, Vérification › Frais fixes, onglet Structure : le brouillon repris de Halle et Sombreffe, avant publication |
| `code-b-franchise.png` | le dashboard du magasin, Trésorerie › Frais, structure publiée : un champ par poste |
| `code-c-magasin.png` | le cockpit, un magasin : le montant corrigé (le saisi du franchisé barré), les lignes hors structure |
| `code-d-reseau.png` | le cockpit, le réseau |

Ce sont les vrais écrans (site assemblé), devant une API doublée : `code-donnees.json` est ce que les vraies routes
rendent devant un TF Buddy doublé qui porte les postes et montants **d'exemple** de la v3 ; seul le CA hors TVA de novembre
2026 est réel. Les vraies lignes de Halle et de Sombreffe ne se lisent que sur le serveur du cockpit : le brouillon réel se
fera là, par « Reprendre de Halle et Sombreffe ».

Ce qui s'écarte de la maquette v3 :

- **Structure** : une colonne « Groupe » (changer un poste de groupe) ; un groupe « À classer » pour les postes repris
  dont le groupe ne se devine pas. Pas de colonne « type TF Buddy » (voir plus bas).
- **Franchisé** : le résumé du design system (§7.13 : le chiffre clé et « À corriger », un bouton par poste à remplir) à
  la place des quatre tuiles ; aucune ligne « corrigé par la marque ».
- **Mois** : le cockpit s'ouvre sur le dernier mois clos ; la part du CA d'un mois en cours est grise (ni verte ni rouge).
- **Un poste, une ligne** : plusieurs lignes de TF Buddy au nom d'un même poste sont réunies sur la plus ancienne quand
  on pose son montant ; un champ vidé supprime la ligne (le poste redevient « à remplir »).
- **Vérifié** : la marque retient les montants du moment ; s'ils changent ensuite, l'écran dit « modifié depuis ».
- Pas encore : un poste « sans objet » pour un magasin (aujourd'hui il reste « à remplir »).

### Les postes sont les types de frais de TF Buddy (05/12/2026)

Sam : « est-ce que je peux écrire les postes en TF Buddy pour ne pas créer de doublon » — oui (« oui » à « je le
code ? »). Il n'y a plus de type à choisir par poste : **publier** donne à chaque poste retenu son type de frais dans
TF Buddy (`POST /costs`, `PATCH /costs/{id}`, compte du cockpit) :

- un type porte déjà le nom du poste : il est repris, rien n'est écrit ;
- le poste a été renommé : le type qu'il tenait est renommé ;
- sinon le type est créé. Jamais deux types du même nom, aucun type existant supprimé.

L'écran le dit avant (« 13 postes sans type de frais dans TF Buddy : ils seront créés à la publication », et la liste
dans la confirmation) et après. Si TF Buddy refuse en cours de route, rien n'est publié ; ce qui est déjà créé est repris
à la publication suivante.

Ce que cela change pour les lignes : une ligne **au type d'un poste** compte dans ce poste même si son libellé est autre
(« bail commercial » au type « Loyer » → « Loyer » ; le cockpit montre ce libellé sous le poste, « dans TF Buddy : bail
commercial »). Le nom passe d'abord : une ligne qui porte le nom d'un autre poste, retenu ou pas, le suit. Le cockpit, le
dashboard du magasin et le P&L rangent pareil.

Pas vérifié face au vrai TF Buddy (ses routes de frais ne répondent pas depuis la session de travail) : la forme de la
réponse de `POST /costs`. Le code lit `inserted_id`, `id` ou `data.id`, et sinon relit la liste.

Refaire les captures : `php shared/bin/assembler_public.php <site>`, `php -S 127.0.0.1:8098 -t <site> <site>/router.php`,
puis `node consultant/docs/maquettes/frais-fixes/capturer-code.cjs`.

## Cumuler les libellés qui se ressemblent (05/12/2026) — maquette, puis codé

Sam : « il faudra standardiser (donc cumule les items qui se ressemblent : bail commercial, loyer…) ».

| Avant (codé) | Après (maquette) | Ce qui change |
|---|---|---|
| `code-a-structure.png` | `cumul-a-structure.png` | Structure : sous un poste, « cumule aussi » — les libellés qui comptent dans ce poste (chez qui ils ont été vus, « retirer ») ; un libellé pas retenu se range par « Cumuler dans… » |
| `code-c-magasin.png` | `cumul-c-magasin.png` | Un magasin : sous le poste, ce qu'il cumule ce mois-là (libellé et montant) ; une ligne hors structure se rattache « cette ligne » ou « toujours » (le libellé s'ajoute à ce que le poste cumule) |

Dessin posé sur les vrais écrans par `capturer-cumul.cjs` ; libellés et montants d'exemple.

Sam, sur les deux choix : « 1. cockpit ; 2. bouton qui réécrit toutes les lignes ». Codé le 05/12/2026 (les captures
`code-*.png` montrent les écrans d'après, avec des libellés d'exemple qui se ressemblent) :

- **Structure** : « cumule aussi » sous le poste, « retirer » rend le libellé aux « pas retenus » ; « Cumuler dans… »
  range un libellé pas retenu dans un poste. À « Reprendre de Halle et Sombreffe », un libellé qui ressemble à un seul
  poste lui est proposé (le message dit combien) ; s'il ressemble à deux postes, rien n'est proposé.
- **Un magasin** : sous le poste, ce qu'il additionne ce mois-là ; une ligne hors structure se rattache « Cette ligne »
  ou « Toujours ».
- **Réécrire** (pas dans la maquette, demandé par Sam) : « Réécrire les lignes dans TF Buddy » dans Structure, une fois
  la structure publiée et sans changement en attente — les 4 magasins, le mois en cours et les douze d'avant, magasin par
  magasin et mois par mois, arrêt au premier refus ; et, dans l'onglet d'un magasin, « Réécrire dans TF Buddy » pour le
  mois affiché, avec le nombre de lignes concernées. Chaque ligne prend le nom et le type de son poste ; montants et dates
  ne changent pas ; le libellé d'origine est remplacé, sans retour. Les lignes ne sont pas réunies : un poste peut garder
  plusieurs lignes à son nom.

Ce qui avait été proposé :

- **Qui décide de ce qui se ressemble** : à « Reprendre de Halle et Sombreffe », le cockpit propose (mêmes mots : « loyer
  magasin » → « Loyer » ; une courte liste de synonymes : bail → loyer, compta → comptable…) et Sam retire ce qui ne va
  pas. Rien ne se cumule sans être écrit dans la structure.
- **Les lignes de TF Buddy ne sont pas réécrites en masse** : cumuler est une règle de lecture (cockpit, dashboard du
  magasin, P&L). Une ligne ne prend le nom et le type du poste que lorsque son montant est saisi ou corrigé, comme
  aujourd'hui.
- **Le franchisé** ne voit toujours qu'un montant par poste : la somme.
- TF Buddy n'a pas de synonymes pour ses types de frais (ses « alias » sont des traductions par langue) : la liste
  « cumule aussi » reste dans la structure du cockpit, elle ne crée aucun type.
