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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_reg = (int)($_POST['id_reg'] ?? 0);
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'aprobar') {
        $stmt = $pdo->prepare("SELECT * FROM registro_pendiente WHERE id = ? AND estado = 'pendiente'");
        $stmt->execute([$id_reg]);
        $reg = $stmt->fetch();

        if ($reg) {
            try {
                $pdo->beginTransaction();

                $stmtP = $pdo->prepare(
                    "INSERT INTO paciente (nombre, dni, telefono, email, id_obra_social) VALUES (?, ?, ?, ?, ?)"
                );
                $stmtP->execute([$reg['nombre'], $reg['dni'], $reg['telefono'], $reg['email'], $reg['id_obra_social'] ?? null]);
                $id_paciente = $pdo->lastInsertId();

                $stmtRol = $pdo->prepare("SELECT id_rol FROM rol WHERE LOWER(nombre) = 'paciente'");
                $stmtRol->execute();
                $id_rol = $stmtRol->fetchColumn();

                $stmtU = $pdo->prepare(
                    "INSERT INTO usuario (dni_username, password_hash, id_rol, id_paciente, activo) VALUES (?, ?, ?, ?, 1)"
                );
                $stmtU->execute([$reg['dni'], $reg['password_hash'], $id_rol, $id_paciente]);

                $pdo->prepare("UPDATE registro_pendiente SET estado = 'aprobado' WHERE id = ?")->execute([$id_reg]);

                $pdo->commit();
                $mensaje = "Paciente {$reg['nombre']} aprobado. Ya puede iniciar sesión.";
                $tipo    = 'exito';

            } catch (PDOException $e) {
                $pdo->rollBack();
                $mensaje = 'Error al aprobar: ' . $e->getMessage();
                $tipo    = 'error';
            }
        }

    } elseif ($accion === 'rechazar') {
        $pdo->prepare("UPDATE registro_pendiente SET estado = 'rechazado' WHERE id = ?")->execute([$id_reg]);
        $mensaje = 'Solicitud rechazada.';
        $tipo    = 'aviso';
    }
}

$pendientes = $pdo->query(
    "SELECT rp.*, os.nombre AS obra_social_nombre
     FROM registro_pendiente rp
     LEFT JOIN obra_social os ON os.id = rp.id_obra_social
     WHERE rp.estado = 'pendiente'
     ORDER BY rp.fecha_solicitud ASC"
)->fetchAll();

$historial = $pdo->query(
    "SELECT rp.*, os.nombre AS obra_social_nombre
     FROM registro_pendiente rp
     LEFT JOIN obra_social os ON os.id = rp.id_obra_social
     WHERE rp.estado != 'pendiente'
     ORDER BY rp.fecha_solicitud DESC LIMIT 10"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Aprobar Pacientes</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; max-width: 960px; margin: 0 auto; }
        h2 { color: #2C3524; margin-bottom: 0.4rem; }
        .subtitulo { color: #78846E; font-size: 0.9rem; margin-bottom: 1.5rem; }
        h3 { color: #2C3524; margin-bottom: 1rem; font-size: 1rem; }
        .alerta { padding: 0.9rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        .alerta.aviso { background: #EDE0C8; color: #6E5731; border: 1px solid #DFCCAA; }
        .card { background: white; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); margin-bottom: 1.5rem; overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #4E5940; color: white; padding: 0.8rem 1rem; text-align: left; font-size: 0.85rem; }
        td { padding: 0.8rem 1rem; border-bottom: 1px solid #DCE1E5; color: #2C3524; font-size: 0.88rem; }
        tr:last-child td { border-bottom: none; }
        tr:nth-child(even) td { background: #F8FAF8; }
        .empty { text-align: center; padding: 2rem; color: #78846E; font-style: italic; }
        .acciones { display: flex; gap: 0.5rem; }
        .btn-aprobar  { background: #5C6B4E; color: white; border: none; padding: 0.35rem 0.8rem; border-radius: 6px; cursor: pointer; font-size: 0.82rem; font-weight: bold; }
        .btn-aprobar:hover  { background: #4E5940; }
        .btn-rechazar { background: #A66E65; color: white; border: none; padding: 0.35rem 0.8rem; border-radius: 6px; cursor: pointer; font-size: 0.82rem; font-weight: bold; }
        .btn-rechazar:hover { background: #8B5E56; }
        .badge { padding: 0.2rem 0.6rem; border-radius: 20px; font-size: 0.76rem; font-weight: bold; }
        .badge.aprobado  { background: #D6E0CE; color: #3B4733; }
        .badge.rechazado { background: #EADBD9; color: #7A4E48; }
        .badge.pendiente { background: #EDE0C8; color: #6E5731; }
        .contador { background: #A66E65; color: white; border-radius: 20px; padding: 0.15rem 0.6rem; font-size: 0.78rem; margin-left: 0.5rem; }
        .os-chip { background: #F0F4EE; border: 1px solid #C4D2BB; border-radius: 20px; padding: 0.15rem 0.55rem; font-size: 0.78rem; color: #4E5940; }
        .volver { display: inline-block; margin-top: 1rem; color: #4E5940; text-decoration: none; font-size: 0.9rem; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Aprobar Pacientes
            <?php if (count($pendientes) > 0): ?>
                <span class="contador"><?= count($pendientes) ?> pendiente(s)</span>
            <?php endif; ?>
        </h2>
        <p class="subtitulo">Solicitudes de registro enviadas por pacientes nuevos.</p>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <div class="card">
            <table>
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Nombre</th>
                        <th>DNI</th>
                        <th>Telefono</th>
                        <th>Email</th>
                        <th>Obra Social</th>
                        <th>Accion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pendientes)): ?>
                        <tr><td colspan="7" class="empty">No hay solicitudes pendientes.</td></tr>
                    <?php else: ?>
                        <?php foreach ($pendientes as $r): ?>
                        <tr>
                            <td><?= date('d/m/Y H:i', strtotime($r['fecha_solicitud'])) ?></td>
                            <td><?= htmlspecialchars($r['nombre']) ?></td>
                            <td><?= htmlspecialchars($r['dni']) ?></td>
                            <td><?= htmlspecialchars($r['telefono'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($r['email'] ?? '-') ?></td>
                            <td>
                                <?php if ($r['obra_social_nombre']): ?>
                                    <span class="os-chip"><?= htmlspecialchars($r['obra_social_nombre']) ?></span>
                                <?php else: ?>
                                    <span style="color:#aaa;font-size:0.82rem">Particular</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="acciones">
                                    <form method="POST">
                                        <input type="hidden" name="id_reg" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="accion" value="aprobar">
                                        <button type="submit" class="btn-aprobar">Aprobar</button>
                                    </form>
                                    <form method="POST" onsubmit="return confirm('¿Rechazar esta solicitud?')">
                                        <input type="hidden" name="id_reg" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="accion" value="rechazar">
                                        <button type="submit" class="btn-rechazar">Rechazar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($historial)): ?>
        <h3>Historial reciente</h3>
        <div class="card">
            <table>
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Nombre</th>
                        <th>DNI</th>
                        <th>Obra Social</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historial as $r): ?>
                    <tr>
                        <td><?= date('d/m/Y', strtotime($r['fecha_solicitud'])) ?></td>
                        <td><?= htmlspecialchars($r['nombre']) ?></td>
                        <td><?= htmlspecialchars($r['dni']) ?></td>
                        <td>
                            <?php if ($r['obra_social_nombre']): ?>
                                <span class="os-chip"><?= htmlspecialchars($r['obra_social_nombre']) ?></span>
                            <?php else: ?>
                                <span style="color:#aaa;font-size:0.82rem">Particular</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= $r['estado'] ?>"><?= ucfirst($r['estado']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <a href="dashboard.php" class="volver">← Volver al Dashboard</a>
    </div>
</body>
</html>