<?php
// Le back office de Troop (29/11/2026, Sam : « un vrai back office avec qui a accès à quoi, tous les postes et
// fonctions… complet et super paramétrable, avec les humeurs, les danses ») : /trooper/admin/. Le PDG seulement, et
// toujours avec une vraie connexion (l'ERP, compte du siège, ou le mot de passe du siège du cockpit) : il contient les
// noms et les téléphones des personnes.
// GET : tout ; GET ?direct=1 : « En direct » seulement (src/direct.php) ; GET ?conso=1&periode=… : la consommation des agents (src/consommation.php). POST {op, …} : ouverture, pdg, profils, personne, budget, poste, humeurs, danse, parametre ; usage_ecran et usage_rail (les compteurs du rail, relayés au cockpit, réponse {ok: true}).
define('TR_PDG_SEUL', 1);
define('TR_AUTH_REELLE', 1);
require __DIR__ . '/_amorce.php';

/** Les magasins du réseau (pour cocher ceux d'une personne) : la liste du cockpit, gardée une heure. */
function tr_bo_magasins(): array {
    $c = json_decode((string) tr_reglage('bo.magasins', ''), true);
    if (is_array($c) && (int) ($c['le'] ?? 0) > time() - 3600) return $c['l'];
    $l = [];
    try {
        [$code, $r] = tr_cockpit_api('GET', '/stores', [], null, 'cockpit', 20);
        foreach ($code === 200 ? (json_decode($r, true) ?: []) : [] as $s)
            if (is_array($s) && (int) ($s['id'] ?? 0) > 0) $l[] = ['id' => (int) $s['id'], 'nom' => (string) ($s['nom'] ?? ''), 'fr' => (string) ($s['fr'] ?? ''), 'ouvert' => ($s['status'] ?? '') === 'Ouvert'];
    } catch (Throwable $e) { error_log('trooper bo magasins : ' . $e->getMessage()); }
    if ($l) tr_reglage_ecrire('bo.magasins', json_encode(['le' => time(), 'l' => $l], JSON_UNESCAPED_UNICODE));
    return $l;
}

/**
 * Les ouvertures du back office, relayées au cockpit (17/12/2026, rail unifié des portails : le back office est le
 * portail « Agents IA », docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md, « Les compteurs ») : POST
 * /ecrans/vue ou /ecrans/rail par le domaine « usage » de tr_cockpit_api (cookie du siège), avec le nom de la session de
 * Troop (`qui`). La mesure ne se voit jamais : un relais en panne est journalisé (l'op et le code, rien de la personne)
 * et la page reçoit {ok: true} quand même.
 */
function tr_bo_usage_relayer(string $op, string $chemin, array $corps): never {
    try {
        [$code] = tr_cockpit_api('POST', $chemin, [], $corps, 'usage', 5);
        if ($code < 200 || $code >= 300) error_log("trooper usage : $op, le cockpit répond HTTP $code");
    } catch (Throwable $e) { error_log("trooper usage : $op, cockpit injoignable (" . get_class($e) . ')'); }
    tr_json(['ok' => true]);
}

tr_api(function () {
    $in = tr_entree();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $op = (string) ($in['op'] ?? '');
        try {
            switch ($op) {
                // Les compteurs du rail (17/12/2026) : l'écran ouvert (`section`, comme l'adresse : « budget »,
                // « poste:<id> ») devient la clé agents-<section> (« : » → « - ») ; la liste des entrées du rail part
                // telle quelle (le cockpit la nettoie et la fusionne). Réponse courte, sans le reste du back office.
                case 'usage_ecran': {
                    $cle = 'agents-' . str_replace(':', '-', (string) ($in['section'] ?? ''));
                    if (!preg_match('/^agents-[A-Za-z0-9_-]{1,33}$/', $cle)) throw new InvalidArgumentException('section illisible');
                    tr_bo_usage_relayer($op, '/ecrans/vue', ['ecran' => $cle, 'qui' => mb_substr((string) (tr_moi()['nom'] ?? ''), 0, 80)]);
                }
                case 'usage_rail': {
                    $e = $in['entrees'] ?? null;
                    if (!is_array($e) || !array_is_list($e) || count($e) > 200) throw new InvalidArgumentException('entrées : une liste');
                    tr_bo_usage_relayer($op, '/ecrans/rail', ['portail' => 'agents', 'entrees' => $e]);
                }
                case 'ouverture': tr_reglage_ecrire('acces.ouvert', !empty($in['ouvert']) ? '1' : '0'); break;
                case 'pdg': {
                    $t = array_values(array_unique(array_filter(array_map('tr_telephone_normal', is_array($in['telephones'] ?? null) ? $in['telephones'] : explode(',', (string) ($in['telephones'] ?? ''))))));
                    if (!$t) throw new InvalidArgumentException('au moins un téléphone de PDG (+32…)');
                    $moi = tr_moi();
                    if (($moi['telephone'] ?? '') !== '' && !in_array($moi['telephone'], $t, true)) throw new InvalidArgumentException('ton propre téléphone doit rester dans la liste (sinon tu perds l\'accès)');
                    tr_reglage_ecrire('acces.pdg', implode(',', $t));
                    break;
                }
                case 'profils': tr_profils_ecrire(is_array($in['profils'] ?? null) ? $in['profils'] : []); break;
                case 'personne': $in['id'] = tr_personne_ecrire($in); break;
                case 'budget': {
                    // Le Formateur des manuels (src/formateur.php) et le community manager des boutiques (src/boutiques.php) ont les leurs.
                    foreach (['pdg' => 'budget.jour', 'audit' => 'budget.audit', 'reseau' => 'budget.reseau',
                        'formateur_personne' => 'formateur.budget_personne', 'formateur_tablette' => 'formateur.budget_tablette',
                        'formateur_reseau' => 'formateur.budget_reseau', 'boutique_mois' => 'boutique.budget_mois', 'boutique_coef' => 'boutique.coef',
                        'boutique_prix_voix' => 'boutique.prix_voix', 'boutique_prix_ecoute' => 'boutique.prix_ecoute'] as $k => $cle) {
                        if (!array_key_exists($k, $in)) continue;
                        $v = str_replace(',', '.', trim((string) $in[$k]));
                        // les prix d'ElevenLabs (09/12/2026) : des centimes de centime, quatre décimales
                        $prix = str_starts_with($k, 'boutique_prix_');
                        if (!preg_match($prix ? '/^\d{1,2}(\.\d{1,4})?$/' : '/^\d{1,4}(\.\d{1,2})?$/', $v)) throw new InvalidArgumentException("$k : un montant en euros");
                        if ($k === 'boutique_coef' && (float) $v < 1) throw new InvalidArgumentException('coefficient : 1 ou plus (le montant montré divisé par lui donne le coût réel au plus)');
                        tr_reglage_ecrire($cle, $v);
                    }
                    break;
                }
                case 'budget_decors': {
                    // Les décors IA des films (01/01/2027, src/film.php) : des CRÉDITS Higgsfield par mois, et la durée d'un décor.
                    foreach (TR_FILM_DECOR_DEFAUT as $k => $d) {
                        if (!array_key_exists($k, $in)) continue;
                        $v = trim(str_replace(',', '.', (string) $in[$k]));
                        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $v)) throw new InvalidArgumentException("$k : un nombre");
                        if ($k === 'duree' && ((float) $v < TR_FILM_DECOR_DUREE_MIN || (float) $v > TR_FILM_DECOR_DUREE_MAX))
                            throw new InvalidArgumentException('durée d\'un décor : de ' . TR_FILM_DECOR_DUREE_MIN . ' à ' . TR_FILM_DECOR_DUREE_MAX . ' secondes');
                        tr_reglage_ecrire("films.decor_$k", $v);
                    }
                    break;
                }
                case 'budget_pub': {
                    // La pub des posts des boutiques, en euros payés à Meta (12/12/2026, src/boutiques.php) : plafonds, montants, durées.
                    $nb = '/^\d{1,4}(\.\d{1,2})?$/';
                    foreach (TR_BTQ_PUB_DEFAUT as $k => $d) {
                        if (!array_key_exists($k, $in)) continue;
                        $v = trim(str_replace(',', '.', (string) $in[$k]));
                        if (in_array($k, ['montants', 'durees'], true)) {
                            $l = preg_split('/[\s,;]+/', trim((string) $in[$k]), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                            foreach ($l as $x) if (!preg_match($k === 'durees' ? '/^\d{1,2}$/' : '/^\d{1,2}(\.\d{1,2})?$/', $x) || ($k === 'durees' && ((int) $x < 1 || (int) $x > TR_BTQ_PUB_JOURS_MAX)))
                                throw new InvalidArgumentException($k === 'durees' ? 'durées : des jours de 1 à ' . TR_BTQ_PUB_JOURS_MAX . ', séparés par des virgules' : 'montants : des euros par jour, séparés par des virgules (2.50 pour 2,50 €)');
                            if (!$l) throw new InvalidArgumentException("$k : au moins une valeur");
                            $v = implode(', ', $l);
                        } elseif (!preg_match($nb, $v)) throw new InvalidArgumentException("$k : un nombre");
                        tr_reglage_ecrire("pub.$k", $v);
                    }
                    break;
                }
                case 'poste': tr_poste_ecrire((string) ($in['id'] ?? ''), $in); break;
                // La fiche et la formation continue des postes (src/formation_postes.php).
                case 'fiche': tr_savoir_ajouter((string) ($in['poste'] ?? ''), 'fiche', (string) ($in['champ'] ?? ''), (string) ($in['texte'] ?? ''), 'écrit au back office', 'pdg', null, true); break;
                case 'fiche_origine': tr_fiche_origine((string) ($in['poste'] ?? ''), (string) ($in['champ'] ?? '')); break;
                case 'lecon': tr_savoir_ajouter((string) ($in['poste'] ?? ''), 'lecon', '', (string) ($in['texte'] ?? ''), (string) ($in['raison'] ?? 'écrit au back office'), 'pdg', null, true, !empty($in['partage'])); break;
                case 'savoir_valider': tr_savoir_valider((int) ($in['id'] ?? 0), isset($in['texte']) ? (string) $in['texte'] : null); break;
                case 'savoir_refuser': tr_savoir_statut((int) ($in['id'] ?? 0), 'refuse'); break;
                case 'savoir_retirer': tr_savoir_statut((int) ($in['id'] ?? 0), 'retire'); break;
                case 'savoir_partage': tr_q('UPDATE ai_tro_savoir SET partage = ?, maj = ? WHERE id = ?', [!empty($in['partage']) ? 1 : 0, tr_maintenant(), (int) ($in['id'] ?? 0)]); break;
                case 'savoir_revenir': tr_savoir_revenir((int) ($in['id'] ?? 0)); break;
                // Les rapports des postes (src/rapports.php).
                case 'rapport_cfg': tr_rapport_cfg_ecrire((string) ($in['poste'] ?? ''), $in); break;
                case 'rapport_lancer': tr_rapport_lancer((string) ($in['poste'] ?? ''), 'demande'); break;
                case 'rapport_blocs': tr_rapport_blocs_ecrire((string) ($in['poste'] ?? ''), is_array($in['blocs'] ?? null) ? $in['blocs'] : []); break;
                // Les contrôles automatiques (src/controles_auto.php).
                case 'controle': $GLOBALS['TR_CTRL_ID'] = tr_controle_ecrire($in);
                    // son poids et ses points haut et bas (en % des magasins qui répondent oui), réglés avec lui
                    if (isset($in['poids']) || isset($in['haut'])) tr_ctrl_ponderation_ecrire($GLOBALS['TR_CTRL_ID'], $in['poids'] ?? 1, $in['haut'] ?? 100, $in['bas'] ?? 80);
                    if (isset($in['part']) && $in['part'] !== '' && !empty($in['actif'])) tr_poids_part((string) ($in['poste'] ?? ''), 'c:' . $GLOBALS['TR_CTRL_ID'], $in['part']);
                    break;
                case 'controle_tester': {
                    $id = (int) ($in['id'] ?? 0); $c = null;
                    foreach (tr_controles() as $x) if ($x['id'] === $id) $c = $x;
                    if (!$c) tr_erreur('contrôle inconnu', 404);
                    $GLOBALS['TR_CTRL_TEST'] = ['id' => $id, 'lignes' => tr_controle_verifier($c, false)];
                    break;
                }
                case 'controle_supprimer': tr_q('DELETE FROM ai_tro_controles WHERE id = ?', [(int) ($in['id'] ?? 0)]); break;
                case 'rapports_tous': $GLOBALS['TR_RAPPORTS_TOUS'] = tr_rapports_tous(); break;
                case 'formation_auto': tr_reglage_ecrire('formation.auto_valider', !empty($in['auto']) ? '1' : '0'); break;
                case 'reviser': {
                    set_time_limit(300);
                    try { $n = tr_poste_reviser((string) ($in['poste'] ?? '')); }
                    catch (TrRefusApi $e) { tr_erreur(tr_erreur_lisible($e->getMessage()), 502); }
                    catch (RuntimeException $e) { tr_erreur(tr_sans_secret($e->getMessage()), 502); }
                    $GLOBALS['TR_REVISION'] = $n;
                    break;
                }
                case 'humeurs': tr_humeurs_ecrire($in); break;
                // les indicateurs d'un poste : ses demandes à l'API, seuil bas et haut, l'écart divisé par 5
                // l'indicateur voyage dans « jauge » : son champ « op » (A ÷ B…) n'est pas l'opération du back office
                case 'jauge': $GLOBALS['TR_JAUGE_ID'] = tr_jauge_ecrire((string) ($in['poste'] ?? ''), (is_array($in['jauge'] ?? null) ? $in['jauge'] : []) + ['id' => (string) ($in['id'] ?? '')]);
                    if (isset($in['part']) && $in['part'] !== '') tr_poids_part((string) ($in['poste'] ?? ''), 'j:' . $GLOBALS['TR_JAUGE_ID'], $in['part']);   // sa part du score, en %
                    break;
                case 'part': tr_poids_part((string) ($in['poste'] ?? ''), (string) ($in['cle'] ?? ''), $in['part'] ?? null); break;
                case 'jauge_essai': $GLOBALS['TR_JAUGE_ESSAI'] = tr_jauge_essai(is_array($in['jauge'] ?? null) ? $in['jauge'] : []); break;   // l'assistant : rien n'est enregistré
                case 'jauge_supprimer': tr_jauge_supprimer((string) ($in['poste'] ?? ''), (string) ($in['id'] ?? '')); break;
                case 'jauge_origine': tr_jauges_origine((string) ($in['poste'] ?? '')); break;
                case 'echelle': tr_echelle_ecrire((string) ($in['poste'] ?? ''), is_array($in['echelle'] ?? null) ? $in['echelle'] : []); break;   // H1 → H5 : de, à, le ton
                case 'ctrl_ponderation': tr_ctrl_ponderation_ecrire((int) ($in['id'] ?? 0), $in['poids'] ?? null, $in['haut'] ?? null, $in['bas'] ?? null); break;
                case 'jauge_mesurer': {
                    $role = (string) ($in['poste'] ?? '');
                    if ($role === 'tous') { foreach (array_keys(TR_ROLES) as $r) tr_jauge_mesurer($r, true); }
                    elseif (!isset(TR_ROLES[$role])) throw new InvalidArgumentException('poste inconnu');
                    elseif (tr_jauge_mesurer($role, true) === null) throw new InvalidArgumentException('ce poste n\'a pas d\'indicateur');
                    break;
                }
                case 'danse': tr_danse_ecrire(array_intersect_key($in, TR_DANSE_DEFAUT)); break;
                case 'rappels_delais': tr_rappels_delais_ecrire($in); break;   // les rappels de paiement des magasins (Directeur financier)
                case 'parametre': {
                    $cle = (string) ($in['cle'] ?? '');
                    if (!in_array($cle, ['humour', 'franchise', 'concision', 'autonomie'], true)) throw new InvalidArgumentException('réglage inconnu');
                    $v = (string) (int) ($in['valeur'] ?? -1);
                    if ((int) $v < 0 || (int) $v > 100) throw new InvalidArgumentException('de 0 à 100');
                    tr_regle_ecrire('parametre', $cle, $v, 'pdg', 'back office');
                    break;
                }
                default: tr_erreur('opération inconnue');
            }
        } catch (InvalidArgumentException $e) { tr_erreur($e->getMessage(), 422); }
    }
    // « En direct » (09/12/2026) : relu toutes les 3 s par la section, sans le reste du back office.
    if (!empty($in['direct'])) tr_json(tr_direct_etat());
    // « Consommation » et « Bilan des agents » (12/12/2026, src/consommation.php) : à part, à la demande de la section.
    if (!empty($in['conso'])) {
        $noms = [];
        foreach (tr_cockpit() ? tr_bo_magasins() : [] as $m) $noms[(string) $m['id']] = $m['nom'] !== '' ? $m['nom'] : $m['fr'];
        tr_json(tr_conso_etat((string) ($in['periode'] ?? 'mois'), $noms));
    }
    $parametres = array_column(tr_tous("SELECT cle, texte FROM ai_tro_regles WHERE type = 'parametre'"), 'texte', 'cle');
    tr_json([
        'moi' => tr_moi_public(),
        'acces' => tr_acces_etat() + ['pdg_telephones' => tr_pdg_telephones()],
        'postes' => tr_postes_bo(),
        'formation' => tr_postes_formation(),
        'fiche_champs' => TR_FICHE_CHAMPS,
        'fiche_partagee' => TR_FICHE_PARTAGEE,
        'formation_auto' => tr_formation_auto(),
        'rapports' => tr_rapports_bo(),
        'rapports_tous' => $GLOBALS['TR_RAPPORTS_TOUS'] ?? null,
        'frequences' => TR_RAPPORT_FREQUENCES,
        'blocs_cockpit' => TR_BLOCS_COCKPIT,
        'blocs_kpi' => TR_BLOCS_KPI,
        'controles' => (function () { tr_controles_graine(); return tr_controles(); })(),
        'ctrl' => ['sources' => TR_CTRL_SOURCES, 'operateurs' => TR_CTRL_OPERATEURS, 'actions' => TR_CTRL_ACTIONS, 'destinataires' => TR_CTRL_DESTINATAIRES],
        'controle_test' => $GLOBALS['TR_CTRL_TEST'] ?? null, 'controle_id' => $GLOBALS['TR_CTRL_ID'] ?? null,
        'revision' => $GLOBALS['TR_REVISION'] ?? null,
        'humeurs' => tr_humeurs(),
        'jauges' => tr_jauges_bo(),
        'jauge_sources' => TR_JAUGE_SOURCES, 'jauge_agregats' => TR_JAUGE_AGREGATS, 'jauge_types' => TR_JAUGE_TYPES,
        'jauge_id' => $GLOBALS['TR_JAUGE_ID'] ?? null, 'jauge_essai' => $GLOBALS['TR_JAUGE_ESSAI'] ?? null,
        'jauge_ops' => TR_JAUGE_OPS, 'jauge_bibliotheque' => TR_JAUGE_BIBLIOTHEQUE,
        // la bibliothèque complète : les lectures du cockpit (son routeur) et du Social
        'api_bibliotheque' => ['cockpit' => tr_api_bibliotheque(), 'social' => TR_SOCIAL_BIBLIOTHEQUE],
        'danse' => tr_danse_cfg(),
        'rappels_delais' => tr_rappels_delais() + ['defaut' => tr_rappels_delais() === TR_RAPPELS_DEFAUT],
        'danses' => TR_DANSES,
        'parametres' => array_intersect_key($parametres, array_flip(['humour', 'franchise', 'concision', 'autonomie'])),
        'magasins' => tr_cockpit() ? tr_bo_magasins() : [],
        // Activité (17/12/2026, Sam : « pourtant j'ai de l'activité ») : toutes les questions posées aux agents, celles du
        // PDG comprises (personne 0, sans ligne dans ai_tro_personnes : d'où le LEFT JOIN) ; pas les rapports ni les
        // alertes, qui partent seuls (la même règle que le Bilan, src/consommation.php).
        'activite' => tr_tous("SELECT q.id, q.texte, q.statut, q.cree, q.personne_id, COALESCE(p.nom, 'PDG') AS nom, COALESCE(p.profil, 'pdg') AS profil
            FROM ai_tro_questions q LEFT JOIN ai_tro_personnes p ON p.id = q.personne_id
            WHERE q.genre NOT IN ('rapport', 'alerte') ORDER BY q.id DESC LIMIT 40"),
    ]);
});
