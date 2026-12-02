<?php
$returnUrlCorreo = $returnUrlCorreo ?? '../mensajes.php';
?>
<style>
  .compose-section {
    padding: .95rem 1.5rem;
    border-bottom: 1px solid #e5e7eb;
    background: #ffffff;
  }
  .compose-section-label {
    font-size: .74rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .04em;
    color: #4b5563;
    margin-bottom: .5rem;
    display: flex;
    align-items: center;
    gap: .4rem;
  }
  .compose-section-label i {
    color: #706e6b;
  }
  #modalEnviarCorreo .form-control,
  #modalEnviarCorreo .form-select {
    border-color: #d1d5db;
    border-radius: 6px;
    font-size: .88rem;
    color: #181818;
  }
  #modalEnviarCorreo .form-control:focus,
  #modalEnviarCorreo .form-select:focus {
    border-color: #721896;
    box-shadow: 0 0 0 2px rgba(114, 24, 150, 0.12);
  }
  #modalEnviarCorreo .btn-plantilla {
    background: #fff;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    padding: 5px 14px;
    font-size: .8rem;
    font-weight: 600;
    cursor: pointer;
    color: #374151;
    transition: all .15s;
  }
  #modalEnviarCorreo .btn-plantilla:hover { border-color: #9ca3af; background: #f3f4f6; color: #111827; }
  #modalEnviarCorreo .btn-plantilla.active { background: #721896; color: #fff; border-color: #721896; }
  #modalEnviarCorreo .sf-correo-btn-sec {
    background: #ffffff;
    border: 1px solid #d1d5db;
    color: #374151;
    border-radius: 6px;
    font-weight: 600;
  }
  #modalEnviarCorreo .sf-correo-btn-sec:hover {
    background: #f3f4f6;
    border-color: #9ca3af;
    color: #111827;
  }
  #modalEnviarCorreo .ac-wrap { position: relative; }
  #ac_dropdown_msg {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: #fff;
    border: 1px solid #d1d5db;
    border-radius: .5rem;
    box-shadow: 0 8px 24px rgba(0, 0, 0, .1);
    z-index: 9999;
    max-height: 220px;
    overflow-y: auto;
    margin-top: 3px;
  }
  #ac_dropdown_msg .ac-item {
    padding: .55rem .9rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: .65rem;
    border-bottom: 1px solid #f1f5f9;
    transition: background .12s;
  }
  #ac_dropdown_msg .ac-item:last-child { border-bottom: none; }
  #ac_dropdown_msg .ac-item:hover, #ac_dropdown_msg .ac-item.focused { background: #f8fafc; }
  #ac_dropdown_msg .ac-avatar {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: #721896;
    color: #fff;
    font-size: .72rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  #ac_dropdown_msg .ac-name { font-size: .84rem; font-weight: 600; color: #181818; }
  #ac_dropdown_msg .ac-email { font-size: .74rem; color: #706e6b; }
</style>

<!-- ══ Modal Compartido: Redactar / Enviar Correo Institucional ══════════════ -->
<div class="modal fade" id="modalEnviarCorreo" tabindex="-1" aria-labelledby="modalEnviarCorreoLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
    <div class="modal-content border-0 shadow" style="border-radius:.55rem;overflow:hidden;">

      <!-- Cabecera formal alineada a Ficha Integral -->
      <div class="modal-header text-white align-items-center" style="background:#721896;padding:1rem 1.4rem;">
        <div class="d-flex align-items-center gap-2">
          <i class="bi bi-envelope-paper fs-5" id="modalEnviarCorreoIcon"></i>
          <div>
            <h5 class="modal-title mb-0 fw-semibold" id="modalEnviarCorreoLabel" style="line-height:1.2;">Redactar Correo</h5>
            <small class="d-block" style="opacity:.82;font-size:.75rem;">GESMujer — Comunicación con donantes</small>
          </div>
        </div>
        <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form action="acciones/enviar-correo.php" method="POST" enctype="multipart/form-data" id="formCorreo">
        <input type="hidden" name="return_url"  value="<?= htmlspecialchars($returnUrlCorreo) ?>">
        <input type="hidden" name="id_donante"  id="correo_id_donante" value="">
        <input type="hidden" name="id_mensaje"  id="correo_id_mensaje"  value="">
        <input type="hidden" name="destinatarios_json" id="correo_destinatarios_json" value="">

        <!-- ── VISTA 1: REDACTAR CORREO ── -->
        <div id="vista_redactar_correo">
          <div class="modal-body p-0" style="max-height:70vh;overflow-y:auto;">

            <!-- 1. Plantilla -->
            <div class="compose-section" style="background:#f8fafc;">
              <div class="compose-section-label"><i class="bi bi-layout-text-window-reverse"></i> Plantilla de Mensaje</div>
              <div class="d-flex gap-2 flex-wrap" id="plantilla_btns">
                <button type="button" class="btn-plantilla active" data-val="personalizado"  onclick="selPlantilla('personalizado')">Personalizado</button>
                <button type="button" class="btn-plantilla"        data-val="agradecimiento" onclick="selPlantilla('agradecimiento')">Agradecimiento</button>
                <button type="button" class="btn-plantilla"        data-val="cumpleanos"     onclick="selPlantilla('cumpleanos')">Cumpleaños</button>
              </div>
              <input type="hidden" id="plantillaSelect" value="personalizado">
            </div>

            <!-- 2. Destinatario(s) -->
            <div class="compose-section">
              <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <div class="compose-section-label mb-0">
                  <i class="bi bi-people"></i> Destinatario(s)
                  <span id="badge_dest_count" class="badge rounded-pill ms-1 d-none" style="background:#f3e8ff;color:#721896;font-size:.68rem;">0</span>
                </div>
                <div class="d-flex gap-1 flex-wrap">
                  <button type="button" class="btn sf-correo-btn-sec btn-sm py-1 px-2" style="font-size:.74rem;" onclick="abrirSelectorDonantes()" title="Abrir lista de donantes para seleccionar varios">
                    <i class="bi bi-ui-checks me-1"></i>Lista de donantes
                  </button>
                  <button type="button" id="btn_limpiar_dest" class="btn btn-outline-danger btn-sm py-1 px-2 d-none" style="font-size:.74rem;" onclick="limpiarDestinatarios()">
                    <i class="bi bi-x-circle me-1"></i>Limpiar
                  </button>
                </div>
              </div>

              <!-- Chips / resumen de destinatarios seleccionados -->
              <div id="destinatarios_chips" class="d-none flex-wrap gap-1 p-2 mb-2 rounded border" style="background:#f8fafc;border-color:#e5e7eb !important;max-height:110px;overflow-y:auto;"></div>

              <div class="row g-3" id="campos_donante_individual">
                <div class="col-md-6">
                  <label class="form-label small fw-semibold text-dark mb-1">Buscar o agregar donante <span class="text-danger" id="req_nombre">*</span></label>
                  <div class="ac-wrap" id="autocomplete_wrapper_msg">
                    <div class="input-group">
                      <span class="input-group-text bg-white border-end-0" style="border-color:#d1d5db;">
                        <i class="bi bi-search" style="color:#9ca3af;font-size:.85rem;"></i>
                      </span>
                      <input type="text" class="form-control border-start-0 ps-1" name="nombre" id="correo_nombre"
                             placeholder="Buscar por nombre, apellido o correo..."
                             oninput="acMsgInput(this.value)"
                             onkeydown="acMsgKeyDown(event)"
                             autocomplete="off" required>
                    </div>
                    <div id="ac_dropdown_msg"></div>
                  </div>
                  <small class="text-muted" style="font-size:.71rem;">Haz clic en un donante para agregarlo a la lista</small>
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold text-dark mb-1">Correo electrónico <span class="text-danger" id="req_email">*</span></label>
                  <div class="input-group">
                    <span class="input-group-text bg-white border-end-0" style="border-color:#d1d5db;">
                      <i class="bi bi-envelope" style="color:#9ca3af;font-size:.85rem;"></i>
                    </span>
                    <input type="email" class="form-control border-start-0 ps-1" name="email" id="correo_email"
                           placeholder="correo@ejemplo.com" required>
                    <button type="button" class="btn sf-correo-btn-sec btn-sm" onclick="agregarDestinatarioManual()" title="Agregar este correo a la lista">
                      <i class="bi bi-plus-lg"></i>
                    </button>
                  </div>
                  <small class="text-muted" style="font-size:.71rem;">Para correo externo, escribe nombre y correo y pulsa +</small>
                </div>
              </div>
            </div>

            <!-- 3. Asunto -->
            <div class="compose-section">
              <div class="compose-section-label"><i class="bi bi-chat-left-text"></i> Asunto</div>
              <input type="text" class="form-control" name="asunto" id="correo_asunto" required
                     placeholder="Escribe el asunto del correo...">
            </div>

            <!-- 4. Mensaje -->
            <div class="compose-section">
              <div class="compose-section-label"><i class="bi bi-file-text"></i> Cuerpo del Correo</div>
              <textarea class="form-control" name="mensaje" id="correo_mensaje" rows="3" required
                        placeholder="Escribe el texto breve que aparecerá en el correo..." style="resize:vertical;font-size:.88rem;min-height:76px;"></textarea>
            </div>

            <!-- 4b. Documento PDF Membretado (solo Personalizado) -->
            <div class="compose-section" id="bloque_documento_pdf">
              <div class="compose-section-label">
                <i class="bi bi-file-earmark-pdf"></i> Comunicado / Aviso / Invitación en PDF Membretado
                <span class="text-muted fw-normal text-lowercase" style="font-size:.68rem;">(opcional)</span>
              </div>
              <textarea class="form-control" name="documento_pdf_texto" id="correo_documento_pdf" rows="4"
                        placeholder="Si deseas adjuntar un comunicado, aviso o invitación oficial con el membrete de GESMujer en PDF, escríbelo aquí..."
                        style="resize:vertical;font-size:.88rem;min-height:90px;"></textarea>
              <div class="form-text" style="font-size:.71rem;">Si llenas este campo, se generará y adjuntará automáticamente un PDF con el membrete oficial de GESMujer.</div>
            </div>

            <!-- 5. Adjunto -->
            <div class="compose-section" style="border-bottom:none;">
              <div class="compose-section-label"><i class="bi bi-paperclip"></i> Archivo Adjunto <span class="text-muted fw-normal text-lowercase" style="font-size:.68rem;">(opcional)</span></div>
              <div style="border:1.5px dashed #d1d5db;border-radius:6px;padding:.75rem 1rem;background:#f8fafc;">
                <input type="file" name="adjunto" id="correo_adjunto" class="form-control form-control-sm"
                       accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp,.xls,.xlsx">
                <div class="form-text" style="font-size:.71rem;">PDF, Word, Imágenes o Excel — máx. 15 MB</div>
              </div>
            </div>

          </div>

          <div class="modal-footer justify-content-between flex-wrap gap-2" style="background:#f8fafc;border-top:1px solid #e5e7eb;">
            <div class="d-flex gap-2">
              <button type="button" class="btn sf-correo-btn-sec btn-sm px-3" data-bs-dismiss="modal">Cancelar</button>
              <button type="submit" name="accion" value="borrador" class="btn sf-correo-btn-sec btn-sm px-3">
                <i class="bi bi-file-earmark-text me-1"></i> Guardar Borrador
              </button>
            </div>
            <button type="submit" name="accion" value="enviar" class="btn btn-sm fw-semibold text-white px-3" style="background:#721896;border:1px solid #721896;border-radius:6px;">
              <i class="bi bi-send me-1"></i> Enviar Correo
            </button>
          </div>
        </div>

        <!-- ── VISTA 2: SELECTOR DE DONANTES (MISMA VENTANA, SIN DOBLE MODAL) ── -->
        <div id="vista_selector_donantes" class="d-none">
          <div class="p-3 border-bottom" style="background:#f8fafc;">
            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
              <div>
                <strong class="text-dark"><i class="bi bi-person-lines-fill me-1 text-secondary"></i> Todos los Donantes</strong>
                <small class="text-muted ms-2"><span id="sel_don_total_lbl">0 elementos</span> • <strong id="sel_don_count_lbl" style="color:#721896;">0 seleccionados</strong></small>
              </div>
              <div class="d-flex gap-1">
                <button type="button" class="btn sf-correo-btn-sec btn-sm py-0 px-2" style="font-size:.75rem;" onclick="toggleTodosSelectorDonantes(true)">
                  <i class="bi bi-check-all me-1"></i>Seleccionar todos
                </button>
                <button type="button" class="btn sf-correo-btn-sec btn-sm py-0 px-2" style="font-size:.75rem;" onclick="toggleTodosSelectorDonantes(false)">
                  Deseleccionar
                </button>
              </div>
            </div>
            <div class="input-group input-group-sm">
              <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
              <input type="text" class="form-control" id="sel_don_buscar" placeholder="Buscar por nombre o correo..." oninput="filtrarSelectorDonantes(this.value)" autocomplete="off">
            </div>
          </div>
          <div class="table-responsive" style="max-height:50vh;overflow-y:auto;">
            <table class="table table-hover align-middle mb-0" style="font-size:.87rem;">
              <thead class="table-light sticky-top">
                <tr>
                  <th style="width:45px;" class="text-center text-muted">#</th>
                  <th style="width:40px;" class="text-center">
                    <input class="form-check-input" type="checkbox" id="sel_don_chk_all" onchange="toggleTodosSelectorDonantes(this.checked)" title="Seleccionar todos los visibles">
                  </th>
                  <th>Nombre completo</th>
                  <th>Correo electrónico</th>
                </tr>
              </thead>
              <tbody id="sel_don_tbody">
                <tr><td colspan="4" class="text-center py-4 text-muted">Cargando donantes...</td></tr>
              </tbody>
            </table>
          </div>
          <div class="modal-footer justify-content-between" style="background:#f8fafc;border-top:1px solid #e5e7eb;">
            <button type="button" class="btn sf-correo-btn-sec btn-sm" onclick="cerrarSelectorDonantes()">
              <i class="bi bi-arrow-left me-1"></i>Volver al correo
            </button>
            <button type="button" class="btn btn-sm fw-semibold text-white px-3" style="background:#721896;border:1px solid #721896;border-radius:6px;" onclick="confirmarSelectorDonantes()">
              <i class="bi bi-check2-circle me-1"></i>Guardar seleccionados (<span id="sel_don_btn_count">0</span>)
            </button>
          </div>
        </div>

      </form>
    </div>
  </div>
</div>

<script>
  // ─── AUTOCOMPLETADO Y MÚLTIPLES DESTINATARIOS ─────────────────────────────
  let acMsgTimeout  = null;
  let acMsgFocusIdx = -1;
  let destinatariosSeleccionados = [];

  function escJsStr(s) { return String(s || '').replace(/\\/g, '\\\\').replace(/'/g, "\\'"); }
  function escHtmlAc(s) { return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }

  function agregarDestinatarioChip(id, nombre, email) {
    const emailLimpio = (email || '').trim();
    const nomLimpio   = (nombre || '').trim();
    if (!emailLimpio) {
      if (typeof Swal !== 'undefined') {
        Swal.fire({ icon: 'warning', title: 'Sin correo registrado', text: `${nomLimpio || 'Este donante'} no tiene un correo electrónico registrado.`, timer: 2200, showConfirmButton: false });
      }
      return false;
    }
    const yaExiste = destinatariosSeleccionados.some(d => d.email.toLowerCase() === emailLimpio.toLowerCase());
    if (!yaExiste) {
      destinatariosSeleccionados.push({ id_donante: id || '', nombre: nomLimpio || emailLimpio, email: emailLimpio });
      renderizarDestinatarios();
    }
    return true;
  }

  function quitarDestinatario(idx) {
    destinatariosSeleccionados.splice(idx, 1);
    renderizarDestinatarios();
  }

  function limpiarDestinatarios() {
    destinatariosSeleccionados = [];
    renderizarDestinatarios();
  }

  function renderizarDestinatarios() {
    const cont      = document.getElementById('destinatarios_chips');
    const hidden    = document.getElementById('correo_destinatarios_json');
    const badge     = document.getElementById('badge_dest_count');
    const btnLim    = document.getElementById('btn_limpiar_dest');
    const camposInd = document.getElementById('campos_donante_individual');
    const inpNom    = document.getElementById('correo_nombre');
    const inpEm     = document.getElementById('correo_email');
    const reqN      = document.getElementById('req_nombre');
    const reqE      = document.getElementById('req_email');

    if (!cont || !hidden) return;

    if (destinatariosSeleccionados.length === 0) {
      cont.classList.add('d-none');
      cont.classList.remove('d-flex');
      cont.innerHTML = '';
      hidden.value = '';
      if (badge) badge.classList.add('d-none');
      if (btnLim) btnLim.classList.add('d-none');
      if (camposInd) camposInd.classList.remove('d-none');
      if (inpNom) inpNom.required = true;
      if (inpEm)  inpEm.required  = true;
      if (reqN)   reqN.style.display = '';
      if (reqE)   reqE.style.display = '';
      return;
    }

    cont.classList.remove('d-none');
    cont.classList.add('d-flex');
    if (destinatariosSeleccionados.length > 4) {
      cont.innerHTML = `
        <div class="d-flex align-items-center justify-content-between w-100 px-1 py-1">
          <span class="small fw-semibold" style="color:#5b1378;">
            <i class="bi bi-people-fill me-1"></i> ${destinatariosSeleccionados.length} donantes seleccionados para este envío
          </span>
          <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none fw-semibold" style="color:#721896;font-size:.78rem;" onclick="abrirSelectorDonantes()">
            Ver / editar lista
          </button>
        </div>
      `;
    } else {
      cont.innerHTML = destinatariosSeleccionados.map((d, i) => `
        <span class="badge d-inline-flex align-items-center gap-1 py-1 px-2" style="background:#f3e8ff;color:#5b1378;border:1px solid #d8b4fe;font-size:.76rem;font-weight:600;">
          <span>${escHtmlAc(d.nombre)}</span>
          <span class="text-muted fw-normal" style="font-size:.7rem;">&lt;${escHtmlAc(d.email)}&gt;</span>
          <button type="button" class="btn-close ms-1" style="font-size:.55rem;" onclick="quitarDestinatario(${i})" aria-label="Quitar"></button>
        </span>
      `).join('');
    }

    if (camposInd) {
      camposInd.classList.toggle('d-none', destinatariosSeleccionados.length > 1);
    }

    hidden.value = JSON.stringify(destinatariosSeleccionados);
    if (badge) { badge.textContent = destinatariosSeleccionados.length; badge.classList.remove('d-none'); }
    if (btnLim) btnLim.classList.remove('d-none');
    if (inpNom) inpNom.required = false;
    if (inpEm)  inpEm.required  = false;
    if (reqN)   reqN.style.display = 'none';
    if (reqE)   reqE.style.display = 'none';
  }

  function agregarDestinatarioManual() {
    const nom = document.getElementById('correo_nombre').value.trim();
    const em  = document.getElementById('correo_email').value.trim();
    const id  = document.getElementById('correo_id_donante').value.trim();
    if (!em || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) {
      if (typeof Swal !== 'undefined') {
        Swal.fire({ icon: 'warning', title: 'Correo inválido', text: 'Escribe un correo electrónico válido para agregarlo.', timer: 2200, showConfirmButton: false });
      }
      return;
    }
    if (agregarDestinatarioChip(id, nom || em, em)) {
      document.getElementById('correo_nombre').value     = '';
      document.getElementById('correo_email').value      = '';
      document.getElementById('correo_id_donante').value = '';
    }
  }

  // ─── SELECTOR TIPO SALESFORCE (VISTA INTERNA) ─────────────────────────────
  let selDonCatalogo  = [];
  let selDonFiltrados = [];
  let selDonTemporal  = new Map();

  async function abrirSelectorDonantes() {
    selDonTemporal.clear();
    destinatariosSeleccionados.forEach(d => selDonTemporal.set(d.email.toLowerCase(), d));
    document.getElementById('sel_don_buscar').value = '';
    document.getElementById('vista_redactar_correo').classList.add('d-none');
    document.getElementById('vista_selector_donantes').classList.remove('d-none');

    try {
      if (!selDonCatalogo.length) {
        const data = await (await fetch('ajax/buscar_donante.php?all=1')).json();
        selDonCatalogo = Array.isArray(data) ? data : [];
      }
      selDonFiltrados = selDonCatalogo;
      renderizarSelectorDonantes();
    } catch (e) {
      document.getElementById('sel_don_tbody').innerHTML = '<tr><td colspan="4" class="text-center py-4 text-danger">No se pudo cargar la lista de donantes.</td></tr>';
    }
  }

  function cerrarSelectorDonantes() {
    document.getElementById('vista_selector_donantes')?.classList.add('d-none');
    document.getElementById('vista_redactar_correo')?.classList.remove('d-none');
  }

  function filtrarSelectorDonantes(q) {
    const term = (q || '').trim().toLowerCase();
    selDonFiltrados = !term
      ? selDonCatalogo
      : selDonCatalogo.filter(d =>
          (d.NombreCompleto || '').toLowerCase().includes(term) ||
          (d.Email || '').toLowerCase().includes(term)
        );
    renderizarSelectorDonantes();
  }

  function renderizarSelectorDonantes() {
    const tbody = document.getElementById('sel_don_tbody');
    document.getElementById('sel_don_total_lbl').textContent = `${selDonFiltrados.length} ${selDonFiltrados.length === 1 ? 'elemento' : 'elementos'}`;
    actualizarContadorSelector();

    if (!selDonFiltrados.length) {
      tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-muted">No se encontraron donantes con correo registrado.</td></tr>';
      document.getElementById('sel_don_chk_all').checked = false;
      return;
    }

    let todosVisiblesMarcados = true;
    tbody.innerHTML = selDonFiltrados.map((d, idx) => {
      const key = (d.Email || '').toLowerCase();
      const checked = selDonTemporal.has(key);
      if (!checked) todosVisiblesMarcados = false;
      return `
        <tr style="cursor:pointer;" onclick="toggleFilaSelector('${escJsStr(d.ID_Donante)}','${escJsStr(d.NombreCompleto)}','${escJsStr(d.Email)}', this)">
          <td class="text-center text-muted small">${idx + 1}</td>
          <td class="text-center" onclick="event.stopPropagation();">
            <input class="form-check-input sel-don-chk" type="checkbox" ${checked ? 'checked' : ''}
                   onchange="toggleItemSelector('${escJsStr(d.ID_Donante)}','${escJsStr(d.NombreCompleto)}','${escJsStr(d.Email)}', this.checked)">
          </td>
          <td class="fw-semibold" style="color:#5b1378;">${escHtmlAc(d.NombreCompleto)}</td>
          <td class="text-muted">${escHtmlAc(d.Email)}</td>
        </tr>
      `;
    }).join('');
    document.getElementById('sel_don_chk_all').checked = todosVisiblesMarcados;
  }

  function toggleFilaSelector(id, nombre, email, trEl) {
    const chk = trEl.querySelector('.sel-don-chk');
    if (!chk) return;
    chk.checked = !chk.checked;
    toggleItemSelector(id, nombre, email, chk.checked);
  }

  function toggleItemSelector(id, nombre, email, marcado) {
    const key = (email || '').trim().toLowerCase();
    if (!key) return;
    if (marcado) {
      selDonTemporal.set(key, { id_donante: id || '', nombre: nombre || email, email: email.trim() });
    } else {
      selDonTemporal.delete(key);
    }
    actualizarContadorSelector();
  }

  function toggleTodosSelectorDonantes(marcar) {
    selDonFiltrados.forEach(d => {
      const key = (d.Email || '').trim().toLowerCase();
      if (!key) return;
      if (marcar) {
        selDonTemporal.set(key, { id_donante: d.ID_Donante || '', nombre: d.NombreCompleto || d.Email, email: d.Email.trim() });
      } else {
        selDonTemporal.delete(key);
      }
    });
    renderizarSelectorDonantes();
  }

  function actualizarContadorSelector() {
    const n = selDonTemporal.size;
    document.getElementById('sel_don_count_lbl').textContent = `${n} ${n === 1 ? 'seleccionado' : 'seleccionados'}`;
    document.getElementById('sel_don_btn_count').textContent = n;
  }

  function confirmarSelectorDonantes() {
    destinatariosSeleccionados = Array.from(selDonTemporal.values());
    renderizarDestinatarios();
    cerrarSelectorDonantes();
  }

  // ─── AUTOCOMPLETE INDIVIDUAL ──────────────────────────────────────────────
  function acMsgInput(val) {
    clearTimeout(acMsgTimeout);
    const q = (val || '').trim();
    if (q.length < 1) { acMsgOcultar(); actualizarNombreEnMensaje(); return; }
    acMsgTimeout = setTimeout(() => acMsgBuscar(q), 180);
    actualizarNombreEnMensaje();
  }

  async function acMsgBuscar(q) {
    try {
      const data = await (await fetch('ajax/buscar_donante.php?q=' + encodeURIComponent(q))).json();
      if (!Array.isArray(data)) return;
      acMsgRenderizar(data);
    } catch(e) { acMsgOcultar(); }
  }

  function acMsgRenderizar(donantes) {
    const dd = document.getElementById('ac_dropdown_msg');
    if (!dd) return;
    if (!donantes.length) {
      dd.innerHTML = '<div class="ac-item"><span class="text-muted small">Sin resultados</span></div>';
      dd.style.display = 'block';
      return;
    }
    dd.innerHTML = donantes.slice(0, 8).map((d, i) => {
      const initials = ((d.NombreCompleto || '?').split(' ').map(p => p[0] || '').join('').substring(0, 2)).toUpperCase();
      return `<div class="ac-item" data-idx="${i}" onclick="acMsgSeleccionar('${escJsStr(d.NombreCompleto)}','${escJsStr(d.Email || '')}','${d.ID_Donante}')">
        <div class="ac-avatar">${initials}</div>
        <div><div class="ac-name">${escHtmlAc(d.NombreCompleto)}</div><div class="ac-email"><i class="bi bi-envelope me-1"></i>${escHtmlAc(d.Email || 'Sin correo')}</div></div>
      </div>`;
    }).join('');
    dd.style.display = 'block';
    acMsgFocusIdx = -1;
  }

  function acMsgSeleccionar(nombre, email, id) {
    if (agregarDestinatarioChip(id, nombre, email)) {
      document.getElementById('correo_nombre').value     = '';
      document.getElementById('correo_email').value      = '';
      document.getElementById('correo_id_donante').value = '';
    }
    acMsgOcultar();
    actualizarNombreEnMensaje();
  }

  function acMsgOcultar() {
    const dd = document.getElementById('ac_dropdown_msg');
    if (dd) { dd.style.display = 'none'; dd.innerHTML = ''; }
  }

  function acMsgKeyDown(e) {
    const dd = document.getElementById('ac_dropdown_msg');
    if (!dd) return;
    const items = dd.querySelectorAll('.ac-item');
    if (!items.length || dd.style.display === 'none') return;
    if (e.key === 'ArrowDown') { e.preventDefault(); acMsgFocusIdx = Math.min(acMsgFocusIdx + 1, items.length - 1); acMsgHighlight(items); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); acMsgFocusIdx = Math.max(acMsgFocusIdx - 1, 0); acMsgHighlight(items); }
    else if (e.key === 'Enter' && acMsgFocusIdx >= 0) { e.preventDefault(); items[acMsgFocusIdx].click(); }
    else if (e.key === 'Escape') { acMsgOcultar(); }
  }

  function acMsgHighlight(items) {
    items.forEach((el, i) => el.classList.toggle('focused', i === acMsgFocusIdx));
    if (acMsgFocusIdx >= 0) items[acMsgFocusIdx].scrollIntoView({block: 'nearest'});
  }

  document.addEventListener('click', e => {
    if (!document.getElementById('autocomplete_wrapper_msg')?.contains(e.target)) acMsgOcultar();
  });

  // ─── PLANTILLAS DE CORREO ─────────────────────────────────────────────────
  function selPlantilla(val) {
    document.getElementById('plantillaSelect').value = val;
    document.querySelectorAll('#modalEnviarCorreo .btn-plantilla').forEach(b => b.classList.toggle('active', b.dataset.val === val));
    cambiarPlantilla();
  }

  function actualizarNombreEnMensaje() {
    const nom = document.getElementById('correo_nombre').value.trim() || '[Nombre del Donante]';
    const txt = document.getElementById('correo_mensaje');
    if (!txt) return;
    const sel = document.getElementById('plantillaSelect').value;
    if (sel === 'cumpleanos' && txt.value.includes('en el GESMujer no solo celebramos')) {
      txt.value = txt.value.replace(/^[^\n,]+, en el GESMujer no solo celebramos/m, `${nom}, en el GESMujer no solo celebramos`);
    } else if (sel === 'agradecimiento' && txt.value.includes('Querido(a)')) {
      txt.value = txt.value.replace(/Querido\(a\) [^,\n]+,/g, `Querido(a) ${nom},`);
    }
  }

  function cambiarPlantilla() {
    const sel    = document.getElementById('plantillaSelect').value;
    const txt    = document.getElementById('correo_mensaje');
    const asunto = document.getElementById('correo_asunto');
    const bloquePdf = document.getElementById('bloque_documento_pdf');
    const txtPdf = document.getElementById('correo_documento_pdf');
    if (bloquePdf) bloquePdf.classList.toggle('d-none', sel !== 'personalizado');
    if (sel !== 'personalizado' && txtPdf) txtPdf.value = '';
    let nom = document.getElementById('correo_nombre').value.trim() || '[Nombre del Donante]';
    const meses = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    const hoy   = new Date();
    const fecha = `Oaxaca de Juárez, Oaxaca a ${hoy.getDate()} de ${meses[hoy.getMonth()]} de ${hoy.getFullYear()}`;

    if (sel === 'agradecimiento') {
      asunto.value = '¡Gracias por sumarte a transformar vidas en Oaxaca! - GESMujer';
      txt.value = `${fecha}\n\nQuerido(a) ${nom}, ¡gracias por sumarte a transformar vidas en Oaxaca!\n\n`+
        `A nombre de todas las personas que formamos parte del Grupo de Estudios sobre la Mujer Rosario Castellanos, GESMujer, quiero expresarte nuestro más sincero agradecimiento por tu generoso donativo.\n\n`+
        `Acciones como la tuya hacen posible que sigamos caminando junto a mujeres, jóvenes y niñas de diversas comunidades indígenas y rurales del estado de Oaxaca. Gracias a tu valioso respaldo, podemos fortalecer nuestras acciones de acompañamiento, formación, defensa de sus derechos e impulso a su autonomía, brindándoles herramientas para construir proyectos de vida con dignidad, justicia y libres de violencia.\n\n`+
        `En GESMujer estamos convencidas de que la transformación comunitaria se logra uniendo voluntades. Tu contribución no solo representa un apoyo económico indispensable, sino también un mensaje directo de esperanza y solidaridad para quienes más lo necesitan.\n\n`+
        `Nos comprometemos firmemente a administrar tu aportación con total transparencia y con la dedicación que nos ha caracterizado por más de cuatro décadas de trabajo en favor de las mujeres oaxaqueñas.\n\n`+
        `Te reiteramos nuestra gratitud y dejamos nuestras puertas abiertas para mantenerte informado sobre el impacto y los logros que tu donativo ayuda a construir día con día.\n\nCon aprecio y respeto,\n\nMaría del Rosario Martínez Miguel\nGrupo de Estudios sobre la Mujer Rosario Castellanos (GESMujer)`;
    } else if (sel === 'cumpleanos') {
      asunto.value = 'En GESMujer Te deseamos... ¡Feliz Cumpleaños!';
      txt.value = `¡Que tengas el mejor de los días!\n\n${nom}, en el GESMujer no solo celebramos tu cumpleaños, ¡También el tiempo de amistad y cariño! Gracias por ser parte de nuestra historia, tu apoyo siempre constante nos llena de alegría la vida. Deseamos con cariño que la sigas pasando... ¡Estupendo! Disfruta tu día en compañía de quienes más quieres, dedícate tiempo y déjate querer mucho.\n\nRecibe los mejores deseos y muchos abrazos con cariño.\n\n¡ Felicidades !\n\nAtentamente.\nGrupo de Estudios Sobre la Mujer "Rosario Castellanos" A.C.`;
    } else {
      asunto.value = 'Mensaje de la Familia GESMujer Oaxaca';
      txt.value = '';
    }
  }

  document.getElementById('modalEnviarCorreo')?.addEventListener('shown.bs.modal', () => {
    acMsgOcultar();
    cerrarSelectorDonantes();
  });
  document.getElementById('modalEnviarCorreo')?.addEventListener('hidden.bs.modal', () => {
    acMsgOcultar();
    cerrarSelectorDonantes();
  });
</script>
