<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Ulid;

final class Version20261206211136 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Each open issue of a by_issue project stores the approval user that it reads as, with a field_changed entry of the system (D163, SM-278)';
    }

    public function up(Schema $schema): void
    {
        $issues = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT issue.id, issue.tenant_id, issue.project_id
            FROM issue
            JOIN project ON project.id = issue.project_id
            WHERE project.approval_mode = 'by_issue' AND issue.approval IS NULL AND issue.status NOT IN ('done', 'wont_do')
            ORDER BY issue.project_id, issue.number
            SQL);
        $createdAt = gmdate('Y-m-d H:i:s');
        $data = json_encode(['field' => 'approval', 'oldValue' => null, 'newValue' => 'user'], \JSON_THROW_ON_ERROR);

        foreach ($issues as $issue) {
            $this->addSql("UPDATE issue SET approval = 'user' WHERE id = :id", ['id' => $issue['id']]);
            $this->addSql('UPDATE project SET entry_seq = entry_seq + 1 WHERE id = :project', ['project' => $issue['project_id']]);
            $this->addSql(
                "INSERT INTO issue_entry (id, tenant_id, issue_id, kind, data, created_at, actor_kind, seq) VALUES (:id, :tenant, :issue, 'field_changed', :data, :createdAt, 'system', (SELECT entry_seq FROM project WHERE id = :project))",
                ['id' => (new Ulid())->toRfc4122(), 'tenant' => $issue['tenant_id'], 'issue' => $issue['id'], 'data' => $data, 'createdAt' => $createdAt, 'project' => $issue['project_id']],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE issue SET approval = NULL
            WHERE approval = 'user' AND id IN (SELECT issue_id FROM issue_entry WHERE kind = 'field_changed' AND actor_kind = 'system' AND data->>'field' = 'approval' AND data->>'oldValue' IS NULL)
            SQL);
        $this->addSql("DELETE FROM issue_entry WHERE kind = 'field_changed' AND actor_kind = 'system' AND data->>'field' = 'approval' AND data->>'oldValue' IS NULL");
    }
}
