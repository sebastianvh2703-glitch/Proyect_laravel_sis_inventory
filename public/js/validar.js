// ===== UTILERÍAS DE VALIDACIÓN MODERNA Y MANEJO DE DOM =====

// ============ FILTROS (oninput) ============

function soloNumeros(input) {
    input.value = input.value.replace(/[^0-9]/g, '');
}

function soloDecimales(input) {
    input.value = input.value.replace(/[^0-9.]/g, '').replace(/(\..*?)\..*/g, '$1');
}

function soloLetras(input) {
    input.value = input.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s]/g, '');
}

function limitarLongitud(input, max) {
    if (input.value.length > max) input.value = input.value.slice(0, max);
}

function capPrimeraLetra(input) {
    let $input = $(input), valor = $input.val();
    if (valor && valor.length > 0) {
        let limpio = valor.trimStart();
        $input.val(limpio.charAt(0).toUpperCase() + limpio.slice(1));
    }
}

// ============ VALIDACIÓN Y ESTADOS VISUALES ============

function limpiarValidacionVisual(input) {
    $(input).removeClass('is-invalid is-valid');
}

function limpiarTodoVisual() {
    $('.is-invalid, .is-valid').removeClass('is-invalid is-valid');
}

function marcarInvalido($input) {
    $input.removeClass('is-valid').addClass('is-invalid');
}

function marcarValido($input) {
    $input.removeClass('is-invalid').addClass('is-valid');
}

/**
 * @param {object|string} input - Selector
 * @param {string} tipo - 'vacio', 'texto', 'dni', 'ruc', 'telefono', 'correo', 'opcional'
 * @returns {boolean} True si pasa la validación, False si falla
 */

function validarCampo(input, tipo) {
    let $input = $(input);
    let valor = $input.val() ? $input.val().trim() : '';

    // Manejo de campos vacíos obligatorios u opcionales
    if (valor === "") {
        if (tipo !== 'opcional') {
            marcarInvalido($input);
            $input.focus();
            return false;
        }
        return true;
    }
    if (tipo === 'select') {
        // Valida que no sea vacío
        if (valor === "" || valor === null || valor === "0") {
            marcarInvalido($input);
            $input.focus();
            return false;
        }
        marcarValido($input);
        return true;
    }

    // Diccionario de expresiones
    const expresiones = {
        vacio: /.+/,
        texto: /^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/,
        dni: /^[0-9]{8}$/,
        ruc: /^(10|20)\d{9}$/,
        ce: /^[a-zA-Z0-9]{9,12}$/,
        pasaporte: /^[a-zA-Z0-9]{6,15}$/,
        telefono: /^9[0-9]{8}$/,
        correo: /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,4}$/
    };


    let expresion = expresiones[tipo] || /.*/;
    let valido = expresion.test(valor);


    if (valido) {
        marcarValido($input);
    } else {
        marcarInvalido($input);
        $input.val('').focus();
    }

    return valido;
}

// ============ BLOQUE 3: CONTROL DE FLUJO Y FORMULARIOS ============

function saltarConEnter(e, inputSiguiente) {
    if (e.keyCode === 13) {
        e.preventDefault();
        $(inputSiguiente).focus();
    }
}

function controles(deshabilitar) {
    document.querySelectorAll("input:not([type='search']), select, textarea").forEach(el => {
        el.disabled = deshabilitar;
        if (el.tagName === "SELECT") el.selectedIndex = 0;
        else if (el.type === "radio" || el.type === "checkbox") el.checked = false;
        else el.value = "";
    });
    limpiarTodoVisual();
}

function Combo(selectActual, controlSiguiente) {
    let cad = $(selectActual).val();
    if (cad !== "" && cad !== null) {
        $(controlSiguiente).prop('disabled', false).first().focus();
    }
}

$(document).on('blur', '.cap-primera', function () {
    capPrimeraLetra(this);
});