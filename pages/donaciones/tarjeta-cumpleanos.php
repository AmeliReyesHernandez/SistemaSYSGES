<?php
date_default_timezone_set('America/Mexico_City');
require_once __DIR__ . '/seccion.php';
require_once __DIR__ . '/../../db/config.php';
require_once __DIR__ . '/acciones/tarjeta-cumpleanos-pdf.php';

$idDonante = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : null;
if (!$idDonante) {
    die('Error: No se proporcionó un ID de donante válido.');
}

try {
    $stmt = $conn->prepare("SELECT ID_Donante, Nombre, ApellidoPaterno, ApellidoMaterno FROM donantes WHERE ID_Donante = :id");
    $stmt->execute([':id' => $idDonante]);
    $donante = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$donante) {
        die('Error: El donante solicitado no existe.');
    }

    $nombrePila = trim($donante['Nombre'] ?? '');
    $nombreCompleto = trim(($donante['Nombre'] ?? '') . ' ' . ($donante['ApellidoPaterno'] ?? '') . ' ' . ($donante['ApellidoMaterno'] ?? ''));
    $saludoNombre = $nombrePila !== '' ? $nombrePila : ($nombreCompleto !== '' ? $nombreCompleto : 'Amiga/Amigo');

    $nombreArchivo = 'Tarjeta_Cumpleanos_' . preg_replace('/[^A-Za-z0-9_-]/', '', $saludoNombre) . '.pdf';
    generarTarjetaCumpleanosPDF(['saludoNombre' => $saludoNombre], 'I', $nombreArchivo);
    exit();
} catch (PDOException $e) {
    die('Error al consultar el donante: ' . $e->getMessage());
}
