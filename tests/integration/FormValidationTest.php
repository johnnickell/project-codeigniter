<?php

declare(strict_types=1);

namespace Tests\Integration;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\AccountTransport;
use Config\App;
use Config\FormValidation;
use Tests\Support\EditProjectAction;

/**
 * Class FormValidationTest
 */
final class FormValidationTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function test_a_hostname_scoped_non_account_action_exports_metadata_without_a_post_route(): void
    {
        $this->withPublicOrigin();
        $routes = service('routes')->loadRoutes();
        $options = ['hostname' => 'forms.test'];
        $routes->put('example/projects/(:segment)', [EditProjectAction::class, 'save'], $options);
        $routes->patch('example/projects/(:segment)', [EditProjectAction::class, 'save'], $options);
        $directory = sys_get_temp_dir().'/form-metadata-'.bin2hex(random_bytes(8));
        $settings = new FormValidation();
        $settings->directory = $directory;
        Factories::injectMock('config', FormValidation::class, $settings);

        try {
            self::assertSame(EXIT_SUCCESS, service('commands')->run('validation:forms', ['export']));

            $result = $this->withHeaders(['Host' => 'forms.test'])->get('/api/v1/validations/edit_project');

            $result->assertOK();
            $envelope = json_decode((string) $result->response()->getBody(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame('success', $envelope['status']);
            self::assertSame('edit_project', $envelope['data']['form_name']);
            self::assertSame('projectName', $envelope['data']['fields']['project_name']['client_field']);
        } finally {
            if (is_dir($directory)) {
                foreach (glob($directory.'/*.validations.json') ?: [] as $file) {
                    unlink($file);
                }
                rmdir($directory);
            }
        }
    }

    /**
     * Configures only the native app URL, leaving account transport unconfigured
     */
    private function withPublicOrigin(): void
    {
        $settings = new App();
        $settings->baseURL = 'https://forms.test/';
        Factories::injectMock('config', App::class, $settings);
        $account = new AccountTransport();
        $account->origin = '';
        $account->csrfKey = '';
        Factories::injectMock('config', AccountTransport::class, $account);
    }
}
