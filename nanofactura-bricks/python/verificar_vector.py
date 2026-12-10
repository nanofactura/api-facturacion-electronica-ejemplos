"""Comprueba crear_token_brick contra el vector de prueba, sin NanoFactura.

    python python/verificar_vector.py      (en nanofactura-bricks/)
"""

import importlib.util
import json
import sys
from pathlib import Path

# En Windows la consola usa una code page heredada (cp1252) y los acentos salen ilegibles. La
# salida es texto para leer, así que se fuerza UTF-8.
for _flujo in (sys.stdout, sys.stderr):
    if hasattr(_flujo, "reconfigure"):
        _flujo.reconfigure(encoding="utf-8")

RAIZ = Path(__file__).resolve().parents[2]

# El módulo del token, sin importar el cliente (que usa requests).
spec = importlib.util.spec_from_file_location("bricks", RAIZ / "python" / "nanofactura" / "bricks.py")
bricks = importlib.util.module_from_spec(spec)
spec.loader.exec_module(bricks)

vector = json.loads((RAIZ / "nanofactura-bricks" / "vector-de-prueba.json").read_text(encoding="utf-8"))
token = bricks.crear_token_brick(
    vector["apiKey"],
    vector["idEmpresa"],
    vector["scope"],
    vector["origin"],
    vector["actor"],
    duracion=vector["duracion"],
    ahora=vector["iat"],
)

if token != vector["token"]:
    sys.exit(f"❌ El token no coincide.\n   esperado: {vector['token']}\n   obtenido: {token}")
print("✅ crear_token_brick coincide con el vector de prueba.")
