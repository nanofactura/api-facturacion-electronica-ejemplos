"""11 · Factura C en moneda extranjera — monotributo

Es una Factura C, la de un monotributista o exento. Siendo responsable inscripto, cambiá
`voucherType` y sumale a cada ítem su alícuota de IVA, como en el ejemplo 03.

Con una moneda distinta de pesos, `currency.quotation` es obligatoria y la emisión no la completa
sola. La que ARCA toma de referencia para la fecha del comprobante la da `consultar_cotizacion()`:
muy lejos de ésa, ARCA rechaza el comprobante (10119).

Con `cancelsInSameForeignCurrency: "S"` —el cliente paga en la misma moneda— la cotización tiene
que ser EXACTAMENTE la de ARCA (10038), así que se manda tal cual viene.

Los `price` de los ítems van en la moneda del comprobante, no convertidos a pesos.

    python examples/11_moneda_extranjera.py
"""

from _bootstrap import formatear_numero, hoy, punto_de_venta

from nanofactura import NanoFactura
from nanofactura.constants import (
    Concepto,
    CondicionIva,
    CondicionVenta,
    Moneda,
    Provincia,
    TipoComprobante,
    TipoDocumento,
    Unidad,
)

nanofactura = NanoFactura()

fecha = hoy()

# La cotización es la del día hábil anterior a la fecha del comprobante, así que se consulta con
# la misma fecha que va en `voucherDate`.
cotizacion = nanofactura.consultar_cotizacion(Moneda.DOLAR, fecha)

print(f"Cotización de ARCA para el {fecha}: $ {cotizacion['rate']} (del {cotizacion['quoteDate']})")
# Días hábiles sin cotización en ARCA, como un feriado, que se saltearon hasta `quoteDate`.
if cotizacion.get("skippedDates"):
    print(f"   Sin cotización: {', '.join(cotizacion['skippedDates'])}")

comprobante = nanofactura.emitir_comprobante(
    {
        "posNumber": punto_de_venta(),
        "voucherType": TipoComprobante.FACTURA_C,
        "concept": Concepto.PRODUCTOS,
        "voucherDate": fecha,
        "customer": {
            "docType": TipoDocumento.DNI,
            "docNumber": "35888999",
            "name": "Pedro López",
            "address": "San Martín 1200, Rosario",
            "stateId": Provincia.SANTA_FE,
            "taxType": CondicionIva.CONSUMIDOR_FINAL,
        },
        "items": [
            {
                "code": "LIC-ANUAL",
                "description": "Licencia anual de software",
                "quantity": 1,
                "unitType": Unidad.UNIDADES,
                "price": 120,  # en dólares
            },
        ],
        "currency": {"id": Moneda.DOLAR, "quotation": cotizacion["rate"]},
        "cancelsInSameForeignCurrency": "S",  # paga en dólares: la cotización tiene que ser la de ARCA
        "saleConditions": [CondicionVenta.TRANSFERENCIA_BANCARIA],
        "externalReference": "PEDIDO-USD-0007",
    }
)

print("\n✅ Comprobante en dólares emitido")
print(f"   CAE:     {comprobante['cae']}")
print(f"   Número:  {formatear_numero(punto_de_venta(), comprobante['voucherNumber'])}")
print(f"   Total:   US$ {comprobante['totalAmount']}")
print(f"   ID:      {comprobante['id']}")

print("\nSi el cliente paga en pesos, mandá cancelsInSameForeignCurrency: 'N'. Ahí la cotización")
print("puede ser otra, pero no muy lejos de la de ARCA.")
