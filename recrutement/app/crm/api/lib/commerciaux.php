<?php
declare(strict_types=1);

/*
 * Recrutement → Commerciaux (client, 18 nov. 2026 : « adapter le CRM pour le recrutement des consultants
 * commerciaux : poste lié à un formulaire Meta — un commercial FR / NL qui développe les B2B et les bureaux, qui
 * les engage sur le site web ; créer la feuille de mission, la rémunération ; recrutement simple et lean mais avec
 * étapes, e-mail, contact téléphonique, entrevues, contrat ; plusieurs commerciaux, un par secteur » ; maquette
 * docs/maquettes/consultants-commerciaux validée — le SUIVI de son travail se fera dans le Cockpit, pas ici).
 *
 * Un poste (crm_rc_postes) = un secteur, ses langues, son annonce et sa feuille de mission type ; un formulaire
 * Meta s'y relie dans Leads → Formulaires à valider (meta_forms[formId].poste). Une candidature (crm_rc_candidats)
 * suit des étapes simples ; son fil (crm_rc_fil) garde e-mails, appels, entrevues, notes ; ses entrevues
 * (crm_rc_entrevues) ont un compte rendu ; sa feuille de mission (JSON `mission`) dit le type de contrat et la
 * rémunération, et se rend en PDF FR | NL. Schéma et arrivée d'une candidature : commerciaux_leads.php (copie
 * partagée avec l'API franchise).
 */

require_once __DIR__ . '/commerciaux_leads.php';

const RC_ETAPES = ['recu', 'mail', 'tel', 'entrevue', 'contrat', 'engage', 'ecarte'];
const RC_ETAPES_FR = ['recu' => 'Reçu', 'mail' => 'E-mail', 'tel' => 'Contact tél.', 'entrevue' => 'Entrevue', 'contrat' => 'Contrat', 'engage' => 'Engagé', 'ecarte' => 'Écarté'];
const RC_CONTRATS = [
    'independant' => ['Indépendant · contrat de prestation (B2B)', 'Zelfstandige · dienstverleningsovereenkomst (B2B)'],
    'agent' => ['Agent commercial (loi du 13 avril 1995)', 'Handelsagent (wet van 13 april 1995)'],
    'flexi' => ['Flexi-job', 'Flexi-job'],
    'salarie_cdi' => ['Salarié · contrat à durée indéterminée', 'Werknemer · overeenkomst van onbepaalde duur'],
    'salarie_cdd' => ['Salarié · contrat à durée déterminée', 'Werknemer · overeenkomst van bepaalde duur'],
    'etudiant' => ['Étudiant jobiste', 'Jobstudent'],
];
const RC_MISSIONS_DEFAUT = [
    ['Prospecter les entreprises et les bureaux de son secteur (petits-déjeuners, réunions, cadeaux d’affaires).',
        'Bedrijven en kantoren in zijn sector prospecteren (ontbijten, vergaderingen, relatiegeschenken).'],
    ['Les inscrire comme clients professionnels sur le site web et les accompagner jusqu’à leur première commande.',
        'Ze als professionele klant inschrijven op de website en begeleiden tot hun eerste bestelling.'],
    ['Développer les vouchers et les commandes récurrentes des entreprises.',
        'Vouchers en terugkerende bestellingen van bedrijven ontwikkelen.'],
    ['Remettre les catalogues de la marque à ses prospects.',
        'De catalogi van het merk aan zijn prospecten bezorgen.'],
    ['Rendre compte de son activité dans l’application du commercial.',
        'Verslag uitbrengen over zijn activiteit in de app van de commercieel medewerker.'],
];

function rc_user(): string
{
    $u = crm_current_user();
    return (string) ($u['name'] ?? '');
}

/** La feuille de mission par défaut (le poste peut en régler une autre, la « feuille de mission type »). */
function rc_mission_defaut(array $poste = []): array
{
    return [
        'contrat' => 'independant', 'secteur' => (string) ($poste['secteur'] ?? ''), 'langues' => (string) ($poste['langues'] ?? 'fr,nl'),
        'debut' => '', 'dureeMois' => 6, 'heures' => '',
        'missions' => array_map(fn ($m) => $m[0], RC_MISSIONS_DEFAUT),
        'remu' => ['mode' => 'mixte', 'fixe' => null, 'fixeUnite' => 'mois', 'pct' => null, 'base' => 'apporte', 'pendantMois' => 12,
            'primeClient' => null, 'frais' => '', 'plafond' => null],
        'objectifs' => '', 'conditions' => '',
    ];
}

/** Nettoie une feuille de mission reçue du navigateur (clé absente = défaut). */
function rc_mission_propre($m, array $poste = []): array
{
    $d = rc_mission_defaut($poste);
    if (!is_array($m)) return $d;
    $txt = fn ($v, int $n) => mb_substr(trim((string) $v), 0, $n);
    $num = fn ($v) => is_numeric($v) && (float) $v >= 0 ? round((float) $v, 2) : null;
    $o = $d;
    if (isset(RC_CONTRATS[$m['contrat'] ?? ''])) $o['contrat'] = (string) $m['contrat'];
    foreach (['secteur' => 200, 'langues' => 20, 'heures' => 80, 'objectifs' => 1500, 'conditions' => 2000] as $k => $n) if (array_key_exists($k, $m)) $o[$k] = $txt($m[$k], $n);
    $o['debut'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($m['debut'] ?? '')) ? (string) $m['debut'] : '';
    if (array_key_exists('dureeMois', $m)) $o['dureeMois'] = max(0, min(120, (int) $m['dureeMois']));
    if (is_array($m['missions'] ?? null)) $o['missions'] = array_values(array_filter(array_map(fn ($x) => $txt($x, 300), $m['missions']), fn ($x) => $x !== ''));
    $r = is_array($m['remu'] ?? null) ? $m['remu'] : [];
    $o['remu'] = [
        'mode' => in_array($r['mode'] ?? '', ['fixe', 'commission', 'mixte'], true) ? $r['mode'] : $d['remu']['mode'],
        'fixe' => $num($r['fixe'] ?? null), 'fixeUnite' => in_array($r['fixeUnite'] ?? '', ['mois', 'heure', 'jour'], true) ? $r['fixeUnite'] : 'mois',
        'pct' => $num($r['pct'] ?? null), 'base' => in_array($r['base'] ?? '', ['apporte', 'secteur'], true) ? $r['base'] : 'apporte',
        'pendantMois' => max(0, min(120, (int) ($r['pendantMois'] ?? 12))),
        'primeClient' => $num($r['primeClient'] ?? null), 'frais' => $txt($r['frais'] ?? '', 300), 'plafond' => $num($r['plafond'] ?? null),
    ];
    return $o;
}

function rc_poste_out(array $p): array
{
    $mt = json_decode((string) ($p['mission_type'] ?? ''), true);
    return ['id' => (int) $p['id'], 'titre' => (string) $p['titre'], 'secteur' => (string) $p['secteur'], 'langues' => (string) $p['langues'],
        'annonce' => (string) ($p['annonce'] ?? ''), 'statut' => (string) $p['statut'],
        'missionType' => is_array($mt) ? rc_mission_propre($mt, $p) : rc_mission_defaut($p), 'creeLe' => (string) $p['cree_le']];
}

/** Les postes proposables à un formulaire Meta (Leads → Formulaires à valider) : tous sauf les fermés. */
function rc_postes_choix(): array
{
    rc_schema(db());
    $o = [];
    foreach (db()->query("SELECT id, titre, secteur, langues FROM crm_rc_postes WHERE statut <> 'ferme' ORDER BY titre") as $p) {
        $o[] = ['id' => (int) $p['id'], 'titre' => (string) $p['titre'], 'label' => trim($p['titre'] . ($p['secteur'] !== '' ? ' — ' . $p['secteur'] : ''))];
    }
    return $o;
}

function rc_cand_out(array $c): array
{
    $rep = json_decode((string) ($c['reponses'] ?? ''), true);
    $mi = json_decode((string) ($c['mission'] ?? ''), true);
    return ['id' => (int) $c['id'], 'posteId' => $c['poste_id'] !== null ? (int) $c['poste_id'] : null, 'nom' => (string) $c['nom'],
        'email' => (string) $c['email'], 'telephone' => (string) $c['telephone'], 'lang' => (string) $c['lang'], 'etape' => (string) $c['etape'],
        'motif' => (string) ($c['motif'] ?? ''), 'source' => (string) $c['source'], 'formName' => (string) ($c['form_name'] ?? ''),
        'reponses' => is_array($rep) ? $rep : [], 'mission' => is_array($mi) ? $mi : null,
        'missionEnvoyeLe' => (string) ($c['mission_envoye_le'] ?? ''), 'signeLe' => (string) ($c['signe_le'] ?? ''),
        'creeLe' => (string) $c['cree_le'], 'majLe' => (string) ($c['maj_le'] ?? ''),
        'derniere' => (string) ($c['derniere'] ?? ''), 'entrevue' => (string) ($c['entrevue'] ?? '')];
}

function rc_lire(): array
{
    rc_schema(db());
    $postes = array_map('rc_poste_out', db()->query('SELECT * FROM crm_rc_postes ORDER BY statut = \'ferme\', titre')->fetchAll());
    // Formulaires Meta reliés à chaque poste (réglage meta_forms ; nom tiré du journal des leads).
    $forms = [];
    $cfg = json_decode((string) setting('meta_forms'), true);
    if (is_array($cfg)) {
        $noms = [];
        try {
            foreach (db()->query("SELECT form_id, MAX(form_name) AS nom FROM crm_fl_meta_leads WHERE form_id IS NOT NULL GROUP BY form_id") as $r) $noms[(string) $r['form_id']] = (string) ($r['nom'] ?? '');
        } catch (Throwable $e) { /* journal absent */ }
        foreach ($cfg as $fid => $f) {
            $p = is_array($f) && is_numeric($f['poste'] ?? null) ? (int) $f['poste'] : 0;
            if ($p > 0) $forms[$p][] = ['id' => (string) $fid, 'nom' => $noms[(string) $fid] ?? '', 'lang' => (string) ($f['lang'] ?? '')];
        }
    }
    foreach ($postes as &$p) $p['formulaires'] = $forms[$p['id']] ?? [];
    unset($p);
    $c = db()->query("SELECT c.*,
            (SELECT MAX(f.le) FROM crm_rc_fil f WHERE f.cand_id = c.id) AS derniere,
            (SELECT MIN(e.quand) FROM crm_rc_entrevues e WHERE e.cand_id = c.id AND e.statut = 'prevue' AND e.quand >= NOW() - INTERVAL 2 HOUR) AS entrevue
        FROM crm_rc_candidats c ORDER BY c.cree_le DESC")->fetchAll();
    return ['ok' => true, 'postes' => $postes, 'candidats' => array_map('rc_cand_out', $c), 'etapes' => RC_ETAPES_FR,
        'contrats' => array_map(fn ($x) => $x[0], RC_CONTRATS), 'smsPret' => function_exists('sms_configured') && sms_configured()];
}

function rc_cand(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM crm_rc_candidats WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function rc_detail(int $id): array
{
    rc_schema(db());
    $c = rc_cand($id);
    if (!$c) return ['error' => 'introuvable', 'code' => 404];
    $fil = db()->prepare('SELECT id, type, texte, par, le FROM crm_rc_fil WHERE cand_id = ? ORDER BY le DESC, id DESC');
    $fil->execute([$id]);
    $ent = db()->prepare('SELECT * FROM crm_rc_entrevues WHERE cand_id = ? ORDER BY quand DESC');
    $ent->execute([$id]);
    return ['ok' => true, 'candidat' => rc_cand_out($c),
        'fil' => array_map(fn ($f) => ['id' => (int) $f['id'], 'type' => (string) $f['type'], 'texte' => (string) $f['texte'], 'par' => (string) ($f['par'] ?? ''), 'le' => (string) $f['le']], $fil->fetchAll()),
        'entrevues' => array_map(fn ($e) => ['id' => (int) $e['id'], 'quand' => (string) $e['quand'], 'lieu' => (string) $e['lieu'], 'avec' => (string) $e['avec'],
            'statut' => (string) $e['statut'], 'avis' => (string) $e['avis'], 'notes' => (string) ($e['notes'] ?? '')], $ent->fetchAll())];
}

/** Fait avancer l'étape sans jamais reculer (un e-mail après l'entrevue ne ramène pas à « E-mail »). */
function rc_avancer(int $id, string $etape): void
{
    $c = rc_cand($id);
    if (!$c || in_array($c['etape'], ['ecarte', 'engage'], true)) return;
    $ordre = array_flip(RC_ETAPES);
    if (($ordre[$etape] ?? 0) > ($ordre[$c['etape']] ?? 0)) {
        db()->prepare('UPDATE crm_rc_candidats SET etape = ?, maj_le = NOW() WHERE id = ?')->execute([$etape, $id]);
        rc_fil(db(), $id, 'etape', 'Étape : ' . RC_ETAPES_FR[$etape], rc_user());
    } else db()->prepare('UPDATE crm_rc_candidats SET maj_le = NOW() WHERE id = ?')->execute([$id]);
}

/* ---------------- e-mails types (textes fixes, relus — jamais d'IA) ---------------- */

function rc_date_texte(string $dt, string $lang): string
{
    $t = strtotime($dt);
    if (!$t) return '';
    $j = ['fr' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'], 'nl' => ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag']][$lang];
    $m = ['fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
        'nl' => ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december']][$lang];
    $h = date('G', $t) . ($lang === 'fr' ? ' h ' . date('i', $t) : '.' . date('i', $t) . ' uur');
    $h = str_replace([' h 00', '.00 uur'], [' h', ' uur'], $h);
    return $j[(int) date('w', $t)] . ' ' . (int) date('j', $t) . ' ' . $m[(int) date('n', $t) - 1] . ' ' . ($lang === 'fr' ? 'à ' : 'om ') . $h;
}

/*
 * Modèles d'e-mail de l'équipe (client, 19 nov. 2026 : « intégrer la possibilité d'envoyer un mail avec templates
 * dans les candidats commerciaux »). Table crm_rc_modeles : un nom, l'objet et le texte en FR (et en NL, facultatif),
 * l'étape où passe la candidature après l'envoi (`suite`) et la feuille de mission jointe d'office. Variables :
 * {prenom} {nom} {poste} {secteur} {date_entrevue} {lieu_entrevue} {moi}. Les quatre e-mails d'avant (merci,
 * entrevue, feuille de mission, réponse négative) sont posés UNE fois comme modèles (drapeau rc_modeles_2026_11,
 * colonne `base`), modifiables comme les autres. Jamais d'IA : une candidature néerlandophone reçoit la version NL
 * du modèle, sinon la française (dit à l'écran).
 */
const RC_VARIABLES = ['prenom', 'nom', 'poste', 'secteur', 'date_entrevue', 'lieu_entrevue', 'moi'];
const RC_MODELES_BASE = [
    ['merci', 'Merci — quand vous appeler ?', 'mail', 0,
        'Votre candidature — {poste}', "Bonjour {prenom},\n\nMerci pour votre candidature au poste « {poste} ». Nous aimerions en parler avec vous au téléphone.\n\nQuand pouvons-nous vous appeler ? Répondez simplement à cet e-mail avec deux ou trois moments qui vous conviennent.\n\nBien à vous,\n{moi}\nL’Atelier By",
        'Uw sollicitatie — {poste}', "Beste {prenom},\n\nBedankt voor uw sollicitatie voor de functie « {poste} ». We bespreken dit graag telefonisch met u.\n\nWanneer mogen we u bellen? Antwoord gewoon op deze e-mail met twee of drie momenten die u passen.\n\nMet vriendelijke groeten,\n{moi}\nL’Atelier By"],
    ['entrevue', 'Invitation à une entrevue', 'entrevue', 0,
        'Entrevue — {poste}', "Bonjour {prenom},\n\nMerci pour notre échange. Nous vous proposons une entrevue le {date_entrevue} ({lieu_entrevue}).\n\nPouvez-vous nous confirmer votre présence en répondant à cet e-mail ?\n\nBien à vous,\n{moi}\nL’Atelier By",
        'Gesprek — {poste}', "Beste {prenom},\n\nBedankt voor ons gesprek. We stellen u een afspraak voor op {date_entrevue} ({lieu_entrevue}).\n\nKunt u uw aanwezigheid bevestigen door op deze e-mail te antwoorden?\n\nMet vriendelijke groeten,\n{moi}\nL’Atelier By"],
    ['mission', 'Envoi de la feuille de mission', 'contrat', 1,
        'Votre feuille de mission — {poste}', "Bonjour {prenom},\n\nVous trouverez en pièce jointe votre feuille de mission : le secteur, les missions, le type de contrat et la rémunération dont nous avons parlé.\n\nRelisez-la tranquillement et dites-nous si tout est correct ; nous préparerons ensuite le contrat à signer.\n\nBien à vous,\n{moi}\nL’Atelier By",
        'Uw opdrachtomschrijving — {poste}', "Beste {prenom},\n\nIn bijlage vindt u uw opdrachtomschrijving: de sector, de taken, het type overeenkomst en de vergoeding die we besproken hebben.\n\nLees ze rustig na en laat ons weten of alles klopt; daarna bereiden we de overeenkomst voor om te ondertekenen.\n\nMet vriendelijke groeten,\n{moi}\nL’Atelier By"],
    ['refus', 'Réponse négative', 'ecarte', 0,
        'Votre candidature — {poste}', "Bonjour {prenom},\n\nMerci pour l’intérêt que vous portez à L’Atelier By et pour le temps que vous nous avez consacré. Nous ne donnerons pas suite à votre candidature pour le poste « {poste} ».\n\nNous vous souhaitons beaucoup de succès dans vos projets.\n\nBien à vous,\n{moi}\nL’Atelier By",
        'Uw sollicitatie — {poste}', "Beste {prenom},\n\nBedankt voor uw interesse in L’Atelier By en voor de tijd die u ons gegeven hebt. We gaan niet verder met uw sollicitatie voor de functie « {poste} ».\n\nWe wensen u veel succes met uw projecten.\n\nMet vriendelijke groeten,\n{moi}\nL’Atelier By"],
];

/* Les SMS de départ (client, 19 nov. 2026 : « rajoute aussi l'envoi de SMS avec templates »). Tout en GSM-7 : 1 SMS. */
const RC_SMS_BASE = [
    ['sms_merci', 'SMS · Merci, je vous appelle',
        "Bonjour {prenom}, merci pour votre candidature au poste {poste}. Je vous appelle prochainement. {moi} - L'Atelier By",
        "Beste {prenom}, bedankt voor uw sollicitatie voor de functie {poste}. Ik bel u binnenkort op. {moi} - L'Atelier By"],
    ['sms_manque', 'SMS · Appel manqué',
        "Bonjour {prenom}, j'ai essayé de vous joindre pour votre candidature ({poste}). Quand puis-je vous rappeler ? {moi} - L'Atelier By",
        "Beste {prenom}, ik heb geprobeerd u te bereiken over uw sollicitatie ({poste}). Wanneer mag ik u terugbellen? {moi} - L'Atelier By"],
    ['sms_entrevue', 'SMS · Rappel de l\'entrevue',
        "Bonjour {prenom}, je vous rappelle notre entrevue le {date_entrevue} ({lieu_entrevue}). A bientot ! {moi} - L'Atelier By",
        "Beste {prenom}, ik herinner u aan ons gesprek op {date_entrevue} ({lieu_entrevue}). Tot dan! {moi} - L'Atelier By"],
];

function rc_modeles_schema(): void
{
    static $ok = false;
    if ($ok) return;
    $ok = true;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_rc_modeles (
        id INT AUTO_INCREMENT PRIMARY KEY, nom VARCHAR(120) NOT NULL, objet_fr VARCHAR(200) NOT NULL DEFAULT '',
        texte_fr TEXT NULL, objet_nl VARCHAR(200) NOT NULL DEFAULT '', texte_nl TEXT NULL, suite VARCHAR(12) NOT NULL DEFAULT 'mail',
        mission TINYINT NOT NULL DEFAULT 0, base VARCHAR(16) NULL, uses INT NOT NULL DEFAULT 0, used_at DATETIME NULL,
        par VARCHAR(160) NULL, maj_le DATETIME NULL, canal VARCHAR(5) NOT NULL DEFAULT 'mail') DEFAULT CHARSET=utf8mb4");
    // La table d'avant le 19 nov. 2026 n'avait que des e-mails.
    if ((string) setting('rc_modeles_sms_2026_11') === '') {
        if (!db()->query("SHOW COLUMNS FROM crm_rc_modeles LIKE 'canal'")->fetch()) {
            db()->exec("ALTER TABLE crm_rc_modeles ADD COLUMN canal VARCHAR(5) NOT NULL DEFAULT 'mail'");
        }
        $st = db()->prepare("INSERT INTO crm_rc_modeles (nom, objet_fr, texte_fr, objet_nl, texte_nl, suite, mission, base, par, maj_le, canal)
                             VALUES (?, '', ?, '', ?, '', 0, ?, 'Modèle de départ', NOW(), 'sms')");
        $deja = db()->prepare('SELECT COUNT(*) FROM crm_rc_modeles WHERE base = ? OR nom = ?');
        foreach (RC_SMS_BASE as [$k, $nom, $fr, $nl]) {
            $deja->execute([$k, $nom]);
            if (!(int) $deja->fetchColumn()) $st->execute([$nom, $fr, $nl, $k]);
        }
        setting_put('rc_modeles_sms_2026_11', date('c'));
    }
    if ((string) setting('rc_modeles_2026_11') !== '') return;
    if ((int) db()->query('SELECT COUNT(*) FROM crm_rc_modeles')->fetchColumn() === 0) {
        $st = db()->prepare('INSERT INTO crm_rc_modeles (nom, objet_fr, texte_fr, objet_nl, texte_nl, suite, mission, base, par, maj_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
        foreach (RC_MODELES_BASE as [$k, $nom, $suite, $mi, $ofr, $tfr, $onl, $tnl]) $st->execute([$nom, $ofr, $tfr, $onl, $tnl, $suite, $mi, $k, 'Modèle de départ']);
    }
    setting_put('rc_modeles_2026_11', date('c'));
}

function rc_modele_out(array $m): array
{
    return ['id' => (int) $m['id'], 'nom' => (string) $m['nom'], 'objetFr' => (string) $m['objet_fr'], 'texteFr' => (string) ($m['texte_fr'] ?? ''),
        'objetNl' => (string) $m['objet_nl'], 'texteNl' => (string) ($m['texte_nl'] ?? ''), 'suite' => (string) $m['suite'],
        'mission' => (bool) $m['mission'], 'base' => (string) ($m['base'] ?? ''), 'uses' => (int) $m['uses'], 'usedAt' => (string) ($m['used_at'] ?? ''),
        'par' => (string) ($m['par'] ?? ''), 'majLe' => (string) ($m['maj_le'] ?? ''), 'canal' => (string) ($m['canal'] ?? 'mail')];
}

/** Tous les modèles, le dernier servi en tête (puis le plus servi, puis le nom). */
function rc_modeles_tous(): array
{
    rc_modeles_schema();
    return array_map('rc_modele_out', db()->query('SELECT * FROM crm_rc_modeles ORDER BY used_at IS NULL, used_at DESC, uses DESC, nom')->fetchAll());
}

function rc_modele(int $id): ?array
{
    rc_modeles_schema();
    $st = db()->prepare('SELECT * FROM crm_rc_modeles WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Les valeurs des variables pour une candidature, dans sa langue (fr | nl). */
function rc_variables(array $c, string $lang): array
{
    $p = db()->prepare('SELECT titre, secteur FROM crm_rc_postes WHERE id = ?');
    $p->execute([(int) $c['poste_id']]);
    $poste = $p->fetch() ?: ['titre' => '', 'secteur' => ''];
    $e = db()->prepare("SELECT quand, lieu FROM crm_rc_entrevues WHERE cand_id = ? AND statut = 'prevue' ORDER BY quand DESC LIMIT 1");
    $e->execute([(int) $c['id']]);
    $ent = $e->fetch();
    return [
        'prenom' => trim(explode(' ', trim((string) $c['nom']))[0] ?? ''),
        'nom' => trim((string) $c['nom']),
        'poste' => (string) $poste['titre'],
        'secteur' => (string) $poste['secteur'],
        'date_entrevue' => $ent ? rc_date_texte((string) $ent['quand'], $lang) : ($lang === 'fr' ? '[date et heure]' : '[datum en uur]'),
        'lieu_entrevue' => $ent && trim((string) $ent['lieu']) !== '' ? (string) $ent['lieu'] : ($lang === 'fr' ? '[lieu ou lien de la visio]' : '[plaats of videolink]'),
        'moi' => trim(explode(' ', rc_user())[0] ?? '') ?: 'L’Atelier By',
    ];
}

/** Remplace les variables ; « Bonjour {prenom}, » sans prénom devient « Bonjour, ». */
function rc_remplir(string $t, array $v): string
{
    // Une variable vide part avec l'espace qui la précède ; la ponctuation française (« appeler ? ») reste intacte.
    foreach ($v as $k => $x) $t = $x === '' ? preg_replace('/[ \t]*\{' . $k . '\}/u', '', $t) : str_replace('{' . $k . '}', $x, $t);
    return $t;
}

/** Un modèle composé pour une candidature : sa langue (NL si la version NL existe, sinon le français, `repli`). */
function rc_composer(array $m, array $c): array
{
    $veut = $c['lang'] === 'nl' ? 'nl' : 'fr';
    $sms = ($m['canal'] ?? 'mail') === 'sms';
    $lang = $veut === 'nl' && trim((string) ($m['texte_nl'] ?? '')) !== '' && ($sms || trim((string) $m['objet_nl']) !== '') ? 'nl' : 'fr';
    $v = rc_variables($c, $lang);
    return ['objet' => rc_remplir((string) $m['objet_' . $lang], $v), 'texte' => rc_remplir((string) ($m['texte_' . $lang] ?? ''), $v),
        'lang' => $lang, 'repli' => $lang !== $veut];
}

/** Les modèles composés pour une candidature (fenêtre « E-mail » de la fiche). */
function rc_modeles(int $id): array
{
    $c = rc_cand($id);
    if (!$c) return ['error' => 'introuvable', 'code' => 404];
    rc_modeles_schema();
    $o = [];
    foreach (db()->query('SELECT * FROM crm_rc_modeles ORDER BY used_at IS NULL, used_at DESC, uses DESC, nom')->fetchAll() as $m) {
        $x = rc_composer($m, $c);
        $o[] = ['id' => (int) $m['id'], 'k' => (string) ($m['base'] ?? ''), 'nom' => (string) $m['nom'], 'suite' => (string) $m['suite'],
            'mission' => (bool) $m['mission'], 'canal' => (string) ($m['canal'] ?? 'mail')] + $x;
    }
    return ['ok' => true, 'lang' => $c['lang'] === 'nl' ? 'nl' : 'fr', 'modeles' => $o];
}

/** Un texte écrit pour une candidature redevient générique : son nom, son prénom, le poste, le secteur, mon prénom. */
function rc_generaliser(string $t, array $c): string
{
    $v = rc_variables($c, $c['lang'] === 'nl' ? 'nl' : 'fr');
    foreach (['nom', 'poste', 'secteur'] as $k) if (mb_strlen($v[$k]) >= 3) $t = str_replace($v[$k], '{' . $k . '}', $t);
    if (mb_strlen($v['prenom']) >= 3) $t = preg_replace('/(?<![\p{L}{])' . preg_quote($v['prenom'], '/') . '(?![\p{L}}])/u', '{prenom}', $t);
    if ($v['moi'] !== 'L’Atelier By') $t = preg_replace('/^' . preg_quote($v['moi'], '/') . '$/mu', '{moi}', $t);
    return $t;
}

/** Enregistre un modèle (création ou modification ; clé absente = conservée). */
function rc_modele_ecrire(int $id, array $b): array
{
    rc_modeles_schema();
    $m = $id ? rc_modele($id) : null;
    if ($id && !$m) return ['error' => 'introuvable', 'message' => 'Modèle introuvable.', 'code' => 404];
    $val = fn (string $k, string $col, int $max) => array_key_exists($k, $b) ? mb_substr(trim((string) $b[$k]), 0, $max) : (string) ($m[$col] ?? '');
    $nom = $val('nom', 'nom', 120);
    $ofr = $val('objetFr', 'objet_fr', 200); $tfr = $val('texteFr', 'texte_fr', 20000);
    $onl = $val('objetNl', 'objet_nl', 200); $tnl = $val('texteNl', 'texte_nl', 20000);
    // « Enregistrer comme modèle » depuis un e-mail composé pour quelqu'un : le texte redevient générique.
    if (!empty($b['candId']) && ($c = rc_cand((int) $b['candId']))) {
        foreach (['ofr', 'tfr', 'onl', 'tnl'] as $k) $$k = rc_generaliser($$k, $c);
    }
    $smsNeuf = !$m && ($b['canal'] ?? '') === 'sms';
    $suite = array_key_exists('suite', $b) ? (in_array($b['suite'], ['', 'mail', 'tel', 'entrevue', 'contrat', 'ecarte'], true) ? (string) $b['suite'] : 'mail') : (string) ($m['suite'] ?? ($smsNeuf ? '' : 'mail'));
    $mission = array_key_exists('mission', $b) ? (int) !empty($b['mission']) : (int) ($m['mission'] ?? 0);
    $canal = $m ? (string) ($m['canal'] ?? 'mail') : (($b['canal'] ?? '') === 'sms' ? 'sms' : 'mail');
    if ($canal === 'sms') { $ofr = ''; $onl = ''; $mission = 0; }
    if ($nom === '') return ['error' => 'nom', 'message' => 'Donnez un nom au modèle.', 'code' => 422];
    if ($canal === 'sms' && $tfr === '') return ['error' => 'fr', 'message' => 'Le texte en français est requis.', 'code' => 422];
    if ($canal === 'mail' && ($ofr === '' || $tfr === '')) return ['error' => 'fr', 'message' => 'L’objet et le texte en français sont requis.', 'code' => 422];
    if ($canal === 'mail' && ($onl === '') !== ($tnl === '')) return ['error' => 'nl', 'message' => 'Version néerlandaise : l’objet ET le texte, ou aucun des deux.', 'code' => 422];
    $st = db()->prepare('SELECT id FROM crm_rc_modeles WHERE nom = ? AND id <> ?');
    $st->execute([$nom, $id]);
    if ($st->fetchColumn()) return ['error' => 'doublon', 'message' => "Un modèle s’appelle déjà « $nom ».", 'code' => 409];
    $vals = [$nom, $ofr, $tfr, $onl, $tnl !== '' ? $tnl : null, $suite, $mission, rc_user()];
    if (!$id) $vals[] = $canal;
    if ($id) db()->prepare('UPDATE crm_rc_modeles SET nom = ?, objet_fr = ?, texte_fr = ?, objet_nl = ?, texte_nl = ?, suite = ?, mission = ?, par = ?, maj_le = NOW() WHERE id = ?')->execute([...$vals, $id]);
    else {
        db()->prepare('INSERT INTO crm_rc_modeles (nom, objet_fr, texte_fr, objet_nl, texte_nl, suite, mission, par, maj_le, canal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)')->execute($vals);
        $id = (int) db()->lastInsertId();
    }
    return ['ok' => true, 'id' => $id, 'modeles' => rc_modeles_tous(), 'variables' => RC_VARIABLES];
}

function rc_modele_servi(int $id): void
{
    if ($id > 0) db()->prepare('UPDATE crm_rc_modeles SET uses = uses + 1, used_at = NOW() WHERE id = ?')->execute([$id]);
}

/** Ce que l'envoi fait de la candidature : l'étape du modèle (une feuille de mission jointe = « Contrat »). */
function rc_apres_envoi(int $id, string $suite, bool $mission, string $par): void
{
    if ($mission) {
        db()->prepare('UPDATE crm_rc_candidats SET mission_envoye_le = NOW() WHERE id = ?')->execute([$id]);
        rc_avancer($id, 'contrat');
    } elseif ($suite === 'ecarte') {
        $st = db()->prepare("UPDATE crm_rc_candidats SET etape = 'ecarte', motif = COALESCE(motif, 'Refus envoyé'), maj_le = NOW() WHERE id = ? AND etape <> 'ecarte'");
        $st->execute([$id]);
        if ($st->rowCount()) rc_fil(db(), $id, 'etape', 'Étape : Écarté', $par);
    } elseif ($suite !== '') rc_avancer($id, $suite);
    else db()->prepare('UPDATE crm_rc_candidats SET maj_le = NOW() WHERE id = ?')->execute([$id]);
}

/** Le mobile d'une candidature en E.164, ou la raison pour laquelle un SMS n'y arrivera pas. */
function rc_mobile(array $c): array
{
    $num = sms_e164((string) $c['telephone']);
    if ($num === '') return ['', 'sans téléphone'];
    if (!sms_mobile($num)) return ['', 'numéro fixe'];
    return [$num, ''];
}

/**
 * Un SMS à une candidature (client, 19 nov. 2026 : « rajoute aussi l'envoi de SMS avec templates »). La copie de
 * supervision part après (comme POST /sms) ; le SMS est tracé au fil ; le modèle servi remonte en tête de la liste
 * et pose son étape (`suite`, vide d'office pour un SMS).
 */
function rc_sms_envoyer(array $c, string $texte, ?array $tpl, string $par, string $note = ''): array
{
    [$num, $raison] = rc_mobile($c);
    if ($num === '') return ['ok' => false, 'error' => $raison];
    $r = sms_api_send($num, $texte);
    if (!$r['ok']) return ['ok' => false, 'error' => (string) ($r['error'] ?? 'échec SMSAPI')];
    $bcc = sms_bcc();
    if ($bcc !== '' && $bcc !== $num) sms_api_send($bcc, sms_copie_texte((string) $c['nom'], $num, $texte));
    rc_fil(db(), (int) $c['id'], 'sms', '💬 SMS au ' . $num . $note . ($tpl ? ' · modèle « ' . $tpl['nom'] . ' »' : '') . "\n\n" . $texte, $par);
    if ($tpl) rc_apres_envoi((int) $c['id'], (string) $tpl['suite'], false, $par);
    else db()->prepare('UPDATE crm_rc_candidats SET maj_le = NOW() WHERE id = ?')->execute([(int) $c['id']]);
    return ['ok' => true, 'to' => $num];
}

/** Le même SMS à plusieurs candidatures, chacune dans sa langue ($apercu : la composition pour la première). */
function rc_sms_groupe(array $b, string $par): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($b['ids'] ?? [])))));
    if (!$ids) return ['error' => 'ids', 'message' => 'Aucun destinataire.', 'code' => 422];
    if (count($ids) > 20) return ['error' => 'lot', 'message' => '20 destinataires au plus par appel.', 'code' => 422];
    $m = ['canal' => 'sms', 'objet_fr' => '', 'objet_nl' => '', 'texte_fr' => trim((string) ($b['texteFr'] ?? '')), 'texte_nl' => trim((string) ($b['texteNl'] ?? ''))];
    if ($m['texte_fr'] === '') return ['error' => 'vide', 'message' => 'Le texte en français est requis.', 'code' => 422];
    $modeleId = (int) ($b['modeleId'] ?? 0);
    $tpl = $modeleId ? rc_modele($modeleId) : null;
    if (!empty($b['apercu'])) {
        $c = rc_cand($ids[0]);
        if (!$c) return ['error' => 'introuvable', 'code' => 404];
        return ['ok' => true, 'apercu' => rc_composer($m, $c) + ['nom' => (string) $c['nom']]];
    }
    if (!sms_configured()) return ['error' => 'sms', 'message' => 'SMS non connecté (Paramètres → Connexions → SMS).', 'code' => 422];
    $envoyes = 0; $echecs = [];
    foreach ($ids as $id) {
        $c = rc_cand($id);
        if (!$c) continue;
        $x = rc_composer($m, $c);
        $r = rc_sms_envoyer($c, $x['texte'], $tpl, $par, ' · envoi groupé');
        if ($r['ok']) $envoyes++;
        else $echecs[] = ['id' => $id, 'nom' => (string) ($c['nom'] ?: $c['email']), 'raison' => $r['error']];
    }
    if ($envoyes && $modeleId) rc_modele_servi($modeleId);
    return ['ok' => true, 'envoyes' => $envoyes, 'echecs' => $echecs];
}

/**
 * Un e-mail à plusieurs candidatures (« ✉ Écrire aux N ») : le même modèle, composé pour chacune dans sa langue
 * (la version NL de la fenêtre si elle est remplie, sinon le français). Jamais de feuille de mission jointe (elle
 * est personnelle). $apercu : rien ne part, la composition pour la première candidature est rendue.
 */
function rc_mail_groupe(array $b, string $par): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($b['ids'] ?? [])))));
    if (!$ids) return ['error' => 'ids', 'message' => 'Aucun destinataire.', 'code' => 422];
    if (count($ids) > 20) return ['error' => 'lot', 'message' => '20 destinataires au plus par appel.', 'code' => 422];
    $m = ['objet_fr' => trim((string) ($b['objetFr'] ?? '')), 'texte_fr' => trim((string) ($b['texteFr'] ?? '')),
        'objet_nl' => trim((string) ($b['objetNl'] ?? '')), 'texte_nl' => trim((string) ($b['texteNl'] ?? ''))];
    if ($m['objet_fr'] === '' || $m['texte_fr'] === '') return ['error' => 'vide', 'message' => 'L’objet et le texte en français sont requis.', 'code' => 422];
    $modeleId = (int) ($b['modeleId'] ?? 0);
    $tpl = $modeleId ? rc_modele($modeleId) : null;
    $suite = $tpl ? (string) $tpl['suite'] : 'mail';
    if ($suite === 'contrat') $suite = 'mail';
    if (!empty($b['apercu'])) {
        $c = rc_cand($ids[0]);
        if (!$c) return ['error' => 'introuvable', 'code' => 404];
        return ['ok' => true, 'apercu' => rc_composer($m, $c) + ['nom' => (string) $c['nom']]];
    }
    if (!function_exists('smtp_configured') || !smtp_configured()) return ['error' => 'smtp', 'message' => 'E-mail non connecté (Paramètres → Connexions → E-mail).', 'code' => 422];
    $envoyes = 0; $echecs = [];
    foreach ($ids as $id) {
        $c = rc_cand($id);
        if (!$c) continue;
        $nom = (string) ($c['nom'] ?: $c['email']);
        if ($c['email'] === '') { $echecs[] = ['id' => $id, 'nom' => $nom, 'raison' => 'sans e-mail']; continue; }
        $x = rc_composer($m, $c);
        $err = null;
        if (!smtp_send((string) $c['email'], $x['objet'], $x['texte'], $err, [], text_to_email_html($x['texte'], $x['lang']))) {
            $echecs[] = ['id' => $id, 'nom' => $nom, 'raison' => $err ?: 'échec SMTP'];
            continue;
        }
        rc_fil(db(), $id, 'mail', '✉ ' . $x['objet'] . ' · envoi groupé' . ($tpl ? ' · modèle « ' . $tpl['nom'] . ' »' : '') . "\n\n" . $x['texte'], $par);
        rc_apres_envoi($id, $suite, false, $par);
        $envoyes++;
    }
    if ($envoyes && $modeleId) rc_modele_servi($modeleId);
    return ['ok' => true, 'envoyes' => $envoyes, 'echecs' => $echecs];
}

/* ---------------- feuille de mission (PDF) ---------------- */

function rc_eur(?float $v, string $lang): string
{
    if ($v === null) return '…';
    $s = number_format($v, fmod($v, 1.0) == 0.0 ? 0 : 2, ',', $lang === 'fr' ? "\u{202F}" : '.');
    return $s . "\u{00A0}€";
}

/** Les phrases de la rémunération (FR ou NL). */
function rc_remu_phrases(array $r, string $lang): array
{
    $fr = $lang === 'fr';
    $pct = fn ($v) => $v === null ? '…' : str_replace('.', ',', (string) (float) $v) . "\u{00A0}%";
    $unite = ['mois' => [$fr ? 'par mois' : 'per maand'], 'heure' => [$fr ? 'de l’heure' : 'per uur'], 'jour' => [$fr ? 'par jour presté' : 'per gewerkte dag']][$r['fixeUnite']][0];
    $o = [];
    if ($r['mode'] !== 'commission') $o[] = ($fr ? 'Rémunération fixe : ' : 'Vaste vergoeding: ') . rc_eur($r['fixe'], $lang) . ' ' . $unite . ($fr ? ' (hors TVA pour un indépendant, brut pour un salarié).' : ' (excl. btw voor een zelfstandige, bruto voor een werknemer).');
    if ($r['mode'] !== 'fixe') {
        $base = $r['base'] === 'secteur'
            ? ($fr ? 'du chiffre d’affaires HT réalisé avec les clients professionnels de son secteur' : 'van de omzet excl. btw gerealiseerd met de professionele klanten van zijn sector')
            : ($fr ? 'du chiffre d’affaires HT réalisé avec les clients professionnels qu’il a apportés' : 'van de omzet excl. btw gerealiseerd met de professionele klanten die hij heeft aangebracht');
        $duree = $r['pendantMois'] > 0
            ? ($fr ? ", pendant {$r['pendantMois']} mois à compter de la première commande de chaque client" : ", gedurende {$r['pendantMois']} maanden vanaf de eerste bestelling van elke klant")
            : ($fr ? ', aussi longtemps que dure la mission' : ', zolang de opdracht loopt');
        $o[] = ($fr ? 'Commission : ' : 'Commissie: ') . $pct($r['pct']) . ' ' . $base . $duree . '.';
    }
    if ($r['primeClient'] !== null && $r['primeClient'] > 0) $o[] = $fr ? 'Prime de ' . rc_eur($r['primeClient'], $lang) . ' par nouveau client professionnel qui passe sa première commande.' : 'Premie van ' . rc_eur($r['primeClient'], $lang) . ' per nieuwe professionele klant die zijn eerste bestelling plaatst.';
    if ($r['plafond'] !== null && $r['plafond'] > 0) $o[] = ($fr ? 'Plafond de la rémunération variable : ' : 'Plafond van de variabele vergoeding: ') . rc_eur($r['plafond'], $lang) . ($fr ? ' par mois.' : ' per maand.');
    if (trim($r['frais']) !== '') $o[] = ($fr ? 'Frais : ' : 'Kosten: ') . $r['frais'];
    $o[] = $fr ? 'La rémunération variable est calculée chaque mois sur les ventes enregistrées et payée le mois suivant.' : 'De variabele vergoeding wordt elke maand berekend op de geregistreerde verkopen en de maand nadien betaald.';
    return $o;
}

function rc_mission_html(array $c, array $poste, array $m, string $lang): string
{
    $fr = $lang === 'fr';
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $d = fn ($iso) => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $iso, $x) ? "$x[3]/$x[2]/$x[1]" : '…';
    $lg = ['fr' => $fr ? 'français' : 'Frans', 'nl' => $fr ? 'néerlandais' : 'Nederlands', 'en' => $fr ? 'anglais' : 'Engels'];
    $langues = implode($fr ? ' et ' : ' en ', array_map(fn ($x) => $lg[$x] ?? $x, array_filter(explode(',', $m['langues']))));
    $missions = $m['missions'];
    if (!$fr) {
        // Les missions par défaut ont leur version néerlandaise écrite ; une mission tapée à la main reste telle quelle.
        $nl = array_column(RC_MISSIONS_DEFAUT, 1, 0);
        $missions = array_map(fn ($x) => $nl[$x] ?? $x, $missions);
    }
    $duree = $m['dureeMois'] > 0 ? ($fr ? "{$m['dureeMois']} mois, renouvelable" : "{$m['dureeMois']} maanden, verlengbaar") : ($fr ? 'indéterminée' : 'onbepaald');
    $L = fn ($a, $b) => $fr ? $a : $b;
    $h = '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><style>'
        . '@page{size:A4;margin:13mm 16mm 14mm}body{font-family:Arial,Helvetica,sans-serif;color:#1C1A17;font-size:9.5pt;line-height:1.4}'
        . 'h1{font-size:16pt;font-weight:normal;margin:4mm 0 1mm}h2{font-size:9.5pt;color:#8D1D2C;text-transform:uppercase;letter-spacing:.05em;margin:4.5mm 0 1.5mm;page-break-after:avoid}'
        . 'table{width:100%;border-collapse:collapse}td{border-bottom:.25mm solid #E6E0D8;padding:1.2mm 2mm;vertical-align:top}td.l{color:#7A736A;width:48mm}'
        . 'ul{margin:0 0 0 5mm;padding:0}li{margin:.6mm 0}.gris{color:#7A736A;font-size:8.5pt}.sig td{border:.25mm solid #E6E0D8;height:24mm;width:50%;vertical-align:top}'
        . '.garde{page-break-inside:avoid}</style></head><body>'
        . '<table style="border:0"><tr><td style="border:0"><img src="img/logo.png" alt="L’Atelier By" style="height:9mm"></td>'
        . '<td style="border:0;text-align:right" class="gris">' . $e($L('Établie le ', 'Opgesteld op ')) . date('d/m/Y') . '</td></tr></table>'
        . '<h1>' . $e($L('Feuille de mission', 'Opdrachtomschrijving')) . ' · ' . $e($poste['titre'] ?? '') . '</h1>'
        . '<div class="gris">' . $e($L('Recrutement des commerciaux de L’Atelier By', 'Werving van commerciële medewerkers van L’Atelier By')) . '</div>'
        . '<h2>' . $e($L('Le commercial', 'De commercieel medewerker')) . '</h2><table>'
        . '<tr><td class="l">' . $e($L('Nom', 'Naam')) . '</td><td>' . $e($c['nom']) . '</td></tr>'
        . ($c['email'] !== '' ? '<tr><td class="l">E-mail</td><td>' . $e($c['email']) . '</td></tr>' : '')
        . ($c['telephone'] !== '' ? '<tr><td class="l">' . $e($L('Téléphone', 'Telefoon')) . '</td><td>' . $e($c['telephone']) . '</td></tr>' : '')
        . '</table><h2>' . $e($L('La mission', 'De opdracht')) . '</h2><table>'
        . '<tr><td class="l">' . $e($L('Secteur', 'Sector')) . '</td><td>' . $e($m['secteur'] !== '' ? $m['secteur'] : '…') . '</td></tr>'
        . '<tr><td class="l">' . $e($L('Langues', 'Talen')) . '</td><td>' . $e($langues ?: '…') . '</td></tr>'
        . '<tr><td class="l">' . $e($L('Type de contrat', 'Type overeenkomst')) . '</td><td>' . $e(RC_CONTRATS[$m['contrat']][$fr ? 0 : 1]) . '</td></tr>'
        . '<tr><td class="l">' . $e($L('Début', 'Start')) . '</td><td>' . $e($d($m['debut'])) . '</td></tr>'
        . '<tr><td class="l">' . $e($L('Durée', 'Duur')) . '</td><td>' . $e($duree) . '</td></tr>'
        . ($m['heures'] !== '' ? '<tr><td class="l">' . $e($L('Temps de travail', 'Arbeidstijd')) . '</td><td>' . $e($m['heures']) . '</td></tr>' : '')
        . '</table><div class="garde"><h2>' . $e($L('Ses missions', 'Zijn taken')) . '</h2><ul>';
    foreach ($missions as $x) $h .= '<li>' . $e($x) . '</li>';
    $h .= '</ul></div>';
    if ($m['objectifs'] !== '') $h .= '<div class="garde"><h2>' . $e($L('Objectifs (indicatifs)', 'Doelstellingen (indicatief)')) . '</h2><div>' . nl2br($e($m['objectifs'])) . '</div></div>';
    $h .= '<div class="garde"><h2>' . $e($L('Rémunération', 'Vergoeding')) . '</h2><ul>';
    foreach (rc_remu_phrases($m['remu'], $lang) as $x) $h .= '<li>' . $e($x) . '</li>';
    $h .= '</ul></div>';
    if ($m['conditions'] !== '') $h .= '<div class="garde"><h2>' . $e($L('Conditions particulières', 'Bijzondere voorwaarden')) . '</h2><div>' . nl2br($e($m['conditions'])) . '</div></div>';
    $h .= '<div class="garde"><p class="gris" style="margin-top:4mm">' . $e($L(
        'Cette feuille de mission décrit la mission et la rémunération convenues. Elle accompagne le contrat correspondant au type retenu, qui seul engage les parties.',
        'Deze opdrachtomschrijving beschrijft de afgesproken opdracht en vergoeding. Ze hoort bij de overeenkomst van het gekozen type, die alleen de partijen verbindt.')) . '</p>'
        . '<table class="sig garde" style="margin-top:4mm"><tr><td>' . $e($L('Pour L’Atelier By', 'Voor L’Atelier By')) . '<br><span class="gris">' . $e($L('date et signature', 'datum en handtekening')) . '</span></td>'
        . '<td>' . $e($L('Le commercial', 'De commercieel medewerker')) . '<br><span class="gris">' . $e($L('date et signature', 'datum en handtekening')) . '</span></td></tr></table></div>'
        . '</body></html>';
    return $h;
}

function rc_mission_pdf(int $id, string $lang, ?string &$err, string &$nom): ?string
{
    $c = rc_cand($id);
    if (!$c) { $err = 'Candidature introuvable.'; return null; }
    $p = db()->prepare('SELECT * FROM crm_rc_postes WHERE id = ?');
    $p->execute([(int) $c['poste_id']]);
    $poste = $p->fetch() ?: ['titre' => '', 'secteur' => '', 'langues' => 'fr,nl'];
    $mt = json_decode((string) ($poste['mission_type'] ?? ''), true);
    $m = rc_mission_propre(json_decode((string) ($c['mission'] ?? ''), true) ?? (is_array($mt) ? $mt : null), $poste);
    require_once __DIR__ . '/docpdf.php';
    $pdf = docpdf_rendre(docpdf_integrer(rc_mission_html($c, $poste, $m, $lang === 'nl' ? 'nl' : 'fr')), $err);
    $nom = preg_replace('/[^\p{L}\p{N} ._-]+/u', '', (string) $c['nom']) . ($lang === 'nl' ? ' - Opdrachtomschrijving.pdf' : ' - Feuille de mission.pdf');
    return $pdf;
}

/* ---------------- routes ---------------- */

function rc_route(string $method, string $path): ?array
{
    rc_schema(db());
    $par = rc_user();
    if ($method === 'GET' && $path === '/commerciaux') return rc_lire();
    if ($method === 'GET' && $path === '/commerciaux/compte') {
        return ['ok' => true, 'n' => (int) db()->query("SELECT COUNT(*) FROM crm_rc_candidats WHERE etape = 'recu'")->fetchColumn()];
    }

    // Modèles d'e-mail de l'équipe
    if ($method === 'GET' && $path === '/commerciaux/modeles') return ['ok' => true, 'modeles' => rc_modeles_tous(), 'variables' => RC_VARIABLES];
    if ($method === 'POST' && $path === '/commerciaux/modeles') return rc_modele_ecrire(0, body());
    if (preg_match('#^/commerciaux/modeles/(\d+)$#', $path, $mm)) {
        if ($method === 'PUT') return rc_modele_ecrire((int) $mm[1], body());
        if ($method === 'DELETE') {
            rc_modeles_schema();
            db()->prepare('DELETE FROM crm_rc_modeles WHERE id = ?')->execute([(int) $mm[1]]);
            return ['ok' => true, 'modeles' => rc_modeles_tous(), 'variables' => RC_VARIABLES];
        }
    }
    if ($method === 'POST' && $path === '/commerciaux/mail-groupe') { rc_modeles_schema(); return rc_mail_groupe(body(), $par); }
    if ($method === 'POST' && $path === '/commerciaux/sms-groupe') { rc_modeles_schema(); return rc_sms_groupe(body(), $par); }

    // Postes
    if ($method === 'POST' && $path === '/commerciaux/postes' || $method === 'PUT' && preg_match('#^/commerciaux/postes/(\d+)$#', $path, $m)) {
        $b = body();
        $id = isset($m[1]) ? (int) $m[1] : 0;
        $titre = mb_substr(trim((string) ($b['titre'] ?? '')), 0, 160);
        if ($titre === '') return ['error' => 'titre', 'message' => 'Donnez un titre au poste.', 'code' => 422];
        $langues = implode(',', array_values(array_intersect(['fr', 'nl', 'en'], explode(',', (string) ($b['langues'] ?? 'fr,nl'))))) ?: 'fr';
        $statut = in_array($b['statut'] ?? '', ['ouvert', 'pourvu', 'ferme'], true) ? $b['statut'] : 'ouvert';
        $vals = [$titre, mb_substr(trim((string) ($b['secteur'] ?? '')), 0, 200), $langues, mb_substr(trim((string) ($b['annonce'] ?? '')), 0, 4000), $statut,
            json_encode(rc_mission_propre($b['missionType'] ?? null, ['secteur' => $b['secteur'] ?? '', 'langues' => $langues]), JSON_UNESCAPED_UNICODE)];
        if ($id) {
            $st = db()->prepare('UPDATE crm_rc_postes SET titre = ?, secteur = ?, langues = ?, annonce = ?, statut = ?, mission_type = ?, maj_le = NOW() WHERE id = ?');
            $st->execute([...$vals, $id]);
        } else {
            db()->prepare('INSERT INTO crm_rc_postes (titre, secteur, langues, annonce, statut, mission_type, par) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([...$vals, $par]);
            $id = (int) db()->lastInsertId();
        }
        audit_log('commercial_poste', 'crm_rc_postes', (string) $id, ['titre' => $titre, 'statut' => $statut]);
        return rc_lire() + ['id' => $id];
    }
    if ($method === 'DELETE' && preg_match('#^/commerciaux/postes/(\d+)$#', $path, $m)) {
        $st = db()->prepare('SELECT COUNT(*) FROM crm_rc_candidats WHERE poste_id = ?');
        $st->execute([(int) $m[1]]);
        if ((int) $st->fetchColumn() > 0) return ['error' => 'candidats', 'message' => 'Ce poste a des candidatures : fermez-le plutôt (statut « Fermé »).', 'code' => 409];
        db()->prepare('DELETE FROM crm_rc_postes WHERE id = ?')->execute([(int) $m[1]]);
        return rc_lire();
    }

    // Candidatures
    if ($method === 'POST' && $path === '/commerciaux/candidats') {
        $b = body();
        if (trim((string) ($b['nom'] ?? '')) === '') return ['error' => 'nom', 'message' => 'Le nom est requis.', 'code' => 422];
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['error' => 'email', 'message' => 'Adresse e-mail illisible.', 'code' => 422];
        $r = rc_lead_enregistrer(db(), (int) ($b['posteId'] ?? 0), ['nom' => $b['nom'], 'email' => $email, 'telephone' => $b['telephone'] ?? '',
            'lang' => $b['lang'] ?? 'fr', 'source' => mb_substr(trim((string) ($b['source'] ?? '')), 0, 40), 'reponses' => [], 'par' => $par]);
        if ($r['statut'] === 'poste_absent') return ['error' => 'poste', 'message' => 'Choisissez un poste.', 'code' => 422];
        return rc_lire() + ['id' => $r['id'], 'statut' => $r['statut']];
    }
    if (!preg_match('#^/commerciaux/candidats/(\d+)(?:/([a-z-]+))?$#', $path, $m)) {
        if (preg_match('#^/commerciaux/entrevues/(\d+)$#', $path, $me) && in_array($method, ['PUT', 'DELETE'], true)) {
            $st = db()->prepare('SELECT * FROM crm_rc_entrevues WHERE id = ?');
            $st->execute([(int) $me[1]]);
            $en = $st->fetch();
            if (!$en) return ['error' => 'introuvable', 'code' => 404];
            if ($method === 'DELETE') {
                db()->prepare('DELETE FROM crm_rc_entrevues WHERE id = ?')->execute([(int) $me[1]]);
                rc_fil(db(), (int) $en['cand_id'], 'entrevue', 'Entrevue du ' . date('d/m/Y H:i', strtotime((string) $en['quand'])) . ' retirée.', $par);
                return rc_detail((int) $en['cand_id']);
            }
            $b = body();
            $quand = isset($b['quand']) && strtotime((string) $b['quand']) ? date('Y-m-d H:i:00', strtotime((string) $b['quand'])) : (string) $en['quand'];
            $statut = in_array($b['statut'] ?? '', ['prevue', 'faite', 'annulee'], true) ? $b['statut'] : (string) $en['statut'];
            $avis = in_array($b['avis'] ?? null, ['', 'favorable', 'reserve', 'defavorable'], true) ? $b['avis'] : (string) $en['avis'];
            db()->prepare('UPDATE crm_rc_entrevues SET quand = ?, lieu = ?, avec = ?, statut = ?, avis = ?, notes = ? WHERE id = ?')->execute([
                $quand, mb_substr(trim((string) ($b['lieu'] ?? $en['lieu'])), 0, 200), mb_substr(trim((string) ($b['avec'] ?? $en['avec'])), 0, 200),
                $statut, $avis, mb_substr((string) ($b['notes'] ?? $en['notes'] ?? ''), 0, 8000), (int) $me[1]]);
            if ($statut !== $en['statut'] || $avis !== $en['avis']) {
                $AV = ['favorable' => 'favorable', 'reserve' => 'réservé', 'defavorable' => 'défavorable'];
                rc_fil(db(), (int) $en['cand_id'], 'entrevue', 'Entrevue du ' . date('d/m/Y', strtotime($quand)) . ' : '
                    . ['prevue' => 'prévue', 'faite' => 'faite', 'annulee' => 'annulée'][$statut] . ($avis !== '' ? ' · avis ' . $AV[$avis] : '')
                    . (trim((string) ($b['notes'] ?? '')) !== '' ? "\n" . trim((string) $b['notes']) : ''), $par);
            }
            return rc_detail((int) $en['cand_id']);
        }
        return null;
    }
    $id = (int) $m[1];
    $act = $m[2] ?? '';
    $c = rc_cand($id);
    if (!$c) return ['error' => 'introuvable', 'message' => 'Candidature introuvable.', 'code' => 404];

    if ($method === 'GET' && $act === '') return rc_detail($id);
    if ($method === 'GET' && $act === 'modeles') return rc_modeles($id);
    if ($method === 'GET' && $act === 'mission') {
        $err = null; $nom = '';
        $pdf = rc_mission_pdf($id, (string) ($_GET['lang'] ?? $c['lang']), $err, $nom);
        if ($pdf === null) return ['error' => 'pdf', 'message' => $err ?: 'PDF impossible', 'code' => 500];
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . rawurlencode($nom) . '"; filename*=UTF-8\'\'' . rawurlencode($nom));
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
    if ($method === 'PUT' && $act === '') {
        $b = body();
        $set = []; $vals = []; $notes = [];
        foreach (['nom' => 200, 'telephone' => 40] as $k => $n) if (array_key_exists($k, $b)) { $set[] = "$k = ?"; $vals[] = mb_substr(trim((string) $b[$k]), 0, $n); }
        if (array_key_exists('email', $b)) {
            $em = strtolower(trim((string) $b['email']));
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) return ['error' => 'email', 'message' => 'Adresse e-mail illisible.', 'code' => 422];
            $set[] = 'email = ?'; $vals[] = $em;
        }
        if (in_array($b['lang'] ?? '', ['fr', 'nl', 'en'], true)) { $set[] = 'lang = ?'; $vals[] = $b['lang']; }
        if (array_key_exists('posteId', $b)) { $set[] = 'poste_id = ?'; $vals[] = is_numeric($b['posteId']) && (int) $b['posteId'] > 0 ? (int) $b['posteId'] : null; }
        if (in_array($b['etape'] ?? '', RC_ETAPES, true) && $b['etape'] !== $c['etape']) {
            $set[] = 'etape = ?'; $vals[] = $b['etape'];
            $set[] = 'motif = ?'; $vals[] = $b['etape'] === 'ecarte' ? mb_substr(trim((string) ($b['motif'] ?? '')), 0, 200) : null;
            $notes[] = 'Étape : ' . RC_ETAPES_FR[$b['etape']] . ($b['etape'] === 'ecarte' && trim((string) ($b['motif'] ?? '')) !== '' ? ' — ' . trim((string) $b['motif']) : '');
            if ($b['etape'] === 'engage' && $c['signe_le'] === null) { $set[] = 'signe_le = ?'; $vals[] = date('Y-m-d'); }
        }
        if (array_key_exists('mission', $b)) {
            $p = db()->prepare('SELECT secteur, langues FROM crm_rc_postes WHERE id = ?');
            $p->execute([(int) $c['poste_id']]);
            $set[] = 'mission = ?'; $vals[] = json_encode(rc_mission_propre($b['mission'], $p->fetch() ?: []), JSON_UNESCAPED_UNICODE);
            if ($c['mission'] === null) $notes[] = 'Feuille de mission préparée.';
        }
        if (array_key_exists('signeLe', $b)) {
            $sg = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $b['signeLe']) ? (string) $b['signeLe'] : null;
            $set[] = 'signe_le = ?'; $vals[] = $sg;
            $notes[] = $sg ? 'Contrat signé le ' . date('d/m/Y', strtotime($sg)) . '.' : 'Date de signature retirée.';
            if ($sg && !in_array($c['etape'], ['engage', 'ecarte'], true) && !isset($b['etape'])) { $set[] = 'etape = ?'; $vals[] = 'engage'; $notes[] = 'Étape : Engagé'; }
        }
        if (!$set) return rc_detail($id);
        db()->prepare('UPDATE crm_rc_candidats SET ' . implode(', ', $set) . ', maj_le = NOW() WHERE id = ?')->execute([...$vals, $id]);
        foreach ($notes as $n) rc_fil(db(), $id, str_starts_with($n, 'Étape') ? 'etape' : 'mission', $n, $par);
        return rc_detail($id);
    }
    if ($method === 'POST' && $act === 'note') {
        $t = trim((string) (body()['texte'] ?? ''));
        if ($t === '') return ['error' => 'vide', 'message' => 'Note vide.', 'code' => 422];
        rc_fil(db(), $id, 'note', mb_substr($t, 0, 8000), $par);
        db()->prepare('UPDATE crm_rc_candidats SET maj_le = NOW() WHERE id = ?')->execute([$id]);
        return rc_detail($id);
    }
    if ($method === 'POST' && $act === 'appel') {
        $b = body();
        $issues = ['repondu' => 'A répondu', 'message' => 'Message laissé', 'pas_reponse' => 'Pas de réponse'];
        $is = isset($issues[$b['issue'] ?? '']) ? $b['issue'] : 'repondu';
        rc_fil(db(), $id, 'appel', '📞 Appel — ' . $issues[$is] . (trim((string) ($b['note'] ?? '')) !== '' ? "\n" . trim((string) $b['note']) : ''), $par);
        if ($is === 'repondu') rc_avancer($id, 'tel'); else db()->prepare('UPDATE crm_rc_candidats SET maj_le = NOW() WHERE id = ?')->execute([$id]);
        return rc_detail($id);
    }
    if ($method === 'POST' && $act === 'entrevues') {
        $b = body();
        $t = strtotime((string) ($b['quand'] ?? ''));
        if (!$t) return ['error' => 'quand', 'message' => 'Date et heure de l’entrevue requises.', 'code' => 422];
        db()->prepare('INSERT INTO crm_rc_entrevues (cand_id, quand, lieu, avec, par) VALUES (?, ?, ?, ?, ?)')->execute([
            $id, date('Y-m-d H:i:00', $t), mb_substr(trim((string) ($b['lieu'] ?? '')), 0, 200), mb_substr(trim((string) ($b['avec'] ?? '')), 0, 200), $par]);
        rc_fil(db(), $id, 'entrevue', '📅 Entrevue prévue le ' . date('d/m/Y à H:i', $t) . (trim((string) ($b['lieu'] ?? '')) !== '' ? ' — ' . trim((string) $b['lieu']) : ''), $par);
        rc_avancer($id, 'entrevue');
        return rc_detail($id);
    }
    if ($method === 'POST' && $act === 'mail') {
        $b = body();
        $objet = mb_substr(trim((string) ($b['objet'] ?? '')), 0, 200);
        $texte = trim((string) ($b['texte'] ?? ''));
        if ($c['email'] === '') return ['error' => 'email', 'message' => 'Pas d’adresse e-mail sur cette candidature.', 'code' => 422];
        if ($objet === '' || $texte === '') return ['error' => 'vide', 'message' => 'Objet et texte requis.', 'code' => 422];
        if (!function_exists('smtp_configured') || !smtp_configured()) return ['error' => 'smtp', 'message' => 'E-mail non connecté (Paramètres → Connexions → E-mail).', 'code' => 422];
        $pj = [];
        if (!empty($b['mission'])) {
            $err = null; $nom = '';
            $pdf = rc_mission_pdf($id, $c['lang'] === 'nl' ? 'nl' : 'fr', $err, $nom);
            if ($pdf === null) return ['error' => 'pdf', 'message' => 'Feuille de mission : PDF impossible — ' . ($err ?: '?'), 'code' => 500];
            $pj[] = ['filename' => $nom, 'mime' => 'application/pdf', 'data' => $pdf];
        }
        $err = null;
        $ok = smtp_send($c['email'], $objet, $texte, $err, $pj, text_to_email_html($texte, $c['lang'] === 'nl' ? 'nl' : 'fr'));
        if (!$ok) return ['error' => 'envoi', 'message' => 'E-mail non parti : ' . ($err ?: 'échec SMTP'), 'code' => 502];
        $tpl = is_numeric($b['modele'] ?? null) ? rc_modele((int) $b['modele']) : null;
        rc_fil(db(), $id, 'mail', "✉ $objet" . ($pj ? ' · 📎 ' . $pj[0]['filename'] : '') . ($tpl ? ' · modèle « ' . $tpl['nom'] . ' »' : '') . "\n\n" . $texte, $par);
        if ($tpl) rc_modele_servi((int) $tpl['id']);
        rc_apres_envoi($id, $tpl ? (string) $tpl['suite'] : 'mail', (bool) $pj, $par);
        return rc_detail($id);
    }
    if ($method === 'POST' && $act === 'sms') {
        $b = body();
        $texte = trim((string) ($b['texte'] ?? ''));
        if ($texte === '') return ['error' => 'vide', 'message' => 'Le SMS est vide.', 'code' => 422];
        if (!sms_configured()) return ['error' => 'sms', 'message' => 'SMS non connecté (Paramètres → Connexions → SMS).', 'code' => 422];
        rc_modeles_schema();
        $tpl = is_numeric($b['modele'] ?? null) ? rc_modele((int) $b['modele']) : null;
        $r = rc_sms_envoyer($c, mb_substr($texte, 0, 1000), $tpl, $par);
        if (!$r['ok']) return ['error' => 'envoi', 'message' => 'SMS non parti : ' . $r['error'], 'code' => 502];
        if ($tpl) rc_modele_servi((int) $tpl['id']);
        return rc_detail($id);
    }
    if ($method === 'DELETE' && $act === '') {
        // Effacement (RGPD) : la candidature, son fil, ses entrevues.
        db()->prepare('DELETE FROM crm_rc_fil WHERE cand_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM crm_rc_entrevues WHERE cand_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM crm_rc_candidats WHERE id = ?')->execute([$id]);
        audit_log('commercial_efface', 'crm_rc_candidats', (string) $id, null);
        return rc_lire();
    }
    return null;
}
