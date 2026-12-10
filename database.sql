-- Unique Formas | Custos 3D - estrutura completa do banco (MySQL 5.7+ / MariaDB 10.3+)
-- Importe este arquivo dentro do banco que voce criou na hospedagem (phpMyAdmin > Importar).
-- Todas as tabelas usadas pelo sistema estao aqui: nao e necessario executar o api.php primeiro.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS configuracao (
  id          TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  energia_dia DECIMAL(10,2) NOT NULL DEFAULT 7.00,
  deprec_dia  DECIMAL(10,2) NOT NULL DEFAULT 15.00,
  taxa_venda  DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  margem_alvo DECIMAL(5,2)  NOT NULL DEFAULT 50.00,
  margem_min  DECIMAL(5,2)  NOT NULL DEFAULT 30.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS filamentos (
  id       INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome     VARCHAR(60)   NOT NULL,
  preco_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  cor      VARCHAR(7)    NOT NULL DEFAULT '#f57c00',
  nome_cor VARCHAR(60)   NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS clientes (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome        VARCHAR(120) NOT NULL,
  telefones   VARCHAR(255) NOT NULL DEFAULT '',
  email       VARCHAR(150) NOT NULL DEFAULT '',
  endereco    VARCHAR(255) NOT NULL DEFAULT '',
  criado_em   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cliente_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS produtos (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo          VARCHAR(12)  NOT NULL DEFAULT '',
  tipo            ENUM('simples','composto') DEFAULT 'simples',
  custo_adicional DECIMAL(10,2) DEFAULT 0.00,
  tipo_baixa      ENUM('montagem','kit_virtual') DEFAULT 'kit_virtual',
  cliente         VARCHAR(120)  NOT NULL DEFAULT '',
  data_impressao  DATE          NULL,
  nome            VARCHAR(150)  NOT NULL DEFAULT '',
  filamento       VARCHAR(60)   NOT NULL DEFAULT '',
  qtd             INT UNSIGNED  NOT NULL DEFAULT 1,
  qtd_pedido      INT UNSIGNED  NOT NULL DEFAULT 0,
  qtd_brinde      INT UNSIGNED  NOT NULL DEFAULT 0,
  gramas          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  horas           DECIMAL(8,2)  NOT NULL DEFAULT 0.00,
  outros          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  preco           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  obs             VARCHAR(255)  NOT NULL DEFAULT '',
  criado_em       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cliente (cliente),
  KEY idx_data (data_impressao),
  KEY idx_codigo (codigo),
  KEY idx_tipo (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS produto_cores (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  produto_id    INT UNSIGNED NOT NULL,
  ordem         INT UNSIGNED NOT NULL DEFAULT 1,
  cor           VARCHAR(7) NOT NULL DEFAULT '#f57c00',
  nome_cor      VARCHAR(60) NOT NULL DEFAULT '',
  gramas        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  criado_em     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_prod_cor (produto_id, ordem),
  KEY idx_pc_produto (produto_id),
  CONSTRAINT fk_pc_produto FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS produto_arquivos (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  produto_id    INT UNSIGNED NOT NULL,
  tipo          ENUM('modelo','imagem') NOT NULL DEFAULT 'modelo',
  nome_original VARCHAR(255) NOT NULL DEFAULT '',
  caminho       VARCHAR(255) NOT NULL DEFAULT '',
  mime          VARCHAR(120) NOT NULL DEFAULT '',
  tamanho       INT UNSIGNED NOT NULL DEFAULT 0,
  criado_em     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pa_produto (produto_id),
  CONSTRAINT fk_pa_produto FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS vendas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tipo ENUM('venda','consignacao','pedido','brinde') NOT NULL DEFAULT 'venda',
  status ENUM('ativa','devolvida','finalizado') NOT NULL DEFAULT 'ativa',
  cliente_id INT UNSIGNED NULL,
  cliente VARCHAR(120) NOT NULL,
  data_operacao DATE NOT NULL,
  obs VARCHAR(255) NOT NULL DEFAULT '',
  forma_pagamento VARCHAR(60) NOT NULL DEFAULT '',
  data_entrega DATETIME NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_vcliente (cliente),
  KEY idx_vdata (data_operacao),
  KEY idx_vcid (cliente_id),
  KEY idx_vtipo (tipo),
  CONSTRAINT fk_v_cli FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Formas de pagamento cadastradas (ex.: Dinheiro, Pix, Cartão, Boleto)
CREATE TABLE IF NOT EXISTS formas_pagamento (
  id    INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome  VARCHAR(60)  NOT NULL,
  ativo TINYINT(1)   NOT NULL DEFAULT 1,
  KEY   idx_fp_ativo (ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS venda_itens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  venda_id INT UNSIGNED NOT NULL,
  produto_id INT UNSIGNED NULL,
  produto_nome VARCHAR(150) NOT NULL DEFAULT '',
  qtd INT UNSIGNED NOT NULL DEFAULT 1,
  preco_unit DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  KEY idx_vi_prod (produto_id),
  CONSTRAINT fk_vi_venda FOREIGN KEY (venda_id) REFERENCES vendas(id) ON DELETE CASCADE,
  CONSTRAINT fk_vi_prod FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS estoque_ajustes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  produto_id INT UNSIGNED NOT NULL,
  data_ajuste DATE NOT NULL,
  qtd INT NOT NULL,
  motivo VARCHAR(255) NOT NULL,
  qtd_pedido INT UNSIGNED NOT NULL DEFAULT 0,
  qtd_brinde INT UNSIGNED NOT NULL DEFAULT 0,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_aj_prod (produto_id),
  CONSTRAINT fk_aj_prod FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS exclusoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  produto_id INT UNSIGNED NULL,
  codigo VARCHAR(12) NOT NULL DEFAULT '',
  nome VARCHAR(150) NOT NULL DEFAULT '',
  qtd INT UNSIGNED NOT NULL DEFAULT 0,
  data_impressao DATE NULL,
  vendas_qtd INT NOT NULL DEFAULT 0,
  motivo VARCHAR(255) NOT NULL,
  excluido_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS historico_exclusoes_vendas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  venda_id INT UNSIGNED NOT NULL,
  tipo ENUM('venda','consignacao','pedido','brinde') NOT NULL DEFAULT 'venda',
  cliente VARCHAR(120) NOT NULL DEFAULT '',
  data_operacao DATE NULL,
  itens_json TEXT NOT NULL DEFAULT '',
  motivo VARCHAR(255) NOT NULL,
  excluido_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_hev_venda (venda_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historico diario de vendas para o KPI "Vendas hoje" do painel
CREATE TABLE IF NOT EXISTS kpi_vendas_dia (
  data         DATE NOT NULL PRIMARY KEY,
  valor_vendas DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  qtd_vendas   INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS produto_componentes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  produto_pai VARCHAR(12) NOT NULL DEFAULT '',
  produto_componente VARCHAR(12) NOT NULL DEFAULT '',
  quantidade INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pai (produto_pai),
  KEY idx_comp (produto_componente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS montagens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  produto_pai VARCHAR(12) NOT NULL DEFAULT '',
  quantidade INT UNSIGNED NOT NULL DEFAULT 0,
  data_montagem DATE NOT NULL,
  motivo VARCHAR(255) NOT NULL DEFAULT '',
  custo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pai (produto_pai),
  KEY idx_data (data_montagem)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS montagem_itens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  montagem_id INT UNSIGNED NOT NULL,
  produto_codigo VARCHAR(12) NOT NULL DEFAULT '',
  quantidade INT UNSIGNED NOT NULL DEFAULT 0,
  lote_id INT UNSIGNED NULL,
  KEY idx_mont (montagem_id),
  KEY idx_comp (produto_codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Dados iniciais (valores da planilha original)
INSERT IGNORE INTO configuracao (id, energia_dia, deprec_dia, taxa_venda, margem_alvo, margem_min)
VALUES (1, 7.00, 15.00, 0, 50, 30);

INSERT INTO filamentos (nome, preco_kg, cor, nome_cor)
SELECT 'PLA', 100.00, '#f57c00', '' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM filamentos);

INSERT INTO produtos (codigo, tipo, custo_adicional, tipo_baixa, cliente, data_impressao, nome, filamento, qtd, gramas, horas, outros, preco, obs)
SELECT 'P0001','simples',0,'kit_virtual','',NULL,'VITRAL','PLA',10,102,8.45,0,3.80,'Importado da planilha' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM produtos);

INSERT INTO produtos (codigo, tipo, custo_adicional, tipo_baixa, cliente, data_impressao, nome, filamento, qtd, gramas, horas, outros, preco, obs)
SELECT 'P0002','simples',0,'kit_virtual','',NULL,'CHAVEIRO SANDALIA','PLA',10,28.97,9.8,0,3.50,'Importado da planilha' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM produtos WHERE nome = 'CHAVEIRO SANDALIA');

-- ============================================================
-- Autenticação e gerenciamento de usuários (RBAC)
-- ============================================================

-- Níveis de acesso (funções) criáveis pelo administrador
CREATE TABLE IF NOT EXISTS niveis_acesso (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome         VARCHAR(60)  NOT NULL,
  descricao    VARCHAR(255) NOT NULL DEFAULT '',
  tipo_sistema ENUM('sistema','personalizado') NOT NULL DEFAULT 'personalizado',
  criado_em    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Usuários do sistema (autenticação e RBAC)
CREATE TABLE IF NOT EXISTS usuarios (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome         VARCHAR(120) NOT NULL,
  email        VARCHAR(150) NOT NULL DEFAULT '',
  usuario      VARCHAR(60)  NOT NULL DEFAULT '',
  senha_hash   VARCHAR(255) NOT NULL DEFAULT '',
  nivel_id     INT UNSIGNED NOT NULL DEFAULT 1,
  ativo        TINYINT(1)   NOT NULL DEFAULT 1,
  ultimo_acesso DATETIME    NULL,
  criado_em    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_usuario (usuario),
  UNIQUE KEY uq_email (email),
  KEY idx_nivel (nivel_id),
  CONSTRAINT fk_u_nivel FOREIGN KEY (nivel_id) REFERENCES niveis_acesso(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Matriz de permissões por nível de acesso (módulo × operação)
CREATE TABLE IF NOT EXISTS permissoes (
  nivel_id INT UNSIGNED NOT NULL,
  modulo   VARCHAR(40) NOT NULL,
  ver      TINYINT(1) NOT NULL DEFAULT 0,
  criar    TINYINT(1) NOT NULL DEFAULT 0,
  editar   TINYINT(1) NOT NULL DEFAULT 0,
  excluir  TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (nivel_id, modulo),
  KEY idx_p_mod (modulo),
  CONSTRAINT fk_p_nivel FOREIGN KEY (nivel_id) REFERENCES niveis_acesso(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Log de atividades administrativas
CREATE TABLE IF NOT EXISTS log_atividades (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NULL,
  acao      VARCHAR(60) NOT NULL DEFAULT '',
  detalhe   VARCHAR(255) NOT NULL DEFAULT '',
  ip        VARCHAR(45) NOT NULL DEFAULT '',
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_la_usuario (usuario_id),
  KEY idx_la_data (criado_em),
  CONSTRAINT fk_la_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed: nível Administrador
INSERT INTO niveis_acesso (nome, descricao, tipo_sistema)
SELECT 'Administrador', 'Acesso completo ao sistema, incluindo gerenciamento de usuários e configurações.', 'sistema' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM niveis_acesso WHERE nome='Administrador');

-- Seed: usuário admin inicial. SENHA HASHEADA = 'password' (exemplo da documentação do PHP).
-- TROQUE esta senha após o primeiro acesso, conforme orientado no LEIA-ME.
INSERT INTO usuarios (nome, email, usuario, senha_hash, nivel_id, ativo)
SELECT 'Administrador', 'admin@uniqueformas.local', 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM usuarios WHERE usuario='admin');

-- Seed: permissões completas do Administrador em todos os módulos
INSERT INTO permissoes (nivel_id, modulo, ver, criar, editar, excluir)
SELECT na.id, m.modulo, 1, 1, 1, 1
FROM niveis_acesso na
JOIN (
  SELECT 'dashboard' AS modulo UNION ALL SELECT 'produtos' UNION ALL SELECT 'pedidos'
  UNION ALL SELECT 'clientes' UNION ALL SELECT 'estoque' UNION ALL SELECT 'producao'
  UNION ALL SELECT 'financeiro' UNION ALL SELECT 'relatorios'
  UNION ALL SELECT 'configuracoes' UNION ALL SELECT 'usuarios'
) m ON na.nome = 'Administrador'
WHERE NOT EXISTS (SELECT 1 FROM permissoes p WHERE p.nivel_id = na.id AND p.modulo = m.modulo);

-- Controle de tentativas de login (rate limit por IP + usuário)
CREATE TABLE IF NOT EXISTS tentativas_login (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  identificador VARCHAR(120) NOT NULL,
  tentativas    INT UNSIGNED NOT NULL DEFAULT 0,
  bloqueio_ate  DATETIME NULL,
  ultimo_em     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_identificador (identificador),
  KEY idx_bloqueio (bloqueio_ate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
