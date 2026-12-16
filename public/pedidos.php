<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Entregas.php';
iniciarSessao();
exigirLogin();

$entregas = new Entregas(conectar());

$status = texto($_GET['status'] ?? '');
$dia = texto($_GET['dia'] ?? '');
$busca = trim(texto($_GET['busca'] ?? ''));
if ($dia !== '' && !DateTime::createFromFormat('Y-m-d', $dia)) {
    $dia = '';
}

$pedidos = $entregas->pedidos($status ?: null, $dia ?: null, $busca);

$titulo = 'Pedidos';
require __DIR__ . '/_topo.php';
?>
<h1>Pedidos</h1>

<form class="filtros" method="get">
    <div class="campo">
        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="">Todos</option>
            <?php foreach (Entregas::STATUS as $valor => $rotulo): ?>
            <option value="<?= e($valor) ?>" <?= $status === $valor ? 'selected' : '' ?>><?= e($rotulo) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="campo">
        <label for="dia">Dia do pedido</label>
        <input id="dia" name="dia" type="date" value="<?= e($dia) ?>">
    </div>
    <div class="campo">
        <label for="busca">Buscar cliente, endereço ou bairro</label>
        <input id="busca" name="busca" type="search" value="<?= e($busca) ?>">
    </div>
    <button class="botao secundario" type="submit">Filtrar</button>
    <a class="botao" href="pedido_form.php">+ Novo pedido</a>
</form>

<?php if (!$pedidos): ?>
    <div class="vazio">Nenhum pedido encontrado com esses filtros.</div>
<?php else: ?>
<table>
    <tr><th>#</th><th>Cliente</th><th>Itens</th><th>Valor</th><th>Entregador</th><th>Status</th><th>Pedido em</th><th></th></tr>
    <?php foreach ($pedidos as $p): ?>
    <tr>
        <td><?= (int) $p['id'] ?></td>
        <td><strong><?= e($p['cliente']) ?></strong><br><small><?= e($p['endereco']) ?></small></td>
        <td><?= e($p['itens']) ?></td>
        <td><?= e(reais((float) $p['valor'])) ?><br><small><?= e(Entregas::PAGAMENTOS[$p['forma_pagamento']]) ?></small></td>
        <td><?= e($p['entregador_nome'] ?? '-') ?></td>
        <td><span class="selo <?= e($p['status']) ?>"><?= e(Entregas::STATUS[$p['status']]) ?></span></td>
        <td><?= e(horaBR($p['criado_em'])) ?></td>
        <td><a class="botao pequeno" href="pedido.php?id=<?= (int) $p['id'] ?>">Abrir</a></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</main>
</body>
</html>
