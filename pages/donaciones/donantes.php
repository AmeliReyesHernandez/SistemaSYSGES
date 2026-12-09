<?php
require_once __DIR__ . '/seccion.php';
require_once __DIR__ . '/../../db/config.php';

// Parámetros de paginación y búsqueda
$registrosPorPagina = 10;
$pagina = isset($_GET['pagina']) && is_numeric($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
if ($pagina < 1) $pagina = 1;
$offset = ($pagina - 1) * $registrosPorPagina;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filtroEstatus = isset($_GET['estatus']) ? trim($_GET['estatus']) : '';

try {
    $whereConditions = [];
    $params = [];

    if ($search !== '') {
        $whereConditions[] = "(d.Nombre LIKE :s OR d.ApellidoPaterno LIKE :s OR d.ApellidoMaterno LIKE :s OR d.Email LIKE :s OR d.Telefono LIKE :s OR d.Ocupacion LIKE :s OR d.Ciudad LIKE :s OR d.RFC LIKE :s)";
        $params[':s'] = "%$search%";
    }

    if ($filtroEstatus !== '') {
        $whereConditions[] = "d.Estatus = :estatus";
        $params[':estatus'] = $filtroEstatus;
    }

    $whereSQL = !empty($whereConditions) ? " WHERE " . implode(" AND ", $whereConditions) : "";

    // Conteo total
    $stmtCount = $conn->prepare("SELECT COUNT(*) FROM donantes d" . $whereSQL);
    foreach ($params as $key => $val) {
        $stmtCount->bindValue($key, $val);
    }
    $stmtCount->execute();
    $totalRegistros = (int)$stmtCount->fetchColumn();
    $totalPaginas = ceil($totalRegistros / $registrosPorPagina);

    // Consulta con total aportado acumulado, estatus y última donación
    $sql = "
        SELECT d.ID_Donante, d.Nombre, d.ApellidoPaterno, d.ApellidoMaterno, d.Email, d.Telefono,
               d.FechaNacimiento, d.Ocupacion, d.Domicilio, d.Ciudad, d.Estado, d.RFC,
               COALESCE(d.Estatus, 'Activo') AS Estatus,
               COALESCE(SUM(dn.MontoDonacion), 0) AS TotalAportado,
               COUNT(dn.ID_Donativo) AS NumeroDonaciones,
               MAX(dn.FechaDonacion) AS UltimaDonacion
        FROM donantes d
        LEFT JOIN donativos dn ON d.ID_Donante = dn.ID_Donante
        $whereSQL
        GROUP BY d.ID_Donante
        ORDER BY d.ID_Donante DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $conn->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $registrosPorPagina, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $donantes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Lista de donantes para selector del modal
    $todosDonantesSelect = $conn->query("SELECT ID_Donante, Nombre, CONCAT(Nombre, ' ', ApellidoPaterno, ' ', COALESCE(ApellidoMaterno, '')) AS NombreCompleto, Email FROM donantes ORDER BY Nombre ASC")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $donantes = [];
    $todosDonantesSelect = [];
    $totalRegistros = 0;
    $totalPaginas = 1;
    $errorMsg = $e->getMessage();
}
?>
<!doctype html>
<html lang="es" data-bs-theme="auto">
  <head>
    <script src="../../assets/js/color-modes.js"></script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Directorio de Donantes | GESMujer</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@docsearch/css@3">
    <link href="../../assets/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../dashboard.css" rel="stylesheet">
    <link href="sf-views.css" rel="stylesheet">

    <style>
      .bi {
        vertical-align: -.125em;
        fill: currentColor;
      }
      main .card .bi, main .sf-header .bi, main .btn .bi, .modal .bi {
        width: auto;
        height: auto;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
      }
      .sf-header {
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        padding: 16px 24px;
        border-radius: 12px;
        margin-bottom: 20px;
      }
      .sf-nav-tabs {
        border-bottom: 2px solid #e2e8f0;
        margin-bottom: 20px;
      }
      .sf-nav-tabs .nav-link {
        color: #4a5568;
        font-weight: 600;
        border: none;
        padding: 10px 20px;
        border-bottom: 3px solid transparent;
      }
      .sf-nav-tabs .nav-link.active {
        color: #721896;
        border-bottom: 3px solid #721896;
        background: transparent;
      }
      .card-sf {
        border-radius: 12px;
        border: 1px solid #e9ecef;
        box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        background: #fff;
        margin-bottom: 20px;
      }
      .card-sf-header {
        background: #fafbfc;
        border-bottom: 1px solid #edf2f7;
        font-weight: 600;
        padding: 14px 20px;
        border-radius: 12px 12px 0 0;
      }
      .btn-purple {
        background: #721896;
        color: white;
        border: none;
      }
      .btn-purple:hover {
        background: #5b1378;
        color: white;
      }
      .btn-outline-purple {
        color: #721896;
        border-color: #721896;
      }
      .btn-outline-purple:hover {
        background: #721896;
        color: white;
      }
      .btn-plantilla {
        background: #fff;
        border: 1.5px solid #d1d5db;
        border-radius: 2rem;
        padding: 4px 14px;
        font-size: .8rem;
        font-weight: 600;
        cursor: pointer;
        color: #374151;
        transition: all .15s;
      }
      .btn-plantilla:hover { border-color: #721896; color: #721896; }
      .btn-plantilla.active { background: #721896; color: #fff; border-color: #721896; }
      .ac-item {
        padding: .55rem 1rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: .6rem;
        border-bottom: 1px solid #f3f4f6;
        transition: background .1s;
      }
      .ac-item:last-child { border-bottom: none; }
      .ac-item:hover, .ac-item.focused { background: #f3e8ff; }
      .ac-avatar {
        width: 30px; height: 30px;
        background: linear-gradient(135deg,#721896,#9b2ccc);
        border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-size: .72rem; font-weight: 800; color: #fff;
        flex-shrink: 0;
      }

      /* ── Panel Actividad estilo Salesforce en Ficha Integral ── */
      .sf-ficha-tabs { border-bottom: 2px solid #e5e7eb; margin-bottom: 1rem; }
      .sf-ficha-tabs .nav-link {
        color: #4b5563;
        font-weight: 600;
        font-size: .9rem;
        border: none;
        border-bottom: 3px solid transparent;
        padding: .55rem 1.1rem;
        background: transparent;
      }
      .sf-ficha-tabs .nav-link.active {
        color: #721896;
        border-bottom-color: #721896;
        background: transparent;
      }
      /* ── Estilo limpio Salesforce para Detalles y Aportaciones ── */
      .sf-kpi-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: .55rem;
        padding: .8rem 1rem;
        display: flex;
        align-items: center;
        gap: .75rem;
      }
      .sf-kpi-icon {
        width: 36px; height: 36px;
        border-radius: .45rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        flex-shrink: 0;
      }
      .sf-kpi-label {
        font-size: .7rem;
        text-transform: uppercase;
        letter-spacing: .03em;
        color: #706e6b;
        font-weight: 600;
        display: block;
      }
      .sf-kpi-val {
        font-size: 1.15rem;
        font-weight: 700;
        color: #181818;
        margin: 0;
        line-height: 1.25;
      }
      .sf-detail-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: .55rem;
        padding: .85rem 1rem;
      }
      .sf-field-item {
        padding-bottom: .45rem;
        border-bottom: 1px solid #f1f5f9;
        height: 100%;
      }
      .sf-field-label {
        font-size: .74rem;
        color: #706e6b;
        display: block;
        margin-bottom: 2px;
      }
      .sf-field-value {
        font-size: .85rem;
        color: #181818;
        font-weight: 600;
        word-break: break-word;
      }
      .sf-top-btn {
        border: 1px solid #d1d5db;
        background: #ffffff;
        color: #374151;
        font-size: .8rem;
        font-weight: 600;
        border-radius: .45rem;
        padding: 5px 12px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        text-decoration: none;
        transition: all .15s;
      }
      .sf-top-btn:hover { background: #f3f4f6; color: #111827; border-color: #9ca3af; }
      .sf-top-btn-primary {
        background: #721896;
        border-color: #721896;
        color: #ffffff;
      }
      .sf-top-btn-primary:hover { background: #5c1379; border-color: #5c1379; color: #ffffff; }
      .sf-act-quick-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border: 1px solid #d1d5db;
        background: #fff;
        border-radius: .45rem;
        padding: 5px 12px;
        font-size: .8rem;
        font-weight: 600;
        color: #374151;
        transition: all .15s;
      }
      .sf-act-quick-btn:hover { background: #f9fafb; border-color: #9ca3af; }
      .sf-act-icon-box {
        width: 24px; height: 24px;
        border-radius: .3rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: .8rem;
      }
      .sf-act-section-hdr {
        background: #f3f4f6;
        border-radius: .4rem;
        padding: .45rem .8rem;
        font-size: .84rem;
        font-weight: 700;
        color: #1f2937;
        cursor: pointer;
        display: flex;
        justify-content: space-between;
        align-items: center;
      }
      .sf-timeline-wrap {
        position: relative;
        padding-left: 26px;
        margin-top: .6rem;
      }
      .sf-timeline-wrap::before {
        content: "";
        position: absolute;
        left: 11px;
        top: 6px;
        bottom: 6px;
        width: 2px;
        background: #e5e7eb;
      }
      .sf-timeline-item {
        position: relative;
        padding: .5rem .75rem;
        border-radius: .45rem;
        border: 1px solid #f0eef5;
        background: #fff;
        margin-bottom: .55rem;
        transition: box-shadow .12s;
      }
      .sf-timeline-item:hover { box-shadow: 0 2px 8px rgba(0,0,0,.05); }
      .sf-timeline-dot {
        position: absolute;
        left: -26px;
        top: .65rem;
        width: 22px;
        height: 22px;
        border-radius: .35rem;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: .72rem;
        z-index: 1;
      }
      .ac-name  { font-weight: 600; font-size: .85rem; color: #111827; }
      .ac-email { font-size: .75rem; color: #6b7280; }
    </style>
  </head>
  <body>

    <!-- Menú superior -->
    <?php require_once __DIR__ . '/header.php'; ?>

    <!-- Menú lateral -->
    <?php require_once __DIR__ . '/footer.php'; ?>

    <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">

      <!-- Encabezado Salesforce Header -->
      <div class="sf-header shadow-sm">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
          <div>
            <h2 class="h3 fw-bold mb-0 text-dark">Directorio de Donantes</h2>
            <p class="text-muted small mb-0">Gestión y consulta de personas e instituciones donantes</p>
          </div>
          
          <div class="d-flex flex-wrap gap-2">
            <a href="donante-nuevo.php" class="btn btn-purple btn-sm px-3 py-2 fw-semibold shadow-sm">
              <i class="bi bi-person-plus-fill me-1"></i> + Nuevo Donante
            </a>
            <a href="donativo-nuevo.php" class="btn btn-outline-purple btn-sm px-3 py-2 fw-semibold">
              <i class="bi bi-cash-stack me-1"></i> Registrar Donativo
            </a>
          </div>
        </div>
      </div>

      <!-- Barra de pestañas -->
      <ul class="nav sf-nav-tabs">
        <li class="nav-item">
          <a class="nav-link" href="index.php"><i class="bi bi-grid-1x2-fill me-1"></i> Inicio</a>
        </li>
        <li class="nav-item">
          <a class="nav-link active" href="donantes.php"><i class="bi bi-people-fill me-1"></i> Directorio de Donantes</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="donativos.php"><i class="bi bi-coin me-1"></i> Historial de Donativos</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="mensajes.php"><i class="bi bi-envelope-paper-fill me-1"></i> Historial de Mensajes</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="historial-cambios.php"><i class="bi bi-clock-history me-1"></i> Historial de Cambios</a>
        </li>
      </ul>

      <!-- Filtro y buscador (búsqueda en tiempo real) -->
      <div class="card-sf p-3 mb-4">
        <div class="row g-2 align-items-center">
          <div class="col-md-7 col-sm-7">
            <div class="input-group">
              <span class="input-group-text bg-white"><i class="bi bi-search text-purple"></i></span>
              <input type="text" class="form-control" id="liveSearch"
                     placeholder="Buscar por nombre, email, teléfono o RFC..."
                     value="<?= htmlspecialchars($search) ?>"
                     autocomplete="off">
              <span class="input-group-text bg-white border-start-0" id="searchSpinner" style="display:none!important;">
                <span class="spinner-border spinner-border-sm text-purple" role="status"></span>
              </span>
              <button class="btn btn-outline-secondary" id="btnLimpiar" title="Limpiar búsqueda" style="display:none;" onclick="limpiarBusqueda()">
                <i class="bi bi-x-lg"></i>
              </button>
            </div>
          </div>
          <div class="col-md-5 col-sm-5">
            <select class="form-select" id="filtroEstatus" onchange="buscarDonantes()">
              <option value="">Todos los Estados (Activos / Inactivos)</option>
              <option value="Activo" <?= ($filtroEstatus === 'Activo') ? 'selected' : '' ?>>Activos</option>
              <option value="Inactivo" <?= ($filtroEstatus === 'Inactivo') ? 'selected' : '' ?>>Inactivos</option>
            </select>
          </div>
        </div>
        <div class="mt-2" id="searchHint" style="display:none;">
          <small class="text-muted"><i class="bi bi-info-circle me-1"></i>Mostrando resultados para: <strong id="searchHintText"></strong></small>
        </div>
      </div>

      <!-- Tabla de Donantes (renderizada por JS o PHP en carga inicial) -->
      <div class="card-sf" id="tablaCard">
        <div class="card-sf-header d-flex justify-content-between align-items-center">
          <span><i class="bi bi-person-lines-fill me-2 text-primary"></i> Directorio de Donantes (<span id="contadorTotal"><?= $totalRegistros ?></span>)</span>
          <span class="badge bg-light text-dark border" id="paginaLabel">Página <?= $pagina ?> de <?= max(1, $totalPaginas) ?></span>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-hover tabla-con-id align-middle mb-0" id="tablaDonantes">
              <thead class="table-light small text-uppercase">
                <tr>
                  <th style="width: 50px;">ID</th>
                  <th>Donante / Ocupación</th>
                  <th>Contacto</th>
                  <th class="text-center">Estado</th>
                  <th class="text-end">Total Donado</th>
                  <th class="text-center" style="width: 130px;">Acciones</th>
                </tr>
              </thead>
              <tbody id="tbodyDonantes">
                <?php if (empty($donantes)): ?>
                  <tr>
                    <td colspan="6" class="text-center py-5 text-muted">
                      <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary opacity-50"></i>
                      No se encontraron donantes con los filtros seleccionados.
                    </td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($donantes as $d): ?>
                    <?php $esActivo = (($d['Estatus'] ?? 'Activo') === 'Activo'); ?>
                    <tr>
                      <td class="text-muted fw-semibold">#<?= $d['ID_Donante'] ?></td>
                      <td>
                        <div class="fw-semibold text-dark" style="font-size:.95rem;">
                          <a href="javascript:void(0)" onclick="verFichaDonante(<?= $d['ID_Donante'] ?>)" class="text-dark text-decoration-none hover-purple">
                            <?= htmlspecialchars($d['Nombre'] . ' ' . $d['ApellidoPaterno'] . ' ' . $d['ApellidoMaterno']) ?>
                          </a>
                        </div>
                        <?php if (!empty($d['Ocupacion'])): ?>
                          <span style="font-size:.85rem;color:#475569;"><i class="bi bi-briefcase me-1"></i><?= htmlspecialchars($d['Ocupacion']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($d['RFC'])): ?>
                          <span class="badge bg-light text-secondary border ms-1" style="font-size:0.78rem;">RFC: <?= htmlspecialchars($d['RFC']) ?></span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if ($d['Email']): ?>
                          <div>
                            <a href="mailto:<?= htmlspecialchars($d['Email']) ?>" class="text-decoration-none" style="font-size:.88rem;color:#475569;">
                              <i class="bi bi-envelope me-1"></i><?= htmlspecialchars($d['Email']) ?>
                            </a>
                          </div>
                        <?php endif; ?>
                        <?php if ($d['Telefono']): ?>
                          <span style="font-size:.86rem;color:#475569;"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($d['Telefono']) ?></span>
                        <?php endif; ?>
                      </td>
                      <td class="text-center">
                        <?php if ($esActivo): ?>
                          <span class="badge bg-success-subtle text-success px-2 py-1" style="cursor:pointer;" onclick="cambiarEstatus(<?= $d['ID_Donante'] ?>, 'Inactivo')" title="Clic para marcar como Inactivo">
                            <i class="bi bi-check-circle-fill me-1"></i>Activo
                          </span>
                        <?php else: ?>
                          <span class="badge bg-secondary-subtle text-secondary px-2 py-1" style="cursor:pointer;" onclick="cambiarEstatus(<?= $d['ID_Donante'] ?>, 'Activo')" title="Clic para Reactivar">
                            <i class="bi bi-pause-circle-fill me-1"></i>Inactivo
                          </span>
                        <?php endif; ?>
                      </td>
                      <td class="text-end">
                        <span class="fw-bold text-success">$<?= number_format((float)$d['TotalAportado'], 2) ?></span>
                      </td>
                      <td class="text-center">
                        <div class="btn-group btn-group-sm" role="group">
                          <button type="button" class="btn btn-outline-purple" title="Ver Ficha del Donante" onclick="verFichaDonante(<?= $d['ID_Donante'] ?>)">
                            <i class="bi bi-eye-fill"></i>
                          </button>
                          <a href="donativo-nuevo.php?id_donante=<?= $d['ID_Donante'] ?>" class="btn btn-outline-success" title="Registrar Aportación">
                            <i class="bi bi-plus-circle-fill"></i>
                          </a>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
        <!-- Paginación dinámica -->
        <div id="paginacionContainer">
        <?php if ($totalPaginas > 1): ?>
          <div class="card-footer bg-white border-top d-flex justify-content-between align-items-center py-3">
            <small class="text-muted" id="paginaInfo">Mostrando <?= $offset + 1 ?> a <?= min($offset + $registrosPorPagina, $totalRegistros) ?> de <?= $totalRegistros ?></small>
            <nav><ul class="pagination pagination-sm mb-0" id="paginacionLinks">
              <li class="page-item <?= ($pagina <= 1) ? 'disabled' : '' ?>">
                <a class="page-link" href="#" onclick="irPagina(<?= $pagina - 1 ?>); return false;">Anterior</a>
              </li>
              <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
                <li class="page-item <?= ($i === $pagina) ? 'active' : '' ?>">
                  <a class="page-link" href="#" onclick="irPagina(<?= $i ?>); return false;"><?= $i ?></a>
                </li>
              <?php endfor; ?>
              <li class="page-item <?= ($pagina >= $totalPaginas) ? 'disabled' : '' ?>">
                <a class="page-link" href="#" onclick="irPagina(<?= $pagina + 1 ?>); return false;">Siguiente</a>
              </li>
            </ul></nav>
          </div>
        <?php endif; ?>
        </div>
      </div>

    </main>
  </div>
</div>

    <!-- Modal: Ficha del Donante e Historial de Donaciones -->
    <div class="modal fade" id="modalFichaDonante" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-fullscreen-lg-down" style="max-width: 95vw; width: 1420px;">
        <div class="modal-content border-0 shadow">
          <div class="modal-header text-white" style="background:#721896;">
            <h5 class="modal-title" id="fd_titulo"><i class="bi bi-person-vcard-fill me-2"></i> Ficha Integral del Donante</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body p-4" id="fd_cargando" style="text-align: center; padding: 40px;">
            <div class="spinner-border text-purple" role="status"></div>
            <p class="text-muted mt-2">Cargando información y donaciones del donante...</p>
          </div>
          <div class="modal-body p-4 d-none" id="fd_contenido">
            
            <!-- Encabezado de la Ficha -->
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 pb-3 mb-3 border-bottom">
              <div class="d-flex align-items-center gap-3">
                <div class="rounded-circle text-white d-flex align-items-center justify-content-center fw-bold fs-3" style="width: 58px; height: 58px; background: #8e3ec0;" id="fd_avatar">
                  D
                </div>
                <div>
                  <h4 class="fw-bold mb-0 text-dark" id="fd_nombre">Nombre Donante</h4>
                  <div class="d-flex align-items-center gap-2 mt-1">
                    <span id="fd_badge_estatus"></span>
                    <span class="text-muted small" id="fd_rfc"></span>
                  </div>
                </div>
              </div>
              <div class="d-flex gap-2 flex-wrap">
                <a href="#" class="sf-top-btn" id="fd_btn_editar_link_top" title="Editar información personal y fiscal del donante">
                  <i class="bi bi-pencil-square text-muted"></i> Editar Donante
                </a>
                <a href="#" class="sf-top-btn sf-top-btn-primary" id="fd_btn_donar">
                  <i class="bi bi-plus-circle"></i> Nueva Aportación
                </a>
                <button type="button" class="sf-top-btn" id="fd_btn_correo">
                  <i class="bi bi-envelope text-muted"></i> Redactar Correo
                </button>
                <button type="button" class="sf-top-btn" id="fd_btn_toggle_estatus" onclick="toggleEstatusModal()">
                  <i class="bi bi-arrow-repeat text-muted"></i> Cambiar Estado
                </button>
              </div>
            </div>

            <!-- KPIs Rápidos del Donante -->
            <div class="row g-3 mb-4">
              <div class="col-md-4 col-sm-4 col-12">
                <div class="sf-kpi-card">
                  <div class="sf-kpi-icon" style="background:#eef6ee;color:#2e844a;">
                    <i class="bi bi-cash-coin"></i>
                  </div>
                  <div>
                    <span class="sf-kpi-label">Total Aportado</span>
                    <h4 class="sf-kpi-val" id="fd_kpi_total">$0.00</h4>
                  </div>
                </div>
              </div>
              <div class="col-md-4 col-sm-4 col-12">
                <div class="sf-kpi-card">
                  <div class="sf-kpi-icon" style="background:#f3e8ff;color:#721896;">
                    <i class="bi bi-receipt"></i>
                  </div>
                  <div>
                    <span class="sf-kpi-label">N° Donativos</span>
                    <h4 class="sf-kpi-val" id="fd_kpi_donativos">0</h4>
                  </div>
                </div>
              </div>
              <div class="col-md-4 col-sm-4 col-12">
                <div class="sf-kpi-card">
                  <div class="sf-kpi-icon" style="background:#eff6ff;color:#0176d3;">
                    <i class="bi bi-calendar-check"></i>
                  </div>
                  <div>
                    <span class="sf-kpi-label">Última Aportación</span>
                    <h5 class="sf-kpi-val" style="font-size:1rem;" id="fd_kpi_ultima">Sin registro</h5>
                  </div>
                </div>
              </div>
            </div>

            <!-- Recordatorio de tareas pendientes del usuario para este donante -->
            <div id="fd_alerta_tareas_pendientes" class="d-none mb-3 px-3 py-2 rounded border d-flex justify-content-between align-items-center flex-wrap gap-2" style="background:#fffbeb;border-color:#fde68a !important;">
              <div class="d-flex align-items-center gap-2" style="font-size:.84rem;color:#92400e;">
                <i class="bi bi-bell-fill text-warning"></i>
                <span>Tienes tareas pendientes con este donante.</span>
              </div>
              <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size:.76rem;background:#fff;" onclick="bootstrap.Tab.getOrCreateInstance(document.getElementById('tab-ficha-actividad')).show()">
                <i class="bi bi-list-check me-1"></i>Ver tareas
              </button>
            </div>

            <!-- Pestañas de la Ficha Integral estilo Salesforce -->
            <ul class="nav sf-ficha-tabs" role="tablist">
              <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-ficha-detalles" data-bs-toggle="tab" data-bs-target="#pane-ficha-detalles" type="button" role="tab">
                  <i class="bi bi-person-vcard me-1"></i>Detalles
                </button>
              </li>
              <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-ficha-actividad" data-bs-toggle="tab" data-bs-target="#pane-ficha-actividad" type="button" role="tab">
                  <i class="bi bi-activity me-1"></i>Actividad
                  <span class="badge rounded-pill ms-1" style="background:#f3e8ff;color:#721896;font-size:.7rem;" id="fd_act_total_badge">0</span>
                </button>
              </li>
            </ul>

            <div class="tab-content">
              <!-- PESTAÑA 1: DETALLES (ESTILO LIMPIO SALESFORCE) -->
              <div class="tab-pane fade show active" id="pane-ficha-detalles" role="tabpanel">
                <div class="row g-3">
                  <!-- Columna izquierda: Información Personal y de Contacto -->
                  <div class="col-lg-6">
                    <div class="sf-act-section-hdr mb-2" data-bs-toggle="collapse" data-bs-target="#fd_col_personal">
                      <span><i class="bi bi-chevron-down me-1"></i> Información Personal y de Contacto</span>
                    </div>
                    <div class="collapse show" id="fd_col_personal">
                      <div class="sf-detail-card">
                        <div class="row g-3">
                          <div class="col-md-6">
                            <div class="sf-field-item">
                              <span class="sf-field-label">Correo Electrónico</span>
                              <span class="sf-field-value" id="fd_email">-</span>
                            </div>
                          </div>
                          <div class="col-md-6">
                            <div class="sf-field-item">
                              <span class="sf-field-label">Teléfono</span>
                              <span class="sf-field-value" id="fd_telefono">-</span>
                            </div>
                          </div>
                          <div class="col-md-6">
                            <div class="sf-field-item">
                              <span class="sf-field-label">Fecha de Cumpleaños</span>
                              <span class="sf-field-value" id="fd_cumple">-</span>
                            </div>
                          </div>
                          <div class="col-md-6">
                            <div class="sf-field-item">
                              <span class="sf-field-label">Ocupación / Profesión</span>
                              <span class="sf-field-value" id="fd_ocupacion">-</span>
                            </div>
                          </div>
                          <div class="col-12">
                            <div class="sf-field-item">
                              <span class="sf-field-label">Domicilio / Ubicación</span>
                              <span class="sf-field-value" id="fd_domicilio">-</span>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Columna derecha: Datos Fiscales (CFDI 4.0 / SAT) -->
                  <div class="col-lg-6">
                    <div class="sf-act-section-hdr justify-content-between mb-2">
                      <span role="button" class="flex-grow-1" data-bs-toggle="collapse" data-bs-target="#fd_col_fiscal">
                        <i class="bi bi-chevron-down me-1"></i> Datos Fiscales (Deducibles de Impuestos / SAT)
                      </span>
                      <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <span id="fd_badge_fiscal_estado" class="badge bg-white text-secondary border" style="font-size: 0.72rem;">Sin datos fiscales</span>
                        <button type="button" id="fd_btn_editar_fiscal" class="btn btn-sm btn-outline-purple py-0 px-2" style="font-size:.74rem;" onclick="toggleEditarFiscalFicha(true)" title="Editar datos fiscales">
                          <i class="bi bi-pencil me-1"></i>Editar
                        </button>
                      </div>
                    </div>
                    <div class="collapse show" id="fd_col_fiscal">
                      <div class="sf-detail-card">
                        <div id="fd_fiscal_vista">
                          <div class="row g-3">
                            <div class="col-md-6">
                              <div class="sf-field-item">
                                <span class="sf-field-label">Razón Social Fiscal</span>
                                <span class="sf-field-value" id="fd_razon_social">-</span>
                              </div>
                            </div>
                            <div class="col-md-6">
                              <div class="sf-field-item">
                                <span class="sf-field-label">RFC</span>
                                <span class="sf-field-value font-monospace" id="fd_rfc_completo">-</span>
                                <span class="badge bg-light text-secondary border ms-1" style="font-size:.7rem;" id="fd_tipo_persona">-</span>
                              </div>
                            </div>
                            <div class="col-md-6">
                              <div class="sf-field-item">
                                <span class="sf-field-label">Código Postal Fiscal (SAT)</span>
                                <span class="sf-field-value" id="fd_cp_fiscal">-</span>
                              </div>
                            </div>
                            <div class="col-md-6">
                              <div class="sf-field-item">
                                <span class="sf-field-label">Régimen Fiscal</span>
                                <span class="sf-field-value" id="fd_regimen">-</span>
                              </div>
                            </div>
                            <div class="col-md-6">
                              <div class="sf-field-item">
                                <span class="sf-field-label">Uso de CFDI</span>
                                <span class="sf-field-value" id="fd_uso_cfdi">-</span>
                              </div>
                            </div>
                            <div class="col-md-6">
                              <div class="sf-field-item">
                                <span class="sf-field-label">Correo de Facturación</span>
                                <span class="sf-field-value" id="fd_email_fiscal">-</span>
                              </div>
                            </div>
                          </div>
                        </div>

                        <div id="fd_fiscal_form" class="d-none">
                          <div class="row g-2">
                            <div class="col-md-4">
                              <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Tipo de Persona</label>
                              <select class="form-select form-select-sm" id="fd_edit_tipo_persona">
                                <option value="Fisica">Persona Física</option>
                                <option value="Moral">Persona Moral</option>
                              </select>
                            </div>
                            <div class="col-md-4">
                              <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">RFC</label>
                              <input type="text" class="form-control form-control-sm text-uppercase font-monospace" id="fd_edit_rfc" maxlength="13" placeholder="XAXX010101000">
                            </div>
                            <div class="col-md-4">
                              <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">C.P. Fiscal (SAT)</label>
                              <input type="text" class="form-control form-control-sm" id="fd_edit_cp_fiscal" maxlength="5" inputmode="numeric" placeholder="68000">
                            </div>
                            <div class="col-12">
                              <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Razón Social Fiscal</label>
                              <input type="text" class="form-control form-control-sm" id="fd_edit_razon_social" placeholder="Nombre completo o Razón Social">
                            </div>
                            <div class="col-md-6">
                              <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Régimen Fiscal (SAT)</label>
                              <select class="form-select form-select-sm" id="fd_edit_regimen">
                                <option value="">Seleccione el régimen fiscal...</option>
                                <option value="601 - General de Ley Personas Morales">601 - General de Ley Personas Morales</option>
                                <option value="603 - Personas Morales con Fines no Lucrativos">603 - Personas Morales con Fines no Lucrativos</option>
                                <option value="605 - Sueldos y Salarios e Ingresos Asimilados a Salarios">605 - Sueldos y Salarios e Ingresos Asimilados</option>
                                <option value="606 - Arrendamiento">606 - Arrendamiento</option>
                                <option value="611 - Ingresos por Dividendos">611 - Ingresos por Dividendos</option>
                                <option value="612 - Personas Físicas con Actividades Empresariales y Profesionales">612 - Actividades Empresariales y Profesionales</option>
                                <option value="614 - Ingresos por intereses">614 - Ingresos por intereses</option>
                                <option value="616 - Sin obligaciones fiscales">616 - Sin obligaciones fiscales</option>
                                <option value="621 - Incorporación Fiscal">621 - Incorporación Fiscal</option>
                                <option value="625 - Régimen de las Actividades Empresariales con ingresos a través de Plataformas Tecnológicas">625 - Plataformas Tecnológicas</option>
                                <option value="626 - Régimen Simplificado de Confianza (RESICO)">626 - Régimen Simplificado de Confianza (RESICO)</option>
                                <option value="626 - Régimen Simplificado de Confianza (RESICO Moral)">626 - RESICO (Personas Morales)</option>
                              </select>
                            </div>
                            <div class="col-md-6">
                              <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Uso de CFDI</label>
                              <select class="form-select form-select-sm" id="fd_edit_uso_cfdi">
                                <option value="D04 - Donativos">D04 - Donativos</option>
                                <option value="G03 - Gastos en general">G03 - Gastos en general</option>
                                <option value="S01 - Sin efectos fiscales">S01 - Sin efectos fiscales</option>
                                <option value="CP01 - Pagos">CP01 - Pagos</option>
                              </select>
                            </div>
                            <div class="col-12">
                              <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Correo de Facturación</label>
                              <input type="email" class="form-control form-control-sm" id="fd_edit_email_fiscal" placeholder="facturacion@correo.com">
                            </div>
                            <div class="col-12 text-end mt-2 pt-2 border-top">
                              <button type="button" class="btn btn-sm btn-outline-secondary me-1" onclick="toggleEditarFiscalFicha(false)">Cancelar</button>
                              <button type="button" class="btn btn-sm btn-purple fw-semibold px-3" id="fd_btn_guardar_fiscal" onclick="guardarDatosFiscalesFicha()">
                                <i class="bi bi-check2 me-1"></i>Guardar Datos Fiscales
                              </button>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <!-- PESTAÑA 2: ACTIVIDAD Y HISTORIAL DE APORTACIONES ESTILO SALESFORCE -->
              <div class="tab-pane fade" id="pane-ficha-actividad" role="tabpanel">
                <div class="row g-4 align-items-start">
                  <!-- Columna izquierda: Actividad (Tareas, Llamadas, Correos, Línea de tiempo) -->
                  <div class="col-lg-6">
                <!-- Botones de acción rápida -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                  <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="sf-act-quick-btn" onclick="abrirFormActividad('Tarea')">
                      <span class="sf-act-icon-box" style="background:#2e844a;"><i class="bi bi-list-check"></i></span>
                      Nueva Tarea
                    </button>
                    <button type="button" class="sf-act-quick-btn" onclick="abrirFormActividad('Llamada')">
                      <span class="sf-act-icon-box" style="background:#00a1e0;"><i class="bi bi-telephone-fill"></i></span>
                      Registrar Llamada
                    </button>
                    <button type="button" class="sf-act-quick-btn" onclick="document.getElementById('fd_btn_correo')?.click()">
                      <span class="sf-act-icon-box" style="background:#6b7280;"><i class="bi bi-envelope-fill"></i></span>
                      Enviar Correo
                    </button>
                  </div>
                  <div class="d-flex align-items-center gap-2">
                    <select id="fd_act_filtro" class="form-select form-select-sm" style="width:auto;font-size:.78rem;" onchange="fdActPagina=1;renderizarActividadTimeline()">
                      <option value="todos">Todas las actividades</option>
                      <option value="correo">Solo Correos</option>
                      <option value="llamada">Solo Llamadas</option>
                      <option value="tarea">Solo Tareas</option>
                      <option value="donativo">Solo Donativos</option>
                    </select>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold" style="color:#721896;font-size:.78rem;" onclick="verFichaDonante(currentDonanteId)">
                      Actualizar
                    </button>
                    <span class="text-muted">•</span>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold" style="color:#721896;font-size:.78rem;" onclick="toggleAmpliarTodoActividad()">
                      <span id="fd_act_ampliar_lbl">Ampliar todo</span>
                    </button>
                  </div>
                </div>

                <!-- Formulario rápido en línea para Tarea o Llamada -->
                <div class="card border mb-3 d-none" id="fd_form_actividad_box" style="background:#ffffff;border-color:#d1d5db !important;box-shadow:0 2px 8px rgba(0,0,0,.05);">
                  <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                      <strong class="small text-dark" id="fd_form_act_titulo">Nueva Tarea</strong>
                      <button type="button" class="btn-close btn-sm" onclick="cerrarFormActividad()"></button>
                    </div>
                    <input type="hidden" id="fd_act_tipo" value="Tarea">
                    <div class="row g-2">
                      <div class="col-12">
                        <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Asunto <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="fd_act_asunto" placeholder="Ej. Enviar recibo fiscal, Llamada de seguimiento..." maxlength="150">
                      </div>
                      <div class="col-md-4" id="fd_act_fecha_wrap">
                        <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Fecha de vencimiento</label>
                        <input type="date" class="form-control form-control-sm" id="fd_act_fecha" title="Fecha de vencimiento" style="font-size:.8rem;">
                      </div>
                      <div class="col-md-4" id="fd_act_estado_wrap">
                        <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Estado</label>
                        <select class="form-select form-select-sm" id="fd_act_estado" style="font-size:.8rem;">
                          <option value="No iniciada" selected>No iniciada</option>
                          <option value="En curso">En curso</option>
                          <option value="En espera">En espera</option>
                          <option value="Aplazada">Aplazada</option>
                          <option value="Completada">Completada</option>
                        </select>
                      </div>
                      <div class="col-md-4" id="fd_act_asignado_wrap">
                        <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Asignado a</label>
                        <?php
                          $uidSes = (int)($_SESSION['user_id'] ?? 0);
                          $nombreUsuarioSes = trim((string)($_SESSION['user_name'] ?? $_SESSION['nombre'] ?? ''));
                          if ($uidSes > 0) {
                              try {
                                  $stmtPersSes = $conn->prepare("SELECT Nombre FROM personal WHERE ID_Personal = :uid LIMIT 1");
                                  $stmtPersSes->execute([':uid' => $uidSes]);
                                  $rowPersSes = $stmtPersSes->fetch(PDO::FETCH_ASSOC);
                                  if ($rowPersSes && !empty(trim($rowPersSes['Nombre']))) {
                                      $nombreUsuarioSes = trim($rowPersSes['Nombre']);
                                  }
                              } catch (Throwable $ignore) {}
                          }
                          if ($nombreUsuarioSes === '') {
                              $nombreUsuarioSes = 'Usuario en sesión';
                          }
                        ?>
                        <div class="form-control form-control-sm bg-light text-dark d-flex align-items-center gap-1 text-truncate" style="font-size:.8rem;" title="<?= htmlspecialchars($nombreUsuarioSes) ?>">
                          <i class="bi bi-person-check-fill" style="color:#721896;"></i>
                          <span class="text-truncate fw-semibold"><?= htmlspecialchars($nombreUsuarioSes) ?></span>
                        </div>
                        <input type="hidden" id="fd_act_asignado" value="<?= $uidSes ?>" data-default-uid="<?= $uidSes ?>">
                      </div>
                      <div class="col-12">
                        <label class="form-label mb-1 text-muted" style="font-size:.74rem;font-weight:600;">Comentarios / Descripción</label>
                        <textarea class="form-control form-control-sm" id="fd_act_desc" rows="2" placeholder="Notas o detalles adicionales..." maxlength="400"></textarea>
                      </div>
                      <div class="col-12 text-end mt-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary me-1" onclick="cerrarFormActividad()">Cancelar</button>
                        <button type="button" class="btn btn-sm btn-purple fw-semibold px-3" onclick="guardarActividadDonante()">
                          <i class="bi bi-check2 me-1"></i>Guardar
                        </button>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Sección 1: Tareas y Llamadas (mini menú con estado) -->
                <div class="mb-3">
                  <div class="sf-act-section-hdr justify-content-between" data-bs-toggle="collapse" data-bs-target="#fd_col_proximas">
                    <span><i class="bi bi-chevron-down me-1"></i> Tareas y Llamadas <span class="badge bg-secondary-subtle text-dark ms-1" id="fd_act_pend_count">0</span></span>
                  </div>
                  <div class="collapse show" id="fd_col_proximas">
                    <div class="d-flex flex-wrap gap-1 pt-2 pb-1" id="fd_act_tl_tabs">
                      <button type="button" class="btn btn-sm py-1 px-2 fw-semibold" data-tl-tab="todos" onclick="cambiarTabTareasLlamadas('todos')" style="font-size:12px;border-radius:6px;background:#721896;color:#fff;">
                        Todas (<span id="fd_tl_cnt_todos">0</span>)
                      </button>
                      <button type="button" class="btn btn-sm py-1 px-2 fw-semibold" data-tl-tab="Tarea" onclick="cambiarTabTareasLlamadas('Tarea')" style="font-size:12px;border-radius:6px;background:#f3f4f6;color:#4b5563;">
                        Tareas (<span id="fd_tl_cnt_tareas">0</span>)
                      </button>
                      <button type="button" class="btn btn-sm py-1 px-2 fw-semibold" data-tl-tab="Llamada" onclick="cambiarTabTareasLlamadas('Llamada')" style="font-size:12px;border-radius:6px;background:#f3f4f6;color:#4b5563;">
                        Llamadas (<span id="fd_tl_cnt_llamadas">0</span>)
                      </button>
                    </div>
                    <div id="fd_act_proximas_body" class="pt-1" style="max-height:280px;overflow-y:auto;"></div>
                  </div>
                </div>

                <!-- Sección 2: Línea de tiempo mensual -->
                <div id="fd_act_timeline_container"></div>
                  </div><!-- /col-lg-6 Actividad -->

                  <!-- Columna derecha: Historial Completo de Aportaciones (estilo unificado con Actividad) -->
                  <div class="col-lg-6">
                    <div class="sf-act-section-hdr justify-content-between mb-2" data-bs-toggle="collapse" data-bs-target="#fd_col_historial" style="font-size:14px;">
                      <span>
                        <i class="bi bi-chevron-down me-1"></i> Historial Completo de Aportaciones
                        <span class="badge rounded-pill ms-1" style="background:#f3e8ff;color:#721896;font-size:.75rem;" id="fd_don_total_badge">0</span>
                      </span>
                    </div>
                    <div class="collapse show" id="fd_col_historial">
                      <div id="fd_lista_donativos" class="pt-1"></div>
                    </div>
                  </div><!-- /col-lg-6 Historial -->
                </div><!-- /row -->
              </div>
            </div>

          </div>
          <div class="modal-footer bg-light justify-content-between">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar Ficha</button>
          </div>
        </div>
      </div>
    </div>

    <?php
      $returnUrlCorreo = '../donantes.php';
      require_once __DIR__ . '/modal-correo.php';
    ?>

    <script src="../../assets/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
      // ─── BÚSQUEDA EN TIEMPO REAL ────────────────────────────────────────────
      let searchTimeout = null;
      let paginaActual = <?= $pagina ?>;

      const inputSearch  = document.getElementById('liveSearch');
      const selEstatus   = document.getElementById('filtroEstatus');
      const btnLimpiar   = document.getElementById('btnLimpiar');
      const searchHint   = document.getElementById('searchHint');
      const searchHintTxt= document.getElementById('searchHintText');
      const spinner      = document.getElementById('searchSpinner');

      inputSearch.addEventListener('input', () => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(() => {
          paginaActual = 1;
          buscarDonantes();
        }, 320);

        // Mostrar/ocultar botón limpiar
        btnLimpiar.style.display = inputSearch.value.trim() !== '' ? '' : 'none';
      });

      function limpiarBusqueda() {
        inputSearch.value = '';
        btnLimpiar.style.display = 'none';
        searchHint.style.display = 'none';
        paginaActual = 1;
        buscarDonantes();
      }

      function irPagina(p) {
        paginaActual = p;
        buscarDonantes();
      }

      function buscarDonantes() {
        const q       = inputSearch.value.trim();
        const estatus = selEstatus.value;
        const url     = `ajax/buscar_directorio.php?search=${encodeURIComponent(q)}&estatus=${encodeURIComponent(estatus)}&pagina=${paginaActual}`;

        spinner.style.removeProperty('display');
        fetch(url)
          .then(r => r.json())
          .then(data => {
            spinner.style.display = 'none';
            if (!data.success) return;
            renderizarTabla(data);

            // Hint de búsqueda
            if (q) {
              searchHintTxt.textContent = q;
              searchHint.style.display = '';
            } else {
              searchHint.style.display = 'none';
            }
          })
          .catch(() => { spinner.style.display = 'none'; });
      }

      function renderizarTabla(data) {
        const tbody = document.getElementById('tbodyDonantes');
        document.getElementById('contadorTotal').textContent = data.totalRegistros;
        document.getElementById('paginaLabel').textContent  = `Página ${data.pagina} de ${data.totalPaginas}`;

        if (!data.donantes || data.donantes.length === 0) {
          tbody.innerHTML = `<tr><td colspan="6" class="text-center py-5 text-muted">
            <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary opacity-50"></i>
            No se encontraron donantes con los filtros seleccionados.</td></tr>`;
          document.getElementById('paginacionContainer').innerHTML = '';
          return;
        }

        tbody.innerHTML = data.donantes.map(d => {
          const nombre = `${d.Nombre || ''} ${d.ApellidoPaterno || ''} ${d.ApellidoMaterno || ''}`.trim();
          const esActivo = (d.Estatus || 'Activo') === 'Activo';
          const total   = parseFloat(d.TotalAportado || 0).toLocaleString('es-MX', { minimumFractionDigits: 2 });
          const ocupBadge = d.Ocupacion ? `<span style="font-size:.85rem;color:#475569;"><i class="bi bi-briefcase me-1"></i>${escHtml(d.Ocupacion)}</span>` : '';
          const rfcBadge  = d.RFC ? `<span class="badge bg-light text-secondary border ms-1" style="font-size:0.78rem;">RFC: ${escHtml(d.RFC)}</span>` : '';
          const emailHtml = d.Email ? `<div><a href="mailto:${escHtml(d.Email)}" class="text-decoration-none" style="font-size:.88rem;color:#475569;"><i class="bi bi-envelope me-1"></i>${escHtml(d.Email)}</a></div>` : '';
          const telHtml   = d.Telefono ? `<span style="font-size:.86rem;color:#475569;"><i class="bi bi-telephone me-1"></i>${escHtml(d.Telefono)}</span>` : '';
          const estatusBadge = esActivo
            ? `<span class="badge bg-success-subtle text-success px-2 py-1" style="cursor:pointer;" onclick="cambiarEstatus(${d.ID_Donante},'Inactivo')" title="Clic para marcar Inactivo"><i class="bi bi-check-circle-fill me-1"></i>Activo</span>`
            : `<span class="badge bg-secondary-subtle text-secondary px-2 py-1" style="cursor:pointer;" onclick="cambiarEstatus(${d.ID_Donante},'Activo')" title="Clic para Reactivar"><i class="bi bi-pause-circle-fill me-1"></i>Inactivo</span>`;

          return `<tr>
            <td class="text-muted fw-semibold">#${d.ID_Donante}</td>
            <td>
              <div class="fw-semibold text-dark" style="font-size:.95rem;">
                <a href="javascript:void(0)" onclick="verFichaDonante(${d.ID_Donante})" class="text-dark text-decoration-none">${escHtml(nombre)}</a>
              </div>
              ${ocupBadge}${rfcBadge}
            </td>
            <td>${emailHtml}${telHtml}</td>
            <td class="text-center">${estatusBadge}</td>
            <td class="text-end"><span class="fw-bold text-success">$${total}</span></td>
            <td class="text-center">
              <div class="btn-group btn-group-sm" role="group">
                <button class="btn btn-outline-purple" title="Ver Ficha del Donante" onclick="verFichaDonante(${d.ID_Donante})">
                  <i class="bi bi-eye-fill"></i>
                </button>
                <a href="donativo-nuevo.php?id_donante=${d.ID_Donante}" class="btn btn-outline-success" title="Registrar Aportación">
                  <i class="bi bi-plus-circle-fill"></i>
                </a>
              </div>
            </td>
          </tr>`;
        }).join('');

        // Paginación dinámica
        renderizarPaginacion(data);
      }

      function renderizarPaginacion(data) {
        const cont = document.getElementById('paginacionContainer');
        if (data.totalPaginas <= 1) { cont.innerHTML = ''; return; }
        const offset = (data.pagina - 1) * 10;
        const hasta  = Math.min(offset + 10, data.totalRegistros);
        let links = '';
        for (let i = 1; i <= data.totalPaginas; i++) {
          links += `<li class="page-item ${i === data.pagina ? 'active' : ''}"><a class="page-link" href="#" onclick="irPagina(${i});return false;">${i}</a></li>`;
        }
        cont.innerHTML = `
          <div class="card-footer bg-white border-top d-flex justify-content-between align-items-center py-3">
            <small class="text-muted">Mostrando ${offset + 1} a ${hasta} de ${data.totalRegistros}</small>
            <nav><ul class="pagination pagination-sm mb-0">
              <li class="page-item ${data.pagina <= 1 ? 'disabled' : ''}"><a class="page-link" href="#" onclick="irPagina(${data.pagina - 1});return false;">Anterior</a></li>
              ${links}
              <li class="page-item ${data.pagina >= data.totalPaginas ? 'disabled' : ''}"><a class="page-link" href="#" onclick="irPagina(${data.pagina + 1});return false;">Siguiente</a></li>
            </ul></nav>
          </div>`;
      }

      function escHtml(str) {
        return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
      }
      // ────────────────────────────────────────────────────────────────────────

      let currentDonanteId = null;
      let currentDonanteEstatus = 'Activo';

      // Función para abrir la Ficha y desplegar datos e historial del donante
      function verFichaDonante(id) {
        currentDonanteId = id;
        document.getElementById('fd_cargando').classList.remove('d-none');
        document.getElementById('fd_contenido').classList.add('d-none');
        
        const modalEl = document.getElementById('modalFichaDonante');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        if (!modalEl.classList.contains('show')) {
          modal.show();
        }

        fetch(`ajax/historial_donante.php?id=${id}`)
          .then(res => res.json())
          .then(data => {
            if (!data.success) {
              Swal.fire({ icon: 'error', title: 'Error', text: data.error || 'No se pudo cargar la información.' });
              modal.hide();
              return;
            }

            const d = data.donante;
            const donativos = data.donativos;
            currentDonanteEstatus = d.Estatus || 'Activo';

            // Datos principales
            document.getElementById('fd_nombre').innerText = d.NombreCompleto;
            document.getElementById('fd_avatar').innerText = (d.Nombre ? d.Nombre.charAt(0).toUpperCase() : 'D');
            document.getElementById('fd_rfc').innerText = d.RFC ? `RFC: ${d.RFC}` : 'Sin RFC';
            
            // Badge de estatus
            const badgeContainer = document.getElementById('fd_badge_estatus');
            if (currentDonanteEstatus === 'Activo') {
              badgeContainer.innerHTML = `<span class="badge bg-success-subtle text-success px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i> Activo</span>`;
            } else {
              badgeContainer.innerHTML = `<span class="badge bg-secondary-subtle text-secondary px-2 py-1"><i class="bi bi-pause-circle-fill me-1"></i> Inactivo</span>`;
            }

            // KPIs
            document.getElementById('fd_kpi_total').innerText = '$' + parseFloat(d.TotalAportado || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            document.getElementById('fd_kpi_donativos').innerText = d.NumeroDonaciones || '0';
            document.getElementById('fd_kpi_ultima').innerText = d.UltimaDonacion ? new Date(d.UltimaDonacion).toLocaleDateString('es-MX') : 'Sin aportaciones';

            // Datos de contacto
            document.getElementById('fd_email').innerText = d.Email || 'Sin correo registrado';
            document.getElementById('fd_telefono').innerText = d.Telefono || 'Sin teléfono';
            document.getElementById('fd_cumple').innerText = d.FechaNacimiento ? new Date(d.FechaNacimiento + 'T00:00:00').toLocaleDateString('es-MX') : 'Sin fecha';
            document.getElementById('fd_ocupacion').innerText = d.Ocupacion || 'No especificada';
            document.getElementById('fd_domicilio').innerText = [d.Domicilio, d.Ciudad, d.Estado].filter(Boolean).join(', ') || 'No registrado';

            // Datos fiscales
            window.fdDonanteActual = d;
            toggleEditarFiscalFicha(false);
            const tieneFiscal = (d.RFC && d.RFC.trim() !== '') || (d.RazonSocialFiscal && d.RazonSocialFiscal.trim() !== '');
            const badgeFiscal = document.getElementById('fd_badge_fiscal_estado');
            if (badgeFiscal) {
              if (tieneFiscal) {
                badgeFiscal.className = 'badge bg-success-subtle text-success border border-success-subtle';
                badgeFiscal.innerHTML = '<i class="bi bi-check-circle me-1"></i>Registrados (CFDI 4.0)';
              } else {
                badgeFiscal.className = 'badge bg-warning-subtle text-dark border border-warning-subtle';
                badgeFiscal.innerHTML = '<i class="bi bi-exclamation-circle me-1"></i>Sin datos fiscales';
              }
            }

            document.getElementById('fd_razon_social').innerText = d.RazonSocialFiscal || d.NombreCompleto || 'No registrada';
            document.getElementById('fd_rfc_completo').innerText = d.RFC || 'Sin RFC';
            document.getElementById('fd_tipo_persona').innerText = d.TipoPersonaFiscal === 'Moral' ? 'Persona Moral' : 'Persona Física';
            document.getElementById('fd_cp_fiscal').innerText = d.CodigoPostalFiscal || 'No registrado';
            document.getElementById('fd_regimen').innerText = d.RegimenFiscal || 'No especificado';
            document.getElementById('fd_uso_cfdi').innerText = d.UsoCFDI || 'D04 - Donativos';
            document.getElementById('fd_email_fiscal').innerText = d.EmailFiscal || d.Email || 'Sin correo fiscal';

            // Botones de acción del modal
            const btnDonar = document.getElementById('fd_btn_donar');
            if (btnDonar) btnDonar.href = `donativo-nuevo.php?id_donante=${d.ID_Donante}`;

            const btnEditFoot = document.getElementById('fd_btn_editar_link');
            if (btnEditFoot) btnEditFoot.href = `donante-editar.php?id=${d.ID_Donante}`;

            const btnEditTop = document.getElementById('fd_btn_editar_link_top');
            if (btnEditTop) btnEditTop.href = `donante-editar.php?id=${d.ID_Donante}`;

            const btnCorreo = document.getElementById('fd_btn_correo');
            if (btnCorreo) {
              btnCorreo.onclick = () => {
                modal.hide();
                prepararCorreoDonante(d.NombreCompleto, d.Email, d.ID_Donante);
              };
            }

            // Historial de donativos (estilo unificado con Actividad + paginación)
            fdDonLista = donativos || [];
            fdDonPagina = 1;
            const badgeDonTotal = document.getElementById('fd_don_total_badge');
            if (badgeDonTotal) badgeDonTotal.textContent = fdDonLista.length;
            renderizarHistorialDonativos();

            // Cargar panel de Actividad estilo Salesforce
            cargarDatosActividadFicha(data);

            document.getElementById('fd_cargando').classList.add('d-none');
            document.getElementById('fd_contenido').classList.remove('d-none');
          })
          .catch(err => {
            console.error("Error al cargar ficha del donante:", err);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo cargar la información de la ficha.' });
            modal.hide();
          });
      }

      function mostrarDetalleEspecie(id, tipo, descEncoded) {
        const descripcion = decodeURIComponent(descEncoded).trim();
        Swal.fire({
          title: `<span style="font-size: 1.15rem; color: #721896;"><i class="bi bi-box-seam me-2"></i>Detalle de Aportación #${id}</span>`,
          html: `
            <div class="text-start p-3 bg-light rounded-3 border mt-2">
              <div class="small text-muted mb-2"><strong>Tipo de Donativo:</strong> <span class="badge px-2 py-1" style="background-color: #f3e8ff; color: #721896; border: 1px solid #d1a8e7;">${tipo}</span></div>
              <div class="small text-muted mb-1"><strong>Descripción completa de los bienes o especie:</strong></div>
              <div class="p-3 bg-white rounded border text-dark" style="white-space: pre-wrap; word-break: break-word; overflow-wrap: anywhere; max-height: 240px; overflow-y: auto; font-size: 0.88rem; line-height: 1.45; text-align: left;">${escHtml(descripcion)}</div>
            </div>
          `,
          confirmButtonText: 'Cerrar',
          confirmButtonColor: '#721896'
        });
      }

      // Cambiar estatus de donante
      function cambiarEstatus(id, nuevoEstatus) {
        const texto = (nuevoEstatus === 'Activo') 
          ? '¿Deseas reactivar a este donante como Vigente?' 
          : '¿Deseas marcar a este donante como Inactivo?';

        Swal.fire({
          title: 'Estado del Donante',
          text: texto,
          icon: 'question',
          showCancelButton: true,
          confirmButtonColor: '#721896',
          cancelButtonColor: '#6c757d',
          confirmButtonText: 'Sí, cambiar',
          cancelButtonText: 'Cancelar'
        }).then(result => {
          if (result.isConfirmed) {
            fetch(`acciones/cambiar-estatus-donante.php?id=${id}&estatus=${nuevoEstatus}&ajax=1`)
              .then(res => res.json())
              .then(data => {
                if (data.success) {
                  Swal.fire({ icon: 'success', title: 'Actualizado', text: 'El estado del donante fue modificado.', timer: 1800, showConfirmButton: false })
                    .then(() => window.location.reload());
                } else {
                  Swal.fire({ icon: 'error', title: 'Error', text: data.error || 'No se pudo actualizar.' });
                }
              });
          }
        });
      }

      function toggleEstatusModal() {
        if (!currentDonanteId) return;
        const nuevo = (currentDonanteEstatus === 'Activo') ? 'Inactivo' : 'Activo';
        cambiarEstatus(currentDonanteId, nuevo);
      }

      // Preparar modal de correo para donante específico
      function prepararCorreoDonante(nombre, email, idDonante) {
        limpiarDestinatarios();
        cerrarSelectorDonantes();
        document.getElementById('correo_nombre').value = nombre || '';
        document.getElementById('correo_email').value = email || '';
        const idInput = document.getElementById('correo_id_donante');
        if (idInput) idInput.value = idDonante || '';
        selPlantilla('personalizado');
        new bootstrap.Modal(document.getElementById('modalEnviarCorreo')).show();
      }

      function enviarTarjetaCumpleDonante(nombre, email, idDonante) {
        limpiarDestinatarios();
        cerrarSelectorDonantes();
        document.getElementById('correo_nombre').value = nombre || '';
        document.getElementById('correo_email').value = email || '';
        const idInput = document.getElementById('correo_id_donante');
        if (idInput) idInput.value = idDonante || '';
        selPlantilla('cumpleanos');
        new bootstrap.Modal(document.getElementById('modalEnviarCorreo')).show();
      }

      // ================================================================
      // PANEL DE ACTIVIDAD ESTILO SALESFORCE (FICHA INTEGRAL)
      // ================================================================
      let fdActData = null;
      let fdActTodoAmpliado = false;
      let fdActPagina = 1;
      const FD_ACT_POR_PAGINA = 5;
      let fdDonLista = [];
      let fdDonPagina = 1;
      const FD_DON_POR_PAGINA = 5;

      function renderizarHistorialDonativos() {
        const cont = document.getElementById('fd_lista_donativos');
        if (!cont) return;

        if (!fdDonLista || fdDonLista.length === 0) {
          cont.innerHTML = `
            <div class="text-center py-4 text-muted" style="font-size:14px;">
              <i class="bi bi-cash-coin fs-3 d-block mb-1 opacity-50"></i>
              Este donante aún no tiene aportaciones registradas.
            </div>`;
          return;
        }

        const total = fdDonLista.length;
        const totalPags = Math.max(1, Math.ceil(total / FD_DON_POR_PAGINA));
        if (fdDonPagina > totalPags) fdDonPagina = totalPags;
        if (fdDonPagina < 1) fdDonPagina = 1;
        const inicio = (fdDonPagina - 1) * FD_DON_POR_PAGINA;
        const pagItems = fdDonLista.slice(inicio, inicio + FD_DON_POR_PAGINA);

        let html = '<div class="d-flex flex-column gap-2">';
        pagItems.forEach(item => {
          const montoNum = parseFloat(item.MontoDonacion || 0);
          const esMonetario = montoNum > 0;
          const desc = (item.DescripcionEspecie || '').trim();
          const tipo = (item.TipoDonacion || 'No especificado').trim();
          const fechaStr = item.FechaDonacion
            ? new Date(item.FechaDonacion).toLocaleString('es-MX', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
            : 'Automática';

          const tituloTxt = esMonetario
            ? `$${montoNum.toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN`
            : (desc ? `En especie: ${desc.length > 48 ? desc.substring(0, 45) + '...' : desc}` : 'Donativo en especie');

          const esDeducible = parseInt(item.RequiereRecibo || 0) === 1;
          const descEsc = escHtml(desc);
          const tipoEsc = escHtml(tipo);
          const descEncoded = encodeURIComponent(desc);

          html += `
            <div class="p-3 rounded border bg-white d-flex justify-content-between align-items-start gap-2" style="border-color:#e5e7eb !important;">
              <div class="d-flex align-items-start gap-2 flex-grow-1" style="min-width:0;">
                <div class="sf-timeline-dot ${esMonetario ? 'sf-dot-donativo' : 'sf-dot-correo'} mt-1 flex-shrink-0" style="width:28px;height:28px;font-size:13px;background:${esMonetario ? '#2e844a' : '#721896'};">
                  <i class="bi ${esMonetario ? 'bi-cash-coin' : 'bi-box-seam'}"></i>
                </div>
                <div style="min-width:0;">
                  <div class="fw-semibold text-truncate" style="color:#721896;font-size:14.5px;" title="${esMonetario ? '' : descEsc}">
                    ${escHtml(tituloTxt)}
                  </div>
                  <div class="text-muted mt-1" style="font-size:13px;">
                    <span>Folio #${item.ID_Donativo}</span>
                    <span class="mx-1">•</span>
                    <span>${escHtml(tipo)}</span>
                    ${esDeducible ? `<span class="badge rounded-pill ms-1" style="background:#f3e8ff;color:#721896;font-size:11px;">Deducible</span>` : ''}
                  </div>
                  ${!esMonetario && desc.length > 48 ? `
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none mt-1 fw-semibold" style="color:#721896;font-size:12px;"
                            onclick="mostrarDetalleEspecie(${item.ID_Donativo}, '${tipoEsc}', '${descEncoded}')">
                      <i class="bi bi-eye me-1"></i>Ver descripción completa
                    </button>` : ''}
                </div>
              </div>
              <div class="d-flex flex-column align-items-end gap-1 flex-shrink-0">
                <span class="text-muted" style="font-size:12px;white-space:nowrap;">${escHtml(fechaStr)}</span>
                <a href="carta-agradecimiento.php?id=${item.ID_Donativo}" target="_blank" class="sf-top-btn py-1 px-2" style="font-size:12.5px;" title="Ver / Descargar Carta PDF">
                  <i class="bi bi-file-earmark-pdf text-secondary"></i> Carta
                </a>
              </div>
            </div>`;
        });
        html += '</div>';

        if (totalPags > 1) {
          const fin = Math.min(inicio + pagItems.length, total);
          let pagHtml = `
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 mt-2 border-top">
              <small class="text-muted" style="font-size:12.5px;">Mostrando ${inicio + 1}–${fin} de ${total}</small>
              <nav aria-label="Paginación de aportaciones">
                <ul class="pagination pagination-sm mb-0">
                  <li class="page-item ${fdDonPagina <= 1 ? 'disabled' : ''}">
                    <button type="button" class="page-link" onclick="cambiarPaginaDonativos(${fdDonPagina - 1})" aria-label="Anterior">&laquo;</button>
                  </li>`;
          for (let p = 1; p <= totalPags; p++) {
            const activo = p === fdDonPagina;
            pagHtml += `
                  <li class="page-item ${activo ? 'active' : ''}">
                    <button type="button" class="page-link" style="${activo ? 'background-color:#721896;border-color:#721896;color:#fff;' : 'color:#374151;'}" onclick="cambiarPaginaDonativos(${p})">${p}</button>
                  </li>`;
          }
          pagHtml += `
                  <li class="page-item ${fdDonPagina >= totalPags ? 'disabled' : ''}">
                    <button type="button" class="page-link" onclick="cambiarPaginaDonativos(${fdDonPagina + 1})" aria-label="Siguiente">&raquo;</button>
                  </li>
                </ul>
              </nav>
            </div>`;
          html += pagHtml;
        }

        cont.innerHTML = html;
      }

      function cambiarPaginaDonativos(p) {
        fdDonPagina = p;
        renderizarHistorialDonativos();
      }

      function cargarDatosActividadFicha(data) {
        fdActData = data;
        fdActTodoAmpliado = false;
        fdActPagina = 1;
        fdActTlTab = 'todos';
        actualizarEstiloTabsTl();
        const lblAmpliar = document.getElementById('fd_act_ampliar_lbl');
        if (lblAmpliar) lblAmpliar.textContent = 'Ampliar todo';

        const formBox = document.getElementById('fd_form_actividad_box');
        if (formBox) formBox.classList.add('d-none');

        const totalItems = (data.mensajes ? data.mensajes.length : 0)
          + (data.actividades ? data.actividades.length : 0)
          + (data.donativos ? data.donativos.length : 0);
        const badge = document.getElementById('fd_act_total_badge');
        if (badge) badge.textContent = totalItems;

        renderizarProximasVencidas();
        renderizarActividadTimeline();
      }

      function toggleEditarFiscalFicha(editar) {
        const vista = document.getElementById('fd_fiscal_vista');
        const form = document.getElementById('fd_fiscal_form');
        const btn = document.getElementById('fd_btn_editar_fiscal');
        if (!vista || !form) return;

        if (editar) {
          const d = window.fdDonanteActual || {};
          document.getElementById('fd_edit_tipo_persona').value = d.TipoPersonaFiscal === 'Moral' ? 'Moral' : 'Fisica';
          document.getElementById('fd_edit_rfc').value = d.RFC || '';
          document.getElementById('fd_edit_cp_fiscal').value = d.CodigoPostalFiscal || '';
          document.getElementById('fd_edit_razon_social').value = d.RazonSocialFiscal || '';
          document.getElementById('fd_edit_regimen').value = d.RegimenFiscal || '';
          document.getElementById('fd_edit_uso_cfdi').value = d.UsoCFDI || 'D04 - Donativos';
          document.getElementById('fd_edit_email_fiscal').value = d.EmailFiscal || '';

          vista.classList.add('d-none');
          form.classList.remove('d-none');
          if (btn) btn.classList.add('d-none');
          const colFiscal = document.getElementById('fd_col_fiscal');
          if (colFiscal && !colFiscal.classList.contains('show')) {
            bootstrap.Collapse.getOrCreateInstance(colFiscal, { toggle: false }).show();
          }
        } else {
          form.classList.add('d-none');
          vista.classList.remove('d-none');
          if (btn) btn.classList.remove('d-none');
        }
      }

      function guardarDatosFiscalesFicha() {
        if (!currentDonanteId) return;
        const btn = document.getElementById('fd_btn_guardar_fiscal');
        const fd = new FormData();
        fd.append('id_donante', currentDonanteId);
        fd.append('tipo_persona_fiscal', document.getElementById('fd_edit_tipo_persona').value);
        fd.append('rfc', document.getElementById('fd_edit_rfc').value.trim().toUpperCase());
        fd.append('codigo_postal_fiscal', document.getElementById('fd_edit_cp_fiscal').value.trim());
        fd.append('razon_social_fiscal', document.getElementById('fd_edit_razon_social').value.trim());
        fd.append('regimen_fiscal', document.getElementById('fd_edit_regimen').value);
        fd.append('uso_cfdi', document.getElementById('fd_edit_uso_cfdi').value);
        fd.append('email_fiscal', document.getElementById('fd_edit_email_fiscal').value.trim());

        if (btn) btn.disabled = true;
        fetch('acciones/actualizar-fiscales-donante.php', { method: 'POST', body: fd })
          .then(r => r.json())
          .then(res => {
            if (btn) btn.disabled = false;
            if (!res.success) {
              Swal.fire({ icon: 'warning', title: 'Revisa los datos', text: res.error || 'No se pudieron actualizar los datos fiscales.' });
              return;
            }
            Swal.fire({ icon: 'success', title: 'Datos fiscales actualizados', timer: 1400, showConfirmButton: false });
            verFichaDonante(currentDonanteId);
          })
          .catch(() => {
            if (btn) btn.disabled = false;
            Swal.fire({ icon: 'error', title: 'Error', text: 'Error de conexión al guardar datos fiscales.' });
          });
      }

      function abrirFormActividad(tipo) {
        const box = document.getElementById('fd_form_actividad_box');
        const titulo = document.getElementById('fd_form_act_titulo');
        const tipoInp = document.getElementById('fd_act_tipo');
        const fechaWrap = document.getElementById('fd_act_fecha_wrap');
        const estadoWrap = document.getElementById('fd_act_estado_wrap');
        const asignadoWrap = document.getElementById('fd_act_asignado_wrap');
        const asuntoInp = document.getElementById('fd_act_asunto');
        const fechaInp = document.getElementById('fd_act_fecha');
        const estadoSel = document.getElementById('fd_act_estado');
        const asignadoSel = document.getElementById('fd_act_asignado');
        const descInp = document.getElementById('fd_act_desc');

        tipoInp.value = tipo;
        asuntoInp.value = '';
        descInp.value = '';
        if (tipo === 'Tarea') {
          titulo.innerHTML = '<i class="bi bi-check2-square text-success me-1"></i> Nueva Tarea';
          fechaWrap.classList.remove('d-none');
          if (estadoWrap) estadoWrap.classList.remove('d-none');
          if (asignadoWrap) asignadoWrap.classList.remove('d-none');
          if (estadoSel) estadoSel.value = 'No iniciada';
          if (asignadoSel && asignadoSel.dataset.defaultUid) asignadoSel.value = asignadoSel.dataset.defaultUid;
          const hoy = new Date();
          hoy.setDate(hoy.getDate() + 1);
          fechaInp.value = hoy.toISOString().split('T')[0];
          asuntoInp.placeholder = 'Ej: Enviar recibo fiscal, Llamar para agradecer...';
        } else {
          titulo.innerHTML = '<i class="bi bi-telephone-fill text-info me-1"></i> Registrar Llamada';
          fechaWrap.classList.add('d-none');
          if (estadoWrap) estadoWrap.classList.add('d-none');
          if (asignadoWrap) asignadoWrap.classList.add('d-none');
          fechaInp.value = '';
          asuntoInp.placeholder = 'Ej: Llamada de seguimiento / Confirmación de donativo';
        }
        box.classList.remove('d-none');
        asuntoInp.focus();
      }

      function cerrarFormActividad() {
        const box = document.getElementById('fd_form_actividad_box');
        if (box) box.classList.add('d-none');
      }

      function guardarActividadDonante() {
        if (!currentDonanteId) return;
        const tipo = document.getElementById('fd_act_tipo').value;
        const asunto = document.getElementById('fd_act_asunto').value.trim();
        const fecha = document.getElementById('fd_act_fecha').value;
        const estado = document.getElementById('fd_act_estado') ? document.getElementById('fd_act_estado').value : 'No iniciada';
        const asignadoA = document.getElementById('fd_act_asignado') ? document.getElementById('fd_act_asignado').value : '';
        const desc = document.getElementById('fd_act_desc').value.trim();

        if (!asunto) {
          alert('Escribe un asunto para la actividad.');
          document.getElementById('fd_act_asunto').focus();
          return;
        }

        const fd = new FormData();
        fd.append('accion', 'crear');
        fd.append('id_donante', currentDonanteId);
        fd.append('tipo', tipo);
        fd.append('asunto', asunto);
        fd.append('fecha_vencimiento', fecha);
        fd.append('estado', estado);
        fd.append('asignado_a', asignadoA);
        fd.append('descripcion', desc);

        fetch('acciones/actividad-donante.php', { method: 'POST', body: fd })
          .then(r => r.json())
          .then(res => {
            if (!res.success) {
              alert(res.error || res.message || 'No se pudo guardar la actividad.');
              return;
            }
            cerrarFormActividad();
            verFichaDonante(currentDonanteId);
          })
          .catch(() => alert('Error de conexión al guardar actividad.'));
      }

      function completarActividadDonante(idActividad) {
        const fd = new FormData();
        fd.append('accion', 'completar');
        fd.append('id_actividad', idActividad);
        fetch('acciones/actividad-donante.php', { method: 'POST', body: fd })
          .then(r => r.json())
          .then(res => {
            if (res.success && currentDonanteId) {
              verFichaDonante(currentDonanteId);
            }
          });
      }

      function eliminarActividadDonante(idActividad) {
        Swal.fire({
          title: '¿Eliminar esta actividad?',
          text: '¿Estás segura de eliminar esta actividad del historial? Esta acción no se puede deshacer.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#d33',
          cancelButtonColor: '#6c757d',
          confirmButtonText: 'Sí, eliminar',
          cancelButtonText: 'Cancelar'
        }).then((result) => {
          if (!result.isConfirmed) return;
          const fd = new FormData();
          fd.append('accion', 'eliminar');
          fd.append('id_actividad', idActividad);
          fetch('acciones/actividad-donante.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
              if (res.success && currentDonanteId) {
                verFichaDonante(currentDonanteId);
              }
            });
        });
      }

      // Limpiar cualquier backdrop residual al cerrar la Ficha Integral
      document.getElementById('modalFichaDonante')?.addEventListener('hidden.bs.modal', () => {
        if (document.querySelectorAll('.modal.show').length === 0) {
          document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
          document.body.classList.remove('modal-open');
          document.body.style.removeProperty('overflow');
          document.body.style.removeProperty('padding-right');
        }
      });

      let fdActTlTab = 'todos';

      function actualizarEstiloTabsTl() {
        document.querySelectorAll('#fd_act_tl_tabs button[data-tl-tab]').forEach(btn => {
          const activo = btn.dataset.tlTab === fdActTlTab;
          btn.style.background = activo ? '#721896' : '#f3f4f6';
          btn.style.color = activo ? '#ffffff' : '#4b5563';
        });
      }

      function cambiarTabTareasLlamadas(tab) {
        fdActTlTab = tab || 'todos';
        actualizarEstiloTabsTl();
        renderizarProximasVencidas();
      }

      function cambiarEstadoActividadDonante(idActividad, nuevoEstado) {
        const fd = new FormData();
        fd.append('accion', 'cambiar_estado');
        fd.append('id_actividad', idActividad);
        fd.append('estado', nuevoEstado);
        fetch('acciones/actividad-donante.php', { method: 'POST', body: fd })
          .then(r => r.json())
          .then(res => {
            if (res.success && currentDonanteId) {
              verFichaDonante(currentDonanteId);
            }
          });
      }

      function renderizarProximasVencidas() {
        const body = document.getElementById('fd_act_proximas_body');
        const countEl = document.getElementById('fd_act_pend_count');
        if (!body || !fdActData) return;

        const todasActs = fdActData.actividades || [];
        const tareas = todasActs.filter(a => a.Tipo === 'Tarea');
        const llamadas = todasActs.filter(a => a.Tipo === 'Llamada');
        const pendientes = tareas.filter(a => a.Estado !== 'Completada');

        const cTodos = document.getElementById('fd_tl_cnt_todos');
        const cTar = document.getElementById('fd_tl_cnt_tareas');
        const cLlam = document.getElementById('fd_tl_cnt_llamadas');
        if (cTodos) cTodos.textContent = todasActs.length;
        if (cTar) cTar.textContent = tareas.length;
        if (cLlam) cLlam.textContent = llamadas.length;

        if (countEl) {
          countEl.textContent = pendientes.length > 0 ? `${pendientes.length} pend.` : '';
          countEl.style.display = pendientes.length > 0 ? 'inline-block' : 'none';
        }
        const alertaBox = document.getElementById('fd_alerta_tareas_pendientes');
        const alertaTxt = document.getElementById('fd_alerta_tareas_texto');
        if (alertaBox && alertaTxt) {
          if (pendientes.length > 0) {
            const primerAsunto = pendientes[0].Asunto || '';
            alertaTxt.innerHTML = `<strong>Tienes ${pendientes.length} tarea${pendientes.length > 1 ? 's' : ''} pendiente${pendientes.length > 1 ? 's' : ''}</strong> con este donante${primerAsunto ? ': ' + escHtml(primerAsunto) : ''}`;
            alertaBox.classList.remove('d-none');
          } else {
            alertaBox.classList.add('d-none');
          }
        }

        const listaMostrar = todasActs
          .filter(a => fdActTlTab === 'todos' || a.Tipo === fdActTlTab)
          .slice()
          .sort((a, b) => {
            const aComp = a.Estado === 'Completada' ? 1 : 0;
            const bComp = b.Estado === 'Completada' ? 1 : 0;
            if (aComp !== bComp) return aComp - bComp;
            return new Date((b.FechaRegistro || '').replace(' ', 'T')) - new Date((a.FechaRegistro || '').replace(' ', 'T'));
          });

        if (listaMostrar.length === 0) {
          const msgVacio = fdActTlTab === 'Llamada'
            ? 'No hay llamadas registradas con este donante.'
            : (fdActTlTab === 'Tarea' ? 'No hay tareas agregadas para este donante.' : 'No hay tareas ni llamadas registradas todavía.');
          body.innerHTML = `
            <div class="text-center py-3 px-2">
              <div class="fw-semibold text-dark" style="font-size:13.5px;">${msgVacio}</div>
              <div class="text-muted" style="font-size:12.5px;">Usa "Nueva Tarea" o "Registrar Llamada" arriba para agregar una.</div>
            </div>`;
          return;
        }

        const hoyStr = new Date().toISOString().split('T')[0];
        let html = '<div class="d-flex flex-column gap-2">';
        listaMostrar.forEach(t => {
          const esLlamada = t.Tipo === 'Llamada';
          const estado = t.Estado || (esLlamada ? 'Completada' : 'No iniciada');
          const esCompletada = estado === 'Completada';
          const esEnCurso = estado === 'En curso';
          const vencida = !esLlamada && !esCompletada && t.FechaVencimiento && t.FechaVencimiento < hoyStr;

          const fechaLbl = esLlamada
            ? (t.FechaRegistro ? new Date(t.FechaRegistro.replace(' ', 'T')).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' }) : 'Registrada')
            : (t.FechaVencimiento ? new Date(t.FechaVencimiento + 'T00:00:00').toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' }) : 'Sin fecha límite');

          let estadoBadgeStyle = 'background:#f3e8ff;color:#721896;border:1px solid #e9d5ff;';
          let estadoIcon = 'bi-clock';
          if (esCompletada) {
            estadoBadgeStyle = 'background:#dcfce7;color:#166534;border:1px solid #bbf7d0;';
            estadoIcon = 'bi-check-circle-fill';
          } else if (esEnCurso) {
            estadoBadgeStyle = 'background:#dbeafe;color:#1d4ed8;border:1px solid #bfdbfe;';
            estadoIcon = 'bi-arrow-repeat';
          }

          html += `
            <div class="d-flex align-items-start justify-content-between gap-2 p-2 rounded border ${vencida ? 'border-danger bg-danger bg-opacity-10' : 'bg-white'}">
              <div class="d-flex align-items-start gap-2" style="min-width:0;">
                <div class="sf-timeline-dot ${esLlamada ? 'sf-dot-llamada' : 'sf-dot-tarea'} mt-1" style="width:26px;height:26px;font-size:12px;">
                  <i class="bi ${esLlamada ? 'bi-telephone-fill' : 'bi-check2-square'}"></i>
                </div>
                <div style="min-width:0;">
                  <div class="fw-semibold text-dark" style="font-size:13.5px;">${escHtml(t.Asunto)}</div>
                  ${t.Descripcion ? `<div class="text-muted" style="font-size:12.5px;">${escHtml(t.Descripcion)}</div>` : ''}
                  <div class="mt-1 d-flex flex-wrap gap-1 align-items-center">
                    <span class="badge" style="${estadoBadgeStyle}font-size:11.5px;white-space:nowrap;">
                      <i class="bi ${estadoIcon} me-1"></i>${escHtml(estado)}
                    </span>
                    <span class="badge ${vencida ? 'bg-danger' : 'bg-light text-dark border'}" style="font-size:11.5px;white-space:nowrap;">
                      <i class="bi bi-calendar-event me-1"></i>${esLlamada ? 'Fecha: ' : (vencida ? 'Vencida: ' : 'Vence: ')}${escHtml(fechaLbl)}
                    </span>
                    ${t.AsignadoNombre ? `<span class="badge bg-light text-secondary border" style="font-size:11.5px;white-space:nowrap;"><i class="bi bi-person me-1"></i>${escHtml(t.AsignadoNombre)}</span>` : ''}
                  </div>
                </div>
              </div>
              <div class="d-flex align-items-center gap-1 flex-shrink-0">
                ${!esLlamada ? `
                  <select class="form-select form-select-sm py-1 ps-2 pe-4" style="width:auto;min-width:116px;font-size:12px;" onchange="cambiarEstadoActividadDonante(${t.ID_Actividad}, this.value)" title="Cambiar estado de la tarea">
                    <option value="No iniciada" ${estado === 'No iniciada' ? 'selected' : ''}>No iniciada</option>
                    <option value="En curso" ${estado === 'En curso' ? 'selected' : ''}>En curso</option>
                    <option value="En espera" ${estado === 'En espera' ? 'selected' : ''}>En espera</option>
                    <option value="Aplazada" ${estado === 'Aplazada' ? 'selected' : ''}>Aplazada</option>
                    <option value="Completada" ${estado === 'Completada' ? 'selected' : ''}>Completada</option>
                  </select>
                ` : ''}
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" style="font-size:12px;" onclick="eliminarActividadDonante(${t.ID_Actividad})" title="Eliminar">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </div>`;
        });
        html += '</div>';
        body.innerHTML = html;
      }

      function renderizarActividadTimeline() {
        const container = document.getElementById('fd_act_timeline_container');
        const filtro = document.getElementById('fd_act_filtro') ? document.getElementById('fd_act_filtro').value : 'todos';
        if (!container || !fdActData) return;

        const items = [];

        // 1. Correos enviados (donaciones_mensajes)
        (fdActData.mensajes || []).forEach(m => {
          items.push({
            categoria: 'correo',
            fechaRaw: m.FechaRegistro || '',
            titulo: m.Asunto || 'Correo enviado',
            subtitulo: m.TipoMensaje ? `Correo (${m.TipoMensaje})` : 'Correo electrónico',
            detalle: m.Mensaje || '',
            extra: m.ArchivoAdjunto ? `Adjunto: ${m.ArchivoAdjunto}` : '',
            dotClass: 'sf-dot-correo',
            icon: 'bi-envelope-fill',
            idActividad: null
          });
        });

        // 2. Actividades (Tareas completadas y Llamadas)
        (fdActData.actividades || []).forEach(a => {
          if (a.Tipo === 'Tarea' && a.Estado !== 'Completada') return; // Las pendientes están en Próximas y Vencidas
          const esLlamada = a.Tipo === 'Llamada';
          items.push({
            categoria: esLlamada ? 'llamada' : 'tarea',
            fechaRaw: a.FechaRegistro || '',
            titulo: a.Asunto || a.Tipo,
            subtitulo: esLlamada
              ? 'Llamada registrada'
              : `Tarea completada${a.AsignadoNombre ? ' • Asignado a: ' + a.AsignadoNombre : ''}`,
            detalle: a.Descripcion || '',
            extra: a.FechaVencimiento ? `Fecha: ${a.FechaVencimiento}` : '',
            dotClass: esLlamada ? 'sf-dot-llamada' : 'sf-dot-tarea',
            icon: esLlamada ? 'bi-telephone-fill' : 'bi-check-circle-fill',
            idActividad: a.ID_Actividad
          });
        });

        // 3. Donativos recibidos
        (fdActData.donativos || []).forEach(d => {
          const monto = Number(d.MontoDonacion || 0);
          const tituloDon = monto > 0
            ? `Donativo recibido: $${monto.toLocaleString('es-MX', { minimumFractionDigits: 2 })}`
            : `Donativo en especie (${d.TipoDonacion || 'Especie'})`;
          items.push({
            categoria: 'donativo',
            fechaRaw: d.FechaDonacion || '',
            titulo: tituloDon,
            subtitulo: `Método: ${d.TipoDonacion || 'N/D'}`,
            detalle: d.DescripcionEspecie || 'Aportación registrada en el padrón de donantes.',
            extra: '',
            dotClass: 'sf-dot-donativo',
            icon: 'bi-cash-coin',
            idActividad: null
          });
        });

        const filtrados = items.filter(it => filtro === 'todos' || it.categoria === filtro);
        filtrados.sort((a, b) => new Date(b.fechaRaw.replace(' ', 'T')) - new Date(a.fechaRaw.replace(' ', 'T')));

        if (filtrados.length === 0) {
          container.innerHTML = `
            <div class="text-center py-4 text-muted" style="font-size:13px;">
              <i class="bi bi-clock-history fs-3 d-block mb-1 opacity-50"></i>
              No hay registros en la línea de tiempo para este filtro.
            </div>`;
          return;
        }

        const totalItems = filtrados.length;
        const totalPaginas = Math.max(1, Math.ceil(totalItems / FD_ACT_POR_PAGINA));
        if (fdActPagina > totalPaginas) fdActPagina = totalPaginas;
        if (fdActPagina < 1) fdActPagina = 1;
        const inicio = (fdActPagina - 1) * FD_ACT_POR_PAGINA;
        const pagItems = filtrados.slice(inicio, inicio + FD_ACT_POR_PAGINA);

        const ahora = new Date();
        const mesActualKey = `${ahora.getFullYear()}-${String(ahora.getMonth() + 1).padStart(2, '0')}`;
        const grupos = {};
        const ordenGrupos = [];

        pagItems.forEach(it => {
          const dt = it.fechaRaw ? new Date(it.fechaRaw.replace(' ', 'T')) : new Date();
          const validDt = isNaN(dt.getTime()) ? new Date() : dt;
          const key = `${validDt.getFullYear()}-${String(validDt.getMonth() + 1).padStart(2, '0')}`;
          if (!grupos[key]) {
            const mesNombre = validDt.toLocaleDateString('es-MX', { month: 'long' });
            grupos[key] = {
              key,
              label: `${mesNombre} • ${validDt.getFullYear()}`,
              esEsteMes: key === mesActualKey,
              items: []
            };
            ordenGrupos.push(key);
          }
          grupos[key].items.push({ ...it, dt: validDt });
        });

        let html = '';
        ordenGrupos.forEach((key, gIdx) => {
          const grp = grupos[key];
          const grpCollapseId = `sf_grp_${key.replace('-', '_')}`;
          html += `
            <div class="mb-2">
              <div class="sf-act-section-hdr justify-content-between" data-bs-toggle="collapse" data-bs-target="#${grpCollapseId}">
                <span><i class="bi bi-chevron-down me-1"></i> ${escHtml(grp.label)}</span>
                ${grp.esEsteMes ? '<span class="text-dark fw-bold" style="font-size:12px;">Este mes</span>' : ''}
              </div>
              <div id="${grpCollapseId}" class="collapse show pt-2">
                <div class="sf-timeline-wrap">`;

          grp.items.forEach((it, idx) => {
            const itemCollapseId = `sf_item_${gIdx}_${idx}`;
            const horaStr = it.dt.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
            const fechaCorta = it.dt.toLocaleDateString('es-MX', { day: '2-digit', month: 'short' });
            const esHoy = it.dt.toDateString() === ahora.toDateString();
            const tiempoLbl = esHoy ? `${horaStr} | Hoy` : `${fechaCorta} • ${horaStr}`;

            html += `
              <div class="sf-timeline-item">
                <div class="sf-timeline-dot ${it.dotClass}">
                  <i class="bi ${it.icon}"></i>
                </div>
                <div class="d-flex justify-content-between align-items-start gap-2">
                  <div class="flex-grow-1" style="min-width:0;">
                    <div class="d-flex align-items-center gap-1">
                      <button type="button" class="btn btn-link p-0 text-decoration-none text-secondary sf-item-toggle" data-bs-toggle="collapse" data-bs-target="#${itemCollapseId}" style="font-size:12px;" title="Ver detalle">
                        <i class="bi bi-chevron-right"></i>
                      </button>
                      <a href="javascript:void(0)" class="fw-semibold text-decoration-none text-truncate" style="color:var(--ges-purple);font-size:14.5px;" data-bs-toggle="collapse" data-bs-target="#${itemCollapseId}">
                        ${escHtml(it.titulo)}
                      </a>
                    </div>
                    <div class="text-muted ps-3" style="font-size:13px;">${escHtml(it.subtitulo)}</div>
                    <div id="${itemCollapseId}" class="collapse sf-item-body ps-3 mt-1">
                      <div class="p-2 rounded bg-light border" style="font-size:13px;white-space:pre-line;">
                        ${escHtml(it.detalle || 'Sin descripción adicional.')}
                        ${it.extra ? `<div class="mt-1 text-primary fw-semibold" style="font-size:12px;"><i class="bi bi-paperclip me-1"></i>${escHtml(it.extra)}</div>` : ''}
                      </div>
                    </div>
                  </div>
                  <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <span class="text-muted" style="font-size:12px;white-space:nowrap;">${escHtml(tiempoLbl)}</span>
                    ${it.idActividad ? `
                      <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" style="font-size:11px;" onclick="eliminarActividadDonante(${it.idActividad})" title="Eliminar actividad">
                        <i class="bi bi-trash"></i>
                      </button>` : ''}
                  </div>
                </div>
              </div>`;
          });

          html += `
                </div>
              </div>
            </div>`;
        });

        if (totalPaginas > 1) {
          const fin = Math.min(inicio + pagItems.length, totalItems);
          let pagHtml = `
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 mt-2 border-top">
              <small class="text-muted" style="font-size:.75rem;">Mostrando ${inicio + 1}–${fin} de ${totalItems}</small>
              <nav aria-label="Paginación de actividad">
                <ul class="pagination pagination-sm mb-0">
                  <li class="page-item ${fdActPagina <= 1 ? 'disabled' : ''}">
                    <button type="button" class="page-link" onclick="cambiarPaginaActividad(${fdActPagina - 1})" aria-label="Anterior">&laquo;</button>
                  </li>`;
          for (let p = 1; p <= totalPaginas; p++) {
            const activo = p === fdActPagina;
            pagHtml += `
                  <li class="page-item ${activo ? 'active' : ''}">
                    <button type="button" class="page-link" style="${activo ? 'background-color:#721896;border-color:#721896;color:#fff;' : 'color:#374151;'}" onclick="cambiarPaginaActividad(${p})">${p}</button>
                  </li>`;
          }
          pagHtml += `
                  <li class="page-item ${fdActPagina >= totalPaginas ? 'disabled' : ''}">
                    <button type="button" class="page-link" onclick="cambiarPaginaActividad(${fdActPagina + 1})" aria-label="Siguiente">&raquo;</button>
                  </li>
                </ul>
              </nav>
            </div>`;
          html += pagHtml;
        }

        container.innerHTML = html;
      }

      function cambiarPaginaActividad(p) {
        fdActPagina = p;
        renderizarActividadTimeline();
      }

      function toggleAmpliarTodoActividad() {
        fdActTodoAmpliado = !fdActTodoAmpliado;
        const lbl = document.getElementById('fd_act_ampliar_lbl');
        if (lbl) lbl.textContent = fdActTodoAmpliado ? 'Contraer todo' : 'Ampliar todo';

        document.querySelectorAll('#fd_act_timeline_container .sf-item-body').forEach(el => {
          const inst = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
          if (fdActTodoAmpliado) inst.show();
          else inst.hide();
        });
      }

      function confirmarEliminar(id, nombre) {
        Swal.fire({
          title: '¿Eliminar donante?',
          text: `Se eliminará el donante "${nombre}". Esta acción no se puede deshacer.`,
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#d33',
          cancelButtonColor: '#6c757d',
          confirmButtonText: 'Sí, eliminar',
          cancelButtonText: 'Cancelar'
        }).then((result) => {
          if (result.isConfirmed) {
            window.location.href = `acciones/eliminar-donante.php?id=${id}`;
          }
        });
      }

      // Mensajes SweetAlert2 de URL
      const urlParams = new URLSearchParams(window.location.search);
      if (urlParams.get('status') === 'deleted') {
        Swal.fire({ icon: 'success', title: 'Eliminado', text: 'El donante fue eliminado correctamente.', timer: 2500, showConfirmButton: false });
      } else if (urlParams.get('status') === 'saved') {
        Swal.fire({ icon: 'success', title: 'Guardado', text: 'Los datos del donante se guardaron con éxito.', timer: 2500, showConfirmButton: false });
      } else if (urlParams.get('status') === 'status_updated') {
        Swal.fire({ icon: 'success', title: 'Actualizado', text: 'El estado del donante fue actualizado.', timer: 2500, showConfirmButton: false });
      } else if (urlParams.get('status') === 'sent') {
        Swal.fire({ icon: 'success', title: '¡Correo Enviado!', text: 'El mensaje fue enviado exitosamente.', timer: 2500, showConfirmButton: false });
      } else if (urlParams.get('status') === 'error') {
        Swal.fire({ icon: 'error', title: 'Error', text: urlParams.get('msg') || 'Ocurrió un error en la operación.' });
      }

      // Abrir ficha automáticamente si viene desde una tarea del panel principal
      const verDonanteParam = urlParams.get('ver_donante');
      if (verDonanteParam && /^\d+$/.test(verDonanteParam)) {
        verFichaDonante(parseInt(verDonanteParam, 10));
        if (urlParams.get('tab') === 'actividad') {
          const tabActBtn = document.getElementById('tab-ficha-actividad');
          if (tabActBtn) bootstrap.Tab.getOrCreateInstance(tabActBtn).show();
        }
      }
    </script>
  </body>
</html>

