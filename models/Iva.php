<?php
declare(strict_types=1);

class Iva extends Model
{
    /** Percentagem de IVA em vigor na data indicada (hoje, por omissão). */
    public function actual(?string $data = null): ?string
    {
        $valor = $this->valor(
            'SELECT percentagem
             FROM configuracao_iva
             WHERE activo = 1 AND data_inicio <= ?
             ORDER BY data_inicio DESC, id DESC
             LIMIT 1',
            [$data ?? date('Y-m-d')]
        );

        return $valor === null ? null : (string) $valor;
    }
}
