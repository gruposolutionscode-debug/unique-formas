<?php
// Geracao de QR Code para o consignado (servico de imagem direta via api.qrserver.com)
// Uso: consignado_qr.php?token=<token>
header('Content-Type: image/png');
header('Cache-Control: no-store');
$token = $_GET['token'] ?? '';
if ($token === '') {
    http_response_code(400);
    exit;
}
$scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base = dirname($_SERVER['PHP_SELF'] ?? '/consignado_cliente.php');
$data = urlencode($scheme . '://' . $host . $base . '/consignado_cliente.php?token=' . $token);
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=500x500&margin=2&ecc=H&data=' . $data;
$img = @file_get_contents($qrUrl);
if ($img === false) {
    http_response_code(502);
    exit;
}
echo $img;
exit;
