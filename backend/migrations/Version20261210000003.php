<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000003 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cria a tabela persistente de usuários do painel.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE dashboard_users (
                username_key VARCHAR(120) PRIMARY KEY,
                username VARCHAR(120) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                can_read BOOLEAN NOT NULL,
                enabled BOOLEAN NOT NULL
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE dashboard_users');
    }
}
