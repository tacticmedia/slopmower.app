<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127122720 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'No comment label papercut: the stored papercut comments get the label comment (D121, SM-195)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE issue_entry SET label = 'comment' WHERE label = 'papercut'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The relabelled comments do not say which ones were papercuts.');
    }
}
