/**
 * Moneda del comprobante. Campo `currency.id` · en ARCA, `MonId`.
 *
 * Si no es PESOS, tenés que mandar `currency.quotation` con la cotización contra el peso: la
 * emisión no la completa sola. La que ARCA toma de referencia la da `consultarCotizacion()`
 * (ejemplo 11); muy lejos de ésa, ARCA rechaza el comprobante.
 *
 * Los `price` de los ítems van EN LA MONEDA DEL COMPROBANTE, no convertidos a pesos.
 *
 * https://asistentefacturaelectronica.com/ayuda/api/tablas/monedas
 */
export const MONEDA = Object.freeze({
	PESOS: 'PES', // por defecto
	DOLAR: 'DOL',
	EURO: '060',
	REAL: '012',
	PESO_URUGUAYO: '011',
	LIBRA_ESTERLINA: '021',
	YUAN: '064',
})
