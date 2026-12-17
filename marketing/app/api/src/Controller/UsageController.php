<?php

declare(strict_types=1);

namespace Marketing\Controller;

use Marketing\Service\LoginService;
use Marketing\Support\AuthContext;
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
 *
 * Seul le siège compte (403 sinon, sans appel) : une session de l'ERP au rôle réseau — la connexion par les identifiants
 * de l'ERP comme le passage par le ticket du cockpit ouvrent toutes deux une session `erp` BRAND_ADMIN, les deux entrées
 * normales d'un consultant du siège. Ni une identité de boutique, ni le jeton de service d'un autre module, ni l'identité
 * de développement : le relais part au jeton des portails, auquel le cockpit fait confiance pour les clés `marketing-…`.
 */
final class UsageController
{
    /** Le délai d'un relais : court, la mesure ne retient pas la page. */
    private const DELAI = 3;

    /** `marketing-` + l'écran tient dans les 40 caractères de `ceo_ecran_vue.ecran`. */
    private const ECRAN_MAX = 30;

    /** Le rail déclaré : ses entrées, ses libellés (caractères) et les écrans d'une entrée, au plus. */
    private const ENTREES_MAX = 100;
    private const LIBELLE_MAX = 80;
    private const ECRANS_MAX = 30;

    /** `POST …/usage/ecran {ecran}` : compte l'ouverture d'un écran (une route du module : `dashboard`, `social-hors`…). */
    public function ecran(Request $request): array
    {
        if (!self::siege()) {
            return Response::forbidden('Seul le siège compte ses écrans.');
        }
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
        if (!self::siege()) {
            return Response::forbidden('Seul le siège déclare le rail.');
        }
        $entrees = $request->input('entrees');
        if (!is_array($entrees) || !array_is_list($entrees) || $entrees === [] || count($entrees) > self::ENTREES_MAX) {
            return Response::error('Entrées attendues (' . self::ENTREES_MAX . ' au plus).', 422);
        }
        foreach ($entrees as $entree) {
            if (!self::entreeLisible($entree)) {
                return Response::error('Entrée illisible : {id, label, groupe, ecrans?}.', 422);
            }
        }

        self::relayer('/ecrans/rail', ['portail' => 'marketing', 'entrees' => $entrees]);

        return Response::data(['ok' => true]);
    }

    /** Le siège : une session de l'ERP au rôle réseau (connexion par l'ERP ou passage par le ticket du cockpit). */
    private static function siege(): bool
    {
        return Identity::source() === 'erp' && AuthContext::current()?->isBrandAdmin() === true;
    }

    /** Une entrée déclarée : `id` (une clé d'écran), `label` et `groupe` (textes courts), `ecrans` (clés) facultatif. */
    private static function entreeLisible(mixed $e): bool
    {
        if (!is_array($e) || array_diff(array_keys($e), ['id', 'label', 'groupe', 'ecrans']) !== []) {
            return false;
        }
        $cle = static fn (mixed $v): bool => is_string($v) && preg_match('/^[A-Za-z0-9_-]{1,' . self::ECRAN_MAX . '}$/', $v) === 1;
        $texte = static fn (mixed $v): bool => is_string($v) && mb_strlen($v) <= self::LIBELLE_MAX;
        if (!$cle($e['id'] ?? null) || !$texte($e['label'] ?? null) || !$texte($e['groupe'] ?? null)) {
            return false;
        }
        if (!array_key_exists('ecrans', $e)) {
            return true;
        }
        $ecrans = $e['ecrans'];

        return is_array($ecrans) && array_is_list($ecrans) && count($ecrans) <= self::ECRANS_MAX
            && count(array_filter($ecrans, $cle)) === count($ecrans);
    }

    /**
     * Le nom du consultant : le libellé de sa session sans ce qui suit « · » (« Sam Admin · réseau » → « Sam Admin »),
     * comme le cockpit compte le nom de sa session. Seulement un vrai nom, celui d'une session ouverte par le ticket du
     * cockpit (relecture finale du 17/12/2026) : une connexion par les identifiants de l'ERP n'a qu'un téléphone masqué
     * (« ••• 3456 »), qui compterait les personnes par la fin de leur téléphone, et deux fois la même selon son entrée ;
     * alors vide, et le relais part sans `qui`. Vide aussi hors d'une session de l'ERP.
     */
    private static function qui(): string
    {
        $label = (string) (Identity::label($_COOKIE) ?? '');
        $nom   = trim(explode(' · ', $label, 2)[0]);

        return LoginService::labelEstUnNom($nom) ? mb_substr($nom, 0, 80) : '';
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
