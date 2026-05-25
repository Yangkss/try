<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/jwt_helper.php';

// Get endpoint from query string: ?endpoint=auth/login
$endpoint = $_GET['endpoint'] ?? '';

// Parse JSON input
$input = json_decode(file_get_contents('php://input'), true) ?? [];

// Extract token from header
$auth_header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (empty($auth_header)) {
    // Try apache_request_headers() as fallback
    if (function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $auth_header = $headers['Authorization'] ?? '';
    }
}
$token = '';
if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
    $token = $matches[1];
}

// Route based on endpoint
if (strpos($endpoint, 'auth/') === 0) {
    require_once __DIR__ . '/auth.php';
    handleAuthRoute(substr($endpoint, 5), $_SERVER['REQUEST_METHOD'], $input, $token);
} elseif (strpos($endpoint, 'pets') === 0) {
    require_once __DIR__ . '/pets.php';
    handlePetRoute(substr($endpoint, 4), $_SERVER['REQUEST_METHOD'], $input, $token);
} else {
    http_response_code(404);
    echo json_encode([
        'message' => 'Endpoint not found',
        'requested' => $endpoint,
        'hint' => 'Use ?endpoint=auth/login or ?endpoint=pets'
    ]);
}
?>