<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Class AccountFormRules
 */
final class AccountFormRules
{
    public const array EMAIL = [
        'field' => 'email', 'label' => 'Email', 'rules' => 'required|type[string]|min_length[1]|max_length[254]'
    ];
    public const array CREDENTIAL = [
        [
            'field'      => 'user_id',
            'label'      => 'User',
            'rules'      => 'required|type[string]|match[/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/]',
            'serverOnly' => true
        ],
        [
            'field'      => 'credential',
            'label'      => 'Credential',
            'rules'      => 'required|type[string]|match[/\A[0-9a-f]{64}\z/]',
            'serverOnly' => true
        ]
    ];
    public const array NEW_PASSWORD = [
        [
            'field' => 'password',
            'label' => 'Password',
            'rules' => 'required|type[string]|min_length[8]|max_length[128]'
        ],
        [
            'field'  => 'password_confirmation',
            'label'  => 'Password confirmation',
            'rules'  => 'required|type[string]|same[password]',
            'errors' => ['same' => 'The passwords must match.']
        ]
    ];
}
