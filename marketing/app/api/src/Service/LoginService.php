<?php

declare(strict_types=1);

namespace Marketing\Service;

use Marketing\Support\CockpitClient;
use Marketing\Support\ErpClient;
use Marketing\Support\Session;
use RuntimeException;

/**
 * Connexion au module par les identifiants de l'ERP (téléphone + mot de passe).
 *
 * Le module Marketing sert au pilotage de la marque : il s'ouvre avec un compte
 * réseau de l'ERP — le réalm `admin` — et avec lui seulement. Un compte de
 * boutique n'y a pas accès ; la boutique travaille dans ses propres espaces
 * (module Social, espace franchisé).
 *
 * Le module ne garde aucun mot de passe : il les présente à l'ERP, qui tranche.
 * Le jeton rendu par l'ERP n'est pas gardé non plus.
 */
final class LoginService
{
    /**
     * Ce qui, dans le libellé d'une session, n'est pas un nom (relecture finale du 17/12/2026) : le téléphone masqué d'une
     * connexion par les identifiants de l'ERP (« ••• 3456 »), ou « Compte » quand rien n'est connu. Seul le passage par le
     * ticket du cockpit porte le nom de la personne. Les compteurs (UsageController) ne prennent que ce nom.
     */
    public const LABEL_MASQUE = '••• ';
    public const LABEL_SANS_NOM = 'Compte';

    /** Le libellé d'une session dit-il le nom d'une personne (et non un téléphone masqué ou « Compte ») ? */
    public static function labelEstUnNom(string $nom): bool
    {
        $nom = trim($nom);

        return $nom !== '' && $nom !== self::LABEL_SANS_NOM && !str_starts_with($nom, self::LABEL_MASQUE);
    }

    public function __construct(
        private readonly ErpClient $erp = new ErpClient(),
    ) {
    }

    /**
     * @return array{user_id:int, role:string, shop_ids:list<int>, label:string}
     * @throws LoginError
     */
    public function open(string $phone, string $password): array
    {
        $phone = trim($phone);
        if ($phone === '' || $password === '') {
            throw new LoginError('Téléphone et mot de passe requis.', 422);
        }
        if (ErpClient::authBase() === '') {
            throw new LoginError('La connexion passe par l\'ERP, dont l\'adresse (MAR_ERP_AUTH_BASE) n\'est pas renseignée sur ce serveur.', 503);
        }
        if (Session::secret() === null) {
            throw new LoginError('MAR_SESSION_SECRET n\'est pas renseigné sur ce serveur : la session ne peut pas être signée.', 503);
        }

        try {
            $admin = $this->erp->authenticate($phone, $password);
        } catch (RuntimeException $echec) {
            // Le client dit déjà ce qui s'est passé (« ERP injoignable : … »).
            throw new LoginError($echec->getMessage(), 502);
        }

        if ($admin['status'] === 200 && $admin['token'] !== null) {
            return ['user_id' => self::userId($admin['token']), 'role' => 'BRAND_ADMIN', 'shop_ids' => [], 'label' => self::label($phone)];
        }

        if ($admin['status'] === 401) {
            // Freine l'essai de mots de passe à la chaîne ; l'ERP a ses propres limites.
            usleep(400000);
            throw new LoginError('Téléphone ou mot de passe incorrect.', 401);
        }

        throw match ($admin['status']) {
            422      => new LoginError('Téléphone et mot de passe requis.', 422),
            // 403 : pas d'appartenance admin ; 409 : l'ERP ne sait pas laquelle retenir.
            403, 409 => new LoginError('Le module Marketing sert au pilotage de la marque : il s\'ouvre avec un compte réseau de l\'ERP. Ce compte n\'en est pas un.', 403),
            default => new LoginError(sprintf('L\'ERP a répondu %d à la connexion.', $admin['status']), 502),
        };
    }

    /**
     * Le ticket d'une minute du cockpit (« aller vers Marketing » après la connexion commune par SMS, 12/12/2026).
     *
     * Le module ne lit pas les tables de la connexion commune : il présente le ticket au Cockpit
     * (`POST /acces/ticket`, jeton de service), qui le consomme, vérifie que le compte a le portail Marketing et rend
     * son nom et la fin de la session d'origine. Le compte n'est pas un compte de l'ERP : `user_id` reste 0, comme
     * lorsque le jeton de l'ERP ne porte pas d'identifiant.
     *
     * Le Cockpit rend aussi les portails permis au compte et l'adresse de son « aller » (12/12/2026) : gardés dans la
     * session, ils font le sélecteur des portails du rail (`Session::portails`). Une clé inconnue est écartée, une adresse
     * illisible (ni « /… » ni http(s), ou porteuse d'un guillemet ou d'un chevron) vaut null.
     *
     * @return array{user_id:int, role:string, shop_ids:list<int>, label:string, expires:int, portails:list<string>, aller:?string}
     * @throws LoginError
     */
    public function openTicket(string $ticket): array
    {
        if (preg_match('/^[A-Za-z0-9_-]{20,64}$/', $ticket) !== 1) {
            throw new LoginError('Le passage depuis le cockpit est illisible : connectez-vous.', 422);
        }
        if (Session::secret() === null) {
            throw new LoginError('MAR_SESSION_SECRET n\'est pas renseigné sur ce serveur : la session ne peut pas être signée.', 503);
        }

        try {
            [$status, $data] = CockpitClient::post('/acces/ticket', ['ticket' => $ticket, 'portail' => 'marketing']);
        } catch (RuntimeException $echec) {
            throw new LoginError($echec->getMessage(), 502);
        }

        $fin = (int) ($data['sessionExpire'] ?? 0);
        if ($status === 200 && ($data['ok'] ?? false) === true && $fin > time()) {
            $nom = trim((string) ($data['nom'] ?? ''));

            $portails = array_values(array_intersect(Session::PORTAILS, is_array($data['portails'] ?? null) ? $data['portails'] : []));
            $aller    = is_string($data['aller'] ?? null) ? Session::adresse($data['aller']) : null;

            return ['user_id' => 0, 'role' => 'BRAND_ADMIN', 'shop_ids' => [], 'label' => ($nom === '' ? self::LABEL_SANS_NOM : $nom) . ' · réseau', 'expires' => $fin,
                'portails' => $portails, 'aller' => $aller];
        }

        throw match ($status) {
            401, 200 => new LoginError('Le passage depuis le cockpit n\'est plus valable (une minute, un seul usage) : rouvrez le Marketing depuis le cockpit.', 401),
            403      => new LoginError('Votre compte n\'a pas accès au Marketing : demandez-le à un administrateur (matrice des accès).', 403),
            default  => new LoginError(sprintf('Le Cockpit a répondu %d au passage.', $status), 502),
        };
    }

    /**
     * L'identifiant de la personne dans l'ERP, lu dans son jeton s'il le porte.
     *
     * La signature du jeton n'est pas vérifiée ici, et n'a pas à l'être : il
     * vient de l'ERP, en réponse à l'appel que ce serveur vient de lui faire.
     * Le swagger ne documente pas ses champs : faute de les trouver, 0.
     */
    private static function userId(string $token): int
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return 0;
        }
        $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        if (!is_array($claims)) {
            return 0;
        }
        foreach (['sub', 'user_id', 'userId', 'uid', 'user_account_id', 'id'] as $key) {
            if (isset($claims[$key]) && is_numeric($claims[$key])) {
                return (int) $claims[$key];
            }
        }

        return 0;
    }

    /** Ce que l'écran affiche de la personne connectée : son téléphone, masqué. */
    private static function label(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return ($digits === '' ? self::LABEL_SANS_NOM : self::LABEL_MASQUE . substr($digits, -4)) . ' · réseau';
    }
}
