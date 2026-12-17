<?php
declare(strict_types=1);

/** Recursos do paciente autenticado. Cada paciente só vê os seus dados. */
class ApiPacienteController extends ApiController
{
    private ?int $idPaciente = null;

    /** id_paciente da conta autenticada. */
    private function paciente(): int
    {
        if ($this->idPaciente === null) {
            $paciente = (new Paciente($this->pdo))->porUtilizador($this->idUtilizador());

            if ($paciente === null) {
                throw new ApiException(403, 'sem_registo', 'A tua conta não tem registo de paciente.');
            }

            $this->idPaciente = (int) $paciente['id_paciente'];
        }

        return $this->idPaciente;
    }

    /** GET /paciente/consultas */
    public function consultas(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista(
            (new Consulta($this->pdo))->doPaciente($this->paciente(), $limite, $offset),
            $limite,
            $pagina
        );
    }

    /** GET /paciente/consultas/{id} */
    public function consulta(int $id): never
    {
        $consulta = (new Consulta($this->pdo))->detalheDoPaciente($this->paciente(), $id)
            ?? throw new ApiException(404, 'nao_encontrado', 'Consulta não encontrada.');

        $consulta['registo_clinico'] = (new HistoricoClinico($this->pdo))->daConsulta($id);

        Resposta::dados($consulta);
    }

    /** GET /paciente/pedidos-consulta */
    public function pedidosConsulta(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista(
            (new PedidoConsulta($this->pdo))->doPaciente($this->paciente(), $limite, $offset),
            $limite,
            $pagina
        );
    }

    /** POST /paciente/pedidos-consulta */
    public function criarPedidoConsulta(): never
    {
        $id = (new PedidoConsulta($this->pdo))->criar($this->paciente(), $this->pedido->corpo());

        Resposta::dados(['id_pedido' => $id, 'estado' => 'Pendente'], 201);
    }

    /** GET /paciente/historico */
    public function historico(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista(
            (new HistoricoClinico($this->pdo))->doPaciente($this->paciente(), $limite, $offset),
            $limite,
            $pagina
        );
    }

    /** GET /paciente/facturas */
    public function facturas(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista(
            (new Factura($this->pdo))->doPaciente($this->paciente(), $limite, $offset),
            $limite,
            $pagina
        );
    }

    /** GET /paciente/facturas/{id} */
    public function factura(int $id): never
    {
        $modelo = new Factura($this->pdo);
        $factura = $modelo->obter($id);

        // Factura de outro paciente: responde como se não existisse.
        if ($factura === null || (int) $factura['id_paciente'] !== $this->paciente()) {
            throw new ApiException(404, 'nao_encontrado', 'Factura não encontrada.');
        }

        $pagamentos = new Pagamento($this->pdo);
        $totalPago = $pagamentos->totalPago($id);

        Resposta::dados([
            'id_factura'      => (int) $factura['id_factura'],
            'numero_factura'  => $factura['numero_factura'],
            'data_factura'    => $factura['data_factura'],
            'estado'          => $factura['estado'],
            'subtotal'        => $factura['subtotal'],
            'percentagem_iva' => $factura['percentagem_iva'],
            'valor_iva'       => $factura['valor_iva'],
            'total'           => $factura['total'],
            'total_pago'      => number_format($totalPago, 2, '.', ''),
            'saldo'           => number_format(max(0, Factura::saldo($factura['total'], $totalPago)), 2, '.', ''),
            'itens'           => (new ItemFactura($this->pdo))->daFactura($id),
            'pagamentos'      => array_map(static fn (array $p): array => [
                'id_pagamento'    => (int) $p['id_pagamento'],
                'valor_pago'      => $p['valor_pago'],
                'forma_pagamento' => $p['forma_pagamento'],
                'data_pagamento'  => $p['data_pagamento'],
            ], $pagamentos->daFactura($id)),
        ]);
    }

    /** GET /paciente/prescricoes */
    public function prescricoes(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista(
            (new Prescricao($this->pdo))->doPaciente($this->paciente(), $limite, $offset),
            $limite,
            $pagina
        );
    }

    /** GET /paciente/exames */
    public function exames(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista(
            (new PedidoExame($this->pdo))->doPaciente($this->paciente(), $limite, $offset),
            $limite,
            $pagina
        );
    }
}
