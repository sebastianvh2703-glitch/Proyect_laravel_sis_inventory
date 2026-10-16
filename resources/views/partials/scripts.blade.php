<script src="{{ asset('js/jquery-4.0.0.min.js') }}"></script>
<script>
    window.cerrarModalConFoco = function (modal) {
        const elementoActivo = document.activeElement;

        if (elementoActivo && typeof elementoActivo.blur === 'function') {
            elementoActivo.blur();
        }

        if (modal && typeof modal.hide === 'function') {
            modal.hide();
        }
    };

    $.ajaxSetup({
        beforeSend: function (xhr, settings) {
            const url = new URL(settings.url, window.location.href);

            if (url.origin === window.location.origin) {
                xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]').content);
            }
        }
    });
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.1.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.1.2/js/buttons.bootstrap5.min.js"></script>
<script src="{{ asset('js/datatable.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/jszip@3.10.1/dist/jszip.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/pdfmake@0.3.11/build/pdfmake.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/pdfmake@0.3.11/build/vfs_fonts.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/notyf@3/notyf.min.js"></script>
<script src="{{ asset('js/mensaje.js') }}"></script>
<script src="{{ asset('js/utilidades.js') }}"></script>
<script src="{{ asset('js/app.js') }}"></script>
