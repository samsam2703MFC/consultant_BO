# Le magasin sans Instagram (maquette, 17/12/2026)

Demande de Sam : « retire Instagram des autres modules du magasin, fais la maquette ». Elle suit sa règle « pas
d'Instagram et de pages marque dans les modules de shop » : l'éditeur « Créer un post › Trooper » l'applique déjà
(maquette `../editeur-unique-magasin/`, en ligne). Ici, ce sont les autres pages de l'espace boutique, et l'onglet du
dashboard. **Le siège garde Facebook et Instagram** : rien ne change dans le Marketing (Créer un post du siège, Grille
Instagram du réseau, messages).

**Rien n'est codé** : l'écran n'a pas changé. Il faut « Coder la maquette » pour le faire.

| Fichier | Écran |
|---|---|
| `1-menu-avant.png`, `1-menu-apres.png` | Le menu de l'espace : « Messages privés » et « Grille Instagram » partent. |
| `2-calendrier-avant.png`, `2-calendrier-apres.png` | Le calendrier : titre « Facebook », sans publications Instagram ni légende Instagram. |
| `3-moi-meme-avant.png`, `3-moi-meme-apres.png` | Créer un post › Moi-même, étape 5 : Facebook seul, plus d'onglet d'aperçu Instagram. |
| `4-propositions-avant.png`, `4-propositions-apres.png` | Créer un post › Ses propositions : « Partager un lien Facebook ». |
| `5-messages-avant.png`, `6-grille-avant.png` | Les deux pages qui partent entières. |
| `planche.png` | Tout, avant à gauche, après à droite. |

## Ce que fait l'après, module par module

- **Menu et onglet du dashboard.** « Grille Instagram » quitte le menu de l'espace (`EspaceFranchise.tsx`) et l'onglet
  « Grille Instagram » quitte Assistant IA › CM › Réseaux sociaux (`panel/public/dashboard/reseaux.js`).
- **Messages privés : la page part.** Elle ne lit que des messages Instagram (`messages.php` ne lit que les comptes
  `platform=instagram` : le compte du réseau, délégué au magasin). Sans Instagram, elle n'a plus rien à montrer. Les
  réponses aux messages Instagram restent au siège.
- **Calendrier.** Titre « Calendrier Meta · L'Atelier By Halle · Facebook ». Les publications lues chez Meta sont celles
  de la Page seulement (plus les `mig-` Instagram), la légende perd « Instagram (lu chez Meta) », le pied « Les
  publications de votre Page sont lues en direct chez Meta ». Le détail d'un post n'affiche plus « Facebook +
  Instagram » mais la Page.
- **Vues et abonnés** (pas de capture : le banc n'a pas de chiffres Meta). Le titre dit « sur Facebook » ; les courbes
  et les chiffres Instagram (« Touchés IG », « Nouveaux IG », la note « Instagram est commun à tout le réseau ») partent ;
  il reste la Page.
- **Créer un post › Moi-même.** Plus de case Instagram à l'étape 5, plus d'onglet d'aperçu Instagram, « Le post part
  dans le fil de votre Page ». Les stories restent : elles partent en story Facebook (`fb_story`).
- **Créer un post › Ses propositions.** « Partager un lien Facebook » (on y lisait aussi un post Instagram) ; la ligne
  « Instagram » de l'étape Quand part : le post va sur la Page.
- **Commentaires.** Seulement ceux de la Page Facebook (plus de « Instagram · … »).
- **Publicités et opérations.** Les pièces d'une opération montrent la Page seulement (plus de « Instagram du réseau »).
- **Formats du visuel.** Les aides de format parlent du fil Facebook seulement (`visuel.ts`).

## Côté serveur (au codage)

- Une session de magasin ne publie plus sur Instagram : `ig` forcé à faux pour un post créé par le magasin (comme
  l'éditeur le fait déjà), les routes `/franchise/instagram*` et les messages Instagram refusés (403) à une session de
  magasin.
- **Onglets ouverts** : un onglet du dashboard resté ouvert garde l'ancien écran. Un post envoyé avec `ig: true` est
  accepté et publié sur la Page seulement (pas d'erreur) ; la grille et les messages répondent « retirés de l'espace
  boutique » au lieu d'une page cassée. À dire à la mise en ligne.

## Choix à corriger

- **Les posts du réseau dans le calendrier du magasin** : le siège publie aussi sur le compte Instagram du magasin
  (Créer un post du siège). Je propose que le calendrier du magasin ne le montre pas (« sur votre Page ») ; on peut
  préférer garder une ligne « le réseau le publie aussi sur Instagram ».
- **Messages privés** : je retire la page. On pourrait plus tard y lire les messages Messenger de la Page Facebook
  (ce n'est pas fait aujourd'hui).

## À savoir

- Le banc `banc/router.php` reprend celui de `../editeur-unique-magasin/` (session du gérant de Halle, base `*_test`
  seulement) et marque la Page et le compte Instagram de Halle reliés, pour que l'« avant » montre tout. L'« après »
  est le même écran où seuls les retraits sont faits dans la page (`capturer.cjs`, qui vérifie qu'il ne reste aucun
  « Instagram »). `python3 planche.py` refait la planche.

## Codé (17/12/2026, « Coder la maquette »)

- **Espace boutique** : plus d'Instagram ni de messages privés dans le calendrier, Créer un post, Trooper (lien
  Facebook seulement), les commentaires, les opérations et l'aide ; les pages Grille Instagram et Messages sont
  retirées. Le dashboard (Réseaux sociaux) et l'assistant du magasin perdent aussi ces onglets.
- **Serveur** : un magasin publie sur sa Page Facebook seulement ; `/franchise/instagram*` et `/franchise/messages*`
  répondent 403 « … Rechargez la page. ». Les messages privés ne sont plus envoyés aux magasins : ils restent au
  réseau, dans l'application Instagram et la boîte de la Page.
- **Le siège** garde Instagram (ses posts, sur le compte de chaque magasin) : voir `../siege-instagram-modeles/`.
- **Onglets restés ouverts** : un `ig: true` envoyé par un ancien écran est accepté (Facebook seulement) ; la grille et
  les messages répondent « Rechargez la page » ; un ancien lien du dashboard vers eux ouvre le calendrier.
