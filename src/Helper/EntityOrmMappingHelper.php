<?php

namespace Wexample\SymfonyApi\Helper;

use ArrayAccess;
use Doctrine\ORM\Mapping\ClassMetadata;
use Wexample\Helpers\Helper\ClassHelper;

/**
 * What the mapping of an entity says, in the shape a generator of another
 * language reads to write the same table: its table, its indexes, and, on
 * each property, its column or its relation (`orm`). What wexample-orm, in
 * Python, generates its entities from — the entities are the PHP ones, the
 * other languages export them.
 */
final class EntityOrmMappingHelper
{
    public const string KIND_FIELD = 'field';

    public const string KIND_ASSOCIATION = 'association';

    /**
     * The exported entity with what its mapping says: an `orm` block of its
     * own, and one on every property the mapping knows — a property the
     * pseudocode left out (a column of a parent class) added.
     *
     * @param array<string, mixed> $data the entity as exported
     *
     * @return array<string, mixed>
     */
    public static function describe(
        array $data,
        ClassMetadata $metadata
    ): array {
        $data['orm'] = [
            'class' => $metadata->getName(),
            'table' => $metadata->getTableName(),
            'identifier' => $metadata->getIdentifier(),
            'indexes' => $metadata->table['indexes'] ?? [],
            'unique_constraints' => $metadata->table['uniqueConstraints'] ?? [],
            'fields' => [],
            'associations' => [],
        ];

        $indexes = [];

        foreach ($data['properties'] ?? [] as $index => $property) {
            if (is_array($property) && is_string($property['name'] ?? null)) {
                $indexes[$property['name']] = $index;
            }
        }

        foreach ($metadata->fieldMappings as $name => $mapping) {
            $orm = self::describeField($name, $mapping);
            $data = self::withPropertyOrm($data, $indexes, $name, ['name' => $name, 'type' => (string) self::read($mapping, 'type', 'mixed')], $orm);
            $data['orm']['fields'][$name] = $orm;
        }

        foreach ($metadata->associationMappings as $name => $mapping) {
            $orm = self::describeAssociation($mapping);
            $data = self::withPropertyOrm($data, $indexes, $name, [
                'name' => $name,
                'type' => in_array($orm['association_type'], ['one_to_many', 'many_to_many'], true) ? 'collection' : 'relation',
                'target' => $orm['target'],
            ], $orm);
            $data['orm']['associations'][$name] = $orm;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private static function describeField(
        string $name,
        mixed $mapping
    ): array {
        $orm = [
            'kind' => self::KIND_FIELD,
            'column' => self::read($mapping, 'columnName', $name),
            'type' => self::read($mapping, 'type'),
            'nullable' => (bool) self::read($mapping, 'nullable', false),
            'unique' => (bool) self::read($mapping, 'unique', false),
            'id' => (bool) self::read($mapping, 'id', false),
            'generated' => (bool) self::read($mapping, 'generated', false),
        ];

        foreach (['length' => 'length', 'precision' => 'precision', 'scale' => 'scale', 'options' => 'options'] as $key => $source) {
            if (null !== self::read($mapping, $source)) {
                $orm[$key] = self::read($mapping, $source);
            }
        }

        if (is_string(self::read($mapping, 'enumType'))) {
            $orm['enum_type'] = self::read($mapping, 'enumType');
        }

        return $orm;
    }

    /**
     * @return array<string, mixed>
     */
    private static function describeAssociation(mixed $mapping): array
    {
        $targetEntity = (string) self::read($mapping, 'targetEntity', '');

        $orm = [
            'kind' => self::KIND_ASSOCIATION,
            'association_type' => match ((int) self::read($mapping, 'type', 0)) {
                ClassMetadata::ONE_TO_ONE => 'one_to_one',
                ClassMetadata::MANY_TO_ONE => 'many_to_one',
                ClassMetadata::ONE_TO_MANY => 'one_to_many',
                ClassMetadata::MANY_TO_MANY => 'many_to_many',
                default => 'unknown',
            },
            'target_entity' => $targetEntity,
            // As the export names an entity: the file it is in.
            'target' => '' === $targetEntity ? '' : ClassHelper::getTableizedName($targetEntity),
            'mapped_by' => self::read($mapping, 'mappedBy'),
            'inversed_by' => self::read($mapping, 'inversedBy'),
            'is_owning_side' => (bool) self::read($mapping, 'isOwningSide', false),
            'orphan_removal' => (bool) self::read($mapping, 'orphanRemoval', false),
            'cascade' => array_values((array) self::read($mapping, 'cascade', [])),
            'fetch' => self::read($mapping, 'fetch'),
        ];

        $joinColumns = [];

        foreach ((array) self::read($mapping, 'joinColumns', []) as $joinColumn) {
            if (is_array($joinColumn) || $joinColumn instanceof ArrayAccess) {
                $joinColumns[] = [
                    'name' => self::read($joinColumn, 'name'),
                    'referenced_column_name' => self::read($joinColumn, 'referencedColumnName'),
                    'nullable' => (bool) self::read($joinColumn, 'nullable', true),
                    'unique' => (bool) self::read($joinColumn, 'unique', false),
                    'on_delete' => self::read($joinColumn, 'onDelete'),
                ];
            }
        }

        if ([] !== $joinColumns) {
            $orm['join_columns'] = $joinColumns;
        }

        $joinTable = self::read($mapping, 'joinTable');

        if (is_array($joinTable)) {
            $orm['join_table'] = $joinTable;
        }

        return $orm;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, int>   $indexes  where each property already is, by name; added to
     * @param array<string, mixed> $property what is said of a property the pseudocode left out
     * @param array<string, mixed> $orm
     *
     * @return array<string, mixed>
     */
    private static function withPropertyOrm(
        array $data,
        array &$indexes,
        string $name,
        array $property,
        array $orm
    ): array {
        if (! isset($indexes[$name])) {
            $data['properties'][] = $property;
            $indexes[$name] = array_key_last($data['properties']);
        }

        $index = $indexes[$name];
        $data['properties'][$index]['orm'] = $orm + (is_array($data['properties'][$index]['orm'] ?? null) ? $data['properties'][$index]['orm'] : []);

        return $data;
    }

    /**
     * A value of a mapping, an array or an object read as one (Doctrine 3).
     */
    private static function read(
        mixed $mapping,
        string $key,
        mixed $default = null
    ): mixed {
        if (is_array($mapping)) {
            return $mapping[$key] ?? $default;
        }

        if ($mapping instanceof ArrayAccess && $mapping->offsetExists($key)) {
            return $mapping[$key] ?? $default;
        }

        if (is_object($mapping) && property_exists($mapping, $key)) {
            return $mapping->{$key} ?? $default;
        }

        return $default;
    }
}
