<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\Controller;
use Fight\Common\Application\Attribute\Validation;

/**
 * Class EditProjectAction
 */
final class EditProjectAction extends Controller
{
    /**
     * Handles the fixture route without writing anything
     */
    #[Validation('edit_project', rules: [
        ['field' => 'project_name', 'label' => 'Project name', 'rules' => 'required|type[string]']
    ])]
    public function save(): void
    {
    }
}
