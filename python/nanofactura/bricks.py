"""El token de NanoFactura Bricks.

Un JWT HS256 firmado con la API key como secreto, sólo con la biblioteca estándar. Va en tu servidor,
en el endpoint que le da el token a ``fetchToken``: la API key nunca llega al navegador.

Documentación: https://nanofactura.com/devs/bricks/token
"""

from __future__ import annotations

import base64
import hashlib
import hmac
import json
import re
import time


def _base64url(datos: bytes) -> str:
    return base64.urlsafe_b64encode(datos).rstrip(b"=").decode()


def _json(valor: dict) -> bytes:
    # Sin espacios y con los acentos tal cual: el mismo JSON que arma cualquier otro lenguaje.
    return json.dumps(valor, separators=(",", ":"), ensure_ascii=False).encode()


def crear_token_brick(
    api_key: str,
    id_empresa: str,
    scope: list[str],
    origin: str,
    actor: str,
    duracion: int = 600,
    ahora: int | None = None,
) -> str:
    """Firma el token.

    :param api_key: una API key apta para Bricks.
    :param id_empresa: la empresa que va a configurar el brick.
    :param scope: qué secciones y con qué nivel: ``["issuer:write", "certificates:read"]``.
    :param origin: el origen exacto de tu página: ``https://app.tusistema.com``.
    :param actor: tu referencia al usuario que opera. Queda en la bitácora.
    :param duracion: segundos, hasta 900.
    :param ahora: segundos desde 1970. Sólo para probar contra el vector de prueba.
    """
    if not api_key or not id_empresa:
        raise ValueError("Faltan la API key o el id de la empresa.")
    if not scope or len(scope) > 8 or len(set(scope)) != len(scope):
        raise ValueError("scope tiene que tener entre 1 y 8 scopes, sin repetir.")
    if not re.fullmatch(r"https?://[^/]+", origin or ""):
        raise ValueError("origin es el origen exacto de la página, sin ruta ni barra final: https://app.tusistema.com")
    if not actor:
        raise ValueError("Falta actor: tu referencia al usuario que opera.")
    if not 1 <= duracion <= 900:
        raise ValueError("La duración va de 1 a 900 segundos.")

    ahora = int(time.time()) if ahora is None else ahora
    header = {"alg": "HS256", "typ": "JWT"}
    payload = {
        "company": id_empresa,
        "scope": list(scope),
        "iat": ahora,
        "exp": ahora + duracion,
        "origin": origin,
        "actor": actor,
    }
    entrada = f"{_base64url(_json(header))}.{_base64url(_json(payload))}"
    firma = hmac.new(api_key.encode(), entrada.encode(), hashlib.sha256).digest()
    return f"{entrada}.{_base64url(firma)}"
