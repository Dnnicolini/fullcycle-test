<?php

declare(strict_types=1);

namespace App\Tests;

use App\Command\SeedUsersCommand;
use App\Orders\Infrastructure\DbalOrderTickets;
use App\Orders\OrderActionConflict;
use App\Orders\OrderActionGateway;
use App\Orders\OrderActionUnavailable;
use App\Orders\OrderTicketAction;
use App\Orders\OrderTicketDecision;
use App\Orders\OrderTickets;
use App\Orders\OrderTicketStatus;
use App\Purchases\Application\PurchaseClosure;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class OrderTicketsTest extends WebTestCase
{
    private const ORIGIN = 'http://127.0.0.1:3100';
    private const OPERATOR = 'tickets-operador';
    private const OPERATOR_PASSWORD = 'senha-sintetica-operador-tickets';
    private const READER_PASSWORD = 'senha-sintetica-leitor-tickets';

    private KernelBrowser $browser;
    private Connection $database;
    private int $wooPurchase;

    protected function setUp(): void
    {
        $this->browser = self::createClient();
        $this->database = self::getContainer()->get(Connection::class);
        self::assertSame('arctron_test', $this->database->fetchOne('SELECT current_database()'));
        $this->database->executeStatement('TRUNCATE order_tickets, purchase_items, purchases, customers, dashboard_users RESTART IDENTITY');
        $customer = $this->database->fetchOne('INSERT INTO customers (cpf_lookup) VALUES (?) RETURNING id', [str_repeat('x', 64)]);
        foreach (['woo:51', 'manual-52'] as $reference) {
            $this->database->insert('purchases', [
                'reference' => $reference,
                'customer_id' => $customer,
                'customer_name' => 'Cliente de teste',
                'customer_email' => 'oculto@example.test',
                'purchased_at' => '2026-12-11T10:00:00+00:00',
                'total_cents' => 1500,
                'discount_cents' => 0,
            ]);
        }
        $this->wooPurchase = (int) $this->database->fetchOne("SELECT id FROM purchases WHERE reference = 'woo:51'");
    }

    public function testReaderMayListAndOnlyGrantedOperatorMayManageTickets(): void
    {
        $this->seedUsers(false);
        self::assertSame(0, (int) $this->database->fetchOne('SELECT COUNT(*) FROM dashboard_users WHERE can_manage_orders'));
        $this->seedUsers(true);
        self::assertSame(self::OPERATOR, $this->database->fetchOne('SELECT username FROM dashboard_users WHERE can_manage_orders'));

        $this->browser->request('GET', '/api/dashboard/orders');
        self::assertResponseStatusCodeSame(401);
        $this->post('/api/dashboard/login', ['username' => 'leitor', 'password' => self::READER_PASSWORD]);
        self::assertResponseStatusCodeSame(204);

        $this->browser->request('GET', '/api/dashboard/orders');
        self::assertResponseIsSuccessful();
        $list = $this->json();
        self::assertFalse($list['canManage']);
        self::assertCount(1, $list['items']);
        self::assertSame('woo:51', $list['items'][0]['reference']);
        self::assertArrayNotHasKey('customerEmail', $list['items'][0]);
        self::assertNull($list['nextBeforeId']);

        $url = '/api/dashboard/orders/'.$this->wooPurchase.'/tickets';
        $input = ['type' => 'refund', 'reason' => 'Teste de devolução'];
        $this->post($url, $input);
        self::assertResponseStatusCodeSame(403);
        $this->post('/api/dashboard/order-tickets/1/decide', ['decision' => 'approve']);
        self::assertResponseStatusCodeSame(403);
        $this->post('/api/dashboard/logout', []);
        self::assertResponseStatusCodeSame(204);
        $this->post('/api/dashboard/login', ['username' => self::OPERATOR, 'password' => self::OPERATOR_PASSWORD]);
        self::assertResponseStatusCodeSame(204);

        $this->browser->request('GET', '/api/dashboard/orders?beforeId=1');
        self::assertResponseIsSuccessful();
        self::assertSame(['items' => [], 'nextBeforeId' => null, 'canManage' => true], $this->json());
        $this->browser->request('GET', '/api/dashboard/orders?beforeId[]=1');
        self::assertResponseStatusCodeSame(422);
        $this->browser->request('GET', '/api/dashboard/orders?reference=woo:51');
        self::assertResponseIsSuccessful();
        self::assertSame('woo:51', $this->json()['items'][0]['reference']);
        $this->browser->request('GET', '/api/dashboard/orders?reference=woo:51&beforeId=1');
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->json()['items']);
        $this->browser->request('GET', '/api/dashboard/orders?reference=manual-52');
        self::assertResponseStatusCodeSame(422);
        $this->post($url, $input, 'https://externo.example.test');
        self::assertResponseStatusCodeSame(403);
        $this->post($url, ['type' => 'refund', 'reason' => '  ']);
        self::assertResponseStatusCodeSame(422);
        $this->post('/api/dashboard/orders/2/tickets', $input);
        self::assertResponseStatusCodeSame(404);
        $this->post($url, $input);
        self::assertResponseStatusCodeSame(201);
        $ticket = $this->json();
        self::assertSame(self::OPERATOR, $ticket['createdBy']);
        self::assertSame('open', $ticket['status']);
        self::assertFalse($ticket['approvalPending']);
        self::assertNull($ticket['resolvedAt']);
        $this->browser->request('GET', '/api/dashboard/orders/'.$this->wooPurchase.'?includeTickets=true');
        self::assertResponseIsSuccessful();
        self::assertSame([
            'status' => 'confirmed',
            'tickets' => [$ticket],
            'canManage' => true,
        ], $this->json()['management']);
        $ticketUrl = '/api/dashboard/order-tickets/'.$ticket['id'].'/decide';
        $this->post($ticketUrl, ['decision' => 'reject']);
        self::assertResponseStatusCodeSame(422);
        $this->post($ticketUrl, ['decision' => 'reject', 'note' => 'Pedido enviado corretamente']);
        self::assertResponseIsSuccessful();
        self::assertSame('rejected', $this->json()['status']);

        $this->database->executeStatement('UPDATE dashboard_users SET can_manage_orders = FALSE WHERE username_key = ?', [self::OPERATOR]);
        $this->post($url, $input);
        self::assertResponseStatusCodeSame(401);
    }

    public function testCursorReturnsOlderWooOrdersWithoutRepeatingPreviousResults(): void
    {
        $this->database->executeStatement(<<<'SQL'
            INSERT INTO purchases (reference, customer_id, customer_name, customer_email, purchased_at, total_cents, discount_cents)
            SELECT 'woo:' || orders.id, customer.id, 'Cliente de teste', 'oculto@example.test', CURRENT_TIMESTAMP, 1500, 0
            FROM generate_series(100, 125) AS orders(id)
            CROSS JOIN customers customer
            SQL);

        $orders = new DbalOrderTickets($this->database);
        $latest = $orders->list(null);
        self::assertCount(25, $latest['items']);
        self::assertSame('woo:125', $latest['items'][0]['reference']);
        self::assertSame('woo:101', $latest['items'][24]['reference']);
        self::assertSame($latest['items'][24]['id'], $latest['nextBeforeId']);

        $older = $orders->list($latest['nextBeforeId']);
        self::assertSame(['woo:100', 'woo:51'], array_column($older['items'], 'reference'));
        self::assertNull($older['nextBeforeId']);
    }

    public function testCustomerCancellationUsesTheSameTicketAndReportsItsDecision(): void
    {
        $send = function (array $payload, bool $signed = true): void {
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
            $this->browser->request('POST', '/api/webhooks/woocommerce/cancellation', server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_WC_WEBHOOK_SIGNATURE' => $signed
                    ? base64_encode(hash_hmac('sha256', $body, $_SERVER['WOOCOMMERCE_WEBHOOK_SECRET'], true))
                    : '',
            ], content: $body);
        };

        $request = ['orderId' => 51, 'operation' => 'request', 'reason' => 'Comprei em duplicidade'];
        $view = ['orderId' => 51, 'operation' => 'view'];
        $send($request, false);
        self::assertResponseStatusCodeSame(401);
        $send($view);
        self::assertResponseIsSuccessful();
        self::assertSame(['ticket' => null], $this->json());
        $send(['orderId' => 999, 'operation' => 'view']);
        self::assertResponseStatusCodeSame(404);
        $send($request);
        self::assertResponseIsSuccessful();
        $ticket = $this->json()['ticket'];
        self::assertSame(['id', 'status'], array_keys($ticket));
        self::assertSame('open', $ticket['status']);
        $send($request);
        self::assertSame(['ticket' => $ticket], $this->json());
        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM order_tickets'));

        $this->seedUsers(true);
        $this->post('/api/dashboard/login', ['username' => self::OPERATOR, 'password' => self::OPERATOR_PASSWORD]);
        self::assertResponseStatusCodeSame(204);
        $this->browser->request('GET', '/api/dashboard/orders?reference=woo:51');
        self::assertSame('Cliente da loja', $this->json()['items'][0]['tickets'][0]['createdBy']);
        $this->post('/api/dashboard/order-tickets/'.$ticket['id'].'/decide', ['decision' => 'reject', 'note' => 'Pedido mantido após atendimento']);
        self::assertResponseIsSuccessful();
        $send($view);
        self::assertSame(['ticket' => ['id' => $ticket['id'], 'status' => 'rejected']], $this->json());
    }

    public function testReaderCanViewWooOrderDetailAfterCancellation(): void
    {
        $this->seedUsers(false);
        $this->database->update('purchases', [
            'discount_cents' => 500,
            'item_count' => 2,
            'notes' => 'Pedido de teste com dois cabos.',
        ], ['id' => $this->wooPurchase]);
        $product = $this->database->fetchOne(<<<'SQL'
            INSERT INTO products (name, normalized_name) VALUES ('Cabo de teste', 'cabo de teste')
            ON CONFLICT (normalized_name) DO UPDATE SET name = EXCLUDED.name
            RETURNING id
            SQL);
        $this->database->insert('purchase_items', [
            'purchase_id' => $this->wooPurchase,
            'product_id' => $product,
            'name' => 'Cabo de teste',
            'quantity' => 2,
            'unit_price_cents' => 1000,
            'subtotal_cents' => 2000,
        ]);

        $url = '/api/dashboard/orders/'.$this->wooPurchase;
        $this->browser->request('GET', $url);
        self::assertResponseStatusCodeSame(401);
        $this->browser->request('GET', $url.'?includeTickets=true');
        self::assertResponseStatusCodeSame(401);
        $this->post('/api/dashboard/login', ['username' => 'leitor', 'password' => self::READER_PASSWORD]);
        self::assertResponseStatusCodeSame(204);

        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        $detail = $this->json();
        self::assertSame([
            'id' => $this->wooPurchase,
            'reference' => 'woo:51',
            'purchasedAt' => '2026-12-11T10:00:00.000000Z',
            'totalCents' => 1500,
            'discountCents' => 500,
            'customerName' => 'Cliente de teste',
            'itemCount' => 2,
            'notes' => 'Pedido de teste com dois cabos.',
            'items' => [['name' => 'Cabo de teste', 'quantity' => 2, 'unitPriceCents' => 1000, 'subtotalCents' => 2000]],
        ], $detail);

        $this->browser->request('GET', $url.'?includeTickets=true');
        self::assertResponseIsSuccessful();
        self::assertSame($detail + ['management' => [
            'status' => 'confirmed',
            'tickets' => [],
            'canManage' => false,
        ]], $this->json());

        $this->browser->request('GET', $url.'?includeTickets=false');
        self::assertResponseIsSuccessful();
        self::assertSame($detail, $this->json());

        $this->browser->request('GET', $url.'?includeTickets[]=true');
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('includeTickets', $this->json()['errors']);

        $manualPurchase = (int) $this->database->fetchOne("SELECT id FROM purchases WHERE reference = 'manual-52'");
        $this->browser->request('GET', '/api/dashboard/orders/'.$manualPurchase);
        self::assertResponseStatusCodeSame(404);
        $this->browser->request('GET', '/api/dashboard/orders/'.$manualPurchase.'?includeTickets=true');
        self::assertResponseStatusCodeSame(404);
        $this->browser->request('GET', '/api/dashboard/orders/999999');
        self::assertResponseStatusCodeSame(404);

        $this->database->update('purchases', ['status' => 'cancelled'], ['id' => $this->wooPurchase]);
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSame($detail, $this->json());
        $this->browser->request('GET', $url.'?includeTickets=true');
        self::assertResponseIsSuccessful();
        self::assertSame($detail + ['management' => [
            'status' => 'cancelled',
            'tickets' => [],
            'canManage' => false,
        ]], $this->json());
        $this->browser->request('GET', '/api/purchases/'.$this->wooPurchase);
        self::assertResponseStatusCodeSame(404);
    }

    public function testExternallyClosedOrderKeepsItsTicketHistoryWithoutEnteringTheReviewQueue(): void
    {
        $gateway = $this->createMock(OrderActionGateway::class);
        $gateway->expects($this->never())->method('apply');
        $orders = new OrderTickets(
            new DbalOrderTickets($this->database),
            $gateway,
            self::getContainer()->get(PurchaseClosure::class),
        );
        $ticket = $orders->open($this->wooPurchase, OrderTicketAction::Cancel, 'Solicitação ainda em análise', self::OPERATOR);
        $this->database->update('purchases', ['status' => 'cancelled'], ['id' => $this->wooPurchase]);

        $this->seedUsers(false);
        $this->post('/api/dashboard/login', ['username' => 'leitor', 'password' => self::READER_PASSWORD]);
        self::assertResponseStatusCodeSame(204);
        $this->post('/api/purchases/operations', ['status' => 'review']);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->json()['items']);
        $this->post('/api/purchases/operations', ['status' => 'closed']);
        self::assertResponseIsSuccessful();
        $items = $this->json()['items'];
        self::assertSame(['woo:51'], array_column($items, 'reference'));
        self::assertSame('cancelled', $items[0]['status']);
        self::assertNull($items[0]['ticketState']);

        $this->browser->request('GET', '/api/dashboard/orders?reference=woo:51');
        self::assertResponseIsSuccessful();
        $listTicket = $this->json()['items'][0]['tickets'][0];
        self::assertSame($ticket->id, $listTicket['id']);

        $this->browser->request('GET', '/api/dashboard/orders/'.$this->wooPurchase.'?includeTickets=true');
        self::assertResponseIsSuccessful();
        self::assertSame([
            'status' => 'cancelled',
            'tickets' => [$listTicket],
            'canManage' => false,
        ], $this->json()['management']);

        try {
            $orders->decide($ticket->id, OrderTicketDecision::Approve, null, self::OPERATOR);
            self::fail('Um pedido encerrado não aceita uma nova aprovação.');
        } catch (OrderActionConflict) {
            self::assertSame(OrderTicketStatus::Rejected, $orders->decide($ticket->id, OrderTicketDecision::Reject, 'Já encerrado na loja', self::OPERATOR)->status);
        }
    }

    public function testTimeoutCanBeRetriedWithTheSameTicketAndNeverAppliesAnotherAction(): void
    {
        $gateway = $this->createMock(OrderActionGateway::class);
        $calls = [];
        $gateway->expects($this->exactly(2))->method('apply')->willReturnCallback(
            static function (int $order, int $ticket, OrderTicketAction $action) use (&$calls): void {
                $calls[] = [$order, $ticket, $action];
                if (count($calls) === 1) {
                    throw new OrderActionUnavailable();
                }
            },
        );
        $ticketStore = new DbalOrderTickets($this->database);
        $orders = new OrderTickets($ticketStore, $gateway, self::getContainer()->get(PurchaseClosure::class));
        $ticket = $orders->open($this->wooPurchase, OrderTicketAction::Refund, 'Teste de reembolso', self::OPERATOR);
        self::assertEquals($ticket, $orders->open($this->wooPurchase, OrderTicketAction::Refund, 'Pedido repetido', self::OPERATOR));

        try {
            $orders->decide($ticket->id, OrderTicketDecision::Approve, null, self::OPERATOR);
            self::fail('A indisponibilidade deve permitir retomada do ticket.');
        } catch (OrderActionUnavailable) {
            self::assertTrue($ticketStore->getTicket($ticket->id)->approvalPending);
        }

        try {
            $orders->decide($ticket->id, OrderTicketDecision::Reject, 'Outra decisão', self::OPERATOR);
            self::fail('Um resultado externo indefinido impede rejeitar o ticket.');
        } catch (OrderActionConflict) {
            self::assertSame(OrderTicketStatus::Open, $ticketStore->getTicket($ticket->id)->status);
        }

        $resolved = $orders->decide($ticket->id, OrderTicketDecision::Approve, 'Conferido', self::OPERATOR);
        self::assertSame(OrderTicketStatus::Approved, $resolved->status);
        self::assertSame('Conferido', $resolved->decisionNote);
        self::assertSame(self::OPERATOR, $resolved->resolvedBy);
        self::assertFalse($resolved->approvalPending);
        self::assertSame([[51, $ticket->id, OrderTicketAction::Refund], [51, $ticket->id, OrderTicketAction::Refund]], $calls);
        self::assertEquals($resolved, $orders->decide($ticket->id, OrderTicketDecision::Approve, null, self::OPERATOR));
        self::assertSame('cancelled', $ticketStore->management($this->wooPurchase)['status']);
    }

    public function testDefinitiveRefusalLeavesTicketOpenForRejection(): void
    {
        $gateway = $this->createMock(OrderActionGateway::class);
        $gateway->expects($this->once())->method('apply')->willThrowException(new OrderActionConflict('O pedido está encerrado na loja.'));
        $ticketStore = new DbalOrderTickets($this->database);
        $orders = new OrderTickets($ticketStore, $gateway, self::getContainer()->get(PurchaseClosure::class));
        $ticket = $orders->open($this->wooPurchase, OrderTicketAction::Cancel, 'Teste de cancelamento', self::OPERATOR);

        try {
            $orders->decide($ticket->id, OrderTicketDecision::Approve, null, self::OPERATOR);
            self::fail('A recusa definitiva deve ser informada.');
        } catch (OrderActionConflict) {
            self::assertFalse($ticketStore->getTicket($ticket->id)->approvalPending);
        }

        $resolved = $orders->decide($ticket->id, OrderTicketDecision::Reject, 'Pedido encerrado', self::OPERATOR);
        self::assertSame(OrderTicketStatus::Rejected, $resolved->status);
        self::assertSame('confirmed', $ticketStore->management($this->wooPurchase)['status']);
    }

    public function testPurchaseClosureRollsBackWithTheTicketTransaction(): void
    {
        $ticketStore = new DbalOrderTickets($this->database);
        $purchases = self::getContainer()->get(PurchaseClosure::class);
        $rollback = new \RuntimeException('Falha simulada antes de salvar a decisão.');

        try {
            $ticketStore->transactional(function () use ($ticketStore, $purchases, $rollback): never {
                self::assertSame('confirmed', $ticketStore->lockPurchase($this->wooPurchase)['status']);
                $purchases->closeExisting($this->wooPurchase);
                self::assertSame('cancelled', $ticketStore->lockPurchase($this->wooPurchase)['status']);

                throw $rollback;
            });
        } catch (\RuntimeException $error) {
            self::assertSame($rollback, $error);
        }

        self::assertSame('confirmed', $ticketStore->management($this->wooPurchase)['status']);
    }

    private function seedUsers(bool $enableOrderManagement): void
    {
        $command = new SeedUsersCommand(
            $this->database,
            self::getContainer()->get(UserPasswordHasherInterface::class),
            self::OPERATOR,
            '',
            password_hash(self::OPERATOR_PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
            self::READER_PASSWORD,
            '',
            enableOperatorOrderManagement: $enableOrderManagement,
        );
        self::assertSame(0, (new CommandTester($command))->execute([]));
    }

    /** @param array<string, string> $payload */
    private function post(string $url, array $payload, string $origin = self::ORIGIN): void
    {
        $this->browser->request('POST', $url, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => $origin,
        ], content: json_encode((object) $payload, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function json(): array
    {
        return json_decode((string) $this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
