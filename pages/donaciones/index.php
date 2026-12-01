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
            <button class="btn btn-outline-secondary btn-sm px-3 py-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#modalEnviarCorreo">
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

      <!-- Tarjetas de Métricas (KPIs) -->
      <div class="row g-3 mb-4">
        
        <div class="col-12 col-md-4">
          <div class="card kpi-card bg-white p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <span class="text-muted small fw-semibold text-uppercase">Total Recaudado</span>
                <h3 class="fw-bold text-success mb-0 mt-1">$<?= number_format($totalRecaudado, 2) ?></h3>
                <small class="text-muted">Fondo acumulado</small>
              </div>
              <div class="rounded-circle bg-success-subtle p-3 text-success fs-4 d-flex align-items-center justify-content-center" style="width:52px; height:52px;">
                <i class="bi bi-cash-coin"></i>
              </div>
            </div>
          </div>
        </div>

        <div class="col-12 col-md-4">
          <div class="card kpi-card bg-white p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <span class="text-muted small fw-semibold text-uppercase">Total Donantes</span>
                <h3 class="fw-bold text-dark mb-0 mt-1"><?= $totalDonantes ?></h3>
                <small class="text-muted">Personas e instituciones</small>
              </div>
              <div class="rounded-circle bg-primary-subtle p-3 text-primary fs-4 d-flex align-items-center justify-content-center" style="width:52px; height:52px;">
                <i class="bi bi-people-fill"></i>
              </div>
            </div>
          </div>
        </div>

        <div class="col-12 col-md-4">
          <div class="card kpi-card bg-white p-3 h-100">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <span class="text-muted small fw-semibold text-uppercase">Aportaciones</span>
                <h3 class="fw-bold text-purple mb-0 mt-1" style="color:#721896;"><?= $totalDonativos ?></h3>
                <small class="text-muted">Donativos registrados</small>
              </div>
              <div class="rounded-circle p-3 fs-4 d-flex align-items-center justify-content-center" style="background:#f3e8ff; color:#721896; width:52px; height:52px;">
                <i class="bi bi-piggy-bank-fill"></i>
              </div>
            </div>
          </div>
        </div>

      </div>

      <!-- Fila principal de 3 columnas estilo Salesforce -->
      <div class="row g-4">
        
        <!-- Columna 1: Donantes Recientes y Donaciones Clave -->
        <div class="col-lg-4">
          
          <!-- Tarjeta Donantes Recientes -->
          <div class="card-sf">
            <div class="card-sf-header">
              <span><i class="bi bi-person-lines-fill me-2 text-primary"></i> Donantes Recientes</span>
              <a href="donantes.php" class="btn btn-sm btn-link text-decoration-none p-0">Ver todos</a>
            </div>
            <div class="card-body p-0">
              <ul class="list-group list-group-flush">
                <?php if (empty($donantesRecientes)): ?>
                  <li class="list-group-item text-center py-4 text-muted">No hay donantes registrados aún.</li>
                <?php else: ?>
                  <?php foreach ($donantesRecientes as $donante): ?>
                    <li class="list-group-item d-flex align-items-center justify-content-between py-3">
                      <div class="d-flex align-items-center gap-3">
                        <div class="avatar-circle" style="background:#8e3ec0;">
                          <?= strtoupper(substr($donante['NombreCompleto'] ?? 'D', 0, 1)) ?>
                        </div>
                        <div>
                          <div class="fw-semibold text-dark"><?= htmlspecialchars($donante['NombreCompleto']) ?></div>
                          <small class="text-muted"><i class="bi bi-envelope me-1"></i><?= htmlspecialchars($donante['Email'] ?: 'Sin correo') ?></small>
                        </div>
                      </div>
                      <button class="btn btn-sm btn-outline-secondary" onclick="prepararCorreo('<?= htmlspecialchars(addslashes($donante['NombreCompleto'])) ?>', '<?= htmlspecialchars(addslashes($donante['Email'])) ?>', <?= $donante['ID_Donante'] ?>)">
                        <i class="bi bi-send-fill"></i>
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
                  <div class="alert alert-warning d-flex align-items-center justify-content-between p-3 mb-2 border-0 shadow-sm" style="border-radius:10px; background:#fff8e6;">
                    <div class="d-flex align-items-center gap-3">
                      <div class="d-flex align-items-center justify-content-center bg-danger-subtle text-danger rounded-circle" style="width: 44px; height: 44px; min-width: 44px;">
                        <i class="bi bi-gift-fill text-danger" style="font-size: 1.4rem; line-height: 1; display: flex; align-items: center; justify-content: center;"></i>
                      </div>
                      <div>
                        <strong class="d-block text-dark">¡Hoy es cumpleaños de <?= htmlspecialchars($cumpleHoy['NombreCompleto']) ?>!</strong>
                        <small class="text-muted"><?= htmlspecialchars($cumpleHoy['Email'] ?: 'Donante solidario(a)') ?></small>
                      </div>
                    </div>
                    <?php if ($felicitadoHoy): ?>
                      <span class="badge bg-danger text-white fw-semibold px-3 py-2 flex-shrink-0 d-inline-flex flex-column align-items-center justify-content-center" style="border-radius: .375rem; font-size: .875rem; line-height: 1.35;">
                        <i class="bi bi-gift-fill mb-1"></i>
                        <span>Felicitad@</span>
                      </span>
                    <?php else: ?>
                      <button class="btn btn-sm btn-danger fw-semibold px-3 flex-shrink-0" onclick="enviarTarjetaCumple('<?= htmlspecialchars(addslashes($cumpleHoy['Nombre'])) ?>', '<?= htmlspecialchars(addslashes($cumpleHoy['Email'])) ?>', <?= $cumpleHoy['ID_Donante'] ?>)">
                        <i class="bi bi-gift-fill me-1"></i> Felicitar
                      </button>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="alert alert-light border d-flex align-items-center gap-3 p-3 mb-3" style="border-radius:10px;">
                  <div class="d-flex align-items-center justify-content-center bg-light text-secondary rounded-circle" style="width: 40px; height: 40px; min-width: 40px;">
                    <i class="bi bi-calendar-check fs-5"></i>
                  </div>
                  <div class="small text-muted">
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
                <h6 class="text-muted small fw-bold text-uppercase mb-0">Cumpleaños de <?= $mesActualNombre ?></h6>
                <?php if ($pendientesMes > 0): ?>
                  <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                    <i class="bi bi-exclamation-circle me-1"></i><?= $pendientesMes ?> <?= $pendientesMes === 1 ? 'pendiente' : 'pendientes' ?>
                  </span>
                <?php endif; ?>
              </div>

              <ul class="nav nav-pills nav-fill p-1 rounded-3 mb-2" style="background:#f3f0f7; font-size:.8rem;" role="tablist">
                <li class="nav-item" role="presentation">
                  <button class="nav-link active py-1 px-2 fw-semibold" id="tab-cumples-proximos" data-bs-toggle="pill" data-bs-target="#pane-cumples-proximos" type="button" role="tab" style="border-radius:.4rem;">
                    <i class="bi bi-calendar-event me-1"></i>Próximos (<?= count($cumplesProximosMes) ?>)
                  </button>
                </li>
                <li class="nav-item" role="presentation">
                  <button class="nav-link py-1 px-2 fw-semibold" id="tab-cumples-anteriores" data-bs-toggle="pill" data-bs-target="#pane-cumples-anteriores" type="button" role="tab" style="border-radius:.4rem;">
                    <i class="bi bi-clock-history me-1"></i>Anteriores (<?= count($cumplesAnterioresMes) ?>)
                    <?php if ($pendientesMes > 0): ?>
                      <span class="badge bg-warning text-dark ms-1" style="font-size:.65rem;"><?= $pendientesMes ?></span>
                    <?php endif; ?>
                  </button>
                </li>
              </ul>

              <div class="tab-content">
                <!-- Pestaña 1: Hoy y Próximos del mes -->
                <div class="tab-pane fade show active" id="pane-cumples-proximos" role="tabpanel">
                  <div class="list-group list-group-flush" style="max-height: 240px; overflow-y: auto;">
                    <?php if (empty($cumplesProximosMes)): ?>
                      <div class="text-muted small py-3 text-center">No hay cumpleaños próximos en <?= $mesActualNombre ?>.</div>
                    <?php else: ?>
                      <?php foreach ($cumplesProximosMes as $cm): ?>
                        <?php
                          $diaC = (int)$cm['DiaCumple'];
                          $yaEnviadoAnio = !empty($cm['UltimoCumpleEnviado']) && ((int)date('Y', strtotime($cm['UltimoCumpleEnviado'])) === $anioHoy);
                          $esHoy = ($diaC === $diaHoy);
                        ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center px-1 py-2">
                          <div class="me-2">
                            <span class="fw-semibold text-dark"><?= htmlspecialchars($cm['NombreCompleto']) ?></span>
                            <?php if ($yaEnviadoAnio): ?>
                              <span class="badge bg-success-subtle text-success ms-1" style="font-size:.68rem;"><i class="bi bi-check-circle-fill me-1"></i>Enviado</span>
                            <?php elseif ($esHoy): ?>
                              <span class="badge bg-danger-subtle text-danger ms-1" style="font-size:.68rem;">¡Hoy!</span>
                            <?php endif; ?>
                            <br>
                            <small class="text-muted">
                              <?php if ($esHoy): ?>
                                Cumple hoy (<?= date('d/m', strtotime($cm['FechaNacimiento'])) ?>)
                              <?php else: ?>
                                Cumple el <?= date('d/m', strtotime($cm['FechaNacimiento'])) ?> (en <?= $cm['DiasRestantes'] ?> <?= $cm['DiasRestantes'] == 1 ? 'día' : 'días' ?>)
                              <?php endif; ?>
                            </small>
                          </div>
                          <?php if ($yaEnviadoAnio): ?>
                            <a href="tarjeta-cumpleanos.php?id=<?= $cm['ID_Donante'] ?>" target="_blank" class="btn btn-sm btn-outline-purple flex-shrink-0" title="Ver tarjeta PDF enviada">
                              <i class="bi bi-envelope-paper-heart-fill me-1"></i>Ver Tarjeta
                            </a>
                          <?php else: ?>
                            <button class="btn btn-sm btn-outline-purple flex-shrink-0"
                                    onclick="enviarTarjetaCumple('<?= htmlspecialchars(addslashes($cm['Nombre'])) ?>', '<?= htmlspecialchars(addslashes($cm['Email'])) ?>', <?= $cm['ID_Donante'] ?>)">
                              <i class="bi bi-envelope-paper-heart-fill me-1"></i>Tarjeta
                            </button>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                </div>

                <!-- Pestaña 2: Anteriores del mes -->
                <div class="tab-pane fade" id="pane-cumples-anteriores" role="tabpanel">
                  <div class="list-group list-group-flush" style="max-height: 240px; overflow-y: auto;">
                    <?php if (empty($cumplesAnterioresMes)): ?>
                      <div class="text-muted small py-3 text-center">No hay cumpleaños anteriores en <?= $mesActualNombre ?>.</div>
                    <?php else: ?>
                      <?php foreach ($cumplesAnterioresMes as $cm): ?>
                        <?php
                          $yaEnviadoAnio = !empty($cm['UltimoCumpleEnviado']) && ((int)date('Y', strtotime($cm['UltimoCumpleEnviado'])) === $anioHoy);
                        ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center px-1 py-2 <?= !$yaEnviadoAnio ? 'bg-warning-subtle bg-opacity-25 rounded' : '' ?>">
                          <div class="me-2">
                            <span class="fw-semibold text-dark"><?= htmlspecialchars($cm['NombreCompleto']) ?></span>
                            <?php if ($yaEnviadoAnio): ?>
                              <span class="badge bg-success-subtle text-success ms-1" style="font-size:.68rem;"><i class="bi bi-check-circle-fill me-1"></i>Enviado</span>
                            <?php else: ?>
                              <span class="badge bg-warning text-dark ms-1" style="font-size:.68rem;">Pendiente</span>
                            <?php endif; ?>
                            <br>
                            <small class="text-muted">
                              Cumplió el <?= date('d/m', strtotime($cm['FechaNacimiento'])) ?>
                              <?= !$yaEnviadoAnio ? '— Sin enviar aún' : '' ?>
                            </small>
                          </div>
                          <?php if ($yaEnviadoAnio): ?>
                            <a href="tarjeta-cumpleanos.php?id=<?= $cm['ID_Donante'] ?>" target="_blank" class="btn btn-sm btn-outline-purple flex-shrink-0" title="Ver tarjeta PDF enviada">
                              <i class="bi bi-envelope-paper-heart-fill me-1"></i>Ver Tarjeta
                            </a>
                          <?php else: ?>
                            <button class="btn btn-sm btn-warning fw-semibold flex-shrink-0"
                                    onclick="enviarTarjetaCumple('<?= htmlspecialchars(addslashes($cm['Nombre'])) ?>', '<?= htmlspecialchars(addslashes($cm['Email'])) ?>', <?= $cm['ID_Donante'] ?>)">
                              <i class="bi bi-envelope-paper-heart-fill me-1"></i>Enviar ahora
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
              <span><i class="bi bi-clock-history me-2 text-purple"></i> Últimos Donativos Ingresados</span>
              <a href="donativos.php" class="btn btn-sm btn-link text-decoration-none p-0">Ver listado</a>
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
                              <span class="badge bg-success-subtle text-success fs-6 fw-bold">
                                $<?= number_format((float)$donacion['MontoDonacion'], 2) ?>
                              </span>
                            <?php else: ?>
                              <span class="text-secondary small fw-semibold" title="<?= htmlspecialchars($donacion['DescripcionEspecie'] ?? '') ?>">
                                <i class="bi bi-box-seam me-1 text-purple"></i><?= htmlspecialchars($donacion['DescripcionEspecie'] ? (mb_strlen($donacion['DescripcionEspecie']) > 25 ? mb_substr($donacion['DescripcionEspecie'], 0, 22) . '...' : $donacion['DescripcionEspecie']) : 'En especie') ?>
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

        </div>

      </div>

    </main>
  </div>
</div>

    <!-- Modal: Redactar / Enviar Correo -->
    <div class="modal fade" id="modalEnviarCorreo" tabindex="-1" aria-labelledby="modalEnviarCorreoLabel" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" style="border-radius:.75rem;overflow:hidden;">

          <!-- Cabecera con degradado -->
          <div class="modal-header text-white" style="background:linear-gradient(135deg,#721896 0%,#9b2ccc 100%);padding:1.1rem 1.5rem;">
            <div class="d-flex align-items-center gap-2">
              <div style="width:36px;height:36px;background:rgba(255,255,255,.2);border-radius:.5rem;display:flex;align-items:center;justify-content:center;">
                <i class="bi bi-envelope-paper-heart fs-5"></i>
              </div>
              <div>
                <h5 class="modal-title mb-0 fw-bold" id="modalEnviarCorreoLabel">Enviar Correo</h5>
                <small style="opacity:.8;font-size:.75rem;">GESMujer — Comunicación con donantes</small>
              </div>
            </div>
            <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>

          <form action="acciones/enviar-correo.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="return_url"  value="../index.php">
            <input type="hidden" name="id_donante"  id="correo_id_donante" value="">
            <input type="hidden" name="id_mensaje"  id="correo_id_mensaje"  value="">

            <div class="modal-body p-0" style="max-height:68vh;overflow-y:auto;">

              <!-- Sección plantilla -->
              <div style="background:#f8f0ff;border-bottom:1px solid #e8d5f8;padding:1rem 1.5rem;">
                <label class="form-label fw-semibold small text-uppercase" style="color:#721896;letter-spacing:.05em;font-size:.7rem;"><i class="bi bi-layout-text-window-reverse me-1"></i> Plantilla de Mensaje</label>
                <div class="d-flex gap-2 flex-wrap" id="plantilla_btns">
                  <button type="button" class="btn-plantilla active" data-val="personalizado" onclick="selPlantilla('personalizado')"> Personalizado</button>
                  <button type="button" class="btn-plantilla" data-val="agradecimiento" onclick="selPlantilla('agradecimiento')"> Agradecimiento</button>
                  <button type="button" class="btn-plantilla" data-val="cumpleanos" onclick="selPlantilla('cumpleanos')"> Cumpleaños</button>
                </div>
                <input type="hidden" id="plantillaSelect" value="personalizado">
              </div>

              <!-- Cuerpo del formulario -->
              <div class="p-4">

                <!-- Destinatario -->
                <div class="mb-3">
                  <label class="form-label fw-semibold small"><i class="bi bi-person-fill me-1" style="color:#721896;"></i> Destinatario <span class="text-danger">*</span></label>
                  <div class="row g-2">
                    <div class="col-md-6">
                      <div class="position-relative" id="autocomplete_wrapper">
                        <input type="text" class="form-control" name="nombre" id="correo_nombre"
                               placeholder="Buscar donante por nombre..."
                               oninput="acNombreInput(this.value)"
                               onkeydown="acKeyDown(event)"
                               autocomplete="off" required
                               style="padding-right:2.2rem;">
                        <i class="bi bi-search" style="position:absolute;right:.7rem;top:50%;transform:translateY(-50%);color:#9ca3af;pointer-events:none;"></i>
                        <div id="ac_dropdown" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1px solid #d1d5db;border-radius:.5rem;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;max-height:220px;overflow-y:auto;margin-top:3px;"></div>
                      </div>
                      <small class="text-muted" style="font-size:.72rem;">Escribe el nombre para buscar o ingresa uno nuevo</small>
                    </div>
                    <div class="col-md-6">
                      <input type="email" class="form-control" name="email" id="correo_email" placeholder="correo@ejemplo.com" required>
                      <small class="text-muted" style="font-size:.72rem;">Se autocompleta al seleccionar donante</small>
                    </div>
                  </div>
                </div>

                <!-- Asunto -->
                <div class="mb-3">
                  <label class="form-label fw-semibold small"><i class="bi bi-chat-left-text-fill me-1" style="color:#721896;"></i> Asunto <span class="text-danger">*</span></label>
                  <input type="text" class="form-control" name="asunto" id="correo_asunto" required>
                </div>

                <!-- Mensaje -->
                <div class="mb-3">
                  <label class="form-label fw-semibold small"><i class="bi bi-file-text-fill me-1" style="color:#721896;"></i> Mensaje <span class="text-danger">*</span></label>
                  <textarea class="form-control" name="mensaje" id="correo_mensaje" rows="4" required placeholder="Escribe el contenido del mensaje..." style="resize:vertical;min-height:90px;"></textarea>
                </div>

                <!-- Adjunto -->
                <div style="background:#f8f9fa;border:1px dashed #d1d5db;border-radius:.5rem;padding:.85rem 1rem;">
                  <label class="form-label fw-semibold small mb-1"><i class="bi bi-paperclip me-1" style="color:#721896;"></i> Archivo adjunto <span class="text-muted fw-normal">(opcional)</span></label>
                  <input type="file" name="adjunto" id="correo_adjunto" class="form-control form-control-sm" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.webp,.xls,.xlsx">
                  <div class="form-text" style="font-size:.72rem;">PDF, Word, Imágenes o Excel — máx. 15 MB</div>
                </div>

              </div>
            </div>

            <div class="modal-footer justify-content-between flex-wrap gap-2" style="background:#f8f0ff;border-top:1px solid #e8d5f8;">
              <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
              <div class="d-flex gap-2">
                <button type="submit" name="accion" value="borrador" class="btn btn-warning btn-sm fw-semibold">
                  <i class="bi bi-file-earmark-text me-1"></i> Guardar Borrador
                </button>
                <button type="submit" name="accion" value="enviar" class="btn btn-sm fw-bold text-white" style="background:linear-gradient(135deg,#721896,#9b2ccc);border:none;">
                  <i class="bi bi-send-fill me-1"></i> Enviar Correo
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>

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
        document.getElementById('correo_nombre').value = nombre || '';
        document.getElementById('correo_email').value = email || '';
        const idInput = document.getElementById('correo_id_donante');
        if (idInput) idInput.value = idDonante || '';
        selPlantilla('personalizado');
        new bootstrap.Modal(document.getElementById('modalEnviarCorreo')).show();
      }

      function enviarTarjetaCumple(nombre, email, idDonante) {
        document.getElementById('correo_nombre').value = nombre || '';
        document.getElementById('correo_email').value = email || '';
        const idInput = document.getElementById('correo_id_donante');
        if (idInput) idInput.value = idDonante || '';
        selPlantilla('cumpleanos');
        new bootstrap.Modal(document.getElementById('modalEnviarCorreo')).show();
      }

      // ─── AUTOCOMPLETADO DE DONANTE ────────────────────────────────────────────
      let acTimeout = null;
      let acFocusIdx = -1;

      function acNombreInput(val) {
        clearTimeout(acTimeout);
        const q = (val || '').trim();
        if (q.length < 1) { acOcultar(); actualizarNombreEnMensaje(); return; }
        acTimeout = setTimeout(() => acBuscar(q), 180);
        actualizarNombreEnMensaje();
      }

      async function acBuscar(q) {
        try {
          const data = await (await fetch('ajax/buscar_donante.php?q=' + encodeURIComponent(q))).json();
          if (!Array.isArray(data)) return;
          acRenderizar(data);
        } catch(e) { acOcultar(); }
      }

      function acRenderizar(donantes) {
        const dd = document.getElementById('ac_dropdown');
        if (!donantes.length) { dd.innerHTML = '<div class="ac-item"><span class="text-muted small">Sin resultados</span></div>'; dd.style.display = 'block'; return; }
        dd.innerHTML = donantes.slice(0,8).map((d,i) => {
          const initials = ((d.NombreCompleto||'?').split(' ').map(p=>p[0]||'').join('').substring(0,2)).toUpperCase();
          return `<div class="ac-item" data-idx="${i}" onclick="acSeleccionar('${escJsStr(d.NombreCompleto)}','${escJsStr(d.Email||'')}','${d.ID_Donante}')">
            <div class="ac-avatar">${initials}</div>
            <div><div class="ac-name">${escHtmlAc(d.NombreCompleto)}</div><div class="ac-email"><i class="bi bi-envelope me-1"></i>${escHtmlAc(d.Email||'Sin correo')}</div></div>
          </div>`;
        }).join('');
        dd.style.display = 'block';
        acFocusIdx = -1;
      }

      function acSeleccionar(nombre, email, id) {
        document.getElementById('correo_nombre').value     = nombre;
        document.getElementById('correo_email').value      = email || '';
        document.getElementById('correo_id_donante').value = id || '';
        acOcultar();
        actualizarNombreEnMensaje();
      }

      function acOcultar() {
        const dd = document.getElementById('ac_dropdown');
        if (dd) { dd.style.display = 'none'; dd.innerHTML = ''; }
      }

      function acKeyDown(e) {
        const dd = document.getElementById('ac_dropdown');
        const items = dd.querySelectorAll('.ac-item');
        if (!items.length || dd.style.display === 'none') return;
        if (e.key === 'ArrowDown') { e.preventDefault(); acFocusIdx = Math.min(acFocusIdx+1, items.length-1); acHighlight(items); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); acFocusIdx = Math.max(acFocusIdx-1, 0); acHighlight(items); }
        else if (e.key === 'Enter' && acFocusIdx >= 0) { e.preventDefault(); items[acFocusIdx].click(); }
        else if (e.key === 'Escape') { acOcultar(); }
      }

      function acHighlight(items) {
        items.forEach((el,i) => el.classList.toggle('focused', i === acFocusIdx));
        if (acFocusIdx >= 0) items[acFocusIdx].scrollIntoView({block:'nearest'});
      }

      document.addEventListener('click', e => {
        if (!document.getElementById('autocomplete_wrapper')?.contains(e.target)) acOcultar();
      });

      function escJsStr(s) { return String(s||'').replace(/\\/g,'\\\\').replace(/'/g,"\\'"); }
      function escHtmlAc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

      // ─── PLANTILLAS ───────────────────────────────────────────────────────────
      function selPlantilla(val) {
        document.getElementById('plantillaSelect').value = val;
        document.querySelectorAll('.btn-plantilla').forEach(b => b.classList.toggle('active', b.dataset.val === val));
        cambiarPlantilla();
      }

      function actualizarNombreEnMensaje() {
        const nom = document.getElementById('correo_nombre').value.trim() || '[Nombre del Donante]';
        const txt = document.getElementById('correo_mensaje');
        if (!txt) return;

        const sel = document.getElementById('plantillaSelect').value;
        if (sel === 'cumpleanos') {
          if (!txt.value.includes('en el GESMujer no solo celebramos')) {
            cambiarPlantilla();
            return;
          }
          txt.value = txt.value.replace(/^[^\n,]+, en el GESMujer no solo celebramos/m, `${nom}, en el GESMujer no solo celebramos`);
          txt.value = txt.value.replace(/\[Nombre del Donante\]/g, nom);
        } else if (sel === 'agradecimiento') {
          if (!txt.value.includes('Querido(a)')) {
            cambiarPlantilla();
            return;
          }
          txt.value = txt.value.replace(/Querido\(a\) [^,\n]+,/g, `Querido(a) ${nom},`);
          txt.value = txt.value.replace(/\[Nombre del Donante\]/g, nom);
        } else if (sel === 'recibo' || sel === 'informativo') {
          if (!txt.value.includes('Estimado(a)')) {
            cambiarPlantilla();
            return;
          }
          txt.value = txt.value.replace(/Estimado\(a\) [^,\n]+,/g, `Estimado(a) ${nom},`);
          txt.value = txt.value.replace(/\[Nombre del Donante\]/g, nom);
        }
      }

      function cambiarPlantilla() {
        const sel = document.getElementById('plantillaSelect').value;
        const txt = document.getElementById('correo_mensaje');
        const asunto = document.getElementById('correo_asunto');
        let nom = document.getElementById('correo_nombre').value.trim();
        if (!nom) nom = '[Nombre del Donante]';

        const meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        const hoy = new Date();
        const fechaCarta = `Oaxaca de Juárez, Oaxaca a ${hoy.getDate()} de ${meses[hoy.getMonth()]} de ${hoy.getFullYear()}`;

        if (sel === 'agradecimiento') {
          asunto.value = '¡Gracias por sumarte a transformar vidas en Oaxaca! - GESMujer';
          txt.value = `${fechaCarta}\n\n` +
            `Querido(a) ${nom}, ¡gracias por sumarte a transformar vidas en Oaxaca!\n\n` +
            `A nombre de todas las personas que formamos parte del Grupo de Estudios sobre la Mujer Rosario Castellanos, GESMujer, quiero expresarte nuestro más sincero agradecimiento por tu generoso donativo.\n\n` +
            `Acciones como la tuya hacen posible que sigamos caminando junto a mujeres, jóvenes y niñas de diversas comunidades indígenas y rurales del estado de Oaxaca. Gracias a tu valioso respaldo, podemos fortalecer nuestras acciones de acompañamiento, formación, defensa de sus derechos e impulso a su autonomía, brindándoles herramientas para construir proyectos de vida con dignidad, justicia y libres de violencia.\n\n` +
            `En GESMujer estamos convencidas de que la transformación comunitaria se logra uniendo voluntades. Tu contribución no solo representa un apoyo económico indispensable, sino también un mensaje directo de esperanza y solidaridad para quienes más lo necesitan.\n\n` +
            `Nos comprometemos firmemente a administrar tu aportación con total transparencia y con la dedicación que nos ha caracterizado por más de cuatro décadas de trabajo en favor de las mujeres oaxaqueñas.\n\n` +
            `Te reiteramos nuestra gratitud y dejamos nuestras puertas abiertas para mantenerte informado sobre el impacto y los logros que tu donativo ayuda a construir día con día.\n\n` +
            `Con aprecio y respeto,\n\n` +
            `Grupo de Estudios sobre la Mujer Rosario Castellanos (GESMujer)`;
        } else if (sel === 'recibo') {
          asunto.value = 'Envío de Recibo de Donativo - GESMujer Oaxaca';
          txt.value = `Estimado(a) ${nom},\n\nLe hacemos llegar adjunto a este correo su recibo/comprobante oficial correspondiente a su reciente donativo.\n\nReiteramos nuestra gratitud por su generosidad y confianza en nuestras causas.\n\nAtentamente,\nEquipo GESMujer Oaxaca`;
        } else if (sel === 'cumpleanos') {
          asunto.value = 'En GESMujer Te deseamos... ¡Feliz Cumpleaños!';
          txt.value = `¡Que tengas el mejor de los días!\n\n` +
            `${nom}, en el GESMujer no solo celebramos tu cumpleaños, ¡También el tiempo de amistad y cariño! Gracias por ser parte de nuestra historia, tu apoyo siempre constante nos llena de alegría la vida. Deseamos con cariño que la sigas pasando... ¡Estupendo! Disfruta tu día en compañía de quienes más quieres, dedícate tiempo y déjate querer mucho.\n\n` +
            `Recibe los mejores deseos y muchos abrazos con cariño.\n\n` +
            `¡ Felicidades !\n\n` +
            `Atentamente.\n` +
            `Grupo de Estudios Sobre la Mujer "Rosario Castellanos" A.C.`;
        } else if (sel === 'informativo') {
          asunto.value = 'Informe de Impacto y Actividades - GESMujer Oaxaca';
          txt.value = `Estimado(a) ${nom},\n\nLe compartimos nuestro informe mensual de actividades. Gracias a su apoyo hemos logrado avanzar en nuestros programas de empoderamiento y acompañamiento.\n\nQuedamos a su disposición para cualquier duda.`;
        } else if (sel === 'personalizado') {
          asunto.value = 'Mensaje de la Familia GESMujer Oaxaca';
          txt.value = '';
        }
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
      });
    </script>
  </body>
</html>

