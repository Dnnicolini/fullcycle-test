# Arctron

O Arctron recebe compras pela API ou pela loja WooCommerce e reúne esses dados em um painel com filtros, indicadores, relatórios e gestão de cancelamentos e reembolsos. A loja oferece uma área para o cliente acompanhar pedidos e consultar o histórico.

## Pré-requisitos

- **Git** para clonar o repositório.
- **Docker em execução** com o plugin **Docker Compose 2.24 ou superior**. Os scripts usam o contexto local `default`. No Windows, execute pelo Bash do WSL 2 com a integração do Docker Desktop habilitada para sua distribuição. [Instalar o Compose](https://docs.docker.com/compose/install/) · [Configurar Docker no WSL 2](https://docs.docker.com/desktop/features/wsl/)
- **Bash e OpenSSL** no terminal que vai executar o setup.
- **Internet** na primeira execução para baixar as imagens, dependências e traduções. Deixe livres as portas locais **3100**, **8180** e **8181**.

PHP, Composer, Node.js, os bancos e o RabbitMQ vêm nas imagens Docker. Para rodar os testes do frontend no computador, veja os requisitos adicionais em [Testes](#testes).

```bash
git --version
docker --context default info
docker compose version
openssl version
```

## Primeira execução

Clone o repositório e rode o setup na pasta que contém `compose.yaml`.

```bash
git clone https://github.com/Dnnicolini/fullcycle-test.git
cd fullcycle-test
./bin/setup
```

Se o projeto já estiver clonado, execute apenas `./bin/setup` na raiz. O primeiro build pode levar alguns minutos. O script cria as configurações locais, sobe os serviços, aplica as migrações, cria as contas de demonstração e provisiona o catálogo, o cupom e o webhook da loja. Aguarde a mensagem `Loja local preparada` e a lista final de endereços.

Para atualizar uma loja local instalada anteriormente, atualize o checkout do repositório e rode `./bin/setup` novamente. O setup instala o WooCommerce corrigido da imagem em lojas com uma versão anterior, preservando os pedidos e as contas existentes. [Aviso de segurança do WooCommerce](https://developer.woocommerce.com/2026/12/10/security-update-for-woocommerce-9-8-7-11-3-1/)

| Comando | Quando usar |
| --- | --- |
| `./bin/setup` | Sobe a demonstração completa. O painel recebe compras quando você finaliza um pedido na loja ou executa um cenário. |
| `./bin/setup --seed` | Sobe a demonstração completa e inclui compras sintéticas no painel para explorar gráficos e filtros imediatamente. |
| `./bin/setup --core-only` | Sobe a API, o painel e suas dependências. Para testar o checkout e o webhook do WooCommerce, use o setup completo. |

### Links e acessos

Abra os endereços no navegador da máquina que executa o Docker. Use `127.0.0.1` como nos links abaixo para manter a origem configurada do painel.

| Acesso | Para que serve | Como entrar |
| --- | --- | --- |
| [Painel de compras](http://127.0.0.1:3100/) | Consultar compras, filtros, indicadores, relatórios e situação da integração. | Conta do painel `operador` ou `leitor`. |
| [Swagger da API](http://127.0.0.1:3100/api/docs) | Consultar o contrato REST e executar requisições de consulta no navegador. | A documentação abre direto. Para consultas autenticadas, entre no painel no mesmo navegador. |
| [Saúde da API](http://127.0.0.1:8180/api/health) | Confirmar que o Symfony responde e consegue consultar o PostgreSQL. A resposta esperada é `{"status":"ok"}`. | Acesso público local. |
| [Loja WooCommerce](http://127.0.0.1:8181/) | Ver o catálogo, adicionar produtos ao carrinho e finalizar compras de teste. | A vitrine é pública. O checkout aceita compra com conta ou como visitante. |
| [Meus pedidos](http://127.0.0.1:8181/my-account/orders/) | Consultar os próprios pedidos, seus itens, a situação e as atualizações da loja. | Crie uma conta de comprador com e-mail de teste e senha de sua escolha. |
| [Administração da loja](http://127.0.0.1:8181/wp-admin/) | Administrar produtos, pedidos e configurações do WordPress e do WooCommerce. | Conta de administração `gerente`. |

| Perfil padrão | Login | Senha inicial | Permissões |
| --- | --- | --- | --- |
| Operador do painel | `operador` | `operador123` | Consulta compras, indicadores, relatórios e integrações. Pode abrir e decidir tickets de cancelamento e reembolso. |
| Leitor do painel | `leitor` | `leitor123` | Consulta o painel e gera relatórios. A abertura e a decisão de tickets exigem o perfil de operador. |
| Administrador da loja | `gerente` | `gerente123` | Acessa o administrador do WordPress para gerir a loja. |

Essas credenciais são da demonstração local. As contas do painel, da administração da loja e do comprador são independentes. O setup gera chaves e configurações em arquivos `.env` locais. Os modelos estão em [backend](backend/.env.example), [frontend](frontend/.env.example) e [WooCommerce](infra/woocommerce/.env.example).

### Verificar, pausar e retomar

Depois do primeiro setup, execute na raiz conforme a operação desejada.

| Operação | Comando |
| --- | --- |
| Ver o estado dos contêineres | `./bin/compose --profile commerce ps` |
| Consultar logs da loja e dos workers | `./bin/compose --profile commerce logs --tail=100 shop shop-db shop-worker purchase-worker` |
| Pausar o ambiente e preservar os dados | `./bin/compose --profile commerce stop` |
| Retomar e aguardar os serviços | `./bin/compose --profile commerce up -d --wait` |

### Aviso de tabela na primeira ativação

Versões anteriores do setup podiam exibir `wp_woocommerce_attribute_taxonomies doesn't exist` enquanto o WP-CLI ativava o WooCommerce. O plugin consultava os atributos do catálogo antes de concluir a criação da tabela. O setup agora usa o contexto de frontend para evitar essa consulta antecipada. [Contextos do WP-CLI](https://make.wordpress.org/cli/handbook/references/config/#context-configuration)

Se uma instalação anterior mostrou o aviso e chegou a `Loja local preparada`, abra a vitrine e confira o estado dos serviços com `./bin/compose --profile commerce ps`. Se o setup parar antes da lista final de endereços ou a vitrine falhar, guarde a saída do terminal, confira os logs de `shop` e `shop-db` e rode `./bin/setup` novamente depois de resolver a causa. O setup reaproveita os volumes existentes.

Se a instalação falhar com `port is already allocated`, libere a porta citada antes de rodar o setup outra vez. Se `docker --context default info` falhar, confira se o Docker está em execução e se seu terminal tem acesso a ele.

## Comprar e acompanhar pedidos na loja

1. Abra a loja e selecione **Meus pedidos** no cabeçalho. Crie uma conta com um e-mail de teste e uma senha, ou crie a conta durante a finalização da compra.
2. Adicione um produto ao carrinho e finalize com dados fictícios, como o e-mail `cliente@example.test` e o CPF de teste `00000000434`. Selecione **Pagamento na entrega**, a modalidade simulada da demonstração.
3. Na confirmação, consulte **Acompanhar pedido** para ver a situação. Em **Meus pedidos**, a conta que fez a compra pode consultar o histórico, os itens, os valores e as atualizações publicadas pela loja. Em um pedido em processamento, o cliente pode solicitar o cancelamento pelo detalhe.
4. Entre no painel com a conta de operador ou leitor, abra **Pedidos** e busque a referência `woo:<id>`, usando o número exibido na confirmação da loja.

Ao comprar como visitante, guarde o link privado da confirmação. Para reabri-lo fora da sessão de compra, confirme o e-mail informado no pedido. O acompanhamento mostra a situação no WooCommerce e as notas publicadas para o cliente, como uma atualização de envio. O envio de e-mails fica desativado na demonstração local.

## Para que serve cada tecnologia

| Tecnologia ou serviço | Papel no projeto |
| --- | --- |
| **PHP 8.4 e Symfony** | Implementam a API REST. O Symfony valida compras, autentica o painel, verifica a assinatura do webhook e aplica as regras de pedidos. |
| **PostgreSQL e Doctrine** | Guardam os dados consultados pelo painel. O Doctrine DBAL executa as consultas e o Doctrine Migrations versiona o esquema do banco. |
| **React, Next.js e TypeScript** | Implementam o painel web, os filtros, os gráficos e os relatórios. O Next.js também encaminha ao Symfony as chamadas da interface. |
| **WordPress, WooCommerce e MariaDB** | Formam a loja de teste. O WooCommerce gerencia catálogo, carrinho, checkout e histórico do comprador. O MariaDB guarda os dados da loja. |
| **Action Scheduler e `shop-worker`** | Executam as entregas de webhook agendadas pelo WooCommerce. |
| **RabbitMQ, Symfony Messenger e `purchase-worker`** | O RabbitMQ mantém a fila. O Messenger encaminha as mensagens e o worker as processa para gravar as compras no PostgreSQL. |
| **OpenAPI e Swagger UI** | Descrevem as rotas e os formatos da API e permitem experimentar as consultas no navegador. |
| **Docker Compose** | Sobe e conecta os serviços, disponibiliza os perfis de teste e controla os volumes. |
| **Composer e npm** | Instalam as dependências PHP e JavaScript a partir das versões registradas nos arquivos de lock. |

O fluxo começa no checkout. O WooCommerce envia um webhook assinado ao Symfony, que verifica a assinatura e coloca o evento no RabbitMQ. O `purchase-worker` grava a compra no PostgreSQL. O painel carrega o resultado pela API e mostra o estado da fila em **Integrações**.

## Cenários de integração

Com o ambiente completo em execução, rode na raiz para criar um pedido sintético no WooCommerce.

```bash
./bin/scenarios homolog woo simple --count 1
```

Busque no painel a referência `woo:<id>` exibida no terminal. A resposta `202` confirma a entrada do webhook na fila. Depois que o worker processa a mensagem, a compra aparece em **Pedidos**. Se o pedido demorar a aparecer, confira **Integrações** e os logs de `shop-worker` e `purchase-worker`.

Para exercitar o cancelamento, abra o detalhe do pedido gerado, crie um ticket e aprove a solicitação com a conta de operador. Use o cenário `coupon` para gerar um pedido concluído para o teste de reembolso. O reembolso local simula a devolução na loja.

| Ação | Comando |
| --- | --- |
| Gerar um pedido concluído com cupom | `./bin/scenarios homolog woo coupon --count 1` |
| Listar compras sintéticas disponíveis | `./bin/scenarios homolog seed list` |
| Semear apenas uma compra | `./bin/scenarios homolog seed seed-020` |
| Semear apenas um usuário | `./bin/scenarios homolog users leitor` |
| Executar todos os cenários WooCommerce | `./bin/scenarios homolog woo all --count 5` |
| Semear usuários, compras e executar os cenários | `./bin/scenarios homolog all` |

O modo `prod` de `./bin/scenarios` consulta disponibilidade via HTTP GET. Para usar essa verificação opcional, instale `curl`, configure `ARCTRON_PROD_API_URL` e `ARCTRON_PROD_WOO_URL` com endereços HTTPS e execute `./bin/scenarios prod all`.

## API

O [contrato OpenAPI](backend/openapi.yaml) descreve as rotas, os filtros, a autenticação e as respostas. Para testar uma consulta, entre no painel, abra o Swagger na porta 3100 no mesmo navegador e use **Try it out** em `POST /api/purchases/search`. Para registrar uma compra diretamente, envie o JSON descrito no contrato a `http://127.0.0.1:8180/api/purchases` com o token Bearer `PURCHASE_WRITE_TOKEN` de `backend/.env`. O webhook da loja usa assinatura HMAC e compartilha a regra de idempotência por referência com o registro direto.

| Operação | Rota |
| --- | --- |
| Registrar referência, data, valores, cliente, produtos e observações | `POST /api/purchases` |
| Listar compras com filtros de referência, nome, e-mail, CPF, data e valor | `POST /api/purchases/search` |
| Consultar quantidade, totais e médias de compras, descontos e produtos | `POST /api/purchases/summary` |
| Consultar totais e médias por cliente ou por produto | `POST /api/purchases/breakdown` |

## Testes

### Backend

Execute na raiz depois do setup. O perfil de teste usa um PostgreSQL isolado. O comando verifica o Symfony e as migrações, executa a análise estática com PHPStan e roda a suíte PHPUnit.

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

Instale **Node.js 24 ou superior** e **npm** no computador para rodar os comandos abaixo. A suíte padrão usa Playwright e simula as respostas da API do painel.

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

Com a stack completa em execução via `./bin/setup`, as dependências do frontend instaladas com `npm ci` e o Chromium do Playwright instalado, rode a partir de `frontend`. Em Linux, se o Chromium indicar bibliotecas de sistema ausentes, rode `npx playwright install --with-deps chromium`.

```bash
npm test -- --config playwright.storefront.config.ts
```

Esses testes criam contas e pedidos sintéticos na loja de demonstração e conferem o caminho do checkout até o painel.
