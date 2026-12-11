<?php
// API do sistema de custos. Responde sempre em JSON.
require __DIR__ . '/config.php';
require __DIR__ . '/consignado_core.php'; // regra unica de venda do consignado (compartilhada com a pagina do cliente)
if (!defined('AUTH_MAX_ATTEMPTS')) define('AUTH_MAX_ATTEMPTS', 5);
if (!defined('AUTH_LOCKOUT_MINUTES')) define('AUTH_LOCKOUT_MINUTES', 15);
if (!defined('AUTH_SESSION_NAME')) define('AUTH_SESSION_NAME', 'uniqueformas_sessao');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

// Token CSRF: gerado na sessão e validado em ações que modificam dados
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];
$a = $_GET['a'] ?? '';

// Lista de ações que só devem ser chamadas via POST com CSRF válido
$csrfRequiredActions = [
    'usuarios','niveis-acesso','permissoes','redefinir-senha','cfg','fil','fp','cliente','cliente_del',
    'prod','delprod','prod_arq','venda','venda_op','montar','import','reset','log-atividades'
];

// Valida CSRF em requisições POST que modificam dados
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($a, $csrfRequiredActions)) {
    $clientToken = $in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($csrf_token, (string) $clientToken)) {
        out(['erro' => 'Token CSRF inválido.'], 403);
    }
}

function out($d, $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

// Conexão ao banco (necessária antes do rate-limit e de qualquer ação)
try {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Força fuso de Brasília (UTC-3) para que CURRENT_TIMESTAMP/CURDATE/NOW()
    // gravem sempre o horário local do Brasil, independentemente do fuso do
    // servidor MySQL (ex.: Hostinger em UTC). Sistema brasileiro, pt-BR, R$.
    $db->exec("SET time_zone = '-3:00'");
} catch (PDOException $e) {
    out(['erro' => 'Não consegui conectar ao banco. Confira os dados no config.php.'], 500);
}

// Rate limit para operações destrutivas/escrita (por IP + ação). LEITURAS (listar/obter)
// não entram no contador: o frontend usa POST para tudo, então contar também a listagem
// bloqueava usuários logados apenas por abrir a aba Usuários repetidas vezes.
$opRateLimit = $_GET['op'] ?? $_POST['op'] ?? '';
if ($opRateLimit === '') {
    $rawPeek = @file_get_contents('php://input');
    if ($rawPeek !== false && $rawPeek !== '') {
        $decPeek = json_decode($rawPeek, true);
        if (is_array($decPeek) && isset($decPeek['op'])) $opRateLimit = (string) $decPeek['op'];
    }
}
$rateLimitOps = [
    'usuarios' => ['criar', 'editar', 'bloquear', 'desbloquear', 'excluir', 'recuperar'],
    'permissoes' => ['salvar'],
];
$isRateLimitedOp = in_array($a, ['reset', 'import'], true)
    || (isset($rateLimitOps[$a]) && in_array($opRateLimit, $rateLimitOps[$a], true));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isRateLimitedOp) {
    // Identificador por usuário logado (quando há sessão) ou por IP (somente recuperação de senha).
    // Usar só o IP fazia um bloqueio afetando leituras/escritas compartilharem o mesmo contador.
    if (!empty($_SESSION['usuario_id'])) {
        $rid = 'action|u:'.(int) $_SESSION['usuario_id'].'|'.$a;
    } else {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $rid = 'action|ip:'.$ip.'|'.$a;
    }
    $st = $db->prepare('SELECT tentativas, bloqueio_ate, ultimo_em FROM tentativas_login WHERE identificador=?');
    $st->execute([$rid]); $row = $st->fetch();
    $agora = new DateTime();
    if ($row) {
        // Bloqueio ainda vigente: reprovar.
        if ($row['bloqueio_ate'] !== null && $agora < new DateTime($row['bloqueio_ate'])) {
            out(['erro' => 'Muitas tentativas. Tente novamente em ' . AUTH_LOCKOUT_MINUTES . ' minutos.', 'bloqueado' => 1], 423);
        }
        // Janela expirada ou última tentativa antiga (> AUTH_LOCKOUT_MINUTES): zerar
        // o contador antes de contar esta (mesmo padrão de authRateLimit do login).
        $ultimo = $row['ultimo_em'] ? new DateTime($row['bloqueio_ate'] ?? $row['ultimo_em']) : null;
        $bloqueioExpirado = $row['bloqueio_ate'] !== null && $agora >= new DateTime($row['bloqueio_ate']);
        $janelaExpirada = $ultimo && ($agora->getTimestamp() - $ultimo->getTimestamp()) > (AUTH_LOCKOUT_MINUTES * 60);
        if ($bloqueioExpirado || $janelaExpirada) {
            $db->prepare('DELETE FROM tentativas_login WHERE identificador=?')->execute([$rid]);
            $row = false;
        }
    }
    if (!$row) {
        $db->prepare('INSERT INTO tentativas_login (identificador, tentativas, bloqueio_ate) VALUES (?,0,NULL)')
            ->execute([$rid]);
    } else {
        $tent = (int) $row['tentativas'] + 1;
        $bloqueio = null;
        if ($tent >= AUTH_MAX_ATTEMPTS) {
            $bloqueio = (new DateTime("+".AUTH_LOCKOUT_MINUTES." minutes"))->format('Y-m-d H:i:s');
        }
        $db->prepare('UPDATE tentativas_login SET tentativas=?, bloqueio_ate=?, ultimo_em=CURRENT_TIMESTAMP WHERE identificador=?')
            ->execute([$tent, $bloqueio, $rid]);
        if ($tent >= AUTH_MAX_ATTEMPTS) {
            out(['erro' => 'Muitas tentativas. Tente novamente em ' . AUTH_LOCKOUT_MINUTES . ' minutos.', 'bloqueado' => 1], 423);
        }
    }
}

// Endpoint para fornecer o token CSRF ao frontend
if ($a === 'csrf-token') {
    out(['csrf_token' => $csrf_token]);
}

$in = [];
$raw = @file_get_contents('php://input');
if ($raw !== false && $raw !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) $in = $decoded;
    else parse_str($raw, $in); // aplicação/x-www-form-urlencoded
}
// Fallback para $_POST quando o corpo nao chega como JSON (ex.: alguns servidores
// nao expõem php://input com Content-Type application/json)
if (empty($in) && !empty($_POST)) {
    $in = $_POST;
}
// Fallback para $_GET quando o POST foi rejeitado e o frontend reenviou os dados
// na query string (ex.: hosts que bloqueiam POST ou CSRF recusado).
if (empty($in) && !empty($_GET)) {
    $in = $_GET;
    unset($in['a']);
}

// Protecao contra requisicoes forjadas: todo POST precisa deste cabecalho (so o nosso site envia)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') out(['erro' => 'Requisição inválida'], 400);

// Garante que as tabelas de auth existam antes de exigir sessao (evita deadlock)
ensureAuthSchema($db);

if ($a === 'login') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $login = s($in['usuario'] ?? $in['email'] ?? '', 120);
    $senha = (string) ($in['senha'] ?? '');
    $idt = authIdentificador($ip, $login);
    $limite = authRateLimit($db, $idt);
    if ($limite['bloqueado']) {
        out(['erro' => 'Muitas tentativas falhas. Tente novamente em ' . AUTH_LOCKOUT_MINUTES . ' minutos.', 'bloqueado' => 1, 'bloqueio_ate' => $limite['bloqueio_ate']], 423);
    }
    if ($login === '') { sleep(1); out(['erro' => 'Informe o usuário ou e-mail.'], 422); }
    if ($senha === '') { sleep(1); out(['erro' => 'Informe a senha.'], 422); }
    $st = $db->prepare('SELECT u.id, u.nome, u.usuario, u.email, u.senha_hash, u.nivel_id, u.ativo FROM usuarios u WHERE (u.usuario=? OR u.email=?) AND u.ativo=1 LIMIT 1');
    $st->execute([$login, $login]);
    $u = $st->fetch();
    $ok = $u && password_verify($senha, (string) $u['senha_hash']);
    if (!$ok) {
        authRegistraFalha($db, $idt);
        sleep(1);
        registrarLog($db, null, 'login_falha', 'Login falhou para ' . $login);
        out(['erro' => 'Usuário ou senha incorretos.'], 401);
    }
    session_regenerate_id(true);
    $_SESSION['ok'] = 1;
    $_SESSION['usuario_id'] = (int) $u['id'];
    $_SESSION['usuario'] = $u['usuario'];
    $_SESSION['nome'] = $u['nome'];
    $_SESSION['nivel_id'] = (int) $u['nivel_id'];
    $db->prepare('UPDATE usuarios SET ultimo_acesso=CURRENT_TIMESTAMP, atualizado_em=CURRENT_TIMESTAMP WHERE id=?')->execute([(int) $u['id']]);
    authLimpaTentativas($db, $idt);
    registrarLog($db, (int) $u['id'], 'login', 'Usuário entrou no sistema');
    out(['ok' => 1, 'usuario' => ['id' => (int) $u['id'], 'nome' => $u['nome'], 'usuario' => $u['usuario'], 'nivel_id' => (int) $u['nivel_id']]]);
}
if ($a === 'logout') { session_destroy(); out(['ok' => 1]); }

if ($a === 'status') out(['logado' => !empty($_SESSION['ok'])]);
if (empty($_SESSION['ok'])) out(['erro' => 'login'], 401);

// Cria tabelas de autenticacao e RBAC independentemente da sessao
function ensureAuthSchema($db) {
    $db->exec("CREATE TABLE IF NOT EXISTS niveis_acesso (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(60) NOT NULL, descricao VARCHAR(255) NOT NULL DEFAULT '', tipo_sistema ENUM('sistema','personalizado') NOT NULL DEFAULT 'personalizado', criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$db->query("SHOW COLUMNS FROM niveis_acesso LIKE 'atualizado_em'")->fetch())
        $db->exec("ALTER TABLE niveis_acesso ADD COLUMN atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER criado_em");
    $db->exec("CREATE TABLE IF NOT EXISTS usuarios (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(120) NOT NULL, email VARCHAR(150) NOT NULL DEFAULT '', usuario VARCHAR(60) NOT NULL DEFAULT '', senha_hash VARCHAR(255) NOT NULL DEFAULT '', nivel_id INT UNSIGNED NOT NULL DEFAULT 1, ativo TINYINT(1) NOT NULL DEFAULT 1, ultimo_acesso DATETIME NULL, criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_usuario (usuario), UNIQUE KEY uq_email (email), KEY idx_nivel (nivel_id), CONSTRAINT fk_u_nivel FOREIGN KEY (nivel_id) REFERENCES niveis_acesso(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS permissoes (nivel_id INT UNSIGNED NOT NULL, modulo VARCHAR(40) NOT NULL, ver TINYINT(1) NOT NULL DEFAULT 0, criar TINYINT(1) NOT NULL DEFAULT 0, editar TINYINT(1) NOT NULL DEFAULT 0, excluir TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (nivel_id, modulo), KEY idx_p_mod (modulo), CONSTRAINT fk_p_nivel FOREIGN KEY (nivel_id) REFERENCES niveis_acesso(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS log_atividades (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NULL, acao VARCHAR(60) NOT NULL DEFAULT '', detalhe VARCHAR(255) NOT NULL DEFAULT '', ip VARCHAR(45) NOT NULL DEFAULT '', criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_la_usuario (usuario_id), KEY idx_la_data (criado_em), CONSTRAINT fk_la_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS tentativas_login (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, identificador VARCHAR(120) NOT NULL, tentativas INT UNSIGNED NOT NULL DEFAULT 0, bloqueio_ate DATETIME NULL, ultimo_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_identificador (identificador), KEY idx_bloqueio (bloqueio_ate)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Semente de nível Administrador e usuário admin (bancos recém-criados)
    if (!$db->query("SELECT 1 FROM niveis_acesso WHERE nome='Administrador' LIMIT 1")->fetch()) {
        $db->prepare("INSERT INTO niveis_acesso (nome, descricao, tipo_sistema) VALUES (?,?,?)")->execute(['Administrador','Acesso completo ao sistema, incluindo gerenciamento de usuários e configurações.','sistema']);
    }
    $nid = (int) $db->query("SELECT id FROM niveis_acesso WHERE nome='Administrador' LIMIT 1")->fetchColumn();
    if ($nid > 0) {
        // Garante que o Administrador sempre tenha permissões completas em todos os módulos (upsert)
        foreach (['dashboard','produtos','pedidos','clientes','estoque','producao','financeiro','relatorios','configuracoes','usuarios','consignados'] as $mod) {
            $db->prepare("INSERT INTO permissoes (nivel_id, modulo, ver, criar, editar, excluir) VALUES (?,?,1,1,1,1)
                ON DUPLICATE KEY UPDATE ver=1, criar=1, editar=1, excluir=1")->execute([$nid, $mod]);
        }
        if (!$db->query("SELECT 1 FROM usuarios WHERE usuario='admin' LIMIT 1")->fetch()) {
            $hash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'; // 'password'
            $db->prepare("INSERT INTO usuarios (nome, email, usuario, senha_hash, nivel_id, ativo) VALUES (?,?,?,?,?,1)")->execute(['Administrador','admin@uniqueformas.local','admin',$hash,$nid]);
        }
    }
}

const CLIENTES_DDL = "CREATE TABLE IF NOT EXISTS clientes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(120) NOT NULL, tipo_cliente ENUM('pf','pj') NOT NULL DEFAULT 'pf', cpf VARCHAR(20) NOT NULL DEFAULT '', cnpj VARCHAR(20) NOT NULL DEFAULT '', razao_social VARCHAR(120) NOT NULL DEFAULT '', telefones VARCHAR(255) NOT NULL DEFAULT '', email VARCHAR(150) NOT NULL DEFAULT '', endereco VARCHAR(255) NOT NULL DEFAULT '', criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_cliente_nome (nome)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
const VENDAS_DDL = [
    "CREATE TABLE IF NOT EXISTS vendas (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tipo ENUM('venda','consignacao','pedido','brinde') NOT NULL DEFAULT 'venda', status ENUM('ativa','devolvida','finalizado') NOT NULL DEFAULT 'ativa', cliente_id INT UNSIGNED NULL, cliente VARCHAR(120) NOT NULL, data_operacao DATE NOT NULL, obs VARCHAR(255) NOT NULL DEFAULT '', forma_pagamento VARCHAR(60) NOT NULL DEFAULT '', data_entrega DATETIME NULL, criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_vcliente (cliente), KEY idx_vdata (data_operacao), KEY idx_vcid (cliente_id), KEY idx_vtipo (tipo), CONSTRAINT fk_v_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS venda_itens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, venda_id INT UNSIGNED NOT NULL, produto_id INT UNSIGNED NULL, produto_nome VARCHAR(150) NOT NULL DEFAULT '', qtd INT UNSIGNED NOT NULL DEFAULT 1, preco_unit DECIMAL(10,2) NOT NULL DEFAULT 0.00, KEY idx_vi_prod (produto_id), CONSTRAINT fk_vi_venda FOREIGN KEY (venda_id) REFERENCES vendas(id) ON DELETE CASCADE, CONSTRAINT fk_vi_prod FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
// Cria as tabelas de vendas sozinho se ainda nao existirem e devolve [lista, ok]
function loadVendas($db) {
    try {
        foreach (VENDAS_DDL as $q) $db->exec($q);
        $its = [];
        foreach ($db->query('SELECT * FROM venda_itens ORDER BY id')->fetchAll() as $r)
            $its[$r['venda_id']][] = ['id' => (int) $r['id'], 'pid' => $r['produto_id'] === null ? null : (int) $r['produto_id'], 'n' => $r['produto_nome'], 'q' => (int) $r['qtd'], 'p' => (float) $r['preco_unit']];
        $v = array_map(fn($r) => ['id' => (int) $r['id'], 't' => $r['tipo'], 'st' => $r['status'], 'cid' => $r['cliente_id'] === null ? null : (int) $r['cliente_id'], 'cl' => $r['cliente'], 'dt' => $r['data_operacao'], 'obs' => $r['obs'], 'fp' => $r['forma_pagamento'] ?? '', 'de' => $r['data_entrega'] ?? '', 'it' => $its[$r['id']] ?? []],
            $db->query('SELECT * FROM vendas ORDER BY data_operacao DESC, id DESC')->fetchAll());
        return [$v, true];
    } catch (PDOException $e) { return [[], false]; }
}
const AJUSTES_DDL = "CREATE TABLE IF NOT EXISTS estoque_ajustes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, produto_id INT UNSIGNED NOT NULL, data_ajuste DATE NOT NULL, qtd INT NOT NULL, motivo VARCHAR(255) NOT NULL, criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_aj_prod (produto_id), CONSTRAINT fk_aj_prod FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
// Acha o cliente pelo nome (sem diferenciar maiusculas) ou cria; devolve o id (null se nome vazio)
function getCliId($db, $nome, $x = null) {
    $nome = s($nome, 120);
    if ($nome === '') return null;
    $st = $db->prepare('SELECT id FROM clientes WHERE nome=?'); $st->execute([$nome]);
    if ($id = $st->fetchColumn()) return (int) $id;
    $db->prepare('INSERT INTO clientes (nome, telefones, email, endereco) VALUES (?,?,?,?)')->execute([$nome, s($x['tel'] ?? '', 255), s($x['em'] ?? '', 150), s($x['end'] ?? '', 255)]);
    return (int) $db->lastInsertId();
}
const EXCLUSOES_DDL = "CREATE TABLE IF NOT EXISTS exclusoes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, produto_id INT UNSIGNED NULL, codigo VARCHAR(12) NOT NULL DEFAULT '', nome VARCHAR(150) NOT NULL DEFAULT '', qtd INT UNSIGNED NOT NULL DEFAULT 0, data_impressao DATE NULL, vendas_qtd INT NOT NULL DEFAULT 0, motivo VARCHAR(255) NOT NULL, excluido_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
const HIST_EXC_VENDAS_DDL = "CREATE TABLE IF NOT EXISTS historico_exclusoes_vendas (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, venda_id INT UNSIGNED NOT NULL, tipo ENUM('venda','consignacao','pedido','brinde') NOT NULL DEFAULT 'venda', cliente VARCHAR(120) NOT NULL DEFAULT '', data_operacao DATE NULL, itens_json TEXT NOT NULL DEFAULT '', motivo VARCHAR(255) NOT NULL, excluido_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_hev_venda (venda_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
const CONSIGNADOS_DDL = [
    "CREATE TABLE IF NOT EXISTS consignados (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, numero VARCHAR(20) NOT NULL UNIQUE, cliente_id INT UNSIGNED NULL, cliente_nome VARCHAR(120) NOT NULL DEFAULT '', status ENUM('ativo','concluido','cancelado') NOT NULL DEFAULT 'ativo', token VARCHAR(64) NOT NULL UNIQUE, data_criacao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, valor_total DECIMAL(10,2) NOT NULL DEFAULT 0, valor_vendido DECIMAL(10,2) NOT NULL DEFAULT 0, observacao VARCHAR(255) NOT NULL DEFAULT '', KEY idx_cons_numero (numero), KEY idx_cons_token (token), KEY idx_cons_status (status), KEY idx_cons_cliente (cliente_id), CONSTRAINT fk_cons_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS consignado_itens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, consignado_id INT UNSIGNED NOT NULL, produto_id INT UNSIGNED NULL, produto_nome VARCHAR(150) NOT NULL DEFAULT '', qtd_entregue INT UNSIGNED NOT NULL DEFAULT 0, qtd_vendida INT UNSIGNED NOT NULL DEFAULT 0, qtd_devolvida INT UNSIGNED NOT NULL DEFAULT 0, preco_unit DECIMAL(10,2) NOT NULL DEFAULT 0, subtotal DECIMAL(10,2) NOT NULL DEFAULT 0, KEY idx_ci_consignado (consignado_id), KEY idx_ci_produto (produto_id), CONSTRAINT fk_ci_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE, CONSTRAINT fk_ci_produto FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS consignado_vendas (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, consignado_id INT UNSIGNED NOT NULL, consignado_item_id INT UNSIGNED NOT NULL, qtd_vendida INT UNSIGNED NOT NULL DEFAULT 0, valor DECIMAL(10,2) NOT NULL DEFAULT 0, data_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ip VARCHAR(45) NOT NULL DEFAULT '', KEY idx_cv_consignado (consignado_id), KEY idx_cv_item (consignado_item_id), CONSTRAINT fk_cv_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE, CONSTRAINT fk_cv_item FOREIGN KEY (consignado_item_id) REFERENCES consignado_itens(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS consignado_notificacoes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, consignado_id INT UNSIGNED NOT NULL, tipo ENUM('nova_venda','estoque_baixo','concluido') NOT NULL DEFAULT 'nova_venda', lida TINYINT(1) NOT NULL DEFAULT 0, data_criacao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_cn_consignado (consignado_id), KEY idx_cn_lida (lida), CONSTRAINT fk_cn_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];
function nextCode($db) {
    $m = (int) $db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo,2) AS UNSIGNED)),0) FROM produtos WHERE codigo REGEXP '^P[0-9]+$'")->fetchColumn();
    return 'P' . str_pad($m + 1, 4, '0', STR_PAD_LEFT);
}
// Atualiza bancos antigos sozinho: coluna "codigo" nos produtos (+ codigos para os ja cadastrados) e tabela de ajustes
function ensureSchema($db) {
    try {
        $novoCli = !$db->query("SHOW TABLES LIKE 'clientes'")->fetch();
        $db->exec(CLIENTES_DDL);
        // Migracao: adiciona colunas de tipo/pessoa/documento em bancos existentes
        if (!$db->query("SHOW COLUMNS FROM clientes LIKE 'tipo_cliente'")->fetch())
            $db->exec("ALTER TABLE clientes ADD COLUMN tipo_cliente ENUM('pf','pj') NOT NULL DEFAULT 'pf' AFTER nome, ADD COLUMN cpf VARCHAR(20) NOT NULL DEFAULT '' AFTER tipo_cliente, ADD COLUMN cnpj VARCHAR(20) NOT NULL DEFAULT '' AFTER cpf, ADD COLUMN razao_social VARCHAR(120) NOT NULL DEFAULT '' AFTER cnpj");
        foreach (VENDAS_DDL as $q) $db->exec($q);
        if (!$db->query("SHOW COLUMNS FROM vendas LIKE 'cliente_id'")->fetch())
            $db->exec("ALTER TABLE vendas ADD COLUMN cliente_id INT UNSIGNED NULL AFTER status, ADD KEY idx_vcid (cliente_id), ADD CONSTRAINT fk_v_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL");
        if (!$db->query("SHOW COLUMNS FROM vendas LIKE 'forma_pagamento'")->fetch())
            $db->exec("ALTER TABLE vendas ADD COLUMN forma_pagamento VARCHAR(60) NOT NULL DEFAULT '' AFTER obs");
        if (!$db->query("SHOW COLUMNS FROM vendas LIKE 'data_entrega'")->fetch())
            $db->exec("ALTER TABLE vendas ADD COLUMN data_entrega DATETIME NULL AFTER forma_pagamento");
        // Garante que o ENUM da coluna tipo inclua 'pedido' e 'brinde' em bancos antigos
        $colTipo = $db->query("SHOW COLUMNS FROM vendas LIKE 'tipo'")->fetch();
        if ($colTipo && stripos($colTipo['Type'] ?? '', 'pedido') === false) {
            $db->exec("ALTER TABLE vendas MODIFY COLUMN tipo ENUM('venda','consignacao','pedido','brinde') NOT NULL DEFAULT 'venda'");
        }
        // Garante que o ENUM da coluna status inclua 'finalizado' em bancos antigos
        $colStatus = $db->query("SHOW COLUMNS FROM vendas LIKE 'status'")->fetch();
        if ($colStatus && stripos($colStatus['Type'] ?? '', 'finalizado') === false) {
            $db->exec("ALTER TABLE vendas MODIFY COLUMN status ENUM('ativa','devolvida','finalizado') NOT NULL DEFAULT 'ativa'");
        }
        // Garante que o ENUM da coluna tipo inclua 'pedido' e 'brinde' em historico_exclusoes_vendas (bancos antigos)
        $colTipoHev = $db->query("SHOW COLUMNS FROM historico_exclusoes_vendas LIKE 'tipo'")->fetch();
        if ($colTipoHev && stripos($colTipoHev['Type'] ?? '', 'pedido') === false) {
            $db->exec("ALTER TABLE historico_exclusoes_vendas MODIFY COLUMN tipo ENUM('venda','consignacao','pedido','brinde') NOT NULL DEFAULT 'venda'");
        }
        if (!$db->query("SHOW COLUMNS FROM produtos LIKE 'codigo'")->fetch())
            $db->exec("ALTER TABLE produtos ADD COLUMN codigo VARCHAR(12) NOT NULL DEFAULT '' AFTER id, ADD KEY idx_codigo (codigo)");
        if (!$db->query("SHOW COLUMNS FROM produtos LIKE 'qtd_pedido'")->fetch())
            $db->exec("ALTER TABLE produtos ADD COLUMN qtd_pedido INT UNSIGNED NOT NULL DEFAULT 0 AFTER qtd, ADD COLUMN qtd_brinde INT UNSIGNED NOT NULL DEFAULT 0 AFTER qtd_pedido");
        if (!$db->query("SHOW COLUMNS FROM estoque_ajustes LIKE 'qtd_pedido'")->fetch())
            $db->exec("ALTER TABLE estoque_ajustes ADD COLUMN qtd_pedido INT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN qtd_brinde INT UNSIGNED NOT NULL DEFAULT 0");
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
        if (!$db->query("SHOW COLUMNS FROM configuracao LIKE 'energia_mensal'")->fetch())
            $db->exec("ALTER TABLE configuracao ADD COLUMN energia_mensal DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER energia_dia");
        $db->exec(AJUSTES_DDL);
        $db->exec(EXCLUSOES_DDL);
        $db->exec(HIST_EXC_VENDAS_DDL);
        $db->exec("CREATE TABLE IF NOT EXISTS kpi_vendas_dia (data DATE NOT NULL PRIMARY KEY, valor_vendas DECIMAL(10,2) NOT NULL DEFAULT 0.00, qtd_vendas INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!$db->query("SHOW COLUMNS FROM consignado_itens LIKE 'qtd_devolvida'")->fetch())
            $db->exec("ALTER TABLE consignado_itens ADD COLUMN qtd_devolvida INT UNSIGNED NOT NULL DEFAULT 0 AFTER qtd_vendida");
        $db->exec("CREATE TABLE IF NOT EXISTS formas_pagamento (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, nome VARCHAR(60) NOT NULL, ativo TINYINT(1) NOT NULL DEFAULT 1, KEY idx_fp_ativo (ativo)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Cores de filamento por lote de produto (ate 4, ordem 1-4) e anexos (modelo/imagem)
        $db->exec("CREATE TABLE IF NOT EXISTS produto_cores (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, produto_id INT UNSIGNED NOT NULL, ordem INT UNSIGNED NOT NULL DEFAULT 1, cor VARCHAR(7) NOT NULL DEFAULT '#f57c00', nome_cor VARCHAR(60) NOT NULL DEFAULT '', gramas DECIMAL(10,2) NOT NULL DEFAULT 0.00, criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uq_prod_cor (produto_id, ordem), KEY idx_pc_produto (produto_id), CONSTRAINT fk_pc_produto FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS produto_arquivos (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, produto_id INT UNSIGNED NOT NULL, tipo ENUM('modelo','imagem') NOT NULL DEFAULT 'modelo', nome_original VARCHAR(255) NOT NULL DEFAULT '', caminho VARCHAR(255) NOT NULL DEFAULT '', mime VARCHAR(120) NOT NULL DEFAULT '', tamanho INT UNSIGNED NOT NULL DEFAULT 0, criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pa_produto (produto_id), CONSTRAINT fk_pa_produto FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Produtos compostos / kits
        if (!$db->query("SHOW COLUMNS FROM produtos LIKE 'tipo'")->fetch())
            $db->exec("ALTER TABLE produtos ADD COLUMN tipo ENUM('simples','composto') DEFAULT 'simples' AFTER codigo, ADD COLUMN custo_adicional DECIMAL(10,2) DEFAULT 0.00 AFTER tipo, ADD COLUMN tipo_baixa ENUM('montagem','kit_virtual') DEFAULT 'kit_virtual' AFTER custo_adicional, ADD KEY idx_tipo (tipo)");
        $db->exec("CREATE TABLE IF NOT EXISTS produto_componentes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, produto_pai VARCHAR(12) NOT NULL DEFAULT '', produto_componente VARCHAR(12) NOT NULL DEFAULT '', quantidade INT UNSIGNED NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pai (produto_pai), KEY idx_comp (produto_componente)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Cores dos filamentos
        if (!$db->query("SHOW COLUMNS FROM filamentos LIKE 'cor'")->fetch())
            $db->exec("ALTER TABLE filamentos ADD COLUMN cor VARCHAR(7) NOT NULL DEFAULT '#f57c00' AFTER preco_kg, ADD COLUMN nome_cor VARCHAR(60) NOT NULL DEFAULT '' AFTER cor");
        $db->exec("CREATE TABLE IF NOT EXISTS montagens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, produto_pai VARCHAR(12) NOT NULL DEFAULT '', quantidade INT UNSIGNED NOT NULL DEFAULT 0, data_montagem DATE NOT NULL, motivo VARCHAR(255) NOT NULL DEFAULT '', custo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0.00, criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pai (produto_pai), KEY idx_data (data_montagem)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS montagem_itens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, montagem_id INT UNSIGNED NOT NULL, produto_codigo VARCHAR(12) NOT NULL DEFAULT '', quantidade INT UNSIGNED NOT NULL DEFAULT 0, lote_id INT UNSIGNED NULL, KEY idx_mont (montagem_id), KEY idx_comp (produto_codigo)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // nome do produto sempre em maiusculas (padroniza os que ja existem; nao altera nada se ja estiverem)
        $db->exec("UPDATE produtos SET nome=UPPER(nome) WHERE BINARY nome<>BINARY UPPER(nome)");
        $db->exec("UPDATE venda_itens SET produto_nome=UPPER(produto_nome) WHERE BINARY produto_nome<>BINARY UPPER(produto_nome)");
        $db->exec("UPDATE exclusoes SET nome=UPPER(nome) WHERE BINARY nome<>BINARY UPPER(nome)");
        if ($novoCli) { // migracao unica: clientes ja digitados nos produtos e nas vendas viram cadastro de clientes
            if ($db->query("SHOW COLUMNS FROM produtos LIKE 'cliente'")->fetch())
                foreach ($db->query("SELECT DISTINCT cliente FROM produtos WHERE cliente<>'' ORDER BY cliente")->fetchAll(PDO::FETCH_COLUMN) as $n0) getCliId($db, $n0);
            $upv = $db->prepare('UPDATE vendas SET cliente_id=? WHERE id=?');
            foreach ($db->query("SELECT id, cliente FROM vendas WHERE cliente_id IS NULL AND cliente<>''")->fetchAll() as $r) $upv->execute([getCliId($db, $r['cliente']), $r['id']]);
        }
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
// Custo unitario de um lote: espelha o calc() do frontend
// fil = gramas * preco_kg / 1000; en = horas * energia_dia / 24;
// dep = horas * deprec_dia / 24; out = outros * qtd;
// tot = fil + en + dep + out; un = tot / qtd
function loteCustoUnitario($db, $lid) {
    $st = $db->prepare('SELECT qtd, gramas, horas, outros, filamento FROM produtos WHERE id=?');
    $st->execute([$lid]);
    $row = $st->fetch();
    if (!$row || (int) $row['qtd'] <= 0) return 0;
    $cfg = $db->query('SELECT energia_dia, deprec_dia, energia_mensal FROM configuracao WHERE id=1')->fetch();
    $em = (float) ($cfg['energia_mensal'] ?? 0);
    $ed = (float) ($cfg['energia_dia'] ?? ($em ? $em / 30 : 7));
    $dd = (float) ($cfg['deprec_dia'] ?? 15);
    $filPrice = 0;
    if ($row['filamento']) {
        $sf = $db->prepare('SELECT preco_kg FROM filamentos WHERE nome=?');
        $sf->execute([$row['filamento']]);
        $fr = $sf->fetch();
        if ($fr) $filPrice = (float) $fr['preco_kg'];
    }
    $fil = (float) $row['gramas'] * $filPrice / 1000;
    $en = (float) $row['horas'] * $ed / 24;
    $dep = (float) $row['horas'] * $dd / 24;
    $out = (float) $row['outros'] * (int) $row['qtd'];
    $tot = $fil + $en + $dep + $out;
    return $tot > 0 ? $tot / (int) $row['qtd'] : 0;
}
// Registra um ajuste de estoque (entrada/saida) com motivo — ponto unico das baixas/entradas.
// $qtd: positivo = entrada, negativo = saida. $data: YYYY-MM-DD ou null = CURDATE().
function estoqueAjuste($db, $pid, $qtd, $motivo, $data = null, $qtdPedido = 0, $qtdBrinde = 0) {
    static $stFlex = null, $stSimples = null;
    $pid = (int) $pid; $qtd = (int) $qtd;
    if ($qtdPedido || $qtdBrinde) {
        if (!$stFlex) $stFlex = $db->prepare('INSERT INTO estoque_ajustes (produto_id, data_ajuste, qtd, qtd_pedido, qtd_brinde, motivo) VALUES (?,?,?,?,?,?)');
        $stFlex->execute([$pid, $data ?: date('Y-m-d'), $qtd, (int) $qtdPedido, (int) $qtdBrinde, $motivo]);
    } else {
        if (!$stSimples) $stSimples = $db->prepare('INSERT INTO estoque_ajustes (produto_id, data_ajuste, qtd, motivo) VALUES (?,?,?,?)');
        $stSimples->execute([$pid, $data ?: date('Y-m-d'), $qtd, $motivo]);
    }
}
// Motivo obrigatorio (min. 3 caracteres): padrao unico de validacao dos fluxos destrutivos.
function motivoObrigatorio($m, $rotulo) {
    if (strlen((string) $m) < 3) out(['erro' => 'O motivo ' . $rotulo . ' é obrigatório.'], 422);
}
// Ajusta o historico diario de vendas (KPI "Vendas hoje") para uma data.
// Usado por venda_op ao converter/devolver/excluir vendas para manter o historico sincronizado.
function ajusteKpiVendaDia($db, $data, $deltaValor, $deltaQtd) {
    // qtd_vendas e INT UNSIGNED: nunca inserir delta negativo (estoura o range);
    // o decremento em linha existente e protegido pelo GREATEST(0, ...) abaixo.
    $insValor = max(0.0, (float) $deltaValor);
    $insQtd = max(0, (int) $deltaQtd);
    $db->prepare("INSERT INTO kpi_vendas_dia (data, valor_vendas, qtd_vendas) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE valor_vendas = GREATEST(0, valor_vendas + ?), qtd_vendas = GREATEST(0, qtd_vendas + ?)")
        ->execute([$data, $insValor, $insQtd, $deltaValor, $deltaQtd]);
}
// Maiusculas (com acentos), mesmo se a hospedagem nao tiver a extensao mbstring
function up($t) {
    if (function_exists('mb_strtoupper')) return mb_strtoupper($t, 'UTF-8');
    return strtr(strtoupper($t), ['á'=>'Á','à'=>'À','â'=>'Â','ã'=>'Ã','ä'=>'Ä','é'=>'É','è'=>'È','ê'=>'Ê','ë'=>'Ë','í'=>'Í','ì'=>'Ì','î'=>'Î','ï'=>'Ï','ó'=>'Ó','ò'=>'Ò','ô'=>'Ô','õ'=>'Õ','ö'=>'Ö','ú'=>'Ú','ù'=>'Ù','û'=>'Û','ü'=>'Ü','ç'=>'Ç','ñ'=>'Ñ']);
}
function dataOk($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d) ? $d : null; }
function n($v, $max = 99999999) { return max(0, min((float) $v, $max)); }
function s($v, $len) { preg_match('/^.{0,' . (int) $len . '}/su', trim((string) $v), $m); return $m[0] ?? ''; } // sem depender de mbstring
function prodVals($p) {
    $dt = (string) ($p['dt'] ?? '');
    // Associativo nomeado (sem indices magicos): chaves = colunas de COLS
    return ['data_impressao' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) ? $dt : null,
            'nome' => up(s($p['n'] ?? '', 150)), 'filamento' => s($p['f'] ?? '', 60),
            'qtd' => (int) n($p['q'] ?? 1, 1000000), 'gramas' => n($p['g'] ?? 0), 'horas' => n($p['h'] ?? 0, 999999),
            'outros' => n($p['o'] ?? 0), 'preco' => n($p['v'] ?? 0), 'obs' => s($p['obs'] ?? '', 255),
            'tipo' => s($p['tipo'] ?? 'simples', 12), 'custo_adicional' => n($p['ca'] ?? 0), 'tipo_baixa' => s($p['tb'] ?? 'kit_virtual', 20)];
}
const COLS = 'data_impressao=?, nome=?, filamento=?, qtd=?, gramas=?, horas=?, outros=?, preco=?, obs=?, tipo=?, custo_adicional=?, tipo_baixa=?';
// Lista posicional na ordem exata de COLS (ponto unico de conversao)
function prodValsCols($v) {
    return [$v['data_impressao'], $v['nome'], $v['filamento'], $v['qtd'], $v['gramas'], $v['horas'], $v['outros'], $v['preco'], $v['obs'], $v['tipo'], $v['custo_adicional'], $v['tipo_baixa']];
}
// Anexos de produto (modelos 3MF/STL e imagem): diretorio fora do acesso web direto
function prodArqDir() { $d = __DIR__ . '/uploads'; if (!is_dir($d)) @mkdir($d, 0775, true); return $d; }
function iniBytes($k) { $v = strtolower(trim((string) ini_get($k))); if ($v === '') return PHP_INT_MAX; $n = (int) $v; if (strpos($v, 'g') !== false) $n *= 1073741824; elseif (strpos($v, 'm') !== false) $n *= 1048576; elseif (strpos($v, 'k') !== false) $n *= 1024; return $n; }
function prodArqLimite($tipo) { $lim = $tipo === 'imagem' ? 2 * 1048576 : 10 * 1048576; return min($lim, iniBytes('upload_max_filesize'), iniBytes('post_max_size')); }
function prodArqValida($tmp, $ext, $tipo) {
    if ($tipo === 'imagem') {
        $info = @getimagesize($tmp);
        if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) return false;
        return $info['mime'];
    }
    $fh = @fopen($tmp, 'rb'); if (!$fh) return false;
    if ($ext === 'stl') {
        $head = fread($fh, 5);
        if (substr($head, 0, 5) === 'solid') { fclose($fh); return 'model/stl'; }
        fclose($fh);
        $sz = @filesize($tmp); // STL binario: cabecalho 80 + uint32 + 50 bytes/triangulo
        if ($sz !== false && $sz >= 84) { $b = file_get_contents($tmp, false, null, 80, 4); if ($b !== false && strlen($b) === 4) { $n = unpack('V', $b)[1]; if ($sz === 84 + $n * 50) return 'model/stl'; } }
        return false;
    }
    // 3mf: ZIP com [Content_Types].xml ou 3D/3dmodel.model
    $head = fread($fh, 4); fclose($fh);
    if ($head !== "PK\x03\x04") return false;
    if (class_exists('ZipArchive')) {
        $z = new ZipArchive(); if ($z->open($tmp) !== true) return false;
        $ok = $z->locateName('[Content_Types].xml') !== false || $z->locateName('3D/3dmodel.model') !== false;
        $z->close();
        return $ok ? 'model/3mf' : false;
    }
    return 'model/3mf';
}
function prodArqServir($db, $id, $inline) {
    requirePerm($db, 'produtos', 'ver');
    $st = $db->prepare('SELECT * FROM produto_arquivos WHERE id=?'); $st->execute([$id]); $a = $st->fetch();
    if (!$a) out(['erro' => 'Arquivo não encontrado.'], 404);
    $path = prodArqDir() . '/' . basename($a['caminho']);
    if (!is_file($path)) out(['erro' => 'Arquivo não encontrado no servidor.'], 404);
    $nome = str_replace('"', '', $a['nome_original']);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($path));
    if ($inline && $a['tipo'] === 'imagem') { header('Content-Type: ' . $a['mime']); header('Content-Disposition: inline; filename="' . $nome . '"'); }
    else { header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $nome . '"'); }
    readfile($path); exit;
}
// Serve imagem de produto publicamente (sem sessao de admin) para uso na pagina do cliente (consignado_cliente.php).
// Apenas leitura de imagem, sem exigir permissao, isentando cabecalho X-Requested-With.
function prodArqServirPublico($db, $id, $inline) {
    $st = $db->prepare('SELECT * FROM produto_arquivos WHERE id=? AND tipo=\'imagem\''); $st->execute([$id]); $a = $st->fetch();
    if (!$a) out(['erro' => 'Imagem não encontrada.'], 404);
    $path = prodArqDir() . '/' . basename($a['caminho']);
    if (!is_file($path)) out(['erro' => 'Imagem não encontrada no servidor.'], 404);
    $nome = str_replace(['"', '\\'], '', $a['nome_original']);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $a['mime']);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: public, max-age=3600');
    header('Accept-Ranges: bytes');
    header('Access-Control-Allow-Origin: *');
    if ($inline) {
        header('Content-Disposition: inline; filename="' . $nome . '"');
    }
    readfile($path); exit;
}
function saveCfg($db, $c) {
    $db->prepare('UPDATE configuracao SET energia_dia=?, deprec_dia=?, taxa_venda=?, margem_alvo=?, margem_min=?, energia_mensal=? WHERE id=1')
       ->execute([n($c['ed'] ?? 0), n($c['dd'] ?? 0), n($c['tx'] ?? 0, 100), n($c['ma'] ?? 0, 99), n($c['mm'] ?? 0, 100), n($c['em'] ?? 0)]);
}
function saveFil($db, $list) {
    $db->exec('DELETE FROM filamentos');
    $st = $db->prepare('INSERT INTO filamentos (nome, preco_kg, cor, nome_cor) VALUES (?, ?, ?, ?)');
    foreach ($list as $f) $st->execute([s($f['n'] ?? '', 60), n($f['p'] ?? 0), s($f['c'] ?? '#f57c00', 7), s($f['cn'] ?? '', 60)]);
}
// Identificador único para rate limit: IP + login tentado
function authIdentificador($ip, $login) { return $ip . '|' . s($login, 120); }
// Retorna se o identificador está bloqueado e quantas tentativas restam
function authRateLimit($db, $identificador) {
    $st = $db->prepare('SELECT tentativas, bloqueio_ate FROM tentativas_login WHERE identificador=?'); $st->execute([$identificador]);
    $row = $st->fetch();
    if (!$row) return ['bloqueado' => false, 'restante' => AUTH_MAX_ATTEMPTS, 'bloqueio_ate' => null];
    if ($row['bloqueio_ate'] !== null && (new DateTime()) < new DateTime($row['bloqueio_ate'])) {
        return ['bloqueado' => true, 'restante' => 0, 'bloqueio_ate' => $row['bloqueio_ate']];
    }
    // Bloqueio expirado: limpa contador
    $db->prepare('DELETE FROM tentativas_login WHERE identificador=?')->execute([$identificador]);
    return ['bloqueado' => false, 'restante' => AUTH_MAX_ATTEMPTS, 'bloqueio_ate' => null];
}
// Registra uma tentativa falha; bloqueia por AUTH_LOCKOUT_MINUTES ao atingir o limite
function authRegistraFalha($db, $identificador) {
    $db->beginTransaction();
    $st = $db->prepare('SELECT tentativas FROM tentativas_login WHERE identificador=? FOR UPDATE'); $st->execute([$identificador]);
    $row = $st->fetch();
    $tent = $row ? (int) $row['tentativas'] + 1 : 1;
    $bloqueio = null;
    if ($tent >= AUTH_MAX_ATTEMPTS) {
        $bloqueio = (new DateTime("+".AUTH_LOCKOUT_MINUTES." minutes"))->format('Y-m-d H:i:s');
    }
    if ($row) {
        $db->prepare('UPDATE tentativas_login SET tentativas=?, bloqueio_ate=?, ultimo_em=CURRENT_TIMESTAMP WHERE identificador=?')
            ->execute([$tent, $bloqueio, $identificador]);
    } else {
        $db->prepare('INSERT INTO tentativas_login (identificador, tentativas, bloqueio_ate) VALUES (?,?,?)')
            ->execute([$identificador, $tent, $bloqueio]);
    }
    $db->commit();
    return ['tentativas' => $tent, 'bloqueado' => $bloqueio !== null];
}
// Limpa tentativas de um identificador (login bem-sucedido)
function authLimpaTentativas($db, $identificador) { $db->prepare('DELETE FROM tentativas_login WHERE identificador=?')->execute([$identificador]); }
// Registra uma atividade administrativa no log
function registrarLog($db, $usuarioId, $acao, $detalhe) {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $db->prepare('INSERT INTO log_atividades (usuario_id, acao, detalhe, ip) VALUES (?,?,?,?)')
            ->execute([$usuarioId === null ? null : (int) $usuarioId, s($acao, 60), s($detalhe, 255), s($ip, 45)]);
    } catch (PDOException $e) { /* log não deve quebrar o fluxo principal */ }
}
// Exige que o nível da sessão tenha a operação no módulo (ver/criar/editar/excluir)
function requirePerm($db, $modulo, $operacao) {
    $nivelId = (int) ($_SESSION['nivel_id'] ?? 0);
    if ($nivelId <= 0) out(['erro' => 'Sessão inválida.'], 401);
    $col = in_array($operacao, ['ver','criar','editar','excluir']) ? $operacao : 'ver';
    $st = $db->prepare("SELECT $col FROM permissoes WHERE nivel_id=? AND modulo=? LIMIT 1");
    $st->execute([$nivelId, $modulo]);
    $row = $st->fetch();
    if (!$row || (int) $row[$col] !== 1) {
        out(['erro' => 'Você não tem permissão para esta operação.'], 403);
    }
}
// ---- Handlers fatiados do switch (Etapa 4): corpos identicos aos cases originais ----
function fnFp($db, $in) {
    $op = $in['op'] ?? '';
    if ($op === 'excluir') { requirePerm($db, 'configuracoes', 'excluir'); } else { requirePerm($db, 'configuracoes', 'editar'); }
    if ($op === 'excluir') {
        $id = (int) ($in['id'] ?? 0);
        if ($id <= 0) out(['erro' => 'Informe o id da forma de pagamento.'], 422);
        $db->prepare('DELETE FROM formas_pagamento WHERE id=?')->execute([$id]);
        out(['ok' => 1]);
    }
    $id  = (int) ($in['id'] ?? 0);
    $nm  = s($in['n'] ?? '', 60);
    $at  = (int) ($in['a'] ?? 1);
    if ($nm === '') out(['erro' => 'Informe o nome da forma de pagamento.'], 422);
    if ($id > 0) {
        $db->prepare('UPDATE formas_pagamento SET nome=?, ativo=? WHERE id=?')->execute([$nm, $at, $id]);
        out(['ok' => 1, 'id' => $id]);
    }
    $db->prepare('INSERT INTO formas_pagamento (nome, ativo) VALUES (?,?)')->execute([$nm, $at]);
    out(['ok' => 1, 'id' => (int) $db->lastInsertId()]);
}
function fnCliente($db, $in) {
    $id = (int) ($in['id'] ?? 0);
    requirePerm($db, 'clientes', $id > 0 ? 'editar' : 'criar');
    $nm = s($in['n'] ?? '', 120);
    $tipo = s($in['tipo_cliente'] ?? 'pf', 10);
    $cpf = s($in['cpf'] ?? '', 20);
    $cnpj = s($in['cnpj'] ?? '', 20);
    $razao = s($in['razao_social'] ?? '', 120);
    $tel = s($in['tel'] ?? '', 255); $em = s($in['em'] ?? '', 150); $end = s($in['end'] ?? '', 255);
    if ($nm === '') out(['erro' => 'O nome do cliente é obrigatório.'], 422);
    if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) out(['erro' => 'E-mail inválido.'], 422);
    if ($tipo !== 'pf' && $tipo !== 'pj') $tipo = 'pf';
    $st = $db->prepare('SELECT id FROM clientes WHERE nome=? AND id<>?'); $st->execute([$nm, $id]);
    if ($st->fetch()) out(['erro' => 'Já existe um cliente com este nome.'], 409);
    if ($id > 0) {
        $db->prepare('UPDATE clientes SET nome=?, tipo_cliente=?, cpf=?, cnpj=?, razao_social=?, telefones=?, email=?, endereco=? WHERE id=?')->execute([$nm, $tipo, $cpf, $cnpj, $razao, $tel, $em, $end, $id]);
        $db->prepare('UPDATE vendas SET cliente=? WHERE cliente_id=?')->execute([$nm, $id]);
        out(['id' => $id]);
    }
    $db->prepare('INSERT INTO clientes (nome, tipo_cliente, cpf, cnpj, razao_social, telefones, email, endereco) VALUES (?,?,?,?,?,?,?,?)')->execute([$nm, $tipo, $cpf, $cnpj, $razao, $tel, $em, $end]);
    out(['id' => (int) $db->lastInsertId()]);
}
function fnClienteDel($db, $in) {
    requirePerm($db, 'clientes', 'excluir');
    $db->prepare('DELETE FROM clientes WHERE id=?')->execute([(int) ($in['id'] ?? 0)]); out(['ok' => 1]);
}
function fnAjuste($db, $in) {
    requirePerm($db, 'estoque', 'criar');
    $pid = (int) ($in['pid'] ?? 0); $q = (int) ($in['q'] ?? 0); $dt = dataOk($in['dt'] ?? ''); $m = s($in['m'] ?? '', 255);
    if ($pid <= 0 || $q === 0 || abs($q) > 1000000 || !$dt) out(['erro' => 'Informe a data e uma quantidade diferente de zero.'], 422);
    motivoObrigatorio($m, 'do ajuste');
    $db->beginTransaction();
    $info = loteInfo($db, $pid);
    if (!$info) { $db->rollBack(); out(['erro' => 'Lote não encontrado.'], 422); }
    if ($info['disp'] + $q < 0) { $db->rollBack(); out(['erro' => 'A saída é maior que o saldo do lote (disponível: ' . max(0, $info['disp']) . ').'], 409); }
    estoqueAjuste($db, $pid, $q, $m, $dt);
    $db->commit(); out(['ok' => 1]);
}

try {
    switch ($a) {
    case 'load':
        requirePerm($db, 'dashboard', 'ver');
        $vok0 = ensureSchema($db);
        [$vendas, $vok] = loadVendas($db); $vok = $vok && $vok0;
        try { $aj = array_map(fn($r) => ['id' => (int) $r['id'], 'pid' => (int) $r['produto_id'], 'dt' => $r['data_ajuste'], 'q' => (int) $r['qtd'], 'm' => $r['motivo']], $db->query('SELECT * FROM estoque_ajustes ORDER BY data_ajuste DESC, id DESC')->fetchAll()); } catch (PDOException $e) { $aj = []; }
        try { $cli = array_map(fn($r) => ['id' => (int) $r['id'], 'n' => $r['nome'], 'tc' => $r['tipo_cliente'], 'cpf' => $r['cpf'], 'cnpj' => $r['cnpj'], 'rs' => $r['razao_social'], 'tel' => $r['telefones'], 'em' => $r['email'], 'end' => $r['endereco'], 'cr' => substr((string) $r['criado_em'], 0, 16)], $db->query('SELECT * FROM clientes ORDER BY nome')->fetchAll()); } catch (PDOException $e) { $cli = []; }
        try { $ex = array_map(fn($r) => ['id' => (int) $r['id'], 'cod' => $r['codigo'], 'n' => $r['nome'], 'q' => (int) $r['qtd'], 'dt' => $r['data_impressao'] ?? '', 'v' => (int) $r['vendas_qtd'], 'm' => $r['motivo'], 'at' => substr((string) $r['excluido_em'], 0, 10)], $db->query('SELECT * FROM exclusoes ORDER BY id DESC LIMIT 200')->fetchAll()); } catch (PDOException $e) { $ex = []; }
        try { $hev = array_map(fn($r) => ['id' => (int) $r['id'], 'vid' => (int) $r['venda_id'], 't' => $r['tipo'], 'cl' => $r['cliente'], 'dt' => $r['data_operacao'] ?? '', 'it' => json_decode($r['itens_json'] ?? '[]', true) ?? [], 'm' => $r['motivo'], 'at' => substr((string) $r['excluido_em'], 0, 10)], $db->query('SELECT * FROM historico_exclusoes_vendas ORDER BY id DESC LIMIT 200')->fetchAll()); } catch (PDOException $e) { $hev = []; }
        try { $kpi = array_map(fn($r) => ['data' => $r['data'], 'valor' => (float) $r['valor_vendas'], 'qtd' => (int) $r['qtd_vendas']], $db->query('SELECT * FROM kpi_vendas_dia WHERE data >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY data')->fetchAll()); } catch (PDOException $e) { $kpi = []; }
        try { $fp = array_map(fn($r) => ['id' => (int) $r['id'], 'n' => $r['nome'], 'a' => (int) $r['ativo']], $db->query('SELECT * FROM formas_pagamento ORDER BY nome')->fetchAll()); } catch (PDOException $e) { $fp = []; }
        $c = $db->query('SELECT * FROM configuracao WHERE id=1')->fetch() ?: ['energia_dia' => 7, 'deprec_dia' => 15, 'taxa_venda' => 0, 'margem_alvo' => 50, 'margem_min' => 30, 'energia_mensal' => 0];
        $fil = array_map(fn($r) => ['n' => $r['nome'], 'p' => (float) $r['preco_kg'], 'c' => $r['cor'] ?? '#f57c00', 'cn' => $r['nome_cor'] ?? ''], $db->query('SELECT nome, preco_kg, cor, nome_cor FROM filamentos ORDER BY id')->fetchAll());
        $prod = array_map(fn($r) => ['id' => (int) $r['id'], 'cod' => $r['codigo'] ?? '', 'cr' => substr((string) $r['criado_em'], 0, 10), 'dt' => $r['data_impressao'] ?? '', 'n' => $r['nome'], 'f' => $r['filamento'],
            'q' => (int) $r['qtd'], 'g' => (float) $r['gramas'], 'h' => (float) $r['horas'], 'o' => (float) $r['outros'], 'v' => (float) $r['preco'], 'obs' => $r['obs'],
            'tipo' => $r['tipo'] ?? 'simples', 'ca' => (float) ($r['custo_adicional'] ?? 0), 'tb' => $r['tipo_baixa'] ?? 'kit_virtual'],
            $db->query('SELECT * FROM produtos ORDER BY id')->fetchAll());
        // Componentes de produtos compostos (indexados por codigo do pai)
        $comp = [];
        foreach ($db->query('SELECT * FROM produto_componentes ORDER BY id')->fetchAll() as $r)
            $comp[$r['produto_pai']][] = ['cod' => $r['produto_componente'], 'q' => (int) $r['quantidade']];
        foreach ($prod as &$p) $p['comp'] = $comp[$p['cod']] ?? [];
        unset($p);
        // Cores e anexos por lote (somente metadados; binarios via prod_arq autenticado)
        $coresPorProd = [];
        foreach ($db->query('SELECT * FROM produto_cores ORDER BY produto_id, ordem')->fetchAll() as $r) {
            // filNome: nome do filamento cadastrado correspondente (cor+nome_cor) p/ o calc() resolver o preco/kg da cor
            $stf = $db->prepare('SELECT nome FROM filamentos WHERE cor=? AND nome_cor=? LIMIT 1');
            $stf->execute([$r['cor'], $r['nome_cor']]); $fn = $stf->fetchColumn();
            $coresPorProd[(int) $r['produto_id']][] = ['cor' => $r['cor'], 'nome_cor' => $r['nome_cor'], 'gramas' => (float) $r['gramas'], 'filNome' => $fn !== false ? $fn : ''];
        }
        $arqPorProd = [];
        foreach ($db->query('SELECT * FROM produto_arquivos ORDER BY produto_id, id')->fetchAll() as $r)
            $arqPorProd[(int) $r['produto_id']][] = ['id' => (int) $r['id'], 'tipo' => $r['tipo'], 'nome_original' => $r['nome_original'], 'tamanho' => (int) $r['tamanho'], 'mime' => $r['mime']];
        foreach ($prod as &$p) {
            $p['cores'] = $coresPorProd[$p['id']] ?? [];
            $p['arquivos'] = array_values(array_filter($arqPorProd[$p['id']] ?? [], fn($a) => $a['tipo'] === 'modelo'));
            $imgProd = array_values(array_filter($arqPorProd[$p['id']] ?? [], fn($a) => $a['tipo'] === 'imagem'));
            $p['imagem'] = $imgProd[0] ?? null;
        }
        unset($p);
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = $scheme . '://' . $host;
        // Se estiver rodando em localhost, tenta detectar o IP da rede local para o QR Code funcionar no celular
        if (in_array($host, ['localhost','127.0.0.1','::1'], true)) {
            $ips = [];
            foreach (array_filter(explode(',', $_SERVER['SERVER_ADDR'] ?? '')) as $ip) {
                $ip = trim($ip);
                if ($ip && $ip !== '127.0.0.1' && $ip !== '::1') $ips[] = $ip;
            }
            if ($ips) $base = $scheme . '://' . $ips[0];
        }
        // Dados do usuário logado e suas permissões por módulo
        $nivelId = (int) ($_SESSION['nivel_id'] ?? 0);
        $usuario = ['id' => (int) ($_SESSION['usuario_id'] ?? 0), 'nivel_id' => $nivelId, 'nome' => ''];
        if ($nivelId > 0) {
            $ru = $db->prepare('SELECT nome FROM usuarios WHERE id=? LIMIT 1');
            $ru->execute([(int) ($_SESSION['usuario_id'] ?? 0)]);
            if ($ruu = $ru->fetch()) $usuario['nome'] = $ruu['nome'];
            $permissoes = [];
            $stp = $db->prepare('SELECT modulo, ver, criar, editar, excluir FROM permissoes WHERE nivel_id=?');
            $stp->execute([$nivelId]);
            foreach ($stp->fetchAll() as $rp) {
                $permissoes[$rp['modulo']] = ['ver' => (bool) $rp['ver'], 'criar' => (bool) $rp['criar'], 'editar' => (bool) $rp['editar'], 'excluir' => (bool) $rp['excluir']];
            }
        } else {
            $permissoes = [];
        }
        // Itens de consignado (modulo novo) para o Estoque montar as colunas Consignado/Vendido
        $consItens = [];
        try {
            foreach (CONSIGNADOS_DDL as $q) { try { $db->exec($q); } catch (PDOException $e) {} }
            foreach ($db->query('SELECT ci.produto_id, ci.qtd_entregue, ci.qtd_vendida, ci.qtd_devolvida, c.numero, c.status FROM consignado_itens ci JOIN consignados c ON c.id=ci.consignado_id WHERE ci.produto_id IS NOT NULL')->fetchAll() as $r)
                $consItens[] = ['pid' => (int) $r['produto_id'], 'q' => (int) $r['qtd_entregue'], 'v' => (int) $r['qtd_vendida'], 'd' => (int) ($r['qtd_devolvida'] ?? 0), 'numero' => $r['numero'], 'status' => $r['status']];
        } catch (PDOException $e) { $consItens = []; }

        out(['cfg' => ['ed' => (float) $c['energia_dia'], 'dd' => (float) $c['deprec_dia'], 'tx' => (float) $c['taxa_venda'], 'ma' => (float) $c['margem_alvo'], 'mm' => (float) $c['margem_min'], 'em' => (float) ($c['energia_mensal'] ?? 0)],
             'base' => $base,
             'usuario' => $usuario,
             'permissoes' => $permissoes,
             'consItens' => $consItens,
             'fil' => $fil, 'prod' => $prod, 'vendas' => $vendas, 'vok' => $vok, 'aj' => $aj, 'cli' => $cli, 'ex' => $ex, 'hev' => $hev, 'kpiVendas' => $kpi, 'fp' => $fp]);
    case 'cfg':
        requirePerm($db, 'configuracoes', 'editar');
        saveCfg($db, $in); out(['ok' => 1]);
    case 'fil': // salvar filamentos
        requirePerm($db, 'estoque', 'editar');
        $db->beginTransaction();
        saveFil($db, $in['fil'] ?? []);
        if (!empty($in['ren']) && count($in['ren']) == 2)
            $db->prepare('UPDATE produtos SET filamento=? WHERE filamento=?')->execute([s($in['ren'][1], 60), s($in['ren'][0], 60)]);
        $db->commit(); out(['ok' => 1]);
    case 'fp': fnFp($db, $in); break; // gerenciar formas de pagamento: salvar (criar/editar) e excluir
    case 'prod':
        $v = prodVals($in); $id = (int) ($in['id'] ?? 0);
        requirePerm($db, 'produtos', $id > 0 ? 'editar' : 'criar');
        $comp = is_array($in['comp'] ?? null) ? $in['comp'] : [];
        // Cores de filamento (opcional): ate 4; soma das gramas vira produtos.gramas
        $coresIn = $in['cores'] ?? null;
        $coresLim = [];
        if (is_array($coresIn)) {
            if (count($coresIn) > 4) out(['erro' => 'Máximo de 4 cores por produto.'], 422);
            foreach ($coresIn as $ci) {
                $hex = s($ci['cor'] ?? '', 7);
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) $hex = '#f57c00';
                $coresLim[] = ['cor' => strtolower($hex), 'nome_cor' => s($ci['nome_cor'] ?? '', 60), 'gramas' => n($ci['gramas'] ?? 0, 100000)];
            }
            $somaCores = 0.0; foreach ($coresLim as $cl) $somaCores += (float) $cl['gramas'];
            if ($somaCores > 0) $v['gramas'] = $somaCores;
        }
        $db->beginTransaction();
        if ($id > 0) {
            $st = $db->prepare('SELECT codigo, nome FROM produtos WHERE id=? FOR UPDATE'); $st->execute([$id]); $old = $st->fetch();
            $db->prepare('UPDATE produtos SET ' . COLS . ' WHERE id=?')->execute([...prodValsCols($v), $id]);
            if ($old && $old['codigo'] !== '' && $old['nome'] !== $v['nome']) // renomear vale para todos os lotes do mesmo codigo
                $db->prepare('UPDATE produtos SET nome=? WHERE codigo=? AND id<>?')->execute([$v['nome'], $old['codigo'], $id]);
            $db->prepare('DELETE FROM produto_componentes WHERE produto_pai=?')->execute([$old['codigo'] ?? '']);
            if ($v['tipo'] === 'composto') {
                $stc = $db->prepare('INSERT INTO produto_componentes (produto_pai, produto_componente, quantidade) VALUES (?,?,?)');
                foreach ($comp as $c) {
                    $cc = s($c['cod'] ?? '', 12); $cq = (int) n($c['q'] ?? 1, 1000000);
                    if ($cc && $cq > 0) $stc->execute([$old['codigo'], $cc, $cq]);
                }
            }
            if (is_array($coresIn)) { // substitui as cores do lote (somente quando o front envia o campo)
                $db->prepare('DELETE FROM produto_cores WHERE produto_id=?')->execute([$id]);
                $stcor = $db->prepare('INSERT INTO produto_cores (produto_id, ordem, cor, nome_cor, gramas) VALUES (?,?,?,?,?)');
                foreach ($coresLim as $k => $cl) $stcor->execute([$id, $k + 1, $cl['cor'], $cl['nome_cor'], $cl['gramas']]);
            }
            $db->commit(); out(['id' => $id, 'cod' => $old['codigo'] ?? '']);
        }
        $cod = s($in['cod'] ?? '', 12);
        $reusoCod = false;
        if ($cod !== '') { // novo lote de um produto ja cadastrado: mantem codigo e nome
            $st = $db->prepare('SELECT nome FROM produtos WHERE codigo=? LIMIT 1'); $st->execute([$cod]); $r0 = $st->fetch();
            if ($r0) { $v['nome'] = $r0['nome']; $reusoCod = true; } else $cod = '';
        }
        if ($cod === '') $cod = nextCode($db);
        $db->prepare('INSERT INTO produtos SET ' . COLS . ', codigo=?')->execute([...prodValsCols($v), $cod]);
        $nid = (int) $db->lastInsertId();
        if (is_array($coresIn)) {
            $stcor = $db->prepare('INSERT INTO produto_cores (produto_id, ordem, cor, nome_cor, gramas) VALUES (?,?,?,?,?)');
            foreach ($coresLim as $k => $cl) $stcor->execute([$nid, $k + 1, $cl['cor'], $cl['nome_cor'], $cl['gramas']]);
        }
        if ($v['tipo'] === 'composto') {
            if ($reusoCod) $db->prepare('DELETE FROM produto_componentes WHERE produto_pai=?')->execute([$cod]); // nao duplicar componentes do lote anterior
            $stc = $db->prepare('INSERT INTO produto_componentes (produto_pai, produto_componente, quantidade) VALUES (?,?,?)');
            foreach ($comp as $c) {
                $cc = s($c['cod'] ?? '', 12); $cq = (int) n($c['q'] ?? 1, 1000000);
                if ($cc && $cq > 0) $stc->execute([$cod, $cc, $cq]);
            }
        }
        $db->commit(); out(['id' => $nid, 'cod' => $cod]);
    case 'delprod': // excluir lote: motivo obrigatorio, fica registrado em "exclusoes"
        requirePerm($db, 'produtos', 'excluir');
        $id = (int) ($in['id'] ?? 0); $m = s($in['m'] ?? '', 255);
        if (strlen($m) < 3) out(['erro' => 'O motivo da exclusão é obrigatório.'], 422);
        $db->beginTransaction();
        $st = $db->prepare('SELECT codigo, nome, qtd, data_impressao FROM produtos WHERE id=? FOR UPDATE'); $st->execute([$id]); $row = $st->fetch();
        if (!$row) { $db->rollBack(); out(['erro' => 'Lote não encontrado. Recarregue a página.'], 404); }
        $st = $db->prepare('SELECT COALESCE(SUM(qtd),0) FROM venda_itens WHERE produto_id=?'); $st->execute([$id]); $nv = (int) $st->fetchColumn();
        $db->prepare('INSERT INTO exclusoes (produto_id, codigo, nome, qtd, data_impressao, vendas_qtd, motivo) VALUES (?,?,?,?,?,?,?)')->execute([$id, $row['codigo'], $row['nome'], $row['qtd'], $row['data_impressao'], $nv, $m]);
        // Anexos do lote: registra os caminhos para apagar os fisicos apos o commit
        $arqPaths = $db->prepare('SELECT caminho FROM produto_arquivos WHERE produto_id=?'); $arqPaths->execute([$id]); $arqPaths = $arqPaths->fetchAll(PDO::FETCH_COLUMN);
        $db->prepare('DELETE FROM produtos WHERE id=?')->execute([$id]);
        $db->commit();
        foreach ($arqPaths as $cp) { $fp = prodArqDir() . '/' . basename($cp); if (is_file($fp)) @unlink($fp); }
        out(['ok' => 1]);
    case 'prod_arq': // anexos de produto: upload / ver / remover (autenticado)
        $opx = $in['op'] ?? ($_GET['op'] ?? 'ver');
        $arqId = (int) ($in['id'] ?? ($_GET['id'] ?? 0));
        if ($opx === 'ver') {
            // Sem sessão de admin: servir imagem publicamente (página do cliente por token)
            if (empty($_SESSION['ok'] ?? false)) {
                prodArqServirPublico($db, $arqId, true);
            } else {
                prodArqServir($db, $arqId, true);
            }
        }
        if ($opx === 'download') prodArqServir($db, $arqId, false);
        if ($opx === 'remover') {
            requirePerm($db, 'produtos', 'editar');
            $st = $db->prepare('SELECT caminho FROM produto_arquivos WHERE id=?'); $st->execute([$arqId]); $cp = $st->fetchColumn();
            if ($cp === false) out(['erro' => 'Arquivo não encontrado.'], 404);
            $db->prepare('DELETE FROM produto_arquivos WHERE id=?')->execute([$arqId]);
            $fp = prodArqDir() . '/' . basename($cp); if (is_file($fp)) @unlink($fp);
            out(['ok' => 1]);
        }
        if ($opx === 'upload') {
            requirePerm($db, 'produtos', 'editar');
            $pid = (int) ($_POST['produto_id'] ?? 0);
            $tipo = ($_POST['tipo'] ?? 'modelo') === 'imagem' ? 'imagem' : 'modelo';
            $st = $db->prepare('SELECT id FROM produtos WHERE id=?'); $st->execute([$pid]);
            if (!$st->fetch()) out(['erro' => 'Produto não encontrado.'], 404);
            if (empty($_FILES['arq']) || !is_uploaded_file($_FILES['arq']['tmp_name'] ?? '')) out(['erro' => 'Nenhum arquivo recebido.'], 422);
            $f = $_FILES['arq'];
            if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) out(['erro' => 'Falha no envio do arquivo.'], 422);
            $ext = strtolower(pathinfo($f['name'] ?? '', PATHINFO_EXTENSION));
            $extOk = $tipo === 'imagem' ? ['jpg', 'jpeg', 'png', 'webp'] : ['3mf', 'stl'];
            if (!in_array($ext, $extOk, true)) out(['erro' => 'Extensão não permitida para ' . $tipo . '.'], 422);
            $lim = prodArqLimite($tipo);
            if ((int) $f['size'] > $lim) out(['erro' => 'Arquivo excede o limite de ' . round($lim / 1048576, 1) . 'MB.'], 422);
            $mime = prodArqValida($f['tmp_name'], $ext, $tipo);
            if ($mime === false) out(['erro' => 'Conteúdo do arquivo inválido para ' . $tipo . '.'], 422);
            // Imagem unica por lote: substituir apaga a anterior (registro + fisico)
            if ($tipo === 'imagem') {
                $stOld = $db->prepare("SELECT id, caminho FROM produto_arquivos WHERE produto_id=? AND tipo='imagem'"); $stOld->execute([$pid]); $oldArqs = $stOld->fetchAll();
                foreach ($oldArqs as $oa) { $db->prepare('DELETE FROM produto_arquivos WHERE id=?')->execute([$oa['id']]); $fp2 = prodArqDir() . '/' . basename($oa['caminho']); if (is_file($fp2)) @unlink($fp2); }
            }
            $novoNome = bin2hex(random_bytes(16)) . '.' . $ext;
            $dest = prodArqDir() . '/' . $novoNome;
            if (!move_uploaded_file($f['tmp_name'], $dest)) out(['erro' => 'Não foi possível salvar o arquivo no servidor.'], 500);
            $db->prepare('INSERT INTO produto_arquivos (produto_id, tipo, nome_original, caminho, mime, tamanho) VALUES (?,?,?,?,?,?)')
               ->execute([$pid, $tipo, s($f['name'] ?? '', 255), $novoNome, $mime, (int) $f['size']]);
            out(['ok' => 1, 'arq' => ['id' => (int) $db->lastInsertId(), 'tipo' => $tipo, 'nome_original' => s($f['name'] ?? '', 255), 'tamanho' => (int) $f['size'], 'mime' => $mime]]);
        }
        out(['erro' => 'Operação inválida.'], 422);
    case 'cliente': fnCliente($db, $in); break; // cadastro de cliente: so o nome e obrigatorio
    case 'cliente_del': fnClienteDel($db, $in); break; // as vendas antigas mantem o nome do cliente
    case 'venda': // registra venda/consignacao/pedido/brinde e da baixa no estoque (qtd - saidas)
        requirePerm($db, 'pedidos', !empty($in['id']) ? 'editar' : 'criar');
        error_log('VENDA DEBUG: id='.($in['id'] ?? 'nova').' t='.($in['t'] ?? '').' it='.json_encode($in['it'] ?? []));
        $t = ($in['t'] ?? '') === 'consignacao' ? 'consignacao' : (($in['t'] ?? '') === 'pedido' ? 'pedido' : (($in['t'] ?? '') === 'brinde' ? 'brinde' : 'venda'));
        $cid = (int) ($in['cid'] ?? 0); $cl = '';
        if ($cid > 0) { $st = $db->prepare('SELECT nome FROM clientes WHERE id=?'); $st->execute([$cid]); $cl = (string) ($st->fetchColumn() ?: ''); if ($cl === '') $cid = 0; }
        if ($cid <= 0) $cl = s($in['cl'] ?? '', 120);
        $dt = dataOk($in['dt'] ?? '');
        $de = $in['de'] ?? ''; // data/hora de entrega para pedidos
        $need = []; $price = []; $kitDeps = [];
        foreach (($in['it'] ?? []) as $it) {
            $pid = (int) ($it['pid'] ?? 0); $q = (int) n($it['q'] ?? 0, 1000000);
            if ($pid <= 0 || $q <= 0) continue;
            $st = $db->prepare('SELECT tipo, tipo_baixa, codigo, nome FROM produtos WHERE id=?'); $st->execute([$pid]); $pinfo = $st->fetch();
            if ($pinfo && $pinfo['tipo'] === 'composto' && $pinfo['tipo_baixa'] === 'kit_virtual') {
                $kitDeps[$pid] = ['q' => $q, 'p' => n($it['p'] ?? 0), 'nome' => $pinfo['nome'], 'cod' => $pinfo['codigo'], 'comps' => []];
                $sc = $db->prepare('SELECT produto_componente as cod, quantidade FROM produto_componentes WHERE produto_pai=?'); $sc->execute([$pinfo['codigo']]);
                foreach ($sc->fetchAll() as $r)
                    $kitDeps[$pid]['comps'][] = ['cod' => $r['cod'], 'qPerUnit' => (int) $r['quantidade'], 'totalQ' => (int) $r['quantidade'] * $q];
            } else {
                $need[$pid] = ($need[$pid] ?? 0) + $q; $price[] = [$pid, $q, n($it['p'] ?? 0)];
            }
        }
        if ($cl === '' || !$dt || (!$need && !$kitDeps)) out(['erro' => 'Informe cliente, data e ao menos um item.'], 422);
        // Para pedidos e brindes, nao exige forma de pagamento
        $fp = $t === 'venda' ? s($in['forma_pagamento'] ?? '', 60) : '';
        // Edicao de venda existente (apenas pedidos e brindes ativos)
        $isEdit = !empty($in['id']);
        if ($isEdit) {
            $vid = (int) $in['id'];
            $st = $db->prepare('SELECT tipo,status FROM vendas WHERE id=?'); $st->execute([$vid]); $cv = $st->fetch();
            if (!$cv) out(['erro' => 'Venda/pedido/brinde não encontrada.'], 404);
            if (!in_array($cv['tipo'], ['pedido','brinde']) || $cv['status'] !== 'ativa') out(['erro' => 'Somente pedidos ou brindes ativos podem ser editados.'], 409);
            $db->beginTransaction();
            // Reverter estoque_ajustes anterior (por venda_id e motivo, nao por data)
            $db->prepare('DELETE FROM estoque_ajustes WHERE produto_id IN (SELECT produto_id FROM venda_itens WHERE venda_id=?) AND motivo LIKE ?')->execute([$vid, ($cv['tipo']==='pedido'?'Pedido pendente:%':'Brinde:%')]);
            $db->prepare('DELETE FROM venda_itens WHERE venda_id=?')->execute([$vid]);
            $db->prepare('UPDATE vendas SET tipo=?,cliente_id=?,cliente=?,data_operacao=?,obs=?,forma_pagamento=?,data_entrega=? WHERE id=? AND tipo IN (\'pedido\',\'brinde\') AND status=\'ativa\'')
                ->execute([$t,$cid ?: null,$cl,$dt,s($in['obs'] ?? '',255),$fp,$t === 'pedido' ? $de : null,$vid]);
        } else {
            $db->beginTransaction();
            $vid = 0;
        }
        try {
            if ($cid <= 0) $cid = getCliId($db, $cl);
            $names = [];
            foreach ($need as $pid => $q) {
                // Para pedidos nao baixa estoque fisico, busca apenas o nome do produto
                $pinfo = $db->prepare('SELECT nome FROM produtos WHERE id=?'); $pinfo->execute([$pid]); $pn = $pinfo->fetchColumn();
                if (!$pn) { $db->rollBack(); out(['erro' => 'Produto não encontrado.'], 422); }
                $names[$pid] = $pn;
            }
            error_log('VENDA DEBUG: price='.json_encode($price).' need='.json_encode($need));
            if (!empty($in['id'])) {
                // UPDATE: apenas atualiza itens e estoque_ajustes (venda ja atualizada acima)
                $st = $db->prepare('INSERT INTO venda_itens (venda_id, produto_id, produto_nome, qtd, preco_unit) VALUES (?,?,?,?,?)');
                foreach ($price as [$pid, $q, $p]) {
                    try {
                        $st->execute([$vid, $pid, $names[$pid], $q, $p]);
                    } catch (PDOException $e) {
                        $db->rollBack();
                        out(['erro' => 'Erro ao inserir item: ' . $e->getMessage(), 'debug' => ['price' => $price, 'need' => $need]], 500);
                    }
                }
                // Registra no estoque_ajustes as colunas de pedido/brinde para rastreamento de baixa
                if ($t === 'pedido' || $t === 'brinde') {
                    foreach ($need as $pid => $q) {
                        if ($t === 'pedido') {
                            estoqueAjuste($db, $pid, 0, 'Pedido pendente: '.$cl, $dt, $q, 0);
                        } else {
                            estoqueAjuste($db, $pid, -$q, 'Brinde: '.$cl, $dt, 0, $q);
                        }
                    }
                }
                // Para brindes: dar baixa no estoque imediatamente (como venda)
                // Para pedidos: nao dar baixa agora (sao entregues depois)
                if ($t === 'venda' || $t === 'brinde') {
                    $total = 0.0; foreach ($price as [, $q, $p]) $total += (float) $q * (float) $p;
                    $db->prepare("INSERT INTO kpi_vendas_dia (data, valor_vendas, qtd_vendas) VALUES (?, ?, 1)
                        ON DUPLICATE KEY UPDATE valor_vendas = valor_vendas + ?, qtd_vendas = qtd_vendas + 1")
                        ->execute([$dt, $total, $total]);
                }
                $db->commit();
                error_log('VENDA DEBUG: UPDATE commit OK id='.$vid);
                out(['id' => $vid, 'debug' => ['price' => $price, 'need' => $need]]);
            } else {
                $db->prepare('INSERT INTO vendas (tipo, cliente_id, cliente, data_operacao, obs, forma_pagamento, data_entrega) VALUES (?,?,?,?,?,?,?)')->execute([$t, $cid ?: null, $cl, $dt, s($in['obs'] ?? '', 255), $fp, $t === 'pedido' ? $de : null]);
                $vid = (int) $db->lastInsertId();
                $st = $db->prepare('INSERT INTO venda_itens (venda_id, produto_id, produto_nome, qtd, preco_unit) VALUES (?,?,?,?,?)');
                foreach ($price as [$pid, $q, $p]) {
                    try {
                        $st->execute([$vid, $pid, $names[$pid], $q, $p]);
                    } catch (PDOException $e) {
                        $db->rollBack();
                        out(['erro' => 'Erro ao inserir item: ' . $e->getMessage()], 500);
                    }
                }
                // Registra no estoque_ajustes as colunas de pedido/brinde para rastreamento de baixa
                if ($t === 'pedido' || $t === 'brinde') {
                    foreach ($need as $pid => $q) {
                        if ($t === 'pedido') {
                            estoqueAjuste($db, $pid, 0, 'Pedido pendente: '.$cl, $dt, $q, 0);
                        } else {
                            estoqueAjuste($db, $pid, -$q, 'Brinde: '.$cl, $dt, 0, $q);
                        }
                    }
                }
                // Para brindes: dar baixa no estoque imediatamente (como venda)
                // Para pedidos: nao dar baixa agora (sao entregues depois)
                if ($t === 'venda' || $t === 'brinde') {
                    $total = 0.0; foreach ($price as [, $q, $p]) $total += (float) $q * (float) $p;
                    $db->prepare("INSERT INTO kpi_vendas_dia (data, valor_vendas, qtd_vendas) VALUES (?, ?, 1)
                        ON DUPLICATE KEY UPDATE valor_vendas = valor_vendas + ?, qtd_vendas = qtd_vendas + 1")
                        ->execute([$dt, $total, $total]);
                }
                $db->commit();
                error_log('VENDA DEBUG: INSERT commit OK id='.$vid);
                out(['id' => $vid]);
            }
        } catch (PDOException $e) {
            $db->rollBack();
            error_log('VENDA DEBUG: ERROR '.$e->getMessage());
            out(['erro' => 'Erro ao gravar venda: ' . $e->getMessage()], 500);
        }
    case 'ajuste': fnAjuste($db, $in); break; // ajuste de estoque de um lote: data, quantidade (+/-) e motivo obrigatorios
    case 'montar': // montagem de produto composto: baixa componentes, adiciona estoque do composto
        requirePerm($db, 'producao', 'criar');
        $pid = (int) ($in['pid'] ?? 0); $q = (int) n($in['q'] ?? 0, 1000000);
        $dt = dataOk($in['dt'] ?? ''); $m = s($in['m'] ?? '', 255);
        if ($pid <= 0 || $q <= 0 || !$dt) out(['erro' => 'Informe produto, quantidade e data.'], 422);
        motivoObrigatorio($m, 'da montagem');
        $db->beginTransaction();
        $st = $db->prepare('SELECT tipo, codigo, nome, custo_adicional FROM produtos WHERE id=? FOR UPDATE'); $st->execute([$pid]); $cp = $st->fetch();
        if (!$cp) { $db->rollBack(); out(['erro' => 'Produto não encontrado.'], 404); }
        if ($cp['tipo'] !== 'composto') { $db->rollBack(); out(['erro' => 'Somente produtos compostos podem ser montados.'], 409); }
        // Busca componentes definidos para este produto composto
        $defComp = [];
        $sc = $db->prepare('SELECT produto_componente as cod, quantidade FROM produto_componentes WHERE produto_pai=?'); $sc->execute([$cp['codigo']]);
        foreach ($sc->fetchAll() as $r)
            $defComp[$r['cod']] = (int) $r['quantidade'];
        if (!$defComp) { $db->rollBack(); out(['erro' => 'Este produto composto não tem componentes definidos.'], 409); }
        // Insere montagem primeiro para obter o id
        $db->prepare('INSERT INTO montagens (produto_pai, quantidade, data_montagem, motivo, custo_unitario) VALUES (?,?,?,?,0)')
            ->execute([$cp['codigo'], $q, $dt, $m]);
        $mid = (int) $db->lastInsertId();
        // Para cada componente, buscar lotes com estoque disponível (FIFO)
        $stm = $db->prepare('INSERT INTO montagem_itens (montagem_id, produto_codigo, quantidade, lote_id) VALUES (?,?,?,?)');
        $custoTotal = 0;
        foreach ($defComp as $ccod => $needPerUnit) {
            $need = $needPerUnit * $q;
            $remaining = $need;
            // Buscar lotes ordenados por data (mais antigo primeiro)
            $sl = $db->prepare("SELECT id, qtd FROM produtos WHERE codigo=? ORDER BY data_impressao ASC, id ASC"); $sl->execute([$ccod]);
            foreach ($sl->fetchAll() as $r) {
                $lid = (int) $r['id']; $lq = (int) $r['qtd'];
                $info = loteInfo($db, $lid);
                $avail = max(0, $info['disp']);
                if ($avail <= 0) continue;
                $take = min($remaining, $avail);
                if ($take <= 0) continue;
                estoqueAjuste($db, $lid, -$take, 'Montagem: '.$m, $dt);
                $stm->execute([$mid, $ccod, $take, $lid]);
                $custoTotal += loteCustoUnitario($db, $lid) * $take;
                $remaining -= $take;
                if ($remaining <= 0) break;
            }
            if ($remaining > 0) { $db->rollBack(); out(['erro' => 'Estoque insuficiente do componente "'.$ccod.'" (faltam '.$remaining.' un).'], 409); }
        }
        // Adiciona estoque do composto (ajuste positivo)
        $stc->execute([$pid, $dt, $q, 'Montagem: '.$m]);
        // Calcula custo unitario do composto: soma dos custos dos componentes + custo_adicional, dividido pela qtd montada
        $custoAdicional = (float) ($cp['custo_adicional'] ?? 0);
        $custoUnitario = $q > 0 ? ($custoTotal + $custoAdicional) / $q : 0;
        $db->prepare('UPDATE montagens SET custo_unitario=? WHERE id=?')
            ->execute([round($custoUnitario, 2), $mid]);
        $db->commit(); out(['ok' => 1, 'montagem_id' => $mid, 'custo_unitario' => $custoUnitario]);
    case 'venda_op': // converter consignacao em venda | devolver consignacao | excluir | converter_parcial | devolver_parcial | venda_excluir
        $id = (int) ($in['id'] ?? 0); $op = $in['op'] ?? '';
        $_opmap = ['converter'=>'editar','converter_parcial'=>'criar','devolver'=>'editar','devolver_parcial'=>'editar','excluir'=>'excluir','venda_excluir'=>'excluir'];
        requirePerm($db, 'pedidos', $_opmap[$op] ?? 'editar');
        if ($op === 'venda_excluir') {
            $m = s($in['m'] ?? '', 255);
            if (strlen($m) < 3) out(['erro' => 'O motivo da exclusão é obrigatório.'], 422);
            $st = $db->prepare('SELECT tipo,cliente,data_operacao FROM vendas WHERE id=?'); $st->execute([$id]); $cv = $st->fetch();
            if (!$cv) { out(['erro' => 'Venda não encontrada.'], 404); }
            $itens = [];
            $st = $db->prepare('SELECT produto_id,produto_nome,qtd,preco_unit FROM venda_itens WHERE venda_id=?');
            $st->execute([$id]);
            foreach ($st->fetchAll() as $r) {
                $itens[] = ['pid' => $r['produto_id'] === null ? null : (int) $r['produto_id'], 'n' => $r['produto_nome'], 'q' => (int) $r['qtd'], 'p' => (float) $r['preco_unit']];
            }
            $db->beginTransaction();
            $db->prepare('INSERT INTO historico_exclusoes_vendas (venda_id,tipo,cliente,data_operacao,itens_json,motivo) VALUES (?,?,?,?,?,?)')
                ->execute([$id, $cv['tipo'], $cv['cliente'], $cv['data_operacao'], json_encode($itens, JSON_UNESCAPED_UNICODE), $m]);
            $totalExcluido = 0.0; foreach ($itens as $it) $totalExcluido += (float) $it['q'] * (float) $it['p'];
            ajusteKpiVendaDia($db, $cv['data_operacao'], -$totalExcluido, -count($itens));
            $db->prepare('DELETE FROM vendas WHERE id=?')->execute([$id]);
            $db->commit();
            out(['ok' => 1]);
        }
        if (in_array($op, ['converter','converter_parcial','devolver','devolver_parcial'])) {
            $st = $db->prepare('SELECT tipo,status FROM vendas WHERE id=?'); $st->execute([$id]);
            $cur = $st->fetch();
            if (!$cur) out(['erro' => 'Venda/consignação/pedido/brinde não encontrada.'], 404);
            $tiposConvert = ['consignacao','pedido'];
            $tiposDevolver = ['consignacao','pedido','brinde'];
            $tiposPermitidos = in_array($op, ['devolver','devolver_parcial']) ? $tiposDevolver : $tiposConvert;
            if (!in_array($cur['tipo'], $tiposPermitidos) || $cur['status'] !== 'ativa') out(['erro' => 'Operação só permite consignações, pedidos ou brindes ativos.'], 409);
        }
        if ($op === 'excluir') {
            $db->prepare('DELETE FROM vendas WHERE id=?')->execute([$id]);
        }
        elseif ($op === 'converter') {
            $st = $db->prepare('SELECT tipo FROM vendas WHERE id=?'); $st->execute([$id]); $ct = $st->fetchColumn();
            if ($ct === 'pedido') {
                // Pedido convertido vira venda e fica como Finalizado
                $db->prepare("UPDATE vendas SET tipo='venda', status='finalizado' WHERE id=? AND tipo IN ('consignacao','pedido') AND status='ativa'")->execute([$id]);
            } else {
                $db->prepare("UPDATE vendas SET tipo='venda' WHERE id=? AND tipo IN ('consignacao','pedido') AND status='ativa'")->execute([$id]);
            }
        }
        elseif ($op === 'devolver') {
            $st = $db->prepare('SELECT data_operacao FROM vendas WHERE id=?'); $st->execute([$id]); $dv = $st->fetch();
            $totalDev = 0.0; $qtdDev = 0;
            $st = $db->prepare('SELECT qtd,preco_unit FROM venda_itens WHERE venda_id=?');
            $st->execute([$id]);
            foreach ($st->fetchAll() as $r) { $totalDev += (float) $r['qtd'] * (float) $r['preco_unit']; $qtdDev += (int) $r['qtd']; }
            ajusteKpiVendaDia($db, $dv['data_operacao'], -$totalDev, -$qtdDev);
            $db->prepare("UPDATE vendas SET status='devolvida' WHERE id=? AND tipo IN ('consignacao','pedido') AND status='ativa'")->execute([$id]);
        }
        elseif ($op === 'converter_parcial') {
            $itens = $in['itens'] ?? [];
            if (!is_array($itens) || !$itens) out(['erro' => 'Informe ao menos um item para converter.'], 422);
            $db->beginTransaction();
            $st = $db->prepare('SELECT tipo FROM vendas WHERE id=?'); $st->execute([$id]); $origTipo = $st->fetchColumn();
            $curItensMap = [];
            $st = $db->prepare('SELECT id,produto_id,qtd FROM venda_itens WHERE venda_id=?');
            $st->execute([$id]);
            foreach ($st->fetchAll() as $r) {
                $curItensMap[(int)$r['id']] = ['pid' => (int)$r['produto_id'], 'q' => (int)$r['qtd']];
            }
            $newVenda = null;
            foreach ($itens as $ii) {
                $iiid = (int) ($ii['id'] ?? 0); $iiq = (int) n($ii['q'] ?? 0, 1000000);
                if (!$iiid || !$iiq || !isset($curItensMap[$iiid])) continue;
                if ($iiq > $curItensMap[$iiid]['q']) { $db->rollBack(); out(['erro' => 'Quantidade excede o disponível na consignação para o item #'.$iiid.'.'], 409); }
                if (!$newVenda) {
                    $st = $db->prepare('SELECT cliente_id,cliente,data_operacao,obs FROM vendas WHERE id=?'); $st->execute([$id]); $cv = $st->fetch();
                    $db->prepare('INSERT INTO vendas (tipo,status,cliente_id,cliente,data_operacao,obs,forma_pagamento) VALUES (\'venda\',\'ativa\',?,?,?,?,?)')
                        ->execute([$cv['cliente_id'], $cv['cliente'], $cv['data_operacao'], $cv['obs'], $in['forma_pagamento'] ?? '']);
                    $newVenda = (int) $db->lastInsertId();
                }
                $si = $db->prepare('INSERT INTO venda_itens (venda_id,produto_id,produto_nome,qtd,preco_unit) SELECT ?,produto_id,produto_nome,?,preco_unit FROM venda_itens WHERE id='.$iiid);
                $si->execute([$newVenda, $iiq]);
                if ($iiq >= $curItensMap[$iiid]['q']) {
                    $db->prepare('DELETE FROM venda_itens WHERE id='.$iiid)->execute();
                } else {
                    $db->prepare('UPDATE venda_itens SET qtd=qtd-? WHERE id='.$iiid)->execute([$iiq]);
                }
            }
            if (!$newVenda) { $db->rollBack(); out(['erro' => 'Nenhum item válido para conversão.'], 422); }
            $st = $db->prepare('SELECT COUNT(*) FROM venda_itens WHERE venda_id='.$id); $st->execute();
            if ((int) $st->fetchColumn() === 0) {
                $statusFinal = ($origTipo === 'pedido') ? 'finalizado' : 'devolvida';
                $db->prepare("UPDATE vendas SET status=? WHERE id=?")->execute([$statusFinal, $id]);
            }
            $db->commit();
        }
        elseif ($op === 'devolver_parcial') {
            $itens = $in['itens'] ?? [];
            if (!is_array($itens) || !$itens) out(['erro' => 'Informe ao menos um item para devolver.'], 422);
            $db->beginTransaction();
            $st = $db->prepare('SELECT data_operacao FROM vendas WHERE id=?'); $st->execute([$id]); $dv = $st->fetch();
            $curItensMap = [];
            foreach ($db->query('SELECT id,qtd FROM venda_itens WHERE venda_id='.$id) as $r) {
                $curItensMap[(int)$r['id']] = (int)$r['qtd'];
            }
            $totalDevolvido = 0; $totalDevolvidoValor = 0.0; $qtdDevolvida = 0;
            foreach ($itens as $ii) {
                $iiid = (int) ($ii['id'] ?? 0); $iiq = (int) n($ii['q'] ?? 0, 1000000);
                if (!$iiid || !$iiq || !isset($curItensMap[$iiid])) continue;
                if ($iiq > $curItensMap[$iiid]) { $db->rollBack(); out(['erro' => 'Quantidade excede o disponível na consignação para o item #'.$iiid.'.'], 409); }
                $spr = $db->prepare('SELECT preco_unit FROM venda_itens WHERE id=?'); $spr->execute([$iiid]); $rpr = $spr->fetch();
                $totalDevolvidoValor += (float) ($rpr['preco_unit'] ?? 0) * (float) $iiq;
                $qtdDevolvida += (int) $iiq;
                if ($iiq >= $curItensMap[$iiid]) {
                    $db->prepare('DELETE FROM venda_itens WHERE id=?')->execute([$iiid]);
                } else {
                    $db->prepare('UPDATE venda_itens SET qtd=qtd-? WHERE id=?')->execute([$iiq, $iiid]);
                }
                $totalDevolvido++;
            }
            if ($totalDevolvido === 0) { $db->rollBack(); out(['erro' => 'Nenhum item válido para devolução.'], 422); }
            ajusteKpiVendaDia($db, $dv['data_operacao'], -$totalDevolvidoValor, -$qtdDevolvida);
            $st = $db->prepare('SELECT COUNT(*) FROM venda_itens WHERE venda_id=?'); $st->execute([$id]);
            if ((int) $st->fetchColumn() === 0) {
                $db->prepare("UPDATE vendas SET status='devolvida' WHERE id=?")->execute([$id]);
            }
            $db->commit();
        }
        else out(['erro' => 'Operação desconhecida'], 400);
        out(['ok' => 1]);
    case 'import': // substitui tudo pelo conteudo de um backup
        requirePerm($db, 'configuracoes', 'editar');
        foreach (VENDAS_DDL as $q) $db->exec($q); ensureSchema($db); // criar tabelas fora da transacao (DDL encerra transacoes no MySQL)
        $db->beginTransaction();
        if (isset($in['cfg'])) saveCfg($db, $in['cfg']);
        saveFil($db, $in['fil'] ?? []);
        $cmap = [];
        if (isset($in['cli']) && is_array($in['cli'])) {
            $db->exec('DELETE FROM clientes');
            foreach ($in['cli'] as $c) { $nm = s($c['n'] ?? '', 120); if ($nm !== '') $cmap[(int) ($c['id'] ?? 0)] = getCliId($db, $nm, $c); }
        }
        $db->exec('DELETE FROM produtos');
        $st = $db->prepare('INSERT INTO produtos SET ' . COLS . ', codigo=?');
        $map = [];
        foreach (($in['prod'] ?? []) as $p) {
            if (!isset($in['cli']) && !empty($p['cl'])) getCliId($db, $p['cl']); // backup antigo: cliente vira cadastro
            $cod = s($p['cod'] ?? '', 12); if ($cod === '') $cod = nextCode($db);
            $st->execute([...prodValsCols(prodVals($p)), $cod]); $map[(int) ($p['id'] ?? 0)] = (int) $db->lastInsertId();
        }
        if (isset($in['aj']) && is_array($in['aj'])) {
            foreach ($in['aj'] as $a) { $pid = $map[(int) ($a['pid'] ?? 0)] ?? 0; $dt = dataOk($a['dt'] ?? ''); $q = (int) ($a['q'] ?? 0);
                if ($pid && $dt && $q) estoqueAjuste($db, $pid, $q, s($a['m'] ?? '', 255), $dt); }
        }
        if (isset($in['vendas']) && is_array($in['vendas'])) { // backup com vendas: substitui as vendas e religa aos novos ids
            $db->exec('DELETE FROM vendas');
            $sv = $db->prepare('INSERT INTO vendas (tipo, status, cliente_id, cliente, data_operacao, obs, forma_pagamento) VALUES (?,?,?,?,?,?)');
            $si = $db->prepare('INSERT INTO venda_itens (venda_id, produto_id, produto_nome, qtd, preco_unit) VALUES (?,?,?,?,?)');
            foreach ($in['vendas'] as $v) {
                $dt = dataOk($v['dt'] ?? ''); if (!$dt) continue;
                $sv->execute([in_array($v['t'] ?? '', ['venda','consignacao','pedido','brinde']) ? $v['t'] : 'venda', ($v['st'] ?? '') === 'devolvida' ? 'devolvida' : 'ativa', $cmap[(int) ($v['cid'] ?? 0)] ?? getCliId($db, $v['cl'] ?? ''), s($v['cl'] ?? '', 120), $dt, s($v['obs'] ?? '', 255), $v['fp'] ?? '']);
                $vid = (int) $db->lastInsertId();
                foreach (($v['it'] ?? []) as $it) $si->execute([$vid, $map[(int) ($it['pid'] ?? 0)] ?? null, s($it['n'] ?? '', 150), (int) n($it['q'] ?? 1, 1000000), n($it['p'] ?? 0)]);
            }
        }
        $db->commit();
        authLimpaTentativas($db, $rid ?? '');
        out(['ok' => 1]);
    // ===== Usuarios, níveis de acesso, permissoes, redefinicao de senha e log =====
    case 'usuarios': // CRUD e listagem de usuarios (RBAC)
        $op = $in['op'] ?? 'listar';
        if ($op === 'recuperar') { // solicitacao de redefinicao de senha: acessivel sem sessao
            $usu = s($in['usuario'] ?? '', 120);
            $st = $db->prepare('SELECT id FROM usuarios WHERE usuario=? OR email=? LIMIT 1'); $st->execute([$usu, $usu]); $r = $st->fetch();
            if ($r) registrarLog($db, (int) $r['id'], 'senha_solicitar', 'Solicitou redefinicao de senha');
            else registrarLog($db, null, 'senha_solicitar', 'Solicitou redefinicao de senha (usuario nao encontrado)');
            out(['ok' => 1]);
        }
        requirePerm($db, 'usuarios', 'ver');
        if ($op === 'listar') {
            $q = s($in['q'] ?? '', 120);
            $nivel = (int) ($in['nivel_id'] ?? 0);
            $ativo = $in['ativo'] ?? '';
            $pagina = max(1, (int) ($in['pagina'] ?? 1));
            $limite = max(1, min((int) ($in['limite'] ?? 20), 100));
            $offset = ($pagina - 1) * $limite;
            $where = []; $params = [];
            if ($q !== '') { $where[] = '(u.nome LIKE ? OR u.usuario LIKE ? OR u.email LIKE ?)'; $like = '%' . $q . '%'; $params[] = $like; $params[] = $like; $params[] = $like; }
            if ($nivel > 0) { $where[] = 'u.nivel_id=?'; $params[] = $nivel; }
            if ($ativo !== '') { $where[] = 'u.ativo=?'; $params[] = (int) $ativo; }
            $sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            $st = $db->prepare('SELECT COUNT(*) FROM usuarios u ' . $sqlWhere);
            $st->execute($params); $total = (int) $st->fetchColumn();
            $st = $db->prepare('SELECT u.id, u.nome, u.email, u.usuario, u.nivel_id, u.ativo, u.ultimo_acesso, u.criado_em, n.nome AS nivel_nome FROM usuarios u LEFT JOIN niveis_acesso n ON n.id=u.nivel_id ' . $sqlWhere . ' ORDER BY u.id DESC LIMIT ? OFFSET ?');
            $st->execute(array_merge($params, [(int) $limite, (int) $offset]));
            $data = [];
            foreach ($st->fetchAll() as $r) {
                $data[] = ['id' => (int) $r['id'], 'nome' => $r['nome'], 'email' => $r['email'], 'usuario' => $r['usuario'], 'nivel_id' => (int) $r['nivel_id'], 'nivel_nome' => $r['nivel_nome'] ?? '', 'ativo' => (int) $r['ativo'], 'ultimo_acesso' => $r['ultimo_acesso'] ? substr((string) $r['ultimo_acesso'], 0, 16) : '', 'criado_em' => substr((string) $r['criado_em'], 0, 16)];
            }
            $ativos = (int) $db->query("SELECT COUNT(*) FROM usuarios WHERE ativo=1")->fetchColumn();
            $inativos = (int) $db->query("SELECT COUNT(*) FROM usuarios WHERE ativo=0")->fetchColumn();
            out(['ok' => 1, 'data' => $data, 'total' => $total, 'pagina' => $pagina, 'limite' => $limite, 'ativos' => $ativos, 'inativos' => $inativos]);
        }
        if ($op === 'obter') {
            $id = (int) ($in['id'] ?? 0);
            $st = $db->prepare('SELECT id, nome, email, usuario, nivel_id, ativo FROM usuarios WHERE id=?'); $st->execute([$id]); $r = $st->fetch();
            if (!$r) out(['erro' => 'Usuário não encontrado.'], 404);
            out(['ok' => 1, 'usuario' => ['id' => (int) $r['id'], 'nome' => $r['nome'], 'email' => $r['email'], 'usuario' => $r['usuario'], 'nivel_id' => (int) $r['nivel_id'], 'ativo' => (int) $r['ativo']]]);
        }
        if ($op === 'criar') {
            requirePerm($db, 'usuarios', 'criar');
            $nm = s($in['nome'] ?? '', 120); $em = s($in['email'] ?? '', 150); $us = s($in['usuario'] ?? '', 60);
            $senha = (string) ($in['senha'] ?? ''); $conf = (string) ($in['confirma_senha'] ?? '');
            $nivel = (int) ($in['nivel_id'] ?? 0); $ativo = (int) ($in['ativo'] ?? 1);
            if ($nm === '') out(['erro' => 'Informe o nome.'], 422);
            if (!filter_var($em, FILTER_VALIDATE_EMAIL)) out(['erro' => 'E-mail inválido.'], 422);
            if ($us === '') out(['erro' => 'Informe o nome de usuário.'], 422);
            if ($senha === '' || $senha !== $conf) out(['erro' => 'Senha e confirmação não coincidem.'], 422);
            if (strlen($senha) < 6) out(['erro' => 'A senha deve ter pelo menos 6 caracteres.'], 422);
            $st = $db->prepare('SELECT id FROM usuarios WHERE usuario=? OR email=?'); $st->execute([$us, $em]);
            if ($st->fetch()) out(['erro' => 'Já existe um usuário com este nome de usuário ou e-mail.'], 409);
            $st = $db->prepare('SELECT id FROM niveis_acesso WHERE id=?'); $st->execute([$nivel]);
            if (!$st->fetch()) out(['erro' => 'Nível de acesso inválido.'], 422);
            $hash = password_hash($senha, PASSWORD_DEFAULT);
            $db->prepare('INSERT INTO usuarios (nome, email, usuario, senha_hash, nivel_id, ativo) VALUES (?,?,?,?,?,?)')->execute([$nm, $em, $us, $hash, $nivel, $ativo]);
            registrarLog($db, $_SESSION['usuario_id'] ?? null, 'usuario_criar', 'Criou usuário ' . $us);
            authLimpaTentativas($db, $rid ?? '');
            out(['ok' => 1, 'id' => (int) $db->lastInsertId()]);
        }
        if ($op === 'editar') {
            requirePerm($db, 'usuarios', 'editar');
            $id = (int) ($in['id'] ?? 0);
            $meuId = (int) ($_SESSION['usuario_id'] ?? 0);
            if ($id === $meuId) out(['erro' => 'Não é permitido editar o próprio usuário por esta ação.'], 403);
            $st = $db->prepare('SELECT id, nome, email, usuario, nivel_id, ativo FROM usuarios WHERE id=?'); $st->execute([$id]); $r = $st->fetch();
            if (!$r) out(['erro' => 'Usuário não encontrado.'], 404);
            $novoAtivo = (int) ($in['ativo'] ?? $r['ativo']);
            if ($novoAtivo === 0 && (int) $r['nivel_id'] === 1) {
                $nadm = (int) $db->query("SELECT COUNT(*) FROM usuarios WHERE nivel_id=1 AND ativo=1")->fetchColumn();
                if ($nadm <= 1) out(['erro' => 'Não é possível desativar o único administrador ativo.'], 409);
            }
            $nm = s($in['nome'] ?? $r['nome'], 120); $em = s($in['email'] ?? $r['email'], 150); $us = s($in['usuario'] ?? $r['usuario'], 60);
            $nivel = (int) ($in['nivel_id'] ?? $r['nivel_id']);
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) out(['erro' => 'E-mail inválido.'], 422);
            if ($us === '') out(['erro' => 'Informe o nome de usuário.'], 422);
            $st = $db->prepare('SELECT id FROM usuarios WHERE (usuario=? OR email=?) AND id<>?'); $st->execute([$us, $em, $id]);
            if ($st->fetch()) out(['erro' => 'Já existe um usuário com este nome de usuário ou e-mail.'], 409);
            $st = $db->prepare('SELECT id FROM niveis_acesso WHERE id=?'); $st->execute([$nivel]);
            if (!$st->fetch()) out(['erro' => 'Nível de acesso inválido.'], 422);
            $db->prepare('UPDATE usuarios SET nome=?, email=?, usuario=?, nivel_id=?, ativo=?, atualizado_em=CURRENT_TIMESTAMP WHERE id=?')->execute([$nm, $em, $us, $nivel, $novoAtivo, $id]);
            registrarLog($db, $meuId, 'usuario_editar', 'Editou usuário id ' . $id);
            authLimpaTentativas($db, $rid ?? '');
            out(['ok' => 1, 'id' => $id]);
        }
        if ($op === 'bloquear' || $op === 'desbloquear') {
            requirePerm($db, 'usuarios', 'editar');
            $id = (int) ($in['id'] ?? 0);
            $meuId = (int) ($_SESSION['usuario_id'] ?? 0);
            if ($id === $meuId) out(['erro' => 'Não é permitido bloquear o próprio usuário.'], 403);
            $ativo = ($op === 'desbloquear') ? 1 : 0;
            if ($ativo === 0) {
                $st = $db->prepare('SELECT nivel_id FROM usuarios WHERE id=?'); $st->execute([$id]); $r = $st->fetch();
                if (!$r) out(['erro' => 'Usuário não encontrado.'], 404);
                if ((int) $r['nivel_id'] === 1) {
                    $nadm = (int) $db->query("SELECT COUNT(*) FROM usuarios WHERE nivel_id=1 AND ativo=1")->fetchColumn();
                    if ($nadm <= 1) out(['erro' => 'Não é possível bloquear o único administrador ativo.'], 409);
                }
            }
            $db->prepare('UPDATE usuarios SET ativo=?, atualizado_em=CURRENT_TIMESTAMP WHERE id=?')->execute([$ativo, $id]);
            registrarLog($db, $meuId, $op === 'desbloquear' ? 'usuario_desbloquear' : 'usuario_bloquear', ($ativo ? 'Desbloqueou' : 'Bloqueou') . ' usuário id ' . $id);
            authLimpaTentativas($db, $rid ?? '');
            out(['ok' => 1]);
        }
        if ($op === 'excluir') {
            requirePerm($db, 'usuarios', 'excluir');
            $id = (int) ($in['id'] ?? 0);
            $meuId = (int) ($_SESSION['usuario_id'] ?? 0);
            if ($id === $meuId) out(['erro' => 'Não é permitido excluir o próprio usuário.'], 403);
            $st = $db->prepare('SELECT nivel_id, ativo FROM usuarios WHERE id=?'); $st->execute([$id]); $r = $st->fetch();
            if (!$r) out(['erro' => 'Usuário não encontrado.'], 404);
            if ((int) $r['nivel_id'] === 1 && (int) $r['ativo'] === 1) {
                $nadm = (int) $db->query("SELECT COUNT(*) FROM usuarios WHERE nivel_id=1 AND ativo=1")->fetchColumn();
                if ($nadm <= 1) out(['erro' => 'Não é possível excluir o único administrador ativo.'], 409);
            }
            $db->prepare('DELETE FROM usuarios WHERE id=?')->execute([$id]);
            registrarLog($db, $meuId, 'usuario_excluir', 'Excluiu usuário id ' . $id);
            authLimpaTentativas($db, $rid ?? '');
            out(['ok' => 1]);
        }
        out(['erro' => 'Operação desconhecida.'], 400);
    case 'niveis-acesso': // CRUD de níveis de acesso
        requirePerm($db, 'usuarios', 'ver');
        $op = $in['op'] ?? 'listar';
        if ($op === 'listar') {
            $data = [];
            foreach ($db->query('SELECT * FROM niveis_acesso ORDER BY tipo_sistema DESC, id') as $r) {
                $data[] = ['id' => (int) $r['id'], 'nome' => $r['nome'], 'descricao' => $r['descricao'], 'tipo_sistema' => $r['tipo_sistema'], 'criado_em' => substr((string) $r['criado_em'], 0, 16)];
            }
            out(['ok' => 1, 'data' => $data]);
        }
        if ($op === 'criar') {
            requirePerm($db, 'usuarios', 'criar');
            $nm = s($in['nome'] ?? '', 60); $ds = s($in['descricao'] ?? '', 255);
            if ($nm === '') out(['erro' => 'Informe o nome do nível.'], 422);
            $st = $db->prepare('SELECT id FROM niveis_acesso WHERE nome=?'); $st->execute([$nm]);
            if ($st->fetch()) out(['erro' => 'Já existe um nível com este nome.'], 409);
            $db->prepare('INSERT INTO niveis_acesso (nome, descricao, tipo_sistema) VALUES (?,?,?)')->execute([$nm, $ds, 'personalizado']);
            registrarLog($db, $_SESSION['usuario_id'] ?? null, 'nivel_criar', 'Criou nível ' . $nm);
            out(['ok' => 1, 'id' => (int) $db->lastInsertId()]);
        }
        if ($op === 'editar') {
            requirePerm($db, 'usuarios', 'editar');
            $id = (int) ($in['id'] ?? 0);
            $nm = s($in['nome'] ?? '', 60); $ds = s($in['descricao'] ?? '', 255);
            if ($nm === '') out(['erro' => 'Informe o nome do nível.'], 422);
            $st = $db->prepare('SELECT id FROM niveis_acesso WHERE id=?'); $st->execute([$id]);
            if (!$st->fetch()) out(['erro' => 'Nível não encontrado.'], 404);
            $st = $db->prepare('SELECT id FROM niveis_acesso WHERE nome=? AND id<>?'); $st->execute([$nm, $id]);
            if ($st->fetch()) out(['erro' => 'Já existe um nível com este nome.'], 409);
            $db->prepare('UPDATE niveis_acesso SET nome=?, descricao=?, atualizado_em=CURRENT_TIMESTAMP WHERE id=?')->execute([$nm, $ds, $id]);
            registrarLog($db, $_SESSION['usuario_id'] ?? null, 'nivel_editar', 'Editou nível id ' . $id);
            out(['ok' => 1]);
        }
        if ($op === 'excluir') {
            requirePerm($db, 'usuarios', 'excluir');
            $id = (int) ($in['id'] ?? 0);
            $st = $db->prepare('SELECT tipo_sistema FROM niveis_acesso WHERE id=?'); $st->execute([$id]); $r = $st->fetch();
            if (!$r) out(['erro' => 'Nível não encontrado.'], 404);
            if ($r['tipo_sistema'] === 'sistema') out(['erro' => 'Não é possível excluir um nível do sistema.'], 403);
            $nu = (int) $db->query('SELECT COUNT(*) FROM usuarios WHERE nivel_id=' . $id)->fetchColumn();
            if ($nu > 0) out(['erro' => 'Não é possível excluir um nível que possui usuários vinculados.'], 409);
            $db->prepare('DELETE FROM niveis_acesso WHERE id=?')->execute([$id]);
            registrarLog($db, $_SESSION['usuario_id'] ?? null, 'nivel_excluir', 'Excluiu nível id ' . $id);
            out(['ok' => 1]);
        }
        out(['erro' => 'Operação desconhecida.'], 400);
    case 'permissoes': // matriz de permissoes por nivel de acesso
        requirePerm($db, 'usuarios', 'editar');
        $op = $in['op'] ?? 'salvar';
        $nivel = (int) ($in['nivel_id'] ?? 0);
        if ($nivel <= 0) out(['erro' => 'Informe o nível de acesso.'], 422);
        $st = $db->prepare('SELECT id FROM niveis_acesso WHERE id=?'); $st->execute([$nivel]);
        if (!$st->fetch()) out(['erro' => 'Nível de acesso inválido.'], 422);
        if ($op === 'listar') {
            $data = [];
            $st = $db->prepare('SELECT modulo, ver, criar, editar, excluir FROM permissoes WHERE nivel_id=? ORDER BY modulo');
            $st->execute([$nivel]);
            foreach ($st->fetchAll() as $r) {
                $data[] = ['modulo' => $r['modulo'], 'ver' => (int) $r['ver'], 'criar' => (int) $r['criar'], 'editar' => (int) $r['editar'], 'excluir' => (int) $r['excluir']];
            }
            out(['ok' => 1, 'data' => $data]);
        }
        $perms = $in['permissoes'] ?? [];
        if (!is_array($perms) || count($perms) === 0) out(['erro' => 'Informe ao menos uma permissão para salvar.'], 422);
        try {
            $db->beginTransaction();
            $db->prepare('DELETE FROM permissoes WHERE nivel_id=?')->execute([$nivel]);
            $st = $db->prepare('INSERT INTO permissoes (nivel_id, modulo, ver, criar, editar, excluir) VALUES (?,?,?,?,?,?)');
            $modulos = ['dashboard','produtos','pedidos','clientes','estoque','producao','financeiro','relatorios','configuracoes','usuarios','consignados'];
            if (is_array($perms)) {
                foreach ($perms as $p) {
                    $mod = s($p['modulo'] ?? '', 40);
                    if (!in_array($mod, $modulos)) continue;
                    $st->execute([$nivel, $mod, (int) ($p['ver'] ?? 0), (int) ($p['criar'] ?? 0), (int) ($p['editar'] ?? 0), (int) ($p['excluir'] ?? 0)]);
                }
            }
            $db->commit();
            registrarLog($db, $_SESSION['usuario_id'] ?? null, 'permissoes_editar', 'Editou permissoes do nível ' . $nivel);
            authLimpaTentativas($db, $rid ?? '');
            out(['ok' => 1]);
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            out(['erro' => 'Erro ao salvar permissões: ' . $e->getMessage()], 500);
        }
    case 'redefinir-senha': // admin redefine senha de um usuario
        requirePerm($db, 'usuarios', 'editar');
        $id = (int) ($in['id'] ?? 0);
        $senha = (string) ($in['senha'] ?? '');
        $meuId = (int) ($_SESSION['usuario_id'] ?? 0);
        if ($id === $meuId) out(['erro' => 'Use a troca de senha do próprio perfil.'], 403);
        if ($senha === '' || strlen($senha) < 6) out(['erro' => 'Informe uma senha com pelo menos 6 caracteres.'], 422);
        $st = $db->prepare('SELECT id FROM usuarios WHERE id=?'); $st->execute([$id]);
        if (!$st->fetch()) out(['erro' => 'Usuário não encontrado.'], 404);
        $db->prepare('UPDATE usuarios SET senha_hash=?, atualizado_em=CURRENT_TIMESTAMP WHERE id=?')->execute([password_hash($senha, PASSWORD_DEFAULT), $id]);
        registrarLog($db, $meuId, 'senha_redefinir', 'Redefiniu senha do usuário id ' . $id);
        out(['ok' => 1]);
    case 'log-atividades': // log de atividades administrativas
        requirePerm($db, 'usuarios', 'ver');
        $pagina = max(1, (int) ($in['pagina'] ?? 1));
        $limite = max(1, min((int) ($in['limite'] ?? 50), 100));
        $offset = ($pagina - 1) * $limite;
        $st = $db->prepare('SELECT COUNT(*) FROM log_atividades'); $st->execute(); $total = (int) $st->fetchColumn();
        $st = $db->prepare('SELECT l.id, l.usuario_id, l.acao, l.detalhe, l.ip, l.criado_em, u.nome AS usuario_nome FROM log_atividades l LEFT JOIN usuarios u ON u.id=l.usuario_id ORDER BY l.id DESC LIMIT ? OFFSET ?');
        $st->execute([(int) $limite, (int) $offset]);
        $data = [];
        foreach ($st->fetchAll() as $r) {
            $data[] = ['id' => (int) $r['id'], 'usuario_id' => $r['usuario_id'] === null ? null : (int) $r['usuario_id'], 'usuario_nome' => $r['usuario_nome'] ?? '(sistema)', 'acao' => $r['acao'], 'detalhe' => $r['detalhe'], 'ip' => $r['ip'], 'criado_em' => substr((string) $r['criado_em'], 0, 16)];
        }
        out(['ok' => 1, 'data' => $data, 'total' => $total, 'pagina' => $pagina, 'limite' => $limite]);
    case 'consignado': // gestao de consignados: criar, listar, detalhar
        // Garante que as tabelas existam (bancos ja criados antes deste modulo)
        foreach (CONSIGNADOS_DDL as $q) { try { $db->exec($q); } catch (PDOException $e) {} }
        $op = $in['op'] ?? 'listar';
        if ($op === 'criar') {
            requirePerm($db, 'consignados', 'criar');
            $clienteId = (int) ($in['cliente_id'] ?? 0);
            $clienteNome = s($in['cliente_nome'] ?? '', 120);
            $itens = $in['itens'] ?? [];
            if (!is_array($itens) || count($itens) === 0) out(['erro' => 'Informe ao menos um produto.'], 422);
            if ($clienteId > 0) {
                $st = $db->prepare('SELECT nome FROM clientes WHERE id=?'); $st->execute([$clienteId]);
                $cl = (string) ($st->fetchColumn() ?: '');
                if ($cl === '') $clienteId = 0;
            }
            if ($clienteId <= 0) {
                if ($clienteNome === '') out(['erro' => 'Informe o cliente.'], 422);
                $st = $db->prepare('SELECT id FROM clientes WHERE nome=?'); $st->execute([$clienteNome]);
                if ($id = $st->fetchColumn()) $clienteId = (int) $id;
                else $clienteNome = up($clienteNome);
            }
            $db->beginTransaction();
            $st = $db->prepare('SELECT COALESCE(MAX(id),0) FROM consignados FOR UPDATE'); $st->execute();
            $prox = (int) $st->fetchColumn() + 1;
            $numero = 'CONS-' . str_pad($prox, 4, '0', STR_PAD_LEFT);
            $token = bin2hex(random_bytes(16));
            $obs = s($in['observacao'] ?? '', 255);
            $db->prepare('INSERT INTO consignados (numero, cliente_id, cliente_nome, token, observacao) VALUES (?,?,?,?,?)')
                ->execute([$numero, $clienteId > 0 ? $clienteId : null, $clienteNome, $token, $obs]);
            $consId = (int) $db->lastInsertId();
            $valorTotal = 0.0;
            $stIt = $db->prepare('INSERT INTO consignado_itens (consignado_id, produto_id, produto_nome, qtd_entregue, qtd_vendida, preco_unit, subtotal) VALUES (?,?,?,?,0,?,?)');
            foreach ($itens as $it) {
                $pid = (int) ($it['produto_id'] ?? 0);
                $q = (int) n($it['qtd_entregue'] ?? 0, 1000000);
                $pn = s($it['produto_nome'] ?? '', 150);
                $pu = (float) n($it['preco_unit'] ?? 0);
                if ($pid <= 0 || $q <= 0 || $pn === '') continue;
                if ($pid > 0) {
                    $stp = $db->prepare('SELECT nome FROM produtos WHERE id=?'); $stp->execute([$pid]);
                    $pnDb = (string) ($stp->fetchColumn() ?: '');
                    if ($pnDb === '') continue;
                    $pn = $pnDb;
                }
                $subtotal = (float) $q * $pu;
                $valorTotal += $subtotal;
                $stIt->execute([$consId, $pid, $pn, $q, $pu, $subtotal]);
                // Sai do estoque fisico ao consignar (volta na devolucao / vira baixa na venda)
                estoqueAjuste($db, $pid, -$q, 'Consignado ' . $numero);
            }
            $db->prepare('UPDATE consignados SET valor_total=? WHERE id=?')->execute([$valorTotal, $consId]);
            $db->commit();
            registrarLog($db, $_SESSION['usuario_id'] ?? null, 'consignado_criar', 'Criou consignado ' . $numero);
            out(['id' => $consId, 'numero' => $numero, 'token' => $token, 'url_qr' => 'consignado_cliente.php?token=' . $token]);
        }
        if ($op === 'devolver') {
            requirePerm($db, 'consignados', 'editar');
            $consId = (int) ($in['id'] ?? 0);
            $itensDev = $in['itens'] ?? [];
            if ($consId <= 0) out(['erro' => 'Consignado inválido.'], 422);
            if (!is_array($itensDev) || count($itensDev) === 0) out(['erro' => 'Selecione ao menos um item para devolver.'], 422);
            $st = $db->prepare('SELECT id, numero, status FROM consignados WHERE id=?');
            $st->execute([$consId]); $cons = $st->fetch();
            if (!$cons) out(['erro' => 'Consignado não encontrado.'], 404);
            if ($cons['status'] !== 'ativo') out(['erro' => 'Consignado já encerrado (status: ' . $cons['status'] . ').'], 409);
            $db->beginTransaction();
            $totalDevValor = 0.0; $devolveuAlgo = false;
            $stVer = $db->prepare('SELECT id, produto_id, produto_nome, qtd_entregue, qtd_vendida, qtd_devolvida, preco_unit FROM consignado_itens WHERE id=? AND consignado_id=? FOR UPDATE');
            $stUpd = $db->prepare('UPDATE consignado_itens SET qtd_devolvida=qtd_devolvida+? WHERE id=? AND consignado_id=?');
            foreach ($itensDev as $it) {
                $itemId = (int) ($it['id'] ?? 0);
                $q = (int) n($it['q'] ?? 0, 1000000);
                if (!$itemId || $q <= 0) continue;
                $stVer->execute([$itemId, $consId]); $row = $stVer->fetch();
                if (!$row) { $db->rollBack(); out(['erro' => 'Item #' . $itemId . ' não pertence a este consignado.'], 409); }
                $restante = (int) $row['qtd_entregue'] - (int) $row['qtd_vendida'] - (int) ($row['qtd_devolvida'] ?? 0);
                if ($q > $restante) { $db->rollBack(); out(['erro' => 'Quantidade a devolver excede o restante do item "' . $row['produto_nome'] . '" (restante: ' . $restante . ').'], 409); }
                $stUpd->execute([$q, $itemId, $consId]);
                if ($row['produto_id'] !== null && $row['produto_id'] !== '') {
                    estoqueAjuste($db, (int) $row['produto_id'], $q, 'Devolução consignado ' . $cons['numero']);
                }
                $totalDevValor += (float) $q * (float) $row['preco_unit'];
                $devolveuAlgo = true;
            }
            if (!$devolveuAlgo) { $db->rollBack(); out(['erro' => 'Nenhum item válido para devolução.'], 422); }
            // Recalcula valor_total a partir dos itens ainda com o cliente (entregue - devolvido)
            $stRec = $db->prepare('SELECT COALESCE(SUM((qtd_entregue-qtd_devolvida)*preco_unit),0) FROM consignado_itens WHERE consignado_id=?');
            $stRec->execute([$consId]); $novoTotal = (float) $stRec->fetchColumn();
            $db->prepare('UPDATE consignados SET valor_total=? WHERE id=?')->execute([$novoTotal, $consId]);
            // Se nao restar nenhum item pendente, encerra como concluido
            $stCheck = $db->prepare('SELECT COUNT(*) FROM consignado_itens WHERE consignado_id=? AND qtd_vendida < (qtd_entregue-qtd_devolvida)');
            $stCheck->execute([$consId]);
            if ((int) $stCheck->fetchColumn() === 0) {
                $db->prepare("UPDATE consignados SET status='concluido' WHERE id=?")->execute([$consId]);
            }
            $db->commit();
            registrarLog($db, $_SESSION['usuario_id'] ?? null, 'consignado_devolver', 'Devolveu itens do consignado ' . $cons['numero']);
            out(['ok' => 1, 'valor_devolvido' => $totalDevValor, 'novo_valor_total' => $novoTotal]);
        }
        if ($op === 'listar') {
            requirePerm($db, 'consignados', 'ver');
            $st = $db->prepare('SELECT c.id, c.numero, c.cliente_id, c.cliente_nome, c.status, c.token, c.data_criacao, c.valor_total, c.valor_vendido,
                cl.telefones as tel,
                (SELECT COUNT(*) FROM consignado_itens i WHERE i.consignado_id=c.id) as qtd_itens,
                (SELECT COALESCE(SUM(i.qtd_entregue),0) FROM consignado_itens i WHERE i.consignado_id=c.id) as qtd_total_itens,
                (SELECT COALESCE(SUM(i.qtd_vendida),0) FROM consignado_itens i WHERE i.consignado_id=c.id) as qtd_vendida_total
                FROM consignados c
                LEFT JOIN clientes cl ON cl.id = c.cliente_id
                ORDER BY c.data_criacao DESC, c.id DESC');
            $st->execute();
            $data = [];
            foreach ($st->fetchAll() as $r) {
                $data[] = ['id' => (int) $r['id'], 'numero' => $r['numero'], 'cliente_id' => $r['cliente_id'] === null ? null : (int) $r['cliente_id'],
                    'cliente_nome' => $r['cliente_nome'], 'tel' => $r['tel'] ?? '', 'status' => $r['status'], 'token' => $r['token'],
                    'data_criacao' => substr((string) $r['data_criacao'], 0, 16), 'valor_total' => (float) $r['valor_total'],
                    'valor_vendido' => (float) $r['valor_vendido'], 'qtd_itens' => (int) $r['qtd_itens'], 'qtd_total_itens' => (int) ($r['qtd_total_itens'] ?? 0), 'qtd_vendida_total' => (int) $r['qtd_vendida_total']];
            }
            out(['ok' => 1, 'consignados' => $data]);
        }
        if ($op === 'detalhar') {
            $token = s($in['token'] ?? '', 64);
            $id = (int) ($in['id'] ?? 0);
            if ($token !== '') {
                $st = $db->prepare('SELECT id, numero, cliente_nome, status, valor_total, valor_vendido, data_criacao FROM consignados WHERE token=? AND status="ativo"');
                $st->execute([$token]);
                $c = $st->fetch();
                if (!$c) out(['erro' => 'Consignado não encontrado.'], 404);
                $st = $db->prepare('SELECT id, produto_id, produto_nome, qtd_entregue, qtd_vendida, qtd_devolvida, preco_unit, subtotal FROM consignado_itens WHERE consignado_id=? ORDER BY id');
                $st->execute([(int) $c['id']]);
                $itens = [];
                foreach ($st->fetchAll() as $r) {
                    $itens[] = ['id' => (int) $r['id'], 'produto_id' => $r['produto_id'] === null ? null : (int) $r['produto_id'],
                        'produto_nome' => $r['produto_nome'], 'qtd_entregue' => (int) $r['qtd_entregue'],
                        'qtd_vendida' => (int) $r['qtd_vendida'], 'qtd_devolvida' => (int) ($r['qtd_devolvida'] ?? 0), 'preco_unit' => (float) $r['preco_unit'], 'subtotal' => (float) $r['subtotal'],
                        'qtd_restante' => (int) $r['qtd_entregue'] - (int) $r['qtd_vendida'] - (int) ($r['qtd_devolvida'] ?? 0)];
                }
                out(['ok' => 1, 'consignado' => ['id' => (int) $c['id'], 'numero' => $c['numero'], 'cliente_nome' => $c['cliente_nome'],
                    'valor_total' => (float) $c['valor_total'], 'valor_vendido' => (float) $c['valor_vendido'],
                    'data_criacao' => substr((string) $c['data_criacao'], 0, 16), 'itens' => $itens]]);
            }
            if ($id > 0) {
                requirePerm($db, 'consignados', 'ver');
                $st = $db->prepare('SELECT * FROM consignados WHERE id=?'); $st->execute([$id]);
                $c = $st->fetch();
                if (!$c) out(['erro' => 'Consignado não encontrado.'], 404);
                $st = $db->prepare('SELECT * FROM consignado_itens WHERE consignado_id=? ORDER BY id'); $st->execute([$id]);
                $itens = [];
                foreach ($st->fetchAll() as $r) {
                    $itens[] = ['id' => (int) $r['id'], 'produto_id' => $r['produto_id'] === null ? null : (int) $r['produto_id'],
                        'produto_nome' => $r['produto_nome'], 'qtd_entregue' => (int) $r['qtd_entregue'],
                        'qtd_vendida' => (int) $r['qtd_vendida'], 'qtd_devolvida' => (int) ($r['qtd_devolvida'] ?? 0), 'preco_unit' => (float) $r['preco_unit'], 'subtotal' => (float) $r['subtotal']];
                }
                $c['itens'] = $itens;
                out(['ok' => 1, 'consignado' => $c]);
            }
            out(['erro' => 'Informe o token ou o id do consignado.'], 422);
        }
        if ($op === 'atualizar_venda_cliente') {
            // Chamado pela pagina externa do cliente: valida apenas o token, nao exige sessao de admin.
            // Regra unica em consignado_core.php (consignadoVenderCliente).
            $GLOBALS['CONS_CORE_LOG'] = function($numero) use ($db) { registrarLog($db, null, 'consignado_venda_cliente', 'Cliente confirmou venda no consignado ' . $numero); };
            $r = consignadoVenderCliente($db, $in['token'] ?? '', $in['itens'] ?? [], $_SERVER['REMOTE_ADDR'] ?? '');
            if (!$r['ok']) out(['erro' => $r['erro']], $r['status'] ?? 422);
            out(['ok' => 1, 'valor_total_vendido' => $r['valor'], 'qtd_total_vendida' => $r['qtd']]);
        }
        if ($op === 'adicionar_itens') {
            // Adicionar itens a um consignado existente (somente se status ativo)
            requirePerm($db, 'consignados', 'editar');
            $consId = (int) ($in['id'] ?? 0);
            $itens = $in['itens'] ?? [];
            if ($consId <= 0) out(['erro' => 'Consignado invalido.'], 422);
            if (!is_array($itens) || count($itens) === 0) out(['erro' => 'Informe ao menos um item.'], 422);
            // Verifica se consignado existe e esta ativo
            $st = $db->prepare('SELECT id, numero, cliente_id, cliente_nome, status, valor_total, valor_vendido FROM consignados WHERE id=?');
            $st->execute([$consId]);
            $c = $st->fetch();
            if (!$c) out(['erro' => 'Consignado nao encontrado.'], 404);
            if ($c['status'] !== 'ativo') out(['erro' => 'Consignado ja encerrado (status: ' . $c['status'] . ').'], 409);
            $db->beginTransaction();
            $totalAdicionado = 0.0;
            $totalQtdAdicionada = 0;
            $stIt = $db->prepare('SELECT id, produto_id, produto_nome, qtd_entregue, qtd_vendida, qtd_devolvida, preco_unit FROM consignado_itens WHERE id=? AND consignado_id=? FOR UPDATE');
            $stUpdQtd = $db->prepare('UPDATE consignado_itens SET qtd_entregue=qtd_entregue+?, subtotal=qtd_entregue*preco_unit WHERE id=?');
            $stIns = $db->prepare('INSERT INTO consignado_itens (consignado_id, produto_id, produto_nome, qtd_entregue, qtd_vendida, qtd_devolvida, preco_unit, subtotal) VALUES (?,?,?,?,0,0,?,?)');
            $stUpdCons = $db->prepare('UPDATE consignados SET valor_total=valor_total+? WHERE id=?');
            foreach ($itens as $it) {
                $itemId = (int) ($it['id'] ?? 0);
                $pid = (int) ($it['produto_id'] ?? 0);
                $q = (int) n($it['qtd_entregue'] ?? 0, 1000000);
                $pn = s($it['produto_nome'] ?? '', 150);
                $pu = (float) n($it['preco_unit'] ?? 0);
                if ($q <= 0) out(['erro' => 'Quantidade invalida para o item ' . $it['id'] . '.'], 422);
                if ($pn === '') out(['erro' => 'Informe o nome do produto.'], 422);
                // Se nao informou produto_id, busca pelo nome
                if ($pid <= 0) {
                    $stp = $db->prepare('SELECT id FROM produtos WHERE nome=? LIMIT 1');
                    $stp->execute([$pn]);
                    $rPid = $stp->fetchColumn();
                    $pid = (int) $rPid;
                    if ($pid <= 0) out(['erro' => 'Produto não encontrado: ' . s($pn, 150)], 422);
                }
                // Verifica se ja existe item neste consignado para este produto
                if ($itemId > 0) {
                    $stIt->execute([$itemId, $consId]);
                    $row = $stIt->fetch();
                    if (!$row) { $db->rollBack(); out(['erro' => 'Item #' . $itemId . ' nao pertence a este consignado.'], 409); }
                    $qtdAtual = (int) $row['qtd_entregue'];
                    $qtdVendida = (int) $row['qtd_vendida'];
                    $qtdDevolvida = (int) ($row['qtd_devolvida'] ?? 0);
                    $qtdRestante = $qtdAtual - $qtdVendida - $qtdDevolvida;
                    if ($q > $qtdRestante) { $db->rollBack(); out(['erro' => 'Quantidade excede o restante do item "' . $row['produto_nome'] . '" (restante: ' . $qtdRestante . ').'], 409); }
                    // Define produto_id para uso no ajuste de estoque abaixo
                    $pid = (int) ($row['produto_id'] ?? 0);
                    // Valida estoque fisico disponível para a quantidade adicional
                    $info = loteInfo($db, $pid);
                    if (!$info) { $db->rollBack(); out(['erro' => 'Produto do item não encontrado.'], 404); }
                    if ($info['disp'] < $q) { $db->rollBack(); out(['erro' => 'Estoque insuficiente para ' . s($row['produto_nome'], 150) . ' (disponível: ' . max(0, $info['disp']) . ').'], 409); }
                    // Se ja existe, somente adiciona quantidade
                    $stUpdQtd->execute([$q, $itemId]);
                    $valorAdd = (float) $q * (float) $row['preco_unit'];
                    $totalAdicionado += $valorAdd;
                    $totalQtdAdicionada += $q;
                    // Baixa estoque fisico pela quantidade adicionada
                    estoqueAjuste($db, $pid, -$q, 'Consignado ' . $c['numero'] . ' - adicionar itens');
                } else {
                    // Novo item: verifica estoque disponível (disp real: qtd + ajustes - vendas ativas)
                    $info = loteInfo($db, $pid);
                    if (!$info) { $db->rollBack(); out(['erro' => 'Produto não encontrado.'], 404); }
                    if ($info['disp'] < $q) { $db->rollBack(); out(['erro' => 'Estoque insuficiente para ' . s($pn, 150) . ' (disponível: ' . max(0, $info['disp']) . ').'], 409); }
                    $stIns->execute([$consId, $pid, $pn, $q, $pu, $q * $pu]);
                    $totalAdicionado += $q * $pu;
                    $totalQtdAdicionada += $q;
                    // Baixa estoque fisico
                    estoqueAjuste($db, $pid, -$q, 'Consignado ' . $c['numero'] . ' - adicionar itens');
                }
            }
            $db->prepare('UPDATE consignados SET valor_total = valor_total + ? WHERE id=?')->execute([$totalAdicionado, $consId]);
            $db->commit();
            registrarLog($db, $_SESSION['usuario_id'] ?? null, 'consignado_adicionar_itens', 'Adicionou itens ao consignado ' . $c['numero']);
            out(['ok' => 1, 'valor_adicionado' => $totalAdicionado, 'qtd_adicionada' => $totalQtdAdicionada]);
        }
        if ($op === 'notificacoes') {
            requirePerm($db, 'consignados', 'ver');
            $st = $db->prepare('SELECT n.id, n.consignado_id, c.numero, n.tipo, n.lida, n.data_criacao FROM consignado_notificacoes n JOIN consignados c ON c.id=n.consignado_id ORDER BY n.data_criacao DESC, n.id DESC');
            $st->execute();
            $data = [];
            foreach ($st->fetchAll() as $r) {
                $data[] = ['id' => (int) $r['id'], 'consignado_id' => (int) $r['consignado_id'], 'numero' => $r['numero'],
                    'tipo' => $r['tipo'], 'lida' => (int) $r['lida'],
                    'data_criacao' => substr((string) $r['data_criacao'], 0, 16)];
            }
            out(['ok' => 1, 'notificacoes' => $data]);
        }
        if ($op === 'marcar_lida') {
            requirePerm($db, 'consignados', 'editar');
            $id = (int) ($in['id'] ?? 0);
            if ($id <= 0) out(['erro' => 'Informe o id da notificação.'], 422);
            $db->prepare('UPDATE consignado_notificacoes SET lida=1 WHERE id=?')->execute([$id]);
            out(['ok' => 1]);
        }
        out(['erro' => 'Operação desconhecida.'], 400);
    default:
        out(['erro' => 'Ação desconhecida'], 404);
    }
} catch (PDOException $e) {
    if ($db->inTransaction()) $db->rollBack();
    out(['erro' => 'Erro ao gravar no banco.'], 500);
}