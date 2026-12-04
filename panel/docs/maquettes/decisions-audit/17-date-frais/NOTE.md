# 17 · La date d'un frais, bornée à décembre de l'année prochaine (part 7, C4)

**Fait le 04/12/2026 : option A, la borne gardée et la date limite dite** (`panel/src/frais.php:668-678`). Capture : `code.png`.

**Question** : modifier un frais refuse une date après le 31/12 de l'année prochaine (`phMoisMax`, `frais.php:38`). Faut-il
lever la borne, comme le panel ?

**Panel TF Buddy** (`views/shop/costs.twig`) : la date d'un frais est un `<input type="date">` sans borne ; TF Buddy n'en met
pas non plus. La période se choisit par un `<input type="month">`.
**Le dashboard** : la date doit tomber entre le 01/01/2020 et le 31/12 de l'année prochaine. Les mois se lisent dans les mêmes
bornes (`phMoisDemande`), et « Ajouter un frais » ne propose que l'année en cours et la suivante. Le champ a déjà
`max=` (`frais.js:33`).

**Options** :
- A : garder la borne, et que le refus dise la date limite (« au plus tard le 31/12/2027 »).
- B : la lever, comme le panel. Il faudrait aussi élargir la lecture des mois et les années d'« Ajouter un frais ».

**Recommandation : A.** Un frais daté de 2028 est presque toujours une faute de frappe (15/01/2028 pour 15/01/2027). Levée, la
borne laisserait partir la ligne vers un mois que le dashboard ne lit pas.

**Code** : `wr_exploitation_frais_modifier` sépare deux refus (422, rien ne part) :
- une date illisible ou avant 2020 : « un jour valide, du 01/01/2020 au 31/12/2027 » ;
- une date trop lointaine : « au plus tard le 31/12/2027. Un frais se saisit jusqu'à décembre de l'année prochaine ».
Le 31/12/2027 passe. Tests : `tests_frais.php:147-153` (61 ok).
**Incertain** : rien. Un frais posé plus loin directement au panel reste illisible au dashboard, comme avant.
