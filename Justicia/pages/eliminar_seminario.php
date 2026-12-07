<?php
require_once __DIR__ . '/../db/config.php';
require_once __DIR__ . '/../../includes/Sincronizar.php';

if (!isset($_GET['eliminar_id']) || !is_numeric($_GET['eliminar_id'])) {
    die("ID inválido.");
}

$idSeminario = (int) $_GET['eliminar_id'];

try {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $bajaPlataforma = prepararBajaPlataforma($conn, 'seminarios', $idSeminario);

    $stmt = $conn->prepare("DELETE FROM seminarios WHERE ID_Seminario = :id");
    $stmt->bindValue(':id', $idSeminario, PDO::PARAM_INT);

    if ($stmt->execute()) {
        if ($stmt->rowCount() > 0) {
            enviarBajaPlataforma($bajaPlataforma);
        }
        echo "<script>alert('Seminario eliminado correctamente'); window.location.href='./ver-seminario.php';</script>";
    } else {
        echo "<script>alert('Error al eliminar el seminario'); window.location.href='./ver-seminario.php';</script>";
    }
} catch (PDOException $e) {
    echo "Error en la base de datos: " . $e->getMessage();
}
?>
