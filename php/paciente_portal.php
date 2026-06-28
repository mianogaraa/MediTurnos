<?php
session_start();
require 'db.php';
require 'auth.php';
verificarRol('paciente');

$TIMEOUT = 30 * 60;
if (time() - $_SESSION['ultimo_acceso'] > $TIMEOUT) {
    session_destroy();
    header("Location: login.php?motivo=timeout");
    exit;
}
$_SESSION['ultimo_acceso'] = time();

$stmt = $pdo->prepare("SELECT p.* FROM paciente p JOIN usuario u ON u.id_paciente = p.id WHERE u.id_usuario = ?");
$stmt->execute([$_SESSION['usuario_id']]);
$paciente = $stmt->fetch();

$mensaje = $_GET['msg'] ?? '';
$tipo    = $_GET['tipo'] ?? '';

// Actualizar obra social
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_os']) && $paciente) {
    $id_obra_social = (int)($_POST['id_obra_social'] ?? 0);
    $pdo->prepare("UPDATE paciente SET id_obra_social = ? WHERE id = ?")
        ->execute([$id_obra_social ?: null, $paciente['id']]);
    $mensaje = 'Obra social actualizada correctamente.';
    $tipo    = 'exito';
    $stmt = $pdo->prepare("SELECT p.* FROM paciente p JOIN usuario u ON u.id_paciente = p.id WHERE u.id_usuario = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $paciente = $stmt->fetch();
}

$turnos = [];
if ($paciente) {
    $stmt = $pdo->prepare(
        "SELECT t.id, t.fecha, t.hora, t.estado, t.motivo, t.motivo_cancelacion,
                m.nombre AS medico, e.nombre AS especialidad, c.numero AS consultorio
         FROM turno t
         JOIN medicos m     ON t.id_medico      = m.id
         JOIN consultorio c ON t.id_consultorio = c.id
         LEFT JOIN `médico_especialidad` me ON me.id_medico = m.id
         LEFT JOIN especialidad e           ON e.id = me.id_especialidad
         WHERE t.id_paciente = ?
         ORDER BY t.fecha DESC, t.hora DESC"
    );
    $stmt->execute([$paciente['id']]);
    $turnos = $stmt->fetchAll();
}

$stats = ['pendiente' => 0, 'confirmado' => 0, 'realizado' => 0, 'cancelado' => 0];
foreach ($turnos as $t) {
    if (isset($stats[$t['estado']])) $stats[$t['estado']]++;
}

$proximos = array_filter($turnos, fn($t) => $t['fecha'] >= date('Y-m-d') && in_array($t['estado'], ['pendiente','confirmado']));
usort($proximos, fn($a, $b) => strcmp($a['fecha'].$a['hora'], $b['fecha'].$b['hora']));
$proximoTurno = !empty($proximos) ? array_values($proximos)[0] : null;

$obra_social = null;
if ($paciente && $paciente['id_obra_social']) {
    $stmtOs = $pdo->prepare("SELECT nombre FROM obra_social WHERE id = ?");
    $stmtOs->execute([$paciente['id_obra_social']]);
    $obra_social = $stmtOs->fetchColumn();
}

$obras_sociales = $pdo->query("SELECT id, nombre FROM obra_social ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Mi Portal</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; max-width: 900px; margin: 0 auto; }
        h2 { color: #2C3524; margin-bottom: 1.5rem; }

        .paciente-card { background: white; padding: 1.5rem; border-radius: 12px; margin-bottom: 1.5rem; box-shadow: 0 4px 15px rgba(0,0,0,0.03); display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem; }
        .paciente-info h3 { color: #2C3524; font-size: 1.2rem; }
        .paciente-info p { color: #616A5A; font-size: 0.9rem; margin-top: 0.3rem; }
        .os-chip { background: #F0F4EE; border: 1px solid #C4D2BB; border-radius: 20px; padding: 0.15rem 0.6rem; font-size: 0.8rem; color: #4E5940; margin-top: 0.4rem; display: inline-block; }
        .os-form { display: flex; gap: 0.5rem; align-items: center; margin-top: 0.7rem; flex-wrap: wrap; }
        .os-form select { padding: 0.4rem 0.8rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.82rem; color: #2C3524; background: white; }
        .os-form select:focus { border-color: #4E5940; outline: none; }
        .os-form button { background: #4E5940; color: white; border: none; padding: 0.4rem 0.9rem; border-radius: 8px; font-size: 0.82rem; font-weight: bold; cursor: pointer; }
        .os-form button:hover { background: #2C3524; }

        .stats { display: flex; gap: 1rem; flex-wrap: wrap; }
        .stat { text-align: center; padding: 0.8rem 1.2rem; border-radius: 10px; min-width: 85px; }
        .stat .num { font-size: 1.5rem; font-weight: bold; }
        .stat .lbl { font-size: 0.75rem; margin-top: 0.2rem; }
        .stat.pendiente  { background: #EDE0C8; color: #6E5731; }
        .stat.confirmado { background: #D6E0CE; color: #3B4733; }
        .stat.realizado  { background: #E1E4E6; color: #5C646B; }
        .stat.cancelado  { background: #EADBD9; color: #7A4E48; }

        .proximo-card { background: #D6E0CE; border-radius: 12px; padding: 1.2rem 1.5rem; margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; }
        .proximo-card .info strong { font-size: 1rem; color: #2C3524; }
        .proximo-card .info p { font-size: 0.88rem; color: #4E5940; margin-top: 0.3rem; }

        .acciones { display: flex; gap: 0.8rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
        .btn { padding: 0.65rem 1.3rem; border-radius: 8px; text-decoration: none; font-size: 0.9rem; font-weight: bold; display: inline-block; }
        .btn-primary   { background: #4E5940; color: white; }
        .btn-primary:hover { background: #3B4430; }
        .btn-secondary { background: #78846E; color: white; }
        .btn-secondary:hover { background: #616A5A; }

        table { width: 100%; border-collapse: collapse; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.03); }
        th { background: #4E5940; color: white; padding: 0.9rem 1rem; text-align: left; font-size: 0.85rem; }
        td { padding: 0.8rem 1rem; border-bottom: 1px solid #DCE1E5; color: #2C3524; font-size: 0.88rem; }
        tr:nth-child(even) td { background: #F5F7F8; }
        tr:hover td { background: #E8EDE8; }
        .badge { padding: 0.2rem 0.6rem; border-radius: 20px; font-size: 0.76rem; font-weight: bold; }
        .badge.pendiente  { background: #EDE0C8; color: #6E5731; }
        .badge.confirmado { background: #D6E0CE; color: #3B4733; }
        .badge.realizado  { background: #E1E4E6; color: #5C646B; }
        .badge.cancelado  { background: #EADBD9; color: #7A4E48; }
        .motivo-cancelacion { font-size: 0.75rem; color: #7A4E48; margin-top: 0.3rem; display: block; white-space: normal; }
        .empty { text-align: center; padding: 2rem; color: #78846E; font-style: italic; }
        .btn-sm { padding: 0.25rem 0.65rem; border-radius: 6px; font-size: 0.78rem; font-weight: bold; display: inline-block; }
        .btn-sm.cancelar { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; cursor: pointer; }
        .btn-sm.cancelar:hover { background: #DCBEBA; }
        .alerta { padding: 0.9rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        .sin-datos { background: white; padding: 2rem; border-radius: 12px; text-align: center; color: #78846E; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Mi Portal</h2>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <?php if ($paciente): ?>

        <div class="paciente-card">
            <div class="paciente-info">
                <h3><?= htmlspecialchars($paciente['nombre']) ?></h3>
                <p>
                    DNI: <?= htmlspecialchars($paciente['dni']) ?>
                    &nbsp;|&nbsp; Tel: <?= htmlspecialchars($paciente['telefono'] ?? '-') ?>
                    &nbsp;|&nbsp; Email: <?= htmlspecialchars($paciente['email'] ?? '-') ?>
                </p>
                <?php if ($obra_social): ?>
                    <span class="os-chip">OS: <?= htmlspecialchars($obra_social) ?></span>
                <?php else: ?>
                    <span class="os-chip">Particular</span>
                <?php endif; ?>
                <form method="POST" class="os-form">
                    <select name="id_obra_social">
                        <option value="">— Particular —</option>
                        <?php foreach ($obras_sociales as $os): ?>
                            <option value="<?= $os['id'] ?>" <?= $paciente['id_obra_social'] == $os['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($os['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="cambiar_os">Actualizar OS</button>
                </form>
            </div>
            <div class="stats">
                <div class="stat pendiente"><div class="num"><?= $stats['pendiente'] ?></div><div class="lbl">Pendientes</div></div>
                <div class="stat confirmado"><div class="num"><?= $stats['confirmado'] ?></div><div class="lbl">Confirmados</div></div>
                <div class="stat realizado"><div class="num"><?= $stats['realizado'] ?></div><div class="lbl">Realizados</div></div>
                <div class="stat cancelado"><div class="num"><?= $stats['cancelado'] ?></div><div class="lbl">Cancelados</div></div>
            </div>
        </div>

        <?php if ($proximoTurno): ?>
        <div class="proximo-card">
            <div class="info">
                <strong>Proximo turno: <?= date('d/m/Y', strtotime($proximoTurno['fecha'])) ?> a las <?= substr($proximoTurno['hora'], 0, 5) ?></strong>
                <p>Con <?= htmlspecialchars($proximoTurno['medico']) ?> — Consultorio <?= $proximoTurno['consultorio'] ?></p>
            </div>
            <span class="badge <?= $proximoTurno['estado'] ?>"><?= ucfirst($proximoTurno['estado']) ?></span>
        </div>
        <?php endif; ?>

        <div class="acciones">
            <a href="reservar_turno.php" class="btn btn-primary">Reservar nuevo turno</a>
            <a href="cambiar_password.php" class="btn btn-secondary">Cambiar contraseña</a>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Fecha</th><th>Hora</th><th>Medico</th><th>Especialidad</th><th>Cons.</th><th>Estado</th><th>Accion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($turnos)): ?>
                    <tr><td colspan="7" class="empty">No tenes turnos registrados.</td></tr>
                <?php else: ?>
                    <?php foreach ($turnos as $t): ?>
                    <tr>
                        <td><?= date('d/m/Y', strtotime($t['fecha'])) ?></td>
                        <td><?= substr($t['hora'], 0, 5) ?></td>
                        <td><?= htmlspecialchars($t['medico']) ?></td>
                        <td><?= htmlspecialchars($t['especialidad'] ?? '-') ?></td>
                        <td><?= $t['consultorio'] ?></td>
                        <td>
                            <span class="badge <?= $t['estado'] ?>"><?= ucfirst($t['estado']) ?></span>
                            <?php if ($t['estado'] === 'cancelado' && !empty($t['motivo_cancelacion'])): ?>
                                <span class="motivo-cancelacion">Motivo: <?= htmlspecialchars($t['motivo_cancelacion']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (in_array($t['estado'], ['pendiente','confirmado']) && $t['fecha'] >= date('Y-m-d')): ?>
                            <form method="POST" action="cancelar_paciente.php"
                                  onsubmit="return confirm('¿Cancelar el turno del <?= date('d/m/Y', strtotime($t['fecha'])) ?>?')">
                                <input type="hidden" name="id_turno" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn-sm cancelar">Cancelar</button>
                            </form>
                            <?php else: ?>
                            <span style="color:#aaa; font-size:0.78rem">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php else: ?>
        <div class="sin-datos">Tu usuario no tiene un paciente vinculado. Contacta al administrador.</div>
        <?php endif; ?>
    </div>
</body>
</html>