<?php

declare(strict_types=1);

namespace NanoFactura\Constants;

/**
 * Condición de venta. Campos `saleConditions` y `otherSaleCondition` · no se informan a ARCA: se
 * imprimen en el comprobante, que tiene que llevarla (RG 1415).
 *
 * Hasta 3 por comprobante, sin repetir: una venta que se cobra parte en efectivo y parte con
 * tarjeta lleva las dos. Con OTRA, `otherSaleCondition` es el texto que se imprime en su lugar
 * (máx. 40 caracteres). Sin el campo, el comprobante sale sin condición de venta.
 *
 * https://asistentefacturaelectronica.com/ayuda/api/tablas/condiciones-de-venta
 */
final class CondicionVenta
{
    public const CONTADO = 'CONTADO';
    public const TARJETA_DEBITO = 'TARJETA_DEBITO';
    public const TARJETA_CREDITO = 'TARJETA_CREDITO';
    public const TRANSFERENCIA_BANCARIA = 'TRANSFERENCIA_BANCARIA';
    public const CUENTA_CORRIENTE = 'CUENTA_CORRIENTE';
    public const CHEQUE = 'CHEQUE';
    public const TICKET = 'TICKET';
    public const OTRA = 'OTRA';
}
