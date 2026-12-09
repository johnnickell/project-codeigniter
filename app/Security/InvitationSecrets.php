<?php

declare(strict_types=1);

namespace App\Security;

use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\ActivationCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\Service\InvitationDeliveryCipher;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * Class InvitationSecrets
 */
final readonly class InvitationSecrets implements ActivationCredentialGenerator, InvitationDeliveryCipher
{
    private const string PREFIX = 'invitation-v1.';
    private const int CREDENTIAL_BYTES = 32;

    private SensitiveParameterValue $key;

    /**
     * Constructs InvitationSecrets
     */
    public function __construct(#[SensitiveParameter] string $keyHex)
    {
        if (!extension_loaded('sodium') || preg_match('/\A[a-f0-9]{64}\z/', $keyHex) !== 1) {
            throw new InvalidArgumentException('Invitation encryption requires Sodium and a dedicated 32-byte key.');
        }
        $this->key = new SensitiveParameterValue(sodium_hex2bin($keyHex));
    }

    /**
     * @inheritDoc
     */
    public function generate(): ActivationCredential
    {
        return ActivationCredential::fromString(bin2hex(random_bytes(self::CREDENTIAL_BYTES)));
    }

    /**
     * @inheritDoc
     */
    public function encrypt(#[SensitiveParameter] string $plaintext): string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $plaintext) !== 1) {
            throw new InvalidArgumentException('Invalid invitation material.');
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = sodium_crypto_secretbox($plaintext, $nonce, $this->binaryKey());

        return self::PREFIX.base64_encode($nonce.$sealed);
    }

    /**
     * @inheritDoc
     */
    public function decrypt(EncryptedCredentialMaterial $encryptedMaterial): string
    {
        $value = $encryptedMaterial->reveal();
        $bytes = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES + 2 * self::CREDENTIAL_BYTES;
        if (
            strlen($value) !== strlen(self::PREFIX) + 4 * intdiv($bytes + 2, 3)
            || !str_starts_with($value, self::PREFIX)
        ) {
            throw new RuntimeException('Could not open invitation material.');
        }
        $data = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($data === false || strlen($data) !== $bytes) {
            throw new RuntimeException('Could not open invitation material.');
        }
        $plaintext = sodium_crypto_secretbox_open(
            substr($data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->binaryKey()
        );
        if ($plaintext === false || preg_match('/\A[a-f0-9]{64}\z/', $plaintext) !== 1) {
            throw new RuntimeException('Could not open invitation material.');
        }

        return $plaintext;
    }

    /**
     * Returns the dedicated binary key to the cryptography library
     */
    private function binaryKey(): string
    {
        return (string) $this->key->getValue();
    }
}
