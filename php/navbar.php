<?php
$rol = $_SESSION['usuario_rol'] ?? '';

$pendientes_count = 0;
if (in_array(strtolower($rol), ['administrador', 'recepcionista'])) {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM registro_pendiente WHERE estado = 'pendiente'");
        $pendientes_count = $stmt->fetchColumn();
    } catch (Exception $e) { }
}
?>
<style>
    .navbar {
        background: #4E5940;
        color: white;
        padding: 1rem 2rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: nowrap;
    }
    .navbar h1 { font-size: 1.3rem; white-space: nowrap; }
    .navbar nav { display: flex; align-items: center; gap: 0.3rem; flex-wrap: nowrap; }
    .navbar nav a {
        color: white;
        text-decoration: none;
        font-size: 0.88rem;
        padding: 0.4rem 0.7rem;
        border-radius: 6px;
        white-space: nowrap;
        transition: background 0.15s;
    }
    .navbar nav a:hover { background: rgba(255,255,255,0.12); }

    .navbar-right { display: flex; align-items: center; gap: 0.5rem; }
    .btn-cerrar, .btn-password {
        color: white;
        text-decoration: none;
        background: #78846E;
        padding: 0.5rem 1rem;
        border-radius: 8px;
        font-size: 0.88rem;
        white-space: nowrap;
    }
    .btn-cerrar:hover, .btn-password:hover { background: #616A5A; }

    /* Dropdown */
    .dropdown { position: relative; display: inline-block; }
    .dropdown-btn {
        color: white;
        cursor: pointer;
        font-size: 0.88rem;
        padding: 0.4rem 0.7rem;
        border-radius: 6px;
        white-space: nowrap;
        transition: background 0.15s;
        user-select: none;
    }
    .dropdown-btn:hover { background: rgba(255,255,255,0.12); }
    .dropdown-menu {
        display: none;
        position: absolute;
        top: calc(100% + 0.4rem);
        left: 0;
        background: #2C3524;
        border-radius: 10px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.25);
        min-width: 170px;
        z-index: 999;
        overflow: hidden;
    }
    .dropdown-menu a {
        display: block !important;
        padding: 0.65rem 1rem !important;
        color: white !important;
        text-decoration: none !important;
        font-size: 0.88rem !important;
        background: none !important;
        border-bottom: 1px solid rgba(255,255,255,0.07);
        border-radius: 0 !important;
        transition: background 0.15s !important;
    }
    .dropdown-menu a:last-child { border-bottom: none; }
    .dropdown-menu a:hover { background: rgba(255,255,255,0.12) !important; }
    .dropdown:hover .dropdown-menu { display: block; }

    .badge-count {
        background: #A66E65;
        color: white;
        border-radius: 20px;
        padding: 0.1rem 0.45rem;
        font-size: 0.72rem;
        margin-left: 0.3rem;
    }
</style>

<div class="navbar">
    <h1>MediTurnos</h1>
    <nav>
        <?php if (strtolower($rol) === 'paciente'): ?>
            <a href="paciente_portal.php">Mi Portal</a>

        <?php else: ?>
            <a href="dashboard.php">Dashboard</a>
            <a href="agenda.php">Agenda</a>
            <a href="buscador.php">Buscador</a>

            <?php if (in_array(strtolower($rol), ['administrador', 'recepcionista'])): ?>
                <div class="dropdown">
                    <span class="dropdown-btn">Turnos ▾</span>
                    <div class="dropdown-menu">
                        <a href="reservar_turno.php">Reservar</a>
                        <a href="modificar_turno.php">Modificar</a>
                        <a href="cancelar_turno.php">Cancelar</a>
                        <a href="suspender_agenda.php">Suspender</a>
                    </div>
                </div>
                <a href="aprobar_pacientes.php" style="position:relative">
                    Pendientes
                    <?php if ($pendientes_count > 0): ?>
                        <span class="badge-count"><?= $pendientes_count ?></span>
                    <?php endif; ?>
                </a>
            <?php endif; ?>

            <?php if (strtolower($rol) === 'administrador'): ?>
                <div class="dropdown">
                    <span class="dropdown-btn">Admin ▾</span>
                    <div class="dropdown-menu">
                        <a href="medicos.php">Medicos</a>
                        <a href="alta_medico.php">+ Médico</a>
                        <a href="abm.php">ABM</a>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </nav>

    <div class="navbar-right">
        <a href="cambiar_password.php" class="btn-password">Mi Contraseña</a>
        <a href="logout.php" class="btn-cerrar">Cerrar Sesion</a>
    </div>
</div>