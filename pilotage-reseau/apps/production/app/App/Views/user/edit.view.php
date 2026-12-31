<?php $this->view("page_components/header"); ?>

    <?php if (!empty($row)) $this->view('user/_card', ['cardUser' => $row, 'cardTab' => 'konto']); else { ?>
    <div class="page-heading"><div class="page-title"><h1>Karta użytkownika</h1></div></div>
    <?php } ?>
    <div>
        <section class="section">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title h4">Konto : dane i logowanie</h2>
                </div>
                <div class="card-body">

                    <div class="row">
                        <div class="col-2"></div>
                        <div class="col-8">
                            <?php if (!empty($errors)): ?>
                                <div class="alert alert-danger text-center"><?= implode("<br>", $errors) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (!empty($row)): ?>
                        <?php if (!empty($created)):
                            $todo = [['Karta użytkownika : zadania stanowiska', ROOT . '/organization/users/' . (int) $row['id']], ['Uprawnienia i menu', ROOT . '/organization/access'], ['Skrzynka pocztowa', ROOT . '/mail/settings']];
                            ?>
                            <div class="at-note at-note-safe mb-3" role="status">
                                <i class="bi bi-check-circle"></i>
                                <div><strong>Użytkownik utworzony.</strong> Konto, stanowisko i dostęp są zapisane ; osoba może się zalogować.
                                    <?php if (!empty($created['problems'])): ?><div class="text-danger mt-1"><?= implode('<br>', array_map('htmlspecialchars', $created['problems'])) ?></div><?php endif; ?>
                                    <div class="mt-1">Do uzupełnienia : <?= implode(' · ', array_map(fn($t) => '<a href="' . htmlspecialchars($t[1]) . '">' . htmlspecialchars($t[0]) . '</a>', $todo)) ?></div>
                                </div>
                            </div>
                        <?php endif; ?>
                        <form method="POST">
                            <div class="row">
                                <div class="col-2"></div>
                                <div class="col-4">
                                    <div class="form-group row align-items-center">
                                        <div class="col-3">
                                            <label class="col-form-label" for="name">Imię</label>
                                        </div>
                                        <div class="col-9">
                                            <input value="<?= htmlspecialchars((string) old_value('name', $row['name'])) ?>" type="text" id="name"
                                                   class="form-control" name="name"
                                                   placeholder="Imię" required>
                                        </div>
                                    </div>
                                    <div class="form-group row align-items-center">
                                        <div class="col-3">
                                            <label class="col-form-label" for="surname">Nazwisko</label>
                                        </div>
                                        <div class="col-9">
                                            <input value="<?= htmlspecialchars((string) old_value('surname', $row['surname'])) ?>" type="text"
                                                   id="surname" class="form-control" name="surname"
                                                   placeholder="Nazwisko" required>
                                        </div>
                                    </div>
                                    <div class="form-group row align-items-center">
                                        <div class="col-3">
                                            <label class="col-form-label" for="displayed_name">Wyświetlana nazwa</label>
                                        </div>
                                        <div class="col-9">
                                            <input value="<?= htmlspecialchars((string) old_value('displayed_name', $row['displayed_name'])) ?>"
                                                   type="text" id="displayed_name" class="form-control"
                                                   name="displayed_name"
                                                   placeholder="Wyświetlana nazwa" required>
                                        </div>
                                    </div>
                                    <div class="form-group row align-items-center">
                                        <div class="col-3">
                                            <label class="col-form-label" for="email">Email</label>
                                        </div>
                                        <div class="col-9">
                                            <input value="<?= htmlspecialchars((string) old_value('email', $row['email'])) ?>" type="email" id="email"
                                                   class="form-control" name="email"
                                                   placeholder="Email" required>
                                        </div>
                                    </div>
                                    <div class="form-group row align-items-center">
                                        <div class="col-3">
                                            <label class="col-form-label" for="phone">Numer kontaktowy</label>
                                        </div>
                                        <div class="col-9">
                                            <input value="<?= htmlspecialchars((string) old_value('phone', $row['phone'])) ?>" type="tel" id="phone"
                                                   class="form-control" name="phone"
                                                   placeholder="opcjonalnie">
                                        </div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <?php /* [457] D-33 : pole « Uprawnienia » z jedną opcją « T » usunięte — dostęp ustala stanowisko (Uprawnienia i menu). */ ?>
                                    <input type="hidden" name="permission" value="<?= htmlspecialchars((string) (($row['permission'] ?? '') !== '' && ($row['permission'] ?? '') !== null ? $row['permission'] : 2)) ?>">
                                    <div class="form-group row align-items-center">
                                        <div class="col-3">
                                            <label class="col-form-label" for="login">Login</label>
                                        </div>
                                        <div class="col-9">
                                            <input value="<?= htmlspecialchars((string) old_value('login', $row['login'])) ?>" type="text" id="login"
                                                   class="form-control" name="login"
                                                   placeholder="Login" required>
                                        </div>
                                    </div>
                                    <div class="form-group row align-items-center">
                                        <div class="col-3">
                                            <label class="col-form-label" for="password">Hasło</label>
                                        </div>
                                        <div class="col-9">
                                            <input value="" type="password" autocomplete="new-password"
                                                   id="password" class="form-control" name="password"
                                                   placeholder="Pozostaw puste, aby nie zmieniać">
                                        </div>
                                    </div>
                                    <?php if (!empty($erp)): ?>
                                    <div class="form-group row align-items-center">
                                        <div class="col-3">
                                            <label class="col-form-label" for="employee_id">Pracownik (Czas pracy)</label>
                                        </div>
                                        <div class="col-9">
                                            <select id="employee_id" name="employee_id" class="form-select">
                                                <option value="">— brak powiązania —</option>
                                                <?php foreach ($erp['employees'] as $e): ?>
                                                    <option value="<?= (int) $e['id'] ?>" <?= $erp['employee_id'] === $e['id'] ? 'selected' : '' ?> <?= $e['taken'] ? 'disabled' : '' ?>><?= htmlspecialchars($e['name']) ?><?= $e['taken'] ? ' (inne konto)' : '' ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <small class="text-muted">Jedno powiązanie : odbicia wejścia i wyjścia tej osoby.<?= $erp['requires_qr'] ? ' Stanowisko wchodzi do ERP przez kod QR — po powiązaniu ERP otwiera się po odbiciu wejścia telefonem.' : '' ?></small>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                    <?php if (isset($ceo)): ?>
                                    <?php /* [281] Profil CEO : kontrola (Zadania zespołu › Dziś), widzi wszystko, nic nie ustawia — tylko decyzje. */ ?>
                                    <div class="form-group row align-items-center">
                                        <div class="col-3"><label class="col-form-label" for="ceo_profile">Profil CEO</label></div>
                                        <div class="col-9">
                                            <input type="hidden" name="ceo_profile_sent" value="1">
                                            <label class="form-check-label"><input type="checkbox" class="form-check-input me-2" id="ceo_profile" name="ceo_profile" value="1" <?= $ceo ? 'checked' : '' ?>>
                                                Kontrola — widzi wszystkich i wszystko, bez ustawień (tylko decyzje : odblokuj, przypomnij)</label>
                                            <small class="text-muted d-block">Np. wspólnik. Bez blokad (QR, zadania obowiązkowe). Administrator ma ten profil pod awatarem.</small>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="row mt-4">
                                <div class="col-2"></div>
                                <div class="col-8">
                                    <button class="btn btn-primary">Zapisz</button>
                                    <a href="<?= ROOT ?>/users" class="btn btn-link">Powrót do listy</a>
                                    <?php if ((int) $row['id'] !== (int) user('id')): ?><a href="<?= ROOT ?>/users/<?= (int) $row['id'] ?>/delete" class="btn btn-danger float-end"><i class="bi bi-trash"></i> Usuń konto</a><?php endif; ?>
                                </div>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="row">
                            <div class="col-4"></div>
                            <div class="col-4">
                                <div class="alert alert-danger text-center">Użytkownik nie istnieje.</div>
                            </div>
                        </div>
                        <div class="row mt-4">
                            <div class="col-4"></div>
                            <div class="col-4 text-center">
                                <a href="<?= ROOT ?>/users" class="btn btn-primary">Lista użytkowników</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>

<?php $this->view("page_components/footer"); ?>