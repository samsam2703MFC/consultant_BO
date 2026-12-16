<?php
/**
 * Formation des candidats franchisés — Guide des formations et compétences (client, 4 nov. 2026 :
 * « pour chaque candidat le nom des formateurs pour chaque section, qui doivent signer en fin de
 * cours et confirmer les compétences » ; « un lien pour le PWA formateur (QR code pour valider sa
 * section) et le PWA du candidat ; dans le rail Application mobile ; le rapport complet en PDF avec
 * les signatures et les photos » ; « ajouter l'e-mail, un lien par formateur »).
 *
 *  - Les 11 blocs : depuis le lot 4b de la fusion « Manuel du réseau » (06/11/2026), lus dans le Cockpit ›
 *    Formation, leur éditeur (fmt_cockpit : blocs, points, critères, phases, pôles…) ; en repli (Cockpit jamais lu)
 *    lib/formation_blocs.php (GÉNÉRÉ depuis le référentiel v25 du client) et les réglages locaux. Un bloc = un formateur.
 *  - Le formateur d'un bloc pour un candidat = la variable du guide `formateur_<n>` : valeur retenue
 *    pour le candidat (crm_doc_valeurs), sinon celle du réseau (Conditions du contrat). UNE source :
 *    le guide imprimé et l'application disent le même nom.
 *  - Un formateur = un NOM (crm_fmt_formateurs : nom unique, e-mail, jeton) → UN lien et UN QR code,
 *    pour tous ses blocs et tous ses candidats. Un candidat suivi = crm_fmt_suivis (jeton de son
 *    application). Les jetons ne sont jamais devinables (32 hex) ; « ↻ Nouveau lien » les remplace.
 *  - Validation d'un bloc (crm_fmt_validations, une par candidat et par bloc) : chaque point
 *    « acquis » / « à revoir » + commentaire, dates, heures, lieu, au moins une photo
 *    (crm_fmt_photos, en base), signature du formateur ET du candidat (PNG dessinés sur le
 *    téléphone du formateur). Une fois validé : verrouillé ; « Rouvrir » depuis le CRM.
 *  - Rapport PDF (CRM et application du candidat) : synthèse, puis chaque bloc avec ses points, ses
 *    photos et ses signatures (docpdf_rendre, le moteur des documents).
 *  Routes : /formation/* (CRM, session) et /formation-app/* (public, par jeton).
 */

const FMT_PHOTO_MAX = 6 * 1024 * 1024;
const FMT_PHOTOS_PAR_BLOC = 12;

/** Les 5 pôles notés de 1 à 5 par le formateur sur chaque formation qui le demande (client, 4 nov. 2026 :
 *  « finition, respect de la fiche technique, rapidité, propreté — les 5 pôles à noter à chaque formation,
 *  ensuite un petit graphique type spider » ; maquette validée ; 5e pôle « Organisation », client, 5 nov. 2026).
 *  Une appréciation : elle ne décide pas de l'attestation ; c'est « Réussi » qui compte. Les noms se
 *  règlent dans le CRM (réglage formation_poles, FR + NL). */
const FMT_NOTE_MAX = 5;
const FMT_POLES_DEFAUT = [
    ['fr' => 'Finition', 'nl' => 'Afwerking'],
    ['fr' => 'Respect de la fiche technique', 'nl' => 'Naleving van de technische fiche'],
    ['fr' => 'Rapidité', 'nl' => 'Snelheid'],
    ['fr' => 'Propreté', 'nl' => 'Netheid'],
    ['fr' => 'Organisation', 'nl' => 'Organisatie'],
];

/**
 * Le Guide des formations et compétences lu dans le Cockpit (lot 4b de la fusion « Manuel du réseau », 06/11/2026) :
 * le Cockpit › Formation (Manuel du réseau › Formations et compétences) est l'éditeur des blocs, de leurs points, des
 * critères « Réussi si… », phases, bloquantes, pôles, renouvellements, heures, fiches, vidéos, profils, des noms des
 * 5 pôles et du repère. GET /formation/ref → blocs, poles (mo_ref_guides, copie gardée quand le Cockpit est muet).
 * null = le Cockpit ne les a jamais rendus : formation_blocs.php et les réglages locaux servent (repli).
 */
function fmt_cockpit(string $partie): ?array
{
    require_once __DIR__ . '/manuel.php';
    $v = mo_ref_guides()[$partie] ?? null;
    return is_array($v) && $v ? $v : null;
}

/** Le néerlandais des textes du référentiel relevés en français dans les documents NL (26 nov. 2026) : les points du
 *  countdown d'ouverture, les bons de fidélité, une famille de compétences du module. Origine « ia » : à relire. */
const DOCS_NL_2026_11 = [
    ['Confirmation chambre froide', 'Bevestiging van de koelcel'],
    ['Travaux d\'électricité', 'Elektriciteitswerken'],
    ['Peintures et carrelage', 'Schilder- en tegelwerken'],
    ['Installation chambre froide', 'Installatie van de koelcel'],
    ['Livraison du mobilier de cuisine', 'Levering van het keukenmeubilair'],
    ['Installation mobilier de cuisine', 'Installatie van het keukenmeubilair'],
    ['Installation panneaux solaires', 'Installatie van de zonnepanelen'],
    ['Visite des pompiers', 'Bezoek van de brandweer'],
    ['Installation de l\'enseigne', 'Installatie van het uithangbord'],
    ['Commande et livraison des bowflags', 'Bestelling en levering van de bowflags'],
    ['Livraison et installation de la caisse', 'Levering en installatie van de kassa'],
    ['Achat et livraison tiroir-caisse', 'Aankoop en levering van de kassalade'],
    ['Nominettes pour comptoir', 'Naambordjes voor de toonbank'],
    ['Installation de l\'éclairage magasin', 'Installatie van de winkelverlichting'],
    ['Livraison des étagères de stockage sec', 'Levering van de rekken voor de droge opslag'],
    ['Commande terminal de paiement', 'Bestelling van de betaalterminal'],
    ['Contrat chèques-repas (Monizze…)', 'Contract maaltijdcheques (Monizze…)'],
    ['Organisation du dépôt cash avec Belfius local', 'Organisatie van de cashstortingen met het lokale Belfius-kantoor'],
    ['Branchement installation sono', 'Aansluiting van de geluidsinstallatie'],
    ['Achat petit matériel de cuisine', 'Aankoop van klein keukenmateriaal'],
    ['Achat / commande installation produits d\'entretien', 'Aankoop / bestelling en installatie van de onderhoudsproducten'],
    ['Achat matériel d\'entretien', 'Aankoop van onderhoudsmateriaal'],
    ['Contrat laveur de vitres', 'Contract met een glazenwasser'],
    ['Voir avec le voisin', 'Afspreken met de buren'],
    ['Voir avec le voisin ?', 'Afspreken met de buren?'],
    ['Achat ou contrat extincteurs / couverture feu', 'Aankoop of contract brandblussers / blusdeken'],
    ['Achat papier cuisine / papier WC', 'Aankoop van keukenpapier / toiletpapier'],
    ['Installation machine à café', 'Installatie van de koffiemachine'],
    ['Achat / livraison disposables', 'Aankoop / levering van wegwerpartikelen'],
    ['Installation terminal de paiement', 'Installatie van de betaalterminal'],
    ['Commande des uniformes', 'Bestelling van de uniformen'],
    ['Séances de recrutement des collaborateurs', 'Rekruteringsgesprekken met de medewerkers'],
    ['Formation Harmonie : cuissons et test live', 'Opleiding Harmonie: bakprogramma’s en live test'],
    ['Formation du collaborateur FT', 'Opleiding van de voltijdse medewerker'],
    ['Formation du collaborateur 2 PT', 'Opleiding van de tweede deeltijdse medewerker'],
    ['Formation étudiants', 'Opleiding van de jobstudenten'],
    ['Nettoyage final', 'Eindschoonmaak'],
    ['Achat boîte à outils de base', 'Aankoop van een basisgereedschapskist'],
    ['Contrat UNISONO', 'Contract met UNISONO'],
    ['Contrats de travail', 'Arbeidsovereenkomsten'],
    ['Établissement et affichage du règlement de travail', 'Opstellen en uithangen van het arbeidsreglement'],
    ['Démarches AFSCA', 'Formaliteiten bij het FAVV'],
    ['S\'inscrire sur afsca.be · document bleu en vitrine', 'Inschrijven op favv-afsca.be · toelating van het FAVV zichtbaar aan het raam'],
    ['Établissement d\'une farde visite AFSCA', 'Map voor het bezoek van het FAVV samenstellen'],
    ['Activation du système d\'alarme', 'Activering van het alarmsysteem'],
    ['Création numéro ONSS', 'Aanvraag van het RSZ-nummer'],
    ['Secrétariat social · ONSS · NACE · règlement', 'Sociaal secretariaat · RSZ · NACE · reglement'],
    ['Contrat de lutte contre les nuisibles', 'Contract voor ongediertebestrijding'],
    ['Contrat déchets', 'Contract voor de afvalophaling'],
    ['Journées service test', 'Testdagen met service'],
    ['Essai de tous les appareils', 'Test van alle toestellen'],
    ['Réunion de chantier', 'Werfvergadering'],
    ['Chaque samedi', 'Elke zaterdag'],
    ['Ouverture', 'Opening'],
    ['Organisation publicité d\'ouverture', 'Organisatie van de openingsreclame'],
    ['Réception d\'ouverture', 'Openingsreceptie'],
    ['Rencontre presse', 'Persmoment'],
    ['Bon du réveil', 'Bon van het ontwaken'],
    ['Bon de Pâques', 'Paasbon'],
    ['Bon d’avril', 'Aprilbon'],
    ['Bon carte pleine', 'Bon volle kaart'],
    ['Bon de l’Avent', 'Adventsbon'],
    ['Bon des Rois', 'Driekoningenbon'],
    ['Bon de l’hiver', 'Winterbon'],
    ['Bon du soleil', 'Zonnebon'],
    ['Bon de la musique', 'Muziekbon'],
    ['Bon de juillet', 'Julibon'],
    ['Bon de la rentrée', 'Bon van het nieuwe schooljaar'],
    ['Bon d’octobre', 'Oktoberbon'],
    ['Bon d’Halloween', 'Halloweenbon'],
    // Descriptions des évaluations TF Buddy (sans leurs notes internes « Pourquoi » / « Responsable »), relevées en production.
    ['Accueil <3s, conseil produit (1 question min), 1 client = 1 propal upselling, formule au revoir + invitation retour.', 'Onthaal binnen 3 s, productadvies (minstens 1 vraag), 1 klant = 1 voorstel tot bijverkoop, afscheidsformule + uitnodiging om terug te komen.'],
    ['Business coach valide niveau dans Franchise Buddy + plan d\'action correctif si gaps.', 'De businesscoach valideert het niveau in Franchise Buddy + corrigerend actieplan bij tekortkomingen.'],
    ['Certificat formation à jour + signature règlement intérieur hygiène + livret HACCP.', 'Opleidingscertificaat in orde + ondertekening van het huishoudelijk reglement hygiëne + HACCP-boekje.'],
    ['Formules avec prix complet (\'Menu Lunch — 8,50€\'), signalétique \'Best-seller / Coup de cœur / Nouveau\', choix client en <10s.', 'Formules met volledige prijs (\'Menu Lunch — 8,50€\'), signalisatie \'Best-seller / Favoriet / Nieuw\', keuze van de klant in <10 s.'],
    ['Gestion de trésorerie', 'Thesauriebeheer'],
    ['Inscription dans planning Franchise Buddy : prochaine éval N+1, alerte automatique 30 jours avant.', 'Inschrijving in de planning van Franchise Buddy: volgende evaluatie N+1, automatische herinnering 30 dagen vooraf.'],
    ['Maîtrise checklist CL-07 : contrat, formation J1-J5, parcours 30/60/90 jours, évaluation période d\'essai.', 'Beheersing van checklist CL-07: contract, opleiding D1-D5, traject na 30/60/90 dagen, evaluatie van de proefperiode.'],
    ['Mouture, tassement, extraction (25-30s pour 25-30ml), lait monté pour latte art, conformité fiche barista.', 'Malen, aandrukken, extractie (25-30 s voor 25-30 ml), opgeschuimde melk voor latte art, conform de baristafiche.'],
    ['Méthodologie : identifier écart >10%, identifier cause racine, définir 3 actions, suivi hebdo.', 'Methode: afwijking >10% opsporen, de grondoorzaak bepalen, 3 acties vastleggen, wekelijkse opvolging.'],
    ['Méthodologie résolution conflits + connaissance droit du travail belge (durée, congés, contrats, sécurité).', 'Methode voor conflictoplossing + kennis van het Belgische arbeidsrecht (arbeidsduur, verlof, contracten, veiligheid).'],
    ['Niveau atteint dans Franchise Buddy + plan continu si gaps identifiés.', 'Niveau bereikt in Franchise Buddy + doorlopend plan bij vastgestelde tekortkomingen.'],
    ['Observation 10 transactions : accueil, encaissement, ticket, fidélité, formule au revoir.', 'Observatie van 10 transacties: onthaal, afrekening, kasticket, getrouwheid, afscheidsformule.'],
    ['Observation directe + débriefing : structure, énergie, infos produit du jour, focus commercial.', 'Rechtstreekse observatie + debriefing: structuur, energie, productinfo van de dag, commerciële focus.'],
    ['Panier moyen, taux transformation visiteur→acheteur, % CA formules, taux ventes stars vs benchmark réseau.', 'Gemiddeld winkelmandje, conversieratio bezoeker→koper, % omzet uit formules, verkoopratio topproducten t.o.v. de benchmark van het netwerk.'],
    ['Process + contenu reporting : CA, casse, RH, satisfaction client, plan M+1, transmission Franchise Buddy.', 'Proces + inhoud van de rapportering: omzet, breuk, HR, klanttevredenheid, plan M+1, doorsturen naar Franchise Buddy.'],
    ['Process Franchise Buddy : éval compétences, entretien semestriel, plan développement individuel.', 'Proces in Franchise Buddy: evaluatie van de competenties, halfjaarlijks gesprek, individueel ontwikkelingsplan.'],
    ['Préparation ordre du jour + animation + suivi actions + retex semaine + planning S+1.', 'Voorbereiding van de agenda + leiding + opvolging van de acties + terugblik op de week + planning W+1.'],
    ['QCM : gamme L\'Atelier By, allergènes, prix, fidélité PWA, charte d\'accueil <3s, scripts.', 'Meerkeuzetest: assortiment van L\'Atelier By, allergenen, prijzen, getrouwheidsapp (PWA), onthaalcharter <3 s, scripts.'],
    ['Recettes signature, temps de cuisson, températures, allergènes, fournisseurs autorisés réseau.', 'Signatuurrecepten, baktijden, temperaturen, allergenen, door het netwerk toegelaten leveranciers.'],
    ['Refaire vitrine selon plan : timing < 30 min + qualité visuelle conforme + 5 photos zones (AC-06).', 'Toonbank volgens plan opnieuw opbouwen: tijd < 30 min + conforme visuele kwaliteit + 5 foto’s per zone (AC-06).'],
    ['Saisie Position Vendeur → Niveau atteint (Initial / Confirmé / Expert) avec compétences validées.', 'Registratie Functie Verkoper → bereikt niveau (Initieel / Bevestigd / Expert) met gevalideerde competenties.'],
    ['Saisie compétence Pilotage dans Franchise Buddy + plan développement personnel.', 'Registratie van de competentie Sturing in Franchise Buddy + persoonlijk ontwikkelingsplan.'],
    ['Saisie correcte des relevés température 3x/jour, traçabilité matières premières par lot.', 'Correcte registratie van de temperatuurmetingen 3x per dag, traceerbaarheid van de grondstoffen per lot.'],
    ['Si gaps : plan formation ciblé + nouvelle éval à J+30 par le formateur.', 'Bij tekortkomingen: gericht opleidingsplan + nieuwe evaluatie op D+30 door de opleider.'],
    ['Sondage 5 produits emblématiques : poids vs fiche technique, écart toléré <5%.', 'Steekproef van 5 kenmerkende producten: gewicht t.o.v. de technische fiche, toegelaten afwijking <5%.'],
    ['Températures, DLC, contamination croisée, lavage mains, tenue propre, traçabilité ascendante/descendante.', 'Temperaturen, uiterste consumptiedatum, kruisbesmetting, handen wassen, nette kledij, traceerbaarheid stroomopwaarts/stroomafwaarts.'],
    ['Test 3 scénarios : café+viennoiserie / sandwich+formule / B2B traiteur.' . "\n" . 'STANDARD : 1 client = 1 propal.', 'Test van 3 scenario’s: koffie+koffiekoek / broodje+formule / B2B-traiteur.' . "\n" . 'STANDAARD: 1 klant = 1 voorstel.'],
    ['Test couleur, mie, croûte, son sur pain de référence + viennoiserie de référence vs fiche technique.', 'Test van kleur, kruim, korst en klank op het referentiebrood + de referentiekoffiekoek t.o.v. de technische fiche.'],
    ['Univers regroupés (petit-déj / lunch / sucré-plaisir), produits stars, signalétique, charte couleurs ruby/abricot/oak.', 'Gegroepeerde werelden (ontbijt / lunch / zoet genieten), topproducten, signalisatie, kleurencharter ruby/abricot/oak.'],
    ['Vue CA, ticket moyen, articles/ticket, marge, % CA formules, taux ventes stars, KPI hebdo + mensuel.', 'Overzicht van omzet, gemiddeld ticket, artikelen/ticket, marge, % omzet uit formules, verkoopratio topproducten, wekelijkse + maandelijkse KPI’s.'],
    ['Vérification rotation FIFO sur 3 zones (frais / sec / congelé), produits anciens devant.', 'Controle van de FIFO-rotatie in 3 zones (vers / droog / diepvries), oudste producten vooraan.'],
    ['Standards expérience client', 'Standaarden van de klantervaring'],
    ['Accueil <3s, sourire, formule au revoir, ticket systématique — chronométrable', 'Begroeting binnen 3 s, glimlach, afscheidsformule, systematisch kasticket — meetbaar met de chronometer'],
];

/** Pose les traductions de DOCS_NL_2026_11 une fois par version de la liste (jamais par-dessus une traduction existante ; drapeau docs_nl_2026_11). */
function doc_nl_semer(): void
{
    if (!empty($GLOBALS['doc_nl_seme'])) return;
    $GLOBALS['doc_nl_seme'] = true;
    try {
        // Le drapeau garde l'empreinte de la liste : une liste complétée pose ses nouveaux textes (jamais par-dessus).
        $emp = md5(json_encode(DOCS_NL_2026_11));
        if (setting('docs_nl_2026_11') === $emp) return;
        $pdo = db(); $n = 0;
        foreach (DOCS_NL_2026_11 as [$fr, $nl]) if (!tr_lookup($pdo, $fr, 'nl')) { tr_store($pdo, $fr, 'nl', $nl, 'ia', 'Traductions fournies'); $n++; }
        setting_put('docs_nl_2026_11', $emp);
        setting_put('docs_nl_2026_11_bilan', json_encode(['le' => date('c'), 'poses' => $n, 'total' => count(DOCS_NL_2026_11)]));
    } catch (Throwable $e) { error_log('doc_nl_semer: ' . $e->getMessage()); }
}

/**
 * Le néerlandais d'un texte venu du référentiel (module Formations, countdown, programme de fidélité, TF Buddy) pour un
 * document NL (client, 26 nov. 2026 : « bien séparer le français et le néerlandais dans tous les documents ») : la
 * traduction déjà connue (crm_translations : relue, sinon « ia »), lue par lot (doc_nl_charger). Sans traduction, le
 * français reste — un texte n'est jamais retiré du document — mais il est NOTÉ (doc_nl_manquants) : l'écran Générer le
 * dit et propose de le traduire ou de le relire. Jamais d'appel à l'IA ici.
 */
function doc_nl(string $fr): string
{
    $fr = trim($fr);
    if ($fr === '' || !preg_match('/\p{L}/u', $fr)) return $fr;
    if (!array_key_exists($fr, $GLOBALS['doc_nl_cache'] ?? [])) doc_nl_charger([$fr]);
    $v = $GLOBALS['doc_nl_cache'][$fr] ?? null;
    if ($v !== null && $v !== '') return $v;
    $GLOBALS['doc_nl_manque'][$fr] = true;
    return $fr;
}

/** Lit d'un coup les traductions NL de plusieurs textes (une requête par lot de 300). */
function doc_nl_charger(array $frs): void
{
    $a = [];
    foreach ($frs as $fr) { $fr = trim((string) $fr); if ($fr !== '' && !array_key_exists($fr, $GLOBALS['doc_nl_cache'] ?? [])) $a[tr_hash($fr)] = $fr; }
    if (!$a || !function_exists('tr_hash')) return;
    doc_nl_semer();
    foreach ($a as $fr) $GLOBALS['doc_nl_cache'][$fr] = null;
    try {
        tr_ensure(db());
        foreach (array_chunk(array_keys($a), 300) as $lot) {
            $st = db()->prepare('SELECT src_hash, txt FROM crm_translations WHERE lang = \'nl\' AND src_hash IN (' . implode(',', array_fill(0, count($lot), '?')) . ')');
            $st->execute($lot);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($a[$r['src_hash']])) $GLOBALS['doc_nl_cache'][$a[$r['src_hash']]] = trim((string) $r['txt']);
        }
    } catch (Throwable $e) { error_log('doc_nl: ' . $e->getMessage()); }
}

/** Les textes restés en français dans les documents NL rendus pendant cette requête (puis la liste est vidée). */
function doc_nl_manquants(): array
{
    $m = array_keys($GLOBALS['doc_nl_manque'] ?? []);
    $GLOBALS['doc_nl_manque'] = [];
    sort($m);
    return $m;
}

/** Les blocs avec leurs champs NL complétés par les traductions connues (doc_nl) là où le référentiel n'en a pas. */
function fmt_blocs_nl(array $blocs): array
{
    $vus = [];
    foreach ($blocs as $b) {
        $vus[] = $b['fr']; $vus[] = $b['role'];
        foreach ($b['items'] as $it) { $vus[] = $it['fr']; $vus[] = $it['dfr'] ?? ''; $vus[] = $it['crit'] ?? ''; }
    }
    doc_nl_charger($vus);
    foreach ($blocs as &$b) {
        if (trim((string) $b['nl']) === '') $b['nl'] = doc_nl((string) $b['fr']);
        if (trim((string) $b['roleNl']) === '' && trim((string) $b['role']) !== '') $b['roleNl'] = doc_nl((string) $b['role']);
        foreach ($b['items'] as &$it) {
            if (trim((string) $it['nl']) === '') $it['nl'] = doc_nl((string) $it['fr']);
            if (trim((string) ($it['dnl'] ?? '')) === '' && trim((string) ($it['dfr'] ?? '')) !== '') $it['dnl'] = doc_nl((string) $it['dfr']);
            if (trim((string) ($it['critNl'] ?? '')) === '' && trim((string) ($it['crit'] ?? '')) !== '') $it['critNl'] = doc_nl((string) $it['crit']);
        }
        unset($it);
    }
    unset($b);
    return $blocs;
}

/** Les noms des 5 pôles (Cockpit, sinon le réglage du CRM, sinon les défauts) : [['fr' =>, 'nl' =>] × 5]. */
function fmt_poles(): array
{
    if ($c = fmt_cockpit('poles')) {
        $out = [];
        foreach (FMT_POLES_DEFAUT as $i => $d) {
            $fr = trim((string) ($c['fr'][$i] ?? '')); $nl = trim((string) ($c['nl'][$i] ?? ''));
            $out[] = ['fr' => $fr !== '' ? mb_substr($fr, 0, 60) : $d['fr'], 'nl' => $nl !== '' ? mb_substr($nl, 0, 60) : $d['nl']];
        }
        return $out;
    }
    $r = json_decode((string) (setting('formation_poles') ?? ''), true);
    $out = [];
    foreach (FMT_POLES_DEFAUT as $i => $d) {
        $fr = trim((string) ($r[$i]['fr'] ?? '')); $nl = trim((string) ($r[$i]['nl'] ?? ''));
        // L'ancien défaut du 5e pôle (« Autonomie », avant le choix du client) suit le nouveau.
        if ($fr === 'Autonomie') $fr = ''; if ($nl === 'Zelfstandigheid') $nl = '';
        $out[] = ['fr' => $fr !== '' ? mb_substr($fr, 0, 60) : $d['fr'], 'nl' => $nl !== '' ? mb_substr($nl, 0, 60) : $d['nl']];
    }
    return $out;
}

/** Le repère du réseau tracé en pointillés sur les graphiques (0 = aucun). */
function fmt_repere(): float
{
    if ($c = fmt_cockpit('poles')) return max(0.0, min((float) FMT_NOTE_MAX, (float) ($c['repere'] ?? 4)));
    $v = setting('formation_repere');
    $n = $v === null || $v === '' ? 4.0 : (float) $v;
    return max(0.0, min((float) FMT_NOTE_MAX, $n));
}

/** La moyenne de chaque pôle sur des points notés (null si aucun). */
function fmt_moyennes(array $points): ?array
{
    $som = array_fill(0, 5, 0); $n = 0;
    foreach ($points as $r) {
        if (!is_array($r['poles'] ?? null) || count($r['poles']) !== 5) continue;
        foreach ($r['poles'] as $i => $v) $som[$i] += (int) $v;
        $n++;
    }
    return $n ? array_map(fn ($x) => round($x / $n, 1), $som) : null;
}

/** Le graphique « spider » des 5 pôles, en SVG (dans un PDF : en image data:, wkhtmltopdf ne dessine pas le SVG intégré). */
function fmt_spider_svg(array $vals, string $lang, int $taille = 220, ?float $repere = null): string
{
    $noms = array_map(fn ($p) => $p[$lang === 'nl' ? 'nl' : 'fr'], fmt_poles());
    $m = 118; $W = $taille + 2 * $m; $c = $taille / 2; $R = $taille * 0.40;
    $pt = function (int $i, float $v) use ($c, $R, $m) {
        $a = 2 * M_PI * $i / 5;
        return [$m + $c + $R * $v / FMT_NOTE_MAX * sin($a), $c - $R * $v / FMT_NOTE_MAX * cos($a) + 14];
    };
    $poly = fn (array $vs) => implode(' ', array_map(fn ($i) => implode(',', array_map(fn ($x) => round($x, 1), $pt($i, (float) $vs[$i]))), array_keys($vs)));
    $s = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . '" height="' . ($taille + 28) . '" viewBox="0 0 ' . $W . ' ' . ($taille + 28) . '" font-family="Arial, Helvetica, sans-serif">';
    for ($k = 1; $k <= FMT_NOTE_MAX; $k++) $s .= '<polygon points="' . $poly(array_fill(0, 5, $k)) . '" fill="none" stroke="#E0E0E5" stroke-width="1"/>';
    for ($i = 0; $i < 5; $i++) { [$x, $y] = $pt($i, FMT_NOTE_MAX); [$x0, $y0] = $pt($i, 0); $s .= '<line x1="' . $x0 . '" y1="' . $y0 . '" x2="' . round($x, 1) . '" y2="' . round($y, 1) . '" stroke="#E0E0E5"/>'; }
    if ($repere) $s .= '<polygon points="' . $poly(array_fill(0, 5, $repere)) . '" fill="none" stroke="#86868B" stroke-width="1.2" stroke-dasharray="4 3"/>';
    $s .= '<polygon points="' . $poly($vals) . '" fill="#8D1D2C" fill-opacity="0.18" stroke="#8D1D2C" stroke-width="2"/>';
    foreach ($vals as $i => $v) { [$x, $y] = $pt($i, (float) $v); $s .= '<circle cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="3" fill="#8D1D2C"/>'; }
    foreach ($noms as $i => $nom) {
        [$x, $y] = $pt($i, FMT_NOTE_MAX * 1.2);
        $anc = abs($x - ($m + $c)) < 6 ? 'middle' : ($x > $m + $c ? 'start' : 'end');
        $val = rtrim(rtrim(number_format((float) $vals[$i], 1, ',', ''), '0'), ',');
        // Un nom long passe sur deux lignes (« Respect de la fiche / technique ») : jamais coupé au bord.
        $lignes = [$nom];
        if (mb_strlen($nom) > 16 && ($sp = mb_strrpos(mb_substr($nom, 0, (int) ceil(mb_strlen($nom) / 2) + 1), ' ')) !== false) $lignes = [mb_substr($nom, 0, $sp), mb_substr($nom, $sp + 1)];
        $y0 = $y + 4 - (count($lignes) - 1) * 9;
        $s .= '<text x="' . round($x, 1) . '" y="' . round($y0, 1) . '" font-size="15" text-anchor="' . $anc . '" fill="#5A5A5F">';
        foreach ($lignes as $k => $l) $s .= '<tspan x="' . round($x, 1) . '"' . ($k ? ' dy="18"' : '') . '>' . htmlspecialchars($l, ENT_QUOTES, 'UTF-8') . ($k === count($lignes) - 1 ? ' <tspan font-weight="bold" fill="#1D1D1F">' . $val . '</tspan>' : '') . '</tspan>';
        $s .= '</text>';
    }
    return $s . '</svg>';
}

function fmt_spider_img(array $vals, string $lang, int $taille = 220, string $largeur = '92mm'): string
{
    return '<img src="data:image/svg+xml;base64,' . base64_encode(fmt_spider_svg($vals, $lang, $taille, fmt_repere() ?: null)) . '" style="width:' . $largeur . '">';
}
/** Quand la compétence s'acquiert (« pré-ouverture, à l'ouverture ou en continu »). */
const FMT_PHASES = ['pre' => ['Pré-ouverture', 'Vóór de opening'], 'ouv' => ['Ouverture', 'Opening'], 'con' => ['Continu', 'Doorlopend']];

function fmt_phase(string $p, string $lang = 'fr'): string { return FMT_PHASES[$p][$lang === 'nl' ? 1 : 0] ?? ''; }

/** Les réglages du CRM : {id: {phase, bloq, poles}} — seulement ce qui diffère du référentiel. */
function fmt_reglages(): array
{
    $r = json_decode((string) (setting('formation_referentiel') ?? ''), true);
    return is_array($r) ? $r : [];
}

/** Heures prévues de chaque bloc (somme 184 h, les modules du guide) ; réglables (formation_blocs_heures). */
const FMT_HEURES_DEFAUT = [1 => 6, 2 => 4, 3 => 8, 4 => 6, 5 => 6, 6 => 10, 7 => 48, 8 => 24, 9 => 60, 10 => 12, 11 => 0];
const FMT_PROFILS = ['gerant', 'vendeur', 'etudiant', 'multi'];

/** Les critères « Réussi si… » proposés (formation_criteres.php) : [id => [fr, nl, renouv, profils]]. */
function fmt_criteres(): array
{
    static $c = null;
    return $c ??= (is_file(__DIR__ . '/formation_criteres.php') ? require __DIR__ . '/formation_criteres.php' : []);
}

/** Une adresse web sûre (https, sinon rien). */
function fmt_url(string $u): string
{
    $u = trim($u);
    return preg_match('#^https://[^\s<>"]{3,500}$#i', $u) ? $u : '';
}

/**
 * Les 11 blocs, chaque point avec sa phase, s'il est bloquant, s'il est noté sur les pôles, son critère
 * « Réussi si… » (accepté, sinon la PROPOSITION — `critPropose` le dit), son renouvellement en mois,
 * sa fiche technique ou vidéo, ses profils ; chaque bloc avec ses heures prévues.
 */
function fmt_blocs(bool $frais = false): array
{
    static $b = null;
    if ($b !== null && !$frais) return $b;
    if ($c = fmt_cockpit('blocs')) return $b = fmt_blocs_nl(fmt_blocs_cockpit($c));
    $base = require __DIR__ . '/formation_blocs.php';
    $reg = fmt_reglages();
    $prop = fmt_criteres();
    $heures = json_decode((string) (setting('formation_blocs_heures') ?? ''), true) ?: [];
    foreach ($base as &$bl) {
        $bl['heures'] = isset($heures[$bl['n']]) ? (float) $heures[$bl['n']] : (float) (FMT_HEURES_DEFAUT[$bl['n']] ?? 0);
        foreach ($bl['items'] as &$it) {
            $r = $reg[$it['id']] ?? [];
            $p = $prop[$it['id']] ?? ['', '', 0, ['gerant']];
            if (isset($r['phase'], FMT_PHASES[$r['phase']])) $it['phase'] = $r['phase'];
            if (isset($r['bloq'])) $it['bloq'] = (bool) $r['bloq'];
            if (isset($r['poles'])) $it['poles'] = (bool) $r['poles'];
            $accepte = isset($r['crit']) && trim((string) $r['crit']) !== '';
            $it['crit'] = $accepte ? (string) $r['crit'] : (string) $p[0];
            $it['critNl'] = $accepte ? (string) ($r['critNl'] ?? '') : (string) $p[1];
            $it['critPropose'] = !$accepte && $p[0] !== '';
            $it['critPropFr'] = (string) $p[0];
            $it['critPropNl'] = (string) $p[1];
            $it['renouv'] = array_key_exists('renouv', $r) ? (int) $r['renouv'] : (int) $p[2];
            $it['heures'] = (string) ($r['heures'] ?? '');
            $it['fiche'] = fmt_url((string) ($r['fiche'] ?? ''));
            $it['ficheNom'] = (string) ($r['ficheNom'] ?? '');
            $it['video'] = fmt_url((string) ($r['video'] ?? ''));
            $it['profils'] = array_values(array_intersect(FMT_PROFILS, (array) ($r['profils'] ?? $p[3])));
        }
        unset($it);
    }
    unset($bl);
    return $b = fmt_blocs_nl($base);
}

/** Les blocs du Cockpit dans la forme de fmt_blocs (les mêmes champs que la lecture locale ; critPropFr/Nl = la proposition locale, pour mémoire). */
function fmt_blocs_cockpit(array $blocs): array
{
    $prop = fmt_criteres();
    $out = [];
    foreach ($blocs as $bl) {
        $items = [];
        foreach ($bl['items'] as $it) {
            $p = $prop[$it['id']] ?? ['', '', 0, ['gerant']];
            $items[] = ['id' => $it['id'], 'fr' => $it['fr'], 'nl' => $it['nl'], 'dfr' => $it['dfr'], 'dnl' => $it['dnl'], 'fo' => $it['fo'],
                'phase' => isset(FMT_PHASES[$it['phase']]) ? $it['phase'] : 'pre', 'bloq' => (bool) $it['bloq'], 'poles' => (bool) $it['poles'],
                'crit' => $it['critere_fr'], 'critNl' => $it['critere_nl'], 'critPropose' => (bool) $it['critere_propose'],
                'critPropFr' => (string) $p[0], 'critPropNl' => (string) $p[1], 'renouv' => max(0, (int) $it['renouvellement']), 'heures' => $it['heures'],
                'fiche' => fmt_url($it['fiche']), 'ficheNom' => $it['fiche_nom'], 'video' => fmt_url($it['video']),
                'profils' => array_values(array_intersect(FMT_PROFILS, $it['profils']))];
        }
        $out[] = ['n' => (int) $bl['n'], 'fr' => $bl['fr'], 'nl' => $bl['nl'], 'role' => $bl['role'], 'roleNl' => $bl['role_nl'], 'fo' => $bl['fo'],
            'items' => $items, 'heures' => (float) $bl['heures']];
    }
    return $out;
}

/** Le résultat d'un point validé : 'acquis' (réussi) ou 'revoir' (pas réussi). Les validations d'avant
 *  (niveau atteint contre niveau visé, ou Acquise / À revoir) gardent leur état. */
function fmt_bloq_de(array $r, array $it): bool { return array_key_exists('bloq', $r) ? (bool) $r['bloq'] : (bool) $it['bloq']; }

function fmt_etat_point(array $r): string
{
    if (isset($r['reussi'])) return $r['reussi'] ? 'acquis' : 'revoir';
    if (isset($r['niveau'], $r['cible'])) return (int) $r['niveau'] >= (int) $r['cible'] ? 'acquis' : 'revoir';
    return (string) ($r['etat'] ?? '');
}

function fmt_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('formation_schema_v') === '1') return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_fmt_suivis (
        prospect VARCHAR(190) NOT NULL PRIMARY KEY,
        token CHAR(32) NOT NULL,
        ajoute TINYINT(1) NOT NULL DEFAULT 0,
        cree_le DATETIME NOT NULL,
        UNIQUE KEY uq_fmt_suivi_tok (token)
    ) CHARACTER SET utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_fmt_formateurs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(190) NOT NULL,
        email VARCHAR(190) NULL,
        token CHAR(32) NOT NULL,
        cree_le DATETIME NOT NULL,
        UNIQUE KEY uq_fmt_form_nom (nom),
        UNIQUE KEY uq_fmt_form_tok (token)
    ) CHARACTER SET utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_fmt_validations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        prospect VARCHAR(190) NOT NULL,
        bloc TINYINT NOT NULL,
        formateur VARCHAR(190) NOT NULL,
        items MEDIUMTEXT NULL,
        du DATE NULL, au DATE NULL,
        heures VARCHAR(20) NULL,
        lieu VARCHAR(190) NULL,
        commentaire TEXT NULL,
        sig_formateur MEDIUMTEXT NULL,
        sig_candidat MEDIUMTEXT NULL,
        valide_le DATETIME NOT NULL,
        UNIQUE KEY uq_fmt_val (prospect, bloc)
    ) CHARACTER SET utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_fmt_photos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        prospect VARCHAR(190) NOT NULL,
        bloc TINYINT NOT NULL,
        mime VARCHAR(40) NOT NULL,
        data MEDIUMBLOB NOT NULL,
        cree_le DATETIME NOT NULL,
        KEY k_fmt_photo (prospect, bloc)
    ) CHARACTER SET utf8mb4");
    setting_put('formation_schema_v', '1');
}

function fmt_jeton(): string { return bin2hex(random_bytes(16)); }

/** L'adresse de l'application de formation (la même pour tous : le jeton choisit la personne). */
function fmt_app_url(string $role, string $token): string
{
    $base = rtrim((string) setting('crm_public_url'), '/');
    return $base . '/formation/#' . ($role === 'f' ? 'f' : 'c') . '=' . $token;
}

/** Un nom de formateur utilisable (le défaut « …… » du guide imprimé ne désigne personne). */
function fmt_nom_propre(string $s): string
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    return preg_match('/^[.…\s_-]*$/u', $s) ? '' : mb_substr($s, 0, 190);
}

/** Le formateur de chaque bloc pour ce candidat : cockpit (basculé, dossier passé) > retenu > réseau ; [n => ['nom', 'source']]. */
function fmt_noms(string $prospect, ?array $reseau = null): array
{
    $reseau ??= (array) (doc_termes_lire()['reseau'] ?? []);
    $val = doc_valeurs_lire($prospect);
    // Basculé (plan 4) : le formateur désigné au Suivi franchisé du cockpit l'emporte sur la valeur retenue au CRM.
    require_once __DIR__ . '/sf_cockpit.php';
    $cockpit = sf_formateurs_valeurs($prospect);
    $out = [];
    foreach (fmt_blocs() as $b) {
        $k = 'formateur_' . $b['n'];
        $c = fmt_nom_propre((string) ($cockpit[$k] ?? ''));
        $r = fmt_nom_propre((string) ($val[$k] ?? ''));
        $d = fmt_nom_propre((string) ($reseau[$k] ?? ''));
        $out[$b['n']] = $c !== '' ? ['nom' => $c, 'source' => 'cockpit']
            : ($r !== '' ? ['nom' => $r, 'source' => 'candidat'] : ($d !== '' ? ['nom' => $d, 'source' => 'reseau'] : ['nom' => '', 'source' => '']));
    }
    return $out;
}

/** Les candidats suivis : à l'étape « Signature » ou après (pas arrêtés, sauf abouti), plus ceux ajoutés à la main. */
function fmt_candidats(): array
{
    fmt_schema();
    $pdo = db();
    require_once __DIR__ . '/projets.php';
    $sig = proj_etape_signature($pdo);
    $ajoutes = [];
    foreach ($pdo->query('SELECT prospect FROM crm_fmt_suivis') as $r) $ajoutes[(string) $r['prospect']] = true;
    $out = [];
    foreach ($pdo->query('SELECT id, name, email, lang, zone, stage_idx, closed, closure_reason FROM crm_candidates ORDER BY name') as $c) {
        $nom = (string) $c['name'];
        $abouti = (int) $c['closed'] === 1 && preg_match('/abouti|ouverte/i', (string) $c['closure_reason']) === 1;
        $dedans = isset($ajoutes[$nom])
            || ($sig !== null && (int) $c['stage_idx'] >= $sig && ((int) $c['closed'] === 0 || $abouti));
        if ($dedans) $out[$nom] = $c;
    }
    return $out;
}

/** Le jeton de l'application d'un candidat (créé au besoin). */
function fmt_jeton_candidat(string $prospect, bool $ajoute = false): string
{
    fmt_schema();
    $st = db()->prepare('SELECT token FROM crm_fmt_suivis WHERE prospect = ?');
    $st->execute([$prospect]);
    $t = $st->fetchColumn();
    if ($t) {
        if ($ajoute) db()->prepare('UPDATE crm_fmt_suivis SET ajoute = 1 WHERE prospect = ?')->execute([$prospect]);
        return (string) $t;
    }
    $t = fmt_jeton();
    db()->prepare('INSERT INTO crm_fmt_suivis (prospect, token, ajoute, cree_le) VALUES (?,?,?,NOW())')->execute([$prospect, $t, $ajoute ? 1 : 0]);
    return $t;
}

/** La fiche d'un formateur par son nom (créée au besoin) : ['id','nom','email','token']. */
function fmt_formateur(string $nom, ?string $email = null): ?array
{
    fmt_schema();
    $nom = fmt_nom_propre($nom);
    if ($nom === '') return null;
    $st = db()->prepare('SELECT id, nom, email, token FROM crm_fmt_formateurs WHERE nom = ?');
    $st->execute([$nom]);
    $f = $st->fetch();
    if (!$f) {
        db()->prepare('INSERT INTO crm_fmt_formateurs (nom, email, token, cree_le) VALUES (?,?,?,NOW())')
            ->execute([$nom, $email !== null && $email !== '' ? $email : null, fmt_jeton()]);
        $st->execute([$nom]);
        $f = $st->fetch();
    } elseif ($email !== null) {
        db()->prepare('UPDATE crm_fmt_formateurs SET email = ? WHERE id = ?')->execute([$email !== '' ? $email : null, (int) $f['id']]);
        $f['email'] = $email !== '' ? $email : null;
    }
    return $f ?: null;
}

/** Les validations d'un candidat, par bloc (sans les signatures, sauf demandées). */
function fmt_validations(string $prospect, bool $avecSignatures = false): array
{
    fmt_schema();
    $cols = 'bloc, formateur, items, du, au, heures, lieu, commentaire, valide_le' . ($avecSignatures ? ', sig_formateur, sig_candidat' : '');
    $st = db()->prepare("SELECT $cols FROM crm_fmt_validations WHERE prospect = ?");
    $st->execute([$prospect]);
    $out = [];
    foreach ($st->fetchAll() as $v) {
        $v['items'] = json_decode((string) $v['items'], true) ?: [];
        $out[(int) $v['bloc']] = $v;
    }
    return $out;
}

/** Les photos d'un candidat : [bloc => [id…]]. */
function fmt_photos_ids(string $prospect): array
{
    fmt_schema();
    $st = db()->prepare('SELECT id, bloc FROM crm_fmt_photos WHERE prospect = ? ORDER BY id');
    $st->execute([$prospect]);
    $out = [];
    foreach ($st->fetchAll() as $p) $out[(int) $p['bloc']][] = (int) $p['id'];
    return $out;
}

/** Résumé d'une validation : points acquis / total. */
function fmt_compte(array $bloc, ?array $v): array
{
    $total = count($bloc['items']);
    $acq = 0;
    if ($v) foreach ($bloc['items'] as $it) if (fmt_etat_point((array) ($v['items'][$it['id']] ?? [])) === 'acquis') $acq++;
    return [$acq, $total];
}

/**
 * La formation initiale est-elle ACHEVÉE ? (client, 4 nov. 2026 : « à la fin du cursus, imprimer la preuve
 * que le candidat est passé par toutes les étapes et maîtrise toutes les compétences »).
 * Exigées : les compétences de phase pré-ouverture et ouverture — chaque bloc qui en porte est validé et
 * signé, et chaque compétence BLOQUANTE est réussie (une non bloquante est dite, pas exigée). La formation
 * continue (après l'ouverture) n'est pas exigée :
 * elle est comptée à part (client : ok pour une attestation de la formation INITIALE).
 * Rend complet, ce qui manque (en clair), les comptes, les dates et les heures.
 */
function fmt_etat_formation(string $prospect, ?array $vals = null, string $lang = 'fr'): array
{
    $vals ??= fmt_validations($prospect);
    $nl = $lang === 'nl';
    $manque = []; $req = 0; $acq = 0; $fac = 0; $facAcq = 0; $con = 0; $conAcq = 0; $du = ''; $au = ''; $heures = 0.0; $aValider = []; $rates = 0;
    foreach (fmt_blocs() as $b) {
        $v = $vals[$b['n']] ?? null;
        $initiale = array_values(array_filter($b['items'], fn ($it) => $it['phase'] !== 'con'));
        foreach ($b['items'] as $it) {
            $r = (array) ($v['items'][$it['id']] ?? []);
            $etat = $v ? fmt_etat_point($r) : '';
            // Bloquante : celle notée à la validation, sinon le réglage en cours.
            $bloq = array_key_exists('bloq', $r) ? (bool) $r['bloq'] : (bool) $it['bloq'];
            if ($it['phase'] === 'con') { $con++; if ($etat === 'acquis') $conAcq++; continue; }
            if (!$bloq) { $fac++; if ($etat === 'acquis') $facAcq++; continue; }
            $req++;
            if ($etat === 'acquis') $acq++;
            elseif ($v) $rates++;
        }
        if (!$initiale) continue;
        if (!$v) { $aValider[] = $b['n']; continue; }
        if ($v['du'] && ($du === '' || $v['du'] < $du)) $du = (string) $v['du'];
        $fin = (string) ($v['au'] ?: $v['du'] ?: substr((string) $v['valide_le'], 0, 10));
        if ($fin !== '' && $fin > $au) $au = $fin;
        $heures += (float) str_replace(',', '.', (string) $v['heures']);
    }
    if ($aValider) $manque[] = (count($aValider) > 1 ? ($nl ? 'blokken ' : 'blocs ') : ($nl ? 'blok ' : 'bloc ')) . implode(', ', $aValider) . ($nl ? ' te valideren' : ' à valider');
    if ($rates) $manque[] = $rates . ($nl ? ($rates > 1 ? ' blokkerende competenties niet geslaagd' : ' blokkerende competentie niet geslaagd') : ($rates > 1 ? ' compétences bloquantes pas réussies' : ' compétence bloquante pas réussie'));
    return ['complet' => !$manque && ($req + $fac) > 0, 'manque' => $manque, 'requis' => $req, 'acquis' => $acq, 'facultatif' => $fac, 'facultatifAcquis' => $facAcq,
        'continu' => $con, 'continuAcquis' => $conAcq, 'du' => $du, 'au' => $au, 'heures' => $heures];
}

/** L'écran « Application mobile » du CRM. */
function fmt_suivi(): array
{
    $reseau = (array) (doc_termes_lire()['reseau'] ?? []);
    $formateurs = [];
    foreach (db()->query('SELECT id, nom, email, token FROM crm_fmt_formateurs ORDER BY nom') as $f) $formateurs[mb_strtolower((string) $f['nom'])] = $f;
    $cands = [];
    $stages = db()->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN);
    // Le rétro-planning et l'agenda du dossier = l'app du countdown de son emplacement (lien direct, PIN compris).
    $retro = [];
    try {
        require_once __DIR__ . '/countdown.php';
        if (function_exists('cdn_lien_direct')) {
            foreach (db()->query('SELECT p.id, p.prospect, p.nom, p.ouverture, p.pin, p.opp_id, (SELECT COUNT(*) FROM crm_cdn_acces a WHERE a.projet_id = p.id AND a.revoque = 0) AS appareils
                FROM crm_cdn_projets p WHERE p.archive = 0')->fetchAll(PDO::FETCH_ASSOC) as $p) {
                $retro[mb_strtolower((string) $p['prospect'])] = ['id' => (int) $p['id'], 'nom' => (string) $p['nom'], 'ouverture' => (string) ($p['ouverture'] ?? ''),
                    'pin' => (string) ($p['pin'] ?? ''), 'lien' => cdn_lien_direct((string) ($p['pin'] ?? '')), 'oppId' => $p['opp_id'] === null ? null : (int) $p['opp_id'],
                    'appareils' => (int) $p['appareils']];
            }
        }
    } catch (Throwable $e) { error_log('crm formation: countdowns illisibles — ' . $e->getMessage()); }
    foreach (fmt_candidats() as $nom => $c) {
        $tok = fmt_jeton_candidat($nom);
        $noms = fmt_noms($nom, $reseau);
        $vals = fmt_validations($nom);
        $photos = fmt_photos_ids($nom);
        $blocs = [];
        $valides = 0;
        foreach (fmt_blocs() as $b) {
            $n = $b['n'];
            $fn = $noms[$n]['nom'];
            $f = $fn !== '' ? ($formateurs[mb_strtolower($fn)] ?? fmt_formateur($fn)) : null;
            if ($f) $formateurs[mb_strtolower($fn)] = $f;
            $v = $vals[$n] ?? null;
            [$acq, $tot] = fmt_compte($b, $v);
            if ($v) $valides++;
            $blocs[] = [
                'n' => $n, 'formateur' => $fn, 'source' => $noms[$n]['source'],
                'email' => $f ? (string) ($f['email'] ?? '') : '', 'lien' => $f ? fmt_app_url('f', (string) $f['token']) : '',
                'valideLe' => $v ? (string) $v['valide_le'] : '', 'acquis' => $acq, 'total' => $tot, 'photos' => count($photos[$n] ?? []),
            ];
        }
        $cands[] = [
            'nom' => $nom, 'email' => (string) $c['email'], 'lang' => (string) ($c['lang'] ?: 'fr'), 'zone' => (string) $c['zone'],
            'retro' => $retro[mb_strtolower($nom)] ?? null,
            'etape' => (int) $c['stage_idx'], 'etapeNom' => (string) ($stages[(int) $c['stage_idx']] ?? ''),
            'lien' => fmt_app_url('c', $tok), 'valides' => $valides, 'blocs' => $blocs,
        ] + array_intersect_key(fmt_etat_formation($nom, $vals), array_flip(['complet', 'manque', 'requis', 'acquis', 'facultatif', 'facultatifAcquis', 'continu', 'continuAcquis']));
    }
    $listeF = array_values(array_map(fn ($f) => ['nom' => (string) $f['nom'], 'email' => (string) ($f['email'] ?? ''), 'lien' => fmt_app_url('f', (string) $f['token'])], $formateurs));
    usort($listeF, fn ($a, $b) => strcasecmp($a['nom'], $b['nom']));
    return [
        'blocs' => array_map(fn ($b) => ['n' => $b['n'], 'titre' => $b['fr'], 'role' => $b['role'], 'fo' => $b['fo'], 'points' => count($b['items']),
            'phase' => $b['items'][0]['phase'] ?? 'pre'], fmt_blocs()),
        'candidats' => $cands, 'formateurs' => $listeF, 'adresse' => (string) setting('crm_public_url'),
    ];
}

/* ---------------- textes fixes des e-mails et du rapport (relus, jamais d'IA) ---------------- */

function fmt_t(string $lang, string $k): string
{
    static $T = [
        'fr' => [
            'mail_c_objet' => 'Votre formation L’Atelier By : votre application',
            'mail_c' => "Bonjour {prenom},\n\nVoici votre application de formation : vous y suivez les blocs de votre formation, les compétences validées par vos formateurs et votre rapport de formation.\n\n👉 Ouvrir mon application : {lien}\n\nAjoutez-la à l’écran d’accueil de votre téléphone pour la retrouver facilement.\n\nL’équipe L’Atelier By",
            'mail_f_objet' => 'L’Atelier By : votre lien formateur',
            'mail_f' => "Bonjour {prenom},\n\nVoici votre lien formateur L’Atelier By. Il vous montre les candidats que vous formez et les blocs qui vous sont confiés. En fin de formation, vous y confirmez les compétences, ajoutez des photos et signez avec le candidat.\n\n👉 Ouvrir l’application formateur : {lien}\n\nCe lien vous est personnel : ne le transférez pas.\n\nL’équipe L’Atelier By",
            'rap_titre' => 'RAPPORT DE FORMATION ET DE COMPÉTENCES', 'franchise' => 'Franchisé', 'pv' => 'Point de Vente', 'edite' => 'édité le',
            'synthese' => 'Synthèse', 'bloc' => 'Bloc', 'formateur' => 'Formateur', 'valide' => 'Validé le', 'acquis' => 'Acquis',
            'point' => 'Compétence ou formation', 'niveau' => 'Niveau attendu', 'resultat' => 'Résultat', 'commentaire' => 'Commentaire',
            'r_acquis' => 'Acquis', 'r_revoir' => 'À revoir', 'photos' => 'Photos de la formation', 'signatures' => 'Signatures',
            'sig_f' => 'Le formateur', 'sig_c' => 'Le Franchisé', 'du' => 'du', 'au' => 'au', 'heures' => 'heures', 'lieu' => 'Lieu',
            'non_valide' => 'Pas encore validé.', 'remarque' => 'Remarque du formateur',
            'pied' => 'Rapport établi à partir des validations faites par les formateurs dans l’application de formation L’Atelier By.',
            'phase' => 'Phase', 'bloquante' => 'Bloquante', 'oui' => 'oui', 'non' => 'non', 'moy' => 'Moy.', 'profil_bloc' => 'Profil du bloc', 'moy_n' => '(moyenne des {n} formations notées sur les 5 pôles)', 'repere' => 'pointillés : repère du réseau ({r} / 5)', 'sans_poles' => 'réussi / pas réussi seulement', 'profil_fr' => 'Profil du Franchisé', 'att_bloq' => 'Compétences bloquantes réussies', 'att_facul' => 'Non bloquantes réussies', 'moy_pol' => 'Moy. pôles', 'reussi' => 'Réussi', 'pas_reussi' => 'Pas réussi', 'comp' => 'Compétence', 'dates' => 'Dates', 'competences' => 'Compétences',
            'validee' => 'Validée le · par',
            'att_titre' => 'ATTESTATION DE FIN DE FORMATION INITIALE', 'att_no' => 'Attestation n°',
            'att_texte' => 'Le Franchiseur, ASIMA (L’Atelier By), atteste que <b>{nom}</b>, Franchisé du Point de Vente de <b>{pv}</b>, a suivi l’intégralité de la formation initiale prévue à l’article 4.1.1 du Contrat de franchise{periode}, et que <b>toutes les compétences bloquantes du référentiel de formation ({n}) ont été réussies</b>, validées par ses formateurs, bloc par bloc, avec leur signature et celle du Franchisé.',
            'periode' => ', du {du} au {au}', 'periode_h' => ' ({h} heures)',
            'att_s1' => '1 · Parcours : les blocs validés et signés', 'att_s2' => '2 · Compétences évaluées : {a} / {n} réussies', 'att_s3' => '3 · Formation continue (après l’ouverture)',
            'att_continu' => 'Formation continue validée : {a} / {n}. Elle se poursuit après l’ouverture, dans le cadre de la redevance d’assistance (article 8.2.2 du Contrat).',
            'att_theo' => 'Examen théorique : réussi le {date} ({essai} essai) — {themes}.', 'att_theo_non' => 'Examen théorique : pas encore réussi.',
            'fait' => 'Fait à ……………………, le {date}.', 'pour_fr' => 'Pour le Franchiseur',
            'annexe' => 'En annexe : le rapport détaillé de chaque bloc (points notés, photos, signatures du formateur et du Franchisé).',
            'pas_complet' => 'La formation initiale n’est pas encore achevée : {manque}.',
        ],
        'nl' => [
            'mail_c_objet' => 'Uw opleiding bij L’Atelier By: uw app',
            'mail_c' => "Beste {prenom},\n\nHier is uw opleidingsapp: u volgt er de blokken van uw opleiding, de competenties die uw opleiders hebben gevalideerd en uw opleidingsrapport.\n\n👉 Mijn app openen: {lien}\n\nVoeg ze toe aan het beginscherm van uw telefoon om ze makkelijk terug te vinden.\n\nHet team van L’Atelier By",
            'mail_f_objet' => 'L’Atelier By: uw opleiderslink',
            'mail_f' => "Beste {prenom},\n\nHier is uw opleiderslink van L’Atelier By. U ziet er de kandidaten die u opleidt en de blokken die u zijn toevertrouwd. Aan het einde van de opleiding bevestigt u er de competenties, voegt u foto’s toe en ondertekent u samen met de kandidaat.\n\n👉 De opleidersapp openen: {lien}\n\nDeze link is persoonlijk: stuur hem niet door.\n\nHet team van L’Atelier By",
            'rap_titre' => 'OPLEIDINGS- EN COMPETENTIERAPPORT', 'franchise' => 'Franchisenemer', 'pv' => 'Verkooppunt', 'edite' => 'opgesteld op',
            'synthese' => 'Overzicht', 'bloc' => 'Blok', 'formateur' => 'Opleider', 'valide' => 'Gevalideerd op', 'acquis' => 'Verworven',
            'point' => 'Competentie of opleiding', 'niveau' => 'Verwacht niveau', 'resultat' => 'Resultaat', 'commentaire' => 'Opmerking',
            'r_acquis' => 'Verworven', 'r_revoir' => 'Te herhalen', 'photos' => 'Foto’s van de opleiding', 'signatures' => 'Handtekeningen',
            'sig_f' => 'De opleider', 'sig_c' => 'De Franchisenemer', 'du' => 'van', 'au' => 'tot', 'heures' => 'uur', 'lieu' => 'Plaats',
            'non_valide' => 'Nog niet gevalideerd.', 'remarque' => 'Opmerking van de opleider',
            'pied' => 'Rapport opgesteld op basis van de validaties door de opleiders in de opleidingsapp van L’Atelier By.',
            'phase' => 'Fase', 'bloquante' => 'Blokkerend', 'oui' => 'ja', 'non' => 'nee', 'moy' => 'Gem.', 'profil_bloc' => 'Profiel van het blok', 'moy_n' => '(gemiddelde van de {n} opleidingen gescoord op de 5 polen)', 'repere' => 'stippellijn: referentie van het netwerk ({r} / 5)', 'sans_poles' => 'enkel geslaagd / niet geslaagd', 'profil_fr' => 'Profiel van de Franchisenemer', 'att_bloq' => 'Geslaagde blokkerende competenties', 'att_facul' => 'Geslaagde niet-blokkerende competenties', 'moy_pol' => 'Gem. polen', 'reussi' => 'Geslaagd', 'pas_reussi' => 'Niet geslaagd', 'comp' => 'Competentie', 'dates' => 'Data', 'competences' => 'Competenties',
            'validee' => 'Gevalideerd op · door',
            'att_titre' => 'ATTEST VAN EINDE VAN DE INITIËLE OPLEIDING', 'att_no' => 'Attest nr.',
            'att_texte' => 'De Franchisegever, ASIMA (L’Atelier By), verklaart dat <b>{nom}</b>, Franchisenemer van het Verkooppunt van <b>{pv}</b>, de volledige initiële opleiding bepaald in artikel 4.1.1 van de Franchiseovereenkomst heeft gevolgd{periode}, en dat <b>alle blokkerende competenties van het opleidingsreferentiekader ({n}) geslaagd zijn</b>, gevalideerd door zijn opleiders, blok per blok, met hun handtekening en die van de Franchisenemer.',
            'periode' => ', van {du} tot {au}', 'periode_h' => ' ({h} uur)',
            'att_s1' => '1 · Traject: de gevalideerde en ondertekende blokken', 'att_s2' => '2 · Geëvalueerde competenties: {a} / {n} geslaagd', 'att_s3' => '3 · Permanente opleiding (na de opening)',
            'att_continu' => 'Gevalideerde permanente opleiding: {a} / {n}. Ze loopt verder na de opening, in het kader van de bijstandsvergoeding (artikel 8.2.2 van de Overeenkomst).',
            'att_theo' => 'Theoretisch examen: geslaagd op {date} ({essai} poging) — {themes}.', 'att_theo_non' => 'Theoretisch examen: nog niet geslaagd.',
            'fait' => 'Opgemaakt te ……………………, op {date}.', 'pour_fr' => 'Voor de Franchisegever',
            'annexe' => 'In bijlage: het gedetailleerde rapport van elk blok (genoteerde punten, foto’s, handtekeningen van de opleider en de Franchisenemer).',
            'pas_complet' => 'De initiële opleiding is nog niet afgerond: {manque}.',
        ],
    ];
    $lang = $lang === 'nl' ? 'nl' : 'fr';
    return $T[$lang][$k] ?? $T['fr'][$k] ?? $k;
}

/** Envoie le lien par e-mail (candidat : sa langue ; formateur : français). */
function fmt_envoyer(string $role, string $email, string $nom, string $lien, string $lang): array
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'adresse'];
    if (!smtp_configured()) return ['ok' => false, 'error' => 'sans_smtp'];
    $prenom = trim(explode(' ', trim($nom))[0] ?? '') ?: $nom;
    $k = $role === 'f' ? 'mail_f' : 'mail_c';
    $corps = strtr(fmt_t($lang, $k), ['{prenom}' => $prenom, '{lien}' => $lien]);
    $objet = fmt_t($lang, $k . '_objet');
    $err = null;
    $ok = smtp_send($email, $objet, $corps, $err, [], mail_html_for($corps, $lang === 'nl' ? 'nl' : 'fr'));
    return $ok ? ['ok' => true] : ['ok' => false, 'error' => $err ?: 'envoi'];
}

/* ---------------- rapport PDF ---------------- */

/** L'en-tête commun des PDF de formation (rapport, attestation) : styles « papier » lisibles par wkhtmltopdf. */
function fmt_pdf_debut(string $lang): string
{
    return '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><style>'
        . '@page{size:A4;margin:14mm 14mm 16mm}body{font-family:Arial,Helvetica,sans-serif;color:#1D1D1F;font-size:9.5pt;line-height:1.4}'
        . 'h1{font-size:15pt;margin:4mm 0 1mm}h2{font-size:11pt;margin:6mm 0 2mm}table{width:100%;border-collapse:collapse;margin:0 0 3mm}'
        . 'td,th{border:.25mm solid #C7C7CC;padding:1.6mm 2mm;text-align:left;vertical-align:top}th{background:#F2F2F7;font-weight:bold}'
        . '.bande{background:#8D1D2C;color:#fff;padding:2mm 3mm;font-weight:bold;margin-top:6mm}.ok{color:#1A6629;font-weight:bold}.rv{color:#A0610A;font-weight:bold}'
        . '.ph td{border:0;padding:1mm;width:33%}.ph img{width:100%;height:48mm;object-fit:cover}.sig img{height:22mm}.gris{color:#86868B}.bloc{page-break-before:always}'
        // Impression soignée : un titre n'est jamais seul en bas de page, une rangée de photos et le
        // cadre des signatures ne se coupent pas, l'en-tête du tableau se répète sur la page suivante.
        . 'h1,h2,.bande{page-break-after:avoid;break-after:avoid}thead{display:table-header-group}tr{page-break-inside:avoid;break-inside:avoid}'
        . '.garde{page-break-inside:avoid;break-inside:avoid}.ph,.sig{page-break-inside:avoid;break-inside:avoid}'
        . '.nb{white-space:nowrap}.ssig img{height:6mm;max-width:13mm;vertical-align:middle;margin-right:1mm}.phase td{background:#F8F8FA;font-weight:bold;color:#5A5A5F;font-size:8.5pt;letter-spacing:.04em}'
        . '.sigs td{height:30mm;width:50%;vertical-align:top}.pts td,.pts th{font-size:8.5pt}.pts th.pl{font-size:7pt;font-weight:normal;width:12mm;text-align:center}.pts td.pl{text-align:center}.att p{margin:3mm 0;line-height:1.5}.no{color:#86868B;font-size:8.5pt}'
        . '</style></head><body>';
}

function fmt_rapport_html(string $prospect): string
{
    $st = db()->prepare('SELECT name, lang, zone FROM crm_candidates WHERE name = ? LIMIT 1');
    $st->execute([$prospect]);
    $c = $st->fetch() ?: ['name' => $prospect, 'lang' => 'fr', 'zone' => ''];
    $lang = (string) $c['lang'] === 'nl' ? 'nl' : 'fr';
    $t = fn ($k) => fmt_t($lang, $k);
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $vals = fmt_validations($prospect, true);
    $noms = fmt_noms($prospect);
    $date = fn ($d) => $d ? date('d/m/Y', strtotime((string) $d)) : '';
    $logo = '<img src="img/logo.png" alt="L’Atelier By" style="height:12mm">';
    $h = fmt_pdf_debut($lang);
    $h .= '<table style="border:0"><tr><td style="border:0">' . $logo . '</td><td style="border:0;text-align:right" class="gris">' . $e($t('edite')) . ' ' . date('d/m/Y') . '</td></tr></table>';
    $h .= '<h1>' . $e($t('rap_titre')) . '</h1><div>' . $e($t('franchise')) . ' : <b>' . $e($c['name']) . '</b>' . ($c['zone'] !== '' ? ' · ' . $e($t('pv')) . ' : ' . $e($c['zone']) : '') . '</div>';
    $h .= '<h2>' . $e($t('synthese')) . '</h2><table><thead><tr><th>' . $e($t('bloc')) . '</th><th>' . $e($t('phase')) . '</th><th>' . $e($t('formateur')) . '</th><th>' . $e($t('valide')) . '</th><th>' . $e($t('acquis')) . '</th></tr></thead>';
    foreach (fmt_blocs() as $b) {
        $v = $vals[$b['n']] ?? null;
        [$acq, $tot] = fmt_compte($b, $v);
        $h .= '<tr><td>' . $b['n'] . '. ' . $e($b[$lang] ?? $b['fr']) . '</td><td class="nb">' . $e(fmt_phase((string) ($b['items'][0]['phase'] ?? 'pre'), $lang)) . '</td><td>' . $e($v['formateur'] ?? $noms[$b['n']]['nom']) . '</td><td>' . ($v ? $date($v['valide_le']) : '—') . '</td><td>' . ($v ? "$acq / $tot" : '—') . '</td></tr>';
    }
    $h .= '</table><div class="gris">' . $e($t('pied')) . '</div>';
    $phSt = db()->prepare('SELECT mime, data FROM crm_fmt_photos WHERE prospect = ? AND bloc = ? ORDER BY id');
    foreach (fmt_blocs() as $b) {
        $v = $vals[$b['n']] ?? null;
        if (!$v) continue;
        $h .= '<div class="bloc"><div class="bande">' . $e(mb_strtoupper(($lang === 'nl' ? 'Blok ' : 'Bloc ') . $b['n'] . ' · ' . ($b[$lang] ?? $b['fr']))) . ' &nbsp; ' . $e($b['fo']) . '</div>';
        $h .= '<p>' . $e($t('formateur')) . ' : <b>' . $e($v['formateur']) . '</b> (' . $e($lang === 'nl' ? $b['roleNl'] : $b['role']) . ')'
            . ($v['du'] ? ' · ' . $e($t('du')) . ' ' . $date($v['du']) : '') . ($v['au'] ? ' ' . $e($t('au')) . ' ' . $date($v['au']) : '')
            . ($v['heures'] ? ' · ' . $e($v['heures']) . ' ' . $e($t('heures')) : '') . ($v['lieu'] ? ' · ' . $e($t('lieu')) . ' : ' . $e($v['lieu']) : '') . '</p>';
        // Le graphique « spider » du bloc : la moyenne des formations notées sur les 5 pôles.
        $notes = array_values(array_filter(array_map(fn ($it) => (array) ($v['items'][$it['id']] ?? []), $b['items']), fn ($r) => is_array($r['poles'] ?? null)));
        if ($moy = fmt_moyennes($notes)) {
            $h .= '<table class="garde" style="border:0"><tr><td style="border:0;width:96mm">' . fmt_spider_img($moy, $lang) . '</td><td style="border:0;vertical-align:middle"><b>'
                . $e($t('profil_bloc')) . '</b> ' . $e(strtr($t('moy_n'), ['{n}' => count($notes)])) . '<br>'
                . $e(implode(' · ', array_map(fn ($p, $x) => $p[$lang] . ' ' . str_replace('.', ',', (string) $x), fmt_poles(), $moy)))
                . (fmt_repere() ? '<br><span class="gris">' . $e(strtr($t('repere'), ['{r}' => str_replace('.', ',', (string) fmt_repere())])) . '</span>' : '') . '</td></tr></table>';
        }
        $nomsP = array_map(fn ($p) => $p[$lang], fmt_poles());
        // Les colonnes des pôles seulement quand une formation du bloc a été notée (sinon le nom serait écrasé).
        $avecP = (bool) array_filter($b['items'], fn ($it) => is_array(($v['items'][$it['id']] ?? [])['poles'] ?? null));
        $h .= '<table class="pts"><thead><tr><th style="width:' . ($avecP ? '30' : '46') . '%">' . $e($t('point')) . '</th><th>' . $e($t('bloquante')) . '</th><th>' . $e($t('resultat')) . '</th>'
            . ($avecP ? implode('', array_map(fn ($n) => '<th class="pl">' . $e($n) . '</th>', $nomsP)) . '<th class="pl">' . $e($t('moy')) . '</th>' : '') . '<th>' . $e($t('commentaire')) . '</th></tr></thead>';
        foreach ($b['items'] as $it) {
            $r = (array) ($v['items'][$it['id']] ?? []);
            $etat = fmt_etat_point($r);
            // Le détail de chaque formation et compétence (client, 4 nov. 2026) : nom, description, code et phase.
            $desc = (string) ($lang === 'nl' ? ($it['dnl'] ?? '') : ($it['dfr'] ?? ''));
            $desc = in_array($desc, ['Formation suivie', 'Opleiding gevolgd', 'Formation continue', 'Permanente opleiding'], true) ? '' : $desc;
            $pl = is_array($r['poles'] ?? null) ? $r['poles'] : null;
            $h .= '<tr><td><b>' . $e($lang === 'nl' ? $it['nl'] : $it['fr']) . '</b>' . ($desc !== '' ? '<br><span class="gris">' . $e($desc) . '</span>' : '')
                . '<br><span class="gris" style="font-size:7.5pt">' . $e($it['fo'] . ($it['fo'] !== $it['id'] ? ' · ' . $it['id'] : '') . ' · ' . fmt_phase((string) ($r['phase'] ?? $it['phase']), $lang)) . '</span></td><td class="nb">'
                . $e(fmt_bloq_de($r, $it) ? $t('oui') : $t('non')) . '</td><td class="nb">'
                . ($etat === 'acquis' ? '<span class="ok">' . $e($t('reussi')) . '</span>' : ($etat === 'revoir' ? '<span class="rv">' . $e($t('pas_reussi')) . '</span>' : '—')) . '</td>'
                . ($pl ? implode('', array_map(fn ($x) => '<td class="pl">' . (int) $x . '</td>', $pl)) . '<td class="pl"><b>' . str_replace('.', ',', (string) round(array_sum($pl) / 5, 1)) . '</b></td>'
                    : ($avecP ? '<td class="pl gris" colspan="6">' . $e($t('sans_poles')) . '</td>' : ''))
                . '<td>' . $e($r['com'] ?? '') . '</td></tr>';
        }
        $h .= '</table>';
        if (trim((string) $v['commentaire']) !== '') $h .= '<p><b>' . $e($t('remarque')) . '</b> : ' . nl2br($e($v['commentaire'])) . '</p>';
        $phSt->execute([$prospect, $b['n']]);
        $ph = $phSt->fetchAll();
        if ($ph) {
            $h .= '<div class="garde"><h2>' . $e($t('photos')) . '</h2><table class="ph">';
            foreach (array_chunk($ph, 3) as $ligne) {
                $h .= '<tr>';
                foreach ($ligne as $p) $h .= '<td><img src="' . fmt_photo_pdf((string) $p['data']) . '"></td>';
                $h .= str_repeat('<td></td>', 3 - count($ligne)) . '</tr>';
            }
            $h .= '</table></div>';
        }
        $h .= '<div class="garde"><h2>' . $e($t('signatures')) . '</h2><table class="sig"><tr>'
            . '<td style="width:50%"><b>' . $e($t('sig_f')) . '</b> · ' . $e($v['formateur']) . ' · ' . $date($v['valide_le']) . '<br>' . (str_starts_with((string) $v['sig_formateur'], 'data:image/png;base64,') ? '<img src="' . $e($v['sig_formateur']) . '">' : '') . '</td>'
            . '<td><b>' . $e($t('sig_c')) . '</b> · ' . $e($c['name']) . ' · ' . $date($v['valide_le']) . '<br>' . (str_starts_with((string) $v['sig_candidat'], 'data:image/png;base64,') ? '<img src="' . $e($v['sig_candidat']) . '">' : '') . '</td></tr></table></div></div>';
    }
    return $h . '</body></html>';
}

/** Le référentiel des compétences pour le CRM (onglet « Compétences ») et pour le Guide. */
function fmt_referentiel(): array
{
    $base = [];
    foreach (require __DIR__ . '/formation_blocs.php' as $bl) foreach ($bl['items'] as $it) $base[$it['id']] = $it;
    $blocs = [];
    foreach (fmt_blocs() as $b) {
        $blocs[] = ['n' => $b['n'], 'fr' => $b['fr'], 'nl' => $b['nl'], 'role' => $b['role'], 'roleNl' => $b['roleNl'], 'fo' => $b['fo'],
            'heures' => $b['heures'], 'heuresDefaut' => (float) (FMT_HEURES_DEFAUT[$b['n']] ?? 0),
            'items' => array_map(fn ($it) => ['id' => $it['id'], 'fr' => $it['fr'], 'nl' => $it['nl'], 'fo' => $it['fo'], 'dfr' => $it['dfr'], 'phase' => $it['phase'], 'bloq' => (bool) $it['bloq'], 'poles' => (bool) $it['poles'],
                'phaseDefaut' => $base[$it['id']]['phase'] ?? $it['phase'], 'bloqDefaut' => (bool) ($base[$it['id']]['bloq'] ?? $it['bloq']), 'polesDefaut' => (bool) ($base[$it['id']]['poles'] ?? $it['poles']),
                'crit' => $it['crit'], 'critNl' => $it['critNl'], 'critPropose' => $it['critPropose'], 'critPropFr' => $it['critPropFr'], 'critPropNl' => $it['critPropNl'],
                'renouv' => $it['renouv'], 'renouvDefaut' => (int) (fmt_criteres()[$it['id']][2] ?? 0), 'heures' => $it['heures'], 'fiche' => $it['fiche'], 'ficheNom' => $it['ficheNom'],
                'video' => $it['video'], 'profils' => $it['profils']], $b['items'])];
    }
    require_once __DIR__ . '/manuel.php';
    return [
        // D'où viennent blocs et pôles : le Cockpit (l'éditeur, lot 4b), ou le repli local quand il ne les a jamais rendus.
        'source' => mo_ref_guides_source('blocs'),
        'nomsPoles' => fmt_poles(), 'repere' => fmt_repere(),
        'phases' => array_map(fn ($k) => ['k' => $k, 'fr' => FMT_PHASES[$k][0], 'nl' => FMT_PHASES[$k][1]], array_keys(FMT_PHASES)),
        'blocs' => $blocs,
        'guide' => ['fr' => ['suivi' => fmt_guide_html('suivi', 'fr'), 'fiches' => fmt_guide_html('fiches', 'fr'), 'continue' => fmt_formations_continues_html('fr'), 'quiforme' => fmt_qui_forme_html('fr'), 'catalogue' => fmt_catalogue_html('fr'), 'competences' => fmt_competences_html('fr'), 'plans' => fmt_plans_html('fr'), 'evaluations' => fmt_evaluations_html('fr')],
            'nl' => ['suivi' => fmt_guide_html('suivi', 'nl'), 'fiches' => fmt_guide_html('fiches', 'nl'), 'continue' => fmt_formations_continues_html('nl'), 'quiforme' => fmt_qui_forme_html('nl'), 'catalogue' => fmt_catalogue_html('nl'), 'competences' => fmt_competences_html('nl'), 'plans' => fmt_plans_html('nl'), 'evaluations' => fmt_evaluations_html('nl')]],
        // Les textes du référentiel restés en français dans le guide NL (doc_nl) : Générer les montre, à traduire ou relire.
        'manquantsNl' => doc_nl_manquants(),
    ];
}

/**
 * La liste des formations continues du Réseau (annexe 17 du DIP, § 4 ; client, 25 nov. 2026 : « la liste des formations est
 * à chaque fois à mettre à jour et à aller chercher dans le module Formations ») : chaque formation de phase « continue »
 * (`con`) du référentiel EN COURS — celui du module Formations du Cockpit, sinon le référentiel local (fmt_blocs) —, dans
 * l'ordre des blocs, sans doublon. L'annexe la porte dans <section data-formation="continue"> ; '' = la liste du modèle reste.
 */
/**
 * Les plans de formation par profil du module Formations : GET /formation/v25 du Cockpit (`plans` : code, nom, format,
 * blocs {nom, contenu[], formations[]}), gardé 30 min (crm_nl_cache) et rendu tel quel quand le Cockpit se tait. Le
 * Cockpit muet il y a moins de cinq minutes (MO_REF_ECHEC) : la copie seule, sans nouvel appel. [] = jamais lu.
 */
function fmt_v25_plans(): array
{
    static $p = null;
    if ($p !== null) return $p;
    require_once __DIR__ . '/manuel.php';
    require_once __DIR__ . '/newsletters.php';
    $d = null;
    $echec = json_decode((string) (setting(MO_REF_ECHEC) ?? ''), true);
    if (is_array($echec) && (int) ($echec['at'] ?? 0) > time() - MO_REF_FRAIS_S) {
        try {
            $st = db()->prepare('SELECT data FROM crm_nl_cache WHERE cle = ?');
            $st->execute(['cockpit:/formation/v25']);
            $d = json_decode((string) ($st->fetchColumn() ?: ''), true);
        } catch (Throwable $e) { $d = null; }
    } else {
        $err = null;
        try { $d = nl_cockpit_get('/formation/v25', $err, false, 12); } catch (Throwable $e) { $d = null; }
    }
    $out = [];
    foreach ((array) ($d['plans'] ?? []) as $pl) {
        if (!is_array($pl) || trim((string) ($pl['nom'] ?? '')) === '') continue;
        $blocs = [];
        foreach ((array) ($pl['blocs'] ?? []) as $b) {
            if (!is_array($b) || trim((string) ($b['nom'] ?? '')) === '') continue;
            $blocs[] = ['nom' => trim((string) $b['nom']), 'contenu' => array_values(array_filter(array_map(fn ($x) => trim((string) $x), (array) ($b['contenu'] ?? [])), 'strlen')),
                'formations' => array_values(array_filter(array_map(fn ($x) => trim((string) $x), (array) ($b['formations'] ?? [])), 'strlen'))];
        }
        $out[] = ['code' => trim((string) ($pl['code'] ?? '')), 'nom' => trim((string) $pl['nom']), 'format' => trim((string) ($pl['format'] ?? '')), 'blocs' => $blocs];
    }
    return $p = $out;
}

/**
 * Guide des formations, § 6 « Plans de formation par profil » (DIP v61) : les plans du module Formations (fmt_v25_plans)
 * — par plan, son nom (sans « Plan » en tête), son format (une parenthèse qui nomme des personnes est retirée : des rôles,
 * jamais des noms), puis un tableau Bloc · Contenu · Formations. En néerlandais (le module n'a pas de NL) : le titre, le
 * format et chaque bloc de l'ancien tableau NL du modèle, au même rang, quand le bloc enseigne les mêmes formations ;
 * sinon le français. La logique et le budget du module (internes) ne sont jamais écrits. '' = jamais lu.
 */
function fmt_plans_html(string $lang): string
{
    $plans = fmt_v25_plans();
    if (!$plans) return '';
    $nl = $lang === 'nl';
    $e = fn ($t) => htmlspecialchars((string) $t, ENT_NOQUOTES, 'UTF-8');
    $rang = ['PF-ETU' => 0, 'PF-VEND' => 1, 'PF-GER' => 2, 'PF-MULTI' => 3];
    $anc = [];
    if ($nl) {
        $corps = (string) (((array) (require __DIR__ . '/dip_nl_2026_10.php'))['guide-formations-competences']['body'] ?? '');
        $a = strpos($corps, '<h2>6.'); $b = $a === false ? false : strpos($corps, '<h2>7.', $a);
        if ($a !== false && $b === false) $b = strpos($corps, '<section data-tfbuddy', $a);
        if ($a !== false && $b !== false) foreach (preg_split('#(?=<h3>)#', substr($corps, $a, $b - $a)) as $m) {
            if (!preg_match('#^<h3>(.*?)</h3>#su', $m, $t)) continue;
            $pl = ['titre' => html_entity_decode($t[1], ENT_QUOTES, 'UTF-8'), 'format' => '', 'blocs' => []];
            if (preg_match('#<p><strong>[^<]*</strong>\s*(.*?)</p>#su', $m, $f)) $pl['format'] = html_entity_decode(strip_tags($f[1]), ENT_QUOTES, 'UTF-8');
            preg_match_all('#<tr><td>\d+\.\s*(.*?)</td><td>(.*?)</td><td>(.*?)</td></tr>#su', $m, $rr, PREG_SET_ORDER);
            foreach ($rr as $r) $pl['blocs'][] = ['nom' => html_entity_decode($r[1], ENT_QUOTES, 'UTF-8'),
                'contenu' => array_map(fn ($x) => html_entity_decode(strip_tags($x), ENT_QUOTES, 'UTF-8'), preg_split('#<br\s*/?>#', $r[2])),
                'fo' => preg_replace('/\s+/', '', strip_tags($r[3]))];
            $anc[] = $pl;
        }
    }
    $T = $nl ? ['Formaat:', 'Blok', 'Inhoud', 'Opleidingen'] : ['Format :', 'Bloc', 'Contenu', 'Formations'];
    $h = '';
    foreach ($plans as $i => $pl) {
        $vieux = $nl ? ($anc[$rang[$pl['code']] ?? $i] ?? null) : null;
        $titre = trim(preg_replace('/^Plan\s+/u', '', $pl['nom']));
        $titre = mb_strtoupper(mb_substr($titre, 0, 1)) . mb_substr($titre, 1);
        $format = trim(preg_replace('#\s*\([^)]*\p{Lu}\p{Ll}+\s*/\s*\p{Lu}[^)]*\)#u', '', $pl['format']));
        if ($vieux) { $titre = $vieux['titre'] ?: doc_nl($titre); $format = $vieux['format'] ?: ($format !== '' ? doc_nl($format) : ''); }
        elseif ($nl) { $titre = doc_nl($titre); if ($format !== '') $format = doc_nl($format); }
        $h .= '<h3>' . $e($titre) . "</h3>\n";
        if ($format !== '') $h .= '<p><strong>' . $T[0] . '</strong> ' . $e($format) . "</p>\n";
        $h .= '<table><thead><tr><td><strong>' . $T[1] . '</strong></td><td><strong>' . $T[2] . '</strong></td><td><strong>' . $T[3] . "</strong></td></tr></thead>\n";
        foreach ($pl['blocs'] as $k => $b) {
            $nom = $b['nom']; $contenu = $b['contenu'];
            $v = $vieux['blocs'][$k] ?? null;
            if ($v && $v['fo'] === implode(',', $b['formations'])) { $nom = $v['nom']; $contenu = $v['contenu']; }
            elseif ($nl) { $nom = doc_nl($nom); $contenu = array_map('doc_nl', $contenu); }
            $h .= '<tr><td>' . ($k + 1) . '. ' . $e($nom) . '</td><td>' . implode('<br>', array_map($e, $contenu)) . '</td><td style="white-space:nowrap">' . $e(implode(', ', $b['formations'])) . "</td></tr>\n";
        }
        $h .= "</table>\n";
    }
    return $h;
}

/** Les familles de compétences du référentiel (code du module → FR, NL), dans l'ordre du guide. */
const FMT_FAMILLES = ['C-VENTE' => ['Vente', 'Verkoop'], 'C-TRANS' => ['Transversal', 'Transversaal'], 'C-PROD' => ['Production', 'Productie'],
    'C-TRAITEUR' => ['Traiteur', 'Traiteur'], 'C-BARISTA' => ['Barista', 'Barista'], 'C-SANDWICH' => ['Sandwicherie', 'Broodjeszaak'],
    'C-SALADE' => ['Salades et bowls', 'Salades en bowls'], 'C-FROMAGE' => ['Fromages', 'Kaas'], 'C-CC' => ['Click & Collect et livraison', 'Click & Collect en levering'],
    'C-WEB' => ['Webshop', 'Webshop'], 'C-STOCK' => ['Stocks', 'Voorraad'], 'C-PLAN' => ['Planification', 'Planning'],
    'C-RH' => ['Ressources humaines', 'Personeelsbeleid'], 'C-PILOTAGE' => ['Pilotage', 'Sturing'], 'C-MULTI' => ['Plusieurs boutiques', 'Meerdere winkels']];

/**
 * Guide des formations, § 5 « Compétences à acquérir » (DIP v60) : les compétences du module Formations du Cockpit
 * (référentiel `competences` : code, famille, nom, description, formation), en un tableau SERRÉ sur deux colonnes —
 * une carte par famille (nom, nombre), chaque compétence (nom, description en petit) et sa formation. En néerlandais :
 * le nom / la description du module, sinon ceux du point du bloc (même code), sinon ceux de l'ancien tableau du modèle
 * (la ligne la plus proche de la même famille), sinon le français. '' = le Cockpit n'a jamais rendu ses compétences.
 */
function fmt_competences_html(string $lang): string
{
    $comps = fmt_cockpit('competences');
    if (!$comps) return '';
    $nl = $lang === 'nl';
    $e = fn ($t) => htmlspecialchars((string) $t, ENT_NOQUOTES, 'UTF-8');
    $plat = fn ($t) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $t), ENT_QUOTES, 'UTF-8'))), 'UTF-8');
    // Néerlandais déjà relu : les points des blocs (par code), puis l'ancien tableau du modèle (FR ↔ NL, même rang).
    $bloc = []; $ancFr = []; $ancNl = [];
    if ($nl) {
        foreach (fmt_blocs() as $b) foreach ($b['items'] as $it) if (str_starts_with((string) $it['id'], 'C-')) $bloc[$it['id']] = $it;
        $lire = function (string $corps): array {
            $a = strpos($corps, '<h2>5.'); $b = $a === false ? false : strpos($corps, '<h2>6.', $a);
            if ($a === false || $b === false) return [];
            $out = []; $f = -1;
            foreach (preg_split('#(?=<h3>)#', substr($corps, $a, $b - $a)) as $morceau) {
                if (!str_starts_with($morceau, '<h3>')) continue;
                $f++;
                preg_match_all('#<tr><td>(.*?)</td><td>(.*?)</td><td>#su', $morceau, $mm, PREG_SET_ORDER);
                foreach ($mm as $m) $out[$f][] = [$m[1], $m[2]];
            }
            return $out;
        };
        foreach ((array) (require __DIR__ . '/dip_2026_10.php') as $m) if (($m['code'] ?? '') === 'guide-formations-competences') $ancFr = $lire((string) $m['body']);
        $ancNl = $lire((string) (((array) (require __DIR__ . '/dip_nl_2026_10.php'))['guide-formations-competences']['body'] ?? ''));
    }
    $ordreFam = array_keys(FMT_FAMILLES);
    $fams = [];
    foreach ($comps as $c) {
        $fam = trim((string) ($c['famille'] ?? '')) ?: 'C-AUTRE';
        $fr = trim((string) ($c['fr'] ?? '')); $desc = trim((string) ($c['description'] ?? ''));
        if ($fr === '') continue;
        $nom = $fr; $de = $desc;
        if ($nl) {
            $nom = trim((string) ($c['nl'] ?? '')); $de = '';
            $it = $bloc[$c['code'] ?? ''] ?? null;
            if ($nom === '' && $it) { $nom = trim((string) $it['nl']); $de = trim((string) ($it['dnl'] ?? '')); }
            if ($nom === '' || $de === '') {
                // La ligne la plus proche de l'ancien tableau, dans la même famille.
                $fi = array_search($fam, $ordreFam, true); $best = -1; $score = 0.0;
                foreach ($fi === false ? [] : ($ancFr[$fi] ?? []) as $k => [$n0, $d0]) {
                    similar_text($plat($fr . ' ' . $desc), $plat($n0 . ' ' . $d0), $pc);
                    if ($pc > $score) { $score = $pc; $best = $k; }
                }
                if ($best >= 0 && $score >= 40 && isset($ancNl[$fi][$best])) {
                    if ($nom === '') $nom = html_entity_decode(strip_tags($ancNl[$fi][$best][0]), ENT_QUOTES, 'UTF-8');
                    if ($de === '') $de = html_entity_decode(strip_tags($ancNl[$fi][$best][1]), ENT_QUOTES, 'UTF-8');
                }
            }
            if ($nom === '') $nom = doc_nl($fr);
            if ($de === '' && $desc !== '') $de = doc_nl($desc);
        }
        $fams[$fam][] = ['nom' => $nom, 'desc' => $de, 'fo' => trim((string) ($c['formation'] ?? ''))];
    }
    if (!$fams) return '';
    uksort($fams, function ($a, $b) use ($ordreFam) {
        $ia = array_search($a, $ordreFam, true); $ib = array_search($b, $ordreFam, true);
        return ($ia === false ? 99 : $ia) <=> ($ib === false ? 99 : $ib) ?: strcmp($a, $b);
    });
    $titre = function (string $fam) use ($nl) {
        if (isset(FMT_FAMILLES[$fam])) return FMT_FAMILLES[$fam][$nl ? 1 : 0];
        $t = mb_strtolower(str_replace(['C-', '_'], ['', ' '], $fam), 'UTF-8');
        return mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    };
    $n = array_sum(array_map('count', $fams));
    $carte = function (string $fam, array $ls) use ($e, $titre) {
        $h = '<table style="width:100%;border-collapse:collapse;margin:0 0 3mm;font-size:8.5pt;line-height:1.3">'
            . '<tr><td colspan="2" style="border:0;border-bottom:.4mm solid #8D1D2C;padding:0 0 1mm"><strong>' . $e($titre($fam)) . '</strong> <span style="color:#7A736A">· ' . count($ls) . '</span></td></tr>';
        foreach ($ls as $r) $h .= '<tr style="page-break-inside:avoid"><td style="border:0;border-bottom:.2mm solid #E6E0D8;padding:1mm 1.5mm 1mm 0">' . $e($r['nom'])
            . ($r['desc'] !== '' ? '<br><span style="color:#5C5852;font-size:7.5pt">' . $e($r['desc']) . '</span>' : '') . '</td>'
            . '<td style="border:0;border-bottom:.2mm solid #E6E0D8;padding:1mm 0;width:13mm;white-space:nowrap;text-align:right;color:#5C5852">' . $e($r['fo']) . '</td></tr>';
        return $h . '</table>';
    };
    $h = '<p>' . ($nl ? $n . ' competenties, verdeeld over ' . count($fams) . ' families; elke competentie wordt aangeleerd in de vermelde opleiding (§ 4).'
        : $n . ' compétences, réparties en ' . count($fams) . ' familles ; chacune est enseignée par la formation indiquée (§ 4).') . "</p>\n"
        . '<table style="width:100%;border-collapse:collapse;margin:0">';
    $liste = array_keys($fams);
    for ($i = 0; $i < count($liste); $i += 2) {
        $g = $liste[$i]; $d = $liste[$i + 1] ?? null;
        $h .= '<tr style="page-break-inside:avoid"><td style="border:0;padding:0 3mm 0 0;width:50%;vertical-align:top">' . $carte($g, $fams[$g]) . '</td>'
            . '<td style="border:0;padding:0 0 0 3mm;width:50%;vertical-align:top">' . ($d !== null ? $carte($d, $fams[$d]) : '') . "</td></tr>\n";
    }
    return $h . '</table>';
}

/**
 * Le classement des formations du module (catalogue § 4, évaluations § 7) : le domaine de chaque formation (celui dont
 * le plus de sous-catégories la citent ; à égalité, le premier), le titre des domaines, leur ordre (+ '~' = les autres)
 * et le nom de chaque formation dans la langue — celui du module sans « Formation » en tête ; en néerlandais, celui du
 * module, sinon celui du catalogue NL du modèle, sinon celui du bloc, sinon le français. null = jamais lu.
 */
function fmt_module_classement(string $lang): ?array
{
    static $memo = [];
    if (array_key_exists($lang, $memo)) return $memo[$lang];
    $forms = fmt_cockpit('formations');
    if (!$forms) return $memo[$lang] = null;
    $nl = $lang === 'nl';
    $trad = [];
    if ($nl) {
        foreach (fmt_blocs() as $b) foreach ($b['items'] as $it) if (trim((string) ($it['nl'] ?? '')) !== '') $trad[$it['id']] = trim((string) $it['nl']);
        $lib = @include __DIR__ . '/dip_nl_2026_10.php';
        $corps = (string) ($lib['guide-formations-competences']['body'] ?? '');
        $a = strpos($corps, '<h2>4.'); $b = $a === false ? false : strpos($corps, '<h2>5.', $a);
        if ($a !== false && $b !== false && preg_match_all('#<tr><td[^>]*>(FO-\d+)</td><td>([^<]+)</td>#u', substr($corps, $a, $b - $a), $mm, PREG_SET_ORDER))
            foreach ($mm as $m) $trad[$m[1]] = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
    }
    $cite = []; $titres = []; $ordre = [];
    foreach ((array) (fmt_cockpit('domaines') ?? []) as $d) {
        $dc = (string) ($d['code'] ?? ''); if ($dc === '') continue;
        $ordre[] = $dc;
        $titres[$dc] = trim((string) ($nl ? (trim((string) ($d['nl'] ?? '')) ?: doc_nl((string) ($d['fr'] ?? ''))) : ($d['fr'] ?? '')));
        foreach ((array) ($d['souscats'] ?? []) as $sc) foreach (array_unique((array) ($sc['formations'] ?? [])) as $c) $cite[$c][$dc] = ($cite[$c][$dc] ?? 0) + 1;
    }
    $groupe = [];
    foreach ($cite as $c => $par) { $max = max($par); foreach ($ordre as $dc) if (($par[$dc] ?? 0) === $max) { $groupe[$c] = $dc; break; } }
    $noms = []; $brut = [];
    foreach ($forms as $f) {
        $code = trim((string) ($f['code'] ?? '')); if ($code === '') continue;
        $fr = trim(preg_replace('/^Formation\s+/u', '', trim((string) ($f['fr'] ?? ''))));
        if ($fr !== '') $fr = mb_strtoupper(mb_substr($fr, 0, 1)) . mb_substr($fr, 1);
        $noms[$code] = $nl ? (trim((string) ($f['nl'] ?? '')) ?: ($trad[$code] ?? doc_nl($fr))) : $fr;
        $brut[$code] = $f;
    }
    $titres['~'] = $nl ? 'Andere opleidingen van het netwerk' : 'Autres formations du réseau';
    return $memo[$lang] = ['groupe' => $groupe, 'titres' => $titres, 'ordre' => array_merge($ordre, ['~']), 'noms' => $noms, 'brut' => $brut];
}

/**
 * Guide des formations, § 4 « Catalogue des formations du réseau » (DIP v59) : les formations du module Formations du
 * Cockpit (référentiel `formations` : code, nom, fréquence, qui l'anime), rangées par domaine du référentiel (D1 à D8 :
 * celui qui la cite le plus ; les autres sous « Autres formations du réseau »), triées par code. Nom : celui du module
 * (sans le mot « Formation » en tête) ; en néerlandais, celui du module, sinon la traduction du catalogue du modèle, sinon
 * celle du bloc, sinon le français. Qui l'anime : le rôle (parenthèses retirées — jamais un nom de personne).
 * '' = le Cockpit n'a jamais rendu ses formations (le catalogue du modèle reste).
 */
function fmt_catalogue_html(string $lang): string
{
    $cl = fmt_module_classement($lang);
    if (!$cl || !$cl['brut']) return '';
    $nl = $lang === 'nl';
    $e = fn ($t) => htmlspecialchars((string) $t, ENT_NOQUOTES, 'UTF-8');
    $FREQ = ['semestriel' => ['Semestrielle', 'Halfjaarlijks'], 'annuel' => ['Annuelle', 'Jaarlijks'], 'trimestriel' => ['Trimestrielle', 'Driemaandelijks'],
        'mensuel' => ['Mensuelle', 'Maandelijks'], 'hebdomadaire' => ['Hebdomadaire', 'Wekelijks'], 'ponctuel' => ['Ponctuelle', 'Eenmalig'],
        'ponctuelle' => ['Ponctuelle', 'Eenmalig'], 'ad hoc' => ['Selon les besoins', 'Naargelang de noden']];
    $ROLES_NL = ['business coach' => 'Businesscoach', 'qualité & conformité' => 'Kwaliteit & conformiteit', 'postes du consultant' => 'Consultant',
        'développeur de performance' => 'Prestatiecoach', 'consultant rh' => 'HR-consultant', 'franchiseur' => 'Franchisegever',
        'consultant dev & recrutement' => 'Consultant ontwikkeling & rekrutering', 'consultant finance' => 'Financieel consultant',
        'consultant dev & ia' => 'Consultant ontwikkeling & AI', 'franchisé pilote' => 'Pilootfranchisenemer', 'consultant marketing' => 'Marketingconsultant',
        'direction franchise generation' => 'Directie van de Franchisegever', 'formateur métier' => 'Vakopleider', 'consultant développement' => 'Ontwikkelingsconsultant'];
    $low = fn ($t) => mb_strtolower(trim((string) $t), 'UTF-8');
    $rangs = [];
    foreach ($cl['brut'] as $code => $f) {
        $fq = $FREQ[$low($f['frequence'] ?? '')] ?? null;
        $freq = $fq ? $fq[$nl ? 1 : 0] : ($nl ? doc_nl((string) ($f['frequence'] ?? '')) : trim((string) ($f['frequence'] ?? '')));
        $role = trim(preg_replace('/\s*\([^)]*\)/u', '', (string) ($f['controleur'] ?? '')));
        if ($nl) $role = $ROLES_NL[$low($role)] ?? doc_nl($role);
        $rangs[$cl['groupe'][$code] ?? '~'][] = ['code' => $code, 'nom' => $cl['noms'][$code], 'freq' => $freq, 'role' => $role];
    }
    $tete = $nl ? ['Code', 'Opleiding', 'Frequentie', 'Gegeven door'] : ['Code', 'Formation', 'Fréquence', 'Animée par'];
    $n = array_sum(array_map('count', $rangs));
    $h = '<p>' . ($nl ? 'Het netwerk biedt ' . $n . ' opleidingen aan, gerangschikt per domein van het referentiekader. Elke opleiding wordt gegeven door de vermelde persoon en gevalideerd door een evaluatie die in TF Buddy wordt geregistreerd.'
        : 'Le réseau propose ' . $n . ' formations, rangées par domaine du référentiel. Chacune est animée par la personne indiquée et validée par une évaluation enregistrée dans TF Buddy.') . "</p>\n";
    foreach ($cl['ordre'] as $g) {
        if (empty($rangs[$g])) continue;
        $ls = $rangs[$g];
        usort($ls, fn ($a, $b) => strnatcmp($a['code'], $b['code']));
        $h .= '<h3>' . $e($cl['titres'][$g]) . "</h3>\n<table><thead><tr>" . implode('', array_map(fn ($t) => '<td><strong>' . $t . '</strong></td>', $tete)) . "</tr></thead>\n";
        foreach ($ls as $r) $h .= '<tr><td style="white-space:nowrap">' . $e($r['code']) . '</td><td>' . $e($r['nom']) . '</td><td>' . $e($r['freq']) . '</td><td>' . $e($r['role']) . "</td></tr>\n";
        $h .= "</table>\n";
    }
    return $h;
}

/**
 * Guide des formations, § 7 « Évaluations de validation » (DIP v62) : les évaluations enregistrées dans TF Buddy
 * (tfb_referentiel : « [FO-xx] nom », description), chacune sous le nom de sa formation dans le module Formations et
 * rangée par domaine du référentiel (fmt_module_classement) ; une évaluation sans code ou que le module ne connaît pas
 * garde son nom TF Buddy, sous « Autres ». Description : celle de TF Buddy (en français : TF Buddy n'a pas de NL).
 * '' = TF Buddy jamais lu (la phrase du modèle reste).
 */
function fmt_evaluations_html(string $lang): string
{
    $tfb = tfb_referentiel();
    $evals = (array) ($tfb['formations'] ?? []);
    if (!$evals) return '';
    $nl = $lang === 'nl';
    $e = fn ($t) => htmlspecialchars((string) $t, ENT_NOQUOTES, 'UTF-8');
    $cl = fmt_module_classement($lang) ?? ['groupe' => [], 'titres' => ['~' => ''], 'ordre' => ['~'], 'noms' => []];
    $rangs = [];
    foreach ($evals as $v) {
        $code = trim((string) ($v['code'] ?? ''));
        $nom = $cl['noms'][$code] ?? ($nl ? doc_nl((string) ($v['nom'] ?? '')) : trim((string) ($v['nom'] ?? '')));
        if ($nom === '') continue;
        // La description seule : les notes internes de TF Buddy (« Pourquoi : … », « Responsable : … ») ne vont pas dans le guide.
        $desc = trim((string) preg_replace('/\R\s*\R\s*(?:Pourquoi|Responsable)\s*:.*$/su', '', (string) ($v['description'] ?? '')));
        $rangs[$cl['groupe'][$code] ?? '~'][] = ['code' => $code, 'nom' => $nom, 'desc' => $nl && $desc !== '' ? doc_nl($desc) : $desc];
    }
    if (!$rangs) return '';
    $n = array_sum(array_map('count', $rangs));
    $seul = count($rangs) === 1 && isset($rangs['~']) && !$cl['groupe'];
    $h = '<p>' . ($nl ? 'De competenties worden gevalideerd door de volgende ' . $n . ' evaluaties, geregistreerd in TF Buddy' . ($seul ? '.' : ' en gerangschikt per domein van het referentiekader.')
        : 'Les compétences sont validées par les ' . $n . ' évaluations suivantes, enregistrées dans TF Buddy' . ($seul ? '.' : ' et rangées par domaine du référentiel.')) . "</p>\n";
    $tete = $nl ? ['Code', 'Evaluatie', 'Beschrijving'] : ['Code', 'Évaluation', 'Description'];
    foreach ($cl['ordre'] as $g) {
        if (empty($rangs[$g])) continue;
        $ls = $rangs[$g];
        usort($ls, fn ($a, $b) => strnatcmp($a['code'], $b['code']));
        if (!$seul) $h .= '<h3>' . $e($cl['titres'][$g]) . "</h3>\n";
        $h .= '<table style="font-size:9pt"><thead><tr><td style="width:15mm"><strong>' . $tete[0] . '</strong></td><td style="width:55mm"><strong>' . $tete[1] . '</strong></td><td><strong>' . $tete[2] . "</strong></td></tr></thead>\n";
        foreach ($ls as $r) $h .= '<tr><td style="white-space:nowrap">' . $e($r['code']) . '</td><td>' . $e($r['nom']) . '</td><td>' . $e($r['desc']) . "</td></tr>\n";
        $h .= "</table>\n";
    }
    return $h;
}

/**
 * Guide des formations, § 3 « Qui forme quoi, et quand » (DIP v58) : le tableau construit depuis les blocs du module
 * Formations (fmt_blocs : Cockpit, sinon la copie locale) — avant l'ouverture et à l'ouverture, une ligne par bloc (ses
 * formations de cette phase, son formateur, compris dans le droit d'entrée) ; l'équipe (texte fixe) ; en continu, une
 * ligne par formation (le formateur de son bloc, comprise dans la redevance d'assistance). '' = rien à montrer (le
 * tableau du modèle reste).
 */
function fmt_qui_forme_html(string $lang): string
{
    $nl = $lang === 'nl';
    $e = fn ($t) => htmlspecialchars((string) $t, ENT_NOQUOTES, 'UTF-8');
    $nom = fn ($x) => trim((string) ($nl && trim((string) ($x['nl'] ?? '')) !== '' ? $x['nl'] : ($x['fr'] ?? '')));
    $role = fn ($b) => trim((string) ($nl && trim((string) ($b['roleNl'] ?? '')) !== '' ? $b['roleNl'] : ($b['role'] ?? '')));
    $par = ['pre' => [], 'ouv' => [], 'con' => []];
    foreach (fmt_blocs() as $b) {
        $codes = ['pre' => [], 'ouv' => []];
        foreach ($b['items'] as $it) {
            $ph = $it['phase'] ?? 'pre';
            if ($ph === 'con') { $par['con'][] = ['nom' => $nom($it), 'code' => (string) ($it['fo'] ?? ''), 'role' => $role($b), 'n' => (int) $b['n']]; continue; }
            if (!isset($codes[$ph])) continue;
            foreach (preg_split('/\s*,\s*/', (string) ($it['fo'] ?? '')) as $c) if ($c !== '' && !in_array($c, $codes[$ph], true)) $codes[$ph][] = $c;
            $codes[$ph]['_'] = true;
        }
        foreach (['pre', 'ouv'] as $ph) {
            if (empty($codes[$ph]['_'])) continue;
            unset($codes[$ph]['_']);
            $par[$ph][] = ['nom' => $nom($b), 'code' => implode(', ', $codes[$ph]), 'role' => $role($b)];
        }
    }
    if (!$par['pre'] && !$par['ouv'] && !$par['con']) return '';
    $T = $nl
        ? ['Wanneer', 'Opleiding', 'Wie leidt op', 'Inbegrepen in', 'Vóór de opening', 'Opening', 'Permanente opleiding', 'Instapvergoeding',
            'Bijstandsvergoeding (permanente opleiding, artikel 8.2.2 van de Overeenkomst)', 'Team',
            'Verkopers, operatoren, afdelingshoofden (opleidingsplannen van § 6)', 'De franchisenemer of zijn verantwoordelijke, met het materiaal van het netwerk; controle door de businesscoach',
            'Materiaal inbegrepen', 'De codes verwijzen naar de catalogus van de opleidingen (§ 4).', 'Het financieel plan wordt opgesteld met uw fiscalist: het is niet inbegrepen.']
        : ['Quand', 'Formation', 'Qui forme', 'Compris dans', 'Avant l’ouverture', 'Ouverture', 'Formation continue', 'Droit d’entrée',
            'Redevance d’assistance (formation continue, article 8.2.2 du Contrat)', 'Équipe',
            'Vendeurs, opérateurs, chefs de section (plans de formation du § 6)', 'Le franchisé ou son responsable, avec les supports du réseau ; contrôle par le business coach',
            'Supports compris', 'Les codes renvoient au catalogue des formations (§ 4).', 'Le plan financier se fait avec votre fiscaliste : il n’est pas compris.'];
    $lib = fn ($r) => $e($r['nom']) . ($r['code'] !== '' ? ' (' . $e($r['code']) . ')' : '');
    $h = '<p>' . $T[13] . "</p>\n<table><thead><tr><td><strong>" . $T[0] . '</strong></td><td><strong>' . $T[1] . '</strong></td><td><strong>' . $T[2] . '</strong></td><td><strong>' . $T[3] . "</strong></td></tr></thead>\n";
    foreach (['pre' => $T[4], 'ouv' => $T[5]] as $ph => $quand) {
        foreach ($par[$ph] as $i => $r) {
            $h .= '<tr>' . ($i === 0 ? '<td rowspan="' . count($par[$ph]) . '"><strong>' . $quand . '</strong></td>' : '')
                . '<td>' . $lib($r) . '</td><td>' . $e($r['role']) . '</td><td>' . $T[7] . "</td></tr>\n";
        }
        if ($ph === 'ouv') $h .= '<tr><td rowspan="1"><strong>' . $T[9] . '</strong></td><td>' . $T[10] . '</td><td>' . $T[11] . '</td><td>' . $T[12] . "</td></tr>\n";
    }
    $con = $par['con'];
    foreach ($con as $i => $r) {
        $h .= '<tr>' . ($i === 0 ? '<td rowspan="' . count($con) . '"><strong>' . $T[6] . '</strong></td>' : '') . '<td>' . $lib($r) . '</td>';
        // Le formateur : une case par suite de formations du même bloc.
        if ($i === 0 || $con[$i - 1]['n'] !== $r['n']) {
            $k = $i; while ($k + 1 < count($con) && $con[$k + 1]['n'] === $r['n']) $k++;
            $h .= '<td rowspan="' . ($k - $i + 1) . '">' . $e($r['role']) . '</td>';
        }
        $h .= ($i === 0 ? '<td rowspan="' . count($con) . '">' . $T[8] . '</td>' : '') . "</tr>\n";
    }
    return $h . "</table>\n<p>" . $T[14] . '</p>';
}

function fmt_formations_continues_html(string $lang): string
{
    $vu = []; $li = '';
    foreach (fmt_blocs() as $b) foreach ($b['items'] as $it) {
        if (($it['phase'] ?? '') !== 'con' || isset($vu[$it['id']])) continue;
        $vu[$it['id']] = true;
        $nom = trim((string) ($lang === 'nl' && trim((string) ($it['nl'] ?? '')) !== '' ? $it['nl'] : $it['fr']));
        if ($nom !== '') $li .= '<li>' . htmlspecialchars($nom, ENT_NOQUOTES, 'UTF-8') . ".</li>\n";
    }
    return $li === '' ? '' : "<ul>\n" . $li . '</ul>';
}

/**
 * La première phrase du tableau de suivi (« La formation est organisée en onze blocs : neuf avant l'ouverture, un à
 * l'ouverture et un de formation continue après l'ouverture. ») COMPTÉE sur les blocs du module Formations (fmt_blocs) :
 * la phase d'un bloc = celle de la plupart de ses compétences. Le reste du texte ne change pas.
 */
function fmt_suivi_intro(string $texte, bool $nl): string
{
    $blocs = fmt_blocs();
    if (!$blocs) return $texte;
    $n = ['pre' => 0, 'ouv' => 0, 'con' => 0];
    foreach ($blocs as $b) {
        $c = ['pre' => 0, 'ouv' => 0, 'con' => 0];
        foreach ($b['items'] as $it) $c[isset($c[$it['phase'] ?? '']) ? $it['phase'] : 'pre']++;
        arsort($c);
        $n[array_key_first($c)]++;
    }
    $MOTS = $nl ? ['geen', 'één', 'twee', 'drie', 'vier', 'vijf', 'zes', 'zeven', 'acht', 'negen', 'tien', 'elf', 'twaalf', 'dertien', 'veertien', 'vijftien', 'zestien', 'zeventien', 'achttien', 'negentien', 'twintig']
        : ['aucun', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix', 'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf', 'vingt'];
    $mot = fn (int $k) => $MOTS[$k] ?? (string) $k;
    $parts = [];
    if ($nl) {
        if ($n['pre']) $parts[] = $mot($n['pre']) . ' vóór de opening';
        if ($n['ouv']) $parts[] = $mot($n['ouv']) . ' bij de opening';
        if ($n['con']) $parts[] = $mot($n['con']) . ($n['con'] > 1 ? ' permanente opleidingen' : ' permanente opleiding') . ' na de opening';
        $tete = 'De opleiding is opgebouwd uit ' . $mot(count($blocs)) . (count($blocs) > 1 ? ' blokken' : ' blok');
    } else {
        if ($n['pre']) $parts[] = $mot($n['pre']) . ' avant l’ouverture';
        if ($n['ouv']) $parts[] = $mot($n['ouv']) . ' à l’ouverture';
        if ($n['con']) $parts[] = $mot($n['con']) . ' de formation continue après l’ouverture';
        $tete = 'La formation est organisée en ' . $mot(count($blocs)) . (count($blocs) > 1 ? ' blocs' : ' bloc');
    }
    $der = array_pop($parts);
    $phrase = $tete . ($der === null ? '' : ($nl ? ': ' : ' : ') . ($parts ? implode(', ', $parts) . ($nl ? ' en ' : ' et ') : '') . $der) . '.';
    $p = strpos($texte, '. ');
    return $p === false ? $phrase : $phrase . substr($texte, $p + 1);
}

/**
 * Le tableau de suivi et les fiches de validation du Guide des formations et compétences, d'après le
 * référentiel EN COURS (phase et niveau visé réglés dans le CRM). Le guide les porte dans
 * <section data-formation="suivi|fiches"> : la génération (docmerge.ts) remplace la section par ce HTML ;
 * le contenu de la section (le référentiel de départ) ne sert que si la lecture échoue.
 * Les {{ formateur_n }} et {{ nom }} restent des variables du document.
 */
function fmt_guide_html(string $quoi, string $lang): string
{
    $nl = $lang === 'nl';
    $T = $nl ? [
        'suivi' => 'Opvolgingstabel van de opleiding',
        'suivip' => 'De opleiding is opgebouwd uit elf blokken: negen vóór de opening, één bij de opening en één permanente opleiding na de opening. Elk blok wordt toevertrouwd aan een opleider. Aan het einde van een blok geeft de opleider voor elke competentie aan of ze geslaagd is en scoort hij voor de praktijkopleidingen de 5 polen van 1 tot 5; hij ondertekent samen met de Franchisenemer het validatieformulier van het blok (§ 8), op papier of in de opleidingsapp (link en QR-code bezorgd door de Franchisegever). Het attest van einde opleiding vereist dat alle blokkerende competenties geslaagd zijn.',
        'bloc' => 'Blok', 'phase' => 'Fase', 'fos' => 'Opleidingen', 'form' => 'Opleider', 'pts' => 'Competenties', 'valide' => 'Gevalideerd op',
        's8' => '8. Validatieformulieren van de blokken',
        's8p' => 'Vink voor elke competentie “Geslaagd” of “Niet geslaagd” aan. De opleidingen die op de 5 polen gescoord worden, krijgen per pool een score van 1 tot 5 (omcirkelen). Een blokkerende competentie moet geslaagd zijn voor het attest van einde opleiding.',
        'franchise' => 'Franchisenemer', 'dates' => 'Data van de opleiding', 'datesv' => 'van ……………… tot ……………… · duur: ……… uur', 'lieu' => 'Plaats',
        'aconf' => 'Competenties: resultaat en polen', 'pt' => 'Competentie of opleiding', 'vise' => 'Blokkerend', 'atteint' => 'Geslaagd', 'com' => 'Opmerking',
        'pasok' => 'Niet geslaagd', 'oui' => 'ja', 'non' => 'nee', 'vtitre' => 'Validatie van het blok', 'vtexte' => 'De opleider bevestigt dat de Franchisenemer de opleiding van het blok heeft gevolgd, geeft voor elke competentie aan of ze geslaagd is en scoort de polen van de praktijkopleidingen. Foto’s van de opleiding worden in de app bij de validatie gevoegd.',
        'sigf' => 'De opleider', 'sigc' => 'De Franchisenemer', 'date' => 'Datum', 'sig' => 'Handtekening', 'modules' => 'modules van § 2', 'critere' => 'Geslaagd als:',
    ] : [
        'suivi' => 'Tableau de suivi de la formation',
        'suivip' => 'La formation est organisée en onze blocs : neuf avant l’ouverture, un à l’ouverture et un de formation continue après l’ouverture. Chacun est confié à un formateur. En fin de bloc, le formateur indique pour chaque compétence si elle est réussie et, pour les formations pratiques, note les 5 pôles de 1 à 5 ; il signe la fiche de validation du bloc (§ 8) avec le Franchisé, sur papier ou dans l’application de formation (lien et QR code remis par le Franchiseur). L’attestation de fin de formation exige que toutes les compétences bloquantes soient réussies.',
        'bloc' => 'Bloc', 'phase' => 'Phase', 'fos' => 'Formations', 'form' => 'Formateur', 'pts' => 'Compétences', 'valide' => 'Validé le',
        's8' => '8. Fiches de validation des blocs',
        's8p' => 'Pour chaque compétence, cochez « Réussi » ou « Pas réussi ». Les formations notées sur les 5 pôles reçoivent une note de 1 à 5 par pôle (à entourer). Une compétence bloquante doit être réussie pour l’attestation de fin de formation.',
        'franchise' => 'Franchisé', 'dates' => 'Dates de la formation', 'datesv' => 'du ……………… au ……………… · durée : ……… heures', 'lieu' => 'Lieu',
        'aconf' => 'Compétences : résultat et pôles', 'pt' => 'Compétence ou formation', 'vise' => 'Bloquante', 'atteint' => 'Réussi', 'com' => 'Commentaire',
        'pasok' => 'Pas réussi', 'oui' => 'oui', 'non' => 'non', 'vtitre' => 'Validation du bloc', 'vtexte' => 'Le formateur confirme que le Franchisé a suivi la formation du bloc, indique pour chaque compétence si elle est réussie et note les pôles des formations pratiques. Des photos de la formation sont jointes à la validation dans l’application.',
        'sigf' => 'Le formateur', 'sigc' => 'Le Franchisé', 'date' => 'Date', 'sig' => 'Signature', 'modules' => 'modules du § 2', 'critere' => 'Réussi si :',
    ];
    $e = fn ($x) => htmlspecialchars((string) $x, ENT_NOQUOTES, 'UTF-8');
    $th = fn (...$c) => '<thead><tr>' . implode('', array_map(fn ($x) => '<td><strong>' . $x . '</strong></td>', $c)) . '</tr></thead>' . "\n";
    $fos = fn ($b) => $b['fo'] . ($b['n'] === 7 ? ', ' . $T['modules'] : '');
    $phases = fn ($b) => implode(' · ', array_map(fn ($p) => fmt_phase($p, $lang), array_values(array_unique(array_map(fn ($it) => $it['phase'], $b['items'])))));
    if ($quoi === 'suivi') {
        $h = '<h2>' . $T['suivi'] . "</h2>\n<p>" . fmt_suivi_intro($T['suivip'], $nl) . "</p>\n<table>" . $th($T['bloc'], $T['phase'], $T['fos'], $T['form'], $T['pts'], $T['valide']);
        foreach (fmt_blocs() as $b) {
            $h .= '<tr><td><strong>' . $b['n'] . '.</strong> ' . $e($b[$lang]) . '</td><td>' . $e($phases($b)) . '</td><td>' . $e($fos($b)) . '</td><td>{{ formateur_' . $b['n'] . ' }}<br><span style="color:#86868B">'
                . $e($nl ? $b['roleNl'] : $b['role']) . '</span></td><td>' . count($b['items']) . "</td><td>……………</td></tr>\n";
        }
        return $h . "</table>\n";
    }
    $boite = fn ($n, $vise) => '<span style="display:inline-block;width:5.2mm;text-align:center;border:.3mm solid #1D1D1F;border-radius:.8mm;margin-right:.8mm;font-size:8.5pt;line-height:4.4mm'
        . ($n === $vise ? ';font-weight:bold;text-decoration:underline' : ';color:#5A5A5F') . '">' . $n . '</span>';
    $h = '<div style="page-break-before:always;break-before:page"></div>' . "\n<h2>" . $T['s8'] . "</h2>\n<p>" . $T['s8p'] . "</p>\n";
    foreach (fmt_blocs() as $k => $b) {
        if ($k) $h .= '<div style="page-break-before:always;break-before:page"></div>' . "\n";
        $h .= '<table style="margin-top:2mm"><tr><td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C"><strong>' . mb_strtoupper($T['bloc']) . ' ' . $b['n'] . ' · ' . $e(mb_strtoupper($b[$lang])) . '</strong></td>'
            . '<td style="background:#8D1D2C;color:#fff;border-color:#8D1D2C;text-align:right;width:38%">' . $e($phases($b)) . ' · ' . $e($fos($b)) . "</td></tr></table>\n";
        $h .= '<table><tr><td style="width:32%"><strong>' . $T['form'] . '</strong></td><td>{{ formateur_' . $b['n'] . ' }}, ' . $e($nl ? $b['roleNl'] : $b['role']) . '</td></tr>'
            . '<tr><td><strong>' . $T['franchise'] . '</strong></td><td>{{ nom }}</td></tr>'
            . '<tr><td><strong>' . $T['dates'] . '</strong></td><td>' . $T['datesv'] . '</td></tr>'
            . '<tr><td><strong>' . $T['lieu'] . "</strong></td><td>……………………………………</td></tr></table>\n";
        $h .= '<h3>' . $T['aconf'] . "</h3>\n<table>" . $th($T['pt'], $T['phase'], $T['vise'], $T['atteint'], $T['pasok'], $T['com']);
        $case = '<span style="display:inline-block;width:3.2mm;height:3.2mm;border:.3mm solid #1D1D1F;border-radius:.6mm"></span>';
        $noms = array_map(fn ($p) => $p[$lang], fmt_poles());
        foreach ($b['items'] as $it) {
            $crit = $nl ? ($it['critNl'] ?: $it['crit']) : $it['crit'];
            $h .= '<tr><td><strong>' . $e($it[$lang]) . '</strong>' . ($crit !== '' ? '<br><span style="font-size:8.5pt;color:#5A5A5F">' . $T['critere'] . ' ' . $e($crit) . '</span>' : '')
                . '</td><td>' . $e(fmt_phase($it['phase'], $lang)) . '</td><td>' . ($it['bloq'] ? $T['oui'] : $T['non'])
                . '</td><td style="text-align:center">' . $case . '</td><td style="text-align:center">' . $case . "</td><td style=\"width:22%\"></td></tr>\n";
            if ($it['poles']) {
                $cel = '';
                foreach ($noms as $nom) {
                    $cases = '';
                    foreach (range(1, FMT_NOTE_MAX) as $n) $cases .= $boite($n, 0);
                    $cel .= '<span style="display:inline-block;margin:0 5mm 1mm 0;white-space:nowrap">' . $e($nom) . ' ' . $cases . '</span>';
                }
                $h .= '<tr><td colspan="6" style="background:#FBFBFD;font-size:9pt">' . $cel . "</td></tr>\n";
            }
        }
        $h .= "</table>\n<h3>" . $T['vtitre'] . "</h3>\n<p>" . $T['vtexte'] . "</p>\n";
        $h .= '<table style="break-inside:avoid;page-break-inside:avoid"><tr><td style="width:50%;height:26mm;vertical-align:top"><strong>' . $T['sigf'] . '</strong><br>{{ formateur_' . $b['n'] . ' }}<br>'
            . $T['date'] . ' : ………………<br>' . $T['sig'] . ' :</td><td style="height:26mm;vertical-align:top"><strong>' . $T['sigc'] . '</strong><br>{{ nom }}<br>' . $T['date'] . ' : ………………<br>'
            . $T['sig'] . " :</td></tr></table>\n";
    }
    return $h;
}

/** La date en toutes lettres (« 4 décembre 2026 », « 4 december 2026 »). */
function fmt_date_longue(string $d, string $lang): string
{
    $ts = strtotime($d);
    if (!$ts) return '';
    $m = $lang === 'nl' ? ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december']
        : ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $j = (int) date('j', $ts);
    return ($j === 1 && $lang !== 'nl' ? '1er' : (string) $j) . ' ' . $m[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

/**
 * L'attestation de fin de formation initiale (client, 4 nov. 2026, maquette validée) : la preuve que le
 * Franchisé est passé par tous les blocs (validés et signés par le formateur et lui) et maîtrise toutes les
 * compétences exigées (niveau visé atteint). Seulement si la formation est ACHEVÉE (fmt_etat_formation) ;
 * le rapport détaillé suit en annexe dans le même PDF. Dans la langue du Franchisé (FR / NL).
 */
function fmt_attestation_html(string $prospect): ?string
{
    $st = db()->prepare('SELECT name, lang, zone FROM crm_candidates WHERE name = ? LIMIT 1');
    $st->execute([$prospect]);
    $c = $st->fetch() ?: ['name' => $prospect, 'lang' => 'fr', 'zone' => ''];
    $lang = (string) $c['lang'] === 'nl' ? 'nl' : 'fr';
    $vals = fmt_validations($prospect, true);
    $etat = fmt_etat_formation($prospect, $vals, $lang);
    if (!$etat['complet']) return null;
    $t = fn ($k) => fmt_t($lang, $k);
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $date = fn ($d) => $d ? date('d/m/Y', strtotime((string) $d)) : '';
    $court = fn ($d) => $d ? date('d/m', strtotime((string) $d)) : '';
    $reseau = (array) (doc_termes_lire()['reseau'] ?? []);
    $rep = trim((string) ($reseau['franchiseur_representant'] ?? '')) ?: 'Monsieur Sam Verheyden';
    $rep = trim(preg_split('/,/', $rep)[0]);
    // N° : année et jour de la dernière validation + initiales (stable : réimprimer donne le même n°).
    $dern = '';
    foreach ($vals as $v) if ((string) $v['valide_le'] > $dern) $dern = (string) $v['valide_le'];
    $ini = implode('', array_map(fn ($m) => mb_strtoupper(mb_substr($m, 0, 1)), array_slice(preg_split('/\s+/u', trim((string) $c['name'])), 0, 3)));
    $no = 'AF-' . date('Y-md', strtotime($dern ?: 'now')) . '-' . $ini;
    $pv = (string) $c['zone'] ?: '……………';
    $periode = $etat['du'] ? strtr($t('periode'), ['{du}' => $date($etat['du']), '{au}' => $date($etat['au'] ?: $etat['du'])]) : '';
    if ($periode && $etat['heures'] > 0) $periode .= strtr($t('periode_h'), ['{h}' => rtrim(rtrim(number_format($etat['heures'], 1, ',', ''), '0'), ',')]);
    $sigImg = fn ($d) => str_starts_with((string) $d, 'data:image/png;base64,') ? '<img src="' . $e($d) . '">' : '';

    $h = fmt_pdf_debut($lang) . '<div class="att">';
    $h .= '<table style="border:0"><tr><td style="border:0"><img src="img/logo.png" alt="L’Atelier By" style="height:13mm"></td>'
        . '<td style="border:0;text-align:right" class="no">' . $e($t('att_no')) . ' ' . $e($no) . '<br>' . $e($t('edite')) . ' ' . $e(fmt_date_longue(date('Y-m-d'), $lang)) . '</td></tr></table>';
    $h .= '<h1 style="margin-top:7mm">' . $e($t('att_titre')) . '</h1>';
    $h .= '<p>' . strtr($t('att_texte'), ['{nom}' => $e($c['name']), '{pv}' => $e($pv), '{periode}' => $e($periode), '{n}' => $etat['requis']]) . '</p>';

    // 1 · Parcours : chaque bloc exigé, ses dates, ses compétences, ses deux signatures.
    // Largeurs en % (wkhtmltopdf lit mal table-layout:fixed) : la colonne des signatures ne déborde jamais.
    $h .= '<div class="bande">' . $e(mb_strtoupper($t('att_s1'))) . '</div><table><thead><tr><th style="width:14%">' . $e($t('phase')) . '</th><th style="width:29%">' . $e($t('bloc')) . '</th><th style="width:15%">' . $e($t('formateur'))
        . '</th><th style="width:17%">' . $e($t('dates')) . '</th><th style="width:9%">' . $e($t('competences')) . '</th><th style="width:16%">' . $e($t('signatures')) . '</th></tr></thead>';
    foreach (fmt_blocs() as $b) {
        $exiges = array_filter($b['items'], fn ($it) => $it['phase'] !== 'con');
        $v = $vals[$b['n']] ?? null;
        if (!$exiges || !$v) continue;
        $a = 0;
        foreach ($exiges as $it) if (fmt_etat_point((array) ($v['items'][$it['id']] ?? [])) === 'acquis') $a++;
        $du = $v['du'] ?: substr((string) $v['valide_le'], 0, 10);
        $au = $v['au'] ?: $du;
        $h .= '<tr><td class="nb">' . $e(fmt_phase((string) reset($exiges)['phase'], $lang)) . '</td><td>' . $b['n'] . '. ' . $e($b[$lang]) . '</td><td>' . $e($v['formateur'])
            . '</td><td class="nb">' . $e($du === $au ? $date($du) : $court($du) . ' – ' . $date($au)) . '</td><td class="nb ok">' . $a . ' / ' . count($exiges)
            . '</td><td class="ssig nb">' . $sigImg($v['sig_formateur']) . $sigImg($v['sig_candidat']) . '</td></tr>';
    }
    $h .= '</table>';

    // 2 · Compétences évaluées, par phase : bloquante, résultat, moyenne des pôles.
    $h .= '<div class="bande">' . $e(mb_strtoupper(strtr($t('att_s2'), ['{a}' => $etat['acquis'] + $etat['facultatifAcquis'], '{n}' => $etat['requis'] + $etat['facultatif']]))) . '</div><table><thead><tr><th>' . $e($t('comp'))
        . '</th><th>' . $e($t('bloc')) . '</th><th>' . $e($t('bloquante')) . '</th><th>' . $e($t('resultat')) . '</th><th>' . $e($t('moy_pol')) . '</th><th>' . $e($t('validee')) . '</th></tr></thead>';
    foreach (['pre', 'ouv'] as $ph) {
        $lignes = '';
        foreach (fmt_blocs() as $b) {
            $v = $vals[$b['n']] ?? null;
            foreach ($b['items'] as $it) {
                if ($it['phase'] !== $ph || !$v) continue;
                $r = (array) ($v['items'][$it['id']] ?? []);
                $ok = fmt_etat_point($r) === 'acquis';
                $lignes .= '<tr><td>' . $e($lang === 'nl' ? $it['nl'] : $it['fr']) . '</td><td class="nb">' . $b['n'] . '</td><td class="nb">' . $e(fmt_bloq_de($r, $it) ? $t('oui') : $t('non'))
                    . '</td><td class="nb ' . ($ok ? 'ok' : 'rv') . '">' . $e($ok ? $t('reussi') : $t('pas_reussi')) . '</td><td class="nb">'
                    . (is_array($r['poles'] ?? null) ? str_replace('.', ',', (string) round(array_sum($r['poles']) / 5, 1)) . ' / 5' : '—')
                    . '</td><td class="nb">' . $e($court($v['valide_le']) . ' · ' . $v['formateur']) . '</td></tr>';
            }
        }
        if ($lignes !== '') $h .= '<tr class="phase"><td colspan="6">' . $e(mb_strtoupper(fmt_phase($ph, $lang))) . '</td></tr>' . $lignes;
    }
    $h .= '</table>';
    // Profil du Franchisé : le graphique « spider » de toutes les formations notées sur les 5 pôles.
    $toutes = [];
    foreach (fmt_blocs() as $b) foreach ($b['items'] as $it) { $r = (array) ($vals[$b['n']]['items'][$it['id']] ?? []); if (is_array($r['poles'] ?? null)) $toutes[] = $r; }
    if ($moy = fmt_moyennes($toutes)) {
        $h .= '<div class="garde"><div class="bande">' . $e(mb_strtoupper($t('profil_fr'))) . '</div><table style="border:0"><tr><td style="border:0;width:96mm">' . fmt_spider_img($moy, $lang)
            . '</td><td style="border:0;vertical-align:middle">' . $e(strtr($t('moy_n'), ['{n}' => count($toutes)])) . '<br>'
            . $e(implode(' · ', array_map(fn ($p, $x) => $p[$lang] . ' ' . str_replace('.', ',', (string) $x), fmt_poles(), $moy)))
            . '<br><br>' . $e($t('att_bloq')) . ' : <b class="ok">' . $etat['acquis'] . ' / ' . $etat['requis'] . '</b>'
            . ($etat['facultatif'] ? '<br>' . $e($t('att_facul')) . ' : ' . $etat['facultatifAcquis'] . ' / ' . $etat['facultatif'] : '') . '</td></tr></table></div>';
    }

    // L'examen théorique (portail de formation, passé dans l'application) : une ligne, sans les réponses.
    try {
        require_once __DIR__ . '/examens.php';
        $bq = exm_banque();
        $th = exm_etat($prospect, $bq);
        if ($th['essaisFaits'] > 0 || $th['ouvert']) {
            $nomsT = [];
            foreach ((array) ($bq['themes'] ?? []) as $tt) $nomsT[$tt['code']] = (string) (($tt['nom'][$lang] ?? '') ?: ($lang === 'nl' ? doc_nl((string) ($tt['nom']['fr'] ?? $tt['code'])) : ($tt['nom']['fr'] ?? $tt['code'])));
            $sc = [];
            foreach ((array) ($th['themesReussis'] ?? []) as $code => $pct) $sc[] = ($nomsT[$code] ?? $code) . ' ' . $pct . ' %';
            $h .= '<div class="garde"><p>' . $e($th['reussi'] ? strtr($t('att_theo'), ['{date}' => fmt_date_longue($th['reussiLe'], $lang), '{essai}' => $lang === 'nl' ? $th['essaisFaits'] . 'e' : ($th['essaisFaits'] === 1 ? '1er' : $th['essaisFaits'] . 'e'), '{themes}' => implode(' · ', $sc)]) : $t('att_theo_non')) . '</p></div>';
        }
    } catch (Throwable $ex) { error_log('attestation examen : ' . $ex->getMessage()); }

    // 3 · Formation continue : dite, pas exigée.
    $h .= '<div class="garde"><div class="bande">' . $e(mb_strtoupper($t('att_s3'))) . '</div><p>' . $e(strtr($t('att_continu'), ['{a}' => $etat['continuAcquis'], '{n}' => $etat['continu']])) . '</p></div>';

    $h .= '<div class="garde"><p>' . $e(strtr($t('fait'), ['{date}' => fmt_date_longue(date('Y-m-d'), $lang)])) . '</p>'
        . '<table class="sigs"><tr><td><b>' . $e($t('pour_fr')) . '</b><br>' . $e($rep) . '</td><td><b>' . $e($t('sig_c')) . '</b><br>' . $e($c['name']) . '</td></tr></table>'
        . '<p class="no">' . $e($t('annexe')) . '</p></div>';
    return $h . '</div></body></html>';
}

/** L'attestation (puis le rapport détaillé en annexe) en un PDF ; refus clair si la formation n'est pas achevée. */
function fmt_attestation_pdf(string $prospect): void
{
    $att = fmt_attestation_html($prospect);
    if ($att === null) {
        $st = db()->prepare('SELECT lang FROM crm_candidates WHERE name = ? LIMIT 1');
        $st->execute([$prospect]);
        $lang = (string) $st->fetchColumn() === 'nl' ? 'nl' : 'fr';
        $et = fmt_etat_formation($prospect, null, $lang);
        out(['error' => 'incomplet', 'message' => strtr(fmt_t($lang, 'pas_complet'), ['{manque}' => implode(' · ', $et['manque']) ?: '—'])], 409);
    }
    require_once __DIR__ . '/docpdf.php';
    $err = null;
    $pdf = docpdf_rendre([docpdf_integrer($att), docpdf_integrer(fmt_rapport_html($prospect))], $err);
    if ($pdf === null) out(['error' => 'pdf', 'message' => $err ?: 'PDF impossible'], 500);
    $nomF = preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $prospect) . ' - Attestation de formation.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . rawurlencode($nomF) . '"; filename*=UTF-8\'\'' . rawurlencode($nomF));
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

/** Une photo recadrée au format de sa case (wkhtmltopdf ignore object-fit), en data:. */
function fmt_photo_pdf(string $data): string
{
    if (function_exists('imagecreatefromstring') && ($im = @imagecreatefromstring($data))) {
        $w = imagesx($im); $hh = imagesy($im);
        $W = 600; $H = 450; $r = $W / $H;
        if ($w / $hh > $r) { $cw = (int) round($hh * $r); $cx = (int) (($w - $cw) / 2); $cy = 0; $ch = $hh; }
        else { $ch = (int) round($w / $r); $cy = (int) (($hh - $ch) / 2); $cx = 0; $cw = $w; }
        $out = imagecreatetruecolor($W, $H);
        imagecopyresampled($out, $im, 0, 0, $cx, $cy, $W, $H, $cw, $ch);
        ob_start(); imagejpeg($out, null, 80); $j = (string) ob_get_clean();
        return 'data:image/jpeg;base64,' . base64_encode($j);
    }
    $f = new finfo(FILEINFO_MIME_TYPE);
    return 'data:' . ($f->buffer($data) ?: 'image/jpeg') . ';base64,' . base64_encode($data);
}

function fmt_rapport_pdf(string $prospect): void
{
    require_once __DIR__ . '/docpdf.php';
    $err = null;
    $pdf = docpdf_rendre(docpdf_integrer(fmt_rapport_html($prospect)), $err);
    if ($pdf === null) out(['error' => 'pdf', 'message' => $err ?: 'PDF impossible'], 500);
    $nomF = preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $prospect) . ' - Rapport de formation.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . rawurlencode($nomF) . '"; filename*=UTF-8\'\'' . rawurlencode($nomF));
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

/* ---------------- routes du CRM (session) ---------------- */

function formation_route(string $method, string $path, array $user): ?array
{
    fmt_schema();
    if ($method === 'GET' && $path === '/formation/suivi') return fmt_suivi();
    // Le référentiel des compétences : phase et niveau visé de chacune (onglet « Compétences »),
    // lu aussi par la génération du Guide (tableau de suivi et fiches de validation).
    if ($method === 'GET' && $path === '/formation/referentiel') return fmt_referentiel();
    // Lot 6 : les compétences (phase, bloquante, pôles, critères…), les heures des blocs, les noms des 5 pôles et le repère
    // s'éditent dans le Cockpit ; les écrire ici répond 410. Les réglages formation_referentiel, formation_blocs_heures,
    // formation_poles et formation_repere restent en base (repli quand le Cockpit n'a jamais rendu les guides).
    if ($method === 'PUT' && $path === '/formation/referentiel') {
        require_once __DIR__ . '/manuel.php';
        return mo_retire('Formations et compétences', 'Formations et compétences', '#/rfform') + ['_code' => 410];
    }
    $b = in_array($method, ['POST', 'PUT', 'DELETE'], true) ? body() : [];
    $prospect = mb_substr(trim((string) ($b['prospect'] ?? ($_GET['prospect'] ?? ''))), 0, 190);
    if ($method === 'POST' && $path === '/formation/suivi') {
        $st = db()->prepare('SELECT COUNT(*) FROM crm_candidates WHERE name = ?');
        $st->execute([$prospect]);
        if (!(int) $st->fetchColumn()) return ['error' => 'introuvable', '_code' => 404];
        fmt_jeton_candidat($prospect, true);
        audit_log('formation_suivi', 'candidate', $prospect);
        return ['ok' => true];
    }
    if ($method === 'PUT' && $path === '/formation/formateur') {
        $n = (int) ($b['bloc'] ?? 0);
        if ($prospect === '' || $n < 1 || $n > count(fmt_blocs())) return ['error' => 'bloc', '_code' => 422];
        $nom = fmt_nom_propre((string) ($b['nom'] ?? ''));
        $email = trim((string) ($b['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['error' => 'email', '_code' => 422];
        doc_valeurs_ecrire($prospect, ['formateur_' . $n => $nom]);
        if ($nom !== '') fmt_formateur($nom, array_key_exists('email', $b) ? $email : null);
        audit_log('formation_formateur', 'candidate', $prospect, ['bloc' => $n, 'formateur' => $nom]);
        return ['ok' => true];
    }
    if ($method === 'POST' && $path === '/formation/envoyer') {
        if (($b['role'] ?? '') === 'f') {
            $f = fmt_formateur((string) ($b['nom'] ?? ''));
            if (!$f) return ['error' => 'formateur', '_code' => 404];
            $r = fmt_envoyer('f', (string) ($f['email'] ?? ''), (string) $f['nom'], fmt_app_url('f', (string) $f['token']), 'fr');
        } else {
            $st = db()->prepare('SELECT email, lang FROM crm_candidates WHERE name = ? LIMIT 1');
            $st->execute([$prospect]);
            $c = $st->fetch();
            if (!$c) return ['error' => 'introuvable', '_code' => 404];
            $r = fmt_envoyer('c', (string) $c['email'], $prospect, fmt_app_url('c', fmt_jeton_candidat($prospect)), (string) $c['lang']);
        }
        if ($r['ok'] && ($b['role'] ?? '') === 'f') { try { db()->prepare('UPDATE crm_fmt_formateurs SET envoye_le = NOW() WHERE nom = ?')->execute([fmt_nom_propre((string) ($b['nom'] ?? ''))]); } catch (Throwable $e) { /* colonne posée par Guides */ } }
        if ($r['ok']) audit_log('formation_lien_envoye', ($b['role'] ?? '') === 'f' ? 'formateur' : 'candidate', ($b['role'] ?? '') === 'f' ? (string) ($b['nom'] ?? '') : $prospect);
        return $r + ($r['ok'] ? [] : ['_code' => 422]);
    }
    if ($method === 'POST' && $path === '/formation/nouveau-lien') {
        if (($b['role'] ?? '') === 'f') {
            $f = fmt_formateur((string) ($b['nom'] ?? ''));
            if (!$f) return ['error' => 'formateur', '_code' => 404];
            db()->prepare('UPDATE crm_fmt_formateurs SET token = ? WHERE id = ?')->execute([fmt_jeton(), (int) $f['id']]);
        } else {
            fmt_jeton_candidat($prospect);
            db()->prepare('UPDATE crm_fmt_suivis SET token = ? WHERE prospect = ?')->execute([fmt_jeton(), $prospect]);
        }
        audit_log('formation_nouveau_lien', ($b['role'] ?? '') === 'f' ? 'formateur' : 'candidate', ($b['role'] ?? '') === 'f' ? (string) ($b['nom'] ?? '') : $prospect);
        return ['ok' => true];
    }
    if ($method === 'POST' && $path === '/formation/rouvrir') {
        $n = (int) ($b['bloc'] ?? 0);
        db()->prepare('DELETE FROM crm_fmt_validations WHERE prospect = ? AND bloc = ?')->execute([$prospect, $n]);
        audit_log('formation_rouvrir', 'candidate', $prospect, ['bloc' => $n]);
        return ['ok' => true];
    }
    if ($method === 'GET' && $path === '/formation/rapport') { fmt_rapport_pdf($prospect); }
    if ($method === 'GET' && $path === '/formation/attestation') { fmt_attestation_pdf($prospect); }
    return null;
}

function fmt_servir_photo($p): void
{
    if (!$p) out(['error' => 'not_found'], 404);
    header('Content-Type: ' . $p['mime']);
    header('Cache-Control: private, max-age=86400');
    echo $p['data'];
    exit;
}

/* ---------------- application (public, par jeton) ---------------- */

/** Le porteur d'un jeton : ['role' => 'c'|'f', 'prospect'|'formateur'…] ou null. */
function fmt_porteur(string $t): ?array
{
    if (!preg_match('/^[0-9a-f]{32}$/', $t)) return null;
    fmt_schema();
    $st = db()->prepare('SELECT prospect FROM crm_fmt_suivis WHERE token = ?');
    $st->execute([$t]);
    if ($p = $st->fetchColumn()) return ['role' => 'c', 'prospect' => (string) $p];
    $st = db()->prepare('SELECT id, nom, email FROM crm_fmt_formateurs WHERE token = ?');
    $st->execute([$t]);
    if ($f = $st->fetch()) return ['role' => 'f', 'formateur' => $f];
    return null;
}

/** Les blocs qu'un formateur peut valider : [prospect => [n…]] (candidats suivis seulement). */
function fmt_blocs_du_formateur(string $nom): array
{
    $reseau = (array) (doc_termes_lire()['reseau'] ?? []);
    $out = [];
    foreach (fmt_candidats() as $p => $c) {
        foreach (fmt_noms($p, $reseau) as $n => $x) if ($x['nom'] !== '' && mb_strtolower($x['nom']) === mb_strtolower($nom)) $out[$p][] = $n;
    }
    return $out;
}

function fmt_vue_bloc(array $b, ?array $v, array $photos, string $formateur, bool $avecSignatures): array
{
    return [
        'n' => $b['n'], 'fr' => $b['fr'], 'nl' => $b['nl'], 'role' => $b['role'], 'roleNl' => $b['roleNl'], 'fo' => $b['fo'],
        'items' => $b['items'], 'formateur' => $formateur, 'photos' => $photos,
        'validation' => $v ? [
            'items' => $v['items'], 'du' => (string) $v['du'], 'au' => (string) $v['au'], 'heures' => (string) $v['heures'],
            'lieu' => (string) $v['lieu'], 'commentaire' => (string) $v['commentaire'], 'valideLe' => (string) $v['valide_le'],
            'formateur' => (string) $v['formateur'],
        ] + ($avecSignatures ? ['sigFormateur' => (string) $v['sig_formateur'], 'sigCandidat' => (string) $v['sig_candidat']] : []) : null,
    ];
}

/** La formation vue par le candidat : ses blocs, formateurs, validations (application de formation ET onglet « Compétences » de son app). */
function fmt_vue_candidat(string $p): ?array
{
    $st = db()->prepare('SELECT name, lang, zone FROM crm_candidates WHERE name = ? LIMIT 1');
    $st->execute([$p]);
    $c = $st->fetch();
    if (!$c) return null;
    $noms = fmt_noms($p);
    $vals = fmt_validations($p);
    $ph = fmt_photos_ids($p);
    $et = fmt_etat_formation($p, $vals, (string) $c['lang'] === 'nl' ? 'nl' : 'fr');
    return ['role' => 'c', 'nom' => $c['name'], 'lang' => (string) ($c['lang'] ?: 'fr'), 'zone' => (string) $c['zone'], 'nomsPoles' => fmt_poles(),
        'complet' => $et['complet'], 'manque' => $et['manque'], 'requis' => $et['requis'], 'acquis' => $et['acquis'],
        'continu' => $et['continu'], 'continuAcquis' => $et['continuAcquis'], 'facultatif' => $et['facultatif'], 'facultatifAcquis' => $et['facultatifAcquis'],
        'blocs' => array_map(fn ($bl) => fmt_vue_bloc($bl, $vals[$bl['n']] ?? null, $ph[$bl['n']] ?? [], $noms[$bl['n']]['nom'], false), fmt_blocs())];
}

function formation_app_route(string $method, string $path): ?array
{
    $b = in_array($method, ['POST', 'DELETE'], true) ? body() : [];
    $t = (string) ($b['t'] ?? ($_GET['t'] ?? ''));
    $qui = fmt_porteur($t);
    if (!$qui) return ['error' => 'lien', '_code' => 403];
    if ($method === 'GET' && $path === '/formation-app/vue') {
        if ($qui['role'] === 'c') return fmt_vue_candidat($qui['prospect']) ?? ['error' => 'lien', '_code' => 403];
        $f = $qui['formateur'];
        $cands = [];
        $parBloc = [];
        foreach (fmt_blocs() as $bl) $parBloc[$bl['n']] = $bl;
        $st = db()->prepare('SELECT name, lang, zone FROM crm_candidates WHERE name = ? LIMIT 1');
        foreach (fmt_blocs_du_formateur((string) $f['nom']) as $p => $ns) {
            $st->execute([$p]);
            $c = $st->fetch();
            $vals = fmt_validations($p, true);
            $ph = fmt_photos_ids($p);
            $cands[] = ['nom' => $p, 'lang' => (string) ($c['lang'] ?? 'fr'), 'zone' => (string) ($c['zone'] ?? ''),
                'blocs' => array_map(fn ($n) => fmt_vue_bloc($parBloc[$n], $vals[$n] ?? null, $ph[$n] ?? [], (string) $f['nom'], true), $ns)];
        }
        return ['role' => 'f', 'nom' => (string) $f['nom'], 'candidats' => $cands, 'nomsPoles' => fmt_poles()];
    }
    if ($method === 'GET' && $path === '/formation-app/photo') {
        $st = db()->prepare('SELECT prospect, bloc, mime, data FROM crm_fmt_photos WHERE id = ?');
        $st->execute([(int) ($_GET['id'] ?? 0)]);
        $p = $st->fetch();
        if (!$p || !fmt_peut_voir($qui, (string) $p['prospect'], (int) $p['bloc'])) out(['error' => 'not_found'], 404);
        fmt_servir_photo($p);
    }
    if ($method === 'GET' && $path === '/formation-app/rapport') {
        if ($qui['role'] !== 'c') return ['error' => 'lien', '_code' => 403];
        fmt_rapport_pdf($qui['prospect']);
    }
    if ($method === 'GET' && $path === '/formation-app/attestation') {
        if ($qui['role'] !== 'c') return ['error' => 'lien', '_code' => 403];
        fmt_attestation_pdf($qui['prospect']);
    }
    // --- écritures : le formateur seulement, sur SES blocs non encore validés ---
    if ($qui['role'] !== 'f') return ['error' => 'lien', '_code' => 403];
    $p = mb_substr(trim((string) ($b['prospect'] ?? ($_GET['prospect'] ?? ''))), 0, 190);
    $n = (int) ($b['bloc'] ?? ($_GET['bloc'] ?? 0));
    $siens = fmt_blocs_du_formateur((string) $qui['formateur']['nom']);
    if (!in_array($n, $siens[$p] ?? [], true)) return ['error' => 'bloc', '_code' => 403];
    $deja = fmt_validations($p)[$n] ?? null;
    if ($method === 'POST' && $path === '/formation-app/photo') {
        if ($deja) return ['error' => 'valide', '_code' => 409];
        $data = (string) ($b['data'] ?? '');
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $data, $m)) return ['error' => 'image', '_code' => 422];
        $bin = base64_decode(substr($data, strpos($data, ',') + 1), true);
        if ($bin === false || strlen($bin) > FMT_PHOTO_MAX || !@getimagesizefromstring($bin)) return ['error' => 'image', '_code' => 422];
        $c = db()->prepare('SELECT COUNT(*) FROM crm_fmt_photos WHERE prospect = ? AND bloc = ?');
        $c->execute([$p, $n]);
        if ((int) $c->fetchColumn() >= FMT_PHOTOS_PAR_BLOC) return ['error' => 'trop', '_code' => 422];
        db()->prepare('INSERT INTO crm_fmt_photos (prospect, bloc, mime, data, cree_le) VALUES (?,?,?,?,NOW())')->execute([$p, $n, 'image/' . $m[1], $bin]);
        return ['ok' => true, 'id' => (int) db()->lastInsertId()];
    }
    if ($method === 'DELETE' && $path === '/formation-app/photo') {
        if ($deja) return ['error' => 'valide', '_code' => 409];
        db()->prepare('DELETE FROM crm_fmt_photos WHERE id = ? AND prospect = ? AND bloc = ?')->execute([(int) ($b['id'] ?? 0), $p, $n]);
        return ['ok' => true];
    }
    if ($method === 'POST' && $path === '/formation-app/valider') {
        if ($deja) return ['error' => 'valide', '_code' => 409];
        $bloc = null;
        foreach (fmt_blocs() as $bl) if ($bl['n'] === $n) $bloc = $bl;
        $items = [];
        foreach ($bloc['items'] as $it) {
            $r = $b['items'][$it['id']] ?? null;
            // Le formateur dit « Réussi » ou « Pas réussi » et, si la formation le demande, note les 5 pôles
            // de 1 à 5. La phase, le caractère bloquant et les noms des pôles sont gardés avec la validation
            // (un réglage changé ensuite ne réécrit pas l'histoire).
            if (!is_array($r) || !isset($r['reussi'])) return ['error' => 'points', '_code' => 422];
            $poles = null;
            if ($it['poles']) {
                $poles = array_map('intval', array_values((array) ($r['poles'] ?? [])));
                if (count($poles) !== 5 || min($poles) < 1 || max($poles) > FMT_NOTE_MAX) return ['error' => 'poles', '_code' => 422];
            }
            $ok = (bool) $r['reussi'];
            $items[$it['id']] = ['reussi' => $ok, 'poles' => $poles, 'bloq' => (bool) $it['bloq'], 'phase' => (string) $it['phase'], 'etat' => $ok ? 'acquis' : 'revoir', 'com' => mb_substr(trim((string) ($r['com'] ?? '')), 0, 500)];
        }
        $c = db()->prepare('SELECT COUNT(*) FROM crm_fmt_photos WHERE prospect = ? AND bloc = ?');
        $c->execute([$p, $n]);
        if ((int) $c->fetchColumn() < 1) return ['error' => 'photo', '_code' => 422];
        foreach (['sigFormateur', 'sigCandidat'] as $k) {
            $s = (string) ($b[$k] ?? '');
            if (!str_starts_with($s, 'data:image/png;base64,') || strlen($s) > 600000) return ['error' => 'signature', '_code' => 422];
        }
        $d = fn ($x) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $x) ? (string) $x : null;
        db()->prepare('INSERT INTO crm_fmt_validations (prospect, bloc, formateur, items, du, au, heures, lieu, commentaire, sig_formateur, sig_candidat, valide_le)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())')->execute([
            $p, $n, (string) $qui['formateur']['nom'], json_encode($items, JSON_UNESCAPED_UNICODE), $d($b['du'] ?? ''), $d($b['au'] ?? ''),
            mb_substr(trim((string) ($b['heures'] ?? '')), 0, 20), mb_substr(trim((string) ($b['lieu'] ?? '')), 0, 190),
            mb_substr(trim((string) ($b['commentaire'] ?? '')), 0, 2000), (string) $b['sigFormateur'], (string) $b['sigCandidat'],
        ]);
        audit_log('formation_bloc_valide', 'candidate', $p, ['bloc' => $n, 'formateur' => (string) $qui['formateur']['nom']], ['name' => (string) $qui['formateur']['nom']]);
        return ['ok' => true];
    }
    return null;
}

function fmt_peut_voir(array $qui, string $prospect, int $bloc): bool
{
    if ($qui['role'] === 'c') return $qui['prospect'] === $prospect;
    return in_array($bloc, fmt_blocs_du_formateur((string) $qui['formateur']['nom'])[$prospect] ?? [], true);
}
