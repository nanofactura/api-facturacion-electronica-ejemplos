import { createHmac } from 'node:crypto'

// Las reglas del id de una empresa: de 4 a 20 letras minúsculas, números o guiones.
const ID_EMPRESA = /^[a-z0-9-]{4,20}$/

/**
 * Firma el token de NanoFactura Bricks: un JWT HS256 con la API key como secreto. No llama a
 * NanoFactura y no tiene dependencias.
 *
 * Va en tu servidor, en el endpoint que le da el token a `fetchToken`. La API key nunca llega al
 * navegador: el navegador recibe tokens cortos.
 *
 * @see https://nanofactura.com/devs/bricks/token
 *
 * @param {object} opciones
 * @param {string} opciones.apiKey     Una API key apta para Bricks.
 * @param {string} opciones.idEmpresa  La empresa del brick. Con NanoFactura para plataformas, la de un cliente
 *                                     también, firmada con tu API key: `acme-4821`.
 * @param {string[]} opciones.scope    Qué secciones y con qué nivel: `['issuer:write', 'certificates:read']`.
 * @param {string} opciones.origin     El origen exacto de tu página: `https://app.tusistema.com`.
 * @param {string} opciones.actor      Tu referencia al usuario que opera. Queda en la bitácora.
 * @param {number} [opciones.duracion] Segundos, hasta 900. Por defecto 600.
 * @param {string} [opciones.idEmpresaAdministrada] Sólo para el brick de alta: el id de la empresa administrada.
 * @param {number} [opciones.ahora]    Segundos desde 1970. Sólo para probar contra el vector de prueba.
 */
export function crearTokenBrick({
	apiKey,
	idEmpresa,
	scope,
	origin,
	actor,
	duracion = 600,
	idEmpresaAdministrada,
	ahora = Math.floor(Date.now() / 1000),
}) {
	if (!apiKey) throw new Error('Falta la API key.')
	if (!idEmpresa) throw new Error('Falta el id de la empresa.')
	if (!Array.isArray(scope) || scope.length === 0 || scope.length > 8 || new Set(scope).size !== scope.length) {
		throw new Error('scope tiene que tener entre 1 y 8 scopes, sin repetir.')
	}
	if (!/^https?:\/\/[^/]+$/.test(origin ?? '')) {
		throw new Error('origin es el origen exacto de la página, sin ruta ni barra final: https://app.tusistema.com')
	}
	if (!actor) throw new Error('Falta actor: tu referencia al usuario que opera.')
	if (!Number.isInteger(duracion) || duracion < 1 || duracion > 900) {
		throw new Error('La duración va de 1 a 900 segundos.')
	}

	const base64url = (texto) => Buffer.from(texto).toString('base64url')
	const header = { alg: 'HS256', typ: 'JWT' }
	if (idEmpresaAdministrada !== undefined && (idEmpresaAdministrada === idEmpresa || !ID_EMPRESA.test(idEmpresaAdministrada))) {
		throw new Error('idEmpresaAdministrada tiene de 4 a 20 letras minúsculas, números o guiones, y no es tu empresa.')
	}
	const payload = {
		company: idEmpresa,
		...(idEmpresaAdministrada ? { child: idEmpresaAdministrada } : {}),
		scope,
		iat: ahora,
		exp: ahora + duracion,
		origin,
		actor,
	}
	const entrada = `${base64url(JSON.stringify(header))}.${base64url(JSON.stringify(payload))}`
	return `${entrada}.${createHmac('sha256', apiKey).update(entrada).digest('base64url')}`
}

/**
 * El id recomendado para la empresa de un cliente: tu marca y tu número de cliente, con un sufijo desde el
 * segundo intento. `idEmpresaAdministrada('Acme', 4821)` es `acme-4821`; con `intento` 2, `acme-4821-2`.
 *
 * Pasa a minúsculas, saca acentos y lo que no vale, y recorta la marca para que entre en 20 caracteres.
 * El id es único en todo NanoFactura: si el alta responde `COMPANY_ID_UNAVAILABLE`, probá el intento
 * siguiente, y guardá el que quedó.
 *
 * @see https://nanofactura.com/devs/api/empresas-de-clientes#el-id-de-cada-cliente
 *
 * @param {string} marca             Tu marca, corta: `acme`.
 * @param {string|number} idCliente  Tu número de cliente. Si no entra, como un UUID, usá un correlativo.
 * @param {number} [intento]         Desde 1.
 */
export function idEmpresaAdministrada(marca, idCliente, intento = 1) {
	const limpiar = (texto) =>
		String(texto ?? '')
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '')
			.toLowerCase()
			.replace(/[^a-z0-9]+/g, '-')
			.replace(/^-+|-+$/g, '')
	if (!Number.isInteger(intento) || intento < 1) throw new Error('El intento arranca en 1.')
	const cliente = limpiar(idCliente)
	if (!cliente) throw new Error('Falta el id del cliente.')
	const sufijo = intento > 1 ? `-${intento}` : ''
	const lugarParaLaMarca = 20 - cliente.length - sufijo.length - 1
	if (lugarParaLaMarca < 1) throw new Error('El id del cliente no entra en 20 caracteres: usá un número correlativo.')
	const marcaCorta = limpiar(marca).slice(0, lugarParaLaMarca).replace(/-+$/, '')
	if (!marcaCorta) throw new Error('Falta la marca.')
	const id = `${marcaCorta}-${cliente}${sufijo}`
	if (!ID_EMPRESA.test(id)) throw new Error(`${id} no es un id válido: tiene de 4 a 20 letras minúsculas, números o guiones.`)
	return id
}
