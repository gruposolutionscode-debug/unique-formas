<?php
// API do sistema de custos. Responde sempre em JSON.
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

function out($d, $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

$a  = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input'), true) ?: [];

// Protecao contra requisicoes forjadas: todo POST precisa deste cabecalho (so o nosso site envia)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') out(['erro' => 'Requisição inválida'], 400);

if ($a === 'login') {
    if (hash_equals((string) ADMIN_SENHA, (string) ($in['senha'] ?? ''))) { session_regenerate_id(true); $_SESSION['ok'] = 1; out(['ok' => 1]); }
    sleep(1);
    out(['erro' => 'Senha incorreta'], 401);
}
if ($a === 'logout') { session_destroy(); out(['ok' => 1]); }
if ($a === 'status') out(['logado' => !empty($_SESSION['ok'])]);
if (empty($_SESSION['ok'])) out(['erro' => 'login'], 401);

try {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    out(['erro' => 'Não consegui conectar ao banco. Confira os dados no config.php.'], 500);
}

function n($v, $max = 99999999) { return max(0, min((float) $v, $max)); }
function s($v, $len) { preg_match('/^.{0,' . (int) $len . '}/su', trim((string) $v), $m); return $m[0] ?? ''; } // sem depender de mbstring
function prodVals($p) {
    $dt = (string) ($p['dt'] ?? '');
    return [s($p['cl'] ?? '', 120), preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) ? $dt : null, s($p['n'] ?? '', 150), s($p['f'] ?? '', 60),
            (int) n($p['q'] ?? 1, 1000000), n($p['g'] ?? 0), n($p['h'] ?? 0, 999999), n($p['o'] ?? 0), n($p['v'] ?? 0), s($p['obs'] ?? '', 255)];
}
const COLS = 'cliente=?, data_impressao=?, nome=?, filamento=?, qtd=?, gramas=?, horas=?, outros=?, preco=?, obs=?';
function saveCfg($db, $c) {
    $db->prepare('UPDATE configuracao SET energia_dia=?, deprec_dia=?, taxa_venda=?, margem_alvo=?, margem_min=? WHERE id=1')
       ->execute([n($c['ed'] ?? 0), n($c['dd'] ?? 0), n($c['tx'] ?? 0, 100), n($c['ma'] ?? 0, 99), n($c['mm'] ?? 0, 100)]);
}
function saveFil($db, $list) {
    $db->exec('DELETE FROM filamentos');
    $st = $db->prepare('INSERT INTO filamentos (nome, preco_kg) VALUES (?, ?)');
    foreach ($list as $f) $st->execute([s($f['n'] ?? '', 60), n($f['p'] ?? 0)]);
}

try {
    switch ($a) {
    case 'load':
        $c = $db->query('SELECT * FROM configuracao WHERE id=1')->fetch() ?: ['energia_dia' => 7, 'deprec_dia' => 15, 'taxa_venda' => 0, 'margem_alvo' => 50, 'margem_min' => 30];
        $fil = array_map(fn($r) => ['n' => $r['nome'], 'p' => (float) $r['preco_kg']], $db->query('SELECT nome, preco_kg FROM filamentos ORDER BY id')->fetchAll());
        $prod = array_map(fn($r) => ['id' => (int) $r['id'], 'cl' => $r['cliente'], 'dt' => $r['data_impressao'] ?? '', 'n' => $r['nome'], 'f' => $r['filamento'],
            'q' => (int) $r['qtd'], 'g' => (float) $r['gramas'], 'h' => (float) $r['horas'], 'o' => (float) $r['outros'], 'v' => (float) $r['preco'], 'obs' => $r['obs']],
            $db->query('SELECT * FROM produtos ORDER BY id')->fetchAll());
        out(['cfg' => ['ed' => (float) $c['energia_dia'], 'dd' => (float) $c['deprec_dia'], 'tx' => (float) $c['taxa_venda'], 'ma' => (float) $c['margem_alvo'], 'mm' => (float) $c['margem_min']],
             'fil' => $fil, 'prod' => $prod]);
    case 'cfg':
        saveCfg($db, $in); out(['ok' => 1]);
    case 'fil':
        $db->beginTransaction();
        saveFil($db, $in['fil'] ?? []);
        if (!empty($in['ren']) && count($in['ren']) == 2)
            $db->prepare('UPDATE produtos SET filamento=? WHERE filamento=?')->execute([s($in['ren'][1], 60), s($in['ren'][0], 60)]);
        $db->commit(); out(['ok' => 1]);
    case 'prod':
        $v = prodVals($in); $id = (int) ($in['id'] ?? 0);
        if ($id > 0) { $db->prepare('UPDATE produtos SET ' . COLS . ' WHERE id=?')->execute([...$v, $id]); out(['id' => $id]); }
        $db->prepare('INSERT INTO produtos SET ' . COLS)->execute($v);
        out(['id' => (int) $db->lastInsertId()]);
    case 'delprod':
        $db->prepare('DELETE FROM produtos WHERE id=?')->execute([(int) ($in['id'] ?? 0)]); out(['ok' => 1]);
    case 'import': // substitui tudo pelo conteudo de um backup
        $db->beginTransaction();
        if (isset($in['cfg'])) saveCfg($db, $in['cfg']);
        saveFil($db, $in['fil'] ?? []);
        $db->exec('DELETE FROM produtos');
        $st = $db->prepare('INSERT INTO produtos SET ' . COLS);
        foreach (($in['prod'] ?? []) as $p) $st->execute(prodVals($p));
        $db->commit(); out(['ok' => 1]);
    default:
        out(['erro' => 'Ação desconhecida'], 404);
    }
} catch (PDOException $e) {
    if ($db->inTransaction()) $db->rollBack();
    out(['erro' => 'Erro ao gravar no banco.'], 500);
}
