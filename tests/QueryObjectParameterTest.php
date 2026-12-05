<?php

declare(strict_types=1);

namespace ADT\DoctrineComponents\Tests;

use ADT\DoctrineComponents\Tests\Fixtures\Parameters\LogParameterQuery;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\QueryBuilder;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Filtr nesmí přepsat hodnotu parametru, který nastavil filtr před ním - dřívější filtr by
 * pak tiše omezoval podle cizí hodnoty (bezpečnostní filtr podle účtu z účtového filtru).
 */
final class QueryObjectParameterTest extends TestCase
{
	private EntityManager $em;

	protected function setUp(): void
	{
		$config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/Fixtures/By'], true);
		$config->enableNativeLazyObjects(true);
		$this->em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
	}

	public function testFilterOverwritingParameterOfPreviousFilterThrows(): void
	{
		$query = $this->query()
			->addFilter(fn(QueryBuilder $qb) => $qb->andWhere('e.code IN (:code)')->setParameter('code', [200, 400]), 'securityFilter')
			->addFilter(fn(QueryBuilder $qb) => $qb->andWhere('e.code = :code')->setParameter('code', 500));

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Filter "0" of ' . LogParameterQuery::class . ' changed the value of query parameter "code"');
		$query->createQueryBuilder();
	}

	public function testInitSelectOverwritingParameterOfFilterThrows(): void
	{
		$query = $this->query()
			->addFilter(fn(QueryBuilder $qb) => $qb->andWhere('e.code IN (:code)')->setParameter('code', [200, 400]), 'securityFilter');
		$query->initSelectCallback = fn(QueryBuilder $qb) => $qb->setParameter('code', 500);

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('initSelect() of ');
		$query->createQueryBuilder();
	}

	public function testFilterMayReadParameterOfPreviousFilterAndSetTheSameValue(): void
	{
		$codes = [200, 400];
		$query = $this->query()
			->addFilter(fn(QueryBuilder $qb) => $qb->andWhere('e.code IN (:code)')->setParameter('code', $codes))
			->addFilter(fn(QueryBuilder $qb) => $qb->andWhere('e.priority NOT IN (:code)'))
			->addFilter(fn(QueryBuilder $qb) => $qb->setParameter('code', $codes));

		$this->assertSame($codes, $query->createQueryBuilder()->getParameter('code')->getValue());
	}

	public function testUniqueParameterNamesFromByDoNotCollide(): void
	{
		$qb = $this->query()->by('code', 200)->by('code', 400)->createQueryBuilder();

		$this->assertSame(200, $qb->getParameter('by_code')->getValue());
		$this->assertSame(400, $qb->getParameter('by_code_2')->getValue());
	}

	private function query(): LogParameterQuery
	{
		return new LogParameterQuery($this->em);
	}
}
