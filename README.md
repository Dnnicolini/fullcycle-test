# Arctron

Dashboard de compras com Symfony, PostgreSQL e Next.js. A API REST e o webhook do WooCommerce registram compras pelo mesmo fluxo. O dashboard permite consultar transações e comparar valores por cliente e produto.

## Executar localmente

Os requisitos de desenvolvimento são Docker Engine, Docker Compose v2, Bash e OpenSSL. O PHP, o Node e os bancos rodam nos contêineres.

```bash
./bin/setup
```

O comando aguarda os healthchecks, aplica as migrations e provisiona uma loja de teste. A segunda execução preserva os pedidos e os dados publicados pela primeira. Use `./bin/setup --core-only` para subir apenas o dashboard, a API e o PostgreSQL.

| Serviço | Endereço |
| --- | --- |
| Dashboard | [http://127.0.0.1:3100](http://127.0.0.1:3100) |
| Saúde da API | [http://127.0.0.1:8180/api/health](http://127.0.0.1:8180/api/health) |
| Loja WooCommerce | [http://127.0.0.1:8181](http://127.0.0.1:8181) |
| Administração da loja | [http://127.0.0.1:8181/wp-admin/](http://127.0.0.1:8181/wp-admin/) |

O setup gera as credenciais em `.local/compose.vars`. Use `DASHBOARD_USER` e `DASHBOARD_PASSWORD` no painel. O administrador da loja usa `SHOP_ADMIN_USER` e `SHOP_ADMIN_PASSWORD`. A API de escrita usa `PURCHASE_WRITE_TOKEN`. O arquivo é privado e ignorado pelo Git.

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

O Action Scheduler envia o pedido ao endereço interno do serviço `api`. Se a entrega atrasar, confira a fila do WooCommerce e os eventos do receptor.

```bash
docker compose --env-file .local/compose.vars --profile commerce logs --tail=30 shop-worker api
```

## API REST

O [contrato OpenAPI](backend/openapi.yaml) descreve os corpos, as respostas e as credenciais por rota. As consultas recebem JSON para manter os filtros pessoais fora das URLs.

| Rota | Acesso | Resultado |
| --- | --- | --- |
| `GET /api/health` | Local e público | Conexão com o PostgreSQL |
| `POST /api/dashboard/login` | Origem do dashboard | Inicia a sessão do operador |
| `GET /api/dashboard/session` | Sessão de leitura | Confirma a sessão do operador |
| `POST /api/dashboard/logout` | Sessão e origem do dashboard | Encerra a sessão |
| `POST /api/purchases` | Bearer de escrita | Registra uma compra e devolve seu ID |
| `POST /api/purchases/search` | Sessão de leitura | Listagem paginada com filtros combináveis |
| `POST /api/purchases/summary` | Sessão de leitura | Quantidade, totais e médias filtrados |
| `POST /api/purchases/breakdown` | Sessão de leitura | Relatório filtrado por `groupBy: customer` ou `groupBy: product` |
| `POST /api/webhooks/woocommerce` | Assinatura do WooCommerce | Importa atualizações de pedidos |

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

A demonstração é local e usa dados sintéticos. Antes de usar dados reais, o controlador precisa documentar a finalidade, a base legal, o prazo de retenção para a loja, o banco e os backups, o atendimento aos titulares e a resposta a incidentes. Uma implantação fora do ambiente local usa HTTPS e gestão de segredos apropriada. [LGPD](https://www.planalto.gov.br/ccivil_03/_ato2015-2018/2018/lei/l13709compilado.htm) · [Guia de segurança da ANPD](https://www.gov.br/anpd/pt-br/assuntos/noticias/anpd-publica-guia-de-seguranca-para-agentes-de-tratamento-de-pequeno-porte)
