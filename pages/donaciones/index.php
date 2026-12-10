<?php
require_once __DIR__ . '/seccion.php';
require_once __DIR__ . '/../../db/config.php';
require_once __DIR__ . '/acciones/servicio-correo.php';

// Procesar felicitaciones automáticas de cumpleaños del día
procesarCumpleanosAutomaticos($conn);

// Consultas estadísticas
try {
    // Total recaudado
    $stmtTotal = $conn->query("SELECT COALESCE(SUM(MontoDonacion), 0) as total FROM donativos");
    $totalRecaudado = (float)$stmtTotal->fetchColumn();

    // Total de donantes
    $stmtDonantes = $conn->query("SELECT COUNT(*) FROM donantes");
    $totalDonantes = (int)$stmtDonantes->fetchColumn();

    // Total de donativos
    $stmtDonativosCount = $conn->query("SELECT COUNT(*) FROM donativos");
    $totalDonativos = (int)$stmtDonativosCount->fetchColumn();

    // Donación promedio
    $promedioDonacion = $totalDonativos > 0 ? ($totalRecaudado / $totalDonativos) : 0;

    // Donaciones recientes (últimas 5)
    $stmtRecientes = $conn->query("
        SELECT d.ID_Donativo, d.MontoDonacion, d.TipoDonacion, d.DescripcionEspecie,
               CONCAT(dn.Nombre, ' ', dn.ApellidoPaterno, ' ', dn.ApellidoMaterno) as Donante,
               dn.Email
        FROM donativos d
        INNER JOIN donantes dn ON d.ID_Donante = dn.ID_Donante
        ORDER BY d.ID_Donativo DESC
        LIMIT 5
    ");
    $donacionesRecientes = $stmtRecientes->fetchAll(PDO::FETCH_ASSOC);

    // Donantes recientes (últimos 5)
    $stmtDonantesRecientes = $conn->query("
        SELECT ID_Donante, CONCAT(Nombre, ' ', ApellidoPaterno, ' ', ApellidoMaterno) as NombreCompleto, Email, Telefono
        FROM donantes
        ORDER BY ID_Donante DESC
        LIMIT 5
    ");
    $donantesRecientes = $stmtDonantesRecientes->fetchAll(PDO::FETCH_ASSOC);

    // Cumpleaños de hoy (todos los que cumplan hoy)
    $stmtCumpleHoy = $conn->query("
        SELECT ID_Donante, Nombre, CONCAT(Nombre, ' ', ApellidoPaterno, ' ', COALESCE(ApellidoMaterno, '')) AS NombreCompleto, Email, UltimoCumpleEnviado
        FROM donantes
        WHERE FechaNacimiento IS NOT NULL 
          AND DATE_FORMAT(FechaNacimiento, '%m-%d') = DATE_FORMAT(CURDATE(), '%m-%d')
        ORDER BY Nombre ASC
    ");
    $cumplesHoy = $stmtCumpleHoy ? $stmtCumpleHoy->fetchAll(PDO::FETCH_ASSOC) : [];

    // Cumpleaños del mes actual (todos los del mes, con estado de envío)
    $stmtCumplesMes = $conn->query("
        SELECT ID_Donante, Nombre,
               CONCAT(Nombre, ' ', ApellidoPaterno, ' ', COALESCE(ApellidoMaterno, '')) AS NombreCompleto,
               Email, FechaNacimiento, UltimoCumpleEnviado,
               DAY(FechaNacimiento) AS DiaCumple,
               DATEDIFF(
                 DATE_ADD(FechaNacimiento, INTERVAL (YEAR(CURDATE()) - YEAR(FechaNacimiento) + IF(DATE_FORMAT(CURDATE(), '%m%d') > DATE_FORMAT(FechaNacimiento, '%m%d'), 1, 0)) YEAR),
                 CURDATE()
               ) AS DiasRestantes
        FROM donantes
        WHERE FechaNacimiento IS NOT NULL
          AND MONTH(FechaNacimiento) = MONTH(CURDATE())
        ORDER BY DAY(FechaNacimiento) ASC, Nombre ASC
    ");
    $cumplesMes = $stmtCumplesMes ? $stmtCumplesMes->fetchAll(PDO::FETCH_ASSOC) : [];

    // Lista completa de donantes para el selector dinámico del modal
    $stmtTodosDonantes = $conn->query("
        SELECT ID_Donante, Nombre, ApellidoPaterno, ApellidoMaterno,
               CONCAT(Nombre, ' ', ApellidoPaterno, ' ', COALESCE(ApellidoMaterno, '')) AS NombreCompleto,
               Email
        FROM donantes
        ORDER BY Nombre ASC
    ");
    $todosDonantes = $stmtTodosDonantes ? $stmtTodosDonantes->fetchAll(PDO::FETCH_ASSOC) : [];

    // Tareas pendientes asignadas al usuario actual
    $tareasPendientesUsuario = [];
    $uidActual = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    try {
        $stmtTareasPend = $conn->prepare("
            SELECT a.ID_Actividad, a.ID_Donante, a.Asunto, a.Descripcion, a.FechaVencimiento, a.Estado,
                   TRIM(CONCAT(d.Nombre, ' ', d.ApellidoPaterno, ' ', COALESCE(d.ApellidoMaterno, ''))) AS NombreDonante
            FROM donaciones_actividades a
            INNER JOIN donantes d ON a.ID_Donante = d.ID_Donante
            WHERE a.Tipo = 'Tarea'
              AND a.Estado <> 'Completada'
              AND (a.AsignadoA = :uid OR (a.AsignadoA IS NULL AND a.ID_Usuario = :uid))
            ORDER BY (a.FechaVencimiento IS NULL) ASC, a.FechaVencimiento ASC, a.ID_Actividad DESC
            LIMIT 12
        ");
        $stmtTareasPend->execute([':uid' => $uidActual]);
        $tareasPendientesUsuario = $stmtTareasPend->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ignore) {}

} catch (PDOException $e) {
    $totalRecaudado = 0;
    $totalDonantes = 0;
    $totalDonativos = 0;
    $promedioDonacion = 0;
    $donacionesRecientes = [];
    $donantesRecientes = [];
    $cumplesHoy = [];
    $cumplesMes = [];
    $todosDonantes = [];
    $tareasPendientesUsuario = [];
}
?>
<!doctype html>
<html lang="es" data-bs-theme="auto">
  <head>
    <script src="../../assets/js/color-modes.js"></script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Módulo de Donativos">
    <title>Módulo de Donativos | GESMujer</title>

    <link rel="canonical" href="https://getbootstrap.com/docs/5.3/examples/dashboard/">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@docsearch/css@3">
    <link href="../../assets/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.min.css" rel="stylesheet">
    
    <!-- Custom styles for this template -->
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

      .bd-placeholder-img {
        font-size: 1.125rem;
        text-anchor: middle;
        -webkit-user-select: none;
        -moz-user-select: none;
        user-select: none;
      }

      @media (min-width: 768px) {
        .bd-placeholder-img-lg {
          font-size: 3.5rem;
        }
      }

      .b-example-divider {
        width: 100%;
        height: 3rem;
        background-color: rgba(0, 0, 0, .1);
        border: solid rgba(0, 0, 0, .15);
        border-width: 1px 0;
        box-shadow: inset 0 .5em 1.5em rgba(0, 0, 0, .1), inset 0 .125em .5em rgba(0, 0, 0, .15);
      }

      .b-example-vr {
        flex-shrink: 0;
        width: 1.5rem;
        height: 100vh;
      }

      .nav-scroller {
        position: relative;
        z-index: 2;
        height: 2.75rem;
        overflow-y: hidden;
      }

      .nav-scroller .nav {
        display: flex;
        flex-wrap: nowrap;
        padding-bottom: 1rem;
        margin-top: -1px;
        overflow-x: auto;
        text-align: center;
        white-space: nowrap;
        -webkit-overflow-scrolling: touch;
      }

      .btn-bd-primary {
        --bd-violet-bg: #712cf9;
        --bd-violet-rgb: 112.520718, 44.062154, 249.437846;

        --bs-btn-font-weight: 600;
        --bs-btn-color: var(--bs-white);
        --bs-btn-bg: var(--bd-violet-bg);
        --bs-btn-border-color: var(--bd-violet-bg);
        --bs-btn-hover-color: var(--bs-white);
        --bs-btn-hover-bg: #6528e0;
        --bs-btn-hover-border-color: #6528e0;
        --bs-btn-focus-shadow-rgb: var(--bd-violet-rgb);
        --bs-btn-active-color: var(--bs-btn-hover-color);
        --bs-btn-active-bg: #5a23c8;
        --bs-btn-active-border-color: #5a23c8;
      }

      .bd-mode-toggle {
        z-index: 1500;
      }

      /* Estilos personalizados del Dashboard Salesforce */
      .sf-header {
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        padding: 16px 24px;
        border-radius: 12px;
        margin-bottom: 20px;
      }
      .sf-badge-app {
        background: #721896;
        color: white;
        font-weight: 600;
        font-size: 0.75rem;
        padding: 4px 10px;
        border-radius: 6px;
        display: inline-block;
        margin-bottom: 4px;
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
        transition: all 0.2s;
      }
      .sf-nav-tabs .nav-link.active {
        color: #721896;
        border-bottom: 3px solid #721896;
        background: transparent;
      }
      .sf-nav-tabs .nav-link:hover:not(.active) {
        border-bottom: 3px solid #cbd5e0;
        color: #2d3748;
      }
      .kpi-card {
        border-radius: 12px;
        border: none;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
      }
      .kpi-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 16px rgba(0,0,0,0.08);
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
        display: flex;
        align-items: center;
        justify-content: space-between;
      }
      .birthday-badge {
        background: linear-gradient(135deg, #ff758c 0%, #ff7eb3 100%);
        color: white;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 600;
      }
      .avatar-circle {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        color: white;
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

      /* ── Autocomplete & modal correo ── */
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
      #tab-cumples-proximos, #tab-cumples-anteriores { color: #5b1378; }
      #tab-cumples-proximos.active, #tab-cumples-anteriores.active { background-color: #721896; color: #fff; }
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
      .ac-name  { font-weight: 600; font-size: .85rem; color: #111827; }
      .ac-email { font-size: .75rem; color: #6b7280; }

      /* ── Buscador principal con consultas guardadas ── */
      .search-hub-card {
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: .5rem;
        padding: 1rem 1.25rem;
        margin-bottom: 1.5rem;
        box-shadow: 0 2px 6px rgba(0,0,0,.04);
      }
      .chip-consulta {
        background: #f8f5fc;
        border: 1px solid #e2d4f0;
        color: #5b1378;
        border-radius: 999px;
        padding: 3px 12px;
        font-size: .76rem;
        font-weight: 600;
        cursor: pointer;
        transition: all .15s;
        display: inline-flex;
        align-items: center;
        gap: 5px;
      }
      .chip-consulta:hover, .chip-consulta.active {
        background: #721896;
        border-color: #721896;
        color: #fff;
      }
      #dropdownHistorialBusquedas {
        display: none;
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background: #fff;
        border: 1px solid #d8b4fe;
        border-radius: .5rem;
        box-shadow: 0 10px 28px rgba(114, 24, 150, .14);
        z-index: 1040;
        max-height: 290px;
        overflow-y: auto;
        margin-top: 4px;
      }
      .hist-item {
        padding: .5rem .9rem;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        border-bottom: 1px solid #f3f4f6;
        font-size: .84rem;
      }
      .hist-item:hover { background: #f8f0ff; }
      .hist-section-title {
        padding: .4rem .9rem;
        font-size: .69rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: #721896;
        background: #faf5ff;
        border-bottom: 1px solid #f0e8f7;
        display: flex;
        justify-content: space-between;
        align-items: center;
      }
    </style>
  </head>
  <body>

    <!-- Definición de Iconos SVG requeridos por el sidebar -->
    <svg xmlns="http://www.w3.org/2000/svg" class="d-none">
      <symbol id="check2" viewBox="0 0 16 16">
        <path d="M13.854 3.646a.5.5 0 0 1 0 .708l-7 7a.5.5 0 0 1-.708 0l-3.5-3.5a.5.5 0 1 1 .708-.708L6.5 10.293l6.646-6.647a.5.5 0 0 1 .708 0z"/>
      </symbol>
      <symbol id="circle-half" viewBox="0 0 16 16">
        <path d="M8 15A7 7 0 1 0 8 1v14zm0 1A8 8 0 1 1 8 0a8 8 0 0 1 0 16z"/>
      </symbol>
      <symbol id="moon-stars-fill" viewBox="0 0 16 16">
        <path d="M6 .278a.768.768 0 0 1 .08.858 7.208 7.208 0 0 0-.878 3.46c0 4.021 3.278 7.277 7.318 7.277.527 0 1.04-.055 1.533-.16a.787.787 0 0 1 .81.316.733.733 0 0 1-.031.893A8.349 8.349 0 0 1 8.344 16C3.734 16 0 12.286 0 7.71 0 4.266 2.114 1.312 5.124.06A.752.752 0 0 1 6 .278z"/>
        <path d="M10.794 3.148a.217.217 0 0 1 .412 0l.387 1.162c.173.518.579.924 1.097 1.097l1.162.387a.217.217 0 0 1 0 .412l-1.162.387a1.734 1.734 0 0 0-1.097 1.097l-.387 1.162a.217.217 0 0 1-.412 0l-.387-1.162A1.734 1.734 0 0 0 9.31 6.593l-1.162-.387a.217.217 0 0 1 0-.412l1.162-.387a1.734 1.734 0 0 0 1.097-1.097l.387-1.162zM13.863.099a.145.145 0 0 1 .274 0l.258.774c.115.346.386.617.732.732l.774.258a.145.145 0 0 1 0 .274l-.774.258a1.156 1.156 0 0 0-.732.732l-.258.774a.145.145 0 0 1-.274 0l-.258-.774a1.156 1.156 0 0 0-.732-.732l-.774-.258a.145.145 0 0 1 0-.274l.774-.258c.346-.115.617-.386.732-.732L13.863.1z"/>
      </symbol>
      <symbol id="sun-fill" viewBox="0 0 16 16">
        <path d="M8 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM8 0a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 0zm0 13a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 13zm8-5a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2a.5.5 0 0 1 .5.5zM3 8a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2A.5.5 0 0 1 3 8zm10.657-5.657a.5.5 0 0 1 0 .707l-1.414 1.415a.5.5 0 1 1-.707-.708l1.414-1.414a.5.5 0 0 1 .707 0zm-9.193 9.193a.5.5 0 0 1 0 .707L3.05 13.657a.5.5 0 0 1-.707-.707l1.414-1.414a.5.5 0 0 1 .707 0zm9.193 2.121a.5.5 0 0 1-.707 0l-1.414-1.414a.5.5 0 0 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707zM4.464 4.465a.5.5 0 0 1-.707 0L2.343 3.05a.5.5 0 1 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .708z"/>
      </symbol>
      <symbol id="calendar3" viewBox="0 0 16 16">
        <path d="M14 0H2a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V2a2 2 0 0 0-2-2zM1 3.857C1 3.384 1.448 3 2 3h12c.552 0 1 .384 1 .857v10.286c0 .473-.448.857-1 .857H2c-.552 0-1-.384-1-.857V3.857z"/>
        <path d="M6.5 7a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm-9 3a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm-9 3a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/>
      </symbol>
      <symbol id="cart" viewBox="0 0 16 16">
        <path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .49.598l-1 5a.5.5 0 0 1-.465.401l-9.397.472L4.415 11H13a.5.5 0 0 1 0 1H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5zM3.102 4l.84 4.479 9.144-.459L13.89 4H3.102zM5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-7 1a1 1 0 1 1 0 2 1 1 0 0 1 0-2zm7 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/>
      </symbol>
      <symbol id="chevron-right" viewBox="0 0 16 16">
        <path fill-rule="evenodd" d="M4.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L10.293 8 4.646 2.354a.5.5 0 0 1 0-.708z"/>
      </symbol>
      <symbol id="door-closed" viewBox="0 0 16 16">
        <path d="M3 2a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v13h1.5a.5.5 0 0 1 0 1h-13a.5.5 0 0 1 0-1H3V2zm1 13h8V2H4v13z"/>
        <path d="M9 9a1 1 0 1 0 2 0 1 1 0 0 0-2 0z"/>
      </symbol>
      <symbol id="file-earmark" viewBox="0 0 16 16">
        <path d="M14 4.5V14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V2a2 2 0 0 1 2-2h5.5L14 4.5zm-3 0A1.5 1.5 0 0 1 9.5 3V1H4a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V4.5h-2z"/>
      </symbol>
      <symbol id="file-earmark-text" viewBox="0 0 16 16">
        <path d="M5.5 7a.5.5 0 0 0 0 1h5a.5.5 0 0 0 0-1h-5zM5 9.5a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5zm0 2a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 1-.5-.5z"/>
        <path d="M9.5 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V4.5L9.5 0zm0 1v2A1.5 1.5 0 0 0 11 4.5h2V14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1h5.5z"/>
      </symbol>
      <symbol id="gear-wide-connected" viewBox="0 0 16 16">
        <path d="M7.068.727c.243-.97 1.62-.97 1.864 0l.071.286a.96.96 0 0 0 1.622.434l.205-.211c.695-.719 1.888-.03 1.613.931l-.08.284a.96.96 0 0 0 1.187 1.187l.283-.081c.96-.275 1.65.918.931 1.613l-.211.205a.96.96 0 0 0 .434 1.622l.286.071c.97.243.97 1.62 0 1.864l-.286.071a.96.96 0 0 0-.434 1.622l.211.205c.719.695.03 1.888-.931 1.613l-.284-.08a.96.96 0 0 0-1.187 1.187l.081.283c.275.96-.918 1.65-1.613.931l-.205-.211a.96.96 0 0 0-1.622.434l-.071.286c-.243.97-1.62.97-1.864 0l-.071-.286a.96.96 0 0 0-1.622-.434l-.205.211c-.695.719-1.888.03-1.613-.931l.08-.284a.96.96 0 0 0-1.186-1.187l-.284.081c-.96.275-1.65-.918-.931-1.613l.211-.205a.96.96 0 0 0-.434-1.622l-.286-.071c-.97-.243-.97-1.62 0-1.864l.286-.071a.96.96 0 0 0 .434-1.622l-.211-.205c-.719-.695-.03-1.888.931-1.613l.284.08a.96.96 0 0 0 1.187-1.186l-.081-.284c-.275-.96.918-1.65 1.613-.931l.205.211a.96.96 0 0 0 1.622-.434l.071-.286zM12.973 8.5H8.25l-2.834 3.779A4.998 4.998 0 0 0 12.973 8.5zm0-1a4.998 4.998 0 0 0-7.557-3.779l2.834 3.78h4.723zM5.048 3.967c-.03.021-.058.043-.087.065l.087-.065zm-.431.355A4.984 4.984 0 0 0 3.002 8c0 1.455.622 2.765 1.615 3.678L7.375 8 4.617 4.322zm.344 7.646.087.065-.087-.065z"/>
      </symbol>
      <symbol id="graph-up" viewBox="0 0 16 16">
        <path fill-rule="evenodd" d="M0 0h1v15h15v1H0V0Zm14.817 3.113a.5.5 0 0 1 .07.704l-4.5 5.5a.5.5 0 0 1-.74.037L7.06 6.767l-3.656 5.027a.5.5 0 0 1-.808-.588l4-5.5a.5.5 0 0 1 .758-.06l2.609 2.61 4.15-5.073a.5.5 0 0 1 .704-.07Z"/>
      </symbol>
      <symbol id="personita" viewBox="0 0 16 16">
        <path d="M12.5 16a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7m.5-5v1h1a.5.5 0 0 1 0 1h-1v1a.5.5 0 0 1-1 0v-1h-1a.5.5 0 0 1 0-1h1v-1a.5.5 0 0 1 1 0m-2-6a3 3 0 1 1-6 0 3 3 0 0 1 6 0M8 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4"/>
        <path d="M8.256 14a4.5 4.5 0 0 1-.229-1.004H3c.001-.246.154-.986.832-1.664C4.484 10.68 5.711 10 8 10q.39 0 .74.025c.226-.341.496-.65.804-.918Q8.844 9.002 8 9c-5 0-6 3-6 4s1 1 1 1z"/>
      </symbol>
      <symbol id="house-fill" viewBox="0 0 16 16">
        <path d="M8.707 1.5a1 1 0 0 0-1.414 0L.646 8.146a.5.5 0 0 0 .708.708L8 2.207l6.646 6.647a.5.5 0 0 0 .708-.708L13 5.793V2.5a.5.5 0 0 0-.5-.5h-1a.5.5 0 0 0-.5.5v1.293L8.707 1.5Z"/>
        <path d="m8 3.293 6 6V13.5a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 2 13.5V9.293l6-6Z"/>
      </symbol>
      <symbol id="list" viewBox="0 0 16 16">
        <path fill-rule="evenodd" d="M2.5 12a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5zm0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5zm0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5z"/>
      </symbol>
      <symbol id="people" viewBox="0 0 16 16">
        <path d="M15 14s1 0 1-1-1-4-5-4-5 3-5 4 1 1 1 1h8Zm-7.978-1A.261.261 0 0 1 7 12.996c.001-.264.167-1.03.76-1.72C8.312 10.629 9.282 10 11 10c1.717 0 2.687.63 3.24 1.276.593.69.758 1.457.76 1.72l-.008.002a.274.274 0 0 1-.014.002H7.022ZM11 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4Zm3-2a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM6.936 9.28a5.88 5.88 0 0 0-1.23-.247A7.35 7.35 0 0 0 5 9c-4 0-5 3-5 4 0 .667.333 1 1 1h4.216A2.238 2.238 0 0 1 5 13c0-1.01.377-2.042 1.09-2.904.243-.294.526-.569.846-.816ZM4.92 10A5.493 5.493 0 0 0 4 13H1c0-.26.164-1.03.76-1.724.545-.636 1.492-1.256 3.16-1.275ZM1.5 5.5a3 3 0 1 1 6 0 3 3 0 0 1-6 0Zm3-2a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z"/>
      </symbol>
      <symbol id="plus-circle" viewBox="0 0 16 16">
        <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/>
        <path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4z"/>
      </symbol>
      <symbol id="puzzle" viewBox="0 0 16 16">
        <path d="M3.112 3.645A1.5 1.5 0 0 1 4.605 2H7a.5.5 0 0 1 .5.5v.382c0 .696-.497 1.182-.872 1.469a.459.459 0 0 0-.115.118.113.113 0 0 0-.012.025L6.5 4.5v.003l.003.01c.004.01.014.028.036.053a.86.86 0 0 0 .27.194C7.09 4.9 7.51 5 8 5c.492 0 .912-.1 1.19-.24a.86.86 0 0 0 .271-.194.213.213 0 0 0 .039-.063v-.009a.112.112 0 0 0-.012-.025.459.459 0 0 0-.115-.118c-.375-.287-.872-.773-.872-1.469V2.5A.5.5 0 0 1 9 2h2.395a1.5 1.5 0 0 1 1.493 1.645L12.645 6.5h.237c.195 0 .42-.147.675-.48.21-.274.528-.52.943-.52.568 0 .947.447 1.154.862C15.877 6.807 16 7.387 16 8s-.123 1.193-.346 1.638c-.207.415-.586.862-1.154.862-.415 0-.733-.246-.943-.52-.255-.333-.48-.48-.675-.48h-.237l.243 2.855A1.5 1.5 0 0 1 11.395 14H9a.5.5 0 0 1-.5-.5v-.382c0-.696.497-1.182.872-1.469a.459.459 0 0 0 .115-.118.113.113 0 0 0 .012-.025L9.5 11.5v-.003a.214.214 0 0 0-.039-.064.859.859 0 0 0-.27-.193C8.91 11.1 8.49 11 8 11c-.491 0-.912.1-1.19.24a.859.859 0 0 0-.271.194.214.214 0 0 0-.039.063v.003l.001.006a.113.113 0 0 0 .012.025c.016.027.05.068.115.118.375.287.872.773.872 1.469v.382a.5.5 0 0 1-.5.5H4.605a1.5 1.5 0 0 1-1.493-1.645L3.356 9.5h-.238c-.195 0-.42.147-.675.48-.21.274-.528.52-.943.52-.568 0-.947.447-1.154.862C.123 9.193 0 8.613 0 8s.123-1.193.346-1.638C.553 5.947.932 5.5 1.5 5.5c.415 0 .733.246.943.52.255.333.48.48.675.48h.238l-.244-2.855z"/>
      </symbol>
    </svg>

    <!-- Menú superior -->
    <?php require_once __DIR__ . '/header.php'; ?>

    <!-- Menú lateral -->
    <?php require_once __DIR__ . '/footer.php'; ?>

    <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
      
      <!-- Encabezado Salesforce Header -->
      <div class="sf-header shadow-sm">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
          <div>
            <h2 class="h3 fw-bold mb-0 text-dark">Panel de Donativos</h2>
            <p class="text-muted small mb-0">Gestión integral de donantes y aportaciones económicas</p>
          </div>
          
          <!-- Botones de Acción Rápida -->
          <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-danger btn-sm px-3 py-2 fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalReportePDF" onclick="recargarPreviewPDFIndex()">
              <i class="bi bi-file-earmark-pdf-fill me-1"></i> Generar Reporte PDF
            </button>
            <a href="donante-nuevo.php" class="btn btn-outline-purple btn-sm px-3 py-2 fw-semibold">
              <i class="bi bi-person-plus-fill me-1"></i> Nuevo Donante
            </a>
            <a href="donativo-nuevo.php" class="btn btn-purple btn-sm px-3 py-2 fw-semibold shadow-sm">
              <i class="bi bi-cash-stack me-1"></i> Registrar Donativo
            </a>
            <button class="btn btn-outline-secondary btn-sm px-3 py-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalEnviarCorreo" onclick="limpiarDestinatarios();cerrarSelectorDonantes();selPlantilla('personalizado');document.getElementById('correo_nombre').value='';document.getElementById('correo_email').value='';document.getElementById('correo_id_donante').value='';">
              <i class="bi bi-envelope-paper-heart me-1"></i> Redactar Correo
            </button>
          </div>
        </div>
      </div>

      <!-- Notificación de estado (Envío de Correo) -->
      <?php if (isset($_GET['status']) && $_GET['status'] === 'sent'): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mt-3 mb-0" role="alert" style="background-color: #d1e7dd; border-left: 5px solid #198754 !important;">
          <div class="d-flex align-items-center">
            <i class="bi bi-check-circle-fill text-success fs-4 me-3"></i>
            <div>
              <h6 class="alert-heading fw-bold mb-1 text-success">¡Correo Enviado Exitosamente!</h6>
              <p class="mb-0 small text-dark">El mensaje ha sido procesado y enviado a la dirección de correo del donante.</p>
            </div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php elseif (isset($_GET['status']) && $_GET['status'] === 'error'): ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mt-3 mb-0" role="alert" style="background-color: #f8d7da; border-left: 5px solid #dc3545 !important;">
          <div class="d-flex align-items-center">
            <i class="bi bi-exclamation-triangle-fill text-danger fs-4 me-3"></i>
            <div>
              <h6 class="alert-heading fw-bold mb-1 text-danger">Error al Enviar el Correo</h6>
              <p class="mb-0 small text-dark"><strong>Detalle del error:</strong> <?= htmlspecialchars($_GET['msg'] ?? 'Ocurrió un problema al conectar con el servidor SMTP.') ?></p>
            </div>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <!-- Barra de pestañas estilo Salesforce -->
      <ul class="nav sf-nav-tabs">
        <li class="nav-item">
          <a class="nav-link active" href="index.php"><i class="bi bi-grid-1x2-fill me-1"></i> Inicio</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="donantes.php"><i class="bi bi-people-fill me-1"></i> Directorio de Donantes</a>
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

      <!-- Buscador Principal con Consultas Creadas e Historial Guardado -->
      <div class="search-hub-card">
        <div class="row g-2 align-items-center">
          <div class="col-12 col-md-4">
            <div class="input-group input-group-sm">
              <span class="input-group-text bg-light fw-semibold" style="color:#721896;"><i class="bi bi-funnel-fill me-1"></i>Consulta</span>
              <select class="form-select" id="selectConsultaVista" onchange="ejecutarConsultaVista(this.value)">
                <option value="">Selecciona una consulta...</option>
                <optgroup label="Consultas creadas">
                  <option value="todos">Todos los contactos</option>
                  <option value="recientes">Contactos recientes</option>
                  <option value="cumples_mes">Cumpleaños de este mes</option>
                  <option value="activos">Donantes activos</option>
                  <option value="inactivos">Donantes inactivos</option>
                  <option value="con_rfc">Con datos fiscales (RFC)</option>
                  <option value="donativos_recientes">Donativos recientes</option>
                </optgroup>
                <optgroup label="Búsquedas recientes" id="grpConsultasGuardadas"></optgroup>
              </select>
            </div>
          </div>
          <div class="col-12 col-md-8">
            <div class="position-relative" id="wrapBuscadorPrincipal">
              <div class="input-group input-group-sm">
                <span class="input-group-text bg-white"><i class="bi bi-search" style="color:#721896;"></i></span>
                <input type="text" class="form-control" id="inputBuscadorPrincipal"
                       placeholder="Buscar donante, correo, teléfono, RFC, ciudad o donativo"
                       onfocus="mostrarHistorialBusquedas()"
                       oninput="manejarInputBuscadorPrincipal(this.value)"
                       onkeydown="if(event.key==='Enter'){event.preventDefault();buscarPrincipalAhora(true);}"
                       autocomplete="off">
                <button class="btn btn-purple fw-semibold px-3" type="button" onclick="buscarPrincipalAhora(true)">
                  Buscar
                </button>
                <button class="btn btn-outline-secondary d-none" type="button" id="btnLimpiarBuscadorPrincipal" onclick="limpiarConsultaPrincipal()" title="Limpiar búsqueda">
                  <i class="bi bi-x-lg"></i>
                </button>
              </div>
              <div id="dropdownHistorialBusquedas"></div>
            </div>
          </div>
        </div>

      </div>

      <!-- Panel de Resultados de la Consulta / Búsqueda -->
      <div class="card-sf d-none mb-4" id="panelResultadosConsulta">
        <div class="card-sf-header d-flex justify-content-between align-items-center flex-wrap gap-2">
          <div>
            <i class="bi bi-table me-2" style="color:#721896;"></i>
            <span id="tituloResultadosConsulta">Resultados</span>
            <span class="badge rounded-pill ms-2" style="background:#f3e8ff;color:#721896;" id="badgeTotalResultados">0</span>
          </div>
          <div class="d-flex gap-2 align-items-center">
            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" onclick="limpiarConsultaPrincipal()">
              <i class="bi bi-x-lg me-1"></i>Cerrar
            </button>
          </div>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive" style="max-height:360px;overflow-y:auto;">
            <table class="table table-hover align-middle mb-0" style="font-size:.86rem;">
              <thead class="table-light sticky-top" id="theadResultadosConsulta"></thead>
              <tbody id="tbodyResultadosConsulta"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Tarjetas de Métricas (KPIs) -->
      <div class="row g-3 mb-4">
        
        <div class="col-12 col-md-4">
          <div class="card kpi-card bg-white p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <span class="text-muted small fw-semibold text-uppercase" style="font-size:.72rem;letter-spacing:.03em;color:#706e6b !important;">Total Recaudado</span>
                <h3 class="fw-bold text-dark mb-0 mt-1">$<?= number_format($totalRecaudado, 2) ?></h3>
                <small class="text-muted">Fondo acumulado</small>
              </div>
              <div class="p-2 fs-4 d-flex align-items-center justify-content-center" style="width:44px; height:44px; border-radius:8px; background:#eef6ee; color:#2e844a;">
                <i class="bi bi-cash-coin"></i>
              </div>
            </div>
          </div>
        </div>

        <div class="col-12 col-md-4">
          <div class="card kpi-card bg-white p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <span class="text-muted small fw-semibold text-uppercase" style="font-size:.72rem;letter-spacing:.03em;color:#706e6b !important;">Total Donantes</span>
                <h3 class="fw-bold text-dark mb-0 mt-1"><?= $totalDonantes ?></h3>
                <small class="text-muted">Personas e instituciones</small>
              </div>
              <div class="p-2 fs-4 d-flex align-items-center justify-content-center" style="width:44px; height:44px; border-radius:8px; background:#eff6ff; color:#0176d3;">
                <i class="bi bi-people-fill"></i>
              </div>
            </div>
          </div>
        </div>

        <div class="col-12 col-md-4">
          <div class="card kpi-card bg-white p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <span class="text-muted small fw-semibold text-uppercase" style="font-size:.72rem;letter-spacing:.03em;color:#706e6b !important;">Aportaciones</span>
                <h3 class="fw-bold text-dark mb-0 mt-1"><?= $totalDonativos ?></h3>
                <small class="text-muted">Donativos registrados</small>
              </div>
              <div class="p-2 fs-4 d-flex align-items-center justify-content-center" style="width:44px; height:44px; border-radius:8px; background:#f3e8ff; color:#721896;">
                <i class="bi bi-piggy-bank-fill"></i>
              </div>
            </div>
          </div>
        </div>

      </div>

      <!-- Fila principal de 3 columnas estilo Salesforce -->
      <div class="row g-4">
        
        <!-- Columna 1: Mis Tareas Pendientes y Donantes Recientes -->
        <div class="col-lg-4">

          <!-- Tarjeta Mis Tareas Pendientes (por usuario) -->
          <div class="card-sf mb-4">
            <div class="card-sf-header d-flex justify-content-between align-items-center">
              <span><i class="bi bi-list-check me-2"></i> Mis Tareas Pendientes</span>
              <span class="badge rounded-pill" id="dash_tareas_count" style="background:#f3e8ff;color:#721896;font-size:.72rem;">
                <?= count($tareasPendientesUsuario) ?>
              </span>
            </div>
            <div class="card-body p-0" id="dash_tareas_body" style="max-height: 360px; overflow-y: auto;">
              <?php if (empty($tareasPendientesUsuario)): ?>
                <div class="text-center py-4 px-3 text-muted small" id="dash_tareas_empty">
                  <i class="bi bi-check2-circle fs-4 d-block mb-1 opacity-50"></i>
                  No tienes tareas pendientes por realizar.
                </div>
              <?php else: ?>
                <ul class="list-group list-group-flush" id="dash_tareas_lista">
                  <?php
                    $hoyDash = date('Y-m-d');
                    foreach ($tareasPendientesUsuario as $t):
                      $fv = $t['FechaVencimiento'] ?? '';
                      $esVencida = ($fv !== '' && $fv < $hoyDash);
                      $esHoy = ($fv !== '' && $fv === $hoyDash);
                      $fvLbl = $fv !== '' ? date('d/m/Y', strtotime($fv)) : 'Sin fecha';
                  ?>
                    <li class="list-group-item py-2 px-3 dash-tarea-item" data-id="<?= (int)$t['ID_Actividad'] ?>">
                      <div class="d-flex justify-content-between align-items-start gap-2">
                        <div style="min-width:0;">
                          <div class="fw-semibold text-dark text-truncate" style="font-size:.94rem;" title="<?= htmlspecialchars($t['Asunto']) ?>">
                            <?= htmlspecialchars($t['Asunto']) ?>
                          </div>
                          <div class="text-muted text-truncate" style="font-size:.86rem;">
                            <i class="bi bi-person me-1"></i>
                            <a href="donantes.php?ver_donante=<?= (int)$t['ID_Donante'] ?>&tab=actividad" class="text-decoration-none fw-semibold" style="color:#721896;">
                              <?= htmlspecialchars($t['NombreDonante']) ?>
                            </a>
                          </div>
                          <?php if (!empty($t['Descripcion'])): ?>
                            <div class="text-muted text-truncate" style="font-size:.84rem;"><?= htmlspecialchars($t['Descripcion']) ?></div>
                          <?php endif; ?>
                          <div class="d-flex flex-wrap gap-1 mt-1">
                            <span class="badge <?= $esVencida ? 'bg-danger' : ($esHoy ? 'bg-warning text-dark' : 'bg-light text-secondary border') ?>" style="font-size:.76rem;white-space:nowrap;">
                              <i class="bi bi-calendar-event me-1"></i><?= $esVencida ? 'Vencida: ' : ($esHoy ? 'Hoy: ' : 'Vence: ') ?><?= $fvLbl ?>
                            </span>
                            <span class="badge border" style="background:#f8fafc;color:#4b5563;font-size:.76rem;white-space:nowrap;">
                              <?= htmlspecialchars($t['Estado'] ?: 'No iniciada') ?>
                            </span>
                          </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2 flex-shrink-0" style="font-size:.82rem;" onclick="completarTareaDashboard(<?= (int)$t['ID_Actividad'] ?>, this)" title="Marcar como completada">
                          <i class="bi bi-check2"></i>
                        </button>
                      </div>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
          </div>

          <!-- Tarjeta Donantes Recientes -->
          <div class="card-sf">
            <div class="card-sf-header">
              <span><i class="bi bi-person-lines-fill me-2"></i> Donantes Recientes</span>
              <a href="donantes.php" class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold" style="color:#721896;font-size:.88rem;">Ver todos</a>
            </div>
            <div class="card-body p-0">
              <ul class="list-group list-group-flush">
                <?php if (empty($donantesRecientes)): ?>
                  <li class="list-group-item text-center py-4 text-muted">No hay donantes registrados aún.</li>
                <?php else: ?>
                  <?php foreach ($donantesRecientes as $donante): ?>
                    <li class="list-group-item d-flex align-items-center justify-content-between py-2 px-3">
                      <div class="d-flex align-items-center gap-3">
                        <div class="avatar-circle" style="width:38px;height:38px;font-size:.92rem;background:#f3e8ff;color:#721896;">
                          <?= strtoupper(substr($donante['NombreCompleto'] ?? 'D', 0, 1)) ?>
                        </div>
                        <div>
                          <div class="fw-semibold text-dark" style="font-size:.95rem;"><?= htmlspecialchars($donante['NombreCompleto']) ?></div>
                          <div style="font-size:.86rem;color:#475569;"><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($donante['Email'] ?: 'Sin correo') ?></div>
                        </div>
                      </div>
                      <button class="btn btn-sm btn-outline-secondary py-1 px-2" onclick="prepararCorreo('<?= htmlspecialchars(addslashes($donante['NombreCompleto'])) ?>', '<?= htmlspecialchars(addslashes($donante['Email'])) ?>', <?= $donante['ID_Donante'] ?>)" title="Enviar correo">
                        <i class="bi bi-send"></i>
                      </button>
                    </li>
                  <?php endforeach; ?>
                <?php endif; ?>
              </ul>
            </div>
          </div>
        </div>

        <!-- Columna 2: Eventos / Cumpleaños y Donaciones Recientes -->
        <div class="col-lg-5">
          
          <!-- Tarjeta de Cumpleaños (Estilo Salesforce) -->
          <div class="card-sf">
            <div class="card-sf-header">
              <div class="d-flex align-items-center gap-2">
                <i class="bi bi-calendar-heart-fill text-danger" style="font-size: 1.1rem; line-height: 1; display: inline-flex; align-items: center; justify-content: center;"></i>
                <span class="fw-bold">Cumpleaños de Donantes</span>
              </div>
            </div>
            <div class="card-body p-3">
              
              <!-- Alerta de cumpleaños de hoy -->
              <?php $anioHoyTop = (int)date('Y'); ?>
              <?php if (!empty($cumplesHoy)): ?>
                <?php foreach ($cumplesHoy as $cumpleHoy): ?>
                  <?php $felicitadoHoy = !empty($cumpleHoy['UltimoCumpleEnviado']) && ((int)date('Y', strtotime($cumpleHoy['UltimoCumpleEnviado'])) === $anioHoyTop); ?>
                  <div class="d-flex align-items-center justify-content-between p-2 px-3 mb-2 rounded border" style="background:#fffafa; border-color:#f3d5dc !important; border-left:3px solid #be123c !important;">
                    <div class="d-flex align-items-center gap-2" style="min-width:0;">
                      <div class="d-flex align-items-center justify-content-center rounded-circle flex-shrink-0" style="width: 36px; height: 36px; background:#ffe4e6; color:#be123c;">
                        <i class="bi bi-gift-fill" style="font-size: 1rem; line-height: 1;"></i>
                      </div>
                      <div style="min-width:0;">
                        <strong class="d-block text-dark text-truncate" style="font-size:.92rem;">¡Hoy es cumpleaños de <?= htmlspecialchars($cumpleHoy['NombreCompleto']) ?>!</strong>
                        <span class="d-block text-truncate" style="font-size:.84rem;color:#475569;"><?= htmlspecialchars($cumpleHoy['Email'] ?: 'Donante solidario(a)') ?></span>
                      </div>
                    </div>
                    <?php if ($felicitadoHoy): ?>
                      <span class="badge rounded-pill px-2 py-1 flex-shrink-0" style="background:#ffe4e6; color:#be123c; border:1px solid #fecdd3; font-size:.8rem; font-weight:600;">
                        <i class="bi bi-gift-fill me-1"></i>Felicitad@
                      </span>
                    <?php else: ?>
                      <button class="btn btn-sm fw-semibold px-2 py-1 flex-shrink-0 text-white" style="background:#be123c; border:1px solid #be123c; border-radius:6px; font-size:.82rem;" onclick="enviarTarjetaCumple('<?= htmlspecialchars(addslashes($cumpleHoy['Nombre'])) ?>', '<?= htmlspecialchars(addslashes($cumpleHoy['Email'])) ?>', <?= $cumpleHoy['ID_Donante'] ?>)">
                        <i class="bi bi-gift-fill me-1"></i>Felicitar
                      </button>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="alert alert-light border d-flex align-items-center gap-3 p-3 mb-3" style="border-radius:10px;">
                  <div class="d-flex align-items-center justify-content-center bg-light text-secondary rounded-circle" style="width: 40px; height: 40px; min-width: 40px;">
                    <i class="bi bi-calendar-check fs-5"></i>
                  </div>
                  <div class="text-muted" style="font-size:.88rem;">
                    Hoy no hay cumpleaños de donantes registrados. ¡Revisa la lista de próximos días!
                  </div>
                </div>
              <?php endif; ?>

              <?php
                $mesesEs = ['','Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
                $mesActualNombre = $mesesEs[(int)date('n')] ?? date('F');
                $diaHoy = (int)date('j');
                $anioHoy = (int)date('Y');

                $cumplesProximosMes = [];
                $cumplesAnterioresMes = [];
                $pendientesMes = 0;

                foreach ($cumplesMes as $cm) {
                    $diaC = (int)$cm['DiaCumple'];
                    $yaEnviadoAnio = !empty($cm['UltimoCumpleEnviado']) && ((int)date('Y', strtotime($cm['UltimoCumpleEnviado'])) === $anioHoy);
                    if ($diaC < $diaHoy) {
                        $cumplesAnterioresMes[] = $cm;
                        if (!$yaEnviadoAnio) {
                            $pendientesMes++;
                        }
                    } else {
                        $cumplesProximosMes[] = $cm;
                    }
                }
              ?>
              <!-- Menú de cumpleaños del mes: Próximos / Anteriores -->
              <div class="d-flex justify-content-between align-items-center mt-3 mb-2">
                <h6 class="text-muted fw-bold text-uppercase mb-0" style="font-size:.78rem;letter-spacing:.04em;">Cumpleaños de <?= $mesActualNombre ?></h6>
                <?php if ($pendientesMes > 0): ?>
                  <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:.78rem;">
                    <i class="bi bi-exclamation-circle me-1"></i><?= $pendientesMes ?> <?= $pendientesMes === 1 ? 'pendiente' : 'pendientes' ?>
                  </span>
                <?php endif; ?>
              </div>

              <ul class="nav nav-pills nav-fill p-1 rounded mb-2" style="background:#f3f4f6; font-size:.84rem;" role="tablist">
                <li class="nav-item" role="presentation">
                  <button class="nav-link active py-1 px-2 fw-semibold" id="tab-cumples-proximos" data-bs-toggle="pill" data-bs-target="#pane-cumples-proximos" type="button" role="tab" style="border-radius:.35rem;font-size:.84rem;">
                    <i class="bi bi-calendar-event me-1"></i>Próximos (<?= count($cumplesProximosMes) ?>)
                  </button>
                </li>
                <li class="nav-item" role="presentation">
                  <button class="nav-link py-1 px-2 fw-semibold" id="tab-cumples-anteriores" data-bs-toggle="pill" data-bs-target="#pane-cumples-anteriores" type="button" role="tab" style="border-radius:.35rem;font-size:.84rem;">
                    <i class="bi bi-clock-history me-1"></i>Anteriores (<?= count($cumplesAnterioresMes) ?>)
                    <?php if ($pendientesMes > 0): ?>
                      <span class="badge bg-warning text-dark ms-1" style="font-size:.74rem;"><?= $pendientesMes ?></span>
                    <?php endif; ?>
                  </button>
                </li>
              </ul>

              <div class="tab-content">
                <!-- Pestaña 1: Hoy y Próximos del mes -->
                <div class="tab-pane fade show active" id="pane-cumples-proximos" role="tabpanel">
                  <div class="list-group list-group-flush" style="max-height: 260px; overflow-y: auto;">
                    <?php if (empty($cumplesProximosMes)): ?>
                      <div class="text-muted py-3 text-center" style="font-size:.86rem;">No hay cumpleaños próximos en <?= $mesActualNombre ?>.</div>
                    <?php else: ?>
                      <?php foreach ($cumplesProximosMes as $cm): ?>
                        <?php
                          $diaC = (int)$cm['DiaCumple'];
                          $yaEnviadoAnio = !empty($cm['UltimoCumpleEnviado']) && ((int)date('Y', strtotime($cm['UltimoCumpleEnviado'])) === $anioHoy);
                          $esHoy = ($diaC === $diaHoy);
                        ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center px-1 py-2">
                          <div class="me-2">
                            <span class="fw-semibold text-dark" style="font-size:.92rem;"><?= htmlspecialchars($cm['NombreCompleto']) ?></span>
                            <?php if ($yaEnviadoAnio): ?>
                              <span class="badge rounded-pill ms-1" style="background:#eef6ee;color:#2e844a;font-size:.76rem;"><i class="bi bi-check-circle-fill me-1"></i>Enviado</span>
                            <?php elseif ($esHoy): ?>
                              <span class="badge rounded-pill ms-1" style="background:#ffe4e6;color:#be123c;font-size:.76rem;">¡Hoy!</span>
                            <?php endif; ?>
                            <br>
                            <span style="font-size:.84rem;color:#475569;">
                              <?php if ($esHoy): ?>
                                Cumple hoy (<?= date('d/m', strtotime($cm['FechaNacimiento'])) ?>)
                              <?php else: ?>
                                Cumple el <?= date('d/m', strtotime($cm['FechaNacimiento'])) ?> (en <?= $cm['DiasRestantes'] ?> <?= $cm['DiasRestantes'] == 1 ? 'día' : 'días' ?>)
                              <?php endif; ?>
                            </span>
                          </div>
                          <?php if ($yaEnviadoAnio): ?>
                            <a href="tarjeta-cumpleanos.php?id=<?= $cm['ID_Donante'] ?>" target="_blank" class="btn btn-sm btn-outline-purple flex-shrink-0 py-1 px-2" style="font-size:.82rem;" title="Ver tarjeta PDF enviada">
                              <i class="bi bi-envelope-paper-heart me-1"></i>Ver Tarjeta
                            </a>
                          <?php else: ?>
                            <button class="btn btn-sm btn-outline-purple flex-shrink-0 py-1 px-2" style="font-size:.82rem;"
                                    onclick="enviarTarjetaCumple('<?= htmlspecialchars(addslashes($cm['Nombre'])) ?>', '<?= htmlspecialchars(addslashes($cm['Email'])) ?>', <?= $cm['ID_Donante'] ?>)">
                              <i class="bi bi-envelope-paper-heart me-1"></i>Tarjeta
                            </button>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                </div>

                <!-- Pestaña 2: Anteriores del mes -->
                <div class="tab-pane fade" id="pane-cumples-anteriores" role="tabpanel">
                  <div class="list-group list-group-flush" style="max-height: 260px; overflow-y: auto;">
                    <?php if (empty($cumplesAnterioresMes)): ?>
                      <div class="text-muted py-3 text-center" style="font-size:.86rem;">No hay cumpleaños anteriores en <?= $mesActualNombre ?>.</div>
                    <?php else: ?>
                      <?php foreach ($cumplesAnterioresMes as $cm): ?>
                        <?php
                          $yaEnviadoAnio = !empty($cm['UltimoCumpleEnviado']) && ((int)date('Y', strtotime($cm['UltimoCumpleEnviado'])) === $anioHoy);
                        ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center px-1 py-2 <?= !$yaEnviadoAnio ? 'bg-light rounded' : '' ?>">
                          <div class="me-2">
                            <span class="fw-semibold text-dark" style="font-size:.92rem;"><?= htmlspecialchars($cm['NombreCompleto']) ?></span>
                            <?php if ($yaEnviadoAnio): ?>
                              <span class="badge rounded-pill ms-1" style="background:#eef6ee;color:#2e844a;font-size:.76rem;"><i class="bi bi-check-circle-fill me-1"></i>Enviado</span>
                            <?php else: ?>
                              <span class="badge bg-warning-subtle text-warning-emphasis border ms-1" style="font-size:.76rem;">Pendiente</span>
                            <?php endif; ?>
                            <br>
                            <span style="font-size:.84rem;color:#475569;">
                              Cumplió el <?= date('d/m', strtotime($cm['FechaNacimiento'])) ?>
                              <?= !$yaEnviadoAnio ? '— Sin enviar aún' : '' ?>
                            </span>
                          </div>
                          <?php if ($yaEnviadoAnio): ?>
                            <a href="tarjeta-cumpleanos.php?id=<?= $cm['ID_Donante'] ?>" target="_blank" class="btn btn-sm btn-outline-purple flex-shrink-0 py-1 px-2" style="font-size:.82rem;" title="Ver tarjeta PDF enviada">
                              <i class="bi bi-envelope-paper-heart me-1"></i>Ver Tarjeta
                            </a>
                          <?php else: ?>
                            <button class="btn btn-sm btn-purple fw-semibold flex-shrink-0 py-1 px-2" style="font-size:.82rem;"
                                    onclick="enviarTarjetaCumple('<?= htmlspecialchars(addslashes($cm['Nombre'])) ?>', '<?= htmlspecialchars(addslashes($cm['Email'])) ?>', <?= $cm['ID_Donante'] ?>)">
                              <i class="bi bi-envelope-paper-heart me-1"></i>Enviar ahora
                            </button>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

            </div>
          </div>

              <!-- Historial de Donaciones Recientes -->
          <div class="card-sf">
            <div class="card-sf-header">
              <span><i class="bi bi-clock-history me-2"></i> Últimos Donativos Ingresados</span>
              <a href="donativos.php" class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold" style="color:#721896;font-size:.8rem;">Ver listado</a>
            </div>
            <div class="card-body p-0">
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead class="table-light small">
                    <tr>
                      <th>Donante</th>
                      <th>Monto</th>
                      <th>Método</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (empty($donacionesRecientes)): ?>
                      <tr>
                        <td colspan="3" class="text-center py-4 text-muted">No hay donaciones recientes.</td>
                      </tr>
                    <?php else: ?>
                      <?php foreach ($donacionesRecientes as $donacion): ?>
                        <tr>
                          <td>
                            <span class="fw-semibold text-dark"><?= htmlspecialchars($donacion['Donante']) ?></span>
                          </td>
                          <td>
                            <?php 
                              $esEspecieRec = ($donacion['TipoDonacion'] === 'En Especie' || $donacion['TipoDonacion'] === 'Bienes / Mobiliario' || (float)$donacion['MontoDonacion'] <= 0);
                            ?>
                            <?php if (!$esEspecieRec && (float)$donacion['MontoDonacion'] > 0): ?>
                              <span class="fw-bold text-dark">
                                $<?= number_format((float)$donacion['MontoDonacion'], 2) ?>
                              </span>
                            <?php else: ?>
                              <span class="text-secondary small fw-semibold" title="<?= htmlspecialchars($donacion['DescripcionEspecie'] ?? '') ?>">
                                <i class="bi bi-box-seam me-1"></i><?= htmlspecialchars($donacion['DescripcionEspecie'] ? (mb_strlen($donacion['DescripcionEspecie']) > 25 ? mb_substr($donacion['DescripcionEspecie'], 0, 22) . '...' : $donacion['DescripcionEspecie']) : 'En especie') ?>
                              </span>
                            <?php endif; ?>
                          </td>
                          <td>
                            <span class="badge bg-light text-secondary border">
                              <i class="bi bi-credit-card-2-front me-1"></i><?= htmlspecialchars($donacion['TipoDonacion']) ?>
                            </span>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

        </div>

        <!-- Columna 3: Accesos Rápidos y Vista Previa de Tarjeta -->
        <div class="col-lg-3">

          <!-- Vista Previa Tarjeta de Cumpleaños -->
          <div class="card-sf text-center p-3">
            <span class="text-muted small fw-bold text-uppercase d-block mb-2">Diseño de Tarjeta GESMujer</span>
            <div class="mb-2 shadow-sm rounded-3 overflow-hidden border">
              <img src="../../assets/img/cumpleanos_banner.png" alt="Tarjeta Oficial de Cumpleaños GESMujer" class="img-fluid w-100 d-block">
            </div>
            <div class="text-purple fw-bold fst-italic small mb-1">¡Que tengas el mejor de los días!</div>
            <span class="badge px-3 py-1" style="background-color: #f3e8ff; color: #721896; border: 1px solid #d8b4fe;"> 
              Familia GESMujer Oaxaca
            </span>
          </div>

          <!-- Crédito discreto de desarrollo -->
          <div class="d-flex justify-content-center mt-2">
            <div class="sf-dev-credit px-3 py-2 text-center" style="background:#ffffff;border:1px solid #e5e7eb;border-left:3px solid #721896;border-radius:6px;font-size:.76rem;color:#475569;box-shadow:0 1px 2px rgba(0,0,0,.03);">
              <div class="fw-semibold text-dark">Desarrollado por: <span style="color:#721896;">ARH</span></div>
              <div class="text-muted" style="font-size:.7rem;">Módulo de Donaciones &bull; SySGES</div>
            </div>
          </div>

        </div>

      </div>

    </main>
  </div>
</div>

    <?php
      $returnUrlCorreo = '../index.php';
      require_once __DIR__ . '/modal-correo.php';
    ?>

    <!-- Modal: Generar Reporte PDF con Vista Previa al Lado (Agrupado por Categorías) -->
    <div class="modal fade" id="modalReportePDF" tabindex="-1" aria-labelledby="modalReportePDFLabel" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-xl modal-fullscreen-lg-down">
        <div class="modal-content border-0 shadow">
          <div class="modal-header text-white" style="background:#721896;">
            <div class="d-flex align-items-center gap-2">
              <h5 class="modal-title mb-0" id="modalReportePDFLabel">
                <i class="bi bi-file-earmark-pdf-fill me-2 text-danger"></i> Generar Reporte PDF de Aportaciones
              </h5>
            </div>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
          </div>
          
          <div class="modal-body p-0">
            <div class="row g-0">
              
              <!-- Columna Izquierda: Parámetros del Reporte -->
              <div class="col-lg-4 col-md-5 p-3 p-md-4 border-end bg-light d-flex flex-column justify-content-between">
                <div>
                  <h6 class="fw-bold text-dark mb-3">
                    <i class="bi bi-sliders2 text-purple me-1"></i> Parámetros del Reporte
                  </h6>

                  <div class="mb-3">
                    <label class="form-label fw-semibold small text-muted text-uppercase">Periodo Rápido</label>
                    <select class="form-select form-select-sm" id="rangoRapidoIndex" onchange="cambiarRangoFechasIndex(this.value)">
                      <option value="mes_actual">Mes Actual (<?= date('F Y') ?>)</option>
                      <option value="mes_anterior">Mes Anterior</option>
                      <option value="anio_actual">Todo el Año Actual (<?= date('Y') ?>)</option>
                      <option value="ultimos_3_meses">Últimos 3 Meses</option>
                      <option value="todos">Todo el Historial Histórico</option>
                      <option value="personalizado" selected>Rango Personalizado de Fechas</option>
                    </select>
                  </div>

                  <div class="row g-2 mb-3">
                    <div class="col-6">
                      <label class="form-label fw-semibold small text-muted text-uppercase">Fecha Inicio</label>
                      <input type="date" class="form-control form-control-sm" name="fecha_inicio" id="rep_fecha_inicio_idx" value="<?= date('Y-m-01') ?>">
                    </div>
                    <div class="col-6">
                      <label class="form-label fw-semibold small text-muted text-uppercase">Fecha Fin</label>
                      <input type="date" class="form-control form-control-sm" name="fecha_fin" id="rep_fecha_fin_idx" value="<?= date('Y-m-d') ?>">
                    </div>
                  </div>


                  <button type="button" class="btn btn-outline-purple btn-sm w-100 mb-2" onclick="recargarPreviewPDFIndex()">
                    <i class="bi bi-arrow-clockwise me-1"></i> Actualizar Vista Previa
                  </button>
                </div>

                <div class="pt-3 border-top mt-2">
                </div>
              </div>

              <!-- Columna Derecha: Visualización del Reporte al Ladito -->
              <div class="col-lg-8 col-md-7 p-3 bg-white d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom flex-wrap gap-2">
                  <div>
                    <span class="fw-semibold text-dark small">
                      <i class="bi bi-eye-fill text-purple me-1"></i> Vista Previa del Documento
                    </span>
                  </div>
                  <div>
                    <a href="reporte-pdf.php?fecha_inicio=<?= date('Y-m-01') ?>&fecha_fin=<?= date('Y-m-d') ?>&descargar=1" id="btnDescargarTopIdx" class="btn btn-sm btn-danger fw-semibold" title="Descargar archivo PDF">
                      <i class="bi bi-download me-1"></i> Descargar Reporte PDF
                    </a>
                  </div>
                </div>

                <div class="position-relative flex-grow-1 border rounded-3 bg-light overflow-hidden" style="min-height: 520px; height: 560px;">
                  <div id="previewSpinnerIdx" class="position-absolute top-50 start-50 translate-middle text-center" style="display:none; z-index:10;">
                    <div class="spinner-border text-purple" role="status"></div>
                    <small class="text-muted d-block mt-2 fw-semibold">Generando vista previa del reporte...</small>
                  </div>
                  <iframe id="iframePreviewReporteIndex" src="reporte-preview.php?fecha_inicio=<?= date('Y-m-01') ?>&fecha_fin=<?= date('Y-m-d') ?>" style="width: 100%; height: 100%; border: 0;" title="Vista previa del reporte PDF"></iframe>
                </div>
              </div>

            </div>
          </div>

          <div class="modal-footer bg-light py-2 px-3 justify-content-between">
            <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cerrar</button>
          </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Scripts -->
    <script src="../../assets/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
      function prepararCorreo(nombre, email, idDonante) {
        limpiarDestinatarios();
        cerrarSelectorDonantes();
        document.getElementById('correo_nombre').value = nombre || '';
        document.getElementById('correo_email').value = email || '';
        const idInput = document.getElementById('correo_id_donante');
        if (idInput) idInput.value = idDonante || '';
        selPlantilla('personalizado');
        new bootstrap.Modal(document.getElementById('modalEnviarCorreo')).show();
      }

      function enviarTarjetaCumple(nombre, email, idDonante) {
        limpiarDestinatarios();
        cerrarSelectorDonantes();
        document.getElementById('correo_nombre').value = nombre || '';
        document.getElementById('correo_email').value = email || '';
        const idInput = document.getElementById('correo_id_donante');
        if (idInput) idInput.value = idDonante || '';
        selPlantilla('cumpleanos');
        new bootstrap.Modal(document.getElementById('modalEnviarCorreo')).show();
      }

      function cambiarRangoFechasIndex(tipo) {
        const hoy = new Date();
        const y = hoy.getFullYear();
        const m = hoy.getMonth();
        const fi = document.getElementById('rep_fecha_inicio_idx');
        const ff = document.getElementById('rep_fecha_fin_idx');

        const format = (d) => {
          const year = d.getFullYear();
          const month = String(d.getMonth() + 1).padStart(2, '0');
          const day = String(d.getDate()).padStart(2, '0');
          return `${year}-${month}-${day}`;
        };

        if (tipo === 'mes_actual') {
          fi.value = format(new Date(y, m, 1));
          ff.value = format(new Date(y, m + 1, 0));
        } else if (tipo === 'mes_anterior') {
          fi.value = format(new Date(y, m - 1, 1));
          ff.value = format(new Date(y, m, 0));
        } else if (tipo === 'anio_actual') {
          fi.value = `${y}-01-01`;
          ff.value = `${y}-12-31`;
        } else if (tipo === 'ultimos_3_meses') {
          fi.value = format(new Date(y, m - 2, 1));
          ff.value = format(new Date(y, m + 1, 0));
        } else if (tipo === 'todos') {
          fi.value = '';
          ff.value = '';
        }
        recargarPreviewPDFIndex();
      }

      function obtenerURLPreviewIndex() {
        const fi = document.getElementById('rep_fecha_inicio_idx')?.value || '';
        const ff = document.getElementById('rep_fecha_fin_idx')?.value || '';
        const params = new URLSearchParams();
        if (fi) params.set('fecha_inicio', fi);
        if (ff) params.set('fecha_fin', ff);
        return 'reporte-preview.php?' + params.toString();
      }

      function obtenerURLPDFIndex(esDescarga = false) {
        const fi = document.getElementById('rep_fecha_inicio_idx')?.value || '';
        const ff = document.getElementById('rep_fecha_fin_idx')?.value || '';
        const params = new URLSearchParams();
        if (fi) params.set('fecha_inicio', fi);
        if (ff) params.set('fecha_fin', ff);
        if (esDescarga) params.set('descargar', '1');
        return 'reporte-pdf.php?' + params.toString();
      }

      function recargarPreviewPDFIndex() {
        const iframe = document.getElementById('iframePreviewReporteIndex');
        const spinner = document.getElementById('previewSpinnerIdx');
        const badge = document.getElementById('previewEstadoBadgeIdx');
        if (!iframe) return;

        const urlPreview = obtenerURLPreviewIndex();
        const urlVerPDF = obtenerURLPDFIndex(false);
        const urlDescarga = obtenerURLPDFIndex(true);

        const btnDesc = document.getElementById('btnDescargarPDFIdx');
        const btnDescTop = document.getElementById('btnDescargarTopIdx');
        const btnDescFooter = document.getElementById('btnDescargarFooterIdx');
        if (btnDesc) btnDesc.href = urlDescarga;
        if (btnDescTop) btnDescTop.href = urlDescarga;
        if (btnDescFooter) btnDescFooter.href = urlDescarga;

        if (spinner) spinner.style.display = 'block';
        if (badge) {
          badge.className = 'badge bg-warning-subtle text-warning border border-warning-subtle ms-1';
          badge.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Actualizando...';
        }

        iframe.src = urlPreview;
        iframe.onload = function() {
          if (spinner) spinner.style.display = 'none';
          if (badge) {
            badge.className = 'badge bg-success-subtle text-success border border-success-subtle ms-1';
            badge.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> Listo para verificar';
          }
        };
      }

      document.addEventListener('DOMContentLoaded', () => {
        cambiarPlantilla();

        const modalReporte = document.getElementById('modalReportePDF');
        if (modalReporte) {
          modalReporte.addEventListener('shown.bs.modal', () => {
            recargarPreviewPDFIndex();
          });
        }
        document.getElementById('rep_fecha_inicio_idx')?.addEventListener('change', () => {
          const sel = document.getElementById('rangoRapidoIndex');
          if (sel) sel.value = 'personalizado';
          recargarPreviewPDFIndex();
        });
        document.getElementById('rep_fecha_fin_idx')?.addEventListener('change', () => {
          const sel = document.getElementById('rangoRapidoIndex');
          if (sel) sel.value = 'personalizado';
          recargarPreviewPDFIndex();
        });

        <?php if (isset($_GET['status']) && $_GET['status'] === 'sent'): ?>
          Swal.fire({
            icon: 'success',
            title: '¡Correo enviado!',
            text: 'El mensaje ha sido enviado exitosamente al donante.',
            confirmButtonColor: '#721896'
          });
        <?php elseif (isset($_GET['status']) && $_GET['status'] === 'error'): ?>
          Swal.fire({
            icon: 'error',
            title: 'Error al enviar el correo',
            text: <?= json_encode($_GET['msg'] ?? 'No se pudo enviar el mensaje.') ?>,
            confirmButtonColor: '#721896'
          });
        <?php endif; ?>

        cargarConsultasGuardadasUI();
      });

      // ─── BUSCADOR PRINCIPAL CON CONSULTAS CREADAS E HISTORIAL AUTOMÁTICO ──────
      const LS_KEY_HIST = 'sysges_donaciones_hist_busquedas';
      const NOMBRES_VISTAS = {
        todos: 'Todos los contactos',
        recientes: 'Contactos recientes',
        cumples_mes: 'Cumpleaños de este mes',
        activos: 'Donantes activos',
        inactivos: 'Donantes inactivos',
        con_rfc: 'Con datos fiscales (RFC)',
        donativos_recientes: 'Donativos recientes'
      };
      let timerBuscadorPrincipal = null;
      let timerAutoGuardarHist = null;
      let vistaActualPrincipal = '';

      function escHtmlIdx(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
      }

      function getHistorialBusquedas() {
        try { return JSON.parse(localStorage.getItem(LS_KEY_HIST) || '[]'); } catch(e) { return []; }
      }
      function guardarEnHistorialBusquedas(q, vista) {
        const texto = (q || '').trim();
        if (!texto && !vista) return;
        let hist = getHistorialBusquedas();
        hist = hist.filter(h => !(h.q === texto && h.vista === vista));
        hist.unshift({ q: texto, vista: vista || 'todos', ts: Date.now() });
        localStorage.setItem(LS_KEY_HIST, JSON.stringify(hist.slice(0, 10)));
        cargarConsultasGuardadasUI();
      }
      function eliminarItemHistorial(idx, e) {
        if (e) e.stopPropagation();
        const hist = getHistorialBusquedas();
        hist.splice(idx, 1);
        localStorage.setItem(LS_KEY_HIST, JSON.stringify(hist));
        cargarConsultasGuardadasUI();
        mostrarHistorialBusquedas();
      }
      function limpiarHistorialBusquedas(e) {
        if (e) e.stopPropagation();
        localStorage.removeItem(LS_KEY_HIST);
        cargarConsultasGuardadasUI();
        mostrarHistorialBusquedas();
      }

      function cargarConsultasGuardadasUI() {
        const hist = getHistorialBusquedas();
        const grp = document.getElementById('grpConsultasGuardadas');
        if (grp) {
          grp.innerHTML = hist.map((h, i) => {
            const label = h.q
              ? `${NOMBRES_VISTAS[h.vista] || 'Todos'}: ${h.q}`
              : (NOMBRES_VISTAS[h.vista] || 'Consulta');
            return `<option value="hist:${i}">${escHtmlIdx(label)}</option>`;
          }).join('');
        }
      }

      function mostrarHistorialBusquedas() {
        const dd = document.getElementById('dropdownHistorialBusquedas');
        if (!dd) return;
        const hist = getHistorialBusquedas();
        let html = '';

        if (hist.length) {
          html += `<div class="hist-section-title">
            <span><i class="bi bi-clock-history me-1"></i>Búsquedas recientes (guardadas automáticamente)</span>
            <button type="button" class="btn btn-sm p-0 text-decoration-none border-0" style="font-size:.68rem;color:#721896;" onclick="limpiarHistorialBusquedas(event)">Borrar historial</button>
          </div>`;
          html += hist.map((h, i) => `
            <div class="hist-item" onclick="aplicarItemHistorial(${i})">
              <div>
                <i class="bi bi-search me-2 text-muted"></i>
                <span>${escHtmlIdx(h.q || NOMBRES_VISTAS[h.vista] || 'Consulta')}</span>
                ${h.q ? `<small class="badge bg-light text-secondary border ms-1">${escHtmlIdx(NOMBRES_VISTAS[h.vista] || 'Todos')}</small>` : ''}
              </div>
              <button type="button" class="btn btn-sm p-0 text-muted border-0" onclick="eliminarItemHistorial(${i}, event)" title="Quitar"><i class="bi bi-x-lg"></i></button>
            </div>
          `).join('');
        } else {
          html = `<div class="p-3 text-center text-muted small">Escribe para buscar o selecciona una consulta. Todo lo que busques se guarda aquí automáticamente.</div>`;
        }

        dd.innerHTML = html;
        dd.style.display = 'block';
      }

      function ocultarHistorialBusquedas() {
        const dd = document.getElementById('dropdownHistorialBusquedas');
        if (dd) dd.style.display = 'none';
      }

      function aplicarItemHistorial(idx) {
        const hist = getHistorialBusquedas();
        const h = hist[idx];
        if (!h) return;
        vistaActualPrincipal = h.vista || 'todos';
        document.getElementById('inputBuscadorPrincipal').value = h.q || '';
        const sel = document.getElementById('selectConsultaVista');
        if (sel && NOMBRES_VISTAS[vistaActualPrincipal]) sel.value = vistaActualPrincipal;
        ocultarHistorialBusquedas();
        buscarPrincipalAhora(false);
      }

      document.addEventListener('click', e => {
        if (!document.getElementById('wrapBuscadorPrincipal')?.contains(e.target)) {
          ocultarHistorialBusquedas();
        }
      });

      function seleccionarChipConsulta(vista) {
        vistaActualPrincipal = vista;
        const sel = document.getElementById('selectConsultaVista');
        if (sel) sel.value = vista;
        buscarPrincipalAhora(true);
      }

      function ejecutarConsultaVista(val) {
        if (!val) { limpiarConsultaPrincipal(); return; }
        if (val.startsWith('hist:')) {
          aplicarItemHistorial(parseInt(val.split(':')[1], 10));
          return;
        }
        seleccionarChipConsulta(val);
      }

      function manejarInputBuscadorPrincipal(val) {
        clearTimeout(timerBuscadorPrincipal);
        clearTimeout(timerAutoGuardarHist);
        const limpio = (val || '').trim();
        document.getElementById('btnLimpiarBuscadorPrincipal')?.classList.toggle('d-none', !limpio && !vistaActualPrincipal);
        if (limpio.length === 0 && !vistaActualPrincipal) {
          document.getElementById('panelResultadosConsulta')?.classList.add('d-none');
          return;
        }
        timerBuscadorPrincipal = setTimeout(() => {
          if (!vistaActualPrincipal) vistaActualPrincipal = 'todos';
          buscarPrincipalAhora(false);
        }, 280);
        if (limpio.length >= 2) {
          timerAutoGuardarHist = setTimeout(() => {
            guardarEnHistorialBusquedas(limpio, vistaActualPrincipal || 'todos');
          }, 900);
        }
      }

      function limpiarConsultaPrincipal() {
        clearTimeout(timerBuscadorPrincipal);
        clearTimeout(timerAutoGuardarHist);
        vistaActualPrincipal = '';
        document.getElementById('inputBuscadorPrincipal').value = '';
        const sel = document.getElementById('selectConsultaVista');
        if (sel) sel.value = '';
        document.getElementById('panelResultadosConsulta')?.classList.add('d-none');
        document.getElementById('btnLimpiarBuscadorPrincipal')?.classList.add('d-none');
        ocultarHistorialBusquedas();
      }

      function buscarPrincipalAhora(guardarEnHist) {
        clearTimeout(timerAutoGuardarHist);
        const q = (document.getElementById('inputBuscadorPrincipal')?.value || '').trim();
        const vista = vistaActualPrincipal || 'todos';
        vistaActualPrincipal = vista;
        ocultarHistorialBusquedas();

        document.getElementById('btnLimpiarBuscadorPrincipal')?.classList.remove('d-none');

        if (guardarEnHist) {
          guardarEnHistorialBusquedas(q, vista);
        }

        const tituloBase = NOMBRES_VISTAS[vista] || 'Resultados';
        document.getElementById('tituloResultadosConsulta').textContent = q ? `${tituloBase} — "${q}"` : tituloBase;

        fetch(`ajax/consulta_principal.php?vista=${encodeURIComponent(vista)}&q=${encodeURIComponent(q)}`)
          .then(r => r.json())
          .then(data => {
            if (!data.success) return;
            renderizarResultadosConsulta(data);
          })
          .catch(() => {});
      }

      function renderizarResultadosConsulta(data) {
        const panel = document.getElementById('panelResultadosConsulta');
        const thead = document.getElementById('theadResultadosConsulta');
        const tbody = document.getElementById('tbodyResultadosConsulta');
        const badge = document.getElementById('badgeTotalResultados');
        panel.classList.remove('d-none');
        badge.textContent = `${data.total} ${data.total === 1 ? 'resultado' : 'resultados'}`;

        if (!data.registros || !data.registros.length) {
          thead.innerHTML = '';
          tbody.innerHTML = '<tr><td class="text-center py-4 text-muted"><i class="bi bi-inbox fs-3 d-block mb-1"></i>No se encontraron registros para esta consulta.</td></tr>';
          return;
        }

        if (data.tipo === 'donativos') {
          thead.innerHTML = `
            <tr>
              <th>Folio</th>
              <th>Donante</th>
              <th>Aportación</th>
              <th>Método</th>
              <th>Fecha</th>
              <th class="text-center">Acciones</th>
            </tr>
          `;
          tbody.innerHTML = data.registros.map(r => {
            const montoHtml = Number(r.MontoDonacion) > 0
              ? `<span class="fw-bold text-success">$${Number(r.MontoDonacion).toLocaleString('es-MX',{minimumFractionDigits:2})} MXN</span>`
              : `<span class="badge bg-info-subtle text-info border">${escHtmlIdx(r.DescripcionEspecie || 'En Especie')}</span>`;
            const fecha = r.FechaDonacion ? new Date(r.FechaDonacion.replace(/-/g,'/')).toLocaleDateString('es-MX') : '-';
            return `
              <tr>
                <td class="text-muted fw-semibold">#${r.ID_Donativo}</td>
                <td class="fw-semibold text-dark">${escHtmlIdx(r.NombreCompleto)}</td>
                <td>${montoHtml}</td>
                <td><span class="badge bg-light text-dark border">${escHtmlIdx(r.TipoDonacion || 'Efectivo')}</span></td>
                <td class="text-muted small">${fecha}</td>
                <td class="text-center">
                  <a href="carta-agradecimiento.php?id=${r.ID_Donativo}" target="_blank" class="btn btn-sm btn-outline-danger py-0 px-2" title="Ver Carta PDF">
                    <i class="bi bi-file-earmark-pdf-fill"></i>
                  </a>
                </td>
              </tr>
            `;
          }).join('');
          return;
        }

        thead.innerHTML = `
          <tr>
            <th>ID</th>
            <th>Donante</th>
            <th>Contacto</th>
            <th>RFC / Ciudad</th>
            <th class="text-center">Estado</th>
            <th class="text-end">Total Donado</th>
            <th class="text-center">Acciones</th>
          </tr>
        `;
        tbody.innerHTML = data.registros.map(d => {
          const estBadge = d.Estatus === 'Inactivo'
            ? '<span class="badge bg-secondary-subtle text-secondary">Inactivo</span>'
            : '<span class="badge bg-success-subtle text-success">Activo</span>';
          const nomEsc = escHtmlIdx(d.NombreCompleto).replace(/'/g, "\\'");
          const emEsc  = escHtmlIdx(d.Email || '').replace(/'/g, "\\'");
          const cumStr = d.FechaNacimiento ? `<small class="text-danger d-block"><i class="bi bi-gift me-1"></i>${d.FechaNacimiento.split('-').reverse().slice(0,2).join('/')}</small>` : '';
          return `
            <tr>
              <td class="text-muted fw-semibold" style="font-size:.78rem;">#${d.ID_Donante}</td>
              <td>
                <strong class="text-dark">${escHtmlIdx(d.NombreCompleto)}</strong>
                ${cumStr}
              </td>
              <td>
                <div class="small">${escHtmlIdx(d.Email || 'Sin correo')}</div>
                ${d.Telefono ? `<small class="text-muted">${escHtmlIdx(d.Telefono)}</small>` : ''}
              </td>
              <td>
                ${d.RFC ? `<span class="badge bg-light text-dark border font-monospace">${escHtmlIdx(d.RFC)}</span><br>` : ''}
                <small class="text-muted">${escHtmlIdx([d.Ciudad, d.Estado].filter(Boolean).join(', '))}</small>
              </td>
              <td class="text-center">${estBadge}</td>
              <td class="text-end fw-bold text-success">$${Number(d.TotalDonado || 0).toLocaleString('es-MX',{minimumFractionDigits:2})}</td>
              <td class="text-center">
                <div class="btn-group btn-group-sm">
                  <button type="button" class="btn btn-outline-secondary" title="Enviar correo" onclick="prepararCorreo('${nomEsc}','${emEsc}',${d.ID_Donante})">
                    <i class="bi bi-envelope"></i>
                  </button>
                  <a href="donativo-nuevo.php?id_donante=${d.ID_Donante}" class="btn btn-outline-success" title="Registrar donativo">
                    <i class="bi bi-cash-coin"></i>
                  </a>
                  <a href="donante-editar.php?id=${d.ID_Donante}" class="btn btn-outline-primary" title="Editar donante">
                    <i class="bi bi-pencil"></i>
                  </a>
                </div>
              </td>
            </tr>
          `;
        }).join('');
      }
      function completarTareaDashboard(idActividad, btn) {
        if (btn) btn.disabled = true;
        const fd = new FormData();
        fd.append('accion', 'completar');
        fd.append('id_actividad', idActividad);
        fetch('acciones/actividad-donante.php', { method: 'POST', body: fd })
          .then(r => r.json())
          .then(res => {
            if (!res.success) {
              if (btn) btn.disabled = false;
              return;
            }
            const item = btn ? btn.closest('.dash-tarea-item') : null;
            if (item) item.remove();
            const restantes = document.querySelectorAll('#dash_tareas_lista .dash-tarea-item').length;
            const badge = document.getElementById('dash_tareas_count');
            if (badge) badge.textContent = restantes;
            if (restantes === 0) {
              const body = document.getElementById('dash_tareas_body');
              if (body) {
                body.innerHTML = `<div class="text-center py-4 px-3 text-muted small"><i class="bi bi-check2-circle fs-4 d-block mb-1 opacity-50"></i>No tienes tareas pendientes por realizar.</div>`;
              }
            }
          })
          .catch(() => { if (btn) btn.disabled = false; });
      }
    </script>
  </body>
</html>

