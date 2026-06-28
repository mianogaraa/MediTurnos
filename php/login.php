<?php
session_start();
require 'db.php';

if (isset($_SESSION['usuario_id'])) {
    header("Location: dashboard.php");
    exit;
}

$error = '';
$rol   = $_GET['rol'] ?? 'admin';

$colores = [
    'admin'         => ['color' => '#2C3524', 'icono' => '🏥',  'label' => 'Administrador'],
    'recepcionista' => ['color' => '#4E5940', 'icono' => '📋',  'label' => 'Recepcionista'],
    'medico'        => ['color' => '#616A5A', 'icono' => '👨‍⚕️', 'label' => 'Medico'],
    'paciente'      => ['color' => '#78846E', 'icono' => '👤',  'label' => 'Paciente'],
];
$config = $colores[$rol] ?? $colores['admin'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dni  = trim($_POST['dni_username'] ?? '');
    $pass = trim($_POST['password']     ?? '');

    if (empty($dni) || empty($pass)) {
        $error = 'Completa todos los campos.';
    } else {
        $stmt = $pdo->prepare(
            "SELECT u.id_usuario, u.password_hash, u.activo, r.nombre AS rol
             FROM usuario u
             JOIN rol r ON u.id_rol = r.id_rol
             WHERE u.dni_username = :dni LIMIT 1"
        );
        $stmt->execute([':dni' => $dni]);
        $user = $stmt->fetch();

        if ($user && $user['activo'] == 1 && password_verify($pass, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['usuario_id']    = $user['id_usuario'];
            $_SESSION['usuario_rol']   = strtolower($user['rol']);
            $_SESSION['ultimo_acceso'] = time();

            switch ($_SESSION['usuario_rol']) {
                case 'administrador':
                    header("Location: dashboard.php");
                    break;
                case 'recepcionista':
                    header("Location: agenda.php");
                    break;
                case 'medico':
                    header("Location: agenda.php");
                    break;
                case 'paciente':
                    header("Location: paciente_portal.php");
                    break;
                default:
                    header("Location: dashboard.php");
            }
            exit;
        } else {
            $error = 'DNI o contrasena incorrectos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Login</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: Arial, sans-serif;
            background: #ECEFF1;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .login-wrapper {
            display: flex;
            width: 780px;
            min-height: 480px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 16px 50px rgba(0,0,0,0.15);
        }

        /* Panel izquierdo decorativo */
        .panel-izq {
            background: #4E5940;
            width: 300px;
            flex-shrink: 0;
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            padding: 2.5rem;
            overflow: hidden;
        }
        /* Formas geométricas decorativas */
        .panel-izq::before {
            content: '';
            position: absolute;
            width: 260px;
            height: 260px;
            background: rgba(255,255,255,0.07);
            border-radius: 40px;
            transform: rotate(45deg);
            top: -60px;
            left: -80px;
        }
        .panel-izq::after {
            content: '';
            position: absolute;
            width: 220px;
            height: 220px;
            background: rgba(255,255,255,0.05);
            border-radius: 40px;
            transform: rotate(45deg);
            bottom: -60px;
            right: -80px;
        }
        .forma-mid {
            position: absolute;
            width: 180px;
            height: 180px;
            background: rgba(255,255,255,0.06);
            border-radius: 30px;
            transform: rotate(45deg);
            top: 50%;
            left: 30%;
            margin-top: -90px;
        }
        .panel-izq .titulo-izq {
            position: relative;
            z-index: 1;
            color: white;
        }
        .panel-izq .titulo-izq h1 {
            font-size: 1.8rem;
            font-weight: bold;
            margin-bottom: 0.5rem;
        }
        .panel-izq .titulo-izq p {
            font-size: 0.85rem;
            color: #C4D2BB;
            line-height: 1.5;
        }
        .panel-izq .tag-bienvenida {
            position: relative;
            z-index: 1;
            background: rgba(255,255,255,0.15);
            color: white;
            padding: 0.4rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            margin-bottom: 1.2rem;
            display: inline-block;
        }

        /* Panel derecho con formulario */
        .panel-der {
            background: white;
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 3rem 2.5rem;
        }
        .avatar {
            width: 64px;
            height: 64px;
            background: #4E5940;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 0.8rem;
        }
        .avatar svg {
            width: 32px;
            height: 32px;
            fill: white;
        }
        .panel-der h2 {
            color: #2C3524;
            font-size: 1.4rem;
            margin-bottom: 0.3rem;
            font-weight: bold;
            letter-spacing: 1px;
        }
        .panel-der .subtitulo {
            color: #78846E;
            font-size: 0.82rem;
            margin-bottom: 1.8rem;
        }

        .campo {
            width: 100%;
            display: flex;
            align-items: center;
            border-bottom: 2px solid #DCE1E5;
            margin-bottom: 1.4rem;
            padding-bottom: 0.4rem;
            transition: border-color 0.2s;
        }
        .campo:focus-within {
            border-bottom-color: #4E5940;
        }
        .campo svg {
            width: 18px;
            height: 18px;
            fill: #78846E;
            margin-right: 0.7rem;
            flex-shrink: 0;
        }
        .campo input {
            border: none;
            outline: none;
            width: 100%;
            font-size: 0.95rem;
            color: #2C3524;
            background: transparent;
            padding: 0.3rem 0;
        }
        .campo input::placeholder { color: #B0BAA8; }

        .error {
            background: #EADBD9;
            color: #7A4E48;
            padding: 0.6rem 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.85rem;
            border: 1px solid #DCBEBA;
            width: 100%;
            text-align: center;
        }

        .fila-acciones {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            margin-top: 0.5rem;
        }
        .btn-ingresar {
            background: #4E5940;
            color: white;
            border: none;
            padding: 0.65rem 2rem;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: bold;
            cursor: pointer;
            letter-spacing: 0.5px;
            transition: background 0.2s;
        }
        .btn-ingresar:hover { background: #2C3524; }

        .links {
            margin-top: 1.8rem;
            text-align: center;
            font-size: 0.82rem;
        }
        .links a {
            color: #78846E;
            text-decoration: none;
            display: block;
            margin-top: 0.4rem;
        }
        .links a:hover { color: #2C3524; }
        .links a strong { color: #4E5940; }
    </style>
</head>
<body>

<div class="login-wrapper">

    <!-- Panel izquierdo -->
    <div class="panel-izq">
        <div class="forma-mid"></div>
        <span class="tag-bienvenida">Bienvenido/a</span>
        <div class="titulo-izq">
            <h1>MediTurnos</h1>
            <p>Sistema de Gestion<br>de Agenda Medica</p>
            <p style="margin-top:1rem; font-size:0.75rem; color:#A8B8A0;">Universidad Champagnat<br>Base de Datos II — 2026</p>
        </div>
    </div>

    <!-- Panel derecho -->
    <div class="panel-der">
        <div class="avatar">
            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/>
            </svg>
        </div>
        <h2>INGRESAR</h2>
        <p class="subtitulo">Ingresa con tu DNI y contrasena</p>

        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if (isset($_GET['motivo']) && $_GET['motivo'] === 'timeout'): ?>
            <div class="error">Tu sesion expiro por inactividad. Ingresa de nuevo.</div>
        <?php endif; ?>

        <form method="POST" style="width:100%">
            <div class="campo">
                <!-- Ícono persona -->
                <svg viewBox="0 0 24 24"><path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                <input type="text" name="dni_username" placeholder="DNI (usuario)" required
                       value="<?= htmlspecialchars($_POST['dni_username'] ?? '') ?>">
            </div>
            <div class="campo">
                <!-- Ícono candado -->
                <svg viewBox="0 0 24 24"><path d="M18 8h-1V6A5 5 0 0 0 7 6v2H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10a2 2 0 0 0-2-2zm-6 9a2 2 0 1 1 0-4 2 2 0 0 1 0 4zm3.1-9H8.9V6a3.1 3.1 0 0 1 6.2 0v2z"/></svg>
                <input type="password" name="password" placeholder="Contrasena" required>
            </div>
            <div class="fila-acciones">
                <button type="submit" class="btn-ingresar">INGRESAR</button>
            </div>
        </form>

        <div class="links">
            <a href="index.php">← Volver al inicio</a>
            <a href="recuperar.php" style="display:block;text-align:center;margin-top:0.8rem;color:#78846E;font-size:0.85rem;text-decoration:none;">¿Olvidaste tu contraseña? <strong>Recuperala aqui</strong></a>
            <a href="registro.php" style="display:block;text-align:center;margin-top:0.4rem;color:#4E5940;font-size:0.85rem;text-decoration:none;">¿Sos paciente nuevo? <strong>Registrate aqui</strong></a>
        </div>
    </div>

</div>

</body>
</html>