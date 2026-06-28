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

if (($_SESSION['usuario_rol'] ?? '') === 'paciente') {
    header("Location: paciente_portal.php");
    exit;
}

$rol = $_SESSION['usuario_rol'];

$busqueda   = trim($_GET['q']    ?? '');
$tipo       = $_GET['tipo']      ?? 'paciente';

// Si es médico, forzar tipo paciente siempre
if ($rol === 'medico') {
    $tipo = 'paciente';
}

$resultados = [];

if ($busqueda !== '') {
    if ($tipo === 'paciente') {
        $stmt = $pdo->prepare(
            "SELECT p.id, p.nombre, p.dni, p.telefono, p.email,
                    COUNT(t.id) AS total_turnos
             FROM paciente p
             LEFT JOIN turno t ON t.id_paciente = p.id
             WHERE p.dni LIKE :q1 OR p.nombre LIKE :q2
             GROUP BY p.id
             ORDER BY p.nombre"
        );
        $stmt->execute([':q1' => '%' . $busqueda . '%', ':q2' => '%' . $busqueda . '%']);
    } else {
        $stmt = $pdo->prepare(
            "SELECT m.id, m.nombre, m.matricula, m.telefono, m.email,
                    e.nombre AS especialidad
             FROM medicos m
             LEFT JOIN `médico_especialidad` me ON me.id_medico = m.id
             LEFT JOIN especialidad e ON e.id = me.id_especialidad
             WHERE m.nombre LIKE :q1 OR m.matricula LIKE :q2
             ORDER BY m.nombre"
        );
        $stmt->execute([':q1' => '%' . $busqueda . '%', ':q2' => '%' . $busqueda . '%']);
    }
    $resultados = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Buscador</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .navbar { background: #4E5940; color: white; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .navbar h1 { font-size: 1.3rem; }
        .navbar a { color: white; text-decoration: none; background: #78846E; padding: 0.5rem 1rem; border-radius: 8px; }
        .navbar nav a { background: none; margin-right: 1rem; }
        .container { padding: 2rem; }
        h2 { color: #2C3524; margin-bottom: 1.5rem; }
        .buscador { background: white; padding: 1.2rem 1.5rem; border-radius: 12px; display: flex; gap: 1rem; align-items: flex-end; margin-bottom: 1.5rem; flex-wrap: wrap; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
        .buscador label { display: block; font-size: 0.85rem; color: #616A5A; margin-bottom: 0.3rem; font-weight: bold; }
        .buscador input { padding: 0.6rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.9rem; width: 280px; color: #2C3524; }
        .buscador input:focus { border-color: #4E5940; outline: none; }
        .buscador select { padding: 0.6rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.9rem; color: #2C3524; }
        .buscador button { background: #4E5940; color: white; border: none; padding: 0.65rem 1.5rem; border-radius: 8px; cursor: pointer; font-size: 0.9rem; }
        .buscador button:hover { background: #2C3524; }
        .resumen { color: #616A5A; font-size: 0.9rem; margin-bottom: 1rem; }
        table { width: 100%; border-collapse: collapse; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
        th { background: #4E5940; color: white; padding: 0.9rem 1rem; text-align: left; font-size: 0.85rem; }
        td { padding: 0.8rem 1rem; border-bottom: 1px solid #DCE1E5; color: #2C3524; font-size: 0.9rem; }
        tr:nth-child(even) td { background: #F5F7F8; }
        tr:hover td { background: #E8EDE8; }
        .empty { text-align: center; padding: 2rem; color: #78846E; font-style: italic; }
        .btn-ver { background: #4E5940; color: white; padding: 0.3rem 0.8rem; border-radius: 6px; text-decoration: none; font-size: 0.8rem; }
        .btn-ver:hover { background: #3B4430; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Buscador</h2>

        <form method="GET" class="buscador">
            <div>
                <label>Buscar</label>
                <input type="text" name="q" value="<?= htmlspecialchars($busqueda) ?>" placeholder="DNI, nombre, matricula...">
            </div>
            <?php if ($rol !== 'medico'): ?>
            <div>
                <label>Tipo</label>
                <select name="tipo">
                    <option value="paciente" <?= $tipo === 'paciente' ? 'selected' : '' ?>>Paciente</option>
                    <option value="medico"   <?= $tipo === 'medico'   ? 'selected' : '' ?>>Medico</option>
                </select>
            </div>
            <?php else: ?>
            <input type="hidden" name="tipo" value="paciente">
            <?php endif; ?>
            <button type="submit">Buscar</button>
        </form>

        <?php if ($busqueda !== ''): ?>
            <p class="resumen"><?= count($resultados) ?> resultado(s) para "<?= htmlspecialchars($busqueda) ?>"</p>

            <?php if ($tipo === 'paciente'): ?>
            <table>
                <thead>
                    <tr>
                        <th>Nombre</th><th>DNI</th><th>Telefono</th><th>Email</th><th>Total Turnos</th><th>Historial</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($resultados)): ?>
                        <tr><td colspan="6" class="empty">Sin resultados.</td></tr>
                    <?php else: ?>
                        <?php foreach ($resultados as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars($r['nombre']) ?></td>
                            <td><?= htmlspecialchars($r['dni']) ?></td>
                            <td><?= htmlspecialchars($r['telefono'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($r['email'] ?? '-') ?></td>
                            <td><?= $r['total_turnos'] ?></td>
                            <td><a href="historial.php?id=<?= $r['id'] ?>" class="btn-ver">Ver historial</a></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Nombre</th><th>Matricula</th><th>Especialidad</th><th>Telefono</th><th>Email</th><th>Agenda</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($resultados)): ?>
                        <tr><td colspan="6" class="empty">Sin resultados.</td></tr>
                    <?php else: ?>
                        <?php foreach ($resultados as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars($r['nombre']) ?></td>
                            <td><?= htmlspecialchars($r['matricula']) ?></td>
                            <td><?= htmlspecialchars($r['especialidad'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($r['telefono'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($r['email'] ?? '-') ?></td>
                            <td><a href="agenda.php?id_medico=<?= $r['id'] ?>" class="btn-ver">Ver agenda</a></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>