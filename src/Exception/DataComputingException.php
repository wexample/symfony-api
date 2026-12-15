<?php

namespace Wexample\SymfonyApi\Exception;

use Wexample\Helpers\Helper\ClassHelper;
use Wexample\SymfonyHelpers\Entity\Interfaces\AbstractEntityInterface;
use Wexample\SymfonyHelpers\Helper\EntityHierarchyHelper;

use RuntimeException;

/**
 * The data asked is being computed: no answer yet, one in `retryAfter`
 * seconds. Answered "202 Accepted" with a `Retry-After`
 * (ComputedDataSubscriber), which the api's client waits for and asks again
 * (js-api). Computed elsewhere — another service writing it in a row —,
 * the entity it is written in (`ofEntity()`: `entityName`, its kebab name
 * as live updates name it, and its id): a client listening to that entity's
 * updates (symfony-live, the loader's `LiveUpdatesService`) asks again as
 * soon as it is told, the `Retry-After` the most it waits.
 */
class DataComputingException extends RuntimeException
{
    public function __construct(
        public readonly int $retryAfter,
        public readonly ?string $entityName = null,
        public readonly ?string $entityId = null,
    ) {
        parent::__construct('Being computed.');
    }

    /** Being computed into that entity, by another service: its updates tell its end. */
    public static function ofEntity(int $retryAfter, AbstractEntityInterface $entity): self
    {
        return new self(
            $retryAfter,
            ClassHelper::getKebabName(EntityHierarchyHelper::getRootClass($entity)),
            (string) $entity->getId(),
        );
    }
}
