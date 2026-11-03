<?php

declare(strict_types=1);

/**
 * 11 · Factura C en moneda extranjera — monotributo
 *
 * Es una Factura C, la de un monotributista o exento. Siendo responsable inscripto, cambiá
 * `voucherType` y sumale a cada ítem su alícuota de IVA, como en el ejemplo 03.
 *
 * Con una moneda distinta de pesos, `currency.quotation` es obligatoria y la emisión no la completa
 * sola. La que ARCA toma de referencia para la fecha del comprobante la da `consultarCotizacion()`:
 * muy lejos de ésa, ARCA rechaza el comprobante (10119).
 *
 * Con `cancelsInSameForeignCurrency: 'S'` —el cliente paga en la misma moneda— la cotización tiene
 * que ser EXACTAMENTE la de ARCA (10038), así que se manda tal cual viene.
 *
 * Los `price` de los ítems van en la moneda del comprobante, no convertidos a pesos.
 *
 *   php examples/11-moneda-extranjera.php
 */

require __DIR__ . '/bootstrap.php';

use NanoFactura\Client;
use NanoFactura\Constants\Concepto;
use NanoFactura\Constants\CondicionIva;
use NanoFactura\Constants\CondicionVenta;
use NanoFactura\Constants\Moneda;
use NanoFactura\Constants\Provincia;
use NanoFactura\Constants\TipoComprobante;
use NanoFactura\Constants\TipoDocumento;
use NanoFactura\Constants\Unidad;

$nanofactura = new Client();

$fecha = hoy();

// La cotización es la del día hábil anterior a la fecha del comprobante, así que se consulta con
// la misma fecha que va en `voucherDate`.
$cotizacion = $nanofactura->consultarCotizacion(Moneda::DOLAR, $fecha);

echo "Cotización de ARCA para el {$fecha}: $ {$cotizacion['rate']} (del {$cotizacion['quoteDate']})\n";
// Días hábiles sin cotización en ARCA, como un feriado, que se saltearon hasta `quoteDate`.
if (!empty($cotizacion['skippedDates'])) {
    echo '   Sin cotización: ' . implode(', ', $cotizacion['skippedDates']) . "\n";
}

$comprobante = $nanofactura->emitirComprobante([
    'posNumber' => puntoDeVenta(),
    'voucherType' => TipoComprobante::FACTURA_C,
    'concept' => Concepto::PRODUCTOS,
    'voucherDate' => $fecha,

    'customer' => [
        'docType' => TipoDocumento::DNI,
        'docNumber' => '35888999',
        'name' => 'Pedro López',
        'address' => 'San Martín 1200, Rosario',
        'stateId' => Provincia::SANTA_FE,
        'taxType' => CondicionIva::CONSUMIDOR_FINAL,
    ],

    'items' => [
        [
            'code' => 'LIC-ANUAL',
            'description' => 'Licencia anual de software',
            'quantity' => 1,
            'unitType' => Unidad::UNIDADES,
            'price' => 120, // en dólares
        ],
    ],

    'currency' => ['id' => Moneda::DOLAR, 'quotation' => $cotizacion['rate']],
    'cancelsInSameForeignCurrency' => 'S', // paga en dólares: la cotización tiene que ser la de ARCA

    'saleConditions' => [CondicionVenta::TRANSFERENCIA_BANCARIA],
    'externalReference' => 'PEDIDO-USD-0007',
]);

echo "\n✅ Comprobante en dólares emitido\n";
echo "   CAE:     {$comprobante['cae']}\n";
echo '   Número:  ' . formatearNumero(puntoDeVenta(), $comprobante['voucherNumber']) . "\n";
echo "   Total:   US$ {$comprobante['totalAmount']}\n";
echo "   ID:      {$comprobante['id']}\n";

echo "\nSi el cliente paga en pesos, mandá cancelsInSameForeignCurrency: 'N'. Ahí la cotización\n";
echo "puede ser otra, pero no muy lejos de la de ARCA.\n";
