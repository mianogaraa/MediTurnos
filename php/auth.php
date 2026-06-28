<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit;
}

function verificarRol(...$roles_permitidos) {
    $rol_usuario = strtolower($_SESSION['usuario_rol']);
    $roles_lower = array_map('strtolower', $roles_permitidos);
    if (!in_array($rol_usuario, $roles_lower)) {
        header("Location: error.php");
        exit;
    }
}