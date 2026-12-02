<?php
date_default_timezone_set('America/Mexico_City');
require_once __DIR__ . '/seccion.php';
require_once __DIR__ . '/../../db/config.php';

// Validar y recibir filtros
$fechaInicio = isset($_GET['fecha_inicio']) && !empty($_GET['fecha_inicio']) ? trim($_GET['fecha_inicio']) : null;
$fechaFin = isset($_GET['fecha_fin']) && !empty($_GET['fecha_fin']) ? trim($_GET['fecha_fin']) : null;
$metodo = isset($_GET['metodo']) && !empty($_GET['metodo']) ? trim($_GET['metodo']) : null;
$idDonante = isset($_GET['id_donante']) && is_numeric($_GET['id_donante']) ? (int)$_GET['id_donante'] : null;

// Construir condiciones SQL
$where = [];
$params = [];

if ($fechaInicio) {
    $where[] = "DATE(d.FechaDonacion) >= :fecha_inicio";
    $params[':fecha_inicio'] = $fechaInicio;
}
if ($fechaFin) {
    $where[] = "DATE(d.FechaDonacion) <= :fecha_fin";
    $params[':fecha_fin'] = $fechaFin;
}
if ($metodo) {
    $where[] = "d.TipoDonacion = :metodo";
    $params[':metodo'] = $metodo;
}
if ($idDonante) {
    $where[] = "d.ID_Donante = :id_donante";
    $params[':id_donante'] = $idDonante;
}

$whereSQL = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";

try {
    $sql = "
        SELECT d.ID_Donativo, d.MontoDonacion, d.TipoDonacion, d.DescripcionEspecie, d.FechaDonacion,
               CONCAT(dn.Nombre, ' ', dn.ApellidoPaterno, ' ', COALESCE(dn.ApellidoMaterno, '')) AS NombreDonante,
               dn.Email, dn.Telefono, dn.RFC
        FROM donativos d
        LEFT JOIN donantes dn ON d.ID_Donante = dn.ID_Donante
        $whereSQL
        ORDER BY 
            CASE WHEN dn.Nombre IS NULL OR TRIM(dn.Nombre) = '' THEN 1 ELSE 0 END,
            TRIM(dn.Nombre) ASC,
            TRIM(dn.ApellidoPaterno) ASC,
            TRIM(COALESCE(dn.ApellidoMaterno, '')) ASC,
            d.FechaDonacion DESC,
            d.ID_Donativo DESC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $donativos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalRecaudado = 0;
    $totalDonativos = count($donativos);
    $totalEspecie = 0;
    $desgloseMetodos = [];
    $donativosAgrupados = [];

    $prioridadCategorias = [
        'Efectivo' => 1,
        'Transferencia Bancaria' => 2,
        'Transferencia' => 2,
        'PayPal' => 3,
        'Tarjeta de Crédito / Débito' => 4,
        'Tarjeta' => 4,
        'Depósito en Ventanilla' => 5,
        'Depósito' => 5,
        'Cheques' => 6,
        'Cheque' => 6,
        'Autogestivo' => 7,
        'Otro' => 8,
        'En Especie' => 9,
        'Bienes / Mobiliario' => 10,
    ];

    foreach ($donativos as $item) {
        $monto = (float)$item['MontoDonacion'];
        $tipo = trim($item['TipoDonacion'] ?? '');
        if ($tipo === '') {
            $tipo = 'No especificado';
        }
        $esEspecieItem = ($tipo === 'En Especie' || $tipo === 'Bienes / Mobiliario' || $monto <= 0 || !empty($item['DescripcionEspecie']));

        if ($esEspecieItem) {
            $totalEspecie++;
            $montoSuma = 0;
        } else {
            $totalRecaudado += $monto;
            $montoSuma = $monto;
        }

        if (!isset($desgloseMetodos[$tipo])) {
            $desgloseMetodos[$tipo] = ['cantidad' => 0, 'monto' => 0, 'es_especie' => $esEspecieItem];
        }
        $desgloseMetodos[$tipo]['cantidad']++;
        $desgloseMetodos[$tipo]['monto'] += $montoSuma;

        if (!isset($donativosAgrupados[$tipo])) {
            $donativosAgrupados[$tipo] = [
                'nombre' => $tipo,
                'es_especie' => $esEspecieItem,
                'items' => [],
                'subtotal' => 0,
                'cantidad' => 0
            ];
        }
        $donativosAgrupados[$tipo]['items'][] = $item;
        $donativosAgrupados[$tipo]['subtotal'] += $montoSuma;
        $donativosAgrupados[$tipo]['cantidad']++;
    }

    uksort($donativosAgrupados, function($a, $b) use ($prioridadCategorias) {
        $pA = $prioridadCategorias[$a] ?? 50;
        $pB = $prioridadCategorias[$b] ?? 50;
        if ($pA === $pB) {
            return strcmp($a, $b);
        }
        return $pA <=> $pB;
    });

} catch (PDOException $e) {
    die("Error al consultar datos para la vista previa: " . $e->getMessage());
}

$textoPeriodo = "Historial General Acumulado";
if ($fechaInicio && $fechaFin) {
    $textoPeriodo = "Del " . date('d/m/Y', strtotime($fechaInicio)) . " al " . date('d/m/Y', strtotime($fechaFin));
} elseif ($fechaInicio) {
    $textoPeriodo = "A partir del " . date('d/m/Y', strtotime($fechaInicio));
} elseif ($fechaFin) {
    $textoPeriodo = "Hasta el " . date('d/m/Y', strtotime($fechaFin));
}

$queryPDF = http_build_query([
    'fecha_inicio' => $fechaInicio,
    'fecha_fin'    => $fechaFin,
]);

// Particionado físico oficial en Hojas Carta (idéntico a la lógica milimétrica de TCPDF)
$alturaUsablePagina = 227; // mm útiles en Carta (279.4mm - margen superior 34mm - margen inferior 18mm)
$alturaIntroHoja1 = 25 + 22 + (!empty($desgloseMetodos) ? (10 + count($desgloseMetodos) * 7) : 0) + 10;
$alturaDisponible = $alturaUsablePagina - $alturaIntroHoja1; // ~139mm disponibles en Hoja 1

$paginas = [];
$paginaActual = 1;
$paginas[$paginaActual] = [
    'es_primera' => true,
    'categorias' => []
];

if (!empty($donativosAgrupados)) {
    foreach ($donativosAgrupados as $catNombre => $catData) {
        $altoTabla = 32 + (count($catData['items']) * 8); // en mm
        
        // Si la tabla no cabe en la hoja actual y ya tenemos al menos una categoría en esta hoja
        if ($altoTabla > $alturaDisponible && !empty($paginas[$paginaActual]['categorias'])) {
            $paginaActual++;
            $alturaDisponible = $alturaUsablePagina;
            $paginas[$paginaActual] = [
                'es_primera' => false,
                'categorias' => []
            ];
        }
        
        $paginas[$paginaActual]['categorias'][$catNombre] = $catData;
        $alturaDisponible -= $altoTabla;
    }
}
$totalPaginas = count($paginas);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Vista Previa del Reporte de Donativos</title>
  <link rel="stylesheet" href="../../assets/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body {
      background-color: #4a4f55;
      margin: 0;
      padding: 16px 10px 40px;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    }
    .sheet-page {
      max-width: 816px;
      margin: 0 auto 32px auto;
    }
    .sheet-page-indicator {
      max-width: 816px;
      margin: 0 auto 6px auto;
    }
    .sheet-content-box {
      background: #ffffff;
      width: 100%;
      min-height: 1056px; /* Proporción estándar Carta a 96 DPI (8.5 x 11 in) */
      padding: 26px 9.26% 65px 9.26%; /* Margen oficial del PDF: 20mm = 9.26% a los lados */
      box-shadow: 0 6px 24px rgba(0, 0, 0, 0.32), 0 0 1px rgba(0, 0, 0, 0.18);
      border-radius: 3px;
      color: #1e293b;
      box-sizing: border-box;
      position: relative;
    }
    .sheet-body {
      width: 100%;
    }
    .sheet-header {
      margin-bottom: 14px;
      padding-bottom: 10px;
      border-bottom: 1.5px solid #e6dcf0;
    }
    .sheet-header-img {
      width: 100%;
      height: auto;
      aspect-ratio: 1500 / 190;
      object-fit: contain;
      display: block;
    }
    .report-title-block {
      text-align: center;
      margin-bottom: 14px;
    }
    .report-title-main {
      color: #4a1560;
      font-size: 1.04rem;
      font-weight: 700;
      letter-spacing: 0.6px;
      text-transform: uppercase;
      margin: 0 0 6px 0;
    }
    .report-meta-strip {
      display: inline-block;
      background-color: #f8f5fa;
      border: 1px solid #e6dcf0;
      border-radius: 4px;
      padding: 5px 14px;
      font-size: 0.76rem;
      color: #475569;
    }
    .report-meta-strip strong {
      color: #4a1560;
    }
    .kpi-box {
      background-color: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 5px;
      padding: 9px 8px;
      text-align: center;
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .kpi-box-recaudado {
      border-top: 3px solid #15803d;
      background-color: #fbfefc;
    }
    .kpi-box-aportaciones {
      border-top: 3px solid #721896;
      background-color: #fcfafd;
    }
    .kpi-box-especie {
      border-top: 3px solid #b45309;
      background-color: #fffdf7;
    }
    .kpi-label {
      font-size: 0.68rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: #64748b;
      display: block;
      margin-bottom: 2px;
    }
    .kpi-value {
      font-size: 1.18rem;
      font-weight: 700;
      line-height: 1.2;
    }
    .section-title-resumen {
      color: #4a1560;
      font-size: 0.82rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.45px;
      margin-bottom: 7px;
      padding-left: 8px;
      border-left: 3px solid #4a1560;
    }
    .table-resumen {
      border: 1px solid #dfd2ea !important;
      font-size: 0.78rem;
      margin-bottom: 16px;
    }
    .table-resumen thead th {
      background-color: #4a1560 !important;
      color: #ffffff !important;
      font-weight: 600;
      padding: 6px 10px;
      border: none;
      font-size: 0.76rem;
      letter-spacing: 0.2px;
    }
    .table-resumen tbody tr:nth-child(even) td {
      background-color: #faf7fc;
    }
    .table-resumen tbody td {
      padding: 6px 10px;
      vertical-align: middle;
      border-bottom: 1px solid #ede6f3;
      font-size: 0.78rem;
      color: #1e293b;
    }
    .section-title-detalle {
      color: #5e177f;
      font-size: 0.82rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.45px;
      margin-top: 8px;
      margin-bottom: 8px;
      padding-left: 8px;
      border-left: 3px solid #721896;
    }
    .category-banner {
      background-color: #f6f1fa;
      border: 1px solid #dfd2ea;
      border-left: 4px solid #721896;
      padding: 6px 10px;
      margin-top: 10px;
      margin-bottom: 0px;
      border-top-left-radius: 3px;
      border-top-right-radius: 3px;
    }
    .table-categoria {
      border: 1px solid #dfd2ea !important;
      font-size: 0.78rem;
      margin-bottom: 14px;
      border-top: none !important;
    }
    .table-categoria thead th {
      background-color: #5e177f !important;
      color: #ffffff !important;
      font-weight: 600;
      padding: 6px 10px;
      border: none;
      font-size: 0.76rem;
      letter-spacing: 0.2px;
    }
    .table-categoria tbody td {
      padding: 6px 10px;
      vertical-align: middle;
      font-size: 0.78rem;
      color: #1e293b;
    }
    .badge-subtotal-monto {
      background-color: #ecfdf5;
      color: #166534;
      border: 1px solid #bbf7d0;
      font-weight: 700;
      font-size: 0.74rem;
      padding: 3px 8px;
      border-radius: 4px;
    }
    .badge-subtotal-especie {
      background-color: #fffbeb;
      color: #92400e;
      border: 1px solid #fde68a;
      font-weight: 600;
      font-size: 0.74rem;
      padding: 3px 8px;
      border-radius: 4px;
    }
    .gran-total-banner {
      background-color: #4a1560;
      border-left: 5px solid #c084fc;
      color: #ffffff;
      padding: 11px 15px;
      border-radius: 4px;
      margin-top: 16px;
      margin-bottom: 12px;
    }
    .sheet-footer {
      border-top: 1px solid #e6dcf0;
      font-size: 0.72rem;
      color: #64748b;
      text-align: center;
      padding-top: 8px;
      position: absolute;
      bottom: 22px;
      left: 9.26%;
      right: 9.26%;
    }
    @media print {
      body { background: transparent !important; padding: 0 !important; margin: 0 !important; }
      .sheet-page { margin: 0 !important; page-break-after: always !important; break-after: page !important; max-width: 100% !important; }
      .sheet-content-box { box-shadow: none !important; border-radius: 0 !important; padding: 20mm 20mm !important; min-height: 100vh !important; }
      .no-print { display: none !important; }
    }
  </style>
</head>
<body>

  <!-- Barra de utilidades superior de la vista previa -->
  <div class="no-print d-flex justify-content-between align-items-center mb-3 mx-auto" style="max-width: 816px;">
    <div class="d-flex align-items-center gap-2">
    
      <span class="text-white-50 small d-none d-sm-inline">
        <?= count($donativos) ?> registro(s)
      </span>
    </div>
    
  </div>

  <?php 
    $imgMembrete = file_exists(__DIR__ . '/../../assets/img/membrete_header_carta.jpg') 
        ? '../../assets/img/membrete_header_carta.jpg' 
        : '../../assets/img/membrete_header.jpg';
  ?>

  <!-- Hojas Oficiales del Documento (Generadas con lógica milimétrica de TCPDF) -->
  <?php foreach ($paginas as $numPag => $infoPag): ?>
    <div class="sheet-page mb-4">
      <div class="sheet-page-indicator no-print d-flex justify-content-between align-items-center mb-2 px-1">
        <span class="badge bg-secondary-subtle text-secondary border px-2 py-1 shadow-sm">
          <i class="bi bi-file-earmark-text me-1"></i> Hoja <?= $numPag ?>
      </div>

      <div class="sheet-content-box">
        <!-- Encabezado Institucional (en todas las hojas) -->
        <div class="sheet-header mb-3">   
          <img src="<?= $imgMembrete ?>" alt="Membrete GESMujer" class="sheet-header-img">
        </div>

        <div class="sheet-body">
          <?php if ($infoPag['es_primera']): ?>
            <!-- Título y Periodo -->
            <div class="report-title-block">
              <h5 class="report-title-main">
                Reporte Ejecutivo de Donativos y Aportaciones
              </h5>
              <div class="report-meta-strip">
                <span><strong>Periodo:</strong> <?= htmlspecialchars($textoPeriodo) ?></span>
                <span class="mx-2 text-muted">|</span>
                <span><strong>Emisión:</strong> <?= date('d/m/Y h:i A') ?></span>
              </div>
            </div>

            <!-- Tarjetas Métricas KPI -->
            <div class="row g-2 mb-3">
              <div class="col-4">
                <div class="kpi-box kpi-box-recaudado">
                  <span class="kpi-label">Total Recaudado</span>
                  <span class="kpi-value" style="color: #15803d;">$<?= number_format($totalRecaudado, 2) ?></span>
                </div>
              </div>
              <div class="col-4">
                <div class="kpi-box kpi-box-aportaciones">
                  <span class="kpi-label">Aportaciones</span>
                  <span class="kpi-value" style="color: #5e177f;"><?= $totalDonativos ?></span>
                </div>
              </div>
              <div class="col-4">
                <div class="kpi-box kpi-box-especie">
                  <span class="kpi-label">En Especie / Bienes</span>
                  <span class="kpi-value" style="color: #b45309;"><?= $totalEspecie ?></span>
                </div>
              </div>
            </div>

            <!-- Resumen por método si hay datos -->
            <?php if (!empty($desgloseMetodos)): ?>
              <div class="mb-3">
                <h6 class="section-title-resumen">
                  <i class="bi bi-pie-chart-fill me-1"></i> 1. Resumen Consolidado por Método de Pago
                </h6>
                <div class="table-responsive">
                  <table class="table table-sm table-resumen align-middle mb-0">
                    <thead>
                      <tr>
                        <th style="width: 46%;">Método / Tipo</th>
                        <th class="text-center" style="width: 24%;">Cantidad de Aportaciones</th>
                        <th class="text-end" style="width: 30%;">Subtotal Acumulado ($ MXN)</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($desgloseMetodos as $nombreMet => $dMet): ?>
                        <tr>
                          <td><?= htmlspecialchars($nombreMet) ?></td>
                          <td class="text-center"><?= $dMet['cantidad'] ?></td>
                          <td class="text-end fw-bold">
                            <?php if (!empty($dMet['es_especie'])): ?>
                              <span class="text-warning-emphasis fst-italic">En especie (Bienes)</span>
                            <?php else: ?>
                              $<?= number_format($dMet['monto'], 2) ?>
                            <?php endif; ?>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            <?php endif; ?>

            <!-- Título de Detalle -->
            <div class="mb-2">
              <h6 class="section-title-detalle">
                <i class="bi bi-layers-fill me-1"></i> 2. Detalle Individual de Aportaciones por Categoría
              </h6>
            </div>
          <?php endif; ?>

          <?php if (empty($donativos)): ?>
            <div class="text-center py-5 border border-dashed rounded-3 text-muted">
              <i class="bi bi-inbox fs-2 d-block mb-2 text-secondary"></i>
              No se encontraron registros de donativos en el periodo seleccionado.
            </div>
          <?php else: ?>
            <?php foreach ($infoPag['categorias'] as $catNombre => $catData): ?>
              <!-- Categoría Individual -->
              <div class="mb-3">
                <div class="category-banner d-flex justify-content-between align-items-center">
                  <div>
                    <strong class="text-uppercase" style="color: #4a1560; font-size: 0.84rem; letter-spacing: 0.25px;">
                      <i class="bi bi-tag-fill me-1" style="color: #721896;"></i> Categoría: <?= htmlspecialchars($catNombre) ?>
                    </strong>
                    <span class="text-muted small ms-1">(<?= $catData['cantidad'] ?> <?= $catData['cantidad'] === 1 ? 'aportación' : 'aportaciones' ?>)</span>
                  </div>
                  <div>
                    <?php if ($catData['es_especie']): ?>
                      <span class="badge-subtotal-especie">
                        En Especie / Bienes
                      </span>
                    <?php else: ?>
                      <span class="badge-subtotal-monto">
                        Subtotal: $<?= number_format($catData['subtotal'], 2) ?> MXN
                      </span>
                    <?php endif; ?>
                  </div>
                </div>

                <div class="table-responsive">
                  <table class="table table-hover table-categoria align-middle mb-0">
                    <thead>
                      <tr>
                        <th style="width: 26%;" class="text-center">Fecha y Hora</th>
                        <th style="width: 48%;">Donante / Benefactor</th>
                        <th style="width: 26%;" class="text-end"><?= $catData['es_especie'] ? 'Descripción del Bien' : 'Monto Aportado' ?></th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php 
                        $ultimoDonante = null;
                        $altRow = false;
                        foreach ($catData['items'] as $d): 
                          $donanteActual = trim($d['NombreDonante'] ?: 'Anónimo / No asignado');
                          $esNuevoDonante = ($ultimoDonante !== null && $ultimoDonante !== $donanteActual);
                          $ultimoDonante = $donanteActual;
                          $bgRow = $altRow ? 'background-color: #fcfafd;' : 'background-color: #ffffff;';
                          $altRow = !$altRow;
                          $estiloFila = $bgRow . ($esNuevoDonante ? ' border-top: 1.5px solid #c4a5d8;' : ' border-top: 1px solid #efe9f4;');

                          $fechaFormateada = !empty($d['FechaDonacion']) ? date('d/m/Y h:i A', strtotime($d['FechaDonacion'])) : 'Sin fecha';
                          $esEspecieFila = ($d['TipoDonacion'] === 'En Especie' || $d['TipoDonacion'] === 'Bienes / Mobiliario' || (float)$d['MontoDonacion'] <= 0);
                      ?>
                        <tr style="<?= $estiloFila ?>">
                          <td class="text-center small text-secondary"><?= $fechaFormateada ?></td>
                          <td>
                            <strong class="d-block" style="color: #1e293b;"><?= htmlspecialchars($donanteActual) ?></strong>
                            <?php if (!empty($d['RFC'])): ?>
                              <small class="text-muted" style="font-size:0.73rem;">RFC: <?= htmlspecialchars($d['RFC']) ?></small>
                            <?php endif; ?>
                          </td>
                          <td class="text-end">
                            <?php if (!$esEspecieFila && (float)$d['MontoDonacion'] > 0): ?>
                              <strong style="color: #166534;">$<?= number_format((float)$d['MontoDonacion'], 2) ?></strong>
                            <?php else: ?>
                              <span class="fst-italic small" style="color: #92400e;"><?= htmlspecialchars($d['DescripcionEspecie'] ?: 'En especie') ?></span>
                            <?php endif; ?>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                      
                      <tr style="background-color: #f3ecf8; border-top: 1.5px solid #d5c1e4; font-weight: bold;">
                        <td colspan="2" class="text-end" style="color: #4a1560;">
                          SUBTOTAL EN <?= htmlspecialchars($catNombre) ?>:
                        </td>
                        <td class="text-end" style="color: <?= $catData['es_especie'] ? '#92400e' : '#166534' ?>;">
                          <?= $catData['es_especie'] ? $catData['cantidad'] . ' aportación(es) en especie' : '$' . number_format($catData['subtotal'], 2) . ' MXN' ?>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            <?php endforeach; ?>

            <?php if ($numPag === $totalPaginas): ?>
              <!-- Gran Total en la última página -->
              <div class="gran-total-banner d-flex justify-content-between align-items-center shadow-sm">
                <div>
                  <span class="text-uppercase fw-bold" style="font-size: 0.92rem;">
                    Gran Total General Acumulado en el Periodo (<?= $totalDonativos ?> aportaciones)
                  </span>
                  <?php if ($totalEspecie > 0): ?>
                    <small class="d-block text-white-50" style="font-size: 0.76rem;">
                      Incluye <?= $totalEspecie ?> aportación(es) en especie / bienes materiales.
                    </small>
                  <?php endif; ?>
                </div>
                <div class="fs-4 fw-bold text-end">
                  $<?= number_format($totalRecaudado, 2) ?> <small class="fs-6 fw-normal text-white-50">MXN</small>
                </div>
              </div>
            <?php endif; ?>

          <?php endif; ?>
        </div>

        <!-- Pie Institucional Oficial (Idéntico al PDF en cada hoja) -->
        <div class="sheet-footer">
          SYSGES GESMujer &bull; Grupo de Estudios sobre la Mujer &quot;Rosario Castellanos&quot; A.C. &bull; P&aacute;gina <?= $numPag ?> de <?= $totalPaginas ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

</body>
</html>
