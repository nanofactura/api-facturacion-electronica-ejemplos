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
import unicodedata

# Las reglas del id de una empresa: de 4 a 20 letras minúsculas, números o guiones.
_ID_EMPRESA = re.compile(r"[a-z0-9-]{4,20}")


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
    id_empresa_administrada: str | None = None,
) -> str:
    """Firma el token.

    :param api_key: una API key apta para Bricks.
    :param id_empresa: la empresa del brick. Con NanoFactura para plataformas, la de un cliente también,
        firmada con tu API key: ``acme-4821``.
    :param scope: qué secciones y con qué nivel: ``["issuer:write", "certificates:read"]``.
    :param origin: el origen exacto de tu página: ``https://app.tusistema.com``.
    :param actor: tu referencia al usuario que opera. Queda en la bitácora.
    :param duracion: segundos, hasta 900.
    :param ahora: segundos desde 1970. Sólo para probar contra el vector de prueba.
    :param id_empresa_administrada: sólo para el brick de alta: el id de la empresa administrada.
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
    if id_empresa_administrada is not None and (id_empresa_administrada == id_empresa or not _ID_EMPRESA.fullmatch(id_empresa_administrada)):
        raise ValueError("id_empresa_administrada tiene de 4 a 20 letras minúsculas, números o guiones, y no es tu empresa.")

    ahora = int(time.time()) if ahora is None else ahora
    header = {"alg": "HS256", "typ": "JWT"}
    payload = {
        "company": id_empresa,
        **({"child": id_empresa_administrada} if id_empresa_administrada else {}),
        "scope": list(scope),
        "iat": ahora,
        "exp": ahora + duracion,
        "origin": origin,
        "actor": actor,
    }
    entrada = f"{_base64url(_json(header))}.{_base64url(_json(payload))}"
    firma = hmac.new(api_key.encode(), entrada.encode(), hashlib.sha256).digest()
    return f"{entrada}.{_base64url(firma)}"


def id_empresa_administrada(marca: str, id_cliente: str | int, intento: int = 1) -> str:
    """El id recomendado para la empresa de un cliente: tu marca y tu número de cliente, con un sufijo
    desde el segundo intento. ``id_empresa_administrada("Acme", 4821)`` es ``acme-4821``; con ``intento`` 2,
    ``acme-4821-2``.

    Pasa a minúsculas, saca acentos y lo que no vale, y recorta la marca para que entre en 20 caracteres.
    El id es único en todo NanoFactura: si el alta responde ``COMPANY_ID_UNAVAILABLE``, probá el intento
    siguiente, y guardá el que quedó.

    https://nanofactura.com/devs/api/empresas-de-clientes#el-id-de-cada-cliente
    """

    def limpiar(texto: str) -> str:
        sin_acentos = unicodedata.normalize("NFD", str(texto)).encode("ascii", "ignore").decode()
        return re.sub(r"[^a-z0-9]+", "-", sin_acentos.lower()).strip("-")

    if intento < 1:
        raise ValueError("El intento arranca en 1.")
    cliente = limpiar(id_cliente)
    if not cliente:
        raise ValueError("Falta el id del cliente.")
    sufijo = f"-{intento}" if intento > 1 else ""
    lugar_para_la_marca = 20 - len(cliente) - len(sufijo) - 1
    if lugar_para_la_marca < 1:
        raise ValueError("El id del cliente no entra en 20 caracteres: usá un número correlativo.")
    marca_corta = limpiar(marca)[:lugar_para_la_marca].rstrip("-")
    if not marca_corta:
        raise ValueError("Falta la marca.")
    id_administrada = f"{marca_corta}-{cliente}{sufijo}"
    if not _ID_EMPRESA.fullmatch(id_administrada):
        raise ValueError(f"{id_administrada} no es un id válido: tiene de 4 a 20 letras minúsculas, números o guiones.")
    return id_administrada
