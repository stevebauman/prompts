<?php

use function Laravel\Prompts\browse;
use function Laravel\Prompts\info;

require __DIR__.'/../vendor/autoload.php';

// Sample data - simulating a database of users
$allUsers = [
    ['id' => 1, 'name' => 'Taylor Otwell', 'email' => 'taylor@laravel.com', 'role' => 'Creator'],
    ['id' => 2, 'name' => 'Nuno Maduro', 'email' => 'nuno@laravel.com', 'role' => 'Core Team'],
    ['id' => 3, 'name' => 'Dries Vints', 'email' => 'dries@laravel.com', 'role' => 'Core Team'],
    ['id' => 4, 'name' => 'James Brooks', 'email' => 'james@laravel.com', 'role' => 'Core Team'],
    ['id' => 5, 'name' => 'Jess Archer', 'email' => 'jess@laravel.com', 'role' => 'Core Team'],
    ['id' => 6, 'name' => 'Mior Muhammad Zaki', 'email' => 'zaki@laravel.com', 'role' => 'Core Team'],
    ['id' => 7, 'name' => 'Tim MacDonald', 'email' => 'tim@laravel.com', 'role' => 'Core Team'],
    ['id' => 8, 'name' => 'Joe Dixon', 'email' => 'joe@laravel.com', 'role' => 'Core Team'],
    ['id' => 9, 'name' => 'Guus Leeuw', 'email' => 'guus@laravel.com', 'role' => 'Core Team'],
    ['id' => 10, 'name' => 'Mohamed Said', 'email' => 'mohamed@laravel.com', 'role' => 'Core Team'],
    ['id' => 11, 'name' => 'Claudio Dekker', 'email' => 'claudio@laravel.com', 'role' => 'Contributor'],
    ['id' => 12, 'name' => 'Steve Bauman', 'email' => 'steve@laravel.com', 'role' => 'Contributor'],
];

$user = browse(
    label: 'Select a user',
    headers: ['ID', 'Name', 'Email', 'Role'],
    rows: function (int $page, int $perPage) use ($allUsers) {
        // Simulate pagination - just return the slice for this page
        $offset = ($page - 1) * $perPage;

        return array_slice($allUsers, $offset, $perPage);
    },
    perPage: 5,
    hint: 'Use ↑↓ to navigate, ←→ to change pages, Enter to select',
);

info('You selected: '.json_encode($user));

