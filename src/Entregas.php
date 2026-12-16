<?php

/**
 * Regras do controle de entregas.
 *
 * O ponto principal: pedido entregue ou cancelado é ponto final.
 * Se a entrega deu errado, cancela-se com motivo e cria-se outro pedido —
 * assim o histórico mostra o que aconteceu, em vez de o pedido "voltar"
 * para pendente e ninguém saber o porquê.
 */
class Entregas
{
    public const STATUS = [
        'pendente'  => 'Pendente',
        'saiu'      => 'Saiu para entrega',
        'entregue'  => 'Entregue',
        'cancelado' => 'Cancelado',
    ];

    public const PAGAMENTOS = [
        'dinheiro' => 'Dinheiro',
        'pix'      => 'Pix',
        'fiado'    => 'Fiado',
    ];

    // Para onde cada status pode ir.
    private const TRANSICOES = [
        'pendente'  => ['saiu', 'cancelado'],
        'saiu'      => ['entregue', 'cancelado'],
        'entregue'  => [],
        'cancelado' => [],
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function entregadores(bool $somenteAtivos = false): array
    {
        $sql = 'SELECT * FROM entregadores'
             . ($somenteAtivos ? ' WHERE ativo = 1' : '')
             . ' ORDER BY ativo DESC, nome';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function adicionarEntregador(string $nome, ?string $telefone): ?string
    {
        // Dois entregadores com o mesmo nome viram confusão na prestação.
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM entregadores WHERE nome = ?');
        $stmt->execute([$nome]);
        if ($stmt->fetchColumn() > 0) {
            return 'Já existe um entregador com esse nome. Se for outra pessoa, diferencie (ex.: Carlos (moto) e Carlos (carro)).';
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO entregadores (nome, telefone) VALUES (?, ?)'
        );
        $stmt->execute([$nome, $telefone ?: null]);
        return null;
    }

    public function alternarEntregador(int $id): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE entregadores SET ativo = 1 - ativo WHERE id = ?'
        );
        $stmt->execute([$id]);
    }

    public function pedido(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, e.nome AS entregador_nome
               FROM pedidos p
               LEFT JOIN entregadores e ON e.id = p.entregador_id
              WHERE p.id = ?'
        );
        $stmt->execute([$id]);
        $pedido = $stmt->fetch();
        return $pedido ?: null;
    }

    public function historico(int $pedidoId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM pedido_historico WHERE pedido_id = ? ORDER BY id'
        );
        $stmt->execute([$pedidoId]);
        return $stmt->fetchAll();
    }

    /**
     * Lista pedidos com filtro opcional de status, dia e busca
     * (cliente, endereço ou bairro).
     */
    public function pedidos(?string $status, ?string $dia, string $busca): array
    {
        $where = [];
        $params = [];

        if ($status !== null && isset(self::STATUS[$status])) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        if ($dia !== null) {
            $where[] = 'DATE(p.criado_em) = ?';
            $params[] = $dia;
        }
        if ($busca !== '') {
            $termo = '%' . escaparLike($busca) . '%';
            $where[] = '(p.cliente LIKE ? OR p.endereco LIKE ? OR p.bairro LIKE ?)';
            array_push($params, $termo, $termo, $termo);
        }

        $sql = 'SELECT p.*, e.nome AS entregador_nome
                  FROM pedidos p
                  LEFT JOIN entregadores e ON e.id = p.entregador_id'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY FIELD(p.status, \'pendente\', \'saiu\', \'entregue\', \'cancelado\'),
                          p.criado_em DESC
                 LIMIT 200';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Contadores e valores do dia, para a tela inicial. */
    public function resumoDoDia(string $dia): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT status, COUNT(*) AS qtd, COALESCE(SUM(valor), 0) AS total
               FROM pedidos
              WHERE DATE(criado_em) = ?
              GROUP BY status'
        );
        $stmt->execute([$dia]);

        $resumo = [];
        foreach (self::STATUS as $status => $_) {
            $resumo[$status] = ['qtd' => 0, 'total' => 0.0];
        }
        foreach ($stmt->fetchAll() as $linha) {
            $resumo[$linha['status']] = [
                'qtd'   => (int) $linha['qtd'],
                'total' => (float) $linha['total'],
            ];
        }
        return $resumo;
    }

    public function criarPedido(array $dados): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO pedidos
                    (cliente, telefone, endereco, bairro, itens, valor,
                     forma_pagamento, troco_para, entregador_id, observacao)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $dados['cliente'], $dados['telefone'] ?: null,
                $dados['endereco'], $dados['bairro'] ?: null,
                $dados['itens'], $dados['valor'], $dados['forma_pagamento'],
                $dados['troco_para'], $dados['entregador_id'],
                $dados['observacao'] ?: null,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->registrar($id, null, 'pendente', 'Pedido criado');
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Editar só faz sentido enquanto o pedido não saiu da loja. */
    public function editarPedido(int $id, array $dados): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE pedidos
                SET cliente = ?, telefone = ?, endereco = ?, bairro = ?,
                    itens = ?, valor = ?, forma_pagamento = ?, troco_para = ?,
                    entregador_id = ?, observacao = ?
              WHERE id = ? AND status = \'pendente\''
        );
        $stmt->execute([
            $dados['cliente'], $dados['telefone'] ?: null,
            $dados['endereco'], $dados['bairro'] ?: null,
            $dados['itens'], $dados['valor'], $dados['forma_pagamento'],
            $dados['troco_para'], $dados['entregador_id'],
            $dados['observacao'] ?: null, $id,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Muda o status respeitando as transições permitidas.
     * Devolve mensagem de erro, ou null se deu certo.
     */
    public function mudarStatus(int $id, string $novo, ?int $entregadorId, ?string $motivo): ?string
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM pedidos WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $pedido = $stmt->fetch();
            if (!$pedido) {
                $this->pdo->rollBack();
                return 'Pedido não encontrado.';
            }

            $atual = $pedido['status'];
            if (!in_array($novo, self::TRANSICOES[$atual] ?? [], true)) {
                $this->pdo->rollBack();
                return 'Pedido ' . mb_strtolower(self::STATUS[$atual])
                     . ' não pode virar ' . mb_strtolower(self::STATUS[$novo] ?? $novo) . '.';
            }

            if ($novo === 'saiu') {
                // Quem sai para entregar precisa estar definido.
                $entregadorId = $entregadorId ?: ($pedido['entregador_id'] ? (int) $pedido['entregador_id'] : null);
                if ($entregadorId === null) {
                    $this->pdo->rollBack();
                    return 'Escolha o entregador antes de marcar como saiu.';
                }
                if (!$this->entregadorAtivo($entregadorId)) {
                    $this->pdo->rollBack();
                    return 'Esse entregador não existe ou está inativo.';
                }
            }
            // Só quem sai para entregar pode trocar o entregador do pedido.
            // Confirmar entrega ou cancelar não muda quem entregou.
            if ($novo !== 'saiu') {
                $entregadorId = null;
            }
            if ($novo === 'cancelado' && trim((string) $motivo) === '') {
                $this->pdo->rollBack();
                return 'Informe o motivo do cancelamento.';
            }

            $stmt = $this->pdo->prepare(
                'UPDATE pedidos
                    SET status = ?,
                        entregador_id = COALESCE(?, entregador_id),
                        entregue_em = IF(? = \'entregue\', NOW(), entregue_em),
                        motivo_cancelamento = IF(? = \'cancelado\', ?, motivo_cancelamento)
                  WHERE id = ?'
            );
            $stmt->execute([$novo, $entregadorId, $novo, $novo, $motivo, $id]);

            $detalhe = match ($novo) {
                'saiu'      => 'Saiu com ' . $this->nomeEntregador($entregadorId),
                'entregue'  => 'Entrega confirmada',
                'cancelado' => 'Cancelado: ' . trim((string) $motivo),
                default     => self::STATUS[$novo],
            };
            $this->registrar($id, $atual, $novo, $detalhe);
            $this->pdo->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Prestação de contas do dia: por entregador, quanto ele entregou
     * em cada forma de pagamento. O que ele tem que trazer de volta
     * para a loja é o dinheiro (Pix cai na conta e fiado fica na caderneta).
     * O troco que ele levou sai da loja e volta junto, então é mostrado
     * separado para conferir.
     */
    public function prestacao(string $dia): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.id, e.nome,
                    COUNT(p.id) AS entregas,
                    COALESCE(SUM(IF(p.forma_pagamento = \'dinheiro\', p.valor, 0)), 0) AS dinheiro,
                    COALESCE(SUM(IF(p.forma_pagamento = \'pix\', p.valor, 0)), 0) AS pix,
                    COALESCE(SUM(IF(p.forma_pagamento = \'fiado\', p.valor, 0)), 0) AS fiado,
                    COALESCE(SUM(IF(p.forma_pagamento = \'dinheiro\' AND p.troco_para > p.valor,
                                    p.troco_para - p.valor, 0)), 0) AS troco_levado
               FROM entregadores e
               JOIN pedidos p ON p.entregador_id = e.id
                             AND p.status = \'entregue\'
                             AND DATE(p.entregue_em) = ?
              GROUP BY e.id, e.nome
              ORDER BY e.nome'
        );
        $stmt->execute([$dia]);
        return $stmt->fetchAll();
    }

    private function registrar(int $pedidoId, ?string $de, string $para, ?string $detalhe): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO pedido_historico (pedido_id, status_anterior, status_novo, detalhe)
             VALUES (?, ?, ?, ?)'
        );
        // A coluna tem 255: detalhe maior é cortado, não quebra o pedido.
        $stmt->execute([$pedidoId, $de, $para, $detalhe !== null ? mb_substr($detalhe, 0, 255) : null]);
    }

    private function entregadorAtivo(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT ativo FROM entregadores WHERE id = ?');
        $stmt->execute([$id]);
        return (bool) $stmt->fetchColumn();
    }

    private function nomeEntregador(?int $id): string
    {
        if ($id === null) {
            return 'entregador';
        }
        $stmt = $this->pdo->prepare('SELECT nome FROM entregadores WHERE id = ?');
        $stmt->execute([$id]);
        return (string) ($stmt->fetchColumn() ?: 'entregador');
    }
}
