<?php
session_start();
if (isset($_SESSION['usuario_id'])) {
    header("Location: dashboard.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Bienvenido</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; background: #ECEFF1; min-height: 100vh; display: flex; flex-direction: column; }

        .header {
            background: #4E5940;
            color: white;
            padding: 2.5rem;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        .header::before {
            content: '';
            position: absolute;
            width: 300px; height: 300px;
            background: rgba(255,255,255,0.05);
            border-radius: 50px;
            transform: rotate(45deg);
            top: -120px; left: -60px;
        }
        .header::after {
            content: '';
            position: absolute;
            width: 250px; height: 250px;
            background: rgba(255,255,255,0.04);
            border-radius: 50px;
            transform: rotate(45deg);
            bottom: -100px; right: -40px;
        }
        .header h1 { font-size: 2.2rem; margin-bottom: 0.4rem; position: relative; z-index: 1; }
        .header p  { color: #C4D2BB; font-size: 0.95rem; position: relative; z-index: 1; }

        .container { flex: 1; display: flex; align-items: center; justify-content: center; padding: 3rem 2rem; }
        .portales { display: flex; gap: 2rem; flex-wrap: wrap; justify-content: center; max-width: 1100px; }

        .portal {
            background: white;
            border-radius: 16px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.07);
            padding: 2.5rem 2rem;
            text-align: center;
            width: 230px;
            transition: transform 0.2s, box-shadow 0.2s;
            text-decoration: none;
            color: inherit;
        }
        .portal:hover { transform: translateY(-6px); box-shadow: 0 14px 40px rgba(0,0,0,0.12); }

        .icono-circle {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.2rem auto;
        }
        .icono-circle i { font-size: 2rem; color: white; }

        .portal.admin          .icono-circle { background: #2C3524; }
        .portal.recepcionista  .icono-circle { background: #3D4A30; }
        .portal.medico         .icono-circle { background: #4E5940; }
        .portal.paciente       .icono-circle { background: #78846E; }

        .portal h2 { font-size: 1.2rem; margin-bottom: 0.5rem; }
        .portal p  { color: #78846E; font-size: 0.85rem; line-height: 1.5; }

        .portal.admin          { border-top: 5px solid #2C3524; }
        .portal.recepcionista  { border-top: 5px solid #3D4A30; }
        .portal.medico         { border-top: 5px solid #4E5940; }
        .portal.paciente       { border-top: 5px solid #78846E; }

        .portal.admin          h2 { color: #2C3524; }
        .portal.recepcionista  h2 { color: #3D4A30; }
        .portal.medico         h2 { color: #4E5940; }
        .portal.paciente       h2 { color: #78846E; }

        .btn {
            display: inline-block;
            margin-top: 1.2rem;
            padding: 0.6rem 1.8rem;
            border-radius: 25px;
            color: white;
            font-size: 0.88rem;
            font-weight: bold;
            text-decoration: none;
            transition: opacity 0.2s;
        }
        .btn:hover { opacity: 0.85; }
        .btn.admin         { background: #2C3524; }
        .btn.recepcionista { background: #3D4A30; }
        .btn.medico        { background: #4E5940; }
        .btn.paciente      { background: #78846E; }

        .footer {
            background: #4E5940;
            color: #C4D2BB;
            text-align: center;
            padding: 1rem;
            font-size: 0.85rem;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>MediTurnos</h1>
        <p>Sistema de Gestion de Agenda Medica — Universidad Champagnat 2026</p>
    </div>

    <div class="container">
        <div class="portales">

            <a href="login.php?rol=admin" class="portal admin">
                <div class="icono-circle">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <h2>Administrador</h2>
                <p>Gestion completa del sistema, turnos, medicos y agenda.</p>
                <span class="btn admin">Ingresar</span>
            </a>

            <a href="login.php?rol=recepcionista" class="portal recepcionista">
                <div class="icono-circle">
                    <i class="fa-solid fa-calendar-check"></i>
                </div>
                <h2>Recepcionista</h2>
                <p>Gestion de agenda, turnos y aprobacion de pacientes.</p>
                <span class="btn recepcionista">Ingresar</span>
            </a>

            <a href="login.php?rol=medico" class="portal medico">
                <div class="icono-circle">
                    <i class="fa-solid fa-user-doctor"></i>
                </div>
                <h2>Medico</h2>
                <p>Consulta tu agenda diaria, horarios y turnos asignados.</p>
                <span class="btn medico">Ingresar</span>
            </a>

            <a href="login.php?rol=paciente" class="portal paciente">
                <div class="icono-circle">
                    <i class="fa-solid fa-hospital-user"></i>
                </div>
                <h2>Paciente</h2>
                <p>Reserva y consulta tus turnos medicos.</p>
                <span class="btn paciente">Ingresar</span>
            </a>

        </div>
    </div>

    <div class="footer">
        Universidad Champagnat | Base de Datos II | 2026
    </div>
</body>
</html>