<?php $this->view("page_components/header"); ?>

<div class="page-heading">
    <div class="page-title">
        <h3>Faktury</h3>
        <p class="text-subtitle text-muted">Faktury sprzedaży poza wysyłką : PDF i e-mail do klienta.</p>
    </div>
    <?php /* ERP wysyła do KSeF tylko faktury WDT (KsefWdtInvoiceXmlMapper) : tej faktury nie ma w KSeF. */ ?>
    <div class="alert alert-warning">Faktury z tej strony <strong>nie trafiają do KSeF</strong> : ERP wysyła tam tylko faktury WDT. Fakturę dla klienta w Polsce wystaw także w programie księgowym.</div>
    <section class="section">
        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2"><h4 class="card-title mb-0">Istniejące faktury</h4>
                    <button class="btn btn-primary" type="button" onclick="runClientPickerModal()"><i class="bi bi-plus-lg"></i> Nowa faktura</button></div>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-12">
                        <table class="table table-hover" data-at-table>
                            <thead><tr>
                            <th>Faktura</th>
                            <th>Klient</th>
                            <th>Data utworzenia</th>
                            <th><span class="visually-hidden">Akcje</span></th>
                            </tr></thead>
                            <tbody>
                            <?php if(!empty($existed_invoices)): ?>
                                <?php foreach($existed_invoices as $invoice): ?>
                                    <tr>
                                        <td><?=$invoice['doc_num']?></td>
                                        <td><?=$invoice['company']?></td>
                                        <td><?=$invoice['create_timestamp']?></td>
                                        <td class="d-flex gap-2"><button class="btn btn-sm btn-outline-primary" type="button" onclick="generateInvoice(<?=$invoice['id']?>)">PDF</button><a class="btn btn-sm btn-link" href="<?= ROOT ?>/communication/compose/invoice/<?= (int)$invoice['id'] ?>">E-mail</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="4" class="at-empty">Brak faktur — utwórz pierwszą przyciskiem « Nowa faktura ».</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<div class="modal fade" id="clientPickerModal" tabindex="-1" aria-labelledby="clientPickerModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="clientPickerModalLabel">Wybierz klienta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="clientSelect">Klient</label>
                <select class="form-select" id="clientSelect">
                    <option value="" selected disabled>Wybierz klienta</option>
                    <?php foreach ($clients as $client): ?>
                        <option value="<?= $client['id'] ?>"><?= $client['company'] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Anuluj</button>
                <button type="button" class="btn btn-primary" onclick="moveToCreator()">Utwórz fakturę</button>
            </div>
        </div>
    </div>
</div>

<?php $this->view("page_components/footer"); ?>

<script>

    function generateInvoice(id) {
        downloadPDF(`/ajax/invoice-documents/${id}/document`)
    }

    function runClientPickerModal(){
        const modal = document.getElementById('clientPickerModal');
        const bsModal = new bootstrap.Modal(modal);
        bsModal.show();
    }

    function moveToCreator() {
        const clientId = document.getElementById('clientSelect').value;
        if(clientId){
            window.location.href = `<?= ROOT ?>/clients/${clientId}/invoices/create`;
        }else{
            alert("Nie wybrano klienta");
        }
    }

</script>
