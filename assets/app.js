document.addEventListener('submit', function (event) {
    var form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (form.hasAttribute('data-status-form')) {
        var statusSelect = form.querySelector(
            'select[name="new_status"]'
        );

        if (statusSelect) {
            if (
                statusSelect.value === 'Abgeschlossen'
                && !window.confirm(
                    'Auftrag als abgeschlossen markieren und archivieren?'
                )
            ) {
                event.preventDefault();
                return;
            }

            if (
                statusSelect.value === 'Storniert'
                && !window.confirm('Auftrag wirklich stornieren?')
            ) {
                event.preventDefault();
                return;
            }
        }
    }

    var confirmation = form.getAttribute('data-confirm');

    if (confirmation && !window.confirm(confirmation)) {
        event.preventDefault();
    }
});
