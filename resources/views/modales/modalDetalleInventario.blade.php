<div class="modal fade" id="detalleInventario" tabindex="-1" aria-labelledby="detalleInventarioLabel" aria-hidden="true" aria-busy="false">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content modal-panel modal-panel--gestion">
            <div class="modal-header detalle-inventario-header">
                <span class="detalle-inventario-header__icon" aria-hidden="true"><i class="bi bi-clipboard-data"></i></span>
                <div class="min-w-0">
                    <p class="modal-kicker">Inventarios</p>
                    <h5 class="modal-title" id="detalleInventarioLabel">Detalle de inventario</h5>
                    <p class="detalle-inventario-subtitle">Ficha institucional de consulta.</p>
                </div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>

            <div class="modal-body detalle-inventario-body">
                <div id="detalleInventarioCargando" class="detalle-inventario-loading" role="status" aria-live="polite">
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <span>Cargando el detalle del inventario...</span>
                </div>

                <div id="detalleInventarioError" class="alert alert-danger" role="alert" hidden>
                    <i class="bi bi-exclamation-circle me-2" aria-hidden="true"></i>
                    <span id="detalleInventarioErrorMensaje">No se pudieron cargar los datos del inventario.</span>
                </div>

                <div id="detalleInventarioContenido" class="detalle-inventario-content" hidden>
                    <div id="detalleInventarioContexto" class="alert alert-info d-flex align-items-center justify-content-between flex-wrap gap-2 mb-0" role="status" hidden>
                        <span><i class="bi bi-bell me-2" aria-hidden="true"></i>Abierto desde un aviso. Se muestra el inventario exacto.</span>
                        <button type="button" id="btnVolverListadoInventarios" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Volver al listado
                        </button>
                    </div>

                    <section class="detalle-inventario-hero" aria-label="Resumen del inventario">
                        <div class="detalle-inventario-hero__main">
                            <span class="detalle-inventario-label">Acta de inventario</span>
                            <h2 id="detalleInventarioTitulo" class="detalle-inventario-acta">—</h2>
                            <span id="detalleInventarioId" class="detalle-inventario-id">ID —</span>
                        </div>
                        <div class="detalle-inventario-hero__status">
                            <span class="detalle-inventario-label">Estado actual</span>
                            <div id="detalleInventarioEstado"></div>
                        </div>
                    </section>

                    <section class="detalle-inventario-section" aria-labelledby="detalleInventarioGeneralTitulo">
                        <div class="detalle-inventario-section__heading">
                            <span class="detalle-inventario-section__icon" aria-hidden="true"><i class="bi bi-info-circle"></i></span>
                            <h3 id="detalleInventarioGeneralTitulo">Información general</h3>
                        </div>
                        <div class="detalle-inventario-grid">
                            <article class="detalle-inventario-item">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-bank"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Tipo de inventario</span>
                                    <strong id="detalleInventarioTipo">—</strong>
                                </div>
                            </article>
                            <article class="detalle-inventario-item detalle-inventario-item--wide">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span id="detalleInventarioUnidadLabel" class="detalle-inventario-label">Unidad organizacional</span>
                                    <strong id="detalleInventarioPrograma">—</strong>
                                </div>
                            </article>
                            <article class="detalle-inventario-item">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-door-open"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Sala</span>
                                    <strong id="detalleInventarioSala">—</strong>
                                </div>
                            </article>
                            <article class="detalle-inventario-item">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-calendar-event"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Fecha de entrega</span>
                                    <strong id="detalleInventarioFechaEntrega">—</strong>
                                </div>
                            </article>
                            <article class="detalle-inventario-item">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-calendar-plus"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Fecha de registro</span>
                                    <strong id="detalleInventarioFechaCreacion">—</strong>
                                </div>
                            </article>
                            <article class="detalle-inventario-item">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-calendar-check"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Fecha de cierre</span>
                                    <strong id="detalleInventarioFechaCierre">—</strong>
                                </div>
                            </article>
                            <article class="detalle-inventario-item">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-calendar-x"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Fecha de anulación</span>
                                    <strong id="detalleInventarioFechaAnulacion">—</strong>
                                </div>
                            </article>
                        </div>
                    </section>

                    <section class="detalle-inventario-section" aria-labelledby="detalleInventarioResponsablesTitulo">
                        <div class="detalle-inventario-section__heading">
                            <span class="detalle-inventario-section__icon" aria-hidden="true"><i class="bi bi-people"></i></span>
                            <h3 id="detalleInventarioResponsablesTitulo">Responsables del inventario</h3>
                        </div>
                        <div class="detalle-inventario-grid detalle-inventario-grid--responsables">
                            <article class="detalle-inventario-item detalle-inventario-item--responsable-principal">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-person-badge"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Coordinador</span>
                                    <strong id="detalleInventarioCoordinador">—</strong>
                                </div>
                            </article>
                            <article class="detalle-inventario-item">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-person"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Asistente T1</span>
                                    <strong id="detalleInventarioAsistenteT1">—</strong>
                                </div>
                            </article>
                            <article class="detalle-inventario-item">
                                <span class="detalle-inventario-item__icon" aria-hidden="true"><i class="bi bi-person"></i></span>
                                <div class="detalle-inventario-item__content">
                                    <span class="detalle-inventario-label">Asistente T2</span>
                                    <strong id="detalleInventarioAsistenteT2">—</strong>
                                </div>
                            </article>
                        </div>
                    </section>

                    <section class="detalle-inventario-section detalle-inventario-observaciones" aria-labelledby="detalleInventarioObservacionTitulo">
                        <div class="detalle-inventario-section__heading">
                            <span class="detalle-inventario-section__icon" aria-hidden="true"><i class="bi bi-sticky"></i></span>
                            <h3 id="detalleInventarioObservacionTitulo">Observaciones</h3>
                        </div>
                        <p id="detalleInventarioObservacion" class="detalle-inventario-observacion">—</p>
                    </section>

                    <section class="detalle-inventario-section" aria-labelledby="detalleInventarioBienesTitulo">
                        <div class="detalle-inventario-section__heading">
                            <span class="detalle-inventario-section__icon" aria-hidden="true"><i class="bi bi-boxes"></i></span>
                            <h3 id="detalleInventarioBienesTitulo">Bienes incluidos</h3>
                            <span class="detalle-inventario-section__hint">Detalle registrado en el acta</span>
                        </div>
                        <div id="detalleInventarioBienesEstado" class="detalle-inventario-bienes-status" role="status" aria-live="polite">
                            <span class="spinner-border spinner-border-sm text-primary" aria-hidden="true"></span>
                            <span>Cargando bienes...</span>
                        </div>
                        <div id="detalleInventarioTablaPanel" class="detalle-inventario-table-panel" hidden>
                            <div class="detalle-inventario-table-toolbar">
                                <label class="visually-hidden" for="buscarBienesDetalle">Buscar bienes del inventario</label>
                                <div class="detalle-inventario-search">
                                    <i class="bi bi-search" aria-hidden="true"></i>
                                    <input id="buscarBienesDetalle" type="search" class="form-control" aria-controls="dtDetalleInventario" placeholder="Buscar bienes..." autocomplete="off">
                                    <button type="button" id="limpiarBusquedaBienesDetalle" class="detalle-inventario-search__clear" aria-label="Limpiar búsqueda de bienes" title="Limpiar búsqueda" disabled>
                                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="detalle-inventario-table-wrap tabla-estandar">
                                <table id="dtDetalleInventario" class="table tabla-estandar__tabla table-striped table-hover align-middle mb-0" aria-labelledby="detalleInventarioBienesTitulo">
                                    <thead>
                                        <tr>
                                            <th scope="col" class="inventario-detail-expand-heading control-columna" aria-label="Detalle"></th>
                                            <th scope="col" class="inventario-detail-id-cell text-center">ID</th>
                                            <th scope="col">Bien</th>
                                            <th scope="col">CBI</th>
                                            <th scope="col">Código patrimonial</th>
                                            <th scope="col">Tipo</th>
                                            <th scope="col">Marca / Modelo</th>
                                            <th scope="col">Estado</th>
                                            <th scope="col">N.º DRELM</th>
                                            <th scope="col">Serie / Medida</th>
                                            <th scope="col">Color</th>
                                            <th scope="col">Unidad</th>
                                            <th scope="col">Sala</th>
                                            <th scope="col">Grupo(s)</th>
                                            <th scope="col">Estado operativo</th>
                                            <th scope="col">Custodio</th>
                                            <th scope="col">Especificaciones</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>
