<?php

declare(strict_types=1);

/**
 * La página de tu sistema con el brick, y el endpoint que firma el token. PHP 8.1+, sin dependencias.
 *
 *     php -S localhost:3000 nanofactura-bricks/php/index.php      (desde la raíz del repositorio)
 *
 * y abrí http://localhost:3000.
 */

require __DIR__ . '/../../php/examples/bootstrap.php';

use NanoFactura\Client;

const WEB = __DIR__ . '/../web';

// Pedí sólo lo que la pantalla usa. Con `:read`, la sección se ve sin poder cambiarla.
const SCOPE = ['issuer:write', 'certificates:write', 'points-of-sale:write'];

$sdkUrl = getenv('NANOFACTURA_BRICKS_URL') ?: 'https://nanofactura.com/bricks/sdk.js';
// El origen de tu página. Se firma con éste, nunca con el header Origin del pedido.
$origen = getenv('NANOFACTURA_ORIGEN_WEB') ?: 'http://localhost:3000';

function responder(int $estado, array $cuerpo): void
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($cuerpo);
}

// La sesión de tu sistema, simulada: entrar a la página es iniciar sesión como un usuario de ejemplo.
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$metodo = $_SERVER['REQUEST_METHOD'];

if ($metodo === 'GET' && $ruta === '/') {
    $_SESSION['usuario'] = 'usuario-1';
    $sdkOrigen = parse_url($sdkUrl, PHP_URL_SCHEME) . '://' . parse_url($sdkUrl, PHP_URL_HOST)
        . (parse_url($sdkUrl, PHP_URL_PORT) ? ':' . parse_url($sdkUrl, PHP_URL_PORT) : '');
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' {$sdkOrigen}; frame-src {$sdkOrigen}; style-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'");
    echo str_replace('{{SDK_URL}}', htmlspecialchars($sdkUrl), file_get_contents(WEB . '/index.html'));
    return;
}

$archivos = ['/app.js' => 'text/javascript; charset=utf-8', '/estilos.css' => 'text/css; charset=utf-8'];
if ($metodo === 'GET' && isset($archivos[$ruta])) {
    header('Content-Type: ' . $archivos[$ruta]);
    readfile(WEB . $ruta);
    return;
}

if ($metodo === 'POST' && $ruta === '/token-brick') {
    // Sólo desde tu propia página: un sitio ajeno no consigue tokens con la cookie de tu usuario.
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin') {
        responder(403, ['error' => 'Origen no permitido']);
        return;
    }
    if (empty($_SESSION['usuario'])) {
        responder(401, ['error' => 'Sin sesión']);
        return;
    }
    // Acá va tu pregunta: ¿este usuario puede operar esta empresa?
    $token = (new Client())->crearTokenBrick(SCOPE, $origen, $_SESSION['usuario']);
    // El token no se loguea nunca.
    responder(200, ['token' => $token]);
    return;
}

responder(404, ['error' => 'No encontrado']);
