<?php

declare(strict_types=1);

namespace Marketing\Controller;

use Marketing\Support\CockpitClient;
use Marketing\Support\Identity;
use Marketing\Support\Request;
use Marketing\Support\Response;
use Throwable;

/**
 * Les compteurs du rail commun (17/12/2026, docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md).
 *
 * Le navigateur du Marketing n'a pas la session du cockpit : il compte ici chaque écran ouvert, et l'API relaie au
 * Cockpit de serveur à serveur (`CockpitClient::post`, jeton des portails `X-Service-Token`), qui range l'ouverture dans
 * son registre (`ceo_ecran_vue`) sous la clé `marketing-<écran>`, avec le nom du consultant connecté. Le rail se déclare
 * de même (`/ecrans/rail`), pour que l'écran « Usage des portails » montre aussi les entrées jamais ouvertes.
 *
 * La mesure ne bloque, ne retarde ni n'affiche rien : un Cockpit muet, en panne ou qui refuse rend quand même
 * 200 `{ok: true}` (l'échec part au journal du serveur). Seule une requête illisible est refusée (422), sans appel.
 */
final class UsageController
{
    /** Le délai d'un relais : court, la mesure ne retient pas la page. */
    private const DELAI = 3;

    /** `marketing-` + l'écran tient dans les 40 caractères de `ceo_ecran_vue.ecran`. */
    private const ECRAN_MAX = 30;

    /** `POST …/usage/ecran {ecran}` : compte l'ouverture d'un écran (une route du module : `dashboard`, `social-hors`…). */
    public function ecran(Request $request): array
    {
        $ecran = $request->input('ecran');
        if (!is_string($ecran) || preg_match('/^[A-Za-z0-9_-]{1,' . self::ECRAN_MAX . '}$/', $ecran) !== 1) {
            return Response::error('Écran illisible.', 422);
        }

        $corps = ['ecran' => 'marketing-' . $ecran];
        $qui   = self::qui();
        if ($qui !== '') {
            $corps['qui'] = $qui;
        }
        self::relayer('/ecrans/vue', $corps);

        return Response::data(['ok' => true]);
    }

    /** `POST …/usage/rail {entrees}` : déclare les entrées du rail ; le Cockpit les fusionne à celles déjà gardées. */
    public function rail(Request $request): array
    {
        $entrees = $request->input('entrees');
        if (!is_array($entrees) || !array_is_list($entrees)) {
            return Response::error('Entrées attendues.', 422);
        }

        self::relayer('/ecrans/rail', ['portail' => 'marketing', 'entrees' => $entrees]);

        return Response::data(['ok' => true]);
    }

    /**
     * Le nom du consultant : le libellé de sa session sans ce qui suit « · » (« Sam Admin · réseau » → « Sam Admin »),
     * comme le cockpit compte le nom de sa session. Vide hors d'une session de l'ERP.
     */
    private static function qui(): string
    {
        $label = (string) (Identity::label($_COOKIE) ?? '');
        $nom   = trim(explode(' · ', $label, 2)[0]);

        return mb_substr($nom, 0, 80);
    }

    /** @param array<string, mixed> $corps */
    private static function relayer(string $route, array $corps): void
    {
        try {
            [$status] = CockpitClient::post($route, $corps, self::DELAI);
            if ($status < 200 || $status >= 300) {
                error_log(sprintf('[marketing] usage : le Cockpit a répondu HTTP %d sur %s', $status, $route));
            }
        } catch (Throwable $e) {
            error_log(sprintf('[marketing] usage : %s', $e->getMessage()));
        }
    }
}
