# « ↻ Relire » relit tout l'Opérationnel

Demande de Sam du 05/12/2026 ; la conception : `docs/superpowers/specs/2026-12-05-relire-tout-design.md`.

- `planche.png` : ce qu'un clic relit, aujourd'hui et proposé. L'écran ne change pas (le même bouton).
- `avant.json`, `apres.json` : les appels notés (`mesurer.cjs`), sur l'arbre d'aujourd'hui puis avec `prototype.diff`.
- `autres-pages.cjs` : la page Tâches, rouverte après un clic. Aujourd'hui 0 lecture, proposé 7.
- `generer.cjs` : fabrique la planche à partir des deux mesures.

Le serveur est simulé : il répond `{}` à toute lecture. Les durées de garde viennent du code, pas d'une mesure en ligne.
