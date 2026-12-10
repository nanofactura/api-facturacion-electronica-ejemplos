// La página de un cliente de tu sistema con el brick de alta. Tu servidor firma el token con el id que tiene
// guardado para este cliente; si ese id está tomado, guarda el siguiente y se monta un elemento nuevo. Sin
// innerHTML ni scripts inline: anda con una CSP estricta.

const contenedor = document.getElementById('alta')
const idEmpresa = document.getElementById('id-empresa')
const estado = document.getElementById('estado')
const eventos = document.getElementById('eventos')

// Las rutas del cliente: /clientes/1001/token-brick y /clientes/1001/siguiente-id.
const rutaDelCliente = location.pathname

async function pedir(ruta) {
	const respuesta = await fetch(`${rutaDelCliente}/${ruta}`, { method: 'POST' })
	if (!respuesta.ok) throw new Error(`El servidor respondió ${respuesta.status}`)
	return respuesta.json()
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

function montar() {
	const brick = document.createElement('nanofactura-company-onboarding')
	brick.setAttribute('primary-color', '#0a7d4f')
	// Obligatoria. El brick la llama al montarse y cada vez que el token está por vencer.
	brick.fetchToken = async () => (await pedir('token-brick')).token

	brick.addEventListener('nanofactura-ready', (evento) => {
		entorno = evento.detail.environment
		mostrarEstado(evento.detail.setup, entorno)
		registrar('nanofactura-ready', evento.detail)
	})

	// Llega al dar de alta la empresa (`section: "companies"`) y con cada paso de la guía. Con `setup.ready`
	// en true, tu servidor lo confirma con GET /:id-empresa/api-keys/test y GET /:id-empresa/pos antes de
	// habilitar la facturación del cliente.
	brick.addEventListener('nanofactura-change', (evento) => {
		mostrarEstado(evento.detail.setup, entorno)
		registrar('nanofactura-change', evento.detail)
	})

	// `message` es para vos, no para tu cliente.
	brick.addEventListener('nanofactura-error', async (evento) => {
		registrar('nanofactura-error', evento.detail)
		if (evento.detail.code !== 'COMPANY_ID_UNAVAILABLE') return
		// El id es de otra empresa: tu servidor guarda el siguiente y firma con ése el token del brick nuevo.
		idEmpresa.textContent = (await pedir('siguiente-id')).id
		brick.remove()
		montar()
	})

	contenedor.append(brick)
}

montar()

// Sólo del ejemplo: otro número es otro cliente de tu sistema, con su propia empresa.
document.getElementById('otro-cliente').addEventListener('submit', (evento) => {
	evento.preventDefault()
	location.assign(`/clientes/${document.getElementById('numero').value.trim()}`)
})
