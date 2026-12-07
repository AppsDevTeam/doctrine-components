<?php

declare(strict_types = 1);

namespace ADT\DoctrineComponents\DI;

use ADT\DoctrineComponents\Logging\LoggingMiddleware;
use ADT\DoctrineComponents\SqlLogger;
use ADT\DoctrineComponents\Tracy\QueryPanel\QueryPanel;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\DI\Definitions\Statement;
use Nette\PhpGenerator\ClassType;
use Nettrine\DBAL\Tracy\ConnectionPanel;
use Tracy\Bar;

class DbalExtension extends \Nettrine\DBAL\DI\DbalExtension
{
	public function loadConfiguration(): void
	{
		parent::loadConfiguration();

		$builder = $this->getContainerBuilder();

		// Tracy middleware
		if ($this->config->debug->panel) {
			$logger = $builder->addDefinition($this->prefix('sqlLogger'))
				->setFactory(SqlLogger::class, [$this->config->debug->sourcePaths]);

			$builder->addDefinition($this->prefix('middleware.internal.logging'))
				->setFactory(LoggingMiddleware::class, ['logger' => $logger])
				->addTag(self::MIDDLEWARE_TAG, ['connection' => 'default', 'middleware' => 'logging']);

			// Nettrine k tomu přidává vlastní ConnectionPanel se stejnými dotazy - každý dotaz se pak logoval
			// dvakrát a jeho panel má inline styly, které CSP bez 'unsafe-inline' blokuje. Jeho middleware
			// tady vypadne ze seznamu middlewarů, panel v beforeCompile.
			foreach ($builder->findByTag(self::MIDDLEWARE_INTERNAL_TAG) as $name => $tag) {
				if (($tag['middleware'] ?? null) === 'debug') {
					$definition = $builder->getDefinition($name);
					$definition->setTags(array_diff_key($definition->getTags(), [self::MIDDLEWARE_INTERNAL_TAG => true]));
				}
			}
		}
	}

	public function beforeCompile(): void
	{
		parent::beforeCompile();

		if ($this->config->debug->panel) {
			$builder = $this->getContainerBuilder();
			foreach (array_keys($builder->findByTag(self::CONNECTION_TAG)) as $name) {
				$definition = $builder->getDefinition($name);
				assert($definition instanceof ServiceDefinition);
				$definition->setSetup(array_values(array_filter(
					$definition->getSetup(),
					fn(Statement $setup) => $setup->getEntity() !== [ConnectionPanel::class, 'initialize'],
				)));
			}
		}
	}

	public function afterCompile(ClassType $class): void
	{
		parent::afterCompile($class);

		$builder = $this->getContainerBuilder();
		$initialization = $this->getInitialization();

		if ($this->config->debug->panel) {
			$initialization->addBody(
				$builder->formatPhp('?->addPanel(?);', [
					$builder->getDefinitionByType(Bar::class),
					new Statement(QueryPanel::class, [$builder->getDefinition($this->prefix('sqlLogger'))]),
				])
			);
		}
	}
}
