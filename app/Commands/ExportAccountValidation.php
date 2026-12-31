<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\AccountReads;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Fight\Common\Adapter\Validation\ValidationExporter;
use RuntimeException;

/**
 * Class ExportAccountValidation
 */
final class ExportAccountValidation extends BaseCommand
{
    protected $group = 'Account';
    protected $name = 'account:validation';
    protected $description = 'Exports or checks the packaged account form metadata.';
    protected $usage = 'account:validation [export|check]';

    /**
     * Exports or checks named validation declarations on the registered POST action classes
     *
     * @param array<array-key, mixed> $params
     */
    public function run(array $params): int
    {
        $classes = [];
        foreach (service('routes')->loadRoutes()->getRoutes('POST') as $handler) {
            if (is_string($handler) && str_contains($handler, '::')) {
                $class = explode('::', $handler, 2)[0];
                if (class_exists($class)) {
                    $classes[$class] = $class;
                }
            }
        }

        try {
            match ($params[0] ?? null) {
                'export' => ValidationExporter::export($classes, AccountReads::VALIDATION_DIRECTORY),
                'check'  => ValidationExporter::check($classes, AccountReads::VALIDATION_DIRECTORY),
                default  => throw new RuntimeException('Usage: account:validation [export|check]')
            };
        } catch (RuntimeException $failure) {
            CLI::error($failure->getMessage());

            return EXIT_ERROR;
        }

        return EXIT_SUCCESS;
    }
}
