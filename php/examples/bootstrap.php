<?php

declare(strict_types=1);

/**
 * Arranque común de los ejemplos: autoloader y variables de entorno.
 *
 * Usa el autoloader de Composer si existe, y si no registra uno propio. Así los ejemplos corren con
 * un simple `php examples/01-verificar-conexion.php`, sin `composer install`: el proyecto no tiene
 * dependencias, y pedir un paso de instalación para cargar cuatro clases sería fricción sin motivo.
 */

$autoloadComposer = __DIR__ . '/../vendor/autoload.php';

if (file_exists($autoloadComposer)) {
    require $autoloadComposer;
} else {
    spl_autoload_register(static function (string $clase): void {
        $prefijo = 'NanoFactura\\';
        if (!str_starts_with($clase, $prefijo)) {
            return;
        }

        $ruta = __DIR__ . '/../src/' . str_replace('\\', '/', substr($clase, strlen($prefijo))) . '.php';
        if (file_exists($ruta)) {
            require $ruta;
        }
    });
}

// El .env de la raíz del repositorio, leído igual que en los ejemplos de Node. Para producción usá
// vlucas/phpdotenv o las variables del entorno de tu servidor: esto es sólo para que los ejemplos corran sin
// instalar nada.
/**
 * Lee el .env como Node (`--env-file`): `export` opcional, `#` empieza un comentario fuera de las comillas, entre
 * comillas dobles `\n` es un salto de línea, la última definición gana y lo que ya está en el entorno no se pisa.
 */
function cargarEnv(string $ruta): void
{
    if (!file_exists($ruta)) {
        return;
    }
    $patron = '/^[ \t]*(?:export[ \t]+)?([\w.-]+)[ \t]*=[ \t]*("[^"]*"|\'[^\']*\'|`[^`]*`|[^#\r\n]*)/m';
    preg_match_all($patron, (string) file_get_contents($ruta), $definiciones, PREG_SET_ORDER);
    $valores = [];
    foreach ($definiciones as [, $clave, $valor]) {
        $valor = trim($valor);
        $comilla = $valor[0] ?? '';
        if (strlen($valor) > 1 && str_contains('"\'`', $comilla) && str_ends_with($valor, $comilla)) {
            $valor = substr($valor, 1, -1);
            $valor = $comilla === '"' ? str_replace('\n', "\n", $valor) : $valor;
        }
        $valores[$clave] = $valor;
    }
    foreach ($valores as $clave => $valor) {
        if (getenv($clave) === false) {
            putenv("{$clave}={$valor}");
        }
    }
}

cargarEnv(__DIR__ . '/../../.env');

// ARCA valida las fechas contra el día argentino, y el de PHP depende de la zona del php.ini.
date_default_timezone_set('America/Argentina/Buenos_Aires');

/** Fecha de hoy en Argentina, en el formato YYYYMMDD que espera ARCA. */
function hoy(): string
{
    return date('Ymd');
}

/** El punto de venta configurado en el .env. */
function puntoDeVenta(): int
{
    return (int) (getenv('NANOFACTURA_POS_NUMBER') ?: 1);
}

/** Formatea un comprobante como 0001-00000045. */
function formatearNumero(int $pos, int $numero): string
{
    return sprintf('%04d-%08d', $pos, $numero);
}
