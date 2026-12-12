<?php
// Geracao de PDF server-side do consignado (PHP puro, sem biblioteca externa)
// Uso: consignado_pdf.php?id=<id_consignado>
//
// Layout profissional aplicando diretrizes de UI/UX:
// - Cabecalho com marca e titulo hierarquico
// - Bloco de informacoes em colunas (label/valor)
// - Tabela de produtos com cabeca, colunas alinhadas e linhas com altura fixa
// - QR code embarcado como Image XObject (FlateDecode) para escaneamento no celular
// - Pagina quebrada automaticamente se o conteúdo exceder o espaco disponivel
// Saida binaria: nao deixa avisos/notificacoes corromperem o PDF
ini_set('display_errors', '0');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="consignado.pdf";');
header('Cache-Control: no-store');
require __DIR__ . '/config.php';

try {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo 'Não foi possível conectar ao banco.';
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo 'ID do consignado não informado.';
    exit;
}
$st = $db->prepare('SELECT * FROM consignados WHERE id=?');
$st->execute([$id]);
$c = $st->fetch();
if (!$c) {
    http_response_code(404);
    echo 'Consignado não encontrado.';
    exit;
}
$st = $db->prepare('SELECT * FROM consignado_itens WHERE consignado_id=? ORDER BY id');
$st->execute([$id]);
$itens = $st->fetchAll();

// ---------- Helpers de texto PDF ----------
function escPdf($s) {
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string) $s);
}
// UTF-8 -> Latin-1 sem depender de utf8_decode (depreciado no PHP 8.2) nem de mbstring/iconv.
function toLatin1($s) {
    $s = (string) $s;
    if (function_exists('mb_convert_encoding')) {
        return @mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');
    }
    if (function_exists('iconv')) {
        return @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s);
    }
    $out = ''; $len = strlen($s); $i = 0;
    while ($i < $len) {
        $c = ord($s[$i]);
        if ($c < 0x80) { $out .= $s[$i]; $i++; }
        elseif (($c & 0xE0) === 0xC0) { $out .= '?'; $i += 2; }
        elseif (($c & 0xF0) === 0xE0) { $out .= '?'; $i += 3; }
        elseif (($c & 0xF8) === 0xF0) { $out .= '?'; $i += 4; }
        else { $out .= '?'; $i++; }
    }
    return $out;
}
function pdfStr($s) {
    // Helvetica (Type1) e single-byte Latin-1: converte UTF-8 -> Latin-1, invalidos viram '?'
    return '(' . escPdf(toLatin1((string) $s)) . ')';
}

// Largura aproximada (pt) para numeros/moeda em Helvetica, usada para alinhar à direita.
// Converte UTF-8 para Latin-1 antes de calcular (Type1 usa single-byte).
function numWidth($s, $size) {
    $s = toLatin1($s);
    $w = 0;
    for ($i = 0; $i < strlen($s); $i++) {
        $ch = $s[$i];
        if ($ch >= '0' && $ch <= '9') $w += 556;
        elseif ($ch === ' ') $w += 278;
        elseif ($ch === ',' || $ch === '.') $w += 278;
        elseif ($ch === 'R') $w += 667;
        elseif ($ch === '$') $w += 556;
        elseif ($ch === '-') $w += 333;
        else $w += 500;
    }
    return $w * $size / 1000.0;
}

// Bloco de texto: T(left,x,y,size,bold) | Tr(right-align,x,y,size,bold)
function T($x, $y, $s, $size, $bold = false) {
    return sprintf('BT %s %d Tf %d %d Td %s Tj ET', $bold ? '/F2' : '/F1', $size, $x, $y, pdfStr($s));
}
function Tr($x, $y, $s, $size, $bold = false) {
    return sprintf('BT %s %d Tf %d %d Td %s Tj ET', $bold ? '/F2' : '/F1', $size, (int) ($x - numWidth($s, $size)), $y, pdfStr($s));
}

// Desenha retangulo preenchido (cabeca de tabela / faixa)
function Re($x, $y, $w, $h, $r, $g, $b) {
    return sprintf('q %g %g %g rg %d %d %d %d re f Q', $r, $g, $b, $x, $y, $w, $h);
}
// Linha horizontal
function Line($x1, $y1, $x2, $y2, $gray = 0.55, $lw = 0.7) {
    return sprintf('q %g w %g RG %d %d m %d %d l S Q', $lw, $gray, $x1, $y1, $x2, $y2);
}

// ---------- QR code: baixar PNG (api.qrserver.com) e embaralhar como Image XObject ----------
// Usa cURL primeiro (funciona mesmo com allow_url_fopen off, comum em hospedagem compartilhada),
// com fallback file_get_contents. Suporta: RGB/RGBA 8 bits (ct 2/6) e indexado com paleta (ct 3, profundidade 1/2/4/8),
// que e o formato retornado pelo api.qrserver.com (1 bit indexado).
function qrImage($token) {
    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = rtrim(dirname($_SERVER['PHP_SELF'] ?? '/consignado_cliente.php'), '/');
    $path = $base ? '/' . $base : '';
    $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=500x500&margin=2&ecc=H&data=' .
        urlencode($scheme . '://' . $host . $path . '/consignado_cliente.php?token=' . $token);

    $png = '';
    // cURL primeiro: nao depende de allow_url_fopen
    if (function_exists('curl_init')) {
        $ch = curl_init($qrUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $png = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($png === false || $httpCode !== 200) {
            $png = '';
        }
    }
    // Fallback: file_get_contents (só funciona se allow_url_fopen estiver on)
    if ($png === '') {
        $png = @file_get_contents($qrUrl);
    }
    if ($png === false || substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n") {
        return '';
    }

    // Usa GD para decodificar o PNG corretamente (incluindo imagens indexadas com paleta)
    if (!function_exists('imagecreatefromstring')) {
        return '';
    }
    $im = @imagecreatefromstring($png);
    if (!$im) {
        return '';
    }
    $w = imagesx($im);
    $h = imagesy($im);
    if ($w <= 0 || $h <= 0) {
        imagedestroy($im);
        return '';
    }
    $rgb = '';
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $color = imagecolorat($im, $x, $y);
            $r = ($color >> 16) & 0xFF;
            $g = ($color >> 8) & 0xFF;
            $b = $color & 0xFF;
            $rgb .= chr($r) . chr($g) . chr($b);
        }
    }
    imagedestroy($im);

    if ($rgb === '') {
        return '';
    }
    return ['w' => $w, 'h' => $h, 'data' => gzdeflate($rgb, 6)];
}
