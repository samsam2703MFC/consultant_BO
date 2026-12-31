<?php $this->view('page_components/header'); ?>
<div class="page-heading"><div class="page-title"><h1>KSeF</h1><p class="text-subtitle text-muted">Konfiguracja wysyłki WDT oraz przeglądarki faktur zakupowych.</p></div>
<section class="section"><div class="alert alert-warning" id="ksef-token-warning"<?= empty($ksef['tokenWarning']) && empty($ksef['tokenDateMissing']) ? ' hidden' : '' ?>><?= htmlspecialchars((string) ($ksef['tokenWarning'] ?? 'Brak daty ważności tokenu : wpisz ją (Aplikacja Podatnika KSeF › Tokeny), a ERP ostrzeże 30 dni przed końcem.')) ?></div>
<div class="card"><div class="card-header"><h4 class="card-title mb-0">Dostęp do KSeF</h4></div><div class="card-body">
    <div class="alert alert-info">Token jest zapisywany w bazie w postaci zaszyfrowanej. Aby korzystać z przeglądarki faktur zakupowych, token musi mieć uprawnienie <code>InvoiceRead</code> (dla wysyłki: <code>InvoiceWrite</code>). Pozostaw pole tokenu puste, aby zachować aktualną wartość. Każde środowisko (test, produkcja) ma własny token.</div>
    <form id="ksef-settings-form" class="row g-3">
        <div class="col-md-4"><label class="form-label" for="ksef-environment">Środowisko</label><select class="form-select" id="ksef-environment"><option value="test" <?= ($ksef['environment'] ?? 'test') === 'test' ? 'selected' : '' ?>>TEST</option><option value="production" <?= ($ksef['environment'] ?? '') === 'production' ? 'selected' : '' ?>>PRODUKCJA</option></select></div>
        <div class="col-md-5"><label class="form-label" for="ksef-token">Token KSeF</label><input class="form-control" id="ksef-token" type="password" autocomplete="new-password" placeholder="<?= !empty($ksef['tokenConfigured']) ? 'Token jest zapisany — wpisz nowy tylko aby podmienić' : 'Wklej token KSeF' ?>"></div>
        <div class="col-md-3"><label class="form-label" for="ksef-token-expires">Token ważny do</label><input class="form-control" id="ksef-token-expires" type="date" value="<?= htmlspecialchars((string) ($ksef['tokenExpiresAt'] ?? '')) ?>"></div>
    <div class="col-12 d-flex gap-2"><button class="btn btn-primary" type="submit">Zapisz</button><button class="btn btn-outline-secondary" id="ksef-check" type="button">Sprawdź połączenie i token</button></div>
    </form>
    <hr><dl class="row mb-0"><dt class="col-sm-4">Token</dt><dd class="col-sm-8" id="ksef-token-status"><?= !empty($ksef['tokenConfigured']) ? 'skonfigurowany' : 'brak' ?></dd><dt class="col-sm-4">Ostatni test</dt><dd class="col-sm-8" id="ksef-last-check"><?= htmlspecialchars(trim(($ksef['lastConnectionCheckAt'] ? date('d.m.Y H:i', strtotime($ksef['lastConnectionCheckAt'])) . ' — ' : '') . ($ksef['lastConnectionCheckMessage'] ?? '')) ?: '—') ?></dd></dl>
</div></div></section>
<section class="section"><div class="card"><div class="card-header"><h4 class="card-title mb-0">Dziennik KSeF</h4></div><div class="card-body table-responsive">
    <table class="table table-hover align-middle mb-0"><thead><tr><th>Data</th><th>Faktura</th><th>Etap</th><th>Odpowiedź KSeF</th><th>Komunikat</th></tr></thead><tbody>
    <?php foreach ($events ?? [] as $event): ?><tr><td><?= htmlspecialchars((string)$event['created_at']) ?></td><td><?= htmlspecialchars((string)($event['doc_num'] ?: '—')) ?></td><td><?= htmlspecialchars((string)$event['stage']) ?></td><td><?php if (!empty($event['ksef_code'])): ?><span class="badge bg-light text-dark border border-secondary">KSeF <?= htmlspecialchars((string)$event['ksef_code']) ?></span><?php elseif (!empty($event['http_status']) && (int)$event['http_status'] >= 300): ?><span class="badge bg-light text-dark border border-secondary">HTTP <?= (int)$event['http_status'] ?></span><?php else: ?>—<?php endif; ?></td><td><?= nl2br(htmlspecialchars((string)$event['message'])) ?></td></tr><?php endforeach; ?>
    <?php if (empty($events)): ?><tr><td colspan="5" class="text-center text-muted">Brak wpisów.</td></tr><?php endif; ?>
    </tbody></table>
</div></div></section></div>
<?php $this->view('page_components/footer'); ?>
<script>
const ksefForm = document.getElementById('ksef-settings-form');
async function ksefRequest(url, payload = {}) { const response = await fetch('<?= ROOT ?>' + url, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','Accept':'application/json'}, body:JSON.stringify(payload)}); const data = await response.json(); if (data.settings) showKsefSettings(data.settings); if (!response.ok || !data.ok) throw new Error(data.message || 'Operacja KSeF nie powiodła się.'); return data; }
function showKsefSettings(s) {
    document.getElementById('ksef-token-status').textContent = s.tokenConfigured ? 'skonfigurowany' : 'brak';
    document.getElementById('ksef-token-expires').value = s.tokenExpiresAt || '';
    const at = s.lastConnectionCheckAt ? s.lastConnectionCheckAt.replace(/^(\d+)-(\d+)-(\d+) (\d+:\d+).*$/, '$3.$2.$1 $4 — ') : '';
    document.getElementById('ksef-last-check').textContent = (at + (s.lastConnectionCheckMessage || '')) || '—';
    const w = document.getElementById('ksef-token-warning');
    w.hidden = !s.tokenWarning && !s.tokenDateMissing;
    w.textContent = s.tokenWarning || 'Brak daty ważności tokenu : wpisz ją (Aplikacja Podatnika KSeF › Tokeny), a ERP ostrzeże 30 dni przed końcem.';
}
ksefForm.addEventListener('submit', async event => {
    event.preventDefault();
    const button = ksefForm.querySelector('[type="submit"]');
    if (button.disabled) return;
    button.disabled = true;
    try {
        const result = await ksefRequest('/ajax/settings/ksef', {environment: document.getElementById('ksef-environment').value, token: document.getElementById('ksef-token').value, tokenExpiresAt: document.getElementById('ksef-token-expires').value});
        document.getElementById('ksef-token').value = '';
        dateTyped = false;
        showSnack(true, result.message);
    } catch (error) { showSnack(false, error.message); } finally { button.disabled = false; }
});
// Nowy token = nowa data : data poprzedniego znika, chyba że ktoś już wpisał nową.
let dateTyped = false;
document.getElementById('ksef-token-expires').addEventListener('input', () => { dateTyped = true; });
document.getElementById('ksef-token').addEventListener('input', () => { if (!dateTyped) document.getElementById('ksef-token-expires').value = ''; });
document.getElementById('ksef-check').addEventListener('click', async event => {
    const button = event.currentTarget;
    button.disabled = true;
    try { showSnack(true, (await ksefRequest('/ajax/settings/ksef/check')).message); } catch (error) { showSnack(false, error.message); } finally { button.disabled = false; }
});
</script>
