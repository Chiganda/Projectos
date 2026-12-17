<?php
declare(strict_types=1);

class ItemFactura extends Model
{
    public function daFactura(int $idFactura): array
    {
        return $this->todos(
            'SELECT descricao, quantidade, preco, subtotal
             FROM itens_factura
             WHERE id_factura = ?
             ORDER BY id_item ASC',
            [$idFactura]
        );
    }

    public function criar(int $idFactura, string $descricao, int $quantidade, string|float $preco): void
    {
        $this->pdo->prepare(
            'INSERT INTO itens_factura (id_factura, descricao, quantidade, preco)
             VALUES (?, ?, ?, ?)'
        )->execute([$idFactura, $descricao, $quantidade, $preco]);
    }

    /** Soma dos subtotais guardados na base de dados. */
    public function subtotal(int $idFactura): float
    {
        return round((float) $this->valor(
            'SELECT COALESCE(SUM(subtotal), 0) FROM itens_factura WHERE id_factura = ?',
            [$idFactura]
        ), 2);
    }
}
