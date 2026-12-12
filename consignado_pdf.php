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
    $pos = 8;
    $max = strlen($png);
    $idat = [];
    $pal = ''; $trns = '';
    $w = 0; $h = 0; $ct = 0; $bd = 0; $interlace = 0;
    while ($pos + 8 <= $max) {
        $len = (int) unpack('N', substr($png, $pos, 4))[1];
        $type = substr($png, $pos + 4, 4);
        $chunk = substr($png, $pos + 8, $len);
        if ($type === 'IHDR') {
            $w = (int) unpack('N', substr($chunk, 0, 4))[1];
            $h = (int) unpack('N', substr($chunk, 4, 4))[1];
            $bd = ord($chunk[8]);
            $ct = ord($chunk[9]);
            $interlace = ord($chunk[12]);
        } elseif ($type === 'PLTE') {
            $pal .= $chunk;
        } elseif ($type === 'tRNS') {
            $trns .= $chunk;
        } elseif ($type === 'IDAT') {
            $idat[] = $chunk;
        } elseif ($type === 'IEND') {
            break;
        }
        $pos += 12 + $len;
    }
    if ($w <= 0 || $h <= 0 || $interlace !== 0) {
        return '';
    }
    $raw = @gzuncompress(implode('', $idat));
    if ($raw === false) {
        return '';
    }
    // ----- desfiltragem de linhas (PNG filters 0-4) -----
    if ($ct === 3) {
        $bpix = 1; // indice de paleta (1 byte) para filtrar
    } elseif ($ct === 6) {
        $bpix = 4;
    } elseif ($ct === 2) {
        $bpix = 3;
    } elseif ($ct === 0) {
        $bpix = 1;
    } else {
        return '';
    }
    if ($ct === 3 && $bd < 8) {
        $stride = (int) ceil($w * $bd / 8.0); // bits empacotados
    } else {
        $stride = $w * $bpix;
    }
    if (strlen($raw) < (int) ($h * (1 + $stride))) {
        return '';
    }
    $prev = str_repeat("\x00", $stride);
    $decoded = ''; // linhas filtradas descomprimidas (formato bruto do PNG)
    $i = 0;
    $n = strlen($raw);
    while ($i < $n) {
        $filter = ord($raw[$i++]);
        $row = substr($raw, $i, $stride);
        $i += $stride;
        $rec = '';
        for ($x = 0; $x < $stride; $x++) {
            $cur = ord($row[$x]);
            switch ($filter) {
                case 0: $f = $cur; break;
                case 1: $f = ($x >= $bpix ? ord($rec[$x - $bpix]) : 0) + $cur; break;
                case 2: $f = ord($prev[$x]) + $cur; break;
                case 3: $f = ((($x >= $bpix ? ord($rec[$x - $bpix]) : 0) + ord($prev[$x])) / 2) + $cur; break;
                case 4: {
                    $a = $x >= $bpix ? ord($rec[$x - $bpix]) : 0;
                    $b = ord($prev[$x]);
                    $cc = $x >= $bpix ? ord($prev[$x - $bpix]) : 0;
                    $p = $a + $b - $cc;
                    $pa = abs($p - $a); $pb = abs($p - $b); $pc = abs($p - $cc);
                    $f = ($pa <= $pb && $pa <= $pc) ? $a : (($pb <= $pc) ? $b : $cc);
                    break;
                }
                default: $f = $cur;
            }
            $rec .= chr($f & 0xff);
        }
        $decoded .= $rec;
        $prev = $rec;
    }
    // ----- converter para RGB puro -----
    $rgb = '';
    $npal = (int) (strlen($pal) / 3);
    if ($ct === 3) {
        $mask = (1 << $bd) - 1;
        // Determinar se índice 0 da paleta é branco (fundo típico do QR code)
        $idx0IsWhite = ($npal >= 1 && strlen($pal) >= 3 && ord($pal[0]) > 128 && ord($pal[1]) > 128 && ord($pal[2]) > 128);
        // Contar pixels brancos vs pretos para decidir se precisa inverter
        $whiteCount = 0;
        $blackCount = 0;
        $tempRgb = '';
        for ($row = 0; $row < $h; $row++) {
            $base = $row * $stride;
            for ($px = 0; $px < $w; $px++) {
                $bitIndex = $px * $bd;
                $bytePos = $base + (int) floor($bitIndex / 8);
                $shift = 8 - $bd - ($bitIndex % 8);
                $idx = (ord($decoded[$bytePos]) >> $shift) & $mask;
                if ($idx < $npal) {
                    $r = ord($pal[$idx * 3]);
                    $g = ord($pal[$idx * 3 + 1]);
                    $b = ord($pal[$idx * 3 + 2]);
                    $lum = ($r + $g + $b) / 3;
                    if ($lum > 128) $whiteCount++;
                    else $blackCount++;
                    $tempRgb .= chr($r) . chr($g) . chr($b);
                } else {
                    $blackCount++;
                    $tempRgb .= "\x00\x00\x00";
                }
            }
        }
        // Se há mais pixels pretos que brancos, ou índice 0 não é branco, inverter cores
        $invert = ($blackCount > $whiteCount) || (!$idx0IsWhite && $whiteCount > 0);
        for ($i = 0; $i < strlen($tempRgb); $i += 3) {
            if ($invert) {
                $r = 255 - ord($tempRgb[$i]);
                $g = 255 - ord($tempRgb[$i + 1]);
                $b = 255 - ord($tempRgb[$i + 2]);
            } else {
                $r = ord($tempRgb[$i]);
                $g = ord($tempRgb[$i + 1]);
                $b = ord($tempRgb[$i + 2]);
            }
            $rgb .= chr($r) . chr($g) . chr($b);
        }
    } elseif ($ct === 6) {
        for ($p = 0; $p < strlen($decoded); $p += 4) {
            $r = ord($decoded[$p]);
            $g = ord($decoded[$p + 1]);
            $bb = ord($decoded[$p + 2]);
            $rgb .= chr($r) . chr($g) . chr($bb);
        }
    } elseif ($ct === 2) {
        $rgb = $decoded;
    } elseif ($ct === 0) {
        for ($p = 0; $p < strlen($decoded); $p++) {
            $g = $decoded[$p];
            $rgb .= chr($g) . chr($g) . chr($g);
        }
    }
    if ($rgb === '') {
        return '';
    }
    return ['w' => $w, 'h' => $h, 'data' => gzdeflate($rgb, 6)];
}

// ---------- Montagem do documento (suporte a varias paginas) ----------
$objs = [];
function addObj($body) {
    global $objs;
    $objs[] = $body;
    return count($objs); // numero do objeto (1-based)
}

$ml = 50;      // margem esquerda
$mr = 562;     // margem direita (612 - 50)
$usable = $mr - $ml;

$pages = [];
$cur = '';
$y = 740;
function np() {
    global $cur, $y, $pages;
    $pages[] = $cur;
    $cur = '';
    $y = 740;
}
function ns($pts) {
    global $y;
    if ($y - $pts < 70) {
        np();
    }
}
function w($s) {
    global $cur;
    $cur .= $s . "\n";
}

// QR code (buscado uma vez; reaparece em todas as paginas se houver quebra)
$qr = qrImage($c['token']);

// ---- Cabecalho da pagina ----
function drawHeader($numero, $y) {
    global $ml, $mr;
    w(T($ml, $y, 'UNIQUE FORMAS - CUSTOS 3D', 16, true));
    w(T($ml, $y - 20, 'COMPROVANTE DE CONSIGNADO  -  Nº ' . $numero, 12.5, true));
    w(Line($ml, $y - 28, $mr, $y - 28, 0.5, 0.8));
    return $y - 44;
}

// ---- Bloco de informacoes ----
function drawInfo($c, $y) {
    global $ml, $mr;
    $data = substr((string) $c['data_criacao'], 0, 16);
    $restante = (float) $c['valor_total'] - (float) $c['valor_vendido'];
    w(T($ml, $y, 'Cliente:  ' . $c['cliente_nome'], 10));
    w(Tr($mr, $y, 'Data:  ' . $data, 10));
    w(T($ml, $y - 16, 'Status:  ' . strtoupper((string) $c['status']), 10));
    w(T($ml, $y - 32, 'Valor total:  ', 10));
    w(Tr($mr, $y - 32, 'R$ ' . number_format((float) $c['valor_total'], 2, ',', '.'), 10));
    w(T($ml, $y - 48, 'Valor vendido:  ', 10));
    w(Tr($mr, $y - 48, 'R$ ' . number_format((float) $c['valor_vendido'], 2, ',', '.'), 10));
    w(T($ml, $y - 64, 'Valor restante (pendente):  ', 10));
    w(Tr($mr, $y - 64, 'R$ ' . number_format($restante, 2, ',', '.'), 10));
    return $y - 84;
}

// ---- Tabela de produtos ----
$colProdutoX = $ml;
$colEntregueX = 330;
$colVendidoX = 385;
$colRestanteX = 440;
$colPrecoX = 490;
$colSubtotalX = 555;

function drawTableHeader($y) {
    global $ml, $colEntregueX, $colVendidoX, $colRestanteX, $colPrecoX, $colSubtotalX;
    $hh = 16;
    w(Re($ml, $y - $hh + 2, 512, $hh, 1, 0.55, 0)); // faixa laranja
    w(T($ml, $y - 12, 'Produto', 9, true));
    w(Tr($colEntregueX, $y - 12, 'Entregue', 9, true));
    w(Tr($colVendidoX, $y - 12, 'Vendido', 9, true));
    w(Tr($colRestanteX, $y - 12, 'Restante', 9, true));
    w(Tr($colPrecoX, $y - 12, 'Preço unit.', 9, true));
    w(Tr($colSubtotalX, $y - 12, 'Subtotal', 9, true));
    return $y - $hh - 4;
}

function drawItem($produto, $e, $v, $r, $pu, $st, $y) {
    global $ml, $colEntregueX, $colVendidoX, $colRestanteX, $colPrecoX, $colSubtotalX;
    // Truncar nome do produto baseado na largura real disponível (até a coluna Entregue)
    $nome = '- ' . (string) $produto;
    $larguraDisponivel = $colEntregueX - $ml - 5; // 5pt de folga
    $tamanhoFonte = 9;
    if (numWidth($nome, $tamanhoFonte) > $larguraDisponivel) {
        // Tentar truncar caracter por caracter até caber
        $maxLen = strlen($nome);
        for ($cut = $maxLen - 1; $cut > 5; $cut--) {
            $candidato = substr($nome, 0, $cut) . '...';
            if (numWidth($candidato, $tamanhoFonte) <= $larguraDisponivel) {
                $nome = $candidato;
                break;
            }
        }
    }
    w(T($ml, $y, $nome, $tamanhoFonte));
    w(Tr($colEntregueX, $y, (string) (int) $e, $tamanhoFonte));
    w(Tr($colVendidoX, $y, (string) (int) $v, $tamanhoFonte));
    w(Tr($colRestanteX, $y, (string) ((int) $e - (int) $v), $tamanhoFonte));
    w(T($ml, $y - 14, '   Preço unit.:  R$ ' . number_format((float) $pu, 2, ',', '.'), 8.5));
    w(Tr($colPrecoX, $y - 14, 'R$ ' . number_format((float) $pu, 2, ',', '.'), 8.5));
    w(Tr($colSubtotalX, $y - 14, 'R$ ' . number_format((float) $st, 2, ',', '.'), 8.5));
    return $y - 30; // 2 linhas + espacamento
}

// Inicia pagina 1
$y = drawHeader($c['numero'], $y);
$y = drawInfo($c, $y);
ns(10);
w(T($ml, $y, 'Produtos:', 10, true));
$y -= 16;
ns(20);
$y = drawTableHeader($y);

if (empty($itens)) {
    ns(16);
    w(T($ml, $y, 'Nenhum item cadastrado.', 10));
    $y -= 20;
} else {
    foreach ($itens as $it) {
        ns(32);
        $y = drawItem($it['produto_nome'], $it['qtd_entregue'], $it['qtd_vendida'], null,
                      $it['preco_unit'], $it['subtotal'], $y);
    }
}

// Total vendido
ns(24);
w(T($ml, $y, 'TOTAL VENDIDO:  ', 10, true));
w(Tr($mr, $y, 'R$ ' . number_format((float) $c['valor_vendido'], 2, ',', '.'), 10, true));
$y -= 24;

// QR code
ns(14);
w(T($ml, $y, 'QR Code do cliente — escaneie para acessar o consignado:', 9, true));
$y -= 12;
if ($qr !== '') {
    $qsize = 105;
    w('q ' . $qsize . ' 0 0 ' . $qsize . ' ' . $ml . ' ' . ($y - $qsize) . ' cm /Im1 Do Q');
    $y -= ($qsize + 14);
} else {
    w(T($ml, $y, '(QR code indisponível no momento da geracao)', 8));
    $y -= 14;
}

// Link do cliente
ns(10);
w(T($ml, $y, 'Link do cliente:', 9, true));
$y -= 14;
$schemeL = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http');
$hostL = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseL = rtrim(dirname($_SERVER['PHP_SELF'] ?? '/consignado_cliente.php'), '/');
$pathL = $baseL ? '/' . $baseL : '';
$link = $schemeL . '://' . $hostL . $pathL . '/consignado_cliente.php?token=' . $c['token'];
// quebrar link longo se necessario
$linkParts = str_split($link, 90);
foreach ($linkParts as $part) {
    ns(10);
    w(T($ml, $y, $part, 7.5));
    $y -= 11;
}

// Rodape
ns(20);
w(Line($ml, $y, $mr, $y, 0.5, 0.5));
$y -= 12;
w(T($ml, $y, 'Documento gerado pelo sistema Custos Unique Forms  -  Consignado ' . $c['numero'], 7.5));

// Finaliza pagina atual
$pages[] = $cur;

// ---------- Objetos PDF ----------
$pagesRef = addObj('PLACEHOLDER_PAGES');
$catRef = addObj('<< /Type /Catalog /Pages ' . $pagesRef . ' 0 R >>');
$font1Ref = addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');
$font2Ref = addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>');
$imgRef = null;
if ($qr !== '') {
    $imgRef = addObj('<< /Type /XObject /Subtype /Image /Width ' . $qr['w']
        . ' /Height ' . $qr['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 '
        . '/Filter /FlateDecode /Length ' . strlen($qr['data']) . ' >>');
}
// paginas + conteudos
$pageRefs = [];
foreach ($pages as $pgContent) {
    $cRef = addObj('<< /Length ' . strlen($pgContent) . ' >>' . "\n" . 'stream' . "\n" . $pgContent . "\n" . 'endstream');
    $pRef = addObj('<< /Type /Page /Parent ' . $pagesRef . ' 0 R /MediaBox [0 0 612 792] '
        . '/Contents ' . $cRef . ' 0 R /Resources << /Font << /F1 ' . $font1Ref . ' 0 R /F2 '
        . $font2Ref . ' 0 R >> ' . ($imgRef !== null ? '/XObject << /Im1 ' . $imgRef . ' 0 R >> ' : '')
        . ' >> >>');
    $pageRefs[] = $pRef;
}
// preenche Pages
$kids = '';
foreach ($pageRefs as $r) {
    $kids .= $r . ' 0 R ';
}
$objs[$pagesRef - 1] = '<< /Type /Pages /Kids [' . trim($kids) . '] /Count ' . count($pageRefs) . ' >>';

// imagem QR (conteudo binario)
if ($imgRef !== null) {
    $objs[$imgRef - 1] = $objs[$imgRef - 1] . "\n" . 'stream' . "\n" . $qr['data'] . "\n" . 'endstream';
}

// ---------- Monta saida PDF ----------
$xref = ['0 0 obj'];
$parts = ['%PDF-1.4'];
$offset = 0;
foreach ($objs as $idx => $body) {
    $onum = $idx + 1;
    $xref[] = $offset . ' 0';
    $parts[] = $onum . ' 0 obj' . "\n" . $body . "\n" . 'endobj';
    $offset += strlen($parts[count($parts) - 1]) + 1;
}
$xrefOffset = $offset;
$xrefStr = 'xref' . "\n" . '0 ' . count($xref) . "\n";
foreach ($xref as $i => $off) {
    if ($i === 0) {
        $xrefStr .= '0000000000 65535 f ' . "\n";
    } else {
        $xrefStr .= str_pad((string) $off, 10, '0', STR_PAD_LEFT) . ' 00000 n ' . "\n";
    }
}
$trailer = 'trailer<< /Size ' . count($xref) . ' /Root ' . $catRef . ' 0 R >>' . "\n"
    . 'startxref' . "\n" . $xrefOffset . "\n" . '%%EOF';

echo implode("\n", $parts) . "\n" . $xrefStr . $trailer;
exit;
