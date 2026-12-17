<?php
declare(strict_types=1);

class FacturaController extends Controller
{
    /** Página de facturas: emitir uma factura (POST) e listar as emitidas. */
    public function index(): array
    {
        $modelo = new Factura($this->pdo);

        [$mensagem, $tipoMensagem] = $this->mensagemGuardada();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                csrf_validate();

                if (($_POST['acao'] ?? '') !== 'criar') {
                    throw new DomainException('Operação inválida.');
                }

                $idPaciente = filter_var($_POST['id_paciente'] ?? null, FILTER_VALIDATE_INT);

                $idConsulta = !empty($_POST['id_consulta'])
                    ? filter_var($_POST['id_consulta'], FILTER_VALIDATE_INT)
                    : null;

                if ($idConsulta === false) {
                    throw new DomainException('A consulta seleccionada é inválida.');
                }

                $servicos = $_POST['servicos'] ?? [];

                // A validação das regras e a gravação são feitas pelo model.
                $idFactura = $modelo->emitir(
                    (int) $idPaciente,
                    $idConsulta,
                    is_array($servicos) ? $servicos : []
                );

                (new NotificacaoService($this->pdo))->facturaEmitida($idFactura);

                flash_set('sucesso', 'Factura emitida com sucesso!');
                $this->redirecionar('facturas.php');
            } catch (Throwable $erro) {
                $mensagem = $this->mensagemDeErro(
                    $erro,
                    'Ocorreu um erro na base de dados ao emitir a factura.',
                    'Erro ao emitir factura: '
                );
                $tipoMensagem = 'danger';
            }
        }

        $dados = [
            'pacientes' => [],
            'consultas' => [],
            'servicos'  => [],
            'facturas'  => [],
            'ivaActual' => false,
        ];

        try {
            $dados['pacientes'] = (new Paciente($this->pdo))->activos();
            $dados['consultas'] = $modelo->consultasPorFacturar();
            $dados['servicos'] = (new Servico($this->pdo))->activos();
            $dados['ivaActual'] = (new Iva($this->pdo))->actual() ?? false;
            $dados['facturas'] = $modelo->listar();
        } catch (PDOException $erro) {
            error_log('Erro ao carregar facturas: ' . $erro->getMessage());

            $mensagem = 'Não foi possível carregar todos os dados das facturas.';
            $tipoMensagem = 'danger';
        }

        return $dados + ['mensagem' => $mensagem, 'tipoMensagem' => $tipoMensagem];
    }

    /** Detalhes de uma factura (?id=N) e registo de pagamentos (POST). */
    public function ver(): array
    {
        $modelo = new Factura($this->pdo);
        $modeloPagamento = new Pagamento($this->pdo);

        $mensagem = '';
        $tipoMensagem = 'success';
        $idFactura = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $idFacturaPost = filter_input(INPUT_POST, 'id_factura', FILTER_VALIDATE_INT);

            try {
                csrf_validate();

                (new PagamentoController($this->pdo, $this->area))
                    ->registar((int) $idFacturaPost, $_POST);

                $this->redirecionar('detalhes_fatura.php?id=' . (int) $idFacturaPost);
            } catch (Throwable $erro) {
                $mensagem = $this->mensagemDeErro(
                    $erro,
                    'Não foi possível registar o pagamento. Verifique os dados e tente novamente.',
                    'Erro ao registar pagamento: '
                );
                $tipoMensagem = 'danger';
                $idFactura = $idFacturaPost ?? $idFactura;
            }
        }

        // Mensagem guardada antes do redirect.
        [$guardada, $tipoGuardado] = $this->mensagemGuardada();

        if ($guardada !== '') {
            $mensagem = $guardada;
            $tipoMensagem = $tipoGuardado;
        }

        $factura = null;
        $itens = [];
        $pagamentos = [];
        $totalPago = 0;
        $saldo = 0;

        if ($idFactura && $idFactura > 0) {
            $factura = $modelo->obter($idFactura);

            if ($factura) {
                $itens = (new ItemFactura($this->pdo))->daFactura($idFactura);
                $pagamentos = $modeloPagamento->daFactura($idFactura);
                $totalPago = $modeloPagamento->totalPago($idFactura);
                $saldo = Factura::saldo($factura['total'], $totalPago);
            }
        }

        return compact('mensagem', 'tipoMensagem', 'factura', 'itens', 'pagamentos', 'totalPago', 'saldo');
    }
}
