<?php
session_start();
require 'db.php';

if (isset($_SESSION['usuario_id'])) {
    header("Location: dashboard.php");
    exit;
}

$mensaje = '';
$tipo    = '';

$obras_sociales = $pdo->query("SELECT id, nombre FROM obra_social ORDER BY nombre")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre         = trim($_POST['nombre']         ?? '');
    $dni            = trim($_POST['dni']            ?? '');
    $telefono       = trim($_POST['telefono']       ?? '');
    $email          = trim($_POST['email']          ?? '');
    $password       = trim($_POST['password']       ?? '');
    $confirm        = trim($_POST['confirm']        ?? '');
    $id_obra_social = (int)($_POST['id_obra_social'] ?? 0);

    if (!$nombre || !$dni || !$telefono || !$password || !$confirm) {
        $mensaje = 'Nombre, DNI, teléfono y contraseña son obligatorios.';
        $tipo    = 'error';
    } elseif (!preg_match('/^\d{7,10}$/', $dni)) {
        $mensaje = 'El DNI debe tener entre 7 y 10 dígitos numéricos.';
        $tipo    = 'error';
    } elseif (strlen($password) < 6) {
        $mensaje = 'La contraseña debe tener al menos 6 caracteres.';
        $tipo    = 'error';
    } elseif ($password !== $confirm) {
        $mensaje = 'Las contraseñas no coinciden.';
        $tipo    = 'error';
    } else {
        // Verificar si el DNI ya tiene cuenta de usuario activa
        $stmtUsuario = $pdo->prepare("SELECT id_usuario FROM usuario WHERE dni_username = ?");
        $stmtUsuario->execute([$dni]);
        if ($stmtUsuario->fetch()) {
            $mensaje = 'Este DNI ya tiene una cuenta registrada en el sistema. Si olvidaste tu contraseña, usá la opción "¿Olvidaste tu contraseña?" en el login.';
            $tipo    = 'error';
        } else {
            // Verificar si el DNI ya está en la tabla paciente
            $stmtPaciente = $pdo->prepare("SELECT id FROM paciente WHERE dni = ?");
            $stmtPaciente->execute([$dni]);
            if ($stmtPaciente->fetch()) {
                $mensaje = 'Este DNI ya está registrado como paciente. Si no podés ingresar, usá la opción de recuperar contraseña.';
                $tipo    = 'error';
            } else {
                // Verificar si ya hay una solicitud pendiente con ese DNI
                $stmtPendiente = $pdo->prepare("SELECT id FROM registro_pendiente WHERE dni = ? AND estado = 'pendiente'");
                $stmtPendiente->execute([$dni]);
                if ($stmtPendiente->fetch()) {
                    $mensaje = 'Ya hay una solicitud pendiente con ese DNI. Esperá a que un recepcionista la apruebe.';
                    $tipo    = 'aviso';
                } else {
                    // Todo OK, insertar solicitud
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare(
                        "INSERT INTO registro_pendiente (nombre, dni, telefono, email, password_hash, id_obra_social)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    $stmt->execute([$nombre, $dni, $telefono, $email, $hash, $id_obra_social ?: null]);
                    $mensaje = '¡Solicitud enviada! Un recepcionista revisará tu registro y te habilitará el acceso pronto.';
                    $tipo    = 'exito';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Registro de Paciente</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 2rem; }
        .card { background: white; padding: 2.5rem; border-radius: 16px; box-shadow: 0 8px 30px rgba(0,0,0,0.08); width: 100%; max-width: 420px; border-top: 6px solid #4E5940; }
        .logo { text-align: center; margin-bottom: 1.5rem; }
        .logo h1 { color: #2C3524; font-size: 1.6rem; }
        .logo p { color: #78846E; font-size: 0.88rem; margin-top: 0.3rem; }
        .form-group { margin-bottom: 1rem; }
        label { display: block; margin-bottom: 0.4rem; color: #616A5A; font-size: 0.88rem; font-weight: bold; }
        input, select { width: 100%; padding: 0.7rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.95rem; color: #2C3524; background: white; }
        input:focus, select:focus { border-color: #4E5940; outline: none; box-shadow: 0 0 6px rgba(78,89,64,0.2); }
        .opcional { color: #aaa; font-weight: normal; font-size: 0.8rem; }
        button { width: 100%; padding: 0.9rem; background: #4E5940; color: white; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; margin-top: 0.5rem; }
        button:hover { background: #3B4430; }
        .alerta { padding: 0.9rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.88rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        .alerta.aviso { background: #EDE0C8; color: #6E5731; border: 1px solid #DFCCAA; }
        .links { text-align: center; margin-top: 1.2rem; font-size: 0.85rem; color: #78846E; }
        .links a { color: #4E5940; text-decoration: none; font-weight: bold; }
        .links a:hover { text-decoration: underline; }
        .divider { border: none; border-top: 1px solid #ECF0F1; margin: 1rem 0; }
    </style>
</head>
<body>
<div class="card">
    <div class="logo">
        <h1>MediTurnos</h1>
        <p>Registro de nuevo paciente</p>
    </div>

    <?php if ($mensaje): ?>
        <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($tipo !== 'exito'): ?>
    <form method="POST">
        <div class="form-group">
            <label>Nombre completo</label>
            <input type="text" name="nombre" placeholder="Ej: María González" required
                   value="<?= htmlspecialchars($_POST['nombre'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>DNI</label>
            <input type="text" name="dni" placeholder="Ej: 35987654" required
                   value="<?= htmlspecialchars($_POST['dni'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Teléfono</label>
            <input type="text" name="telefono" placeholder="Ej: 261-4567890" required
                   value="<?= htmlspecialchars($_POST['telefono'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Email <span class="opcional">(opcional)</span></label>
            <input type="email" name="email" placeholder="tu@email.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Obra Social <span class="opcional">(opcional)</span></label>
            <select name="id_obra_social">
                <option value="">— Sin obra social / Particular —</option>
                <?php foreach ($obras_sociales as $os): ?>
                    <option value="<?= $os['id'] ?>" <?= ($_POST['id_obra_social'] ?? '') == $os['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($os['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <hr class="divider">
        <div class="form-group">
            <label>Contraseña</label>
            <input type="password" name="password" placeholder="Mínimo 6 caracteres" required>
        </div>
        <div class="form-group">
            <label>Confirmar contraseña</label>
            <input type="password" name="confirm" placeholder="Repetí tu contraseña" required>
        </div>
        <button type="submit">Enviar solicitud</button>
    </form>
    <?php endif; ?>

    <div class="links">
        <a href="login.php">← Volver al login</a>
    </div>
</div>
</body>
</html>