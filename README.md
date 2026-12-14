# Arctron

Painel de compras com API REST em Symfony, frontend em Next.js e integração com WooCommerce. A API persiste compras no PostgreSQL com referência única. Pedidos da loja chegam por webhook e são processados por um worker RabbitMQ. O painel oferece filtros, indicadores, relatórios em PDF e gestão de tickets de cancelamento e reembolso.

## Executar localmente

Instale Docker Engine, Docker Compose 2.24 ou superior, Bash e OpenSSL. Execute o setup na raiz do projeto.

```bash
./bin/setup
```

O setup cria os arquivos `.env` locais, constrói as imagens, aplica as migrações, semeia os usuários e provisiona a loja. Use `./bin/setup --seed` para incluir compras sintéticas ou `./bin/setup --core-only` para subir apenas a API, o painel e suas dependências.

| Serviço | Endereço |
| --- | --- |
| Painel | [127.0.0.1:3100](http://127.0.0.1:3100) |
| Swagger | [127.0.0.1:3100/api/docs](http://127.0.0.1:3100/api/docs) |
| API | [127.0.0.1:8180/api/health](http://127.0.0.1:8180/api/health) |
| Loja WooCommerce | [127.0.0.1:8181](http://127.0.0.1:8181) |
| Área do cliente | [127.0.0.1:8181/my-account/orders/](http://127.0.0.1:8181/my-account/orders/) |
| Administração da loja | [127.0.0.1:8181/wp-admin](http://127.0.0.1:8181/wp-admin/) |

### Contas padrão da demonstração local

| Serviço | Usuário | Senha |
| --- | --- | --- |
| Painel, com gestão de pedidos | `operador` | `operador123` |
| Painel, somente leitura | `leitor` | `leitor123` |
| Administração da loja | `gerente` | `gerente123` |

O setup gera as chaves privadas e cria um `.env` em cada componente. Os modelos ficam em [backend](backend/.env.example), [frontend](frontend/.env.example) e [WooCommerce](infra/woocommerce/.env.example). Em uma instalação padrão, o `frontend/.env` começa vazio. O Docker Compose monta a conexão do RabbitMQ e o painel usa o fuso do backend, com opção de ajuste nos modelos.

Depois do primeiro setup, use o Compose para iniciar, inspecionar ou parar o ambiente. `stop` preserva os dados.

```bash
./bin/compose --profile commerce up -d --wait
./bin/compose --profile commerce ps
./bin/compose --profile commerce stop
```

## Comprar e acompanhar pedidos na loja

1. Abra a loja e selecione **Meus pedidos** no cabeçalho. Crie uma conta com um e-mail de teste e uma senha, ou crie a conta durante a finalização da compra.
2. Adicione um produto ao carrinho e finalize com os dados de teste e **Pagamento na entrega**. Nenhum valor é cobrado.
3. Na confirmação, consulte **Acompanhar pedido** para ver a situação atual. Em **Meus pedidos**, a conta que fez a compra pode consultar o histórico, os itens, os valores e as atualizações publicadas pela loja. Em um pedido em processamento, o cliente pode solicitar o cancelamento pelo detalhe.

Ao comprar como visitante, guarde o link privado da confirmação. Para reabri-lo fora da sessão de compra, confirme o e-mail informado no pedido. O acompanhamento mostra a situação no WooCommerce e as notas publicadas para o cliente, como uma atualização de envio. A loja local suprime o envio de e-mails.

## Demonstrar a integração

```bash
./bin/scenarios homolog woo simple --count 1
```

Busque no painel a referência `woo:<id>` exibida no terminal. A resposta `202` indica que o webhook entrou na fila. A compra aparece após o processamento pelo worker. Veja pedidos em **Pedidos** e a fila e os eventos em **Integrações**.

Um pedido feito pelo checkout também é enviado automaticamente. Use o número exibido na confirmação para encontrar a referência `woo:<id>` no painel.

Para exercitar o cancelamento no painel, abra o detalhe do pedido gerado, crie um ticket de cancelamento e aprove a solicitação com a conta de operador. Use o cenário `coupon` para gerar um pedido concluído para o teste de reembolso. O reembolso local registra a devolução na loja sem transferência financeira.

| Ação | Comando |
| --- | --- |
| Listar compras sintéticas disponíveis | `./bin/scenarios homolog seed list` |
| Semear apenas uma compra | `./bin/scenarios homolog seed seed-020` |
| Semear apenas um usuário | `./bin/scenarios homolog users leitor` |
| Executar todos os cenários WooCommerce | `./bin/scenarios homolog woo all --count 5` |
| Semear usuários, compras e executar os cenários | `./bin/scenarios homolog all` |

O modo `prod` de `./bin/scenarios` consulta disponibilidade via HTTP GET. Configure `ARCTRON_PROD_API_URL` e `ARCTRON_PROD_WOO_URL` e execute `./bin/scenarios prod all`.

## API

O [contrato OpenAPI](backend/openapi.yaml) descreve as rotas, filtros, autenticação e respostas. No Swagger, faça login para testar consultas do painel com sessão. O registro direto em `POST /api/purchases` usa o token Bearer configurado em `backend/.env`. O webhook da loja usa assinatura HMAC e compartilha a regra de idempotência por referência com o registro direto.

| Operação | Rota |
| --- | --- |
| Registrar referência, data, valores, cliente, produtos e observações | `POST /api/purchases` |
| Listar compras com filtros de referência, nome, e-mail, CPF, data e valor | `POST /api/purchases/search` |
| Consultar quantidade, totais e médias de compras, descontos e produtos | `POST /api/purchases/summary` |
| Consultar totais e médias por cliente ou por produto | `POST /api/purchases/breakdown` |

## Testes

### Backend

Execute na raiz após gerar os arquivos de ambiente locais. O perfil de teste usa um PostgreSQL isolado.

```bash
./bin/compose --profile test up -d --wait test-db
./bin/compose --profile test run --rm --build api-test sh -ec '
  php bin/console lint:yaml config
  php bin/console lint:container
  php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
  vendor/bin/phpstan analyse --no-progress
  vendor/bin/phpunit
'
./bin/compose --profile test stop test-db
```

### Frontend

Use Node.js 24 ou superior.

```bash
cd frontend
npm ci
npm run api:check
npm run lint
npm run typecheck
npm run build
npx playwright install chromium
npm test
```

### Loja e integração ponta a ponta

Com a stack completa em execução via `./bin/setup` e o Chromium do Playwright instalado, rode o teste a partir de `frontend`.

```bash
npm test -- --config playwright.storefront.config.ts
```

Esses testes criam contas e pedidos sintéticos na loja local. Use uma stack de teste para executá-los.
