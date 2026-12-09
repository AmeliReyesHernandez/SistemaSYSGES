<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../seccion.php';
require_once __DIR__ . '/../../../db/config.php';
require_once __DIR__ . '/auditoria-servicio.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido.']);
    exit;
}

$idDonante = isset($_POST['id_donante']) && is_numeric($_POST['id_donante']) ? (int)$_POST['id_donante'] : 0;
if (!$idDonante) {
    echo json_encode(['success' => false, 'error' => 'ID de donante inválido.']);
    exit;
}

$tipoPersona = trim($_POST['tipo_persona_fiscal'] ?? 'Fisica') === 'Moral' ? 'Moral' : 'Fisica';
$rfc         = strtoupper(trim($_POST['rfc'] ?? ''));
$razonSocial = trim($_POST['razon_social_fiscal'] ?? '');
$cpFiscal    = preg_replace('/\D+/', '', trim($_POST['codigo_postal_fiscal'] ?? ''));
$regimen     = trim($_POST['regimen_fiscal'] ?? '');
$usoCfdi     = trim($_POST['uso_cfdi'] ?? 'D04 - Donativos');
$emailFiscal = trim($_POST['email_fiscal'] ?? '');

if ($rfc !== '' && !preg_match('/^[A-Z&Ñ]{3,4}[0-9]{6}[A-Z0-9]{3}$/', $rfc)) {
    echo json_encode(['success' => false, 'error' => 'El formato del RFC no es válido (12 o 13 caracteres).']);
    exit;
}
if ($cpFiscal !== '' && strlen($cpFiscal) !== 5) {
    echo json_encode(['success' => false, 'error' => 'El Código Postal fiscal debe tener 5 dígitos.']);
    exit;
}
if ($emailFiscal !== '' && !filter_var($emailFiscal, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'error' => 'El correo de facturación no es válido.']);
    exit;
}

try {
    $stmtPrev = $conn->prepare("
        SELECT Nombre, ApellidoPaterno, ApellidoMaterno,
               TipoPersonaFiscal, RazonSocialFiscal, RFC, CodigoPostalFiscal, RegimenFiscal, UsoCFDI, EmailFiscal
        FROM donantes
        WHERE ID_Donante = :id
        LIMIT 1
    ");
    $stmtPrev->execute([':id' => $idDonante]);
    $prev = $stmtPrev->fetch(PDO::FETCH_ASSOC);

    if (!$prev) {
        echo json_encode(['success' => false, 'error' => 'Donante no encontrado.']);
        exit;
    }

    $stmtUpd = $conn->prepare("
        UPDATE donantes
        SET TipoPersonaFiscal = :tipo,
            RazonSocialFiscal = :razon,
            RFC = :rfc,
            CodigoPostalFiscal = :cp,
            RegimenFiscal = :regimen,
            UsoCFDI = :uso,
            EmailFiscal = :email
        WHERE ID_Donante = :id
    ");
    $stmtUpd->execute([
        ':tipo'    => $tipoPersona,
        ':razon'   => $razonSocial !== '' ? $razonSocial : null,
        ':rfc'     => $rfc !== '' ? $rfc : null,
        ':cp'      => $cpFiscal !== '' ? $cpFiscal : null,
        ':regimen' => $regimen !== '' ? $regimen : null,
        ':uso'     => $usoCfdi !== '' ? $usoCfdi : 'D04 - Donativos',
        ':email'   => $emailFiscal !== '' ? $emailFiscal : null,
        ':id'      => $idDonante,
    ]);

    $nombreCompleto = trim(($prev['Nombre'] ?? '') . ' ' . ($prev['ApellidoPaterno'] ?? '') . ' ' . ($prev['ApellidoMaterno'] ?? ''));
    $resumenAnt = trim("RFC: " . ($prev['RFC'] ?: 'N/A') . " | Razón: " . ($prev['RazonSocialFiscal'] ?: 'N/A') . " | CP: " . ($prev['CodigoPostalFiscal'] ?: 'N/A'));
    $resumenNue = trim("RFC: " . ($rfc ?: 'N/A') . " | Razón: " . ($razonSocial ?: 'N/A') . " | CP: " . ($cpFiscal ?: 'N/A'));

    registrarCambioAuditoria(
        $conn,
        'Donante',
        $idDonante,
        'Modificación',
        'Datos Fiscales',
        $resumenAnt,
        $resumenNue,
        "Actualización de datos fiscales de {$nombreCompleto}"
    );

    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
