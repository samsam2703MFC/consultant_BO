<?php
declare(strict_types=1);

/**
 * Les questions écrites d'un type de visite, mises en forme ou proposées par Claude (17/12/2026, Sam : « rajouter une list box point
 * par point avec mise en forme correcte, avec Claude Anthropic ; sinon avec un assistant créer les listes de questions »).
 *
 * L'étape 2 « Partir de » de l'assistant des types (consultant/public/assets/js/suivi-assistant.js) a une 4e source, « De questions
 * écrites » : une question par ligne, tapée ou collée. Deux gestes passent par ici, siège seul :
 *  - `forme` : Claude remet chaque ligne au propre (une ligne, un contrôle ; une ligne qui en contient deux est coupée ; rien n'est
 *    inventé, rien n'est oublié), choisit la réponse, la photo, le module, et traduit en néerlandais ;
 *  - `proposer` : l'assistant propose les questions d'une visite d'après son sujet (le nom du type, ce qui est tapé).
 * Claude PROPOSE seulement : rien n'est écrit, ni ici ni dans TF Buddy. Les lignes rendues deviennent des tâches de visite à créer,
 * écrites par l'assistant à sa dernière étape (vtEcrireFormulaire, lot 2), avec sa porte.
 * La clé reste au serveur (Anthropic::config) ; sans clé, l'écran met en forme lui-même, sans IA (miseEnFormeSimple).
 *
 * Route : POST /visites/questions-ia {mode: forme|proposer, texte, sujet, typeNom, modules: [noms]} → {questions: [{nom, nomNl, module,
 * reponse, photo, choix: [{fr, nl, ko}], unite, min, max}], remarque, modele} ; 422 demande illisible ; 503 sans clé ; 502 refus de l'IA.
 * Tests : php consultant/bin/tests_visites_questions_ia.php
 */

const VQ_MODES = ['forme', 'proposer'];
const VQ_TEXTE_MAX = 12000;   // caractères du texte collé
const VQ_LIGNES_MAX = 80;     // questions rendues au plus
const VQ_PROPOSER = 12;       // questions demandées à l'assistant
const VQ_MODULES_MAX = 20;    // noms de modules du type envoyés comme repères
const VQ_IA_JETONS = 8000;
const VQ_IA_DELAI_S = 90;
const VQ_PHOTOS = ['aucune', 'facultative', 'obligatoire'];
const VQ_REPONSES = ['etat', 'ouinon', 'note', 'pct', 'nombre', 'choix', 'multi', 'texte', 'aucune'];

/**
 * Le nom d'un contrôle au propre, la même règle que l'écran (suivi-assistant.js, nomPropre) : puce ou numéro de tête retirés,
 * espaces resserrés, apostrophe typographique, une espace avant « ? ! : ; », pas de point final, une majuscule en tête ; 190
 * caractères au plus (le nom d'une tâche TF Buddy, vtControleDemande).
 */
function vqNomPropre(string $s): string
{
    $s = (string) preg_replace('/[\x{00A0}\x{202F}\t]+/u', ' ', $s);
    $s = trim((string) preg_replace('/\s+/u', ' ', $s));
    $s = (string) preg_replace('/^(?:[•·*▪◦►✓☐□]+|[-–—>+]+(?=\s)|\(?\d{1,3}[.)°](?=\s)|\(?[a-zA-Z][.)](?=\s))\s*/u', '', $s);
    $s = str_replace("'", '’', $s);
    // Une espace avant « ? ! : ; » quand ils terminent un mot (pas dans une heure : « 11:00 »).
    $s = (string) preg_replace('/\s*([?!:;])(?=\s|$)/u', ' $1', $s);
    $s = (string) preg_replace('/\s*\.+$/u', '', $s);
    $s = trim($s);
    if ($s === '') { return ''; }
    $s = mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    return mb_substr($s, 0, 190);
}

/** Le schéma que la réponse de Claude suit (sortie JSON contrainte). */
function vqSchema(): array
{
    $txt = ['type' => 'string'];
    $nb = ['anyOf' => [['type' => 'number'], ['type' => 'null']]];
    return ['type' => 'object', 'additionalProperties' => false,
        'properties' => [
            'questions' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false,
                'properties' => [
                    'nom' => $txt + ['description' => 'Le contrôle en français, au propre, une phrase courte'],
                    'nomNl' => $txt + ['description' => 'Le même en néerlandais (Belgique)'],
                    'module' => $txt + ['description' => 'Le module (la partie de la visite) où il se range, deux ou trois mots'],
                    'reponse' => ['type' => 'string', 'enum' => VQ_REPONSES],
                    'photo' => ['type' => 'string', 'enum' => VQ_PHOTOS],
                    'choix' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false,
                        'properties' => ['fr' => $txt, 'nl' => $txt, 'ko' => ['type' => 'boolean', 'description' => 'Cette réponse est un écart']],
                        'required' => ['fr', 'nl', 'ko']]],
                    'unite' => $txt + ['description' => 'L’unité d’un nombre (°C, kg, min) ; vide sinon'],
                    'min' => $nb + ['description' => 'Borne basse d’un nombre conforme, null sinon'],
                    'max' => $nb + ['description' => 'Borne haute d’un nombre conforme, null sinon'],
                ],
                'required' => ['nom', 'nomNl', 'module', 'reponse', 'photo', 'choix', 'unite', 'min', 'max']]],
            'remarque' => $txt + ['description' => 'Une phrase pour le consultant si une ligne a été coupée, regroupée ou laissée de côté ; vide sinon'],
        ],
        'required' => ['questions', 'remarque']];
}

/** La consigne de Claude. */
const VQ_CONSIGNE = "Tu aides le siège d'un réseau de franchises de boulangerie-pâtisserie (L'Atelier By, Belgique) à écrire les"
    . " contrôles d'un type de visite de marque. Chaque contrôle devient une tâche TF Buddy que le consultant coche en magasin.\n"
    . "Règles de forme :\n"
    . "1. Un contrôle = une seule chose vérifiable. Une ligne qui en contient deux est coupée en deux contrôles.\n"
    . "2. Le nom est en français correct, court (12 mots au plus), sans numéro ni puce, une majuscule en tête, sans point final."
    . " Une question garde son point d'interrogation, précédé d'une espace (« Le comptoir est-il propre ? »). Sinon, un constat"
    . " à vérifier (« Vitrine froide entre 2 et 4 °C »).\n"
    . "3. La réponse : etat (OK / écart / N/A, par défaut), ouinon (une question fermée), note (une appréciation de 1 à 5),"
    . " pct (une part conforme), nombre (une mesure : unité, bornes min et max quand elles sont connues), choix ou multi (des"
    . " réponses nommées : donne-les, en marquant ko celles qui sont un écart), texte (une remarque libre), aucune (une consigne"
    . " sans réponse).\n"
    . "4. La photo : obligatoire quand la preuve se voit (présentation, propreté, affichage, étiquette), facultative quand elle"
    . " aide, aucune pour un chiffre, un document ou un échange.\n"
    . "5. Le module : regroupe les contrôles en parties de visite (Hygiène, Vitrine, Accueil, Production, Caisse…). Reprends un"
    . " module existant du type quand il convient ; sinon un nom court. Garde l'ordre des lignes à l'intérieur de chaque module.\n"
    . "6. nomNl : la traduction en néerlandais de Belgique, le même ton.\n"
    . "N'écris rien d'autre que le JSON demandé.";

/** Le texte envoyé à Claude pour une demande déjà lue (vqDemande). */
function vqTexte(array $d): string
{
    $repere = ($d['typeNom'] !== '' ? "Type de visite : " . $d['typeNom'] . "\n" : '')
        . ($d['modules'] !== [] ? "Modules existants du type : " . implode(', ', $d['modules']) . "\n" : '');
    if ($d['mode'] === 'forme') {
        return $repere . "Mets au propre les lignes ci-dessous, une par une, dans leur ordre. N'invente aucun contrôle, n'en oublie"
            . " aucun ; une ligne vide ou un titre de partie (« Hygiène : ») ne devient pas un contrôle mais peut nommer le module des"
            . " lignes qui suivent.\n\n<lignes>\n" . $d['texte'] . "\n</lignes>";
    }
    return $repere . "Propose " . VQ_PROPOSER . " contrôles pour cette visite, les plus utiles d'abord, sans doublon avec ce qui suit."
        . ($d['sujet'] !== '' ? "\nSujet de la visite : " . $d['sujet'] : '')
        . ($d['texte'] !== '' ? "\n\nDéjà écrits (à ne pas reprendre) :\n<lignes>\n" . $d['texte'] . "\n</lignes>" : '');
}

/** La demande lue et bornée, ou le message de refus (422). */
function vqDemande(array $b): array|string
{
    $mode = (string) ($b['mode'] ?? '');
    if (!in_array($mode, VQ_MODES, true)) { return 'Mode inconnu : forme ou proposer'; }
    $texte = trim(str_replace("\r", '', (string) ($b['texte'] ?? '')));
    if (mb_strlen($texte) > VQ_TEXTE_MAX) { return 'Texte trop long : ' . VQ_TEXTE_MAX . ' caractères au plus'; }
    $sujet = mb_substr(trim((string) ($b['sujet'] ?? '')), 0, 300);
    $typeNom = mb_substr(trim((string) ($b['typeNom'] ?? '')), 0, 80);
    if ($mode === 'forme' && $texte === '') { return 'Aucune question à mettre en forme'; }
    if ($mode === 'proposer' && $sujet === '' && $typeNom === '') { return 'Le sujet de la visite manque'; }
    $modules = [];
    foreach (is_array($b['modules'] ?? null) ? $b['modules'] : [] as $m) {
        $m = mb_substr(trim((string) $m), 0, 60);
        if ($m !== '' && !in_array($m, $modules, true)) { $modules[] = $m; }
        if (count($modules) >= VQ_MODULES_MAX) { break; }
    }
    return ['mode' => $mode, 'texte' => $texte, 'sujet' => $sujet, 'typeNom' => $typeNom, 'modules' => $modules];
}

/** Une question rendue par Claude, nettoyée ; null si elle n'a pas de nom. Ce qui ne va pas avec sa réponse tombe. */
function vqQuestion(mixed $q): ?array
{
    if (!is_array($q)) { return null; }
    $nom = vqNomPropre((string) ($q['nom'] ?? ''));
    if ($nom === '') { return null; }
    $reponse = in_array($q['reponse'] ?? null, VQ_REPONSES, true) ? (string) $q['reponse'] : 'etat';
    $photo = in_array($q['photo'] ?? null, VQ_PHOTOS, true) ? (string) $q['photo'] : 'aucune';
    $choix = [];
    if ($reponse === 'choix' || $reponse === 'multi') {
        foreach (is_array($q['choix'] ?? null) ? $q['choix'] : [] as $c) {
            $fr = is_array($c) ? mb_substr(trim((string) ($c['fr'] ?? '')), 0, 80) : '';
            if ($fr === '') { continue; }
            $x = ['fr' => $fr];
            $nl = mb_substr(trim((string) ($c['nl'] ?? '')), 0, 80);
            if ($nl !== '') { $x['nl'] = $nl; }
            if (!empty($c['ko'])) { $x['ko'] = true; }
            $choix[] = $x;
        }
        // Un choix sans réponses nommées ne se remplit pas : il redevient OK / écart / N/A.
        if (count($choix) < 2) { $reponse = 'etat'; $choix = []; }
    }
    $nombre = $reponse === 'nombre';
    $borne = static fn ($v) => $nombre && is_numeric($v) && is_finite((float) $v) ? (float) $v : null;
    $nl = vqNomPropre((string) ($q['nomNl'] ?? ''));
    return ['nom' => $nom, 'nomNl' => $nl, 'module' => mb_substr(vqNomPropre((string) ($q['module'] ?? '')), 0, 60) ?: 'Questions',
        'reponse' => $reponse, 'photo' => $photo, 'choix' => $choix,
        'unite' => $nombre ? mb_substr(trim((string) ($q['unite'] ?? '')), 0, 12) : '', 'min' => $borne($q['min'] ?? null), 'max' => $borne($q['max'] ?? null)];
}

/** POST /visites/questions-ia (siège seul) : voir l'en-tête. Rien n'est écrit. */
function wr_visites_questions_ia(): array
{
    $d = vqDemande(body());
    if (is_string($d)) { http_response_code(422); return ['error' => $d]; }
    if (!Anthropic::configured()) {
        http_response_code(503);
        return ['error' => 'Claude n’est pas branché : aucune clé Anthropic au serveur (Paramètres › Assistance IA).', 'sansCle' => true];
    }
    $r = Anthropic::json(VQ_CONSIGNE, vqTexte($d), vqSchema(), VQ_IA_JETONS, null, VQ_IA_DELAI_S);
    if (!is_array($r['json'] ?? null)) {
        http_response_code(502);
        return ['error' => 'Claude ne répond pas : ' . ($r['erreur'] ?? 'réponse vide') . '.'];
    }
    $out = [];
    $vus = [];
    foreach (is_array($r['json']['questions'] ?? null) ? $r['json']['questions'] : [] as $q) {
        $x = vqQuestion($q);
        if ($x === null) { continue; }
        $cle = mb_strtolower($x['nom']);
        if (isset($vus[$cle])) { continue; }
        $vus[$cle] = true;
        $out[] = $x;
        if (count($out) >= VQ_LIGNES_MAX) { break; }
    }
    if ($out === []) { http_response_code(502); return ['error' => 'Claude n’a rendu aucune question.']; }
    return ['ok' => true, 'mode' => $d['mode'], 'questions' => $out, 'remarque' => mb_substr(trim((string) ($r['json']['remarque'] ?? '')), 0, 400),
        'modele' => (string) ($r['modele'] ?? '')];
}
