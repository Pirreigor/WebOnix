<?php
header('Content-Type: application/json; charset=UTF-8');

function j($ok, $error = null) {
  echo json_encode(['ok' => $ok, 'error' => $error], JSON_UNESCAPED_UNICODE);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') j(false, 'Método no permitido.');

$name    = trim($_POST['fullName'] ?? '');
$email   = trim($_POST['email'] ?? '');
$phone   = trim($_POST['phone'] ?? '');
$company = trim($_POST['company'] ?? '');
$interest= trim($_POST['interest'] ?? '');
$message = trim($_POST['message'] ?? '');
$privacy = isset($_POST['privacyCheck']);

if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$message || !$privacy) {
  j(false, 'Datos inválidos. Revisa nombre, correo, mensaje y aceptación de política.');
}

$to      = 'ventas@onix.center';
$subject = 'Nuevo contacto desde Webonix';
$body    = "Nombre: $name\nEmail: $email\nTeléfono: $phone\nEmpresa: $company\nInterés: $interest\n\nMensaje:\n$message\n";
$headers = "From: Webonix <no-reply@onix.center>\r\nReply-To: $name <$email>\r\n";

if (@mail($to, $subject, $body, $headers)) {
  j(true);
} else {
  j(false, 'No se pudo enviar el correo. Consulta con tu hosting o usa SMTP.');
}