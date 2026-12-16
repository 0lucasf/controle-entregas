<?php
require __DIR__ . '/../src/conexao.php';
require __DIR__ . '/../src/Entregas.php';
iniciarSessao();
exigirLogin();

$entregas = new Entregas(conectar());
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    conferirCsrf();
    $acao = texto($_POST['acao'] ?? '');

    if ($acao === 'adicionar') {
        if (!consumirTokenFormulario('novo_entregador')) {
            recado('Esse cadastro já foi enviado (clique duplo?).');
            header('Location: entregadores.php');
            exit;
        }
        $nome = trim(texto($_POST['nome'] ?? ''));
        $telefone = trim(texto($_POST['telefone'] ?? ''));
        if ($nome === '') {
            $erros[] = 'Informe o nome do entregador.';
        }
        if (mb_strlen($nome) > 80 || mb_strlen($telefone) > 20) {
            $erros[] = 'Nome ou telefone longo demais.';
        }
        if (!$erros) {
            $erro = $entregas->adicionarEntregador($nome, $telefone ?: null);
            if ($erro !== null) {
                $erros[] = $erro;
            } else {
            recado('Entregador ' . $nome . ' cadastrado.');
            header('Location: entregadores.php');
            exit;
            }
        }
    } elseif ($acao === 'alternar') {
        $id = filter_var(texto($_POST['id'] ?? ''), FILTER_VALIDATE_INT);
        if ($id) {
            $entregas->alternarEntregador($id);
            recado('Situação do entregador atualizada.');
            header('Location: entregadores.php');
            exit;
        }
        $erros[] = 'Entregador inválido.';
    }
}

$titulo = 'Entregadores';
require __DIR__ . '/_topo.php';
?>
<h1>Entregadores</h1>

<?php if ($erros): ?>
<ul class="erros">
    <?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<table>
    <tr><th>Nome</th><th>Telefone</th><th>Situação</th><th></th></tr>
    <?php foreach ($entregas->entregadores() as $ent): ?>
    <tr>
        <td><strong><?= e($ent['nome']) ?></strong></td>
        <td><?= e($ent['telefone'] ?? '-') ?></td>
        <td><?= $ent['ativo'] ? 'Ativo' : 'Inativo' ?></td>
        <td>
            <form method="post" style="margin:0">
                <?= campoCsrf() ?>
                <input type="hidden" name="acao" value="alternar">
                <input type="hidden" name="id" value="<?= (int) $ent['id'] ?>">
                <button class="botao pequeno secundario" type="submit">
                    <?= $ent['ativo'] ? 'Desativar' : 'Reativar' ?>
                </button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<p><small>Entregador inativo some das opções de novos pedidos, mas o histórico dele continua.</small></p>

<h2>Novo entregador</h2>
<form class="formulario" method="post">
    <?= campoCsrf() ?>
    <?= campoTokenFormulario('novo_entregador') ?>
    <input type="hidden" name="acao" value="adicionar">
    <div class="grade">
        <div class="campo">
            <label for="nome">Nome *</label>
            <input id="nome" name="nome" maxlength="80" required placeholder="Ex.: Carlos (moto)">
        </div>
        <div class="campo">
            <label for="telefone">Telefone</label>
            <input id="telefone" name="telefone" maxlength="20">
        </div>
    </div>
    <div class="acoes">
        <button class="botao" type="submit">Cadastrar</button>
    </div>
</form>
</main>
</body>
</html>
