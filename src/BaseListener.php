<?php
declare(strict_types=1);

namespace ADT\DoctrineComponents;

use ADT\DoctrineComponents\Entities\Entity;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Exception;

abstract class BaseListener implements EventSubscriber
{
	private static int $transactionsStartedCount = 0;
	private static bool $possibleChangesChecked = false;

	protected EntityManager $em;

	/** @var callable[] */
	private array $postFlush = [];

	/** @var object[] entity, kterým se po změně ve flushi přepočítá changeset */
	protected array $entitiesToCompute = [];

	/** @var object[] entity, kterým se po změně ve flushi přepočítá changeset */
	protected array $entitiesToRecompute = [];

	public abstract function getSubscribedEvents();

	public function setEntityManager(EntityManager $em): void
	{
		$this->em = $em;
	}

	/**
	 * @throws Exception
	 */
	final public function onFlush(OnFlushEventArgs $eventArgs): void
	{
		self::$possibleChangesChecked = false;
		EntityManager::$isFlushAllowed = false;
		try {
			if (method_exists($this, 'onFlushCallback')) {
				$this->onFlushCallback($eventArgs);
			} else {
				throw new Exception('Implement onFlushCallback first.');
			}
		} finally {
			EntityManager::$isFlushAllowed = true;
		}

		$this->recalculateEntities($eventArgs->getObjectManager());
	}

	/**
	 * @throws Exception
	 */
	final public function prePersist(PrePersistEventArgs $eventArgs): void
	{
		self::$possibleChangesChecked = false;
		EntityManager::$isFlushAllowed = false;
		try {
			if (method_exists($this, 'prePersistCallback')) {
				$this->prePersistCallback($eventArgs);
			} else {
				throw new Exception('Implement prePersistCallback first.');
			}
		} finally {
			EntityManager::$isFlushAllowed = true;
		}

		$this->recalculateEntities($eventArgs->getObjectManager());
	}

	/**
	 * @throws Exception
	 */
	final public function postPersist(PostPersistEventArgs $eventArgs): void
	{
		self::$possibleChangesChecked = false;
		EntityManager::$isFlushAllowed = false;
		try {
			if (method_exists($this, 'postPersistCallback')) {
				$this->postPersistCallback($eventArgs);
			} else {
				throw new Exception('Implement postPersistCallback first.');
			}
		} finally {
			EntityManager::$isFlushAllowed = true;
		}

		$this->recalculateEntities($eventArgs->getObjectManager());
	}

	/**
	 * @throws Exception
	 */
	final public function preUpdate(PreUpdateEventArgs $eventArgs): void
	{
		self::$possibleChangesChecked = false;
		EntityManager::$isFlushAllowed = false;
		try {
			if (method_exists($this, 'preUpdateCallback')) {
				$this->preUpdateCallback($eventArgs);
			} else {
				throw new Exception('Implement preUpdateCallback first.');
			}
		} finally {
			EntityManager::$isFlushAllowed = true;
		}

		$this->recalculateEntities($eventArgs->getObjectManager());
	}

	/**
	 * @throws Exception
	 */
	final public function postUpdate(PostUpdateEventArgs $eventArgs): void
	{
		self::$possibleChangesChecked = false;
		EntityManager::$isFlushAllowed = false;
		try {
			if (method_exists($this, 'postUpdateCallback')) {
				$this->postUpdateCallback($eventArgs);
			} else {
				throw new Exception('Implement postUpdateCallback first.');
			}
		} finally {
			EntityManager::$isFlushAllowed = true;
		}

		$this->recalculateEntities($eventArgs->getObjectManager());
	}

	/**
	 * @throws Exception
	 */
	final public function postFlush(): void
	{
		$uow = $this->em->getUnitOfWork();

		if (!self::$possibleChangesChecked) {
			$uow->computeChangeSets();
			$changedEntities = [];
			foreach (array_merge($uow->getScheduledEntityInsertions(), $uow->getScheduledEntityUpdates()) as $_entity) {
				$changedEntities[] = $_entity::class . ' ' . $_entity->getId();
			}
			if (count($changedEntities) > 0) {
				throw new Exception('You probably did not recompute all changes:' . implode('; ', $changedEntities));
			}
			self::$possibleChangesChecked = true;
		}

		while (self::$transactionsStartedCount) {
			$this->commitTransaction();
		}
		$postFlush = $this->postFlush;
		$this->postFlush = [];
		foreach ($postFlush as $_callback) {
			$_callback();
		}
	}

	protected function startTransaction(): void
	{
		if (self::$transactionsStartedCount === 0) {
			$this->em->beginTransaction();
		}
		self::$transactionsStartedCount++;
	}

	/**
	 * @throws Exception
	 */
	protected function commitTransaction(): void
	{
		self::$transactionsStartedCount--;
		if (self::$transactionsStartedCount === -1) {
			throw new Exception('No transactions are started for commit');
		} elseif (self::$transactionsStartedCount === 0) {
			$this->em->commit();
		}
	}

	protected function isPropertyChanged(Entity $entity, array|string $property): bool
	{
		$uow = $this->em->getUnitOfWork();
		$changeSet = $uow->getEntityChangeSet($entity);
		foreach ((array)$property as $_property) {
			if (isset($changeSet[$_property]) && $changeSet[$_property][0] !== $changeSet[$_property][1]) {
				return true;				
			}
		}
		return false;
	}

	protected function recalculateEntities(EntityManagerInterface $em): void
	{
		$uniqueEntitiesToCompute = array_intersect_key($this->entitiesToCompute, array_unique(array_map('spl_object_id', $this->entitiesToCompute)));
		$this->entitiesToCompute = [];
		foreach ($uniqueEntitiesToCompute as $_entity) {
			$this->em->getUnitOfWork()->computeChangeSet($this->em->getClassMetadata($_entity::class), $_entity);
		}

		$uniqueEntitiesToRecalculate = array_intersect_key($this->entitiesToRecompute, array_unique(array_map('spl_object_id', $this->entitiesToRecompute)));
		$this->entitiesToRecompute = [];
		foreach ($uniqueEntitiesToRecalculate as $_entity) {
			$em->getUnitOfWork()->recomputeSingleEntityChangeSet($em->getClassMetadata($_entity::class), $_entity);
		}
	}

	/**
	 * @throws Exception
	 */
	final protected function addPostFlushCallback(callable $callback): void
	{
		if (!in_array('postFlush', $this->getSubscribedEvents())) {
			throw new Exception ('Missing postFlush subsribed event.');
		}

		$this->postFlush[] = $callback;
	}
}
