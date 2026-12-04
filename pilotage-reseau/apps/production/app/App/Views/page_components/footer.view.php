<?php if (ob_get_level() > 0) echo \App\Core\Twig\AppExtension::pageH1View((string) ob_get_clean()); ?>
<div id="snackbar" role="status" aria-live="polite"></div>
<footer>
    <div class="footer clearfix mb-0 text-muted">
        <div class="float-start">
            <p>L'Atelier By &middot; Production</p>
        </div>
    </div>
</footer>
</div>
</div>
</div>

<?php $this->view("page_components/app_notifications"); ?>

<script src="<?=ROOT?>/assets/vendors/perfect-scrollbar/perfect-scrollbar.min.js"></script>
<script src="<?=ROOT?>/assets/js/bootstrap.bundle.min.js"></script>
<script src="<?=ROOT?>/assets/vendors/choices.js/choices.min.js"></script>
<script src="<?=ROOT?>/assets/js/mazer.js"></script>
<script src="<?=ROOT?>/assets/vendors/sweetalert2/sweetalert2.all.min.js"></script>
<script type="module" src="<?=ROOT?>/assets/js/modules.js"></script>

<script>
    (function initChoicesGlobalObserver() {
        function init(root = document) {
            if (typeof Choices !== 'function') return;

            root.querySelectorAll('select.choices').forEach((el) => {
                if (el.dataset.choicesInited) return;

                new Choices(el, {
                    searchEnabled: true,
                    shouldSort: false,
                    itemSelectText: '',
                    searchResultLimit: 20,
                });

                el.dataset.choicesInited = '1';
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            init();

            const obs = new MutationObserver((mutations) => {
                for (const m of mutations) {
                    for (const node of m.addedNodes) {
                        if (!(node instanceof Element)) continue;

                        if (node.matches?.('select.choices')) init(node.parentNode || document);
                        if (node.querySelector?.('select.choices')) init(node);
                    }
                }
            });

            obs.observe(document.body, { childList: true, subtree: true });
        });

        window.initChoices = init; // opcjonalnie, gdybyś chciał ręcznie wywołać po ajaxie
    })();
</script>
</body>

</html>
