# Maquette — « Créer un post » commence toujours par l'agent Trooper (04/12/2026)

**Statut : validé et codé le 04/12/2026** (Sam : « fais-le et push online ») : `src/views/franchise/PublierView.tsx`, `AssistantCM.tsx`, `TrooperPost.tsx`.

Demande de Sam, le 04/12/2026 : « pourquoi mon chat avec le community manager a disparu, et la demande de nombre de posts et
le calendrier ? », puis « créer un post doit toujours commencer par un agent Trooper ».

| Écran | Ce qu'il montre |
| --- | --- |
| `1-avant.png` | **En ligne**, le 04/12/2026 à 21:07, chez Halle : « Créer un post » s'ouvre sur « Avec Trooper » (ses propositions de la semaine). Le chat (combien de posts, quels jours, le community manager à droite) est derrière l'onglet « Planifier la semaine ». |
| `2-apres.png` | **Maquette** : « Créer un post » s'ouvre sur l'agent Trooper, le chat. Les onglets deviennent **Trooper** (le chat, ouvert d'office) · **Ses propositions** (l'ancien « Avec Trooper ») · **Moi-même**. Le panneau de droite s'appelle « Trooper · community manager ». |
| `planche.png` | Avant / après côte à côte. |

Tout est l'écran en ligne, capturé tel quel ; l'après ne change que l'onglet ouvert, l'ordre et le nom des onglets, et le nom du
panneau. Rien n'a été programmé ni envoyé à l'agent (`POST /franchise/posts` et `/franchise/assistant/*` bloqués).

« Toujours » : avant, une adresse qui demande un modèle, une promotion ou un jour (le « + » d'un jour du calendrier, « Refaire
avec ce modèle ») ouvrait « Moi-même ». Codé : elle ouvre aussi l'agent, le jour demandé déjà coché (s'il est ouvert et que la
semaine a une place), l'idée écrite pour un modèle (« Comme le post « … » ») ou une promotion ; « Moi-même » garde la saisie demandée.

Régénérer : `node docs/maquettes/trooper-agent-d-abord/generer.cjs`.
