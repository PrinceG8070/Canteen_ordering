<?php
/**
 * Reverse Proxy & Round-Robin Load Balancer Controller
 * College Canteen Ordering & Management System
 */

// 1. Define Backend server endpoints
$backends = [
    'http://127.0.0.1:8081',
    'http://127.0.0.1:8082'
];

// Initialize session to manage round-robin routing index
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['lb_index'])) {
    $_SESSION['lb_index'] = 0;
} else {
    $_SESSION['lb_index'] = ($_SESSION['lb_index'] + 1) % count($backends);
}

// Selected backend target
$backend = $backends[$_SESSION['lb_index']];

// 2. Parse request subpaths and queries
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';

// Strip load_balancer script route to forward clean relative request routes
$scriptName = $_SERVER['SCRIPT_NAME'];
$subPath = str_replace($scriptName, '', $requestUri);

if (empty($subPath) || $subPath === '/') {
    $subPath = '/index.php';
}

$targetUrl = $backend . $subPath;
if (!empty($_SERVER['QUERY_STRING'])) {
    $targetUrl .= '?' . $_SERVER['QUERY_STRING'];
}

// 3. Forward request using cURL client
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $targetUrl);
curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $requestMethod);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HEADER, true); 
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // Relays redirects back to client browser

// Forward body content payloads (POST, PUT, etc.)
if ($requestMethod === 'POST' || $requestMethod === 'PUT') {
    $body = file_get_contents('php://input');
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
}

// Compile and forward original headers
$headers = [];
if (function_exists('getallheaders')) {
    foreach (getallheaders() as $name => $value) {
        // Let cURL compute host headers dynamically
        if (strtolower($name) !== 'host') {
            $headers[] = "$name: $value";
        }
    }
}
$headers[] = "X-Load-Balancer-Proxy: PHP-Balancer-Node";
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

$response = curl_exec($ch);
$info = curl_getinfo($ch);
curl_close($ch);

// 4. Handle Backend offline scenarios
if ($response === false) {
    http_response_code(502);
    header("Content-Type: text/html");
    echo "
    <!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <title>502 Bad Gateway - Load Balancer</title>
        <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
        <link href='https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css' rel='stylesheet'>
    </head>
    <body class='bg-light d-flex align-items-center justify-content-center vh-100'>
        <div class='text-center p-5 card shadow border-0 style=\"max-width: 500px;\"'>
            <div class='text-danger mb-3'><i class='bi bi-hdd-network' style='font-size: 3rem;'></i></div>
            <h2 class='fw-bold text-dark'>502 Bad Gateway</h2>
            <p class='text-secondary mt-2'>The load balancer proxy was unable to connect to the backend server instance:</p>
            <div class='badge bg-danger fs-6 py-2 px-3 mb-4'>$backend</div>
            <p class='text-muted small'>Please verify that your local PHP backend processes are active and listening on the designated ports.</p>
        </div>
    </body>
    </html>";
    exit();
}

// 5. Output Response back to the browser
$headerSize = $info['header_size'];
$responseHeaders = substr($response, 0, $headerSize);
$responseBody = substr($response, $headerSize);

// Send back response headers
$headerLines = explode("\r\n", $responseHeaders);
foreach ($headerLines as $line) {
    if (!empty($line) && strpos($line, 'HTTP/') !== 0 && strpos(strtolower($line), 'transfer-encoding:') !== 0) {
        header($line);
    }
}

// Custom load balancer diagnostic headers
header("X-Served-By-Backend: " . $backend);

http_response_code($info['http_code']);
echo $responseBody;
