<?php
session_start();
$conexion = new mysqli("localhost", "root", "", "bluelock_system");

// SEGURIDAD
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: Blue_1Lock.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. APROBAR SOLICITUD
    if (isset($_POST['accion']) && $_POST['accion'] == 'aprobar_torneo') {
        $id = $_POST['id_torneo'];
        $conexion->query("UPDATE torneos SET status='ABIERTO' WHERE id_torneo=$id");
    }

    // 2. RECHAZAR TORNEO CON MOTIVO
    if (isset($_POST['accion']) && $_POST['accion'] == 'rechazar_torneo') {
        $id_torneo = intval($_POST['id_torneo']); 
        $id_usuario = intval($_POST['id_creador']); 
        
        $motivo = $_POST['motivo_rechazo'];
        $nombre_torneo = $_POST['nombre_torneo_hidden'];

        $texto_mensaje = "TU SOLICITUD PARA EL TORNEO \"$nombre_torneo\" FUE RECHAZADA. MOTIVO: $motivo";
        $mensaje_seguro = $conexion->real_escape_string($texto_mensaje);

        $sql_notif = "INSERT INTO notificaciones (usuario_id, mensaje, tipo) VALUES ($id_usuario, '$mensaje_seguro', 'alerta')";
        
        if ($conexion->query($sql_notif)) {
            $conexion->query("DELETE FROM torneos WHERE id_torneo=$id_torneo");
        } 
        
        header("Location: admin_panel.php");
        exit();
    }

    // 3. AGREGAR TORNEO DIRECTO
    if (isset($_POST['accion']) && $_POST['accion'] == 'add_torneo') {
        $nom = $_POST['nombre_torneo'];
        $cat = $_POST['categoria'];
        $rama = $_POST['rama'];
        $f_ini = $_POST['fecha_inicio'];
        $f_fin = $_POST['fecha_fin'];
        $tipo = $_POST['tipo_torneo'];
        $premio = $_POST['premio'];
        $sql = "INSERT INTO torneos (nombre_torneo, categoria, rama, fecha_inicio, fecha_fin, tipo_torneo, premio, status, creador_id) VALUES ('$nom', '$cat', '$rama', '$f_ini', '$f_fin', '$tipo', '$premio', 'ABIERTO', ".$_SESSION['user_id'].")";
        $conexion->query($sql);
    }

    // 4. BORRAR TORNEO ACTIVO (ESTO ERA LO QUE FALTABA)
    if (isset($_POST['accion']) && $_POST['accion'] == 'borrar_torneo') {
        $id = intval($_POST['id_torneo']);
        // Borramos el torneo
        $conexion->query("DELETE FROM torneos WHERE id_torneo=$id");
        
        // Opcional: Borrar inscripciones de ese torneo para limpiar basura
        // $conexion->query("DELETE FROM inscripciones WHERE torneo_id=$id"); 
        
        header("Location: admin_panel.php");
        exit();
    }

    // 5. TIENDA - BORRAR PRODUCTO
    if (isset($_POST['accion']) && $_POST['accion'] == 'borrar_prod') {
        $id = $_POST['id_producto'];
        $conexion->query("DELETE FROM productos WHERE id=$id");
        header("Location: admin_panel.php");
        exit();
    }
    
    // 6. TIENDA - AGREGAR PRODUCTO (Faltaba en tu lógica PHP aunque estaba el formulario)
    if (isset($_POST['accion']) && $_POST['accion'] == 'add_producto') {
        $nom = $conexion->real_escape_string($_POST['nombre']);
        $pre = $conexion->real_escape_string($_POST['precio']);
        $img = $conexion->real_escape_string($_POST['imagen']);
        $lnk = $conexion->real_escape_string($_POST['link']);
        
        $sql = "INSERT INTO productos (nombre, precio, imagen, link_compra) VALUES ('$nom', '$pre', '$img', '$lnk')";
        $conexion->query($sql);
        header("Location: admin_panel.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>PANEL ADMIN BLUE LOCK</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
    body { background: #0b0c15; color: white; font-family: monospace; padding: 20px; }
    h2 { color: #00f0ff; border-bottom: 1px solid #00f0ff; padding-bottom:10px; }
    .container { display: flex; gap: 20px; }
    .col { flex: 1; background: #14161f; padding: 20px; border: 1px solid #333; }
    input, select, button { width: 100%; padding: 10px; margin-bottom: 10px; background: #000; border: 1px solid #333; color: white; }
    button { background: #00f0ff; color: black; font-weight: bold; cursor: pointer; }
    .item { border-bottom: 1px solid #333; padding: 10px 0; display: flex; justify-content: space-between; align-items: center; }
    .pending-box { border: 1px solid #f2ff00; background: rgba(242,255,0,0.05); padding: 15px; margin-bottom: 10px; }
</style>
</head>
<body>

<div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #333; padding-bottom:15px; margin-bottom:20px;">
    <h1><i class="fas fa-shield-alt"></i> PANEL DE CONTROL</h1>
    <div>
        <a href="Blue_1Lock.php" style="background:#00f0ff; color:black; padding:10px; text-decoration:none; font-weight:bold; margin-right:10px;">VOLVER A LA WEB</a>
        <a href="admin_players.php" style="background:#f2ff00; color:black; padding:10px 20px; text-decoration:none; font-weight:bold;">
            <i class="fas fa-chart-line"></i> EVALUAR JUGADORES
        </a>
    </div>
</div>

<div style="margin-bottom: 30px;">
    <h2 style="color:#f2ff00; border-bottom: 1px solid #f2ff00; padding-bottom: 10px;">
        <i class="fas fa-bell"></i> SOLICITUDES DE USUARIOS
    </h2>
    
    <?php
    $pendientes = $conexion->query("SELECT * FROM torneos WHERE status = 'PENDIENTE'");
    
    if($pendientes->num_rows > 0):
        while($p = $pendientes->fetch_assoc()):
    ?>
    <div class="pending-box">
        <div style="display:flex; justify-content:space-between;">
            <strong style="font-size:1.2rem; color:white;"><?php echo $p['nombre_torneo']; ?></strong>
            <span style="color:#f2ff00; border:1px solid #f2ff00; padding:2px 5px; font-size:0.8rem;">PENDIENTE</span>
        </div>
        
        <div style="color:#aaa; font-size:0.9rem; margin:10px 0;">
            ID Torneo: <?php echo $p['id_torneo']; ?> | Creado por Usuario ID: <?php echo $p['creador_id']; ?><br>
            Cat: <?php echo $p['categoria']; ?> | Rama: <?php echo $p['rama']; ?> | Premio: <?php echo $p['premio']; ?>
        </div>
        
        <div style="display:flex; flex-direction:column; gap:10px; margin-top:10px;">
        
        <form method="POST" style="width:100%;">
            <input type="hidden" name="accion" value="aprobar_torneo">
            <input type="hidden" name="id_torneo" value="<?php echo $p['id_torneo']; ?>">
            <button type="submit" style="background:#00ff55; color:black; border:none; padding:10px; width:100%; font-weight:bold; cursor:pointer;">
                ✅ APROBAR SOLICITUD
            </button>
        </form>
        
        <form method="POST" style="width:100%; border-top:1px dashed #555; padding-top:10px;">
            <input type="hidden" name="accion" value="rechazar_torneo">
            <input type="hidden" name="id_torneo" value="<?php echo $p['id_torneo']; ?>">
            <input type="hidden" name="id_creador" value="<?php echo $p['creador_id']; ?>">
            <input type="hidden" name="nombre_torneo_hidden" value="<?php echo $p['nombre_torneo']; ?>">
            
            <input type="text" name="motivo_rechazo" placeholder="Escribe aquí por qué lo rechazas..." required 
                   style="background:#220000; color:#ffaaaa; border:1px solid #ff0055; margin-bottom:5px;">
            
            <button type="submit" style="background:#ff0055; color:white; border:none; padding:10px; width:100%; font-weight:bold; cursor:pointer;">
                ❌ RECHAZAR Y NOTIFICAR
            </button>
        </form>

    </div>
    </div>
    <?php endwhile; else: ?>
        <p style="color:#888; border:1px dashed #444; padding:15px; text-align:center;">No hay solicitudes pendientes en este momento.</p>
    <?php endif; ?>
</div>


<div class="container" style="margin-top:30px;">
    
    <div class="col">
        <h2>CREAR TORNEO OFICIAL</h2>
        <form method="POST">
            <input type="hidden" name="accion" value="add_torneo">
            <input type="text" name="nombre_torneo" placeholder="Nombre" required>
            <input type="text" name="categoria" placeholder="Categoría" required>
            <select name="rama"><option>Varonil</option><option>Femenil</option><option>Mixto</option></select>
            <label>Fechas:</label> <input type="date" name="fecha_inicio" required> <input type="date" name="fecha_fin" required>
            <input type="text" name="tipo_torneo" placeholder="Formato" required>
            <input type="text" name="premio" placeholder="Premio" required>
            <button type="submit">CREAR</button>
        </form>

        <h3>ACTIVOS</h3>
        <?php $res = $conexion->query("SELECT * FROM torneos WHERE status != 'PENDIENTE'"); while($t = $res->fetch_assoc()): ?>
        <div class="item">
            <span><?php echo $t['nombre_torneo']; ?></span>
            
            <form method="POST" style="margin:0; width:auto;">
                <input type="hidden" name="accion" value="borrar_torneo"> <input type="hidden" name="id_torneo" value="<?php echo $t['id_torneo']; ?>">
                <button type="submit" style="background:red; color:white; padding:5px 10px;" onclick="return confirm('¿Borrar torneo?');">X</button>
            </form>
            </div>
        <?php endwhile; ?>
    </div>

    <div class="col">
        <h2>TIENDA</h2>
        
        <form method="POST">
            <input type="hidden" name="accion" value="add_producto">
            <input type="text" name="nombre" placeholder="Nombre" required>
            <input type="text" name="precio" placeholder="Precio (Ej: ¥ 5,000)" required>
            <input type="text" name="imagen" placeholder="URL Imagen" required>
            <input type="text" name="link" placeholder="Link de compra" required>
            <button type="submit">GUARDAR PRODUCTO</button>
        </form>
        
        <h3>PRODUCTOS</h3>
        <?php 
        $prod = $conexion->query("SELECT * FROM productos"); 
        if($prod) {
            while($p = $prod->fetch_assoc()): 
        ?>
        <div class="item">
            <span><?php echo $p['nombre']; ?></span>
            
            <form method="POST" style="margin:0; width:auto;">
                <input type="hidden" name="accion" value="borrar_prod">
                <input type="hidden" name="id_producto" value="<?php echo $p['id']; ?>">
                <button type="submit" 
                        style="background:transparent; border:1px solid #ff0055; color:#ff0055; padding:5px 10px; cursor:pointer;" 
                        onclick="return confirm('¿Seguro que quieres eliminar este producto de la tienda?');">
                    X
                </button>
            </form>
        </div>
        <?php 
            endwhile; 
        } 
        ?>
    </div>

</div>

</body>
</html>