<?php

declare(strict_types=1);

namespace App\Tests;

use App\Command\SeedUsersCommand;
use App\Integration\IntegrationActivity;
use App\Integration\QueuedPurchaseMessage;
use App\Purchases\Application\PurchaseInput;
use App\Purchases\Infrastructure\CpfLookup;
use App\Purchases\Infrastructure\DbalPurchaseWriter;
use App\Security\DashboardUser;
use Doctrine\DBAL\Connection;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Messenger\Worker;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Yaml\Yaml;

final class PurchaseApiTest extends WebTestCase
{
    private const CPF = '529.982.247-25';
    private const EMAIL = 'cliente-teste@example.test';

    private KernelBrowser $browser;
    private Connection $database;

    protected function setUp(): void
    {
        $this->browser = self::createClient();
        $this->database = self::getContainer()->get(Connection::class);
        self::assertSame('arctron_test', $this->database->fetchOne('SELECT current_database()'));
        $this->database->executeStatement('TRUNCATE order_tickets, purchase_items, purchases, customers, products, integration_activity, audit_logs, dashboard_users, pending_purchase_cancellations RESTART IDENTITY');
        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:seed-users'));
        self::assertSame(0, $tester->execute(['username' => $_SERVER['DASHBOARD_USER']]));
    }

    public function testSessionCredentialsAndOriginBoundaries(): void
    {
        $this->browser->request('GET', '/api/dashboard/session');
        self::assertResponseStatusCodeSame(401);
        $this->browser->request('GET', '/api/dashboard/queue');
        self::assertResponseStatusCodeSame(401);
        $this->browser->request('GET', '/api/dashboard/integrations');
        self::assertResponseStatusCodeSame(401);
        self::assertSame(401, $this->dashboardPost('/api/purchases/search'));
        self::assertSame(401, $this->post('/api/purchases/summary', server: $this->origin() + $this->authorization()));
        self::assertSame(403, $this->post('/api/dashboard/login', $this->credentials()));
        self::assertSame(403, $this->post('/api/dashboard/login', $this->credentials(), ['HTTP_ORIGIN' => 'https://example.test']));
        self::assertSame(403, $this->post('/api/purchases/search', [], ['HTTP_ORIGIN' => 'https://example.test']));
        self::assertSame(403, $this->post('/api/purchases/trend', ['period' => '30d'], ['HTTP_ORIGIN' => 'https://example.test']));
        self::assertSame(401, $this->dashboardPost('/api/purchases/search'));

        $this->login();
        $cookies = $this->browser->getResponse()->headers->getCookies();
        self::assertCount(1, $cookies);
        // BrowserKit uses a mock session cookie; the native storage name comes from Symfony's options.
        self::assertSame('arctron_session', self::getContainer()->getParameter('session.storage.options')['name']);
        self::assertSame('/', $cookies[0]->getPath());
        self::assertTrue($cookies[0]->isHttpOnly());
        self::assertSame('lax', $cookies[0]->getSameSite());
        self::assertStringNotContainsString('domain=', strtolower((string) $cookies[0]));

        $this->browser->request('GET', '/api/dashboard/session');
        self::assertResponseStatusCodeSame(204);
        self::assertNotEmpty($this->browser->getResponse()->headers->get('X-Request-Id'));
        self::assertSame(401, $this->post('/api/purchases', $this->payload('REST-001')));
        self::assertSame(200, $this->dashboardPost('/api/purchases/search'));
        self::assertTrue($this->browser->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSame(403, $this->post('/api/dashboard/logout', server: ['HTTP_ORIGIN' => 'https://example.test']));
        self::assertSame(204, $this->dashboardPost('/api/dashboard/logout'));
        self::assertSame(401, $this->dashboardPost('/api/purchases/search'));
    }

    public function testLoginAttemptsAreLimited(): void
    {
        $server = $this->origin() + ['REMOTE_ADDR' => '192.0.2.2'];
        $credentials = ['username' => 'operador-limite', 'password' => 'senha-incorreta'];
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            self::assertSame(401, $this->post('/api/dashboard/login', $credentials, $server));
        }
        self::assertSame(429, $this->post('/api/dashboard/login', $credentials, $server));
    }

    public function testSeedUsersCanSelectOneAndPreservesExistingCredentials(): void
    {
        $readerPassword = 'senha-sintetica-exclusiva-leitor';
        $tester = new CommandTester(new SeedUsersCommand(
            $this->database,
            self::getContainer()->get(UserPasswordHasherInterface::class),
            $_SERVER['DASHBOARD_USER'],
            '',
            password_hash('outra-senha-sintetica', PASSWORD_BCRYPT, ['cost' => 4]),
            $readerPassword,
            '',
        ));

        self::assertSame(0, $tester->execute(['--list' => true]));
        self::assertSame([$_SERVER['DASHBOARD_USER'], 'leitor'], explode("\n", trim($tester->getDisplay(true))));
        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM dashboard_users'));
        self::assertSame(2, $tester->execute(['username' => 'ausente']));
        self::assertSame(0, $tester->execute(['username' => 'LEITOR']));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('0 usuários criados, 2 já existentes', $tester->getDisplay());
        self::assertSame(2, (int) $this->database->fetchOne('SELECT COUNT(*) FROM dashboard_users'));

        $this->login();
        self::assertSame(204, $this->dashboardPost('/api/dashboard/logout'));
        self::assertSame(204, $this->post('/api/dashboard/login', ['username' => 'LEITOR', 'password' => $readerPassword], $this->origin()));
        $this->browser->request('GET', '/api/dashboard/session');
        self::assertResponseStatusCodeSame(204);
    }

    public function testDisablingUserRevokesDashboardSession(): void
    {
        $this->login();
        $this->database->executeStatement('UPDATE dashboard_users SET enabled = FALSE WHERE username_key = ?', [$_SERVER['DASHBOARD_USER']]);

        $this->browser->request('GET', '/api/dashboard/session');
        self::assertResponseStatusCodeSame(401);
        self::assertSame(401, $this->post('/api/dashboard/login', $this->credentials(), $this->origin()));
    }

    public function testSeedUserPasswordUpdateIsLocalAndPreservesAccessFlags(): void
    {
        $username = $_SERVER['DASHBOARD_USER'];
        $arguments = ['username' => $username, '--update-password' => true];
        $application = new Application(self::$kernel);
        $disabled = new CommandTester($application->find('app:seed-users'));
        self::assertSame(2, $disabled->execute($arguments));
        self::assertStringContainsString('desabilitada neste ambiente', $disabled->getDisplay());
        $this->login();

        $newPassword = 'senha-sintetica-alterada';
        $passwordHasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $local = new CommandTester(new SeedUsersCommand($this->database, $passwordHasher, $username, $newPassword, '', 'leitor-sintetico', '', true));
        self::assertSame(2, $local->execute(['--update-password' => true]));
        self::assertSame(2, $local->execute($arguments + ['--list' => true]));
        self::assertSame(2, $local->execute(['username' => 'leitor', '--update-password' => true]));
        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM dashboard_users'));

        $this->database->executeStatement('UPDATE dashboard_users SET enabled = FALSE, can_read = FALSE WHERE username_key = ?', [$username]);
        self::assertSame(0, $local->execute($arguments));
        self::assertStringContainsString('Senha atualizada.', $local->getDisplay());
        $updated = $this->database->fetchAssociative('SELECT password_hash, enabled, can_read FROM dashboard_users WHERE username_key = ?', [$username]);
        self::assertIsArray($updated);
        self::assertFalse($updated['enabled']);
        self::assertFalse($updated['can_read']);
        self::assertTrue($passwordHasher->isPasswordValid(new DashboardUser($username, $updated['password_hash'], false), $newPassword));

        self::assertSame(0, $local->execute($arguments));
        self::assertStringContainsString('já está em uso', $local->getDisplay());
        self::assertTrue(hash_equals($updated['password_hash'], $this->database->fetchOne('SELECT password_hash FROM dashboard_users WHERE username_key = ?', [$username])));
    }

    public function testDuplicateReturnsExistingIdAndRollsBackUnrelatedCustomer(): void
    {
        self::assertSame(201, $this->post('/api/purchases', $this->payload('REST-001'), $this->authorization()));
        $first = $this->response();

        $replay = $this->payload('REST-001');
        $replay['customer']['cpf'] = '111.444.777-35';
        $replay['totalCents'] = 1;

        self::assertSame(200, $this->post('/api/purchases', $replay, $this->authorization()));
        self::assertSame(['id' => $first['id'], 'reference' => 'REST-001', 'created' => false], $this->response());
        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM customers'));
        self::assertSame(2200, (int) $this->database->fetchOne('SELECT total_cents FROM purchases'));
        self::assertSame(3, (int) $this->database->fetchOne('SELECT item_count FROM purchases'));
        self::assertSame(2, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchase_items'));
        self::assertSame(hash_hmac('sha256', '52998224725', $_SERVER['CPF_LOOKUP_KEY']), $this->database->fetchOne('SELECT cpf_lookup FROM customers'));
    }

    public function testCombinedFiltersSnapshotPaginationAndAuditLogDoNotExposePii(): void
    {
        $this->createPurchase('REST-001');
        $this->createPurchase('REST-002', ['purchasedAt' => '2026-12-10T04:00:00Z']);
        $this->createPurchase('REST-003', ['purchasedAt' => '2026-12-11T04:00:00Z']);
        $this->createPurchase('REST-004', ['purchasedAt' => '2026-12-10T03:59:59Z']);
        $this->login();

        $filters = [
            'customerName' => 'cliente DEMO',
            'customerEmail' => strtoupper(self::EMAIL),
            'customerCpf' => self::CPF,
            'dateFrom' => '2026-12-10',
            'dateTo' => '2026-12-10',
            'minTotalCents' => 2200,
            'maxTotalCents' => 2200,
            'pageSize' => 1,
        ];
        self::assertSame(200, $this->dashboardPost('/api/purchases/search', $filters));
        $firstPage = $this->response();
        self::assertSame('REST-002', $firstPage['items'][0]['reference']);
        self::assertSame(3, $firstPage['items'][0]['itemCount']);
        self::assertSame(['page' => 1, 'pageSize' => 1, 'totalItems' => 2, 'totalPages' => 2], $firstPage['pagination']);
        self::assertIsInt($firstPage['snapshotMaxId']);
        self::assertStringNotContainsString(self::CPF, $this->browser->getResponse()->getContent());
        self::assertStringNotContainsString(self::EMAIL, $this->browser->getResponse()->getContent());

        // Inserting a newer purchase during export must not shift page 2 when maxId snapshot is sent.
        $this->createPurchase('REST-005', ['purchasedAt' => '2026-12-10T05:00:00Z']);

        self::assertSame(200, $this->dashboardPost('/api/purchases/search', $filters + ['page' => 2, 'maxId' => $firstPage['snapshotMaxId']]));
        self::assertSame('REST-001', $this->response()['items'][0]['reference']);
        self::assertSame(2, $this->response()['pagination']['totalItems']);

        self::assertSame(200, $this->dashboardPost('/api/purchases/search', ['reference' => 'REST-001']));
        self::assertSame(1, $this->response()['pagination']['totalItems']);
        self::assertSame(200, $this->dashboardPost('/api/purchases/search', ['customerName' => '%']));
        self::assertSame([], $this->response()['items']);

        // LGPD audit trail records actor and filter field names, never raw CPF or email.
        $auditRows = $this->database->fetchAllAssociative('SELECT actor, action, metadata::text AS metadata FROM audit_logs ORDER BY id ASC');
        self::assertGreaterThanOrEqual(2, count($auditRows));
        self::assertSame($_SERVER['DASHBOARD_USER'], $auditRows[0]['actor']);
        self::assertSame('purchase_search', $auditRows[0]['action']);
        self::assertStringContainsString('customerCpf', $auditRows[0]['metadata']);
        self::assertStringNotContainsString(self::CPF, $auditRows[0]['metadata']);
        self::assertStringNotContainsString(self::EMAIL, $auditRows[0]['metadata']);
    }

    public function testSummaryBreakdownAndTrendEndpointsMatchOpenApiContract(): void
    {
        $this->createPurchase('REST-001', ['purchasedAt' => '2026-11-12T12:00:00Z']);
        $this->createPurchase('REST-002', [
            'purchasedAt' => '2026-12-10T12:00:00Z',
            'totalCents' => 2000,
            'discountCents' => 0,
            'items' => [
                ['name' => 'Caneca', 'quantity' => 1, 'unitPriceCents' => 1000],
                ['name' => 'caneca', 'quantity' => 1, 'unitPriceCents' => 1000],
            ],
        ]);
        $this->login();

        self::assertSame(200, $this->dashboardPost('/api/purchases/summary'));
        $summary = $this->response();
        self::assertSame([
            'purchaseCount' => 2,
            'totalCents' => 4200,
            'averageCents' => 2100,
            'discountTotalCents' => 300,
            'discountAverageCents' => 150,
            'productTotalCents' => 4500,
            'productAverageCents' => 2250,
        ], $summary);
        $this->assertMatchesOpenApiSchema('PurchaseSummary', $summary);

        self::assertSame(200, $this->dashboardPost('/api/purchases/breakdown', ['groupBy' => 'product']));
        $breakdown = $this->response();
        $this->assertMatchesOpenApiSchema('BreakdownPage', $breakdown);
        self::assertSame([
            ['id' => 2, 'name' => 'Caneca', 'purchaseCount' => 2, 'totalCents' => 4000, 'averageCents' => 2000],
            ['id' => 1, 'name' => 'Adesivo', 'purchaseCount' => 1, 'totalCents' => 500, 'averageCents' => 500],
        ], $breakdown['items']);

        self::assertSame(200, $this->dashboardPost('/api/purchases/breakdown', ['groupBy' => 'customer']));
        self::assertSame(2100, $this->response()['items'][0]['averageCents']);

        // Single SQL query time-series trend endpoint
        self::assertSame(200, $this->dashboardPost('/api/purchases/trend', [
            'period' => '30d',
            'dateFrom' => '2026-11-11',
            'dateTo' => '2026-12-10',
        ]));
        $trend = $this->response();
        $this->assertMatchesOpenApiSchema('TrendResult', $trend);
        self::assertCount(6, $trend['points']);
        self::assertSame('2026-11-11', $trend['points'][0]['dateFrom']);
        self::assertSame('2026-11-15', $trend['points'][0]['dateTo']);
        self::assertSame(2500, $trend['points'][0]['grossCents']);
        self::assertSame(300, $trend['points'][0]['discountCents']);
        self::assertSame(2000, $trend['points'][5]['grossCents']);
        self::assertSame(0, $trend['points'][5]['discountCents']);

        self::assertSame(200, $this->dashboardPost('/api/purchases/summary', ['reference' => 'ausente']));
        self::assertSame(0, $this->response()['purchaseCount']);
        self::assertNull($this->response()['productAverageCents']);
    }

    public function testOperationsCanSelectTheExactCustomerFromTheRanking(): void
    {
        $customer = $this->payload('')['customer'];
        $this->createPurchase('CLIENTE-ANTIGO', [
            'customer' => ['name' => 'Nome anterior'] + $customer,
            'purchasedAt' => '2026-12-09T12:00:00Z',
        ]);
        $this->createPurchase('CLIENTE-ATUAL');
        $this->createPurchase('CLIENTE-HOMONIMO', ['customer' => ['cpf' => '111.444.777-35'] + $customer]);
        $this->login();

        self::assertSame(200, $this->dashboardPost('/api/purchases/breakdown', ['groupBy' => 'customer']));
        [$customerGroup, $otherGroup] = $this->response()['items'];
        self::assertSame($customerGroup['name'], $otherGroup['name']);
        self::assertNotSame($customerGroup['id'], $otherGroup['id']);
        self::assertSame(2, $customerGroup['purchaseCount']);

        $route = '/api/purchases/operations';
        self::assertSame(200, $this->dashboardPost($route, ['customerId' => $customerGroup['id']]));
        $items = $this->response()['items'];
        self::assertSame(['CLIENTE-ATUAL', 'CLIENTE-ANTIGO'], array_column($items, 'reference'));
        self::assertSame($customerGroup['totalCents'], array_sum(array_column($items, 'totalCents')));
        self::assertSame(200, $this->dashboardPost($route, ['customerName' => $customerGroup['name']]));
        self::assertEqualsCanonicalizing(['CLIENTE-ATUAL', 'CLIENTE-HOMONIMO'], array_column($this->response()['items'], 'reference'));
        self::assertSame(422, $this->dashboardPost($route, ['customerId' => 0]));
    }

    public function testCpfKeyRotationPreservesCustomerIdentity(): void
    {
        $oldKey = 'anterior-sintetica-de-busca-de-cpf-32-bytes';
        $currentKey = 'atual-sintetica-de-busca-de-cpf-32-bytes';
        $oldLookup = new CpfLookup($oldKey);
        $currentLookup = new CpfLookup($currentKey, $oldKey);
        $original = PurchaseInput::fromPayload($this->payload('CPF-ANTES'));
        $updated = PurchaseInput::fromPayload($this->payload('CPF-DEPOIS'));

        (new DbalPurchaseWriter($this->database, $oldLookup))->saveIfNew($original);
        $id = $this->database->fetchOne('SELECT customer_id FROM purchases WHERE reference = ?', [$original->reference]);
        (new DbalPurchaseWriter($this->database, $currentLookup))->saveIfNew($updated);

        self::assertSame($id, $this->database->fetchOne('SELECT customer_id FROM purchases WHERE reference = ?', [$updated->reference]));
        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM customers'));
        self::assertSame($currentLookup->hash($updated->customerCpf), $this->database->fetchOne('SELECT cpf_lookup FROM customers'));
    }

    public function testReportExportsOnlyConfirmedPurchasesForTheSelectedDates(): void
    {
        $route = '/api/purchases/report';
        $dates = ['dateFrom' => '2026-12-10', 'dateTo' => '2026-12-10'];
        $filters = ['report' => 'orders'] + $dates;
        self::assertSame(401, $this->dashboardPost($route, $filters));

        $this->createPurchase('REL-CONFIRMADO');
        $this->createPurchase('REL-CANCELADO');
        $this->createPurchase('REL-FORA-DO-PERIODO', ['purchasedAt' => '2026-12-10T03:59:59Z']);
        $this->database->update('purchases', ['status' => 'cancelled'], ['reference' => 'REL-CANCELADO']);
        $this->login();

        self::assertSame(403, $this->post($route, $filters, ['HTTP_ORIGIN' => 'https://untrusted.example']));
        self::assertSame(422, $this->dashboardPost($route, ['report' => 'unknown'] + $dates));
        self::assertSame(422, $this->dashboardPost($route, ['report' => 'orders', 'dateFrom' => $dates['dateFrom']]));
        self::assertSame(200, $this->dashboardPost($route, $filters));
        $orders = $this->response();
        self::assertSame('orders', $orders['report']);
        self::assertSame(['REL-CONFIRMADO'], array_column($orders['items'], 'reference'));
        self::assertTrue($this->browser->getResponse()->headers->hasCacheControlDirective('no-store'));

        self::assertSame(200, $this->dashboardPost($route, ['report' => 'customer'] + $dates));
        $customers = $this->response();
        self::assertSame('customer', $customers['report']);
        self::assertCount(1, $customers['items']);
        self::assertSame(1, $customers['items'][0]['purchaseCount']);
        self::assertSame(2200, $customers['items'][0]['totalCents']);
    }

    public function testOperationsListsPurchasesAndTicketStatesWithoutChangingAnalytics(): void
    {
        $route = '/api/purchases/operations';
        self::assertSame(401, $this->dashboardPost($route));
        self::assertSame(403, $this->post($route, server: ['HTTP_ORIGIN' => 'https://untrusted.example']));

        $this->createPurchase('REST-OPS');
        self::assertSame(202, $this->webhook($this->order()));
        $this->consumePurchases();
        self::assertSame(202, $this->webhook(['id' => 124] + $this->order()));
        $this->consumePurchases();
        self::assertSame(202, $this->webhook(['id' => 124, 'status' => 'refunded'] + $this->order()));
        $this->consumePurchases();
        $this->database->executeStatement(<<<'SQL'
            INSERT INTO order_tickets (purchase_id, type, reason, created_by)
            SELECT id, 'cancel', 'Solicitação privada', 'Cliente' FROM purchases WHERE reference = 'woo:123'
            SQL);
        $this->database->executeStatement(<<<'SQL'
            INSERT INTO order_tickets (purchase_id, type, status, reason, created_by, resolved_at, resolved_by)
            SELECT id, 'refund', 'approved', 'Reembolso aprovado', 'Operador', CURRENT_TIMESTAMP, 'Operador'
            FROM purchases WHERE reference = 'woo:124'
            SQL);

        $this->login();
        self::assertSame(200, $this->dashboardPost($route, ['customerCpf' => self::CPF]));
        $page = $this->response();
        $purchases = array_column($page['items'], null, 'reference');
        self::assertSame(3, $page['pagination']['totalItems']);
        self::assertSame('api', $purchases['REST-OPS']['origin']);
        self::assertNull($purchases['REST-OPS']['ticketState']);
        self::assertSame('woocommerce', $purchases['woo:123']['origin']);
        self::assertSame('confirmed', $purchases['woo:123']['status']);
        self::assertSame('pending_cancel', $purchases['woo:123']['ticketState']);
        self::assertSame('cancelled', $purchases['woo:124']['status']);
        self::assertSame('refunded', $purchases['woo:124']['ticketState']);
        $content = (string) $this->browser->getResponse()->getContent();
        self::assertStringNotContainsString(self::CPF, $content);
        self::assertStringNotContainsString(self::EMAIL, $content);
        self::assertStringNotContainsString('Solicitação privada', $content);
        self::assertSame('purchase_operations', $this->database->fetchOne('SELECT action FROM audit_logs'));

        foreach (['confirmed' => 'REST-OPS', 'review' => 'woo:123', 'closed' => 'woo:124'] as $status => $reference) {
            self::assertSame(200, $this->dashboardPost($route, ['status' => $status]));
            self::assertSame([$reference], array_column($this->response()['items'], 'reference'));
        }
        self::assertSame(200, $this->dashboardPost($route, ['pageSize' => 1, 'maxId' => $purchases['woo:123']['id']]));
        $paged = $this->response();
        self::assertSame(2, $paged['pagination']['totalItems']);
        self::assertCount(1, $paged['items']);
        self::assertSame($purchases['woo:123']['id'], $paged['snapshotMaxId']);
        self::assertSame(422, $this->dashboardPost($route, ['status' => 'unknown']));

        self::assertSame(200, $this->dashboardPost('/api/purchases/search'));
        self::assertSame(['woo:123', 'REST-OPS'], array_column($this->response()['items'], 'reference'));
    }

    public function testWebhookAuthenticatesProcessesIdempotentlyAndHandlesCancellation(): void
    {
        $order = $this->order();
        self::assertSame(401, $this->post('/api/webhooks/woocommerce', $order, [
            'HTTP_X_WC_WEBHOOK_TOPIC' => 'order.updated',
            'HTTP_X_WC_WEBHOOK_SIGNATURE' => 'assinatura-incorreta',
        ]));
        self::assertCount(0, $this->purchaseTransport()->getSent());
        self::assertSame(0, (int) $this->database->fetchOne('SELECT COUNT(*) FROM integration_activity'));
        self::assertSame(204, $this->webhook(['status' => 'pending'] + $order));
        self::assertCount(0, $this->purchaseTransport()->getSent());
        self::assertSame('ignored', $this->activityOutcome('webhook'));
        self::assertSame(422, $this->webhook(['billing' => []] + $order));
        self::assertCount(0, $this->purchaseTransport()->getSent());
        self::assertSame('invalid_order', $this->activityOutcome('webhook'));

        self::assertSame(202, $this->webhook($order, ['HTTP_X_REQUEST_ID' => 'corr-woo-001']));
        self::assertResponseHeaderSame('X-Request-Id', 'corr-woo-001');
        self::assertSame(0, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
        self::assertSame('queued', $this->activityOutcome('webhook'));
        self::assertFalse($this->activityOutcome('worker'));
        $transport = $this->purchaseTransport();
        self::assertCount(1, $transport->getSent());
        $envelope = $transport->getSent()[0];
        $queued = $envelope->getMessage();
        self::assertInstanceOf(QueuedPurchaseMessage::class, $queued);
        self::assertSame('corr-woo-001', $queued->correlationId);
        $encoded = json_encode(self::getContainer()->get('messenger.transport.symfony_serializer')->encode($envelope), JSON_THROW_ON_ERROR);
        foreach ([self::CPF, '52998224725', self::EMAIL, $order['customer_note']] as $personalData) {
            self::assertStringNotContainsString($personalData, $encoded);
        }
        $this->consumePurchases();
        self::assertCount(1, $transport->getAcknowledged());
        self::assertSame('created', $this->activityOutcome('worker'));

        $order['status'] = 'completed';
        self::assertSame(202, $this->webhook($order));
        $this->consumePurchases();

        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
        self::assertSame('woo:123', $this->database->fetchOne('SELECT reference FROM purchases'));
        self::assertSame($order['customer_note'], $this->database->fetchOne('SELECT notes FROM purchases'));
        self::assertSame(700, (int) $this->database->fetchOne('SELECT subtotal_cents FROM purchase_items'));
        self::assertSame(233, (int) $this->database->fetchOne('SELECT unit_price_cents FROM purchase_items'));
        self::assertSame('duplicate', $this->activityOutcome('worker'));

        // Cancelling or refunding the order marks it cancelled and excludes it from analytics.
        $order['status'] = 'refunded';
        self::assertSame(202, $this->webhook($order));
        $this->consumePurchases();
        self::assertSame('cancelled', $this->database->fetchOne("SELECT status FROM purchases WHERE reference = 'woo:123'"));
        self::assertSame('cancelled', $this->activityOutcome('worker'));

        $this->login();
        self::assertSame(200, $this->dashboardPost('/api/purchases/summary'));
        self::assertSame(0, $this->response()['purchaseCount']);

        $this->browser->request('GET', '/api/dashboard/integrations');
        self::assertResponseIsSuccessful();
        self::assertTrue($this->browser->getResponse()->headers->hasCacheControlDirective('no-store'));
        $diagnostics = $this->response();
        self::assertSame(['webhook', 'worker'], array_keys($diagnostics));
        foreach (['webhook' => 'lastDelivery', 'worker' => 'lastProcessing'] as $signal => $event) {
            self::assertSame(['status', $event], array_keys($diagnostics[$signal]));
            self::assertSame('observed', $diagnostics[$signal]['status']);
            self::assertSame(['outcome', 'occurredAt'], array_keys($diagnostics[$signal][$event]));
            self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/D', $diagnostics[$signal][$event]['occurredAt']);
        }
        self::assertSame('queued', $diagnostics['webhook']['lastDelivery']['outcome']);
        self::assertSame('cancelled', $diagnostics['worker']['lastProcessing']['outcome']);
    }

    public function testWebhookCancellationDeliveredBeforeRegistrationSurvivesRedelivery(): void
    {
        $order = $this->order();
        $cancelled = ['status' => 'cancelled'] + $order;
        self::assertSame(202, $this->webhook($cancelled));
        $this->consumePurchases();
        self::assertSame(0, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));

        foreach ([$cancelled, $order, $order, $cancelled] as $delivery) {
            self::assertSame(202, $this->webhook($delivery));
            $this->consumePurchases();
        }

        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
        self::assertSame('cancelled', $this->database->fetchOne("SELECT status FROM purchases WHERE reference = 'woo:123'"));
        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchase_items'));

        $this->login();
        self::assertSame(200, $this->dashboardPost('/api/purchases/summary'));
        self::assertSame(0, $this->response()['purchaseCount']);
        self::assertSame(200, $this->dashboardPost('/api/purchases/operations', ['status' => 'closed']));
        self::assertSame(['woo:123'], array_column($this->response()['items'], 'reference'));
    }

    public function testWorkerConsumesAnEnvelopeWrittenByTheLegacyWooCommercePublisher(): void
    {
        $payload = $this->payload('woo:773') + ['subtotals' => [2000, 500], 'notes' => null];
        $key = hash_hkdf('sha256', $_SERVER['APP_SECRET'], SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'arctron-woocommerce-queue-v1');
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox(json_encode($payload, JSON_THROW_ON_ERROR), $nonce, $key);

        $serializer = self::getContainer()->get('messenger.transport.symfony_serializer');
        $envelope = $serializer->decode([
            'headers' => [
                'type' => 'App\\Integration\\WooCommerce\\WooCommercePurchaseMessage',
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode([
                'sealedPurchase' => base64_encode($nonce.$ciphertext),
                'deliveryId' => str_repeat('a', 32),
            ], JSON_THROW_ON_ERROR),
        ]);
        $transport = $this->purchaseTransport();
        $transport->send($envelope);
        $this->consumePurchases();

        self::assertCount(1, $transport->getAcknowledged());
        self::assertSame('created', $this->activityOutcome('worker'));
        self::assertSame('woo:773', $this->database->fetchOne('SELECT reference FROM purchases'));
        self::assertSame(2500, (int) $this->database->fetchOne('SELECT SUM(subtotal_cents) FROM purchase_items'));
    }

    public function testInvalidSealedPurchaseMovesToFailureTransportImmediately(): void
    {
        self::assertSame(202, $this->webhook($this->order()));
        $transport = $this->purchaseTransport();
        $original = $transport->getSent()[0];
        /** @var QueuedPurchaseMessage $originalMessage */
        $originalMessage = $original->getMessage();
        $parts = explode('.', (string) $originalMessage->sealedPurchase, 3);
        $bytes = base64_decode($parts[2], true);
        self::assertIsString($bytes);
        $bytes[0] = $bytes[0] ^ "\x01";
        $transport->reset();
        $tampered = QueuedPurchaseMessage::register($parts[0].'.'.$parts[1].'.'.base64_encode($bytes), $originalMessage->deliveryId);
        self::getContainer()->get('messenger.default_bus')->dispatch($tampered);

        $this->consumePurchases();

        self::assertSame(0, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
        self::assertCount(0, $transport->getAcknowledged());
        self::assertCount(1, $transport->getRejected());
        $failed = self::getContainer()->get('messenger.transport.failed_purchase_events')->getSent();
        self::assertCount(1, $failed);
        self::assertSame($tampered->sealedPurchase, $failed[0]->getMessage()->sealedPurchase);
    }

    public function testWebhookRespondsServiceUnavailableWhenPublicationFails(): void
    {
        $broker = $this->createMock(TransportInterface::class);
        $broker->expects(self::once())->method('send')->willThrowException(new TransportException('mensagem-interna-do-broker'));
        self::getContainer()->set('messenger.transport.purchase_events', $broker);

        self::assertSame(503, $this->webhook($this->order()));
        self::assertResponseHeaderSame('Retry-After', '5');
        self::assertStringNotContainsString('mensagem-interna-do-broker', $this->browser->getResponse()->getContent());
        self::assertSame(0, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
        self::assertSame('publish_failed', $this->activityOutcome('webhook'));
    }

    public function testDashboardIntegrationActivityStartsEmptyAndKeepsTheLatestDelivery(): void
    {
        $this->login();
        $this->browser->request('GET', '/api/dashboard/integrations');
        self::assertResponseIsSuccessful();
        self::assertSame([
            'webhook' => ['status' => 'observed', 'lastDelivery' => null],
            'worker' => ['status' => 'observed', 'lastProcessing' => null],
        ], $this->response());

        $activity = self::getContainer()->get(IntegrationActivity::class);
        $activity->recordDelivery('queued', new \DateTimeImmutable('2026-12-10T08:42:01.123456-04:00'));
        $activity->recordDelivery('ignored', new \DateTimeImmutable('2026-12-10T12:42:01.123455Z'));

        $this->browser->request('GET', '/api/dashboard/integrations');
        self::assertResponseIsSuccessful();
        self::assertSame([
            'webhook' => [
                'status' => 'observed',
                'lastDelivery' => ['outcome' => 'queued', 'occurredAt' => '2026-12-10T12:42:01.123456Z'],
            ],
            'worker' => ['status' => 'observed', 'lastProcessing' => null],
        ], $this->response());
    }

    public function testUnavailableActivityStoreDoesNotBlockThePurchaseWorkflow(): void
    {
        $this->browser->disableReboot();
        $database = $this->createMock(Connection::class);
        $failure = new class('isolated diagnostics failure') extends \RuntimeException implements \Doctrine\DBAL\Exception {};
        $database->expects(self::exactly(2))->method('executeStatement')->willThrowException($failure);
        $database->expects(self::once())->method('fetchAllAssociativeIndexed')->willThrowException($failure);
        self::getContainer()->set(IntegrationActivity::class, new IntegrationActivity($database, new NullLogger()));

        self::assertSame(202, $this->webhook($this->order()));
        $this->consumePurchases();
        self::assertCount(1, $this->purchaseTransport()->getAcknowledged());
        self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));

        $this->login();
        $this->browser->request('GET', '/api/dashboard/integrations');
        self::assertResponseIsSuccessful();
        self::assertSame([
            'webhook' => ['status' => 'unavailable', 'lastDelivery' => null],
            'worker' => ['status' => 'unavailable', 'lastProcessing' => null],
        ], $this->response());
    }

    public function testDashboardQueueReportsReadyCountsOrUnavailability(): void
    {
        $this->browser->disableReboot();
        $purchases = $this->createMockForIntersectionOfInterfaces([TransportInterface::class, MessageCountAwareInterface::class]);
        $brokerAvailable = true;
        $purchases->expects(self::exactly(2))->method('getMessageCount')->willReturnCallback(static function () use (&$brokerAvailable): int {
            if (!$brokerAvailable) {
                throw new TransportException();
            }

            return 2;
        });
        $failures = $this->createMockForIntersectionOfInterfaces([TransportInterface::class, MessageCountAwareInterface::class]);
        $failures->expects(self::once())->method('getMessageCount')->willReturn(1);
        self::getContainer()->set('messenger.transport.purchase_events', $purchases);
        self::getContainer()->set('messenger.transport.failed_purchase_events', $failures);
        $this->login();

        $this->browser->request('GET', '/api/dashboard/queue');
        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'online', 'pending' => 2, 'failed' => 1], $this->response());
        self::assertTrue($this->browser->getResponse()->headers->hasCacheControlDirective('no-store'));

        $brokerAvailable = false;
        $this->browser->request('GET', '/api/dashboard/queue');
        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'offline', 'pending' => null, 'failed' => null], $this->response());
    }

    public function testInvalidJsonAndInvalidFieldsHaveStructuredErrors(): void
    {
        self::assertSame(400, $this->rawPost('/api/purchases', '{', $this->authorization()));
        self::assertSame(422, $this->post('/api/purchases', $this->payload('woo:7'), $this->authorization()));
        self::assertArrayHasKey('reference', $this->response()['errors']);
        $payload = $this->payload('REST-001');
        $payload['customer']['cpf'] = '000.000.000-00';
        self::assertSame(422, $this->post('/api/purchases', $payload, $this->authorization()));
        self::assertArrayHasKey('customer.cpf', $this->response()['errors']);
        self::assertStringNotContainsString('000.000.000-00', $this->browser->getResponse()->getContent());

        $this->login();
        self::assertSame(422, $this->dashboardPost('/api/purchases/search', ['dateTo' => '2026-02-30']));
        self::assertArrayHasKey('dateTo', $this->response()['errors']);
        self::assertSame(422, $this->dashboardPost('/api/purchases/search', ['dateFrom' => "2026-12-10\0"]));
        self::assertSame(422, $this->dashboardPost('/api/purchases/breakdown', ['groupBy' => 'invalid']));
        self::assertSame(422, $this->dashboardPost('/api/purchases/trend', ['period' => 'invalid']));
    }

    public function testPurchaseDetailReturnsItemsAndNotesWithoutPiiAndHidesCancelled(): void
    {
        $this->createPurchase('REST-DET-1', ['notes' => 'Produto enviado para o cliente por SEDEX']);
        $id = (int) $this->database->fetchOne("SELECT id FROM purchases WHERE reference = 'REST-DET-1'");

        $this->browser->request('GET', '/api/purchases/'.$id);
        self::assertResponseStatusCodeSame(401);

        $this->login();
        $this->browser->request('GET', '/api/purchases/'.$id);
        self::assertResponseIsSuccessful();
        $detail = $this->response();
        self::assertSame('REST-DET-1', $detail['reference']);
        self::assertSame('Produto enviado para o cliente por SEDEX', $detail['notes']);
        self::assertCount(2, $detail['items']);
        self::assertSame([
            ['name' => 'Caneca', 'quantity' => 2, 'unitPriceCents' => 1000, 'subtotalCents' => 2000],
            ['name' => 'Adesivo', 'quantity' => 1, 'unitPriceCents' => 500, 'subtotalCents' => 500],
        ], $detail['items']);
        self::assertStringNotContainsString(self::CPF, $this->browser->getResponse()->getContent());
        self::assertStringNotContainsString(self::EMAIL, $this->browser->getResponse()->getContent());

        $this->browser->request('GET', '/api/purchases/999999');
        self::assertResponseStatusCodeSame(404);

        $this->database->executeStatement("UPDATE purchases SET status = 'cancelled' WHERE id = ?", [$id]);
        $this->browser->request('GET', '/api/purchases/'.$id);
        self::assertResponseStatusCodeSame(404);
    }

    public function testSwaggerUiAndOpenApiSpecAreServed(): void
    {
        $this->browser->request('GET', '/api/docs');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('text/html', (string) $this->browser->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('SwaggerUIBundle', (string) $this->browser->getResponse()->getContent());
        self::assertStringContainsString('/api/openapi.json', (string) $this->browser->getResponse()->getContent());

        $this->browser->request('GET', '/api/openapi.json');
        self::assertResponseIsSuccessful();
        $spec = $this->response();
        self::assertSame('3.1.0', $spec['openapi']);
        self::assertArrayHasKey('/api/purchases/{id}', $spec['paths']);
        self::assertArrayHasKey('/api/purchases/trend', $spec['paths']);
        self::assertArrayHasKey('/api/webhooks/woocommerce', $spec['paths']);
        self::assertArrayHasKey('200', $spec['paths']['/api/dashboard/orders']['get']['responses']);
        self::assertArrayHasKey('201', $spec['paths']['/api/dashboard/orders/{id}/tickets']['post']['responses']);
        self::assertArrayHasKey('503', $spec['paths']['/api/dashboard/order-tickets/{id}/decide']['post']['responses']);

        $this->browser->request('GET', '/api/openapi.yaml');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('application/yaml', (string) $this->browser->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('openapi: 3.1.0', (string) $this->browser->getResponse()->getContent());
    }

    public function testSeedDemoCommandIsIdempotent(): void
    {
        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:seed-demo'));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('18 compras criadas, 0 já existentes', $tester->getDisplay());
        self::assertSame(18, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('0 compras criadas, 18 já existentes', $tester->getDisplay());
        self::assertSame(18, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
    }

    public function testSeedDemoCommandRunsOnePurchaseOrGroupAndCompletesAllGroups(): void
    {
        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:seed-demo'));

        self::assertSame(0, $tester->execute(['--group' => 'recent']));
        self::assertStringContainsString('10 compras criadas, 0 já existentes', $tester->getDisplay());
        self::assertSame(10, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));

        self::assertSame(0, $tester->execute(['--reference' => 'seed-019']));
        self::assertStringContainsString('1 compra criada, 0 já existentes', $tester->getDisplay());
        self::assertSame(11, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
        self::assertSame(2, (int) $this->database->fetchOne(
            "SELECT COUNT(DISTINCT customer_id) FROM purchases WHERE customer_name = 'Camila Nogueira'",
        ));

        self::assertSame(0, $tester->execute(['--group' => 'history']));
        self::assertStringContainsString('8 compras criadas, 0 já existentes', $tester->getDisplay());

        self::assertSame(0, $tester->execute(['--group' => 'all']));
        self::assertStringContainsString('5 compras criadas, 19 já existentes', $tester->getDisplay());
        self::assertSame(24, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
        self::assertSame(0, (int) $this->database->fetchOne("SELECT total_cents FROM purchases WHERE reference = 'seed-020'"));
        self::assertSame(7590, (int) $this->database->fetchOne("SELECT discount_cents FROM purchases WHERE reference = 'seed-020'"));

        self::assertSame(0, $tester->execute(['--group' => 'edge']));
        self::assertStringContainsString('0 compras criadas, 6 já existentes', $tester->getDisplay());
    }

    public function testConcurrentRegistrationsOnlyCreateOnePurchase(): void
    {
        $first = $this->payload('RACE-001');
        $second = $first;
        $second['customer']['cpf'] = '111.444.777-35';
        $workers = [];
        $payloads = [];

        try {
            foreach ([$first, $second] as $payload) {
                $process = proc_open([PHP_BINARY, __DIR__.'/register-purchase-worker.php'], [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ], $pipes);
                self::assertIsResource($process);
                $workers[] = [$process, $pipes];
                stream_set_timeout($pipes[1], 10);
                self::assertSame("ready\n", fgets($pipes[1]));
                $payloads[] = $payload;
            }

            foreach ($workers as $index => [, $pipes]) {
                fwrite($pipes[0], json_encode($payloads[$index], JSON_THROW_ON_ERROR)."\n");
                fclose($pipes[0]);
            }

            $results = [];
            foreach ($workers as [, $pipes]) {
                $result = fgets($pipes[1]);
                self::assertIsString($result);
                $results[] = json_decode($result, true, flags: JSON_THROW_ON_ERROR);
            }

            self::assertSame($results[0]['id'], $results[1]['id']);
            self::assertNotSame($results[0]['created'], $results[1]['created']);
            self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchases'));
            self::assertSame(1, (int) $this->database->fetchOne('SELECT COUNT(*) FROM customers'));
            self::assertSame(2, (int) $this->database->fetchOne('SELECT COUNT(*) FROM purchase_items'));
        } finally {
            foreach ($workers as [$process, $pipes]) {
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_terminate($process);
                proc_close($process);
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function assertMatchesOpenApiSchema(string $schemaName, array $data): void
    {
        /** @var array{components: array{schemas: array<string, array{required?: list<string>}>}} $spec */
        $spec = Yaml::parseFile(dirname(__DIR__).'/openapi.yaml');
        $schema = $spec['components']['schemas'][$schemaName];
        foreach ($schema['required'] ?? [] as $requiredKey) {
            self::assertArrayHasKey($requiredKey, $data, "Missing required OpenAPI key {$schemaName}.{$requiredKey}");
        }
    }

    private function dashboardPost(string $path, array $payload = [], array $server = []): int
    {
        return $this->post($path, $payload, $server + $this->origin());
    }

    private function post(string $path, array $payload = [], array $server = []): int
    {
        return $this->rawPost($path, json_encode((object) $payload, JSON_THROW_ON_ERROR), $server);
    }

    private function rawPost(string $path, string $body, array $server): int
    {
        $this->browser->request('POST', $path, server: $server + ['CONTENT_TYPE' => 'application/json'], content: $body);

        return $this->browser->getResponse()->getStatusCode();
    }

    private function webhook(array $payload, array $extraServer = []): int
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->rawPost('/api/webhooks/woocommerce', $body, $extraServer + [
            'HTTP_X_WC_WEBHOOK_TOPIC' => 'order.updated',
            'HTTP_X_WC_WEBHOOK_SIGNATURE' => base64_encode(hash_hmac('sha256', $body, $_SERVER['WOOCOMMERCE_WEBHOOK_SECRET'], true)),
        ]);
    }

    private function order(): array
    {
        return [
            'id' => 123,
            'status' => 'processing',
            'currency' => 'BRL',
            'date_created_gmt' => '2026-12-10T05:30:00',
            'total' => '6.00',
            'discount_total' => '1.00',
            'billing' => ['first_name' => 'Cliente', 'last_name' => 'Teste', 'email' => self::EMAIL],
            'line_items' => [['name' => 'Caneca', 'quantity' => 3, 'subtotal' => '7.00']],
            'meta_data' => [['key' => '_wc_other/arctron/cpf', 'value' => self::CPF]],
            'customer_note' => 'Observação sintética do pedido.',
        ];
    }

    private function purchaseTransport(): InMemoryTransport
    {
        return self::getContainer()->get('messenger.transport.purchase_events');
    }

    private function activityOutcome(string $signal): string|false
    {
        return $this->database->fetchOne(
            "SELECT outcome FROM integration_activity WHERE provider = 'woocommerce' AND signal = ?",
            [$signal],
        );
    }

    private function consumePurchases(): void
    {
        $container = self::getContainer();
        $dispatcher = clone $container->get('event_dispatcher');
        // Preserve the in-memory transport for assertions after the worker stops.
        $dispatcher->removeSubscriber($container->get('messenger.listener.reset_services'));
        $dispatcher->addListener(WorkerRunningEvent::class, static function (WorkerRunningEvent $event): void {
            if ($event->isWorkerIdle()) {
                $event->getWorker()->stop();
            }
        });

        $worker = new Worker(['purchase_events' => $this->purchaseTransport()], $container->get('messenger.default_bus'), $dispatcher);
        $worker->run(['time_limit' => 1]);
    }

    private function login(): void
    {
        self::assertSame(204, $this->post('/api/dashboard/login', $this->credentials(), $this->origin()));
    }

    private function credentials(): array
    {
        return ['username' => $_SERVER['DASHBOARD_USER'], 'password' => 'senha-sintetica-para-phpunit'];
    }

    private function origin(): array
    {
        return ['HTTP_ORIGIN' => $_SERVER['DASHBOARD_ORIGIN']];
    }

    private function authorization(): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer '.$_SERVER['PURCHASE_WRITE_TOKEN']];
    }

    private function response(): array
    {
        return json_decode($this->browser->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function createPurchase(string $reference, array $overrides = []): void
    {
        self::assertSame(201, $this->post('/api/purchases', $overrides + $this->payload($reference), $this->authorization()));
    }

    private function payload(string $reference): array
    {
        return [
            'reference' => $reference,
            'purchasedAt' => '2026-12-10T04:00:00Z',
            'totalCents' => 2200,
            'discountCents' => 300,
            'customer' => ['name' => 'Cliente Demo', 'email' => self::EMAIL, 'cpf' => self::CPF],
            'items' => [
                ['name' => 'Caneca', 'quantity' => 2, 'unitPriceCents' => 1000],
                ['name' => 'Adesivo', 'quantity' => 1, 'unitPriceCents' => 500],
            ],
        ];
    }
}
