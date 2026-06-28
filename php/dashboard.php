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

$diasEs = ['Sunday'=>'Domingo','Monday'=>'Lunes','Tuesday'=>'Martes','Wednesday'=>'Miércoles','Thursday'=>'Jueves','Friday'=>'Viernes','Saturday'=>'Sábado'];

// Obtener id del médico logueado si aplica
$id_medico_logueado = null;
$nombre_medico      = '';
if ($rol === 'medico') {
    $stmt = $pdo->prepare("SELECT u.id_medico, m.nombre FROM usuario u JOIN medicos m ON m.id = u.id_medico WHERE u.id_usuario = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $row = $stmt->fetch();
    $id_medico_logueado = $row['id_medico'] ?? null;
    $nombre_medico      = $row['nombre']    ?? '';
}

// KPIs — filtrados por médico si corresponde
$turnosHoy           = $ctrl->getTurnosHoy($id_medico_logueado);
$turnosRealizados    = $ctrl->getTurnosRealizadosMes($id_medico_logueado);
$turnosCancelados    = $ctrl->getTurnosCanceladosMes($id_medico_logueado);
$turnosPendientesHoy = $ctrl->getTurnosPendientesHoy($id_medico_logueado);
$resumenMes          = $ctrl->getResumenMes($id_medico_logueado);
$totalPacientes      = $ctrl->getTotalPacientes();
$totalMedicos        = $ctrl->getTotalMedicos();

$agendaHoy      = [];
$proximosTurnos = [];
$turnosSemana   = [];
$topMedicos     = [];

if ($rol === 'medico') {
    $agendaHoy      = $ctrl->getAgendaHoy($id_medico_logueado);
    $proximosTurnos = $ctrl->getProximosTurnosMedico($id_medico_logueado);
    $turnosSemana   = $ctrl->getTurnosSemana($id_medico_logueado);
} else {
    $agendaHoy  = $ctrl->getAgendaHoy();
    $topMedicos = $ctrl->getTopMedicos();
}

if ($rol === 'administrador') {
    $turnosPorMes = $pdo->query(
        "SELECT DATE_FORMAT(fecha, '%Y-%m') AS mes,
                DATE_FORMAT(fecha, '%b %Y') AS mes_label,
                COUNT(*) AS total
         FROM turno
         WHERE fecha >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
         GROUP BY mes ORDER BY mes ASC"
    )->fetchAll();

    $topMedicosReporte = $pdo->query(
        "SELECT m.nombre, COUNT(t.id) AS total
         FROM turno t JOIN medicos m ON m.id = t.id_medico
         WHERE t.estado != 'cancelado'
         AND MONTH(t.fecha) = MONTH(CURDATE()) AND YEAR(t.fecha) = YEAR(CURDATE())
         GROUP BY m.id ORDER BY total DESC LIMIT 5"
    )->fetchAll();

    $topEspecialidades = $pdo->query(
        "SELECT e.nombre, COUNT(t.id) AS total
         FROM turno t
         JOIN medicos m ON m.id = t.id_medico
         JOIN `médico_especialidad` me ON me.id_medico = m.id
         JOIN especialidad e ON e.id = me.id_especialidad
         WHERE t.estado != 'cancelado'
         GROUP BY e.id ORDER BY total DESC LIMIT 6"
    )->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; }
        h2 { color: #2C3524; margin-bottom: 1.5rem; }
        h3 { color: #2C3524; margin-bottom: 1rem; font-size: 1rem; }

        .kpis { display: flex; gap: 1.2rem; margin-bottom: 2rem; flex-wrap: wrap; }
        .kpi { background: white; padding: 1.3rem 1.5rem; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); flex: 1; min-width: 150px; text-align: center; }
        .kpi .numero { font-size: 2.2rem; font-weight: bold; color: #2C3524; }
        .kpi .label  { color: #616A5A; font-size: 0.85rem; margin-top: 0.3rem; }
        .kpi.verde   .numero { color: #5C6B4E; }
        .kpi.rojo    .numero { color: #A66E65; }
        .kpi.azul    .numero { color: #4A7B9D; }
        .kpi.naranja .numero { color: #C4834A; }

        .row { display: flex; gap: 1.5rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
        .col { flex: 1; min-width: 280px; }
        .card { background: white; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); padding: 1.5rem; }

        .tabla-scroll { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.88rem; min-width: 400px; }
        th { background: #4E5940; color: white; padding: 0.7rem 0.8rem; text-align: left; white-space: nowrap; }
        td { padding: 0.65rem 0.8rem; border-bottom: 1px solid #ECF0F1; color: #2C3524; white-space: nowrap; }
        tr:last-child td { border-bottom: none; }
        tr:nth-child(even) td { background: #F8FAF8; }
        .empty { text-align: center; color: #78846E; font-style: italic; padding: 1.5rem; }

        .badge { padding: 0.2rem 0.6rem; border-radius: 20px; font-size: 0.76rem; font-weight: bold; }
        .badge.pendiente  { background: #EDE0C8; color: #6E5731; }
        .badge.confirmado { background: #D6E0CE; color: #3B4733; }
        .badge.realizado  { background: #E1E4E6; color: #5C646B; }
        .badge.cancelado  { background: #EADBD9; color: #7A4E48; }

        .barra-wrap { margin-bottom: 0.8rem; }
        .barra-label { display: flex; justify-content: space-between; font-size: 0.85rem; color: #616A5A; margin-bottom: 0.25rem; }
        .barra-bg { background: #ECF0F1; border-radius: 6px; height: 10px; overflow: hidden; }
        .barra-fill { height: 100%; border-radius: 6px; transition: width 0.4s; }
        .barra-fill.pendiente  { background: #C9A96E; }
        .barra-fill.confirmado { background: #7FAD6F; }
        .barra-fill.realizado  { background: #78846E; }
        .barra-fill.cancelado  { background: #C4897F; }
        .barra-fill.olive   { background: #4E5940; }
        .barra-fill.verde   { background: #7FAD6F; }
        .barra-fill.azul    { background: #7A9EBD; }
        .barra-fill.naranja { background: #C9A96E; }
        .barra-fill.gris    { background: #A0ADB8; }
        .barra-fill.rojo    { background: #C4897F; }

        .top-item { display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0; border-bottom: 1px solid #ECF0F1; font-size: 0.88rem; color: #2C3524; }
        .top-item:last-child { border-bottom: none; }
        .top-num { background: #4E5940; color: white; border-radius: 6px; padding: 0.15rem 0.55rem; font-size: 0.8rem; }

        .dia-label { font-size: 0.75rem; font-weight: bold; color: #78846E; margin: 0.6rem 0 0.2rem; text-transform: uppercase; letter-spacing: 0.05em; }
        .dia-label.hoy { color: #4E5940; }

        .btn { display: inline-block; background: #4E5940; color: white; padding: 0.65rem 1.4rem; border-radius: 8px; text-decoration: none; font-size: 0.9rem; margin-top: 1rem; }
        .btn:hover { background: #3B4430; }
        .btn-secundario { background: #78846E; }
        .btn-secundario:hover { background: #616A5A; }

        .rol-badge { background: #78846E; color: white; padding: 0.3rem 0.8rem; border-radius: 20px; font-size: 0.8rem; margin-left: 0.8rem; }
        .sin-permiso { background: #EADBD9; color: #7A4E48; padding: 0.7rem 1rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.9rem; }
        .fecha-hoy { color: #78846E; font-size: 0.9rem; font-weight: normal; margin-left: 0.5rem; }

        .seccion-titulo { color: #2C3524; font-size: 1.3rem; font-weight: bold; margin: 2rem 0 1.2rem; padding-top: 1.5rem; border-top: 2px solid #C4D2BB; display: flex; align-items: center; gap: 0.6rem; }
        .chart-barras { display: flex; align-items: flex-end; gap: 0.5rem; height: 140px; padding-top: 1rem; }
        .chart-col { display: flex; flex-direction: column; align-items: center; flex: 1; gap: 0.3rem; }
        .chart-bar { background: #4E5940; border-radius: 4px 4px 0 0; width: 100%; min-height: 4px; }
        .chart-bar:hover { background: #2C3524; }
        .chart-lbl { font-size: 0.7rem; color: #78846E; text-align: center; white-space: nowrap; }
        .chart-num { font-size: 0.72rem; color: #2C3524; font-weight: bold; }
        .rank { background: #4E5940; color: white; border-radius: 6px; padding: 0.1rem 0.5rem; font-size: 0.78rem; font-weight: bold; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">

        <?php if (isset($_GET['error']) && $_GET['error'] === 'sin_permiso'): ?>
            <div class="sin-permiso">No tenes permiso para acceder a esa seccion.</div>
        <?php endif; ?>

        <h2>
            <?php if ($rol === 'medico' && $nombre_medico): ?>
                Panel de Control — <?= htmlspecialchars($nombre_medico) ?>
                <span class="rol-badge">medico</span>
            <?php else: ?>
                Panel de Control
                <span class="rol-badge"><?= htmlspecialchars($_SESSION['usuario_rol']) ?></span>
            <?php endif; ?>
            <span class="fecha-hoy"><?= date('d/m/Y') ?></span>
        </h2>

        <!-- KPIs -->
        <div class="kpis">
            <div class="kpi">
                <div class="numero"><?= $turnosHoy ?></div>
                <div class="label">Turnos Hoy</div>
            </div>
            <div class="kpi naranja">
                <div class="numero"><?= $turnosPendientesHoy ?></div>
                <div class="label">Pendientes Hoy</div>
            </div>
            <div class="kpi verde">
                <div class="numero"><?= $turnosRealizados ?></div>
                <div class="label">Realizados este Mes</div>
            </div>
            <div class="kpi rojo">
                <div class="numero"><?= $turnosCancelados ?></div>
                <div class="label">Cancelados este Mes</div>
            </div>
            <?php if ($rol !== 'medico'): ?>
            <div class="kpi azul">
                <div class="numero"><?= $totalPacientes ?></div>
                <div class="label">Pacientes</div>
            </div>
            <div class="kpi verde">
                <div class="numero"><?= $totalMedicos ?></div>
                <div class="label">Medicos</div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Fila principal -->
        <div class="row">
            <div class="col" style="flex: 2; min-width: 340px;">
                <div class="card">
                    <h3>
                        Agenda de Hoy
                        <?php if ($rol === 'medico'): ?>
                            <span style="font-weight:normal; color:#78846E; font-size:0.85rem;">— tus turnos</span>
                        <?php endif; ?>
                    </h3>
                    <?php if (empty($agendaHoy)): ?>
                        <p class="empty">Sin turnos activos para hoy.</p>
                    <?php else: ?>
                    <div class="tabla-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Hora</th>
                                <th>Paciente</th>
                                <?php if ($rol !== 'medico'): ?><th>Medico</th><?php endif; ?>
                                <th>Especialidad</th>
                                <th>Cons.</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($agendaHoy as $t): ?>
                            <tr>
                                <td><?= substr($t['hora'], 0, 5) ?></td>
                                <td><?= htmlspecialchars($t['paciente']) ?></td>
                                <?php if ($rol !== 'medico'): ?>
                                <td><?= htmlspecialchars($t['medico']) ?></td>
                                <?php endif; ?>
                                <td><?= htmlspecialchars($t['especialidad'] ?? '-') ?></td>
                                <td>C<?= $t['consultorio'] ?> P<?= $t['piso'] ?></td>
                                <td><span class="badge <?= $t['estado'] ?>"><?= ucfirst($t['estado']) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    <?php endif; ?>
                    <a href="agenda.php" class="btn">Ver agenda completa</a>
                </div>
            </div>

            <div class="col" style="min-width: 220px;">
                <div class="card" style="margin-bottom: 1.5rem;">
                    <h3>Resumen del Mes</h3>
                    <?php
                    $totalMes = array_sum($resumenMes);
                    $estadosMes = ['pendiente'=>'Pendientes','confirmado'=>'Confirmados','realizado'=>'Realizados','cancelado'=>'Cancelados'];
                    foreach ($estadosMes as $key => $label):
                        $cant = $resumenMes[$key];
                        $pct  = $totalMes > 0 ? round($cant / $totalMes * 100) : 0;
                    ?>
                    <div class="barra-wrap">
                        <div class="barra-label">
                            <span><?= $label ?></span>
                            <span><?= $cant ?> (<?= $pct ?>%)</span>
                        </div>
                        <div class="barra-bg">
                            <div class="barra-fill <?= $key ?>" style="width: <?= $pct ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($rol === 'medico'): ?>
                <div class="card">
                    <h3>
                        Turnos esta semana
                        <span style="background:#4E5940;color:white;border-radius:20px;padding:0.1rem 0.5rem;font-size:0.75rem;margin-left:0.4rem;"><?= count($turnosSemana) ?></span>
                    </h3>
                    <?php if (empty($turnosSemana)): ?>
                        <p style="color:#78846E;font-style:italic;font-size:0.85rem;">Sin turnos esta semana.</p>
                    <?php else: ?>
                        <?php
                        $diaActual = '';
                        foreach ($turnosSemana as $t):
                            $dia   = date('d/m/Y', strtotime($t['fecha']));
                            $esHoy = $dia === date('d/m/Y');
                            if ($dia !== $diaActual):
                                $diaActual = $dia;
                                $nombreDia = $esHoy ? 'Hoy' : ($diasEs[date('l', strtotime($t['fecha']))] . ' ' . date('d/m', strtotime($t['fecha'])));
                        ?>
                        <div class="dia-label <?= $esHoy ? 'hoy' : '' ?>"><?= $nombreDia ?></div>
                        <?php endif; ?>
                        <div class="top-item">
                            <span><?= substr($t['hora'], 0, 5) ?> — <?= htmlspecialchars($t['paciente']) ?></span>
                            <span class="badge <?= $t['estado'] ?>"><?= ucfirst($t['estado']) ?></span>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Accesos rápidos -->
        <div style="margin-bottom:2rem;">
            <a href="agenda.php" class="btn btn-secundario">Agenda</a>
            <a href="buscador.php" class="btn btn-secundario" style="margin-left:0.8rem">Buscador</a>
            <?php if (in_array($rol, ['administrador', 'recepcionista'])): ?>
                <a href="reservar_turno.php" class="btn" style="margin-left:0.8rem">Reservar Turno</a>
            <?php endif; ?>
            <?php if ($rol === 'administrador'): ?>
                <a href="medicos.php" class="btn btn-secundario" style="margin-left:0.8rem">Gestionar Medicos</a>
            <?php endif; ?>
        </div>

        <!-- SECCIÓN REPORTES (solo admin) -->
        <?php if ($rol === 'administrador'): ?>
        <div class="seccion-titulo">
            <i class="fa-solid fa-chart-bar"></i> Reportes
        </div>

        <div class="row">
            <div class="col">
                <div class="card">
                    <h3><i class="fa-solid fa-calendar"></i> Turnos por mes (últimos 6 meses)</h3>
                    <?php $maxMes = max(array_column($turnosPorMes, 'total') ?: [1]); ?>
                    <div class="chart-barras">
                        <?php foreach ($turnosPorMes as $mes): ?>
                        <div class="chart-col">
                            <div class="chart-num"><?= $mes['total'] ?></div>
                            <div class="chart-bar" style="height:<?= round($mes['total'] / $maxMes * 110) ?>px"></div>
                            <div class="chart-lbl"><?= $mes['mes_label'] ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col">
                <div class="card">
                    <h3><i class="fa-solid fa-stethoscope"></i> Especialidades más demandadas</h3>
                    <?php
                    $maxEsp = !empty($topEspecialidades) ? $topEspecialidades[0]['total'] : 1;
                    $coloresEsp = ['olive','verde','azul','naranja','gris','rojo'];
                    foreach ($topEspecialidades as $i => $e):
                    ?>
                    <div class="barra-wrap">
                        <div class="barra-label">
                            <span><?= htmlspecialchars($e['nombre']) ?></span>
                            <strong><?= $e['total'] ?></strong>
                        </div>
                        <div class="barra-bg">
                            <div class="barra-fill <?= $coloresEsp[$i % count($coloresEsp)] ?>" style="width:<?= round($e['total']/$maxEsp*100) ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col">
                <div class="card">
                    <h3><i class="fa-solid fa-user-doctor"></i> Top médicos este mes</h3>
                    <?php if (empty($topMedicosReporte)): ?>
                        <p style="color:#78846E;font-style:italic;font-size:0.88rem;">Sin datos este mes.</p>
                    <?php else: ?>
                    <?php $maxMed = $topMedicosReporte[0]['total'] ?: 1; ?>
                    <?php foreach ($topMedicosReporte as $i => $m): ?>
                    <div class="barra-wrap">
                        <div class="barra-label">
                            <span><span class="rank"><?= $i+1 ?></span> &nbsp;<?= htmlspecialchars($m['nombre']) ?></span>
                            <strong><?= $m['total'] ?> turnos</strong>
                        </div>
                        <div class="barra-bg">
                            <div class="barra-fill olive" style="width:<?= round($m['total']/$maxMed*100) ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col">
                <div class="card">
                    <h3><i class="fa-solid fa-chart-pie"></i> Distribución total de estados</h3>
                    <?php
                    $estadosTotales = $pdo->query("SELECT estado, COUNT(*) AS total FROM turno GROUP BY estado")->fetchAll();
                    $totalEst = array_sum(array_column($estadosTotales, 'total')) ?: 1;
                    $coloresEst = ['pendiente'=>'naranja','confirmado'=>'verde','realizado'=>'gris','cancelado'=>'rojo'];
                    foreach ($estadosTotales as $e):
                        $pct = round($e['total'] / $totalEst * 100);
                        $col = $coloresEst[$e['estado']] ?? 'gris';
                    ?>
                    <div class="barra-wrap">
                        <div class="barra-label">
                            <span><?= ucfirst($e['estado']) ?></span>
                            <span><?= $e['total'] ?> (<?= $pct ?>%)</span>
                        </div>
                        <div class="barra-bg">
                            <div class="barra-fill <?= $col ?>" style="width:<?= $pct ?>%"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>
</body>
</html>