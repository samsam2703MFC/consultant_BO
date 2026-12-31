#!/usr/bin/env php
<?php
declare(strict_types=1);

// Punkt wejścia zostaje dla dawnego wpisu cron : kolejka wysyłki cenników nie była już zasilana. Bez bazy i bez sieci.
// Ceny trafiają do sklepów z kreatora cen (PricePublicationService, Bin/mail_dispatch.php).
fwrite(STDOUT, "PRICELIST_SYNC_RETIRED: wysyłka cennika z kolejki jest wyłączona. Usuń ten wpis cron, jeśli istnieje.\n");
exit(0);
