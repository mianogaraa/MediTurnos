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

// Dar de baja — redirige a página de gestión de turnos
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['baja_id'])) {
    $id = (int)$_POST['baja_id'];
    $pdo->prepare("UPDATE usuario SET activo = 0 WHERE id_medico = ?")->execute([$id]);
    header("Location: turnos_baja_medico.php?id_medico=$id");
    exit;
}

// Reactivar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reactivar_id'])) {
    $id = (int)$_POST['reactivar_id'];
    try {
        $pdo->prepare("UPDATE usuario SET activo = 1 WHERE id_medico = ?")->execute([$id]);
        $mensaje = 'Médico reactivado correctamente.';
        $tipo    = 'exito';
    } catch (Exception $e) {
        $mensaje = 'Error: ' . $e->getMessage();
        $tipo    = 'error';
    }
}

$medicos = $pdo->query(
    "SELECT m.id, m.nombre, m.matricula, m.telefono, m.email,
            e.nombre AS especialidad,
            COUNT(t.id) AS turnos_mes,
            COALESCE(u.activo, 1) AS activo
     FROM medicos m
     LEFT JOIN `médico_especialidad` me ON me.id_medico = m.id
     LEFT JOIN especialidad e ON e.id = me.id_especialidad
     LEFT JOIN turno t ON t.id_medico = m.id
         AND MONTH(t.fecha) = MONTH(CURDATE())
         AND YEAR(t.fecha) = YEAR(CURDATE())
         AND t.estado != 'cancelado'
     LEFT JOIN usuario u ON u.id_medico = m.id
     GROUP BY m.id
     ORDER BY m.nombre"
)->fetchAll();

$horarios = $pdo->query(
    "SELECT id_medico, dia_semana, hora_inicio, hora_fin
     FROM horario_medico ORDER BY dia_semana ASC"
)->fetchAll();

$horariosPorMedico = [];
foreach ($horarios as $h) {
    $horariosPorMedico[$h['id_medico']][] = $h;
}

$diasEs = [0=>'Lun',1=>'Mar',2=>'Mie',3=>'Jue',4=>'Vie',5=>'Sab',6=>'Dom'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Medicos</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; }
        h2 { color: #2C3524; margin-bottom: 0.4rem; }
        .subtitulo { color: #78846E; font-size: 0.9rem; margin-bottom: 1.5rem; }
        .resumen { color: #616A5A; font-size: 0.9rem; margin-bottom: 1.2rem; }
        .grilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.2rem; }
        .card { background: white; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); overflow: hidden; display: flex; flex-direction: column; transition: box-shadow 0.2s; }
        .card:hover { box-shadow: 0 8px 25px rgba(0,0,0,0.1); }
        .card.inactivo { opacity: 0.6; }
        .card-header { background: #4E5940; padding: 1rem 1.2rem; display: flex; justify-content: space-between; align-items: flex-start; }
        .card-header .nombre { color: white; font-size: 1rem; font-weight: bold; }
        .card-header .matricula { color: #C4D2BB; font-size: 0.8rem; margin-top: 0.2rem; }
        .badge-esp      { background: #78846E; color: white; padding: 0.2rem 0.6rem; border-radius: 20px; font-size: 0.75rem; white-space: nowrap; }
        .badge-inactivo { background: #A66E65; color: white; padding: 0.2rem 0.6rem; border-radius: 20px; font-size: 0.75rem; }
        .card-body { padding: 1rem 1.2rem; flex: 1; }
        .info-row { display: flex; gap: 0.5rem; align-items: center; font-size: 0.85rem; color: #616A5A; margin-bottom: 0.4rem; }
        .info-row span { color: #2C3524; }
        .horarios-titulo { font-size: 0.78rem; font-weight: bold; color: #78846E; margin: 0.8rem 0 0.4rem; text-transform: uppercase; letter-spacing: 0.05em; }
        .horarios-lista { display: flex; flex-wrap: wrap; gap: 0.4rem; }
        .horario-chip { background: #F0F4EE; border: 1px solid #C4D2BB; border-radius: 6px; padding: 0.25rem 0.55rem; font-size: 0.78rem; color: #4E5940; }
        .sin-horario { font-size: 0.82rem; color: #aaa; font-style: italic; }
        .card-footer { padding: 0.8rem 1.2rem; border-top: 1px solid #ECF0F1; display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
        .turnos-mes { font-size: 0.82rem; color: #78846E; }
        .turnos-mes strong { color: #2C3524; font-size: 1rem; }
        .acciones { display: flex; gap: 0.4rem; flex-wrap: wrap; }
        .btn-sm { padding: 0.35rem 0.75rem; border-radius: 8px; font-size: 0.8rem; font-weight: bold; text-decoration: none; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 0.3rem; transition: opacity 0.15s; }
        .btn-sm:hover { opacity: 0.85; }
        .btn-agenda    { background: #4E5940; color: white; }
        .btn-editar    { background: #C4D2BB; color: #2C3524; }
        .btn-baja      { background: #EADBD9; color: #7A4E48; }
        .btn-reactivar { background: #D6E0CE; color: #3B4733; }
        .alerta { padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Gestion de Medicos</h2>
        <p class="subtitulo">Personal medico — horarios y actividad del mes</p>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <p class="resumen"><?= count($medicos) ?> medico(s) registrado(s)</p>

        <div class="grilla">
            <?php foreach ($medicos as $m): ?>
            <div class="card <?= $m['activo'] ? '' : 'inactivo' ?>">
                <div class="card-header">
                    <div>
                        <div class="nombre"><?= htmlspecialchars($m['nombre']) ?></div>
                        <div class="matricula">Mat. <?= htmlspecialchars($m['matricula']) ?></div>
                    </div>
                    <?php if (!$m['activo']): ?>
                        <span class="badge-inactivo">Inactivo</span>
                    <?php elseif ($m['especialidad']): ?>
                        <span class="badge-esp"><?= htmlspecialchars($m['especialidad']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="card-body">
                    <?php if ($m['telefono']): ?>
                    <div class="info-row">Tel: <span><?= htmlspecialchars($m['telefono']) ?></span></div>
                    <?php endif; ?>
                    <?php if ($m['email']): ?>
                    <div class="info-row">Email: <span><?= htmlspecialchars($m['email']) ?></span></div>
                    <?php endif; ?>

                    <div class="horarios-titulo">Horarios de atencion</div>
                    <?php if (!empty($horariosPorMedico[$m['id']])): ?>
                    <div class="horarios-lista">
                        <?php foreach ($horariosPorMedico[$m['id']] as $h): ?>
                        <span class="horario-chip">
                            <?= $diasEs[$h['dia_semana']] ?? $h['dia_semana'] ?>
                            <?= substr($h['hora_inicio'], 0, 5) ?>–<?= substr($h['hora_fin'], 0, 5) ?>
                        </span>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <span class="sin-horario">Sin horarios cargados</span>
                    <?php endif; ?>
                </div>

                <div class="card-footer">
                    <div class="turnos-mes">
                        <strong><?= $m['turnos_mes'] ?></strong> turnos este mes
                    </div>
                    <div class="acciones">
                        <a href="agenda.php?id_medico=<?= $m['id'] ?>" class="btn-sm btn-agenda">
                            <i class="fa-solid fa-calendar"></i> Agenda
                        </a>
                        <a href="editar_medico.php?id=<?= $m['id'] ?>" class="btn-sm btn-editar">
                            <i class="fa-solid fa-pen"></i> Editar
                        </a>
                        <?php if ($m['activo']): ?>
                        <form method="POST" onsubmit="return confirm('¿Dar de baja a <?= htmlspecialchars($m['nombre']) ?>? Se mostraran sus turnos pendientes para que puedas gestionarlos.')">
                            <input type="hidden" name="baja_id" value="<?= $m['id'] ?>">
                            <button type="submit" class="btn-sm btn-baja">
                                <i class="fa-solid fa-user-slash"></i> Baja
                            </button>
                        </form>
                        <?php else: ?>
                        <form method="POST" onsubmit="return confirm('¿Reactivar a <?= htmlspecialchars($m['nombre']) ?>?')">
                            <input type="hidden" name="reactivar_id" value="<?= $m['id'] ?>">
                            <button type="submit" class="btn-sm btn-reactivar">
                                <i class="fa-solid fa-user-check"></i> Reactivar
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</body>
</html>