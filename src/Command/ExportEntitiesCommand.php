<?php

namespace Wexample\SymfonyApi\Command;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Yaml\Yaml;
use Wexample\Helpers\Helper\ClassHelper;
use Wexample\SymfonyApi\Helper\EntityOrmMappingHelper;
use Wexample\SymfonyHelpers\Helper\EntityHierarchyHelper;

/**
 * The pseudocode of the entities, as the front reads it: one json per entity,
 * and, for an entity of a hierarchy, what the mapping alone knows — the
 * discriminator the api serves with every row, as a property of the entity.
 *
 * With `--with-orm`, what another language needs to write the same table:
 * the table, its columns and its relations (EntityOrmMappingHelper) — what
 * wexample-orm generates its Python entities from. Off by default: the front
 * has no use for it.
 */
#[AsCommand(name: 'api:export:entities')]
class ExportEntitiesCommand extends Command
{
    public const VISIBILITY_DEFAULT = 'public';

    public const string OPTION_WITH_ORM = 'with-orm';

    public function __construct(
        private readonly KernelInterface $kernel,
        private readonly ManagerRegistry $doctrine,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('source', null, InputOption::VALUE_REQUIRED, 'YAML source directory', 'pseudocode/entity')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'JSON output directory', 'front/data/entity')
            ->addOption('visibility', null, InputOption::VALUE_REQUIRED, 'Visibility label to export', self::VISIBILITY_DEFAULT)
            ->addOption(self::OPTION_WITH_ORM, null, InputOption::VALUE_NONE, 'Add the table, columns and relations of each mapped entity, for another language to write it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $projectDir = $this->kernel->getProjectDir();
        $visibility = $input->getOption('visibility');

        $sourceDir = $this->resolvePath($projectDir, $input->getOption('source'));
        $outputDir = $this->resolvePath($projectDir, $input->getOption('output'));

        if (! is_dir($sourceDir)) {
            $output->writeln(sprintf('<error>Source directory not found: %s</error>', $sourceDir));

            return Command::FAILURE;
        }

        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        $exported = 0;
        $removed = 0;

        foreach (glob($sourceDir . '/*.yml') as $yamlFile) {
            $data = Yaml::parseFile($yamlFile) ?? [];
            $fileVisibility = $data['visibility'] ?? self::VISIBILITY_DEFAULT;
            $jsonFile = $outputDir . '/' . basename($yamlFile, '.yml') . '.json';

            if ($fileVisibility !== $visibility) {
                if (file_exists($jsonFile)) {
                    unlink($jsonFile);
                    $removed++;
                }

                continue;
            }

            unset($data['visibility']);

            // Flatten pseudocode items wrapper — extract the entity class directly.
            // The package an entity ships from is said beside the items, and is
            // what tells the js generators to import it rather than write it.
            $package = $data['package'] ?? null;
            if (isset($data['items'][0])) {
                $data = $data['items'][0];
            }

            $data['name'] = basename($yamlFile, '.yml');
            if (null !== $package) {
                $data = ['name' => $data['name'], 'package' => $package] + $data;
            }
            $metadata = $this->findMetadata($data['name']);
            $data = $this->describeHierarchy($data, $metadata?->getName());

            if (null !== $metadata && $input->getOption(self::OPTION_WITH_ORM)) {
                $data = EntityOrmMappingHelper::describe($data, $metadata);
            }

            file_put_contents($jsonFile, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            $exported++;
        }

        $output->writeln(sprintf(
            'Exported %d entities (visibility: %s) to %s — removed %d stale files.',
            $exported,
            $visibility,
            $outputDir,
            $removed
        ));

        return Command::SUCCESS;
    }

    /**
     * What the entity is within its hierarchy, when it has one: the name of
     * the discriminator and the value this class stores in it, and that
     * discriminator among the properties, since the api serves it as one and
     * the browser refuses a property its schema does not list.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function describeHierarchy(
        array $data,
        ?string $class
    ): array {
        if (! $class || ! EntityHierarchyHelper::isInHierarchy($class)) {
            return $data;
        }

        $property = EntityHierarchyHelper::getDiscriminatorName($class);

        $data['discriminator'] = [
            'property' => $property,
            'value' => EntityHierarchyHelper::getDiscriminatorValue($class),
        ];
        $data['properties'][] = [
            'name' => $property,
            'type' => 'string',
            'readOnly' => true,
        ];

        return $data;
    }

    /**
     * The mapping of the entity the pseudocode file is named after, if any: an
     * entity with no table is in the pseudocode and not in the mapping.
     */
    private function findMetadata(string $name): ?ClassMetadata
    {
        foreach ($this->doctrine->getManagers() as $manager) {
            foreach ($manager->getMetadataFactory()->getAllMetadata() as $metadata) {
                if ($metadata instanceof ClassMetadata && ClassHelper::getTableizedName($metadata->getName()) === $name) {
                    return $metadata;
                }
            }
        }

        return null;
    }

    private function resolvePath(string $base, string $path): string
    {
        return str_starts_with($path, '/') ? $path : $base . '/' . $path;
    }
}
