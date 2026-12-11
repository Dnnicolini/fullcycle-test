# Arctron

Dashboard analítico de transações de compra com **Symfony 7.4**, **PostgreSQL 16**, **RabbitMQ 4.4** e **Next.js 16 (React 19)**. A API REST de escrita e a integração assíncrona com o **WooCommerce** convergem para o mesmo caso de uso transacional (`RegisterPurchase`), com idempotência por código de referência, proteção de dados pessoais (LGPD), trilha de auditoria e relatórios em PDF.

---

## Arquitetura

```mermaid
flowchart LR
    subgraph Loja["Loja de demonstração (Docker profile: commerce)"]
        WC["WooCommerce (WordPress)"]
        AS["shop-worker (Action Scheduler)"]
        WC --> AS
    end

    subgraph Mensageria["Rede privada (purchase-messaging)"]
        MQ[("RabbitMQ\npurchase_events\nfailed_purchase_events")]
    end

    subgraph Backend["Backend Symfony 7.4 (PHP 8.4)"]
        WH["Webhook Controller\n(HMAC + Rate Limit)"]
        API["API REST\n(Write / Read / Dashboard)"]
        WK["purchase-worker\n(Messenger Consumer)"]
        PG[("PostgreSQL 16\npurchases, products, customers,\ndashboard_users, sessions,\naudit_logs, integration_activity")]
    end

    subgraph Frontend["Frontend Next.js 16 (React 19)"]
        SSR["Server Layout\n(Sessão SSR)"]
        PX["src/proxy.ts\n(Runtime API Proxy)"]
        UI["Dashboard React\n(SWR Cache + PDF)"]
    end

    AS -- "POST /api/webhooks/woocommerce\n(X-WC-Webhook-Signature)" --> WH
    WH -- "Payload cifrado (libsodium)\n+ X-Request-Id" --> MQ
    MQ --> WK
    WK -- "RegisterPurchase / CancelPurchase" --> PG
    API -- "CQRS: PurchaseWriter / PurchaseQueries" --> PG
    API -. "Leitura de status (cache 5s)" .-> MQ
    UI -- "Same-origin /api/*" --> PX
    PX --> API
    SSR -- "GET /api/dashboard/session" --> API
```

---

## Executar localmente

Requisitos: **Docker Engine**, **Docker Compose 2.24+**, **Bash** e **OpenSSL**. PHP, Node.js, PostgreSQL, RabbitMQ e WooCommerce rodam em contêineres.

```bash
# Ambiente completo (dashboard + API + PostgreSQL + RabbitMQ + loja WooCommerce)
./bin/setup

# Ambiente completo já populado com 18 compras sintéticas nos últimos 90 dias
./bin/setup --seed

# Somente núcleo (sem WooCommerce), opcionalmente com dados de demonstração
./bin/setup --core-only --seed
```

O comando gera os arquivos de ambiente locais, aguarda os healthchecks, aplica as migrations do PostgreSQL, executa o seed de usuários do painel e configura as filas do RabbitMQ. Em seguida sobe o `purchase-worker` e provisiona a loja WooCommerce quando executado sem `--core-only`. Reexecuções preservam credenciais, contas, pedidos, compras e volumes.

| Serviço | Endereço |
| --- | --- |
| Dashboard | [http://127.0.0.1:3100](http://127.0.0.1:3100) |
| Swagger UI (via proxy — mesma origem do painel) | [http://127.0.0.1:3100/api/docs](http://127.0.0.1:3100/api/docs) |
| Swagger UI (API direta) | [http://127.0.0.1:8180/api/docs](http://127.0.0.1:8180/api/docs) |
| Contrato OpenAPI (JSON / YAML) | [openapi.json](http://127.0.0.1:8180/api/openapi.json) · [openapi.yaml](http://127.0.0.1:8180/api/openapi.yaml) |
| Saúde da API | [http://127.0.0.1:8180/api/health](http://127.0.0.1:8180/api/health) |
| Loja WooCommerce | [http://127.0.0.1:8181](http://127.0.0.1:8181) |
| Administração da loja | [http://127.0.0.1:8181/wp-admin/](http://127.0.0.1:8181/wp-admin/) |

### Variáveis e usuários do painel

O `./bin/setup` gera os arquivos `.env` com permissão `0600` e importa as chaves das instalações anteriores. Os arquivos reais ficam fora do Git. O script arquiva o antigo `.env` da raiz em `.local/env.before-split` depois que os serviços sobem.

| Arquivo de configuração | Conteúdo |
| --- | --- |
| `backend/.env` ([modelo](backend/.env.example)) | API Symfony, PostgreSQL, RabbitMQ e credenciais do seed do painel. O Compose injeta os valores nos respectivos serviços. |
| `frontend/.env` ([modelo](frontend/.env.example)) | URL da API para rodar o Next.js no host (`http://127.0.0.1:8180`) e fuso público. No contêiner, o Next.js acessa a API em `http://api`. |
| `infra/woocommerce/.env` ([modelo](infra/woocommerce/.env.example)) | Admin da loja, MariaDB e o segredo do webhook que o Compose compartilha com a API. |

Credenciais padrão da demonstração local

| Acesso | Usuário | Senha padrão |
| --- | --- | --- |
| Painel Arctron | `operador` | `operador123` |
| Painel Arctron | `leitor` | `leitor123` |
| Administração WooCommerce | `gerente` | `gerente123` |

O comando `app:seed-users` grava os hashes em `dashboard_users`. O Compose passa as senhas do painel apenas ao contêiner temporário do seed. Para cadastrar contas adicionais, use `DASHBOARD_DEMO_USERS` no formato do modelo do backend e execute o seed novamente.

Para aplicar os padrões acima ao migrar uma instalação local com o antigo `.env` da raiz, use `./bin/setup --reset-local-passwords` na primeira execução. Depois da migração, a mesma opção aplica os valores dos arquivos por componente. Se estiver trocando a senha em texto de um operador que usa `DASHBOARD_PASSWORD_HASH`, substitua ou remova o hash importado. A troca exige novo login nas contas afetadas.

Para inspecionar status ou parar sem perder volumes:

```bash
./bin/compose --profile commerce ps
./bin/compose --profile commerce stop
```

---

## Demonstrar o fluxo WooCommerce e RabbitMQ

### Vitrine da loja

A [Loja Arctron](http://127.0.0.1:8181) usa o tema responsivo `arctron-store`. A home exibe seis produtos de demonstração, com busca, ordenação e três categorias do WooCommerce. O minicarrinho mostra o conteúdo atualizado e leva ao carrinho ou ao checkout. O checkout inclui CPF, cupom e o pagamento na entrega de demonstração.

O `./bin/setup` ativa o tema na loja Docker, vincula as imagens dos produtos de demonstração quando ainda estão sem foto e instala a tradução pt-BR. As fotos locais geradas com ImageGen mostram o cabo e o suporte sobre madeira na vitrine, além de composições individuais sobre fundo cinza quente para o cabo USB-C, suporte de mesa, hub, suporte de notebook, desk mat e organizador de cabos.

### SEO e respostas no catálogo

O tema gera títulos, descrições, URLs canônicas e metadados Open Graph e Twitter para a vitrine, categorias e produtos. O WooCommerce gera os dados estruturados de produto e breadcrumbs. O guia de compra responde a dúvidas sobre compatibilidade USB-C, suportes e cupons usando texto visível na vitrine.

No ambiente local, a loja bloqueia rastreamento e indexação. Em uma publicação com domínio público e a opção de visibilidade do WordPress ligada, o sitemap `/wp-sitemap.xml` lista o catálogo público. Buscas, filtros, carrinho, checkout e área da conta ficam fora da indexação. O painel Arctron e sua API enviam `noindex` em todos os ambientes.

### Pedidos, cancelamentos e reembolsos

1. Suba a loja e o painel com `./bin/setup`. Crie um pedido em processamento para cancelamento com `./bin/scenarios homolog woo simple --count 1` ou um pedido concluído para reembolso com `./bin/scenarios homolog woo coupon --count 1`.
2. No painel, entre como `operador`, abra [Pedidos](http://127.0.0.1:3100/pedidos) e busque pela referência `woo:<id>` informada pelo cenário. A lista recebe os pedidos após a sincronização do worker.
3. Abra **Ver detalhes** para consultar itens, valores, observações e histórico. O `operador` pode solicitar cancelamento ou reembolso no próprio modal e registrar o motivo. O `leitor` consulta os detalhes e o histórico.
4. Aprove para aplicar a ação na loja ou rejeite com justificativa. O histórico guarda responsável, data e observação. Se a loja ficar indisponível durante uma aprovação, retome o mesmo ticket.

O reembolso da demonstração é **integral e administrativo**, limitado a pedidos de pagamento na entrega (COD), sem transferência financeira. A loja usa a referência do ticket para reconhecer uma aprovação repetida. Cancelamento e reembolso encerram a compra no painel de análises, e o tipo da ação fica no histórico. A ponte administrativa está restrita à loja local; operações financeiras em produção exigem integração própria com o provedor de pagamento.

### Seeds e cenários automatizados de homologação

Execute `./bin/setup` para subir a loja local e usar os comandos abaixo.

```bash
# Usuários e compras, individualmente ou em lote
./bin/scenarios homolog users --list
./bin/scenarios homolog users leitor
./bin/scenarios homolog users
./bin/scenarios homolog seed list
./bin/scenarios homolog seed seed-020
./bin/scenarios homolog seed edge --dry-run
./bin/scenarios homolog seed all

# Um cenário WooCommerce com 10 pedidos
./bin/scenarios homolog woo coupon --count 10

# Todos os cenários WooCommerce, com 5 pedidos por cenário
./bin/scenarios homolog woo all --count 5

# Todos os usuários, 24 compras de seed e os quatro cenários da loja
./bin/scenarios homolog all
```

Os grupos `recent` (10 compras), `history` (8) e `edge` (6) cobrem períodos, clientes, produtos, quantidades, descontos, observações e casos como compra gratuita e clientes homônimos. Cada compra tem uma referência estável. `--dry-run` mostra o que seria inserido. `./bin/setup --seed` preserva a massa original de 18 compras.

| Cenário da loja | Resultado esperado |
| --- | --- |
| `simple` | Pedido em processamento, webhook `202` e uma compra confirmada |
| `coupon` | Pedido com `DEMO10`, total de R$ 13,50 e desconto de R$ 1,50 no catálogo original |
| `lifecycle` | Três notificações do mesmo pedido. O worker registra, ignora o registro duplicado e cancela a compra |
| `pending` | Pedido pendente, webhook `204` e ausência de compra no painel |

O script cria pedidos sintéticos na loja e usa o próprio WooCommerce para serializar e assinar o webhook. Cada envio imprime a referência `woo:<id>`, o status HTTP, o ID de entrega do WooCommerce e o `X-Request-Id` para localizar a requisição nos logs da API. O processamento no RabbitMQ é assíncrono. `202` confirma que a API publicou a mensagem, e o painel reflete a compra após o consumo pelo worker. Cada execução WooCommerce cria novos pedidos. Use `--count` de 1 a 50 **por cenário**. Por exemplo, `woo all --count 50` cria 200 pedidos e envia 300 webhooks, com ao menos 500 ms entre envios. Uma falha HTTP interrompe o lote e o script mantém os pedidos que já criou.

### Verificações de produção

```bash
ARCTRON_PROD_API_URL=https://api.example.com \
  ARCTRON_PROD_WOO_URL=https://loja.example.com \
  ./bin/scenarios prod all
```

Use `prod api` ou `prod woo` para consultar um serviço. Esses comandos usam `curl` para consultar a saúde da API e o índice público da WooCommerce Store API via GET. O modo `prod` aceita somente consultas de disponibilidade. Para provisionar contas reais, aplique as migrations no ambiente autorizado e execute `php bin/console app:seed-users <usuário>` em um processo de provisionamento com o nome e o hash fornecidos pelo gerenciador de segredos. Omita o nome para provisionar todas as contas configuradas. Deixe `DEMO_SEED_ENABLED` desligado nesse ambiente.

### Checkout manual

1. Abra [http://127.0.0.1:8181](http://127.0.0.1:8181), adicione **Cabo USB-C** e **Suporte de mesa** ao carrinho e aplique o cupom `DEMO10`.
2. No checkout, informe nome/endereço fictícios, e-mail `checkout@example.test`, CPF de teste `529.982.247-25` e **Pagamento na entrega**.
3. Anote o número do pedido e busque `woo:<número>` no dashboard (`Ctrl+K`). O valor esperado é **R$ 13,50** (R$ 15,00 bruto e R$ 1,50 de desconto). Clique na referência para abrir o modal de **detalhes** (itens, unitário, subtotal e observações).
4. No admin da loja, mude o pedido de `Processing` para `Completed` — a contagem continua igual (idempotência por referência). Se mudar para `Cancelled` ou `Refunded`, o worker marca a compra como `cancelled` e a exclui dos totalizadores.
5. Na aba [Integrações](http://127.0.0.1:3100/integracoes), acompanhe conexão com RabbitMQ, fila `purchase_events`, fila de falhas `failed_purchase_events`, último webhook autenticado e último processamento do worker.

Para simular enfileiramento com o worker parado e depois consumir:

```bash
compose=(./bin/compose --profile commerce)
"${compose[@]}" stop purchase-worker
"${compose[@]}" exec -T rabbitmq gosu rabbitmq rabbitmqctl -q list_queues name messages_ready messages_unacknowledged
"${compose[@]}" start purchase-worker
"${compose[@]}" logs --tail=30 shop-worker api purchase-worker
```

Para reprocessar uma mensagem da DLQ após corrigir uma falha operacional:

```bash
"${compose[@]}" exec -T purchase-worker php bin/console messenger:consume \
  failed_purchase_events --limit=1 --time-limit=5 --no-interaction
```

---

## API REST

O contrato completo está em [backend/openapi.yaml](backend/openapi.yaml) e gera automaticamente os tipos TypeScript do frontend em [frontend/src/lib/api/schema.d.ts](frontend/src/lib/api/schema.d.ts). Consultas usam `POST` com corpo JSON para manter dados pessoais (CPF, e-mail, nome) fora de URLs e logs de acesso.

| Rota | Autenticação | Resultado |
| --- | --- | --- |
| `GET /api/health` | Público | Verifica conexão com o PostgreSQL (`200` / `503`) |
| `GET /api/docs` | Público (`API_DOCS_ENABLED=1`) | Interface interativa **Swagger UI** para explorar e testar todos os endpoints |
| `GET /api/openapi.json` / `.yaml` | Público (`API_DOCS_ENABLED=1`) | Especificação OpenAPI 3.1 detalhada em JSON ou YAML |
| `POST /api/dashboard/login` | `Origin` do dashboard + rate limit | Inicia sessão persistida no PostgreSQL (`204`) |
| `GET /api/dashboard/session` | Sessão (`ROLE_DASHBOARD_READER`) | Valida sessão ativa (`204`) |
| `POST /api/dashboard/logout` | Sessão + `Origin` do dashboard | Invalida a sessão (`204`) |
| `GET /api/dashboard/queue` | Sessão (`ROLE_DASHBOARD_READER`) | Estado e contagens do RabbitMQ (cache 5s; `?fresh=1` ignora cache) |
| `GET /api/dashboard/integrations` | Sessão (`ROLE_DASHBOARD_READER`) | Última entrega de webhook e último processamento do worker |
| `GET /api/dashboard/orders` | Sessão (`ROLE_DASHBOARD_READER`) | Pedidos WooCommerce e tickets, com filtro exato `reference` e cursor `beforeId` |
| `GET /api/dashboard/orders/{id}` | Sessão (`ROLE_DASHBOARD_READER`) | Detalhe do pedido WooCommerce com itens, valores e observações, inclusive após encerramento |
| `POST /api/dashboard/orders/{id}/tickets` | Sessão (`ROLE_DASHBOARD_ORDER_MANAGER`) + `Origin` | Abre um ticket de cancelamento ou reembolso (`201`) |
| `POST /api/dashboard/order-tickets/{id}/decide` | Sessão (`ROLE_DASHBOARD_ORDER_MANAGER`) + `Origin` | Aprova ou rejeita o ticket (`200`). Se a loja ficar indisponível (`503`), repita usando o mesmo ticket |
| `POST /api/purchases` | Bearer (`ROLE_PURCHASE_WRITER`) + rate limit | Registra compra (`201` criada, `200` referência já existente) |
| `GET /api/purchases/{id}` | Sessão (`ROLE_DASHBOARD_READER`) | Detalhes de uma compra confirmada: itens e observações (sem CPF/e-mail) |
| `POST /api/purchases/search` | Sessão + `Origin` | Listagem paginada com filtros combináveis + `snapshotMaxId` |
| `POST /api/purchases/summary` | Sessão + `Origin` | Quantidade, totais e médias (compras, descontos e produtos) |
| `POST /api/purchases/breakdown` | Sessão + `Origin` | Agregação paginada por `customer` ou `product` + `snapshotMaxId` |
| `POST /api/purchases/trend` | Sessão + `Origin` | Série temporal em até 6 intervalos numa única query SQL |
| `POST /api/webhooks/woocommerce` | HMAC-SHA256 (`ROLE_WOOCOMMERCE_WEBHOOK`) + rate limit | Valida, cifra e publica criação (`202`), cancelamento (`202`) ou ignora (`204`) |

### Exemplo de registro via `curl`

```bash
source backend/.env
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
    "notes": "Produto enviado para o cliente por SEDEX"
  }'
```

### Regras de cálculo dos indicadores e relatórios

* Todos os valores monetários trafegam e são armazenados em **centavos inteiros (`BIGINT`)** em BRL, eliminando imprecisão de ponto flutuante.
* **Total de compras:** soma de `total_cents` das compras com `status = 'confirmed'`.
* **Total de produtos:** soma bruta de `purchase_items.subtotal_cents`.
* **Média geral:** divide pelo total de compras filtradas (`null` quando `purchaseCount = 0`).
* **Média por cliente:** soma das compras do cliente dividida pela sua quantidade de compras.
* **Média por produto:** soma dos subtotais do produto dividida pelo número de compras distintas em que aparece.
* **Filtros de data:** dias inclusivos no fuso configurado em `APP_TIMEZONE` (padrão `America/Porto_Velho`).
* **Exportação PDF (`/relatorios`):** utiliza `snapshotMaxId` da página 1 como teto de ID nas páginas subsequentes. Cada requisição lê os grupos novamente. A exportação pode refletir mudanças de status durante a leitura. Veja a [auditoria técnica](docs/auditoria-tecnica.md) para as melhorias priorizadas.

---

## Decisões Arquiteturais (ADRs)

1. **CQRS leve com Doctrine DBAL puro (sem ORM pesado):** escrita passa por portas/casos de uso (`RegisterPurchase`, `CancelPurchase`, `PurchaseWriter`) e leitura passa por `PurchaseQueries` com CTEs otimizados no PostgreSQL. Isso evita N+1 de hidratação, permite agregações exatas no banco e facilita testes com banco real.
2. **Idempotência transacional + ordenação determinística de locks:** `DbalPurchaseWriter` usa `ON CONFLICT (reference) DO NOTHING` dentro de uma transação, faz rollback se um cliente novo foi inserido numa tentativa duplicada e ordena produtos com `ksort()` antes do `INSERT` para prevenir deadlocks sob escrita concorrente.
3. **Série temporal em 1 query (`POST /api/purchases/trend`):** substitui múltiplas chamadas paralelas a `/summary` por uma única query PostgreSQL com `VALUES` de buckets + `LEFT JOIN` sobre compras pré-agregadas, evitando inconsistência entre snapshots e reduzindo latência.
4. **Sessões no PostgreSQL + verificação SSR no Next.js:** mover sessões de `%kernel.cache_dir%/sessions` para `PdoSessionHandler` na tabela `sessions` permite múltiplas réplicas da API e deploys sem perda de sessão. O Server Component `src/app/(painel)/layout.tsx` valida `arctron_session` antes de renderizar o painel, evitando flash de interface e eliminando o waterfall inicial.
5. **Proxy em runtime (`src/proxy.ts`) e Docker multi-stage `standalone`:** a URL interna do backend (`API_INTERNAL_URL`) é lida em runtime pelo proxy do Next.js 16 (não em build time), permitindo promover a mesma imagem entre ambientes.
6. **Segurança e LGPD por design:**
   * CPF nunca é salvo em texto claro na base analítica — apenas HMAC-SHA256 (`CPF_LOOKUP_KEY`), com suporte a `CPF_LOOKUP_PREVIOUS_KEYS` para rotação sem downtime.
   * Payloads enfileirados no RabbitMQ são cifrados com `libsodium` (`sodium_crypto_secretbox`) usando chave dedicada `QUEUE_ENCRYPTION_KEY` e envelope versionado `v1.<kid>.<payload>`, desacoplado de `APP_SECRET`.
   * Consultas com filtros pessoais (`customerCpf`, `customerEmail`, `customerName`) geram auditoria em `audit_logs` contendo apenas ator, ação, nomes dos campos e `correlationId` (nunca valores pessoais).
   * Logs da API e do worker saem em JSON estruturado via PSR-3 (`JsonStderrLogger`) com redação defensiva de chaves sensíveis e propagação de `X-Request-Id`.
7. **Resiliência do worker com classificação de falhas:** somente falhas transitórias de conexão/banco são reencaminhadas para retry exponencial; falhas permanentes/corrompidas lançam `UnrecoverableMessageHandlingException` e seguem imediatamente para `failed_purchase_events`.

---

## Padrões de Código e Convenções

### Backend (PHP 8.4 / Symfony 7.4)
* `declare(strict_types=1);` obrigatório em todos os arquivos PHP.
* Classes `final` e `final readonly` por padrão; DTOs imutáveis implementando `\JsonSerializable`.
* Separação estrita por camadas: `Controller/` (adaptação HTTP fina) → `Purchases/Application/` (regras, validação, portas, casos de uso, DTOs) → `Purchases/Infrastructure/` (DBAL, criptografia/HMAC).
* Análise estática obrigatória com **PHPStan nível 8** (`backend/phpstan.neon`), `lint:yaml` e `lint:container`.
* Parâmetros sensíveis anotados com `#[\SensitiveParameter]` para não aparecerem em stack traces.
* Valores monetários sempre em `int` (centavos), nunca `float`.

### Frontend (TypeScript 5.9 / React 19 / Next.js 16)
* Tipos de API **nunca escritos manualmente**: sempre gerados a partir de `backend/openapi.yaml` via `npm run api:generate` e validados no CI com `npm run api:check`.
* Arquitetura orientada a features em `src/features/<domínio>/` com CSS modularizado por feature; `globals.css` concentra apenas tokens, reset e primitivas compartilhadas.
* Estado remoto via hook SWR (`src/lib/query/use-remote-query.ts`) com chave serializada, `AbortController` para cancelar requisições obsoletas, `keepPreviousData` para evitar flicker e invalidação por escopo (`purchases`, `queue`, `integrations`).
* Erros `422` da API propagam `fieldErrors` para exibição direta por campo com `aria-invalid` e `aria-describedby`.
* Acessibilidade garantida por testes: landmarks ARIA, skip-link, atalho `Ctrl+K`, suporte a teclado no gráfico e modal (`Escape`), e layout responsivo validado a 320 px, 390 px e 768 px.

---

## Pontos de Atenção (Produção e Operação)

* **Troca de chaves criptográficas:**
  * Ao rotacionar `QUEUE_ENCRYPTION_KEY`, mova a chave anterior para `QUEUE_ENCRYPTION_PREVIOUS_KEYS` (lista separada por vírgula) até drenar `purchase_events` e `failed_purchase_events`.
  * Ao rotacionar `CPF_LOOKUP_KEY`, mantenha a anterior em `CPF_LOOKUP_PREVIOUS_KEYS` durante a reindexação de `customers.cpf_lookup`.
* **Migração de usuários do painel:** aplique a migration da tabela `dashboard_users` e execute o seed das contas antes de encaminhar tráfego para a versão com o provedor PostgreSQL. Sessões da versão anterior pedem novo login. Desativar uma conta em `dashboard_users.enabled` revoga o acesso das sessões no próximo uso.
* **HTTPS e Proxy Reverso:** em produção fora de `127.0.0.1`, termine TLS em proxy reverso (Nginx/Cloudflare/ALB), configure `TRUSTED_PROXIES`, garanta `cookie_secure: true` e mantenha `DASHBOARD_ORIGIN` exato com `https://`.
* **Retenção e conformidade LGPD:** defina prazos de retenção e rotinas de expurgo/anonimização para `purchases`, `customers`, `audit_logs`, `sessions`, backups e banco do WooCommerce antes de operar com titulares reais.
* **Concorrência do worker:** o `purchase-worker` roda com `--time-limit=3600 --memory-limit=128M` e `stop_grace_period: 30s`; em alto volume, escale réplicas horizontais do worker preservando a idempotência garantida pelo PostgreSQL.

---

## Mapa Completo de Arquivos do Projeto

### Raiz, Docker, Scripts e CI

| Arquivo | Função |
| --- | --- |
| [README.md](README.md) | Documentação geral, arquitetura, ADRs, padrões, pontos de atenção e mapa de arquivos |
| [compose.yaml](compose.yaml) | Orquestração Docker Compose (`db`, `rabbitmq`, `api`, `purchase-worker`, `web`, perfis `test` e `commerce`) |
| [.env.example](.env.example) | Referência para os modelos de configuração do backend, frontend e WooCommerce |
| [bin/setup](bin/setup) | Gera ou migra os arquivos de ambiente, sobe serviços, aplica migrations, cria contas e filas e provisiona a loja |
| [bin/compose](bin/compose) | Carrega os três arquivos de ambiente e chama o Docker Compose no projeto local |
| [bin/scenarios](bin/scenarios) | Executa seeds e cenários WooCommerce individuais ou em lote na homologação Docker e consultas de disponibilidade em produção |
| [.github/workflows/ci.yml](.github/workflows/ci.yml) | Pipeline GitHub Actions: valida backend (YAML, container, migrations, PHPStan L8, PHPUnit) e frontend (`api:check`, lint, typecheck, build, Playwright) |

### Backend (`backend/`)

#### Configuração, entrada e empacotamento
| Arquivo | Função |
| --- | --- |
| [backend/Dockerfile](backend/Dockerfile) | Build multi-stage PHP 8.4/Apache (`extensions`, `vendor-prod` sem dev, `runtime-base` com hardening de headers, `test` e `runtime`) |
| [backend/.dockerignore](backend/.dockerignore) | Exclui `vendor/`, `var/` e artefatos locais do contexto Docker |
| [backend/composer.json](backend/composer.json) | Dependências PHP/Symfony, autoload PSR-4 e scripts (`test`, `analyse`, `lint`) |
| [backend/composer.lock](backend/composer.lock) | Lock determinístico das dependências Composer |
| [backend/openapi.yaml](backend/openapi.yaml) | Contrato OpenAPI 3.1 (fonte única da verdade entre API PHP e cliente TypeScript) |
| [backend/phpstan.neon](backend/phpstan.neon) | Configuração de análise estática PHPStan nível 8 em `src/` |
| [backend/phpunit.xml.dist](backend/phpunit.xml.dist) | Configuração da suíte PHPUnit 12 |
| [backend/bin/console](backend/bin/console) | CLI do Symfony para migrations, mensageria, usuários, compras de demonstração e linters |
| [backend/public/index.php](backend/public/index.php) | Front controller HTTP do Symfony Runtime |
| [backend/src/Kernel.php](backend/src/Kernel.php) | MicroKernel Symfony carregando bundles, rotas e serviços |
| [backend/config/bundles.php](backend/config/bundles.php) | Registro de bundles ativos (Framework, Security, Doctrine, Migrations) |
| [backend/config/routes.yaml](backend/config/routes.yaml) | Carregamento de rotas via atributos PHP em `src/Controller/` |
| [backend/config/services.yaml](backend/config/services.yaml) | Container DI: bindings de interfaces CQRS, `PdoSessionHandler`, logger JSON, autenticadores e parâmetros de ambiente |
| [backend/config/packages/doctrine.yaml](backend/config/packages/doctrine.yaml) | Conexão Doctrine DBAL PostgreSQL 16 (sem logging/profiling de SQL para evitar vazamento de PII) |
| [backend/config/packages/framework.yaml](backend/config/packages/framework.yaml) | Sessão via `PdoSessionHandler` (`cookie_path: /`, `httponly`, `samesite: lax`) e políticas `rate_limiter` |
| [backend/config/packages/messenger.yaml](backend/config/packages/messenger.yaml) | Transports AMQP (`purchase_events`, `failed_purchase_events`), retry exponencial e roteamento de `QueuedPurchaseMessage` |
| [backend/config/packages/security.yaml](backend/config/packages/security.yaml) | 3 firewalls (`purchase_write`, `woocommerce_webhook`, `dashboard`), `login_throttling` e `access_control` |

#### Migrations (`backend/migrations/`)
| Arquivo | Função |
| --- | --- |
| [Version20261210000000.php](backend/migrations/Version20261210000000.php) | Cria tabelas iniciais `customers`, `products`, `purchases`, `purchase_items`, constraints e índices base |
| [Version20261210000001.php](backend/migrations/Version20261210000001.php) | Cria registro inicial de atividade do WooCommerce |
| [Version20261210000002.php](backend/migrations/Version20261210000002.php) | Adiciona `item_count` e `status` em `purchases`, extensão `pg_trgm` + índice GIN, `sessions`, `integration_activity` genérica e `audit_logs` |
| [Version20261210000003.php](backend/migrations/Version20261210000003.php) | Cria `dashboard_users` com credenciais hasheadas e controle de acesso |
| [Version20261211000000.php](backend/migrations/Version20261211000000.php) | Adiciona a permissão de gestão e a tabela de tickets, com um ticket aberto por pedido |

#### Controllers, HTTP, Segurança e Observabilidade (`backend/src/`)
| Arquivo | Função |
| --- | --- |
| [Controller/HealthController.php](backend/src/Controller/HealthController.php) | `GET /api/health` verificando conectividade com o PostgreSQL |
| [Controller/ApiDocsController.php](backend/src/Controller/ApiDocsController.php) | `GET /api/docs` (Swagger UI interativo), `GET /api/openapi.json` e `GET /api/openapi.yaml` (desativável via `API_DOCS_ENABLED=0`) |
| [Controller/DashboardSessionController.php](backend/src/Controller/DashboardSessionController.php) | `GET /api/dashboard/session`, `POST /api/dashboard/login` e `POST /api/dashboard/logout` |
| [Controller/DashboardQueueController.php](backend/src/Controller/DashboardQueueController.php) | `GET /api/dashboard/queue` consultando prontas/falhas no RabbitMQ com cache curto e bypass `?fresh=1` |
| [Controller/DashboardIntegrationsController.php](backend/src/Controller/DashboardIntegrationsController.php) | `GET /api/dashboard/integrations` expondo última entrega do webhook e último processamento do worker |
| [Controller/DashboardOrdersController.php](backend/src/Controller/DashboardOrdersController.php) | Valida a consulta de pedidos e as solicitações de abertura e decisão dos tickets |
| [Orders/OrderTickets.php](backend/src/Orders/OrderTickets.php) | Coordena a listagem, o histórico, a decisão e a retomada de aprovações em PostgreSQL |
| [Orders/WooOrderActionGateway.php](backend/src/Orders/WooOrderActionGateway.php) | Aplica decisões na loja local por um canal HTTP autenticado |
| [Controller/PurchaseWriteController.php](backend/src/Controller/PurchaseWriteController.php) | `POST /api/purchases` delegando entrada validada para `RegisterPurchase` |
| [Controller/PurchaseReadController.php](backend/src/Controller/PurchaseReadController.php) | `GET /api/purchases/{id}`, `POST /api/purchases/search`, `summary`, `breakdown` e `trend` + auditoria LGPD |
| [Controller/WooCommerceWebhookController.php](backend/src/Controller/WooCommerceWebhookController.php) | `POST /api/webhooks/woocommerce`: mapeia criação/cancelamento, cifra payload e publica no Messenger |
| [Command/SeedDemoCommand.php](backend/src/Command/SeedDemoCommand.php) | Comando `app:seed-demo` que lista, simula e popula até 24 compras sintéticas por grupo ou referência |
| [Command/SeedUsersCommand.php](backend/src/Command/SeedUsersCommand.php) | Comando `app:seed-users` que provisiona contas persistidas individualmente ou em lote |
| [Http/ApiEvents.php](backend/src/Http/ApiEvents.php) | Listeners globais: `X-Request-Id`, validação de `Origin`, `Content-Type`, limite 1 MiB, formatação de erros e headers de segurança (`no-store`, `nosniff`) |
| [Http/ApiRequest.php](backend/src/Http/ApiRequest.php) | Decodificador estrito de objeto JSON (`400` para payloads malformados) |
| [Http/ApiSecurityFailure.php](backend/src/Http/ApiSecurityFailure.php) | Respostas JSON padronizadas (`401`, `403`, `429`) para o firewall do dashboard |
| [Security/BearerWriteAuthenticator.php](backend/src/Security/BearerWriteAuthenticator.php) | Autenticador Symfony stateless para `POST /api/purchases` com `hash_equals` e rate limiting |
| [Security/DashboardUser.php](backend/src/Security/DashboardUser.php) | Identidade do painel, permissão de leitura e impressão do hash na sessão |
| [Security/DashboardUserProvider.php](backend/src/Security/DashboardUserProvider.php) | Carrega e atualiza as identidades do painel a partir do PostgreSQL |
| [Security/WooCommerceSignatureAuthenticator.php](backend/src/Security/WooCommerceSignatureAuthenticator.php) | Autenticador Symfony stateless validando HMAC-SHA256 dos bytes brutos do webhook + rate limiting |
| [Observability/CorrelationContext.php](backend/src/Observability/CorrelationContext.php) | Mantém e valida `correlationId` (`X-Request-Id`) ao longo do ciclo HTTP e do worker |
| [Observability/JsonStderrLogger.php](backend/src/Observability/JsonStderrLogger.php) | Logger PSR-3 em JSON para `stderr` com correlação automática e bloqueio de chaves sensíveis |

#### Domínio e Infraestrutura de Compras (`backend/src/Purchases/`)
| Arquivo | Função |
| --- | --- |
| [Application/PurchaseOrigin.php](backend/src/Purchases/Application/PurchaseOrigin.php) | Enum de origem da compra (`RestApi`, `WooCommerce`) para políticas de prefixo |
| [Application/PurchaseInput.php](backend/src/Purchases/Application/PurchaseInput.php) | Objeto de entrada validado de compra (datas ISO-8601, centavos, itens, cliente, observações) |
| [Application/PurchaseItem.php](backend/src/Purchases/Application/PurchaseItem.php) | DTO de item de compra na entrada |
| [Application/PurchaseFilters.php](backend/src/Purchases/Application/PurchaseFilters.php) | Filtros validados de consulta (incluindo fuso configurável, `maxId` e detecção de campos sensíveis) |
| [Application/InputRules.php](backend/src/Purchases/Application/InputRules.php) | Validadores reutilizáveis (texto sem caracteres de controle, inteiros, e-mail, CPF com dígitos verificadores) |
| [Application/InputProblem.php](backend/src/Purchases/Application/InputProblem.php) | Exceção de domínio mapeada para `422` com mapa de erros por campo |
| [Application/PurchaseWriter.php](backend/src/Purchases/Application/PurchaseWriter.php) | Porta de escrita (`saveIfNew`, `cancelByReference`) |
| [Application/RegisterPurchase.php](backend/src/Purchases/Application/RegisterPurchase.php) | Caso de uso de registro com enforcement da regra de prefixo reservado `woo:` |
| [Application/CancelPurchase.php](backend/src/Purchases/Application/CancelPurchase.php) | Caso de uso de cancelamento por referência |
| [Application/PurchaseResult.php](backend/src/Purchases/Application/PurchaseResult.php) | Resultado do registro (`id`, `reference`, `created`) |
| [Application/PurchaseQueries.php](backend/src/Purchases/Application/PurchaseQueries.php) | Porta de leitura CQRS (`findById`, `search`, `summary`, `breakdown`, `trend`) |
| [Application/AuditLogger.php](backend/src/Purchases/Application/AuditLogger.php) | Porta para registro de auditoria LGPD |
| [Application/BreakdownGroup.php](backend/src/Purchases/Application/BreakdownGroup.php) | Enum de agrupamento (`customer`, `product`) |
| [Application/TrendPeriod.php](backend/src/Purchases/Application/TrendPeriod.php) | Enum de período da tendência (`30d`, `90d`, `12m`, `custom`) |
| [Application/Pagination.php](backend/src/Purchases/Application/Pagination.php) | DTO de metadados de paginação |
| [Application/PurchaseRow.php](backend/src/Purchases/Application/PurchaseRow.php) | DTO de linha de transação |
| [Application/PurchasePage.php](backend/src/Purchases/Application/PurchasePage.php) | DTO de página de transações + `snapshotMaxId` |
| [Application/PurchaseDetail.php](backend/src/Purchases/Application/PurchaseDetail.php) | DTO completo de uma compra com `notes` e `items` |
| [Application/PurchaseDetailItem.php](backend/src/Purchases/Application/PurchaseDetailItem.php) | DTO de item dentro do detalhe da compra |
| [Application/PurchaseSummary.php](backend/src/Purchases/Application/PurchaseSummary.php) | DTO dos indicadores agregados globais |
| [Application/BreakdownRow.php](backend/src/Purchases/Application/BreakdownRow.php) | DTO de linha agrupada por cliente ou produto |
| [Application/BreakdownPage.php](backend/src/Purchases/Application/BreakdownPage.php) | DTO de página de breakdown + `snapshotMaxId` |
| [Application/TrendPoint.php](backend/src/Purchases/Application/TrendPoint.php) | DTO de ponto temporal (bruto e descontos por intervalo) |
| [Application/TrendResult.php](backend/src/Purchases/Application/TrendResult.php) | DTO da série temporal completa |
| [Infrastructure/CpfLookup.php](backend/src/Purchases/Infrastructure/CpfLookup.php) | Blind index HMAC-SHA256 para CPF com suporte a chaves anteriores durante rotação |
| [Infrastructure/DbalPurchaseWriter.php](backend/src/Purchases/Infrastructure/DbalPurchaseWriter.php) | Persistência transacional idempotente em PostgreSQL, denormalização de `item_count` e cancelamento |
| [Infrastructure/DbalPurchaseQueries.php](backend/src/Purchases/Infrastructure/DbalPurchaseQueries.php) | Consultas analíticas SQL/CTE (detalhe, busca, resumo, breakdown e série temporal em query única) |
| [Infrastructure/DbalAuditLogger.php](backend/src/Purchases/Infrastructure/DbalAuditLogger.php) | Persistência resiliente de eventos LGPD na tabela `audit_logs` |
| [Infrastructure/DuplicatePurchase.php](backend/src/Purchases/Infrastructure/DuplicatePurchase.php) | Exceção interna para rollback limpo em referência duplicada |

#### Integrações e Mensageria (`backend/src/Integration/`)
| Arquivo | Função |
| --- | --- |
| [Integration/IntegrationActivity.php](backend/src/Integration/IntegrationActivity.php) | Leitura e gravação monotônica (por timestamp) de atividade por `(provider, signal)` |
| [Integration/PurchaseCipher.php](backend/src/Integration/PurchaseCipher.php) | Cifragem autenticada `libsodium` com chave dedicada, `kid` versionado e rotação |
| [Integration/QueuedPurchaseMessage.php](backend/src/Integration/QueuedPurchaseMessage.php) | Envelope assíncrono genérico para registro/cancelamento + `deliveryId` e `correlationId` |
| [Integration/QueuedPurchaseHandler.php](backend/src/Integration/QueuedPurchaseHandler.php) | Consumer Symfony Messenger com classificação de erros transitórios vs. permanentes |
| [Integration/WooCommerce/WooCommerceOrderMapper.php](backend/src/Integration/WooCommerce/WooCommerceOrderMapper.php) | Converte pedido WooCommerce (BRL, metadado CPF, arredondamento com preservação de subtotal) em `PurchaseInput` |

#### Testes do Backend (`backend/tests/`)
| Arquivo | Função |
| --- | --- |
| [tests/bootstrap.php](backend/tests/bootstrap.php) | Inicializa variáveis sintéticas isoladas para a suíte PHPUnit |
| [tests/PurchaseApiTest.php](backend/tests/PurchaseApiTest.php) | Testes de integração contra PostgreSQL real: segurança, `Origin`, rate limit, filtros, `snapshotMaxId`, detalhe, `trend`, webhook, cancelamento, auditoria, OpenAPI e concorrência |
| [tests/register-purchase-worker.php](backend/tests/register-purchase-worker.php) | Subprocesso auxiliar para testar corrida concorrente de registro com a mesma referência |
| [tests/Unit/PurchaseCipherTest.php](backend/tests/Unit/PurchaseCipherTest.php) | Testes unitários de envelopes versionados, rotação de chaves e fallback legado |
| [tests/Unit/CpfLookupTest.php](backend/tests/Unit/CpfLookupTest.php) | Testes unitários do blind index HMAC e múltiplas chaves |
| [tests/Unit/WooCommerceAndFiltersTest.php](backend/tests/Unit/WooCommerceAndFiltersTest.php) | Testes unitários do mapeador WooCommerce e filtros |
| [tests/Unit/SeedDemoCommandTest.php](backend/tests/Unit/SeedDemoCommandTest.php) | Testes de prévia, validação de seletores e bloqueio de gravação do seed sintético |

### Frontend (`frontend/`)

#### Configuração, Proxy e Infraestrutura
| Arquivo | Função |
| --- | --- |
| [frontend/Dockerfile](frontend/Dockerfile) | Multi-stage Node 24 (`deps`, `builder`, `runtime` standalone não-root) |
| [frontend/.dockerignore](frontend/.dockerignore) | Exclui `node_modules/`, `.next/` e artefatos de teste do contexto Docker |
| [frontend/package.json](frontend/package.json) | Dependências Next.js/React/pdfmake e scripts (`build`, `lint`, `typecheck`, `api:generate`, `api:check`, `test`) |
| [frontend/next.config.ts](frontend/next.config.ts) | Config Next.js com `output: "standalone"` e `poweredByHeader: false` |
| [frontend/src/proxy.ts](frontend/src/proxy.ts) | Proxy de API em runtime (Next.js 16) com allowlist explícita de rotas e leitura dinâmica de `API_INTERNAL_URL` |
| [frontend/src/lib/config.ts](frontend/src/lib/config.ts) | Centraliza `APP_TIMEZONE`, `MAX_CENTS`, `SESSION_COOKIE_NAME` e `apiInternalUrl()` |
| [frontend/src/lib/api/schema.d.ts](frontend/src/lib/api/schema.d.ts) | Tipos TypeScript gerados automaticamente de `backend/openapi.yaml` |
| [frontend/src/lib/api/client.ts](frontend/src/lib/api/client.ts) | Cliente HTTP tipado (`same-origin`, `no-store`) com extração de `errors` por campo em `422` |
| [frontend/src/lib/query/use-remote-query.ts](frontend/src/lib/query/use-remote-query.ts) | Hook SWR leve com cache em memória, `keepPreviousData`, `AbortController` e limpeza no logout |
| [frontend/playwright.config.ts](frontend/playwright.config.ts) | Configuração do Playwright E2E com `next dev` local |
| [frontend/eslint.config.mjs](frontend/eslint.config.mjs) | Regras ESLint do Next.js |
| [frontend/tsconfig.json](frontend/tsconfig.json) | Configuração TypeScript estrita e alias `@/*` |

#### Rotas App Router (`frontend/src/app/`)
| Arquivo | Função |
| --- | --- |
| [app/layout.tsx](frontend/src/app/layout.tsx) | Root layout HTML (`pt-BR`), fontes locais (`Afacad Flux`, `Commissioner`) e `globals.css` |
| [app/globals.css](frontend/src/app/globals.css) | Tokens de design, reset, layout da shell do dashboard e primitivas de formulário/feedback |
| [app/login/page.tsx](frontend/src/app/login/page.tsx) | Página pública de autenticação |
| [app/(painel)/layout.tsx](frontend/src/app/(painel)/layout.tsx) | Server Component que valida `arctron_session` no backend antes de renderizar o painel |
| [app/(painel)/page.tsx](frontend/src/app/(painel)/page.tsx) | Rota da visão geral (`/`) |
| [app/(painel)/transacoes/page.tsx](frontend/src/app/(painel)/transacoes/page.tsx) | Rota de busca e listagem de transações (`/transacoes`) |
| [app/(painel)/clientes/page.tsx](frontend/src/app/(painel)/clientes/page.tsx) | Rota de ranking/totais por cliente (`/clientes`) |
| [app/(painel)/produtos/page.tsx](frontend/src/app/(painel)/produtos/page.tsx) | Rota de ranking/totais por produto (`/produtos`) |
| [app/(painel)/relatorios/page.tsx](frontend/src/app/(painel)/relatorios/page.tsx) | Rota do emissor de relatórios PDF (`/relatorios`) |
| [app/(painel)/integracoes/page.tsx](frontend/src/app/(painel)/integracoes/page.tsx) | Rota de diagnóstico do webhook, fila RabbitMQ e worker (`/integracoes`) |

#### Features e Componentes (`frontend/src/components/` e `frontend/src/features/`)
| Arquivo | Função |
| --- | --- |
| [components/brand.tsx](frontend/src/components/brand.tsx) | Marca visual Arctron reutilizada no login e na barra lateral |
| [features/auth/login-form.tsx](frontend/src/features/auth/login-form.tsx) | Formulário de login com feedback de erro e prevenção de duplo envio |
| [features/auth/login.css](frontend/src/features/auth/login.css) | Estilos específicos da tela de login |
| [features/dashboard/dashboard-context.tsx](frontend/src/features/dashboard/dashboard-context.tsx) | Contexto do painel com revisões por escopo (`purchases`, `queue`, `integrations`) e filtros rápidos |
| [features/dashboard/dashboard-search.tsx](frontend/src/features/dashboard/dashboard-search.tsx) | Campo de busca rápida por referência na topbar com atalho `Ctrl+K` / `Cmd+K` |
| [features/dashboard/dashboard-shell.tsx](frontend/src/features/dashboard/dashboard-shell.tsx) | Layout do painel (sidebar, navegação responsiva, topbar, logout e fallback de sessão cliente) |
| [features/dashboard/period-selector.tsx](frontend/src/features/dashboard/period-selector.tsx) | Seletor de janela temporal (`30 dias`, `90 dias`, `12 meses`) |
| [features/purchases/dashboard-workspace.tsx](frontend/src/features/purchases/dashboard-workspace.tsx) | Orquestra indicadores, tendência (1 request), recentes, fila e modal de detalhes |
| [features/purchases/transactions-workspace.tsx](frontend/src/features/purchases/transactions-workspace.tsx) | Orquestra filtros, tabela paginada, erros `422` por campo e modal de detalhes |
| [features/purchases/breakdown-workspace.tsx](frontend/src/features/purchases/breakdown-workspace.tsx) | Orquestra agrupamento por cliente/produto e drill-down de cliente para `/transacoes` |
| [features/purchases/purchase-overview.tsx](frontend/src/features/purchases/purchase-overview.tsx) | Cards de KPIs (`PurchaseMetrics`) e tabela de agrupamento (`BreakdownPanel`) |
| [features/purchases/purchase-trend.tsx](frontend/src/features/purchases/purchase-trend.tsx) | Gráfico de barras acessível (bruto vs. desconto) com seleção por teclado e tabela `sr-only` |
| [features/purchases/purchase-period.ts](frontend/src/features/purchases/purchase-period.ts) | Cálculo de janelas de período no fuso configurado e cliente do endpoint `/api/purchases/trend` |
| [features/purchases/purchase-filters.tsx](frontend/src/features/purchases/purchase-filters.tsx) | Formulário de 8 filtros com validação local (CPF, centavos, datas) e exibição de erros `422` da API |
| [features/purchases/purchases-table.tsx](frontend/src/features/purchases/purchases-table.tsx) | Tabela paginada de transações com abertura do modal de detalhe ao clicar na referência |
| [features/purchases/purchase-detail-modal.tsx](frontend/src/features/purchases/purchase-detail-modal.tsx) | Modal acessível (`dialog`) exibindo cliente, data/hora, totais, itens unitários e observações (`notes`) |
| [features/purchases/recent-purchases.tsx](frontend/src/features/purchases/recent-purchases.tsx) | Lista compacta das 4 transações mais recentes na visão geral com abertura de detalhes |
| [features/purchases/purchase-queue.tsx](frontend/src/features/purchases/purchase-queue.tsx) | Card de status da fila RabbitMQ na visão geral |
| [features/purchases/responsive-purchase-table.tsx](frontend/src/features/purchases/responsive-purchase-table.tsx) | Componente responsivo: tabela em desktop e cards sem rolagem horizontal em telas estreitas |
| [features/purchases/pagination.tsx](frontend/src/features/purchases/pagination.tsx) | Controle acessível de navegação entre páginas |
| [features/purchases/panel-feedback.tsx](frontend/src/features/purchases/panel-feedback.tsx) | Estados padronizados de carregamento, vazio e erro com botão de nova tentativa |
| [features/purchases/format.ts](frontend/src/features/purchases/format.ts) | Formatadores BRL (`pt-BR`), contagem e data no fuso `APP_TIMEZONE` |
| [features/purchases/use-remote-query.ts](frontend/src/features/purchases/use-remote-query.ts) | Re-export do hook SWR centralizado em `lib/query/use-remote-query.ts` |
| [features/purchases/purchases.css](frontend/src/features/purchases/purchases.css) | Estilos de métricas, gráfico, filtros, tabelas responsivas e modal de detalhes |
| [features/integrations/integrations-workspace.tsx](frontend/src/features/integrations/integrations-workspace.tsx) | Painéis de diagnóstico do webhook, fila RabbitMQ e último processamento do worker |
| [features/integrations/integrations.css](frontend/src/features/integrations/integrations.css) | Estilos da tela de integrações |
| [features/reports/report-form.tsx](frontend/src/features/reports/report-form.tsx) | Formulário de seleção de tipo/período e emissão de relatório PDF |
| [features/reports/report-data.ts](frontend/src/features/reports/report-data.ts) | Coleta paginada com teto de ID (`maxId`) para Transações, Clientes e Produtos |
| [features/reports/report-pdf.ts](frontend/src/features/reports/report-pdf.ts) | Geração client-side de PDF A4 com `pdfmake` carregado sob demanda |
| [features/reports/reports.css](frontend/src/features/reports/reports.css) | Estilos do formulário de relatórios |
| [features/orders/orders-workspace.tsx](frontend/src/features/orders/orders-workspace.tsx) · [orders.css](frontend/src/features/orders/orders.css) | Busca de pedidos, formulário de ticket, histórico e controles de aprovação |
| [frontend/tests/dashboard.spec.ts](frontend/tests/dashboard.spec.ts) | Suíte E2E Playwright cobrindo autenticação, filtros, 422, modal de detalhe, drill-down, tendência, fila, integrações, mobile e PDF |

### Infraestrutura da Loja Local (`infra/woocommerce/`)

| Arquivo | Função |
| --- | --- |
| [infra/woocommerce/Dockerfile](infra/woocommerce/Dockerfile) | Imagem WordPress + WP-CLI + WooCommerce pré-empacotado para ambiente local |
| [infra/woocommerce/arctron-local.php](infra/woocommerce/arctron-local.php) | MU-plugin que adiciona campo CPF validado no checkout, libera entrega do webhook para `http://api:80` e bloqueia e-mails externos |
| [infra/woocommerce/order-actions.php](infra/woocommerce/order-actions.php) | MU-plugin que confirma e aplica tickets na loja local com trava por pedido e proteção contra duplicidade |
| [infra/woocommerce/provision-shop](infra/woocommerce/provision-shop) | Instala WordPress e WooCommerce, ativa o tema e executa o provisionamento da loja |
| [infra/woocommerce/provision.php](infra/woocommerce/provision.php) | Prepara catálogo, imagens, cupom `DEMO10` e webhook `order.updated` com segredo sincronizado |
| [infra/woocommerce/run-scheduler](infra/woocommerce/run-scheduler) | Loop do `shop-worker` executando o Action Scheduler para entregar webhooks de forma assíncrona |
| [infra/woocommerce/run-scenarios.php](infra/woocommerce/run-scenarios.php) | Cria pedidos sintéticos por WP-CLI e utiliza o webhook nativo do WooCommerce em ritmo controlado |
| [theme/arctron-store/functions.php](infra/woocommerce/theme/arctron-store/functions.php) | Conecta a vitrine ao catálogo, à ordenação e aos templates nativos do WooCommerce |
| [seo.php](infra/woocommerce/theme/arctron-store/seo.php) · [buying-guide.php](infra/woocommerce/theme/arctron-store/buying-guide.php) | Metadados, canônicas, regras de rastreamento e guia de compra visível no catálogo |
| [theme/arctron-store/style.css](infra/woocommerce/theme/arctron-store/style.css) | Metadados do tema, tipografia e estilos responsivos |
| [header.php](infra/woocommerce/theme/arctron-store/header.php) · [footer.php](infra/woocommerce/theme/arctron-store/footer.php) | Identidade da loja, navegação e links de conta e carrinho |
| [hero.php](infra/woocommerce/theme/arctron-store/hero.php) · [index.php](infra/woocommerce/theme/arctron-store/index.php) | Destaque da vitrine e renderização das páginas WordPress, incluindo os blocos de compra |
| [assets/](infra/woocommerce/theme/arctron-store/assets/) | Fotos WebP da vitrine e do catálogo, fonte local e licença |

---

## Como testar

### Backend (via Docker isolado com `test-db` em `tmpfs`)

```bash
compose=(./bin/compose --profile test)

"${compose[@]}" up -d --wait test-db
"${compose[@]}" run --rm --build api-test sh -c '
  php bin/console lint:yaml config &&
  php bin/console lint:container &&
  php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration &&
  vendor/bin/phpstan analyse --no-progress &&
  vendor/bin/phpunit
'
```

### Frontend (Node 24 na pasta `frontend/`)

```bash
npm ci
npm run api:check
npm run lint
npm run typecheck
npm run build
npx playwright install chromium
npm test
```

Sempre que alterar [backend/openapi.yaml](backend/openapi.yaml), execute `npm run api:generate` em `frontend/` e revise os testes afetados.
