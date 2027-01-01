<?php

declare(strict_types=1);

namespace Tests\Integration;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Services;

/**
 * Class BootstrapConsoleTest
 */
final class BootstrapConsoleTest extends CIUnitTestCase
{
    use StreamFilterTrait;

    public function test_invitation_help_describes_exact_operations_and_private_capture(): void
    {
        Services::commands()->run('help', ['access:bootstrap:invitation']);

        $help = $this->getStreamFilterBuffer();
        self::assertStringContainsString('USER_ID [deliver|retry|resend DELIVERY_ID --confirm]', $help);
        self::assertStringContainsString('writable/account-capture/', $help);
    }
}
