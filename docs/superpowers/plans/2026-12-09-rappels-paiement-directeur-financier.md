# Rappels de paiement du Directeur financier — plan

> Exécuté dans la même session (Sam : « ok valide, 1 oui 2 oui 3 oui, code-le »). Conception :
> `docs/superpowers/specs/2026-12-09-rappels-paiement-directeur-financier-design.md`.

**But :** le Directeur financier de Troop (MET-25) relance les entreprises aux factures échues de chaque magasin
(J+7 rappel doux, J+14 rappel, puis e-mail + SMS tous les 7 jours), dans trois modes, et en rend compte au magasin et
au siège.

**Architecture :** un module `panel/src/rappels_agent.php` (préfixe `rp`) calqué sur l'agent des offres
(`offres_agent.php`) : tables `panel_rappel_*`, un calendrier pur, un plan par entreprise, l'envoi par la boîte du
magasin et le fournisseur SMS, l'horloge de la boîte. Les délais sont ceux du réseau, réglés dans Troop
(`trooper/src/rappels_paiement.php`, réglage `rappels.delais`) et lus de serveur à serveur (op `rappels`).

## Contraintes

- Délais du réseau : `doux` 7, `rappel` 14, `puis` 7 par défaut ; 1 à 60 jours ; `rappel` > `doux`. Le magasin lit.
- Jours comptés depuis l'échéance. Un message par entreprise, son étape prise à sa plus vieille facture échue.
- Modes : 0 Éteint, 1 Prépare (défaut, boîte reliée), 2 Relance seul. 9 h – 19 h, pas le dimanche ; un envoi seul en
  retard de plus de 3 jours ne part plus. Jamais seul : remise, échéancier, note de crédit.
- « à appeler » après 3 rappels envoyés sans paiement ; les rappels continuent.
- TF Buddy par son API seulement (lectures `achLire` / `achParallele`), rien n'y est écrit. Pas de badge.

## Tâches

1. **Le module et ses tests** — `panel/src/rappels_agent.php`, `panel/bin/tests_rappels_agent.php`.
   Fonctions : `rpTables`, `rpDelais(?callable $appel)` (Troop, 15 min, repli 7·14·7), `rpDelaisValides(array)`,
   `rpEtape(int $jours, array $delais): ?string` (`doux|rappel|ferme-N`), `rpEntreprises(int $shop)` (impayés +
   fiche), `rpPlanifier`, `rpEnvoyerDus`, `rpTourner`, `rpHorloge`, `rpLire`, `rpFil`, `rpEcrire` (mode, envoyer, modifier,
   écarter, suspendre, lever, appelé), `rpAllumerParDefaut`, `rpReseau`, `rpAFaire`, `rpRoute`.
   Tests : calendrier aux bornes (6, 7, 13, 14, 20, 21, 28 jours), entrée à l'étape du délai sans rattrapage, une ligne
   par entreprise, canaux (sans téléphone, sans e-mail, sans les deux), pause, paiement qui arrête, « à appeler » au
   troisième rappel, fenêtre et retard, mode Prépare / Relance seul, délais invalides refusés, rien n'est lu sans boîte.
2. **Branchements** — `boite_mail.php` (require, `bmRoute` → `rpRoute`, `bmCron` → `rpHorloge`),
   `shared/public/api/index.php` (`/reseau/rappels-paiement` → `rpReseau`), index de l'API.
3. **Troop** — `trooper/src/rappels_paiement.php` (`tr_rappels_delais`, `tr_rappels_delais_ecrire`,
   `tr_btq_rappels`), op `rappels` de `boutique.php`, op `rappels_delais` d'`admin.php`, carte sur la page du
   Directeur financier (`admin.js`), fiche du poste (`formation_postes.php`), test `trooper/tests/rappels_paiement.php`.
4. **Écran** — `factures.js` : bande, colonne Suivi, fil et gestes dans la page du client, fenêtre Réglages.
5. **Assistant** — `directeur-financier` dans `AGT_RAPPORTS`, son rapport (`assistant_rapports.php`), sa fonction,
   sa question, ses à-faire en tête.
6. **Docs, captures, tests, commit.**
