<?php
declare(strict_types=1);

/**
 * Cria as notificações da aplicação (tabela `notificacoes`).
 *
 * As notificações são lidas pelo portal do paciente e pela aplicação móvel
 * (model Notificacao); este serviço é quem as cria quando acontece algo:
 *
 *   pedido de consulta  -> criado (recepção), aprovado / rejeitado (paciente)
 *   consulta            -> marcada, remarcada, cancelada (paciente e médico)
 *   exame               -> resultado validado (paciente e médico)
 *   prescrição          -> emitida (paciente)
 *   factura / pagamento -> emitida, pagamento recebido (paciente)
 *
 * Regra de ouro: uma notificação nunca pode impedir a operação que a originou.
 * Por isso os métodos de evento não lançam excepções: se algo falhar, o erro vai
 * para logs/sistema.log e a operação principal continua. Chamam-se SEMPRE depois
 * do commit da operação, para nunca avisar alguém de algo que acabou revertido.
 *
 * Uso:
 *   (new NotificacaoService($pdo))->consultaMarcada($idConsulta);
 */
final class NotificacaoService
{
    public function __construct(private PDO $pdo)
    {
    }

    /* ------------------------------------------------------------------
     | Pedidos de consulta
     ------------------------------------------------------------------ */

    /** Novo pedido do paciente: avisa a recepção. */
    public function pedidoConsultaCriado(int $idPaciente, int $idEspecialidade, string $dataPreferida): void
    {
        $this->executar('notificacao.pedido_criado', function () use ($idPaciente, $idEspecialidade, $dataPreferida): void {
            $paciente = $this->valor(
                'SELECT u.nome FROM pacientes p
                 INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
                 WHERE p.id_paciente = ?',
                [$idPaciente]
            );

            if ($paciente === null) {
                return;
            }

            $especialidade = (string) ($this->valor(
                'SELECT nome FROM especialidades WHERE id_especialidade = ?',
                [$idEspecialidade]
            ) ?? 'consulta');

            $this->enviarVarios(
                $this->utilizadoresDoPerfil(PERFIL_RECEPCIONISTA),
                sprintf(
                    'Novo pedido de consulta de %s (%s) para %s.',
                    $paciente,
                    $especialidade,
                    self::data($dataPreferida)
                )
            );
        });
    }

    /** Pedido aprovado: avisa o paciente e o médico da consulta criada. */
    public function pedidoConsultaAprovado(int $idPedido): void
    {
        $this->executar('notificacao.pedido_aprovado', function () use ($idPedido): void {
            $idConsulta = $this->valor(
                'SELECT id_consulta FROM pedidos_consulta WHERE id_pedido = ?',
                [$idPedido]
            );

            $consulta = $idConsulta === null ? null : $this->consulta((int) $idConsulta);

            if ($consulta === null) {
                return;
            }

            $quando = self::quando($consulta);

            $this->enviar(
                (int) $consulta['uid_paciente'],
                sprintf('O teu pedido de consulta foi aprovado. Consulta marcada para %s com %s.', $quando, $consulta['medico'])
            );

            $this->enviar(
                (int) $consulta['uid_medico'],
                sprintf('Nova consulta marcada com o paciente %s para %s.', $consulta['paciente'], $quando)
            );
        });
    }

    /** Pedido rejeitado: avisa o paciente (com o motivo, se a recepção o indicou). */
    public function pedidoConsultaRejeitado(int $idPedido): void
    {
        $this->executar('notificacao.pedido_rejeitado', function () use ($idPedido): void {
            $pedido = $this->um(
                'SELECT u.id_utilizador, pc.data_preferida, pc.observacoes_recepcao, e.nome AS especialidade
                 FROM pedidos_consulta pc
                 INNER JOIN pacientes p ON p.id_paciente = pc.id_paciente
                 INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
                 INNER JOIN especialidades e ON e.id_especialidade = pc.id_especialidade
                 WHERE pc.id_pedido = ?',
                [$idPedido]
            );

            if ($pedido === null) {
                return;
            }

            $mensagem = sprintf(
                'O teu pedido de consulta de %s para %s não foi aceite.',
                $pedido['especialidade'],
                self::data((string) $pedido['data_preferida'])
            );

            $motivo = trim((string) ($pedido['observacoes_recepcao'] ?? ''));

            if ($motivo !== '') {
                $mensagem .= ' Motivo: ' . $motivo;
            }

            $this->enviar((int) $pedido['id_utilizador'], $mensagem);
        });
    }

    /* ------------------------------------------------------------------
     | Consultas
     ------------------------------------------------------------------ */

    public function consultaMarcada(int $idConsulta): void
    {
        $this->executar('notificacao.consulta_marcada', function () use ($idConsulta): void {
            $this->avisarConsulta(
                $idConsulta,
                'Consulta marcada para %s com %s.',
                'Nova consulta marcada com o paciente %s para %s.'
            );
        });
    }

    public function consultaRemarcada(int $idConsulta): void
    {
        $this->executar('notificacao.consulta_remarcada', function () use ($idConsulta): void {
            $this->avisarConsulta(
                $idConsulta,
                'A tua consulta foi remarcada para %s com %s.',
                'A consulta com o paciente %s foi remarcada para %s.'
            );
        });
    }

    public function consultaCancelada(int $idConsulta): void
    {
        $this->executar('notificacao.consulta_cancelada', function () use ($idConsulta): void {
            $this->avisarConsulta(
                $idConsulta,
                'A tua consulta de %s com %s foi cancelada.',
                'A consulta com o paciente %s de %s foi cancelada.'
            );
        });
    }

    /* ------------------------------------------------------------------
     | Exames, prescrições, facturas
     ------------------------------------------------------------------ */

    /** Resultado validado: o paciente e o médico que pediu o exame ficam a saber. */
    public function exameValidado(int $idPedidoExame): void
    {
        $this->executar('notificacao.exame_validado', function () use ($idPedidoExame): void {
            $exame = $this->um(
                'SELECT tipo_exame, id_consulta FROM pedidos_exames WHERE id_pedido = ?',
                [$idPedidoExame]
            );

            $consulta = $exame === null ? null : $this->consulta((int) $exame['id_consulta']);

            if ($exame === null || $consulta === null) {
                return;
            }

            $this->enviar(
                (int) $consulta['uid_paciente'],
                sprintf('O resultado do teu exame "%s" já está disponível.', $exame['tipo_exame'])
            );

            $this->enviar(
                (int) $consulta['uid_medico'],
                sprintf('O resultado do exame "%s" do paciente %s foi validado.', $exame['tipo_exame'], $consulta['paciente'])
            );
        });
    }

    public function prescricaoEmitida(int $idPrescricao): void
    {
        $this->executar('notificacao.prescricao_emitida', function () use ($idPrescricao): void {
            $idConsulta = $this->valor(
                'SELECT id_consulta FROM prescricoes WHERE id_prescricao = ?',
                [$idPrescricao]
            );

            $consulta = $idConsulta === null ? null : $this->consulta((int) $idConsulta);

            if ($consulta === null) {
                return;
            }

            $this->enviar(
                (int) $consulta['uid_paciente'],
                sprintf(
                    'Foi emitida uma nova prescrição pela consulta de %s com %s.',
                    self::data((string) $consulta['data_consulta']),
                    $consulta['medico']
                )
            );
        });
    }

    public function facturaEmitida(int $idFactura): void
    {
        $this->executar('notificacao.factura_emitida', function () use ($idFactura): void {
            $factura = $this->um(
                'SELECT u.id_utilizador, f.numero_factura, f.total
                 FROM facturas f
                 INNER JOIN pacientes p ON p.id_paciente = f.id_paciente
                 INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
                 WHERE f.id_factura = ?',
                [$idFactura]
            );

            if ($factura === null) {
                return;
            }

            $this->enviar(
                (int) $factura['id_utilizador'],
                sprintf(
                    'Foi emitida a factura %s no valor de %s.',
                    $factura['numero_factura'],
                    self::dinheiro($factura['total'])
                )
            );
        });
    }

    public function pagamentoRegistado(int $idPagamento): void
    {
        $this->executar('notificacao.pagamento_registado', function () use ($idPagamento): void {
            $pagamento = $this->um(
                'SELECT u.id_utilizador, pg.valor_pago, f.numero_factura, f.estado
                 FROM pagamentos pg
                 INNER JOIN facturas f ON f.id_factura = pg.id_factura
                 INNER JOIN pacientes p ON p.id_paciente = f.id_paciente
                 INNER JOIN utilizadores u ON u.id_utilizador = p.id_utilizador
                 WHERE pg.id_pagamento = ?',
                [$idPagamento]
            );

            if ($pagamento === null) {
                return;
            }

            $this->enviar(
                (int) $pagamento['id_utilizador'],
                sprintf(
                    'Recebemos o pagamento de %s da factura %s (estado: %s).',
                    self::dinheiro($pagamento['valor_pago']),
                    $pagamento['numero_factura'],
                    mb_strtolower((string) $pagamento['estado'], 'UTF-8')
                )
            );
        });
    }

    /* ------------------------------------------------------------------
     | Envio genérico (para usar noutros sítios)
     ------------------------------------------------------------------ */

    /**
     * Cria uma notificação para um utilizador activo. Devolve false se o
     * utilizador não existir/estiver removido ou se a gravação falhar.
     */
    public function enviar(int $idUtilizador, string $mensagem): bool
    {
        return $this->enviarVarios([$idUtilizador], $mensagem) > 0;
    }

    /**
     * Cria a mesma notificação para vários utilizadores (sem repetir nem
     * incluir utilizadores removidos). Devolve quantas foram criadas.
     *
     * @param int[] $idsUtilizadores
     */
    public function enviarVarios(array $idsUtilizadores, string $mensagem): int
    {
        $mensagem = trim($mensagem);
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsUtilizadores), static fn (int $id): bool => $id > 0)));

        if ($mensagem === '' || $ids === []) {
            return 0;
        }

        try {
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            $activos = $this->todos(
                "SELECT id_utilizador FROM utilizadores WHERE deleted_at IS NULL AND id_utilizador IN ($marcas)",
                $ids
            );

            $inserir = $this->pdo->prepare('INSERT INTO notificacoes (id_utilizador, mensagem) VALUES (?, ?)');
            $criadas = 0;

            foreach ($activos as $linha) {
                $inserir->execute([(int) $linha['id_utilizador'], $mensagem]);
                $criadas++;
            }

            return $criadas;
        } catch (Throwable $e) {
            Log::excepcao('notificacao.falha_envio', $e, ['destinatarios' => count($ids)]);

            return 0;
        }
    }

    /* ------------------------------------------------------------------
     | Internos
     ------------------------------------------------------------------ */

    /** Corre um evento garantindo que nenhuma falha sobe para a operação principal. */
    private function executar(string $evento, callable $accao): void
    {
        try {
            $accao();
        } catch (Throwable $e) {
            Log::excepcao($evento, $e);
        }
    }

    /**
     * Avisa paciente e médico de uma consulta.
     * Os modelos recebem (data/hora, médico) para o paciente e (paciente, data/hora) para o médico.
     */
    private function avisarConsulta(int $idConsulta, string $modeloPaciente, string $modeloMedico): void
    {
        $consulta = $this->consulta($idConsulta);

        if ($consulta === null) {
            return;
        }

        $quando = self::quando($consulta);

        $this->enviar((int) $consulta['uid_paciente'], sprintf($modeloPaciente, $quando, $consulta['medico']));
        $this->enviar((int) $consulta['uid_medico'], sprintf($modeloMedico, $consulta['paciente'], $quando));
    }

    /** Consulta com os utilizadores (e nomes) do paciente e do médico. */
    private function consulta(int $idConsulta): ?array
    {
        return $this->um(
            'SELECT c.id_consulta, c.data_consulta, c.hora,
                    up.id_utilizador AS uid_paciente, up.nome AS paciente,
                    um.id_utilizador AS uid_medico,   um.nome AS medico
             FROM consultas c
             INNER JOIN pacientes p   ON p.id_paciente = c.id_paciente
             INNER JOIN utilizadores up ON up.id_utilizador = p.id_utilizador
             INNER JOIN medicos m     ON m.id_medico = c.id_medico
             INNER JOIN utilizadores um ON um.id_utilizador = m.id_utilizador
             WHERE c.id_consulta = ?',
            [$idConsulta]
        );
    }

    /** @return int[] */
    private function utilizadoresDoPerfil(string $nomePerfil): array
    {
        $linhas = $this->todos(
            'SELECT u.id_utilizador
             FROM utilizadores u
             INNER JOIN perfis pf ON pf.id_perfil = u.id_perfil
             WHERE pf.nome = ? AND u.deleted_at IS NULL',
            [$nomePerfil]
        );

        return array_map(static fn (array $l): int => (int) $l['id_utilizador'], $linhas);
    }

    private function todos(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function um(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $linha = $stmt->fetch(PDO::FETCH_ASSOC);

        return $linha === false ? null : $linha;
    }

    private function valor(string $sql, array $params = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $valor = $stmt->fetchColumn();

        return $valor === false ? null : $valor;
    }

    /** AAAA-MM-DD -> DD/MM/AAAA (devolve o texto original se não for uma data). */
    private static function data(string $data): string
    {
        $objecto = DateTime::createFromFormat('!Y-m-d', substr($data, 0, 10));

        return $objecto ? $objecto->format('d/m/Y') : $data;
    }

    /** "DD/MM/AAAA às HH:MM" a partir de uma linha com data_consulta e hora. */
    private static function quando(array $consulta): string
    {
        return self::data((string) $consulta['data_consulta']) . ' às ' . substr((string) $consulta['hora'], 0, 5);
    }

    private static function dinheiro(float|int|string $valor): string
    {
        return number_format((float) $valor, 2, ',', '.') . ' MT';
    }
}
