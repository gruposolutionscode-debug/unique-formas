-- Tabelas do módulo Gestão de Consignados
-- Não altera tabelas existentes.

CREATE TABLE IF NOT EXISTS consignados (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  numero VARCHAR(20) NOT NULL UNIQUE,
  cliente_id INT UNSIGNED NULL,
  cliente_nome VARCHAR(120) NOT NULL DEFAULT '',
  status ENUM('ativo','concluido','cancelado') NOT NULL DEFAULT 'ativo',
  token VARCHAR(64) NOT NULL UNIQUE,
  data_criacao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  valor_total DECIMAL(10,2) NOT NULL DEFAULT 0,
  valor_vendido DECIMAL(10,2) NOT NULL DEFAULT 0,
  observacao VARCHAR(255) NOT NULL DEFAULT '',
  KEY idx_cons_numero (numero),
  KEY idx_cons_token (token),
  KEY idx_cons_status (status),
  KEY idx_cons_cliente (cliente_id),
  CONSTRAINT fk_cons_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS consignado_itens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consignado_id INT UNSIGNED NOT NULL,
  produto_id INT UNSIGNED NULL,
  produto_nome VARCHAR(150) NOT NULL DEFAULT '',
  qtd_entregue INT UNSIGNED NOT NULL DEFAULT 0,
  qtd_vendida INT UNSIGNED NOT NULL DEFAULT 0,
  qtd_devolvida INT UNSIGNED NOT NULL DEFAULT 0,
  preco_unit DECIMAL(10,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  KEY idx_ci_consignado (consignado_id),
  KEY idx_ci_produto (produto_id),
  CONSTRAINT fk_ci_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE,
  CONSTRAINT fk_ci_produto FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS consignado_vendas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consignado_id INT UNSIGNED NOT NULL,
  consignado_item_id INT UNSIGNED NOT NULL,
  qtd_vendida INT UNSIGNED NOT NULL DEFAULT 0,
  valor DECIMAL(10,2) NOT NULL DEFAULT 0,
  data_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  KEY idx_cv_consignado (consignado_id),
  KEY idx_cv_item (consignado_item_id),
  CONSTRAINT fk_cv_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE,
  CONSTRAINT fk_cv_item FOREIGN KEY (consignado_item_id) REFERENCES consignado_itens(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS consignado_notificacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consignado_id INT UNSIGNED NOT NULL,
  tipo ENUM('nova_venda','estoque_baixo','concluido') NOT NULL DEFAULT 'nova_venda',
  lida TINYINT(1) NOT NULL DEFAULT 0,
  data_criacao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cn_consignado (consignado_id),
  KEY idx_cn_lida (lida),
  CONSTRAINT fk_cn_consignado FOREIGN KEY (consignado_id) REFERENCES consignados(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
