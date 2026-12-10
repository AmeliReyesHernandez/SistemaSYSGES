<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Configura cookies seguras e inicia la sesión si aún no está activa.
 */
function iniciarSesionSegura(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $esHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Obtiene o genera el token CSRF de la sesión actual.
 */
function obtenerCsrfToken(): string
{
    if (empty($_SESSION['csrf_login_token'])) {
        $_SESSION['csrf_login_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_login_token'];
}

/**
 * Valida el token CSRF enviado por POST.
 */
function validarCsrfToken(?string $token): bool
{
    if (empty($token) || empty($_SESSION['csrf_login_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_login_token'], $token);
}

/**
 * Enmascara un correo electrónico para mostrarlo de forma segura en pantalla.
 */
function enmascararCorreo(string $email): string
{
    $partes = explode('@', $email, 2);
    if (count($partes) !== 2) {
        return $email;
    }
    [$local, $dominio] = $partes;
    $len = strlen($local);
    $visible = $len > 2 ? substr($local, 0, 2) : substr($local, 0, 1);
    return $visible . str_repeat('*', max(3, $len - strlen($visible))) . '@' . $dominio;
}

/**
 * Asegura que exista la tabla de control de intentos de inicio de sesión.
 */
function asegurarTablaIntentosLogin(PDO $conn): void
{
    static $verificada = false;
    if ($verificada) {
        return;
    }
    $conn->exec("
        CREATE TABLE IF NOT EXISTS login_intentos (
            ID_Intento INT AUTO_INCREMENT PRIMARY KEY,
            Email VARCHAR(150) NOT NULL,
            IP VARCHAR(45) NOT NULL,
            Exito TINYINT(1) NOT NULL DEFAULT 0,
            FechaHora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_email_fecha (Email, FechaHora),
            INDEX idx_ip_fecha (IP, FechaHora)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $verificada = true;
}

/**
 * Verifica si el correo o la IP superaron el límite de 5 intentos fallidos en los últimos 10 minutos.
 * Devuelve los segundos restantes de bloqueo, o 0 si no está bloqueado.
 */
function verificarBloqueoLogin(PDO $conn, string $email, string $ip): int
{
    try {
        asegurarTablaIntentosLogin($conn);
        $stmt = $conn->prepare("
            SELECT COUNT(*) AS fallos, MAX(FechaHora) AS ultimo
            FROM login_intentos
            WHERE Exito = 0
              AND (Email = :email OR IP = :ip)
              AND FechaHora >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
        ");
        $stmt->execute([':email' => $email, ':ip' => $ip]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row && (int)$row['fallos'] >= 5 && !empty($row['ultimo'])) {
            $desbloqueo = strtotime($row['ultimo']) + 600;
            $restante = $desbloqueo - time();
            return $restante > 0 ? $restante : 0;
        }
    } catch (Throwable $ignore) {
    }
    return 0;
}

/**
 * Registra un intento de inicio de sesión; si fue exitoso, limpia fallos recientes de esa cuenta.
 */
function registrarIntentoLogin(PDO $conn, string $email, string $ip, bool $exito): void
{
    try {
        asegurarTablaIntentosLogin($conn);
        $stmt = $conn->prepare("
            INSERT INTO login_intentos (Email, IP, Exito, FechaHora)
            VALUES (:email, :ip, :exito, NOW())
        ");
        $stmt->execute([
            ':email' => $email,
            ':ip'    => $ip,
            ':exito' => $exito ? 1 : 0,
        ]);

        if ($exito) {
            $limpiar = $conn->prepare("DELETE FROM login_intentos WHERE Exito = 0 AND Email = :email");
            $limpiar->execute([':email' => $email]);
        }
    } catch (Throwable $ignore) {
    }
}

/**
 * Envía el código de verificación de 6 dígitos (2FA) al correo del usuario usando PHPMailer.
 */
function enviarCodigo2FA(string $emailDestino, string $nombreDestino, string $codigo): array
{
    if (empty($emailDestino) || !filter_var($emailDestino, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'El usuario no tiene un correo electrónico válido registrado.'];
    }

    $nombreSeguro = htmlspecialchars($nombreDestino ?: 'Usuario', ENT_QUOTES, 'UTF-8');
    $codigoSeguro = htmlspecialchars($codigo, ENT_QUOTES, 'UTF-8');
    $cuerpoHtml = "
        <div style='background-color:#f6f2fa;padding:24px 12px;font-family:Arial,Helvetica,sans-serif;'>
            <div style='max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e6d8f2;border-radius:10px;overflow:hidden;box-shadow:0 4px 14px rgba(114,24,150,0.08);'>
                <div style='background:#721896;color:#ffffff;padding:18px 24px;text-align:center;'>
                    <div style='font-size:16px;font-weight:bold;letter-spacing:0.4px;'>SySGES &bull; GESMujer</div>
                    <div style='font-size:12px;opacity:0.9;margin-top:2px;'>Verificación de inicio de sesión</div>
                </div>
                <div style='padding:26px 28px;color:#1f2937;line-height:1.6;'>
                    <p style='margin:0 0 12px 0;font-size:14.5px;'>Hola <strong>{$nombreSeguro}</strong>,</p>
                    <p style='margin:0 0 18px 0;font-size:14px;color:#4b5563;'>
                        Recibimos una solicitud para iniciar sesión en tu cuenta. Usa el siguiente código de verificación para completar tu acceso:
                    </p>
                    <div style='background:#f8f5fa;border:1px dashed #721896;border-radius:8px;padding:16px;text-align:center;margin:0 0 18px 0;'>
                        <span style='font-size:28px;font-weight:bold;letter-spacing:8px;color:#4a1560;font-family:monospace;'>{$codigoSeguro}</span>
                    </div>
                    <p style='margin:0 0 8px 0;font-size:13px;color:#6b7280;'>
                        Este código caduca automáticamente en <strong>5 minutos</strong>.
                    </p>
                    <p style='margin:0;font-size:12.5px;color:#9ca3af;'>
                        Si no intentaste iniciar sesión, ignora este mensaje y te recomendamos cambiar tu contraseña.
                    </p>
                </div>
            </div>
        </div>
    ";
    $cuerpoTexto = "Hola {$nombreDestino},\n\nTu código de verificación para SySGES es: {$codigo}\nEste código caduca en 5 minutos.\n\nSi no fuiste tú, ignora este mensaje.";

    $hostActual = $_SERVER['HTTP_HOST'] ?? '';
    $enProduccion = stripos($hostActual, 'gesmujer.org') !== false;

    $cfgCpanel   = ['modo' => 'smtp', 'host' => 'smtp.gmail.com', 'port' => 465, 'secure' => 'ssl', 'user' => 'Administrador@gesmujer.org', 'pass' => 'nznc jsjr toqn gqis'];
    $cfgGmail465 = ['modo' => 'smtp', 'host' => 'smtp.gmail.com', 'port' => 465, 'secure' => 'ssl', 'user' => 'Administrador@gesmujer.org', 'pass' => 'nznc jsjr toqn gqis'];
    $cfgGmail587 = ['modo' => 'smtp', 'host' => 'smtp.gmail.com', 'port' => 587, 'secure' => 'tls', 'user' => 'Administrador@gesmujer.org', 'pass' => 'nznc jsjr toqn gqis'];
    $cfgMail     = ['modo' => 'mail', 'user' => 'Administrador@gesmujer.org'];

    $intentos = $enProduccion
        ? [$cfgCpanel, $cfgGmail465, $cfgGmail587, $cfgMail]
        : [$cfgGmail465, $cfgCpanel, $cfgGmail587, $cfgMail];

    $ultimoError = '';
    foreach ($intentos as $cfg) {
        try {
            $mail = new PHPMailer(true);
            $mail->CharSet = 'UTF-8';
            $mail->Timeout = 8;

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
                        'allow_self_signed' => true,
                    ],
                ];
            } else {
                $mail->isMail();
            }

            $mail->setFrom($cfg['user'], 'GESMujer Oaxaca - Seguridad SySGES');
            $mail->addAddress($emailDestino, $nombreDestino);
            $mail->isHTML(true);
            $mail->Subject = 'Código de verificación de acceso - SySGES';
            $mail->Body    = $cuerpoHtml;
            $mail->AltBody = $cuerpoTexto;

            $mail->send();
            return ['success' => true];
        } catch (Exception $e) {
            $ultimoError = $mail->ErrorInfo ?: $e->getMessage();
        }
    }

    error_log('SySGES 2FA Mail Error: ' . $ultimoError);
    return ['success' => false, 'error' => $ultimoError];
}
