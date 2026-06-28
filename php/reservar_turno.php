<?php
session_start();
require 'db.php';
require 'auth.php';
verificarRol('administrador', 'recepcionista', 'paciente');

$TIMEOUT = 30 * 60;
if (time() - $_SESSION['ultimo_acceso'] > $TIMEOUT) {
    session_destroy();
    header("Location: login.php?motivo=timeout");
    exit;
}
$_SESSION['ultimo_acceso'] = time();
$rol = $_SESSION['usuario_rol'];

// --- Endpoint AJAX: días disponibles del médico (próximos 30 días) ---
if (isset($_GET['ajax']) && $_GET['ajax'] === 'dias') {
    header('Content-Type: application/json');
    $id_medico = (int)($_GET['id_medico'] ?? 0);
    if (!$id_medico) { echo json_encode([]); exit; }

    $stmtDias = $pdo->prepare("SELECT DISTINCT dia_semana FROM horario_medico WHERE id_medico = ?");
    $stmtDias->execute([$id_medico]);
    $diasTrabaja = $stmtDias->fetchAll(PDO::FETCH_COLUMN);

    $diasDisponibles = [];
    $hoy = new DateTime();
    $hoy->modify('+1 day');

    for ($i = 0; $i < 60 && count($diasDisponibles) < 14; $i++) {
        $fecha     = $hoy->format('Y-m-d');
        $diaSemana = (int)$hoy->format('N') - 1;

        if (in_array($diaSemana, $diasTrabaja)) {
            $stmtAus = $pdo->prepare(
                "SELECT COUNT(*) FROM ausencia_medico
                 WHERE id_medico = ? AND ? BETWEEN fecha_desde AND fecha_hasta"
            );
            $stmtAus->execute([$id_medico, $fecha]);
            if ($stmtAus->fetchColumn() == 0) {
                $stmtHor = $pdo->prepare(
                    "SELECT hora_inicio, hora_fin FROM horario_medico
                     WHERE id_medico = ? AND dia_semana = ?"
                );
                $stmtHor->execute([$id_medico, $diaSemana]);
                $horario = $stmtHor->fetch();

                if ($horario) {
                    $inicio   = strtotime($horario['hora_inicio']);
                    $fin      = strtotime($horario['hora_fin']);
                    $totalSlots = ($fin - $inicio) / (30 * 60);

                    $stmtOcup = $pdo->prepare(
                        "SELECT COUNT(*) FROM turno
                         WHERE id_medico = ? AND fecha = ? AND estado != 'cancelado'"
                    );
                    $stmtOcup->execute([$id_medico, $fecha]);
                    $ocupados = $stmtOcup->fetchColumn();

                    if ($ocupados < $totalSlots) {
                        $diasDisponibles[] = [
                            'fecha'  => $fecha,
                            'label'  => (new DateTime($fecha))->format('d/m/Y') . ' (' . ['Lun','Mar','Mie','Jue','Vie','Sab','Dom'][$diaSemana] . ')',
                            'libres' => $totalSlots - $ocupados,
                        ];
                    }
                }
            }
        }
        $hoy->modify('+1 day');
    }

    echo json_encode($diasDisponibles);
    exit;
}

// --- Endpoint AJAX: horarios disponibles de un día ---
if (isset($_GET['ajax']) && $_GET['ajax'] === 'horarios') {
    header('Content-Type: application/json');
    $id_medico = (int)($_GET['id_medico'] ?? 0);
    $fecha     = trim($_GET['fecha'] ?? '');
    if (!$id_medico || !$fecha) { echo json_encode([]); exit; }

    $stmtAus = $pdo->prepare(
        "SELECT COUNT(*) FROM ausencia_medico
         WHERE id_medico = ? AND ? BETWEEN fecha_desde AND fecha_hasta"
    );
    $stmtAus->execute([$id_medico, $fecha]);
    if ($stmtAus->fetchColumn() > 0) {
        echo json_encode(['error' => 'El medico tiene una ausencia en esa fecha.']);
        exit;
    }

    $diaSemana = (int)(new DateTime($fecha))->format('N') - 1;
    $stmtHor   = $pdo->prepare(
        "SELECT hora_inicio, hora_fin FROM horario_medico WHERE id_medico = ? AND dia_semana = ?"
    );
    $stmtHor->execute([$id_medico, $diaSemana]);
    $horario = $stmtHor->fetch();

    if (!$horario) { echo json_encode(['error' => 'El medico no trabaja ese dia.']); exit; }

    $slots  = [];
    $inicio = strtotime($horario['hora_inicio']);
    $fin    = strtotime($horario['hora_fin']);
    while ($inicio < $fin) {
        $slots[] = date('H:i', $inicio);
        $inicio += 30 * 60;
    }

    $stmtOcup = $pdo->prepare(
        "SELECT TIME_FORMAT(hora, '%H:%i') AS hora FROM turno
         WHERE id_medico = ? AND fecha = ? AND estado != 'cancelado'"
    );
    $stmtOcup->execute([$id_medico, $fecha]);
    $ocupados = $stmtOcup->fetchAll(PDO::FETCH_COLUMN);

    $resultado = [];
    foreach ($slots as $slot) {
        $resultado[] = ['hora' => $slot, 'disponible' => !in_array($slot, $ocupados)];
    }
    echo json_encode($resultado);
    exit;
}

// --- Endpoint AJAX: búsqueda de pacientes ---
if (isset($_GET['ajax']) && $_GET['ajax'] === 'buscar_paciente') {
    header('Content-Type: application/json');
    $q = '%' . trim($_GET['q'] ?? '') . '%';
    $stmt = $pdo->prepare(
        "SELECT id, nombre, dni FROM paciente
         WHERE nombre LIKE ? OR dni LIKE ?
         ORDER BY nombre LIMIT 10"
    );
    $stmt->execute([$q, $q]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// --- Procesamiento POST ---
$mensaje = '';
$tipo    = '';

$id_paciente_sesion = null;
if ($rol === 'paciente') {
    $stmt = $pdo->prepare("SELECT id_paciente FROM usuario WHERE id_usuario = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $id_paciente_sesion = $stmt->fetchColumn();
}

$medicos = $pdo->query("SELECT m.id, m.nombre, e.nombre AS especialidad FROM medicos m LEFT JOIN `médico_especialidad` me ON me.id_medico = m.id LEFT JOIN especialidad e ON e.id = me.id_especialidad ORDER BY m.nombre")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_paciente = $rol === 'paciente' ? $id_paciente_sesion : (int)($_POST['id_paciente'] ?? 0);
    $id_medico   = (int)($_POST['id_medico']   ?? 0);
    $fecha       = trim($_POST['fecha']        ?? '');
    $hora        = trim($_POST['hora']         ?? '');

    $stmtCons = $pdo->prepare("SELECT id_consultorio FROM medicos WHERE id = ?");
    $stmtCons->execute([$id_medico]);
    $id_consultorio = $stmtCons->fetchColumn();

    if (!$id_paciente || !$id_medico || !$fecha || !$hora || !$id_consultorio) {
        $mensaje = 'Completa todos los campos.';
        $tipo    = 'error';
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO turno (fecha, hora, id_paciente, id_medico, id_consultorio, estado)
                 VALUES (:fecha, :hora, :id_paciente, :id_medico, :id_consultorio, 'pendiente')"
            );
            $stmt->execute([
                ':fecha'          => $fecha,
                ':hora'           => $hora . ':00',
                ':id_paciente'    => $id_paciente,
                ':id_medico'      => $id_medico,
                ':id_consultorio' => $id_consultorio,
            ]);
            $mensaje = 'Turno reservado exitosamente.';
            $tipo    = 'exito';
        } catch (PDOException $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, 'fuera del horario') || str_contains($msg, 'no trabaja')) {
                $mensaje = 'El horario seleccionado esta fuera del horario de atencion del medico.';
            } elseif (str_contains($msg, 'ausencia')) {
                $mensaje = 'El medico tiene una ausencia registrada en esa fecha.';
            } elseif (str_contains($msg, 'ya tiene un turno') || str_contains($msg, 'Duplicate')) {
                $mensaje = 'El medico ya tiene un turno asignado en ese horario.';
            } else {
                $mensaje = 'Error al reservar: ' . $msg;
            }
            $tipo = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Reservar Turno</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; }
        .navbar { background: #4E5940; color: white; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .navbar h1 { font-size: 1.3rem; }
        .navbar nav a { color: white; text-decoration: none; margin-right: 1rem; }
        .navbar a.btn-cerrar { background: #78846E; padding: 0.5rem 1rem; border-radius: 8px; color: white; text-decoration: none; }
        .container { padding: 2rem; max-width: 620px; margin: 0 auto; }
        h2 { color: #2C3524; margin-bottom: 1.5rem; }
        .card { background: white; padding: 2rem; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.02); }
        .form-group { margin-bottom: 1.2rem; }
        label { display: block; margin-bottom: 0.4rem; color: #616A5A; font-size: 0.9rem; font-weight: bold; }
        select, input[type="text"], input[type="hidden"] { width: 100%; padding: 0.7rem 1rem; border: 1px solid #C4D2BB; border-radius: 8px; font-size: 0.95rem; color: #2C3524; }
        select:focus, input[type="text"]:focus { border-color: #4E5940; outline: none; }
        select:disabled { background: #f5f5f5; color: #aaa; }
        button[type="submit"] { width: 100%; padding: 0.9rem; background: #4E5940; color: white; border: none; border-radius: 8px; font-size: 1rem; cursor: pointer; margin-top: 0.5rem; }
        button[type="submit"]:hover { background: #3B4430; }
        button[type="submit"]:disabled { background: #aaa; cursor: not-allowed; }
        .alerta { padding: 0.9rem 1rem; border-radius: 8px; margin-bottom: 1.2rem; font-size: 0.9rem; }
        .alerta.exito { background: #D6E0CE; color: #3B4733; border: 1px solid #C4D2BB; }
        .alerta.error { background: #EADBD9; color: #7A4E48; border: 1px solid #DCBEBA; }
        .volver { display: inline-block; margin-top: 1rem; color: #4E5940; text-decoration: none; font-size: 0.9rem; }

        /* Autocomplete paciente */
        .autocomplete-wrap { position: relative; }
        .autocomplete-wrap input[type="text"] { background: white; }
        .autocomplete-wrap input[type="text"].seleccionado { border-color: #4E5940; background: #F0F4EE; }
        .autocomplete-lista {
            position: absolute; top: 100%; left: 0; right: 0; z-index: 100;
            background: white; border: 1px solid #C4D2BB; border-top: none;
            border-radius: 0 0 8px 8px; max-height: 220px; overflow-y: auto;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08); display: none;
        }
        .autocomplete-lista .item {
            padding: 0.6rem 1rem; cursor: pointer; font-size: 0.9rem; color: #2C3524;
            border-bottom: 1px solid #f0f0f0;
        }
        .autocomplete-lista .item:hover { background: #F0F4EE; }
        .autocomplete-lista .item:last-child { border-bottom: none; }
        .autocomplete-lista .sin-resultados { padding: 0.6rem 1rem; font-size: 0.88rem; color: #78846E; font-style: italic; }

        /* Días disponibles */
        .dias-grid { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.5rem; }
        .dia-btn {
            padding: 0.45rem 0.9rem; border-radius: 8px; font-size: 0.85rem;
            cursor: pointer; border: 2px solid transparent;
            background: #D6E0CE; color: #3B4733; transition: all 0.15s;
        }
        .dia-btn:hover { background: #C4D2BB; }
        .dia-btn.seleccionado { border-color: #4E5940; background: #4E5940; color: white; }

        /* Horarios */
        .horarios-grid { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.5rem; }
        .slot {
            padding: 0.45rem 0.9rem; border-radius: 8px; font-size: 0.88rem;
            cursor: pointer; border: 2px solid transparent;
            background: #D6E0CE; color: #3B4733; transition: all 0.15s;
        }
        .slot:hover { background: #C4D2BB; }
        .slot.ocupado { background: #EADBD9; color: #9E7570; cursor: not-allowed; text-decoration: line-through; }
        .slot.seleccionado { border-color: #4E5940; background: #4E5940; color: white; }

        .aviso { font-size: 0.85rem; color: #78846E; font-style: italic; margin-top: 0.4rem; }
        .cargando { font-size: 0.85rem; color: #78846E; display: none; }
        .consultorio-info { background: #F0F4EE; border: 1px solid #C4D2BB; border-radius: 8px; padding: 0.6rem 1rem; font-size: 0.88rem; color: #4E5940; display: none; margin-top: 0.4rem; }
    </style>
</head>
<body>
    <?php if ($rol === 'paciente'): ?>
    <div class="navbar">
        <h1>MediTurnos</h1>
        <a href="paciente_portal.php" class="btn-cerrar">← Mi Portal</a>
    </div>
    <?php else: ?>
    <?php require 'navbar.php'; ?>
    <?php endif; ?>

    <div class="container">
        <h2>Reservar Turno</h2>
        <div class="card">
            <?php if ($mensaje): ?>
                <div class="alerta <?= $tipo ?>"><?= htmlspecialchars($mensaje) ?></div>
            <?php endif; ?>

            <form method="POST" id="form-reserva">

                <?php if ($rol !== 'paciente'): ?>
                <div class="form-group">
                    <label>Paciente</label>
                    <div class="autocomplete-wrap">
                        <input type="text" id="buscar-paciente" placeholder="Buscar por nombre o DNI..." autocomplete="off">
                        <div class="autocomplete-lista" id="lista-pacientes"></div>
                    </div>
                    <input type="hidden" name="id_paciente" id="id-paciente-hidden">
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label>Medico</label>
                    <select name="id_medico" id="sel-medico" required>
                        <option value="">-- Seleccionar medico --</option>
                        <?php foreach ($medicos as $m): ?>
                            <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['nombre']) ?><?= $m['especialidad'] ? ' — ' . htmlspecialchars($m['especialidad']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="consultorio-info" id="consultorio-info"></div>
                </div>

                <div class="form-group" id="grupo-dias" style="display:none">
                    <label>Dia disponible</label>
                    <div class="cargando" id="cargando-dias">Buscando dias disponibles...</div>
                    <div class="dias-grid" id="dias-grid"></div>
                    <p class="aviso" id="aviso-dias"></p>
                    <input type="hidden" name="fecha" id="inp-fecha">
                </div>

                <div class="form-group" id="grupo-horarios" style="display:none">
                    <label>Horario disponible</label>
                    <div class="cargando" id="cargando-horarios">Cargando horarios...</div>
                    <div class="horarios-grid" id="horarios-grid"></div>
                    <p class="aviso" id="aviso-horarios"></p>
                    <input type="hidden" name="hora" id="inp-hora">
                </div>

                <button type="submit" id="btn-reservar" disabled>Reservar Turno</button>
            </form>
            <?php if ($rol === 'paciente'): ?>
                <a href="paciente_portal.php" class="volver">← Volver a mi portal</a>
            <?php else: ?>
                <a href="agenda.php" class="volver">← Volver a la Agenda</a>
            <?php endif; ?>
        </div>
    </div>

<script>
// ── Autocomplete paciente ──────────────────────────────────────────────────
const inputBuscar   = document.getElementById('buscar-paciente');
const listaPacientes = document.getElementById('lista-pacientes');
const hiddenPaciente = document.getElementById('id-paciente-hidden');
let timeoutBusqueda  = null;

if (inputBuscar) {
    inputBuscar.addEventListener('input', () => {
        clearTimeout(timeoutBusqueda);
        const q = inputBuscar.value.trim();
        hiddenPaciente.value = '';
        inputBuscar.classList.remove('seleccionado');

        if (q.length < 2) { cerrarLista(); return; }

        timeoutBusqueda = setTimeout(() => {
            fetch(`reservar_turno.php?ajax=buscar_paciente&q=${encodeURIComponent(q)}`)
                .then(r => r.json())
                .then(data => {
                    listaPacientes.innerHTML = '';
                    if (!data.length) {
                        listaPacientes.innerHTML = '<div class="sin-resultados">Sin resultados</div>';
                    } else {
                        data.forEach(p => {
                            const item = document.createElement('div');
                            item.className = 'item';
                            item.textContent = p.nombre + ' — DNI: ' + p.dni;
                            item.addEventListener('click', () => {
                                inputBuscar.value    = p.nombre + ' — DNI: ' + p.dni;
                                hiddenPaciente.value = p.id;
                                inputBuscar.classList.add('seleccionado');
                                cerrarLista();
                            });
                            listaPacientes.appendChild(item);
                        });
                    }
                    listaPacientes.style.display = 'block';
                });
        }, 250);
    });

    document.addEventListener('click', e => {
        if (!e.target.closest('.autocomplete-wrap')) cerrarLista();
    });
}

function cerrarLista() {
    listaPacientes.style.display = 'none';
    listaPacientes.innerHTML = '';
}

// ── Médico / días / horarios ───────────────────────────────────────────────
const selMedico      = document.getElementById('sel-medico');
const grupoDias      = document.getElementById('grupo-dias');
const grupoHorarios  = document.getElementById('grupo-horarios');
const diasGrid       = document.getElementById('dias-grid');
const horariosGrid   = document.getElementById('horarios-grid');
const inpFecha       = document.getElementById('inp-fecha');
const inpHora        = document.getElementById('inp-hora');
const btnReservar    = document.getElementById('btn-reservar');
const cargandoDias   = document.getElementById('cargando-dias');
const cargandoHors   = document.getElementById('cargando-horarios');
const avisoDias      = document.getElementById('aviso-dias');
const avisoHors      = document.getElementById('aviso-horarios');
const consultorioInfo = document.getElementById('consultorio-info');

selMedico.addEventListener('change', () => {
    const idMedico = selMedico.value;
    diasGrid.innerHTML = '';
    horariosGrid.innerHTML = '';
    inpFecha.value = '';
    inpHora.value  = '';
    btnReservar.disabled = true;
    grupoDias.style.display     = 'none';
    grupoHorarios.style.display = 'none';
    consultorioInfo.style.display = 'none';

    if (!idMedico) return;

    consultorioInfo.textContent = 'Consultorio asignado automaticamente al reservar.';
    consultorioInfo.style.display = 'block';

    grupoDias.style.display = 'block';
    cargandoDias.style.display = 'block';
    avisoDias.textContent = '';

    fetch(`reservar_turno.php?ajax=dias&id_medico=${idMedico}`)
        .then(r => r.json())
        .then(data => {
            cargandoDias.style.display = 'none';
            if (!data.length) {
                avisoDias.textContent = 'No hay dias disponibles en los proximos 60 dias.';
                return;
            }
            data.forEach(item => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'dia-btn';
                btn.textContent = item.label;
                btn.title = item.libres + ' horario(s) libre(s)';
                btn.addEventListener('click', () => {
                    document.querySelectorAll('.dia-btn').forEach(b => b.classList.remove('seleccionado'));
                    btn.classList.add('seleccionado');
                    inpFecha.value = item.fecha;
                    inpHora.value  = '';
                    btnReservar.disabled = true;
                    cargarHorarios(idMedico, item.fecha);
                });
                diasGrid.appendChild(btn);
            });
        })
        .catch(() => {
            cargandoDias.style.display = 'none';
            avisoDias.textContent = 'Error al cargar dias. Intenta de nuevo.';
        });
});

function cargarHorarios(idMedico, fecha) {
    horariosGrid.innerHTML = '';
    grupoHorarios.style.display = 'block';
    cargandoHors.style.display  = 'block';
    avisoHors.textContent = '';

    fetch(`reservar_turno.php?ajax=horarios&id_medico=${idMedico}&fecha=${fecha}`)
        .then(r => r.json())
        .then(data => {
            cargandoHors.style.display = 'none';
            if (data.error) { avisoHors.textContent = data.error; return; }
            if (!data.length) { avisoHors.textContent = 'Sin horarios disponibles.'; return; }

            data.forEach(item => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = item.hora;
                btn.className = 'slot' + (item.disponible ? '' : ' ocupado');
                if (item.disponible) {
                    btn.addEventListener('click', () => {
                        document.querySelectorAll('.slot').forEach(s => s.classList.remove('seleccionado'));
                        btn.classList.add('seleccionado');
                        inpHora.value = item.hora;
                        btnReservar.disabled = false;
                    });
                }
                horariosGrid.appendChild(btn);
            });
        })
        .catch(() => {
            cargandoHors.style.display = 'none';
            avisoHors.textContent = 'Error al cargar horarios.';
        });
}
</script>
</body>
</html>