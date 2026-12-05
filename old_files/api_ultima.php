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

const VENDAS_DDL = [
    "CREATE TABLE IF NOT EXISTS vendas (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tipo ENUM('venda','consignacao') NOT NULL DEFAULT 'venda', status ENUM('ativa','devolvida') NOT NULL DEFAULT 'ativa', cliente VARCHAR(120) NOT NULL, data_operacao DATE NOT NULL, obs VARCHAR(255) NOT NULL DEFAULT '', criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_vcliente (cliente), KEY idx_vdata (data_operacao)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS venda_itens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, venda_id INT UNSIGNED NOT NULL, produto_id INT UNSIGNED NULL, produto_nome VARCHAR(150) NOT NULL DEFAULT '', qtd INT UNSIGNED NOT NULL DEFAULT 1, preco_unit DECIMAL(10,2) NOT NULL DEFAULT 0.00, KEY idx_vi_prod (produto_id), CONSTRAINT fk_vi_venda FOREIGN KEY (venda_id) REFERENCES vendas(id) ON DELETE CASCADE, CONSTRAINT fk_vi_prod FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
// Cria as tabelas de vendas sozinho se ainda nao existirem e devolve [lista, ok]
function loadVendas($db) {
    try {
        foreach (VENDAS_DDL as $q) $db->exec($q);
        $its = [];
        foreach ($db->query('SELECT * FROM venda_itens ORDER BY id')->fetchAll() as $r)
            $its[$r['venda_id']][] = ['pid' => $r['produto_id'] === null ? null : (int) $r['produto_id'], 'n' => $r['produto_nome'], 'q' => (int) $r['qtd'], 'p' => (float) $r['preco_unit']];
        $v = array_map(fn($r) => ['id' => (int) $r['id'], 't' => $r['tipo'], 'st' => $r['status'], 'cl' => $r['cliente'], 'dt' => $r['data_operacao'], 'obs' => $r['obs'], 'it' => $its[$r['id']] ?? []],
            $db->query('SELECT * FROM vendas ORDER BY data_operacao DESC, id DESC')->fetchAll());
        return [$v, true];
    } catch (PDOException $e) { return [[], false]; }
}
const AJUSTES_DDL = "CREATE TABLE IF NOT EXISTS estoque_ajustes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, produto_id INT UNSIGNED NOT NULL, data_ajuste DATE NOT NULL, qtd INT NOT NULL, motivo VARCHAR(255) NOT NULL, criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_aj_prod (produto_id), CONSTRAINT fk_aj_prod FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
function nextCode($db) {
    $m = (int) $db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo,2) AS UNSIGNED)),0) FROM produtos WHERE codigo REGEXP '^P[0-9]+$'")->fetchColumn();
    return 'P' . str_pad($m + 1, 4, '0', STR_PAD_LEFT);
}
// Atualiza bancos antigos sozinho: coluna "codigo" nos produtos (+ codigos para os ja cadastrados) e tabela de ajustes
function ensureSchema($db) {
    try {
        if (!$db->query("SHOW COLUMNS FROM produtos LIKE 'codigo'")->fetch())
            $db->exec("ALTER TABLE produtos ADD COLUMN codigo VARCHAR(12) NOT NULL DEFAULT '' AFTER id, ADD KEY idx_codigo (codigo)");
        $rows = $db->query("SELECT id, nome FROM produtos WHERE codigo='' ORDER BY id")->fetchAll();
        if ($rows) {
            $by = [];
            foreach ($db->query("SELECT nome, codigo FROM produtos WHERE codigo<>'' ORDER BY id")->fetchAll() as $r) { $k = strtolower(trim($r['nome'])); if (!isset($by[$k])) $by[$k] = [$r['codigo'], $r['nome']]; }
            $up = $db->prepare('UPDATE produtos SET codigo=?, nome=? WHERE id=?');
            $db->beginTransaction();
            foreach ($rows as $r) { // mesmo nome = mesmo produto: mesmo codigo e nome padronizado (lotes diferentes)
                $k = strtolower(trim($r['nome']));
                if ($k !== '' && isset($by[$k])) [$c, $nm] = $by[$k];
                else { $c = nextCode($db); $nm = trim($r['nome']); if ($k !== '') $by[$k] = [$c, $nm]; }
                $up->execute([$c, $nm, $r['id']]);
            }
            $db->commit();
        }
        $db->exec(AJUSTES_DDL);
        return true;
    } catch (PDOException $e) { if ($db->inTransaction()) $db->rollBack(); return false; }
}
// Saldo do lote = produzido + ajustes - vendas/consignacoes ativas (trava a linha durante a operacao)
function loteInfo($db, $pid) {
    $st = $db->prepare('SELECT nome, qtd FROM produtos WHERE id=? FOR UPDATE'); $st->execute([$pid]); $row = $st->fetch();
    if (!$row) return null;
    $st = $db->prepare('SELECT COALESCE(SUM(qtd),0) FROM estoque_ajustes WHERE produto_id=?'); $st->execute([$pid]); $aj = (int) $st->fetchColumn();
    $st = $db->prepare("SELECT COALESCE(SUM(vi.qtd),0) FROM venda_itens vi JOIN vendas v ON v.id=vi.venda_id WHERE vi.produto_id=? AND v.status='ativa'"); $st->execute([$pid]); $out = (int) $st->fetchColumn();
    return ['nome' => $row['nome'], 'disp' => (int) $row['qtd'] + $aj - $out];
}
function dataOk($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d) ? $d : null; }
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
        $vok0 = ensureSchema($db);
        [$vendas, $vok] = loadVendas($db); $vok = $vok && $vok0;
        try { $aj = array_map(fn($r) => ['id' => (int) $r['id'], 'pid' => (int) $r['produto_id'], 'dt' => $r['data_ajuste'], 'q' => (int) $r['qtd'], 'm' => $r['motivo']], $db->query('SELECT * FROM estoque_ajustes ORDER BY data_ajuste DESC, id DESC')->fetchAll()); } catch (PDOException $e) { $aj = []; }
        $c = $db->query('SELECT * FROM configuracao WHERE id=1')->fetch() ?: ['energia_dia' => 7, 'deprec_dia' => 15, 'taxa_venda' => 0, 'margem_alvo' => 50, 'margem_min' => 30];
        $fil = array_map(fn($r) => ['n' => $r['nome'], 'p' => (float) $r['preco_kg']], $db->query('SELECT nome, preco_kg FROM filamentos ORDER BY id')->fetchAll());
        $prod = array_map(fn($r) => ['id' => (int) $r['id'], 'cod' => $r['codigo'] ?? '', 'cr' => substr((string) $r['criado_em'], 0, 10), 'cl' => $r['cliente'], 'dt' => $r['data_impressao'] ?? '', 'n' => $r['nome'], 'f' => $r['filamento'],
            'q' => (int) $r['qtd'], 'g' => (float) $r['gramas'], 'h' => (float) $r['horas'], 'o' => (float) $r['outros'], 'v' => (float) $r['preco'], 'obs' => $r['obs']],
            $db->query('SELECT * FROM produtos ORDER BY id')->fetchAll());
        out(['cfg' => ['ed' => (float) $c['energia_dia'], 'dd' => (float) $c['deprec_dia'], 'tx' => (float) $c['taxa_venda'], 'ma' => (float) $c['margem_alvo'], 'mm' => (float) $c['margem_min']],
             'fil' => $fil, 'prod' => $prod, 'vendas' => $vendas, 'vok' => $vok, 'aj' => $aj]);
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
        $db->beginTransaction();
        if ($id > 0) {
            $st = $db->prepare('SELECT codigo, nome FROM produtos WHERE id=? FOR UPDATE'); $st->execute([$id]); $old = $st->fetch();
            $db->prepare('UPDATE produtos SET ' . COLS . ' WHERE id=?')->execute([...$v, $id]);
            if ($old && $old['codigo'] !== '' && $old['nome'] !== $v[2]) // renomear vale para todos os lotes do mesmo codigo
                $db->prepare('UPDATE produtos SET nome=? WHERE codigo=? AND id<>?')->execute([$v[2], $old['codigo'], $id]);
            $db->commit(); out(['id' => $id, 'cod' => $old['codigo'] ?? '']);
        }
        $cod = s($in['cod'] ?? '', 12);
        if ($cod !== '') { // novo lote de um produto ja cadastrado: mantem codigo e nome
            $st = $db->prepare('SELECT nome FROM produtos WHERE codigo=? LIMIT 1'); $st->execute([$cod]); $r0 = $st->fetch();
            if ($r0) $v[2] = $r0['nome']; else $cod = '';
        }
        if ($cod === '') $cod = nextCode($db);
        $db->prepare('INSERT INTO produtos SET ' . COLS . ', codigo=?')->execute([...$v, $cod]);
        $nid = (int) $db->lastInsertId(); $db->commit();
        out(['id' => $nid, 'cod' => $cod]);
    case 'delprod':
        $db->prepare('DELETE FROM produtos WHERE id=?')->execute([(int) ($in['id'] ?? 0)]); out(['ok' => 1]);
    case 'venda': // registra venda/consignacao e da baixa no estoque (qtd - saidas)
        $t = ($in['t'] ?? '') === 'consignacao' ? 'consignacao' : 'venda';
        $cl = s($in['cl'] ?? '', 120); $dt = dataOk($in['dt'] ?? '');
        $need = []; $price = [];
        foreach (($in['it'] ?? []) as $it) {
            $pid = (int) ($it['pid'] ?? 0); $q = (int) n($it['q'] ?? 0, 1000000);
            if ($pid <= 0 || $q <= 0) continue;
            $need[$pid] = ($need[$pid] ?? 0) + $q; $price[] = [$pid, $q, n($it['p'] ?? 0)];
        }
        if ($cl === '' || !$dt || !$need) out(['erro' => 'Informe cliente, data e ao menos um item.'], 422);
        $db->beginTransaction();
        $names = [];
        foreach ($need as $pid => $q) {
            $info = loteInfo($db, $pid);
            if (!$info) { $db->rollBack(); out(['erro' => 'Lote não encontrado. Recarregue a página.'], 422); }
            if ($q > $info['disp']) { $db->rollBack(); out(['erro' => 'Estoque insuficiente de "' . $info['nome'] . '" neste lote (disponível: ' . max(0, $info['disp']) . ').'], 409); }
            $names[$pid] = $info['nome'];
        }
        $db->prepare('INSERT INTO vendas (tipo, cliente, data_operacao, obs) VALUES (?,?,?,?)')->execute([$t, $cl, $dt, s($in['obs'] ?? '', 255)]);
        $vid = (int) $db->lastInsertId();
        $st = $db->prepare('INSERT INTO venda_itens (venda_id, produto_id, produto_nome, qtd, preco_unit) VALUES (?,?,?,?,?)');
        foreach ($price as [$pid, $q, $p]) $st->execute([$vid, $pid, $names[$pid], $q, $p]);
        $db->commit(); out(['id' => $vid]);
    case 'ajuste': // ajuste de estoque de um lote: data, quantidade (+/-) e motivo obrigatorios
        $pid = (int) ($in['pid'] ?? 0); $q = (int) ($in['q'] ?? 0); $dt = dataOk($in['dt'] ?? ''); $m = s($in['m'] ?? '', 255);
        if ($pid <= 0 || $q === 0 || abs($q) > 1000000 || !$dt) out(['erro' => 'Informe a data e uma quantidade diferente de zero.'], 422);
        if (strlen($m) < 3) out(['erro' => 'O motivo do ajuste é obrigatório.'], 422);
        $db->beginTransaction();
        $info = loteInfo($db, $pid);
        if (!$info) { $db->rollBack(); out(['erro' => 'Lote não encontrado.'], 422); }
        if ($info['disp'] + $q < 0) { $db->rollBack(); out(['erro' => 'A saída é maior que o saldo do lote (disponível: ' . max(0, $info['disp']) . ').'], 409); }
        $db->prepare('INSERT INTO estoque_ajustes (produto_id, data_ajuste, qtd, motivo) VALUES (?,?,?,?)')->execute([$pid, $dt, $q, $m]);
        $db->commit(); out(['ok' => 1]);
    case 'venda_op': // converter consignacao em venda | devolver consignacao (volta ao estoque) | excluir
        $id = (int) ($in['id'] ?? 0); $op = $in['op'] ?? '';
        if ($op === 'excluir') $db->prepare('DELETE FROM vendas WHERE id=?')->execute([$id]);
        elseif ($op === 'converter') $db->prepare("UPDATE vendas SET tipo='venda' WHERE id=? AND tipo='consignacao' AND status='ativa'")->execute([$id]);
        elseif ($op === 'devolver') $db->prepare("UPDATE vendas SET status='devolvida' WHERE id=? AND tipo='consignacao' AND status='ativa'")->execute([$id]);
        else out(['erro' => 'Operação desconhecida'], 400);
        out(['ok' => 1]);
    case 'import': // substitui tudo pelo conteudo de um backup
        foreach (VENDAS_DDL as $q) $db->exec($q); ensureSchema($db); // criar tabelas fora da transacao (DDL encerra transacoes no MySQL)
        $db->beginTransaction();
        if (isset($in['cfg'])) saveCfg($db, $in['cfg']);
        saveFil($db, $in['fil'] ?? []);
        $db->exec('DELETE FROM produtos');
        $st = $db->prepare('INSERT INTO produtos SET ' . COLS . ', codigo=?');
        $map = [];
        foreach (($in['prod'] ?? []) as $p) {
            $cod = s($p['cod'] ?? '', 12); if ($cod === '') $cod = nextCode($db);
            $st->execute([...prodVals($p), $cod]); $map[(int) ($p['id'] ?? 0)] = (int) $db->lastInsertId();
        }
        if (isset($in['aj']) && is_array($in['aj'])) {
            $sa = $db->prepare('INSERT INTO estoque_ajustes (produto_id, data_ajuste, qtd, motivo) VALUES (?,?,?,?)');
            foreach ($in['aj'] as $a) { $pid = $map[(int) ($a['pid'] ?? 0)] ?? 0; $dt = dataOk($a['dt'] ?? ''); $q = (int) ($a['q'] ?? 0);
                if ($pid && $dt && $q) $sa->execute([$pid, $dt, $q, s($a['m'] ?? '', 255)]); }
        }
        if (isset($in['vendas']) && is_array($in['vendas'])) { // backup com vendas: substitui as vendas e religa aos novos ids
            $db->exec('DELETE FROM vendas');
            $sv = $db->prepare('INSERT INTO vendas (tipo, status, cliente, data_operacao, obs) VALUES (?,?,?,?,?)');
            $si = $db->prepare('INSERT INTO venda_itens (venda_id, produto_id, produto_nome, qtd, preco_unit) VALUES (?,?,?,?,?)');
            foreach ($in['vendas'] as $v) {
                $dt = dataOk($v['dt'] ?? ''); if (!$dt) continue;
                $sv->execute([($v['t'] ?? '') === 'consignacao' ? 'consignacao' : 'venda', ($v['st'] ?? '') === 'devolvida' ? 'devolvida' : 'ativa', s($v['cl'] ?? '', 120), $dt, s($v['obs'] ?? '', 255)]);
                $vid = (int) $db->lastInsertId();
                foreach (($v['it'] ?? []) as $it) $si->execute([$vid, $map[(int) ($it['pid'] ?? 0)] ?? null, s($it['n'] ?? '', 150), (int) n($it['q'] ?? 1, 1000000), n($it['p'] ?? 0)]);
            }
        }
        $db->commit(); out(['ok' => 1]);
    default:
        out(['erro' => 'Ação desconhecida'], 404);
    }
} catch (PDOException $e) {
    if ($db->inTransaction()) $db->rollBack();
    out(['erro' => 'Erro ao gravar no banco.'], 500);
}
