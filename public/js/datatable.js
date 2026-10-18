// ----------------------- Configuración Global de DataTables -----------------------

$.extend(true, $.fn.dataTable.defaults, {
    language: {
        decimal: ',',
        emptyTable: 'No hay datos disponibles en la tabla',
        info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
        infoEmpty: 'Mostrando 0 a 0 de 0 registros',
        infoFiltered: '(filtrado de _MAX_ registros en total)',
        infoPostFix: '',
        thousands: '.',
        lengthMenu: 'Mostrar _MENU_ registros',
        loadingRecords: 'Cargando...',
        processing: 'Procesando...',
        search: 'Buscar:',
        zeroRecords: 'No se encontraron resultados',
        paginate: {
            first: 'Primero',
            last: 'Último',
            next: 'Siguiente',
            previous: 'Anterior'
        },
        aria: {
            sortAscending: ': activar para ordenar la columna de manera ascendente',
            sortDescending: ': activar para ordenar la columna de manera descendente'
        }
    },
    pageLength: 10,
    lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, 'Todos']],
    responsive: true,
    autoWidth: false,
    searching: true,
    ordering: true,
    paging: true,
    info: true
});

/**
 * Configura un DataTable con opciones predeterminadas y exportación de datos.
 * @param {string} selector - ID o clase de la tabla.
 * @param {string} url - Ruta del controlador PHP.
 * @param {object} parametrosAccion - Objeto con la acción
 * @param {array} columnas - Definición de columnas
 * @param {boolean} esPopup - true para ocultar botones de exportación y achicar vista.
 */
function configurarDataTable(selector, url, parametrosAccion, columnas, esPopup = false) {
    let botonesConfig = esPopup ? [] : [
        {
            extend: "copy",
            text: '<i class="bi bi-copy p-2" style="font-size:14pt;font-weight:bolder"></i>',
            className: "btn btn-success btn-sm p-2",
            titleAttr: 'Copiar'
        },
        {
            extend: "excel",
            text: '<i class="bi bi-file-earmark-excel p-2" style="font-size:14pt;font-weight:bolder"></i>',
            className: "btn btn-danger btn-sm p-2",
            titleAttr: "Exportar Excel"
        },
        {
            extend: "csv",
            text: '<i class="bi bi-filetype-csv p-2" style="font-size:14pt;font-weight:bolder"></i>',
            className: "btn btn-primary btn-sm p-2",
            titleAttr: "Exportar CSV"
        },
        {
            extend: "pdf",
            text: '<i class="bi bi-file-earmark-pdf p-2" style="font-size:14pt;font-weight:bolder"></i>',
            className: "btn btn-info btn-sm p-2",
            titleAttr: "Exportar PDF"
        }
    ];

    destruirDataTable(selector);

    return $(selector).DataTable({
        ajax: {
            url: url,
            type: 'POST',
            data: parametrosAccion,
            dataSrc: '',
            error: function (xhr, error, thrown) {
                console.error("Error en DataTable:", xhr.responseText);
                notifi('Error de Conexión', 'No se pudieron cargar los datos de la tabla.', 'error');
            }
        },
        columns: columnas,
        // Estructura con Flexbox de Bootstrap y 'table-responsive'
        dom: esPopup
            ? "<'row mb-3'<'col-sm-12 text-center text-md-end'f>>" +
              "<'row'<'col-sm-12 table-responsive'tr>>" + 
              "<'row mt-3 align-items-center'<'col-sm-12 col-md-5 text-center text-md-start'i> <'col-sm-12 col-md-7 d-flex justify-content-center justify-content-md-end'p>>"
            : "<'row mb-2'<'col-sm-12 text-center text-md-start'l>>" + 
              "<'row mb-3 align-items-center'<'col-sm-12 col-md-6 text-center text-md-start mb-3 mb-md-0'B> <'col-sm-12 col-md-6 text-center text-md-end'f>>" +
              "<'row'<'col-sm-12 table-responsive'tr>>" + 
              "<'row mt-3 align-items-center'<'col-sm-12 col-md-5 text-center text-md-start'i> <'col-sm-12 col-md-7 d-flex justify-content-center justify-content-md-end'p>>",
        buttons: botonesConfig,
        lengthMenu: [[5, 10, 25, -1], [5, 10, 25, "Todos"]],
        pageLength: esPopup ? 5 : 10,
        paging: true,
        searching: true,
        ordering: false,
        info: true,
        autoWidth: false,
        responsive: false,
        destroy: true
    });
}

/**
 * Destruye y limpia un DataTable
 * @param {string} selector - El ID de la tabla
 */
function destruirDataTable(selector) {
    if ($.fn.DataTable.isDataTable(selector)) {
        $(selector).DataTable().clear().destroy();
    }

    $.fn.dataTable.tables({ api: true }).iterator('table', function (settings) {
        if ($(settings.nTable).attr('id') === selector.replace('#', '')) {
            this.destroy();
        }
    });
}