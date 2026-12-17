<?php
declare(strict_types=1);

class PagamentoController extends Controller
{
    /**
     * Regista um pagamento a partir dos dados do formulário.
     * Guarda a mensagem de sucesso e avisa o paciente; os erros sobem como excepção.
     */
    public function registar(int $idFactura, array $dados): void
    {
        // Aceita 10.499,86 | 10499,86 | 10499.86 | 10499.
        // Rejeita formatos ambíguos como 10.499 (seria 10,50 ou 10 499?).
        $valor = ler_valor_monetario((string) ($dados['valor_pago'] ?? ''));

        $idPagamento = (new Pagamento($this->pdo))->registar(
            $idFactura,
            (float) ($valor ?? 0),
            trim((string) ($dados['forma_pagamento'] ?? '')),
            trim((string) ($dados['observacoes'] ?? '')),
            (int) utilizador_actual_id()
        );

        (new NotificacaoService($this->pdo))->pagamentoRegistado($idPagamento);

        flash_set(
            'sucesso',
            'Pagamento de ' . number_format((float) $valor, 2, ',', '.') . ' MT registado com sucesso.'
        );
    }

    /** Lista de pagamentos com filtros (pesquisa, forma, datas). */
    public function index(): array
    {
        [$filtros, $erro] = Pagamento::filtrosDe($_GET);

        $resultado = ['itens' => [], 'quantidade' => 0, 'total' => 0.0];

        if ($erro === '') {
            try {
                $resultado = (new Pagamento($this->pdo))->pesquisar($filtros);
            } catch (PDOException $e) {
                error_log('Erro ao consultar pagamentos: ' . $e->getMessage());

                $erro = 'Não foi possível carregar os pagamentos. Tente novamente.';
            }
        }

        return [
            'erro'             => $erro,
            'pagamentos'       => $resultado['itens'],
            'quantidade'       => $resultado['quantidade'],
            'totalRecebido'    => $resultado['total'],
            'formasPermitidas' => Pagamento::FORMAS,
            'pesquisa'         => $filtros['pesquisa'],
            'formaPagamento'   => $filtros['forma_pagamento'],
            'dataInicio'       => $filtros['data_inicio'],
            'dataFim'          => $filtros['data_fim'],
        ];
    }

    /** Recibos: um recibo (?id=N) ou a lista de recibos com filtros. */
    public function recibos(): array
    {
        $idPagamento = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        $visualizar = $idPagamento !== null && $idPagamento !== false && $idPagamento > 0;

        [$filtros, $erroFiltros] = Pagamento::filtrosDe($_GET);

        $erro = '';
        $recibo = null;
        $recibos = [];
        $modelo = new Pagamento($this->pdo);

        try {
            if ($visualizar) {
                $recibo = $modelo->recibo($idPagamento);

                if ($recibo === null) {
                    $erro = 'O recibo solicitado não foi encontrado.';
                }
            } else {
                $erro = $erroFiltros;

                if ($erro === '') {
                    $recibos = $modelo->pesquisar($filtros)['itens'];
                }
            }
        } catch (PDOException $e) {
            error_log('Erro ao consultar recibos: ' . $e->getMessage());

            $erro = $visualizar
                ? 'Não foi possível carregar o recibo.'
                : 'Não foi possível carregar os recibos.';
        }

        return [
            'visualizarRecibo' => $visualizar,
            'erro'             => $erro,
            'recibo'           => $recibo,
            'recibos'          => $recibos,
            'formasPermitidas' => Pagamento::FORMAS,
            'pesquisa'         => $filtros['pesquisa'],
            'formaPagamento'   => $filtros['forma_pagamento'],
            'dataInicio'       => $filtros['data_inicio'],
            'dataFim'          => $filtros['data_fim'],
        ];
    }
}
