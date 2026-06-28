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

$id_turno = (int)($_POST['id_turno'] ?? 0);

if (!$id_turno) {
    header("Location: paciente_portal.php?msg=Turno+invalido&tipo=error");
    exit;
}

// Verificar que el turno pertenece a este paciente
$stmt = $pdo->prepare(
    "SELECT t.id FROM turno t
     JOIN usuario u ON u.id_paciente = t.id_paciente
     WHERE t.id = ? AND u.id_usuario = ? AND t.estado IN ('pendiente','confirmado')"
);
$stmt->execute([$id_turno, $_SESSION['usuario_id']]);

if (!$stmt->fetch()) {
    header("Location: paciente_portal.php?msg=No+tenes+permiso+para+cancelar+ese+turno&tipo=error");
    exit;
}

try {
    $stmt = $pdo->prepare("CALL CancelarTurno(:id)");
    $stmt->execute([':id' => $id_turno]);
    header("Location: paciente_portal.php?msg=Turno+cancelado+correctamente&tipo=exito");
} catch (PDOException $e) {
    header("Location: paciente_portal.php?msg=Error+al+cancelar&tipo=error");
}
exit;