<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../seccion.php';
require_once __DIR__ . '/../../../db/config.php';

$vista = isset($_GET['vista']) ? trim($_GET['vista']) : 'todos';
$q     = isset($_GET['q']) ? trim($_GET['q']) : '';

try {
    if ($vista === 'donativos_recientes') {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(CONCAT(dn.Nombre, ' ', dn.ApellidoPaterno, ' ', COALESCE(dn.ApellidoMaterno, '')) LIKE :q OR d.TipoDonacion LIKE :q OR COALESCE(d.DescripcionEspecie, '') LIKE :q OR CAST(d.MontoDonacion AS CHAR) LIKE :q)";
            $params[':q'] = "%$q%";
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $stmt = $conn->prepare("
            SELECT d.ID_Donativo, d.MontoDonacion, d.TipoDonacion, d.DescripcionEspecie, d.FechaDonacion,
                   dn.ID_Donante,
                   TRIM(CONCAT(dn.Nombre, ' ', dn.ApellidoPaterno, ' ', COALESCE(dn.ApellidoMaterno, ''))) AS NombreCompleto,
                   dn.Email
            FROM donativos d
            INNER JOIN donantes dn ON d.ID_Donante = dn.ID_Donante
            $whereSql
            ORDER BY d.FechaDonacion DESC, d.ID_Donativo DESC
            LIMIT 50
        ");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success'   => true,
            'tipo'      => 'donativos',
            'total'     => count($rows),
            'registros' => $rows
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Consultas de donantes
    $where = [];
    $params = [];
    $order = 'd.ID_Donante DESC';

    switch ($vista) {
        case 'cumples_mes':
            $where[] = "d.FechaNacimiento IS NOT NULL AND MONTH(d.FechaNacimiento) = MONTH(CURDATE())";
            $order = "DAY(d.FechaNacimiento) ASC, d.Nombre ASC";
            break;
        case 'activos':
            $where[] = "COALESCE(d.Estatus, 'Activo') = 'Activo'";
            $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            break;
        case 'inactivos':
            $where[] = "d.Estatus = 'Inactivo'";
            $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            break;
        case 'con_rfc':
            $where[] = "d.RFC IS NOT NULL AND TRIM(d.RFC) != ''";
            $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            break;
        case 'recientes':
            $order = "d.ID_Donante DESC";
            break;
        case 'todos':
        default:
            $order = "d.Nombre ASC, d.ApellidoPaterno ASC";
            break;
    }

    if ($q !== '') {
        $where[] = "(TRIM(CONCAT(d.Nombre, ' ', d.ApellidoPaterno, ' ', COALESCE(d.ApellidoMaterno, ''))) LIKE :q OR COALESCE(d.Email, '') LIKE :q OR COALESCE(d.Telefono, '') LIKE :q OR COALESCE(d.RFC, '') LIKE :q OR COALESCE(d.Ciudad, '') LIKE :q OR COALESCE(d.Estado, '') LIKE :q OR COALESCE(d.Ocupacion, '') LIKE :q)";
        $params[':q'] = "%$q%";
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stmt = $conn->prepare("
        SELECT d.ID_Donante,
               d.Nombre,
               TRIM(CONCAT(d.Nombre, ' ', d.ApellidoPaterno, ' ', COALESCE(d.ApellidoMaterno, ''))) AS NombreCompleto,
               d.Email,
               d.Telefono,
               d.Ciudad,
               d.Estado,
               d.RFC,
               d.FechaNacimiento,
               d.UltimoCumpleEnviado,
               COALESCE(d.Estatus, 'Activo') AS Estatus,
               COALESCE(SUM(dn.MontoDonacion), 0) AS TotalDonado,
               COUNT(dn.ID_Donativo) AS NumDonaciones
        FROM donantes d
        LEFT JOIN donativos dn ON d.ID_Donante = dn.ID_Donante
        $whereSql
        GROUP BY d.ID_Donante
        ORDER BY $order
        LIMIT 80
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success'   => true,
        'tipo'      => 'donantes',
        'total'     => count($rows),
        'registros' => $rows
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
