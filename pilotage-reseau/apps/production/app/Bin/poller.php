#!/usr/bin/env php
<?php
declare(strict_types=1);
// Pobieranie zamówień i reklamacji ze sklepów (cron serwera, co 5 minut) : ten sam przebieg i ta sama historia co
// Bin/monitored_poller.php, ale bez kolejki powiadomień Discord — tu nikt jej nie opróżnia.
const POLLER_SCRIPT = 'poller';
require __DIR__ . '/monitored_poller.php';
