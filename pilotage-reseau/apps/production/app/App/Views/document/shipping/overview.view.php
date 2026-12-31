<?php $this->view('page_components/header'); ?>
<?php
// Jedna lista wysyłek (dawniej : Wysyłki, Dokumenty transportowe, Archiwum WZ / CMR / WDT / różnic) : wszystkie dokumenty
// wysyłki w jednym wierszu, filtr « Dokument » (?type=) zamiast osobnych list.
$types = ['' => 'Wszystkie wysyłki', 'wz' => 'WZ', 'cmr' => 'CMR', 'wdt' => 'WDT', 'difference' => 'Z dokumentem różnic',
    'bdo-missing' => 'Bez ewidencji BDO', 'ppwr-missing' => 'Bez raportu PPWR', 'ksef-pending' => 'KSeF : nieprzyjęte'];
$type = isset($types[$docType ?? '']) ? (string) ($docType ?? '') : '';
// [458] Audit UX E-46 : statut KSeF en polonais avec une pastille (plus le code brut), dates jj.mm.aaaa.
$ksefLabels = ['accepted' => ['Przyjęta', 'bg-success'], 'processing' => ['W przetwarzaniu', 'bg-secondary'], 'pending' => ['W kolejce', 'bg-secondary'],
    'submitted' => ['W trakcie wysyłki', 'bg-secondary'], 'ready' => ['Nie wysłano', 'bg-warning'], 'uncertain' => ['Do sprawdzenia', 'bg-warning'],
    'rejected' => ['Odrzucona', 'bg-danger'], 'failed' => ['Błąd wysyłki', 'bg-danger'], 'error' => ['Błąd wysyłki', 'bg-danger']];
// Próba w środowisku testowym KSeF : oznaczona « TEST », dla prawdziwego KSeF faktura nie jest wysłana.
$ksefBadge = function (?string $st, bool $test) use ($ksefLabels): array {
    $b = $ksefLabels[$st ?? ''] ?? ($st === null || $st === '' ? ['Nie wysłano', 'bg-warning'] : [$st, 'bg-secondary']);
    return $test ? ['TEST : ' . $b[0], 'bg-secondary'] : $b;
};
$ksefEnv = $ksef['environment'] ?? 'test';
$ksefBusy = ['submitted', 'processing', 'uncertain'];
$upoNote = 'UPO niedostępne w ERP — pobierz je w Aplikacji Podatnika KSeF.';
$dmy = fn($d) => ($t = strtotime((string) $d)) ? date('d.m.Y', $t) : (string) $d;
// E-mail z WZ (klient spoza sieci, shipment_notice) : stan i « Wyślij e-mail WZ » (szkic albo brak wiadomości).
$mailLabels = \App\Services\Client\Order\ShipmentMailService::STATUS_LABELS;
$canMail = fn(array $r): bool => (int) $r['id_wdt'] && (int) $r['id_wz'] && empty($r['network_customer']) && in_array($r['shipment_mail_status'] ?? null, [null, '', 'draft'], true);
?>
<div class="page-heading"><div class="page-title"><h3>Wysyłki i dokumenty</h3><p class="text-subtitle text-muted">WZ, CMR, WDT, dokumenty różnic, ewidencja BDO, raport PPWR i KSeF każdej wysyłki — filtr « Dokument » pokazuje jeden rodzaj.</p></div>
<section class="section">
<?php if ($ksefEnv === 'test' && !empty($ksef['tokenConfigured'])): ?><div class="alert alert-warning">KSeF działa w środowisku <strong>testowym</strong> : wysłane stąd faktury nie trafiają do prawdziwego KSeF. Zmiana : <a href="<?= ROOT ?>/settings/ksef">Ustawienia › KSeF</a>.</div><?php endif; ?>
<?php if (!empty($ksef['tokenWarning'])): ?><div class="alert alert-warning"><?= htmlspecialchars($ksef['tokenWarning']) ?> <a href="<?= ROOT ?>/settings/ksef">Otwórz ustawienia KSeF</a></div><?php endif; ?>
<?php if (!empty($ksefShared)): ?><div class="alert alert-danger"><strong>Ten sam numer KSeF na kilku fakturach WDT.</strong> W KSeF jest tylko jedna z nich ; pozostałe miały ten sam numer dokumentu i nie zostały przyjęte. Sprawdź je w KSeF i zgłoś księgowości :
    <ul class="mb-0"><?php foreach ($ksefShared as $s): ?><li><?= htmlspecialchars($s['documents']) ?> — KSeF <?= htmlspecialchars($s['ksef_number']) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="card"><div class="card-body">
    <div class="row g-2 mb-3"><div class="col-md-3"><input class="form-control" id="filterCompany" placeholder="Filtruj po nazwie klienta"></div><div class="col-md-2"><input class="form-control" type="date" id="filterDate"></div>
        <div class="col-md-3"><select class="form-select" id="filterType" aria-label="Dokument"><?php foreach ($types as $value => $label): ?><option value="<?= $value ?>"<?= $value === $type ? ' selected' : '' ?>><?= htmlspecialchars($label) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100" type="button" onclick="clearFilters()">Wyczyść</button></div><div class="col-md-2"><button class="btn btn-outline-primary w-100" id="refresh-ksef-statuses" type="button" onclick="refreshKsefStatuses(true)"><i class="bi bi-arrow-clockwise"></i> Statusy KSeF</button></div></div>
    <div class="table-responsive"><table class="table table-hover align-middle" id="generatedDocsTable" data-at-table data-at-table-search="false"><thead><tr><th>Data</th><th>Klient</th><th class="text-end">Dokumenty</th><th>BDO</th><th>PPWR</th><th>KSeF</th></tr></thead><tbody>
    <?php foreach ($generated_docs ?? [] as $row):
        $status = $row['ksef_status'] ?? null;
        $test = $status !== null && ($row['ksef_environment'] ?? 'production') === 'test';
        $accepted = $status === 'accepted' && !$test;                      // w prawdziwym KSeF
        $locked = !$test && ($accepted || in_array($status, $ksefBusy, true));
        $current = $status !== null && ($row['ksef_environment'] ?? null) === $ksefEnv;
        $toSend = !$accepted && !($current && $status === 'accepted');     // inaczej niż w wybranym środowisku = jeszcze do wysłania
        $busy = in_array($status, $ksefBusy, true) && ($current || !$test);
        $from = \App\Services\Ksef\KsefWdtInvoiceXmlMapper::sendableFrom($row['wdt_invoiced_date'] ?? null);
        $upoMissing = $status === 'accepted' && empty($row['ksef_upo_available']) && (int) ($row['ksef_check_count'] ?? 0) >= \App\Repositories\Ksef\KsefSubmissionRepository::UPO_CHECKS;
        $tags = array_filter([(int) $row['id_wz'] ? 'wz' : null, (int) $row['id_cmr'] ? 'cmr' : null, (int) $row['id_wdt'] ? 'wdt' : null, (int) $row['id_diff'] ? 'difference' : null,
            empty($row['packaging_status']) ? 'bdo-missing' : null, empty($row['ppwr_evidence_basis']) ? 'ppwr-missing' : null, !$accepted && (int) $row['id_wdt'] ? 'ksef-pending' : null]); ?>
    <?php [$ksefText, $ksefClass] = $ksefBadge($status, $test); ?>
    <tr data-tags="<?= implode(' ', $tags) ?>" data-date="<?= htmlspecialchars(substr((string) $row['shipment_date'], 0, 10)) ?>"><td><?= htmlspecialchars($dmy($row['shipment_date'])) ?></td><td><?= htmlspecialchars($row['company']) ?><?php if (!empty($row['shipment_mail_status'])): ?><div class="small text-muted" data-shipment-mail="<?= (int)$row['id'] ?>">E-mail z WZ : <?= htmlspecialchars($mailLabels[$row['shipment_mail_status']] ?? $row['shipment_mail_status']) ?></div><?php endif; ?></td>
        <td class="text-end"><div class="at-actions"><button class="btn btn-sm btn-outline-primary" onclick="getGrouped(<?= (int)$row['id'] ?>)" type="button">WZ i dokumenty (PDF)</button><div class="at-more"><button type="button" class="at-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-label="Więcej akcji" title="Więcej akcji"><i class="bi bi-three-dots"></i></button><div class="at-more-menu" role="menu" hidden>
            <button type="button" role="menuitem" onclick="getCMR(<?= (int)$row['id_cmr'] ?>)"><i class="bi bi-truck"></i>CMR (PDF)</button>
            <?php if ((int)$row['id_wdt']): ?><button type="button" role="menuitem" onclick="getWDT(<?= (int)$row['id_wdt'] ?>)"><i class="bi bi-receipt"></i>WDT (PDF)</button>
            <a role="menuitem" href="<?= ROOT ?>/communication/compose/wdt/<?= (int)$row['id_wdt'] ?>"><i class="bi bi-envelope"></i>Przygotuj e-mail z WDT</a><?php endif; ?>
            <?php if ($canMail($row)): ?><button type="button" role="menuitem" onclick="sendShipmentMail(<?= (int)$row['id'] ?>, this)" title="E-mail z WZ w języku klienta, do kolejki wysyłki (raz na WDT)"><i class="bi bi-envelope-check"></i>Wyślij e-mail WZ</button><?php endif; ?>
            <?php if ((int)$row['id_diff'] !== 0): ?><button type="button" role="menuitem" onclick="getDiff(<?= (int)$row['id_diff'] ?>)"><i class="bi bi-arrow-left-right"></i>Różnice (PDF)</button>
            <button type="button" role="menuitem" onclick="rebuildShippingDifference(<?= (int)$row['id'] ?>, this)" title="Przelicza dokument różnic z opłaconych proform i WDT ; ręcznie wpisane powody zostają"><i class="bi bi-arrow-repeat"></i>Przelicz różnice</button><?php endif; ?>
            <?php if (!$accepted && (int)$row['id_wdt']): ?><a role="menuitem" href="<?= ROOT ?>/wdt-documents/<?= (int)$row['id_wdt'] ?>/products" data-ksef-edit-prices="<?= (int)$row['id'] ?>"<?= $locked ? ' hidden' : '' ?>><i class="bi bi-pencil"></i>Edytuj ceny WDT</a><?php endif; ?>
        </div></div></div></td>
        <td><?php if (!empty($row['packaging_status'])): ?><?php if (($row['packaging_status'] ?? null) === 'REQUIRES_DATA'): ?><div><span class="badge bg-warning text-dark mb-1">Braki: <?= (int)$row['packaging_issue_count'] ?></span></div><?php endif; ?><button class="btn btn-sm btn-outline-success" onclick="downloadPDF('/ajax/shipments/<?= (int)$row['id'] ?>/documents/packaging')" type="button">BDO (PDF)</button><?php else: ?><button class="btn btn-sm btn-outline-primary" onclick="createBdoEvidence(<?= (int)$row['id'] ?>)" type="button">Utwórz BDO</button><?php endif; ?></td>
        <td><button id="ppwr-action-<?= (int)$row['id'] ?>" class="btn btn-sm <?= empty($row['ppwr_evidence_basis']) ? 'btn-outline-primary' : 'btn-outline-primary' ?>" onclick="<?= empty($row['ppwr_evidence_basis']) ? 'createPpwrEvidence(' . (int)$row['id'] . ')' : 'downloadPpwr(' . (int)$row['id'] . ')' ?>" type="button"><?= empty($row['ppwr_evidence_basis']) ? 'Generuj PPWR' : 'PPWR (PDF)' ?></button><div id="ppwr-status-<?= (int)$row['id'] ?>" class="small <?= empty($row['ppwr_evidence_basis']) ? 'text-muted' : (($row['ppwr_evidence_basis'] === 'CURRENT_DATA_RECONSTRUCTION') ? 'text-warning' : 'text-success') ?>"><?= empty($row['ppwr_evidence_basis']) ? 'Brak raportu' : (($row['ppwr_evidence_basis'] === 'CURRENT_DATA_RECONSTRUCTION') ? 'Dane bieżące' : 'Snapshot wysyłki') ?></div></td>
        <td><?php if ((int)$row['id_wdt']): ?><?php if ($toSend && $from !== null): ?><div class="small text-muted mb-1">Wysyłka do KSeF od <?= htmlspecialchars($dmy($from)) ?></div><?php elseif ($toSend): ?><button class="btn btn-sm btn-outline-primary mb-1" data-ksef-send-button="<?= (int)$row['id'] ?>" onclick="sendToKsef(<?= (int)$row['id'] ?>)" type="button" <?= $busy ? 'disabled' : '' ?>><?= $current && in_array($status, ['failed', 'rejected'], true) ? 'Wyślij ponownie' : 'Wyślij KSeF' ?></button><br><?php endif; ?><span class="badge <?= $ksefClass ?>" data-ksef-status="<?= (int)$row['id'] ?>"><?= htmlspecialchars($ksefText) ?></span><div class="small mt-1 text-muted" data-ksef-number="<?= (int)$row['id'] ?>"><?= !empty($row['ksef_number']) ? htmlspecialchars($row['ksef_number']) : '' ?></div><div class="small <?= in_array($status, ['failed', 'rejected'], true) ? 'text-danger' : 'text-muted' ?>" style="max-width:320px" data-ksef-message="<?= (int)$row['id'] ?>"><?= htmlspecialchars($upoMissing ? $upoNote : (string) ($row['ksef_error_message'] ?? '')) ?></div><div data-ksef-upo="<?= (int)$row['id'] ?>"><?php if (!empty($row['ksef_upo_available'])): ?><a class="btn btn-sm btn-outline-secondary mt-1" href="<?= ROOT ?>/ajax/shipments/<?= (int)$row['id'] ?>/ksef/upo">Pobierz UPO</a><?php endif; ?></div><?php else: ?><span class="text-muted small">bez WDT</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><p class="at-empty" id="shipmentsEmpty"<?= empty($generated_docs) ? '' : ' hidden' ?>>Brak wysyłek dla tego filtra.</p></div></div></section></div>
<?php $this->view('page_components/footer'); ?>
<script>
const KSEF_LABELS = <?= json_encode(array_map(fn($v) => $v, $ksefLabels), JSON_UNESCAPED_UNICODE) ?>;
function getCMR(id) { downloadPDF('/ajax/cmr-documents/' + id + '/document'); } function getGrouped(id) { downloadPDF('/ajax/shipments/' + id + '/documents/grouped'); } function getWDT(id) { downloadPDF('/ajax/wdt-documents/' + id + '/document'); } function getDiff(id) { downloadPDF('/ajax/difference-documents/' + id + '/document'); }
const KSEF_ENV = <?= json_encode($ksefEnv) ?>, KSEF_BUSY = <?= json_encode($ksefBusy) ?>, KSEF_UPO_NOTE = <?= json_encode($upoNote, JSON_UNESCAPED_UNICODE) ?>;
function updateKsefStatus(shipmentId, submission) {
    const at = (name) => document.querySelector(`[data-ksef-${name}="${shipmentId}"]`), test = submission.environment === 'test', st = submission.status;
    const status = at('status'), number = at('number'), message = at('message'), send = at('send-button'), edit = at('edit-prices'), upo = at('upo');
    if (status) { const b = KSEF_LABELS[st] || [st || 'Nie wysłano', st ? 'bg-secondary' : 'bg-warning']; status.textContent = (test ? 'TEST : ' : '') + b[0]; status.className = 'badge ' + (test ? 'bg-secondary' : b[1]); }
    if (number) number.textContent = submission.ksef_number || '';
    if (message) { message.textContent = submission.upo_given_up ? KSEF_UPO_NOTE : (submission.message || ''); message.className = 'small ' + (['failed', 'rejected'].includes(st) ? 'text-danger' : 'text-muted'); }
    if (upo && submission.upo_available) upo.innerHTML = `<a class="btn btn-sm btn-outline-secondary mt-1" href="<?= ROOT ?>/ajax/shipments/${shipmentId}/ksef/upo">Pobierz UPO</a>`;
    if (edit) edit.hidden = !test && (st === 'accepted' || KSEF_BUSY.includes(st));
    if (send) { if (st === 'accepted') send.remove(); else { send.disabled = KSEF_BUSY.includes(st); send.textContent = ['failed', 'rejected'].includes(st) ? 'Wyślij ponownie' : 'Wyślij KSeF'; } }
}
function showKsefLoading() { if (typeof Swal !== 'undefined') Swal.fire({title:'Wysyłanie faktury do KSeF', text:'Trwa uwierzytelnianie i przekazywanie faktury. Nie zamykaj tego okna.', allowOutsideClick:false, allowEscapeKey:false, didOpen:()=>Swal.showLoading()}); }
async function confirmKsefSend() { const where = KSEF_ENV === 'production' ? 'Faktura trafi do prawdziwego KSeF : po przyjęciu nie można jej zmienić.' : 'Środowisko testowe : faktura nie trafi do prawdziwego KSeF.'; if (typeof Swal === 'undefined') return confirm('Wysłać tę fakturę WDT do KSeF ? ' + where); const result=await Swal.fire({title:'Wysłać fakturę do KSeF?', text:where, icon:'question', showCancelButton:true, confirmButtonText:'Wyślij do KSeF', cancelButtonText:'Anuluj', reverseButtons:true}); return result.isConfirmed; }
async function sendToKsef(id) {
    const button = document.querySelector(`[data-ksef-send-button="${id}"]`);
    if (!button || button.disabled) return;
    button.disabled = true;
    if (!await confirmKsefSend()) { button.disabled = false; return; }
    showKsefLoading();
    let submission = null;
    try {
        const r = await fetch('<?= ROOT ?>/ajax/shipments/' + id + '/ksef/send', {method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},credentials:'same-origin',body:'{}'});
        const d = await r.json().catch(() => ({message: 'Serwer nie odpowiedział — odśwież listę i sprawdź status, zanim wyślesz ponownie.'}));
        submission = d.submission || null;
        if (!r.ok || !d.ok) throw new Error(d.message || 'Nie udało się wysłać faktury do KSeF.');
        showSnack(true, d.message);
        window.setTimeout(() => refreshKsefStatuses(false), 5000);
    } catch (e) {
        showSnack(false, e instanceof TypeError ? 'Brak połączenia z serwerem — odśwież listę i sprawdź status, zanim wyślesz ponownie.' : e.message);
    } finally {
        button.disabled = false;
        if (submission) updateKsefStatus(id, submission);
        if (typeof Swal !== 'undefined') Swal.close();
    }
}
async function refreshKsefStatuses(showResult=false) { const button=document.getElementById('refresh-ksef-statuses'); if(button) button.disabled=true; try { const r=await fetch('<?= ROOT ?>/ajax/shipments/ksef/refresh-statuses',{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:'{}'}); const d=await r.json(); if(!r.ok||!d.ok) throw new Error(d.message); const x=d.result; (x.updates || []).forEach(item => updateKsefStatus(item.shipmentId,item.submission)); if(showResult) showSnack(!x.errors, `Sprawdzono: ${x.checked}; przyjęto: ${x.accepted}; odrzucono lub błąd: ${x.rejected}; oczekuje: ${x.pending}${x.uncertain ? '; do sprawdzenia: ' + x.uncertain : ''}${x.errors ? '; bez odpowiedzi KSeF: ' + x.errors : ''}.`); } catch(e) { if(showResult) showSnack(false,e.message); } finally { if(button) button.disabled=false; } }
function filterTable() { const company = filterCompany.value.toLowerCase(), date = filterDate.value, type = filterType.value; let shown = 0; document.querySelectorAll('#generatedDocsTable tbody tr').forEach(row => { const on = (!company || row.cells[1].textContent.toLowerCase().includes(company)) && (!date || row.dataset.date === date) && (!type || (row.dataset.tags || '').split(' ').includes(type)); row.style.display = on ? '' : 'none'; if (on) shown++; }); document.getElementById('shipmentsEmpty').hidden = shown > 0; }
function clearFilters() { filterCompany.value = ''; filterDate.value = ''; filterType.value = ''; filterTable(); }
filterCompany.addEventListener('input', filterTable); filterDate.addEventListener('input', filterTable); filterType.addEventListener('change', () => { const u = new URL(location.href); filterType.value ? u.searchParams.set('type', filterType.value) : u.searchParams.delete('type'); history.replaceState(null, '', u); filterTable(); });
if (filterType.value) filterTable();
async function rebuildShippingDifference(id, button) { if (button.disabled || !confirm('Przeliczyć dokument różnic tej wysyłki z bieżących proform i WDT ? Ręcznie wpisane powody zostają.')) return; button.disabled = true; try { const r = await fetch('<?= ROOT ?>/ajax/shipments/' + id + '/difference/rebuild', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: '{}'}); const d = await r.json().catch(() => ({})); if (!r.ok || !d.ok) throw new Error(d.message || 'Nie udało się przeliczyć dokumentu różnic.'); const s = d.data.summary; showSnack(true, d.message + ' (dodane ' + s.added + ', zostają ' + s.retained + ', usunięte ' + s.removed + ')'); } catch (e) { showSnack(false, e.message); } finally { button.disabled = false; } }
async function sendShipmentMail(id, button) { if (button.disabled || !confirm('Wysłać klientowi e-mail z WZ tej wysyłki (w jego języku) ? Wiadomość trafi do kolejki, wysyłka w ciągu kilku minut.')) return; button.disabled = true; try { const r = await fetch('<?= ROOT ?>/ajax/shipments/' + id + '/shipment-mail', {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'Accept': 'application/json'}, body: '{}'}); const d = await r.json().catch(() => ({})); if (!r.ok || !d.ok) throw new Error(d.message || 'Nie przygotowano e-maila z WZ.'); showSnack(true, d.message); button.remove(); const st = document.querySelector('[data-shipment-mail="' + id + '"]'); if (st) st.textContent = 'E-mail z WZ : w kolejce'; } catch (e) { showSnack(false, e.message); button.disabled = false; } }
function downloadPpwr(id) { downloadPDF('/ajax/shipments/' + id + '/documents/ppwr'); }
async function createPpwrEvidence(id) { if (!confirm('Dla dostawy bez historycznego snapshotu PPWR raport zostanie odtworzony z bieżącej receptury i profili PPWR. Czy kontynuować?')) return; const response = await fetch('<?= ROOT ?>/ajax/shipments/' + id + '/ppwr-evidence/current-data', {method:'POST',headers:{'Accept':'application/json'},credentials:'same-origin'}), payload = await response.json().catch(() => ({})); if (!response.ok) return alert(payload.message || 'Nie udało się przygotować raportu PPWR.'); const action=document.getElementById('ppwr-action-'+id), status=document.getElementById('ppwr-status-'+id), reconstructed=Boolean(payload.data?.reconstructed); action.className='btn btn-sm btn-outline-primary'; action.textContent='PPWR (PDF)'; action.onclick=()=>downloadPpwr(id); status.className='small '+(reconstructed?'text-warning':'text-success'); status.textContent=reconstructed?'Dane bieżące':'Snapshot wysyłki'; downloadPpwr(id); }
async function createBdoEvidence(id) { if (!confirm('Ewidencja BDO zostanie wyliczona z bieżącej receptury i danych opakowań. Czy kontynuować?')) return; const response=await fetch('<?= ROOT ?>/ajax/shipments/'+id+'/packaging-evidence/current-data',{method:'POST',headers:{'Accept':'application/json'},credentials:'same-origin'}), payload=await response.json().catch(()=>({})); if(!response.ok) return alert(payload.message||'Nie udało się utworzyć ewidencji BDO.'); location.reload(); }
document.addEventListener('DOMContentLoaded', () => refreshKsefStatuses(false));
</script>
