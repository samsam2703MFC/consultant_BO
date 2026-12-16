# La charte de communication du réseau — version de base (16/12/2026)

Demande de Sam (16/12/2026) : « pas d'arbitrage, faire seulement tourner le moteur IA pour voir si le ton et le message vont
contre le branding et la charte de communication du réseau (à créer dans Marketing : crée déjà la base avec ce que tu sais) ».

**Où elle vit.** Le Marketing du cockpit a déjà un moteur qui juge un post contre une charte : **Brand Guard**
(`marketing/src/brand_guard.php`, écran Paramètres › Brand Guard, table `mar_bg_regle`, `POST /marketing/brand-guard/checks`).
Sa charte d'aujourd'hui est une charte « de démonstration » de 18 règles (`bgCharteDemo`), « en attendant le vrai brand book ».
Cette base la remplace : mêmes champs (code, famille, libellé, description, gravité), même moteur, même règle de décision
(un bloquant ⇒ bloqué, un majeur ⇒ à corriger, sinon conforme). **Elle est en base depuis le 16/12/2026** (Sam : « Valider et
coder », maquette `panel/docs/maquettes/cm-message-cadre/`) : `bgCharte()` la pose dans une base vide ; une base qui porte
la démonstration passe une fois à la v1 (`bgCharteMonter`, réglage `brandGuardCharte` = `communication-v1`) — les règles
restées telles que la démonstration les avait posées sont reprises ou éteintes (`redac-hashtag`, `redac-ortho`,
`legal-*`, `redac-*`, `visuel-*`, `diffusion-*`), une règle réécrite dans Paramètres › Brand Guard est gardée telle quelle
(le journal la nomme), les règles nouvelles s'ajoutent. Elle se change ensuite règle par règle dans Paramètres › Brand
Guard (chaque changement fait une version ; un verdict garde la sienne). Le contrôle mécanique `hashtag-marque` de
`fbcontrole.php` est éteint par défaut, et « L'Atelier By » comme « L'Atelier by » y sont la marque.

**Ce que la charte juge, et ce qu'elle ne juge pas.** Elle juge le TON et le MESSAGE (la marque, la voix, ce qu'on promet,
la forme). Les FAITS (une promotion, un prix, une date, un créneau, un événement du réseau) ne sont pas jugés par l'IA : le
serveur les vérifie contre TF Buddy et le plan du réseau avant (« Ton message, vérifié »), et un texte qui cite un fait
hors des données est refusé sans appel au modèle.

**D'où vient chaque règle** : *BG* = déjà dans la charte de démonstration de Brand Guard (reprise, parfois précisée) ;
*CM* = déjà appliqué par le code du community manager ou des modèles de posts ; *DS* = le design system
(`docs/DESIGN_SYSTEM.md`, catalogue `ds-catalogue.js`) ; *Proposé* = ajouté ici, à confirmer.

## 1. La marque

| Code | Règle | Gravité | Source |
|---|---|---|---|
| `marque-nom` | La marque s'écrit « L'Atelier By » suivi de la ville de la boutique (« L'Atelier By Halle »). Ni « Atelier » seul, ni abréviation, ni tout en capitales dans le texte (le logo, lui, est en capitales). | majeur | BG, CM (modèles : « chez L'Atelier By {ville} ») |
| `marque-logo` | Le logo est l'officiel (ou celui du franchisé sur sa Page, dans la même case), jamais déformé, recoloré ni recadré, jamais sur un fond qui le rend illisible. | majeur | BG, DS |
| `marque-couleurs` | Les visuels créés n'utilisent que la palette : Ruby (bordeaux), Crème, Abricot, Noir, et les teintes du catalogue. Ni dégradé fluo, ni couleur saturée étrangère. | mineur | BG, DS |
| `marque-typo` | Titres en Vank, texte en Gotham (Medium, Light), mot manuscrit en Playwrite. Aucune autre police sur un visuel. | mineur | DS (Troop : `TR_DS_POLICES`) |
| `marque-tierce` | Aucune marque concurrente ni produit hors du catalogue du réseau mis en avant ; un logo de fournisseur seulement avec l'accord du siège. | bloquant | BG |

## 2. La voix

| Code | Règle | Gravité | Source |
|---|---|---|---|
| `voix-ton` | Artisanal, chaleureux, sobre. On donne envie par le produit (le four, le fait maison, le matin, la fête), jamais par la pression. Ni dénigrement, ni ironie sur les clients, ni polémique politique ou religieuse. | majeur | BG |
| `voix-vous` | On vouvoie le client : « vous » en français, « u » en néerlandais (« Commandez votre bûche », « Bestel nu uw bûche »). Jamais « tu », « je » ni « jij ». | majeur | CM (phrases du réseau, `SF_CM_PHRASES_DEFAUT`) ; Proposé comme règle |
| `voix-nous` | La boutique parle en « nous » (« notre four », « chez nous ») ; la marque n'est jamais « je ». | mineur | CM (« Tout frais de notre four ») ; Proposé |
| `voix-cri` | Pas de mot ni de phrase en capitales, pas de suite de « !!! » ou « ??? », un point d'exclamation par phrase au plus. | mineur | BG (`redac-majuscules`, contrôle mécanique `fbcontrole.php`) |
| `voix-superlatif` | Pas de superlatif absolu ni de comparaison : « le meilleur », « imbattable », « n° 1 », « le moins cher », « unique en Belgique ». La qualité se montre, elle ne se proclame pas. | majeur | BG |
| `voix-urgence` | Pas de fausse urgence : « dernière chance », « plus que quelques heures », « stock presque épuisé » seulement si c'est vrai (la fin d'une promotion de TF Buddy, la date limite d'une précommande). | majeur | Proposé |
| `voix-emoji` | Deux émojis au plus, à la fin d'une phrase, aucun dans un titre de visuel. | mineur | Proposé |
| `voix-langue` | Le texte est dans la langue de la Page de la boutique (Halle : néerlandais seul ; Wallonie : français) ; un texte bilingue seulement si la Page publie dans les deux. Orthographe et accents relus, ponctuation de la langue. | majeur | CM (langues des Pages, « Halle toujours tout en néerlandais ») ; BG (`redac-ortho`) |

## 3. Le message

| Code | Règle | Gravité | Source |
|---|---|---|---|
| `message-boutique` | Un post de Page boutique parle de SA boutique : ses produits, ses heures, son équipe, ses rendez-vous. Il ne relaie pas l'offre d'une autre boutique. Une offre du réseau se dit comme telle (« dans toutes nos boutiques »). | mineur | BG (`diffusion-ancrage`) |
| `message-un` | Un post, une idée : un produit, une offre ou un rendez-vous, et ce que le client doit faire (venir, précommander, goûter). Pas d'inventaire de la vitrine. | mineur | Proposé |
| `message-promesse` | Rien qu'on ne tient pas : « fait maison », « artisanal », « du jour » seulement pour ce qui l'est ; aucune allégation de santé, de régime ou d'origine (« sans gluten », « bio », « local », « sans additif ») qui n'est pas dans la fiche du produit de TF Buddy. | bloquant | Proposé |
| `message-evenement` | Un rendez-vous que le réseau ne prévoit pas (un événement dit par la boutique) se dit comme celui de la boutique (« chez nous, à Halle ») et ne se présente pas comme une action du réseau. | majeur | Proposé (la dégustation de la galette, 16/12/2026) |
| `message-concurrence` | On ne parle ni des concurrents ni de leurs prix, même sans les nommer (« moins cher qu'en grande surface »). | bloquant | Proposé |
| `message-sensible` | Pas de sujet qui divise ni d'actualité dramatique (accident, deuil, grève) pour vendre ; pas d'humour sur une religion, une origine, un handicap. | bloquant | BG (`redac-ton`, précisé) |

## 4. Les offres et les mentions

| Code | Règle | Gravité | Source |
|---|---|---|---|
| `offre-reseau` | Une promotion ou un menu ne vient que de TF Buddy ; jamais une remise, un prix barré ou un cadeau inventé ou arrondi. | bloquant | CM (« ne pas inventer de promotions », 11/12/2026) ; vérifié par le serveur avant l'IA |
| `offre-mention` | Une promotion porte la mention du réseau : sa période, ses jours et heures, les boutiques. Une promotion déjà commencée dit « jusqu'au … ». | bloquant | BG (`legal-promo`) ; CM (mention de TF Buddy) |
| `offre-prix` | Un prix est TTC, en euros, et dit ce qu'il couvre (la pièce, la part, le kilo). | majeur | BG (`legal-prix`) |
| `offre-alcool` | Pas de mise en avant d'alcool sans la mention du réseau ; aucun contenu qui vise des mineurs. | bloquant | BG (`legal-alcool`) |
| `offre-image` | Une personne reconnaissable (client, enfant, équipe) n'apparaît qu'avec son accord ; jamais une photo de client prise à son insu. | bloquant | BG (`legal-image`) |

## 5. La forme

| Code | Règle | Gravité | Source |
|---|---|---|---|
| `forme-photo` | Une photo réelle du produit ou de la boutique (webshop, médiathèque de TF Buddy, catalogue) : nette, éclairée. Ni banque d'images, ni image générée qui ne montre pas le vrai produit. | majeur | BG (`visuel-produit`, `visuel-stock`) ; CM |
| `forme-texte-image` | Le texte sur le visuel reste court : le titre (deux lignes réservées), la pastille, le bandeau, la mention. | mineur | BG (`visuel-texte`) ; feedback « photos à place fixe » |
| `forme-liens` | Ni lien, ni @, ni # dans le texte d'un post écrit par le community manager. | majeur | CM (`sfCmPhrase`, textes de Troop : « ni lien, ni @, ni # ») |
| `forme-longueur` | 700 caractères au plus ; la première phrase dit l'essentiel (elle est la seule lue avant « Voir plus »). | mineur | CM (textes de Troop, 700 caractères) ; Proposé pour la première phrase |
| `forme-heures` | Les heures, l'adresse et les dates citées sont celles de la fiche de la boutique. | majeur | BG (`diffusion-horaires`) ; vérifié par le serveur |

## Décidé (16/12/2026, Sam : « Valider et coder »)

1. **Les hashtags** : aucun (`forme-liens`) ; `redac-hashtag` est éteinte, `hashtag-marque` aussi.
2. **Le vouvoiement** (`voix-vous`, majeur) : partout, « vous » et « u ».
3. **Les gravités** : celles des tableaux ci-dessus ; elles se relisent dans Paramètres › Brand Guard.
4. **Un rendez-vous de la boutique** se dit « chez nous » (`message-evenement`).
