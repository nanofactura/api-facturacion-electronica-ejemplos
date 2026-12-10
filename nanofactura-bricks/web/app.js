// La parte del navegador. El brick le pide los tokens a tu servidor con fetchToken, y tu sistema se
// entera de cada cambio por eventos. Sin innerHTML ni scripts inline: anda con una CSP estricta.

const brick = document.getElementById('facturacion')
const estado = document.getElementById('estado')
const eventos = document.getElementById('eventos')

// Obligatoria. El brick la llama al montarse y cada vez que el token está por vencer. Tu endpoint exige
// la sesión de tu sistema: la cookie va sola, porque es el mismo origen.
brick.fetchToken = async () => {
	const respuesta = await fetch('/token-brick', { method: 'POST' })
	if (!respuesta.ok) throw new Error(`El servidor respondió ${respuesta.status}`)
	return (await respuesta.json()).token
}

function mostrarEstado(setup, entorno) {
	if (setup.ready) {
		estado.textContent =
			entorno === 'production' ? 'Lista para facturar.' : 'Lista para facturar en homologación (prueba).'
		estado.classList.add('lista')
		return
	}
	const falta = [
		!setup.issuer && 'datos fiscales',
		!setup.certificate && 'certificado',
		!setup.pointOfSale && 'punto de venta',
	].filter(Boolean)
	estado.textContent = `Falta: ${falta.join(', ')}.`
	estado.classList.remove('lista')
}

function registrar(nombre, detalle) {
	const item = document.createElement('li')
	const titulo = document.createElement('strong')
	titulo.textContent = nombre
	const cuerpo = document.createElement('pre')
	cuerpo.textContent = JSON.stringify(detalle, null, 2)
	item.append(titulo, cuerpo)
	eventos.prepend(item)
}

let entorno = null

brick.addEventListener('nanofactura-ready', (evento) => {
	entorno = evento.detail.environment
	mostrarEstado(evento.detail.setup, entorno)
	registrar('nanofactura-ready', evento.detail)
})

// Con `setup.ready` en true, la empresa puede facturar por la API en ese entorno. El evento pasa por el
// navegador: para guardarlo, que tu servidor lo confirme con GET /:id-empresa/api-keys/test y
// GET /:id-empresa/pos.
brick.addEventListener('nanofactura-change', (evento) => {
	mostrarEstado(evento.detail.setup, entorno)
	registrar('nanofactura-change', evento.detail)
})

// `message` es para vos, no para tu cliente.
brick.addEventListener('nanofactura-error', (evento) => {
	registrar('nanofactura-error', evento.detail)
})
