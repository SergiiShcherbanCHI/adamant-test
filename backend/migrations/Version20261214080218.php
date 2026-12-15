<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214080218 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE work_confirmations ADD description VARCHAR(255) DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE work_confirmations ADD unit VARCHAR(32) DEFAULT \'\' NOT NULL');

        $this->addSql('
        UPDATE work_confirmations wc
        SET
            description = el.description,
            unit = el.unit
        FROM estimate_line el
        WHERE wc.estimate_line_id = el.id
    ');

        $this->addSql('ALTER TABLE work_confirmations ALTER description DROP DEFAULT');
        $this->addSql('ALTER TABLE work_confirmations ALTER unit DROP DEFAULT');

        $this->addSql('ALTER TABLE work_confirmations ALTER estimate_line_id DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE work_confirmations DROP description');
        $this->addSql('ALTER TABLE work_confirmations DROP unit');
        $this->addSql('ALTER TABLE work_confirmations ALTER estimate_line_id SET NOT NULL');
    }
}
