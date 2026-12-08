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
    if ($token !== '') {
        $st = $db->prepare('SELECT id, numero, cliente_nome, valor_total, valor_vendido, data_criacao FROM consignados WHERE token=? AND status="ativo"');
        $st->execute([$token]);
        $c = $st->fetch();
        if (!$c) {
            $erro = 'Consignado não encontrado.';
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
  *{box-sizing:border-box} body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:#e9ecef;color:#1f1f1f;line-height:1.5}
  .card{max-width:480px;margin:20px auto;background:#fff;border-radius:8px;padding:16px;box-shadow:0 2px 8px rgba(0,0,0,0.1)}
  h1{font-size:18px;margin:0 0 10px;color:#f57c00}
  .sub{font-size:13px;color:#666;margin:0 0 14px}
  .info{font-size:13px;margin:0 0 12px;padding:10px;background:#fff8e1;border-radius:4px;border-left:4px solid #f57c00}
  .info b{color:#e65100}
  table{width:100%;border-collapse:collapse;font-size:13px;margin:0 0 14px}
  th,td{border:1px solid #d9d9d9;padding:6px 8px;text-align:left}
  th{background:#f5f5f5;color:#1f1f1f;text-align:center;white-space:nowrap}
  td.c{text-align:center}
  td.n{text-align:right}
  input.qty{width:70px;padding:4px 6px;font-size:13px;border:1px solid #d9d9d9;border-radius:3px;text-align:right}
  .btn{background:#f57c00;color:#fff;border:none;border-radius:4px;padding:10px 16px;font-size:14px;cursor:pointer;width:100%;margin-top:8px}
  .btn:disabled{opacity:.7;cursor:not-allowed}
  .msg{font-size:13px;margin:10px 0;padding:10px;border-radius:4px}
  .msg.erro{background:#ffebee;color:#b71c1c;border:1px solid #ffcdd2}
  .msg.ok{background:#e8f5e9;color:#1b5e20;border:1px solid #c8e6c9}
  .total{font-size:16px;font-weight:700;text-align:right;margin:10px 0}
  .total span{color:#f57c00}
  a.link{color:#f57c00;text-decoration:none;font-size:12px}
  a.link:hover{text-decoration:underline}
  .hint{font-size:12px;color:#666;margin-top:6px}
  @media (max-width:480px){.card{margin:8px;padding:12px}}
</style>
</head>
<body>
<div class="card">
<?php if ($erro): ?>
  <h1>Consignado não encontrado</h1>
  <div class="msg erro"><?= htmlspecialchars($erro) ?></div>
  <p class="hint">Verifique o link do QR Code ou solicite um novo ao administrador.</p>
<?php elseif ($consignado): ?>
  <h1><?= htmlspecialchars($consignado['numero']) ?></h1>
  <div class="info"><b>Cliente:</b> <?= htmlspecialchars($consignado['cliente_nome']) ?> &nbsp;·&nbsp; <b>Criado:</b> <?= htmlspecialchars($consignado['data_criacao'] ?? '') ?></div>
  <p class="sub">Informe abaixo a quantidade vendida de cada produto e confirme a venda.</p>
  <?php if ($sucessoVenda): ?><div class="msg ok">Venda confirmada com sucesso! O administrador foi notificado.</div><?php endif; ?>
  <?php if ($erroVenda): ?><div class="msg erro"><?= htmlspecialchars($erroVenda) ?></div><?php endif; ?>
  <form id="formVenda" method="post">
  <input type="hidden" name="acao" value="vender">
  <input type="hidden" name="token" value="<?= htmlspecialchars($consignado['token']) ?>">
  <table>
  <thead><tr><th style="width:40%">Produto</th><th class="c" style="width:14%">Entregue</th><th class="c" style="width:16%">Vendido</th><th class="c" style="width:16%">Restante</th><th class="c" style="width:14%">Qtd a vender</th></tr></thead>
  <tbody>
  <?php foreach ($consignado['itens'] ?? [] as $it): ?>
  <tr>
    <td><?= htmlspecialchars($it['produto_nome']) ?><?= $it['id'] ? ' <small style="color:#888">(#'.htmlspecialchars($it['id']).')</small>' : '' ?></td>
    <td class="c"><?= (int) $it['qtd_entregue'] ?></td>
    <td class="c"><?= (int) $it['qtd_vendida'] ?></td>
    <td class="c"><b style="color:<?= (int) $it['qtd_restante'] <= 0 ? '#b71c1c' : '#1b5e20' ?>"><?= (int) $it['qtd_restante'] ?></b></td>
    <td class="c"><input type="number" class="qty" name="itens[<?= (int) $it['id'] ?>][qtd]" min="0" max="<?= (int) $it['qtd_restante'] ?>" value="0" data-id="<?= (int) $it['id'] ?>" data-max="<?= (int) $it['qtd_restante'] ?>"></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  </table>
  <input type="hidden" name="token" value="<?= htmlspecialchars($consignado['token']) ?>">
  <button type="submit" class="btn" id="btnConfirmar">Confirmar venda</button>
  </form>
  <div class="total">Valor total do consignado: <span>R$ <?= number_format((float) $consignado['valor_total'], 2, ',', '.') ?></span></div>
  <div class="total">Valor já vendido: <span>R$ <?= number_format((float) $consignado['valor_vendido'], 2, ',', '.') ?></span></div>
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
</script>
<?php endif; ?>
</body>
</html>
