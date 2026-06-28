<?php
session_start();
require 'db.php';
require 'auth.php';
verificarRol('administrador', 'recepcionista');

$TIMEOUT = 30 * 60;
if (time() - $_SESSION['ultimo_acceso'] > $TIMEOUT) {
    session_destroy();
    header("Location: login.php?motivo=timeout");
    exit;
}
$_SESSION['ultimo_acceso'] = time();

$mensaje = '';
$tipo    = '';
$turno   = null;
$turnos_encontrados = [];

// Buscar turnos por DNI o nombre + fecha
if (isset($_GET['dni']) && isset($_GET['fecha']) && $_GET['dni'] !== '' && $_GET['fecha'] !== '') {
    $busqueda     = trim($_GET['dni']);
    $fecha_buscar = trim($_GET['fecha']);

    $stmt = $pdo->prepare(
        "SELECT t.*, p.nombre AS paciente, p.dni AS dni_paciente, m.nombre AS medico
         FROM turno t
         JOIN paciente p ON t.id_paciente = p.id
         JOIN medicos m  ON t.id_medico   = m.id
         WHERE (p.dni = :dni OR p.nombre LIKE :nombre) AND t.fecha = :fecha
         ORDER BY t.hora ASC"
    );
    $stmt->execute([
        ':dni'    => $busqueda,
        ':nombre' => '%' . $busqueda . '%',
        ':fecha'  => $fecha_buscar
    ]);
    $turnos_encontrados = $stmt->fetchAll();
}

// Cargar turno específico para modificar
if (isset($_GET['id_turno'])) {
    $id = (int)$_GET['id_turno'];
    $stmt = $pdo->prepare(
        "SELECT t.*, p.nombre AS paciente, p.dni AS dni_paciente, m.nombre AS medico
         FROM turno t
         JOIN paciente p ON t.id_paciente = p.id
         JOIN medicos m  ON t.id_medico   = m.id
         WHERE t.id = :id"
    );
    $stmt->execute([':id' => $id]);
    $turno = $stmt->fetch();
}

// Procesar formulario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_turno = (int)($_POST['id_turno'] ?? 0);
    $accion   = $_POST['accion'] ?? '';

    try {
        if ($accion === 'cancelar') {
            $stmt = $pdo->prepare("CALL CancelarTurno(:id)");
            $stmt->execute([':id' => $id_turno]);
            $mensaje = 'Turno cancelado correctamente mediante SP.';
            $tipo    = 'exito';

        } elseif ($accion === 'confirmar') {
            $stmt = $pdo->prepare("UPDATE turno SET estado = 'confirmado' WHERE id = :id");
            $stmt->execute([':id' => $id_turno]);
            $mensaje = 'Turno confirmado correctamente.';
            $tipo    = 'exito';

        } elseif ($accion === 'reprogramar') {
            $nueva_fecha = trim($_POST['nueva_fecha'] ?? '');
            $nueva_hora  = trim($_POST['nueva_hora']  ?? '');
            if (!$nueva_fecha || !$nueva_hora) {
                $mensaje = 'Ingresa la nueva fecha y hora.';
                $tipo    = 'error';
            } else {
                $pdo->beginTransaction();

                $stmtOld = $pdo->prepare("CALL CancelarTurno(:id)");
                $stmtOld->execute([':id' => $id_turno]);

                $stmtDatos = $pdo->prepare(
                    "SELECT id_paciente, id_medico, id_consultorio FROM turno WHERE id = :id"
                );
                $stmtDatos->execute([':id' => $id_turno]);
                $datos = $stmtDatos->fetch();

                $stmtNew = $pdo->prepare(
                    "INSERT INTO turno (fecha, hora, id_paciente, id_medico, id_consultorio, estado)
                     VALUES (:fecha, :hora, :id_paciente, :id_medico, :id_consultorio, 'pendiente')"
                );
                $stmtNew->execute([
                    ':fecha'          => $nueva_fecha,
                    ':hora'           => $nueva_hora . ':00',
                    ':id_paciente'    => $datos['id_paciente'],
                    ':id_medico'      => $datos['id_medico'],
                    ':id_consultorio' => $datos['id_consultorio'],
                ]);

                $pdo->commit();
                $id_turno = $pdo->lastInsertId();
                $mensaje  = 'Turno reprogramado correctamente.';
                $tipo     = 'exito';
            }
        }

        // Recargar turno
        $stmt = $pdo->prepare(
            "SELECT t.*, p.nombre AS paciente, p.dni AS dni_paciente, m.nombre AS medico
             FROM turno t
             JOIN paciente p ON t.id_paciente = p.id
             JOIN medicos m  ON t.id_medico   = m.id
             WHERE t.id = :id"
        );
        $stmt->execute([':id' => $id_turno]);
        $turno = $stmt->fetch();

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = $e->getMessage();
        if (str_contains($msg, 'fuera del horario')) {
            $mensaje = 'El horario seleccionado esta fuera del horario de atencion del medico.';
        } elseif (str_contains($msg, 'ausencia')) {
            $mensaje = 'El medico tiene una ausencia registrada en esa fecha.';
        } elseif (str_contains($msg, 'ya tiene un turno')) {
            $mensaje = 'El medico ya tiene un turno asignado en ese horario.';
        } elseif (str_contains($msg, 'Duplicate')) {
            $mensaje = 'Ya existe un turno para ese medico en esa fecha y hora.';
        } else {
            $mensaje = 'Error: ' . $msg;
        }
        $tipo = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Modificar Turno</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; max-width: 700px; margin: 0 auto; }
        h2 { color: #2C3524; margin-bottom: 1.5rem; }
        .card { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); margin-bottom: 1.5rem; }
        .buscar { background: white; padding: 1.2rem 1.5rem; border-radius: 12px; display: flex; gap: 1rem; align-items: flex-end; margin-bottom: 1.5rem; flex-wrap: wrap; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
        .buscar > div { display: flex; flex-direction: column; flex: 1; min-width: 140px; }
        .buscar label { font-size: 0.85rem; color: #616A5A; font-weight: bold; margin-bottom: 0.3rem; }
        .buscar input { padding: 0.6rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; color: #2C3524; font-size: 0.9rem; }
        .buscar input:focus { border-color: #4E5940; outline: none; }
        .buscar button { background: #4E5940; color: white; border: none; padding: 0.65rem 1.5rem; border-radius: 8px; cursor: pointer; font-weight: bold; font-size: 0.9rem; align-self: flex-end; }
        .buscar button:hover { background: #2C3524; }
        .lista-turnos { display: flex; flex-direction: column; gap: 0.6rem; }
        .turno-row { display: flex; justify-content: space-between; align-items: center; background: #F5F7F8; border: 1px solid #DCE1E5; border-radius: 8px; padding: 0.7rem 1rem; }
        .turno-row .info-row { font-size: 0.9rem; color: #2C3524; }
        .turno-row .info-row strong { color: #4E5940; }
        .btn-seleccionar { background: #4E5940; color: white; border: none; padding: 0.35rem 0.9rem; border-radius: 6px; cursor: pointer; font-size: 0.82rem; font-weight: bold; text-decoration: none; display: inline-block; }
        .btn-seleccionar:hover { background: #2C3524; }
        .info { display: grid; grid-template-columns: 1fr 1fr; gap: 0.8rem; margin-bottom: 1.5rem; }
        .info-item label { font-size: 0.8rem; color: #78846E; display: block; }
        .info-item span { font-size: 0.95rem; font-weight: bold; color: #2C3524; }
        .badge { padding: 0.25rem 0.7rem; border-radius: 20px; font-size: 0.8rem; font-weight: bold; }
        .badge.pendiente  { background: #EDE0C8; color: #6E5731; }
        .badge.confirmado { background: #D6E0CE; color: #3B4733; }
        .badge.realizado  { background: #E1E4E6; color: #5C646B; }
        .badge.cancelado  { background: #EADBD9; color: #7A4E48; }
        .acciones { display: flex; gap: 1rem; flex-wrap: wrap; }
        .btn { padding: 0.7rem 1.5rem; border: none; border-radius: 8px; cursor: pointer; font-size: 0.9rem; font-weight: bold; }
        .btn-confirmar { background: #5C6B4E; color: white; }
        .btn-confirmar:hover { background: #4E5940; }
        .btn-cancelar { background: #A66E65; color: white; }
        .btn-cancelar:hover { background: #8B5E56; }
        .reprogramar { margin-top: 1.5rem; border-top: 1px solid #DCE1E5; padding-top: 1.5rem; }
        .reprogramar h3 { color: #2C3524; margin-bottom: 1rem; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; margin-bottom: 0.4rem; color: #616A5A; font-size: 0.9rem; font-weight: bold; }
        input[type="date"], input[type="time"] { width: 100%; padding: 0.7rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; color: #2C3524; font-size: 0.95rem; }
        .btn-reprogramar { background: #4E5940; color: white; width: 100%; padding: 0.9rem; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; font-weight: bold; }
        .btn-reprogramar:hover { background: #3B4430; }
        .alerta { padding: 0.9rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        .aviso-reprog { font-size: 0.83rem; color: #78846E; font-style: italic; margin-top: 0.4rem; }
        .sin-resultados { color: #78846E; font-style: italic; font-size: 0.9rem; padding: 0.5rem 0; }
        .volver { display: inline-block; margin-top: 1rem; color: #4E5940; text-decoration: none; font-size: 0.9rem; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Modificar Turno</h2>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <!-- BUSCAR POR DNI O NOMBRE + FECHA -->
        <form method="GET" class="buscar">
            <div>
                <label>DNI o nombre del paciente</label>
                <input type="text" name="dni" placeholder="Ej: 35987654 o Maria Lopez"
                       value="<?= htmlspecialchars($_GET['dni'] ?? '') ?>">
            </div>
            <div>
                <label>Fecha del turno</label>
                <input type="date" name="fecha"
                       value="<?= htmlspecialchars($_GET['fecha'] ?? date('Y-m-d')) ?>">
            </div>
            <button type="submit">Buscar</button>
        </form>

        <!-- LISTA DE TURNOS ENCONTRADOS -->
        <?php if (isset($_GET['dni']) && $_GET['dni'] !== ''): ?>
            <?php if (empty($turnos_encontrados)): ?>
                <p class="sin-resultados">No se encontraron turnos para esa busqueda y fecha.</p>
            <?php else: ?>
                <div class="card">
                    <p style="font-size:0.9rem;color:#616A5A;margin-bottom:1rem;">
                        Turnos encontrados para <strong><?= htmlspecialchars($_GET['dni']) ?></strong>
                        el <strong><?= date('d/m/Y', strtotime($_GET['fecha'])) ?></strong>:
                    </p>
                    <div class="lista-turnos">
                        <?php foreach ($turnos_encontrados as $tr): ?>
                        <div class="turno-row">
                            <div class="info-row">
                                <strong><?= substr($tr['hora'], 0, 5) ?></strong>
                                — <?= htmlspecialchars($tr['paciente']) ?>
                                (DNI: <?= htmlspecialchars($tr['dni_paciente']) ?>)
                                — <?= htmlspecialchars($tr['medico']) ?>
                                &nbsp;<span class="badge <?= $tr['estado'] ?>"><?= ucfirst($tr['estado']) ?></span>
                            </div>
                            <a href="?id_turno=<?= $tr['id'] ?>&dni=<?= urlencode($_GET['dni']) ?>&fecha=<?= urlencode($_GET['fecha']) ?>"
                               class="btn-seleccionar">Modificar</a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- DETALLE Y ACCIONES DEL TURNO SELECCIONADO -->
        <?php if ($turno): ?>
        <div class="card">
            <div class="info">
                <div class="info-item">
                    <label>ID Turno</label>
                    <span>#<?= $turno['id'] ?></span>
                </div>
                <div class="info-item">
                    <label>Estado</label>
                    <span class="badge <?= $turno['estado'] ?>"><?= ucfirst($turno['estado']) ?></span>
                </div>
                <div class="info-item">
                    <label>Paciente</label>
                    <span><?= htmlspecialchars($turno['paciente']) ?></span>
                </div>
                <div class="info-item">
                    <label>Medico</label>
                    <span><?= htmlspecialchars($turno['medico']) ?></span>
                </div>
                <div class="info-item">
                    <label>Fecha</label>
                    <span><?= date('d/m/Y', strtotime($turno['fecha'])) ?></span>
                </div>
                <div class="info-item">
                    <label>Hora</label>
                    <span><?= substr($turno['hora'], 0, 5) ?></span>
                </div>
            </div>

            <?php if ($turno['estado'] !== 'cancelado' && $turno['estado'] !== 'realizado'): ?>
            <div class="acciones">
                <form method="POST">
                    <input type="hidden" name="id_turno" value="<?= $turno['id'] ?>">
                    <input type="hidden" name="accion"   value="confirmar">
                    <button type="submit" class="btn btn-confirmar">Confirmar Turno</button>
                </form>
                <form method="POST" onsubmit="return confirm('¿Cancelar el turno #<?= $turno['id'] ?>?')">
                    <input type="hidden" name="id_turno" value="<?= $turno['id'] ?>">
                    <input type="hidden" name="accion"   value="cancelar">
                    <button type="submit" class="btn btn-cancelar">Cancelar (via SP)</button>
                </form>
            </div>

            <div class="reprogramar">
                <h3>Reprogramar Turno</h3>
                <p class="aviso-reprog">El turno actual se cancelara y se creara uno nuevo con la nueva fecha y hora.</p>
                <form method="POST" style="margin-top:1rem">
                    <input type="hidden" name="id_turno" value="<?= $turno['id'] ?>">
                    <input type="hidden" name="accion"   value="reprogramar">
                    <div class="form-group">
                        <label>Nueva Fecha</label>
                        <input type="date" name="nueva_fecha" required min="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-group">
                        <label>Nueva Hora</label>
                        <input type="time" name="nueva_hora" required>
                    </div>
                    <button type="submit" class="btn-reprogramar">Reprogramar</button>
                </form>
            </div>
            <?php else: ?>
                <p style="color:#999;font-style:italic;margin-top:1rem">
                    Este turno no puede modificarse porque esta <?= $turno['estado'] ?>.
                </p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <a href="agenda.php" class="volver">← Volver a la Agenda</a>
    </div>
</body>
</html>