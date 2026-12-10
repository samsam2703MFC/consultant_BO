<?php
declare(strict_types=1);

/**
 * Les questions de la checklist, génériques et bilingues (26/10/2026, Sam : « rendre les paramètres le plus générique
 * possible, question type de réponse, multi select… » puis « tout doit être possible en bilingue »).
 *
 * Une question (un point d'un module) porte :
 *  - `type` : la façon d'y répondre (VI_TYPES_REPONSE). Sans type, l'ancienne règle : `pct` → pourcentage, sinon
 *    OK / Écart / N/A. Le drapeau `pct` reste écrit (le planogramme et ses causes le lisent).
 *  - `libelle` (français, la langue de référence) et `libelle_nl` ; `aide` / `aide_nl` : une précision facultative.
 *  - `choix` (choix unique ou multiples) : [{code, fr, nl, ko}] — `ko` : cette réponse est un écart.
 *  - `min` / `max` / `unite` (nombre) : hors des bornes, c'est un écart.
 * Chaque réponse pose aussi l'état du point (ok, ko, na) : tout ce qui compte les points faits, les écarts, les
 * revisites et les points à travailler continue de lire `etat`, quel que soit le type. La valeur elle-même va dans
 * `reponse` (con_visite_point.reponse, JSON : le code choisi, la liste des codes, le nombre, le texte).
 *
 * Pur : ni base, ni réglage — bin/tests_suivi.php le vérifie tel quel.
 */

/** Les types de réponse, dans l'ordre du sélecteur des réglages. */
const VI_TYPES_REPONSE = [
    'etat' => ['fr' => 'OK / Écart / N/A', 'nl' => 'OK / Afwijking / N.v.t.'],
    'ouinon' => ['fr' => 'Oui / Non', 'nl' => 'Ja / Nee'],
    'note' => ['fr' => 'Note de 1 à 5', 'nl' => 'Score van 1 tot 5'],
    'pct' => ['fr' => 'Pourcentage', 'nl' => 'Percentage'],
    'nombre' => ['fr' => 'Nombre', 'nl' => 'Getal'],
    'choix' => ['fr' => 'Choix unique', 'nl' => 'Eén keuze'],
    'multi' => ['fr' => 'Choix multiples', 'nl' => 'Meerdere keuzes'],
    'texte' => ['fr' => 'Texte libre', 'nl' => 'Vrije tekst'],
    // Lot 2 des visites (10/12/2026) : le point attend seulement la photo, ou d'être vu ; il ne compte jamais dans le score.
    'aucune' => ['fr' => 'Sans réponse', 'nl' => 'Zonder antwoord'],
];
const VI_CHOIX_MAX = 12;

/** Un code de choix : minuscules, chiffres et _, 24 caractères. */
function viCodeChoix(string $s): string
{
    $a = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) : $s;
    $c = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($a)), '_');
    return substr($c !== '' ? $c : 'c' . substr(md5($s), 0, 8), 0, 24);
}

/** Une question telle qu'elle s'enregistre, ou null (sans référence ou sans libellé). */
function viPointNormalise(mixed $p): ?array
{
    if (!is_array($p)) { return null; }
    $ref = (string) preg_replace('/[^\w-]/', '', (string) ($p['ref'] ?? ''));
    $lib = mb_substr(trim((string) ($p['libelle'] ?? '')), 0, 190);
    if ($ref === '' || $lib === '') { return null; }
    $type = (string) ($p['type'] ?? '');
    if (!isset(VI_TYPES_REPONSE[$type])) { $type = !empty($p['pct']) ? 'pct' : 'etat'; }
    $out = ['ref' => mb_substr($ref, 0, 60), 'libelle' => $lib, 'photo' => !empty($p['photo']), 'pct' => $type === 'pct', 'type' => $type,
        // Le score (maquette A, 26/10/2026) : compte ou pas, et son poids ×1 ×2 ×3. Le texte libre et « sans réponse » ne comptent jamais.
        'score' => $type !== 'texte' && $type !== 'aucune' && (!array_key_exists('score', $p) || (bool) $p['score']),
        'poids' => in_array((int) ($p['poids'] ?? 1), [1, 2, 3], true) ? (int) ($p['poids'] ?? 1) : 1];
    foreach (['libelle_nl' => 190, 'aide' => 240, 'aide_nl' => 240] as $k => $n) {
        $x = mb_substr(trim((string) ($p[$k] ?? '')), 0, $n);
        if ($x !== '') { $out[$k] = $x; }
    }
    if ($type === 'choix' || $type === 'multi') {
        $ch = []; $vus = [];
        foreach (is_array($p['choix'] ?? null) ? $p['choix'] : [] as $c) {
            if (!is_array($c)) { continue; }
            $fr = mb_substr(trim((string) ($c['fr'] ?? '')), 0, 80);
            if ($fr === '') { continue; }
            $code = (string) preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($c['code'] ?? '')));
            $code = substr($code !== '' ? $code : viCodeChoix($fr), 0, 24);
            if (isset($vus[$code])) { $code = substr($code, 0, 20) . '_' . count($ch); }
            $vus[$code] = true;
            $x = ['code' => $code, 'fr' => $fr];
            $nl = mb_substr(trim((string) ($c['nl'] ?? '')), 0, 80);
            if ($nl !== '') { $x['nl'] = $nl; }
            if (!empty($c['ko'])) { $x['ko'] = true; }
            $ch[] = $x;
            if (count($ch) >= VI_CHOIX_MAX) { break; }
        }
        $out['choix'] = $ch;
    }
    if ($type === 'nombre') {
        foreach (['min', 'max'] as $k) { if (isset($p[$k]) && $p[$k] !== '' && is_numeric($p[$k])) { $out[$k] = (float) $p[$k]; } }
        if (isset($out['min'], $out['max']) && $out['min'] > $out['max']) { [$out['min'], $out['max']] = [$out['max'], $out['min']]; }
        $u = mb_substr(trim((string) ($p['unite'] ?? '')), 0, 12);
        if ($u !== '') { $out['unite'] = $u; }
    }
    return $out;
}

/** Un module : son identifiant (déjà vérifié par l'appelant), ses noms, ses questions. */
function viModuleNormalise(array $m, string $id): array
{
    $out = ['id' => $id, 'nom' => mb_substr(trim((string) ($m['nom'] ?? $id)), 0, 60) ?: $id];
    $nl = mb_substr(trim((string) ($m['nom_nl'] ?? '')), 0, 60);
    if ($nl !== '') { $out['nom_nl'] = $nl; }
    $out['points'] = array_values(array_filter(array_map('viPointNormalise', is_array($m['points'] ?? null) ? $m['points'] : [])));
    return $out;
}

/** La réponse telle qu'elle s'enregistre (JSON), ou null : un code, une liste de codes, un nombre, un texte. */
function viReponseNormalise(mixed $r): ?string
{
    if (is_array($r)) {
        $l = array_values(array_unique(array_filter(array_map(static fn ($x) => substr((string) preg_replace('/[^a-z0-9_]/', '', strtolower((string) $x)), 0, 24), $r))));
        return $l ? json_encode(array_slice($l, 0, VI_CHOIX_MAX)) : null;
    }
    if (is_int($r) || is_float($r)) { return is_finite((float) $r) ? json_encode($r) : null; }
    if (is_string($r) && trim($r) !== '') { return json_encode(mb_substr(trim($r), 0, 1000), JSON_UNESCAPED_UNICODE); }
    return null;
}

/** La réponse lue, dans la langue demandée : « Sale, Rangé », « 12 kg », le texte. Vide si rien. */
function viReponseTexte(array $pt, mixed $r, string $l = 'fr'): string
{
    if ($r === null || $r === '' || $r === []) { return ''; }
    $type = (string) ($pt['type'] ?? '');
    if ($type === 'choix' || $type === 'multi') {
        $noms = [];
        foreach ((array) $r as $code) {
            $c = null;
            foreach ((array) ($pt['choix'] ?? []) as $x) { if (($x['code'] ?? null) === $code) { $c = $x; break; } }
            $noms[] = $c ? (string) (($l === 'nl' && !empty($c['nl'])) ? $c['nl'] : $c['fr']) : (string) $code;
        }
        return implode(', ', $noms);
    }
    if ($type === 'nombre' && is_numeric($r)) {
        $n = (float) $r;
        return str_replace('.', ',', (string) (floor($n) == $n ? (int) $n : round($n, 2))) . (!empty($pt['unite']) ? ' ' . $pt['unite'] : '');
    }
    return is_scalar($r) ? (string) $r : '';
}

/** Le libellé d'une question dans une langue : le néerlandais s'il est écrit, sinon le français. */
function viLibelle(array $pt, string $l = 'fr'): string
{
    return (string) ($l === 'nl' && !empty($pt['libelle_nl']) ? $pt['libelle_nl'] : ($pt['libelle'] ?? ''));
}

/**
 * Le néerlandais des checklists livrées (viChecklistDefaut, vcTypesDefaut), par module et par référence : [français,
 * néerlandais]. Il ne s'applique que si la question n'a pas son libellé néerlandais ET que son français est resté celui
 * livré — un libellé réécrit dans les réglages ne reçoit pas une traduction qui ne lui correspond plus.
 */
const VI_NL_MODULES = ['produit' => 'Product', 'hygiene' => 'Hygiëne', 'visuel' => 'Visueel', 'planogramme' => 'Planogram', 'assortiment' => 'Assortiment',
    'msp' => 'Mystery shopper', 'mystere' => 'Mysterieklant', 'mise_place' => 'Mise-en-place', 'cuisson' => 'Bakken', 'recuissons' => 'Nabaksels', 'invendus' => 'Onverkochte producten',
    'qualite' => 'Kwaliteit', 'nettoyage' => 'Reiniging', 'bilan' => 'Balans', 'prepa' => 'Voorbereiding', 'equipe' => 'Team', 'lancement' => 'Lancering'];
const VI_NL_POINTS = [
    'produit:pain' => ['Pain blanc — tête, croûte, cuisson', 'Wit brood — vorm, korst, bakken'],
    'produit:viennoiserie' => ['Croissants — feuilletage, température', 'Croissants — gelaagdheid, temperatuur'],
    'produit:sables' => ['Sablés et biscuits — fraîcheur', 'Zandkoekjes en koekjes — versheid'],
    'produit:tartes' => ['Tartes — aspect, fraîcheur', 'Taarten — uitzicht, versheid'],
    'produit:sandwiches' => ['Sandwiches — garniture, fraîcheur', 'Broodjes — beleg, versheid'],
    'produit:gamme' => ['Gamme d’ouverture complète', 'Volledig openingsassortiment'],
    'produit:recettes' => ['Recettes et fiches techniques disponibles', 'Recepten en technische fiches beschikbaar'],
    'produit:cuisson' => ['Premières cuissons validées', 'Eerste baksels goedgekeurd'],
    'produit:prix' => ['Prix et étiquettes posés', 'Prijzen en etiketten aangebracht'],
    'produit:obligatoires' => ['Références obligatoires présentes', 'Verplichte referenties aanwezig'],
    'hygiene:sol' => ['Sol zone production propre', 'Vloer productiezone proper'],
    'hygiene:frigo' => ['Frigo vitrine ≤ 4 °C (photo du thermomètre)', 'Koelvitrine ≤ 4 °C (foto van de thermometer)'],
    'hygiene:arriere' => ['Zone arrière et réserve', 'Achterruimte en voorraad'],
    'hygiene:sanitaires' => ['Sanitaires, lave-mains, savon', 'Sanitair, handwasbak, zeep'],
    'hygiene:tenues' => ['Tenues, cheveux, gants', 'Kledij, haar, handschoenen'],
    'visuel:facade' => ['Façade, enseigne, vitrine', 'Gevel, uithangbord, etalage'],
    'visuel:interieur' => ['Intérieur, propreté visible, éclairage', 'Interieur, zichtbare netheid, verlichting'],
    'visuel:prix' => ['Affichage des prix complet', 'Prijsaanduiding volledig'],
    'visuel:plv' => ['PLV et promotions du moment en place', 'POS-materiaal en lopende promoties aanwezig'],
    'planogramme:comptoir_pains' => ['Comptoir pains', 'Toonbank brood'],
    'planogramme:comptoir_viennoiserie' => ['Comptoir viennoiserie', 'Toonbank viennoiserie'],
    'planogramme:comptoir_tartes' => ['Comptoir tartes et sablés', 'Toonbank taarten en zandkoekjes'],
    'assortiment:obligatoires' => ['Références obligatoires toutes présentes en rayon', 'Alle verplichte referenties aanwezig in het rek'],
    'assortiment:ruptures' => ['Ruptures du jour — cause connue, parade en place', 'Tekorten van de dag — oorzaak gekend, oplossing voorzien'],
    'assortiment:etiquettes' => ['Étiquettes et prix conformes au référentiel', 'Etiketten en prijzen conform de referentielijst'],
    'msp:msp_hygiene' => ['Hygiène : ce que le rapport a relevé est corrigé', 'Hygiëne: wat het rapport vaststelde is verholpen'],
    'msp:msp_accueil' => ['Accueil : conforme au rapport', 'Onthaal: conform het rapport'],
    'msp:msp_ambiance' => ['Ambiance : bruit, musique, propreté visible', 'Sfeer: geluid, muziek, zichtbare netheid'],
    'msp:accueil' => ['Accueil : bonjour, sourire, disponibilité', 'Onthaal: goeiedag, glimlach, beschikbaarheid'],
    'msp:attente' => ['Temps d’attente et gestion de la file', 'Wachttijd en beheer van de rij'],
    'msp:conseil' => ['Conseil et connaissance des produits', 'Advies en productkennis'],
    'msp:additionnelle' => ['Vente additionnelle proposée', 'Bijverkoop voorgesteld'],
    'msp:proprete' => ['Propreté visible depuis la file', 'Netheid zichtbaar vanuit de rij'],
    'msp:presentation' => ['Produits présentés et étiquetés', 'Producten gepresenteerd en geëtiketteerd'],
    'msp:encaissement' => ['Encaissement : ticket, monnaie, carte', 'Afrekenen: kasticket, wisselgeld, kaart'],
    'msp:aurevoir' => ['Au revoir et invitation à revenir', 'Afscheid en uitnodiging om terug te komen'],
    'mise_place:plan_jour' => ['Plan de production du jour affiché et suivi', 'Productieplan van de dag uitgehangen en gevolgd'],
    'mise_place:pesees' => ['Pesées et recettes respectées', 'Afwegingen en recepten gerespecteerd'],
    'mise_place:levee' => ['Levée et façonnage : temps et température', 'Rijzen en vormen: tijd en temperatuur'],
    'mise_place:stock_mat' => ['Stock matières : rotation, DLC', 'Grondstoffenvoorraad: rotatie, houdbaarheidsdatum'],
    'cuisson:pain_cuit' => ['Pain : couleur, croûte, cuisson à cœur', 'Brood: kleur, korst, doorbakken'],
    'cuisson:vien_cuit' => ['Viennoiserie : feuilletage, dorure', 'Viennoiserie: gelaagdheid, goudbruine kleur'],
    'cuisson:fours' => ['Fours : températures et programmes', 'Ovens: temperaturen en programma’s'],
    'cuisson:sortie' => ['Sortie de four : refroidissement, grilles', 'Uit de oven: afkoelen, roosters'],
    'recuissons:recuisson' => ['Recuisson de l’après-midi faite, quantités notées', 'Namiddagbaksel gedaan, hoeveelheden genoteerd'],
    'recuissons:vitrine16' => ['Vitrine pleine à 16 h', 'Vitrine vol om 16 u'],
    'recuissons:ecart' => ['Écart production / ventes de la semaine commenté', 'Verschil productie / verkoop van de week besproken'],
    'invendus:comptage' => ['Comptage du soir fait, avec motif', 'Avondtelling gedaan, met reden'],
    'invendus:taux' => ['Invendus sous 4 % du CA de la semaine', 'Onverkochte producten onder 4 % van de weekomzet'],
    'invendus:causes' => ['Causes des pertes nommées, parade en place', 'Oorzaken van verlies benoemd, oplossing voorzien'],
    'qualite:recette' => ['Produits du jour conformes à la recette et au visuel', 'Producten van de dag conform recept en visual'],
    'qualite:dlc' => ['DLC et étiquetage des préparations', 'Houdbaarheidsdatum en etikettering van de bereidingen'],
    'qualite:froid' => ['Chaîne du froid : relevés du jour tenus', 'Koudeketen: metingen van de dag bijgehouden'],
    'qualite:allergenes' => ['Allergènes affichés et à jour', 'Allergenen uitgehangen en up-to-date'],
    'nettoyage:plan_net' => ['Plan de nettoyage affiché et coché', 'Schoonmaakplan uitgehangen en afgevinkt'],
    'nettoyage:materiel' => ['Matériel et plans de travail propres', 'Materiaal en werkbladen proper'],
    'nettoyage:dechets' => ['Déchets : tri, local, fréquence', 'Afval: sortering, lokaal, frequentie'],
    'bilan:scoring' => ['Scoring du trimestre présenté et commenté', 'Scoring van het kwartaal voorgesteld en besproken'],
    'bilan:google' => ['Note Google : avis, réponses, cible', 'Google-score: reviews, antwoorden, doel'],
    'bilan:taches' => ['Tâches du panel : obligatoires manquées, photos', 'Taken van het panel: gemiste verplichte taken, foto’s'],
    'bilan:msp_bilan' => ['Client mystère : points relevés, corrigés', 'Mystery shopper: vastgestelde en verholpen punten'],
    'bilan:budget' => ['Budget : CA face au budget, mois par mois', 'Budget: omzet t.o.v. budget, maand per maand'],
    'bilan:pnl' => ['P&L : food cost, main-d’œuvre, résultat', 'P&L: food cost, loonkost, resultaat'],
    'bilan:invendus' => ['Invendus : taux et causes', 'Onverkochte producten: percentage en oorzaken'],
    'bilan:plan_dev' => ['Plan de développement : jalons du trimestre', 'Ontwikkelingsplan: mijlpalen van het kwartaal'],
    'bilan:objectifs' => ['Objectifs du trimestre suivant posés', 'Doelstellingen voor het volgende kwartaal vastgelegd'],
    'bilan:engagement' => ['Engagement du franchisé noté', 'Engagement van de franchisenemer genoteerd'],
    'prepa:travaux' => ['Travaux et agencement conformes au plan', 'Werken en inrichting conform het plan'],
    'prepa:materiel' => ['Matériel livré, installé, testé', 'Materiaal geleverd, geïnstalleerd, getest'],
    'prepa:caisse' => ['Caisse, panel et dashboard reliés', 'Kassa, panel en dashboard gekoppeld'],
    'prepa:stock' => ['Stock de départ et matières livrés', 'Startvoorraad en grondstoffen geleverd'],
    'prepa:plano_init' => ['Planogramme monté', 'Planogram opgebouwd'],
    'prepa:enseigne' => ['Enseigne, façade, vitrine', 'Uithangbord, gevel, etalage'],
    'equipe:effectif' => ['Effectif recruté et planning posé', 'Personeel aangeworven en planning opgemaakt'],
    'equipe:formation' => ['Formation production et vente faite', 'Opleiding productie en verkoop gegeven'],
    'equipe:tenues' => ['Tenues et hygiène expliquées', 'Kledij en hygiëne uitgelegd'],
    'equipe:app' => ['App worker et tâches du panel en main', 'Worker-app en taken van het panel onder de knie'],
    'lancement:com' => ['Communication d’ouverture faite', 'Communicatie rond de opening gedaan'],
    'lancement:google_fiche' => ['Fiche Google ouverte et renseignée', 'Google-fiche geopend en ingevuld'],
    'lancement:j7' => ['Point à J+7 : ventes, équipe, retours clients', 'Opvolging op D+7: verkoop, team, klantenfeedback'],
    'lancement:j30' => ['Point à J+30 : food cost, invendus, planning', 'Opvolging op D+30: food cost, onverkochte producten, planning'],
];

/** Une checklist complétée de son néerlandais livré, là où il manque et où le français est celui d'origine. */
function viAvecNl(array $cl): array
{
    foreach ($cl as &$m) {
        if (!is_array($m)) { continue; }
        $id = (string) ($m['id'] ?? '');
        if (empty($m['nom_nl']) && isset(VI_NL_MODULES[$id])) { $m['nom_nl'] = VI_NL_MODULES[$id]; }
        if (!isset($m['points']) || !is_array($m['points'])) { continue; }
        // Par référence sur le tableau lui-même : « $m['points'] ?? [] » en serait une copie, perdue.
        foreach ($m['points'] as &$p) {
            $d = VI_NL_POINTS[$id . ':' . ($p['ref'] ?? '')] ?? null;
            if ($d !== null && empty($p['libelle_nl']) && trim((string) ($p['libelle'] ?? '')) === $d[0]) { $p['libelle_nl'] = $d[1]; }
        }
        unset($p);
    }
    unset($m);
    return $cl;
}

/*
 * Le score de la visite (26/10/2026, Sam : « un scoring visible seulement sur le rapport », maquette A, « avec la
 * comparaison avant signature entre la visite précédente et la visite actuelle »). Sur 100 :
 *   Σ poids × réussite / Σ poids, sur les questions qui comptent et qui ont une réponse.
 * Réussite : 1 si conforme (OK, Oui, un choix ou un nombre conformes), 0 si écart ; une note de 1 à 5 au prorata
 * ((note − 1) / 4), un pourcentage pour sa valeur. Hors score : le texte libre, une question réglée « ne compte pas »,
 * une réponse N/A, une question sans réponse. Les produits obligatoires (oblig_…) comptent ensemble pour une question
 * de leur module : la part de ceux qui sont là. Une question inconnue de la checklist (les leviers, les demandes du
 * bureau) compte avec un poids de 1.
 * Le calcul part des réponses enregistrées et lit la checklist pour le type, le poids et le nom des modules : la
 * tablette fait exactement le même (visites.js, scoreDe) — les deux doivent rester identiques.
 */
/**
 * Les photos du jour, chacune une question (27/10/2026, demande de Sam : « chaque photo, il faut la réponse, type OK,
 * écart ou autre, venant des paramètres »). Un module fixe, `photos`, commun à tous les types de visite : la façade,
 * l'arrière et l'intérieur — ses trois questions ne s'ajoutent ni ne se retirent, mais chacune a son type de réponse,
 * ses libellés FR et NL, sa précision, ses choix, son score et son poids (Réglages › Checklist, réglage visitesPhotos).
 * La réponse s'enregistre comme un point de checklist (module `photos`, référence = le genre de la photo) : elle
 * compte dans le score, et un écart part dans le rapport et dans les points proposés, comme une autre question.
 */
const VI_PHOTOS_REFS = [
    'jour_facade'    => ['Façade (photo du jour)', 'Gevel (foto van de dag)'],
    'jour_arriere'   => ['Arrière (photo du jour)', 'Achterkant (foto van de dag)'],
    'jour_interieur' => ['Intérieur (photo du jour)', 'Binnenkant (foto van de dag)'],
];

/** Le module des photos du jour tel qu'il se règle : ses trois questions, dans l'ordre, toujours avec photo. */
function viPhotosNormalise(mixed $m): array
{
    $m = is_array($m) ? $m : [];
    $parRef = [];
    foreach (is_array($m['points'] ?? null) ? $m['points'] : [] as $p) { if (is_array($p) && isset($p['ref'])) { $parRef[(string) $p['ref']] = $p; } }
    $points = [];
    foreach (VI_PHOTOS_REFS as $ref => [$fr, $nl]) {
        $p = array_merge(['libelle' => $fr, 'libelle_nl' => $nl, 'type' => 'etat'], $parRef[$ref] ?? []);
        if (trim((string) ($p['libelle'] ?? '')) === '') { $p['libelle'] = $fr; }
        $points[] = array_merge($p, ['ref' => $ref, 'photo' => true]);
    }
    $out = viModuleNormalise(['nom' => $m['nom'] ?? 'Les photos du jour', 'nom_nl' => ($m['nom_nl'] ?? '') !== '' ? $m['nom_nl'] : 'De foto’s van de dag', 'points' => $points], 'photos');
    foreach ($out['points'] as &$p) { $p['photo'] = true; }
    unset($p);
    return $out;
}

/**
 * La charte de communication (31/10/2026, demande de Sam : « rajouter dans le process de contrôle le respect du cahier
 * des charges de communication et du design system branding de la marque : affiche, leaflet, bâches, billboard… ;
 * chaque point, il me faut une photo avec oui ou non »). Un module fixe, `charte`, ajouté à toute visite qui n'est pas
 * un suivi ou une revisite : un support de communication par question. Chaque question se répond Oui (conforme) ou Non
 * (absent, abîmé, périmé ou hors charte) ET porte sa photo : sans photo, le support n'est pas vu — l'étape ne se remplit
 * pas. Les supports s'ajoutent, se retirent et se renomment (Réglages › Checklist, réglage visitesCharte) ; le type de
 * réponse et la photo, eux, ne se règlent pas. « Pas ce support ici » (31/10/2026, Sam) : le magasin n'a pas ce
 * support — la réponse s'écrit N/A (`etat` na) : ni photo exigée, ni score, ni écart. Elle se propose support par
 * support (`pasIci`, vrai par défaut ; « Aucun support hors charte » ne la propose pas : la question vaut partout).
 * Un Non demande sa raison (31/10/2026, Sam : « rends le commentaire obligatoire quand la réponse est Non ») :
 * `commentaireNon`, toujours vrai — à la tablette, un Non sans commentaire laisse le support à remplir.
 * Chaque support dit où il se regarde (`lieu`) : dehors (billboard,
 * bâches, vitrine…), il passe au tour de l'extérieur ; dedans (leaflets, PLV, menu board…), à l'intérieur. Tous les
 * supports retirés : le module disparaît des visites.
 * La réponse s'enregistre comme un point de checklist (module `charte`) : elle compte dans le score, et un Non part
 * dans le rapport et dans les points proposés, comme une autre question.
 */
const VI_CHARTE_DEFAUT = [
    // [référence, libellé FR, libellé NL, précision FR, précision NL, lieu : ext (le tour dehors) ou int (dedans),
    //  « Pas ce support ici » proposé]
    ['ch_billboard', 'Billboard et panneaux publicitaires conformes', 'Billboard en reclameborden conform',
        'Campagne du réseau en cours, affiche intacte, éclairée s’il y a un éclairage.', 'Lopende netwerkcampagne, affiche intact, verlicht als er verlichting is.', 'ext', true],
    ['ch_baches', 'Bâches et kakémonos conformes', 'Spandoeken en roll-ups conform',
        'Visuel officiel, propres, bien tendus, sans déchirure ni décoloration.', 'Officiële visual, proper, goed gespannen, niet gescheurd of verkleurd.', 'ext', true],
    ['ch_vitrine', 'Vitrophanie et vitrine conformes', 'Raamstickers en etalage conform',
        'Adhésifs de la marque intacts, campagne du moment, horaires au modèle du réseau.', 'Merkstickers intact, campagne van het moment, openingsuren volgens het netwerkmodel.', 'ext', true],
    ['ch_affiches', 'Affiches conformes à la charte', 'Affiches conform de huisstijl',
        'Format et visuel de la campagne en cours, logo, couleurs et typographies de la marque ; rien de périmé.', 'Formaat en visual van de lopende campagne, logo, kleuren en lettertypes van het merk; niets verouderd.', 'ext', true],
    ['ch_chevalet', 'Chevalet et stop-trottoir conformes', 'Stoepbord conform',
        'Modèle de la marque, message à jour, lisible, aux couleurs de la charte.', 'Merkmodel, actuele boodschap, leesbaar, in de huisstijlkleuren.', 'ext', true],
    ['ch_leaflets', 'Leaflets et flyers conformes', 'Folders en flyers conform',
        'Modèle du réseau, à jour, rangés au comptoir dans leur présentoir.', 'Netwerkmodel, actueel, netjes in hun houder aan de toonbank.', 'int', true],
    ['ch_plv', 'PLV et présentoirs conformes', 'POS-materiaal en displays conform',
        'Présentoirs, stop-rayons et étiquettes du réseau ; les promotions en cours seulement.', 'Displays, schapstoppers en etiketten van het netwerk; enkel de lopende promoties.', 'int', true],
    ['ch_menu', 'Menu board et écrans conformes', 'Menubord en schermen conform',
        'Gabarit du réseau, prix à jour, typographies et couleurs de la marque.', 'Netwerksjabloon, actuele prijzen, lettertypes en kleuren van het merk.', 'int', true],
    ['ch_emballages', 'Sacs et emballages de la marque', 'Zakken en verpakkingen van het merk',
        'Modèles référencés seulement, logo net ; aucun emballage neutre ou d’une autre enseigne.', 'Enkel gerefereerde modellen, duidelijk logo; geen neutrale verpakking of van een andere keten.', 'int', true],
    ['ch_tenues', 'Tenues de l’équipe aux couleurs de la marque', 'Kledij van het team in de merkkleuren',
        'Tablier, casquette ou toque, badge prénom au modèle du réseau.', 'Schort, pet of koksmuts, naambadge volgens het netwerkmodel.', 'int', true],
    ['ch_hors_charte', 'Aucun support hors charte', 'Geen dragers buiten de huisstijl',
        'Rien de fait maison, manuscrit ou imprimé au magasin ; logo, couleurs et polices jamais modifiés.', 'Niets zelfgemaakt, handgeschreven of in de winkel afgedrukt; logo, kleuren en lettertypes nooit aangepast.', 'int', false],
];
const VI_CHARTE_MAX = 30;

/**
 * Le module de la charte tel qu'il se règle : ses supports, chacun Oui / Non avec photo exigée. Jamais réglé (null) :
 * les supports livrés. Réglé : ce qui a été réglé, même vide (le module est alors retiré des visites).
 */
function viCharteNormalise(mixed $m): array
{
    $regle = is_array($m);
    $m = $regle ? $m : [];
    $points = [];
    if ($regle && is_array($m['points'] ?? null)) { $points = $m['points']; }
    elseif (!$regle) {
        foreach (VI_CHARTE_DEFAUT as [$ref, $fr, $nl, $aide, $aideNl, $lieu, $pasIci]) { $points[] = ['ref' => $ref, 'libelle' => $fr, 'libelle_nl' => $nl, 'aide' => $aide, 'aide_nl' => $aideNl, 'lieu' => $lieu, 'pasIci' => $pasIci]; }
    }
    // Une référence de support : celle reçue, une nouvelle si elle manque ou sert déjà. Le lieu : où il se regarde.
    $vus = []; $propres = []; $lieux = []; $pasIci = [];
    foreach ($points as $p) {
        if (!is_array($p)) { continue; }
        $ref = (string) preg_replace('/[^\w-]/', '', (string) ($p['ref'] ?? ''));
        if ($ref === '' || isset($vus[$ref])) { $ref = 'ch_' . substr(md5((string) ($p['libelle'] ?? '') . count($propres)), 0, 8); }
        $vus[$ref] = true;
        $propres[] = array_merge($p, ['ref' => $ref, 'type' => 'ouinon', 'photo' => true]);
        $lieux[$ref] = ($p['lieu'] ?? '') === 'ext' ? 'ext' : 'int';
        $pasIci[$ref] = !array_key_exists('pasIci', $p) || (bool) $p['pasIci'];
        if (count($propres) >= VI_CHARTE_MAX) { break; }
    }
    $out = viModuleNormalise(['nom' => trim((string) ($m['nom'] ?? '')) !== '' ? $m['nom'] : 'Charte de communication',
        'nom_nl' => trim((string) ($m['nom_nl'] ?? '')) !== '' ? $m['nom_nl'] : 'Huisstijl en communicatie', 'points' => $propres], 'charte');
    foreach ($out['points'] as &$p) { $p['type'] = 'ouinon'; $p['photo'] = true; $p['photoExigee'] = true; $p['lieu'] = $lieux[$p['ref']] ?? 'int'; $p['pasIci'] = $pasIci[$p['ref']] ?? true; $p['commentaireNon'] = true; }
    unset($p);
    $out['charte'] = true;
    return $out;
}

const VI_MODULES_HORS = ['xp' => ['Expérience client', 'Klantbeleving'], 'leviers' => ['Les leviers', 'De hefbomen'],
    'bureau' => ['Demandé par le bureau', 'Gevraagd door het kantoor'], 'exterieur' => ['L’extérieur', 'De buitenkant'],
    'charte' => ['Charte de communication', 'Huisstijl en communicatie']];

/** La réussite d'une réponse entre 0 et 1, ou null : elle ne compte pas. */
function viReussite(array $def, array $p): ?float
{
    $type = (string) ($def['type'] ?? (!empty($def['pct']) ? 'pct' : 'etat'));
    // Le texte libre et « sans réponse » ne comptent jamais, même lus d'une checklist gelée sans leur clé score.
    if ($type === 'texte' || $type === 'aucune' || (array_key_exists('score', $def) && !$def['score'])) { return null; }
    $etat = (string) ($p['etat'] ?? '');
    if ($etat === 'na') { return null; }
    $note = $p['note'] ?? null; $val = $p['valeur'] ?? null;
    if ($type === 'note' && $note !== null) { return max(0.0, min(1.0, ((int) $note - 1) / 4)); }
    if ($type === 'pct' && $val !== null) { return max(0.0, min(1.0, (float) $val / 100)); }
    if ($etat === 'ok') { return 1.0; }
    if ($etat === 'ko') { return 0.0; }
    if ($note !== null) { return max(0.0, min(1.0, ((int) $note - 1) / 4)); }
    return null;
}

/**
 * Le score d'une visite : sa checklist (modules et questions) et ses réponses (viPointLigne).
 * @return array{score: ?int, n: int, modules: list<array{id: string, nom: string, nom_nl: string, score: int, n: int}>}
 */
function viScore(array $checklist, array $points): array
{
    $defs = []; $noms = []; $ordre = [];
    foreach ($checklist as $m) {
        if (!is_array($m)) { continue; }
        $id = (string) ($m['id'] ?? '');
        if ($id === '') { continue; }
        $noms[$id] = [(string) ($m['nom'] ?? $id), (string) ($m['nom_nl'] ?? '')];
        $ordre[] = $id;
        foreach ((array) ($m['points'] ?? []) as $pt) { if (is_array($pt) && isset($pt['ref'])) { $defs[(string) $pt['ref']] = $pt; } }
    }
    $par = []; $obl = [];
    foreach ($points as $p) {
        $ref = (string) ($p['ref'] ?? ''); $mod = (string) ($p['module'] ?? '');
        if ($ref === '' || $mod === '') { continue; }
        if (str_starts_with($ref, 'oblig_')) {
            $e = (string) ($p['etat'] ?? '');
            if ($e === 'ok' || $e === 'ko') { $obl[$mod][$e] = ($obl[$mod][$e] ?? 0) + 1; }
            continue;
        }
        $def = $defs[$ref] ?? [];
        $r = viReussite($def, $p);
        if ($r === null) { continue; }
        $w = in_array((int) ($def['poids'] ?? 1), [1, 2, 3], true) ? (int) ($def['poids'] ?? 1) : 1;
        $par[$mod][] = [$w, $r];
    }
    foreach ($obl as $mod => $c) {
        $n = ($c['ok'] ?? 0) + ($c['ko'] ?? 0);
        if ($n > 0) { $par[$mod][] = [1, ($c['ok'] ?? 0) / $n]; }
    }
    $somme = static function (array $l): array { $w = 0; $x = 0.0; foreach ($l as [$a, $b]) { $w += $a; $x += $a * $b; } return [$w, $x]; };
    $modules = []; $tous = [];
    foreach (array_values(array_unique(array_merge($ordre, array_keys($par)))) as $id) {
        if (empty($par[$id])) { continue; }
        [$w, $x] = $somme($par[$id]);
        $nom = $noms[$id] ?? VI_MODULES_HORS[$id] ?? [$id, ''];
        $modules[] = ['id' => $id, 'nom' => $nom[0], 'nom_nl' => $nom[1], 'score' => (int) round($x / $w * 100), 'n' => count($par[$id])];
        $tous = array_merge($tous, $par[$id]);
    }
    if (!$tous) { return ['score' => null, 'n' => 0, 'modules' => []]; }
    [$w, $x] = $somme($tous);
    return ['score' => (int) round($x / $w * 100), 'n' => count($tous), 'modules' => $modules];
}

