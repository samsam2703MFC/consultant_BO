<?php

namespace App\Services\Ksef;

/** Facture datée d'un jour à venir : rien n'est envoyé, le statut ne change pas (l'envoi se fait à partir de ce jour). */
final class KsefTooEarlyException extends \InvalidArgumentException
{
}
