<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227231325 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée les chambres et les réservations, sans chevauchement possible';
    }

    public function up(Schema $schema): void
    {
        // Permet de combiner, dans une même contrainte, l'égalité des chambres et le croisement des dates.
        $this->addSql('CREATE EXTENSION IF NOT EXISTS btree_gist');
        $this->addSql('CREATE TABLE booking (reference VARCHAR(16) NOT NULL, room INT NOT NULL, category_code VARCHAR(32) NOT NULL, arrival DATE NOT NULL, departure DATE NOT NULL, guest_name VARCHAR(100) NOT NULL, guests INT NOT NULL, total_cents INT NOT NULL, booked_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, cancelled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, PRIMARY KEY (reference))');
        // [) : le jour du départ est libre. Écrit à la main : Doctrine ne connaît pas EXCLUDE.
        $this->addSql("ALTER TABLE booking ADD CONSTRAINT booking_no_overlap EXCLUDE USING gist (room WITH =, daterange(arrival, departure, '[)') WITH &&) WHERE (cancelled_at IS NULL)");
        $this->addSql('CREATE TABLE room (number INT NOT NULL, category_code VARCHAR(32) NOT NULL, PRIMARY KEY (number))');
        $this->addSql('CREATE INDEX IDX_729F519BFC8E4ADF ON room (category_code)');
        $this->addSql('CREATE TABLE room_category (code VARCHAR(32) NOT NULL, name VARCHAR(100) NOT NULL, capacity INT NOT NULL, nightly_price_cents INT NOT NULL, PRIMARY KEY (code))');
        $this->addSql('ALTER TABLE room ADD CONSTRAINT FK_729F519BFC8E4ADF FOREIGN KEY (category_code) REFERENCES room_category (code) NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE room DROP CONSTRAINT FK_729F519BFC8E4ADF');
        $this->addSql('DROP TABLE booking');
        $this->addSql('DROP TABLE room');
        $this->addSql('DROP TABLE room_category');
    }
}
