<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le lien Kota sur les spectacles et les snapshots de disponibilité billeteries.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project ADD kota_show_id INT DEFAULT NULL');
        $this->addSql('CREATE TABLE booking_availability_snapshot (id INT AUTO_INCREMENT NOT NULL, show_id INT NOT NULL, fetched_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', source VARCHAR(30) NOT NULL, UNIQUE INDEX UNIQ_BAS_SHOW (show_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE booking_availability_listing (id INT AUTO_INCREMENT NOT NULL, snapshot_id INT NOT NULL, platform_name VARCHAR(120) NOT NULL, kota_platform_id INT DEFAULT NULL, kota_performance_id INT DEFAULT NULL, kota_listing_id INT DEFAULT NULL, starts_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', capacity INT DEFAULT NULL, sold INT DEFAULT NULL, remaining INT DEFAULT NULL, overbooked TINYINT(1) NOT NULL, platform_status VARCHAR(10) NOT NULL, platform_last_sync_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', position INT NOT NULL, INDEX IDX_BAL_SNAPSHOT (snapshot_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE booking_availability_tariff (id INT AUTO_INCREMENT NOT NULL, listing_id INT NOT NULL, tariff_key VARCHAR(120) NOT NULL, label VARCHAR(255) NOT NULL, sold INT DEFAULT NULL, quota INT DEFAULT NULL, position INT NOT NULL, INDEX IDX_BAT_LISTING (listing_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE processed_webhook_event (id INT AUTO_INCREMENT NOT NULL, event_id VARCHAR(80) NOT NULL, type VARCHAR(120) NOT NULL, processed_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', payload_hash LONGTEXT DEFAULT NULL, UNIQUE INDEX uniq_processed_webhook_event_event_id (event_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE booking_availability_snapshot ADD CONSTRAINT FK_BAS_SHOW FOREIGN KEY (show_id) REFERENCES project (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE booking_availability_listing ADD CONSTRAINT FK_BAL_SNAPSHOT FOREIGN KEY (snapshot_id) REFERENCES booking_availability_snapshot (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE booking_availability_tariff ADD CONSTRAINT FK_BAT_LISTING FOREIGN KEY (listing_id) REFERENCES booking_availability_listing (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE booking_availability_tariff DROP FOREIGN KEY FK_BAT_LISTING');
        $this->addSql('ALTER TABLE booking_availability_listing DROP FOREIGN KEY FK_BAL_SNAPSHOT');
        $this->addSql('ALTER TABLE booking_availability_snapshot DROP FOREIGN KEY FK_BAS_SHOW');
        $this->addSql('DROP TABLE processed_webhook_event');
        $this->addSql('DROP TABLE booking_availability_tariff');
        $this->addSql('DROP TABLE booking_availability_listing');
        $this->addSql('DROP TABLE booking_availability_snapshot');
        $this->addSql('ALTER TABLE project DROP kota_show_id');
    }
}
