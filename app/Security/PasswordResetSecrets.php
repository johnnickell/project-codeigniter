<?php

declare(strict_types=1);

namespace App\Security;

use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetDeliveryCipher;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\EncryptedCredentialMaterial;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use SensitiveParameter;

/**
 * Class PasswordResetSecrets
 */
final readonly class PasswordResetSecrets implements PasswordResetCredentialGenerator, PasswordResetDeliveryCipher
{
    private InvitationSecrets $cipher;

    /**
     * Constructs PasswordResetSecrets
     */
    public function __construct(#[SensitiveParameter] string $key)
    {
        // Reuse the local secretbox envelope with an independent reset key.
        $this->cipher = new InvitationSecrets($key);
    }

    /**
     * @inheritDoc
     */
    public function generate(): PasswordResetCredential
    {
        return PasswordResetCredential::fromString(bin2hex(random_bytes(32)));
    }

    /**
     * @inheritDoc
     */
    public function encrypt(#[SensitiveParameter] string $plaintext): string
    {
        return $this->cipher->encrypt($plaintext);
    }

    /**
     * @inheritDoc
     */
    public function decrypt(EncryptedCredentialMaterial $encryptedMaterial): string
    {
        return $this->cipher->decrypt($encryptedMaterial);
    }
}
