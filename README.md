# Arctron

Dashboard de compras com Symfony, PostgreSQL e Next.js. O RabbitMQ recebe pedidos do WooCommerce para processamento assíncrono. A API REST e o worker usam o mesmo fluxo de registro. O dashboard permite consultar transações e comparar valores por cliente e produto.

## Executar localmente

Os requisitos de desenvolvimento são Docker Engine, Docker Compose 2.24 ou posterior, Bash e OpenSSL. O PHP, o Node e os bancos rodam nos contêineres.

```bash
./bin/setup
```

O comando aguarda os healthchecks, aplica as migrations, prepara as filas, inicia o worker e provisiona uma loja de teste. A segunda execução preserva pedidos, compras e mensagens pendentes. Use `./bin/setup --core-only` para iniciar o painel, a API, o banco e a fila sem provisionar o WooCommerce.

| Serviço | Endereço |
| --- | --- |
| Dashboard | [http://127.0.0.1:3100](http://127.0.0.1:3100) |
| Saúde da API | [http://127.0.0.1:8180/api/health](http://127.0.0.1:8180/api/health) |
| Loja WooCommerce | [http://127.0.0.1:8181](http://127.0.0.1:8181) |
| Administração da loja | [http://127.0.0.1:8181/wp-admin/](http://127.0.0.1:8181/wp-admin/) |

O setup gera as credenciais em `.local/compose.vars`. Use `DASHBOARD_USER` e `DASHBOARD_PASSWORD` no painel. O administrador da loja usa `SHOP_ADMIN_USER` e `SHOP_ADMIN_PASSWORD`. A API de escrita usa `PURCHASE_WRITE_TOKEN`. A conexão do RabbitMQ fica em `.local/rabbitmq.vars`. Ambos os arquivos são privados e ignorados pelo Git.

Para adicionar um leitor de demonstração no Docker local, crie `.local/dashboard-users.vars` com permissões `0600`. Informe um hash gerado por `password_hash` do PHP e use aspas simples em volta do JSON para preservar os caracteres `$` do hash.

```dotenv
DASHBOARD_DEMO_USERS='{"leitor-demo":{"password":"<hash-bcrypt>","roles":["ROLE_DASHBOARD_READER"]}}'
```

Execute `./bin/setup` para carregar a conta adicional. O arquivo é opcional e fica fora do Git.

Para ver o estado ou parar o ambiente sem remover os volumes:

```bash
docker compose --env-file .local/compose.vars --profile commerce ps
docker compose --env-file .local/compose.vars --profile commerce stop
```

## Demonstrar o checkout

1. Abra a loja e coloque um **Cabo USB-C** e um **Suporte de mesa** no carrinho. Use o cupom `DEMO10`.
2. No checkout, use nome e endereço fictícios, o e-mail `checkout@example.test` e o CPF de teste `529.982.247-25`. Selecione pagamento na entrega. A loja usa a interface padrão do WooCommerce em inglês.
3. Anote o número do pedido. Abra o dashboard e busque a referência `woo:<número>`. O valor esperado é R$ 13,50, com R$ 1,50 de desconto e R$ 15,00 em produtos. A entrega é assíncrona.
4. No administrador da loja, mude o pedido de `Processing` para `Completed`. Consulte a referência novamente. A listagem e os indicadores devem continuar contabilizando uma compra.

### Acompanhar a fila de pedidos

O Action Scheduler envia a atualização à API. Depois de validar o HMAC e o pedido, o receptor publica no RabbitMQ e retorna `202` após a confirmação do broker. O `purchase-worker` consome `purchase_events` e confirma a mensagem depois do registro transacional. A referência `woo:<id>` continua única mesmo quando a mensagem é entregue mais de uma vez.

Abra [Integrações](http://127.0.0.1:3100/integracoes) para consultar a conexão com o RabbitMQ, as contagens da fila, o último webhook autenticado e o último processamento concluído. Clique em **Atualizar** para consultar os sinais novamente. A data do processamento registra uma conclusão do worker e serve como evidência da atividade passada. Até o primeiro contato registrado, o status do webhook aparece sem observação.

Para demonstrar o processamento assíncrono, pare o worker, faça um pedido fictício na loja e aguarde a entrega do webhook. Na aba **Integrações**, atualize a tela e confira a entrega aceita e a mensagem aguardando. Ao iniciar o worker, o pedido aparece em Transações e a contagem de pendentes volta a zero.

```bash
compose=(docker compose --env-file .local/compose.vars --profile commerce)
"${compose[@]}" stop purchase-worker
"${compose[@]}" exec -T rabbitmq gosu rabbitmq rabbitmqctl -q list_queues name messages_ready messages_unacknowledged
"${compose[@]}" start purchase-worker
"${compose[@]}" logs --tail=30 shop-worker api purchase-worker
```

O painel mostra as mensagens prontas para entrega e as mensagens na fila de falhas. Mensagens em processamento ou aguardando o atraso de uma retentativa ficam fora dessas contagens. Se o worker encontrar uma falha transitória em um pedido aceito, o Messenger faz até três novas tentativas com atraso crescente. Esgotadas as tentativas, a mensagem fica em `failed_purchase_events` para inspeção operacional. [Symfony Messenger 7.4](https://symfony.com/doc/7.4/messenger.html) · [Confirmações do RabbitMQ](https://www.rabbitmq.com/docs/confirms)

Depois de corrigir uma falha do worker, processe uma mensagem da fila de falhas com o comando abaixo. Confira o resultado antes de repetir a operação.

```bash
"${compose[@]}" exec -T purchase-worker php bin/console messenger:consume \
  failed_purchase_events --limit=1 --time-limit=5 --no-interaction
```

Quando a publicação falha, o receptor responde `503` e o WooCommerce contabiliza a falha de entrega. Depois de restabelecer a conexão, verifique se o webhook do Arctron está ativo e envie uma nova atualização do pedido, por exemplo ao concluir um pedido em processamento. [Código de entrega de webhooks do WooCommerce](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/includes/class-wc-webhook.php)

## API REST

O [contrato OpenAPI](backend/openapi.yaml) descreve os corpos, as respostas e as credenciais por rota. As consultas recebem JSON para manter os filtros pessoais fora das URLs.

| Rota | Acesso | Resultado |
| --- | --- | --- |
| `GET /api/health` | Local e público | Conexão com o PostgreSQL |
| `POST /api/dashboard/login` | Origem do dashboard | Inicia a sessão do operador |
| `GET /api/dashboard/session` | Sessão de leitura | Confirma a sessão do operador |
| `GET /api/dashboard/queue` | Sessão de leitura | Conexão com o RabbitMQ e contagens da fila de pedidos |
| `GET /api/dashboard/integrations` | Sessão de leitura | Data e resultado da última entrega autenticada e do último processamento concluído |
| `POST /api/dashboard/logout` | Sessão e origem do dashboard | Encerra a sessão |
| `POST /api/purchases` | Bearer de escrita | Registra uma compra e devolve seu ID |
| `POST /api/purchases/search` | Sessão de leitura | Listagem paginada com filtros combináveis |
| `POST /api/purchases/summary` | Sessão de leitura | Quantidade, totais e médias filtrados |
| `POST /api/purchases/breakdown` | Sessão de leitura | Relatório filtrado por `groupBy: customer` ou `groupBy: product` |
| `POST /api/webhooks/woocommerce` | Assinatura do WooCommerce | Aceita pedidos elegíveis para processamento assíncrono |

Exemplo de registro com dados de teste.

```bash
source .local/compose.vars
printf 'Authorization: Bearer %s\n' "$PURCHASE_WRITE_TOKEN" | \
  curl --fail-with-body http://127.0.0.1:8180/api/purchases -H @- \
  -H 'Content-Type: application/json' \
  --data '{
    "reference": "demo-001",
    "purchasedAt": "2026-12-10T10:00:00-04:00",
    "totalCents": 2200,
    "discountCents": 300,
    "customer": {"name": "Camila Demo", "email": "camila@example.test", "cpf": "529.982.247-25"},
    "items": [
      {"name": "Cabo USB-C", "quantity": 2, "unitPriceCents": 1000},
      {"name": "Suporte de mesa", "quantity": 1, "unitPriceCents": 500}
    ],
    "notes": "Compra de demonstração"
  }'
```

A primeira requisição recebe `201`. Um reenvio válido da mesma referência recebe `200` e o ID original. A referência continua única sob concorrência por causa da restrição no PostgreSQL e da transação de gravação.

### Valores dos relatórios

Os valores trafegam em centavos inteiros de BRL. O total de compras soma o valor final de cada compra. O total de produtos soma os subtotais brutos dos itens. As médias gerais dividem pelo número de compras. A média de um cliente usa suas próprias compras. A média de um produto divide o subtotal daquele produto pelo número de compras distintas em que ele aparece. Uma média sem compras é nula. Os dias dos filtros são inclusivos em `America/Porto_Velho`.

No [emissor de relatórios](http://127.0.0.1:3100/relatorios), selecione Transações, Clientes ou Produtos, informe a data inicial e a final e clique em **Emitir PDF**. O navegador reúne os registros do período e baixa o arquivo. CPF e e-mail ficam fora da exportação.

## Organização

- `backend/` concentra o contrato da API, a aplicação Symfony e os testes de integração. O fluxo de registro valida entradas comuns e usa `PurchaseWriter` para gravar a compra de forma atômica. As consultas calculam os relatórios no PostgreSQL.
- `frontend/` mantém o App Router, um cliente HTTP tipado e componentes independentes para login, filtros, indicadores e listagem. Os tipos da API são gerados a partir do OpenAPI.
- `infra/` mantém a automação da loja local. Para adicionar outro provedor, implemente a rota, autentique o evento, converta o pedido em `PurchaseInput` e chame `RegisterPurchase`. Dê ao provedor um prefixo de referência próprio.

## Testar

Com o ambiente iniciado, rode a suíte Symfony com um PostgreSQL separado.

```bash
compose=(docker compose --env-file .local/compose.vars --profile test)
test_database='postgresql://arctron_test:arctron_test@test-db:5432/arctron_test?serverVersion=16&charset=utf8'

"${compose[@]}" up -d --wait test-db
"${compose[@]}" exec -T --user www-data -e APP_ENV=test -e "DATABASE_URL=$test_database" \
  api php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
"${compose[@]}" exec -T --user www-data -e APP_ENV=test -e "DATABASE_URL=$test_database" \
  api vendor/bin/phpunit
```

Para verificar o frontend fora do Compose, use Node 24 na pasta `frontend/`.

```bash
npm ci
npm run api:check
npm run lint
npm run typecheck
npm run build
npx playwright install chromium
npm test
```

Depois de mudar o contrato, rode `npm run api:generate` no frontend junto com a revisão dos exemplos e dos testes afetados.

## Segurança e LGPD

O operador consulta compras com uma sessão Symfony. O token de escrita e o segredo do webhook são independentes. O receptor calcula HMAC-SHA256 sobre os bytes recebidos e verifica a assinatura antes de tratar o evento. O WordPress limita a entrega para host interno à URL da integração local.

A base analítica mantém um HMAC separado do CPF para identificar o cliente e permitir busca exata. Os pedidos no WooCommerce mantêm o CPF em seu campo de checkout. O HMAC continua sendo dado pessoal e a troca de sua chave requer reindexação a partir de dados autorizados. A listagem omite CPF e e-mail. As credenciais, os corpos das requisições e os valores de filtros ficam fora dos logs da API. As respostas da API com dados usam `Cache-Control: no-store`.

O RabbitMQ fica em rede privada, sem portas publicadas. Os dados do pedido são cifrados pelo Symfony antes de entrar no broker. A API e o worker precisam compartilhar o mesmo `APP_SECRET` enquanto houver mensagens produzidas com essa chave.

A demonstração é local e usa dados sintéticos. Antes de usar dados reais, o controlador precisa documentar a finalidade, a base legal, o prazo de retenção para a loja, o banco, as filas e os backups, o atendimento aos titulares e a resposta a incidentes. Uma implantação fora do ambiente local usa HTTPS e gestão de segredos apropriada. [LGPD](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709compilado.htm) · [Guia de segurança da ANPD](https://www.gov.br/anpd/pt-br/assuntos/noticias/anpd-publica-guia-de-seguranca-para-agentes-de-tratamento-de-pequeno-porte)
