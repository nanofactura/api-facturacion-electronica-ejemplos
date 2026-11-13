import { createHmac } from 'node:crypto'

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
 * @param {string} opciones.idEmpresa  La empresa que va a configurar el brick.
 * @param {string[]} opciones.scope    Qué secciones y con qué nivel: `['issuer:write', 'certificates:read']`.
 * @param {string} opciones.origin     El origen exacto de tu página: `https://app.tusistema.com`.
 * @param {string} opciones.actor      Tu referencia al usuario que opera. Queda en la bitácora.
 * @param {number} [opciones.duracion] Segundos, hasta 900. Por defecto 600.
 * @param {number} [opciones.ahora]    Segundos desde 1970. Sólo para probar contra el vector de prueba.
 */
export function crearTokenBrick({ apiKey, idEmpresa, scope, origin, actor, duracion = 600, ahora = Math.floor(Date.now() / 1000) }) {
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
	const payload = { company: idEmpresa, scope, iat: ahora, exp: ahora + duracion, origin, actor }
	const entrada = `${base64url(JSON.stringify(header))}.${base64url(JSON.stringify(payload))}`
	return `${entrada}.${createHmac('sha256', apiKey).update(entrada).digest('base64url')}`
}
