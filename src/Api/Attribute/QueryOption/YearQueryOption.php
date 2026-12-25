<?php

namespace Wexample\SymfonyApi\Api\Attribute\QueryOption;

use Attribute;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Sequentially;
use Wexample\PhpDate\Helper\DateHelper;
use Wexample\SymfonyHelpers\Helper\RequestHelper;
use Wexample\SymfonyHelpers\Helper\VariableHelper;

/**
 * `?year=2025`: a list cut to one year — the current one by default —, on the
 * date field the controller names (`applyQueryOptionYear()`).
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
class YearQueryOption extends AbstractQueryOption
{
    public string $key = VariableHelper::YEAR;

    public function __construct(
        public mixed $default = null,
        bool $required = false,
    ) {
        $this->default = ! is_null($this->default) ? $this->default : DateHelper::getCurrentYearInt();

        parent::__construct(
            $required
        );
    }

    public function getConstraint(): Constraint
    {
        // The years a date is written with, and a database stores: any other
        // number is no year to cut a list to.
        return new Sequentially([
            $this->buildConstraintType(Types::INTEGER),
            new Range(min: 1, max: 9999),
        ]);
    }

    /**
     * Read as the number the first constraint asks for.
     */
    public function parseValue(mixed $value): mixed
    {
        return RequestHelper::parseRequestValue($value, Types::INTEGER);
    }

    /**
     * The rows whose `$field` falls in the year: from its first instant to the
     * next year's, excluded.
     */
    public static function apply(QueryBuilder $queryBuilder, int $year, string $field): QueryBuilder
    {
        $parameter = 'year_' . preg_replace('/\W/', '_', $field);

        return $queryBuilder
            ->andWhere($field . ' >= :' . $parameter . '_start AND ' . $field . ' < :' . $parameter . '_end')
            ->setParameter($parameter . '_start', (new DateTimeImmutable('midnight'))->setDate($year, 1, 1))
            ->setParameter($parameter . '_end', (new DateTimeImmutable('midnight'))->setDate($year + 1, 1, 1));
    }
}
