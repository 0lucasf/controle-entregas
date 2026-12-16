<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Entregas.php';
iniciarSessao();
exigirLogin();

$entregas = new Entregas(conectar());
$dia = texto($_GET['dia'] ?? '') ?: date('Y-m-d');
if (!DateTime::createFromFormat('Y-m-d', $dia)) {
    $dia = date('Y-m-d');
}

$linhas = $entregas->prestacao($dia);
$totais = ['entregas' => 0, 'dinheiro' => 0.0, 'pix' => 0.0, 'fiado' => 0.0, 'troco_levado' => 0.0];
foreach ($linhas as $linha) {
    $totais['entregas'] += (int) $linha['entregas'];
    foreach (['dinheiro', 'pix', 'fiado', 'troco_levado'] as $campo) {
        $totais[$campo] += (float) $linha[$campo];
    }
}

$titulo = 'Prestação de contas';
require __DIR__ . '/_topo.php';
?>
<h1>Prestação de contas — <?= e(dataBR($dia)) ?></h1>

<form class="filtros" method="get">
    <div class="campo">
        <label for="dia">Dia das entregas</label>
        <input id="dia" name="dia" type="date" value="<?= e($dia) ?>">
    </div>
    <button class="botao secundario" type="submit">Ver</button>
</form>

<?php if (!$linhas): ?>
    <div class="vazio">Nenhuma entrega concluída nesse dia.</div>
<?php else: ?>
<table>
    <tr>
        <th>Entregador</th><th>Entregas</th>
        <th class="numero-direita">Dinheiro</th>
        <th class="numero-direita">Pix</th>
        <th class="numero-direita">Fiado</th>
        <th class="numero-direita">Troco levado</th>
        <th class="numero-direita">A prestar contas</th>
    </tr>
    <?php foreach ($linhas as $linha): ?>
    <tr>
        <td><strong><?= e($linha['nome']) ?></strong></td>
        <td><?= (int) $linha['entregas'] ?></td>
        <td class="numero-direita"><?= e(reais((float) $linha['dinheiro'])) ?></td>
        <td class="numero-direita"><?= e(reais((float) $linha['pix'])) ?></td>
        <td class="numero-direita"><?= e(reais((float) $linha['fiado'])) ?></td>
        <td class="numero-direita"><?= e(reais((float) $linha['troco_levado'])) ?></td>
        <td class="numero-direita"><strong><?= e(reais((float) $linha['dinheiro'])) ?></strong></td>
    </tr>
    <?php endforeach; ?>
    <tr>
        <td><strong>Total do dia</strong></td>
        <td><strong><?= $totais['entregas'] ?></strong></td>
        <td class="numero-direita"><strong><?= e(reais($totais['dinheiro'])) ?></strong></td>
        <td class="numero-direita"><strong><?= e(reais($totais['pix'])) ?></strong></td>
        <td class="numero-direita"><strong><?= e(reais($totais['fiado'])) ?></strong></td>
        <td class="numero-direita"><strong><?= e(reais($totais['troco_levado'])) ?></strong></td>
        <td class="numero-direita"><strong><?= e(reais($totais['dinheiro'])) ?></strong></td>
    </tr>
</table>
<p><small>
    "A prestar contas" é o dinheiro das entregas: é o que o entregador tem que
    trazer de volta para a loja. Pix já caiu na conta e fiado fica na caderneta.
    O troco levado saiu da loja no começo do dia e volta junto — confira se bate.
</small></p>
<?php endif; ?>
</main>
</body>
</html>
