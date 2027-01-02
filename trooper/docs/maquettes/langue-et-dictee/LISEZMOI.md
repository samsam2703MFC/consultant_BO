# Maquette — Le drapeau de la langue et la dictée de Troop (PWA `/trooper/`)

02/01/2027, Sam : « fixe le /trooper agent général celui du pwa, car la nouvelle version de claude transcrit bcp mieux
que celle que j'ai sur trooper […] fix it et met le choix de la langue au-dessus (drop flag) french polish and english ».

## Les captures

| Fichier | Ce que c'est |
|---|---|
| `1-ecran-avant.png` | La vraie page de Troop aujourd'hui (en-tête : le logo et l'état, rien d'autre). |
| `2-ecran-apres.png` | La même page avec le **drapeau** posé dans l'en-tête, à gauche de l'état. |
| `3-menu-apres.png` | Le menu ouvert : 🇫🇷 Français · 🇵🇱 Polski · 🇬🇧 English. |
| `4-ecran-polonais.png` | La langue choisie : le drapeau, la phrase du micro et la saisie suivent. |
| `5-dictee.png` | Ce que le micro rend **aujourd'hui** (mesuré contre le vrai Scribe) et ce qu'il rendrait. |
| `6-reel-fr.png` … `10-reel-cadre.png` | **Le code livré**, dans un vrai navigateur : le drapeau, son menu, le polonais, la carte Dictée des Réglages, le mode cadre. |

`code.cjs` refait les maquettes (`1-` à `5-`) : `node trooper/docs/maquettes/langue-et-dictee/code.cjs` (SQLite, aucune
API jointe, vraie page ; le drapeau y était posé dans le DOM, rien n'était codé).
`verif.cjs` refait les captures du code livré et VÉRIFIE la page (17 points : la langue gardée dans le téléphone, les
appels de l'API en `?l=`, les mots de l'écran, les deux interrupteurs des Réglages, la pilule dans la colonne du mode
cadre) : `node trooper/docs/maquettes/langue-et-dictee/verif.cjs`.

## Ce qui ne va pas aujourd'hui (vérifié, pas supposé)

1. **La langue est écrite en dur.** `tr_el_transcrire` (`src/voix.php`) envoie `language_code = fra` à Scribe quoi qu'il
   arrive, et la dictée du navigateur part en `fr-FR` (réglage `langue`, jamais changeable depuis la page).
2. **Une panne de Scribe condamne la séance.** Une seule erreur pose `S.scribeEnPanne` dans `app.js` et toute la séance
   bascule sur la dictée du téléphone — la moins bonne, et en français.
3. **Le texte part brut.** Scribe transcrit bien (essais du 02/01/2027 contre le vrai Scribe : les noms de la maison
   passent, le polonais et l'anglais passent même avec `fra`), mais il rend la parole telle quelle : « euh », « sept
   euros nonante », pas de point final, pluriels entendus de travers. C'est là qu'est l'écart avec la dictée de l'appli
   Claude, qui **relit** ce qu'elle a entendu.
4. **Troop répond toujours en français**, même à une question posée en polonais ou en anglais.

À noter : l'API de Claude **ne prend pas l'audio** (texte, images et PDF seulement). « Transcrire avec Claude » ne peut
donc pas remplacer Scribe ; ce qui se rapproche de la dictée de l'appli Claude, c'est Scribe **puis** une relecture par
Claude.

## Ce qui est proposé

### 1. Le drapeau, en haut (`2-` et `3-`)

Une pilule `🇫🇷 FR ▾` dans l'en-tête, à gauche de l'état ; au clic, trois lignes. Gardé dans le réglage `langue`
(`fr-FR`, `pl-PL`, `en-GB`), donc par personne connectée et retrouvé d'une séance à l'autre. Même pilule en mode cadre
(`?cadre=cockpit`) et dans les Réglages de Troop.

### 2. Ce que le drapeau commande

| Ce qui suit la langue | Comment |
|---|---|
| La dictée Scribe | `language_code` = `fra` / `pol` / `eng` au lieu de `fra` en dur |
| La dictée du téléphone (secours) | `r.lang` = `fr-FR` / `pl-PL` / `en-GB` |
| La voix d'ElevenLabs | le modèle `eleven_flash_v2_5` est multilingue ; la voix (Siba) ne change pas |
| **La réponse de Troop** | une ligne du contexte : « réponds en polonais » (Sam : « Tout, réponse comprise ») |
| Les mots de l'écran | la phrase du micro, la saisie, les onglets |

Les mots de la maison (magasins, franchisés, produits, fournisseurs) restent envoyés à Scribe dans les trois langues :
ce sont des noms propres.

### 3. La relecture, pour que la dictée vaille celle de Claude (`5-`)

Après Scribe, une relecture par **Claude Haiku 5.5** : ponctuation, hésitations retirées, nombres et montants en
chiffres, noms de la maison, dans la langue du drapeau. Jamais le sens, jamais une réponse à la place du texte ;
1 seconde au plus, sinon le texte brut part tel quel ; ≈ 0,0002 € la dictée (hors du plafond du jour serait discutable :
proposé **dans** le plafond, comme le reste). Coupable dans Réglages de Troop → Dictée.

### 4. La panne de Scribe ne dure plus

`S.scribeEnPanne` ne vaut plus que pour la dictée qui a échoué : la suivante réessaie Scribe.

## Ce qui n'est pas touché

Le back office (`/trooper/admin/`), les agents des magasins (`api/boutique.php`), le Formateur, les rapports : tout
reste en français. Ce chantier ne concerne que l'agent général de la PWA.

## Mesures du 02/01/2027 (contre le vrai Scribe, clé du proxy)

- Français, qualité téléphone (8 kHz, 24 kbit/s), avec les mots de la maison → tout le texte de `5-dictee.png`,
  « Halle », « Bruyerre », « frangipane », « Corbais » justes.
- Sans les mots de la maison → « de **Al** » pour Halle, « chez **Bruyère** » : la liste des mots sert, elle reste.
- Polonais et anglais avec `language_code = fra` → transcrits justes quand même (Scribe v2 ne s'y laisse pas enfermer).
- La relecture par Claude n'a **pas** pu être essayée depuis cette session (aucune clé Anthropic ici) : le texte de
  droite dans `5-dictee.png` est écrit à la main, c'est ce qui est attendu d'elle.

## Ce que Sam a validé, et ce qui est codé (02/01/2027)

- Le drapeau commande **tout, réponse comprise** : dictée Scribe, dictée du téléphone, voix, mots de l'écran, et Troop
  répond dans la langue choisie.
- La relecture par Claude : **oui, par défaut** (coupable dans Réglages de Troop → Dictée).
- Puis Sam : « rends-le le plus fluide possible », « même fluidité que lorsque je dicte à Claude Code » → le **texte en
  direct** : les mots s'écrivent pendant qu'il parle (dictée du téléphone, en parallèle de l'enregistrement), et le
  texte de Scribe les remplace à la fin. Si Scribe tombe, la phrase entendue en direct part quand même.

Tout est codé et en place : `src/base.php` (`TR_LANGUES`, `tr_langue*`, les réglages `ecoute.relecture`, `ecoute.direct`),
`src/voix.php` (Scribe et le TTS dans la langue ; `tr_dictee_relire`), `src/agent.php` (la consigne de langue dans le
contexte), `src/caractere.php` (le salut traduit), `api/_amorce.php`, `api/ecoute.php`, `api/voix.php`,
`api/reglages.php`, `index.html`, `app.css`, `app.js`, `voix.js`. Voir `trooper/CLAUDE.md`.

La relecture par Claude n'a toujours pas pu être essayée contre la vraie API depuis cette session (aucune clé Anthropic
ici) : elle est écrite avec son garde-fou (longueur entre 0,5× et 1,4× du brut, sinon le brut part tel quel) et son
budget (refusée au-delà de 70 % du plafond du jour).
