<?php
require_once __DIR__ . '/../../../vendor/autoload.php';
require_once __DIR__ . '/../../../db/config.php';
require_once __DIR__ . '/auditoria-servicio.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception; 

/**
 * Registra un mensaje en el historial donaciones_mensajes
 */
/**
 * Registra un mensaje en el historial donaciones_mensajes
 */
function registrarMensajeEnHistorial($conn, $idDonante, $nombreDestino, $emailDestino, $asunto, $mensajeTexto, $tipoMensaje = 'Manual', $estado = 'Enviado', $archivoAdjunto = null) {
    if (!$conn) return false;
    try {
        $stmt = $conn->prepare("
            INSERT INTO donaciones_mensajes (ID_Donante, NombreDestino, EmailDestino, Asunto, Mensaje, ArchivoAdjunto, TipoMensaje, Estado, FechaRegistro)
            VALUES (:donante, :nombre, :email, :asunto, :mensaje, :adjunto, :tipo, :estado, NOW())
        ");
        $stmt->execute([
            ':donante' => $idDonante ? (int)$idDonante : null,
            ':nombre' => $nombreDestino,
            ':email' => $emailDestino,
            ':asunto' => $asunto,
            ':mensaje' => $mensajeTexto,
            ':adjunto' => $archivoAdjunto,
            ':tipo' => $tipoMensaje,
            ':estado' => $estado
        ]);
        $insertId = (int)$conn->lastInsertId();

        // Registrar en bitácora de auditoría
        $accionAud = ($estado === 'Borrador') ? 'Borrador Guardado' : (($estado === 'Fallido') ? 'Fallo de Envío' : 'Envío de Correo');
        registrarCambioAuditoria(
            $conn,
            'Mensaje',
            $insertId,
            $accionAud,
            "Comunicación ($tipoMensaje)",
            'Sin enviar',
            "Destino: $nombreDestino ($emailDestino)",
            "Asunto: $asunto"
        );

        return $insertId;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Función centralizada para enviar correos electrónicos institucionales vía SMTP
 */
function enviarCorreo($emailDestino, $nombreDestino, $asunto, $mensajeTexto, $tipoMensaje = 'Manual', $idDonante = null, $rutaAdjunto = null, $nombreAdjunto = null, $adjuntosExtra = []) {
    global $conn;

    if (empty($emailDestino) || !filter_var($emailDestino, FILTER_VALIDATE_EMAIL)) {
        if ($conn) {
            registrarMensajeEnHistorial($conn, $idDonante, $nombreDestino, $emailDestino, $asunto, $mensajeTexto, $tipoMensaje, 'Fallido', $nombreAdjunto);
        }
        return ['success' => false, 'error' => 'Correo de destino no válido.'];
    }

    $hostActual = $_SERVER['HTTP_HOST'] ?? '';
    $enProduccion = stripos($hostActual, 'gesmujer.org') !== false;

    $cfgCpanel   = ['modo' => 'smtp', 'host' => 'mail.gesmujer.org', 'port' => 465, 'secure' => 'ssl', 'user' => 'soporte@gesmujer.org', 'pass' => 'G3smujer2025'];
    $cfgGmail465 = ['modo' => 'smtp', 'host' => 'smtp.gmail.com', 'port' => 465, 'secure' => 'ssl', 'user' => 'Administrador@gesmujer.org', 'pass' => 'nznc jsjr toqn gqis'];
    $cfgGmail587 = ['modo' => 'smtp', 'host' => 'smtp.gmail.com', 'port' => 587, 'secure' => 'tls', 'user' => 'Administrador@gesmujer.org', 'pass' => 'nznc jsjr toqn gqis'];
    $cfgMail     = ['modo' => 'mail', 'user' => 'soporte@gesmujer.org'];

    $intentos = $enProduccion
        ? [$cfgCpanel, $cfgGmail465, $cfgGmail587, $cfgMail]
        : [$cfgGmail465, $cfgCpanel, $cfgGmail587, $cfgMail];

    $errorMsg = '';
    foreach ($intentos as $cfg) {
        try {
            $mail = new PHPMailer(true);
            $mail->CharSet = 'UTF-8';
            $mail->Timeout = 10;

            if ($cfg['modo'] === 'smtp') {
                $mail->isSMTP();
                $mail->Host       = $cfg['host'];
                $mail->SMTPAuth   = true;
                $mail->Username   = $cfg['user'];
                $mail->Password   = $cfg['pass'];
                $mail->SMTPSecure = $cfg['secure'];
                $mail->Port       = $cfg['port'];
                $mail->SMTPOptions = [
                    'ssl' => [
                        'verify_peer'       => false,
                        'verify_peer_name'  => false,
                        'allow_self_signed' => true
                    ]
                ];
            } else {
                $mail->isMail();
            }

            $mail->setFrom($cfg['user'], 'GESMujer Oaxaca');
            $mail->addAddress($emailDestino, $nombreDestino);
            $mail->addReplyTo($cfg['user'], 'GESMujer Oaxaca');

        // Adjuntar archivo si existe (solo el archivo real del usuario)
        if (!empty($rutaAdjunto) && file_exists($rutaAdjunto)) {
            $mail->addAttachment($rutaAdjunto, $nombreAdjunto ?: basename($rutaAdjunto));
        }

        // Adjuntar archivos generados en memoria (ej. Carta de Agradecimiento en PDF)
        if (!empty($adjuntosExtra) && is_array($adjuntosExtra)) {
            foreach ($adjuntosExtra as $adj) {
                if (!empty($adj['contenido']) && !empty($adj['nombre'])) {
                    $mail->addStringAttachment($adj['contenido'], $adj['nombre'], 'base64', $adj['mime'] ?? 'application/pdf');
                }
            }
        }

        $isSoloPdf = ($tipoMensaje === 'Agradecimiento' || $tipoMensaje === 'Cumpleaños' || $tipoMensaje === 'Manual');

        // Obtener las imágenes del membrete y de cumpleaños
        $headerImgPath = realpath(__DIR__ . '/../../../assets/img/membrete_header.jpg');
        $footerImgPath = realpath(__DIR__ . '/../../../assets/img/membrete_footer.jpg');
        $cumpleImgPath = realpath(__DIR__ . '/../../../assets/img/cumpleanos_banner.png');

        $hasHeaderImg = !$isSoloPdf && ($headerImgPath && file_exists($headerImgPath));
        $hasFooterImg = !$isSoloPdf && ($footerImgPath && file_exists($footerImgPath));
        $isCumple = ($tipoMensaje === 'Cumpleaños' || stripos($asunto, 'cumpleañ') !== false || stripos($mensajeTexto, 'cumpleaños') !== false);
        $hasCumpleImg = !$isSoloPdf && $isCumple && ($cumpleImgPath && file_exists($cumpleImgPath));

        if ($hasHeaderImg) {
            $mail->addEmbeddedImage($headerImgPath, 'membrete_header', 'membrete_header.jpg', 'base64', 'image/jpeg', 'inline');
        }
        if ($hasFooterImg) {
            $mail->addEmbeddedImage($footerImgPath, 'membrete_footer', 'membrete_footer.jpg', 'base64', 'image/jpeg', 'inline');
        }
        if ($hasCumpleImg) {
            $mail->addEmbeddedImage($cumpleImgPath, 'cumpleanos_banner', 'cumpleanos_banner.png', 'base64', 'image/png', 'inline');
        }

        $mail->isHTML(true);
        $mail->Subject = $asunto;

        // Encabezado exacto con la imagen oficial de GESMujer
        $headerHtml = $hasHeaderImg 
            ? "<div style='width: 100%; text-align: center; background-color: #ffffff;'><img src='cid:membrete_header' alt='GESMujer Oaxaca' style='width: 100%; max-width: 650px; height: auto; display: block; margin: 0 auto; border: 0;'></div>"
            : "<div style='text-align: center; padding: 20px; background-color: #721896; color: #ffffff;'><h2 style='margin:0;'>GESMujer Oaxaca</h2></div>";

        // Pie de página exacto con la imagen oficial de GESMujer
        $footerHtml = $hasFooterImg
            ? "<div style='width: 100%; text-align: center; background-color: #721896;'><img src='cid:membrete_footer' alt='Contacto GESMujer Oaxaca' style='width: 100%; max-width: 650px; height: auto; display: block; margin: 0 auto; border: 0;'></div>"
            : "<div style='text-align: center; padding: 15px; color: #ffffff; background-color: #721896;'>GESMujer Oaxaca | www.gesmujer.org</div>";

        // Si es felicitación de cumpleaños, integrar la ilustración oficial y subtítulo
        $cumpleBannerHtml = '';
        $textoFinal = $mensajeTexto;
        if ($hasCumpleImg) {
            $cumpleBannerHtml = "
                <div style='text-align: center; margin: 10px auto 12px auto;'>
                    <img src='cid:cumpleanos_banner' alt='¡Feliz Cumpleaños!' style='width: 100%; max-width: 520px; height: auto; display: inline-block; border-radius: 8px; box-shadow: 0 2px 12px rgba(114, 24, 150, 0.12);'>
                </div>
                <div style='text-align: center; color: #8e1f7c; font-size: 16px; font-weight: bold; font-style: italic; margin-bottom: 22px;'>
                    ¡Que tengas el mejor de los días!
                </div>
            ";
            // Evitar duplicar el subtítulo si ya venía en el texto plano
            $textoFinal = str_ireplace("¡Que tengas el mejor de los días!\r\n\r\n", "", $textoFinal);
            $textoFinal = str_ireplace("¡Que tengas el mejor de los días!\n\n", "", $textoFinal);
            $textoFinal = str_ireplace("¡Que tengas el mejor de los días!", "", $textoFinal);
            $textoFinal = trim($textoFinal);
        }

        // Reemplazo dinámico de cualquier comodín de nombre restante por el nombre real
        $saludoPila = !empty($nombreDestino) ? explode(' ', trim($nombreDestino))[0] : $nombreDestino;
        $textoFinal = str_replace(
            ['[Nombre del Donante]', '[Nombre]', '[nombre]', '{Nombre}'],
            $saludoPila ?: $nombreDestino,
            $textoFinal
        );

        if ($isSoloPdf) {
            $htmlTexto = htmlspecialchars($textoFinal);
            $htmlTexto = preg_replace(
                '/(Grupo de Estudios sobre la Mujer Rosario Castellanos \(GESMujer\))/i',
                '<strong>$1</strong>',
                $htmlTexto
            );
            $mail->Body = "
                <div style='font-family: Arial, Helvetica, sans-serif; color: #222222; font-size: 14.5px; line-height: 1.7; padding: 10px 4px;'>
                    <p style='margin: 0; white-space: pre-line;'>" . $htmlTexto . "</p>
                </div>
            ";
        } else {
            $htmlTexto = htmlspecialchars($textoFinal);
            $htmlTexto = preg_replace(
                '/(Grupo de Estudios sobre la Mujer Rosario Castellanos \(GESMujer\))/i',
                '<strong>$1</strong>',
                $htmlTexto
            );
            $mail->Body = "
                <div style='background-color: #f6f2fa; padding: 24px 12px; font-family: Arial, Helvetica, sans-serif;'>
                    <div style='max-width: 650px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e6d8f2; border-radius: 10px; overflow: hidden; box-shadow: 0 6px 18px rgba(114, 24, 150, 0.08);'>
                        
                        <!-- ENCABEZADO EXACTO DE LA HOJA MEMBRETADA -->
                        {$headerHtml}
                        
                        <!-- CUERPO DEL MENSAJE / CARTA -->
                        <div style='padding: 26px 36px 32px 36px; color: #222222; line-height: 1.75; background-color: #ffffff; font-family: Arial, Helvetica, sans-serif;'>
                            {$cumpleBannerHtml}
                            <p style='font-size: 15px; color: #222222; margin: 0; white-space: pre-line; line-height: 1.75; font-family: Arial, Helvetica, sans-serif; text-align: justify;'>" . $htmlTexto . "</p>
                        </div>
                        
                        <!-- PIE DE PÁGINA EXACTO DE LA HOJA MEMBRETADA -->
                        {$footerHtml}

                    </div>
                </div>
            ";
        }

        $mail->send();

        // Registrar envío exitoso en el historial
        if ($conn) {
            registrarMensajeEnHistorial($conn, $idDonante, $nombreDestino, $emailDestino, $asunto, $mensajeTexto, $tipoMensaje, 'Enviado', $nombreAdjunto);
        }

        return ['success' => true];

        } catch (Exception $e) {
            $errorMsg = $mail->ErrorInfo ?: $e->getMessage();
        }
    }

    if ($conn) {
        registrarMensajeEnHistorial($conn, $idDonante, $nombreDestino, $emailDestino, $asunto, $mensajeTexto, $tipoMensaje, 'Fallido', $nombreAdjunto);
    }
    return ['success' => false, 'error' => $errorMsg];
}

/**
 * Alias compatible para llamadas a enviarCorreoInstitucional(...)
 */
function enviarCorreoInstitucional($emailDestino, $nombreDestino, $asunto, $mensajeTexto, $tipoMensaje = 'Manual', $idDonante = null, $rutaAdjunto = null, $nombreAdjunto = null, $adjuntosExtra = []) {
    return enviarCorreo($emailDestino, $nombreDestino, $asunto, $mensajeTexto, $tipoMensaje, $idDonante, $rutaAdjunto, $nombreAdjunto, $adjuntosExtra);
}

/**
 * Función para verificar y enviar automáticamente las felicitaciones de cumpleaños del día
 */
function procesarCumpleanosAutomaticos($conn) {
    try {
        $stmt = $conn->prepare("
            SELECT ID_Donante, Nombre, ApellidoPaterno, ApellidoMaterno,
                   CONCAT(Nombre, ' ', ApellidoPaterno, ' ', COALESCE(ApellidoMaterno, '')) AS NombreCompleto,
                   Email, FechaNacimiento
            FROM donantes
            WHERE Email IS NOT NULL 
              AND Email != ''
              AND FechaNacimiento IS NOT NULL
              AND DATE_FORMAT(FechaNacimiento, '%m-%d') = DATE_FORMAT(CURRENT_DATE(), '%m-%d')
              AND (UltimoCumpleEnviado IS NULL OR YEAR(UltimoCumpleEnviado) < YEAR(CURRENT_DATE()))
        ");
        $stmt->execute();
        $cumpleaneros = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $enviados = 0;
        foreach ($cumpleaneros as $donante) {
            $nombrePila = trim($donante['Nombre'] ?? '');
            $nombreCompleto = trim($donante['NombreCompleto'] ?? '');
            $saludoNombre = !empty($nombrePila) ? $nombrePila : (!empty($nombreCompleto) ? $nombreCompleto : 'Amiga/Amigo');
            $email = $donante['Email'];
            $idDonante = $donante['ID_Donante'];
            $asunto = "En GESMujer Te deseamos... ¡Feliz Cumpleaños!";
            
            require_once __DIR__ . '/tarjeta-cumpleanos-pdf.php';
            $pdfBinario = generarTarjetaCumpleanosPDF(['saludoNombre' => $saludoNombre], 'S');
            $nombrePdf  = 'Tarjeta_Cumpleanos_' . preg_replace('/[^A-Za-z0-9_-]/', '', $saludoNombre) . '.pdf';

            $mensaje = "Estimado(a) {$saludoNombre}:\n\n"
                     . "¡En GESMujer celebramos tu vida y te deseamos un muy feliz cumpleaños! Te compartimos adjunta tu tarjeta de felicitación.\n\n"
                     . "Recibe un afectuoso abrazo.\n\n"
                     . "Atentamente,\n"
                     . "Grupo de Estudios sobre la Mujer Rosario Castellanos (GESMujer)";

            $res = enviarCorreoInstitucional(
                $email,
                $nombreCompleto ?: $saludoNombre,
                $asunto,
                $mensaje,
                'Cumpleaños',
                $idDonante,
                null,
                $nombrePdf,
                [['contenido' => $pdfBinario, 'nombre' => $nombrePdf]]
            );
            if ($res['success']) {
                $update = $conn->prepare("UPDATE donantes SET UltimoCumpleEnviado = CURRENT_DATE() WHERE ID_Donante = :id");
                $update->execute([':id' => $idDonante]);
                $enviados++;
            }
        }
        return $enviados;
    } catch (Exception $e) {
        return 0;
    }
}
