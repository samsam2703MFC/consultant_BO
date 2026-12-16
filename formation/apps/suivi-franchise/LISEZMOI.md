# Applications du Suivi franchisé (franchisé et formateurs)

Sources recopiées TELLES QUELLES du CRM (`atelier-espace-candidat/app/crm/web` : `src/app/`, `src/formation/`,
`public/app/`, `public/formation/`, `app/index.html`, `formation/index.html`, polices Gotham Light et Medium,
`tsconfig.json`). Seuls changements : les commentaires d'en-tête qui nommaient un fichier PHP du CRM.

Le résultat construit est COMMITÉ dans `formation/public/suivi-franchise/{app,formation,apps-assets}/`
(servi par l'alias `/suivi-franchise/`). Les icônes sont dans `formation/public/suivi-franchise/img/`.

- Reconstruire : `./construire.sh` (npm ci si besoin, tsc, vite, puis remplace seulement ces trois dossiers).
- Contrôler : `./verifier.sh` (construit à part et compare au commité ; sort ≠ 0 s'il diffère).
