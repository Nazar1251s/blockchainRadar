<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125233850 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'chain.currency: число -> назва (bitcoin, ethereum)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE chain ALTER currency TYPE VARCHAR(32) USING CASE currency WHEN 1 THEN 'bitcoin' WHEN 2 THEN 'ethereum' END");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE chain ALTER currency TYPE SMALLINT USING CASE currency WHEN 'bitcoin' THEN 1 WHEN 'ethereum' THEN 2 END");
    }
}
