<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cria o registro da última atividade do webhook e do worker WooCommerce.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE woocommerce_activity (
                signal VARCHAR(7) PRIMARY KEY,
                outcome VARCHAR(16) NOT NULL,
                occurred_at TIMESTAMP(6) WITH TIME ZONE NOT NULL,
                CHECK (
                    (signal = 'webhook' AND outcome IN ('queued', 'ignored', 'invalid_order', 'publish_failed'))
                    OR (signal = 'worker' AND outcome IN ('created', 'duplicate'))
                )
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE woocommerce_activity');
    }
}
