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
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/dataTables.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/dataTables.bootstrap5.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('vendor/datatables/buttons.bootstrap5.min.js') }}"></script>
<script src="{{ asset('js/datatable.js') }}"></script>
<script src="{{ asset('vendor/jszip/jszip.min.js') }}"></script>
<script src="{{ asset('vendor/pdfmake/pdfmake.min.js') }}"></script>
<script src="{{ asset('vendor/pdfmake/vfs_fonts.js') }}"></script>
<script src="{{ asset('vendor/sweetalert2/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('vendor/notyf/notyf.min.js') }}"></script>
<script src="{{ asset('js/mensaje.js') }}"></script>
<script src="{{ asset('js/utilidades.js') }}"></script>
<script src="{{ asset('js/app.js') }}"></script>
