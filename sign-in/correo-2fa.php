<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Envía el código de verificación en dos pasos (2FA) al correo del usuario que inicia sesión.
 */
function enviarCodigo2FA($emailDestino, $nombreDestino, $codigo, $minutosValidez = 5) {
    if (empty($emailDestino) || !filter_var($emailDestino, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'La cuenta no tiene un correo electrónico válido registrado.'];
    }

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'Administrador@gesmujer.org';
        $mail->Password   = 'nznc jsjr toqn gqis';
        $mail->SMTPSecure = 'ssl';
        $mail->Port       = 465;
        $mail->CharSet    = 'UTF-8';

        // Opciones SSL para entornos locales XAMPP
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true
            ]
        ];

        $mail->setFrom($mail->Username, 'SYSGES - GESMujer');
        $mail->addAddress($emailDestino, $nombreDestino ?: $emailDestino);
        $mail->isHTML(true);
        $mail->Subject = 'Código de verificación de acceso - SYSGES';

        $nombreEsc = htmlspecialchars($nombreDestino ?: 'Usuario', ENT_QUOTES, 'UTF-8');
        $codigoEsc = htmlspecialchars((string)$codigo, ENT_QUOTES, 'UTF-8');
        $minEsc    = (int)$minutosValidez;

        $mail->Body = "
            <div style='background-color:#f6f2fa;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;'>
                <div style='max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e6d8f2;border-radius:10px;overflow:hidden;'>
                    <div style='background:#721896;color:#ffffff;padding:18px 24px;text-align:center;'>
                        <h2 style='margin:0;font-size:18px;letter-spacing:0.4px;'>SYSGES • GESMujer</h2>
                        <div style='font-size:12px;opacity:0.9;margin-top:4px;'>Verificación de inicio de sesión</div>
                    </div>
                    <div style='padding:24px 28px;color:#1e293b;line-height:1.6;'>
                        <p style='margin:0 0 12px 0;font-size:15px;'>Hola <strong>{$nombreEsc}</strong>,</p>
                        <p style='margin:0 0 16px 0;font-size:14px;color:#475569;'>
                            Usa el siguiente código de 6 dígitos para completar tu inicio de sesión en el sistema:
                        </p>
                        <div style='background:#f8f5fa;border:1.5px dashed #744089;border-radius:8px;padding:16px;text-align:center;margin:16px 0;'>
                            <span style='font-size:30px;font-weight:bold;letter-spacing:8px;color:#4a1560;font-family:Consolas,monospace;'>{$codigoEsc}</span>
                        </div>
                        <p style='margin:0 0 12px 0;font-size:13px;color:#64748b;text-align:center;'>
                            Este código es válido durante <strong>{$minEsc} minutos</strong> y es de un solo uso.
                        </p>
                        <hr style='border:none;border-top:1px solid #e2e8f0;margin:18px 0;'>
                        <p style='margin:0;font-size:12px;color:#64748b;'>
                            Si no intentaste iniciar sesión, ignora este correo y te recomendamos cambiar tu contraseña.
                        </p>
                    </div>
                </div>
            </div>
        ";

        $mail->AltBody = "Hola {$nombreDestino}, tu código de verificación para SYSGES es: {$codigo}. Válido por {$minEsc} minutos.";
        $mail->send();

        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $mail->ErrorInfo ?: $e->getMessage()];
    }
}
