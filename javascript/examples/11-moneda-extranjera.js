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
 *   node --env-file=../.env examples/11-moneda-extranjera.js
 */
import { NanoFactura } from '../src/client.js'
import {
	TIPO_COMPROBANTE,
	CONCEPTO,
	TIPO_DOCUMENTO,
	CONDICION_IVA,
	CONDICION_VENTA,
	MONEDA,
	UNIDAD,
	PROVINCIAS,
} from '../src/constants/index.js'
import { hoy, formatearNumero } from './_utils.js'

const nanofactura = new NanoFactura()

const fecha = hoy()

// La cotización es la del día hábil anterior a la fecha del comprobante, así que se consulta con
// la misma fecha que va en `voucherDate`.
const cotizacion = await nanofactura.consultarCotizacion(MONEDA.DOLAR, { fecha })

console.log(`Cotización de ARCA para el ${fecha}: $ ${cotizacion.rate} (del ${cotizacion.quoteDate})`)
// Días hábiles sin cotización en ARCA, como un feriado, que se saltearon hasta `quoteDate`.
if (cotizacion.skippedDates?.length) console.log(`   Sin cotización: ${cotizacion.skippedDates.join(', ')}`)

const comprobante = await nanofactura.emitirComprobante({
	posNumber: Number(process.env.NANOFACTURA_POS_NUMBER ?? 1),
	voucherType: TIPO_COMPROBANTE.FACTURA_C,
	concept: CONCEPTO.PRODUCTOS,
	voucherDate: fecha,

	customer: {
		docType: TIPO_DOCUMENTO.DNI,
		docNumber: '35888999',
		name: 'Pedro López',
		address: 'San Martín 1200, Rosario',
		stateId: PROVINCIAS.SANTA_FE,
		taxType: CONDICION_IVA.CONSUMIDOR_FINAL,
	},

	items: [
		{
			code: 'LIC-ANUAL',
			description: 'Licencia anual de software',
			quantity: 1,
			unitType: UNIDAD.UNIDADES,
			price: 120, // en dólares
		},
	],

	currency: { id: MONEDA.DOLAR, quotation: cotizacion.rate },
	cancelsInSameForeignCurrency: 'S', // paga en dólares: la cotización tiene que ser la de ARCA

	saleConditions: [CONDICION_VENTA.TRANSFERENCIA_BANCARIA],
	externalReference: 'PEDIDO-USD-0007',
})

console.log('\n✅ Comprobante en dólares emitido')
console.log(`   CAE:     ${comprobante.cae}`)
console.log(`   Número:  ${formatearNumero(comprobante.voucherNumber)}`)
console.log(`   Total:   US$ ${comprobante.totalAmount}`)
console.log(`   ID:      ${comprobante.id}`)

console.log('\nSi el cliente paga en pesos, mandá cancelsInSameForeignCurrency: \'N\'. Ahí la cotización')
console.log('puede ser otra, pero no muy lejos de la de ARCA.')
