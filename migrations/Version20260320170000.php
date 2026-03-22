<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260320170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create conversion_jobs table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE conversion_jobs (
                id VARCHAR(36) NOT NULL,
                original_filename VARCHAR(255) NOT NULL,
                stored_input_path VARCHAR(512) NOT NULL,
                stored_output_path VARCHAR(512) DEFAULT NULL,
                input_format VARCHAR(16) NOT NULL,
                output_format VARCHAR(16) NOT NULL,
                status VARCHAR(16) NOT NULL,
                error_message TEXT DEFAULT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                started_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                failed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY(id)
            )
        SQL);

        $this->addSql('CREATE INDEX IDX_CONVERSION_JOBS_STATUS ON conversion_jobs (status)');
        $this->addSql('CREATE INDEX IDX_CONVERSION_JOBS_CREATED_AT ON conversion_jobs (created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE conversion_jobs');
    }
}
