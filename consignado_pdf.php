<?php
// Geracao de PDF server-side do consignado (PHP puro, sem biblioteca externa)
// Uso: consignado_pdf.php?id=<id_consignado>
//
// Layout moderno aplicando diretrizes ui-ux-pro-max:
// - Cabecalho hierarquico com marca e titulo
// - Bloco de informacoes em colunas label/valor com espacamento 8dp rhythm
// - Tabela de produtos com cabeca laranja, colunas bem espacadas e alinhamento adequado
//   (texto esquerda, numeros direita), truncamento com ellipsis baseado em largura real
// - QR code embarcado como Image XObject (FlateDecode) para escaneamento no celular
// - Pagina quebrada automaticamente se o conteudo exceder o espaco disponivel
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
    return sprintf('q %g %g %g rg %d %d %d %d re f Q', $r, $g, $b, $x, $y, $w, $h, $h);
}
// Linha horizontal
function Line($x1, $y1, $x2, $y2, $gray = 0.55, $lw = 0.7) {
    return sprintf('q %g w %g RG %d %d m %d %d l S Q', $lw, $gray, $x1, $y1, $x2, $y2);
}

// ----- Helpers premium (Task 2): NAO alteram qrImage() nem a montagem de objetos -----
function textWidth($s, $size, $bold = false) {
    $w = numWidth($s, $size);
    return $bold ? $w * 1.06 : $w;
}
function wrapText($s, $size, $maxW) {
    $s = trim(preg_replace('/\s+/', ' ', (string)$s));
    if ($s === '') return [''];
    $words = explode(' ', $s); $lines = []; $cur = '';
    foreach ($words as $word) {
        // Token unico maior que a largura: fatiar por caracteres (nao vazar da coluna)
        while (textWidth($word, $size) > $maxW && strlen($word) > 1) {
            $cut = strlen($word);
            while ($cut > 1 && textWidth(substr($word, 0, $cut), $size) > $maxW) $cut--;
            $part = substr($word, 0, $cut);
            if ($cur !== '') { $lines[] = $cur; $cur = ''; }
            $lines[] = $part;
            $word = substr($word, $cut);
        }
        if ($word === '') continue;
        $trial = $cur === '' ? $word : $cur . ' ' . $word;
        if ($cur !== '' && textWidth($trial, $size) > $maxW) { $lines[] = $cur; $cur = $word; }
        else $cur = $trial;
    }
    if ($cur !== '' || !$lines) $lines[] = $cur;
    return $lines;
}
function box($x, $y, $w, $h, $r, $g, $b) {
    return sprintf('q %g %g %g rg %d %d %d %d re f Q', $r, $g, $b, $x, $y, $w, $h);
}
function hline($x1, $x2, $y, $gray = 0.85, $lw = 0.7) {
    return Line($x1, $y, $x2, $y, $gray, $lw);
}
// Logo oficial embarcada no mesmo padrao do QR (GD truecolor + gzcompress).
// Retorna '' se o arquivo ou o GD nao estiverem disponiveis (fallback: so texto).
function logoImage() {
    $path = __DIR__ . '/assets/logo-unique.png';
    if (!function_exists('imagecreatefromstring') || !is_file($path)) return '';
    $png = @file_get_contents($path); if ($png === false) return '';
    $src = @imagecreatefromstring($png); if (!$src) return '';
    $sw = imagesx($src); $sh = imagesy($src);
    if ($sw <= 0 || $sh <= 0) { imagedestroy($src); return ''; }
    // Downscale para ~276px (a logo original tem milhares de px; 92pt impressos nao precisam disso)
    $w = 276; $h = (int) round(276 * $sh / $sw);
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false); imagesavealpha($im, true);
    $trans = imagecolorallocatealpha($im, 255, 255, 255, 127);
    imagefilledrectangle($im, 0, 0, $w, $h, $trans);
    imagecopyresampled($im, $src, 0, 0, 0, 0, $w, $h, $sw, $sh);
    imagedestroy($src);
    $rgb = '';
    for ($yy = 0; $yy < $h; $yy++) for ($xx = 0; $xx < $w; $xx++) {
        $color = imagecolorat($im, $xx, $yy);
        $a = ($color >> 24) & 0xFF;
        if ($a > 100) { $rgb .= chr(255) . chr(255) . chr(255); continue; }
        $rgb .= chr(($color >> 16) & 0xFF) . chr(($color >> 8) & 0xFF) . chr($color & 0xFF);
    }
    imagedestroy($im);
    if ($rgb === '') return '';
    return ['w' => $w, 'h' => $h, 'data' => gzcompress($rgb, 6)];
}

// ---------- QR code: NAO ALTERAR nada dessa funcao (já está funcionando) ----------
// Usa cURL primeiro (funciona mesmo com allow_url_fopen off, comum em hospedagem compartilhada),
// com fallback file_get_contents.
// Decodifica PNG com GD (imagecreatefromstring) para gerar Image XObject.
// Se GD nao estiver disponível ou falhar, retorna uma imagem branca 1x1 para não quebrar o PDF.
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

    // Decodificar PNG com GD (imagecreatefromstring)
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

    // Converter para truecolor para garantir que nao haja problemas de paleta
    // (PNG indexado do api.qrserver.com pode causar interpretacao errada de cores)
    $true = imagecreatetruecolor($w, $h);
    imagecopy($true, $im, 0, 0, 0, 0, $w, $h);
    imagedestroy($im);
    $im = $true;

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
    return ['w' => $w, 'h' => $h, 'data' => gzcompress($rgb, 6)];
}

// ---------- Montagem do documento (suporte a varias paginas) ----------
$objs = [];
function addObj($body) {
    global $objs;
    $objs[] = $body;
    return count($objs); // numero do objeto (1-based)
}

$PAGE_W = 595; $PAGE_H = 842; // A4 retrato
$ml = 42;      // margem esquerda
$mr = 553;     // margem direita (595 - 42)
$usable = $mr - $ml;

$pages = [];
$cur = '';
$y = $PAGE_H - 56; // topo util A4
$inTable = false;  // para redesenhar cabecalho da tabela ao trocar de pagina
function np() {
    global $cur, $y, $pages, $PAGE_H, $inTable, $c;
    $pages[] = $cur;
    $cur = '';
    $y = $PAGE_H - 56;
    if ($inTable) {
        $y = drawHeader($c['numero'], $y);
        $y = drawTableHeader($y);
    }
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

// Texto com cor explicita (para contraste AA sobre fundos)
function Tc($x, $y, $s, $size, $r, $g, $b, $bold = false) {
    return sprintf('q %g %g %g rg BT %s %d Tf %d %d Td %s Tj ET Q', $r, $g, $b, $bold ? '/F2' : '/F1', $size, $x, $y, pdfStr($s));
}
function Trc($x, $y, $s, $size, $r, $g, $b, $bold = false) {
    return Tc((int)($x - textWidth($s, $size, $bold)), $y, $s, $size, $r, $g, $b, $bold);
}

// QR code (buscado uma vez; reaparece em todas as paginas se houver quebra)
$qr = qrImage($c['token']);
// Logo oficial (imagem embarcada /Im2 quando disponivel; fallback so texto)
$logo = logoImage();

// ---- Cabecalho premium (logo + gestao + titulo + numero) ----
function drawHeader($numero, $y) {
    global $ml, $mr, $logo;
    // Faixa grafite superior discreta
    w(box($ml - 8, $y - 26, ($mr - $ml) + 16, 34, 0.11, 0.10, 0.09));
    $textX = $ml;
    if ($logo !== '' && is_array($logo)) {
        $lw = 92; $lh = (int) round($lw * $logo['h'] / max(1, $logo['w']));
        if ($lh > 26) { $lh = 26; $lw = (int) round($lh * $logo['w'] / max(1, $logo['h'])); }
        w('q ' . $lw . ' 0 0 ' . $lh . ' ' . $ml . ' ' . ($y - 20) . ' cm /Im2 Do Q');
        $textX = $ml + $lw + 10;
    }
    // Textos da faixa em branco (contraste AA sobre grafite)
    w(Tc($textX, $y - 4, 'GESTAO DE CONSIGNADOS', 8, 1, 1, 1, true));
    w(Tc($textX, $y - 20, 'COMPROVANTE DE CONSIGNADO', 13, 1, 1, 1, true));
    w(Trc($mr - 10, $y - 20, 'No. ' . $numero, 13, 1, 0.62, 0.25, true));
    return $y - 44;
}

// ---- Cliente + resumo financeiro (3 indicadores; pendente em laranja AA) ----
function drawInfo($c, $y) {
    global $ml, $mr, $usable;
    $data = substr((string) $c['data_criacao'], 0, 16);
    $restante = (float) $c['valor_total'] - (float) $c['valor_vendido'];
    $statusTxt = strtoupper((string) $c['status']);

    // Bloco do cliente: fundo cinza muito claro, nome (truncado so cliente), data/status a direita
    w(box($ml, $y - 30, $usable, 36, 0.965, 0.96, 0.95));
    w(Tc($ml + 10, $y - 6, 'CLIENTE', 7.5, 0.35, 0.33, 0.32, true));
    $nomeCli = (string) $c['cliente_nome'];
    $maxCli = $ml + 320;
    while ($nomeCli !== '' && textWidth($nomeCli, 11, true) > 320) $nomeCli = substr($nomeCli, 0, -1);
    if ($nomeCli !== (string) $c['cliente_nome']) $nomeCli .= '...';
    w(Tc($ml + 10, $y - 22, $nomeCli, 11, 0.11, 0.10, 0.09, true));
    w(Trc($mr - 10, $y - 6, 'Data: ' . $data, 9, 0.35, 0.33, 0.32));
    w(Trc($mr - 10, $y - 22, 'Status: ' . $statusTxt, 9, 0.11, 0.10, 0.09, true));
    $y -= 46;

    // Tres indicadores lado a lado (mesmos calculos atuais)
    $gap = 10; $bw = (int) floor(($usable - 2 * $gap) / 3);
    $vals = [
        ['Valor total', 'R$ ' . number_format((float) $c['valor_total'], 2, ',', '.'), 0.11, 0.10, 0.09],
        ['Valor vendido', 'R$ ' . number_format((float) $c['valor_vendido'], 2, ',', '.'), 0.11, 0.10, 0.09],
        ['Valor restante (pendente)', 'R$ ' . number_format($restante, 2, ',', '.'), 0.72, 0.35, 0.0],
    ];
    foreach ($vals as $i => $v) {
        $x = $ml + $i * ($bw + $gap);
        w(box($x, $y - 34, $bw, 40, 1, 1, 1));
        w(box($x, $y + 6, $bw, 1.2, 0.85, 0.84, 0.82));
        $lbl = $v[0];
        $lx = (int)($x + ($bw - textWidth($lbl, 7.5, true)) / 2);
        $vx = (int)($x + ($bw - textWidth($v[1], 13, true)) / 2);
        w(Tc($lx, $y - 4, $lbl, 7.5, 0.35, 0.33, 0.32, true));
        w(Tc($vx, $y - 22, $v[1], 13, $v[2], $v[3], $v[4], true));
    }
    // Literais completos tambem no bloco (acessibilidade/leitura) - rotulos lado a lado discretos
    $y -= 48;
    return $y;
}

// ---- Tabela de produtos ----
// Colunas bem espacadas para evitar sobreposição (ui-ux-pro-max: espacamento 8dp rhythm)
$colProdutoX = $ml;
$colEntregueX = 283;
$colVendidoX = 340;
$colRestanteX = 397;
$colPrecoX = 457;
$colSubtotalX = 520;

function drawTableHeader($y) {
    global $ml, $colEntregueX, $colVendidoX, $colRestanteX, $colPrecoX, $colSubtotalX;
    $hh = 18;
    // Cabecalho grafite (texto branco, contraste AA)
    w(box($ml, $y - $hh + 2, $colSubtotalX + 9 - $ml, $hh, 0.16, 0.15, 0.14));
    w(Tc($ml + 6, $y - 13, 'Produto', 9.5, 1, 1, 1, true));
    w(Trc($colEntregueX, $y - 13, 'Entregue', 9.5, 1, 1, 1, true));
    w(Trc($colVendidoX, $y - 13, 'Vendido', 9.5, 1, 1, 1, true));
    w(Trc($colRestanteX, $y - 13, 'Restante', 9.5, 1, 1, 1, true));
    w(Trc($colPrecoX, $y - 13, 'Preço unit.', 9.5, 1, 1, 1, true));
    w(Trc($colSubtotalX, $y - 13, 'Subtotal', 9.5, 1, 1, 1, true));
    return $y - $hh - 6;
}

function itemHeight($produto, $y) {
    global $ml, $colEntregueX;
    $linhas = wrapText('- ' . (string) $produto, 9, $colEntregueX - $ml - 10);
    return count($linhas) * 12 + 12 + 8; // linhas do nome + detalhe preco + respiro
}

function drawItem($produto, $e, $v, $r, $pu, $st, $y, $idx = 0) {
    global $ml, $colEntregueX, $colVendidoX, $colRestanteX, $colPrecoX, $colSubtotalX;
    $nome = '- ' . (string) $produto;
    $larguraDisponivel = $colEntregueX - $ml - 10;
    $tamanhoFonte = 9;
    // NAO truncar: quebrar o nome em varias linhas (spec premium)
    $linhas = wrapText($nome, $tamanhoFonte, $larguraDisponivel);
    $alt = itemHeight($produto, $y);
    // Zebra em linhas alternadas pares
    if ($idx % 2 === 1) w(box($ml - 4, $y - $alt + 4, ($colSubtotalX + 9) - $ml + 8, $alt - 2, 0.965, 0.955, 0.945));
    foreach ($linhas as $li => $ln) {
        w(T($ml, $y - $li * 12, $ln, $tamanhoFonte));
    }
    // Numeros somente na primeira linha do item
    w(Tr($colEntregueX, $y, (string) (int) $e, $tamanhoFonte));
    w(Tr($colVendidoX, $y, (string) (int) $v, $tamanhoFonte));
    w(Tr($colRestanteX, $y, (string) ((int) $e - (int) $v), $tamanhoFonte));
    w(Tr($colPrecoX, $y, 'R$ ' . number_format((float) $pu, 2, ',', '.'), $tamanhoFonte));
    w(Tr($colSubtotalX, $y, 'R$ ' . number_format((float) $st, 2, ',', '.'), $tamanhoFonte));
    // Detalhe do preco unitario abaixo do nome (ultima linha)
    $detY = $y - count($linhas) * 12;
    w(T($ml, $detY, '   Preço unit.:  R$ ' . number_format((float) $pu, 2, ',', '.'), 8));
    return $y - $alt;
}

// Inicia pagina 1
$y = drawHeader($c['numero'], $y);
$y = drawInfo($c, $y);
ns(10);
w(T($ml, $y, 'Produtos:', 10, true));
$y -= 16;
ns(16);
$y = drawTableHeader($y);
$inTable = true;

if (empty($itens)) {
    ns(16);
    w(T($ml, $y, 'Nenhum item cadastrado.', 10));
    $y -= 20;
} else {
    $idxItem = 0;
    foreach ($itens as $it) {
        ns(itemHeight($it['produto_nome'], $y));
        $y = drawItem($it['produto_nome'], $it['qtd_entregue'], $it['qtd_vendida'], null,
                      $it['preco_unit'], $it['subtotal'], $y, $idxItem++);
    }
}
$inTable = false;

// Total vendido (caixa laranja-clara, valor em grafite negrito)
ns(24);
w(box($ml, $y - 20, $usable, 26, 0.985, 0.95, 0.92));
w(T($ml + 10, $y - 12, 'TOTAL VENDIDO:', 10, true));
w(Tr($mr - 10, $y - 12, 'R$ ' . number_format((float) $c['valor_vendido'], 2, ',', '.'), 11, true));
$y -= 32;

// QR code premium (mecanismo intacto; quiet zone branca ATRAS, nunca sobre os modulos)
// Quem quebra e o ns() ANTES do bloco inteiro: titulo+texto+caixa do QR nascem juntos
// na mesma pagina (o QR nunca e cortado entre paginas).
$quad = 132; $pad = 12; $qbox = $quad + 2 * $pad;
ns($qbox + 60); // titulo(14) + texto(12) + caixa(+respiro) — QR inteiro ou pagina nova
w(Tc($ml, $y, 'ACOMPANHE SEU CONSIGNADO', 11, 0.11, 0.10, 0.09, true));
$y -= 14;
w(Tc($ml, $y, 'Escaneie o QR Code para consultar seus produtos e informações do consignado.', 9, 0.35, 0.33, 0.32));
$y -= 12;
w(box($ml, $y - $qbox, $qbox, $qbox, 1, 1, 1));
w(hline($ml, $ml + $qbox, $y - $qbox, 0.85, 0.7));
w(hline($ml, $ml + $qbox, $y, 0.85, 0.7));
if ($qr !== '') {
    $qsize = $quad;
    w('q ' . $qsize . ' 0 0 ' . $qsize . ' ' . ($ml + $pad) . ' ' . ($y - $qbox + $pad) . ' cm /Im1 Do Q');
    $y -= ($qbox + 14);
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

// Finaliza pagina atual
$pages[] = $cur;

// Rodape fixo em todas as paginas (com numero quando houver mais de uma)
foreach ($pages as $pi => $pg) {
    $footY = 34;
    $pg .= hline($ml, $mr, $footY + 14, 0.85, 0.6) . "\n";
    $pg .= Tc($ml, $footY, 'UNIQUE FORMAS', 8, 0.35, 0.33, 0.32, true) . "\n";
    $pg .= Tc($ml + 92, $footY, 'Documento gerado pelo sistema Custos Unique Forms  -  Consignado ' . $c['numero'], 7.5, 0.45, 0.44, 0.43) . "\n";
    if (count($pages) > 1) {
        $pg .= Trc($mr, $footY, 'Pagina ' . ($pi + 1) . ' de ' . count($pages), 8, 0.45, 0.44, 0.43) . "\n";
    }
    $pages[$pi] = $pg;
}

// ---------- Objetos PDF ----------
$pagesRef = addObj('PLACEHOLDER_PAGES');
$catRef = addObj('<< /Type /Catalog /Pages ' . $pagesRef . ' 0 R >>');
$font1Ref = addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
$font2Ref = addObj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
$imgRef = null;
if ($qr !== '') {
    $imgRef = addObj('<< /Type /XObject /Subtype /Image /Width ' . $qr['w']
        . ' /Height ' . $qr['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 '
        . '/Filter /FlateDecode /Length ' . strlen($qr['data']) . ' >>');
}
$logoRef = null;
if ($logo !== '' && is_array($logo)) {
    $logoRef = addObj('<< /Type /XObject /Subtype /Image /Width ' . $logo['w']
        . ' /Height ' . $logo['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 '
        . '/Filter /FlateDecode /Length ' . strlen($logo['data']) . ' >>');
}
$xobjects = '';
if ($imgRef !== null) $xobjects .= '/Im1 ' . $imgRef . ' 0 R ';
if ($logoRef !== null) $xobjects .= '/Im2 ' . $logoRef . ' 0 R ';
// paginas + conteudos
$pageRefs = [];
foreach ($pages as $pgContent) {
    $cRef = addObj('<< /Length ' . strlen($pgContent) . ' >>' . "\n" . 'stream' . "\n" . $pgContent . "\n" . 'endstream');
    $pRef = addObj('<< /Type /Page /Parent ' . $pagesRef . ' 0 R /MediaBox [0 0 595 842] '
        . '/Contents ' . $cRef . ' 0 R /Resources << /Font << /F1 ' . $font1Ref . ' 0 R /F2 '
        . $font2Ref . ' 0 R >> ' . ($xobjects !== '' ? '/XObject << ' . trim($xobjects) . ' >> ' : '')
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
// imagem logo (conteudo binario)
if ($logoRef !== null) {
    $objs[$logoRef - 1] = $objs[$logoRef - 1] . "\n" . 'stream' . "\n" . $logo['data'] . "\n" . 'endstream';
}

// ---------- Monta saida PDF ----------
$xref = ['0 0 obj'];
$parts = ['%PDF-1.4'];
// O cabecalho %PDF-1.4\n ocupa 10 bytes, entao o primeiro objeto inicia no offset 10.
$offset = strlen('%PDF-1.4' . "\n");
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
