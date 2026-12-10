<?php

declare(strict_types=1);

/**
 * Comprueba crearTokenBrick contra el vector de prueba, sin NanoFactura.
 *
 *     php php/verificar-vector.php      (en nanofactura-bricks/)
 */

require __DIR__ . '/../../php/examples/bootstrap.php';

use NanoFactura\Client;

$vector = json_decode(file_get_contents(__DIR__ . '/../vector-de-prueba.json'), true, flags: JSON_THROW_ON_ERROR);

$cliente = new Client(apiKey: $vector['apiKey'], idEmpresa: $vector['idEmpresa']);
$token = $cliente->crearTokenBrick($vector['scope'], $vector['origin'], $vector['actor'], $vector['duracion'], $vector['iat']);

if ($token !== $vector['token']) {
    fwrite(STDERR, "❌ El token no coincide.\n   esperado: {$vector['token']}\n   obtenido: {$token}\n");
    exit(1);
}
echo "✅ crearTokenBrick coincide con el vector de prueba.\n";
