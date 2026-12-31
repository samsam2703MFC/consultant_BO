<?php // Okno « Uzupełnij » : braki BDO zapisanej wysyłki (public/assets/js/shipping/packaging-missing.js).
$categories = \App\Services\Shipping\ShipmentPackagingReportService::CATEGORY_LABELS; ?>
<div class="modal fade" id="packagingMissingModal" tabindex="-1" aria-labelledby="packagingMissingTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="packagingMissingTitle">Uzupełnij dane BDO wysyłki</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zamknij"></button></div>
        <div class="modal-body">
            <p class="text-muted small mb-2" id="packagingMissingShipment"></p>
            <p class="at-note">Jeśli recepturę albo dane surowca uzupełniono już w systemie, kliknij « Uzupełnij z bieżących danych ». Kompletne pozycje zostają bez zmian.</p>
            <div class="alert alert-danger py-2" id="packagingMissingError" role="alert" hidden></div>
            <div id="packagingMissingList"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Zamknij</button>
            <button type="button" class="btn btn-outline-primary" id="packagingMissingRecalculate">Uzupełnij z bieżących danych</button>
        </div>
    </div></div>
</div>
<template id="packagingMissingRow">
    <form class="border rounded p-3 mb-2" novalidate>
        <div class="d-flex justify-content-between gap-2 flex-wrap mb-2"><div><strong data-f="material"></strong><div class="small text-muted" data-f="product"></div></div><span class="badge bg-warning text-dark align-self-start" data-f="issue"></span></div>
        <div data-f="help" class="small" hidden></div>
        <div data-f="fields">
            <div class="row g-2">
                <div class="col-md-4"><label class="form-label w-100">Kategoria BDO<select class="form-select" name="bdo_material_category"><option value="">Wybierz</option><?php foreach ($categories as $value => $label): ?><option value="<?= $value ?>"><?= $label ?></option><?php endforeach; ?></select></label></div>
                <div class="col-md-4"><label class="form-label w-100">Rodzaj użycia<select class="form-select" name="packaging_usage_type"><option value="">Wybierz</option><option value="SINGLE_USE">Jednorazowe</option><option value="REUSABLE">Wielokrotnego użytku</option></select></label></div>
                <div class="col-md-4" data-f="weight"><label class="form-label w-100">Masa jednej sztuki [g]<input class="form-control" type="text" inputmode="decimal" name="packaging_unit_weight_g"></label></div>
            </div>
            <div class="form-check my-2"><label class="form-check-label"><input class="form-check-input" type="checkbox" name="update_material" checked> Zapisz te dane także w kartotece surowca</label></div>
            <button type="submit" class="btn btn-sm btn-primary">Zapisz dane BDO</button>
        </div>
    </form>
</template>
