<?php

declare(strict_types=1);

namespace ADT\DoctrineComponents\Tests\Fixtures\By;

use ADT\DoctrineComponents\QueryObject\Filters\SearchFulltextFilter;
use ADT\DoctrineComponents\QueryObject\Filters\SearchFulltextFilterTrait;
use ADT\DoctrineComponents\QueryObject\QueryObject;

/**
 * @extends QueryObject<Log>
 */
class LogQuery extends QueryObject implements SearchFulltextFilter
{
	use SearchFulltextFilterTrait;

	public function getEntityClass(): string
	{
		return Log::class;
	}

	protected function setDefaultOrder(): void
	{
		$this->orderBy('id');
	}
}
