<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207011617 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The earliest author time of a commit that an agent stated for an issue (D167, SM-274)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE issue ADD first_commit_authored_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE issue DROP first_commit_authored_at');
    }
}
