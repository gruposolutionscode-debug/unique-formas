<?php
// Geracao de QR Code para o consignado (servico de imagem direta via Google Chart API)
// Uso: consignado_qr.php?token=<token>
header('Content-Type: image/png');
header('Cache-Control: no-store');
$token = $_GET['token'] ?? '';
if ($token === '') {
    http_response_code(400);
    exit;
}
$url = urlencode('consignado_cliente.php?token=' . $token);
$chartUrl = 'https://chart.googleapis.com/chart?chs=500x500&cht=qr&chl=' . $url . '&choe=UTF-8';
$img = @file_get_contents($chartUrl);
if ($img === false) {
    http_response_code(502);
    exit;
}
echo $img;
exit;
