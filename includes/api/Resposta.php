<?php
declare(strict_types=1);

/**
 * Respostas JSON da API. Todas terminam o pedido (never).
 *
 * Sucesso: {"dados": ..., "meta": {...}}
 * Erro:    {"erro": {"codigo": "...", "mensagem": "..."}}
 */
final class Resposta
{
    private const OPCOES_JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;

    public static function dados(mixed $dados, int $estado = 200, array $meta = []): never
    {
        $corpo = ['dados' => $dados];

        if ($meta !== []) {
            $corpo['meta'] = $meta;
        }

        self::enviar($estado, $corpo);
    }

    public static function erro(int $estado, string $codigo, string $mensagem): never
    {
        self::enviar($estado, ['erro' => ['codigo' => $codigo, 'mensagem' => $mensagem]]);
    }

    /** 204: pedido bem sucedido, sem corpo. */
    public static function semConteudo(): never
    {
        if (!headers_sent()) {
            http_response_code(204);
        }

        exit;
    }

    private static function enviar(int $estado, array $corpo): never
    {
        if (!headers_sent()) {
            http_response_code($estado);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode($corpo, self::OPCOES_JSON);
        exit;
    }
}
