<?php
require_once __DIR__ . '/../seccion.php';
require_once __DIR__ . '/servicio-correo.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../index.php");
    exit();
}

$nombre    = trim($_POST['nombre']    ?? '');
$email     = trim($_POST['email']     ?? '');
$mensaje   = trim($_POST['mensaje']   ?? '');
$asunto    = trim($_POST['asunto']    ?? 'Mensaje de la Familia GESMujer Oaxaca');
$accion    = trim($_POST['accion']    ?? 'enviar');
$idDonante = isset($_POST['id_donante']) && is_numeric($_POST['id_donante']) ? (int)$_POST['id_donante'] : null;
$idMensaje = isset($_POST['id_mensaje']) && is_numeric($_POST['id_mensaje']) ? (int)$_POST['id_mensaje'] : null;
$returnUrl = trim($_POST['return_url'] ?? '../mensajes.php');
$destJson  = trim($_POST['destinatarios_json'] ?? '');
$documentoPdfTexto = trim($_POST['documento_pdf_texto'] ?? '');

$listaDestinatarios = [];
if ($destJson !== '') {
    $dec = json_decode($destJson, true);
    if (is_array($dec)) {
        foreach ($dec as $item) {
            $em = trim($item['email'] ?? '');
            $nm = trim($item['nombre'] ?? $em);
            $idD = isset($item['id_donante']) && is_numeric($item['id_donante']) ? (int)$item['id_donante'] : null;
            if ($em !== '') {
                $listaDestinatarios[] = ['id_donante' => $idD, 'nombre' => $nm, 'email' => $em];
            }
        }
    }
}

if (empty($listaDestinatarios) && (!$nombre || !$email)) {
    header("Location: $returnUrl?status=error&msg=" . urlencode("Por favor selecciona al menos un destinatario válido."));
    exit();
}

if (!$mensaje) {
    header("Location: $returnUrl?status=error&msg=" . urlencode("Por favor completa el contenido del mensaje."));
    exit();
}

if (!empty($listaDestinatarios) && (!$nombre || !$email)) {
    $nombre    = $listaDestinatarios[0]['nombre'];
    $email     = $listaDestinatarios[0]['email'];
    $idDonante = $listaDestinatarios[0]['id_donante'];
}

$rutaAdjunto  = null;
$nombreAdjunto = null;

// Manejo de archivo adjunto
if (isset($_FILES['adjunto']) && $_FILES['adjunto']['error'] === UPLOAD_ERR_OK) {
    $fileTmp      = $_FILES['adjunto']['tmp_name'];
    $fileOrigName = basename($_FILES['adjunto']['name']);
    $fileSize     = $_FILES['adjunto']['size'];
    $fileExt      = strtolower(pathinfo($fileOrigName, PATHINFO_EXTENSION));

    $extPermitidas = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp', 'xls', 'xlsx'];
    $maxBytes = 15 * 1024 * 1024; // 15MB

    if (in_array($fileExt, $extPermitidas) && $fileSize <= $maxBytes) {
        $uploadDir = __DIR__ . '/../../../uploads/donaciones/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $nuevoNombre = 'doc_' . time() . '_' . uniqid() . '.' . $fileExt;
        $destino     = $uploadDir . $nuevoNombre;

        if (move_uploaded_file($fileTmp, $destino)) {
            $rutaAdjunto  = $destino;
            $nombreAdjunto = $fileOrigName;
        }
    }
}

// Detectar tipo de mensaje
$tipoDetectado = 'Manual';
if (stripos($asunto, 'cumpleañ') !== false || stripos($mensaje, 'cumpleaños') !== false) {
    $tipoDetectado = 'Cumpleaños';
} elseif (stripos($asunto, 'agradecimiento') !== false || stripos($mensaje, 'agradecimiento') !== false || stripos($mensaje, 'generoso donativo') !== false) {
    $tipoDetectado = 'Agradecimiento';
} elseif (stripos($asunto, 'recibo') !== false || stripos($mensaje, 'recibo') !== false) {
    $tipoDetectado = 'Recibo';
} elseif (stripos($asunto, 'informe') !== false || stripos($mensaje, 'informe') !== false) {
    $tipoDetectado = 'Informativo';
}

// ─── GUARDAR BORRADOR ────────────────────────────────────────────────────────
if ($accion === 'borrador') {
    if ($idMensaje) {
        // Actualizar borrador existente
        try {
            $stmt = $conn->prepare("
                UPDATE donaciones_mensajes
                SET NombreDestino = :nombre,
                    EmailDestino  = :email,
                    Asunto        = :asunto,
                    Mensaje       = :mensaje,
                    TipoMensaje   = :tipo,
                    ID_Donante    = :id_donante
                WHERE ID_Mensaje  = :id AND Estado = 'Borrador'
            ");
            $stmt->bindParam(':nombre',     $nombre);
            $stmt->bindParam(':email',      $email);
            $stmt->bindParam(':asunto',     $asunto);
            $stmt->bindParam(':mensaje',    $mensaje);
            $stmt->bindParam(':tipo',       $tipoDetectado);
            $stmt->bindParam(':id_donante', $idDonante);
            $stmt->bindParam(':id',         $idMensaje, PDO::PARAM_INT);
            $stmt->execute();
        } catch (PDOException $e) {
            header("Location: $returnUrl?status=error&msg=" . urlencode("Error al actualizar borrador."));
            exit();
        }
    } else {
        // Crear borrador nuevo
        registrarMensajeEnHistorial($conn, $idDonante, $nombre, $email, $asunto, $mensaje, $tipoDetectado, 'Borrador', $nombreAdjunto);
    }
    header("Location: ../mensajes.php?status=draft_saved");
    exit();
}

// ─── HELPER PARA PREPARAR PDF SEGÚN PLANTILLA ────────────────────────────────
function prepararContenidoEnvio($tipoDetectado, $nombreDest, $mensajeBase, $nombreAdjunto, $asunto = '', $documentoPdfTexto = '') {
    $adjuntosExtra = [];
    $mensajeEnvio  = $mensajeBase;
    $nombreAdjuntoEnvio = $nombreAdjunto;
    $saludoNombre = explode(' ', trim($nombreDest))[0] ?: $nombreDest;

    if ($tipoDetectado === 'Agradecimiento') {
        require_once __DIR__ . '/carta-agradecimiento-pdf.php';
        $pdfBinario = generarCartaAgradecimientoPDF([
            'saludoNombre'       => $saludoNombre,
            'textoPersonalizado' => $mensajeBase
        ], 'S');
        $nombrePdf = 'Carta_Agradecimiento_' . preg_replace('/[^A-Za-z0-9_-]/', '', $saludoNombre) . '.pdf';
        $adjuntosExtra[] = ['contenido' => $pdfBinario, 'nombre' => $nombrePdf];
        $nombreAdjuntoEnvio = $nombreAdjunto ? "$nombreAdjunto, $nombrePdf" : $nombrePdf;

        $mensajeEnvio = "Estimado(a) {$saludoNombre}:\n\n"
                      . "Te compartimos adjunta tu carta de agradecimiento, como muestra de nuestro reconocimiento y gratitud por tu valiosa donación y por contribuir a nuestra labor.\n\n"
                      . "Recibe nuestro más sincero agradecimiento.\n\n"
                      . "Atentamente,\n"
                      . "Grupo de Estudios sobre la Mujer Rosario Castellanos (GESMujer)";
    } elseif ($tipoDetectado === 'Cumpleaños') {
        require_once __DIR__ . '/tarjeta-cumpleanos-pdf.php';
        $pdfBinario = generarTarjetaCumpleanosPDF([
            'saludoNombre'       => $saludoNombre,
            'textoPersonalizado' => $mensajeBase
        ], 'S');
        $nombrePdf = 'Tarjeta_Cumpleanos_' . preg_replace('/[^A-Za-z0-9_-]/', '', $saludoNombre) . '.pdf';
        $adjuntosExtra[] = ['contenido' => $pdfBinario, 'nombre' => $nombrePdf];
        $nombreAdjuntoEnvio = $nombreAdjunto ? "$nombreAdjunto, $nombrePdf" : $nombrePdf;

        $mensajeEnvio = "Estimado(a) {$saludoNombre}:\n\n"
                      . "¡En GESMujer celebramos tu vida y te deseamos un muy feliz cumpleaños! Te compartimos adjunta tu tarjeta de felicitación.\n\n"
                      . "Recibe un afectuoso abrazo.\n\n"
                      . "Atentamente,\n"
                      . "Grupo de Estudios sobre la Mujer Rosario Castellanos (GESMujer)";
    } elseif ($tipoDetectado === 'Manual' && $documentoPdfTexto !== '') {
        require_once __DIR__ . '/comunicado-pdf.php';
        $pdfBinario = generarComunicadoPDF([
            'saludoNombre' => $saludoNombre,
            'asunto'       => $asunto,
            'contenido'    => $documentoPdfTexto
        ], 'S');
        $nombrePdf = 'Comunicado_GESMujer_' . preg_replace('/[^A-Za-z0-9_-]/', '', $saludoNombre) . '.pdf';
        $adjuntosExtra[] = ['contenido' => $pdfBinario, 'nombre' => $nombrePdf];
        $nombreAdjuntoEnvio = $nombreAdjunto ? "$nombreAdjunto, $nombrePdf" : $nombrePdf;
    }

    return [$mensajeEnvio, $nombreAdjuntoEnvio, $adjuntosExtra];
}

// ─── ENVIAR ──────────────────────────────────────────────────────────────────
if (!empty($listaDestinatarios) && !$idMensaje) {
    $enviadosOk = 0;
    $ultimoError = '';
    foreach ($listaDestinatarios as $dest) {
        [$mEnv, $nAdjEnv, $adjEx] = prepararContenidoEnvio($tipoDetectado, $dest['nombre'], $mensaje, $nombreAdjunto, $asunto, $documentoPdfTexto);
        $res = enviarCorreoInstitucional($dest['email'], $dest['nombre'], $asunto, $mEnv, $tipoDetectado, $dest['id_donante'], $rutaAdjunto, $nAdjEnv, $adjEx);
        if ($res['success']) {
            $enviadosOk++;
            if ($tipoDetectado === 'Cumpleaños' && $dest['id_donante']) {
                try {
                    $stC = $conn->prepare("UPDATE donantes SET UltimoCumpleEnviado = CURRENT_DATE() WHERE ID_Donante = :id");
                    $stC->execute([':id' => $dest['id_donante']]);
                } catch (PDOException $e) {}
            }
        } else {
            $ultimoError = $res['error'] ?? 'Error desconocido';
        }
    }

    if ($enviadosOk > 0) {
        header("Location: $returnUrl?status=sent&total=$enviadosOk");
        exit();
    } else {
        header("Location: $returnUrl?status=error&msg=" . urlencode("No se pudo enviar el correo: " . $ultimoError));
        exit();
    }
}

[$mensajeEnvio, $nombreAdjuntoEnvio, $adjuntosExtra] = prepararContenidoEnvio($tipoDetectado, $nombre, $mensaje, $nombreAdjunto, $asunto, $documentoPdfTexto);

if ($idMensaje) {
    // Enviar un borrador existente: actualizarlo y enviarlo
    $resultado = enviarCorreoInstitucional($email, $nombre, $asunto, $mensajeEnvio, $tipoDetectado, $idDonante, $rutaAdjunto, $nombreAdjuntoEnvio, $adjuntosExtra);

    if ($resultado['success']) {
        try {
            $stmt = $conn->prepare("
                UPDATE donaciones_mensajes
                SET NombreDestino = :nombre,
                    EmailDestino  = :email,
                    Asunto        = :asunto,
                    Mensaje       = :mensaje,
                    ArchivoAdjunto = :adjunto,
                    TipoMensaje   = :tipo,
                    Estado        = 'Enviado',
                    ID_Donante    = :id_donante
                WHERE ID_Mensaje  = :id
            ");
            $stmt->bindParam(':nombre',     $nombre);
            $stmt->bindParam(':email',      $email);
            $stmt->bindParam(':asunto',     $asunto);
            $stmt->bindParam(':mensaje',    $mensajeEnvio);
            $stmt->bindParam(':adjunto',    $nombreAdjuntoEnvio);
            $stmt->bindParam(':tipo',       $tipoDetectado);
            $stmt->bindParam(':id_donante', $idDonante);
            $stmt->bindParam(':id',         $idMensaje, PDO::PARAM_INT);
            $stmt->execute();
        } catch (PDOException $e) {
            // El correo se envió pero no se pudo actualizar la BD — registrar como nuevo enviado
            registrarMensajeEnHistorial($conn, $idDonante, $nombre, $email, $asunto, $mensajeEnvio, $tipoDetectado, 'Enviado', $nombreAdjuntoEnvio);
        }
        header("Location: $returnUrl?status=sent");
        exit();
    } else {
        header("Location: $returnUrl?status=error&msg=" . urlencode("No se pudo enviar el correo: " . $resultado['error']));
        exit();
    }
} else {
    // Envío nuevo normal
    $resultado = enviarCorreoInstitucional($email, $nombre, $asunto, $mensajeEnvio, $tipoDetectado, $idDonante, $rutaAdjunto, $nombreAdjuntoEnvio, $adjuntosExtra);

    if ($resultado['success']) {
        if ($tipoDetectado === 'Cumpleaños' && $idDonante) {
            try {
                $stmtCumple = $conn->prepare("UPDATE donantes SET UltimoCumpleEnviado = CURRENT_DATE() WHERE ID_Donante = :id");
                $stmtCumple->execute([':id' => $idDonante]);
            } catch (PDOException $e) {}
        }
        header("Location: $returnUrl?status=sent");
        exit();
    } else {
        header("Location: $returnUrl?status=error&msg=" . urlencode("No se pudo enviar el correo: " . $resultado['error']));
        exit();
    }
}
