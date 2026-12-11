<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/Golden Fish POS system/includes/bootstrap.php';

$currentUser = require_authenticated_user($pdo);

function require_staff_ordering(): void
{
    global $currentUser;

    if (!in_array($currentUser['role'], ['staff', 'admin'], true)) {
        http_response_code(403);
        exit('Ordering is available to staff accounts only.');
    }
}

/**
 * Display label for an option value. In a topping group, "Kosong" is shown as "No topping added".
 */
if (!function_exists('option_value_label')) {
    function option_value_label(string $groupName, string $value): string
    {
        if (stripos($groupName, 'topping') !== false && strcasecmp(trim($value), 'kosong') === 0) {
            return 'No topping added';
        }
        return $value;
    }
}
