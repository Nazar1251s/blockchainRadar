<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127080901 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Прибрано white_list.ip_type (тип видно з IP) і невживані поля транзакції: provider_transaction_id, symbol, network';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE blockchain_transaction DROP provider_transaction_id');
        $this->addSql('ALTER TABLE blockchain_transaction DROP symbol');
        $this->addSql('ALTER TABLE blockchain_transaction DROP network');
        $this->addSql('ALTER TABLE white_list DROP ip_type');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE blockchain_transaction ADD provider_transaction_id VARCHAR(128) DEFAULT NULL');
        $this->addSql('ALTER TABLE blockchain_transaction ADD symbol VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE blockchain_transaction ADD network VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE white_list ADD ip_type VARCHAR(16) DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE white_list SET ip_type =
                CASE WHEN ip LIKE '%:%' THEN 'ipv6' ELSE 'ipv4' END
                || CASE WHEN ip LIKE '%/%' THEN '_range' ELSE '' END
            SQL);
        $this->addSql('ALTER TABLE white_list ALTER ip_type SET NOT NULL');
    }
}
