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

$id_medico = (int)($_GET['id_medico'] ?? 0);
if (!$id_medico) {
    header("Location: medicos.php");
    exit;
}

$stmtMed = $pdo->prepare("SELECT nombre FROM medicos WHERE id = ?");
$stmtMed->execute([$id_medico]);
$medico = $stmtMed->fetchColumn();
if (!$medico) {
    header("Location: medicos.php");
    exit;
}

$mensaje = '';
$tipo    = '';

// Procesar acción sobre un turno
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_turno = (int)($_POST['id_turno'] ?? 0);
    $accion   = $_POST['accion'] ?? '';
    $comentario = trim($_POST['comentario'] ?? '');

    if ($accion === 'cancelar') {
        $motivo = $comentario ?: 'Médico dado de baja';
        $pdo->prepare("UPDATE turno SET estado = 'cancelado', motivo_cancelacion = ? WHERE id = ?")
            ->execute([$motivo, $id_turno]);
        $mensaje = "Turno #$id_turno cancelado. El paciente vera el motivo en su portal.";
        $tipo    = 'exito';

    } elseif ($accion === 'cancelar_todos') {
        $motivo = $comentario ?: 'Médico dado de baja';
        $pdo->prepare(
            "UPDATE turno SET estado = 'cancelado', motivo_cancelacion = ?
             WHERE id_medico = ? AND estado IN ('pendiente','confirmado') AND fecha >= CURDATE()"
        )->execute([$motivo, $id_medico]);
        $mensaje = "Todos los turnos futuros cancelados. Los pacientes veran el motivo en sus portales.";
        $tipo    = 'exito';
    }
}

// Traer turnos pendientes/confirmados futuros del médico
$stmt = $pdo->prepare(
    "SELECT t.id, t.fecha, t.hora, t.estado,
            p.nombre AS paciente, p.dni, p.telefono, p.email
     FROM turno t
     JOIN paciente p ON p.id = t.id_paciente
     WHERE t.id_medico = ? AND t.estado IN ('pendiente','confirmado') AND t.fecha >= CURDATE()
     ORDER BY t.fecha ASC, t.hora ASC"
);
$stmt->execute([$id_medico]);
$turnos = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Turnos de medico dado de baja</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; max-width: 900px; margin: 0 auto; }
        h2 { color: #2C3524; margin-bottom: 0.4rem; }
        .subtitulo { color: #78846E; font-size: 0.9rem; margin-bottom: 1.5rem; }
        .alerta { padding: 0.9rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        .alerta.aviso { background: #EDE0C8; color: #6E5731; border: 1px solid #DFCCAA; }
        .card { background: white; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); padding: 1.5rem; margin-bottom: 1.5rem; }
        .card h3 { color: #4E5940; font-size: 1rem; margin-bottom: 1rem; border-bottom: 1px solid #ECF0F1; padding-bottom: 0.6rem; }
        .accion-masiva { display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap; }
        .accion-masiva input { flex: 1; min-width: 200px; padding: 0.6rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.9rem; }
        .btn-cancelar-todos { background: #A66E65; color: white; border: none; padding: 0.65rem 1.5rem; border-radius: 8px; cursor: pointer; font-weight: bold; font-size: 0.9rem; }
        .btn-cancelar-todos:hover { background: #8B5E56; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #4E5940; color: white; padding: 0.8rem 1rem; text-align: left; font-size: 0.85rem; }
        td { padding: 0.75rem 1rem; border-bottom: 1px solid #DCE1E5; font-size: 0.88rem; color: #2C3524; }
        tr:last-child td { border-bottom: none; }
        tr:nth-child(even) td { background: #F8FAF8; }
        .badge { padding: 0.2rem 0.6rem; border-radius: 20px; font-size: 0.76rem; font-weight: bold; }
        .badge.pendiente  { background: #EDE0C8; color: #6E5731; }
        .badge.confirmado { background: #D6E0CE; color: #3B4733; }
        .form-inline { display: flex; gap: 0.5rem; align-items: center; }
        .form-inline input { padding: 0.3rem 0.6rem; border: 1px solid #C4D2BB; border-radius: 6px; font-size: 0.8rem; width: 160px; }
        .btn-cancelar-uno { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; padding: 0.3rem 0.7rem; border-radius: 6px; cursor: pointer; font-size: 0.8rem; font-weight: bold; }
        .btn-cancelar-uno:hover { background: #DCBEBA; }
        .empty { text-align: center; padding: 2rem; color: #78846E; font-style: italic; }
        .volver { display: inline-block; margin-top: 1rem; color: #4E5940; text-decoration: none; font-size: 0.9rem; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Turnos pendientes — <?= htmlspecialchars($medico) ?></h2>
        <p class="subtitulo">Este medico fue dado de baja. Estos son sus turnos futuros activos que requieren atencion.</p>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <?php if (!empty($turnos)): ?>
        <!-- ACCION MASIVA -->
        <div class="card">
            <h3>Cancelar todos los turnos de una vez</h3>
            <form method="POST" onsubmit="return confirm('¿Cancelar TODOS los turnos futuros de este medico?')" class="accion-masiva">
                <input type="hidden" name="accion" value="cancelar_todos">
                <input type="text" name="comentario" placeholder="Motivo (ej: Medico dado de baja, comunicarse al consultorio)">
                <button type="submit" class="btn-cancelar-todos">Cancelar todos</button>
            </form>
        </div>

        <!-- TABLA DE TURNOS -->
        <div class="card">
            <h3><?= count($turnos) ?> turno(s) pendiente(s) / confirmado(s)</h3>
            <table>
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Hora</th>
                        <th>Paciente</th>
                        <th>DNI</th>
                        <th>Telefono</th>
                        <th>Estado</th>
                        <th>Accion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($turnos as $t): ?>
                    <tr>
                        <td><?= date('d/m/Y', strtotime($t['fecha'])) ?></td>
                        <td><?= substr($t['hora'], 0, 5) ?></td>
                        <td><?= htmlspecialchars($t['paciente']) ?></td>
                        <td><?= htmlspecialchars($t['dni']) ?></td>
                        <td><?= htmlspecialchars($t['telefono'] ?? '-') ?></td>
                        <td><span class="badge <?= $t['estado'] ?>"><?= ucfirst($t['estado']) ?></span></td>
                        <td>
                            <form method="POST" class="form-inline">
                                <input type="hidden" name="id_turno" value="<?= $t['id'] ?>">
                                <input type="hidden" name="accion" value="cancelar">
                                <input type="text" name="comentario" placeholder="Motivo...">
                                <button type="submit" class="btn-cancelar-uno">Cancelar</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="card">
                <p class="empty">Este medico no tiene turnos futuros pendientes ni confirmados. Podes volver a la lista.</p>
            </div>
        <?php endif; ?>

        <a href="medicos.php" class="volver">← Volver a Medicos</a>
    </div>
</body>
</html>