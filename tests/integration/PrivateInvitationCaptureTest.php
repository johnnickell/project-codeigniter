<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Delivery\PrivateInvitationCapture;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\TestCase;

/**
 * Class PrivateInvitationCaptureTest
 */
final class PrivateInvitationCaptureTest extends TestCase
{
    public function test_private_capture_converges_without_overwriting_or_sending_mail(): void
    {
        $spool = WRITEPATH.'account-capture';
        $createdSpool = !is_dir($spool);
        if ($createdSpool) {
            self::assertTrue(mkdir($spool, 0700));
        }
        $root = $spool.'/test-'.bin2hex(random_bytes(12));
        self::assertTrue(mkdir($root, 0700));
        $origin = 'https://account.test';
        $credential = ActivationCredential::fromString(bin2hex(random_bytes(32)));
        $user = UserId::generate();
        $email = EmailAddress::fromString('synthetic@example.test');
        $issuedAt = new DateTimeImmutable('2026-12-07T10:00:00.123456+00:00');
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            $user,
            $credential,
            $issuedAt,
            $issuedAt->modify('+1 hour'),
            $email,
            'synthetic encrypted material'
        );
        $id = $grant->getDelivery()->getId()->toString();
        $file = $root.'/'.$id.'.eml';
        $capture = new PrivateInvitationCapture($root, $origin, $grant);
        $invocation = new CredentialDeliveryInvocation(
            'activation',
            $id,
            $email,
            $credential->toString(),
            ActivationOrigin::PRIVATE_INVITATION
        );
        $different = new CredentialDeliveryInvocation(
            'activation',
            $id,
            $email,
            bin2hex(random_bytes(32)),
            ActivationOrigin::PRIVATE_INVITATION
        );

        try {
            self::assertSame(CredentialDeliveryOutcome::PERMANENT_FAILURE, $capture->deliver($different));
            self::assertFileDoesNotExist($file);
            self::assertSame(CredentialDeliveryOutcome::DELIVERED, $capture->deliver($invocation));
            $retryProvider = new PrivateInvitationCapture($root, $origin, $grant);
            self::assertSame(CredentialDeliveryOutcome::DELIVERED, $retryProvider->deliver($invocation));
            self::assertSame(0600, fileperms($file) & 0777);
            $message = file_get_contents($file);
            self::assertIsString($message);
            $fragment = '#user_id='.$user->toString().'&credential='.$credential->toString();
            self::assertTrue(str_contains($message, $origin.'/activate'.$fragment));
            self::assertSame(1, count(glob($root.'/*') ?: []));
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
            rmdir($root);
            if ($createdSpool) {
                rmdir($spool);
            }
        }
    }
}
