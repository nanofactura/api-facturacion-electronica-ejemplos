<?php

declare(strict_types=1);

/**
 * Las páginas de tu sistema con los bricks, y los endpoints que firman sus tokens. PHP 8.1+, sin
 * dependencias.
 *
 *     php -S localhost:3000 php/index.php      (en nanofactura-bricks/)
 *
 * y abrí http://localhost:3000: la configuración de tu empresa. En /clientes/1001, el alta de un cliente
 * (NanoFactura para plataformas). En /comprobantes, los comprobantes de tu empresa, y en
 * /clientes/1001/comprobantes, los de un cliente.
 */

require __DIR__ . '/../../php/examples/bootstrap.php';

use NanoFactura\Client;

const WEB = __DIR__ . '/../web';

// Qué puede hacer cada usuario en cada brick lo decide tu sistema: acá, por su rol. Pedí sólo lo que la pantalla
// usa: con `:read`, la sección se ve sin poder cambiarla.
const SCOPES = [
    'administrador' => [
        'configuracion' => ['issuer:write', 'certificates:write', 'points-of-sale:write'],
        // El brick de alta tiene dos modos fijos: configurar la empresa, o sólo ver si está lista.
        'alta' => ['companies:write', 'issuer:write', 'certificates:write', 'points-of-sale:write'],
        'comprobantes' => ['invoices:write'],
    ],
    'lectura' => [
        'configuracion' => ['issuer:read', 'certificates:read', 'points-of-sale:read'],
        'alta' => ['setup:read'],
        // El envío por email y la regeneración del PDF se ven deshabilitados.
        'comprobantes' => ['invoices:read'],
    ],
];

/**
 * ¿Este usuario puede operar esta empresa, la tuya o la de un cliente? Lo responden los datos de tu sistema: que
 * el cliente sea suyo, o que trabaje en tu equipo. Tu API key firma para todas tus empresas, así que esta pregunta
 * es lo único que impide abrir la de otro cliente cambiando el número en la dirección. Acá siempre puede: el
 * usuario de ejemplo administra la plataforma.
 */
function puedeOperarEmpresa(array $sesion, string $idEmpresa): bool
{
    return true;
}

$sdkUrl = getenv('NANOFACTURA_BRICKS_URL') ?: 'https://nanofactura.com/bricks/sdk.js';
// El origen de tu página. Se firma con éste, nunca con el header Origin del pedido.
$origen = getenv('NANOFACTURA_ORIGEN_WEB') ?: 'http://localhost:3000';

/** Lo que falta en el .env. Mientras falte algo, las páginas muestran los pasos (web/configurar.html). */
function problemaDeConfiguracion(): ?string
{
    $faltan = array_values(array_filter(['NANOFACTURA_API_KEY', 'NANOFACTURA_ID_EMPRESA'], fn ($nombre) => !getenv($nombre)));
    if ($faltan) {
        return (count($faltan) > 1 ? 'Faltan ' : 'Falta ') . implode(' y ', $faltan) . ' en el .env.';
    }
    if (!preg_match('/^(TEST|PROD)_/', getenv('NANOFACTURA_API_KEY'))) {
        return 'NANOFACTURA_API_KEY no es una API key: empieza con TEST_ o PROD_.';
    }
    return null;
}

function responder(int $estado, array $cuerpo): void
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($cuerpo);
}

// La sesión de tu sistema, simulada: entrar a una página es iniciar sesión como un usuario de ejemplo.
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

/**
 * El id en NanoFactura de un cliente de tu sistema: tu marca (acá, el id de tu empresa) y su número, con un
 * sufijo desde el segundo intento. Tu sistema lo guarda con el cliente; acá, en la sesión.
 */
function idDelCliente(string $cliente): string
{
    return Client::idEmpresaAdministrada(getenv('NANOFACTURA_ID_EMPRESA'), $cliente, $_SESSION['intentos'][$cliente] ?? 1);
}

/**
 * Entrar a una página inicia la sesión del usuario de ejemplo. Sólo del ejemplo: ?rol=lectura o
 * ?rol=administrador le cambia el rol, para ver cómo cambian los bricks con los scopes.
 */
function pagina(string $archivo, array $valores, string $sdkUrl): void
{
    $_SESSION['usuario'] = 'usuario-1';
    $rol = $_GET['rol'] ?? null;
    if (is_string($rol) && array_key_exists($rol, SCOPES)) {
        $_SESSION['rol'] = $rol;
    }
    $_SESSION['rol'] ??= 'administrador';
    $valores['ROL'] = $_SESSION['rol'];
    $sdkOrigen = parse_url($sdkUrl, PHP_URL_SCHEME) . '://' . parse_url($sdkUrl, PHP_URL_HOST)
        . (parse_url($sdkUrl, PHP_URL_PORT) ? ':' . parse_url($sdkUrl, PHP_URL_PORT) : '');
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' {$sdkOrigen}; frame-src {$sdkOrigen}; style-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'");
    $html = file_get_contents(WEB . '/' . $archivo);
    foreach (['SDK_URL' => $sdkUrl] + $valores as $clave => $valor) {
        $html = str_replace('{{' . $clave . '}}', htmlspecialchars($valor), $html);
    }
    echo $html;
}

$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$metodo = $_SERVER['REQUEST_METHOD'];
// /clientes/1001, la página del cliente, y sus endpoints: /clientes/1001/token-brick y /siguiente-id.
preg_match('#^/clientes/(\d{1,9})(?:/(token-brick|siguiente-id))?$#', $ruta, $partes);
$cliente = $partes[1] ?? null;
$accion = $partes[2] ?? null;
// /comprobantes, los de tu empresa, y /clientes/1001/comprobantes, los de un cliente; /token-brick al final, su token.
$comprobantes = preg_match('#^(?:/clientes/(\d{1,9}))?/comprobantes(/token-brick)?$#', $ruta, $partesComprobantes) === 1;
$clienteDeComprobantes = ($partesComprobantes[1] ?? '') !== '' ? $partesComprobantes[1] : null;
$tokenDeComprobantes = ($partesComprobantes[2] ?? '') !== '';

/** La empresa de los comprobantes: la tuya, o la empresa administrada de un cliente. */
function empresaDeComprobantes(?string $cliente): string
{
    return $cliente !== null ? idDelCliente($cliente) : getenv('NANOFACTURA_ID_EMPRESA');
}

$problema = problemaDeConfiguracion();
$esPagina = $ruta === '/' || ($cliente !== null && $accion === null) || ($comprobantes && !$tokenDeComprobantes);
if ($metodo === 'GET' && $problema !== null && $esPagina) {
    pagina('configurar.html', ['PROBLEMA' => $problema], $sdkUrl);
    return;
}

if ($metodo === 'GET' && $ruta === '/') {
    pagina('index.html', [], $sdkUrl);
    return;
}

if ($metodo === 'GET' && $cliente !== null && $accion === null) {
    pagina('alta.html', ['CLIENTE' => $cliente, 'ID_EMPRESA_ADMINISTRADA' => idDelCliente($cliente)], $sdkUrl);
    return;
}

if ($metodo === 'GET' && $comprobantes && !$tokenDeComprobantes) {
    pagina('comprobantes.html', ['ID_EMPRESA_COMPROBANTES' => empresaDeComprobantes($clienteDeComprobantes)], $sdkUrl);
    return;
}

$archivos = [
    '/app.js' => 'text/javascript; charset=utf-8',
    '/alta.js' => 'text/javascript; charset=utf-8',
    '/comprobantes.js' => 'text/javascript; charset=utf-8',
    '/diagnostico.js' => 'text/javascript; charset=utf-8',
    '/estilos.css' => 'text/css; charset=utf-8',
];
if ($metodo === 'GET' && isset($archivos[$ruta])) {
    header('Content-Type: ' . $archivos[$ruta]);
    readfile(WEB . $ruta);
    return;
}

if ($metodo !== 'POST' || ($ruta !== '/token-brick' && $accion === null && !$tokenDeComprobantes)) {
    responder(404, ['error' => 'No encontrado']);
    return;
}

// Sólo desde tu propia página: un sitio ajeno no consigue tokens con la cookie de tu usuario.
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin') {
    responder(403, ['error' => 'Origen no permitido']);
    return;
}
if (empty($_SESSION['usuario']) || empty($_SESSION['rol'])) {
    responder(401, ['error' => 'Sin sesión']);
    return;
}

// La empresa del pedido: la tuya, la de los comprobantes o la del cliente de la dirección.
$empresa = match (true) {
    $ruta === '/token-brick' => getenv('NANOFACTURA_ID_EMPRESA'),
    $tokenDeComprobantes => empresaDeComprobantes($clienteDeComprobantes),
    default => idDelCliente($cliente),
};
if (!puedeOperarEmpresa($_SESSION, $empresa)) {
    responder(403, ['error' => 'Sin acceso a esta empresa']);
    return;
}
$scopes = SCOPES[$_SESSION['rol']];

if ($ruta === '/token-brick') {
    $token = (new Client())->crearTokenBrick($scopes['configuracion'], $origen, $_SESSION['usuario']);
    // El token no se loguea nunca.
    responder(200, ['token' => $token]);
    return;
}

if ($tokenDeComprobantes) {
    // La empresa de un cliente va en `company` y se firma con tu API key, la de la administradora: `child` es
    // sólo para el brick de alta.
    $nanofactura = new Client(idEmpresa: $empresa);
    responder(200, ['token' => $nanofactura->crearTokenBrick($scopes['comprobantes'], $origen, $_SESSION['usuario'])]);
    return;
}

if ($accion === 'token-brick') {
    $token = (new Client())->crearTokenBrick($scopes['alta'], $origen, $_SESSION['usuario'], idEmpresaAdministrada: $empresa);
    responder(200, ['token' => $token]);
    return;
}

// COMPANY_ID_UNAVAILABLE: el id es de otra empresa. Se guarda el siguiente y el brick nuevo firma con ése.
$_SESSION['intentos'][$cliente] = ($_SESSION['intentos'][$cliente] ?? 1) + 1;
responder(200, ['id' => idDelCliente($cliente)]);
