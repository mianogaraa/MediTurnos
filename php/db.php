<?php
define('DB_HOST', 'localhost');
define('DB_NAME', 'mediturnos');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}

// Auto-completar estados de turnos vencidos
$pdo->exec("UPDATE turno SET estado = 'realizado' WHERE estado = 'confirmado' AND CONCAT(fecha, ' ', hora) < NOW()");
$pdo->exec("UPDATE turno SET estado = 'cancelado', motivo_cancelacion = 'Turno no confirmado por el médico' WHERE estado = 'pendiente' AND CONCAT(fecha, ' ', hora) < NOW()");