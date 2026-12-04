<?php $this->view('page_components/header'); ?>

<div class="page-heading">
    <div class="page-title"><div class="row"><div class="col-12 col-md-6">
        <h1>Urządzenia (dostęp API)</h1><p class="text-subtitle text-muted">Dostęp aplikacji produkcyjnej do wewnętrznego API</p>
    </div></div></div>
    <section class="section"><div class="card"><div class="card-header d-flex justify-content-between align-items-center">
        <h4 class="card-title mb-0">Zarejestrowane urządzenia</h4>
        <div class="d-flex gap-2"><a class="btn btn-primary btn-sm" href="<?= ROOT ?>/devices/new">Dodaj urządzenie</a></div>
    </div><div class="card-body">
        <?php if (!empty($successes)): ?><div class="alert alert-success"><?= implode('<br>', array_map('htmlspecialchars', $successes)) ?></div><?php endif; ?>
        <?php if (!empty($errors)): ?><div class="alert alert-danger"><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div><?php endif; ?>
        <div class="table-responsive"><table class="table align-middle">
            <thead><tr><th>Nazwa</th><th>Identyfikator urządzenia</th><th>Status</th><th>Ostatnie użycie</th><th>Utworzono</th><th></th></tr></thead>
            <tbody><?php foreach ($devices as $device): ?><tr>
                <td><strong><?= htmlspecialchars($device['name']) ?></strong><?php if (!empty($device['description'])): ?><br><small class="text-muted"><?= htmlspecialchars($device['description']) ?></small><?php endif; ?></td>
                <td><code><?= htmlspecialchars($device['device_id']) ?></code></td>
                <td><span class="badge <?= $device['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $device['is_active'] ? 'Aktywne' : 'Wyłączone' ?></span></td>
                <td><?= htmlspecialchars($device['last_used_at'] ?? '—') ?></td><td><?= htmlspecialchars($device['created_at']) ?></td>
                <td class="text-nowrap"><form class="d-inline" method="post" action="<?= ROOT ?>/settings/api-devices/<?= (int) $device['id'] ?>/rotate"><button class="btn btn-outline-warning btn-sm" type="submit">Rotuj klucz</button></form>
                <form class="d-inline" method="post" action="<?= ROOT ?>/settings/api-devices/<?= (int) $device['id'] ?>/toggle"><button class="btn btn-outline-secondary btn-sm" type="submit"><?= $device['is_active'] ? 'Wyłącz' : 'Włącz' ?></button></form></td>
            </tr><?php endforeach; ?>
            <?php if (empty($devices)): ?><tr><td colspan="6" class="text-center text-muted">Brak zarejestrowanych urządzeń.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div></div>
    <?php /* [447] Contrôle de l'API interne : journal d'abord, puis exigé (Ustawienia › Parametry). */ ?>
    <div class="card"><div class="card-header"><h4 class="card-title mb-0">Wywołania bez ważnego klucza (7 dni)</h4></div><div class="card-body">
        <?php /* [457] D-50 : stan kontroli słowem (pastylka), nie kolorem ramki. */ ?>
        <?php if (!empty($enforced)): ?>
            <p class="mb-3"><span class="badge bg-success">Kontrola włączona</span> Wywołania bez identyfikatora urządzenia i klucza API są odrzucane (401 / 403).</p>
        <?php else: ?>
            <p class="mb-3"><span class="tag-warn">Tryb zapisu</span> Wywołania bez ważnego klucza są jeszcze przyjmowane i zapisywane poniżej. Gdy aplikacja produkcyjna ma swój identyfikator i klucz (brak nowych wierszy), włącz kontrolę :
                <a href="<?= ROOT ?>/other-settings#params">Parametry</a> › <code>api.internal_auth_enforce</code> = 1.</p>
        <?php endif; ?>
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th>Dzień</th><th>Adres</th><th>IP</th><th>Powód</th><th class="text-end">Wywołania</th><th>Ostatnie</th><th></th></tr></thead>
            <tbody><?php foreach (($unauth ?? []) as $u): ?><tr>
                <td><?= htmlspecialchars((string) $u['day']) ?></td><td><code><?= htmlspecialchars((string) $u['path']) ?></code></td><td><?= htmlspecialchars((string) $u['ip']) ?></td>
                <td><?= htmlspecialchars(['MISSING_DEVICE_CREDENTIALS' => 'brak Device ID / klucza', 'INVALID_DEVICE_CREDENTIALS' => 'zły Device ID / klucz', 'DEVICE_DISABLED' => 'urządzenie wyłączone'][$u['reason']] ?? (string) $u['reason']) ?></td>
                <td class="text-end"><?= (int) $u['calls'] ?></td><td><?= htmlspecialchars((string) $u['last_at']) ?></td>
                <td><?= (int) $u['refused'] ? '<span class="badge bg-danger">odrzucone</span>' : '<span class="badge bg-warning text-dark">przyjęte</span>' ?></td>
            </tr><?php endforeach; ?>
            <?php if (empty($unauth)): ?><tr><td colspan="7" class="text-center text-muted">Brak wywołań bez klucza.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div></div></section>
</div>
<?php $this->view('page_components/footer'); ?>
