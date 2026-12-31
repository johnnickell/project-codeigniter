<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\BrowserTransport;
use App\Services\FormMetadata;
use CodeIgniter\HTTP\ResponseInterface;
use Config\FormValidation;
use Fight\Common\Application\Error\Exception\ResourceNotFound;

/**
 * Class FormValidations
 */
final class FormValidations extends BaseController
{
    /**
     * Returns the packaged public metadata for the requested form
     */
    public function show(string $form): ResponseInterface
    {
        $rejection = BrowserTransport::reject(
            $this->incoming(),
            $this->response,
            config(FormValidation::class)->origin(),
            'GET'
        );
        if ($rejection !== null) {
            return $rejection;
        }

        $schema = FormMetadata::read($form);
        if ($schema === null) {
            return BrowserTransport::error($this->response, new ResourceNotFound());
        }

        return BrowserTransport::success($this->response, $schema);
    }
}
