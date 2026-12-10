# Instrucciones para agentes de programación

Este repositorio contiene ejemplos de integración con la **API REST de NanoFactura** para emitir facturas electrónicas de **ARCA (ex AFIP)**, en JavaScript, PHP y Python.

## Leé esto primero

**La documentación completa, en texto plano y autocontenida:**

```
https://nanofactura.com/devs/api/llms-full.txt
```

Trae todos los endpoints, los campos con su equivalencia en ARCA, la obligatoriedad según el tipo de comprobante, las tablas de códigos y el manejo de errores. Leelo antes de escribir código: no hay que adivinar nada.

Páginas sueltas, si necesitás sólo una:

| Tema | URL (agregá `.md` para el Markdown crudo) |
| :--- | :--- |
| Emitir un comprobante | `https://nanofactura.com/devs/api/emitir-comprobante.md` |
| Campos y equivalencia con ARCA | `https://nanofactura.com/devs/api/campos-arca.md` |
| Qué comprobante emitir | `https://nanofactura.com/devs/api/tipos-de-comprobante.md` |
| Errores | `https://nanofactura.com/devs/api/errores.md` |
| Consultar comprobantes | `https://nanofactura.com/devs/api/consultar-comprobantes.md` |
| PDF y email | `https://nanofactura.com/devs/api/pdf-y-email.md` |
| Empresas administradas (plataformas) | `https://nanofactura.com/devs/api/empresas-de-clientes.md` |
| Facturar por tus clientes | `https://nanofactura.com/devs/api/facturar-por-tus-clientes.md` |

Para Bricks hay un bundle aparte, con los tres elementos, el token y los eventos:

```
https://nanofactura.com/devs/bricks/llms-full.txt
```

## Estructura

```
javascript/src/client.js        cliente HTTP + errores + reintentos, y las empresas administradas
javascript/src/bricks.js        crearTokenBrick e idEmpresaAdministrada
javascript/src/constants/       tablas de códigos de ARCA
javascript/examples/            12 ejemplos numerados

php/src/Client.php              lo mismo, en PHP 8.1+
php/src/Constants/
php/examples/

python/nanofactura/client.py    lo mismo, en Python 3.9+
python/nanofactura/bricks.py
python/nanofactura/constants/
python/examples/

nanofactura-bricks/             las páginas con el brick de configuración, el de alta y el de comprobantes, y los endpoints que firman sus tokens
```

Los tres lenguajes implementan el **mismo** contrato y los **mismos** doce ejemplos. Si tenés que agregar algo en uno, agregalo en los tres.

## Reglas al escribir código con esta API

1. **Usá las constantes, nunca los números.** `TIPO_COMPROBANTE.FACTURA_C`, no `11`. Es la única defensa contra confundir `taxType` de ítem (alícuota de IVA) con `taxType` de cliente (condición frente al IVA): son campos distintos con códigos que se solapan.

2. **La `idempotency` se genera una sola vez por comprobante, fuera de cualquier bucle de reintento.** Es lo único que hace seguro reintentar tras un timeout. Si la regenerás en el reintento, podés duplicar el comprobante.

3. **No reintentes errores permanentes.** `400`, `401`, `402`, `403`, `404`, `409` y `422` no cambian reintentando. Sí reintentá `429`, `500`, `502` y `504`, respetando `Retry-After` si viene.

4. **Un `504` no significa que el comprobante no se emitió.** Reintentá con la misma `idempotency`: si ya existía, la respuesta viene con `idempotencyHit: true`.

5. **Emití secuencialmente por punto de venta y tipo de comprobante.** ARCA exige numeración correlativa. Paralelizar sobre la misma combinación no acelera nada y produce `429 VOUCHER_LOCK_TIMEOUT`.

6. **No guardes el PDF.** Se genera en segundo plano y se pide a demanda con el `id`. Guardá `id`, `cae`, `voucherNumber`, `posNumber` y `voucherType`.

7. **Mandá `customer.stateId`** (provincia) siempre que se conozca: es el único dato estructurado de ubicación y no se puede reconstruir después. `null` es válido y significa "no informada" — es preferible a inventar `0`, que es CABA.

8. **Chequeá `data.ok`, no el status HTTP.** Todas las respuestas traen `ok`; los errores de negocio traen además `code`.

9. **No hardcodees importes de umbrales de ARCA** (por ejemplo, a partir de cuánto hay que identificar al comprador). Cambian por resolución. Manejá el rechazo `10015` en su lugar.

10. **La API key nunca va en el código ni en el navegador.** Va en `NANOFACTURA_API_KEY`, y la API se llama desde el servidor.

## Bricks

Si el usuario quiere que sus clientes configuren la facturación (datos fiscales, certificado y punto de
venta) o vean sus comprobantes desde su sistema, eso es NanoFactura Bricks: leé
`https://nanofactura.com/devs/bricks/llms-full.txt` y `nanofactura-bricks/README.md`.

**Antes de escribir código, preguntale cuál es su caso**, porque cambian el elemento, el token y lo que se
guarda:

| Caso | Elemento | Token |
| :--- | :--- | :--- |
| Cada empresa tiene su cuenta en NanoFactura | `<nanofactura-invoicing-settings>` | `company` = esa empresa, firmado con **su** API key. Guardá por empresa su id y su API key, ésta como secreto. |
| Factura por sus clientes con NanoFactura para plataformas | `<nanofactura-company-onboarding>` | `company` = **su** empresa, `child` = el id del cliente (`idEmpresaAdministrada` en `crearTokenBrick`), firmado con su API key. |

Después del alta, la empresa de un cliente se mantiene (renovar el certificado, sumar un punto de venta)
con `<nanofactura-invoicing-settings>` y un token cuyo `company` es el id del cliente, firmado con la API
key de la plataforma.

Y si sus usuarios tienen que ver los comprobantes: `<nanofactura-invoices>`, con `invoices:read` para
consultar o `invoices:write` para además enviarlos por email y regenerar el PDF. Sirve en los dos casos.

- **El token lo firma el servidor** con `crearTokenBrick` (`crear_token_brick` en Python), con una API key
  creada con «Usar también para NanoFactura Bricks». La API key nunca va al navegador.
- **Pedí sólo los scopes que la pantalla usa**, con `:read` si sólo los muestra. El brick de alta tiene
  dos modos fijos: `companies:write issuer:write certificates:write points-of-sale:write` para quien
  configura, o `setup:read` para quien sólo mira si está lista. Otra combinación da `INSUFFICIENT_SCOPE`.
- **`fetchToken` es obligatoria** en el elemento: una función que le pide un token nuevo a ese endpoint.
- **El endpoint exige la sesión del sistema** y decide qué empresa y qué scopes le tocan al usuario,
  rechaza si `Sec-Fetch-Site` no es `same-origin` y responde con `Cache-Control: no-store`. El `origin`
  sale de la configuración, nunca del header `Origin` del pedido.
- **Qué usuario opera qué empresa, y con qué scopes, lo sabe el sistema, no la documentación.** Buscá en
  el código qué empresas puede operar cada usuario y con qué rol, y proponé qué scopes firma cada rol; si
  no está claro, preguntale. Con plataformas, si el id de la empresa llega en el pedido, verificá que el
  usuario pueda operarla antes de firmar. En el ejemplo son `SCOPES` y `puedeOperarEmpresa`: la función
  devuelve siempre `true`, y en el sistema del usuario hay que implementarla, no copiarla.
- **Los eventos pasan por el navegador: no se guardan sin confirmar.** Con `nanofactura-ready` y
  `nanofactura-change`, el servidor confirma con la API (`GET /:id-empresa/api-keys/test` y
  `GET /:id-empresa/pos`) y recién ahí guarda si la empresa puede facturar en cada entorno y sus puntos
  de venta. Puede tener varios: cuál va como `posNumber` lo decide el sistema, preguntale cómo.
- **Comprobá cualquier implementación nueva** contra `nanofactura-bricks/vector-de-prueba.json`.

## NanoFactura para plataformas

Si el usuario factura por sus clientes, cada cliente es una **empresa administrada** por la suya, y se
opera con **su misma API key** cambiando el id de empresa en la URL. Leé
`https://nanofactura.com/devs/api/empresas-de-clientes.md` y
`https://nanofactura.com/devs/api/facturar-por-tus-clientes.md`.

1. **El id de cada cliente lo arma el sistema** con `idEmpresaAdministrada(marca, idCliente, intento)` y lo
   guarda. Es único en todo NanoFactura.
2. **La empresa la crea el brick de alta**, no hace falta crearla antes por API. El alta por API
   (`darDeAltaCliente`) es para cuando el sistema ya tiene la CUIT; con ella va `emailContacto`.
3. **`COMPANY_ID_UNAVAILABLE`** (del brick, en `nanofactura-error`, o del alta por API): el sistema guarda
   el intento siguiente (`acme-4821` → `acme-4821-2`) y vuelve a montar el brick o a dar el alta. El
   cliente no lo puede corregir desde la pantalla.
4. **Para emitir**, `POST /:id-del-cliente/invoices` con la API key de la plataforma, primero en
   homologación. Lo que se guarda es lo mismo que en la regla 6.

## Entornos

El prefijo de la API key decide contra qué ARCA se opera: `TEST_` es homologación (sin validez fiscal) y `PROD_` es producción. **No hay ningún parámetro de entorno en el pedido.** Pasar a producción es cambiar la variable de entorno.

Cuando generes código de ejemplo o de prueba, asumí `TEST_`.

## Configuración

```bash
NANOFACTURA_API_KEY=TEST_...        # obligatoria
NANOFACTURA_ID_EMPRESA=mi-empresa     # obligatoria, va en la URL
NANOFACTURA_BASE_URL=https://nanofactura.com/api
```

## Lo que esta API no hace

No crea certificados de ARCA, no administra suscripciones ni pagos, no invita usuarios y no crea otras API keys. El certificado y el punto de venta se configuran en la aplicación web o, desde el sistema del usuario, con Bricks; lo demás, sólo en la aplicación web. Si el pedido requiere alguna de esas cosas, indicale que vaya a
`https://nanofactura.com/devs/api/certificado-arca` o a `https://nanofactura.com/devs/bricks`.
