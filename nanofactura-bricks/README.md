# NanoFactura Bricks

Tu página con `<nanofactura-invoicing-settings>`: tus clientes configuran su facturación (datos fiscales, certificado de ARCA y punto de venta) sin salir de tu sistema. La de `<nanofactura-company-onboarding>`, si facturás por tus clientes: les da de alta la empresa. La de `<nanofactura-invoices>`, con los comprobantes de tu empresa o de un cliente. Y los endpoints de tu servidor que firman los tokens, en Node, PHP y Python.

En otro lenguaje es lo mismo: el endpoint firma un JWT `HS256` con la librería de JWT que uses.

Documentación: **https://nanofactura.com/devs/bricks**

```
web/                   las páginas: sdk.js, el elemento y fetchToken (los tres servidores las comparten)
node/servidor.mjs      Node 20.12+, sin dependencias: npm start
php/index.php          PHP 8.1+, con php -S
python/servidor.py     Python 3.9+, sólo biblioteca estándar
vector-de-prueba.json  datos fijos y el token exacto que tiene que dar crearTokenBrick con ellos
```

## Levantarlo

Desde la raíz del repositorio, entrá a esta carpeta y corré uno de los tres:

```bash
cd nanofactura-bricks
npm start                              # Node 20.12+
php -S localhost:3000 php/index.php    # PHP 8.1+
python python/servidor.py              # Python 3.9+
```

y abrí **http://localhost:3000**. La barra de arriba lleva a cada página:

| | Dirección | Brick | |
| :--- | :--- | :--- | :--- |
| **Configuración** | `/` | `<nanofactura-invoicing-settings>` | La empresa de tu API key configura su facturación. |
| **Alta de clientes** | `/clientes/1001` | `<nanofactura-company-onboarding>` | Cada cliente de tu sistema da de alta su propia empresa. Requiere NanoFactura para plataformas: ver [alta de empresas de clientes](#alta-de-empresas-de-clientes). |
| **Comprobantes** | `/comprobantes` y `/clientes/1001/comprobantes` | `<nanofactura-invoices>` | Los de tu empresa o los de un cliente: ver [comprobantes](#comprobantes). |

Si falta configurar algo, la página dice qué y cómo seguir:

1. Creá una API key `TEST_` con **«Usar también para NanoFactura Bricks»** marcada, en la app, en
   **[Administrar → API Keys](https://asistentefacturaelectronica.com/app/administrar?seccion=api-keys)**. Una API key sin esa casilla no firma tokens.
2. En el `.env` de la raíz del repositorio, `NANOFACTURA_API_KEY` y `NANOFACTURA_ID_EMPRESA`.
3. Reiniciá el servidor.

Si el brick no aparece, la página explica por qué: un token rechazado, sdk.js que no cargó o una empresa sin
NanoFactura para plataformas en el alta.

La barra dice contra qué ARCA opera la API key: con `TEST_`, homologación, y el brick dice además «Modo
prueba»; con `PROD_`, producción, y lo que se configure o emita es real. Abajo aparecen los eventos que recibe
la página.

Opcional, en el mismo `.env`:

| Variable | Por defecto | |
| :--- | :--- | :--- |
| `NANOFACTURA_BRICKS_URL` | `https://nanofactura.com/bricks/sdk.js` | De dónde sale `sdk.js`. |
| `NANOFACTURA_ORIGEN_WEB` | `http://localhost:3000` | El origen de la página: el servidor escucha ahí y lo firma en el token. |

## Qué mirar

- **`web/app.js`**: `fetchToken`, que le pide el token a tu servidor, y los eventos. Con
  `setup.ready` en `true`, la empresa puede facturar por la API en ese entorno. Los eventos pasan por el
  navegador: para guardar lo que dicen, tu servidor lo confirma con la API.
- **`POST /token-brick`** en el servidor de tu lenguaje: exige la sesión, pregunta si el usuario puede operar
  esa empresa, firma y responde. El del alta es `POST /clientes/:numero/token-brick`, y los de comprobantes,
  `POST /comprobantes/token-brick` y `POST /clientes/:numero/comprobantes/token-brick`.
- **`SCOPES`** y **`puedeOperarEmpresa`**, arriba de cada servidor: qué firma cada rol en cada brick, y la
  pregunta que tu sistema responde con sus datos. En la barra de la página, «Usuario: sólo lectura» firma
  los scopes `:read` y muestra cómo se ven los bricks sin escritura.
- **`crearTokenBrick`**, en el cliente de cada lenguaje: `javascript/src/bricks.js`,
  `php/src/Client.php` y `python/nanofactura/bricks.py`.
- **`web/configurar.html`** y **`web/diagnostico.js`** son sólo del ejemplo: dicen qué falta y contra qué ARCA
  opera. Tu sistema no los necesita.

Con una librería de JWT es una línea. En Node, con `jsonwebtoken`:

```js
jwt.sign({ company, scope, origin, actor }, process.env.NANOFACTURA_API_KEY, { algorithm: 'HS256', expiresIn: '10m' })
```

## Seguridad

Lo que el ejemplo hace, y tu sistema también tiene que hacer:

- [ ] **La API key, sólo en el servidor**, leída del entorno. El navegador recibe tokens cortos.
- [ ] **`/token-brick` exige la sesión de tu sistema.** Acá es una cookie simulada (`HttpOnly;
      SameSite=Lax`): entrar a la página es iniciar sesión.
- [ ] **Pregunta si el usuario puede operar esa empresa** (`puedeOperarEmpresa`), y si no, `403`. Acá
      siempre puede; en tu sistema lo responden tus datos. Con NanoFactura para plataformas tu API key firma
      para todas tus empresas: sin esta pregunta, cambiar el número en la dirección abre la de otro cliente.
- [ ] **Rechaza los pedidos de otros sitios**: si `Sec-Fetch-Site` no es `same-origin`, `403`.
- [ ] **Responde con `Cache-Control: no-store`** y no loguea el token.
- [ ] **Pide sólo las secciones que la pantalla usa**, con `:read` si sólo las muestra: acá, según el rol
      del usuario (`SCOPES`).
- [ ] **Firma con el `origin` de su configuración**, nunca con el header `Origin` del pedido.
- [ ] **Pasa un `actor` opaco**: el id del usuario, no su email. Queda en la bitácora de cada cambio.
- [ ] **La página sale con una CSP estricta**, que muestra que el brick no necesita más:
      `default-src 'self'; script-src 'self' https://nanofactura.com; frame-src https://nanofactura.com; object-src 'none'; base-uri 'none'`.

## Vector de prueba

Un token mal firmado no da error en tu servidor: el brick lo rechaza después, sin decir qué estaba mal.
El vector sirve para probar tu función antes, sin NanoFactura y sin una API key de verdad.
`vector-de-prueba.json` tiene una API key ficticia, los claims con un `iat` fijo y el token que tienen
que dar. Si `crearTokenBrick` devuelve exactamente ese token, firma bien.

Estos scripts lo comprueban con la función de cada lenguaje, en `nanofactura-bricks/`:

```bash
npm run vector
php php/verificar-vector.php
python python/verificar_vector.py
```

## Sin token

Con el atributo `demo`, el brick muestra una empresa de muestra y no le habla a la API. Sirve para ver
cómo queda en tu página antes de tener el endpoint:

```html
<script src="https://nanofactura.com/bricks/sdk.js" async></script>
<nanofactura-invoicing-settings demo></nanofactura-invoicing-settings>
```

Lo que cargues en la demo queda en tu navegador hasta que la reinicies. Con scopes como valor, se ve como
con un token que los tuviera: `demo="issuer:write certificates:read"`. Para probar colores, secciones y
permisos y copiar el código, está la [demo en vivo](https://nanofactura.com/devs/bricks/demo).

## Alta de empresas de clientes

Con NanoFactura para plataformas, **http://localhost:3000/clientes/1001** es la página del cliente 1001 de tu
sistema, con `<nanofactura-company-onboarding>`: da de alta su empresa y lo guía hasta dejarla lista para
facturar. Usa la misma API key y el mismo `.env`, y no hace falta crear nada antes.

**Para probar otro cliente**, cambiá el número en «Cliente n.º», arriba del brick, o en la dirección:
`/clientes/1002` es otro cliente de tu sistema y otra empresa, `mi-empresa-1002`. La empresa se crea recién
cuando el cliente confirma su CUIT en el brick.

- **El id de la empresa del cliente lo arma tu servidor** con `idEmpresaAdministrada`: tu marca y el número
  del cliente. Acá la marca es el id de tu empresa, así que el del cliente 1001 es `mi-empresa-1001`.
- **El token lleva ese id en `child`** (`idEmpresaAdministrada` en `crearTokenBrick`) y los scopes del rol:
  los de quien configura o, con «sólo lectura», `['setup:read']`, que muestra si está lista.
- **Si el id es de otra empresa**, el brick emite `COMPANY_ID_UNAVAILABLE`: `web/alta.js` le pide a tu
  servidor el siguiente (`POST /clientes/1001/siguiente-id`, que da `mi-empresa-1001-2`) y monta un brick
  nuevo. El ejemplo lo guarda en memoria; tu sistema lo guarda con el cliente.

Ver [Alta de empresas](https://nanofactura.com/devs/bricks/alta-de-empresas).

## Comprobantes

**http://localhost:3000/comprobantes** muestra `<nanofactura-invoices>` con los comprobantes de tu empresa, y
**http://localhost:3000/clientes/1001/comprobantes**, con NanoFactura para plataformas, los del cliente 1001.
Arriba del brick se elige de cuál; desde el alta, «Sus comprobantes» lleva a los del cliente.

- **La empresa va en `company`.** Para la tuya, su id; para la de un cliente, el de su empresa
  (`mi-empresa-1001`), firmado con tu misma API key. Sin `child`: es sólo para el brick de alta.
- **El administrador firma `invoices:write`**: ver, bajar el PDF, exportar, reenviar por email y regenerar el
  PDF. Con «sólo lectura», `invoices:read`, y el envío y la regeneración se ven deshabilitados.
- **Lo que hace un cliente consume créditos de tu empresa**, como por API: bajar el PDF, enviarlo y
  regenerarlo. Sin créditos, el brick emite `INSUFFICIENT_CREDITS`.
- **Si el cliente todavía no tiene empresa**, el token se rechaza con `TOKEN_INVALID`: primero va el alta.

Ver [Comprobantes](https://nanofactura.com/devs/bricks/comprobantes).
