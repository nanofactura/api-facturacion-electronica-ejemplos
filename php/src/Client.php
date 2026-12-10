<?php

declare(strict_types=1);

namespace NanoFactura;

/**
 * Cliente de la API de facturación electrónica de NanoFactura.
 *
 * Documentación: https://nanofactura.com/devs/api
 *
 * No tiene dependencias: usa cURL, que viene con PHP.
 */
final class Client
{
    private string $apiKey;
    private string $idEmpresa;
    private string $baseUrl;

    /**
     * @param int $timeout  Segundos. Por encima del techo de la API (25s) a propósito: un timeout
     *                      más corto del lado del cliente corta emisiones que iban a responder
     *                      bien y te deja sin saber si el comprobante existe.
     * @param int $retries  Intentos ante errores transitorios.
     */
    public function __construct(
        ?string $apiKey = null,
        ?string $idEmpresa = null,
        ?string $baseUrl = null,
        private int $timeout = 30,
        private int $retries = 3,
    ) {
        $this->apiKey = $apiKey ?? (string) getenv('NANOFACTURA_API_KEY');
        $this->idEmpresa = $idEmpresa ?? (string) getenv('NANOFACTURA_ID_EMPRESA');
        $this->baseUrl = rtrim(
            $baseUrl ?? (getenv('NANOFACTURA_BASE_URL') ?: 'https://nanofactura.com/api'),
            '/'
        );

        if ($this->apiKey === '') {
            throw new \InvalidArgumentException('Falta NANOFACTURA_API_KEY. Copiá .env.example a .env y completalo.');
        }
        if ($this->idEmpresa === '') {
            throw new \InvalidArgumentException('Falta NANOFACTURA_ID_EMPRESA. Copiá .env.example a .env y completalo.');
        }
    }

    /** `true` si la clave opera contra homologación (comprobantes sin validez fiscal). */
    public function isTestEnvironment(): bool
    {
        return str_starts_with($this->apiKey, 'TEST_');
    }

    // ── Comprobantes ─────────────────────────────────────────────────────────

    /**
     * Emite un comprobante y devuelve el CAE.
     *
     * La clave de idempotencia se genera acá si no viene en el payload, y se conserva a través de
     * los reintentos: es lo que hace que un timeout se pueda reintentar sin duplicar el
     * comprobante. Si la generás vos, guardala junto a tu operación ANTES de emitir.
     *
     * Devuelve el comprobante con `quota` agregado: el estado del cupo mensual viaja al lado de
     * `result` y no adentro, porque es de la empresa y no del comprobante. Puede ser null.
     *
     * @see https://nanofactura.com/devs/api/emitir-comprobante
     */
    public function emitirComprobante(array $payload): array
    {
        $payload['idempotency'] ??= self::uuid4();

        $respuesta = $this->request('POST', '/invoices', body: $payload, raw: true);

        return array_merge($respuesta['result'], ['quota' => $respuesta['quota'] ?? null]);
    }

    /**
     * Lista comprobantes del entorno de la clave.
     *
     * @return array{comprobantes: array, total: int} `total` es cuántos matchean el filtro, no los de la página.
     * @see https://nanofactura.com/devs/api/consultar-comprobantes
     */
    public function listarComprobantes(array $filtros = []): array
    {
        $respuesta = $this->request('GET', '/invoices', query: $filtros, raw: true);

        return ['comprobantes' => $respuesta['result'], 'total' => $respuesta['total'] ?? 0];
    }

    /**
     * Un comprobante por su `id`, el que devolvió la emisión: el mismo arreglo que una fila del
     * listado. Si no existe —o es del otro entorno— lanza `ApiException` con `errorCode`
     * `NOT_FOUND` y `status` 404.
     *
     * @see https://nanofactura.com/devs/api/consultar-comprobantes#un-comprobante-por-id
     */
    public function obtenerComprobante(int|string $invoiceId): array
    {
        return $this->request('GET', "/invoices/{$invoiceId}");
    }

    /**
     * Descarga el PDF y lo devuelve como string binario.
     *
     * No lo guardes en tu sistema luego de generar: pedilo en el momento en que alguien lo abre o lo imprime. El PDF
     * se genera en segundo plano, así que puede no estar listo apenas emitido — para eso está
     * esperarPdf().
     *
     * @param int[] $versiones 1 original, 2 duplicado, 3 triplicado.
     * @see https://nanofactura.com/devs/api/pdf-y-email
     */
    public function descargarPdf(int|string $invoiceId, array $versiones = [1]): string
    {
        $url = sprintf(
            '%s/%s/invoices/%s/pdf?versions=%s',
            $this->baseUrl,
            $this->idEmpresa,
            $invoiceId,
            implode(',', $versiones)
        );

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey],
        ]);

        $cuerpo = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $errorCurl = curl_error($ch);
        curl_close($ch);

        if ($cuerpo === false) {
            throw new ApiException("No se pudo descargar el PDF: {$errorCurl}", status: 504);
        }

        if ($status >= 400) {
            $datos = json_decode((string) $cuerpo, true) ?: [];
            throw new ApiException(
                $datos['error'] ?? "No se pudo descargar el PDF (HTTP {$status})",
                $datos['code'] ?? null,
                $status,
            );
        }

        return (string) $cuerpo;
    }

    /**
     * Descarga el PDF, esperando a que termine de generarse.
     *
     * Sólo hace falta si pedís el PDF inmediatamente después de emitir. En el uso normal —pedirlo
     * cuando el usuario lo abre— ya está listo hace rato y descargarPdf() alcanza.
     */
    public function esperarPdf(int|string $invoiceId, array $versiones = [1], int $intentos = 10, int $esperaSegundos = 2): string
    {
        for ($intento = 1; $intento <= $intentos; $intento++) {
            try {
                return $this->descargarPdf($invoiceId, $versiones);
            } catch (ApiException $e) {
                if ($e->errorCode !== 'PDF_NOT_READY' || $intento === $intentos) {
                    throw $e;
                }
                sleep($esperaSegundos);
            }
        }

        throw new ApiException('El PDF no se generó a tiempo', 'PDF_NOT_READY', 409);
    }

    /** Agrega un destinatario y programa el envío del PDF. Máximo 3 por comprobante. */
    public function agregarDestinatario(int|string $invoiceId, array $destinatario): array
    {
        return $this->request('POST', "/invoices/{$invoiceId}/emails", body: $destinatario);
    }

    /** Vuelve a generar el PDF. Hasta 3 veces por comprobante y dentro de los 90 días. */
    public function regenerarPdf(int|string $invoiceId): array
    {
        return $this->request('POST', "/invoices/{$invoiceId}/pdf/regenerate");
    }

    // ── Configuración y consultas ────────────────────────────────────────────

    /**
     * Valida la clave y la configuración mínima para facturar.
     *
     * Es la primera llamada que conviene hacer al integrar, y después sirve para diagnosticar. NO es
     * un chequeo previo a cada emisión: la configuración cambia una vez cada dos años (cuando vence
     * el certificado), así que llamarla antes de facturar duplica la latencia sin evitar ningún
     * error. Si algo falta, la emisión lo dice igual.
     */
    public function verificarConexion(): array
    {
        return $this->request('GET', '/api-keys/test', raw: true);
    }

    /** Puntos de venta configurados en NanoFactura. */
    public function listarPuntosDeVenta(): array
    {
        return $this->request('GET', '/pos');
    }

    /** Puntos de venta efectivamente habilitados en ARCA. */
    public function listarPuntosDeVentaArca(): array
    {
        return $this->request('GET', '/pos/arca');
    }

    /**
     * Consulta un contribuyente en el padrón de ARCA por CUIT o CUIL.
     *
     * `taxCondition` se puede usar tal cual como `customer.taxType`. Viene `null`, con el motivo en
     * `warning`, si ARCA no da la constancia: ahí la condición frente al IVA la informa el cliente. `source` dice qué padrón
     * contestó —'constancia' o 'a13'—, y `$service` elige uno en vez del que corresponde al tipo de
     * clave. Cada padrón se delega por separado en ARCA.
     */
    public function consultarPadron(string $documento, ?string $service = null): array
    {
        return $this->request(
            'GET',
            "/arca/padron/{$documento}",
            query: $service !== null ? ['service' => $service] : []
        );
    }

    /**
     * La cotización que ARCA toma de referencia para un comprobante en esa moneda, a la fecha del
     * comprobante (YYYYMMDD; sin ella, hoy).
     *
     * `rate` es lo que va en `currency.quotation`. Muy lejos de ésa ARCA rechaza el comprobante
     * (10119), y con `cancelsInSameForeignCurrency: 'S'` tiene que ser exactamente ésa (10038).
     *
     * @param string $moneda Código de ARCA: `Moneda::DOLAR`.
     * @param string|null $fecha La del comprobante, YYYYMMDD.
     * @see https://nanofactura.com/devs/api/consultas-arca#cotización-de-una-moneda
     */
    public function consultarCotizacion(string $moneda, ?string $fecha = null): array
    {
        return $this->request(
            'GET',
            "/arca/cotizacion/{$moneda}",
            query: $fecha !== null ? ['date' => $fecha] : []
        );
    }

    /** Diagnóstico: servidores de ARCA, certificado y acceso a los padrones. */
    public function estadoArca(): array
    {
        return $this->request('GET', '/arca/status', raw: true);
    }

    /** Datos fiscales de la empresa. */
    public function datosEmpresa(): array
    {
        return $this->request('GET', '/details');
    }

    // ── Bricks ───────────────────────────────────────────────────────────────

    /**
     * El token de NanoFactura Bricks para esta empresa: un JWT HS256 firmado con la API key de este
     * cliente, que tiene que ser apta para Bricks. No llama a la API.
     *
     * @param list<string> $scope  ['issuer:write', 'certificates:write', 'points-of-sale:write']
     * @param string $origin  El origen exacto de tu página: https://app.tusistema.com
     * @param string $actor  Tu referencia al usuario que opera. Queda en la bitácora.
     * @param int $duracion  Segundos, hasta 900.
     * @param int|null $ahora  Segundos desde 1970. Sólo para probar contra el vector de prueba.
     * @param string|null $idEmpresaAdministrada  Sólo para el brick de alta: el id de la empresa administrada.
     *
     * Con NanoFactura para plataformas, el de la empresa de un cliente se firma con tu API key y un cliente
     * con su id: `(new Client(idEmpresa: 'acme-4821'))->crearTokenBrick(...)`.
     *
     * @see https://nanofactura.com/devs/bricks/token
     */
    public function crearTokenBrick(
        array $scope,
        string $origin,
        string $actor,
        int $duracion = 600,
        ?int $ahora = null,
        ?string $idEmpresaAdministrada = null,
    ): string {
        if ($scope === [] || count($scope) > 8 || count(array_unique($scope)) !== count($scope)) {
            throw new \InvalidArgumentException('scope tiene que tener entre 1 y 8 scopes, sin repetir.');
        }
        if (!preg_match('#^https?://[^/]+$#', $origin)) {
            throw new \InvalidArgumentException('origin es el origen exacto de la página, sin ruta ni barra final: https://app.tusistema.com');
        }
        if ($actor === '') {
            throw new \InvalidArgumentException('Falta actor: tu referencia al usuario que opera.');
        }
        if ($duracion < 1 || $duracion > 900) {
            throw new \InvalidArgumentException('La duración va de 1 a 900 segundos.');
        }
        if ($idEmpresaAdministrada !== null && ($idEmpresaAdministrada === $this->idEmpresa || !preg_match(self::ID_EMPRESA, $idEmpresaAdministrada))) {
            throw new \InvalidArgumentException('idEmpresaAdministrada tiene de 4 a 20 letras minúsculas, números o guiones, y no es tu empresa.');
        }

        $ahora ??= time();
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $payload = [
            'company' => $this->idEmpresa,
            ...($idEmpresaAdministrada !== null ? ['child' => $idEmpresaAdministrada] : []),
            'scope' => array_values($scope),
            'iat' => $ahora,
            'exp' => $ahora + $duracion,
            'origin' => $origin,
            'actor' => $actor,
        ];
        // Sin escapar barras ni acentos: el JSON tiene que ser el mismo que arma cualquier otro lenguaje.
        $json = static fn (array $valor): string => json_encode($valor, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $entrada = self::base64url($json($header)) . '.' . self::base64url($json($payload));

        return $entrada . '.' . self::base64url(hash_hmac('sha256', $entrada, $this->apiKey, true));
    }

    private static function base64url(string $datos): string
    {
        return rtrim(strtr(base64_encode($datos), '+/', '-_'), '=');
    }

    // ── Empresas administradas (NanoFactura para plataformas) ────────────────

    /** Las reglas del id de una empresa: de 4 a 20 letras minúsculas, números o guiones. */
    private const ID_EMPRESA = '/^[a-z0-9-]{4,20}$/';

    /**
     * El id recomendado para la empresa de un cliente: tu marca y tu número de cliente, con un sufijo desde
     * el segundo intento. idEmpresaAdministrada('Acme', 4821) es `acme-4821`; con intento 2, `acme-4821-2`.
     *
     * Pasa a minúsculas, saca acentos y lo que no vale, y recorta la marca para que entre en 20 caracteres.
     * El id es único en todo NanoFactura: si el alta responde COMPANY_ID_UNAVAILABLE, probá el intento
     * siguiente, y guardá el que quedó.
     *
     * @see https://nanofactura.com/devs/api/empresas-de-clientes#el-id-de-cada-cliente
     */
    public static function idEmpresaAdministrada(string $marca, string|int $idCliente, int $intento = 1): string
    {
        $limpiar = static function (string $texto): string {
            // Sin acentos, como en los otros lenguajes: con intl, separando las marcas; sin intl, las del
            // castellano. iconv con TRANSLIT da resultados distintos según el sistema.
            $sinAcentos = class_exists(\Normalizer::class)
                ? preg_replace('/\p{Mn}+/u', '', \Normalizer::normalize($texto, \Normalizer::FORM_D))
                : strtr($texto, [
                    'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
                    'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
                ]);
            return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($sinAcentos)), '-');
        };
        if ($intento < 1) {
            throw new \InvalidArgumentException('El intento arranca en 1.');
        }
        $cliente = $limpiar((string) $idCliente);
        if ($cliente === '') {
            throw new \InvalidArgumentException('Falta el id del cliente.');
        }
        $sufijo = $intento > 1 ? "-{$intento}" : '';
        $lugarParaLaMarca = 20 - strlen($cliente) - strlen($sufijo) - 1;
        if ($lugarParaLaMarca < 1) {
            throw new \InvalidArgumentException('El id del cliente no entra en 20 caracteres: usá un número correlativo.');
        }
        $marcaCorta = rtrim(substr($limpiar($marca), 0, $lugarParaLaMarca), '-');
        if ($marcaCorta === '') {
            throw new \InvalidArgumentException('Falta la marca.');
        }
        $id = "{$marcaCorta}-{$cliente}{$sufijo}";
        if (!preg_match(self::ID_EMPRESA, $id)) {
            throw new \InvalidArgumentException("{$id} no es un id válido: tiene de 4 a 20 letras minúsculas, números o guiones.");
        }

        return $id;
    }

    /**
     * Da de alta la empresa de un cliente. Si ya es un cliente tuyo, la devuelve igual. Si el id es de otra
     * empresa, lanza una ApiException con errorCode COMPANY_ID_UNAVAILABLE: ver darDeAltaCliente().
     *
     * Sólo el id es obligatorio. Sin la CUIT, la completa tu cliente en el brick de alta, o repetís el alta con
     * ella. Con la CUIT va también $emailContacto.
     *
     * @see https://nanofactura.com/devs/api/empresas-de-clientes#alta-crea-una-empresa-administrada
     */
    public function crearEmpresaAdministrada(string $idEmpresaAdministrada, ?string $cuit = null, ?string $razonSocial = null, ?string $emailContacto = null, ?int $condIVA = null, ?string $inicioActividades = null): array
    {
        return $this->request('POST', '/companies', [
            'companyId' => $idEmpresaAdministrada,
            'cuit' => $cuit,
            'razonSocial' => $razonSocial,
            'contactEmail' => $emailContacto,
            'condIVA' => $condIVA,
            'inicioActividades' => $inicioActividades,
        ]);
    }

    /**
     * El alta con el id recomendado: prueba idEmpresaAdministrada($marca, $idCliente, $intento) desde el primer
     * intento hasta que uno esté libre. Devuelve la empresa: guardá su `companyId`.
     */
    public function darDeAltaCliente(string $marca, string|int $idCliente, ?string $cuit = null, ?string $razonSocial = null, ?string $emailContacto = null, ?int $condIVA = null, ?string $inicioActividades = null, int $intentos = 5): array
    {
        for ($intento = 1; ; $intento++) {
            try {
                return $this->crearEmpresaAdministrada(self::idEmpresaAdministrada($marca, $idCliente, $intento), $cuit, $razonSocial, $emailContacto, $condIVA, $inicioActividades);
            } catch (ApiException $e) {
                if ($e->errorCode !== 'COMPANY_ID_UNAVAILABLE' || $intento >= $intentos) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Las empresas de tus clientes, de la última alta a la primera. Filtros: q (comienzo del id o de la
     * CUIT), deleted ('true' o 'false'), limit y cursor. Devuelve ['results' => ..., 'nextCursor' => ...].
     *
     * @see https://nanofactura.com/devs/api/empresas-de-clientes#listado
     */
    public function listarEmpresasAdministradas(array $filtros = []): array
    {
        return $this->request('GET', '/companies', query: $filtros);
    }

    /**
     * Cambia el email de contacto de la empresa de un cliente. Devuelve la empresa, como en el listado.
     *
     * @see https://nanofactura.com/devs/api/empresas-de-clientes#email-de-contacto
     */
    public function actualizarEmailContacto(string $idEmpresaAdministrada, string $emailContacto): array
    {
        return $this->request('PATCH', '/companies/' . rawurlencode($idEmpresaAdministrada), ['contactEmail' => $emailContacto]);
    }

    /**
     * Elimina la empresa de un cliente, con sus comprobantes, certificados y puntos de venta. No se puede
     * deshacer: sus datos se borran del todo en `purgeDate`.
     *
     * @see https://nanofactura.com/devs/api/empresas-de-clientes#eliminación
     */
    public function eliminarEmpresaAdministrada(string $idEmpresaAdministrada): array
    {
        return $this->request('DELETE', '/companies/' . rawurlencode($idEmpresaAdministrada));
    }

    // ── Interno ──────────────────────────────────────────────────────────────

    /**
     * @param bool $raw Devolver la respuesta completa en vez de sólo `result`.
     */
    private function request(string $method, string $path, ?array $body = null, array $query = [], bool $raw = false): array
    {
        $url = $this->baseUrl . '/' . $this->idEmpresa . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query(array_filter($query, static fn ($v) => $v !== null));
        }

        $ultimoError = null;

        for ($intento = 1; $intento <= $this->retries; $intento++) {
            $cabeceras = ['Authorization: Bearer ' . $this->apiKey];
            if ($body !== null) {
                $cabeceras[] = 'Content-Type: application/json';
            }

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_HTTPHEADER => $cabeceras,
                CURLOPT_HEADER => true,
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
            }

            $respuestaCruda = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $tamanoCabeceras = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $errorCurl = curl_error($ch);
            curl_close($ch);

            if ($respuestaCruda === false) {
                // Corte de red o timeout. Es el caso más delicado: el comprobante puede haberse
                // emitido igual. El reintento manda la MISMA idempotency, así que si existía vuelve
                // con `idempotencyHit: true` en vez de duplicarse.
                $ultimoError = new ApiException("No se pudo conectar con la API: {$errorCurl}", status: 504);
                if ($intento === $this->retries) {
                    throw $ultimoError;
                }
                usleep(self::backoffMicrosegundos($intento));
                continue;
            }

            $cabecerasTexto = substr((string) $respuestaCruda, 0, $tamanoCabeceras);
            $datos = json_decode(substr((string) $respuestaCruda, $tamanoCabeceras), true) ?: [];

            if ($datos['ok'] ?? false) {
                return $raw ? $datos : $datos['result'];
            }

            $error = new ApiException(
                $datos['error'] ?? "Error HTTP {$status}",
                $datos['code'] ?? null,
                $status,
                $datos['details'] ?? null,
            );

            if (!$error->isRetryable() || $intento === $this->retries) {
                throw $error;
            }

            $retryAfter = self::leerRetryAfter($cabecerasTexto);
            usleep($retryAfter !== null ? $retryAfter * 1_000_000 : self::backoffMicrosegundos($intento));
            $ultimoError = $error;
        }

        throw $ultimoError ?? new ApiException('Error desconocido');
    }

    private static function leerRetryAfter(string $cabeceras): ?int
    {
        if (preg_match('/^Retry-After:\s*(\d+)/mi', $cabeceras, $coincidencias) === 1) {
            return (int) $coincidencias[1];
        }

        return null;
    }

    /** Backoff exponencial con jitter, para que varios procesos no reintenten todos a la vez. */
    private static function backoffMicrosegundos(int $intento): int
    {
        return (int) ((2 ** $intento) * 500_000 + random_int(0, 250_000));
    }

    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
