# NanoFactura Bricks

Tu página con `<nanofactura-invoicing-settings>`: tus clientes configuran su facturación (datos fiscales, certificado de ARCA y punto de venta) sin salir de tu sistema. Y el endpoint de tu servidor que firma el token, en Node, PHP y Python.

En otro lenguaje es lo mismo: el endpoint firma un JWT `HS256` con la librería de JWT que uses.

Documentación: **https://nanofactura.com/devs/bricks**

```
web/                   la página: sdk.js, el elemento y fetchToken (los tres servidores la comparten)
node/servidor.mjs      Node 20.6+, sin dependencias
php/index.php          PHP 8.1+, con php -S
python/servidor.py     Python 3.9+, sólo biblioteca estándar
vector-de-prueba.json  datos fijos y el token exacto que tiene que dar crearTokenBrick con ellos
```

## Levantarlo

1. Creá una API key `TEST_` con **«Usar también para NanoFactura Bricks»** marcada, en la app, en
   **[Administrar → API Keys](https://asistentefacturaelectronica.com/app/administrar?seccion=api-keys)**. Una API key sin esa casilla no firma tokens.
2. En el `.env` de la raíz del repositorio, `NANOFACTURA_API_KEY` y `NANOFACTURA_ID_EMPRESA`.
3. Desde la raíz del repositorio, uno de los tres:

```bash
node --env-file=.env nanofactura-bricks/node/servidor.mjs
php -S localhost:3000 nanofactura-bricks/php/index.php
python nanofactura-bricks/python/servidor.py
```

4. Abrí **http://localhost:3000**.

Arriba del brick tiene que decir «Modo prueba»: con una API key `TEST_` opera la homologación de ARCA. Abajo
aparecen los eventos que recibe la página.

Opcional, en el mismo `.env`:

| Variable | Por defecto | |
| :--- | :--- | :--- |
| `NANOFACTURA_BRICKS_URL` | `https://nanofactura.com/bricks/sdk.js` | De dónde sale `sdk.js`. |
| `NANOFACTURA_ORIGEN_WEB` | `http://localhost:3000` | El origen de la página: el servidor escucha ahí y lo firma en el token. |

## Qué mirar

- **`web/app.js`**: `fetchToken`, que le pide el token a tu servidor, y los eventos. Con
  `setup.ready` en `true`, la empresa puede facturar por la API en ese entorno.
- **`POST /token-brick`** en el servidor de tu lenguaje: exige la sesión, firma y responde.
- **`crearTokenBrick`**, en el cliente de cada lenguaje: `javascript/src/bricks.js`,
  `php/src/Client.php` y `python/nanofactura/bricks.py`.

Con una librería de JWT es una línea. En Node, con `jsonwebtoken`:

```js
jwt.sign({ company, scope, origin, actor }, process.env.NANOFACTURA_API_KEY, { algorithm: 'HS256', expiresIn: '10m' })
```

## Seguridad

Lo que el ejemplo hace, y tu sistema también tiene que hacer:

- [ ] **La API key, sólo en el servidor**, leída del entorno. El navegador recibe tokens cortos.
- [ ] **`/token-brick` exige la sesión de tu sistema.** Acá es una cookie simulada (`HttpOnly;
      SameSite=Lax`): entrar a la página es iniciar sesión. En tu sistema va además la pregunta «¿este
      usuario puede operar esta empresa?».
- [ ] **Rechaza los pedidos de otros sitios**: si `Sec-Fetch-Site` no es `same-origin`, `403`.
- [ ] **Responde con `Cache-Control: no-store`** y no loguea el token.
- [ ] **Pide sólo las secciones que la pantalla usa**, con `:read` si sólo las muestra.
- [ ] **Firma con el `origin` de su configuración**, nunca con el header `Origin` del pedido.
- [ ] **Pasa un `actor` opaco**: el id del usuario, no su email. Queda en la bitácora de cada cambio.
- [ ] **La página sale con una CSP estricta**, que muestra que el brick no necesita más:
      `default-src 'self'; script-src 'self' https://nanofactura.com; frame-src https://nanofactura.com; object-src 'none'; base-uri 'none'`.

## Vector de prueba

Un token mal firmado no da error en tu servidor: el brick lo rechaza después, sin decir qué estaba mal.
El vector sirve para probar tu función antes, sin NanoFactura y sin una API key de verdad.
`vector-de-prueba.json` tiene una API key ficticia, los claims con un `iat` fijo y el token que tienen
que dar. Si `crearTokenBrick` devuelve exactamente ese token, firma bien.

Estos scripts lo comprueban con la función de cada lenguaje:

```bash
node nanofactura-bricks/node/verificar-vector.mjs
php nanofactura-bricks/php/verificar-vector.php
python nanofactura-bricks/python/verificar_vector.py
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

Con NanoFactura para plataformas, `<nanofactura-company-onboarding>` da de alta la empresa de un cliente y lo guía
hasta dejarla lista. El token se firma igual, con el id del cliente en `child` (`idEmpresaAdministrada` en
`crearTokenBrick`) y los scopes de uno de sus dos modos. Si el id no se puede usar, el brick emite
`COMPANY_ID_UNAVAILABLE`: guardá el intento siguiente de `idEmpresaAdministrada()` y montalo otra vez. Ver
[Alta de empresas](https://nanofactura.com/devs/bricks/alta-de-empresas).
