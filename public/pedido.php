<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Entregas.php';
iniciarSessao();
exigirLogin();

$entregas = new Entregas(conectar());
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: null;
$pedido = $id ? $entregas->pedido($id) : null;
if (!$pedido) {
    http_response_code(404);
    exit('Pedido não encontrado.');
}

$erro = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $acao = texto($_POST['acao'] ?? '');
    $entregadorId = filter_var(texto($_POST['entregador_id'] ?? ''), FILTER_VALIDATE_INT) ?: null;
    $motivo = trim(texto($_POST['motivo'] ?? ''));
    if (mb_strlen($motivo) > 255) {
        $erro = 'Motivo longo demais. Resuma em até 255 caracteres.';
    }

    $novo = match ($acao) {
        'saiu' => 'saiu',
        'entregue' => 'entregue',
        'cancelado' => 'cancelado',
        default => null,
    };
    if ($erro !== null) {
        // motivo longo demais, já explicado acima
    } elseif ($novo === null) {
        $erro = 'Ação inválida.';
    } else {
        $erro = $entregas->mudarStatus($id, $novo, $entregadorId, $motivo ?: null);
        if ($erro === null) {
            recado('Pedido #' . $id . ': ' . Entregas::STATUS[$novo] . '.');
            header('Location: pedido.php?id=' . $id);
            exit;
        }
    }
    $pedido = $entregas->pedido($id);
}

$historico = $entregas->historico($id);
$troco = null;
if ($pedido['forma_pagamento'] === 'dinheiro' && $pedido['troco_para'] !== null) {
    $troco = (float) $pedido['troco_para'] - (float) $pedido['valor'];
}

$titulo = 'Pedido #' . $id;
require __DIR__ . '/_topo.php';
?>
<h1>Pedido #<?= (int) $id ?>
    <span class="selo <?= e($pedido['status']) ?>"><?= e(Entregas::STATUS[$pedido['status']]) ?></span>
</h1>

<?php if ($erro): ?><div class="erros"><?= e($erro) ?></div><?php endif; ?>

<div class="detalhe">
    <dl>
        <dt>Cliente</dt><dd><?= e($pedido['cliente']) ?><?= $pedido['telefone'] ? ' — ' . e($pedido['telefone']) : '' ?></dd>
        <dt>Endereço</dt><dd><?= e($pedido['endereco']) ?><?= $pedido['bairro'] ? ' — ' . e($pedido['bairro']) : '' ?></dd>
        <dt>Itens</dt><dd><?= e($pedido['itens']) ?></dd>
        <dt>Valor</dt><dd><?= e(reais((float) $pedido['valor'])) ?> (<?= e(Entregas::PAGAMENTOS[$pedido['forma_pagamento']]) ?>)
            <?php if ($troco !== null && $troco > 0): ?>
                — troco para <?= e(reais((float) $pedido['troco_para'])) ?>, levar <?= e(reais($troco)) ?> de troco
            <?php endif; ?>
        </dd>
        <dt>Entregador</dt><dd><?= e($pedido['entregador_nome'] ?? 'a definir') ?></dd>
        <?php if ($pedido['observacao']): ?>
        <dt>Observação</dt><dd><?= e($pedido['observacao']) ?></dd>
        <?php endif; ?>
        <dt>Pedido em</dt><dd><?= e(horaBR($pedido['criado_em'])) ?></dd>
        <?php if ($pedido['entregue_em']): ?>
        <dt>Entregue em</dt><dd><?= e(horaBR($pedido['entregue_em'])) ?></dd>
        <?php endif; ?>
        <?php if ($pedido['motivo_cancelamento']): ?>
        <dt>Motivo do cancelamento</dt><dd><?= e($pedido['motivo_cancelamento']) ?></dd>
        <?php endif; ?>
    </dl>
</div>

<?php if ($pedido['status'] === 'pendente'): ?>
<div class="acoes">
    <a class="botao secundario" href="pedido_form.php?id=<?= (int) $id ?>">Editar pedido</a>
</div>
<form class="formulario" method="post" style="margin-top:16px">
    <?= campoCsrf() ?>
    <input type="hidden" name="acao" value="saiu">
    <div class="campo">
        <label for="entregador_id">Quem vai entregar?</label>
        <select id="entregador_id" name="entregador_id">
            <option value="">Escolha o entregador</option>
            <?php foreach ($entregas->entregadores(true) as $ent): ?>
            <option value="<?= (int) $ent['id'] ?>" <?= (string) $pedido['entregador_id'] === (string) $ent['id'] ? 'selected' : '' ?>>
                <?= e($ent['nome']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="acoes">
        <button class="botao" type="submit">Saiu para entrega</button>
    </div>
</form>
<?php elseif ($pedido['status'] === 'saiu'): ?>
<form class="formulario" method="post" style="margin-top:16px">
    <?= campoCsrf() ?>
    <input type="hidden" name="acao" value="entregue">
    <p style="margin:0">O entregador voltou e confirmou a entrega?</p>
    <div class="acoes">
        <button class="botao" type="submit">Confirmar entrega</button>
    </div>
</form>
<?php endif; ?>

<?php if (in_array($pedido['status'], ['pendente', 'saiu'], true)): ?>
<form class="formulario" method="post" style="margin-top:16px">
    <?= campoCsrf() ?>
    <input type="hidden" name="acao" value="cancelado">
    <div class="campo">
        <label for="motivo">Cancelar pedido — motivo</label>
        <input id="motivo" name="motivo" maxlength="255" placeholder="Ex.: cliente desistiu, endereço errado">
    </div>
    <div class="acoes">
        <button class="botao perigo" type="submit">Cancelar pedido</button>
    </div>
</form>
<?php endif; ?>

<h2>Histórico</h2>
<ul class="historico">
    <?php foreach ($historico as $h): ?>
    <li>
        <strong><?= e(Entregas::STATUS[$h['status_novo']] ?? $h['status_novo']) ?></strong>
        <?= $h['detalhe'] ? '— ' . e($h['detalhe']) : '' ?>
        <div class="quando"><?= e(horaBR($h['criado_em'])) ?></div>
    </li>
    <?php endforeach; ?>
</ul>
</main>
</body>
</html>
