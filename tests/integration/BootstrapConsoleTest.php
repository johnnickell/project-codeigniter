<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Database\Migrations\CreateAccountActivationGrants;
use App\Database\Migrations\CreateAccountPasswordResets;
use App\Database\Migrations\CreateAccountUsers;
use App\Database\Migrations\RetainActivationGenerations;
use App\Persistence\AccountActivationStore;
use App\Persistence\AccountBootstrapEvidence;
use App\Persistence\AccountPolicy;
use App\Persistence\AccountUserStore;
use App\Security\InvitationSecrets;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Database;
use Config\Services;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidence;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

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

    public function test_confirmed_delivery_captures_the_exact_current_invitation(): void
    {
        $directory = sys_get_temp_dir().'/bootstrap-cli-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700));
        $key = bin2hex(random_bytes(32));

        try {
            self::assertTrue(mkdir($directory.'/cache', 0700));
            self::assertTrue(mkdir($directory.'/account-capture', 0700));
            $grant = $this->seedInvitation($directory.'/accounts.sqlite', $key);
            $delivery = $grant->getDelivery()->getId()->toString();
            $process = new Process([
                PHP_BINARY,
                '-r',
                'require "vendor/autoload.php"; exit(Tests\\Support\\BootstrapInvitationSpark::run());',
                '--',
                'access:bootstrap:invitation',
                $grant->getUserId()->toString(),
                'deliver',
                $delivery,
                '--confirm'
            ], ROOTPATH, [
                'CI_ENVIRONMENT'           => 'development',
                'BOOTSTRAP_TEST_DIRECTORY' => $directory,
                'BOOTSTRAP_TEST_KEY'       => $key
            ]);

            self::assertSame(EXIT_SUCCESS, $process->run(), $process->getErrorOutput().$process->getOutput());
            self::assertStringContainsString('Current delivery status: delivered', $process->getOutput());
            $file = $directory.'/account-capture/'.$delivery.'.eml';
            self::assertSame([$file], glob($directory.'/account-capture/*.eml'));
            self::assertSame(0600, fileperms($file) & 0777);
        } finally {
            new Filesystem()->remove($directory);
        }
    }

    /**
     * Seeds a pending bootstrap invitation without running setup or delivery
     */
    private function seedInvitation(string $database, string $key): ActivationGrant
    {
        require_once APPPATH.'Database/Migrations/2026-12-07-000001_CreateAccountUsers.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000002_CreateAccountActivationGrants.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000003_CreateAccountPasswordResets.php';
        require_once APPPATH.'Database/Migrations/2026-12-07-000005_RetainActivationGenerations.php';
        $db = Database::connect(['DBDriver' => 'SQLite3', 'database' => $database], false);

        try {
            $forge = Database::forge($db);
            (new CreateAccountUsers($forge))->up();
            (new CreateAccountActivationGrants($forge))->up();
            (new CreateAccountPasswordResets($forge))->up();
            (new RetainActivationGenerations($forge))->up();
            $users = new AccountUserStore($db);
            $grants = new AccountActivationStore($db, $users);
            $now = new DateTimeImmutable();
            $user = User::invite(UserId::generate(), EmailAddress::fromString('bootstrap@example.test'), $now);
            $policy = new AccountPolicy($db);
            $admin = $policy->administrator();
            $member = Role::defineManaged(
                RoleId::fromString(AccountPolicy::MEMBER_ROLE_ID),
                RoleName::fromString(AccountPolicy::MEMBER_ROLE_NAME),
                [],
                $now
            );
            $user->assignRole($admin->getId(), $now);
            $user->assignRole($member->getId(), $now);
            $secrets = new InvitationSecrets($key);
            $credential = $secrets->generate();
            $grant = ActivationGrant::issue(
                ActivationOrigin::PRIVATE_INVITATION,
                $user->getId(),
                $credential,
                $now,
                $now->modify('+7 days'),
                $user->getEmail(),
                $secrets->encrypt($credential->toString()),
                bootstrap: true
            );

            self::assertTrue($db->transBegin());
            $policy->addMember($member);
            self::assertTrue($users->addWithRoleAssignments($user, [$admin, $member]));
            self::assertTrue($grants->add($grant));
            new AccountBootstrapEvidence($db)->add(new BootstrapEvidence(
                SystemId::generate(),
                $user->getId(),
                $grant->getDelivery()->getId(),
                $now
            ));
            self::assertTrue($db->transCommit());

            return $grant;
        } finally {
            $db->close();
        }
    }
}
