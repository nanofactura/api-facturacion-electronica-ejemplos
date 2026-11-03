/**
 * Utilidades de formato que comparten los ejemplos. No son parte del cliente: para tu proyecto
 * alcanza con `src/`.
 */

// ARCA valida las fechas contra el día argentino. La fecha UTC —la de `toISOString()`— ya es la de
// mañana entre las 21 y las 24 de Argentina, y la del servidor depende de dónde corre.
const FECHA_ARGENTINA = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Argentina/Buenos_Aires' })

/** La fecha de hoy en Argentina, en el formato YYYYMMDD que espera ARCA. */
export function hoy() {
	return FECHA_ARGENTINA.format(new Date()).replaceAll('-', '')
}

/** Formatea un comprobante como 0001-00000045, con el punto de venta del .env. */
export function formatearNumero(numero) {
	const pos = String(process.env.NANOFACTURA_POS_NUMBER ?? 1).padStart(4, '0')
	return `${pos}-${String(numero).padStart(8, '0')}`
}
