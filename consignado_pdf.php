<?php
// Geracao de PDF server-side do consignado (PHP puro, sem biblioteca externa)
// Uso: consignado_pdf.php?id=<id_consignado>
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

$st = $db->prepare('SELECT * FROM consignados WHERE id=?'); $st->execute([$id]);
$c = $st->fetch();
if (!$c) {
    http_response_code(404);
    echo 'Consignado não encontrado.';
    exit;
}

$st = $db->prepare('SELECT * FROM consignado_itens WHERE consignado_id=? ORDER BY id'); $st->execute([$id]);
$itens = $st->fetchAll();

// --- QR Code imagem (via QR Code API) ---
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=500x500&margin=2&ecc=H&data=' . urlencode((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . dirname($_SERVER['PHP_SELF'] ?? '/consignado_cliente.php') . '/consignado_cliente.php?token=' . $c['token']);
$qrImg = @file_get_contents($qrUrl);
$qrBase64 = $qrImg !== false ? base64_encode($qrImg) : '';

// --- Helpers de texto para PDF ---
function pdfText($s) {
    $s = (string) $s;
    // escapar parenteses e barra invertida
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
}
function pdfStr($s) {
    return '(' . pdfText($s) . ')';
}

// Monta o conteúdo do PDF (texto simples, sem dependencias)
$content = 'BT';
$content .= ' /F1 14 Tf 16 TL';
$content .= ' 50 750 Td';
$content .= ' (UNIQUE FORMAS - CUSTOS 3D) Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' /F1 12 Tf';
$content .= ' 50 732 Td';
$content .= pdfStr('COMPROVANTE DE CONSIGNADO - ' . $c['numero']);
$content .= ' Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' /F1 10 Tf';
$content .= ' 50 710 Td';
$content .= pdfStr('Cliente:        ' . $c['cliente_nome']);
$content .= ' Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' 50 692 Td';
$content .= pdfStr('Data:           ' . substr((string) $c['data_criacao'], 0, 16));
$content .= ' Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' 50 674 Td';
$content .= pdfStr('Status:         ' . $c['status']);
$content .= ' Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' 50 656 Td';
$content .= pdfStr('Valor total:    R$ ' . number_format((float) $c['valor_total'], 2, ',', '.'));
$content .= ' Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' 50 638 Td';
$content .= pdfStr('Valor vendido:  R$ ' . number_format((float) $c['valor_vendido'], 2, ',', '.'));
$content .= ' Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' 50 620 Td';
$content .= pdfStr('Valor restante: R$ ' . number_format((float) $c['valor_total'] - (float) $c['valor_vendido'], 2, ',', '.'));
$content .= ' Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' /F1 10 Tf';
$content .= ' 50 602 Td';
$content .= pdfStr('Produtos:');
$content .= ' Tj';
$content .= ' ET';

$y = 586;
foreach ($itens as $it) {
    $content .= ' BT';
    $content .= ' /F1 10 Tf';
    $content .= ' 50 ' . $y . ' Td';
    $content .= pdfStr('- ' . $it['produto_nome']);
    $content .= ' Tj';
    $content .= ' ET';
    $y -= 16;
    $content .= ' BT';
    $content .= ' /F1 10 Tf';
    $content .= ' 70 ' . $y . ' Td';
    $content .= pdfStr('Entregue: ' . (int) $it['qtd_entregue'] . '   Vendido: ' . (int) $it['qtd_vendida'] . '   Restante: ' . ((int) $it['qtd_entregue'] - (int) $it['qtd_vendida']));
    $content .= ' Tj';
    $content .= ' ET';
    $y -= 16;
    $content .= ' BT';
    $content .= ' /F1 10 Tf';
    $content .= ' 70 ' . $y . ' Td';
    $content .= pdfStr('Preço unit.:  R$ ' . number_format((float) $it['preco_unit'], 2, ',', '.') . '   Subtotal: R$ ' . number_format((float) $it['subtotal'], 2, ',', '.'));
    $content .= ' Tj';
    $content .= ' ET';
    $y -= 24;
}

// QR Code integrado no PDF
if ($qrBase64 !== '') {
    $content .= ' BT';
    $content .= ' /F1 10 Tf';
    $content .= ' 50 ' . ($y - 10) . ' Td';
    $content .= pdfStr('QR Code para o cliente (escaneie para acessar o consignado):');
    $content .= ' Tj';
    $content .= ' ET';
    $y -= 20;
    // imagem QR embutida (aproximadamente 100x100 pt)
    $content .= ' q';
    $content .= ' 150 0 0 150 50 ' . ($y - 150) . ' cm';
    $content .= ' /Im1 Do';
    $content .= ' Q';
    $y -= 160;
}

$content .= ' BT';
$content .= ' /F1 10 Tf';
$content .= ' 50 ' . ($y - 10) . ' Td';
$content .= pdfStr('Link do cliente:');
$content .= ' Tj';
$content .= ' ET';
$content .= ' BT';
$content .= ' /F1 8 Tf';
$content .= ' 50 ' . ($y - 26) . ' Td';
$content .= pdfStr((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . dirname($_SERVER['PHP_SELF'] ?? '/consignado_cliente.php') . '/consignado_cliente.php?token=' . $c['token']);
$content .= ' Tj';
$content .= ' ET';

// --- Monta o documento PDF ---
$fontName = '/F1';
$fontObj = '3 0 obj';
$fontDef = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

$images = '';
$imageObj = '';
$imageXref = '';
$nextObjNum = 4;
if ($qrBase64 !== '') {
    $imageObj = $nextObjNum . ' 0 obj';
    $imageDef = '<< /Type /XObject /Subtype /Image /Width 500 /Height 500 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($qrBase64) . ' >>';
    $imageXref = $nextObjNum . ' 0';
    $nextObjNum++;
}

$xref = [];
$xref[] = '0 0 obj';
$xref[] = 'trailer';
// Vamos montar adequadamente abaixo.

$objs = [];
$objs[] = '1 0 obj<< /Type /Catalog /Pages 2 0 R >>';
$objs[] = '2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
$pageNum = $nextObjNum++;
$fontObjNum = $nextObjNum++;
$objs[] = $pageNum . ' 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents ' . $nextObjNum . ' 0 R /Resources << /Font << ' . $fontName . ' ' . $fontObjNum . ' 0 R >> ' . ($qrBase64 !== '' ? '/XObject << /Im1 ' . $imageXref . ' 0 R >> ' : '') . ' >> >>';

// objeto da fonte
$objs[] = $fontObjNum . ' 0 obj' . $fontDef . 'endobj';

// objeto do conteudo da pagina
$contentStream = $content;
$contentObjNum = $nextObjNum++;
$objs[] = $contentObjNum . ' 0 obj<< /Length ' . strlen($contentStream) . ' >>stream' . $contentStream . 'endstream';

// objeto da imagem QR
if ($qrBase64 !== '') {
    $objs[] = $imageObj . $imageDef . 'stream' . base64_decode($qrBase64) . 'endstream';
}

// Monta xref
$xrefEntries = ['0 0 obj'];
$offset = 0;
$pdfParts = [];
$pdfParts[] = '%PDF-1.4';
foreach ($objs as $obj) {
    $xrefEntries[] = $offset . ' 0';
    $pdfParts[] = $obj;
    $offset += strlen($obj) + 1; // +1 pelo newline
}
$xrefOffset = $offset;
$xrefStr = 'xref' . "\n" . '0 ' . (count($xrefEntries)) . "\n";
foreach ($xrefEntries as $i => $off) {
    if ($i === 0) {
        $xrefStr .= '0000000000 65535 f ' . "\n";
    } else {
        $xrefStr .= str_pad((string) $off, 10, '0', STR_PAD_LEFT) . ' 00000 n ' . "\n";
    }
}
$trailer = 'trailer<< /Size ' . count($xrefEntries) . ' /Root 1 0 R >>' . "\n";
$trailer .= 'startxref' . "\n" . $xrefOffset . "\n" . '%%EOF';

$pdf = implode("\n", $pdfParts) . "\n" . $xrefStr . $trailer;
echo $pdf;
exit;

