<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once __DIR__ . '/../pages/seccion.php';
require_once __DIR__ . '/../db/config.php';
require_once __DIR__ . '/../includes/Sincronizar.php';
// Función para eliminar un registro de personal
function eliminarPersonal($id) {
    global $conn; // Acceder a la conexión con la base de datos

    try {
        $bajaPlataforma = prepararBajaPlataforma($conn, 'feminicidios', (int)$id);
        // Preparar y ejecutar la consulta SQL para eliminar el registro de personal
        $query = "DELETE FROM feminicidios WHERE ID = :id";
        $stmt = $conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();

        // Verificar si se eliminó el registro de personal correctamente
        if ($stmt->rowCount() > 0) {
            enviarBajaPlataforma($bajaPlataforma);
            return true; // Éxito al eliminar el registro de personal
        } else {
            return false; // No se encontró el registro de personal con el ID proporcionado
        }
    } catch(PDOException $e) {
        echo "Error: " . $e->getMessage();
        return false; // Error al intentar eliminar el registro de personal
    }
}
// Verificar si se ha enviado una solicitud para eliminar un registro de personal
if(isset($_GET['eliminar_id'])) {
    $id = $_GET['eliminar_id'];

    // Llamar a la función para eliminar el registro de personal
    if(eliminarPersonal($id)) {
      header("Location: ./ver-feminicidio.php?msg=success");
        exit(); // Redirigir a la página deseada
    } else {
        header("Location: ./ver-feminicidio.php?msg=error");
        exit();
    }
}
?>