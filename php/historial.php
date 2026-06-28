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

$id_paciente = $_GET['id'] ?? null;
if (!$id_paciente) { header("Location: buscador.php"); exit; }

$stmt = $pdo->prepare(
    "SELECT p.*, os.nombre AS obra_social_nombre
     FROM paciente p
     LEFT JOIN obra_social os ON os.id = p.id_obra_social
     WHERE p.id = ?"
);
$stmt->execute([$id_paciente]);
$paciente = $stmt->fetch();
if (!$paciente) { header("Location: buscador.php"); exit; }

$stmt = $pdo->prepare(
    "SELECT t.id, t.fecha, t.hora, t.estado, t.motivo,
            m.nombre AS medico,
            e.nombre AS especialidad,
            c.numero AS consultorio
     FROM turno t
     JOIN medicos m     ON t.id_medico      = m.id
     JOIN consultorio c ON t.id_consultorio = c.id
     LEFT JOIN `médico_especialidad` me ON me.id_medico = m.id
     LEFT JOIN especialidad e           ON e.id = me.id_especialidad
     WHERE t.id_paciente = ?
     ORDER BY t.fecha DESC, t.hora DESC"
);
$stmt->execute([$id_paciente]);
$turnos = $stmt->fetchAll();

$stats = ['pendiente' => 0, 'confirmado' => 0, 'realizado' => 0, 'cancelado' => 0];
foreach ($turnos as $t) {
    if (isset($stats[$t['estado']])) $stats[$t['estado']]++;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Historial Paciente</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; max-width: 1100px; margin: 0 auto; }

        .btn-volver { display: inline-flex; align-items: center; gap: 0.4rem; background: #4E5940; color: white; padding: 0.6rem 1.2rem; border-radius: 8px; text-decoration: none; margin-bottom: 1.5rem; font-size: 0.9rem; }
        .btn-volver:hover { background: #2C3524; }

        .row { display: flex; gap: 1.5rem; flex-wrap: wrap; align-items: flex-start; }
        .col-izq { width: 280px; flex-shrink: 0; }
        .col-der { flex: 1; min-width: 0; }

        .card { background: white; border-radius: 14px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); padding: 1.5rem; margin-bottom: 1.5rem; }
        .card h3 { color: #4E5940; font-size: 0.95rem; margin-bottom: 1.2rem; border-bottom: 2px solid #ECEFF1; padding-bottom: 0.6rem; display: flex; align-items: center; gap: 0.5rem; }

        .stats { display: grid; grid-template-columns: 1fr 1fr; gap: 0.7rem; margin-bottom: 0.8rem; }
        .stat { text-align: center; padding: 0.7rem; border-radius: 10px; }
        .stat .num { font-size: 1.4rem; font-weight: bold; }
        .stat .lbl { font-size: 0.73rem; margin-top: 0.2rem; }
        .stat.pendiente  { background: #EDE0C8; color: #6E5731; }
        .stat.confirmado { background: #D6E0CE; color: #3B4733; }
        .stat.realizado  { background: #E1E4E6; color: #5C646B; }
        .stat.cancelado  { background: #EADBD9; color: #7A4E48; }

        .datos-grid { display: flex; flex-direction: column; gap: 0.7rem; }
        .dato-item { background: #F0F4EE; border-radius: 10px; padding: 0.7rem 1rem; }
        .dato-lbl { font-size: 0.75rem; color: #78846E; font-weight: bold; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 0.2rem; }
        .dato-val { font-size: 0.95rem; color: #2C3524; font-weight: bold; }

        /* Tabla historial */
        .tabla-wrap { border-radius: 14px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .tabla-header { background: #4E5940; color: white; padding: 1rem 1.5rem; }
        .tabla-header h2 { font-size: 1.1rem; }
        .tabla-header p { font-size: 0.83rem; color: #C4D2BB; margin-top: 0.3rem; }

        table { width: 100%; border-collapse: collapse; background: white; }
        th { background: #5C6B4E; color: white; padding: 0.8rem 1rem; text-align: left; font-size: 0.83rem; white-space: nowrap; }
        td { padding: 0.75rem 1rem; border-bottom: 1px solid #DCE1E5; color: #2C3524; font-size: 0.87rem; white-space: nowrap; }
        tr:last-child td { border-bottom: none; }
        tr:nth-child(even) td { background: #F5F7F8; }
        tr:hover td { background: #E8EDE8; }

        .badge { padding: 0.25rem 0.7rem; border-radius: 20px; font-size: 0.76rem; font-weight: bold; }
        .badge.pendiente  { background: #EDE0C8; color: #6E5731; }
        .badge.confirmado { background: #D6E0CE; color: #3B4733; }
        .badge.realizado  { background: #E1E4E6; color: #5C646B; }
        .badge.cancelado  { background: #EADBD9; color: #7A4E48; }
        .empty { text-align: center; padding: 2rem; color: #78846E; font-style: italic; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <a href="buscador.php" class="btn-volver"><i class="fa-solid fa-arrow-left"></i> Volver al buscador</a>

        <div class="row">
            <!-- Columna izquierda -->
            <div class="col-izq">
                <div class="card">
                    <h3><i class="fa-solid fa-chart-simple"></i> Resumen</h3>
                    <div class="stats">
                        <div class="stat pendiente"><div class="num"><?= $stats['pendiente'] ?></div><div class="lbl">Pendientes</div></div>
                        <div class="stat confirmado"><div class="num"><?= $stats['confirmado'] ?></div><div class="lbl">Confirmados</div></div>
                        <div class="stat realizado"><div class="num"><?= $stats['realizado'] ?></div><div class="lbl">Realizados</div></div>
                        <div class="stat cancelado"><div class="num"><?= $stats['cancelado'] ?></div><div class="lbl">Cancelados</div></div>
                    </div>
                    <p style="font-size:0.8rem;color:#78846E;text-align:center;"><?= count($turnos) ?> turno(s) en total</p>
                </div>

                <div class="card">
                    <h3><i class="fa-solid fa-user-pen"></i> Datos del Paciente</h3>
                    <div class="datos-grid">
                        <div class="dato-item">
                            <div class="dato-lbl">Nombre completo</div>
                            <div class="dato-val"><?= htmlspecialchars($paciente['nombre']) ?></div>
                        </div>
                        <div class="dato-item">
                            <div class="dato-lbl">Telefono</div>
                            <div class="dato-val"><?= htmlspecialchars($paciente['telefono'] ?: '-') ?></div>
                        </div>
                        <div class="dato-item">
                            <div class="dato-lbl">Email</div>
                            <div class="dato-val"><?= htmlspecialchars($paciente['email'] ?: '-') ?></div>
                        </div>
                        <div class="dato-item">
                            <div class="dato-lbl">Obra Social</div>
                            <div class="dato-val">
                                <?= $paciente['obra_social_nombre'] ? htmlspecialchars($paciente['obra_social_nombre']) : 'Particular' ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Columna derecha -->
            <div class="col-der">
                <div class="tabla-wrap">
                    <div class="tabla-header">
                        <h2><?= htmlspecialchars($paciente['nombre']) ?></h2>
                        <p>
                            DNI: <?= htmlspecialchars($paciente['dni']) ?>
                            &nbsp;|&nbsp; Tel: <?= htmlspecialchars($paciente['telefono'] ?? '-') ?>
                            &nbsp;|&nbsp; <?= $paciente['obra_social_nombre'] ? 'OS: ' . htmlspecialchars($paciente['obra_social_nombre']) : 'Particular' ?>
                        </p>
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Hora</th>
                                <th>Medico</th>
                                <th>Especialidad</th>
                                <th>Cons.</th>
                                <th>Motivo</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($turnos)): ?>
                                <tr><td colspan="7" class="empty">Sin turnos registrados.</td></tr>
                            <?php else: ?>
                                <?php foreach ($turnos as $t): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($t['fecha'])) ?></td>
                                    <td><?= substr($t['hora'], 0, 5) ?></td>
                                    <td><?= htmlspecialchars($t['medico']) ?></td>
                                    <td><?= htmlspecialchars($t['especialidad'] ?? '-') ?></td>
                                    <td><?= $t['consultorio'] ?></td>
                                    <td><?= htmlspecialchars($t['motivo'] ?? '-') ?></td>
                                    <td><span class="badge <?= $t['estado'] ?>"><?= ucfirst($t['estado']) ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>