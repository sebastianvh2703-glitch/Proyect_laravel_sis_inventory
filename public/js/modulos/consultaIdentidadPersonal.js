(function (root, factory) {
    if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        root.crearFlujoConsultaIdentidad = factory();
    }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';

    function crearFlujoConsultaIdentidad({ solicitar, alCambiarEstado }) {
        let version = 0;
        let abierta = false;
        let pendiente = false;
        let solicitudActual = null;

        function invalidar() {
            version++;
            const anterior = solicitudActual;
            solicitudActual = null;
            pendiente = false;
            if (anterior && typeof anterior.abort === 'function') anterior.abort();
            alCambiarEstado({ tipo: 'invalidada' });
        }

        return {
            abrir() {
                abierta = true;
            },
            cerrar() {
                abierta = false;
                invalidar();
            },
            invalidar,
            estaPendiente() {
                return pendiente;
            },
            async consultar(datos) {
                if (!abierta || pendiente) return false;

                const versionSolicitud = ++version;
                pendiente = true;
                alCambiarEstado({ tipo: 'cargando' });

                try {
                    solicitudActual = solicitar(datos);
                    const respuesta = await solicitudActual;
                    if (versionSolicitud !== version || !abierta) return false;
                    alCambiarEstado({ tipo: 'respuesta', respuesta });
                    return respuesta;
                } catch (error) {
                    if (versionSolicitud !== version || !abierta) return false;
                    alCambiarEstado({ tipo: 'error', error });
                    return false;
                } finally {
                    if (versionSolicitud === version) {
                        pendiente = false;
                        solicitudActual = null;
                        alCambiarEstado({ tipo: 'finalizada' });
                    }
                }
            }
        };
    }

    crearFlujoConsultaIdentidad.aplicarSugerencia = function (sugerencia, identidadActual, confirmarReemplazo, aplicar) {
        if (!sugerencia
            || typeof sugerencia.nombre !== 'string'
            || typeof sugerencia.apellido !== 'string'
            || sugerencia.nombre.trim() === ''
            || sugerencia.apellido.trim() === '') {
            return false;
        }

        const nombre = sugerencia.nombre.trim();
        const apellido = sugerencia.apellido.trim();
        const nombreActual = String(identidadActual?.nombre ?? '').trim();
        const apellidoActual = String(identidadActual?.apellido ?? '').trim();
        const reemplazaDatos = (nombreActual !== '' && nombreActual !== nombre)
            || (apellidoActual !== '' && apellidoActual !== apellido);

        if (reemplazaDatos && !confirmarReemplazo({
            nombreActual,
            apellidoActual,
            nombreSugerido: nombre,
            apellidoSugerido: apellido,
        })) {
            return false;
        }

        aplicar({ nombre, apellido });
        return true;
    };

    return crearFlujoConsultaIdentidad;
});
