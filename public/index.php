<?php declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

$config = Axis\Bootstrap::init(__DIR__ . '/../config');

// Převede PHP errors na výjimky
set_error_handler(function (int $severity, string $message, string $file, int $line): never {
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

// Nekachená výjimka → JSON 500 místo fatal error
set_exception_handler(function (\Throwable $e): never {
    if($e instanceof Axis\Exception\HttpException){
        Axis\Http\Response::error($e->errorCode, $e->getMessage(), $e->statusCode)->send();
        exit;
    }

    Axis\Log\Logger::error($e->getMessage(), [
        'exception' => $e::class,
        'file'      => $e->getFile(),
        'line'      => $e->getLine(),
        'trace'     => $e->getTraceAsString(),
    ]);

    try {
        Axis\Http\Response::error('INTERNAL_ERROR', 'Interní chyba serveru.', 500)->send();
    } catch (Throwable) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error' => ['code' => 'INTERNAL_ERROR', 'message' => 'Interní chyba serveru.'],
            'meta' => ['status' => 500],
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
});

// CORS
$cors = $config['cors'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array('*', $cors['allowed_origins'], true)) {
    header('Access-Control-Allow-Origin: *');
} elseif (in_array($origin, $cors['allowed_origins'], true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: ' . $cors['allowed_methods']);
header('Access-Control-Allow-Headers: ' . $cors['allowed_headers']);
header('Access-Control-Max-Age: ' . $cors['max_age']);

// OPTIONS preflight — odpovědět hned bez routování
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$router = new Axis\Router(__DIR__ . '/../src/Api', $config['api']['prefix']);
$router->dispatch();
