-- Garante UTF-8 na importação mesmo se o cliente MySQL/MariaDB
-- estiver com charset padrão latin1 (senão os acentos dos
-- exemplos entram duplicados: "Pão" vira "PÃ£o").
SET NAMES utf8mb4;

-- Controle de entregas — banco MySQL/MariaDB
-- Importe com: mysql -u root -p controle_entregas < database.sql
-- Pode importar de novo sem duplicar os exemplos.

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS entregadores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    telefone VARCHAR(20) NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pedidos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente VARCHAR(80) NOT NULL,
    telefone VARCHAR(20) NULL,
    endereco VARCHAR(160) NOT NULL,
    bairro VARCHAR(60) NULL,
    itens VARCHAR(255) NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    forma_pagamento ENUM('dinheiro','pix','fiado') NOT NULL DEFAULT 'dinheiro',
    troco_para DECIMAL(10,2) NULL,
    entregador_id INT UNSIGNED NULL,
    status ENUM('pendente','saiu','entregue','cancelado') NOT NULL DEFAULT 'pendente',
    observacao VARCHAR(255) NULL,
    motivo_cancelamento VARCHAR(255) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    entregue_em DATETIME NULL,
    CONSTRAINT ck_pedido_valor CHECK (valor > 0),
    CONSTRAINT ck_pedido_troco CHECK (troco_para IS NULL OR troco_para >= 0),
    CONSTRAINT fk_pedido_entregador FOREIGN KEY (entregador_id)
        REFERENCES entregadores (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Toda mudança de status fica registrada aqui: quem mexeu, quando e por quê.
CREATE TABLE IF NOT EXISTS pedido_historico (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    status_anterior VARCHAR(20) NULL,
    status_novo VARCHAR(20) NOT NULL,
    detalhe VARCHAR(255) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_historico_pedido FOREIGN KEY (pedido_id)
        REFERENCES pedidos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Usuário de teste: dono@exemplo.com / entrega123 (troque em uso real)
INSERT IGNORE INTO usuarios (id, nome, email, senha) VALUES
(1, 'Dono da loja', 'dono@exemplo.com',
 '$2y$10$h9bV9zTenJ/KGjWo86qZh.ie0QL6smqQuIMzVLGyIBddNnDx0J1lq');

INSERT IGNORE INTO entregadores (id, nome, telefone) VALUES
(1, 'Carlos (moto)', '87 98100-1122'),
(2, 'Júnior (bicicleta)', '87 98100-3344');

-- Pedidos de exemplo de hoje, para a tela inicial já mostrar alguma coisa.
INSERT IGNORE INTO pedidos
(id, cliente, telefone, endereco, bairro, itens, valor, forma_pagamento,
 troco_para, entregador_id, status, observacao, criado_em, entregue_em) VALUES
(1, 'Dona Maria do Socorro', '87 98111-2233', 'Rua das Flores, 123', 'Centro',
 '1 botijão de gás 13kg', 115.00, 'dinheiro', 150.00, 1, 'entregue',
 'Portão azul, chamar no interfone', NOW() - INTERVAL 3 HOUR, NOW() - INTERVAL 2 HOUR),
(2, 'Seu Antônio Ferreira', '87 98122-4455', 'Av. Santo Antônio, 412', 'Santo Antônio',
 '2 galões de água 20L', 28.00, 'pix', NULL, 1, 'entregue',
 NULL, NOW() - INTERVAL 2 HOUR, NOW() - INTERVAL 1 HOUR),
(3, 'Padaria Pão Dourado', '87 3761-0000', 'Rua Quinze de Novembro, 230', 'Centro',
 '1 botijão de gás 13kg + 1 galão de água', 129.00, 'fiado', NULL, 2, 'saiu',
 'Entregar na porta dos fundos', NOW() - INTERVAL 40 MINUTE, NULL),
(4, 'Dona Cleide Santos', '87 98133-6677', 'Rua do Comércio, 57', 'Boa Vista',
 '1 botijão de gás 13kg', 115.00, 'dinheiro', 120.00, NULL, 'pendente',
 'Cliente só chega depois das 17h', NOW() - INTERVAL 15 MINUTE, NULL),
(5, 'Restaurante Sabor da Terra', '87 98144-8899', 'Rodovia PE-218, km 2', 'Zona rural',
 '3 botijões de gás 13kg', 345.00, 'pix', NULL, 1, 'pendente',
 'Ligar antes de sair da loja', NOW() - INTERVAL 5 MINUTE, NULL);

INSERT IGNORE INTO pedido_historico (id, pedido_id, status_anterior, status_novo, detalhe, criado_em) VALUES
(1, 1, NULL, 'pendente', 'Pedido criado', NOW() - INTERVAL 3 HOUR),
(2, 1, 'pendente', 'saiu', 'Saiu com Carlos (moto)', NOW() - INTERVAL 150 MINUTE),
(3, 1, 'saiu', 'entregue', 'Entrega confirmada', NOW() - INTERVAL 2 HOUR),
(4, 2, NULL, 'pendente', 'Pedido criado', NOW() - INTERVAL 2 HOUR),
(5, 2, 'pendente', 'saiu', 'Saiu com Carlos (moto)', NOW() - INTERVAL 90 MINUTE),
(6, 2, 'saiu', 'entregue', 'Entrega confirmada', NOW() - INTERVAL 1 HOUR),
(7, 3, NULL, 'pendente', 'Pedido criado', NOW() - INTERVAL 40 MINUTE),
(8, 3, 'pendente', 'saiu', 'Saiu com Júnior (bicicleta)', NOW() - INTERVAL 20 MINUTE),
(9, 4, NULL, 'pendente', 'Pedido criado', NOW() - INTERVAL 15 MINUTE),
(10, 5, NULL, 'pendente', 'Pedido criado', NOW() - INTERVAL 5 MINUTE);
