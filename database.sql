-- Unique Formas | Custos 3D  -  estrutura do banco (MySQL 5.7+ / MariaDB 10.3+)
-- Importe este arquivo dentro do banco que voce criou na hospedagem (phpMyAdmin > Importar).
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
  preco_kg DECIMAL(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS produtos (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cliente         VARCHAR(120)  NOT NULL DEFAULT '',
  data_impressao  DATE          NULL,
  nome            VARCHAR(150)  NOT NULL DEFAULT '',
  filamento       VARCHAR(60)   NOT NULL DEFAULT '',
  qtd             INT UNSIGNED  NOT NULL DEFAULT 1,
  gramas          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  horas           DECIMAL(8,2)  NOT NULL DEFAULT 0.00,
  outros          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  preco           DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  obs             VARCHAR(255)  NOT NULL DEFAULT '',
  criado_em       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cliente (cliente),
  KEY idx_data (data_impressao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Dados iniciais (valores da planilha original)
INSERT IGNORE INTO configuracao (id, energia_dia, deprec_dia, taxa_venda, margem_alvo, margem_min)
VALUES (1, 7.00, 15.00, 0, 50, 30);

INSERT INTO filamentos (nome, preco_kg)
SELECT 'PLA', 100.00 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM filamentos);

INSERT INTO produtos (nome, filamento, qtd, gramas, horas, outros, preco, obs)
SELECT 'VITRAL', 'PLA', 10, 102, 8.45, 0, 3.80, 'Importado da planilha' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM produtos);

INSERT INTO produtos (nome, filamento, qtd, gramas, horas, outros, preco, obs)
SELECT 'CHAVEIRO SANDALIA', 'PLA', 10, 28.97, 9.8, 0, 3.50, 'Importado da planilha' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM produtos WHERE nome = 'CHAVEIRO SANDALIA');
