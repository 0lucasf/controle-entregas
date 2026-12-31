<?php
/**
 * Testes funcionais, de concorrência e de precisão contra um
 * MariaDB/MySQL real e descartável, com database.sql importado.
 *
 * Uso:
 *   TEST_DSN='mysql:host=127.0.0.1;dbname=controle_entregas;charset=utf8mb4' \
 *   TEST_USER=root TEST_PASS=root php tests/integracao.php
 *
 * Dados fictícios com prefixo TESTE-; apaga tudo no fim.
 */
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Entregas.php';

function conectarTeste(): PDO
{
    $dsn = getenv('TEST_DSN') ?: '';
    if ($dsn === '') {
        fwrite(STDERR, "Defina TEST_DSN (banco descartável com database.sql importado).\n");
        exit(2);
    }
    return new PDO($dsn, getenv('TEST_USER') ?: 'root', getenv('TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

// Trabalhador: mudança de status disputada entre dois processos.
// worker <pedido_id> <novo_status> <entregador_id|0> <motivo>
if (($argv[1] ?? '') === 'worker') {
    $erro = (new Entregas(conectarTeste()))->mudarStatus(
        (int) $argv[2], $argv[3],
        (int) $argv[4] > 0 ? (int) $argv[4] : null,
        $argv[5] ?? null
    );
    echo $erro === null ? "OK\n" : "ERRO: $erro\n";
    exit(0);
}

$falhas = 0;
$total = 0;
function caso(string $nome, bool $ok): void
{
    global $falhas, $total;
    $total++;
    if (!$ok) {
        $falhas++;
    }
    echo ($ok ? 'ok   ' : 'FALHA') . " - $nome\n";
}

// --- Precisão monetária na leitura do formulário ----------------------
caso('valor "1.234,56" lê 1234.56', lerValor('1.234,56') === 1234.56);
caso('valor malformado "1.2.3,45" é recusado (antes virava 123.45)',
    lerValor('1.2.3,45') === null);
caso('valor malformado "12.34,56" é recusado', lerValor('12.34,56') === null);
caso('acima do DECIMAL(10,2) é recusado', lerValor('100.000.000,00') === null);

$db = conectarTeste();
$entregas = new Entregas($db);

try {
    caso('usuário de exemplo entra com a senha documentada', (function () use ($db) {
        $hash = $db->query("SELECT senha FROM usuarios WHERE email = 'dono@exemplo.com'")->fetchColumn();
        return $hash && password_verify('entrega123', $hash)
            && !password_verify('errada', $hash);
    })());

    $db->exec("DELETE FROM pedidos WHERE cliente LIKE 'TESTE-%'");
    $db->exec("DELETE FROM entregadores WHERE nome LIKE 'TESTE-%'");
    caso('entregador com nome repetido é recusado', (function () use ($entregas) {
        $entregas->adicionarEntregador('TESTE-Entregador', null);
        return $entregas->adicionarEntregador('TESTE-Entregador', null) !== null;
    })());
    $entregadorId = (int) $db->query(
        "SELECT id FROM entregadores WHERE nome = 'TESTE-Entregador'"
    )->fetchColumn();

    $pedido = [
        'cliente' => 'TESTE-Cliente', 'telefone' => null,
        'endereco' => 'Rua de Teste, 1', 'bairro' => 'Centro',
        'itens' => '1 item de teste', 'valor' => 115.00,
        'forma_pagamento' => 'dinheiro', 'troco_para' => 150.00,
        'entregador_id' => null, 'observacao' => null,
    ];
    $id = $entregas->criarPedido($pedido);
    caso('pedido nasce pendente com histórico de criação',
        $entregas->pedido($id)['status'] === 'pendente'
        && count($entregas->historico($id)) === 1);

    caso('pendente não pula direto para entregue',
        $entregas->mudarStatus($id, 'entregue', $entregadorId, null) !== null
        && $entregas->pedido($id)['status'] === 'pendente');
    caso('sair sem entregador é recusado',
        $entregas->mudarStatus($id, 'saiu', null, null) !== null);
    caso('cancelar sem motivo é recusado e nada muda (rollback)',
        $entregas->mudarStatus($id, 'cancelado', null, '  ') !== null
        && $entregas->pedido($id)['status'] === 'pendente'
        && count($entregas->historico($id)) === 1);

    caso('saiu com entregador ativo registra no histórico',
        $entregas->mudarStatus($id, 'saiu', $entregadorId, null) === null
        && $entregas->pedido($id)['status'] === 'saiu');
    caso('pedido que saiu não pode ser editado',
        $entregas->editarPedido($id, $pedido) === false);

    $antes = $entregas->prestacao(date('Y-m-d'));
    $linhaAntes = null;
    foreach ($antes as $l) {
        if ((int) $l['id'] === $entregadorId) {
            $linhaAntes = $l;
        }
    }
    caso('entregar marca entregue_em e entra na prestação (dinheiro + troco)',
        $entregas->mudarStatus($id, 'entregue', null, null) === null
        && $entregas->pedido($id)['entregue_em'] !== null
        && (function () use ($entregas, $entregadorId, $linhaAntes) {
            foreach ($entregas->prestacao(date('Y-m-d')) as $l) {
                if ((int) $l['id'] === $entregadorId) {
                    $dinheiro = (float) $l['dinheiro'] - (float) ($linhaAntes['dinheiro'] ?? 0);
                    $troco = (float) $l['troco_levado'] - (float) ($linhaAntes['troco_levado'] ?? 0);
                    return number_format($dinheiro, 2, '.', '') === '115.00'
                        && number_format($troco, 2, '.', '') === '35.00';
                }
            }
            return false;
        })());
    caso('entregue é ponto final: não volta nem cancela',
        $entregas->mudarStatus($id, 'pendente', null, null) !== null
        && $entregas->mudarStatus($id, 'cancelado', null, 'motivo') !== null
        && $entregas->pedido($id)['status'] === 'entregue');

    $historico = $entregas->historico($id);
    caso('histórico conta a história inteira em ordem',
        array_column($historico, 'status_novo') === ['pendente', 'saiu', 'entregue']);

    caso('CHECK do banco recusa pedido de valor zero direto na tabela', (function () use ($db) {
        try {
            $db->exec(
                "INSERT INTO pedidos (cliente, endereco, itens, valor)
                 VALUES ('TESTE-direto', 'Rua X', 'item', 0)"
            );
            return false;
        } catch (PDOException) {
            return true;
        }
    })());

    // --- Concorrência: entregar x cancelar o mesmo pedido "saiu" ------
    $id2 = $entregas->criarPedido(array_merge($pedido, ['cliente' => 'TESTE-Disputa']));
    $entregas->mudarStatus($id2, 'saiu', $entregadorId, null);
    $processos = [];
    foreach ([['entregue', '0', ''], ['cancelado', '0', 'cliente desistiu']] as $args) {
        $proc = proc_open(
            array_merge([PHP_BINARY, __FILE__, 'worker', (string) $id2], $args),
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $processos[] = [$proc, $pipes];
    }
    $saidas = [];
    foreach ($processos as [$proc, $pipes]) {
        $saidas[] = trim(stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
    }
    $final = $entregas->pedido($id2)['status'];
    $mudancas = array_column($entregas->historico($id2), 'status_novo');
    caso('entregar x cancelar simultâneos: só um vence e o histórico bate',
        count(array_filter($saidas, fn ($s) => $s === 'OK')) === 1
        && in_array($final, ['entregue', 'cancelado'], true)
        && end($mudancas) === $final
        && count($mudancas) === 3);
} finally {
    $db->exec("DELETE FROM pedidos WHERE cliente LIKE 'TESTE-%'");
    $db->exec("DELETE FROM entregadores WHERE nome LIKE 'TESTE-%'");
}

echo "\n$total casos, $falhas falha(s)\n";
exit($falhas === 0 ? 0 : 1);
