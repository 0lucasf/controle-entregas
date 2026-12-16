<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Entregas.php';
iniciarSessao();
exigirLogin();

$entregas = new Entregas(conectar());
$hoje = date('Y-m-d');
$resumo = $entregas->resumoDoDia($hoje);
$pendentes = $entregas->pedidos('pendente', null, '');
$naRua = $entregas->pedidos('saiu', null, '');

$titulo = 'Hoje';
require __DIR__ . '/_topo.php';
?>
<h1>Entregas de hoje — <?= e(dataBR($hoje)) ?></h1>

<div class="cartoes">
    <?php foreach (Entregas::STATUS as $status => $rotulo): ?>
    <div class="cartao <?= e($status) ?>">
        <div class="numero"><?= $resumo[$status]['qtd'] ?></div>
        <div class="rotulo"><?= e($rotulo) ?></div>
        <div class="valor"><?= e(reais($resumo[$status]['total'])) ?></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="acoes">
    <a class="botao" href="pedido_form.php">+ Novo pedido</a>
    <a class="botao secundario" href="prestacao.php">Prestação de contas do dia</a>
</div>

<h2>Aguardando sair (<?= count($pendentes) ?>)</h2>
<?php if (!$pendentes): ?>
    <div class="vazio">Nenhum pedido pendente. 🎉</div>
<?php else: ?>
<table>
    <tr><th>Cliente</th><th>Itens</th><th>Endereço</th><th>Valor</th><th></th></tr>
    <?php foreach ($pendentes as $p): ?>
    <tr>
        <td><strong><?= e($p['cliente']) ?></strong><br><?= e($p['telefone'] ?? '') ?></td>
        <td><?= e($p['itens']) ?></td>
        <td><?= e($p['endereco']) ?><?= $p['bairro'] ? ' — ' . e($p['bairro']) : '' ?></td>
        <td><?= e(reais((float) $p['valor'])) ?><br><small><?= e(Entregas::PAGAMENTOS[$p['forma_pagamento']]) ?></small></td>
        <td><a class="botao pequeno" href="pedido.php?id=<?= (int) $p['id'] ?>">Abrir</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

<h2>Na rua agora (<?= count($naRua) ?>)</h2>
<?php if (!$naRua): ?>
    <div class="vazio">Nenhuma entrega em andamento.</div>
<?php else: ?>
<table>
    <tr><th>Cliente</th><th>Entregador</th><th>Endereço</th><th>Valor</th><th></th></tr>
    <?php foreach ($naRua as $p): ?>
    <tr>
        <td><strong><?= e($p['cliente']) ?></strong></td>
        <td><?= e($p['entregador_nome'] ?? '-') ?></td>
        <td><?= e($p['endereco']) ?><?= $p['bairro'] ? ' — ' . e($p['bairro']) : '' ?></td>
        <td><?= e(reais((float) $p['valor'])) ?></td>
        <td><a class="botao pequeno" href="pedido.php?id=<?= (int) $p['id'] ?>">Abrir</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</main>
</body>
</html>
