<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial schema: document store, users, claim tokens, sessions';
    }

    public function up(Schema $schema): void
    {
        // Every write stamps the next value; clients sync with "give me rev > N".
        $this->addSql('CREATE SEQUENCE document_rev_seq');
        $this->addSql(<<<'SQL'
            CREATE TABLE document (
                collection VARCHAR(40)  NOT NULL,
                id         VARCHAR(64)  NOT NULL,
                data       JSONB        NULL,
                rev        BIGINT       NOT NULL,
                deleted    BOOLEAN      NOT NULL DEFAULT FALSE,
                updated_at TIMESTAMPTZ  NOT NULL DEFAULT now(),
                PRIMARY KEY (collection, id)
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX document_rev_idx ON document (rev)');

        $this->addSql(<<<'SQL'
            CREATE TABLE app_user (
                id         VARCHAR(40)  NOT NULL PRIMARY KEY,
                email      VARCHAR(180) NULL,
                password   VARCHAR(255) NOT NULL,
                roles      JSONB        NOT NULL DEFAULT '[]',
                player_id  VARCHAR(64)  NULL,
                created_at TIMESTAMPTZ  NOT NULL DEFAULT now()
            )
            SQL);
        $this->addSql('CREATE UNIQUE INDEX app_user_email_idx ON app_user (lower(email))');
        $this->addSql('CREATE UNIQUE INDEX app_user_player_idx ON app_user (player_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE claim_token (
                token_hash CHAR(64)    NOT NULL PRIMARY KEY,
                player_id  VARCHAR(64) NOT NULL,
                created_by VARCHAR(40) NULL,
                expires_at TIMESTAMPTZ NOT NULL,
                used_at    TIMESTAMPTZ NULL
            )
            SQL);

        // Symfony PdoSessionHandler schema (shared by both blue-green generations).
        $this->addSql(<<<'SQL'
            CREATE TABLE sessions (
                sess_id       VARCHAR(128) NOT NULL PRIMARY KEY,
                sess_data     BYTEA        NOT NULL,
                sess_lifetime INTEGER      NOT NULL,
                sess_time     INTEGER      NOT NULL
            )
            SQL);
        $this->addSql('CREATE INDEX sessions_sess_lifetime_idx ON sessions (sess_lifetime)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE sessions');
        $this->addSql('DROP TABLE claim_token');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE document');
        $this->addSql('DROP SEQUENCE document_rev_seq');
    }
}
