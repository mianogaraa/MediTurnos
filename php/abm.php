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
$tab     = $_GET['tab'] ?? 'especialidades';

// ── ESPECIALIDADES ──────────────────────────────────────────
if ($tab === 'especialidades') {
    if (isset($_POST['nueva_esp'])) {
        $nombre = trim($_POST['nombre'] ?? '');
        if ($nombre) {
            try {
                $pdo->prepare("INSERT INTO especialidad (nombre) VALUES (?)")->execute([$nombre]);
                $mensaje = "Especialidad '$nombre' agregada.";
                $tipo    = 'exito';
            } catch (Exception $e) {
                $mensaje = 'Error: ' . $e->getMessage();
                $tipo    = 'error';
            }
        }
    }
    if (isset($_POST['editar_esp'])) {
        $id     = (int)$_POST['id'];
        $nombre = trim($_POST['nombre'] ?? '');
        if ($nombre && $id) {
            $pdo->prepare("UPDATE especialidad SET nombre = ? WHERE id = ?")->execute([$nombre, $id]);
            $mensaje = 'Especialidad actualizada.';
            $tipo    = 'exito';
        }
    }
    if (isset($_GET['del_esp'])) {
        $id = (int)$_GET['del_esp'];
        try {
            $pdo->prepare("DELETE FROM especialidad WHERE id = ?")->execute([$id]);
            $mensaje = 'Especialidad eliminada.';
            $tipo    = 'exito';
        } catch (Exception $e) {
            $mensaje = 'No se puede eliminar: está siendo usada por un médico.';
            $tipo    = 'error';
        }
    }
}

// ── CONSULTORIOS ────────────────────────────────────────────
if ($tab === 'consultorios') {
    if (isset($_POST['nuevo_cons'])) {
        $numero = trim($_POST['numero'] ?? '');
        $piso   = trim($_POST['piso']   ?? '');
        if ($numero && $piso) {
            try {
                $pdo->prepare("INSERT INTO consultorio (numero, piso) VALUES (?, ?)")->execute([$numero, $piso]);
                $mensaje = "Consultorio C$numero - Piso $piso agregado.";
                $tipo    = 'exito';
            } catch (Exception $e) {
                $mensaje = 'Error: ' . $e->getMessage();
                $tipo    = 'error';
            }
        }
    }
    if (isset($_POST['editar_cons'])) {
        $id     = (int)$_POST['id'];
        $numero = trim($_POST['numero'] ?? '');
        $piso   = trim($_POST['piso']   ?? '');
        if ($id && $numero && $piso) {
            $pdo->prepare("UPDATE consultorio SET numero = ?, piso = ? WHERE id = ?")->execute([$numero, $piso, $id]);
            $mensaje = 'Consultorio actualizado.';
            $tipo    = 'exito';
        }
    }
    if (isset($_GET['del_cons'])) {
        $id = (int)$_GET['del_cons'];
        try {
            $pdo->prepare("DELETE FROM consultorio WHERE id = ?")->execute([$id]);
            $mensaje = 'Consultorio eliminado.';
            $tipo    = 'exito';
        } catch (Exception $e) {
            $mensaje = 'No se puede eliminar: está asignado a un médico.';
            $tipo    = 'error';
        }
    }
}

// ── OBRAS SOCIALES ──────────────────────────────────────────
if ($tab === 'obras_sociales') {
    if (isset($_POST['nueva_os'])) {
        $nombre = trim($_POST['nombre'] ?? '');
        $codigo = trim($_POST['codigo'] ?? '');
        if ($nombre) {
            try {
                $pdo->prepare("INSERT INTO obra_social (nombre, codigo) VALUES (?, ?)")->execute([$nombre, $codigo]);
                $mensaje = "Obra social '$nombre' agregada.";
                $tipo    = 'exito';
            } catch (Exception $e) {
                $mensaje = 'Error: ' . $e->getMessage();
                $tipo    = 'error';
            }
        }
    }
    if (isset($_POST['editar_os'])) {
        $id     = (int)$_POST['id'];
        $nombre = trim($_POST['nombre'] ?? '');
        $codigo = trim($_POST['codigo'] ?? '');
        if ($id && $nombre) {
            $pdo->prepare("UPDATE obra_social SET nombre = ?, codigo = ? WHERE id = ?")->execute([$nombre, $codigo, $id]);
            $mensaje = 'Obra social actualizada.';
            $tipo    = 'exito';
        }
    }
    if (isset($_GET['del_os'])) {
        $id = (int)$_GET['del_os'];
        try {
            $pdo->prepare("DELETE FROM obra_social WHERE id = ?")->execute([$id]);
            $mensaje = 'Obra social eliminada.';
            $tipo    = 'exito';
        } catch (Exception $e) {
            $mensaje = 'No se puede eliminar: está siendo usada por pacientes.';
            $tipo    = 'error';
        }
    }
}

// Cargar datos
$especialidades = $pdo->query("SELECT * FROM especialidad ORDER BY nombre")->fetchAll();
$consultorios   = $pdo->query("SELECT * FROM consultorio ORDER BY numero")->fetchAll();
$obras_sociales = $pdo->query("SELECT * FROM obra_social ORDER BY nombre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — ABM</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .container { padding: 2rem; max-width: 900px; margin: 0 auto; }
        h2 { color: #2C3524; margin-bottom: 0.4rem; }
        .subtitulo { color: #78846E; font-size: 0.9rem; margin-bottom: 1.5rem; }

        /* Tabs */
        .tabs { display: flex; gap: 0.5rem; margin-bottom: 1.5rem; flex-wrap: wrap; }
        .tab { padding: 0.6rem 1.4rem; border-radius: 25px; text-decoration: none; font-size: 0.88rem; font-weight: bold; border: 2px solid #C4D2BB; color: #616A5A; transition: all 0.15s; }
        .tab:hover { border-color: #4E5940; color: #4E5940; }
        .tab.activo { background: #4E5940; border-color: #4E5940; color: white; }

        /* Card */
        .card { background: white; border-radius: 14px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); padding: 1.5rem; margin-bottom: 1.5rem; }
        .card h3 { color: #4E5940; font-size: 0.95rem; margin-bottom: 1.2rem; border-bottom: 2px solid #ECEFF1; padding-bottom: 0.6rem; display: flex; align-items: center; gap: 0.5rem; }

        /* Formulario inline */
        .form-inline { display: flex; gap: 0.7rem; flex-wrap: wrap; align-items: flex-end; }
        .form-inline input { padding: 0.6rem 0.9rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.9rem; color: #2C3524; flex: 1; min-width: 150px; }
        .form-inline input:focus { border-color: #4E5940; outline: none; }
        .btn-add { background: #4E5940; color: white; border: none; padding: 0.6rem 1.2rem; border-radius: 8px; cursor: pointer; font-size: 0.88rem; font-weight: bold; display: inline-flex; align-items: center; gap: 0.4rem; }
        .btn-add:hover { background: #2C3524; }

        /* Tabla */
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th { background: #4E5940; color: white; padding: 0.7rem 1rem; text-align: left; font-size: 0.83rem; }
        td { padding: 0.7rem 1rem; border-bottom: 1px solid #DCE1E5; font-size: 0.88rem; color: #2C3524; }
        tr:nth-child(even) td { background: #F5F7F8; }
        tr:hover td { background: #E8EDE8; }

        /* Edición inline */
        .edit-input { padding: 0.35rem 0.6rem; border: 1px solid #C4D2BB; border-radius: 6px; font-size: 0.85rem; width: 100%; }
        .edit-input:focus { border-color: #4E5940; outline: none; }

        .btn-icon { border: none; cursor: pointer; padding: 0.3rem 0.6rem; border-radius: 6px; font-size: 0.8rem; font-weight: bold; display: inline-flex; align-items: center; gap: 0.3rem; }
        .btn-save   { background: #D6E0CE; color: #3B4733; }
        .btn-delete { background: #EADBD9; color: #7A4E48; }
        .btn-icon:hover { opacity: 0.85; }

        .alerta { padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
    </style>
</head>
<body>
    <?php require 'navbar.php'; ?>
    <div class="container">
        <h2>Administracion del Sistema</h2>
        <p class="subtitulo">Gestioná especialidades, consultorios y obras sociales.</p>

        <?php if ($mensaje): ?>
            <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
        <?php endif; ?>

        <!-- TABS -->
        <div class="tabs">
            <a href="?tab=especialidades" class="tab <?= $tab === 'especialidades' ? 'activo' : '' ?>">
                <i class="fa-solid fa-stethoscope"></i> Especialidades
            </a>
            <a href="?tab=consultorios" class="tab <?= $tab === 'consultorios' ? 'activo' : '' ?>">
                <i class="fa-solid fa-door-open"></i> Consultorios
            </a>
            <a href="?tab=obras_sociales" class="tab <?= $tab === 'obras_sociales' ? 'activo' : '' ?>">
                <i class="fa-solid fa-id-card"></i> Obras Sociales
            </a>
        </div>

        <?php if ($tab === 'especialidades'): ?>
        <!-- ── ESPECIALIDADES ── -->
        <div class="card">
            <h3><i class="fa-solid fa-plus"></i> Nueva Especialidad</h3>
            <form method="POST" class="form-inline">
                <input type="text" name="nombre" placeholder="Ej: Oncologia" required>
                <button type="submit" name="nueva_esp" class="btn-add">
                    <i class="fa-solid fa-plus"></i> Agregar
                </button>
            </form>
        </div>
        <div class="card">
            <h3><i class="fa-solid fa-list"></i> Especialidades registradas (<?= count($especialidades) ?>)</h3>
            <table>
                <thead><tr><th>#</th><th>Nombre</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($especialidades as $e): ?>
                <tr>
                    <td><?= $e['id'] ?></td>
                    <td>
                        <form method="POST" style="display:flex;gap:0.5rem;align-items:center">
                            <input type="hidden" name="id" value="<?= $e['id'] ?>">
                            <input type="text" name="nombre" class="edit-input" value="<?= htmlspecialchars($e['nombre']) ?>">
                            <button type="submit" name="editar_esp" class="btn-icon btn-save">
                                <i class="fa-solid fa-floppy-disk"></i> Guardar
                            </button>
                        </form>
                    </td>
                    <td>
                        <a href="?tab=especialidades&del_esp=<?= $e['id'] ?>"
                           onclick="return confirm('¿Eliminar <?= htmlspecialchars($e['nombre']) ?>?')"
                           class="btn-icon btn-delete">
                            <i class="fa-solid fa-trash"></i> Eliminar
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php elseif ($tab === 'consultorios'): ?>
        <!-- ── CONSULTORIOS ── -->
        <div class="card">
            <h3><i class="fa-solid fa-plus"></i> Nuevo Consultorio</h3>
            <form method="POST" class="form-inline">
                <input type="text" name="numero" placeholder="Número (Ej: 301)" required style="max-width:160px">
                <input type="text" name="piso" placeholder="Piso (Ej: 3)" required style="max-width:120px">
                <button type="submit" name="nuevo_cons" class="btn-add">
                    <i class="fa-solid fa-plus"></i> Agregar
                </button>
            </form>
        </div>
        <div class="card">
            <h3><i class="fa-solid fa-list"></i> Consultorios registrados (<?= count($consultorios) ?>)</h3>
            <table>
                <thead><tr><th>#</th><th>Numero</th><th>Piso</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($consultorios as $c): ?>
                <tr>
                    <td><?= $c['id'] ?></td>
                    <td>
                        <form method="POST" style="display:flex;gap:0.5rem;align-items:center">
                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                            <input type="text" name="numero" class="edit-input" value="<?= htmlspecialchars($c['numero']) ?>" style="max-width:100px">
                            <input type="text" name="piso" class="edit-input" value="<?= htmlspecialchars($c['piso']) ?>" style="max-width:80px">
                            <button type="submit" name="editar_cons" class="btn-icon btn-save">
                                <i class="fa-solid fa-floppy-disk"></i> Guardar
                            </button>
                        </form>
                    </td>
                    <td></td>
                    <td>
                        <a href="?tab=consultorios&del_cons=<?= $c['id'] ?>"
                           onclick="return confirm('¿Eliminar consultorio C<?= $c['numero'] ?>?')"
                           class="btn-icon btn-delete">
                            <i class="fa-solid fa-trash"></i> Eliminar
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php elseif ($tab === 'obras_sociales'): ?>
        <!-- ── OBRAS SOCIALES ── -->
        <div class="card">
            <h3><i class="fa-solid fa-plus"></i> Nueva Obra Social</h3>
            <form method="POST" class="form-inline">
                <input type="text" name="nombre" placeholder="Ej: OSDE" required>
                <input type="text" name="codigo" placeholder="Codigo (Ej: 001)" style="max-width:140px">
                <button type="submit" name="nueva_os" class="btn-add">
                    <i class="fa-solid fa-plus"></i> Agregar
                </button>
            </form>
        </div>
        <div class="card">
            <h3><i class="fa-solid fa-list"></i> Obras Sociales registradas (<?= count($obras_sociales) ?>)</h3>
            <table>
                <thead><tr><th>#</th><th>Nombre</th><th>Codigo</th><th>Acciones</th></tr></thead>
                <tbody>
                <?php foreach ($obras_sociales as $o): ?>
                <tr>
                    <td><?= $o['id'] ?></td>
                    <td colspan="2">
                        <form method="POST" style="display:flex;gap:0.5rem;align-items:center">
                            <input type="hidden" name="id" value="<?= $o['id'] ?>">
                            <input type="text" name="nombre" class="edit-input" value="<?= htmlspecialchars($o['nombre']) ?>">
                            <input type="text" name="codigo" class="edit-input" value="<?= htmlspecialchars($o['codigo'] ?? '') ?>" style="max-width:120px">
                            <button type="submit" name="editar_os" class="btn-icon btn-save">
                                <i class="fa-solid fa-floppy-disk"></i> Guardar
                            </button>
                        </form>
                    </td>
                    <td>
                        <a href="?tab=obras_sociales&del_os=<?= $o['id'] ?>"
                           onclick="return confirm('¿Eliminar <?= htmlspecialchars($o['nombre']) ?>?')"
                           class="btn-icon btn-delete">
                            <i class="fa-solid fa-trash"></i> Eliminar
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

    </div>
</body>
</html>