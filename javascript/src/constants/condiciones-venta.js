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
export const CONDICION_VENTA = Object.freeze({
	CONTADO: 'CONTADO',
	TARJETA_DEBITO: 'TARJETA_DEBITO',
	TARJETA_CREDITO: 'TARJETA_CREDITO',
	TRANSFERENCIA_BANCARIA: 'TRANSFERENCIA_BANCARIA',
	CUENTA_CORRIENTE: 'CUENTA_CORRIENTE',
	CHEQUE: 'CHEQUE',
	TICKET: 'TICKET',
	OTRA: 'OTRA',
})
