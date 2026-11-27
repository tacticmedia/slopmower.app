<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127125635 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The agent session of a thread entry (D128, D130)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE issue_entry ADD session VARCHAR(64) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE issue_entry DROP session');
    }
}
