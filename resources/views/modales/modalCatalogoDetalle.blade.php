<div class="modal fade" id="detalleCatalogo" tabindex="-1" aria-labelledby="detalleCatalogoTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content modal-panel">
            <div class="modal-header">
                <div class="modulo-titulo">
                    <span class="modulo-icono"><i class="bi bi-eye" aria-hidden="true"></i></span>
                    <div>
                        <h2 id="detalleCatalogoTitulo">Detalle del catálogo</h2>
                        <p>Solo consulta. Para cambiar datos use Editar.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div id="detalleCatalogoEstadoCarga" class="organizacion-table-status" role="status" aria-live="polite" hidden>
                    <span class="organizacion-table-status__spinner spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <span>Cargando detalle…</span>
                </div>
                <div id="detalleCatalogoError" class="alert alert-danger mb-0" role="alert" hidden></div>
                <div id="detalleCatalogoContenido" hidden>
                    <div class="organizacion-detail-grid">
                        <article class="organizacion-detail-item" data-detail-field="id">
                            <span><i class="bi bi-hash" aria-hidden="true"></i>ID</span>
                            <strong id="detalleCatalogoId"></strong>
                        </article>
                        <article class="organizacion-detail-item" data-detail-field="nombre">
                            <span><i class="bi bi-tag" aria-hidden="true"></i>Nombre</span>
                            <strong id="detalleCatalogoNombre"></strong>
                        </article>
                        <article class="organizacion-detail-item" data-detail-field="marca" hidden>
                            <span><i class="bi bi-bookmark-star" aria-hidden="true"></i>Marca</span>
                            <strong id="detalleCatalogoMarca"></strong>
                        </article>
                        <article class="organizacion-detail-item" data-detail-field="descripcion" hidden>
                            <span><i class="bi bi-text-left" aria-hidden="true"></i>Descripción</span>
                            <p id="detalleCatalogoDescripcion" class="mb-0"></p>
                        </article>
                        <article class="organizacion-detail-item" data-detail-field="estado">
                            <span><i class="bi bi-check-circle" aria-hidden="true"></i>Estado</span>
                            <div><span id="detalleCatalogoEstado" class="badge rounded-pill badge-suave-verde"></span></div>
                        </article>
                        <article class="organizacion-detail-item" data-detail-field="relacionados">
                            <span><i class="bi bi-link-45deg" aria-hidden="true"></i>Registros relacionados</span>
                            <div class="d-flex align-items-baseline gap-2 flex-wrap">
                                <strong id="detalleCatalogoConteo" class="fs-3">0</strong>
                                <span id="detalleCatalogoConteoEtiqueta">Bienes asociados</span>
                            </div>
                        </article>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
