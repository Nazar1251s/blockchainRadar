<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261126000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Прибрати мережу ethereum (залишається лише bitcoin)';
    }

    public function up(Schema $schema): void
    {
        // Якщо до ethereum прив'язані адреси, FK (ON DELETE RESTRICT) зупинить міграцію
        $this->addSql("DELETE FROM chain WHERE currency = 'ethereum'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("INSERT INTO chain (active, currency) VALUES (true, 'ethereum') ON CONFLICT (currency) DO NOTHING");
    }
}
