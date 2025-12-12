<?php
session_start();
// CONEXIÓN
$conexion = new mysqli("localhost", "root", "", "bluelock_system");
if ($conexion->connect_error) { die("Error DB: " . $conexion->connect_error); }

// VERIFICAR SESIÓN
if (!isset($_SESSION['user_id'])) {
    header("Location: Blue_1Lock.php"); 
    exit();
}

$uid = $_SESSION['user_id'];
$mensaje = "";
$error = "";

// ---------------------------------------------------------
// 1. LÓGICA DE GUARDADO (POST)
// ---------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    $nombre_real = $conexion->real_escape_string($_POST['nombre_completo']);
    $posicion    = $conexion->real_escape_string($_POST['posicion']);
    $dorsal      = intval($_POST['numero_camiseta']);
    $ruta_final  = ""; 

    // A) MANEJO DE LA IMAGEN (UPLOAD)
    if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['foto']['tmp_name'];
        $fileName    = $_FILES['foto']['name'];
        $fileSize    = $_FILES['foto']['size'];
        $fileType    = $_FILES['foto']['type'];
        
        // Extraer extensión
        $fileNameCmps = explode(".", $fileName);
        $fileExtension = strtolower(end($fileNameCmps));
        
        // Extensiones permitidas
        $allowedfileExtensions = array('jpg', 'gif', 'png', 'jpeg', 'webp');
        
        if (in_array($fileExtension, $allowedfileExtensions)) {
            // Creamos un nombre único
            $newFileName = 'perfil_' . $uid . '_' . time() . '.' . $fileExtension;
            $uploadFileDir = './uploads/';
            
            // --- CORRECCIÓN: SI NO EXISTE LA CARPETA, LA CREA ---
            if (!file_exists($uploadFileDir)) {
                mkdir($uploadFileDir, 0777, true);
            }
            // -----------------------------------------------------

            $dest_path = $uploadFileDir . $newFileName;
            
            if(move_uploaded_file($fileTmpPath, $dest_path)) {
                $ruta_final = $dest_path; 
            } else {
                $error = "Error al mover el archivo. Verifica permisos.";
            }
        } else {
            $error = "Formato no válido. Solo JPG, PNG, WEBP.";
        }
    } // <--- ESTA LLAVE FUE LA QUE TE FALTO CERRAR ANTES

    // B) ACTUALIZAR BASA DE DATOS
    if (empty($error)) {
        // Verificar si ya existe perfil
        $check = $conexion->query("SELECT id_jugador FROM jugadores WHERE usuario_id = $uid");

        if ($check->num_rows > 0) {
            // UPDATE
            $sql = "UPDATE jugadores SET 
                    nombre_completo = '$nombre_real', 
                    posicion = '$posicion', 
                    numero_camiseta = $dorsal";
            
            // Solo actualizamos la foto si el usuario subió una nueva
            if ($ruta_final != "") {
                $sql .= ", foto_url = '$ruta_final'";
            }
            
            $sql .= " WHERE usuario_id = $uid";
            
            if ($conexion->query($sql)) $mensaje = "DATOS ACTUALIZADOS CORRECTAMENTE.";
            else $error = "Error SQL: " . $conexion->error;

        } else {
            // INSERT (Primera vez)
            if ($ruta_final == "") $ruta_final = "https://cdn-icons-png.flaticon.com/512/149/149071.png";

            $sql = "INSERT INTO jugadores (usuario_id, nombre_completo, posicion, numero_camiseta, foto_url) 
                    VALUES ($uid, '$nombre_real', '$posicion', $dorsal, '$ruta_final')";
            
            if ($conexion->query($sql)) $mensaje = "PERFIL CREADO EXITOSAMENTE.";
            else $error = "Error SQL: " . $conexion->error;
        }
    }
}

// ---------------------------------------------------------
// 2. OBTENER DATOS ACTUALES
// ---------------------------------------------------------
$sql_datos = "SELECT u.username, u.role, j.nombre_completo, j.posicion, j.numero_camiseta, j.foto_url 
              FROM usuarios u 
              LEFT JOIN jugadores j ON u.id = j.usuario_id 
              WHERE u.id = $uid";
$res = $conexion->query($sql_datos);
$data = $res->fetch_assoc();

// Valores por defecto
$foto_mostrar = !empty($data['foto_url']) ? $data['foto_url'] : "https://cdn-icons-png.flaticon.com/512/149/149071.png";
$nombre_mostrar = $data['nombre_completo'] ?? "";
$dorsal_mostrar = $data['numero_camiseta'] ?? 9;
$pos_mostrar = $data['posicion'] ?? "Delantero";
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Configuración de Perfil - Blue Lock</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@400;600;700&display=swap');
        
        body {
            background-color: #0b0c15;
            color: white;
            font-family: 'Chakra Petch', sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            background-image: radial-gradient(#1a1d2e 1px, transparent 1px);
            background-size: 30px 30px;
        }

        .container {
            background: rgba(20, 22, 31, 0.95);
            width: 800px;
            display: flex;
            border: 1px solid #00f0ff;
            box-shadow: 0 0 20px rgba(0, 240, 255, 0.15);
            border-radius: 10px;
            overflow: hidden;
            position: relative;
        }

        /* Columna Izquierda (Foto) */
        .left-col {
            width: 35%;
            background: rgba(0, 240, 255, 0.05);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 30px;
            border-right: 1px solid #333;
        }

        .avatar-preview {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            border: 3px solid #00f0ff;
            object-fit: cover;
            margin-bottom: 20px;
            box-shadow: 0 0 15px rgba(0, 240, 255, 0.3);
        }

        /* Columna Derecha (Formulario) */
        .right-col {
            width: 65%;
            padding: 40px;
        }

        h2 { color: #00f0ff; text-transform: uppercase; margin-top: 0; letter-spacing: 2px; }

        .form-group { margin-bottom: 20px; }
        label { display: block; color: #8892b0; margin-bottom: 5px; font-size: 0.9rem; }
        
        input[type="text"], input[type="number"], select {
            width: 100%;
            padding: 12px;
            background: #0b0c15;
            border: 1px solid #333;
            color: white;
            font-family: 'Chakra Petch', sans-serif;
            border-radius: 4px;
            outline: none;
            transition: 0.3s;
        }
        input:focus, select:focus { border-color: #00f0ff; }

        .readonly-input {
            background: #1a1a1a !important;
            border-color: #222 !important;
            color: #555 !important;
            cursor: not-allowed;
            font-weight: bold;
        }

        .file-upload {
            position: relative;
            display: inline-block;
            width: 100%;
        }
        .file-upload input[type="file"] { display: none; }
        .custom-file-upload {
            border: 1px dashed #00f0ff;
            display: block;
            padding: 10px;
            text-align: center;
            cursor: pointer;
            color: #00f0ff;
            font-size: 0.9rem;
            transition: 0.3s;
        }
        .custom-file-upload:hover { background: rgba(0, 240, 255, 0.1); }

        .btn-save {
            width: 100%;
            padding: 15px;
            background: #00f0ff;
            color: #000;
            font-weight: bold;
            border: none;
            cursor: pointer;
            font-size: 1rem;
            text-transform: uppercase;
            margin-top: 10px;
            clip-path: polygon(0 0, 100% 0, 95% 100%, 0% 100%);
        }
        .btn-save:hover { background: white; box-shadow: 0 0 15px #00f0ff; }

        .btn-back {
            display: inline-block;
            margin-top: 15px;
            color: #ff0055;
            text-decoration: none;
            font-size: 0.9rem;
            border: 1px solid #ff0055;
            padding: 8px 15px;
            transition: 0.3s;
        }
        .btn-back:hover { background: #ff0055; color: white; }

        .alert { padding: 10px; margin-bottom: 15px; text-align: center; font-size: 0.9rem; }
        .success { background: rgba(0, 255, 0, 0.1); border: 1px solid #00ff00; color: #00ff00; }
        .error { background: rgba(255, 0, 0, 0.1); border: 1px solid #ff0055; color: #ff0055; }

    </style>
</head>
<body>

<div class="container">
    
    <div class="left-col">
        <img src="<?php echo $foto_mostrar; ?>" id="imgPreview" class="avatar-preview">
        
        <div style="text-align:center;">
            <h3 style="margin:0;"><?php echo strtoupper($data['username']); ?></h3>
            <span style="color: #ff0055; font-size: 0.8rem;">ID: <?php echo $uid; ?>-BL</span>
        </div>
    </div>

    <div class="right-col">
        <h2><i class="fas fa-cog"></i> Editar Perfil</h2>
        
        <?php if($mensaje) echo "<div class='alert success'>$mensaje</div>"; ?>
        <?php if($error) echo "<div class='alert error'>$error</div>"; ?>

        <form method="POST" enctype="multipart/form-data">
            
            <div style="display:flex; gap:15px;">
                <div class="form-group" style="flex:1;">
                    <label>ID de Sistema (Bloqueado)</label>
                    <input type="text" value="<?php echo $uid; ?>" class="readonly-input" readonly>
                </div>
                <div class="form-group" style="flex:1;">
                    <label>Usuario (Bloqueado)</label>
                    <input type="text" value="<?php echo $data['username']; ?>" class="readonly-input" readonly>
                </div>
            </div>

            <div class="form-group">
                <label>Nombre de Jugador</label>
                <input type="text" name="nombre_completo" value="<?php echo $nombre_mostrar; ?>" placeholder="Tu nombre real o apodo" required>
            </div>

            <div class="form-group">
                <label>Cambiar Foto de Perfil</label>
                <div class="file-upload">
                    <label for="file-upload" class="custom-file-upload">
                        <i class="fas fa-camera"></i> Seleccionar nueva imagen...
                    </label>
                    <input id="file-upload" type="file" name="foto" onchange="previewImage(event)"/>
                </div>
            </div>

            <div style="display:flex; gap:15px;">
                <div class="form-group" style="flex:1;">
                    <label>Posición</label>
                    <select name="posicion">
                        <option value="Delantero" <?php if($pos_mostrar=='Delantero') echo 'selected'; ?>>Delantero</option>
                        <option value="Medio" <?php if($pos_mostrar=='Medio') echo 'selected'; ?>>Medio</option>
                        <option value="Defensa" <?php if($pos_mostrar=='Defensa') echo 'selected'; ?>>Defensa</option>
                        <option value="Portero" <?php if($pos_mostrar=='Portero') echo 'selected'; ?>>Portero</option>
                    </select>
                </div>
                <div class="form-group" style="flex:1;">
                    <label>Dorsal</label>
                    <input type="number" name="numero_camiseta" value="<?php echo $dorsal_mostrar; ?>" required>
                </div>
            </div>

            <button type="submit" class="btn-save">GUARDAR CAMBIOS</button>
            
            <a href="Blue_1Lock.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> VOLVER AL SISTEMA
            </a>
        </form>
    </div>

</div>

<script>
    function previewImage(event) {
        var reader = new FileReader();
        reader.onload = function(){
            var output = document.getElementById('imgPreview');
            output.src = reader.result;
        }
        reader.readAsDataURL(event.target.files[0]);
    }
</script>

</body>
</html>