<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Class FormValidation
 */
final class FormValidation extends BaseConfig
{
    public string $directory = APPPATH.'Validation';

    /**
     * Resolves the public browser origin without using request headers
     */
    public function origin(): string
    {
        // Keep the original deployed origin when it is explicitly configured.
        $legacyOrigin = config(AccountTransport::class)->origin;

        return $legacyOrigin !== '' ? $legacyOrigin : rtrim(config(App::class)->baseURL, '/');
    }
}
