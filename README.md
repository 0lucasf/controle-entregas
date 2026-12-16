# Controle de entregas

Sistema simples para uma loja que entrega em casa — distribuidora de gás e
água, mercadinho, farmácia de bairro. A ideia veio de ver como essas lojas
controlam entrega no papel: pedido anotado num caderno, e no fim do dia
ninguém sabe direito quanto cada entregador tem que trazer de volta.

Aqui o pedido nasce pendente, sai com um entregador e termina entregue ou
cancelado (com motivo). No fim do dia, a tela de prestação de contas mostra
por entregador quanto foi em dinheiro, Pix e fiado — e o dinheiro é o que
ele tem que prestar contas na loja.

É um projeto de estudo/portfólio, feito em PHP puro com MySQL, sem framework.

## O que ele faz

- Cadastro de pedido: cliente, endereço, itens, valor, forma de pagamento
  (dinheiro, Pix ou fiado) e troco para quanto, quando é dinheiro
- Fluxo de status com regra: pendente → saiu → entregue, ou cancelado com
  motivo. Pedido entregue ou cancelado não volta atrás; se deu problema,
  cancela e cria outro, e o histórico mostra tudo
- Histórico de cada pedido (quando foi criado, quando saiu, com quem,
  quando entregou)
- Cadastro de entregadores, com ativar/desativar sem apagar o histórico
- Tela do dia: quantos pedidos em cada status e os que estão aguardando
  ou na rua
- Prestação de contas por dia e entregador, incluindo o troco que ele levou
- Busca por cliente, endereço ou bairro, filtro por status e por dia
- Login com senha criptografada (`password_hash`), proteção CSRF e
  prepared statements em todas as consultas

## Como rodar

Precisa de PHP 8 e MySQL ou MariaDB (XAMPP serve).

1. Crie o banco e importe a estrutura com os exemplos:

   ```sql
   CREATE DATABASE controle_entregas CHARACTER SET utf8mb4;
   ```

   ```bash
   mysql -u root -p controle_entregas < database.sql
   ```

2. Copie `config.example.php` para `config.php` e ajuste usuário e senha
   do seu MySQL.

3. Suba o servidor embutido do PHP apontando para a pasta `public`:

   ```bash
   php -S localhost:8000 -t public
   ```

4. Abra http://localhost:8000 e entre com o usuário de teste:
   **dono@exemplo.com** / **entrega123**

Os pedidos de exemplo são criados com a data do dia da importação, então a
tela inicial já vem com movimento. Importar o `database.sql` de novo não
duplica os exemplos.

## Estrutura

```
public/          páginas (a raiz do servidor aponta para cá)
src/Entregas.php regras de negócio (status, prestação de contas)
src/conexao.php  conexão PDO e funções de apoio
database.sql     tabelas + dados de exemplo
```

## Limitações

- Um único usuário (o dono/atendente). Não tem cadastro de usuários pela tela.
- Não calcula rota nem distância; a ordem das entregas é decisão de quem
  conhece a cidade.
- O fiado aqui é só registrado como forma de pagamento — quem controla a
  caderneta dos clientes é outro projeto meu, o
  [controle-fiado](https://github.com/0lucasf/controle-fiado).
- Testado com PHP 8.3 e MariaDB 10.11.
