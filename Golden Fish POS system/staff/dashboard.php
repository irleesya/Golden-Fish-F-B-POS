<?php

declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require_role($pdo, 'staff');

header('Location: ' . project_url('index.php'));
exit;
