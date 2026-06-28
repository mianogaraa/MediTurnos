<?php
session_start();
require 'db.php';
require 'auth.php';
verificarRol('administrador');

$TIMEOUT = 30 * 60;
if (time() - $_SESSION['ultimo_acceso'] > $TIMEOUT) {
    session_destroy();
    header("Location: login.php?motivo=timeout");
    exit;
}
$_SESSION['ultimo_acceso'] = time();

$mensaje = '';
$tipo    = '';

$especialidades = $pdo->query("SELECT id, nombre FROM especialidad ORDER BY nombre")->fetchAll();
$consultorios   = $pdo->query("SELECT id, numero, piso FROM consultorio ORDER BY numero")->fetchAll();

$dias_nombres = [0=>'Lunes', 1=>'Martes', 2=>'Miércoles', 3=>'Jueves', 4=>'Viernes', 5=>'Sábado'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre      = trim($_POST['nombre']      ?? '');
    $apellido    = trim($_POST['apellido']    ?? '');
    $dni         = trim($_POST['dni']         ?? '');
    $telefono    = trim($_POST['telefono']    ?? '');
    $email       = trim($_POST['email']       ?? '');
    $matricula   = trim($_POST['matricula']   ?? '');
    $id_cons     = (int)($_POST['id_consultorio'] ?? 0);
    $especialidad_ids = $_POST['especialidades'] ?? [];
    $password    = trim($_POST['password']    ?? '');

    // Horarios por día: horario_dia[0][desde], horario_dia[0][hasta], etc.
    $horarios_dia = $_POST['horario_dia'] ?? [];
    // Solo los días que tienen checkbox marcado Y tienen horas
    $dias_con_horario = [];
    foreach ($horarios_dia as $dia => $horas) {
        $desde = trim($horas['desde'] ?? '');
        $hasta = trim($horas['hasta'] ?? '');
        if (!empty($desde) && !empty($hasta)) {
            $dias_con_horario[$dia] = ['desde' => $desde, 'hasta' => $hasta];
        }
    }

    if (empty($nombre) || empty($apellido) || empty($dni) || empty($matricula) || empty($password) || empty($especialidad_ids) || empty($dias_con_horario)) {
        $mensaje = 'Completa todos los campos obligatorios, incluyendo al menos un día con horario.';
        $tipo    = 'error';
    } else {
        // Verificar consultorio ocupado
        $consultorio_libre = true;
        if ($id_cons) {
            $dias_ids = array_keys($dias_con_horario);
            $placeholders = implode(',', array_fill(0, count($dias_ids), '?'));
            $params = array_merge([$id_cons], array_map('intval', $dias_ids));
            $stmtCheck = $pdo->prepare(
                "SELECT m.nombre FROM horario_medico hm
                 JOIN medicos m ON m.id = hm.id_medico
                 WHERE m.id_consultorio = ?
                 AND hm.dia_semana IN ($placeholders)
                 LIMIT 1"
            );
            $stmtCheck->execute($params);
            $ocupado = $stmtCheck->fetch();
            if ($ocupado) {
                $mensaje = 'El consultorio ya está asignado a ' . htmlspecialchars($ocupado['nombre']) . ' en uno de los días elegidos.';
                $tipo    = 'error';
                $consultorio_libre = false;
            }
        }

        if ($consultorio_libre) {
            try {
                $pdo->beginTransaction();

                $nombre_completo = $nombre . ' ' . $apellido;
                $stmt = $pdo->prepare("INSERT INTO medicos (nombre, telefono, email, matricula, id_consultorio) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$nombre_completo, $telefono, $email, $matricula, $id_cons ?: null]);
                $id_medico = $pdo->lastInsertId();

                foreach ($especialidad_ids as $id_esp) {
                    $pdo->prepare("INSERT INTO `médico_especialidad` (id_medico, id_especialidad) VALUES (?, ?)")
                        ->execute([$id_medico, (int)$id_esp]);
                }

                foreach ($dias_con_horario as $dia => $horas) {
                    $pdo->prepare("INSERT INTO horario_medico (id_medico, dia_semana, hora_inicio, hora_fin) VALUES (?, ?, ?, ?)")
                        ->execute([$id_medico, (int)$dia, $horas['desde'], $horas['hasta']]);
                }

                $hash   = password_hash($password, PASSWORD_BCRYPT);
                $id_rol = $pdo->query("SELECT id_rol FROM rol WHERE LOWER(nombre) = 'medico' LIMIT 1")->fetchColumn();
                $pdo->prepare("INSERT INTO usuario (dni_username, password_hash, id_rol, matricula_medico, id_medico, activo) VALUES (?, ?, ?, ?, ?, 1)")
                    ->execute([$dni, $hash, $id_rol, $matricula, $id_medico]);

                $pdo->commit();
                $mensaje = "Médico $nombre_completo dado de alta correctamente.";
                $tipo    = 'exito';

            } catch (Exception $e) {
                $pdo->rollBack();
                $mensaje = 'Error al guardar: ' . $e->getMessage();
                $tipo    = 'error';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Alta Médico</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; max-width: 860px; margin: 0 auto; }
        h2 { color: #2C3524; margin-bottom: 0.4rem; font-size: 1.5rem; }
        .subtitulo { color: #78846E; font-size: 0.9rem; margin-bottom: 1.8rem; }
        .card { background: white; border-radius: 14px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); padding: 1.8rem 2rem; margin-bottom: 1.5rem; }
        .card h3 { color: #4E5940; font-size: 0.95rem; margin-bottom: 1.2rem; border-bottom: 2px solid #ECEFF1; padding-bottom: 0.6rem; display: flex; align-items: center; gap: 0.5rem; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .campo { display: flex; flex-direction: column; gap: 0.3rem; }
        .campo label { font-size: 0.82rem; color: #616A5A; font-weight: bold; }
        .campo input, .campo select { padding: 0.6rem 0.9rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.9rem; color: #2C3524; background: white; }
        .campo input:focus, .campo select:focus { border-color: #4E5940; outline: none; box-shadow: 0 0 0 3px rgba(78,89,64,0.1); }
        .esp-grid { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .esp-item input[type=checkbox] { display: none; }
        .esp-item label { display: block; padding: 0.4rem 1rem; border: 2px solid #C4D2BB; border-radius: 20px; font-size: 0.82rem; color: #616A5A; cursor: pointer; transition: all 0.15s; }
        .esp-item input:checked + label { background: #5C6B4E; border-color: #5C6B4E; color: white; }
        .esp-item label:hover { border-color: #5C6B4E; color: #5C6B4E; }

        /* Horarios por día */
        .horarios-tabla { width: 100%; border-collapse: collapse; }
        .horarios-tabla th { background: #F0F4EE; color: #4E5940; padding: 0.6rem 1rem; text-align: left; font-size: 0.82rem; font-weight: bold; border-bottom: 2px solid #C4D2BB; }
        .horarios-tabla td { padding: 0.5rem 1rem; border-bottom: 1px solid #ECF0F1; vertical-align: middle; }
        .horarios-tabla tr:last-child td { border-bottom: none; }
        .horarios-tabla input[type=checkbox] { display: none; }
        .dia-toggle label { display: inline-block; padding: 0.4rem 1rem; border: 2px solid #C4D2BB; border-radius: 20px; font-size: 0.85rem; color: #616A5A; cursor: pointer; transition: all 0.15s; }
        .dia-toggle input:checked + label { background: #4E5940; border-color: #4E5940; color: white; font-weight: bold; }
        .horarios-tabla input[type=time] { padding: 0.4rem 0.7rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.88rem; color: #2C3524; background: white; }
        .horarios-tabla input[type=time]:focus { border-color: #4E5940; outline: none; }
        .hora-row { display: flex; gap: 0.5rem; align-items: center; }
        .hora-row span { font-size: 0.8rem; color: #78846E; }
        .dia-deshabilitado input[type=time] { opacity: 0.3; pointer-events: none; }

        .btn-guardar { background: #4E5940; color: white; border: none; padding: 0.75rem 2.5rem; border-radius: 25px; font-size: 0.95rem; font-weight: bold; cursor: pointer; transition: background 0.2s; display: inline-flex; align-items: center; gap: 0.5rem; }
        .btn-guardar:hover { background: #2C3524; }
        .alerta { padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        .obligatorio { color: #9E5A4A; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Alta de Médico</h2>
        <p class="subtitulo">Completá los datos para registrar un nuevo médico en el sistema.</p>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= $mensaje ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="card">
                <h3><i class="fa-solid fa-user-doctor"></i> Datos del Médico</h3>
                <div class="grid-2">
                    <div class="campo">
                        <label>Nombre <span class="obligatorio">*</span></label>
                        <input type="text" name="nombre" placeholder="Ej: Martin" required value="<?= htmlspecialchars($_POST['nombre'] ?? '') ?>">
                    </div>
                    <div class="campo">
                        <label>Apellido <span class="obligatorio">*</span></label>
                        <input type="text" name="apellido" placeholder="Ej: Rodriguez" required value="<?= htmlspecialchars($_POST['apellido'] ?? '') ?>">
                    </div>
                    <div class="campo">
                        <label>Telefono</label>
                        <input type="text" name="telefono" placeholder="Ej: 2615001234" value="<?= htmlspecialchars($_POST['telefono'] ?? '') ?>">
                    </div>
                    <div class="campo">
                        <label>Email</label>
                        <input type="email" name="email" placeholder="Ej: medico@hospital.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>
                    <div class="campo">
                        <label>Matricula <span class="obligatorio">*</span></label>
                        <input type="text" name="matricula" placeholder="Ej: MP12345" required value="<?= htmlspecialchars($_POST['matricula'] ?? '') ?>">
                    </div>
                    <div class="campo">
                        <label>Consultorio</label>
                        <select name="id_consultorio">
                            <option value="">— Sin asignar —</option>
                            <?php foreach ($consultorios as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= ($_POST['id_consultorio'] ?? '') == $c['id'] ? 'selected' : '' ?>>
                                    C<?= $c['numero'] ?> - Piso <?= $c['piso'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="card">
                <h3><i class="fa-solid fa-stethoscope"></i> Especialidades <span class="obligatorio">*</span></h3>
                <div class="esp-grid">
                    <?php foreach ($especialidades as $e): ?>
                    <div class="esp-item">
                        <input type="checkbox" name="especialidades[]" id="esp_<?= $e['id'] ?>" value="<?= $e['id'] ?>"
                               <?= in_array($e['id'], $_POST['especialidades'] ?? []) ? 'checked' : '' ?>>
                        <label for="esp_<?= $e['id'] ?>"><?= htmlspecialchars($e['nombre']) ?></label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card">
                <h3><i class="fa-solid fa-clock"></i> Horarios de Atención <span class="obligatorio">*</span></h3>
                <p style="font-size:0.82rem;color:#78846E;margin-bottom:1rem;">Activá cada día y configurá su horario independientemente.</p>
                <table class="horarios-tabla">
                    <thead>
                        <tr>
                            <th>Día</th>
                            <th>Hora inicio</th>
                            <th>Hora fin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dias_nombres as $i => $nombre_dia):
                            $postDesde = $_POST['horario_dia'][$i]['desde'] ?? '';
                            $postHasta = $_POST['horario_dia'][$i]['hasta'] ?? '';
                            $marcado   = !empty($postDesde);
                        ?>
                        <tr id="fila_dia_<?= $i ?>" class="<?= $marcado ? '' : 'dia-deshabilitado' ?>">
                            <td class="dia-toggle">
                                <input type="checkbox" id="activo_<?= $i ?>" onchange="toggleDia(<?= $i ?>)" <?= $marcado ? 'checked' : '' ?>>
                                <label for="activo_<?= $i ?>"><?= $nombre_dia ?></label>
                            </td>
                            <td>
                                <input type="time" name="horario_dia[<?= $i ?>][desde]"
                                       id="desde_<?= $i ?>"
                                       value="<?= htmlspecialchars($postDesde ?: '08:00') ?>">
                            </td>
                            <td>
                                <input type="time" name="horario_dia[<?= $i ?>][hasta]"
                                       id="hasta_<?= $i ?>"
                                       value="<?= htmlspecialchars($postHasta ?: '13:00') ?>">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p style="font-size:0.78rem;color:#aaa;margin-top:0.8rem;">Los días sin activar no se guardan.</p>
            </div>

            <div class="card">
                <h3><i class="fa-solid fa-key"></i> Acceso al Sistema</h3>
                <div class="grid-2">
                    <div class="campo">
                        <label>DNI (usuario para login) <span class="obligatorio">*</span></label>
                        <input type="text" name="dni" placeholder="Ej: 30123456" required value="<?= htmlspecialchars($_POST['dni'] ?? '') ?>">
                    </div>
                    <div class="campo">
                        <label>Contraseña inicial <span class="obligatorio">*</span></label>
                        <input type="text" name="password" placeholder="Ej: Medico2026" required value="<?= htmlspecialchars($_POST['password'] ?? '') ?>">
                    </div>
                </div>
            </div>

            <button type="submit" class="btn-guardar">
                <i class="fa-solid fa-floppy-disk"></i> Guardar Médico
            </button>
            <a href="medicos.php" style="margin-left:1rem;color:#78846E;font-size:0.9rem;text-decoration:none;">← Volver a Médicos</a>
        </form>
    </div>

    <script>
    function toggleDia(i) {
        const fila = document.getElementById('fila_dia_' + i);
        const activo = document.getElementById('activo_' + i).checked;
        if (activo) {
            fila.classList.remove('dia-deshabilitado');
        } else {
            fila.classList.add('dia-deshabilitado');
            document.getElementById('desde_' + i).value = '';
            document.getElementById('hasta_' + i).value = '';
        }
    }
    </script>
</body>
</html>