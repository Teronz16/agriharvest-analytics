
<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

/**
 * Require a logged-in user.
 */
function requireLogin(): void {
    require_login();
}

/**
 * Require a specific role.
 */
function requireRole(string ...$allowedRoles): void {
    require_login();

    $user = current_user();

    if (!$user || !in_array($user['role'] ?? '', $allowedRoles, true)) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

/**
 * Get the correct dashboard based on account role.
 */
function dashboardPathForRole(string $role): string {
    return match ($role) {
        'admin', 'user' => 'dashboard.php',
        default => 'login.php',
    };
}
