"""Las páginas de tu sistema con los bricks, y los endpoints que firman sus tokens. Python 3.9+, sólo
biblioteca estándar.

    python python/servidor.py      (en nanofactura-bricks/)

y abrí http://localhost:3000: la configuración de tu empresa. En /clientes/1001, el alta de un cliente
(NanoFactura para plataformas). En /comprobantes, los comprobantes de tu empresa, y en
/clientes/1001/comprobantes, los de un cliente.
"""

from __future__ import annotations

import importlib.util
import json
import os
import re
import secrets
from html import escape
from http.cookies import SimpleCookie
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit

RAIZ = Path(__file__).resolve().parents[2]
WEB = Path(__file__).resolve().parents[1] / "web"


def _cargar_env(ruta: Path) -> None:
    r"""Lee el .env como Node (``--env-file``): ``export`` opcional, ``#`` empieza un comentario fuera de las
    comillas, entre comillas dobles ``\n`` es un salto de línea, la última definición gana y lo que ya está en el
    entorno no se pisa."""
    if not ruta.exists():
        return
    patron = r"""^[ \t]*(?:export[ \t]+)?([\w.-]+)[ \t]*=[ \t]*("[^"]*"|'[^']*'|`[^`]*`|[^#\r\n]*)"""
    valores = {}
    for clave, valor in re.findall(patron, ruta.read_text(encoding="utf-8"), re.M):
        valor = valor.strip()
        if len(valor) > 1 and valor[0] in "\"'`" and valor[-1] == valor[0]:
            valor = valor[1:-1].replace("\\n", "\n") if valor[0] == '"' else valor[1:-1]
        valores[clave] = valor
    for clave, valor in valores.items():
        os.environ.setdefault(clave, valor)


def _cargar_bricks():
    """bricks.py, del paquete del repositorio, sin importar el cliente (que usa requests)."""
    spec = importlib.util.spec_from_file_location("bricks", RAIZ / "python" / "nanofactura" / "bricks.py")
    modulo = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(modulo)
    return modulo.crear_token_brick, modulo.id_empresa_administrada


_cargar_env(RAIZ / ".env")
crear_token_brick, id_empresa_administrada = _cargar_bricks()

API_KEY = os.environ.get("NANOFACTURA_API_KEY", "")
ID_EMPRESA = os.environ.get("NANOFACTURA_ID_EMPRESA", "")
SDK_URL = os.environ.get("NANOFACTURA_BRICKS_URL") or "https://nanofactura.com/bricks/sdk.js"
# El origen de tu página. Se firma con éste, nunca con el header Origin del pedido.
ORIGEN = os.environ.get("NANOFACTURA_ORIGEN_WEB") or "http://localhost:3000"

# Pedí sólo lo que la pantalla usa. Con `:read`, la sección se ve sin poder cambiarla.
SCOPE = ["issuer:write", "certificates:write", "points-of-sale:write"]
# El brick de alta tiene dos modos fijos: éste, para quien configura, y ["setup:read"], para quien sólo mira.
SCOPE_ALTA = ["companies:write", "issuer:write", "certificates:write", "points-of-sale:write"]
# Con `invoices:read`, el brick de comprobantes muestra el envío por email y la regeneración del PDF deshabilitados.
SCOPE_COMPROBANTES = ["invoices:write"]



def _problema_de_configuracion() -> str | None:
    """Lo que falta en el .env. Mientras falte algo, las páginas muestran los pasos (web/configurar.html)."""
    faltan = [nombre for nombre in ("NANOFACTURA_API_KEY", "NANOFACTURA_ID_EMPRESA") if not os.environ.get(nombre)]
    if faltan:
        return f"{'Faltan' if len(faltan) > 1 else 'Falta'} {' y '.join(faltan)} en el .env."
    if not re.match(r"(TEST|PROD)_", API_KEY):
        return "NANOFACTURA_API_KEY no es una API key: empieza con TEST_ o PROD_."
    return None


PROBLEMA = _problema_de_configuracion()

_sdk = urlsplit(SDK_URL)
SDK_ORIGEN = f"{_sdk.scheme}://{_sdk.netloc}"
CSP = (
    f"default-src 'self'; script-src 'self' {SDK_ORIGEN}; frame-src {SDK_ORIGEN}; style-src 'self'; "
    "connect-src 'self'; object-src 'none'; base-uri 'none'"
)

ARCHIVOS = {
    "/app.js": ("app.js", "text/javascript; charset=utf-8"),
    "/alta.js": ("alta.js", "text/javascript; charset=utf-8"),
    "/comprobantes.js": ("comprobantes.js", "text/javascript; charset=utf-8"),
    "/diagnostico.js": ("diagnostico.js", "text/javascript; charset=utf-8"),
    "/estilos.css": ("estilos.css", "text/css; charset=utf-8"),
}

# /clientes/1001, la página del cliente, y sus endpoints: /clientes/1001/token-brick y /siguiente-id.
RUTA_CLIENTE = re.compile(r"/clientes/(\d{1,9})(?:/(token-brick|siguiente-id))?")
# /comprobantes, los de tu empresa, y /clientes/1001/comprobantes, los de un cliente; /token-brick al final, su token.
RUTA_COMPROBANTES = re.compile(r"(?:/clientes/(\d{1,9}))?/comprobantes(/token-brick)?")

# La sesión de tu sistema, simulada: entrar a una página es iniciar sesión como un usuario de ejemplo.
sesiones: dict[str, dict] = {}

# El id en NanoFactura de cada cliente de tu sistema: tu marca (acá, el id de tu empresa) y su número, con un
# sufijo desde el segundo intento. Tu sistema lo guarda con el cliente; acá, en memoria.
intentos: dict[str, int] = {}


def id_del_cliente(cliente: str) -> str:
    return id_empresa_administrada(ID_EMPRESA, cliente, intentos.get(cliente, 1))


def empresa_de_comprobantes(cliente: str | None) -> str:
    """La empresa de los comprobantes: la tuya, o la empresa administrada de un cliente."""
    return id_del_cliente(cliente) if cliente else ID_EMPRESA


class Manejador(BaseHTTPRequestHandler):
    def _responder(self, estado: int, cuerpo: dict) -> None:
        datos = json.dumps(cuerpo).encode()
        self.send_response(estado)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(datos)))
        self.end_headers()
        self.wfile.write(datos)

    def _sesion(self) -> dict | None:
        cookie = SimpleCookie(self.headers.get("Cookie", ""))
        return sesiones.get(cookie["sesion"].value) if "sesion" in cookie else None

    def _pagina(self, archivo: str, valores: dict[str, str]) -> None:
        identificador = secrets.token_hex(16)
        sesiones[identificador] = {"usuario": "usuario-1"}
        html = (WEB / archivo).read_text(encoding="utf-8")
        for clave, valor in {"SDK_URL": SDK_URL, **valores}.items():
            html = html.replace("{{" + clave + "}}", escape(valor))
        datos = html.encode()
        self.send_response(200)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.send_header("Content-Security-Policy", CSP)
        self.send_header("Set-Cookie", f"sesion={identificador}; HttpOnly; SameSite=Lax; Path=/")
        self.send_header("Content-Length", str(len(datos)))
        self.end_headers()
        self.wfile.write(datos)

    def do_GET(self) -> None:  # noqa: N802
        ruta = urlsplit(self.path).path
        cliente = RUTA_CLIENTE.fullmatch(ruta)
        comprobantes = RUTA_COMPROBANTES.fullmatch(ruta)
        es_pagina = ruta == "/" or (cliente and not cliente.group(2)) or (comprobantes and not comprobantes.group(2))
        if PROBLEMA and es_pagina:
            return self._pagina("configurar.html", {"PROBLEMA": PROBLEMA})
        if ruta == "/":
            return self._pagina("index.html", {})
        if cliente and not cliente.group(2):
            numero = cliente.group(1)
            return self._pagina("alta.html", {"CLIENTE": numero, "ID_EMPRESA_ADMINISTRADA": id_del_cliente(numero)})
        if comprobantes and not comprobantes.group(2):
            empresa = empresa_de_comprobantes(comprobantes.group(1))
            return self._pagina("comprobantes.html", {"ID_EMPRESA_COMPROBANTES": empresa})
        if ruta in ARCHIVOS:
            archivo, tipo = ARCHIVOS[ruta]
            datos = (WEB / archivo).read_bytes()
            self.send_response(200)
            self.send_header("Content-Type", tipo)
            self.send_header("Content-Length", str(len(datos)))
            self.end_headers()
            self.wfile.write(datos)
            return
        self._responder(404, {"error": "No encontrado"})

    def do_POST(self) -> None:  # noqa: N802
        ruta = urlsplit(self.path).path
        cliente = RUTA_CLIENTE.fullmatch(ruta)
        accion = cliente.group(2) if cliente else None
        comprobantes = RUTA_COMPROBANTES.fullmatch(ruta)
        token_de_comprobantes = bool(comprobantes and comprobantes.group(2))
        if ruta != "/token-brick" and not accion and not token_de_comprobantes:
            return self._responder(404, {"error": "No encontrado"})
        # Sólo desde tu propia página: un sitio ajeno no consigue tokens con la cookie de tu usuario.
        if self.headers.get("Sec-Fetch-Site") != "same-origin":
            return self._responder(403, {"error": "Origen no permitido"})
        sesion = self._sesion()
        if not sesion:
            return self._responder(401, {"error": "Sin sesión"})

        if ruta == "/token-brick":
            # Acá va tu pregunta: ¿este usuario puede operar esta empresa?
            token = crear_token_brick(API_KEY, ID_EMPRESA, SCOPE, ORIGEN, sesion["usuario"])
            # El token no se loguea nunca.
            return self._responder(200, {"token": token})

        if token_de_comprobantes:
            # Acá va tu pregunta: ¿este usuario puede ver los comprobantes de esta empresa? La de un cliente va en
            # `company` y se firma con tu API key, la de la administradora: `child` es sólo para el brick de alta.
            empresa = empresa_de_comprobantes(comprobantes.group(1))
            token = crear_token_brick(API_KEY, empresa, SCOPE_COMPROBANTES, ORIGEN, sesion["usuario"])
            return self._responder(200, {"token": token})

        # Acá va tu pregunta: ¿este usuario puede configurar la facturación de este cliente?
        numero = cliente.group(1)
        if accion == "token-brick":
            token = crear_token_brick(
                API_KEY, ID_EMPRESA, SCOPE_ALTA, ORIGEN, sesion["usuario"], id_empresa_administrada=id_del_cliente(numero)
            )
            return self._responder(200, {"token": token})

        # COMPANY_ID_UNAVAILABLE: el id es de otra empresa. Se guarda el siguiente y el brick nuevo firma con ése.
        intentos[numero] = intentos.get(numero, 1) + 1
        self._responder(200, {"id": id_del_cliente(numero)})

    def log_message(self, formato: str, *args) -> None:
        # Sin el log de cada pedido: es ruido, y en un endpoint de tokens no se loguea de más.
        pass


if __name__ == "__main__":
    origen = urlsplit(ORIGEN)
    print(f"Abrí {ORIGEN}")
    if PROBLEMA:
        print(f"Falta configurar: {PROBLEMA} La página dice cómo seguir.")
    ThreadingHTTPServer((origen.hostname, origen.port or 80), Manejador).serve_forever()
