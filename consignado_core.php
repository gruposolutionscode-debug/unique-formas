<?php
// Nucleo compartilhado do consignado (fonte unica de regra).
// Incluido por api.php e por consignado_cliente.php — sem executar nada na inclusao.

// Venda do consignado pelo cliente (token): unica implementacao.
// $itens: [['id'=>int,'q'=>int], ...] Retorna ['ok'=>bool,'erro'=>string,'valor'=>float,'qtd'=>int,'status'=>int]
function consignadoVenderCliente($db, $token, $itens, $ip = '') {
    if (!function_exists('s')) { // definicoes minimas quando incluido fora do api.php
        function s($v, $len) { preg_match('/^.{0,' . (int) $len . '}/su', trim((string) $v), $m); return $m[0] ?? ''; }
    }
    if (!function_exists('n')) {
        function n($v, $max = 99999999) { return max(0, min((float) $v, $max)); }
    }
    $token = s($token, 64);
    if ($token === '') return ['ok' => false, 'erro' => 'Token invalido.', 'status' => 401];
    if (!is_array($itens) || count($itens) === 0) return ['ok' => false, 'erro' => 'Informe ao menos um item.', 'status' => 422];
    $st = $db->prepare('SELECT id, numero FROM consignados WHERE token=? AND status="ativo"'); $st->execute([$token]);
    $c = $st->fetch();
    if (!$c) return ['ok' => false, 'erro' => 'Consignado não encontrado ou inativo.', 'status' => 404];
    $consId = (int) $c['id'];
    $db->beginTransaction();
    $totalValor = 0.0; $totalQtd = 0; $confirmouAlgo = false;
    $stVer = $db->prepare('SELECT id, produto_id, qtd_entregue, qtd_vendida, qtd_devolvida, preco_unit FROM consignado_itens WHERE id=? AND consignado_id=? FOR UPDATE');
    $stIns = $db->prepare('INSERT INTO consignado_vendas (consignado_id, consignado_item_id, qtd_vendida, valor, data_hora, ip) VALUES (?,?,?,?,CURRENT_TIMESTAMP,?)');
    $stUpd = $db->prepare('UPDATE consignado_itens SET qtd_vendida=qtd_vendida+? WHERE id=? AND consignado_id=?');
    foreach ($itens as $it) {
        $itemId = (int) ($it['id'] ?? 0);
        $q = (int) n($it['q'] ?? 0, 1000000);
        if (!$itemId || $q <= 0) continue;
        $stVer->execute([$itemId, $consId]); $row = $stVer->fetch();
        if (!$row) continue;
        $qtdRestante = (int) $row['qtd_entregue'] - (int) $row['qtd_vendida'] - (int) ($row['qtd_devolvida'] ?? 0);
        if ($q > $qtdRestante) { $db->rollBack(); return ['ok' => false, 'erro' => 'Quantidade excede o disponível para o item #' . $itemId . ' (restante: ' . $qtdRestante . ').', 'status' => 409]; }
        $pu = (float) $row['preco_unit'];
        $stIns->execute([$consId, $itemId, $q, (float) $q * $pu, $ip]);
        $stUpd->execute([$q, $itemId, $consId]);
        // Baixa SOMENTE se o consignado nao tiver saido do estoque na criacao
        // (consignados antigos, criados antes da baixa ao consignar).
        if ($row['produto_id'] !== null && $row['produto_id'] !== '') {
            $stm = $db->prepare('SELECT COUNT(*) FROM estoque_ajustes WHERE produto_id=? AND motivo=?');
            $stm->execute([(int) $row['produto_id'], 'Consignado ' . $c['numero']]);
            if ((int) $stm->fetchColumn() === 0) {
                $db->prepare('INSERT INTO estoque_ajustes (produto_id, data_ajuste, qtd, motivo) VALUES (?, CURDATE(), ?, ?)')
                    ->execute([(int) $row['produto_id'], -$q, 'Venda consignado ' . $c['numero']]);
            }
        }
        $totalValor += (float) $q * $pu;
        $totalQtd += $q;
        $confirmouAlgo = true;
    }
    if (!$confirmouAlgo) { $db->rollBack(); return ['ok' => false, 'erro' => 'Nenhum item válido para venda.', 'status' => 422]; }
    $db->prepare('UPDATE consignados SET valor_vendido = valor_vendido + ? WHERE id=?')->execute([$totalValor, $consId]);
    $db->prepare('INSERT INTO consignado_notificacoes (consignado_id, tipo, lida) VALUES (?, \'nova_venda\', 0)')->execute([$consId]);
    // Se todos os itens foram totalmente vendidos (descontando devolvidos), marca como concluido
    $stCheck = $db->prepare('SELECT COUNT(*) AS pend FROM consignado_itens WHERE consignado_id=? AND qtd_vendida < (qtd_entregue-qtd_devolvida)');
    $stCheck->execute([$consId]);
    if ((int) $stCheck->fetchColumn() === 0) {
        $db->prepare('UPDATE consignados SET status=\'concluido\' WHERE id=?')->execute([$consId]);
    }
    $db->commit();
    if (!empty($GLOBALS['CONS_CORE_LOG'])) { $GLOBALS['CONS_CORE_LOG']($c['numero']); }
    return ['ok' => true, 'erro' => '', 'valor' => $totalValor, 'qtd' => $totalQtd];
}
