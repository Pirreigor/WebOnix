<?php
// reclamaciones.php - Libro de Reclamaciones con guardado en BD (PDO) y fallback CSV
function ensure_dir($path){ if(!is_dir($path)) mkdir($path,0755,true); }
$storage_dir = __DIR__ . DIRECTORY_SEPARATOR . 'reclamaciones_data';
ensure_dir($storage_dir);
$csv_file = $storage_dir . DIRECTORY_SEPARATOR . 'complaints.csv';

function sanitize($v){ return trim(htmlspecialchars($v, ENT_QUOTES)); }

// Configuración de la base de datos (proporcionada por el usuario)
$dbConfig = [
    'host' => '15.204.88.118',
    'port' => 3306,
    'name' => 'dataonix_center',
    'user' => 'dataonix_center',
    'pass' => 'CentralDatt2.0V2',
];

$pdo = null;
$dbError = null;
try{
    $dsn = "mysql:host={$dbConfig['host']};port={$dbConfig['port']};dbname={$dbConfig['name']};charset=utf8mb4";
    $pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Crear tabla si no existe
    $createSql = "CREATE TABLE IF NOT EXISTS reclamaciones (
        id VARCHAR(50) PRIMARY KEY,
        fecha DATETIME,
        consumer_name VARCHAR(255),
        doc_type VARCHAR(50),
        doc_number VARCHAR(100),
        address VARCHAR(255),
        phone VARCHAR(100),
        email VARCHAR(150),
        product VARCHAR(255),
        amount VARCHAR(50),
        type VARCHAR(50),
        detail TEXT,
        request TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($createSql);
}catch(Exception $e){
    $dbError = $e->getMessage();
    // no abortamos; seguiremos guardando en CSV como fallback
}

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    // recoger y validar
    $consumer_name = sanitize($_POST['consumer_name'] ?? '');
    $doc_type = sanitize($_POST['doc_type'] ?? '');
    $doc_number = sanitize($_POST['doc_number'] ?? '');
    $address = sanitize($_POST['address'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $product = sanitize($_POST['product'] ?? '');
    $amount = sanitize($_POST['amount'] ?? '');
    $detail = sanitize($_POST['detail'] ?? '');
    $req_type = sanitize($_POST['req_type'] ?? 'Reclamo');
    $request = sanitize($_POST['request'] ?? '');

    $errors = [];
    if($consumer_name === '') $errors[] = 'Nombre del consumidor es obligatorio.';
    if($doc_type === '' || $doc_number === '') $errors[] = 'Documento y número son obligatorios.';
    if($email === '') $errors[] = 'Email es obligatorio.';

    if(empty($errors)){
        $id = 'R-' . time() . '-' . substr(uniqid(),-4);
        $date = date('Y-m-d H:i:s');

        // Intentar guardar en BD si está disponible
        $savedToDb = false;
        if($pdo){
            try{
                $insert = $pdo->prepare('INSERT INTO reclamaciones (id, fecha, consumer_name, doc_type, doc_number, address, phone, email, product, amount, type, detail, request) VALUES (:id, :fecha, :consumer_name, :doc_type, :doc_number, :address, :phone, :email, :product, :amount, :type, :detail, :request)');
                $insert->execute([
                    ':id'=>$id,
                    ':fecha'=>$date,
                    ':consumer_name'=>$consumer_name,
                    ':doc_type'=>$doc_type,
                    ':doc_number'=>$doc_number,
                    ':address'=>$address,
                    ':phone'=>$phone,
                    ':email'=>$email,
                    ':product'=>$product,
                    ':amount'=>$amount,
                    ':type'=>$req_type,
                    ':detail'=>$detail,
                    ':request'=>$request,
                ]);
                $savedToDb = true;
            }catch(Exception $e){
                $dbError = $e->getMessage();
            }
        }

        // Siempre guardar en CSV como fallback/registro local
        $row = [ $id, $date, $consumer_name, $doc_type, $doc_number, $address, $phone, $email, $product, $amount, $req_type, $detail, $request ];
        $fp = fopen($csv_file, 'a');
        if($fp){
            if(filesize($csv_file) == 0){
                fputcsv($fp, ['id','fecha','consumer_name','doc_type','doc_number','address','phone','email','product','amount','type','detail','request']);
            }
            fputcsv($fp, $row);
            fclose($fp);
        }

    // Intentar enviar comprobante por email al consumidor y copia a la empresa
    $emailSent = false;
    $emailError = null;
    $companyEmail = 'ventas@onix.center';
    $subject = "Comprobante de Reclamación - $id";
    $messageBody = "ID: $id\nFecha: $date\n\nDatos del consumidor:\n$consumer_name - $doc_type: $doc_number\n$address - Tel: $phone - Email: $email\n\nProducto/Servicio: $product\nMonto: $amount\nTipo: $req_type\n\nDetalle:\n$detail\n\nPedido del consumidor:\n$request\n\nLa empresa responderá su reclamo en un plazo máximo de 30 días calendario.";

    // Preferible usar PHPMailer si está instalado (recomendado). Si no, fallback a mail().
    if(class_exists('PHPMailer\PHPMailer\PHPMailer')){
      try{
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        // Config SMTP opcional (descomentar y completar si quieres usar SMTP)
        // $mail->isSMTP();
        // $mail->Host = 'smtp.example.com';
        // $mail->SMTPAuth = true;
        // $mail->Username = 'usuario_smtp';
        // $mail->Password = 'pass_smtp';
        // $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        // $mail->Port = 587;

        $mail->setFrom($companyEmail, 'Onix');
        $mail->addAddress($email, $consumer_name);
        $mail->addAddress($companyEmail);
        $mail->Subject = $subject;
        $mail->Body = $messageBody;
        $mail->send();
        $emailSent = true;
      }catch(Exception $e){
        $emailError = $e->getMessage();
      }
    } else {
      // Fallback a mail()
      $headers = "From: Onix <{$companyEmail}>\r\n" .
        "Reply-To: {$companyEmail}\r\n" .
        "Content-Type: text/plain; charset=utf-8\r\n";
      $to = $email . ',' . $companyEmail;
      $emailSent = @mail($to, $subject, $messageBody, $headers);
      if(!$emailSent) $emailError = 'mail() failed or disabled on server.';
    }

    // mostrar comprobante imprimible
        ?>
        <!doctype html>
        <html lang="es">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width, initial-scale=1.0">
          <title>Comprobante de Reclamación - <?php echo htmlspecialchars($id);?></title>
          <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
          <link rel="stylesheet" href="styles.css">
        </head>
        <body>
          <div class="container py-5">
            <div class="text-center mb-4">
              <img src="img/logo.svg" alt="Onix Logo" style="height:60px;">
            </div>
            <div class="card">
              <div class="card-body">
                <h1 class="h4">Comprobante de Reclamación</h1>
                <p><strong>ID:</strong> <?php echo htmlspecialchars($id); ?> <?php if($savedToDb) echo '<span class="badge bg-success">Guardado en BD</span>'; else echo '<span class="badge bg-secondary">Guardado local</span>'; ?></p>
                <p><strong>Fecha:</strong> <?php echo htmlspecialchars($date); ?></p>

                <h2 class="h6 mt-3">Datos del consumidor</h2>
                <p><?php echo htmlspecialchars($consumer_name);?> — <?php echo htmlspecialchars($doc_type);?>: <?php echo htmlspecialchars($doc_number);?></p>
                <p><?php echo htmlspecialchars($address);?> — Tel: <?php echo htmlspecialchars($phone);?> — Email: <?php echo htmlspecialchars($email);?></p>

                <h2 class="h6 mt-3">Detalle del reclamo</h2>
                <p><strong>Producto/Servicio:</strong> <?php echo htmlspecialchars($product);?></p>
                <p><strong>Monto:</strong> <?php echo htmlspecialchars($amount);?></p>
                <p><strong>Tipo:</strong> <?php echo htmlspecialchars($req_type);?></p>
                <p><strong>Detalle:</strong><br><?php echo nl2br(htmlspecialchars($detail));?></p>
                <p><strong>Pedido del consumidor:</strong><br><?php echo nl2br(htmlspecialchars($request));?></p>

                <p class="mt-3">La empresa responderá su reclamo en un plazo máximo de 30 días calendario. Conserve este comprobante.</p>

                <div class="mt-4">
                  <button onclick="window.print();return false;" class="btn btn-primary">Imprimir comprobante</button>
                  <a href="reclamaciones.php" class="btn btn-outline-secondary">Registrar otro reclamo</a>
                  <a href="index.html" class="btn btn-link">Volver al inicio</a>
                </div>

                <?php if($dbError): ?>
                  <div class="alert alert-warning mt-3">Advertencia: No se pudo guardar en la base de datos. Error: <?php echo htmlspecialchars($dbError);?></div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </body>
        </html>
        <?php
        exit;
    }
}

?><!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Libro de Reclamaciones - Onix</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <header class="bg-white text-black py-4 position-relative">
    <div class="container d-flex justify-content-center align-items-center">
      <div class="col-md-12 text-center __header">
        <img src="img/logo.svg" alt="Onix Logo" class="logo-img mx-auto">
        <a class="btn btn-primary __btpn" href="https://app.onix.center/" target="_blank" rel="noopener">
          <span class="btn-text">Ingresa a Onix</span>
          <i class="fas fa-lock btn-icon"></i>
        </a>
      </div>
    </div>
  </header>

  <main class="py-5">
    <div class="container">
      <h1>Libro de Reclamaciones Virtual</h1>
      <p>Por favor complete el siguiente formulario. Una vez registrado, recibirá un comprobante con un código identificador.</p>

      <?php if(!empty($errors)): ?>
        <div class="alert alert-danger">
          <ul>
          <?php foreach($errors as $e): ?>
            <li><?php echo htmlspecialchars($e);?></li>
          <?php endforeach;?>
          </ul>
        </div>
      <?php endif;?>

      <form method="post" action="reclamaciones.php" class="row g-3">
        <div class="col-12">
          <h2>Datos del consumidor</h2>
        </div>
        <div class="col-md-6">
          <label class="form-label">Nombre completo*<input class="form-control" type="text" name="consumer_name" value="<?php echo htmlspecialchars($_POST['consumer_name'] ?? '');?>" required></label>
        </div>
        <div class="col-md-3">
          <label class="form-label">Tipo de documento*<select class="form-select" name="doc_type" required>
            <option value="">--Seleccione--</option>
            <option value="DNI" <?php if(($_POST['doc_type'] ?? '')=='DNI') echo 'selected';?>>DNI</option>
            <option value="CE" <?php if(($_POST['doc_type'] ?? '')=='CE') echo 'selected';?>>CE</option>
            <option value="Pasaporte" <?php if(($_POST['doc_type'] ?? '')=='Pasaporte') echo 'selected';?>>Pasaporte</option>
          </select></label>
        </div>
        <div class="col-md-3">
          <label class="form-label">Número de documento*<input class="form-control" type="text" name="doc_number" value="<?php echo htmlspecialchars($_POST['doc_number'] ?? '');?>" required></label>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label">Domicilio<input class="form-control" type="text" name="address" value="<?php echo htmlspecialchars($_POST['address'] ?? '');?>"></label>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label">Teléfono<input class="form-control" type="text" name="phone" value="<?php echo htmlspecialchars($_POST['phone'] ?? '');?>"></label>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label">Email*<input class="form-control" type="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? '');?>" required></label>
        </div>

        <div class="col-12">
          <h2>Información sobre la queja o reclamo</h2>
        </div>
        <div class="col-md-6">
          <label class="form-label">Producto o servicio involucrado<input class="form-control" type="text" name="product" value="<?php echo htmlspecialchars($_POST['product'] ?? '');?>"></label>
        </div>
        <div class="col-md-3">
          <label class="form-label">Monto reclamado<input class="form-control" type="text" name="amount" value="<?php echo htmlspecialchars($_POST['amount'] ?? '');?>"></label>
        </div>
        <div class="col-md-3">
          <label class="form-label">Tipo de requerimiento<select class="form-select" name="req_type">
            <option value="Reclamo">Reclamo</option>
            <option value="Queja">Queja</option>
          </select></label>
        </div>
        <div class="col-12">
          <label class="form-label">Detalle del motivo<textarea class="form-control" name="detail" rows="5"><?php echo htmlspecialchars($_POST['detail'] ?? '');?></textarea></label>
        </div>

        <div class="col-12">
          <h2>Pedido del consumidor</h2>
          <label class="form-label">Explique la solución esperada<textarea class="form-control" name="request" rows="4"><?php echo htmlspecialchars($_POST['request'] ?? '');?></textarea></label>
        </div>

        <div class="col-12">
          <p>La empresa responderá su reclamo en un plazo máximo de 30 días calendario.</p>
          <button type="submit" class="btn btn-primary">Enviar reclamo</button>
          <a href="index.html" class="btn btn-outline-secondary">Cancelar</a>
        </div>
      </form>

      <?php if($dbError): ?>
        <div class="alert alert-warning mt-3">Advertencia: No se pudo conectar o crear la tabla en la base de datos. Error: <?php echo htmlspecialchars($dbError);?></div>
      <?php endif; ?>

    </div>
  </main>

  <footer class="mt-5">
    <div class="container">
      <div class="row">
        <div class="col-md-8">
          <p class="issd">
            © 2025, Todos los derechos reservados /
            <a href="terms.html">Términos y condiciones</a> /
            <a href="returns.html">Política de cambios y devoluciones</a> /
            <a href="reclamaciones.php">Libro de Reclamaciones</a>
          </p>
        </div>
        <div class="col-md-4 text-end mb-4">
          <p class="issd">Onix Tech EIRL / 20613502654</p>
        </div>
      </div>
    </div>
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>