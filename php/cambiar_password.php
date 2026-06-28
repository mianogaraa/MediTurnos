<?php
session_start();
require 'db.php';
require 'auth.php';

$TIMEOUT = 30 * 60;
if (time() - $_SESSION['ultimo_acceso'] > $TIMEOUT) {
    session_destroy();
    header("Location: login.php?motivo=timeout");
    exit;
}
$_SESSION['ultimo_acceso'] = time();

$mensaje = '';
$tipo    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actual   = trim($_POST['actual']   ?? '');
    $nueva    = trim($_POST['nueva']    ?? '');
    $confirma = trim($_POST['confirma'] ?? '');

    if (empty($actual) || empty($nueva) || empty($confirma)) {
        $mensaje = 'Completá todos los campos.';
        $tipo    = 'error';
    } elseif (strlen($nueva) < 6) {
        $mensaje = 'La nueva contraseña debe tener al menos 6 caracteres.';
        $tipo    = 'error';
    } elseif ($nueva !== $confirma) {
        $mensaje = 'Las contraseñas nuevas no coinciden.';
        $tipo    = 'error';
    } else {
        // Verificar contraseña actual
        $stmt = $pdo->prepare("SELECT password_hash FROM usuario WHERE id_usuario = ?");
        $stmt->execute([$_SESSION['usuario_id']]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($actual, $user['password_hash'])) {
            $mensaje = 'La contraseña actual es incorrecta.';
            $tipo    = 'error';
        } else {
            $hash = password_hash($nueva, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE usuario SET password_hash = ? WHERE id_usuario = ?")
                ->execute([$hash, $_SESSION['usuario_id']]);
            $mensaje = 'Contraseña actualizada correctamente.';
            $tipo    = 'exito';
        }
    }
}

// Destino de vuelta según rol
$rol = $_SESSION['usuario_rol'];
$volver = match($rol) {
    'paciente' => 'paciente_portal.php',
    'medico'   => 'agenda.php',
    default    => 'dashboard.php'
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Cambiar Contraseña</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; min-height: 100vh; }

        .page-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: calc(100vh - 64px);
            padding: 2rem;
        }
        .card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
            width: 100%;
            max-width: 420px;
            border-top: 6px solid #4E5940;
            padding: 2.5rem;
        }
        .logo { text-align: center; margin-bottom: 1.8rem; }
        .avatar {
            width: 64px; height: 64px;
            background: #4E5940;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 0.8rem;
        }
        .avatar svg { width: 30px; height: 30px; fill: white; }
        .logo h2 { color: #2C3524; font-size: 1.3rem; margin-bottom: 0.3rem; }
        .logo p { color: #78846E; font-size: 0.85rem; }

        .campo { margin-bottom: 1.2rem; }
        .campo label { display: block; font-size: 0.85rem; color: #616A5A; font-weight: bold; margin-bottom: 0.4rem; }
        .campo input {
            width: 100%; padding: 0.7rem 1rem;
            border: 1px solid #C4D2BB; border-radius: 8px;
            font-size: 0.95rem; color: #2C3524;
        }
        .campo input:focus { border-color: #4E5940; outline: none; box-shadow: 0 0 0 3px rgba(78,89,64,0.1); }

        .divider { border: none; border-top: 1px solid #ECF0F1; margin: 1.2rem 0; }

        .btn-guardar {
            width: 100%; padding: 0.85rem;
            background: #4E5940; color: white;
            border: none; border-radius: 25px;
            font-size: 0.95rem; font-weight: bold;
            cursor: pointer; transition: background 0.2s;
        }
        .btn-guardar:hover { background: #2C3524; }

        .alerta { padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.88rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }

        .links { text-align: center; margin-top: 1.2rem; font-size: 0.85rem; }
        .links a { color: #78846E; text-decoration: none; }
        .links a:hover { color: #2C3524; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>

    <div class="page-wrap">
        <div class="card">
            <div class="logo">
                <div class="avatar">
                    <svg viewBox="0 0 24 24"><path d="M18 8h-1V6A5 5 0 0 0 7 6v2H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10a2 2 0 0 0-2-2zm-6 9a2 2 0 1 1 0-4 2 2 0 0 1 0 4zm3.1-9H8.9V6a3.1 3.1 0 0 1 6.2 0v2z"/></svg>
                </div>
                <h2>Cambiar Contraseña</h2>
                <p>Actualizá tu contraseña de acceso</p>
            </div>

            <?php if ($mensaje): ?>
                <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
            <?php endif; ?>

            <?php if ($tipo !== 'exito'): ?>
            <form method="POST">
                <div class="campo">
                    <label>Contraseña actual</label>
                    <input type="password" name="actual" placeholder="Tu contraseña actual" required>
                </div>
                <hr class="divider">
                <div class="campo">
                    <label>Nueva contraseña</label>
                    <input type="password" name="nueva" placeholder="Mínimo 6 caracteres" required>
                </div>
                <div class="campo">
                    <label>Confirmar nueva contraseña</label>
                    <input type="password" name="confirma" placeholder="Repetí la nueva contraseña" required>
                </div>
                <button type="submit" class="btn-guardar">Guardar Cambios</button>
            </form>
            <?php endif; ?>

            <div class="links">
                <a href="<?= $volver ?>">← Volver</a>
            </div>
        </div>
    </div>
</body>
</html>