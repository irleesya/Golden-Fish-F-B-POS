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
