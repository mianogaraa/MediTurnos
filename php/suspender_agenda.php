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
// Redirigir paciente
if (($_SESSION['usuario_rol'] ?? '') === 'paciente') {
    header("Location: paciente_portal.php");
    exit;
}

$mensaje  = '';
$tipo     = '';
$afectados = [];

$medicos = $pdo->query("SELECT id, nombre FROM medicos ORDER BY nombre")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_medico = (int)($_POST['id_medico'] ?? 0);
    $fecha     = trim($_POST['fecha'] ?? '');

    // Validacion 1: campos completos
    if (!$id_medico || !$fecha) {
        $mensaje = 'Completa todos los campos.';
        $tipo    = 'error';
    }
    // Validacion 2: fecha no puede ser pasada
    elseif ($fecha < date('Y-m-d')) {
        $mensaje = 'No se puede suspender una fecha pasada.';
        $tipo    = 'error';
    }
    else {
        // Validacion 3: verificar que existan turnos pendientes
        $stmt = $pdo->prepare(
            "SELECT t.id, p.nombre AS paciente, p.dni, t.hora
             FROM turno t
             JOIN paciente p ON t.id_paciente = p.id
             WHERE t.id_medico = :id_medico
             AND t.fecha = :fecha
             AND t.estado = 'pendiente'"
        );
        $stmt->execute([':id_medico' => $id_medico, ':fecha' => $fecha]);
        $turnos_pendientes = $stmt->fetchAll();

        if (empty($turnos_pendientes)) {
            $mensaje = 'No hay turnos pendientes para ese medico en esa fecha. No hay nada que suspender.';
            $tipo    = 'aviso';
        } else {
            // TRANSACCION ACID
            try {
                $pdo->beginTransaction();

                // PASO 1: UPDATE masivo — cancelar todos los turnos pendientes
                $stmt1 = $pdo->prepare(
                    "UPDATE turno SET estado = 'cancelado'
                     WHERE id_medico = :id_medico
                     AND fecha = :fecha
                     AND estado = 'pendiente'"
                );
                $stmt1->execute([':id_medico' => $id_medico, ':fecha' => $fecha]);
                $cantidad = $stmt1->rowCount();

                if ($cantidad === 0) {
                    throw new Exception("No se pudo actualizar ningun turno.");
                }

                // PASO 2: INSERT en historial por cada paciente afectado
                $stmt2 = $pdo->prepare(
                    "INSERT INTO historial_turno (id_turno, estado_anterior, estado_nuevo, observacion)
                     VALUES (:id_turno, 'pendiente', 'cancelado', 'Ausencia de profesional')"
                );
                foreach ($turnos_pendientes as $t) {
                    $stmt2->execute([':id_turno' => $t['id']]);
                }

                // PASO 3: Registrar en agenda_bloqueada
                $stmt3 = $pdo->prepare(
                    "INSERT INTO agenda_bloqueada (id_medico, fecha, motivo)
                     VALUES (:id_medico, :fecha, 'Ausencia de profesional')"
                );
                $stmt3->execute([':id_medico' => $id_medico, ':fecha' => $fecha]);

                // Todo OK — confirmar
                $pdo->commit();

                $afectados = $turnos_pendientes;
                $mensaje   = "Agenda suspendida exitosamente. $cantidad turno(s) cancelado(s) y registrados en el historial.";
                $tipo      = 'exito';

            } catch (Exception $e) {
                // Algo fallo — revertir TODO
                $pdo->rollBack();
                $mensaje = 'Error critico: ' . $e->getMessage() . ' — Se revirtieron todos los cambios (rollBack).';
                $tipo    = 'error';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Suspender Agenda</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; } /* Fondo gris nord que no cansa la vista */
        .navbar { background: #4E5940; color: white; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; } /* Verde olivo mate */
        .navbar h1 { font-size: 1.3rem; }
        .navbar nav a { color: white; text-decoration: none; margin-right: 1rem; }
        .navbar a.btn-cerrar { background: #78846E; padding: 0.5rem 1rem; border-radius: 8px; color: white; text-decoration: none; } /* Verde suave */
        .container { padding: 2rem; max-width: 700px; margin: 0 auto; }
        h2 { color: #2C3524; margin-bottom: 0.5rem; } /* Título verde oliva muy oscuro */
        .subtitulo { color: #616A5A; font-size: 0.9rem; margin-bottom: 1.5rem; } /* Subtítulo en gris oliva */
        .card { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); margin-bottom: 1.5rem; } /* Tarjeta blanca limpia */
        .form-group { margin-bottom: 1.2rem; }
        label { display: block; margin-bottom: 0.4rem; color: #616A5A; font-size: 0.9rem; font-weight: bold; }
        select, input { width: 100%; padding: 0.7rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.95rem; color: #2C3524; } /* Bordes sutiles */
        button { width: 100%; padding: 0.9rem; background: #4E5940; color: white; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; margin-top: 0.5rem; } /* Botón principal olivo */
        button:hover { background: #3B4430; }
        .alerta { padding: 0.9rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; } /* Éxito verde salvia */
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; } /* Error terracota suave */
        .alerta.aviso { background: #EDE0C8; color: #6E5731; border: 1px solid #DFCCAA; } /* Aviso mostaza pastel */
        table { width: 100%; border-collapse: collapse; }
        th { background: #4E5940; color: white; padding: 0.7rem 1rem; text-align: left; font-size: 0.85rem; } /* Encabezado de tabla en olivo */
        td { padding: 0.7rem 1rem; border-bottom: 1px solid #DCE1E5; font-size: 0.9rem; color: #2C3524; }
        tr:nth-child(even) td { background: #F5F7F8; } /* Fila alterna gris sutil */
        .acid-info { background: #D6E0CE; border: 1px solid #4E5940; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; font-size: 0.88rem; color: #2C3524; } /* Bloque informativo adaptado */
        .volver { display: inline-block; margin-top: 1rem; color: #4E5940; text-decoration: none; font-size: 0.9rem; } /* Enlace en olivo */
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Suspender Agenda Medica</h2>
        <p class="subtitulo">Cancela masivamente todos los turnos pendientes de un medico en una fecha especifica.</p>


        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <div class="card">
            <form method="POST">
                <div class="form-group">
                    <label>Medico a suspender</label>
                    <select name="id_medico" required>
                        <option value="">-- Seleccionar medico --</option>
                        <?php foreach ($medicos as $m): ?>
                            <option value="<?= $m['id'] ?>" <?= (isset($_POST['id_medico']) && $_POST['id_medico'] == $m['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($m['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Fecha a suspender</label>
                    <input type="date" name="fecha" required value="<?= htmlspecialchars($_POST['fecha'] ?? '') ?>">
                </div>
                <button type="submit">Suspender Agenda</button>
            </form>
        </div>

        <?php if (!empty($afectados)): ?>
        <div class="card">
            <h3 style="color:#4E5940; margin-bottom:1rem;">Pacientes afectados notificados</h3>
            <table>
                <thead>
                    <tr>
                        <th>Turno #</th>
                        <th>Hora</th>
                        <th>Paciente</th>
                        <th>DNI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($afectados as $a): ?>
                    <tr>
                        <td>#<?= $a['id'] ?></td>
                        <td><?= $a['hora'] ?></td>
                        <td><?= htmlspecialchars($a['paciente']) ?></td>
                        <td><?= htmlspecialchars($a['dni']) ?></td>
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