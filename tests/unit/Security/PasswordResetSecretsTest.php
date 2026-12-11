<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Security\PasswordResetSecrets;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class PasswordResetSecretsTest
 */
final class PasswordResetSecretsTest extends TestCase
{
    public function test_only_the_reset_key_opens_captured_delivery_material(): void
    {
        $key = bin2hex(random_bytes(32));
        $secrets = new PasswordResetSecrets($key);
        $credential = $secrets->generate()->toString();
        $sealed = $secrets->encrypt($credential);
        $envelope = EncryptedCredentialMaterial::fromString($sealed);

        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $credential);
        self::assertStringNotContainsString($credential, $sealed);
        self::assertTrue(hash_equals($credential, new PasswordResetSecrets($key)->decrypt($envelope)));
        $this->expectException(RuntimeException::class);
        new PasswordResetSecrets(bin2hex(random_bytes(32)))->decrypt($envelope);
    }
}
