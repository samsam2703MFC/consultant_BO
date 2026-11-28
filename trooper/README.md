# Trooper (« Troop ») — l'assistant vocal du PDG

Une page mobile : on parle à Troop, il répond à voix haute. Il est relié aux
dépôts GitHub et aux API de l'entreprise, range tout ce que le PDG sait
(idées, décisions, savoir-faire, personnes, risques), documente les classes,
lance des audits avec des sous-agents, et sert d'outil de passation pour le
futur repreneur. Son caractère et ses algorithmes sont une table que le PDG
affine (chaque changement est une version, réversible).

Design : le design system de L'Atelier By pour l'interface (Ruby Red #8D1D2C,
Beige #EAE4DC, Abricot ; Gotham pour le texte, Vank pour les titres — polices
dans `public/trooper/fonts/`), et le robot des planches du paquet de design
(`public/trooper/trooper-robot.js` et `public/trooper/motions.css`, tels quels). L'humeur de Troop
colore le halo derrière lui. Captures : `docs/makiety-trooper/vraie-page/`.

## En ligne (consultant_BO)

`https://185.180.206.46/trooper/` — livré avec le cockpit (`shared/bin/deploy.sh` : alias `/trooper/`, dossier privé
`/var/lib/consulant_bo/prive/trooper`). Connexion : le mot de passe du siège du cockpit. Sur le téléphone : « Ajouter
à l'écran d'accueil ». Le micro demande https.

La clé Claude : celle du cockpit (Paramètres › Connecteurs), sinon la clé commune `anthropic_api_key` d'`erp_cles`,
sinon `ANTHROPIC_API_KEY`. Sur WSB (même code, `projets/trooper/`) : `wsm projet trooper`.

## Les clés

- **Claude** : la clé qui existe déjà. Troop la cherche dans cet ordre : celle
  collée dans sa roue, `config.php` du projet, `ANTHROPIC_API_KEY` /
  `WSM_ANTHROPIC_API_KEY`, puis **la console WSB** (le siège d'abord, puis
  chaque boutique), lue par la même fonction que les traductions
  (`wsm_tr_key`). Elle ne va jamais vers le téléphone.
- **GitHub** : un jeton par compte (samsam2703MFC, ThaiZu), à coller dans la
  roue → Dépôts et API. Lecture des dépôts ; l'écriture ne sert qu'aux pull
  requests que le PDG confirme à l'écran.
- **API de l'entreprise** : le registre est rempli par la synchronisation
  (hôtes trouvés dans le code, noms des variables de clés) et par les audits.
  Troop n'appelle une API (en GET seulement) que si le PDG l'a permis et a
  collé une clé de lecture pour elle.

## Le moteur

- API Messages en flux, version `2026-10-21`, appel HTTP direct comme les
  autres appels Claude de WSB (`lib/claude.php`).
- **Toujours le plus puissant** : `GET /v1/models` une fois par jour, le plus
  haut de gamme (Fable > Mythos > Opus > Sonnet > Haiku, puis la version) ;
  aujourd'hui `claude-fable-5-2`, `claude-opus-5-5` en relais.
- **Effort extra** (`xhigh`), verrouillé ; réflexion adaptative avec les
  notes de progrès entre les outils ; relais côté serveur si le modèle refuse
  (`fallbacks: "default"`).
- Historique en ajout seulement : le prompt système d'une conversation est
  figé ; le contexte du moment et les changements de caractère arrivent en
  message « system » ajouté. Une conversation par jour.
- Sous-agents : chacun dans son processus PHP (`worker.php`), 6 au plus en
  même temps ; un processus mort est relancé (3 essais).

## Fichiers

```
public/trooper/index.html, app.js, app.css   la page (onglets Trooper · Questions · Mémoire, la roue)
public/trooper/voix.js                       voix (synthèse, bouche synchronisée, bips) et oreille (reconnaissance)
public/trooper/trooper-robot.js, motions.css le robot du design (106 humeurs, visèmes, accent street)
public/trooper/api/*.php                     parler (flux), etat, questions, reglages, caractere, memoire, depots, dossier
src/*.php                          base, schéma, caractère, Claude, dépôts, outils, boucle, missions
bin/worker.php                     un sous-agent (ligne de commande)
tests/e2e_trooper.php              le test de bout en bout (faux serveur Claude, SQLite, vrais processus)
```

## Vérifier

```bash
php trooper/tests/e2e_trooper.php
```
