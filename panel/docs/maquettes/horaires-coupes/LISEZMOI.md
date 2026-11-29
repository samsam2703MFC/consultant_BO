# Les horaires coupés dans l'assistant de la semaine (maquette, 29/11/2026)

Demande de Sam : « rajoute aussi les horaires coupés », puis « libre pour les franchisés ». En attente de validation.

| Fichier | Ce que c'est |
|---|---|
| `options-avant.png` | Mon équipe › Options telles qu'elles sont |
| `options-apres.png` | une option « Horaires coupés », éteinte par défaut, que chaque franchisé allume et règle lui-même : chaque partie au moins 3 h, coupure au moins 1 h, amplitude au plus 12 h (valeurs de départ proposées) |
| `etape3-avant.png` | l'étape « Le chiffre » de l'assistant telle qu'elle est (avec le CA N-1 +6 %) |
| `etape3-apres.png` | une proposition « horaire coupé » : la personne garde son début et sa fin, la coupure couvre un temps mort habituel, la section reste tenue ; deux services au panel |

**Comment elles sont faites.** Le vrai dashboard, site assemblé servi en local, avec la fausse API des vidéos
(`panel/tools/videos/mock.js`, « Magasin démo », prénoms inventés) ; l'option et la proposition sont posées par-dessus.
