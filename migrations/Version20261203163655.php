<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203163655 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The approval of a new issue that an agent states as not material, or is not sure about (D158)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project ADD not_material_approval VARCHAR(255) DEFAULT \'agent_review\' NOT NULL');
        $this->addSql('ALTER TABLE project ADD unsure_approval VARCHAR(255) DEFAULT \'agent_review\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project DROP not_material_approval');
        $this->addSql('ALTER TABLE project DROP unsure_approval');
    }
}
