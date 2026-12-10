// Sólo del ejemplo: contra qué ARCA opera tu API key y, si el brick no aparece, por qué y qué revisar. En tu
// sistema, los errores de integración salen en la consola y en `nanofactura-error`, con su código.

const diagnostico = document.getElementById('diagnostico')
// Los scripts de la página comparten el ámbito global: app.js y alta.js ya usan `entorno`.
const etiquetaEntorno = document.getElementById('entorno')

// En los comprobantes de un cliente, el token también se rechaza si el cliente todavía no tiene empresa.
const deUnCliente = /^\/clientes\/\d+\/comprobantes$/.test(location.pathname)

const PISTAS = {
	LOAD_FAILED: 'El brick no respondió. Revisá la conexión, o NANOFACTURA_BRICKS_URL si la cambiaste.',
	TOKEN_REFRESH_FAILED: 'Tu servidor no dio el token: mirá su consola.',
	TOKEN_INVALID: deUnCliente
		? 'NanoFactura rechazó el token. Si el cliente todavía no tiene empresa, dalo de alta en «Alta de clientes».'
		: 'NanoFactura rechazó el token. Revisá que la API key tenga «Usar también para NanoFactura Bricks» marcada y que NANOFACTURA_ID_EMPRESA sea el id de la empresa de esa clave.',
	NOT_FOUND: 'La empresa fue eliminada.',
	ORIGIN_MISMATCH:
		'El token se firmó para otra dirección. Abrí la página desde la de NANOFACTURA_ORIGEN_WEB (por defecto, http://localhost:3000).',
	INSUFFICIENT_SCOPE:
		'El token no habilita lo que pide el brick. Para el alta de clientes, tu empresa necesita NanoFactura para plataformas.',
	SUBSCRIPTION_EXPIRED: 'La empresa está en sólo lectura: venció su período.',
	INSUFFICIENT_CREDITS: 'Tu empresa no tiene créditos: el PDF y el email de los comprobantes de un cliente los consumen.',
}

function mostrarDiagnostico(pista, detalle) {
	const parrafo = document.createElement('p')
	parrafo.textContent = pista
	diagnostico.replaceChildren(parrafo)
	if (detalle) {
		const codigo = document.createElement('code')
		codigo.textContent = detalle
		diagnostico.append(codigo)
	}
	diagnostico.hidden = false
}

// sdk.js se carga async: con la página cargada, si el elemento no existe es que no llegó.
window.addEventListener('load', () => {
	if (customElements.get('nanofactura-invoicing-settings')) return
	const sdk = document.querySelector('script[src$="sdk.js"]')?.src
	mostrarDiagnostico(`No se pudo cargar ${sdk}. Revisá la conexión, o NANOFACTURA_BRICKS_URL si la cambiaste.`)
})

document.addEventListener('nanofactura-error', (evento) => {
	const pista = PISTAS[evento.detail.code]
	if (pista) mostrarDiagnostico(pista, `${evento.detail.code}: ${evento.detail.message}`)
})

// El entorno lo decide el prefijo de la API key: TEST_, homologación; PROD_, producción.
document.addEventListener('nanofactura-ready', (evento) => {
	diagnostico.hidden = true
	const produccion = evento.detail.environment === 'production'
	etiquetaEntorno.textContent = produccion ? 'Producción: comprobantes con validez fiscal' : 'Homologación: sin validez fiscal'
	etiquetaEntorno.classList.toggle('produccion', produccion)
	etiquetaEntorno.hidden = false
})
