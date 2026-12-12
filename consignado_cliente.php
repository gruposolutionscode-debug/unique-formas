<?php
// Página externa do cliente - acessada via QR Code/token
// Sem autenticação de admin: valida apenas o token conectando diretamente ao banco.
header('Content-Type: text/html; charset=utf-8');
require __DIR__ . '/config.php';
session_start(); // usado para padrão Post/Redirect/Get (evita reenvio de venda ao dar F5)
$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$consignado = null;
$concluido = null;
$erro = '';
$sucessoVenda = false;
$erroVenda = '';

// Padrão Post/Redirect/Get: processa venda no POST, salva resultado na sessão
// e redireciona para GET. Assim, dar F5 não reenvia o POST e não duplica a venda.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'vender' && $token !== '') {
    $itensVenda = [];
    foreach (($_POST['itens'] ?? []) as $itemIdStr => $arr) {
        $qq = isset($arr['qtd']) ? (int) $arr['qtd'] : 0;
        if ((int) $itemIdStr > 0 && $qq > 0) $itensVenda[] = ['id' => (int) $itemIdStr, 'q' => $qq];
    }
    require_once __DIR__ . '/consignado_core.php';
    try {
        $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $db->exec("SET time_zone = '-3:00'");
        $r = consignadoVenderCliente($db, $token, $itensVenda, $_SERVER['REMOTE_ADDR'] ?? '');
    } catch (PDOException $e) {
        $r = ['ok' => false, 'erro' => 'Erro ao conectar ao banco.'];
    }
    if ($r['ok']) {
        $_SESSION['consignado_venda_ok'] = true;
        $_SESSION['consignado_venda_valor'] = (float) $r['valor'];
        $_SESSION['consignado_venda_qtd'] = (int) $r['qtd'];
    } else {
        $_SESSION['consignado_venda_erro'] = $r['erro'];
    }
    header('Location: consignado_cliente.php?token=' . urlencode($token));
    exit;
}

// Lê resultado da sessão (definido após redirect do POST) e limpa para não reexibir no próximo F5
if (!empty($_SESSION['consignado_venda_ok'])) {
    $sucessoVenda = true;
    unset($_SESSION['consignado_venda_ok']);
    unset($_SESSION['consignado_venda_valor']);
    unset($_SESSION['consignado_venda_qtd']);
}
if (!empty($_SESSION['consignado_venda_erro'])) {
    $erroVenda = $_SESSION['consignado_venda_erro'];
    unset($_SESSION['consignado_venda_erro']);
}

// Consulta ao banco (somente para exibição da página)
try {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $db->exec("SET time_zone = '-3:00'");
    $dbOk = true;
} catch (PDOException $e) {
    $dbOk = false;
    $erro = 'Erro ao conectar ao banco de dados.';
}

// URL base absoluta para recursos públicos (imagens de produto via api.php).
// Quando acessado via localhost, tenta detectar o IP da rede local para que
// celulares (mesma rede ou IP do servidor) consigam carregar as imagens.
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $scheme . '://' . $host;
if (in_array($host, ['localhost','127.0.0.1','::1'], true)) {
    $ips = [];
    foreach (array_filter(explode(',', $_SERVER['SERVER_ADDR'] ?? '')) as $ip) {
        $ip = trim($ip);
        if ($ip && $ip !== '127.0.0.1' && $ip !== '::1') $ips[] = $ip;
    }
    if ($ips) $baseUrl = $scheme . '://' . $ips[0];
}

if ($dbOk && $token !== '') {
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
        $st = $db->prepare('SELECT ci.id, ci.produto_nome, ci.qtd_entregue, ci.qtd_vendida, ci.qtd_devolvida, ci.preco_unit, ci.subtotal,
           (SELECT pa.id FROM produto_arquivos pa WHERE pa.produto_id = ci.produto_id AND pa.tipo=\'imagem\' ORDER BY pa.id DESC LIMIT 1) as imagem_id
        FROM consignado_itens ci WHERE ci.consignado_id=? ORDER BY ci.id');
        $st->execute([(int) $c['id']]);
        $itens = [];
        foreach ($st->fetchAll() as $r) {
            $itens[] = [
                'id' => (int) $r['id'],
                'produto_nome' => $r['produto_nome'],
                'qtd_entregue' => (int) $r['qtd_entregue'],
                'qtd_vendida' => (int) $r['qtd_vendida'],
                'qtd_devolvida' => (int) ($r['qtd_devolvida'] ?? 0),
                'preco_unit' => (float) $r['preco_unit'],
                'subtotal' => (float) $r['subtotal'],
                'qtd_restante' => (int) $r['qtd_entregue'] - (int) $r['qtd_vendida'] - (int) ($r['qtd_devolvida'] ?? 0),
                'imagem_id' => $r['imagem_id'] ? (int) $r['imagem_id'] : null,
            ];
        }
        $totalItensConsignados = 0;
        $totalItensVendidos = 0;
        $totalItensDevolvidos = 0;
        foreach ($itens as $it) {
            $totalItensConsignados += (int) $it['qtd_entregue'];
            $totalItensVendidos += (int) $it['qtd_vendida'];
            $totalItensDevolvidos += (int) $it['qtd_devolvida'];
        }
        $consignado = ['id' => (int) $c['id'], 'numero' => $c['numero'], 'cliente_nome' => $c['cliente_nome'], 'valor_total' => (float) $c['valor_total'], 'valor_vendido' => (float) $c['valor_vendido'], 'data_criacao' => substr((string) $c['data_criacao'], 0, 16), 'token' => $token, 'itens' => $itens, 'total_itens_consignados' => $totalItensConsignados, 'total_itens_vendidos' => $totalItensVendidos, 'total_itens_devolvidos' => $totalItensDevolvidos];
    }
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
    --success:#1b5e20;
    --danger:#b71c1c;
  }
  *{box-sizing:border-box}
  html{-webkit-text-size-adjust:100%}
  body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;margin:0;background:var(--bg);color:var(--ink);line-height:1.5;-webkit-font-smoothing:antialiased}
  .card{max-width:480px;margin:16px auto;background:var(--surface);border-radius:var(--radius);padding:10px 12px;box-shadow:0 2px 8px rgba(0,0,0,0.04)}
  h1{font-size:22px;margin:0 0 8px;color:var(--brand);font-weight:800;letter-spacing:-0.4px}
  .sub{font-size:14px;color:var(--muted);margin:0 0 16px}
  .info{font-size:14px;margin:0 0 16px;padding:12px 16px;background:#fff8e1;border-radius:10px;border-left:4px solid var(--brand);color:#5a3a00}
  .info b{color:#e65100}
  .msg{font-size:14px;margin:12px 0;padding:12px 16px;border-radius:10px;font-weight:600}
  .msg.erro{background:#ffebee;color:var(--danger);border:1px solid #ffcdd2}
  .msg.ok{background:#e8f5e9;color:var(--success);border:1px solid #c8e6c9}
  .totals{margin-top:20px;padding-top:16px;border-top:1px solid var(--border)}
  .total{font-size:15px;display:flex;justify-content:space-between;margin:8px 0;color:#333}
  .total .label{color:var(--muted);font-weight:500}
  .total .value{font-weight:800;color:var(--brand)}
  a.link{color:var(--brand);text-decoration:none;font-size:14px;font-weight:600}
  a.link:hover{text-decoration:underline}
  .hint{font-size:13px;color:var(--muted);margin-top:10px}

  /* ====== Produto card (redesign) ====== */
  .prod-card{
    background:var(--surface);
    border:1px solid var(--border);
    border-radius:var(--radius);
    padding:10px 12px;
    margin:0 0 10px 0;
    box-shadow:0 2px 8px rgba(0,0,0,0.04);
  }
  .prod-id{
    font-size:11.5px;
    color:var(--muted);
    margin-left:6px;
  }
  .prod-header{
    display:flex;
    align-items:center;
    gap:8px;
    margin-bottom:6px;
  }
  .prod-img{
    width:36px;
    height:36px;
    object-fit:cover;
    border-radius:6px;
    border:1px solid var(--border);
    flex:none;
  }
  .prod-name{
    font-size:15px;
    font-weight:700;
    color:var(--ink);
    margin:0;
    word-break:break-word;
    flex:1;
    min-width:0;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
  }
  .prod-info{
    display:flex;
    flex-wrap:nowrap;
    gap:12px;
    margin:0 0 6px 0;
    padding:0 0 6px 0;
    border-bottom:1px solid #f2f2f2;
  }
  .prod-col{
    flex:1;
    min-width:0;
    display:flex;
    flex-direction:column;
    gap:2px;
  }
  .prod-col label{
    font-size:10px;
    color:var(--muted);
    text-transform:uppercase;
    letter-spacing:0.3px;
    font-weight:700;
  }
  .prod-col .val{
    font-size:13px;
    font-weight:700;
    color:var(--ink);
  }
  .prod-col .val.restante{
    color:var(--success);
  }
  .prod-col .val.restante.negativo{
    color:var(--danger);
  }
  .prod-col .val.valor{
    color:var(--brand);
  }
  .prod-qty{
    display:flex;
    align-items:center;
    gap:8px;
    margin-top:4px;
  }
  .prod-qty label{
    font-size:11px;
    color:var(--muted);
    text-transform:uppercase;
    letter-spacing:0.4px;
    font-weight:700;
    margin-bottom:0;
  }
  input.qty{
    width:60px;
    padding:8px 8px;
    font-size:14px;
    border:1px solid var(--border);
    border-radius:8px;
    text-align:center;
    background:#fff;
    color:var(--ink);
    min-height:36px;
  }
  input.qty:focus{
    outline:none;
    border-color:var(--brand);
    box-shadow:0 0 0 3px rgba(245,124,0,0.15);
  }
  .btn-qty{
    width:36px;
    height:36px;
    border:none;
    border-radius:10px;
    background:var(--brand);
    color:#fff;
    font-size:16px;
    font-weight:700;
    cursor:pointer;
    display:flex;
    align-items:center;
    justify-content:center;
    line-height:1;
    min-height:36px;
    min-width:36px;
    transition:background .2s;
  }
  .btn-qty:hover{
    background:var(--brand-hover);
  }
  .btn-qty:active{
    transform:translateY(1px);
  }
  .btn{
    background:var(--brand);
    color:#fff;
    border:none;
    border-radius:10px;
    padding:16px 22px;
    font-size:16px;
    font-weight:700;
    cursor:pointer;
    width:100%;
    margin-top:8px;
    box-shadow:0 2px 8px rgba(245,124,0,0.3);
    transition:transform .1s,background .2s,box-shadow .2s;
    display:block;
    text-align:center;
    text-decoration:none;
  }
  .btn:hover{
    background:var(--brand-hover);
    transform:translateY(-1px);
    box-shadow:0 4px 12px rgba(245,124,0,0.4);
  }
  .btn:active{
    transform:translateY(0);
  }
  .btn:disabled{
    opacity:.7;
    cursor:not-allowed;
    transform:none;
    box-shadow:none;
  }

  /* ====== Mobile-first breakpoints ====== */
  @media (max-width: 760px){
    .card{margin:10px;padding:14px;border-radius:16px}
    h1{font-size:20px}
    .sub{font-size:13.5px;margin:0 0 14px}
    .info{font-size:13px;padding:10px 14px;margin:0 0 14px}
    .prod-card{padding:10px 12px;margin:0 0 10px 0}
    .prod-name{font-size:14.5px;margin:0 0 8px 0}
    .prod-info{gap:10px;margin:0 0 6px 0;padding:0 0 6px 0}
    .prod-col{min-width:0}
    .prod-col .val{font-size:12.5px}
    input.qty{width:100%;max-width:120px;padding:8px 10px;font-size:15px;min-height:40px}
    .btn-qty{width:38px;height:38px;font-size:17px}
    .btn{padding:14px 20px;font-size:16px;min-height:48px;margin-top:6px}
    .totals{margin-top:16px}
    .total{font-size:14px;margin:6px 0}
    .hint{font-size:12.5px}
    a.link{font-size:13.5px}
  }
  @media (max-width: 480px){
    .card{margin:8px;padding:12px}
    h1{font-size:18px}
    .info{font-size:12.5px;padding:9px 12px}
    .prod-card{padding:10px 12px}
    .prod-name{font-size:14px}
    .prod-col{min-width:0}
    .prod-col .val{font-size:12px}
    input.qty{max-width:120px}
    .btn-qty{width:36px;height:36px;font-size:16px}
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
  <?php foreach ($consignado['itens'] ?? [] as $it): ?>
  <div class="prod-card">
    <div class="prod-header">
      <?php if ($it['imagem_id']): ?>
        <img src="<?= $baseUrl ?>/api.php?a=prod_arq&op=ver&id=<?= $it['imagem_id'] ?>" alt="<?= htmlspecialchars($it['produto_nome']) ?>" class="prod-img">
      <?php endif ?>
      <div class="prod-name"><?= htmlspecialchars($it['produto_nome']) ?><?= $it['id'] ? ' <small class="prod-id" style="color:#888">(#'.htmlspecialchars($it['id']).')</small>' : '' ?></div>
    </div>
    <div class="prod-info">
      <div class="prod-col"><label>Qtd Vendido</label><span class="val"><?= (int) $it['qtd_vendida'] ?></span></div>
      <div class="prod-col"><label>Estoque / Restante</label><span class="val restante<?= (int) $it['qtd_restante'] <= 0 ? ' negativo' : '' ?>"><?= (int) $it['qtd_restante'] ?></span></div>
      <div class="prod-col"><label>Valor Unit.</label><span class="val valor">R$ <?= number_format((float) $it['preco_unit'], 2, ',', '.') ?></span></div>
    </div>
    <div class="prod-qty">
      <label>Qtd</label>
      <button type="button" class="btn-qty" onclick="adicionarQtd(<?= (int) $it['id'] ?>, -1)">−</button>
      <input type="number" class="qty" name="itens[<?= (int) $it['id'] ?>][qtd]" min="0" max="<?= (int) $it['qtd_restante'] ?>" value="0" data-id="<?= (int) $it['id'] ?>" data-max="<?= (int) $it['qtd_restante'] ?>">
      <button type="button" class="btn-qty" onclick="adicionarQtd(<?= (int) $it['id'] ?>, 1)">+</button>
    </div>
  </div>
  <?php endforeach; ?>
  <input type="hidden" name="token" value="<?= htmlspecialchars($consignado['token']) ?>">
  <button type="submit" class="btn" id="btnConfirmar">Confirmar venda</button>
  </form>
  <div class="totals">
    <div class="total"><span class="label">Valor total do consignado:</span> <span class="value">R$ <?= number_format((float) $consignado['valor_total'], 2, ',', '.') ?></span></div>
    <div class="total"><span class="label">Valor já vendido:</span> <span class="value">R$ <?= number_format((float) $consignado['valor_vendido'], 2, ',', '.') ?></span></div>
    <div class="total"><span class="label">Total de itens consignados:</span> <span class="value"><?= (int) $consignado['total_itens_consignados'] ?></span></div>
    <div class="total"><span class="label">Total de itens Vendidos:</span> <span class="value"><?= (int) $consignado['total_itens_vendidos'] ?></span></div>
    <div class="total"><span class="label">Total de itens Devolvidos:</span> <span class="value"><?= (int) $consignado['total_itens_devolvidos'] ?></span></div>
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
function adicionarQtd(id, delta){
  const inp = document.querySelector('input.qty[data-id="'+id+'"]');
  if(!inp)return;
  let v = Math.max(0, Math.floor(parseInt(inp.value) || 0)) + delta;
  const max = parseInt(inp.dataset.max) || 0;
  if(v > max) v = max;
  if(v < 0) v = 0;
  inp.value = v;
}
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
