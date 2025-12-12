<?php
session_start();
$conexion = new mysqli("localhost", "root", "", "bluelock_system");

// SEGURIDAD: SOLO ADMIN (EGO)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: Blue_1Lock.php");
    exit();
}

// LÓGICA: ACTUALIZAR STATS
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'update_stats') {
    $uid = $_POST['user_id'];
    $tiro = $_POST['tiro'];
    $pase = $_POST['pase'];
    $regate = $_POST['regate'];
    $def = $_POST['defensa'];
    $fis = $_POST['fisico'];
    $vel = $_POST['velocidad'];
    $valor = $_POST['valor']; // Ej: ¥ 50,000,000

    $sql = "UPDATE usuarios SET 
            stat_tiro=$tiro, stat_pase=$pase, stat_regate=$regate, 
            stat_defensa=$def, stat_fisico=$fis, stat_velocidad=$vel, 
            valor_mercado='$valor' 
            WHERE id=$uid";
            
    if ($conexion->query($sql)) {
        $mensaje = "EVALUACIÓN COMPLETADA. DATOS ACTUALIZADOS.";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>EGOIST EVALUATION ROOM</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
    @import url('https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@400;600;700&family=Share+Tech+Mono&display=swap');
    body { background: #050508; color: white; font-family: 'Chakra Petch', sans-serif; padding: 20px; }
    
    .header { display: flex; justify-content: space-between; border-bottom: 2px solid #f2ff00; padding-bottom: 20px; margin-bottom: 30px; }
    h1 { margin: 0; color: #f2ff00; text-shadow: 0 0 10px #f2ff00; }
    
    .grid-players { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
    
    .player-card { 
        background: #14161f; border: 1px solid #333; padding: 20px; position: relative; 
        transition: 0.3s; clip-path: polygon(0 0, 100% 0, 100% 95%, 90% 100%, 0 100%);
    }
    .player-card:hover { border-color: #00f0ff; box-shadow: 0 0 15px rgba(0, 240, 255, 0.2); }
    
    .player-name { font-size: 1.5rem; font-weight: bold; color: #00f0ff; }
    .player-role { font-family: 'Share Tech Mono'; color: #888; font-size: 0.8rem; }
    
    .stats-inputs { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 15px; }
    .stat-box label { font-size: 0.7rem; color: #888; display: block; }
    .stat-box input { 
        width: 100%; background: black; border: 1px solid #333; color: white; 
        padding: 5px; text-align: center; font-family: 'Share Tech Mono';
    }
    .stat-box input:focus { border-color: #f2ff00; outline: none; }
    
    .btn-save { 
        width: 100%; background: #f2ff00; color: black; border: none; padding: 10px; 
        font-weight: bold; margin-top: 15px; cursor: pointer; clip-path: polygon(0 0, 100% 0, 95% 100%, 0% 100%);
    }
    .btn-save:hover { background: #d4e000; }
    
    .valor-input { width: 100%; margin-top: 10px; background: #000; border: 1px solid #00f0ff; color: #00f0ff; padding: 8px; text-align: center; }
</style>
</head>
<body>

<div class="header">
    <div>
        <h1>EVALUACIÓN DE EGOÍSTAS</h1>
        <small style="color:#888;">PANEL DE ESTADÍSTICAS</small>
    </div>
    <a href="admin_panel.php" style="background:#333; color:white; padding:10px 20px; text-decoration:none; display:flex; align-items:center;">
        <i class="fas fa-arrow-left"></i> &nbsp; VOLVER
    </a>
</div>

<div class="grid-players">
    <?php
    // Obtener todos los usuarios que NO son admin
    $sql = "SELECT * FROM usuarios WHERE role != 'admin'";
    $res = $conexion->query($sql);
    
    while($u = $res->fetch_assoc()):
        // Calcular media (promedio simple)
        $media = round(($u['stat_tiro'] + $u['stat_pase'] + $u['stat_regate'] + $u['stat_defensa'] + $u['stat_fisico'] + $u['stat_velocidad']) / 6);
        $colorMedia = ($media > 80) ? '#f2ff00' : (($media > 60) ? '#00f0ff' : '#888');
    ?>
    
    <div class="player-card">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <div>
                <div class="player-name"><?php echo strtoupper($u['username']); ?></div>
                <div class="player-role">ID: <?php echo $u['id']; ?> | DELANTERO</div>
            </div>
            <div style="font-size:2rem; font-weight:bold; color:<?php echo $colorMedia; ?>;">
                <?php echo $media; ?>
            </div>
        </div>

        <form method="POST">
            <input type="hidden" name="action" value="update_stats">
            <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
            
            <input type="text" name="valor" class="valor-input" value="<?php echo $u['valor_mercado']; ?>" placeholder="Valor de Mercado">

            <div class="stats-inputs">
                <div class="stat-box"><label>TIRO</label><input type="number" name="tiro" value="<?php echo $u['stat_tiro']; ?>" min="0" max="99"></div>
                <div class="stat-box"><label>PASE</label><input type="number" name="pase" value="<?php echo $u['stat_pase']; ?>" min="0" max="99"></div>
                <div class="stat-box"><label>REGATE</label><input type="number" name="regate" value="<?php echo $u['stat_regate']; ?>" min="0" max="99"></div>
                <div class="stat-box"><label>DEFENSA</label><input type="number" name="defensa" value="<?php echo $u['stat_defensa']; ?>" min="0" max="99"></div>
                <div class="stat-box"><label>FÍSICO</label><input type="number" name="fisico" value="<?php echo $u['stat_fisico']; ?>" min="0" max="99"></div>
                <div class="stat-box"><label>VELOCIDAD</label><input type="number" name="velocidad" value="<?php echo $u['stat_velocidad']; ?>" min="0" max="99"></div>
            </div>
            
            <button type="submit" class="btn-save">ACTUALIZAR DATOS</button>
        </form>
    </div>
    <?php endwhile; ?>
</div>

</body>
</html>