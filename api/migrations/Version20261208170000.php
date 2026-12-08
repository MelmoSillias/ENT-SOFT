<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout de l’option signature et cachet sur les factures et les bons de livraison';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('invoices')->addColumn('company_seal', 'boolean', ['default' => false, 'notnull' => true]);
        $schema->getTable('project_documents')->addColumn('company_seal', 'boolean', ['default' => false, 'notnull' => true]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('invoices')->dropColumn('company_seal');
        $schema->getTable('project_documents')->dropColumn('company_seal');
    }
}
