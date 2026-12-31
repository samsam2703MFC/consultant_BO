<?php

namespace App\Services\Ksef;

/**
 * La connexion a été coupée après l'envoi de la facture : KSeF l'a peut-être reçue. Ne jamais renvoyer sur cette base —
 * la réponse se lit dans la session KSeF (KsefSubmissionService::refreshPendingStatuses).
 */
final class KsefUncertainException extends \RuntimeException
{
}
