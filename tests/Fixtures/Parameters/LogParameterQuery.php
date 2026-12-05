<?php

declare(strict_types=1);

namespace ADT\DoctrineComponents\Tests\Fixtures\Parameters;

use ADT\DoctrineComponents\Tests\Fixtures\By\LogQuery;
use Closure;
use Doctrine\ORM\QueryBuilder;

class LogParameterQuery extends LogQuery
{
	public ?Closure $initSelectCallback = null;

	public function addFilter(Closure $filter, ?string $name = null): static
	{
		if ($name === null) {
			$this->filter[] = $filter;
		} else {
			$this->filter[$name] = $filter;
		}

		return $this;
	}

	protected function initSelect(QueryBuilder $qb): void
	{
		parent::initSelect($qb);
		$this->initSelectCallback?->__invoke($qb);
	}
}
