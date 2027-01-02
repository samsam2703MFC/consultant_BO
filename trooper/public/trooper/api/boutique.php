<?php
// Le community manager des boutiques (04/12/2026, src/boutiques.php) : l'entrée de SERVEUR À SERVEUR, appelée par le
// module Social pour la boutique connectée à son espace. Pas de session : le jeton de service des portails (en-tête
// X-Service-Token, erp_cles « erp_jeton_service »), sinon 401. Chaque demande porte le client et la boutique.
//   POST {op: etat, client, boutique {id, nom, ville}, semaine {posts, quota, aTraiter, enRetard, note, programmes}, frais?}
//   POST {op: proposer, client, boutique, semaine, demande {genre: proposer|message|autre, jours, idee, message, jour,
//         propositions, nouvelle}, contexte {regles, modeles, catalogue, prevus, recents}}
//   POST {op: audit_google, client, boutique, faits {langue, releve, fiche, classement, avis, actions}} → {phrase, fiche, classement, avis,
//         actions [{theme, google}], humeur, portrait, budget, conversation} : les phrases de l'audit Google, au budget du mois
//   POST {op: voix, client, boutique}            → sa dernière phrase en mp3 (base64) et son minutage
//   POST {op: ecoute, client, boutique, audio, type} → {texte, budget}
//   POST {op: voix_agent, client, boutique, texte, humeur} → la phrase d'un agent du dashboard (gardée par lui), en mp3
// Les affiches du community manager (10/12/2026, src/affiches_boutique.php), demandées par l'Assistant IA du dashboard :
//   POST {op: affiche, client, boutique {id, nom, ville}, demande, format a4|a3|a1, nouvelle?} → {id, titre, phrase, format,
//         formats {a4|a3|a1: {nom, taille, ko}}, apercu {l, h}, budget, conversation} : au budget du mois ; épuisé : 402
//   POST {op: affiche_fichier, client, boutique {id}, id, f pdf|png|post, format} → {nom, type, octets (base64)} ; 404 hors de la boutique
//         (f=post : id est celui du post, le PNG 1080 × 1350)
//   POST {op: affiche_post, client, boutique {id, nom, ville}, id (l'affiche), langues [fr|nl]} → {id, affiche, titre, phrase,
//         textes [{fr, nl}]×3, langues, apercu {l, h}, deja, budget} : « En faire un post », l'affiche déclinée en 4:5 ; au budget
//         du mois (402 épuisé), une fois par affiche (redemandé : deja, rien n'est payé)
// Le message d'un magasin (16/12/2026, src/annonces_boutique.php), demandé par le Marketing pour l'Assistant IA du dashboard :
//   POST {op: annonce, client, boutique {id, nom, ville}, langues, message, faits, choix?, corriger?} → {phrase, affirmations,
//         titre, bandeau, produit, promotion, textes, complet, budget, conversation} : au budget du mois ; épuisé : 402
//   POST {op: annonce_texte, client, boutique {id, nom, ville}, langues, texte (500 caractères), faits, nuances?} → {corrections
//         [{avant, apres}], versions [{cle corrige|court|chaleureux, textes}], budget, conversation} : le texte du gérant, corrigé,
//         en trois versions (17/12/2026) ; au budget du mois ; épuisé : 402
// La voix et l'écoute sont payées au budget de la boutique (09/12/2026) ; budget épuisé : 402, type budget.
// Le budget du mois de la boutique (500 € montrés, 100 € réels : ses conversations, la pub de ses posts, « Avec Trooper ») :
//   POST {op: budget, client, boutique}                       → {budget}
//   POST {op: pub_budgets, client, boutique, jours_max}       → {options [{n, nom, montre, reel, jours, rayon, par_jour}], conseil, budget, grille}
//        (12/12/2026 : en euros payés à Meta, montant par jour × durée, à part du budget IA ; `grille` : montants, durées, mois)
//   POST {op: pub_engager, client, boutique, ref, montre, n?, libelle} → {reel, budget, pub} ; 402 si le budget pub du mois ne la couvre pas
//   POST {op: pub_liberer, client, boutique, ref}             → {rendu, budget, pub}
//   POST {op: conso, client, boutique, ref, modele, usage}    → {budget} (la rédaction de « Avec Trooper »)
// L'équipe d'une boutique (04/12/2026, src/equipe_boutique.php), appelée par le dashboard du magasin :
//   POST {op: equipe, client, boutique {id, nom, autres}} → {agents: [{id, nom, portee, humeur, phrase, portrait, questions}]}
//   POST {op: concerne, client, question}         → {agent} : le poste que la question regarde
// Le manuel « L'équipe IA » de la Formation (05/12/2026), lu par le module Formation du cockpit :
//   POST {op: manuel, client}                     → {postes: [{id, nom, code, suit, mission, responsabilites, limites, controles,
//                                                    rapport, questions, echelle}], humeurs, garde} : les postes tels que réglés
// Les rappels de paiement des magasins (09/12/2026, src/rappels_paiement.php), lus par le dashboard (Directeur financier) :
//   POST {op: rappels, client}                    → {delais {doux, rappel, puis}, defaut, regle} : réglés au back office
define('TR_SANS_GARDE', true);
require __DIR__ . '/_amorce.php';
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') tr_erreur('POST seulement', 405);
if (!tr_btq_jeton_valide((string) ($_SERVER['HTTP_X_SERVICE_TOKEN'] ?? ''))) tr_erreur('jeton de service', 401);
set_time_limit(300);   // une affiche : jusqu'à dix tours et trois rendus PDF
ignore_user_abort(true);
try {
    $in = tr_entree();
    $op = (string) ($in['op'] ?? '');
    tr_json(match ($op) {
        'etat' => tr_btq_etat($in),
        'proposer' => tr_direct_btq($in, 'proposer', static fn() => tr_btq_proposer($in)),          // suivie « En direct » (src/direct.php)
        'audit_google' => tr_direct_btq($in, 'audit_google', static fn() => tr_btq_audit($in)),
        'affiche' => tr_direct_btq($in, 'affiche', static fn() => tr_btqa_affiche($in)),
        'affiche_fichier' => tr_btqa_fichier($in),
        'affiche_post' => tr_direct_btq($in, 'affiche_post', static fn() => tr_btqa_post($in)),
        // Les films au trait d'une boutique (01/01/2027, src/films_boutique.php) : rendus par la régie, jamais publiés.
        'film' => tr_direct_btq($in, 'film', static fn() => tr_btqf_film($in)),
        'film_choix' => tr_btqf_choix_possibles($in),
        'film_fichier' => tr_btqf_fichier($in),
        'annonce' => tr_direct_btq($in, 'annonce', static fn() => tr_btqn_annonce($in)),
        'annonce_texte' => tr_direct_btq($in, 'annonce_texte', static fn() => tr_btqn_textes($in)),
        'voix' => tr_btq_voix($in),
        'ecoute' => tr_btq_ecoute($in),
        'voix_agent' => tr_btq_voix_agent($in),
        'equipe' => tr_eqb_equipe($in),
        'concerne' => tr_eqb_concerne($in),
        'manuel' => tr_eqb_manuel($in),
        'budget' => tr_btq_budget_op($in),
        'pub_budgets' => tr_btq_pub_budgets($in),
        'pub_engager' => tr_btq_pub_engager($in),
        'pub_liberer' => tr_btq_pub_liberer($in),
        'conso' => tr_btq_conso($in),
        'rappels' => tr_btq_rappels($in),
        default => throw new InvalidArgumentException('op : etat, proposer, audit_google, affiche, affiche_fichier, affiche_post, annonce, annonce_texte, voix, voix_agent, ecoute, equipe, concerne, manuel, budget, pub_budgets, pub_engager, pub_liberer, conso ou rappels'),
    });
} catch (InvalidArgumentException $e) {
    tr_erreur($e->getMessage(), 422);
} catch (TrRefusApi $e) {
    tr_json(['erreur' => tr_erreur_lisible($e->getMessage()), 'type' => $e->type], in_array($e->http, [402, 404, 409, 429], true) ? $e->http : 502);   // 409 : une demande que le réseau n'ouvre pas (le décor IA)
} catch (Throwable $e) {
    error_log('trooper boutique : ' . tr_sans_secret($e->getMessage()));
    tr_erreur(tr_erreur_lisible(tr_sans_secret($e->getMessage())), 500);
}
