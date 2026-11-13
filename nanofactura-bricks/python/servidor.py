"""La página de tu sistema con el brick, y el endpoint que firma el token. Python 3.9+, sólo biblioteca
estándar.

    python nanofactura-bricks/python/servidor.py      (desde la raíz del repositorio)

y abrí http://localhost:3000.
"""

from __future__ import annotations

import importlib.util
import json
import os
import secrets
from http.cookies import SimpleCookie
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit

RAIZ = Path(__file__).resolve().parents[2]
WEB = Path(__file__).resolve().parents[1] / "web"


def _cargar_env(ruta: Path) -> None:
    """El .env de la raíz del repositorio. Mínimo: sin comillas ni valores multilínea."""
    if not ruta.exists():
        return
    for linea in ruta.read_text(encoding="utf-8").splitlines():
        linea = linea.strip()
        if not linea or linea.startswith("#") or "=" not in linea:
            continue
        clave, valor = linea.split("=", 1)
        os.environ.setdefault(clave.strip(), valor.strip())


def _cargar_bricks():
    """crear_token_brick, del paquete del repositorio, sin importar el cliente (que usa requests)."""
    spec = importlib.util.spec_from_file_location("bricks", RAIZ / "python" / "nanofactura" / "bricks.py")
    modulo = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(modulo)
    return modulo.crear_token_brick


_cargar_env(RAIZ / ".env")
crear_token_brick = _cargar_bricks()

API_KEY = os.environ.get("NANOFACTURA_API_KEY", "")
ID_EMPRESA = os.environ.get("NANOFACTURA_ID_EMPRESA", "")
SDK_URL = os.environ.get("NANOFACTURA_BRICKS_URL") or "https://nanofactura.com/bricks/sdk.js"
# El origen de tu página. Se firma con éste, nunca con el header Origin del pedido.
ORIGEN = os.environ.get("NANOFACTURA_ORIGEN_WEB") or "http://localhost:3000"

# Pedí sólo lo que la pantalla usa. Con `:read`, la sección se ve sin poder cambiarla.
SCOPE = ["issuer:write", "certificates:write", "points-of-sale:write"]

_sdk = urlsplit(SDK_URL)
SDK_ORIGEN = f"{_sdk.scheme}://{_sdk.netloc}"
CSP = (
    f"default-src 'self'; script-src 'self' {SDK_ORIGEN}; frame-src {SDK_ORIGEN}; style-src 'self'; "
    "connect-src 'self'; object-src 'none'; base-uri 'none'"
)

ARCHIVOS = {"/app.js": ("app.js", "text/javascript; charset=utf-8"), "/estilos.css": ("estilos.css", "text/css; charset=utf-8")}

# La sesión de tu sistema, simulada: entrar a la página es iniciar sesión como un usuario de ejemplo.
sesiones: dict[str, dict] = {}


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

    def do_GET(self) -> None:  # noqa: N802
        ruta = urlsplit(self.path).path
        if ruta == "/":
            identificador = secrets.token_hex(16)
            sesiones[identificador] = {"usuario": "usuario-1"}
            html = (WEB / "index.html").read_text(encoding="utf-8").replace("{{SDK_URL}}", SDK_URL).encode()
            self.send_response(200)
            self.send_header("Content-Type", "text/html; charset=utf-8")
            self.send_header("Content-Security-Policy", CSP)
            self.send_header("Set-Cookie", f"sesion={identificador}; HttpOnly; SameSite=Lax; Path=/")
            self.send_header("Content-Length", str(len(html)))
            self.end_headers()
            self.wfile.write(html)
            return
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
        if urlsplit(self.path).path != "/token-brick":
            return self._responder(404, {"error": "No encontrado"})
        # Sólo desde tu propia página: un sitio ajeno no consigue tokens con la cookie de tu usuario.
        if self.headers.get("Sec-Fetch-Site") != "same-origin":
            return self._responder(403, {"error": "Origen no permitido"})
        sesion = self._sesion()
        if not sesion:
            return self._responder(401, {"error": "Sin sesión"})
        # Acá va tu pregunta: ¿este usuario puede operar esta empresa?
        token = crear_token_brick(API_KEY, ID_EMPRESA, SCOPE, ORIGEN, sesion["usuario"])
        # El token no se loguea nunca.
        self._responder(200, {"token": token})

    def log_message(self, formato: str, *args) -> None:
        # Sin el log de cada pedido: es ruido, y en un endpoint de tokens no se loguea de más.
        pass


if __name__ == "__main__":
    if not API_KEY or not ID_EMPRESA:
        raise SystemExit("Faltan NANOFACTURA_API_KEY y NANOFACTURA_ID_EMPRESA. Copiá .env.example a .env y completalo.")
    origen = urlsplit(ORIGEN)
    print(f"Abrí {ORIGEN}")
    ThreadingHTTPServer((origen.hostname, origen.port or 80), Manejador).serve_forever()
