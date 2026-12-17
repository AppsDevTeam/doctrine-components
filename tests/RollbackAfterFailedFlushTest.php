<?php

declare(strict_types=1);

namespace ADT\DoctrineComponents\Tests;

use ADT\DoctrineComponents\EntityManager;
use ADT\DoctrineComponents\Tests\Fixtures\Delete\Article;
use ADT\DoctrineComponents\Tests\Fixtures\Delete\Comment;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\NoActiveTransaction;
use Doctrine\ORM\EntityManager as DoctrineEntityManager;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;

/**
 * Spadlý flush() vrátí celou transakci včetně té, kterou otevřel volající. Jeho rollback() v catch nesmí
 * vyhodit NoActiveTransaction - přebil by původní výjimku flushe.
 */
final class RollbackAfterFailedFlushTest extends TestCase
{
	public function testRollbackInCatchKeepsOriginalException(): void
	{
		$em = $this->createEntityManager();
		$article = $this->createArticleWithComment($em);
		$rolledBack = 0;

		// volající a nad ním další (fasáda uvnitř transakce presenteru) - oba v catch vrací svou transakci
		$em->beginTransaction();
		try {
			$em->beginTransaction();
			try {
				$em->afterRollback(function () use (&$rolledBack): void {
					$rolledBack++;
				});
				$em->remove($article);
				$em->flush();
				$em->commit();
				$this->fail('Smazání článku s komentářem má spadnout na cizím klíči - jinak test nic neověřuje.');
			} catch (ForeignKeyConstraintViolationException $e) {
				$em->rollback();
				throw $e;
			}
		} catch (ForeignKeyConstraintViolationException $e) {
			$em->rollback();
		}

		$this->assertFalse($em->getConnection()->isTransactionActive());
		$this->assertSame(1, $rolledBack, 'callbacky afterRollback běží jednou, při spadlém flushi');
	}

	public function testRollbackWithoutTransactionIsStillAnError(): void
	{
		$em = $this->createEntityManager();

		$this->expectException(NoActiveTransaction::class);
		$em->rollback();
	}

	public function testNextTransactionRollsBackAsUsual(): void
	{
		$em = $this->createEntityManager();
		$article = $this->createArticleWithComment($em);

		$em->beginTransaction();
		try {
			$em->remove($article);
			$em->flush();
			$this->fail('Smazání článku s komentářem má spadnout na cizím klíči - jinak test nic neověřuje.');
		} catch (ForeignKeyConstraintViolationException) {
			$em->rollback();
		}

		// další transakce: rollback vrací jako dřív a navíc už bez transakce chybu hlásí
		$em->beginTransaction();
		$em->getConnection()->insert('article', ['id' => 100]);
		$em->rollback();
		$this->assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM article WHERE id = 100'));

		$this->expectException(NoActiveTransaction::class);
		$em->rollback();
	}

	private function createArticleWithComment(EntityManager $em): Article
	{
		$article = new Article();
		$em->persist($article);
		$em->persist(new Comment($article));
		$em->flush();

		return $article;
	}

	private function createEntityManager(): EntityManager
	{
		$config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/Fixtures/Delete'], true);
		$config->setNamingStrategy(new UnderscoreNamingStrategy());
		$config->enableNativeLazyObjects(true);

		$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
		$connection->executeStatement('PRAGMA foreign_keys = ON');
		$em = new EntityManager(new DoctrineEntityManager($connection, $config));
		(new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());

		return $em;
	}
}
