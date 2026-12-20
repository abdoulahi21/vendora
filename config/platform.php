<?php

$platformAdminEmails = trim((string) env('PLATFORM_ADMIN_EMAILS', ''));
$adminEmails = $platformAdminEmails !== ''
    ? $platformAdminEmails
    : (string) env('ADMIN_EMAILS', '');

return [
    'admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', $adminEmails),
    ))),
    'admin_seed_name' => env('ADMIN_NAME', 'Abdou lahi diallo'),
    'admin_seed_password' => env('ADMIN_PASSWORD', ''),
];
