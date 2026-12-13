<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retém cancelamentos que chegam antes da confirmação da compra.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE pending_purchase_cancellations (reference VARCHAR(120) PRIMARY KEY)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Reverter esta migration apagaria cancelamentos que aguardam a compra.');
    }
}
