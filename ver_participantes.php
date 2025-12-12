<?php
// ver_participantes.php
error_reporting(0);
header('Content-Type: application/json; charset=utf-8');

$conexion = new mysqli("localhost", "root", "", "bluelock_system");

if(isset($_GET['torneo'])) {
    $torneo = $conexion->real_escape_string($_GET['torneo']);
    
    // Unimos la tabla de inscripciones con la de jugadores para sacar nombre y foto
    $sql = "SELECT j.nombre_completo, j.foto_url, j.posicion, j.valor_mercado 
            FROM inscripciones i 
            JOIN jugadores j ON i.usuario_id = j.usuario_id 
            WHERE i.torneo_nombre = '$torneo'";
            
    $result = $conexion->query($sql);
    
    $jugadores = [];
    while($row = $result->fetch_assoc()) {
        // Asegurar que haya foto
        if(empty($row['foto_url'])) $row['foto_url'] = "https://cdn-icons-png.flaticon.com/512/149/149071.png";
        $jugadores[] = $row;
    }
    
    echo json_encode($jugadores);
}
?>