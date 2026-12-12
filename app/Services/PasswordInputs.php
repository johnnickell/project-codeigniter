<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\HTTP\IncomingRequest;
use LogicException;
use SensitiveParameter;
use WeakMap;

/**
 * Class PasswordInputs
 *
 * @phpstan-import-type PasswordInput from AccountValidation
 */
final class PasswordInputs
{
    /** @phpstan-var WeakMap<IncomingRequest, PasswordInput> */
    private readonly WeakMap $inputs;

    /**
     * Constructs PasswordInputs
     */
    public function __construct()
    {
        $this->inputs = new WeakMap();
    }

    /**
     * Stores validated input for the admitted native request
     *
     * @param IncomingRequest      $request
     * @param array<string, mixed> $input
     *
     * @phpstan-param PasswordInput $input
     */
    public function publish(#[SensitiveParameter] IncomingRequest $request, #[SensitiveParameter] array $input): void
    {
        $this->inputs[$request] = $input;
    }

    /**
     * Retrieves and retires the input for this request before the action calls its use case
     *
     * @return array<string, mixed>
     *
     * @phpstan-return PasswordInput
     */
    public function take(#[SensitiveParameter] IncomingRequest $request): array
    {
        $input = $this->inputs[$request] ?? throw new LogicException('Password input was not admitted.');
        unset($this->inputs[$request]);

        return $input;
    }
}
