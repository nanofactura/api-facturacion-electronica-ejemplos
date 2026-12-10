// La página de comprobantes de tu sistema: los de tu empresa, en /comprobantes, o los de un cliente, en
// /clientes/1001/comprobantes. Tu servidor firma el token para la empresa de la ruta. Sin innerHTML ni scripts
// inline: anda con una CSP estricta.

const brick = document.getElementById('comprobantes')
const eventos = document.getElementById('eventos')

// Obligatoria. El brick la llama al montarse y cada vez que el token está por vencer. El token sale de la ruta
// de esta página: /comprobantes/token-brick o /clientes/1001/comprobantes/token-brick.
brick.fetchToken = async () => {
	const respuesta = await fetch(`${location.pathname}/token-brick`, { method: 'POST' })
	if (!respuesta.ok) throw new Error(`El servidor respondió ${respuesta.status}`)
	return (await respuesta.json()).token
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

brick.addEventListener('nanofactura-ready', (evento) => {
	registrar('nanofactura-ready', evento.detail)
})

// Llega con cada envío por email y cada PDF regenerado: `section` es `invoices`, y `resource.id`, el id del
// comprobante en la API.
brick.addEventListener('nanofactura-change', (evento) => {
	registrar('nanofactura-change', evento.detail)
})

// `message` es para vos, no para tu cliente. Con NanoFactura para plataformas, sin créditos llega
// INSUFFICIENT_CREDITS.
brick.addEventListener('nanofactura-error', (evento) => {
	registrar('nanofactura-error', evento.detail)
})

// Sólo del ejemplo: de qué empresa son los comprobantes. Cada número es otro cliente, con su propia empresa.
const formulario = document.getElementById('empresa')
const numero = document.getElementById('numero')
const cliente = /^\/clientes\/(\d{1,9})\/comprobantes$/.exec(location.pathname)?.[1]

function elegir(de) {
	formulario.elements.de.value = de
	numero.required = de === 'cliente'
}

elegir(cliente ? 'cliente' : 'tu-empresa')
numero.value = cliente ?? '1001'
formulario.addEventListener('change', () => elegir(formulario.elements.de.value))
numero.addEventListener('focus', () => elegir('cliente'))
formulario.addEventListener('submit', (evento) => {
	evento.preventDefault()
	const ruta = formulario.elements.de.value === 'cliente' ? `/clientes/${numero.value.trim()}/comprobantes` : '/comprobantes'
	location.assign(ruta)
})
