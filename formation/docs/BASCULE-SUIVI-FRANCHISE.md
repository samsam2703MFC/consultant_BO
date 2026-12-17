# Bascule du Suivi franchisé : du CRM au cockpit (plan 4)

Ce document dit, point par point, comment faire passer le suivi des dossiers signés du CRM au Suivi franchisé du
cockpit, comment le vérifier et comment revenir en arrière. Chaque point donne sa commande et ce qu'elle doit
répondre. Rien ici n'est automatique : chaque étape se fait à la main, après l'accord de Sam.

Deux réglages, et seulement deux, commandent la bascule :

- au cockpit, `sf.actif` (`ceo_app_setting`) : le Suivi franchisé en service — les deux applications répondent, les
  rappels partent du cockpit, le passage de relais est accepté ;
- au CRM, `sf_apps_cockpit` (`crm_settings`) : le CRM relaie `/crm/api/app/*` et `/crm/api/formation-app/*` au cockpit,
  ne fait plus ses passes du countdown et des guides, envoie les dossiers signés au cockpit et s'arrête à l'étape
  « Signature ».

**Ordre d'allumage** : reprise rejouée au cockpit, puis `sf.actif` = 1, puis la bascule au CRM. **Retour en arrière** :
dans l'ordre inverse. Entre deux étapes, rien ne casse : le cockpit allumé sans le CRM ne reçoit simplement rien du
CRM, et les rappels du jour ne partent pas deux fois (le CRM et le cockpit les notent dans la même table,
`for_cdn_notifs`, vue `crm_cdn_notifs` au CRM).

Dans les commandes ci-dessous, `SERVEUR` = `root@185.180.206.46` (le serveur du cockpit et du CRM) et
`<adresse du CRM>` = l'adresse publique du CRM (`crm_public_url`, celle que vous ouvrez dans le navigateur, qui finit
par `/crm`).

Le côté cockpit se fait par le workflow **« Suivi franchisé — bascule (cockpit) »**
(`.github/workflows/suivi-franchise-bascule.yml`, Actions › Run workflow, ou
`gh workflow run suivi-franchise-bascule.yml -f mode=<mode>`), qui envoie `formation/tools/suivi_franchise/bascule.php`
au serveur et le lance dans le cockpit déployé. Modes : `etat` (lecture seule, le défaut), `reprise-simulation`,
`reprise`, `allumer`, `eteindre`. Son journal ne porte que des nombres et des états (jamais un nom ni une adresse ; une
erreur est dite par son code SQLSTATE) ; il finit en rouge quand le geste est refusé ou en erreur. Le lire :

```
gh run view --log "$(gh run list --workflow suivi-franchise-bascule.yml --limit 1 --json databaseId -q '.[0].databaseId')"
```

## Avant (n'importe quel jour : rien ne change pour personne)

1. **Le CRM et le cockpit sont en ligne.** Ils le sont depuis le 16/12/2026, tout éteint (plans 1 à 3, plan 4 tâches 1
   à 5). Les tâches 6 et 7 (écrans du CRM, relais renforcé, diagnostic) partent par la règle de consultant_BO : une PR
   fusionnée dans `claude/new-session-deedox` avec sa ligne dans `shared/deploy.trigger`, puis l'avance rapide de la
   branche de déploiement :

   ```
   git push origin <sha de claude/new-session-deedox>:refs/heads/claude/deploiement-application-serveur-lmz1bm
   gh run list --workflow deploy.yml --limit 1
   gh run list --workflow recrutement-deploy.yml --limit 1
   ```

   Attendu : les deux exécutions en `completed success`. Le cockpit part par `deploy.yml` (déclenché par
   `shared/deploy.trigger`) ; le CRM part par `recrutement-deploy.yml` dès que `recrutement/**` change sur la branche
   de déploiement.

2. **Apache se relit sans erreur.**

   ```
   ssh SERVEUR 'apache2ctl -t'
   ```

   Attendu : `Syntax OK`.

3. **L'application du cockpit répond « éteint ».**

   ```
   ssh SERVEUR 'curl -s -w " %{http_code}\n" http://127.0.0.1/suivi-franchise/api/app/projet'
   ```

   Attendu : `{"error":"suivi_franchise_eteint"} 503`. Jamais 401 : l'application efface le PIN du téléphone à la
   moindre 401.

4. **Le diagnostic de la bascule** (lecture seule, sans nom ni adresse) :

   ```
   gh workflow run recrutement-diag-sf-bascule.yml
   gh run watch "$(gh run list --workflow recrutement-diag-sf-bascule.yml --limit 1 --json databaseId -q '.[0].databaseId')"
   gh run view --log "$(gh run list --workflow recrutement-diag-sf-bascule.yml --limit 1 --json databaseId -q '.[0].databaseId')"
   ```

   Attendu, partie par partie :
   - **1. Adresse du cockpit** : `Route du relais : ok` et `Jeton de service (erp_jeton_service) : présent`. Si la
     ligne dit `502 PERMANENT` (adresse du cockpit en https par une adresse IP), ARRÊTER : publiez `pil_api_url` en https
     par un nom de domaine (le cockpit le fait à son enregistrement) — sinon chaque appel des téléphones répondrait 502.
   - **2. GET integration/etat** : `Code 200 — sf.actif : non · migration 008 : faite · adresse du CRM connue du
     cockpit : oui`. Migration pas faite : ARRÊTER (le cockpit doit d'abord passer sa migration 008). Adresse du CRM
     inconnue : ouvrez le CRM une fois par son adresse https (il la retient) ; sans elle, le cockpit refuse le passage
     de relais (`crm_url`).
   - **3. GET app/projet** : `Code 503 « suivi_franchise_eteint » — attendu tant que sf.actif ≠ 1`.
   - **4. Interrupteur du CRM** : `sf_apps_cockpit : absent (éteint)` (ou `0`). La ligne « Passes du CRM » dit si le cron
     du CRM tourne : sans lui, le rattrapage horaire ne passe qu'au « ↻ Rafraîchir ».
   - **5. Fiches signées** : `Étape « Signature » du CRM : n° …` (jamais `INTROUVABLE`) et le nombre de fiches signées
     pas encore passées — ce sont les dossiers que le rattrapage marquera à l'allumage (10 tout de suite, puis 10 par
     heure).
   - **6. Limites de PHP** : notez-les (une photo de formation trop lourde se verra d'abord là). Le relais attend le
     cockpit 20 s (45 s pour le dossier et les PDF de formation) ; l'attente de cURL ne compte pas dans
     `max_execution_time`.
   - En bas : `Syntax OK`, `/suivi-franchise/api/app/projet sans session : 503`, et les dernières lignes du relais au
     journal (aucune avant l'allumage).

5. **Ce que PHP voit d'une requête du CRM en production.** Connecté au CRM comme administrateur, ouvrez dans le
   navigateur :

   ```
   <adresse du CRM>/api/suivi-franchise/diag
   ```

   Attendu : `{"https":true,"remoteAddr":"<votre adresse>","proxy":false}`. `https` faux : le cookie de l'application
   ne porterait pas `Secure` et le cockpit croirait la requête en http — ARRÊTER. `proxy` vrai : un relais se tient
   devant le CRM, `remoteAddr` serait la sienne et tous les téléphones partageraient une seule limite d'essais de PIN —
   ARRÊTER et décider avant d'aller plus loin.

6. **L'état du cockpit, puis la reprise en simulation** (rien n'est écrit) : le workflow, mode `etat`, puis mode
   `reprise-simulation`.

   Attendu, `etat` : `sf.actif : absent (éteint)` (ou `0`), `migration 008 : faite`, `clés des notifications … :
   présentes` (sinon la reprise les recopiera du CRM ; si le CRM n'en a pas non plus — aucun téléphone ne s'est jamais
   abonné —, l'allumage en crée une au cockpit), et le nombre de dossiers déjà repris par statut.
   `reprise-simulation` : `ecrit : non`, `erreurs : 0` pour la reprise ET pour les fichiers d'étape. Le nombre
   d'`homonymes` (deux fiches du même nom au CRM, jamais rattachées) doit être 0 : sinon, renommez l'une des deux fiches
   avant l'allumage. Les `sans_fiche` sont des countdowns sans fiche au CRM : à trancher dans le Suivi franchisé après
   l'allumage.

## Allumage (dans un même créneau calme, après 9 h : les passes du jour sont faites)

1. **Rejouer la reprise au cockpit** (`sf.actif` ≠ 1 : elle rafraîchit étapes, dates et formateurs depuis le CRM ; après
   un premier allumage — `sf.allume_le`, voir « Retour en arrière » — elle n'ajoute que les dossiers manquants et garde
   les étapes et leurs annexes du cockpit) : le
   workflow, mode `reprise`.

   Attendu : `ecrit : oui`, `erreurs : 0` (reprise et fichiers d'étape), `Reprise faite sans erreur.`, et dans l'état
   `reprise : faite sans erreur le …`. Une erreur (le workflow finit en rouge, `Reprise en erreur : le drapeau n'est pas
   posé, ne pas allumer.`) : ne pas aller plus loin — le drapeau `sf.reprise_2026_12` n'est posé que sans erreur.

2. **Allumer le Suivi franchisé au cockpit** (`sf.actif` = 1, par son seul chemin, `sf_activer`) : le workflow, mode
   `allumer`. Puis :

   ```
   ssh SERVEUR 'curl -s -w " %{http_code}\n" http://127.0.0.1/suivi-franchise/api/app/projet'
   ```

   Attendu : `Allumé : sf.actif = 1.` et l'état relu (`sf.actif : 1 (allumé)`), puis
   `{"error":"acces","message":"Saisissez votre code PIN."} 401`. Refus (en rouge, rien n'est allumé, la raison nommée) : un
   drapeau de reprise absent ou le DERNIER bilan de la reprise (ou des fichiers) en erreur = l'étape 1 n'a pas abouti la
   dernière fois (une reprise ratée ne retire pas le drapeau d'un succès plus ancien : relancez `reprise` jusqu'à un bilan
   sans erreur) ; `Refusé par sf_activer : il manque vapid` = la paire de clés des
   notifications manque au cockpit alors que le CRM en a une (relancez `reprise`, qui la recopie). Sans paire au CRM,
   l'allumage crée celle du cockpit et le dit (`Paire VAPID créée au cockpit…`).

3. **Basculer le CRM.** Connecté au CRM comme administrateur : Paramètres › Connexions › Données du réseau › Suivi
   franchisé › « Basculer », puis confirmer.

   Attendu : le message `Basculé. N dossiers signés passés au Suivi franchisé…` — l'allumage lance tout de suite un
   rattrapage qui marque jusqu'à 10 dossiers signés (ceux que le cockpit a repris compris) ; les suivants passent au
   rattrapage horaire (cron du CRM, ou « ↻ Rafraîchir » une heure plus tard). Refus `Rien n'a été basculé : …` : le
   message dit pourquoi (cockpit muet, migration pas faite, `sf.actif` pas allumé) et rien n'est écrit.

   Contrôle : relancez le diagnostic (avant, point 4). Attendu : partie 3 `Code 401 « acces » — attendu une fois
   sf.actif = 1`, partie 4 `sf_apps_cockpit : 1 (basculé…)`, partie 5 « PAS encore passées » qui descend vers 0 (et
   aucun refus gardé ; un refus `homonyme` ou `countdown_existant` se règle sur la fiche ou au cockpit, puis « Envoyer
   au Suivi franchisé »).

## Le jour même

Chaque point se vérifie sur un vrai appareil ou un dossier de test. Le journal du relais se lit par :

```
ssh SERVEUR 'grep -hoE "crm sf-(relais|cockpit): [A-Z]+ [A-Za-z0-9/_-]+ → [0-9a-z]+" /var/log/apache2/*error*.log | tail -20'
```

1. **Un téléphone qui a l'application installée garde son PIN.** Ouvrir l'application déjà installée
   (`<adresse du CRM>/app/`). Attendu : le rétro-agenda s'ouvre sans demander le PIN ; au journal `crm sf-relais: GET /app/projet →
   200`. Si le PIN est demandé : noter l'heure et regarder le journal (401 du cockpit, 502 = cockpit injoignable).

2. **Une notification de test arrive.** Sur un dossier de test dont l'application est installée sur votre téléphone
   (notifications acceptées) : Suivi franchisé › Countdown du dossier › ajouter un point daté de demain. Puis forcer une
   passe du cockpit. C'est une **passe forcée** : elle ne fait pas qu'un essai, elle envoie tous les rappels qui sont dus
   à cet instant (J-7, J-1, du matin, retards) — ceux déjà partis aujourd'hui ne repartent pas (`for_cdn_notifs`), mais
   un rappel dû et pas encore parti part pour de vrai, à son franchisé. La lancer après la passe du jour (après 9 h) :

   ```
   ssh SERVEUR 'J=$(php -r "require \"/var/www/consulant_bo/shared/src/Db.php\"; require \"/var/www/consulant_bo/shared/src/erp_cles.php\"; echo trim(erpCle(\"erp_jeton_service\"));"); curl -s -X POST -H "X-Service-Token: $J" -H "Content-Type: application/json" -d "{\"force\":true}" http://127.0.0.1/consulant_bo/api/cockpit/formation/suivi-franchise/integration/passe'
   ```

   Attendu : `"actif":true` et un `push` d'au moins 1 dans `countdown` ; la notification « J-1 » arrive sur le
   téléphone. Retirer ensuite le point de test.

3. **Le QR d'un Guide pré-ouverture signé s'ouvre.** Sur une fiche passée au Suivi franchisé : Documents › Guide
   pré-ouverture › Générer, puis scanner le QR de l'annexe 1 avec un téléphone. Attendu : l'application s'ouvre et se
   connecte seule (lien direct `#pin=` du cockpit), sans écran de PIN.

4. **L'application des formateurs se recharge.** Ouvrir le lien d'un formateur (`<adresse du CRM>/formation/#f=…`), puis recharger
   la page. Attendu : ses candidats et ses blocs ; au journal `crm sf-relais: GET /formation-app/vue → 200`.

5. **Examen et Compétences s'ouvrent.** Dans l'application d'un franchisé : onglet Compétences › Formations, puis
   Examen théorique. Attendu : les blocs du candidat, puis l'écran de l'examen (ou « pas encore ouvert ») ; au journal
   `GET /app/formation → 200` et `GET /app/examen → 200`.

6. **Un nouveau contrat signé arrive dans le cockpit.** Sur une fiche de test à l'étape « Signature » : « → Envoyer au
   Suivi franchisé » (ou déposer le contrat signé DocuSign dans l'assistant franchisé). Attendu : la fiche montre la
   pastille « Suivi franchisé · … » et « Ouvrir dans le Suivi franchisé ↗ » ; au fil, « Passé au Suivi franchisé » ;
   dans le cockpit, le dossier est dans la liste avec la carte « Premier e-mail du suivi ».

7. **Le premier e-mail du suivi part.** Dans le cockpit, sur ce dossier : « Aperçu et envoi », puis Envoyer. Attendu :
   le message « Premier e-mail du suivi — e-mail parti », la carte disparaît, et la ligne de l'e-mail apparaît au fil
   de la fiche du CRM (étiquette de l'étape).

8. **« Arrêter » dans le cockpit ferme la fiche du CRM.** Dans le cockpit, sur le dossier de test : Arrêter. Attendu :
   la fiche du CRM est arrêtée (sans e-mail), avec la note au fil. Rouvrir ou effacer le dossier de test ensuite.

9. **« Arrêter » au CRM arrête le dossier du cockpit.** Sur une fiche passée (de test) : ⛔ Arrêter le parcours, « Arrêter
   sans e-mail ». La fenêtre ne propose que « Arrêter » (avec ou sans e-mail) : ni « Le garder autrement », ni le motif
   « Parcours abouti », ni « 🏁 Clôturer » sur la fiche — un dossier passé se clôture « abouti » au cockpit, à l'étape
   Ouverture. Attendu : dans le cockpit, le dossier est « arrêté » avec le motif et la note « Arrêt parcours » au fil ;
   « Rouvrir le parcours » au CRM le rouvre au cockpit (note « Parcours rouvert »). Cockpit muet : le CRM refuse l'arrêt
   (message, rien n'est changé) — réessayer ensuite.

10. **L'effacement RGPD efface aussi au cockpit, journal compris** (fiche de test seulement) : fiche → Profil → Zone
   sensible → Effacer. Attendu : le dossier disparaît du Suivi franchisé, et le journal du cockpit ne porte plus son nom
   (« candidat effacé »). Interrupteur éteint, l'effacement demande aussi au cockpit, au mieux : cockpit muet, le CRM
   efface quand même et ajoute « Dossier du Suivi franchisé (cockpit) » à ce qui reste à faire à la main.

## Le lendemain

Les rappels J-7, J-1 et du matin partent UNE fois, et du cockpit seulement : le workflow, mode `etat`, puis le
diagnostic du CRM (« Avant », point 4).

Attendu : dans l'état du cockpit, `passe du countdown` et `passe des renouvellements (guides)` à la date du jour, le bilan
de la passe (`push`, `retards`, `mails`) et les `rappels posés aujourd'hui` par sorte (`j7`, `j1`, `matin`, `retard`) ;
dans le diagnostic du CRM, partie 4, `Passes quotidiennes du CRM : countdown … · guides …` restées au jour de la bascule
(le CRM basculé ne passe plus : `cdn_passe()` et `gd_passe()` rendent `{passe: false, cockpit: true}`). Chaque rappel
n'existe qu'une fois dans `for_cdn_notifs` (clé unique : point, sorte et date du point) ; un franchisé qui dit l'avoir
reçu deux fois : relever l'heure et le journal des deux côtés.

## Retour en arrière (dans l'ordre inverse)

Le premier allumage (`allumer`, par `sf_activer`) pose une fois pour toutes `sf.allume_le` (dit par le mode `etat` :
`premier allumage (sf.allume_le) : <date>`). Dès lors, une reprise rejouée **n'écrase plus aucun dossier existant** au
cockpit — ni son étape, ni ses dates, ni ses cases, ni son statut, ni ses formateurs désignés — : elle n'ajoute que les
dossiers manquants (bilan : `gardes` = les dossiers laissés tels quels, `maj : 0`). Elle ne remplace plus non plus les
**étapes d'après la signature ni leurs annexes** (`for_sf_etapes`, `for_sf_etape_fichiers`) : elles ont pu être réglées au
cockpit (Réglages du Suivi franchisé) — bilan `etapes : 0`, `etapes_gardees : oui` ; fichiers d'étape `deja : oui`. Une
étape ou une annexe changée au CRM pendant le retour en arrière n'est donc pas reprise : la refaire au cockpit. Ce que le cockpit a fait sur un
dossier (étapes d'après la signature, cases, premier e-mail du suivi, arrêt) est donc GARDÉ pour une nouvelle bascule ; ce
qui serait fait au CRM sur ces dossiers pendant le retour en arrière, en revanche, ne sera pas repris.

Avant de revenir, combien de dossiers sont au cockpit : le workflow, mode `etat` (`dossiers : ouvert N (dont M au-delà de
la première étape) · arrete … · abouti …`). Lesquels : la page du Suivi franchisé, Dossiers (l'étape et le statut de
chacun) — noter les noms là, jamais dans un journal. Les points du countdown restent visibles au CRM (mêmes tables, par
les vues `crm_cdn_*`).

1. **Revenir au CRM.** Connecté au CRM comme administrateur : Paramètres › Connexions › Données du réseau › Suivi
   franchisé › « Revenir au CRM », puis confirmer. Toujours accepté, même cockpit injoignable. Attendu : le CRM
   reprend le countdown, l'application mobile, le pack et l'examen, ses passes quotidiennes et l'étape « Valider » après
   la signature ; plus aucun appel au cockpit (le journal `crm sf-cockpit:` s'arrête) ; `/crm/api/app/*` répond par le
   CRM lui-même.

2. **Éteindre le Suivi franchisé au cockpit** (`sf.actif` = 0) : le workflow, mode `eteindre`. Puis :

   ```
   ssh SERVEUR 'curl -s -w " %{http_code}\n" http://127.0.0.1/suivi-franchise/api/app/projet'
   ```

   Attendu : `Éteint : sf.actif = 0.` et l'état relu (`sf.actif : 0 (éteint)`), puis `{"error":"suivi_franchise_eteint"}
   503`. Les passes du cockpit s'arrêtent (la route `integration/passe` rend `actif: false`).

3. **Pendant le retour en arrière, ne pas faire avancer au CRM les dossiers passés** (les fiches qui portaient la pastille
   « Suivi franchisé », restées sur « Signature ») : pas de « Valider l'étape », pas de case cochée, pas d'arrêt ni de
   réouverture. Rien n'est à reporter à la main : leur suivi est gardé au cockpit et reprend tel quel à la nouvelle
   bascule (une validation faite au CRM entre-temps renverrait au candidat l'e-mail d'une étape déjà partie du cockpit,
   et ne serait pas reprise). Les autres fiches vivent au CRM comme avant ; un contrat signé pendant ce temps est un
   dossier manquant, que la reprise rejouée ajoutera. Puis relancer le diagnostic : partie 4 `sf_apps_cockpit : 0
   (éteint)`, partie 3 `503 … attendu tant que sf.actif ≠ 1`.

**Nouvelle bascule** : reprendre au début de « Allumage ». La reprise rejouée (`reprise`, après `reprise-simulation`)
garde les dossiers existants, les étapes et leurs annexes, et n'ajoute que les dossiers manquants — le bilan le dit
(`gardes`, `dossiers` = les ajoutés, `etapes_gardees`, fichiers d'étape `deja`) ; puis
`allumer` (`sf.allume_le` n'est pas changé) et « Basculer » au CRM, dont le rattrapage marque les fiches des dossiers
ajoutés.
