# Maquette — « Mes chiffres », la bibliothèque des chiffres du franchisé (04/12/2026)

Demandes de Sam, le 04/12/2026 : « fais lire les chiffres dans l'API TF Buddy » (le Carrousel bilan du Studio visuel)
et « mettre les chiffres dispo dans une bibliothèque où le franchisé accède (fais une maquette screenshot) ».

**Première idée, écartée le 04/12/2026** (Sam : « non, ça doit être dans le marketing, sous la forme d'une chat box ou
list box où il demande le volume, ou d'un assistant qui lui demande s'il veut la moyenne, le max… quelle combinaison il
veut ? (faire plusieurs mock-ups) ensuite on décide ») : une page à part, « Mes chiffres ».

| Écran | Idée |
| --- | --- |
| `1-avant-apres.png` | Le menu de l'espace boutique : une entrée **Mes chiffres** sous « Créer un post ». Dans le dashboard magasin du cockpit (mode intégré), c'est un onglet de plus. |
| `2-mes-chiffres.png` | La page : la période (depuis l'ouverture, l'année, le mois, 30 jours, des dates), la langue des phrases (celle de la boutique), **L'essentiel** (passages en caisse, produits vendus, produits par passage, chacun avec sa phrase prête), **Les plus vendus** (top 10, par rayon), **Les duels** (les deux premiers d'un rayon et leur écart). « Copier » copie la phrase, « Créer un post » ouvre l'éditeur avec la phrase dans le texte. |

**Les trois variantes, à décider** : le chiffre se demande dans « Créer un post » du franchisé, à l'étape « Texte & lien »,
et la phrase choisie va dans « Votre phrase » (ou sur le visuel).

| Écran | Variante |
| --- | --- |
| `3-a-conversation.png` | **A — une conversation** : il écrit sa question (« Combien de croissants en novembre ? »), l'assistant répond par le chiffre et deux phrases, puis propose la suite (moyenne, comparaison, autre produit). L'IA du module (`redaction.php`) ne fait que comprendre la question ; le serveur calcule le chiffre dans l'API TF Buddy. |
| `4-b-listes.png` | **B — des listes** : une phrase à trous, « [Le total] de [Croissant] sur [Octobre 2026] comparé à [Septembre 2026] » ; la première liste ouverte montre les mesures : total, passages en caisse, moyennes (jour, mois, jour de la semaine), meilleur jour, meilleur mois, jour le plus calme, classement, écart entre deux produits. |
| `5-c-assistant.png` | **C — un assistant** : trois questions (sur quoi ? quels chiffres, plusieurs cochés à la fois ? quelle période ?), le tableau des chiffres et une phrase qui les combine (« 1.793 croissants, gemiddeld 60 per dag, record 131 op zondag 22 november »). |

**Le chiffre sur le visuel** (Sam, 04/12/2026 : « ça doit sûrement se mettre visuellement comme le design system des posts
le permet ») :

| Écran | Idée |
| --- | --- |
| `6-visuel.png` | « Créer un post » › Visuel : le chiffre choisi à l'étape d'avant, puis sa mise en page. Deux familles : les **gabarits chiffre du design system** (§14 : Grand chiffre, Question et chiffre, Classement), où le chiffre est l'image ; et **le visuel du modèle** (Épuré, Ruby, Plein cadre), où la photo reste et le chiffre prend les textes (titre, phrase, encadré de l'offre). |
| `7-planche.png` | Les six rendus côte à côte. |

Les images de `rendus/` sont dessinées par les vrais moteurs, pas par la maquette : `VisuelPost` (le visuel des posts
franchisés) et `Montages.bilan` (les gabarits du carrousel, une diapositive seule : sans compteur depuis le 04/12/2026), avec les
chiffres de novembre de Halle (croissant 1.793, moyenne 60 par jour, record 131 le dimanche 22/11 ; chocoladekoek 1.557 ;
overgoten chocoladekoek 1.234) et les photos de `docs/design-system/carrousel-bilan/assets/photos/`. La photo de la boutique
(480 × 640) sort floue : à remplacer par l'original.

**Les chiffres** sont ceux de Halle, lus dans l'API TF Buddy le 04/12/2026 par des GET en lecture seule (`chiffres.json`) :
`/shops/4/statistics/sales/kpis` (tickets, produits, produits par ticket) et `/shops/4/statistics/sales/product-category-groups`
(pièces par produit, rayon, catégorie), noms néerlandais et photos par `/shops/4/products/available?lang_code=nl`. Premier ticket :
le 20/02/2026. Rien n'est inventé ; rien n'est codé.

Pour les variantes : par mois (février à décembre) et par jour de novembre, les mêmes routes, une période par appel. Le
meilleur jour et le jour le plus calme demandent une lecture jour par jour (30 appels pour un mois, environ 290 depuis
l'ouverture) : le serveur la gardera en cache, un jour passé ne change plus. Le 30/11 n'a qu'un ticket : un jour presque
vide compte dans la moyenne par jour tant qu'on ne décide pas d'un seuil.

**Ce que la page ne montre pas** : le chiffre d'affaires et le panier moyen (ils ne se publient pas ; ils restent dans le suivi de
la boutique). Le franchisé ne voit que sa boutique : le serveur la lit dans la session, pas dans l'adresse.

**À trancher dans le code** : un duel n'oppose que des noms de produits (pas « 1/4 of 1/2? », les portions des tartes) ; les
nombres suivent la langue (« 16.513 » en néerlandais, « 16 513 » en français).

`node generer.cjs` (`SEUL=2-mes-chiffres` pour un écran) ; les rendus se refont depuis une page locale qui importe les deux moteurs (Vite).
