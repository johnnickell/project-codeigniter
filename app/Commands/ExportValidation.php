<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\HTTP\Method;
use Config\FormValidation;
use Fight\Common\Adapter\Validation\ValidationExporter;
use RuntimeException;

/**
 * Class ExportValidation
 */
final class ExportValidation extends BaseCommand
{
    protected $group = 'Validation';
    protected $name = 'validation:forms';
    protected $description = 'Exports or checks the packaged form metadata.';
    protected $usage = 'validation:forms [export|check]';

    /**
     * Exports or checks named validation declarations on registered action classes
     *
     * @param array<array-key, mixed> $params
     */
    public function run(array $params): int
    {
        $classes = [];
        $routes = service('routes')->loadRoutes();
        /** @var list<non-empty-string> $methods */
        $methods = [...Method::all(), '*', 'CLI'];
        foreach ($methods as $method) {
            foreach ($routes->getRoutes($method, false) as $handler) {
                if (is_string($handler) && str_contains($handler, '::')) {
                    $class = explode('::', $handler, 2)[0];
                    if (class_exists($class)) {
                        $classes[$class] = $class;
                    }
                }
            }
        }

        $directory = config(FormValidation::class)->directory;
        try {
            match ($params[0] ?? null) {
                'export' => ValidationExporter::export($classes, $directory),
                'check'  => ValidationExporter::check($classes, $directory),
                default  => throw new RuntimeException('Usage: '.$this->usage)
            };
        } catch (RuntimeException $failure) {
            CLI::error($failure->getMessage());

            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }
}
