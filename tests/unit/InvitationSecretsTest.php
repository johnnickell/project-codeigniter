<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Security\InvitationSecrets;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class InvitationSecretsTest
 */
final class InvitationSecretsTest extends TestCase
{
    public function test_generated_invitation_survives_encrypted_storage_with_the_same_key(): void
    {
        $key = bin2hex(random_bytes(32));
        $producer = new InvitationSecrets($key);
        $reader = new InvitationSecrets($key);
        $credential = $producer->generate()->toString();

        $encrypted = $producer->encrypt($credential);

        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $credential);
        self::assertFalse(str_contains($encrypted, $credential));
        $recovered = $reader->decrypt(EncryptedCredentialMaterial::fromString($encrypted));
        self::assertTrue(hash_equals($credential, $recovered));
        self::assertNotSame($encrypted, $producer->encrypt($credential));
    }

    public function test_invitation_cipher_rejects_a_different_key_without_disclosing_material(): void
    {
        $producer = new InvitationSecrets(bin2hex(random_bytes(32)));
        $reader = new InvitationSecrets(bin2hex(random_bytes(32)));
        $encrypted = EncryptedCredentialMaterial::fromString($producer->encrypt($producer->generate()->toString()));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Could not open invitation material.');
        $reader->decrypt($encrypted);
    }

    public function test_invitation_cipher_rejects_missing_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new InvitationSecrets('');
    }
}
