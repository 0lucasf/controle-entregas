<?php
// Cabeçalho comum das páginas internas. Espera $titulo definido.
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> — Controle de entregas</title>
<link rel="stylesheet" href="assets/estilo.css">
</head>
<body>
<header class="topo">
    <div class="marca">Controle de entregas</div>
    <nav>
        <a href="index.php">Hoje</a>
        <a href="pedidos.php">Pedidos</a>
        <a href="pedido_form.php">Novo pedido</a>
        <a href="entregadores.php">Entregadores</a>
        <a href="prestacao.php">Prestação de contas</a>
        <form method="post" action="sair.php">
            <?= campoCsrf() ?>
            <button type="submit">Sair</button>
        </form>
    </nav>
</header>
<main class="conteudo">
<?php if ($recado = pegarRecado()): ?>
    <div class="recado"><?= e($recado) ?></div>
<?php endif; ?>
