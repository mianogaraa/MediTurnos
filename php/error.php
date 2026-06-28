<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>MediTurnos — Sin permiso</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: Arial, sans-serif;
            background: #ECEFF1;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 16px 50px rgba(0,0,0,0.1);
            padding: 3rem 2.5rem;
            text-align: center;
            max-width: 420px;
            width: 100%;
            border-top: 6px solid #A66E65;
        }
        .icono-wrap {
            width: 80px; height: 80px;
            background: #EADBD9;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
        }
        .icono-wrap i { font-size: 2rem; color: #A66E65; }
        h1 { color: #2C3524; font-size: 1.4rem; margin-bottom: 0.5rem; }
        p { color: #78846E; font-size: 0.9rem; line-height: 1.6; margin-bottom: 1.8rem; }
        .btns { display: flex; gap: 0.8rem; justify-content: center; flex-wrap: wrap; }
        .btn {
            padding: 0.65rem 1.5rem;
            border-radius: 25px;
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: bold;
            transition: opacity 0.2s;
        }
        .btn:hover { opacity: 0.85; }
        .btn-primary   { background: #4E5940; color: white; }
        .btn-secondary { background: #ECEFF1; color: #4E5940; border: 2px solid #C4D2BB; }
        .codigo { color: #C4D2BB; font-size: 4rem; font-weight: bold; margin-bottom: 0.5rem; }
    </style>
</head>
<body>
    <div class="card">
        <div class="codigo">403</div>
        <div class="icono-wrap">
            <i class="fa-solid fa-lock"></i>
        </div>
        <h1>Sin permiso</h1>
        <p>No tenés acceso a esta sección del sistema. Si creés que es un error, contactá al administrador.</p>
        <div class="btns">
            <a href="dashboard.php" class="btn btn-primary">
                <i class="fa-solid fa-house"></i> Ir al inicio
            </a>
            <a href="logout.php" class="btn btn-secondary">
                Cerrar sesión
            </a>
        </div>
    </div>
</body>
</html>