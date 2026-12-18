<?php

declare(strict_types=1);

return [
    'default' => [
        'success' => 'Success',
        'welcome' => 'Welcome to the Laravel API Blueprint',
    ],
    'error' => [
        'internal_server_error' => 'An unexpected error occurred.',
        'invalid_credentials' => 'Invalid credentials',
    ],
    'user' => [
        'not_found' => 'User not found.',
        'not_authenticated' => 'An authenticated user is required for this query.',
    ],
    'todo' => [
        'not_found' => 'Todo item not found.',
        'delete_failed' => 'Failed to delete the todo item.',
    ],
];
