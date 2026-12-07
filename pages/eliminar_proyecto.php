<?php
require_once __DIR__ . '/../pages/seccion.php';

require_once __DIR__ . '/../db/config.php'; // Ajusta la ruta si es diferente
require_once __DIR__ . '/../includes/Sincronizar.php';

// Verificar que venga el ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID de proyecto inválido.");
}

$idProyecto = (int) $_GET['id'];

try {
    // Conexión PDO
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $bajaPlataforma = prepararBajaPlataforma($conn, 'proyectos', $idProyecto);

    // Antes de eliminar, verificar si el proyecto existe
    $check = $conn->prepare("SELECT * FROM proyectos WHERE ID_Proyecto = :id");
    $check->bindParam(':id', $idProyecto, PDO::PARAM_INT);
    $check->execute();

    if ($check->rowCount() === 0) {
        die("El proyecto no existe.");
    }

    // Intentar eliminar (puede fallar si hay FK relacionadas)
    $stmt = $conn->prepare("DELETE FROM proyectos WHERE ID_Proyecto = :id");
    $stmt->bindParam(':id', $idProyecto, PDO::PARAM_INT);

    if ($stmt->execute()) {
        enviarBajaPlataforma($bajaPlataforma);
        // Redirigir con mensaje de éxito
        header("Location: ./ver-proyectos.php?msg=success");
        exit();
    } else {
        header("Location: ./ver-proyectos.php?msg=error");
        exit();
    }

} catch (PDOException $e) {
    // Si hay error de integridad referencial (FK), atraparlo
    if ($e->getCode() == "23000") {
        die("No se puede eliminar este proyecto porque tiene registros relacionados (ejemplo: asignaciones o dependencias).");
    } else {
        die("Error en la base de datos: " . $e->getMessage());
    }
}
