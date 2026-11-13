// Comprueba crearTokenBrick contra el vector de prueba, sin NanoFactura.
//
//     node nanofactura-bricks/node/verificar-vector.mjs
import { readFile } from 'node:fs/promises'
import { crearTokenBrick } from '../../javascript/src/bricks.js'

const vector = JSON.parse(await readFile(new URL('../vector-de-prueba.json', import.meta.url), 'utf8'))
const token = crearTokenBrick({
	apiKey: vector.apiKey,
	idEmpresa: vector.idEmpresa,
	scope: vector.scope,
	origin: vector.origin,
	actor: vector.actor,
	duracion: vector.duracion,
	ahora: vector.iat,
})

if (token !== vector.token) {
	console.error(`❌ El token no coincide.\n   esperado: ${vector.token}\n   obtenido: ${token}`)
	process.exit(1)
}
console.log('✅ crearTokenBrick coincide con el vector de prueba.')
