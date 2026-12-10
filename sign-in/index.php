<?php
require_once __DIR__ . '/auth_2fa.php';
iniciarSesionSegura();

require_once __DIR__ . '/../db/config.php';

$error_message = null;
$info_message = null;
$ipCliente = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

function redirigirPorRol(int $roleId): void
{
    $rutas = [
        1 => '../pages/home.php',
        2 => '../leer/pages/home.php',
        3 => '../psicologia/pages/home.php',
        4 => '../Justicia/pages/home.php',
        5 => '../Soporte/pages/home.php',
    ];
    if (isset($rutas[$roleId])) {
        header('Location: ' . $rutas[$roleId]);
        exit();
    }
    if ($roleId === 6) {
        header('Location: ../sign-in/index.php?status=success');
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'login';
    $csrfRecibido = $_POST['csrf_token'] ?? '';

    if (!validarCsrfToken($csrfRecibido)) {
        $error_message = 'Tu sesión de formulario expiró. Recarga la página e intenta de nuevo.';
    } elseif ($accion === 'cancelar_2fa') {
        unset($_SESSION['auth_2fa']);
        $info_message = 'Verificación cancelada. Puedes ingresar con otra cuenta.';
    } elseif ($accion === 'reenviar_2fa') {
        $pendiente = $_SESSION['auth_2fa'] ?? null;
        if (!$pendiente) {
            $error_message = 'No hay una verificación activa. Inicia sesión nuevamente.';
        } elseif ((time() - (int)$pendiente['last_sent']) < 45) {
            $espera = 45 - (time() - (int)$pendiente['last_sent']);
            $error_message = "Espera {$espera} segundos antes de solicitar otro código.";
        } else {
            $nuevoCodigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $envio = enviarCodigo2FA($pendiente['email'], $pendiente['user_name'], $nuevoCodigo);
            if ($envio['success']) {
                $_SESSION['auth_2fa']['code_hash']  = password_hash($nuevoCodigo, PASSWORD_DEFAULT);
                $_SESSION['auth_2fa']['expires_at'] = time() + 300;
                $_SESSION['auth_2fa']['attempts']   = 0;
                $_SESSION['auth_2fa']['last_sent']  = time();
                $info_message = 'Se envió un nuevo código de verificación a tu correo.';
            } else {
                $error_message = 'No se pudo reenviar el código: ' . $envio['error'];
            }
        }
    } elseif ($accion === 'verificar_2fa') {
        $pendiente = $_SESSION['auth_2fa'] ?? null;
        $codigoIngresado = preg_replace('/\D+/', '', trim($_POST['codigo_2fa'] ?? ''));

        if (!$pendiente) {
            $error_message = 'Tu verificación expiró. Inicia sesión nuevamente.';
        } elseif (time() > (int)$pendiente['expires_at']) {
            $error_message = 'El código caducó (límite de 5 minutos). Solicita uno nuevo con "Reenviar código".';
        } elseif (strlen($codigoIngresado) !== 6) {
            $error_message = 'Ingresa el código completo de 6 dígitos.';
        } elseif ((int)$pendiente['attempts'] >= (int)$pendiente['max_attempts']) {
            unset($_SESSION['auth_2fa']);
            $error_message = 'Superaste el máximo de intentos. Inicia sesión nuevamente.';
        } elseif (!password_verify($codigoIngresado, $pendiente['code_hash'])) {
            $_SESSION['auth_2fa']['attempts']++;
            $restantes = (int)$pendiente['max_attempts'] - (int)$_SESSION['auth_2fa']['attempts'];
            if ($restantes <= 0) {
                unset($_SESSION['auth_2fa']);
                $error_message = 'Código incorrecto. Se agotaron los intentos; inicia sesión nuevamente.';
            } else {
                $error_message = "Código incorrecto. Te quedan {$restantes} intento(s).";
            }
        } else {
            // Código 2FA válido: regenerar ID de sesión y otorgar acceso
            session_regenerate_id(true);
            $_SESSION['user_id']       = (int)$pendiente['user_id'];
            $_SESSION['role_id']       = (int)$pendiente['role_id'];
            $_SESSION['user_name']     = $pendiente['user_name'];
            $_SESSION['last_activity'] = time();
            unset($_SESSION['auth_2fa']);

            redirigirPorRol((int)$_SESSION['role_id']);
            $error_message = 'Rol no válido.';
        }
    } else {
        // Paso 1: Validación de correo y contraseña
        $email = trim($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        $bloqueoSeg = verificarBloqueoLogin($conn, $email, $ipCliente);
        if ($bloqueoSeg > 0) {
            $minutos = (int)ceil($bloqueoSeg / 60);
            $error_message = "Demasiados intentos fallidos. Intenta de nuevo en {$minutos} minuto(s).";
        } else {
            $stmt = $conn->prepare("SELECT ID_Personal, Password, ID_Rol, Nombre, Email, EstatusPersonal FROM personal WHERE Email = :email LIMIT 1");
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['Password'])) {
                $roleId = (int)$user['ID_Rol'];
                $estatus = strtolower(trim((string)($user['EstatusPersonal'] ?? '')));
                $cuentaInactiva = ($roleId === 6 || in_array($estatus, ['baja', 'inactivo', 'suspendido'], true));

                if ($cuentaInactiva) {
                    $error_message = 'Acceso denegado: tu cuenta ha sido dada de baja o se encuentra inactiva.';
                } elseif (!in_array($roleId, [1, 2, 3, 4, 5], true)) {
                    $error_message = 'Rol no válido para acceder al sistema.';
                } else {
                    registrarIntentoLogin($conn, $email, $ipCliente, true);

                    $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $envio = enviarCodigo2FA($user['Email'], $user['Nombre'], $codigo);

                    if ($envio['success']) {
                        $_SESSION['auth_2fa'] = [
                            'user_id'      => (int)$user['ID_Personal'],
                            'role_id'      => $roleId,
                            'user_name'    => $user['Nombre'],
                            'email'        => $user['Email'],
                            'code_hash'    => password_hash($codigo, PASSWORD_DEFAULT),
                            'expires_at'   => time() + 300, // 5 minutos
                            'attempts'     => 0,
                            'max_attempts' => 5,
                            'last_sent'    => time(),
                        ];
                    } else {
                        $error_message = 'No se pudo enviar el código de verificación a tu correo. Verifica la conexión o el correo registrado.';
                    }
                }
            } else {
                registrarIntentoLogin($conn, $email, $ipCliente, false);
                $error_message = 'Correo electrónico o contraseña incorrectos.';
            }
        }
    }
}

$csrfToken = obtenerCsrfToken();
$enPaso2FA = !empty($_SESSION['auth_2fa']);
$segundosRestantes2FA = $enPaso2FA ? max(0, (int)$_SESSION['auth_2fa']['expires_at'] - time()) : 0;
?>

<!doctype html>
<html lang="es">
  <head>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="">
    <meta name="author" content="Mark Otto, Jacob Thornton, and Bootstrap contributors">
    <meta name="generator" content="Hugo 0.122.0">
    <title>Iniciar Sesión | SySGES</title>

    <link href="../assets/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="sign-in.css" rel="stylesheet">
  </head>
  <body class="ges-login-bg">

    <main class="ges-login-wrap">
      <div class="ges-login-card">
        <div class="text-center mb-2">
          <img class="d-block mx-auto mb-1" src="../assets/img/logo 1.png" alt="Logo GESMujer" width="150" style="height:auto;max-height:136px;object-fit:contain;">
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger py-2 px-3 small mb-3" role="alert">
                <?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($info_message)): ?>
            <div class="alert alert-info py-2 px-3 small mb-3" role="alert">
                <?= htmlspecialchars($info_message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($enPaso2FA): ?>
            <div class="text-center mb-3">
                <h1 class="ges-login-title mb-1">Verificación en 2 pasos</h1>
                <p class="text-muted small mb-0">
                    Código enviado a <strong class="text-dark"><?= htmlspecialchars(enmascararCorreo($_SESSION['auth_2fa']['email']), ENT_QUOTES, 'UTF-8') ?></strong>
                </p>
            </div>

            <form action="index.php" method="POST">
                <input type="hidden" name="accion" value="verificar_2fa">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="mb-2">
                    <label for="codigo_2fa" class="form-label ges-input-label d-block text-center">Código de 6 dígitos</label>
                    <input type="text"
                           class="form-control text-center ges-code-input"
                           id="codigo_2fa"
                           name="codigo_2fa"
                           inputmode="numeric"
                           pattern="[0-9]{6}"
                           maxlength="6"
                           autocomplete="one-time-code"
                           placeholder="000000"
                           required
                           autofocus>
                </div>

                <div class="text-center small text-muted mb-3">
                    Caduca en <strong id="timer2FA" class="text-dark">--:--</strong>
                </div>

                <button class="btn ges-btn-primary w-100 mb-2" type="submit">
                    Verificar e iniciar sesión
                </button>
            </form>

            <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-2">
                <form action="index.php" method="POST" class="m-0">
                    <input type="hidden" name="accion" value="reenviar_2fa">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" style="color:#721896;">
                        Reenviar código
                    </button>
                </form>
                <form action="index.php" method="POST" class="m-0">
                    <input type="hidden" name="accion" value="cancelar_2fa">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-link btn-sm p-0 text-decoration-none text-secondary">
                        Cambiar cuenta
                    </button>
                </form>
            </div>
        <?php else: ?>
            <h1 class="ges-login-title text-center">Iniciar sesión</h1>

            <form action="index.php" method="POST">
                <input type="hidden" name="accion" value="login">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="mb-2">
                    <label for="floatingInput" class="form-label ges-input-label">Correo electrónico</label>
                    <input type="email" class="form-control ges-control" id="floatingInput" name="email" placeholder="nombre@gesmujer.org" required autofocus>
                </div>

                <div class="mb-3">
                    <label for="floatingPassword" class="form-label ges-input-label">Contraseña</label>
                    <div class="input-group">
                        <input type="password" class="form-control ges-control" id="floatingPassword" name="password" placeholder="Contraseña" required>
                        <button type="button" class="btn btn-outline-secondary" id="togglePassBtn" style="border-color:#d1d5db;background:#fff;color:#6b7280;" title="Mostrar u ocultar contraseña">
                            <i class="bi bi-eye" id="togglePassIcon"></i>
                        </button>
                    </div>
                </div>

                <button class="btn ges-btn-primary w-100 mt-1" type="submit">
                    Iniciar sesión
                </button>
            </form>
        <?php endif; ?>

        <div class="ges-footer-cr text-center mt-3 pt-2 border-top">
            <?php if ($enPaso2FA): ?>
                <p class="mt-5 mb-3 text-body-secondary">Copyright GESMujer &copy; 2025 ARH</p>
            <?php else: ?>
                <?php require_once __DIR__ . '/../checkout/CR.php'; ?>
            <?php endif; ?>
        </div>
      </div>

      <?php require __DIR__ . '/../chatbot/chatbot.php'; ?>
    </main>

<script src="../assets/dist/js/bootstrap.bundle.min.js"></script>
<script>
  (function () {
    const btn = document.getElementById('togglePassBtn');
    const inp = document.getElementById('floatingPassword');
    const ico = document.getElementById('togglePassIcon');
    if (btn && inp && ico) {
      btn.addEventListener('click', function () {
        const esPass = inp.type === 'password';
        inp.type = esPass ? 'text' : 'password';
        ico.className = esPass ? 'bi bi-eye-slash' : 'bi bi-eye';
      });
    }
  })();
</script>

<?php if ($enPaso2FA): ?>
<script>
  (function () {
    let restante = <?= (int)$segundosRestantes2FA ?>;
    const el = document.getElementById('timer2FA');
    if (!el) return;
    function pintar() {
      if (restante <= 0) {
        el.textContent = 'Expirado';
        el.classList.add('text-danger');
        return;
      }
      const m = String(Math.floor(restante / 60)).padStart(2, '0');
      const s = String(restante % 60).padStart(2, '0');
      el.textContent = m + ':' + s;
      restante--;
      setTimeout(pintar, 1000);
    }
    pintar();
  })();
</script>
<?php endif; ?>

<?php if (isset($_GET['status'])): ?>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        Swal.fire({
            icon: "error",
            title: <?= json_encode($_GET['status'] === 'success' ? 'Acceso denegado: usted ha sido dado de baja' : 'Error') ?>,
            text: <?= json_encode($_GET['status'] === 'error' ? (string)($_GET['msg'] ?? '') : '') ?>,
            showConfirmButton: false,
            timer: 2000,
            timerProgressBar: true
        });
    </script>
<?php endif; ?>

    </body>
</html>
