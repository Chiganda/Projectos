<?php
declare(strict_types=1);

/** Recursos do médico autenticado. Cada médico só vê as suas consultas e pacientes. */
class ApiMedicoController extends ApiController
{
    private ?int $idMedico = null;

    /** id_medico da conta autenticada. */
    private function medico(): int
    {
        if ($this->idMedico === null) {
            $medico = (new Medico($this->pdo))->porUtilizador($this->idUtilizador());

            if ($medico === null) {
                throw new ApiException(403, 'sem_registo', 'A tua conta não tem registo de médico.');
            }

            $this->idMedico = (int) $medico['id_medico'];
        }

        return $this->idMedico;
    }

    /** GET /medico/agenda?data=AAAA-MM-DD (hoje por omissão) */
    public function agenda(): never
    {
        $data = $this->pedido->query('data', date('Y-m-d'));

        if (!Consulta::dataValida($data)) {
            throw new ApiException(422, 'validacao', 'Data inválida (usa AAAA-MM-DD).');
        }

        Resposta::dados((new Consulta($this->pdo))->agendaDoMedico($this->medico(), $data), 200, ['data' => $data]);
    }

    /** GET /medico/consultas?estado=&data_inicio=&data_fim= */
    public function consultas(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $filtros = [
            'estado'      => $this->pedido->query('estado', ''),
            'data_inicio' => $this->pedido->query('data_inicio', ''),
            'data_fim'    => $this->pedido->query('data_fim', ''),
        ];

        $this->lista(
            (new Consulta($this->pdo))->doMedico($this->medico(), $filtros, $limite, $offset),
            $limite,
            $pagina
        );
    }

    /** GET /medico/consultas/{id} */
    public function consulta(int $id): never
    {
        Resposta::dados($this->consultaComRegisto($id));
    }

    /**
     * PUT /medico/consultas/{id}/registo-clinico
     * {"peso": 70, "altura": 1.75, "temperatura": 36.5, "pressao": "120/80",
     *  "diagnostico": "...", "tratamento": "...", "observacoes": "...", "concluir": false}
     */
    public function guardarRegisto(int $id): never
    {
        $consulta = (new Consulta($this->pdo))->detalheDoMedico($this->medico(), $id)
            ?? throw new ApiException(404, 'nao_encontrado', 'Consulta não encontrada ou sem autorização de acesso.');

        $corpo = $this->pedido->corpo();

        (new HistoricoClinico($this->pdo))->registar(
            $consulta,
            $this->medico(),
            $corpo,
            filter_var($corpo['concluir'] ?? false, FILTER_VALIDATE_BOOLEAN)
        );

        Resposta::dados($this->consultaComRegisto($id));
    }

    /** GET /medico/pacientes */
    public function pacientes(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista((new Medico($this->pdo))->pacientes($this->medico(), $limite, $offset), $limite, $pagina);
    }

    /** GET /medico/prescricoes */
    public function prescricoes(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista((new Prescricao($this->pdo))->doMedico($this->medico(), $limite, $offset), $limite, $pagina);
    }

    /** GET /medico/exames */
    public function exames(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();

        $this->lista((new PedidoExame($this->pdo))->doMedico($this->medico(), $limite, $offset), $limite, $pagina);
    }

    private function consultaComRegisto(int $id): array
    {
        $consulta = (new Consulta($this->pdo))->detalheDoMedico($this->medico(), $id)
            ?? throw new ApiException(404, 'nao_encontrado', 'Consulta não encontrada ou sem autorização de acesso.');

        $consulta['registo_clinico'] = (new HistoricoClinico($this->pdo))->daConsulta($id);

        return $consulta;
    }
}
