// Las páginas de tu sistema con los bricks, y los endpoints que firman sus tokens. Node 20.12+, sin
// dependencias.
//
//     npm start      (en nanofactura-bricks/)
//
// y abrí http://localhost:3000: la configuración de tu empresa. En /clientes/1001, el alta de un cliente
// (NanoFactura para plataformas). En /comprobantes, los comprobantes de tu empresa, y en
// /clientes/1001/comprobantes, los de un cliente.
import { createServer } from 'node:http'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
import { crearTokenBrick, idEmpresaAdministrada } from '../../javascript/src/bricks.js'

const RAIZ = path.join(path.dirname(fileURLToPath(import.meta.url)), '..', '..')
const WEB = path.join(RAIZ, 'nanofactura-bricks', 'web')

// El .env de la raíz del repositorio. Sin él, la página dice qué falta.
try {
	process.loadEnvFile(path.join(RAIZ, '.env'))
} catch (error) {
	if (error.code !== 'ENOENT') throw error
}

const API_KEY = process.env.NANOFACTURA_API_KEY
const ID_EMPRESA = process.env.NANOFACTURA_ID_EMPRESA
const SDK_URL = process.env.NANOFACTURA_BRICKS_URL || 'https://nanofactura.com/bricks/sdk.js'
// El origen de tu página. Se firma con éste, nunca con el header Origin del pedido.
const ORIGEN = process.env.NANOFACTURA_ORIGEN_WEB || 'http://localhost:3000'

// Qué puede hacer cada usuario en cada brick lo decide tu sistema: acá, por su rol. Pedí sólo lo que la pantalla
// usa: con `:read`, la sección se ve sin poder cambiarla.
const SCOPES = {
	administrador: {
		configuracion: ['issuer:write', 'certificates:write', 'points-of-sale:write'],
		// El brick de alta tiene dos modos fijos: configurar la empresa, o sólo ver si está lista.
		alta: ['companies:write', 'issuer:write', 'certificates:write', 'points-of-sale:write'],
		comprobantes: ['invoices:write'],
	},
	lectura: {
		configuracion: ['issuer:read', 'certificates:read', 'points-of-sale:read'],
		alta: ['setup:read'],
		// El envío por email y la regeneración del PDF se ven deshabilitados.
		comprobantes: ['invoices:read'],
	},
}

/**
 * ¿Este usuario puede operar esta empresa, la tuya o la de un cliente? Lo responden los datos de tu sistema: que
 * el cliente sea suyo, o que trabaje en tu equipo. Tu API key firma para todas tus empresas, así que esta pregunta
 * es lo único que impide abrir la de otro cliente cambiando el número en la dirección. Acá siempre puede: el
 * usuario de ejemplo administra la plataforma.
 */
function puedeOperarEmpresa(sesion, idEmpresa) {
	return true
}

// Lo que falta en el .env. Mientras falte algo, las páginas muestran los pasos (web/configurar.html).
function problemaDeConfiguracion() {
	const faltan = ['NANOFACTURA_API_KEY', 'NANOFACTURA_ID_EMPRESA'].filter((nombre) => !process.env[nombre])
	if (faltan.length) return `Falta${faltan.length > 1 ? 'n' : ''} ${faltan.join(' y ')} en el .env.`
	if (!/^(TEST|PROD)_/.test(API_KEY)) return 'NANOFACTURA_API_KEY no es una API key: empieza con TEST_ o PROD_.'
	return null
}
const PROBLEMA = problemaDeConfiguracion()

const SDK_ORIGEN = new URL(SDK_URL).origin
const CSP = [
	"default-src 'self'",
	`script-src 'self' ${SDK_ORIGEN}`,
	`frame-src ${SDK_ORIGEN}`,
	"style-src 'self'",
	"connect-src 'self'",
	"object-src 'none'",
	"base-uri 'none'",
].join('; ')

// La sesión de tu sistema, simulada: entrar a una página inicia sesión como un usuario de ejemplo, si no había una.
const sesiones = new Map()

function idDeSesion(req) {
	const cookie = /(?:^|;\s*)sesion=([a-f0-9]+)/.exec(req.headers.cookie || '')
	return cookie && sesiones.has(cookie[1]) ? cookie[1] : undefined
}

const sesionDe = (req) => sesiones.get(idDeSesion(req))

// El id en NanoFactura de cada cliente de tu sistema: tu marca (acá, el id de tu empresa) y su número, con un
// sufijo desde el segundo intento. Tu sistema lo guarda con el cliente; acá, en memoria.
const intentos = new Map()
const idDelCliente = (cliente) => idEmpresaAdministrada(ID_EMPRESA, cliente, intentos.get(cliente) ?? 1)

const ARCHIVOS = {
	'/app.js': ['app.js', 'text/javascript; charset=utf-8'],
	'/alta.js': ['alta.js', 'text/javascript; charset=utf-8'],
	'/comprobantes.js': ['comprobantes.js', 'text/javascript; charset=utf-8'],
	'/diagnostico.js': ['diagnostico.js', 'text/javascript; charset=utf-8'],
	'/estilos.css': ['estilos.css', 'text/css; charset=utf-8'],
}

const escaparHtml = (texto) =>
	String(texto).replace(/[&<>"']/g, (caracter) => `&#${caracter.charCodeAt(0)};`)

// Entrar a una página inicia la sesión del usuario de ejemplo. Sólo del ejemplo: ?rol=lectura o
// ?rol=administrador le cambia el rol, para ver cómo cambian los bricks con los scopes.
async function pagina(req, res, archivo, valores) {
	const id = idDeSesion(req) ?? randomBytes(16).toString('hex')
	const sesion = sesiones.get(id) ?? { usuario: 'usuario-1', rol: 'administrador' }
	const rol = new URL(req.url, ORIGEN).searchParams.get('rol')
	if (Object.hasOwn(SCOPES, rol ?? '')) sesion.rol = rol
	sesiones.set(id, sesion)
	let html = await readFile(path.join(WEB, archivo), 'utf8')
	for (const [clave, valor] of Object.entries({ ...valores, ROL: sesion.rol })) {
		html = html.replaceAll(`{{${clave}}}`, escaparHtml(valor))
	}
	res.writeHead(200, {
		'content-type': 'text/html; charset=utf-8',
		'content-security-policy': CSP,
		'set-cookie': `sesion=${id}; HttpOnly; SameSite=Lax; Path=/`,
	})
	res.end(html)
}

async function atender(req, res) {
	const { pathname } = new URL(req.url, ORIGEN)
	// /clientes/1001, la página del cliente, y sus endpoints: /clientes/1001/token-brick y /siguiente-id.
	const [, cliente, accion] = /^\/clientes\/(\d{1,9})(?:\/(token-brick|siguiente-id))?$/.exec(pathname) ?? []
	// /comprobantes, los de tu empresa, y /clientes/1001/comprobantes, los de un cliente; /token-brick al final, su token.
	const comprobantes = /^(?:\/clientes\/(\d{1,9}))?\/comprobantes(\/token-brick)?$/.exec(pathname)
	// La empresa de los comprobantes: la tuya, o la empresa administrada de un cliente.
	const empresaDeComprobantes = () => (comprobantes[1] ? idDelCliente(comprobantes[1]) : ID_EMPRESA)
	const esPagina = pathname === '/' || (cliente && !accion) || (comprobantes && !comprobantes[2])

	if (req.method === 'GET' && PROBLEMA && esPagina) return pagina(req, res, 'configurar.html', { PROBLEMA })

	if (req.method === 'GET' && pathname === '/') return pagina(req, res, 'index.html', { SDK_URL })

	if (req.method === 'GET' && cliente && !accion) {
		return pagina(req, res, 'alta.html', { SDK_URL, CLIENTE: cliente, ID_EMPRESA_ADMINISTRADA: idDelCliente(cliente) })
	}

	if (req.method === 'GET' && comprobantes && !comprobantes[2]) {
		return pagina(req, res, 'comprobantes.html', { SDK_URL, ID_EMPRESA_COMPROBANTES: empresaDeComprobantes() })
	}

	if (req.method === 'GET' && ARCHIVOS[pathname]) {
		const [archivo, tipo] = ARCHIVOS[pathname]
		res.writeHead(200, { 'content-type': tipo })
		return res.end(await readFile(path.join(WEB, archivo)))
	}

	const esToken = pathname === '/token-brick' || accion || comprobantes?.[2]
	if (req.method !== 'POST' || !esToken) return responder(res, 404, { error: 'No encontrado' })

	// Sólo desde tu propia página: un sitio ajeno no consigue tokens con la cookie de tu usuario.
	if (req.headers['sec-fetch-site'] !== 'same-origin') return responder(res, 403, { error: 'Origen no permitido' })
	const sesion = sesionDe(req)
	if (!sesion) return responder(res, 401, { error: 'Sin sesión' })

	// La empresa del pedido: la tuya, la de los comprobantes o la del cliente de la dirección.
	const empresa = pathname === '/token-brick' ? ID_EMPRESA : comprobantes ? empresaDeComprobantes() : idDelCliente(cliente)
	if (!puedeOperarEmpresa(sesion, empresa)) return responder(res, 403, { error: 'Sin acceso a esta empresa' })
	const scopes = SCOPES[sesion.rol]

	if (pathname === '/token-brick') {
		const token = crearTokenBrick({
			apiKey: API_KEY,
			idEmpresa: empresa,
			scope: scopes.configuracion,
			origin: ORIGEN,
			actor: sesion.usuario,
		})
		// El token no se loguea nunca.
		return responder(res, 200, { token })
	}

	if (comprobantes) {
		// La empresa de un cliente va en `company` y se firma con tu API key, la de la administradora: `child` es
		// sólo para el brick de alta.
		const token = crearTokenBrick({
			apiKey: API_KEY,
			idEmpresa: empresa,
			scope: scopes.comprobantes,
			origin: ORIGEN,
			actor: sesion.usuario,
		})
		return responder(res, 200, { token })
	}

	if (accion === 'token-brick') {
		const token = crearTokenBrick({
			apiKey: API_KEY,
			idEmpresa: ID_EMPRESA,
			idEmpresaAdministrada: empresa,
			scope: scopes.alta,
			origin: ORIGEN,
			actor: sesion.usuario,
		})
		return responder(res, 200, { token })
	}

	// COMPANY_ID_UNAVAILABLE: el id es de otra empresa. Se guarda el siguiente y el brick nuevo firma con ése.
	intentos.set(cliente, (intentos.get(cliente) ?? 1) + 1)
	return responder(res, 200, { id: idDelCliente(cliente) })
}

function responder(res, estado, cuerpo) {
	res.writeHead(estado, { 'content-type': 'application/json; charset=utf-8', 'cache-control': 'no-store' })
	res.end(JSON.stringify(cuerpo))
}

const { hostname, port } = new URL(ORIGEN)
createServer((req, res) => {
	atender(req, res).catch((error) => {
		console.error(error.message)
		if (!res.headersSent) responder(res, 500, { error: 'Error del servidor' })
	})
}).listen(Number(port) || 80, hostname, () => {
	console.log(`Abrí ${ORIGEN}`)
	if (PROBLEMA) console.log(`Falta configurar: ${PROBLEMA} La página dice cómo seguir.`)
})
