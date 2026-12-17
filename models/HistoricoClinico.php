<?php
declare(strict_types=1);

class HistoricoClinico extends Model
{
    private const CAMPOS_PUBLICOS = 'hc.id_historico, hc.peso, hc.altura, hc.temperatura, hc.pressao,
                    hc.diagnostico, hc.tratamento, hc.observacoes';

    /** Registos clínicos das consultas do paciente. */
    public function doPaciente(int $idPaciente, int $limite, int $offset): array
    {
        return $this->todos(
            'SELECT ' . self::CAMPOS_PUBLICOS . ',
                    c.id_consulta, c.data_consulta, c.hora, c.estado,
                    u.nome AS medico, e.nome AS especialidade
             FROM historico_clinico hc
             INNER JOIN consultas c ON c.id_consulta = hc.id_consulta
             INNER JOIN medicos m ON m.id_medico = c.id_medico
             INNER JOIN utilizadores u ON u.id_utilizador = m.id_utilizador
             INNER JOIN especialidades e ON e.id_especialidade = m.id_especialidade
             WHERE c.id_paciente = ?
             ORDER BY c.data_consulta DESC, c.hora DESC
             LIMIT ' . $limite . ' OFFSET ' . $offset,
            [$idPaciente]
        );
    }

    public function daConsulta(int $idConsulta): ?array
    {
        return $this->um(
            'SELECT ' . self::CAMPOS_PUBLICOS . ' FROM historico_clinico hc WHERE hc.id_consulta = ? LIMIT 1',
            [$idConsulta]
        );
    }

    /**
     * Guarda o registo clínico de uma consulta e, se $concluir for true,
     * marca a consulta como concluída. $consulta vem de Consulta::detalheDoMedico().
     *
     * @throws DomainException se alguma regra de negócio falhar
     */
    public function registar(array $consulta, int $idMedico, array $dados, bool $concluir): void
    {
        if ($consulta['estado'] === 'Cancelada') {
            throw new DomainException('Não é possível registar informações numa consulta cancelada.');
        }

        // Registo clínico fechado: depois de concluída, já não se altera.
        if ($consulta['estado'] === 'Concluída') {
            throw new DomainException('Esta consulta já foi concluída: o registo clínico não pode ser alterado.');
        }

        $peso = $this->numero($dados['peso'] ?? null, 0.5, 500, 'peso');
        $altura = $this->numero($dados['altura'] ?? null, 0.3, 2.5, 'altura');
        $temperatura = $this->numero($dados['temperatura'] ?? null, 30, 45, 'temperatura');

        $pressao = trim((string) ($dados['pressao'] ?? ''));
        $diagnostico = trim((string) ($dados['diagnostico'] ?? ''));
        $tratamento = trim((string) ($dados['tratamento'] ?? ''));
        $observacoes = trim((string) ($dados['observacoes'] ?? ''));

        if (strlen($pressao) > 20) {
            throw new DomainException('O campo pressão arterial excede o limite permitido.');
        }

        if ($diagnostico === '' && $tratamento === '' && $observacoes === '') {
            throw new DomainException('Preenche pelo menos um campo clínico: diagnóstico, tratamento ou observações.');
        }

        if ($concluir && $consulta['data_consulta'] > date('Y-m-d')) {
            throw new DomainException('Não é possível concluir uma consulta que ainda não se realizou.');
        }

        $idConsulta = (int) $consulta['id_consulta'];

        $this->pdo->beginTransaction();

        try {
            $this->pdo->prepare(
                'INSERT INTO historico_clinico
                    (id_consulta, peso, altura, temperatura, pressao, diagnostico, tratamento, observacoes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    peso = VALUES(peso), altura = VALUES(altura), temperatura = VALUES(temperatura),
                    pressao = VALUES(pressao), diagnostico = VALUES(diagnostico),
                    tratamento = VALUES(tratamento), observacoes = VALUES(observacoes)'
            )->execute([
                $idConsulta,
                $peso,
                $altura,
                $temperatura,
                $pressao !== '' ? $pressao : null,
                $diagnostico !== '' ? $diagnostico : null,
                $tratamento !== '' ? $tratamento : null,
                $observacoes !== '' ? $observacoes : null,
            ]);

            if ($concluir) {
                $stmt = $this->pdo->prepare(
                    "UPDATE consultas SET estado = 'Concluída'
                     WHERE id_consulta = ? AND id_medico = ? AND estado <> 'Cancelada'"
                );
                $stmt->execute([$idConsulta, $idMedico]);

                if ($stmt->rowCount() !== 1) {
                    throw new DomainException('Não foi possível concluir a consulta.');
                }
            }

            $this->pdo->commit();
        } catch (Throwable $erro) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $erro;
        }
    }

    /** Número opcional entre $minimo e $maximo, com até 2 casas decimais. */
    private function numero(mixed $valor, float $minimo, float $maximo, string $campo): ?float
    {
        if ($valor === null || trim((string) $valor) === '') {
            return null;
        }

        $texto = str_replace(',', '.', trim((string) $valor));

        if (!preg_match('/^\d+(\.\d{1,2})?$/', $texto)) {
            throw new DomainException("O campo {$campo} deve conter um número válido.");
        }

        $numero = (float) $texto;

        if ($numero < $minimo || $numero > $maximo) {
            throw new DomainException("O valor indicado para {$campo} é inválido.");
        }

        return $numero;
    }
}
