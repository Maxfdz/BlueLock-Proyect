<?php
// ==========================================
// 1. BACKEND: LÓGICA PHP (INTACTA)
// ==========================================
session_start();

// ==========================================
// CERRAR SESIÓN (FUNCIONANDO AL 100%)
// ==========================================
if (isset($_GET['logout'])) {

    // Vaciar variables
    $_SESSION = [];

    // Borrar cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    // Destruir sesión
    session_destroy();

    // Redirigir a la página principal
    header("Location: Blue_1Lock.php");
    exit();
}

$conexion = new mysqli("localhost", "root", "", "bluelock_system");

if ($conexion->connect_error) { die("Error DB: " . $conexion->connect_error); }

$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // LOGIN
    if (isset($_POST['action']) && $_POST['action'] == 'login') {
        $user = $conexion->real_escape_string($_POST['username']);
        $pass = $_POST['password'];
        $res = $conexion->query("SELECT * FROM usuarios WHERE username = '$user'");
        
        if ($res && $res->num_rows > 0) {
            $row = $res->fetch_assoc();
            if (password_verify($pass, $row['password'])) {
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['username'] = $row['username'];
                $_SESSION['role'] = $row['role']; 
                header("Location: " . $_SERVER['PHP_SELF']); 
                exit();
            } else { $error = "Contraseña incorrecta."; }
        } else { $error = "Usuario no encontrado."; }
    }
    // REGISTRO
   // REGISTRO (CORREGIDO: AHORA CREA USUARIO Y JUGADOR A LA VEZ)
    if (isset($_POST['action']) && $_POST['action'] == 'register') {
        $user = $conexion->real_escape_string($_POST['username']);
        $pass = $_POST['password'];
        $passHash = password_hash($pass, PASSWORD_DEFAULT);
        
        $check = $conexion->query("SELECT id FROM usuarios WHERE username = '$user'");
        
        if ($check->num_rows > 0) { 
            $error = "Usuario ya existe."; 
        } else {
            // 1. Crear Usuario
            $conexion->query("INSERT INTO usuarios (username, password) VALUES ('$user', '$passHash')");
            $new_uid = $conexion->insert_id; // Obtenemos el ID nuevo
            
            // 2. Crear Ficha de Jugador Automáticamente (Esto faltaba)
            $foto_default = "https://cdn-icons-png.flaticon.com/512/149/149071.png";
            $sql_player = "INSERT INTO jugadores (usuario_id, nombre_completo, foto_url, posicion, valor_mercado, ritmo, tiro, pase, regate, defensa, fisico) 
                           VALUES ($new_uid, '$user', '$foto_default', 'Delantero', 0, 50, 50, 50, 50, 50, 50)";
            $conexion->query($sql_player);

            $mensaje = "Registrado. Ahora eres un jugador oficial. Inicia sesión.";
        }
    }

    // RESPUESTA A OFERTAS (ACEPTAR / RECHAZAR)
    if (isset($_POST['responder_oferta']) && isset($_SESSION['user_id'])) {
        $id_oferta = intval($_POST['id_oferta']);
        $respuesta = $_POST['respuesta']; // 'ACEPTAR' o 'RECHAZAR'
        $uid_actual = $_SESSION['user_id'];

        // Obtenemos datos de la oferta para seguridad
        $qry_oferta = $conexion->query("SELECT * FROM ofertas_fichaje WHERE id_oferta = $id_oferta AND estado = 'PENDIENTE'");
        
        if ($qry_oferta->num_rows > 0) {
            $datos_oferta = $qry_oferta->fetch_assoc();
            $id_equipo_nuevo = $datos_oferta['id_equipo'];

            if ($respuesta == 'ACEPTAR') {
                // 1. Actualizar estado oferta
                $conexion->query("UPDATE ofertas_fichaje SET estado = 'ACEPTADA' WHERE id_oferta = $id_oferta");
                
                // 2. Actualizar al jugador (Cambiarlo de equipo)
                $conexion->query("UPDATE jugadores SET id_equipo = $id_equipo_nuevo WHERE usuario_id = $uid_actual");
                
                // 3. Notificar al capitán del equipo (Mini Admin)
                $msg_feedback = "El jugador aceptó tu oferta.";
                $creador_id = $conexion->query("SELECT creador_id FROM equipos WHERE id_equipo = $id_equipo_nuevo")->fetch_assoc()['creador_id'];
                $conexion->query("INSERT INTO notificaciones (usuario_id, mensaje) VALUES ($creador_id, '$msg_feedback')");

                $mensaje = "¡Fichaje completado! Bienvenido a tu nuevo equipo.";

            } elseif ($respuesta == 'RECHAZAR') {
                // 1. Actualizar estado oferta
                $conexion->query("UPDATE ofertas_fichaje SET estado = 'RECHAZADA' WHERE id_oferta = $id_oferta");
                
                // 2. Notificar rechazo al capitán
                $msg_feedback = "El jugador rechazó la oferta.";
                $creador_id = $conexion->query("SELECT creador_id FROM equipos WHERE id_equipo = $id_equipo_nuevo")->fetch_assoc()['creador_id'];
                $conexion->query("INSERT INTO notificaciones (usuario_id, mensaje) VALUES ($creador_id, '$msg_feedback')");
                
                $mensaje = "Oferta rechazada.";
            }
        }
    }
    // ACCIONES DE TORNEO
    if (isset($_POST['action'])) {
        $uid = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;
        if ($_POST['action'] == 'unirse_torneo') {
            $torneo = $conexion->real_escape_string($_POST['nombre_torneo']);
            $chk = $conexion->query("SELECT id FROM inscripciones WHERE usuario_id = $uid AND torneo_nombre = '$torneo'");
            if ($chk->num_rows > 0) { $error = "Ya estás inscrito."; }
            else {
                $conexion->query("INSERT INTO inscripciones (usuario_id, torneo_nombre, dorsal, posicion) VALUES ($uid, '$torneo', ".rand(1,99).", 'FW')");
                $mensaje = "Inscrito.";
            }
        }
        if ($_POST['action'] == 'abandonar_torneo') {
            $torneo = $conexion->real_escape_string($_POST['nombre_torneo']);
            $conexion->query("DELETE FROM inscripciones WHERE usuario_id = $uid AND torneo_nombre = '$torneo'");
            $mensaje = "Has salido del torneo.";
        }
        if ($_POST['action'] == 'solicitar_torneo') {
            $nom = $_POST['nombre_torneo']; 
            $cat = $_POST['categoria']; 
            $rama = $_POST['rama'];
            $tipo = $_POST['tipo_torneo'];
            $prz = $_POST['premio'];
            
            $f1 = $_POST['fecha_inicio']; 
            $dias = intval($_POST['duracion']); 
            $f2 = date('Y-m-d', strtotime($f1 . " + $dias days"));

            $conexion->query("INSERT INTO torneos (nombre_torneo, categoria, rama, fecha_inicio, fecha_fin, tipo_torneo, premio, status, creador_id) VALUES ('$nom', '$cat', '$rama', '$f1', '$f2', '$tipo', '$prz', 'PENDIENTE', $uid)");
            $mensaje = "Solicitud enviada. Duración: $dias días.";
        }
    }
}

// OBTENER DATOS USUARIO
$stats = [50, 50, 50, 50, 50, 50]; 
$valor_mercado = "¥ 0";
$miTorneoActual = "";
$foto_perfil = "https://i.pinimg.com/736x/00/62/77/0062774900a07d4773c3329292357321.jpg"; 

if (isset($_SESSION['user_id'])) {
    $uid = $_SESSION['user_id'];
    $query_user = "SELECT u.*, j.foto_url, j.nombre_completo 
                   FROM usuarios u 
                   LEFT JOIN jugadores j ON u.id = j.usuario_id 
                   WHERE u.id = $uid";
    $u = $conexion->query($query_user)->fetch_assoc();
    
    if($u) {
        $stats = [$u['stat_tiro']??50, $u['stat_pase']??50, $u['stat_regate']??50, $u['stat_defensa']??50, $u['stat_fisico']??50, $u['stat_velocidad']??50];
        $valor_mercado = $u['valor_mercado'] ?? "¥ 300,000";
        if (!empty($u['foto_url'])) { $foto_perfil = $u['foto_url']; }
    }
    $t = $conexion->query("SELECT torneo_nombre FROM inscripciones WHERE usuario_id = $uid LIMIT 1")->fetch_assoc();
    if($t) $miTorneoActual = $t['torneo_nombre'];
}

$notificaciones = [];
$num_notificaciones = 0;
if (isset($_SESSION['user_id'])) {
    $uid = $_SESSION['user_id'];
    $resN = $conexion->query("SELECT * FROM notificaciones WHERE usuario_id = $uid ORDER BY fecha DESC");
    if ($resN) {
        $num_notificaciones = $resN->num_rows;
        while ($n = $resN->fetch_assoc()) { $notificaciones[] = $n; }
    }
}


// ... Tu código de notificaciones existente ...
$ofertas_pendientes = [];
if (isset($_SESSION['user_id'])) {
    $uid = $_SESSION['user_id'];
    
    // Buscar mi ID de jugador
    $mi_jugador_q = $conexion->query("SELECT id_jugador FROM jugadores WHERE usuario_id = $uid");
    if($mi_jugador_q->num_rows > 0){
        $mi_id_jugador = $mi_jugador_q->fetch_assoc()['id_jugador'];
        
        // Buscar ofertas para mí
        $sql_ofertas = "SELECT o.*, e.nombre_equipo, e.logo_url 
                        FROM ofertas_fichaje o 
                        JOIN equipos e ON o.id_equipo = e.id_equipo 
                        WHERE o.id_jugador_destino = $mi_id_jugador AND o.estado = 'PENDIENTE'";
        $res_ofertas = $conexion->query($sql_ofertas);
        while($of = $res_ofertas->fetch_assoc()){
            $ofertas_pendientes[] = $of;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>BLUE LOCK — PROJECT EGOIST</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<link rel="stylesheet" href="css/css.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

</head>
<body>

<div class="tactical-grid"></div>

<header class="hud-header">
    <div class="brand">BLUE LOCK <span class="sys-blink">SYSTEM: ONLINE</span></div>
    
    <nav style="display:flex; gap:15px; align-items:center;">
        <a href="#news" class="btn-hud">NOTICIAS</a>
        <a href="#shop" class="btn-hud">TIENDA</a>

     
        <?php if (isset($_SESSION['user_id'])): ?>
            
            <button onclick="showModal('modal-notificaciones')" class="btn-hud" style="position:relative;">
                <i class="fas fa-bell"></i>
                <?php if ($num_notificaciones > 0): ?>
                    <span style="position:absolute; top:-5px; right:-5px; background:var(--neon-pink); color:white; font-size:0.7rem; padding:2px 6px; border-radius:50%;">
                        <?php echo $num_notificaciones; ?>
                    </span>
                <?php endif; ?>
            </button>

            <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                <a href="admin_panel.php" class="btn-hud btn-admin">
                    <i class="fas fa-shield-alt"></i> ADMIN
                </a>
            <?php endif; ?>

            <div class="user-area">
                <img src="<?php echo $foto_perfil; ?>" class="nav-avatar" onclick="toggleUserMenu()">
                
                <div class="sub-menu-wrap" id="subMenu">
                    <div class="sub-menu">
                        <div class="user-info-menu">
                            <img src="<?php echo $foto_perfil; ?>">
                            <div>
                                <h3><?php echo strtoupper($_SESSION['username']); ?></h3>
                                <small style="color:var(--neon-blue);">Rank Z</small>
                            </div>
                        </div>
                        <hr class="menu-hr">

                        <a href="perfil.php" class="sub-menu-link">
                            <i class="fas fa-id-card" style="margin-right:10px;"></i>
                            <p>Mi Perfil / Editar</p>
                            <span>></span>
                        </a>

                      

                        <hr class="menu-hr">

                        <a href="?logout=true" class="sub-menu-link">
                            <i class="fas fa-sign-out-alt" style="margin-right:10px; color:var(--neon-pink);"></i>
                            <p style="color:var(--neon-pink);">Cerrar Sesión</p>
                            <span>></span>
                        </a>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <button onclick="showModal('modal-login')" class="btn-hud">INICIA SESION</button>
        <?php endif; ?>
    </nav>
</header>

<main>
    <?php if($mensaje): ?><div class="php-alert success"><?php echo $mensaje; ?></div><?php endif; ?>
    <?php if($error): ?><div class="php-alert error"><?php echo $error; ?></div><?php endif; ?>

    <div class="hero-wrapper">
        <div class="top-system-tag"><i class="fas fa-microchip"></i> SYSTEM START... <span class="sys-blink">INITIALIZED</span></div>
        <h1 class="glitch" data-text="EGOIST">PROJECT EGOIST</h1>
        
        <div class="ego-message-box">
            <div class="ego-title"><i class="fas fa-broadcast-tower"></i> MENSAJE DE EGO JINPACHI:</div>
            <p class="ego-text">
                "Escuchen, diamantes en bruto. El fútbol no se trata de jugar en equipo. Se trata de meter goles. Desechen el sentido común. Aquí no han venido a hacer amigos, han venido a convertirse en el mejor delantero del mundo. Destruyan los sueños de los demás y sobrevivan."
            </p>
        </div>

        <div class="profile-flex">
            <div style="flex:2;">
                <div id="news">
                    <div class="section-header" style="margin:0 0 20px 0;">
                        <span style="color:var(--neon-blue); font-weight:bold; letter-spacing:2px;">EGOIST NEWS NETWORK</span>
                        <div class="line-deco"></div>
                    </div>
                    
                    <div class="news-grid">

                        <div class="news-card">
                            <div class="news-img" style="background-image: url('https://c.tenor.com/xzD3kRKlfcUAAAAd/tenor.gif');"></div>
                            <div class="news-content">
                                <span class="news-tag" style="background: var(--neon-blue); color: black;">LEYENDA</span>
                                <div class="news-headline">CR7: EL CUERPO PERFECTO</div>
                                <p style="color:#888; font-size:0.8rem; margin:0;">
                                    "El talento sin obsesión es basura". Análisis físico del rey absoluto del área.
                                </p>
                            </div>
                        </div>

                        <div class="news-card">
                            <div class="news-img" style="background-image: url('https://media.tenor.com/P0PKcqSNNdMAAAAM/lionel-messi.gif');"></div>
                            <div class="news-content">
                                <span class="news-tag" style="background: var(--neon-yellow); color: black;">GOAT</span>
                                <div class="news-headline">MESSI: EL OJO DE DIOS</div>
                                <p style="color:#888; font-size:0.8rem; margin:0;">
                                    Metavisión nivel máximo. Cómo ver el futuro antes de tocar el balón.
                                </p>
                            </div>
                        </div>

                        <div class="news-card">
                            <div class="news-img" style="background-image: url('https://media.tenor.com/JFx15Vzz880AAAAM/erling-haaland-haaland.gif');"></div>
                            <div class="news-content">
                                <span class="news-tag" style="background: #00f0ff; color: black;">MAN CITY</span>
                                <div class="news-headline">EL CYBORG NORUEGO</div>
                                <p style="color:#888; font-size:0.8rem; margin:0;">
                                    "No necesito tocar el balón, solo necesito un segundo". La eficiencia definitiva.
                                </p>
                            </div>
                        </div>

                        <div class="news-card">
                            <div class="news-img" style="background-image: url('kylian-mbappe-mbappe.gif');"></div>
                            <div class="news-content">
                                <span class="news-tag" style="background: var(--neon-pink); color: white;">REAL MADRID</span>
                                <div class="news-headline">VELOCIDAD DIVINA</div>
                                <p style="color:#888; font-size:0.8rem; margin:0;">
                                    Rompiendo la barrera del sonido. Mbappé y su egoísmo racional dominan Europa.
                                </p>
                            </div>
                        </div>


                        <div class="news-card">
                            <div class="news-img" style="background-image: url('https://media.tenor.com/7DlIqKYFUXkAAAAM/pedri-pedri-meme.gif');"></div>
                            <div class="news-content">
                                <span class="news-tag" style="background: white; color: black;">LA LIGA</span>
                                <div class="news-headline">Una Pieza Clave Para el Barcelona</div>
                                    <p style="color:#888; font-size:0.8rem; margin:0;">
                                    Pedri es la Pieza Clave para este Barça sin el no hay Juego.
                                    </p>
                                    </div>
                            </div>

                            <div class="news-card">
                        <div class="news-img" style="background-image: url('https://media1.tenor.com/m/Hm5Hk1U_uVoAAAAd/fifa-world-cup-2026-fifa.gif'); background-position: center;"></div>
                        
                        <div class="news-content">
                            <span class="news-tag" style="background: white; color: black;">LA FIFA</span>
                            <div class="news-headline">La Fase De Grupos EXPLOTA!! </div>
                            <p style="color:#888; font-size:0.8rem; margin:0;">
                                Este 5 Diciembre la FIFA Dio a Conocer la Fase de grupos y es Impresionante!!.
                            </p>
                        </div>
                    </div>
                
                    </div>
                </div>
            </div>

            <div class="profile-card">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <div style="text-align:center;">
                        <img src="<?php echo $foto_perfil; ?>" style="width:100px; height:100px; border-radius:50%; border:2px dashed var(--neon-blue); padding:3px; object-fit:cover;">
                        <h2 style="margin:10px 0;"><?php echo strtoupper($_SESSION['username']); ?></h2>
                        <span style="color:var(--text-dim);">ID: <?php echo $_SESSION['user_id']; ?>-Z</span>
                    </div>
                    <div style="margin-top:20px; border-top:1px solid #333; padding-top:10px;">
                        <canvas id="radarChart"></canvas>
                    </div>
                    <div style="text-align:center; margin-top:15px; background:rgba(0,0,0,0.3); padding:10px;">
                        VALOR: <span style="color:var(--neon-yellow); font-size:1.3rem; font-weight:bold;"><?php echo $valor_mercado; ?></span>
                    </div>

                <?php else: ?>

                <div style="position: relative; height: 100%; display: flex; flex-direction: column; z-index: 1;">
                    
                    <div style="position: absolute; top:0; left:0; width:100%; height:100%; 
                                background: url('https://i.pinimg.com/564x/46/7c/4f/467c4f3462ba47d69d4d985a5df97793.jpg'); 
                                background-size: cover; opacity: 0.15; z-index: -1;"></div>

                   <div style="padding: 20px; flex-grow: 1; display: flex; flex-direction: column;">
            
            <div style="border-bottom: 1px solid var(--neon-blue); padding-bottom: 10px; margin-bottom: 15px; display:flex; justify-content:space-between; align-items:center;">
                <h3 style="color: var(--neon-blue); margin: 0; font-size: 1.1rem; letter-spacing: 1px;">
                    <i class="fas fa-globe"></i> RED PÚBLICA
                </h3>
                <span class="sys-blink" style="color: var(--neon-pink); font-size: 0.7rem;">● LIVE</span>
            </div>

            <p style="color: white; font-weight: bold; font-size: 0.9rem; margin-bottom: 8px;">
                <i class="fas fa-crown" style="color: var(--neon-yellow);"></i> RANKING GLOBAL (TOP 10)
            </p>

            <div style="max-height: 300px; overflow-y: auto; padding-right: 5px;">

                <div style="background: rgba(0,0,0,0.6); border-left: 3px solid var(--neon-yellow); padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">01</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/937958-1746563945.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">LAMINE YAMAL</span>
                    </div>
                    <span style="color: var(--neon-yellow); font-family: var(--font-tech);">€200M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">02</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/418560-1709108116.png?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">ERLING HAALAND</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€200M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">03</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/581678-1748102891.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">J. BELLINGHAM</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€180M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">04</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/342229-1682683695.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">KYLIAN MBAPPÉ</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€180M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">05</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/371998-1761575144.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">VINICIUS JR</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€150M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">06</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/683840-1744278342.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">PEDRI</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€140M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">07</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/580195-1711745441.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">JAMAL MUSIALA</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€140M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">08</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/566723-1762944477.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">MICHAEL OLISE</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€130M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">09</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/433177-1684155052.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">BUKAYO SAKA</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€130M</span>
                </div>

                <div style="background: rgba(0,0,0,0.4); border-left: 3px solid #ccc; padding: 8px; margin-bottom: 5px; display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center;">
                        <span style="color: #666; font-weight: bold; margin-right: 10px;">10</span>
                        <img src="https://img.a.transfermarkt.technology/portrait/small/369081-1731018042.jpg?lm=1" style="width:25px; height:25px; border-radius:50%; margin-right:10px; border:1px solid #444;">
                        <span style="color: white; font-weight: bold; font-size:0.85rem;">FEDE VALVERDE</span>
                    </div>
                    <span style="color: #ccc; font-family: var(--font-tech);">€130M</span>
                </div>

            </div>
            <p></p>
            <p></p>
            <div>
            <p style="color: white; font-weight: bold; font-size: 0.9rem; margin-bottom: 8px;">
                <i class="fas fa-bolt" style="color: var(--neon-blue);"></i> FLASH NEWS
            </p>
            <ul style="list-style: none; padding: 0; font-size: 0.85rem; color: #aaa;">
                
                <li style="margin-bottom: 8px; border-bottom: 1px solid #333; padding-bottom: 5px;">
                    <i class="fas fa-caret-right" style="color: var(--neon-pink);"></i> 
                    <span style="color:white; font-weight:bold;">MUNDIAL 2026:</span> 
                    FIFA anuncia pausas de hidratación de 3 minutos por tiempo.
                </li>

                <li style="margin-bottom: 8px; border-bottom: 1px solid #333; padding-bottom: 5px;">
                    <i class="fas fa-caret-right" style="color: var(--neon-pink);"></i> 
                    <span style="color:white; font-weight:bold;">GOAT:</span> 
                    Messi gana la MLS y ya piensa en el Mundial 2026.
                </li>

                <li style="margin-bottom: 8px; border-bottom: 1px solid #333; padding-bottom: 5px;">
                    <i class="fas fa-caret-right" style="color: var(--neon-pink);"></i> 
                    <span style="color:white; font-weight:bold;">ALEMANIA:</span> 
                    Harry Kane marca un 'hat-trick' saliendo del banquillo con el Bayern.
                </li>

                <li style="margin-bottom: 8px; border-bottom: 1px solid #333; padding-bottom: 5px;">
                    <i class="fas fa-caret-right" style="color: var(--neon-pink);"></i> 
                    <span style="color:white; font-weight:bold;">PREMIER LEAGUE:</span> 
                    Salah explota por su suplencia: "Parece que no me quieren".
                </li>

                <li style="margin-bottom: 8px; border-bottom: 1px solid #333; padding-bottom: 5px;">
                    <i class="fas fa-caret-right" style="color: var(--neon-pink);"></i> 
                    <span style="color:white; font-weight:bold;">CHAMPIONS:</span> 
                    El City mete miedo al Real Madrid con un rabonazo de Cherki.
                </li>

                <li>
                    <i class="fas fa-caret-right" style="color: var(--neon-yellow);"></i> 
                    <span style="color:white; font-weight:bold;">BLUE LOCK:</span> 
                    El ranking global se actualizará esta medianoche.
                </li>

            </ul>
        </div>
        </div>

            <div style="padding: 20px; background: rgba(0,0,0,0.8); border-top: 1px solid #333; text-align: center;">
                <p style="color: #888; font-size: 0.8rem; margin-bottom: 10px;">
                    ¿Crees que puedes devorarlos a todos?
                </p>
                <button onclick="showModal('modal-login')" class="btn-primary" style="animation: float 3s infinite;">
                    <i class="fas fa-sign-in-alt"></i> INGRESAR AL SISTEMA
                </button>
            </div>
        </div>
        <?php endif; ?>
</div>
        </div>
    </div>

    <div id="shop" class="section-header">
        <h3><i class="fas fa-shopping-cart"></i> ARMERÍA EGOÍSTA</h3>
        <div class="line-deco"></div>
    </div>

    <div class="grid-container">
        <div class="shop-grid">
            <div class="shop-card">
                <div class="img-container">
                    <img src="https://www.futbolemotion.com/imagescms/postblogs/21968/grandes/messi.webp" class="shop-img">
                </div>
                <div class="shop-info">
                    <span class="shop-category">CALZADO De MESSI</span>
                    <h4 class="shop-title">ADIDAS X Crazyfast League Messi FG</h4>
                    <div><span class="stat-badge"><i class="fas fa-bolt"></i> VELOCIDAD +5</span></div>
                    <div class="shop-footer">
                        <span class="shop-price">$500</span>
                        <a href="https://www.dportenis.mx/Taquetes-adidas-X-Crazyfast-League-Messi-FG-Hombre-1029812-0901?srsltid=AfmBOoq60ZfQrls0emAIsg6BySnfthxWI0o0D1NG84eZBbeZz16kbztm" class="btn-buy">COMPRAR</a>
                    </div>
                </div>
            </div>

             <?php
            $prods = $conexion->query("SELECT * FROM productos");
            if ($prods && $prods->num_rows > 0):
                while($p = $prods->fetch_assoc()):
                    $imgUrl = !empty($p['imagen']) ? $p['imagen'] : 'https://i.pinimg.com/originals/c6/30/3d/c6303d36637318029515569420790483.png';
            ?>
            <div class="shop-card">
                <div class="img-container"><img src="<?php echo $imgUrl; ?>" class="shop-img"></div>
                <div class="shop-info">
                    <span class="shop-category">IMPORTADO</span>
                    <h4 class="shop-title"><?php echo $p['nombre']; ?></h4>
                    <div><span class="stat-badge">STATS RANDOM</span></div>
                    <div class="shop-footer">
                        <span class="shop-price"><?php echo $p['precio']; ?></span>
                        <a href="<?php echo $p['link_compra']; ?>" target="_blank" class="btn-buy">COMPRAR</a>
                    </div>
                </div>
            </div>
            <?php endwhile; endif; ?>
        </div>
    </div>

 <div class="section-header">
        <h3><i class="fas fa-trophy"></i> ZONA DE SELECCIÓN</h3>
        <div class="line-deco"></div>
    </div>

    <div class="grid-container">

        <?php 
        // ---------------------------------------------------------
        // 1. LÓGICA DEL BOTÓN SOLICITAR (SOLO PARA NO ADMINS)
        // ---------------------------------------------------------
        if (isset($_SESSION['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] != 'admin'): 
            
            $mi_id = $_SESSION['user_id'];
            $limite_torneos = 3; // Máximo de torneos permitidos

            // Contamos cuántos torneos ha creado el usuario (usando 'creador_id')
            $query_count = "SELECT COUNT(*) as total FROM torneos WHERE creador_id = '$mi_id' AND (status = 'PENDIENTE' OR status = 'ABIERTO')";
            $res_count = $conexion->query($query_count);
            
            if ($res_count) {
                $data_count = $res_count->fetch_assoc();
                $mis_solicitudes = $data_count['total'];
            } else {
                $mis_solicitudes = 0;
            }
        ?>

            <?php if ($mis_solicitudes < $limite_torneos): ?>
                <div class="data-card" style="border: 2px dashed var(--neon-yellow); align-items:center; justify-content:center; cursor:pointer; min-height:200px;" onclick="showModal('modal-crear')">
                    <i class="fas fa-plus-circle" style="font-size:3rem; color:var(--neon-yellow); transition:0.3s;"></i>
                    <span style="color:var(--neon-yellow); margin-top:15px; font-weight:bold;">SOLICITAR TORNEO</span>
                    <span style="font-size: 0.8rem; color: #fff; margin-top:8px; background: rgba(0,0,0,0.6); padding: 2px 8px; border-radius: 4px;">
                        SOLICITUDES: <?php echo $mis_solicitudes; ?> / <?php echo $limite_torneos; ?>
                    </span>
                </div>

            <?php else: ?>
                <div class="data-card" style="border: 2px solid #444; background: rgba(20, 20, 20, 0.8); align-items:center; justify-content:center; cursor:not-allowed; min-height:200px; opacity: 0.8;">
                    <i class="fas fa-lock" style="font-size:3rem; color:#666;"></i>
                    <span style="color:#888; margin-top:15px; font-weight:bold;">LÍMITE ALCANZADO</span>
                    <span style="color: #ff4444; font-size:0.8rem; margin-top:5px;">
                        Has creado el máximo de <?php echo $limite_torneos; ?> torneos.
                    </span>
                </div>
            <?php endif; ?>

        <?php endif; // Fin del if (role != admin) ?>


       <?php
        // ---------------------------------------------------------
        // 2. LISTADO DE TORNEOS EXISTENTES (ACTUALIZADO CON FECHAS)
        // ---------------------------------------------------------
        $resT = $conexion->query("SELECT * FROM torneos WHERE status != 'PENDIENTE'");
        
        if ($resT && $resT->num_rows > 0):
            while($tor = $resT->fetch_assoc()):
                $esMiTorneo = (isset($miTorneoActual) && $miTorneoActual == $tor['nombre_torneo']);
                
                // Calculamos cuántos días faltan o si ya empezó
                $fecha_inicio = new DateTime($tor['fecha_inicio']);
                $hoy = new DateTime();
                $intervalo = $hoy->diff($fecha_inicio);
                $status_tiempo = ($hoy > $fecha_inicio) ? "EN CURSO" : "Faltan " . $intervalo->days . " días";
        ?>
        
        <div class="data-card" style="position:relative; overflow:hidden;">
            <div style="position:absolute; top:0; right:0; background:var(--neon-blue); color:black; font-weight:bold; font-size:0.7rem; padding:2px 8px;">
                <?php echo $status_tiempo; ?>
            </div>

            <h4 style="color:var(--neon-blue); margin-top:10px; text-transform:uppercase; letter-spacing:1px;">
                <i class="fas fa-trophy"></i> <?php echo $tor['nombre_torneo']; ?>
            </h4>
            
            <div style="font-size:0.85rem; color:#ccc; margin:15px 0; border-top:1px solid #333; border-bottom:1px solid #333; padding:10px 0;">
                <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                    <span><i class="fas fa-layer-group" style="color:var(--neon-pink);"></i> Cat: <strong><?php echo $tor['categoria']; ?></strong></span>
                    <span><i class="fas fa-venus-mars" style="color:var(--neon-pink);"></i> Rama: <strong><?php echo $tor['rama']; ?></strong></span>
                </div>
                
                <div style="display:flex; justify-content:space-between; margin-bottom:5px;">
                    <span><i class="fas fa-calendar-alt" style="color:var(--neon-yellow);"></i> Inicio: <strong><?php echo date("d/m/Y", strtotime($tor['fecha_inicio'])); ?></strong></span>
                    <span><i class="fas fa-flag-checkered" style="color:var(--neon-yellow);"></i> Fin: <strong><?php echo date("d/m/Y", strtotime($tor['fecha_fin'])); ?></strong></span>
                </div>

                <div style="margin-top:8px;">
                    <i class="fas fa-chess-board"></i> Formato: <span style="color:white;"><?php echo $tor['tipo_torneo']; ?></span>
                </div>
                <div style="margin-top:5px;">
                    <i class="fas fa-gem"></i> Premio: <span style="color:var(--neon-yellow); font-weight:bold;"><?php echo $tor['premio']; ?></span>
                </div>
            </div>
            
            <button onclick="verRivales('<?php echo $tor['nombre_torneo']; ?>')" 
                    style="width:100%; background:rgba(0, 240, 255, 0.1); border:1px solid var(--neon-blue); color:var(--neon-blue); margin-bottom:10px; cursor:pointer; padding:8px; font-size:0.8rem; font-weight:bold; transition:0.3s;">
                <i class="fas fa-users"></i> VER LISTA DE CONVOCADOS
            </button>
            
            <?php if (isset($_SESSION['user_id'])): ?>
                <?php if ($esMiTorneo): ?>
                    <form method="POST">
                        <input type="hidden" name="action" value="abandonar_torneo">
                        <input type="hidden" name="nombre_torneo" value="<?php echo $tor['nombre_torneo']; ?>">
                        <button class="btn-danger" style="font-weight:bold;">
                            <i class="fas fa-sign-out-alt"></i> ABANDONAR COMPETENCIA
                        </button>
                    </form>
                <?php elseif (isset($miTorneoActual) && $miTorneoActual): ?>
                    <button class="btn-danger" style="border-color:#555; color:#555; cursor:not-allowed; background:transparent;">
                        🚫 YA ESTÁS EN OTRO TORNEO
                    </button>
                <?php else: ?>
                    <form method="POST">
                        <input type="hidden" name="action" value="unirse_torneo">
                        <input type="hidden" name="nombre_torneo" value="<?php echo $tor['nombre_torneo']; ?>">
                        <button class="btn-primary">
                            <i class="fas fa-file-signature"></i> INSCRIBIRSE AHORA
                        </button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php endwhile; ?>

        <?php else: // SI NO HAY TORNEOS ?>
            <div class="data-card" style="align-items:center; justify-content:center; border: 1px dashed #333; background: rgba(0,0,0,0.2); opacity: 0.7; grid-column: 1 / -1;">
                <i class="fas fa-lock" style="font-size: 3rem; color: #333; margin-bottom: 15px;"></i>
                <h4 style="color: #666; margin: 0;">FASES BLOQUEADAS</h4>
                <p style="color: #444; font-size: 0.8rem; margin-top: 5px;">
                    No hay torneos activos actualmente. Espera la selección.
                </p>
            </div>
        <?php endif; ?>

    </div> </main>

<div id="modal-login" class="modal-overlay hidden">
    <div class="modal-window">
        <h3 style="color:var(--neon-blue); margin-bottom:20px;">ACCESO AL SISTEMA</h3>
        <form method="POST">
            <input type="hidden" name="action" value="login">
            <input type="text" name="username" placeholder="ID de Usuario" required>
            
            <div style="position:relative; margin-bottom:15px;">
                <input type="password" id="passInput" name="password" placeholder="Clave de Acceso" required style="margin-bottom:0; padding-right:40px;">
                
                <span onclick="togglePassword()" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:var(--neon-blue);">
                    <i class="fas fa-eye" id="eyeIcon"></i>
                </span>
            </div>
            <button class="btn-primary">ENTRAR</button>
        </form>
        <button onclick="closeModal('modal-login')" class="btn-hud" style="width:100%; border:none; margin-top:10px; color:#666;">CERRAR</button>
        <button onclick="closeModal('modal-login'); showModal('modal-registro')" style="background:none; color:white; border:none; width:100%; margin-top:15px; cursor:pointer;">¿NO TIENES ID? <span style="color:var(--neon-blue);">REGÍSTRATE</span></button>
    </div>
</div>

<div id="modal-registro" class="modal-overlay hidden">
    <div class="modal-window">
        <h3 style="color:white; margin-bottom:20px;">NUEVO EGOÍSTA</h3>
        <form method="POST">
            <input type="hidden" name="action" value="register">
            <input type="text" name="username" placeholder="Nombre Clave" required>
            <input type="password" name="password" placeholder="Contraseña" required>
            <button class="btn-primary" style="background:white; color:black;">CREAR CUENTA</button>
        </form>
        <button onclick="closeModal('modal-registro')" class="btn-hud" style="width:100%; border:none; margin-top:10px; color:#666;">CANCELAR</button>
    </div>
</div>
<div id="modal-notificaciones" class="modal-overlay hidden">
    <div class="modal-window" style="width: 500px;">
        <h3 style="color:var(--neon-blue); margin-bottom:20px; border-bottom:1px solid #333; padding-bottom:10px;">
            <i class="fas fa-envelope-open-text"></i> CENTRO DE MENSAJES
        </h3>
        
        <div style="max-height: 400px; overflow-y: auto; padding-right:5px;">
            
            <?php if (!empty($ofertas_pendientes)): ?>
                <p style="color:var(--neon-yellow); font-weight:bold; font-size:0.8rem;">PROPUESTAS DE CONTRATO</p>
                <?php foreach ($ofertas_pendientes as $oferta): ?>
                    <div style="background: rgba(242, 255, 0, 0.1); border: 1px solid var(--neon-yellow); padding: 15px; margin-bottom: 15px; border-radius:5px;">
                        <div style="display:flex; align-items:center; margin-bottom:10px;">
                            <img src="<?php echo !empty($oferta['logo_url']) ? $oferta['logo_url'] : 'https://cdn-icons-png.flaticon.com/512/10609/10609019.png'; ?>" style="width:40px; height:40px; margin-right:10px;">
                            <div>
                                <strong style="color:white; display:block;"><?php echo $oferta['nombre_equipo']; ?></strong>
                                <span style="font-size:0.8rem; color:#ccc;">Te quiere en sus filas</span>
                            </div>
                        </div>
                        <p style="color:#aaa; font-size:0.9rem; font-style:italic;">"<?php echo $oferta['mensaje']; ?>"</p>
                        
                        <div style="display:flex; gap:10px; margin-top:10px;">
                            <form method="POST" style="flex:1;">
                                <input type="hidden" name="responder_oferta" value="1">
                                <input type="hidden" name="id_oferta" value="<?php echo $oferta['id_oferta']; ?>">
                                <input type="hidden" name="respuesta" value="ACEPTAR">
                                <button class="btn-primary" style="padding:8px; font-size:0.8rem;">ACEPTAR</button>
                            </form>
                            <form method="POST" style="flex:1;">
                                <input type="hidden" name="responder_oferta" value="1">
                                <input type="hidden" name="id_oferta" value="<?php echo $oferta['id_oferta']; ?>">
                                <input type="hidden" name="respuesta" value="RECHAZAR">
                                <button class="btn-danger" style="padding:8px; font-size:0.8rem;">RECHAZAR</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
                <hr style="border-color:#333; margin:20px 0;">
            <?php endif; ?>

            <p style="color:var(--neon-blue); font-weight:bold; font-size:0.8rem;">NOTIFICACIONES DEL SISTEMA</p>
            <?php if ($num_notificaciones > 0): ?>
                <?php foreach ($notificaciones as $notif): ?>
                    <div style="background: rgba(255, 0, 85, 0.1); border-left: 3px solid var(--neon-pink); padding: 10px; margin-bottom: 10px;">
                        <div style="font-size: 0.7rem; color: #888; margin-bottom: 3px;">
                            <?php echo $notif['fecha']; ?>
                        </div>
                        <div style="color: white; font-family: var(--font-tech); font-size:0.9rem;">
                            <?php echo $notif['mensaje']; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color:#666; text-align:center; padding:10px;">No tienes mensajes nuevos.</p>
            <?php endif; ?>
        </div>

        <button onclick="closeModal('modal-notificaciones')" class="btn-hud" style="width:100%; margin-top:20px; border-color:#555; color:#888;">CERRAR</button>
    </div>
</div>
<div id="modal-crear" class="modal-overlay hidden">
    <div class="modal-window">
        <h3 style="color:var(--neon-yellow); margin-bottom:20px; text-transform:uppercase; letter-spacing:2px;">
            <i class="fas fa-file-contract"></i> PROYECTO DE TORNEO
        </h3>
        
        <form method="POST">
            <input type="hidden" name="action" value="solicitar_torneo">
            
            <input type="text" name="nombre_torneo" placeholder="NOMBRE DEL PROYECTO" required 
                   style="border-left: 3px solid var(--neon-yellow); font-weight:bold;">
            
            <div style="display:flex; gap:10px;">
                <input type="text" name="categoria" placeholder="CATEGORÍA (Ej: Sub-20)" required>
                <select name="rama" style="background:rgba(0,0,0,0.5); border:1px solid #444; color:#aaa; padding:12px; font-family:var(--font-tech); outline:none; flex:1;">
                    <option value="Mixto">RAMA: MIXTO</option>
                    <option value="Varonil">RAMA: VARONIL</option>
                    <option value="Femenil">RAMA: FEMENIL</option>
                </select>
            </div>

            <div style="margin: 15px 0; border: 1px dashed #444; padding: 10px;">
                <label style="color:var(--neon-blue); font-size:0.8rem; display:block; margin-bottom:5px;">INICIO DE OPERACIÓN:</label>
                <input type="date" name="fecha_inicio" required 
                       style="color-scheme: dark; background:#111; color:white; border:1px solid var(--neon-blue);">
                
                <label style="color:var(--neon-yellow); font-size:0.8rem; display:block; margin-top:10px; margin-bottom:5px;">DURACIÓN DEL EVENTO:</label>
                <select name="duracion" required style="width:100%; background:#111; border:1px solid var(--neon-yellow); color:white; padding:12px; font-family:var(--font-tech);">
                    <option value="3">⚡ RIVALRY BATTLE (3 DÍAS)</option>
                    <option value="7">🔥 1RA SELECCIÓN (1 SEMANA)</option>
                    <option value="15">⚔️ 2DA SELECCIÓN (15 DÍAS)</option>
                    <option value="30">🏆 LIGA NEO EGOIST (1 MES)</option>
                    <option value="90">🌍 U-20 WORLD CUP (3 MESES)</option>
                </select>
            </div>

            <input type="text" name="tipo_torneo" placeholder="FORMATO (Ej: Eliminatoria)" required>
            <input type="text" name="premio" placeholder="RECOMPENSA / PREMIO" required>
            
            <button class="btn-primary" style="background:var(--neon-yellow); color:black; margin-top:10px;">
                INICIAR PROYECTO
            </button>
        </form>
        
        <button onclick="closeModal('modal-crear')" class="btn-hud" style="width:100%; border:none; margin-top:10px; color:#666;">CANCELAR</button>
    </div>
</div>

<div id="modal-rivales" class="modal-overlay hidden">
    <div class="modal-window" style="width: 400px;">
        <h3 style="color:var(--neon-blue); text-align:center; border-bottom:1px solid #333; padding-bottom:10px;">
            LISTA DE CONVOCADOS
        </h3>
        <div id="lista-jugadores-content" style="max-height:300px; overflow-y:auto; margin-top:10px;">
            </div>
        <button onclick="closeModal('modal-rivales')" class="btn-hud" style="width:100%; margin-top:15px; border-color:#555; color:#888;">CERRAR</button>
    </div>
</div>

<script>
    function showModal(id) { document.getElementById(id).classList.remove('hidden'); }
    function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

    <?php if (isset($_SESSION['user_id'])): ?>
    const ctx = document.getElementById('radarChart').getContext('2d');
    new Chart(ctx, {
        type: 'radar',
        data: {
            labels: ['TIRO', 'PASE', 'REGATE', 'DEF', 'FIS', 'VEL'],
            datasets: [{
                label: 'STATS',
                data: <?php echo json_encode($stats); ?>,
                backgroundColor: 'rgba(0, 240, 255, 0.2)',
                borderColor: '#00f0ff',
                borderWidth: 2,
                pointBackgroundColor: '#fff',
                pointBorderColor: '#00f0ff',
                pointHoverRadius: 6
            }]
        },
        options: {
            scales: {
                r: {
                    angleLines: { color: 'rgba(255, 255, 255, 0.1)' },
                    grid: { color: 'rgba(255, 255, 255, 0.1)' },
                    pointLabels: { 
                        color: '#8892b0', 
                        font: { family: "'Share Tech Mono', monospace", size: 11 } 
                    },
                    ticks: { display: false, max: 100 }
                }
            },
            plugins: { legend: { display: false } },
            animation: { duration: 2000, easing: 'easeOutQuart' } 
        }
    });
    <?php endif; ?>

    // NUEVO: Función para abrir/cerrar el menú de usuario
    function toggleUserMenu() {
        let subMenu = document.getElementById("subMenu");
        subMenu.classList.toggle("open-menu");
    }

    // Opcional: Cerrar menú si haces clic fuera
    window.onclick = function(event) {
        if (!event.target.matches('.nav-avatar')) {
            let dropdowns = document.getElementsByClassName("sub-menu-wrap");
            for (let i = 0; i < dropdowns.length; i++) {
                let openDropdown = dropdowns[i];
                if (openDropdown.classList.contains('open-menu')) {
                    openDropdown.classList.remove('open-menu');
                }
            }
        }
        // Mantener la lógica existente de cerrar modales si es necesario...
    }


    // FUNCIÓN PARA VER/OCULTAR CONTRASEÑA
    function togglePassword() {
        var input = document.getElementById("passInput");
        var icon = document.getElementById("eyeIcon");
        
        if (input.type === "password") {
            input.type = "text"; // Muestra el texto
            icon.classList.remove("fa-eye");
            icon.classList.add("fa-eye-slash"); // Cambia icono a "ojo tachado"
        } else {
            input.type = "password"; // Oculta el texto
            icon.classList.remove("fa-eye-slash");
            icon.classList.add("fa-eye"); // Cambia icono a "ojo normal"
        }
    }

    // FUNCIÓN PARA CARGAR RIVALES (NUEVA)
    function verRivales(nombreTorneo) {
        const contenedor = document.getElementById('lista-jugadores-content');
        contenedor.innerHTML = '<p style="text-align:center; color:#888;">Cargando datos del Blue Lock...</p>';
        
        showModal('modal-rivales'); // Abrimos la ventana vacía primero

        fetch('ver_participantes.php?torneo=' + encodeURIComponent(nombreTorneo))
            .then(response => response.json())
            .then(data => {
                if(data.length === 0) {
                    contenedor.innerHTML = '<p style="text-align:center; color:#ff0055;">Aún no hay egoístas inscritos.</p>';
                    return;
                }

                let html = '';
                data.forEach(jugador => {
                    html += `
                    <div style="display:flex; align-items:center; background:rgba(255,255,255,0.05); margin-bottom:8px; padding:8px; border-left:2px solid var(--neon-blue);">
                        <img src="${jugador.foto_url}" style="width:40px; height:40px; border-radius:50%; object-fit:cover; margin-right:10px;">
                        <div>
                            <div style="font-weight:bold; color:white; font-size:0.9rem;">${jugador.nombre_completo}</div>
                            <div style="font-size:0.75rem; color:#888;">${jugador.posicion} • ${jugador.valor_mercado || '¥ 0'}</div>
                        </div>
                    </div>
                    `;
                });
                contenedor.innerHTML = html;
            })
            .catch(err => {
                contenedor.innerHTML = '<p style="color:red;">Error de conexión.</p>';
            });
    }

    // 1. BLOQUEAR CLIC DERECHO
    document.addEventListener('contextmenu', function(e) {
        e.preventDefault();
        
    });

    // 2. BLOQUEAR ATAJOS DE TECLADO (F12, Ctrl+U, Ctrl+Shift+I)
    document.onkeydown = function(e) {
        
        // Bloquear F12
        if(e.keyCode == 123) {
            return false;
        }
        
        // Bloquear Ctrl+I (Inspeccionar)
        if(e.ctrlKey && e.shiftKey && e.keyCode == 'I'.charCodeAt(0)) {
            return false;
        }

        // Bloquear Ctrl+C (Copiar) - Opcional, si quieres ser muy estricto
        // if(e.ctrlKey && e.keyCode == 'C'.charCodeAt(0)) {
        //     return false;
        // }

        // Bloquear Ctrl+J (Consola)
        if(e.ctrlKey && e.shiftKey && e.keyCode == 'J'.charCodeAt(0)) {
            return false;
        }

        // Bloquear Ctrl+U (Ver Código Fuente)
        if(e.ctrlKey && e.keyCode == 'U'.charCodeAt(0)) {
            return false;
        }

          if(e.ctrlKey && e.keyCode == 'S'.charCodeAt(0)) {
            return false;
        }
    }
</script>
</body>
</html>