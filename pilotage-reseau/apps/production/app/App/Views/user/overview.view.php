<?php $this->view("page_components/header"); ?>
<?php /*
 * [457] Audit UX (D-17, D-32, D-33) : jedna lista użytkowników (dawniej także « Użytkownicy ERP » w Funkcjach i zadaniach),
 * ze stanowiskiem. Wiersz prowadzi do karty użytkownika (Konto / Stanowisko i zadania) ; usunięcie jest w karcie.
 */
$positions = $positions ?? [];
$e = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES);
?>
    <div class="page-heading at-profit-head">
        <div class="page-title">
            <h1>Użytkownicy</h1>
            <p class="text-subtitle text-muted mb-0">Konta ERP : dane, logowanie i stanowisko. Kliknij osobę → jej karta (konto, stanowisko i zadania).</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="<?= ROOT ?>/users/new" class="btn btn-primary"><i class="bi bi-person-plus"></i> Dodaj użytkownika</a>
        </div>
    </div>
    <section class="section">
        <div class="card">
            <div class="card-body">
                <?php if (!empty($rows)): ?>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th>Osoba</th><th>Login</th><th>E-mail</th><th>Telefon</th><th>Stanowisko</th></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $row):
                            $id = (int) $row['id'];
                            $name = trim((string) ($row['displayed_name'] ?? '')) ?: trim(($row['name'] ?? '') . ' ' . ($row['surname'] ?? ''));
                            $pos = $positions[$id] ?? null; ?>
                            <tr>
                                <td><a href="<?= ROOT ?>/users/<?= $id ?>/edit"><?= $e($name ?: $row['login']) ?></a>
                                    <?php if ($name !== trim(($row['name'] ?? '') . ' ' . ($row['surname'] ?? ''))): ?><span class="d-block small text-muted"><?= $e(trim(($row['name'] ?? '') . ' ' . ($row['surname'] ?? ''))) ?></span><?php endif; ?></td>
                                <td><?= $e($row['login'] ?? '') ?></td>
                                <td><?= $e($row['email']) ?></td>
                                <td><?= $e($row['phone'] ?: '—') ?></td>
                                <td><?php if ($pos && $pos['position_name']): ?><?= $e($pos['position_name']) ?><?php if (!empty($pos['since'])): ?> <span class="small text-muted">od <?= $e(date('d.m.Y', strtotime((string) $pos['since']))) ?></span><?php endif; ?>
                                    <?php else: ?><span class="text-muted">bez stanowiska</span><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="at-empty mb-2">Brak użytkowników.</p>
                    <a href="<?= ROOT ?>/users/new" class="btn">Dodaj użytkownika</a>
                <?php endif; ?>
            </div>
        </div>
    </section>

<?php $this->view("page_components/footer"); ?>
