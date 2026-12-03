# Les campagnes à un seul endroit — point 9 de l'audit des doublons du 03/12/2026

**Statut : codé** (03/12/2026). Sam : « Maquettes puis code », « fais tout ». Audit : `panel/docs/audit-doublons-2026-12-03.md`.

## Le doublon

Mon marketing avait deux onglets pour les campagnes :

- **Mon marketing** : la note des campagnes en cours du réseau (l'application Marketing, par son API), le calendrier de
  l'année ;
- **Campagnes locales** : la liste des campagnes de TF Buddy (module 10), où les campagnes du réseau reviennent en lecture
  à côté de celles du magasin.

Deux endroits pour la même question, « quelles campagnes pour mon magasin ? ».

## Décision (la plus simple qui supprime le double emploi)

1. **Une page** : Mon marketing montre le calendrier, les campagnes en cours du réseau avec leur note, puis, dessous,
   **les campagnes locales** de TF Buddy (la même liste, ses filtres, sa fiche, son assistant). La source est dite en gris :
   « lues dans TF Buddy ».
2. **Pas de répétition** : une campagne du réseau de TF Buddy que l'application Marketing décrit déjà (même nom, sans
   casse ni accent ; en cours ou dans le calendrier de l'année) n'est pas répétée dans la liste du dessous ; les nombres par
   statut suivent (`DashMarketing.connue`, option `reseauConnu` de `campagnes.js`).
3. **L'onglet « Campagnes locales » est retiré** ; l'ancienne adresse (`?mk=campagnes`, ou un lien de l'Assistant vers cet
   onglet) ouvre la même page, sur les campagnes locales.
4. **Les filtres de sécurité gardés, et renforcés au serveur** :
   - la liste des campagnes ne garde que celles du réseau et celles du magasin : une campagne d'une autre boutique ne sort
     plus (`ep_campagnes_liste`) ;
   - `/shops/{s}/marketing-materials` ne fait que `checkAuth` (aucun contrôle de boutique) : un support qui désigne ses
     boutiques et pas celle-ci est écarté (`cpgSupportDuMagasin` : `id_shop`, ou `shops[].id`, rien d'autre de la fiche des
     boutiques n'est lu) ; la liste blanche des champs reste ;
   - le CRM des campagnes reste retiré (la case des leads cachée, la génération non reprise).

Tout passe par l'API de TF Buddy, rien n'est gardé au cockpit.

## Captures

`capturer.cjs avant|apres` (avant : `dashboard.js`, `marketing.js` et `campagnes.js` du commit 2b14d10). Le Marketing et
le reste du dashboard sont lus en production, en lecture seule ; les campagnes et le compte du magasin sur le banc
(`campagnes_sim.php`, **FICTIF** ; `/banc/campagnes-raz` d'abord).

| Capture | Ce qu'elle montre |
|---|---|
| `avant-1-mon-marketing` | les deux onglets « Mon marketing · Campagnes locales » |
| `avant-2-campagnes-du-reseau` | la note des campagnes en cours, seule |
| `avant-3-campagnes-locales` | l'autre onglet : la liste de TF Buddy, les campagnes du réseau répétées en lecture |
| `apres-1-mon-marketing` | plus d'onglet : une page |
| `apres-2-campagnes-du-reseau` | les campagnes en cours du réseau, puis « Les campagnes locales », « lues dans TF Buddy » |
| `apres-3-campagnes-locales` | la liste de TF Buddy sous celles du réseau, le pied « lu à · relire » de la page en dessous |
| `apres-4-ancienne-adresse` | `?mk=campagnes` : la même page, sur les campagnes locales |
| `apres-5-sans-compte` | sans le compte du magasin : les campagnes du réseau, et « connecter » pour les locales |

En production, l'application Marketing n'a pas de campagne en cours le jour des captures : aucune campagne de TF Buddy
n'y est écartée comme répétée (la règle est la même quand il y en a).

Tests : `php panel/bin/tests_campagnes.php` (un support pour ce magasin, du réseau, d'autres boutiques ; la liste sans la
campagne d'une autre boutique, comptée par statut).
