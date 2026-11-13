// La página de tu sistema con el brick, y el endpoint que firma el token. Node 20.6+, sin dependencias.
//
//     node --env-file=.env nanofactura-bricks/node/servidor.mjs      (desde la raíz del repositorio)
//
// y abrí http://localhost:3000.
import { createServer } from 'node:http'
import { randomBytes } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { fileURLToPath } from 'node:url'
import path from 'node:path'
import { crearTokenBrick } from '../../javascript/src/bricks.js'

const WEB = path.join(path.dirname(fileURLToPath(import.meta.url)), '..', 'web')

const API_KEY = process.env.NANOFACTURA_API_KEY
const ID_EMPRESA = process.env.NANOFACTURA_ID_EMPRESA
const SDK_URL = process.env.NANOFACTURA_BRICKS_URL || 'https://nanofactura.com/bricks/sdk.js'
// El origen de tu página. Se firma con éste, nunca con el header Origin del pedido.
const ORIGEN = process.env.NANOFACTURA_ORIGEN_WEB || 'http://localhost:3000'

// Pedí sólo lo que la pantalla usa. Con `:read`, la sección se ve sin poder cambiarla.
const SCOPE = ['issuer:write', 'certificates:write', 'points-of-sale:write']

if (!API_KEY || !ID_EMPRESA) {
	console.error('Faltan NANOFACTURA_API_KEY y NANOFACTURA_ID_EMPRESA. Copiá .env.example a .env y completalo.')
	process.exit(1)
}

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

// La sesión de tu sistema, simulada: entrar a la página es iniciar sesión como un usuario de ejemplo.
const sesiones = new Map()

function sesionDe(req) {
	const cookie = /(?:^|;\s*)sesion=([a-f0-9]+)/.exec(req.headers.cookie || '')
	return cookie ? sesiones.get(cookie[1]) : undefined
}

const ARCHIVOS = {
	'/app.js': ['app.js', 'text/javascript; charset=utf-8'],
	'/estilos.css': ['estilos.css', 'text/css; charset=utf-8'],
}

async function atender(req, res) {
	const { pathname } = new URL(req.url, ORIGEN)

	if (req.method === 'GET' && pathname === '/') {
		const id = randomBytes(16).toString('hex')
		sesiones.set(id, { usuario: 'usuario-1' })
		const html = (await readFile(path.join(WEB, 'index.html'), 'utf8')).replaceAll('{{SDK_URL}}', SDK_URL)
		res.writeHead(200, {
			'content-type': 'text/html; charset=utf-8',
			'content-security-policy': CSP,
			'set-cookie': `sesion=${id}; HttpOnly; SameSite=Lax; Path=/`,
		})
		return res.end(html)
	}

	if (req.method === 'GET' && ARCHIVOS[pathname]) {
		const [archivo, tipo] = ARCHIVOS[pathname]
		res.writeHead(200, { 'content-type': tipo })
		return res.end(await readFile(path.join(WEB, archivo)))
	}

	if (req.method === 'POST' && pathname === '/token-brick') {
		// Sólo desde tu propia página: un sitio ajeno no consigue tokens con la cookie de tu usuario.
		if (req.headers['sec-fetch-site'] !== 'same-origin') return responder(res, 403, { error: 'Origen no permitido' })
		const sesion = sesionDe(req)
		if (!sesion) return responder(res, 401, { error: 'Sin sesión' })
		// Acá va tu pregunta: ¿este usuario puede operar esta empresa?
		const token = crearTokenBrick({ apiKey: API_KEY, idEmpresa: ID_EMPRESA, scope: SCOPE, origin: ORIGEN, actor: sesion.usuario })
		// El token no se loguea nunca.
		return responder(res, 200, { token })
	}

	responder(res, 404, { error: 'No encontrado' })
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
}).listen(Number(port) || 80, hostname, () => console.log(`Abrí ${ORIGEN}`))
