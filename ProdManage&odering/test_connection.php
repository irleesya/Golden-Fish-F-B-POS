<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Connection Test</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="card">
            <div class="card-body">
                <?php
                require_once __DIR__ . '/config/database.php';

                $databaseName = $pdo->query('SELECT DATABASE()')->fetchColumn();
                ?>

                <h1 class="h4">Database Connection Test</h1>
                <div class="alert alert-success mt-3">
                    Database connected successfully.
                    <strong>Database: <?php echo htmlspecialchars($databaseName, ENT_QUOTES, 'UTF-8'); ?></strong>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
