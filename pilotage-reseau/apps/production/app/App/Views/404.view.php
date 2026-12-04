<?php
/* [457] Audit UX (D-36) : brak pliku widoku → strona « Nie znaleziono » w układzie ERP (po polsku), nie surowy angielski komunikat. */
if (!headers_sent()) http_response_code(404);
if (isset($this) && $this instanceof \App\Core\Web\BaseController) {
    $this->view('errors/not_found', ['message' => 'Tej strony nie ma.', 'back' => null]);
    return;
}
?><!DOCTYPE html><html lang="pl"><head><meta charset="UTF-8"><title>Nie znaleziono</title></head><body><h1>Nie znaleziono</h1><p>Tej strony nie ma. <a href="<?= defined('ROOT') ? ROOT : '' ?>/today">Dzisiaj</a></p></body></html>
