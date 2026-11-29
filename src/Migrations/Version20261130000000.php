<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Additive only: claim tokens may target a user (password reset for accounts without a player). */
final class Version20261130000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'claim_token: nullable player_id + user_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE claim_token ADD COLUMN user_id VARCHAR(40) NULL');
        $this->addSql('ALTER TABLE claim_token ALTER COLUMN player_id DROP NOT NULL');
        $this->addSql('ALTER TABLE claim_token ADD CONSTRAINT claim_token_target CHECK (player_id IS NOT NULL OR user_id IS NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM claim_token WHERE player_id IS NULL');
        $this->addSql('ALTER TABLE claim_token DROP CONSTRAINT claim_token_target');
        $this->addSql('ALTER TABLE claim_token ALTER COLUMN player_id SET NOT NULL');
        $this->addSql('ALTER TABLE claim_token DROP COLUMN user_id');
    }
}
