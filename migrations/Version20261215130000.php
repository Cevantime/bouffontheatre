<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les plateformes de diffusion Kota choisies par un workflow.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE workflow_publication (id INT AUTO_INCREMENT NOT NULL, workflow_id INT NOT NULL, link_item_id INT DEFAULT NULL, kota_platform_id INT NOT NULL, platform_name VARCHAR(120) NOT NULL, selected TINYINT(1) NOT NULL, state VARCHAR(20) DEFAULT NULL, missing_fields JSON NOT NULL, message LONGTEXT DEFAULT NULL, public_url VARCHAR(500) DEFAULT NULL, dry_run TINYINT(1) NOT NULL, last_checked_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_F9128C842C7C2CBA (workflow_id), UNIQUE INDEX UNIQ_F9128C846F0908AB (link_item_id), UNIQUE INDEX uniq_workflow_publication_platform (workflow_id, kota_platform_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE workflow_publication ADD CONSTRAINT FK_F9128C842C7C2CBA FOREIGN KEY (workflow_id) REFERENCES workflow (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE workflow_publication ADD CONSTRAINT FK_F9128C846F0908AB FOREIGN KEY (link_item_id) REFERENCES link_item (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE workflow_publication');
    }
}
