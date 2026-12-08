<?php

namespace App\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261208170000;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class CompanySealMigrationTest extends TestCase
{
    public function testExistingDocumentsStayUnsignedAndTheColumnCanBeRemoved(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261208170000.php';
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = new Schema();
        $schema->createTable('invoices')->addColumn('id', 'string');
        $schema->createTable('project_documents')->addColumn('id', 'string');
        foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
        $connection->insert('invoices', ['id' => 'invoice']);
        $connection->insert('project_documents', ['id' => 'delivery']);
        $migration = new Version20261208170000($connection, new NullLogger());
        $before = clone $schema;
        $migration->up($schema);
        foreach (['invoices', 'project_documents'] as $table) {
            $column = $schema->getTable($table)->getColumn('company_seal');
            self::assertTrue($column->getNotnull());
            self::assertFalse((bool) $column->getDefault());
        }
        $this->apply($connection, $before, $schema);
        self::assertSame('0', (string) $connection->fetchOne('SELECT company_seal FROM invoices'));
        self::assertSame('0', (string) $connection->fetchOne('SELECT company_seal FROM project_documents'));
        $before = clone $schema;
        $migration->down($schema);
        $this->apply($connection, $before, $schema);
        self::assertArrayNotHasKey('company_seal', $connection->createSchemaManager()->listTableColumns('invoices'));
        self::assertArrayNotHasKey('company_seal', $connection->createSchemaManager()->listTableColumns('project_documents'));
        $connection->close();
    }

    private function apply(\Doctrine\DBAL\Connection $connection, Schema $before, Schema $after): void
    {
        $diff = $connection->createSchemaManager()->createComparator()->compareSchemas($before, $after);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) {
            $connection->executeStatement($sql);
        }
    }
}
