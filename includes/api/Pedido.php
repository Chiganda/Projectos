<?php
declare(strict_types=1);

/**
 * Pedido HTTP recebido pela API: método, caminho, parâmetros, corpo JSON,
 * IP e token Bearer.
 */
final class Pedido
{
    /** Tamanho máximo do corpo (1 MB). */
    private const CORPO_MAXIMO = 1048576;

    private ?array $corpo = null;

    public function __construct(private string $metodo, private string $caminho)
    {
    }

    /** Constrói o pedido a partir do ambiente; $prefixo é a base da API (ex.: /sisclinic/api). */
    public static function doAmbiente(string $prefixo): self
    {
        $caminho = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $caminho = rawurldecode($caminho);

        if ($prefixo !== '' && str_starts_with($caminho, $prefixo)) {
            $caminho = substr($caminho, strlen($prefixo));
        }

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            '/' . trim($caminho, '/')
        );
    }

    public function metodo(): string
    {
        return $this->metodo;
    }

    public function caminho(): string
    {
        return $this->caminho;
    }

    /** Parâmetro da query string (?nome=valor). Só texto: listas (?a[]=1) dão o valor por omissão. */
    public function query(string $nome, ?string $padrao = null): ?string
    {
        $valor = $_GET[$nome] ?? null;

        return is_string($valor) ? $valor : $padrao;
    }

    /**
     * Corpo JSON como array associativo.
     *
     * @throws ApiException 413 se for grande demais, 400 se não for um objecto JSON válido
     */
    public function corpo(): array
    {
        if ($this->corpo !== null) {
            return $this->corpo;
        }

        $tamanho = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);

        if ($tamanho > self::CORPO_MAXIMO) {
            throw new ApiException(413, 'corpo_grande_demais', 'O corpo do pedido é demasiado grande.');
        }

        $bruto = file_get_contents('php://input', false, null, 0, self::CORPO_MAXIMO + 1);

        if ($bruto === false || trim($bruto) === '') {
            return $this->corpo = [];
        }

        if (strlen($bruto) > self::CORPO_MAXIMO) {
            throw new ApiException(413, 'corpo_grande_demais', 'O corpo do pedido é demasiado grande.');
        }

        try {
            $dados = json_decode($bruto, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiException(400, 'json_invalido', 'O corpo do pedido não é JSON válido.');
        }

        if (!is_array($dados) || array_is_list($dados) && $dados !== []) {
            throw new ApiException(400, 'json_invalido', 'O corpo do pedido deve ser um objecto JSON.');
        }

        return $this->corpo = $dados;
    }

    /**
     * IP de quem fez o pedido. Usa só REMOTE_ADDR: cabeçalhos como
     * X-Forwarded-For são escritos pelo cliente e deixariam contornar o
     * limite de tentativas de login.
     */
    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /** Token do cabeçalho "Authorization: Bearer ...", ou null. */
    public function token(): ?string
    {
        $cabecalho = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? null;

        if ($cabecalho === null && function_exists('getallheaders')) {
            foreach (getallheaders() as $nome => $valor) {
                if (strcasecmp((string) $nome, 'Authorization') === 0) {
                    $cabecalho = $valor;
                    break;
                }
            }
        }

        if (!is_string($cabecalho) || !preg_match('/^Bearer\s+([A-Za-z0-9._~+\/=-]{16,256})$/i', trim($cabecalho), $m)) {
            return null;
        }

        return $m[1];
    }
}
