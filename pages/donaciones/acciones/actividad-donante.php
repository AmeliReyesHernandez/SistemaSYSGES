<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../seccion.php';
require_once __DIR__ . '/../../../db/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido.']);
    exit;
}

try {
    $conn->exec("
        CREATE TABLE IF NOT EXISTS donaciones_actividades (
            ID_Actividad INT AUTO_INCREMENT PRIMARY KEY,
            ID_Donante INT NOT NULL,
            Tipo ENUM('Tarea','Llamada') NOT NULL DEFAULT 'Tarea',
            Asunto VARCHAR(160) NOT NULL,
            Descripcion TEXT NULL,
            FechaVencimiento DATE NULL,
            Estado VARCHAR(30) NOT NULL DEFAULT 'No iniciada',
            ID_Usuario INT NULL,
            AsignadoA INT NULL,
            FechaRegistro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_donante (ID_Donante)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // Asegurar que la columna Estado acepte los estados estilo Salesforce si la tabla ya existía con ENUM
    try {
        $colInfo = $conn->query("SHOW COLUMNS FROM donaciones_actividades LIKE 'Estado'")->fetch(PDO::FETCH_ASSOC);
        if ($colInfo && stripos($colInfo['Type'] ?? '', 'enum') !== false) {
            $conn->exec("ALTER TABLE donaciones_actividades MODIFY COLUMN Estado VARCHAR(30) NOT NULL DEFAULT 'No iniciada'");
        }
        $colAsig = $conn->query("SHOW COLUMNS FROM donaciones_actividades LIKE 'AsignadoA'")->fetch(PDO::FETCH_ASSOC);
        if (!$colAsig) {
            $conn->exec("ALTER TABLE donaciones_actividades ADD COLUMN AsignadoA INT NULL AFTER ID_Usuario");
        }
    } catch (Throwable $ignore) {}

    $accion = trim($_POST['accion'] ?? 'crear');

    if ($accion === 'crear') {
        $idDonante = isset($_POST['id_donante']) && is_numeric($_POST['id_donante']) ? (int)$_POST['id_donante'] : 0;
        $tipo      = trim($_POST['tipo'] ?? 'Tarea') === 'Llamada' ? 'Llamada' : 'Tarea';
        $asunto    = trim($_POST['asunto'] ?? '');
        $desc      = trim($_POST['descripcion'] ?? '');
        $fechaVenc = !empty($_POST['fecha_vencimiento']) ? trim($_POST['fecha_vencimiento']) : null;
        $estadosPermitidos = ['No iniciada', 'En curso', 'Completada', 'En espera', 'Aplazada', 'Pendiente'];
        $estadoReq = trim($_POST['estado'] ?? 'No iniciada');
        $estado    = ($tipo === 'Llamada')
            ? 'Completada'
            : (in_array($estadoReq, $estadosPermitidos, true) ? $estadoReq : 'No iniciada');
        $idUser    = $_SESSION['user_id'] ?? null;
        $asignadoA = isset($_POST['asignado_a']) && is_numeric($_POST['asignado_a']) && (int)$_POST['asignado_a'] > 0
            ? (int)$_POST['asignado_a']
            : $idUser;

        if (!$idDonante || $asunto === '') {
            echo json_encode(['success' => false, 'error' => 'Completa el asunto de la actividad.']);
            exit;
        }

        $stmt = $conn->prepare("
            INSERT INTO donaciones_actividades (ID_Donante, Tipo, Asunto, Descripcion, FechaVencimiento, Estado, ID_Usuario, AsignadoA)
            VALUES (:donante, :tipo, :asunto, :desc, :fv, :estado, :uid, :asignado)
        ");
        $stmt->execute([
            ':donante'  => $idDonante,
            ':tipo'     => $tipo,
            ':asunto'   => $asunto,
            ':desc'     => $desc !== '' ? $desc : null,
            ':fv'       => $fechaVenc,
            ':estado'   => $estado,
            ':uid'      => $idUser,
            ':asignado' => ($tipo === 'Tarea') ? $asignadoA : $idUser
        ]);

        echo json_encode(['success' => true, 'id' => (int)$conn->lastInsertId()]);
        exit;
    }

    if ($accion === 'completar') {
        $idAct = isset($_POST['id_actividad']) && is_numeric($_POST['id_actividad']) ? (int)$_POST['id_actividad'] : 0;
        if (!$idAct) {
            echo json_encode(['success' => false, 'error' => 'ID inválido.']);
            exit;
        }
        $stmt = $conn->prepare("UPDATE donaciones_actividades SET Estado = 'Completada' WHERE ID_Actividad = :id");
        $stmt->execute([':id' => $idAct]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($accion === 'cambiar_estado') {
        $idAct = isset($_POST['id_actividad']) && is_numeric($_POST['id_actividad']) ? (int)$_POST['id_actividad'] : 0;
        $estadoReq = trim($_POST['estado'] ?? '');
        $estadosPermitidos = ['No iniciada', 'En curso', 'Completada', 'En espera', 'Aplazada'];
        if (!$idAct || !in_array($estadoReq, $estadosPermitidos, true)) {
            echo json_encode(['success' => false, 'error' => 'Datos inválidos para cambiar estado.']);
            exit;
        }
        $stmt = $conn->prepare("UPDATE donaciones_actividades SET Estado = :estado WHERE ID_Actividad = :id");
        $stmt->execute([':estado' => $estadoReq, ':id' => $idAct]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($accion === 'eliminar') {
        $idAct = isset($_POST['id_actividad']) && is_numeric($_POST['id_actividad']) ? (int)$_POST['id_actividad'] : 0;
        if (!$idAct) {
            echo json_encode(['success' => false, 'error' => 'ID inválido.']);
            exit;
        }
        $stmt = $conn->prepare("DELETE FROM donaciones_actividades WHERE ID_Actividad = :id");
        $stmt->execute([':id' => $idAct]);
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Acción no reconocida.']);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
