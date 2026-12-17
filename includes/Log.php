<?php
declare(strict_types=1);

/**
 * Registo de eventos da aplicação (web e API).
 *
 * Ficheiros em logs/:
 *   sistema.log     eventos da aplicação (login, acessos negados, erros da API...)
 *   php-erros.log   erros, avisos e error_log() do PHP (configurado em Log::iniciar())
 *
 * Formato de uma linha de sistema.log:
 *   data ISO | NIVEL | canal | evento | ip=... uid=... | mensagem | {"contexto":"json"}
 *
 * Nunca se regista palavras-passe, tokens ou cookies (chaves sensíveis do contexto
 * são mascaradas) e o texto vindo do utilizador é limpo de quebras de linha, para
 * ninguém conseguir forjar linhas falsas no log.
 *
 * Escrever no log nunca pode partir a aplicação: se falhar, usa-se o error_log().
 */
final class Log
{
    /** Tamanho a partir do qual o ficheiro é rodado (5 MB). */
    private const TAMANHO_MAXIMO = 5242880;

    /** Quantas cópias antigas se guardam (sistema.log.1 ... sistema.log.5). */
    private const COPIAS = 5;

    private const MAX_TEXTO = 300;

    private static bool $iniciado = false;

    /** Aponta o error_log do PHP para logs/php-erros.log. Chamado pelo bootstrap. */
    public static function iniciar(): void
    {
        if (self::$iniciado) {
            return;
        }

        self::$iniciado = true;

        $pasta = self::pasta();

        if (!is_dir($pasta) || !is_writable($pasta)) {
            return; // fica o log por omissão do PHP/Apache
        }

        $ficheiro = $pasta . '/php-erros.log';

        self::rodar($ficheiro);
        ini_set('error_log', $ficheiro);
    }

    public static function info(string $evento, string $mensagem = '', array $contexto = []): void
    {
        self::escrever('INFO', $evento, $mensagem, $contexto);
    }

    public static function aviso(string $evento, string $mensagem = '', array $contexto = []): void
    {
        self::escrever('AVISO', $evento, $mensagem, $contexto);
    }

    public static function erro(string $evento, string $mensagem = '', array $contexto = []): void
    {
        self::escrever('ERRO', $evento, $mensagem, $contexto);
    }

    /** Regista uma excepção (classe, mensagem e local; sem o rasto completo). */
    public static function excepcao(string $evento, Throwable $e, array $contexto = []): void
    {
        $contexto['excepcao'] = get_class($e);
        $contexto['local']    = basename($e->getFile()) . ':' . $e->getLine();

        self::escrever('ERRO', $evento, $e->getMessage(), $contexto);
    }

    private static function pasta(): string
    {
        return dirname(__DIR__) . '/logs';
    }

    private static function escrever(string $nivel, string $evento, string $mensagem, array $contexto): void
    {
        try {
            $uid = $contexto['id_utilizador'] ?? ($_SESSION['id_utilizador'] ?? null);
            unset($contexto['id_utilizador']);

            $canal = PHP_SAPI === 'cli' ? 'cli' : (defined('API_REQUEST') ? 'api' : 'web');
            $ip    = PHP_SAPI === 'cli' ? '-' : (string) ($_SERVER['REMOTE_ADDR'] ?? '-');

            if (PHP_SAPI !== 'cli' && !isset($contexto['url'])) {
                // Só o caminho: a query string pode conter dados sensíveis.
                $contexto['url'] = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
                $contexto['metodo'] = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
            }

            $json = $contexto === []
                ? ''
                : json_encode(
                    self::limpar($contexto),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
                );

            $linha = sprintf(
                "%s | %-5s | %s | %s | ip=%s uid=%s | %s | %s\n",
                date('c'),
                $nivel,
                $canal,
                self::texto($evento, 60),
                self::texto($ip, 45),
                $uid === null ? '-' : (string) (int) $uid,
                self::texto($mensagem),
                $json === false ? '' : $json
            );

            $ficheiro = self::pasta() . '/sistema.log';

            self::rodar($ficheiro);

            if (@file_put_contents($ficheiro, $linha, FILE_APPEND | LOCK_EX) === false) {
                error_log('[Log] Não foi possível escrever em ' . $ficheiro . ': ' . rtrim($linha));
            }
        } catch (Throwable $e) {
            error_log('[Log] Falha ao registar evento ' . $evento . ': ' . $e->getMessage());
        }
    }

    /** Texto numa só linha, sem caracteres de controlo e com tamanho limitado. */
    private static function texto(string $valor, int $max = self::MAX_TEXTO): string
    {
        $valor = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $valor);
        $valor = trim($valor);

        return mb_strlen($valor) > $max ? mb_substr($valor, 0, $max) . '…' : $valor;
    }

    /** Limpa o contexto: texto seguro e chaves sensíveis mascaradas. */
    private static function limpar(array $contexto, int $nivel = 0): array
    {
        $saida = [];

        foreach ($contexto as $chave => $valor) {
            $chave = (string) $chave;

            if (preg_match('/senha|password|palavra|token|authorization|cookie|secret|csrf/i', $chave)) {
                $saida[$chave] = '***';
            } elseif (is_array($valor)) {
                $saida[$chave] = $nivel < 2 ? self::limpar($valor, $nivel + 1) : '[...]';
            } elseif (is_string($valor)) {
                $saida[$chave] = self::texto($valor);
            } elseif (is_scalar($valor) || $valor === null) {
                $saida[$chave] = $valor;
            } else {
                $saida[$chave] = '[' . get_debug_type($valor) . ']';
            }
        }

        return $saida;
    }

    /** Roda o ficheiro quando passa do tamanho máximo: log -> log.1 -> log.2 ... */
    private static function rodar(string $ficheiro): void
    {
        clearstatcache(true, $ficheiro);

        if (!is_file($ficheiro) || (int) @filesize($ficheiro) < self::TAMANHO_MAXIMO) {
            return;
        }

        @unlink($ficheiro . '.' . self::COPIAS);

        for ($i = self::COPIAS - 1; $i >= 1; $i--) {
            if (is_file($ficheiro . '.' . $i)) {
                @rename($ficheiro . '.' . $i, $ficheiro . '.' . ($i + 1));
            }
        }

        @rename($ficheiro, $ficheiro . '.1');
    }
}
