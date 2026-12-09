# Photos guides des tâches — design (court)

Validé par Sam le 09/12/2026 (maquette `consultant/docs/maquettes/photos-guides-taches/`, « ok validé, sans les
magasins pour l'instant »).

## Intention

Pour chaque tâche contrôlée en photo, le consultant pose une ou plusieurs photos, chacune avec un ou plusieurs textes
(nombre illimité, un bouton « + »), pour dire ce que la photo du magasin doit montrer. Aujourd'hui seules les photos de
comptoir ont une référence (planogramme, photos d'exemple, consigne du rayon) ; une tâche comme « Photo des bons de
commande » n'a rien, et l'écran dit « à reprendre dans sa checklist ».

- **Objectifs** : l'IA note mieux les tâches hors comptoir ; le consultant a l'attendu sous les yeux en notant.
- **Hors périmètre** : les magasins ne voient rien (l'équipe photographie dans l'application TF Buddy) ; l'analyse
  (`POST /ia/analyser`) n'est pas changée.
- **À éviter** : une limite visible au nombre de photos ou de textes ; des badges ; casser l'existant des rayons.

## Approches

1. **Un bloc dans l'assistant d'entraînement, par sujet** (retenu, maquette validée) : le sujet est celui de
   l'analyse (clé du rayon, ou `tache:<nom>`), donc une photo de comptoir et ses variantes (matin, après-midi)
   partagent les guides de leur rayon.
2. Un champ dans la fiche de la tâche au panel (TF Buddy) : le panel n'a pas de place pour des photos de référence,
   et la tâche se recrée par checklist ; écarté.
3. Des guides par checklist : trop large, deux tâches d'une même checklist n'attendent pas la même photo ; écarté.

## Ce qui est décidé

- **Données** : table `con_cq_guide` (`id`, `sujet` VARCHAR(200), `photo` chemin sous `public/` ou NULL, `textes`
  JSON, `ordre`, `par`, `le`). Un guide peut n'avoir que des textes (le bouton « Reprendre comme texte de la tâche »
  en crée un). Photos sous `uploads/rayons/guides/`, par `psImage` (JPEG, PNG, WebP, 6 Mo), réduites au navigateur
  comme le planogramme (`rvReduire`). Un texte : 1 000 caractères au plus ; un texte vide est écarté.
- **Routes** (cockpit, siège) : `GET /ia/guides` (tous les guides, par sujet) ; `POST /ia/guides`
  `{sujet, data?, textes?}` crée ; `PUT /ia/guides/{id}` `{textes?, data?}` modifie ; `DELETE /ia/guides/{id}` retire
  (et efface la photo). Journal « Assistant de notation ».
- **Écran** (Entraînement de l'IA, carte de l'assistant) : le bloc « Ce que la photo doit montrer » sous les
  sélecteurs, pour le sujet choisi : une vignette par guide (✕ retire), ses textes (enregistrés en quittant le champ,
  ✕ retire), « + » sous chaque guide ajoute un texte, la case « + » en pointillé dépose une nouvelle photo. Sur une
  tâche hors rayon, « Reprendre comme texte de la tâche » remplace la phrase « à reprendre dans sa checklist ».
- **Liste des sujets** : en plus des tâches déjà évaluées, les tâches du panel qui exigent une photo
  (`iaTachesConnues`, `photo` vrai) et qui ne sont pas des photos de comptoir, avec « 0 photo évaluée » : chaque tâche
  peut recevoir ses guides avant la première évaluation. L'analyse reste refusée sous 3 photos, comme aujourd'hui.
- **L'IA** (`ep_ia_note` → `Anthropic::noterPhoto`) : tous les textes des guides du sujet entrent dans « Ce que le
  réseau attend », après la consigne du rayon ; les 6 premières photos de guide (`IA_GUIDES_ENVOYES`) sont envoyées en
  références, chacune annoncée avec ses textes, après le planogramme et les exemples, et aussi quand le produit a une
  fiche technique. Le plafond de références de `noterPhoto` passe de 3 à 3 + 6.
- **Volet de notation** : `GET /pwa/tasks/detail` rend `guides` ; le volet les montre (photo et textes) à côté de la
  photo du magasin, sous les photos d'exemple.
- **Tests** : `consultant/bin/tests_ia_guides.php` (création, textes, photo, retrait, sujet inconnu, ce que reçoit
  l'IA) ; `tests_ia_assistant.php` et les deux tests bloquants de la CI restent verts.

## Laissé au constructeur

L'ordre exact des guides (ordre de création), le texte des notifications, le style du bloc dans le volet (le même que
les photos d'exemple).
