<?php
session_start();
require 'db.php';
require 'auth.php';
require 'MediTurnosController.php';

$TIMEOUT = 30 * 60;
if (time() - $_SESSION['ultimo_acceso'] > $TIMEOUT) {
    session_destroy();
    header("Location: login.php?motivo=timeout");
    exit;
}
$_SESSION['ultimo_acceso'] = time();

$ctrl = new MediTurnosController($pdo);
$rol  = $_SESSION['usuario_rol'];

if ($rol === 'paciente') {
    header("Location: paciente_portal.php");
    exit;
}

$mensaje = '';
$tipo    = '';

// Confirmar turno (solo médico)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirmar_id'])) {
    $id_turno = (int)$_POST['confirmar_id'];
    $stmtCheck = $pdo->prepare(
        "SELECT t.id FROM turno t
         JOIN usuario u ON u.id_medico = t.id_medico
         WHERE t.id = ? AND u.id_usuario = ? AND t.estado = 'pendiente'"
    );
    $stmtCheck->execute([$id_turno, $_SESSION['usuario_id']]);
    if ($stmtCheck->fetch()) {
        $pdo->prepare("UPDATE turno SET estado = 'confirmado' WHERE id = ?")->execute([$id_turno]);
        $mensaje = "Turno #$id_turno confirmado correctamente.";
        $tipo    = 'exito';
    }
}

// Cancelar turno (solo médico)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancelar_id'])) {
    $id_turno = (int)$_POST['cancelar_id'];

    $motivo_select = trim($_POST['motivo_cancelacion'] ?? '');
    $motivo_otro   = trim($_POST['motivo_otro'] ?? '');

    if ($motivo_select === 'Otro' && $motivo_otro === '') {
        $mensaje = 'Si elegis "Otro" debes escribir el motivo.';
        $tipo    = 'error';
    } else {
        $motivo_cancelacion = $motivo_select === 'Otro' ? $motivo_otro : $motivo_select;

        $stmtCheck = $pdo->prepare(
            "SELECT t.id FROM turno t
             JOIN usuario u ON u.id_medico = t.id_medico
             WHERE t.id = ? AND u.id_usuario = ? AND t.estado IN ('pendiente','confirmado')"
        );
        $stmtCheck->execute([$id_turno, $_SESSION['usuario_id']]);
        if ($stmtCheck->fetch()) {
            $pdo->prepare("UPDATE turno SET estado = 'cancelado', motivo_cancelacion = ? WHERE id = ?")
                ->execute([$motivo_cancelacion, $id_turno]);
            $mensaje = "Turno #$id_turno cancelado.";
            $tipo    = 'exito';
        }
    }
}

// Filtros — médico siempre ve solo sus propios turnos, ignora cualquier ?id_medico en la URL
$filtro_fecha = $_GET['fecha'] ?? date('Y-m-d');

if ($rol === 'medico') {
    $stmt = $pdo->prepare("SELECT id_medico FROM usuario WHERE id_usuario = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $filtro_medico = $stmt->fetchColumn();
} else {
    $filtro_medico = $_GET['id_medico'] ?? '';
}

$medicos = $pdo->query("SELECT id, nombre FROM medicos ORDER BY nombre")->fetchAll();
$turnos  = $ctrl->getAgendaFiltrada($filtro_fecha, $filtro_medico ?: null);

// Turnos pendientes y confirmados
if ($rol === 'medico') {
    $stmtPend = $pdo->prepare(
        "SELECT t.id, t.fecha, t.hora, t.estado, p.nombre AS paciente, p.dni,
                e.nombre AS especialidad, t.motivo,
                os.nombre AS obra_social
         FROM turno t
         JOIN paciente p ON p.id = t.id_paciente
         JOIN usuario u ON u.id_medico = t.id_medico
         LEFT JOIN obra_social os ON os.id = p.id_obra_social
         LEFT JOIN `médico_especialidad` me ON me.id_medico = t.id_medico
         LEFT JOIN especialidad e ON e.id = me.id_especialidad
         WHERE t.estado IN ('pendiente','confirmado') AND u.id_usuario = ?
         GROUP BY t.id
         ORDER BY t.fecha ASC, t.hora ASC"
    );
    $stmtPend->execute([$_SESSION['usuario_id']]);
} else {
    if ($filtro_medico) {
        $stmtPend = $pdo->prepare(
            "SELECT t.id, t.fecha, t.hora, t.estado, p.nombre AS paciente, p.dni,
                    m.nombre AS medico, e.nombre AS especialidad, t.motivo,
                    os.nombre AS obra_social
             FROM turno t
             JOIN paciente p ON p.id = t.id_paciente
             JOIN medicos m ON m.id = t.id_medico
             LEFT JOIN obra_social os ON os.id = p.id_obra_social
             LEFT JOIN `médico_especialidad` me ON me.id_medico = t.id_medico
             LEFT JOIN especialidad e ON e.id = me.id_especialidad
             WHERE t.estado IN ('pendiente','confirmado') AND t.id_medico = ?
             GROUP BY t.id
             ORDER BY t.fecha ASC, t.hora ASC"
        );
        $stmtPend->execute([$filtro_medico]);
    } else {
        $stmtPend = $pdo->query(
            "SELECT t.id, t.fecha, t.hora, t.estado, p.nombre AS paciente, p.dni,
                    m.nombre AS medico, e.nombre AS especialidad, t.motivo,
                    os.nombre AS obra_social
             FROM turno t
             JOIN paciente p ON p.id = t.id_paciente
             JOIN medicos m ON m.id = t.id_medico
             LEFT JOIN obra_social os ON os.id = p.id_obra_social
             LEFT JOIN `médico_especialidad` me ON me.id_medico = t.id_medico
             LEFT JOIN especialidad e ON e.id = me.id_especialidad
             WHERE t.estado IN ('pendiente','confirmado')
             GROUP BY t.id
             ORDER BY t.fecha ASC, t.hora ASC"
        );
    }
}
$pendientes = $stmtPend->fetchAll();

$motivos = ['Ausencia médica', 'Consultorio ocupado', 'Emergencia', 'Reprogramar', 'Otro'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Agenda</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; }
        h2 { color: #2C3524; margin-bottom: 1.5rem; }
        .filtros { background: white; padding: 1.2rem 1.5rem; border-radius: 12px; display: flex; gap: 1rem; align-items: flex-end; margin-bottom: 1.5rem; flex-wrap: wrap; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
        .filtros label { display: block; font-size: 0.85rem; color: #616A5A; margin-bottom: 0.3rem; font-weight: bold; }
        .filtros input, .filtros select { padding: 0.6rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.9rem; color: #2C3524; }
        .filtros input:focus, .filtros select:focus { border-color: #4E5940; outline: none; }
        .filtros button { background: #4E5940; color: white; border: none; padding: 0.65rem 1.5rem; border-radius: 8px; cursor: pointer; font-size: 0.9rem; }
        .filtros button:hover { background: #2C3524; }
        .resumen { color: #616A5A; font-size: 0.9rem; margin-bottom: 1rem; }
        .seccion-pendientes { margin-top: 2rem; margin-bottom: 2rem; }
        .seccion-pendientes h3 { color: #6E5731; margin-bottom: 1rem; font-size: 1rem; display: flex; align-items: center; gap: 0.5rem; }
        .seccion-pendientes h3 .conteo { background: #EDE0C8; color: #6E5731; border-radius: 20px; padding: 0.15rem 0.6rem; font-size: 0.8rem; font-weight: bold; }
        .cards-pendientes { display: flex; flex-wrap: wrap; gap: 0.8rem; }
        .card-pendiente { background: #FFFAF3; border: 1px solid #E8D9BF; border-radius: 10px; padding: 0.9rem 1.1rem; min-width: 240px; max-width: 300px; flex: 1; }
        .card-pendiente .turno-id { font-size: 0.75rem; color: #9E8A72; margin-bottom: 0.3rem; }
        .card-pendiente .nombre-pac { font-weight: bold; color: #2C3524; font-size: 0.95rem; }
        .card-pendiente .detalle { font-size: 0.82rem; color: #616A5A; margin-top: 0.3rem; line-height: 1.5; }
        .card-pendiente .detalle strong { color: #4E5940; }
        .os-chip { display: inline-block; background: #F0F4EE; border: 1px solid #C4D2BB; border-radius: 20px; padding: 0.1rem 0.5rem; font-size: 0.75rem; color: #4E5940; margin-top: 0.2rem; }
        .sin-pendientes { color: #78846E; font-style: italic; font-size: 0.9rem; padding: 0.5rem 0; }
        .card-acciones { margin-top: 0.7rem; display: flex; flex-direction: column; gap: 0.4rem; }
        .btn-confirmar-card { background: #5C6B4E; color: white; border: none; padding: 0.35rem 0.9rem; border-radius: 6px; cursor: pointer; font-size: 0.82rem; font-weight: bold; width: 100%; }
        .btn-confirmar-card:hover { background: #4E5940; }
        .btn-cancelar-card { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; padding: 0.35rem 0.9rem; border-radius: 6px; cursor: pointer; font-size: 0.82rem; font-weight: bold; width: 100%; }
        .btn-cancelar-card:hover { background: #DCBEBA; }
        .motivo-select { width: 100%; padding: 0.35rem 0.5rem; border: 1px solid #C4D2BB; border-radius: 6px; font-size: 0.8rem; color: #2C3524; margin-bottom: 0.3rem; }
        .motivo-select:focus { border-color: #A66E65; outline: none; }
        .motivo-otro { width: 100%; padding: 0.35rem 0.5rem; border: 1px solid #C4D2BB; border-radius: 6px; font-size: 0.8rem; color: #2C3524; margin-bottom: 0.3rem; display: none; }
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
        th { background: #4E5940; color: white; padding: 0.9rem 1rem; text-align: left; font-size: 0.85rem; }
        td { padding: 0.8rem 1rem; border-bottom: 1px solid #DCE1E5; color: #2C3524; font-size: 0.9rem; }
        tr:nth-child(even) td { background: #F5F7F8; }
        tr:hover td { background: #E8EDE8; }
        .badge { padding: 0.25rem 0.7rem; border-radius: 20px; font-size: 0.78rem; font-weight: bold; }
        .badge.pendiente  { background: #EDE0C8; color: #6E5731; }
        .badge.confirmado { background: #D6E0CE; color: #3B4733; }
        .badge.realizado  { background: #E1E4E6; color: #5C646B; }
        .badge.cancelado  { background: #EADBD9; color: #7A4E48; }
        .empty { text-align: center; padding: 2rem; color: #78846E; font-style: italic; }
        .btn-confirmar { background: #5C6B4E; color: white; border: none; padding: 0.3rem 0.75rem; border-radius: 6px; cursor: pointer; font-size: 0.8rem; font-weight: bold; }
        .btn-confirmar:hover { background: #4E5940; }
        .alerta { padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Agenda Medica
            <?php
            if ($filtro_medico && $rol !== 'medico') {
                $stmtNom = $pdo->prepare("SELECT nombre FROM medicos WHERE id = ?");
                $stmtNom->execute([$filtro_medico]);
                $nomMedico = $stmtNom->fetchColumn();
                if ($nomMedico) echo ' <span style="font-size:1rem;color:#78846E;font-weight:normal;">— ' . htmlspecialchars($nomMedico) . '</span>';
            }
            ?>
        </h2>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <!-- FILTROS ARRIBA -->
        <form method="GET" class="filtros">
            <div>
                <label>Fecha</label>
                <input type="date" name="fecha" value="<?= htmlspecialchars($filtro_fecha) ?>">
            </div>
            <?php if ($rol !== 'medico'): ?>
            <div>
                <label>Medico</label>
                <select name="id_medico">
                    <option value="">Todos</option>
                    <?php foreach ($medicos as $m): ?>
                        <option value="<?= $m['id'] ?>" <?= $filtro_medico == $m['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($m['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div>
                <button type="submit">Filtrar</button>
            </div>
        </form>

        <p class="resumen">
            Mostrando <?= count($turnos) ?> turno(s) para el <?= date('d/m/Y', strtotime($filtro_fecha)) ?>
        </p>

        <!-- TABLA COMPLETA -->
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Hora</th>
                    <th>Paciente</th>
                    <th>DNI</th>
                    <?php if ($rol !== 'medico'): ?><th>Medico</th><?php endif; ?>
                    <th>Especialidad</th>
                    <th>Consultorio</th>
                    <th>Motivo</th>
                    <th>Estado</th>
                    <?php if ($rol === 'medico'): ?><th>Accion</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($turnos)): ?>
                    <tr><td colspan="9" class="empty">Sin turnos para esta fecha.</td></tr>
                <?php else: ?>
                    <?php foreach ($turnos as $t): ?>
                    <tr>
                        <td><?= $t['id'] ?></td>
                        <td><?= substr($t['hora'], 0, 5) ?></td>
                        <td><?= htmlspecialchars($t['paciente']) ?></td>
                        <td><?= htmlspecialchars($t['dni']) ?></td>
                        <?php if ($rol !== 'medico'): ?>
                        <td><?= htmlspecialchars($t['medico']) ?></td>
                        <?php endif; ?>
                        <td><?= htmlspecialchars($t['especialidad'] ?? '-') ?></td>
                        <td>Cons. <?= $t['consultorio'] ?> - P.<?= $t['piso'] ?></td>
                        <td><?= htmlspecialchars($t['motivo'] ?? '-') ?></td>
                        <td><span class="badge <?= $t['estado'] ?>"><?= ucfirst($t['estado']) ?></span></td>
                        <?php if ($rol === 'medico'): ?>
                        <td>
                            <?php if ($t['estado'] === 'pendiente'): ?>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="confirmar_id" value="<?= $t['id'] ?>">
                                <input type="hidden" name="fecha" value="<?= htmlspecialchars($filtro_fecha) ?>">
                                <button type="submit" class="btn-confirmar">Confirmar</button>
                            </form>
                            <?php else: ?>
                            <span style="color:#aaa; font-size:0.8rem">—</span>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- SECCIÓN PENDIENTES Y CONFIRMADOS -->
        <div class="seccion-pendientes">
            <h3>
                Turnos Pendientes / Confirmados
                <span class="conteo"><?= count($pendientes) ?></span>
            </h3>
            <?php if (empty($pendientes)): ?>
                <p class="sin-pendientes">No hay turnos pendientes ni confirmados.</p>
            <?php else: ?>
                <div class="cards-pendientes">
                    <?php foreach ($pendientes as $p): ?>
                    <div class="card-pendiente">
                        <div class="turno-id">Turno #<?= $p['id'] ?></div>
                        <div class="nombre-pac"><?= htmlspecialchars($p['paciente']) ?></div>
                        <div class="detalle">
                            <strong>DNI:</strong> <?= htmlspecialchars($p['dni']) ?><br>
                            <strong>Fecha:</strong> <?= date('d/m/Y', strtotime($p['fecha'])) ?><br>
                            <strong>Hora:</strong> <?= substr($p['hora'], 0, 5) ?><br>
                            <?php if ($rol !== 'medico'): ?>
                            <strong>Medico:</strong> <?= htmlspecialchars($p['medico']) ?><br>
                            <?php endif; ?>
                            <strong>Especialidad:</strong> <?= htmlspecialchars($p['especialidad'] ?? '-') ?><br>
                            <strong>Obra Social:</strong>
                            <?php if (!empty($p['obra_social'])): ?>
                                <span class="os-chip"><?= htmlspecialchars($p['obra_social']) ?></span>
                            <?php else: ?>
                                <span style="color:#aaa">Particular</span>
                            <?php endif; ?><br>
                            <strong>Estado:</strong> <span class="badge <?= $p['estado'] ?>"><?= ucfirst($p['estado']) ?></span>
                            <?php if (!empty($p['motivo'])): ?>
                            <br><strong>Motivo:</strong> <?= htmlspecialchars($p['motivo']) ?>
                            <?php endif; ?>
                        </div>

                        <?php if ($rol === 'medico'): ?>
                        <div class="card-acciones">
                            <?php if ($p['estado'] === 'pendiente'): ?>
                            <form method="POST">
                                <input type="hidden" name="confirmar_id" value="<?= $p['id'] ?>">
                                <input type="hidden" name="fecha" value="<?= htmlspecialchars($filtro_fecha) ?>">
                                <button type="submit" class="btn-confirmar-card">Confirmar</button>
                            </form>
                            <?php endif; ?>

                            <form method="POST" onsubmit="return confirm('¿Cancelar este turno?')">
                                <input type="hidden" name="cancelar_id" value="<?= $p['id'] ?>">
                                <select name="motivo_cancelacion" class="motivo-select" id="motivo_<?= $p['id'] ?>"
                                        onchange="document.getElementById('otro_<?= $p['id'] ?>').style.display = this.value === 'Otro' ? 'block' : 'none'">
                                    <?php foreach ($motivos as $mot): ?>
                                        <option value="<?= $mot ?>"><?= $mot ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" name="motivo_otro" id="otro_<?= $p['id'] ?>"
                                       class="motivo-otro" placeholder="Escribí el motivo...">
                                <button type="submit" class="btn-cancelar-card">Cancelar Turno</button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>