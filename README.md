# Controle de entregas

[![CI](https://github.com/0lucasf/controle-entregas/actions/workflows/ci.yml/badge.svg)](https://github.com/0lucasf/controle-entregas/actions/workflows/ci.yml)

Sistema simples para uma loja que entrega em casa — distribuidora de gás e
água, mercadinho, farmácia de bairro. A ideia veio de ver como essas lojas
controlam entrega no papel: pedido anotado num caderno, e no fim do dia
ninguém sabe direito quanto cada entregador tem que trazer de volta.

Aqui o pedido nasce pendente, sai com um entregador e termina entregue ou
cancelado (com motivo). No fim do dia, a tela de prestação de contas mostra
por entregador quanto foi em dinheiro, Pix e fiado — e o dinheiro é o que
ele tem que prestar contas na loja.

É um projeto de estudo/portfólio, feito em PHP puro com MySQL, sem framework.


## Telas

Capturas reais do sistema rodando localmente, com os dados fictícios de exemplo do `database.sql`:

![Tela do dia com pedidos por status](docs/screenshots/dia.png)
![Prestação de contas por entregador](docs/screenshots/prestacao.png)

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

## Modelagem do banco

![Diagrama entidade-relacionamento do controle de entregas: um pedido pode ter zero ou um entregador (entregador_id aceita NULL e usa ON DELETE SET NULL) e zero ou muitos registros de histórico; usuarios é tabela isolada, só de login.](docs/diagrams/modelo-de-dados.svg)

[Ampliar diagrama](docs/diagrams/modelo-de-dados.svg)

Leitura do diagrama: a cardinalidade foi conferida no `database.sql` — FK marcada `NULL` é opcional (0..1) e campo sem marca é `NOT NULL`. O quadro inferior separa o que o **banco** garante (FK, `CHECK`, trigger, `ENUM`) do que a **aplicação** garante (regra no PHP). Fonte editável (Mermaid): [docs/diagrams/modelo-de-dados.mmd](docs/diagrams/modelo-de-dados.mmd).

## Regras de negócio e exemplo

- **Fluxo com regra**: pendente → saiu → entregue, ou cancelado com
  motivo. Entregue/cancelado não volta atrás; deu problema, cancela e cria
  outro — o histórico mostra tudo.
- **Prestação de contas**: por dia e entregador, separa dinheiro, Pix e
  fiado. Exemplo: entregador que levou 3 pedidos em dinheiro somando
  R$ 180,00 e troco de R$ 20,00 presta contas de R$ 180,00 em dinheiro
  (o troco que ele levou aparece à parte, para conferência); Pix e fiado
  não entram no dinheiro a devolver.
- Entregador é desativado, não apagado, para o histórico continuar
  íntegro. Dois entregadores com o mesmo nome são recusados.

## Segurança e erros

- **Login com limite de tentativas:** 10 falhas em 15 minutos para o
  mesmo par conta + IP bloqueiam novas tentativas até a janela passar
  (HTTP 429 com `Retry-After`); acerto limpa o contador e o bloqueio
  não se estende sozinho. O contador fica num arquivo no diretório
  temporário do servidor — em hospedagem com vários servidores, o
  limite vale por servidor.
- **Headers de segurança** em todas as páginas: CSP (`script-src`
  só do próprio site), `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy`, `Permissions-Policy` e HSTS quando a requisição
  já é HTTPS (o cookie de sessão também ganha `Secure` em HTTPS).
- **Credencial de demonstração só em localhost:** a conta de exemplo
  do `database.sql` e a senha de banco padrão (vazia ou `masterkey`)
  são recusadas fora de localhost. Para publicar, troque a senha do
  usuário no banco e a do banco no `config.php`; para uma demonstração
  pública consciente, declare `'permitir_credencial_demo' => true`
  no `config.php`.

- Login com `password_verify` sobre hash bcrypt; a senha de exemplo do
  `database.sql` é pública de propósito (dado fictício de estudo) e
  **precisa ser trocada** antes de qualquer uso real.
- Sessão com cookie `httponly`/`samesite=Lax`, regeneração do ID no login
  e token CSRF nos formulários que gravam dados.
- Consultas com prepared statements do PDO e saída escapada com
  `htmlspecialchars` (sem brecha de XSS pelos campos de texto).
- O `config.php` fica fora do Git pelo `.gitignore`. Para uso real, crie
  um usuário MySQL/MariaDB próprio, só com acesso a este banco, em vez de
  usar o `root` — em instalações Debian/Ubuntu o `root` do MariaDB usa
  autenticação pelo socket do sistema e a conexão do PHP com
  `root`/senha vazia é recusada (`Access denied for user 'root'@'localhost'`).
- Validação é feita no servidor; quando uma regra recusa a operação, a
  tela mostra o motivo e mantém o que foi digitado.

## Backup e atualização de um banco existente

O `database.sql` cria tabelas com `IF NOT EXISTS` e os exemplos só entram
se ainda não existirem, então importar de novo não duplica os dados de
exemplo — mas ele **não é ferramenta de migração**: mudança de estrutura
num banco com dados reais deve ser um script de `ALTER TABLE` separado,
testado antes numa cópia.

Backup e restauração com as ferramentas oficiais:

```bash
# usuário numa variável de ambiente temporária; a senha o próprio
# cliente pede no prompt (-p sem valor), sem eco e sem ir para o histórico
read -r -p 'Usuário do MySQL: ' DB_USER
export DB_USER
mysqldump -u "$DB_USER" -p controle_entregas > backup-AAAA-MM-DD.sql
mysql -u "$DB_USER" -p controle_entregas < backup-AAAA-MM-DD.sql   # restaura por cima: confira o banco alvo antes
unset DB_USER
```

Antes de qualquer atualização de estrutura: backup, teste do script numa
cópia restaurada, e só então aplicação no banco em uso.

## Testes

Suíte de integração em `tests/integracao.php` (17 casos), rodada no CI
contra um **MariaDB 10.11 real**: o workflow importa o `database.sql`
duas vezes (reimportar não duplica os exemplos), roda os testes
(funcional, permissões/login de exemplo, precisão monetária,
transação/rollback e concorrência com dois processos disputando o
mesmo registro) e faz backup com `mysqldump` restaurando num banco
novo e comparando as contagens. Também confere a sintaxe PHP
(`php -l`) em PHP 8.2 e 8.3.

Para rodar local, com um banco descartável criado pelo `database.sql`:

```bash
TEST_DSN='mysql:host=127.0.0.1;dbname=controle_entregas;charset=utf8mb4' \
TEST_USER=root TEST_PASS=... php tests/integracao.php
```

Os testes usam dados fictícios com prefixo `TESTE-` e apagam tudo no
fim. Roteiro manual rápido, com os exemplos recém-importados:

1. Entrar com o usuário de exemplo: pedidos de exemplo por status.
2. Fazer um pedido sair com um entregador e depois marcar entregue.
3. Tentar voltar um pedido entregue: recusado.
4. Conferir a prestação de contas (dinheiro × Pix × fiado e troco).

Há ainda a suíte de segurança de login em `tests/seguranca.php`
(19 casos, sem banco): limite de tentativas por conta + IP,
credencial de demonstração só em localhost e senha de banco
padrão recusada fora de localhost e página genérica de erro interno sem vazar detalhe. Ela roda no CI em PHP 8.2 e
8.3 (`php tests/seguranca.php` para rodar local). Somando as
suítes, o projeto tem 36 casos de teste.

## Licença e autoria

Feito por Lucas França como projeto de estudo/portfólio. Licença MIT —
veja o arquivo [LICENSE](LICENSE).
