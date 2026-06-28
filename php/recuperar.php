<?php
session_start();
require 'db.php';

$mensaje = '';
$tipo    = '';
$pass_nueva = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dni = trim($_POST['dni'] ?? '');

    if (empty($dni)) {
        $mensaje = 'Ingresa tu DNI.';
        $tipo    = 'error';
    } else {
        $stmt = $pdo->prepare("SELECT id_usuario FROM usuario WHERE dni_username = ? AND activo = 1");
        $stmt->execute([$dni]);
        $user = $stmt->fetch();

        if ($user) {
            // Generar contraseña temporal legible
            $letras    = substr(str_shuffle('abcdefghjkmnpqrstuvwxyz'), 0, 3);
            $numeros   = rand(100, 999);
            $especial  = substr(str_shuffle('!@#$%&*'), 0, 1);
            $mayus     = strtoupper(substr(str_shuffle('ABCDEFGHJKMNPQRSTUVWXYZ'), 0, 2));
            $pass_nueva = $mayus . $letras . $numeros . $especial;

            // Guardar hasheada en la BD
            $hash = password_hash($pass_nueva, PASSWORD_BCRYPT);
            $pdo->prepare("UPDATE usuario SET password_hash = ? WHERE id_usuario = ?")
                ->execute([$hash, $user['id_usuario']]);

            $mensaje = 'Contraseña temporal generada correctamente.';
            $tipo    = 'exito';
        } else {
            $mensaje = 'No se encontró ningún usuario con ese DNI.';
            $tipo    = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Recuperar Contraseña</title>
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
            min-height: 420px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 16px 50px rgba(0,0,0,0.15);
        }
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
        .panel-izq::before {
            content: '';
            position: absolute;
            width: 260px; height: 260px;
            background: rgba(255,255,255,0.07);
            border-radius: 40px;
            transform: rotate(45deg);
            top: -60px; left: -80px;
        }
        .panel-izq::after {
            content: '';
            position: absolute;
            width: 220px; height: 220px;
            background: rgba(255,255,255,0.05);
            border-radius: 40px;
            transform: rotate(45deg);
            bottom: -60px; right: -80px;
        }
        .forma-mid {
            position: absolute;
            width: 180px; height: 180px;
            background: rgba(255,255,255,0.06);
            border-radius: 30px;
            transform: rotate(45deg);
            top: 50%; left: 30%;
            margin-top: -90px;
        }
        .panel-izq .titulo-izq { position: relative; z-index: 1; color: white; }
        .panel-izq .titulo-izq h1 { font-size: 1.8rem; font-weight: bold; margin-bottom: 0.5rem; }
        .panel-izq .titulo-izq p { font-size: 0.85rem; color: #C4D2BB; line-height: 1.5; }
        .panel-izq .tag { position: relative; z-index: 1; background: rgba(255,255,255,0.15); color: white; padding: 0.4rem 1rem; border-radius: 20px; font-size: 0.8rem; margin-bottom: 1.2rem; display: inline-block; }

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
            width: 64px; height: 64px;
            background: #4E5940;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 0.8rem;
        }
        .avatar svg { width: 32px; height: 32px; fill: white; }
        .panel-der h2 { color: #2C3524; font-size: 1.3rem; margin-bottom: 0.3rem; font-weight: bold; letter-spacing: 1px; }
        .panel-der .subtitulo { color: #78846E; font-size: 0.82rem; margin-bottom: 1.8rem; text-align: center; }

        .campo {
            width: 100%;
            display: flex;
            align-items: center;
            border-bottom: 2px solid #DCE1E5;
            margin-bottom: 1.4rem;
            padding-bottom: 0.4rem;
            transition: border-color 0.2s;
        }
        .campo:focus-within { border-bottom-color: #4E5940; }
        .campo svg { width: 18px; height: 18px; fill: #78846E; margin-right: 0.7rem; flex-shrink: 0; }
        .campo input { border: none; outline: none; width: 100%; font-size: 0.95rem; color: #2C3524; background: transparent; padding: 0.3rem 0; }
        .campo input::placeholder { color: #B0BAA8; }

        .btn-enviar {
            background: #4E5940;
            color: white;
            border: none;
            padding: 0.65rem 2rem;
            border-radius: 25px;
            font-size: 0.9rem;
            font-weight: bold;
            cursor: pointer;
            width: 100%;
            transition: background 0.2s;
        }
        .btn-enviar:hover { background: #2C3524; }

        .alerta { width: 100%; padding: 0.7rem 1rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.85rem; text-align: center; }
        .alerta.error  { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        .alerta.exito  { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }

        .pass-box {
            width: 100%;
            background: #F5F7F3;
            border: 2px dashed #C4D2BB;
            border-radius: 10px;
            padding: 1rem;
            text-align: center;
            margin-bottom: 1.2rem;
        }
        .pass-box p { font-size: 0.8rem; color: #78846E; margin-bottom: 0.4rem; }
        .pass-box .pass-valor {
            font-size: 1.4rem;
            font-weight: bold;
            color: #2C3524;
            letter-spacing: 3px;
        }
        .pass-box .aviso {
            font-size: 0.75rem;
            color: #9E8A72;
            margin-top: 0.5rem;
        }

        .links { margin-top: 1.2rem; text-align: center; font-size: 0.82rem; }
        .links a { color: #78846E; text-decoration: none; }
        .links a:hover { color: #2C3524; }
    </style>
</head>
<body>
<div class="login-wrapper">

    <div class="panel-izq">
        <div class="forma-mid"></div>
        <span class="tag">Recuperar acceso</span>
        <div class="titulo-izq">
            <h1>MediTurnos</h1>
            <p>Ingresa tu DNI y te generamos una contraseña temporal.</p>
            <p style="margin-top:1rem; font-size:0.75rem; color:#A8B8A0;">Universidad Champagnat<br>Base de Datos II — 2026</p>
        </div>
    </div>

    <div class="panel-der">
        <div class="avatar">
            <svg viewBox="0 0 24 24"><path d="M18 8h-1V6A5 5 0 0 0 7 6v2H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10a2 2 0 0 0-2-2zm-6 9a2 2 0 1 1 0-4 2 2 0 0 1 0 4zm3.1-9H8.9V6a3.1 3.1 0 0 1 6.2 0v2z"/></svg>
        </div>
        <h2>RECUPERAR CONTRASEÑA</h2>
        <p class="subtitulo">Ingresa tu DNI para obtener una contraseña temporal</p>

        <?php if ($mensaje && $tipo === 'error'): ?>
            <div class="alerta error"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <?php if ($tipo === 'exito'): ?>
            <div class="alerta exito"><?= htmlspecialchars($mensaje) ?></div>
            <div class="pass-box">
                <p>Tu contraseña temporal es:</p>
                <div class="pass-valor"><?= htmlspecialchars($pass_nueva) ?></div>
                <div class="aviso">Usala para ingresar y cambiala desde tu perfil.</div>
            </div>
            <a href="login.php" style="display:block;width:100%;text-align:center;background:#4E5940;color:white;padding:0.65rem;border-radius:25px;font-weight:bold;text-decoration:none;font-size:0.9rem;">
                Ir al Login
            </a>
        <?php else: ?>
            <form method="POST" style="width:100%">
                <div class="campo">
                    <svg viewBox="0 0 24 24"><path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                    <input type="text" name="dni" placeholder="Tu DNI" required
                           value="<?= htmlspecialchars($_POST['dni'] ?? '') ?>">
                </div>
                <button type="submit" class="btn-enviar">GENERAR CONTRASEÑA TEMPORAL</button>
            </form>
        <?php endif; ?>

        <div class="links">
            <a href="login.php">← Volver al login</a>
        </div>
    </div>

</div>
</body>
</html>