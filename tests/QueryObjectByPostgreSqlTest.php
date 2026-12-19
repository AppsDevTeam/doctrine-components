<?php

declare(strict_types=1);

namespace ADT\DoctrineComponents\Tests;

use Doctrine\DBAL\Tools\DsnParser;

/**
 * Stejné testy proti skutečnému PostgreSQL, např.
 * DOCTRINE_COMPONENTS_TEST_PGSQL=pdo-pgsql://postgres:x@127.0.0.1:5432/postgres vendor/bin/phpunit
 */
final class QueryObjectByPostgreSqlTest extends QueryObjectByTest
{
	protected function getConnectionParams(): array
	{
		$dsn = getenv('DOCTRINE_COMPONENTS_TEST_PGSQL');
		if (!$dsn) {
			$this->markTestSkipped('DOCTRINE_COMPONENTS_TEST_PGSQL is not set.');
		}

		return (new DsnParser())->parse($dsn);
	}
}
