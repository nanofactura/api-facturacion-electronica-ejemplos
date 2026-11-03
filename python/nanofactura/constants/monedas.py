"""Moneda del comprobante. Campo ``currency.id`` · en ARCA, ``MonId``."""

from enum import Enum


class Moneda(str, Enum):
    """Códigos de moneda de ARCA.

    Si no es ``PESOS``, tenés que mandar ``currency.quotation`` con la cotización contra el peso:
    la emisión no la completa sola. La que ARCA toma de referencia la da
    ``consultar_cotizacion()`` (ejemplo 11); muy lejos de ésa, ARCA rechaza el comprobante.

    Los ``price`` de los ítems van EN LA MONEDA DEL COMPROBANTE, no convertidos a pesos.

    Hereda de ``str`` para que ``json.dumps`` la serialice como el código que ARCA espera.

    https://asistentefacturaelectronica.com/ayuda/api/tablas/monedas
    """

    PESOS = "PES"  # por defecto
    DOLAR = "DOL"
    EURO = "060"
    REAL = "012"
    PESO_URUGUAYO = "011"
    LIBRA_ESTERLINA = "021"
    YUAN = "064"

    def __str__(self) -> str:
        return self.value
