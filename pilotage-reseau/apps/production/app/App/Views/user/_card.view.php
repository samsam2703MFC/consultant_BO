<?php
/*
 * [457] Audit UX (D-17) : karta użytkownika — jeden nagłówek (h1 = osoba) i zakładki « Konto » (/users/{id}/edit, prawo
 * « settings ») i « Stanowisko i zadania » (/organization/users/{id}, prawo « positions ») ; każda zakładka tylko dla tego,
 * kto widzi jej stronę (uprawnienia bez zmian). Ten sam nagłówek w organization/user.twig.
 * Zmienne : $cardUser (wiersz user), $cardTab ('konto' | 'stanowisko' | 'usun').
 */
$cu = $cardUser ?? [];
$cid = (int) ($cu['id'] ?? 0);
$cname = trim((string) ($cu['displayed_name'] ?? '')) ?: trim(($cu['name'] ?? '') . ' ' . ($cu['surname'] ?? '')) ?: (string) ($cu['login'] ?? '');
$ctabs = [['konto', 'Konto', '/users/' . $cid . '/edit'], ['stanowisko', 'Stanowisko i zadania', '/organization/users/' . $cid]];
?>
<div class="page-heading">
    <div class="page-title">
        <h1><?= htmlspecialchars($cname) ?></h1>
        <p class="text-subtitle text-muted mb-0"><a href="<?= ROOT ?>/users">Użytkownicy</a> · karta użytkownika<?= ($cardTab ?? '') === 'usun' ? ' · usunięcie konta' : '' ?></p>
    </div>
</div>
<nav class="at-page-tabs" aria-label="Karta użytkownika">
    <?php foreach ($ctabs as [$k, $label, $href]): if ($k !== ($cardTab ?? '') && !\App\Core\Web\PageAccess::visible($href)) continue; ?>
        <a class="at-page-tab<?= $k === ($cardTab ?? '') || (($cardTab ?? '') === 'usun' && $k === 'konto') ? ' active" aria-current="page' : '' ?>" href="<?= ROOT . $href ?>"><?= $label ?></a>
    <?php endforeach; ?>
</nav>
