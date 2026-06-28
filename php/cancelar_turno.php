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

// Traer todos los turnos activos con especialidad
$turnos = $pdo->query(
    "SELECT t.id, t.fecha, t.hora, t.estado,
            p.nombre AS paciente, p.dni,
            m.nombre AS medico,
            e.nombre AS especialidad
     FROM turno t
     JOIN paciente p ON t.id_paciente = p.id
     JOIN medicos m  ON t.id_medico   = m.id
     LEFT JOIN `médico_especialidad` me ON me.id_medico = m.id
     LEFT JOIN especialidad e ON e.id = me.id_especialidad
     WHERE t.estado NOT IN ('cancelado', 'realizado')
     ORDER BY t.fecha ASC, t.hora ASC"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_turno = (int)($_POST['id_turno'] ?? 0);
    try {
        $stmt = $pdo->prepare("CALL CancelarTurno(:id)");
        $stmt->execute([':id' => $id_turno]);
        $mensaje = "Turno #$id_turno cancelado correctamente. El registro se mantiene en el historial.";
        $tipo    = 'exito';

        $turnos = $pdo->query(
            "SELECT t.id, t.fecha, t.hora, t.estado,
                    p.nombre AS paciente, p.dni,
                    m.nombre AS medico,
                    e.nombre AS especialidad
             FROM turno t
             JOIN paciente p ON t.id_paciente = p.id
             JOIN medicos m  ON t.id_medico   = m.id
             LEFT JOIN `médico_especialidad` me ON me.id_medico = m.id
             LEFT JOIN especialidad e ON e.id = me.id_especialidad
             WHERE t.estado NOT IN ('cancelado', 'realizado')
             ORDER BY t.fecha ASC, t.hora ASC"
        )->fetchAll();
    } catch (PDOException $e) {
        $mensaje = 'Error al cancelar: ' . $e->getMessage();
        $tipo    = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Cancelar Turno</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .navbar { background: #4E5940; color: white; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .navbar h1 { font-size: 1.3rem; }
        .navbar nav a { color: white; text-decoration: none; margin-right: 1rem; }
        .navbar a.btn-cerrar { background: #78846E; padding: 0.5rem 1rem; border-radius: 8px; color: white; text-decoration: none; }
        .container { padding: 2rem; }
        h2 { color: #2C3524; margin-bottom: 0.5rem; }
        .subtitulo { color: #616A5A; font-size: 0.9rem; margin-bottom: 1.5rem; }
        .alerta { padding: 0.9rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
        th { background: #4E5940; color: white; padding: 0.9rem 1rem; text-align: left; font-size: 0.85rem; }
        td { padding: 0.8rem 1rem; border-bottom: 1px solid #DCE1E5; font-size: 0.9rem; color: #2C3524; }
        tr:nth-child(even) td { background: #F5F7F8; }
        tr:hover td { background: #E8EDE8; }
        .badge { padding: 0.25rem 0.7rem; border-radius: 20px; font-size: 0.78rem; font-weight: bold; }
        .badge.pendiente  { background: #EDE0C8; color: #6E5731; }
        .badge.confirmado { background: #D6E0CE; color: #3B4733; }
        .btn-cancelar { background: #6B7A5C; color: white; border: none; padding: 0.4rem 0.9rem; border-radius: 6px; cursor: pointer; font-size: 0.85rem; }
        .btn-cancelar:hover { background: #4E5940; }
        .empty { text-align: center; padding: 2rem; color: #78846E; font-style: italic; }
        .volver { display: inline-block; margin-top: 1rem; color: #4E5940; text-decoration: none; font-size: 0.9rem; }
        .aviso { background: #EDE0C8; border: 1px solid #DFCCAA; padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: 0.88rem; color: #6E5731; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Cancelacion de Turnos</h2>
        <p class="subtitulo">Toca para cancelar un turno.</p>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Fecha</th>
                    <th>Hora</th>
                    <th>Paciente</th>
                    <th>DNI</th>
                    <th>Medico</th>
                    <th>Especialidad</th>
                    <th>Estado</th>
                    <th>Accion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($turnos)): ?>
                    <tr><td colspan="9" class="empty">No hay turnos activos para cancelar.</td></tr>
                <?php else: ?>
                    <?php foreach ($turnos as $t): ?>
                    <tr>
                        <td><?= $t['id'] ?></td>
                        <td><?= date('d/m/Y', strtotime($t['fecha'])) ?></td>
                        <td><?= substr($t['hora'], 0, 5) ?></td>
                        <td><?= htmlspecialchars($t['paciente']) ?></td>
                        <td><?= htmlspecialchars($t['dni']) ?></td>
                        <td><?= htmlspecialchars($t['medico']) ?></td>
                        <td><?= htmlspecialchars($t['especialidad'] ?? '-') ?></td>
                        <td><span class="badge <?= $t['estado'] ?>"><?= ucfirst($t['estado']) ?></span></td>
                        <td>
                            <form method="POST" onsubmit="return confirm('¿Confirmas la cancelacion del turno #<?= $t['id'] ?>?')">
                                <input type="hidden" name="id_turno" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn-cancelar">Cancelar</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <a href="agenda.php" class="volver">← Volver a la Agenda</a>
    </div>
</body>
</html>