<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../seccion.php';
require_once __DIR__ . '/../../../db/config.php';

$anio = isset($_GET['anio']) && is_numeric($_GET['anio']) ? (int)$_GET['anio'] : (int)date('Y');
if ($anio < 2000 || $anio > 2100) {
    $anio = (int)date('Y');
}

$mesesLabels = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
$montos = array_fill(0, 12, 0.0);
$cants  = array_fill(0, 12, 0);

$topLabels = [];
$topMontos = [];
$topCants  = [];

try {
    // 1. Donativos por los 12 meses del año seleccionado
    $stmtDon = $conn->prepare("
        SELECT MONTH(FechaDonacion) AS MesNum,
               COALESCE(SUM(MontoDonacion), 0) AS TotalMonto,
               COUNT(*) AS Cantidad
        FROM donativos
        WHERE YEAR(FechaDonacion) = :anio
        GROUP BY MONTH(FechaDonacion)
    ");
    $stmtDon->execute([':anio' => $anio]);
    foreach ($stmtDon->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $idx = (int)$r['MesNum'] - 1;
        if ($idx >= 0 && $idx < 12) {
            $montos[$idx] = round((float)$r['TotalMonto'], 2);
            $cants[$idx]  = (int)$r['Cantidad'];
        }
    }

    // 2. Top 5 Donantes por mayor aportación en el año seleccionado
    $stmtTop = $conn->prepare("
        SELECT CONCAT(dn.Nombre, ' ', dn.ApellidoPaterno) AS Donante,
               COALESCE(SUM(d.MontoDonacion), 0) AS TotalAportado,
               COUNT(d.ID_Donativo) AS NumDonativos
        FROM donantes dn
        INNER JOIN donativos d ON dn.ID_Donante = d.ID_Donante
        WHERE YEAR(d.FechaDonacion) = :anio
        GROUP BY dn.ID_Donante, dn.Nombre, dn.ApellidoPaterno
        ORDER BY TotalAportado DESC, NumDonativos DESC, MAX(d.FechaDonacion) DESC
        LIMIT 5
    ");
    $stmtTop->execute([':anio' => $anio]);
    foreach ($stmtTop->fetchAll(PDO::FETCH_ASSOC) as $tr) {
        $topLabels[] = trim($tr['Donante']);
        $topMontos[] = round((float)$tr['TotalAportado'], 2);
        $topCants[]  = (int)$tr['NumDonativos'];
    }

    echo json_encode([
        'success'         => true,
        'anio'            => $anio,
        'donativosLabels' => $mesesLabels,
        'donativosMontos' => $montos,
        'donativosCants'  => $cants,
        'topLabels'       => $topLabels,
        'topMontos'       => $topMontos,
        'topCants'        => $topCants
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
