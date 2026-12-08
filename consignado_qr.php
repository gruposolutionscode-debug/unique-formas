<?php
// Geracao de QR Code para o consignado (via Google Chart API, sem dependencias)
// Uso: consignado_qr.php?token=<token>
header('Content-Type: text/html; charset=utf-8');
$token = $_GET['token'] ?? '';
if ($token === '') {
    http_response_code(400);
    echo 'Token não informado.';
    exit;
}
$url = urlencode('consignado_cliente.php?token=' . $token);
header('Location: https://chart.googleapis.com/chart?chs=500x500&cht=qr&chl=' . $url . '&choe=UTF-8');
exit;
