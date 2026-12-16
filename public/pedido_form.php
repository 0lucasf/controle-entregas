<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Entregas.php';
iniciarSessao();
exigirLogin();

$entregas = new Entregas(conectar());
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$pedido = $id ? $entregas->pedido($id) : null;

if ($id && !$pedido) {
    http_response_code(404);
    exit('Pedido não encontrado.');
}
if ($pedido && $pedido['status'] !== 'pendente') {
    recado('Pedido que já saiu não pode ser editado. Cancele com motivo e crie outro, se precisar.');
    header('Location: pedido.php?id=' . $id);
    exit;
}

// Valores iniciais: do pedido (edição) ou vazios (novo).
$valores = [
    'cliente' => $pedido['cliente'] ?? '',
    'telefone' => $pedido['telefone'] ?? '',
    'endereco' => $pedido['endereco'] ?? '',
    'bairro' => $pedido['bairro'] ?? '',
    'itens' => $pedido['itens'] ?? '',
    'valor' => $pedido ? valorCampo((float) $pedido['valor']) : '',
    'forma_pagamento' => $pedido['forma_pagamento'] ?? 'dinheiro',
    'troco_para' => $pedido ? valorCampo($pedido['troco_para'] !== null ? (float) $pedido['troco_para'] : null) : '',
    'entregador_id' => $pedido['entregador_id'] ?? '',
    'observacao' => $pedido['observacao'] ?? '',
];
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    if (!$id && !consumirTokenFormulario('novo_pedido')) {
        recado('Esse pedido já foi enviado (clique duplo?). Confira na lista antes de criar de novo.');
        header('Location: pedidos.php');
        exit;
    }
    foreach (array_keys($valores) as $campo) {
        $valores[$campo] = trim(texto($_POST[$campo] ?? ''));
    }

    if ($valores['cliente'] === '') {
        $erros[] = 'Informe o nome do cliente.';
    }
    if (mb_strlen($valores['cliente']) > 80 || mb_strlen($valores['endereco']) > 160
        || mb_strlen($valores['itens']) > 255 || mb_strlen($valores['observacao']) > 255
        || mb_strlen($valores['telefone']) > 20 || mb_strlen($valores['bairro']) > 60) {
        $erros[] = 'Algum campo ficou longo demais. Encurte e tente de novo.';
    }
    if ($valores['endereco'] === '') {
        $erros[] = 'Informe o endereço de entrega.';
    }
    if ($valores['itens'] === '') {
        $erros[] = 'Informe o que vai ser entregue.';
    }

    $valor = lerValor($valores['valor']);
    if ($valor === null || $valor <= 0) {
        $erros[] = 'Informe um valor válido maior que zero (ex.: 115,00).';
    }
    if (!isset(Entregas::PAGAMENTOS[$valores['forma_pagamento']])) {
        $erros[] = 'Forma de pagamento inválida.';
    }

    $trocoPara = null;
    if ($valores['forma_pagamento'] === 'dinheiro' && $valores['troco_para'] !== '') {
        $trocoPara = lerValor($valores['troco_para']);
        if ($trocoPara === null) {
            $erros[] = 'Troco para quanto? Informe um valor válido (ex.: 150,00).';
        } elseif ($valor !== null && $trocoPara < $valor) {
            $erros[] = 'O troco é para um valor menor que o do pedido — confira.';
        }
    }

    $entregadorId = null;
    if ($valores['entregador_id'] !== '') {
        $entregadorId = filter_var($valores['entregador_id'], FILTER_VALIDATE_INT) ?: null;
        $ativos = array_column($entregas->entregadores(true), 'id');
        if ($entregadorId === null || !in_array($entregadorId, array_map('intval', $ativos), true)) {
            $erros[] = 'Entregador inválido.';
        }
    }

    if (!$erros) {
        $dados = [
            'cliente' => $valores['cliente'],
            'telefone' => $valores['telefone'],
            'endereco' => $valores['endereco'],
            'bairro' => $valores['bairro'],
            'itens' => $valores['itens'],
            'valor' => $valor,
            'forma_pagamento' => $valores['forma_pagamento'],
            'troco_para' => $trocoPara,
            'entregador_id' => $entregadorId,
            'observacao' => $valores['observacao'],
        ];
        if ($id) {
            if (!$entregas->editarPedido($id, $dados)) {
                $erros[] = 'O pedido mudou de status enquanto você editava. Recarregue a página.';
            } else {
                recado('Pedido #' . $id . ' atualizado.');
                header('Location: pedido.php?id=' . $id);
                exit;
            }
        } else {
            $novoId = $entregas->criarPedido($dados);
            recado('Pedido #' . $novoId . ' criado e aguardando sair.');
            header('Location: pedido.php?id=' . $novoId);
            exit;
        }
    }
}

$titulo = $id ? 'Editar pedido #' . $id : 'Novo pedido';
require __DIR__ . '/_topo.php';
?>
<h1><?= e($titulo) ?></h1>

<?php if ($erros): ?>
<ul class="erros">
    <?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<form class="formulario" method="post">
    <?= campoCsrf() ?>
    <?php if (!$id): ?><?= campoTokenFormulario('novo_pedido') ?><?php endif; ?>
    <div class="grade">
        <div class="campo">
            <label for="cliente">Cliente *</label>
            <input id="cliente" name="cliente" maxlength="80" required value="<?= e($valores['cliente']) ?>">
        </div>
        <div class="campo">
            <label for="telefone">Telefone / WhatsApp</label>
            <input id="telefone" name="telefone" maxlength="20" value="<?= e($valores['telefone']) ?>">
        </div>
        <div class="campo inteiro">
            <label for="endereco">Endereço *</label>
            <input id="endereco" name="endereco" maxlength="160" required value="<?= e($valores['endereco']) ?>">
        </div>
        <div class="campo">
            <label for="bairro">Bairro</label>
            <input id="bairro" name="bairro" maxlength="60" value="<?= e($valores['bairro']) ?>">
        </div>
        <div class="campo">
            <label for="entregador_id">Entregador</label>
            <select id="entregador_id" name="entregador_id">
                <option value="">Definir depois</option>
                <?php foreach ($entregas->entregadores(true) as $ent): ?>
                <option value="<?= (int) $ent['id'] ?>" <?= (string) $valores['entregador_id'] === (string) $ent['id'] ? 'selected' : '' ?>>
                    <?= e($ent['nome']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo inteiro">
            <label for="itens">O que vai entregar *</label>
            <input id="itens" name="itens" maxlength="255" required
                   placeholder="Ex.: 1 botijão de gás 13kg" value="<?= e($valores['itens']) ?>">
        </div>
        <div class="campo">
            <label for="valor">Valor (R$) *</label>
            <input id="valor" name="valor" inputmode="decimal" required
                   placeholder="115,00" value="<?= e($valores['valor']) ?>">
        </div>
        <div class="campo">
            <label for="forma_pagamento">Forma de pagamento</label>
            <select id="forma_pagamento" name="forma_pagamento">
                <?php foreach (Entregas::PAGAMENTOS as $valorPag => $rotulo): ?>
                <option value="<?= e($valorPag) ?>" <?= $valores['forma_pagamento'] === $valorPag ? 'selected' : '' ?>>
                    <?= e($rotulo) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="campo">
            <label for="troco_para">Troco para (só dinheiro)</label>
            <input id="troco_para" name="troco_para" inputmode="decimal"
                   placeholder="150,00" value="<?= e($valores['troco_para']) ?>">
        </div>
        <div class="campo">
            <label for="observacao">Observação</label>
            <input id="observacao" name="observacao" maxlength="255" value="<?= e($valores['observacao']) ?>">
        </div>
    </div>
    <div class="acoes">
        <button class="botao" type="submit"><?= $id ? 'Salvar alterações' : 'Criar pedido' ?></button>
        <a class="botao secundario" href="pedidos.php">Voltar</a>
    </div>
</form>
</main>
</body>
</html>
