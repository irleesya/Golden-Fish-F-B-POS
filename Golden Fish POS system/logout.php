<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

if (!csrf_token_is_valid()) {
    http_response_code(400);
    exit('Invalid form token. Return to the dashboard and try again.');
}

clear_session();
header('Location: ' . app_url('login.php'));
exit;
