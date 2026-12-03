<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261124164049 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE IF EXISTS user_school');
        $this->addSql('CREATE TABLE user_school (user_id INT NOT NULL, school_id VARCHAR(255) NOT NULL, INDEX IDX_9CCCC186A76ED395 (user_id), INDEX IDX_9CCCC186C32A47EE (school_id), PRIMARY KEY (user_id, school_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE user_school ADD CONSTRAINT FK_9CCCC186A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_school ADD CONSTRAINT FK_9CCCC186C32A47EE FOREIGN KEY (school_id) REFERENCES schools (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE recordings CHANGE content content JSON NOT NULL');
        $this->addSql('ALTER TABLE users CHANGE roles roles JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE user_school DROP FOREIGN KEY FK_9CCCC186A76ED395');
        $this->addSql('ALTER TABLE user_school DROP FOREIGN KEY FK_9CCCC186C32A47EE');
        $this->addSql('DROP TABLE user_school');
        $this->addSql('ALTER TABLE recordings CHANGE content content LONGTEXT NOT NULL COMMENT \'(DC2Type:json)\'');
        $this->addSql('ALTER TABLE users CHANGE roles roles LONGTEXT NOT NULL COMMENT \'(DC2Type:json)\'');
    }
}
