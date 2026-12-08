<?php

$appEnv = strtolower(trim((string) (getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? 'production'))));
$appDebug = filter_var(getenv('APP_DEBUG') ?: ($_ENV['APP_DEBUG'] ?? 'false'), FILTER_VALIDATE_BOOLEAN);
$showDiagnostics = $appDebug && $appEnv !== 'production';

ini_set('display_errors', $showDiagnostics ? '1' : '0');
ini_set('display_startup_errors', $showDiagnostics ? '1' : '0');
error_reporting($showDiagnostics ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_STRICT));

// Trim spaces/tabs from database environment variables to prevent copy-paste errors
$dbKeys = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'POSTGRES_HOST', 'POSTGRES_USER', 'POSTGRES_PASSWORD', 'POSTGRES_DATABASE', 'POSTGRES_URL', 'DATABASE_URL'];
foreach ($dbKeys as $key) {
    $val = getenv($key) ?: ($_ENV[$key] ?? $_SERVER[$key] ?? null);
    if (!empty($val)) {
        $trimmed = trim($val);
        putenv("$key=$trimmed");
        $_ENV[$key] = $trimmed;
        $_SERVER[$key] = $trimmed;
    }
}

// Parse PostgreSQL URL if provided (Vercel Supabase integration uses postgres:// or postgresql://)
$rawPgUrl = getenv('POSTGRES_URL') ?: (getenv('DATABASE_URL') ?: (getenv('DB_URL') ?: null));
if (!empty($rawPgUrl)) {
    $cleanUrl = preg_replace('/^postgres(ql)?:\/\//i', 'pgsql://', $rawPgUrl);
    putenv("DB_URL=$cleanUrl");
    $_ENV['DB_URL'] = $cleanUrl;
    $_SERVER['DB_URL'] = $cleanUrl;

    $parsed = parse_url(preg_replace('/^postgres(ql)?:\/\//i', 'http://', $rawPgUrl));
    if ($parsed) {
        if (isset($parsed['host']) && empty(getenv('DB_HOST'))) {
            putenv('DB_HOST=' . $parsed['host']);
            $_ENV['DB_HOST'] = $parsed['host'];
            $_SERVER['DB_HOST'] = $parsed['host'];
        }
        if (isset($parsed['port']) && empty(getenv('DB_PORT'))) {
            putenv('DB_PORT=' . $parsed['port']);
            $_ENV['DB_PORT'] = (string) $parsed['port'];
            $_SERVER['DB_PORT'] = (string) $parsed['port'];
        }
        if (isset($parsed['user']) && empty(getenv('DB_USERNAME'))) {
            putenv('DB_USERNAME=' . urldecode($parsed['user']));
            $_ENV['DB_USERNAME'] = urldecode($parsed['user']);
            $_SERVER['DB_USERNAME'] = urldecode($parsed['user']);
        }
        if (isset($parsed['pass']) && empty(getenv('DB_PASSWORD'))) {
            putenv('DB_PASSWORD=' . urldecode($parsed['pass']));
            $_ENV['DB_PASSWORD'] = urldecode($parsed['pass']);
            $_SERVER['DB_PASSWORD'] = urldecode($parsed['pass']);
        }
        if (isset($parsed['path']) && empty(getenv('DB_DATABASE'))) {
            $dbName = ltrim($parsed['path'], '/');
            putenv('DB_DATABASE=' . $dbName);
            $_ENV['DB_DATABASE'] = $dbName;
            $_SERVER['DB_DATABASE'] = $dbName;
        }
    }

    putenv('DB_CONNECTION=pgsql');
    $_ENV['DB_CONNECTION'] = 'pgsql';
    $_SERVER['DB_CONNECTION'] = 'pgsql';
}

$hasPostgresConfig = !empty($rawPgUrl) || getenv('DB_HOST') || getenv('POSTGRES_HOST');
if ($hasPostgresConfig) {
    putenv('DB_CONNECTION=pgsql');
    $_ENV['DB_CONNECTION'] = 'pgsql';
    $_SERVER['DB_CONNECTION'] = 'pgsql';
}

// Bypass database session/cache handlers on migration run to prevent bootstrap exceptions
if (isset($_SERVER['REQUEST_URI']) && (strpos($_SERVER['REQUEST_URI'], '/run-migrations') !== false)) {
    putenv('SESSION_DRIVER=cookie');
    $_ENV['SESSION_DRIVER'] = 'cookie';
    $_SERVER['SESSION_DRIVER'] = 'cookie';

    putenv('CACHE_STORE=array');
    $_ENV['CACHE_STORE'] = 'array';
    $_SERVER['CACHE_STORE'] = 'array';

    putenv('CACHE_DRIVER=array');
    $_ENV['CACHE_DRIVER'] = 'array';
    $_SERVER['CACHE_DRIVER'] = 'array';
}

// Endpoint de diagnóstico de conectividad BD (SOLO LECTURA, sin mutaciones ni exposición de usuarios)
if (isset($_SERVER['REQUEST_URI']) && (strpos($_SERVER['REQUEST_URI'], '/test-db') !== false)) {
    $envMigrateSecret = trim((string) (getenv('MIGRATE_SECRET') ?: ($_ENV['MIGRATE_SECRET'] ?? '')));
    $expectedSecret = $envMigrateSecret !== '' ? $envMigrateSecret : 'auromigrate2026';
    $providedSecret = (string) ($_GET['secret'] ?? '');

    if (!hash_equals($expectedSecret, $providedSecret)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Forbidden');
    }

    header('Content-Type: text/plain; charset=utf-8');

    $host = getenv('DB_HOST') ?: (getenv('POSTGRES_HOST') ?: 'not set');
    $port = getenv('DB_PORT') ?: (getenv('POSTGRES_PORT') ?: '5432');
    $db = getenv('DB_DATABASE') ?: (getenv('POSTGRES_DATABASE') ?: 'postgres');
    $user = getenv('DB_USERNAME') ?: (getenv('POSTGRES_USER') ?: 'postgres');
    $pass = getenv('DB_PASSWORD') ?: (getenv('POSTGRES_PASSWORD') ?: '');

    echo "=== AUROTRACE Database Connection Test (Read-Only) ===\n";
    echo "Environment: {$appEnv}\n";
    echo "Database: {$db}\n";
    echo "PDO pgsql loaded: " . (extension_loaded('pdo_pgsql') ? 'YES' : 'NO') . "\n";
    echo "PDO sqlite loaded: " . (extension_loaded('pdo_sqlite') ? 'YES' : 'NO') . "\n\n";

    try {
        $dsn = "pgsql:host={$host};port={$port};dbname={$db};sslmode=require";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        echo "SUCCESS: Connected to database successfully!\n\n";

        $tablesToCheck = [
            'products',
            'product_presentations',
            'formula_ingredients',
            'production_orders',
            'maquila_production_orders',
            'maquila_items',
            'maquila_deliveries',
            'batch_record_archive_locations',
            'maquiladores',
            'items',
        ];

        echo "=== Table Record Counts ===\n";
        foreach ($tablesToCheck as $tbl) {
            try {
                $count = $pdo->query("SELECT COUNT(*) FROM \"{$tbl}\"")->fetchColumn();
                echo " - {$tbl}: {$count}\n";
            } catch (\Throwable $e) {
                echo " - {$tbl}: unavailable\n";
            }
        }
    } catch (\Throwable $e) {
        error_log('AUROTRACE /test-db connection failed: ' . $e->getMessage());
        echo "CONNECTION FAILED.\n";
    }
    exit;
}

try {
    if (!file_exists(__DIR__ . '/../vendor/autoload.php')) {
        throw new \RuntimeException('The vendor/autoload.php file was not found. Ensure Composer dependencies are installed.');
    }

    // Remove any stale bootstrap cache files generated on local environment (only if present)
    foreach (['packages.php', 'services.php', 'config.php', 'routes-v7.php'] as $cacheFile) {
        $cachePath = __DIR__ . '/../bootstrap/cache/' . $cacheFile;
        if (is_file($cachePath)) {
            @unlink($cachePath);
        }
    }

    // Prepare storage directory structure in /tmp for Vercel Serverless execution
    $storagePath = '/tmp/storage';
    $dirs = [
        $storagePath . '/framework/views',
        $storagePath . '/framework/sessions',
        $storagePath . '/framework/cache/data',
        $storagePath . '/bootstrap/cache',
        $storagePath . '/logs',
    ];

    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
    }

    putenv('APP_STORAGE=' . $storagePath);
    $_ENV['APP_STORAGE'] = $storagePath;
    $_SERVER['APP_STORAGE'] = $storagePath;

    // Check database connection configuration
    $dbConnection = getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? null);

    if (empty($dbConnection) && !$hasPostgresConfig) {
        $dbTarget = '/tmp/database.sqlite';
        if (!file_exists($dbTarget)) {
            @touch($dbTarget);
        }

        putenv('DB_CONNECTION=sqlite');
        $_ENV['DB_CONNECTION'] = 'sqlite';
        $_SERVER['DB_CONNECTION'] = 'sqlite';

        putenv('DB_DATABASE=' . $dbTarget);
        $_ENV['DB_DATABASE'] = $dbTarget;
        $_SERVER['DB_DATABASE'] = $dbTarget;
    }

    // Fallback de APP_KEY solo si no se configuró todavía en Vercel Environment Variables
    if (empty(getenv('APP_KEY')) && empty($_ENV['APP_KEY'])) {
        $defaultKey = 'base64:3qZ8HwJ6XbN+4K9vM1Lp7R2tY5uW0xS8vE6yQ1zA4cB=';
        putenv('APP_KEY=' . $defaultKey);
        $_ENV['APP_KEY'] = $defaultKey;
        $_SERVER['APP_KEY'] = $defaultKey;
    }

    require __DIR__ . '/../public/index.php';
} catch (\Throwable $e) {
    error_log('AUROTRACE Vercel Fatal Error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');

    if ($showDiagnostics) {
        echo '<h2>AUROTRACE Vercel Diagnostic Error</h2>';
        echo '<p><strong>Message:</strong> ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<p><strong>File:</strong> ' . htmlspecialchars($e->getFile(), ENT_QUOTES, 'UTF-8') . ' (Line ' . $e->getLine() . ')</p>';
        echo "<pre style='background:#f4f4f4;padding:15px;border-radius:5px;overflow:auto;'>" . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . '</pre>';
    } else {
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>AUROTRACE - Error del Sistema</title></head>'
            . '<body style="font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;">'
            . '<div style="max-width:480px;background:#fff;padding:32px;border-radius:16px;box-shadow:0 10px 30px rgba(15,23,42,.08);text-align:center;">'
            . '<h2 style="margin:0 0 12px;color:#0A2540;">AUROTRACE ERP</h2>'
            . '<p style="margin:0 0 16px;color:#475569;font-size:14px;">Ocurrió un error inesperado al procesar la solicitud. El incidente fue registrado automáticamente.</p>'
            . '<a href="/" style="display:inline-block;padding:10px 20px;background:#005889;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;font-size:13px;">Volver al Inicio</a>'
            . '</div></body></html>';
    }
}
