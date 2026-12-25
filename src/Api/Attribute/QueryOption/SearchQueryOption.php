<?php

namespace Wexample\SymfonyApi\Api\Attribute\QueryOption;

use Attribute;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Sequentially;
use Symfony\Component\Validator\Constraints\Type;
use Wexample\SymfonyHelpers\Helper\TypesHelper;
use Wexample\SymfonyHelpers\Helper\VariableHelper;

#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
class SearchQueryOption extends MultipleTypesQueryOption
{
    public function __construct(
        public string $key = VariableHelper::SEARCH,
        public mixed $default = null,
        array $types = [TypesHelper::INTEGER, TypesHelper::STRING, TypesHelper::FLOAT],
        bool $required = false
    ) {
        parent::__construct(
            $this->key,
            $types,
            $this->default,
            $required
        );
    }

    public function getConstraint(): Constraint
    {
        // The type first: `?search[]=…` is an array, and what is searched
        // for is the words of one string.
        return new Sequentially([
            new Type('string'),
            parent::getConstraint(),
        ]);
    }
}
