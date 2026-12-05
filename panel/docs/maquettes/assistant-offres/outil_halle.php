<?php
declare(strict_types=1);

/**
 * Ce que l'outil `offres_clients` rendrait au Spécialiste vente pour Halle (magasin 4), le 05/12/2026 : le vrai code
 * (src/offres_agent.php, oaOutil) sur la liste des offres lue en production (GET /exploitation/offres-client?shop=4,
 * la même que bmOffres lit), et une base de TEST où, comme en production ce jour-là, le poste n'a jamais été allumé à
 * Halle. Rien n'est écrit en production ; rien ne part.
 *
 *   curl -s 'http://185.180.206.46/consulant_bo/api/cockpit/exploitation/offres-client?shop=4' > /tmp/halle.json
 *   COCKPIT_DB_NAME=…test… COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=… COCKPIT_DB_HOST=… COCKPIT_DB_PORT=… \
 *     php panel/docs/maquettes/assistant-offres/outil_halle.php /tmp/halle.json
 */

date_default_timezone_set('Europe/Brussels');
$R = dirname(__DIR__, 4);
if (!str_contains((string) getenv('COCKPIT_DB_NAME'), 'test')) { fwrite(STDERR, "une base de TEST seulement\n"); exit(2); }
$lu = json_decode((string) @file_get_contents((string) ($argv[1] ?? '')), true);
if (!is_array($lu['offres'] ?? null)) { fwrite(STDERR, "usage : php outil_halle.php <offres-client.json>\n"); exit(2); }

require $R . '/shared/src/Db.php';
function setting(string $k, $d = null) { $r = Db::row('SELECT value FROM ceo_app_setting WHERE `key` = ?', [$k]); return $r ? json_decode((string) $r['value'], true) : $d; }
function erpCle(string $k): string { return ''; }
function journalAdd(string $a, string $k, ?string $p, string $m, ?string $ts = null): void {}
function ep_offres_client(): array { return ['offres' => $GLOBALS['lu']['offres']]; }
require $R . '/shared/src/sms.php';
require $R . '/panel/src/boite_mail.php';

if (Db::row('SELECT shop_id FROM panel_offre_agent WHERE shop_id = ?', ['4']) !== null) { fwrite(STDERR, "la base de test a déjà une ligne pour le magasin 4\n"); exit(2); }
echo json_encode(['aFaire' => oaAFaire(4), 'offres_clients' => oaOutil('offres_clients', [], 4)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
