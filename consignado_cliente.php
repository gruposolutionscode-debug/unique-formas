<?php
// Página externa do cliente - acessada via QR Code/token
// Sem autenticação de admin: valida apenas o token conectando diretamente ao banco.
header('Content-Type: text/html; charset=utf-8');
require __DIR__ . '/config.php';
$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$consignado = null;
$erro = '';
$sucessoVenda = false;
$erroVenda = '';
try {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Garante que as tabelas existam
    try { $db->exec("CREATE TABLE IF NOT EXISTS consignados (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, numero VARCHAR(20) NOT NULL UNIQUE, cliente_id INT UNSIGNED NULL, cliente_nome VARCHAR(120) NOT NULL DEFAULT '', status ENUM('ativo','concluido','cancelado') NOT NULL DEFAULT 'ativo', token VARCHAR(64) NOT NULL UNIQUE, data_criacao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, valor_total DECIMAL(10,2) NOT NULL DEFAULT 0, valor_vendido DECIMAL(10,2) NOT NULL DEFAULT 0, observacao VARCHAR(255) NOT NULL DEFAULT '', KEY idx_cons_numero (numero), KEY idx_cons_token (token), KEY idx_cons_status (status), KEY idx_cons_cliente (cliente_id), CONSTRAINT fk_cons_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); $db->exec("CREATE TABLE IF NOT EXISTS consignado_itens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, consignado_id INT UNSIGNED NOT NULL, produto_id INT UNSIGNED NULL, produto_nome VARCHAR(150) NOT NULL DEFAULT '', qtd_entregue INT UNSIGNED NOT NULL DEFAULT 0, qtd_vendida INT UNSIGNED NOT NULL DEFAULT 0, preco_unit DECIMAL(10,2) NOT NULL DEFAULT 0, subtotal DECIMAL(10,2) NOT NULL DEFAULT 0, KEY idx_ci_consignado (consignado_id), KEY idx_ci_produto (produto_id), CONSTRAINT fk_ci_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE, CONSTRAINT fk_ci_produto FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE SET NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); $db->exec("CREATE TABLE IF NOT EXISTS consignado_vendas (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, consignado_id INT UNSIGNED NOT NULL, consignado_item_id INT UNSIGNED NOT NULL, qtd_vendida INT UNSIGNED NOT NULL DEFAULT 0, valor DECIMAL(10,2) NOT NULL DEFAULT 0, data_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ip VARCHAR(45) NOT NULL DEFAULT '', KEY idx_cv_consignado (consignado_id), KEY idx_cv_item (consignado_item_id), CONSTRAINT fk_cv_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE, CONSTRAINT fk_cv_item FOREIGN KEY (consignado_item_id) REFERENCES consignado_itens(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); $db->exec("CREATE TABLE IF NOT EXISTS consignado_notificacoes (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, consignado_id INT UNSIGNED NOT NULL, tipo ENUM('nova_venda','estoque_baixo','concluido') NOT NULL DEFAULT 'nova_venda', lida TINYINT(1) NOT NULL DEFAULT 0, data_criacao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_cn_consignado (consignado_id), KEY idx_cn_lida (lida), CONSTRAINT fk_cn_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); } catch (Exception $e) {}
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'vender' && $token !== '') {
        $st = $db->prepare('SELECT id, numero FROM consignados WHERE token=? AND status="ativo"'); $st->execute([$token]); $cc = $st->fetch();
        if ($cc) {
            $db->beginTransaction();
            $totalValor = 0.0; $confirmouAlgo = false; $falhou = false;
            $postItens = $_POST['itens'] ?? [];
            $stVer = $db->prepare('SELECT id, produto_id, qtd_entregue, qtd_vendida, preco_unit FROM consignado_itens WHERE id=? AND consignado_id=? FOR UPDATE');
            $stIns = $db->prepare('INSERT INTO consignado_vendas (consignado_id, consignado_item_id, qtd_vendida, valor, data_hora, ip) VALUES (?,?,?,?,CURRENT_TIMESTAMP,?)');
            $stUpd = $db->prepare('UPDATE consignado_itens SET qtd_vendida=qtd_vendida+? WHERE id=? AND consignado_id=?');
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
            foreach ($postItens as $itemIdStr => $arr) {
                $itemId = (int) $itemIdStr;
                $q = isset($arr['qtd']) ? (int) $arr['qtd'] : 0;
                if (!$itemId || $q <= 0) continue;
                $stVer->execute([$itemId, (int) $cc['id']]); $row = $stVer->fetch();
                if (!$row) continue;
                $qtdRestante = (int) $row['qtd_entregue'] - (int) $row['qtd_vendida'];
                if ($q > $qtdRestante) { $falhou = true; $erroVenda = 'Quantidade excede o disponível para o item #' . $itemId . ' (restante: ' . $qtdRestante . ').'; break; }
                $pu = (float) $row['preco_unit'];
                $stIns->execute([(int) $cc['id'], $itemId, $q, (float) $q * $pu, $ip]);
                $stUpd->execute([$q, $itemId, (int) $cc['id']]);
                if ($row['produto_id'] !== null && $row['produto_id'] !== '') {
                    $db->prepare('INSERT INTO estoque_ajustes (produto_id, data_ajuste, qtd, motivo) VALUES (?, CURDATE(), ?, ?)')->execute([(int) $row['produto_id'], -$q, 'Venda consignado ' . $cc['numero']]);
                }
                $totalValor += (float) $q * $pu; $confirmouAlgo = true;
            }
            if ($falhou) { $db->rollBack(); }
            elseif (!$confirmouAlgo) { $db->rollBack(); $erroVenda = 'Nenhum item válido para venda.'; }
            else {
                $db->prepare('UPDATE consignados SET valor_vendido = valor_vendido + ? WHERE id=?')->execute([$totalValor, (int) $cc['id']]);
                $db->prepare("INSERT INTO consignado_notificacoes (consignado_id, tipo, lida) VALUES (?, 'nova_venda', 0)")->execute([(int) $cc['id']]);
                $stCheck = $db->prepare('SELECT COUNT(*) FROM consignado_itens WHERE consignado_id=? AND qtd_vendida < qtd_entregue'); $stCheck->execute([(int) $cc['id']]);
                if ((int) $stCheck->fetchColumn() === 0) $db->prepare("UPDATE consignados SET status='concluido' WHERE id=?")->execute([(int) $cc['id']]);
                $db->commit(); $sucessoVenda = true;
            }
        } else { $erroVenda = 'Consignado não encontrado ou inativo.'; }
    }
    $concluido = null;
    if ($token !== '') {
        $st = $db->prepare('SELECT id, numero, cliente_nome, valor_total, valor_vendido, data_criacao FROM consignados WHERE token=? AND status="ativo"');
        $st->execute([$token]);
        $c = $st->fetch();
        if (!$c) {
            // Verificar se está concluído
            $st2 = $db->prepare('SELECT id, numero, cliente_nome, valor_total, valor_vendido, data_criacao FROM consignados WHERE token=? AND status="concluido"');
            $st2->execute([$token]);
            $c2 = $st2->fetch();
            if ($c2) {
                // Buscar data da última venda
                $st3 = $db->prepare('SELECT MAX(data_hora) as ultima_venda FROM consignado_vendas WHERE consignado_id=?');
                $st3->execute([(int) $c2['id']]);
                $ultima = $st3->fetch();
                $concluido = ['id' => (int) $c2['id'], 'numero' => $c2['numero'], 'cliente_nome' => $c2['cliente_nome'], 'valor_total' => (float) $c2['valor_total'], 'valor_vendido' => (float) $c2['valor_vendido'], 'data_criacao' => substr((string) $c2['data_criacao'], 0, 16), 'ultima_venda' => $ultima['ultima_venda'] ? substr((string) $ultima['ultima_venda'], 0, 16) : '', 'token' => $token];
            } else {
                $erro = 'Consignado não encontrado.';
            }
        } else {
            $st = $db->prepare('SELECT id, produto_nome, qtd_entregue, qtd_vendida, preco_unit, subtotal FROM consignado_itens WHERE consignado_id=? ORDER BY id');
            $st->execute([(int) $c['id']]);
            $itens = [];
            foreach ($st->fetchAll() as $r) {
                $itens[] = ['id' => (int) $r['id'], 'produto_nome' => $r['produto_nome'], 'qtd_entregue' => (int) $r['qtd_entregue'], 'qtd_vendida' => (int) $r['qtd_vendida'], 'preco_unit' => (float) $r['preco_unit'], 'subtotal' => (float) $r['subtotal'], 'qtd_restante' => (int) $r['qtd_entregue'] - (int) $r['qtd_vendida']];
            }
            $consignado = ['id' => (int) $c['id'], 'numero' => $c['numero'], 'cliente_nome' => $c['cliente_nome'], 'valor_total' => (float) $c['valor_total'], 'valor_vendido' => (float) $c['valor_vendido'], 'data_criacao' => substr((string) $c['data_criacao'], 0, 16), 'token' => $token, 'itens' => $itens];
        }
    }
} catch (PDOException $e) {
    $erro = 'Erro ao consultar o banco de dados.';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Consignado <?= htmlspecialchars($consignado['numero'] ?? '') ?> - Unique Formas</title>
<style>
  :root{
    --brand:#f57c00;
    --brand-hover:#e65100;
    --ink:#1f1f1f;
    --muted:#666;
    --surface:#ffffff;
    --bg:#f4f6f8;
    --border:#e0e0e0;
    --radius:12px;
    --shadow:0 4px 20px rgba(0,0,0,0.08);
  }
  *{box-sizing:border-box}
  html{-webkit-text-size-adjust:100%}
  body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:var(--bg);color:var(--ink);line-height:1.5;-webkit-font-smoothing:antialiased}
  .card{max-width:480px;margin:16px auto;background:var(--surface);border-radius:var(--radius);padding:24px;box-shadow:var(--shadow);border:1px solid var(--border)}
  h1{font-size:22px;margin:0 0 8px;color:var(--brand);font-weight:800;letter-spacing:-0.4px}
  .sub{font-size:14px;color:var(--muted);margin:0 0 16px}
  .info{font-size:14px;margin:0 0 16px;padding:12px 16px;background:#fff8e1;border-radius:10px;border-left:4px solid var(--brand);color:#5a3a00}
  .info b{color:#e65100}
  .table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 0 20px}
  table.cons-table{width:100%;border-collapse:collapse;font-size:14px;margin:0;border:1px solid var(--border);border-radius:10px;overflow:hidden}
  table.cons-table th,table.cons-table td{border:1px solid var(--border);padding:12px 14px;text-align:left;vertical-align:middle}
  table.cons-table th{background:#f8f9fa;color:var(--muted);font-weight:700;text-align:center;white-space:nowrap;font-size:12px;text-transform:uppercase;letter-spacing:0.5px}
  table.cons-table td.c{text-align:center}
  table.cons-table td.n{text-align:right}
  input.qty{width:90px;padding:8px 10px;font-size:15px;border:1px solid var(--border);border-radius:8px;text-align:center;background:#fff;color:var(--ink)}
  input.qty:focus{outline:none;border-color:var(--brand);box-shadow:0 0 0 3px rgba(245,124,0,0.15)}
  .btn{background:var(--brand);color:#fff;border:none;border-radius:10px;padding:14px 22px;font-size:16px;font-weight:700;cursor:pointer;width:100%;margin-top:8px;box-shadow:0 2px 8px rgba(245,124,0,0.3);transition:transform .1s,background .2s,box-shadow .2s}
  .btn:hover{background:var(--brand-hover);transform:translateY(-1px);box-shadow:0 4px 12px rgba(245,124,0,0.4)}
  .btn:active{transform:translateY(0)}
  .btn:disabled{opacity:.7;cursor:not-allowed;transform:none;box-shadow:none}
  .msg{font-size:14px;margin:12px 0;padding:12px 16px;border-radius:10px;font-weight:600}
  .msg.erro{background:#ffebee;color:#b71c1c;border:1px solid #ffcdd2}
  .msg.ok{background:#e8f5e9;color:#1b5e20;border:1px solid #c8e6c9}
  .totals{margin-top:20px;padding-top:16px;border-top:1px solid var(--border)}
  .total{font-size:15px;display:flex;justify-content:space-between;margin:8px 0;color:#333}
  .total .label{color:var(--muted);font-weight:500}
  .total .value{font-weight:800;color:var(--brand)}
  a.link{color:var(--brand);text-decoration:none;font-size:14px;font-weight:600}
  a.link:hover{text-decoration:underline}
  .hint{font-size:13px;color:var(--muted);margin-top:10px}
  /* ====== Mobile: totalmente responsivo ====== */
  @media (max-width: 760px){
    .card{margin:10px;padding:18px;border-radius:16px}
    h1{font-size:20px}
    .sub{font-size:13.5px;margin:0 0 14px}
    .info{font-size:13px;padding:10px 14px;margin:0 0 14px}
    table.cons-table{font-size:13px;margin:0 0 16px;border:0}
    table.cons-table thead{display:none}
    table.cons-table tr{display:flex;flex-direction:column;background:var(--surface);border:1px solid var(--border);border-radius:10px;margin-bottom:12px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,0.06)}
    table.cons-table td{display:flex;justify-content:space-between;align-items:center;border:0;border-bottom:1px solid #f2f2f2;padding:10px 14px;white-space:normal;text-align:left;font-size:13px}
    table.cons-table td:last-child{border-bottom:0}
    table.cons-table td::before{content:attr(data-l);font-size:11.5px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:0.4px;flex:0 0 38%;text-align:left}
    table.cons-table td.c{text-align:left}
    input.qty{width:100%;max-width:140px;padding:10px 12px;font-size:16px;min-height:48px}
    .btn{padding:16px 24px;font-size:17px;min-height:52px;margin-top:6px}
    .totals{margin-top:18px}
    .total{font-size:14px;margin:7px 0}
    .hint{font-size:12.5px}
    a.link{font-size:13.5px}
  }
  @media (max-width: 480px){
    .card{margin:8px;padding:16px}
    h1{font-size:18px}
    .info{font-size:12.5px;padding:9px 12px}
    input.qty{max-width:120px}
    .total{font-size:13px}
  }
</style>
</head>
<body>
<div class="card">
<?php if ($erro): ?>
  <h1>Consignado não encontrado</h1>
  <div class="msg erro"><?= htmlspecialchars($erro) ?></div>
  <p class="hint">Verifique o link do QR Code ou solicite um novo ao administrador.</p>
<?php elseif ($concluido): ?>
  <h1>Consignado Finalizado</h1>
  <div class="msg ok">✔ Este consignado foi finalizado.</div>
  <div class="info"><b>Número:</b> <?= htmlspecialchars($concluido['numero']) ?> &nbsp;·&nbsp; <b>Cliente:</b> <?= htmlspecialchars($concluido['cliente_nome']) ?></div>
  <div class="totals">
    <div class="total"><span class="label">Valor total:</span> <span class="value">R$ <?= number_format((float) $concluido['valor_total'], 2, ',', '.') ?></span></div>
    <div class="total"><span class="label">Valor vendido:</span> <span class="value">R$ <?= number_format((float) $concluido['valor_vendido'], 2, ',', '.') ?></span></div>
  </div>
  <?php if ($concluido['ultima_venda']): ?>
  <p class="hint"><b>Última venda:</b> <?= htmlspecialchars($concluido['ultima_venda']) ?></p>
  <?php endif; ?>
  <p class="hint"><a class="link" href="javascript:history.back()">Voltar</a></p>
<?php elseif ($consignado): ?>
  <h1><?= htmlspecialchars($consignado['numero']) ?></h1>
  <div class="info"><b>Cliente:</b> <?= htmlspecialchars($consignado['cliente_nome']) ?> &nbsp;·&nbsp; <b>Criado:</b> <?= htmlspecialchars($consignado['data_criacao'] ?? '') ?></div>
  <p class="sub">Informe abaixo a quantidade vendida de cada produto e confirme a venda.</p>
  <?php if ($sucessoVenda): ?><div class="msg ok">✔ Venda confirmada com sucesso! O administrador foi notificado.</div><?php endif; ?>
  <?php if ($erroVenda): ?><div class="msg erro">✖ <?= htmlspecialchars($erroVenda) ?></div><?php endif; ?>
  <form id="formVenda" method="post">
  <input type="hidden" name="acao" value="vender">
  <input type="hidden" name="token" value="<?= htmlspecialchars($consignado['token']) ?>">
  <div class="table-wrap">
  <table class="cons-table">
  <thead><tr><th data-l="Produto">Produto</th><th class="c" data-l="Entregue">Entregue</th><th class="c" data-l="Vendido">Vendido</th><th class="c" data-l="Restante">Restante</th><th class="c" data-l="Qtd vendidas">Qtd vendidas</th></tr></thead>
  <tbody>
  <?php foreach ($consignado['itens'] ?? [] as $it): ?>
  <tr>
    <td data-l="Produto"><?= htmlspecialchars($it['produto_nome']) ?><?= $it['id'] ? ' <small style="color:#888">(#'.htmlspecialchars($it['id']).')</small>' : '' ?></td>
    <td class="c" data-l="Entregue"><?= (int) $it['qtd_entregue'] ?></td>
    <td class="c" data-l="Vendido"><?= (int) $it['qtd_vendida'] ?></td>
    <td class="c" data-l="Restante"><b style="color:<?= (int) $it['qtd_restante'] <= 0 ? '#b71c1c' : '#1b5e20' ?>"><?= (int) $it['qtd_restante'] ?></b></td>
    <td class="c" data-l="Qtd vendidas"><input type="number" class="qty" name="itens[<?= (int) $it['id'] ?>][qtd]" min="0" max="<?= (int) $it['qtd_restante'] ?>" value="0" data-id="<?= (int) $it['id'] ?>" data-max="<?= (int) $it['qtd_restante'] ?>"></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  </table>
  </div>
  <input type="hidden" name="token" value="<?= htmlspecialchars($consignado['token']) ?>">
  <button type="submit" class="btn" id="btnConfirmar">Confirmar venda</button>
  </form>
  <div class="totals">
    <div class="total"><span class="label">Valor total do consignado:</span> <span class="value">R$ <?= number_format((float) $consignado['valor_total'], 2, ',', '.') ?></span></div>
    <div class="total"><span class="label">Valor já vendido:</span> <span class="value">R$ <?= number_format((float) $consignado['valor_vendido'], 2, ',', '.') ?></span></div>
  </div>
  <p class="hint">Ao confirmar, o administrador será notificado da venda.</p>
  <p class="hint"><a class="link" href="javascript:history.back()">Voltar</a></p>
<?php else: ?>
  <h1>Consignado</h1>
  <div class="msg erro">Informe o token do consignado na URL (ex.: ?token=abc123).</div>
<?php endif; ?>
</div>
<?php if ($consignado): ?>
<script>
const form = document.getElementById('formVenda');
form.addEventListener('submit', (ev) => {
  let temVenda = false;
  form.querySelectorAll('input.qty').forEach(inp => {
    const q = Math.max(0, Math.floor(parseInt(inp.value) || 0));
    if (q > 0) temVenda = true;
    inp.value = q;
    const max = parseInt(inp.dataset.max);
    if (q > max) { inp.value = max; }
  });
  if (!temVenda) { alert('Informe ao menos uma quantidade maior que zero.'); ev.preventDefault(); return; }
  const btn = document.getElementById('btnConfirmar');
  btn.disabled = true; btn.textContent = 'Processando...';
});
// Limpa o zero ao focar no campo de quantidade
form.querySelectorAll('input.qty').forEach(inp => {
  inp.addEventListener('focus', () => { if (inp.value === '0') inp.value = ''; });
  inp.addEventListener('blur', () => { if (inp.value === '') inp.value = '0'; });
});
</script>
<?php endif; ?>
</body>
</html>
