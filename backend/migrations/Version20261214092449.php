<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214092449 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE act_additional_works ADD unit_price NUMERIC(12, 2) DEFAULT 0.00 NOT NULL'
        );

        $this->addSql(
            'ALTER TABLE act_additional_works ADD line_total NUMERIC(14, 2) DEFAULT 0.00 NOT NULL'
        );

        $this->addSql(
            'ALTER TABLE act_additional_works ALTER unit_price DROP DEFAULT'
        );

        $this->addSql(
            'ALTER TABLE act_additional_works ALTER line_total DROP DEFAULT'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE act_additional_works DROP unit_price');
        $this->addSql('ALTER TABLE act_additional_works DROP line_total');
    }
}
