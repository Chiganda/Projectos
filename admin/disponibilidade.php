<?php
require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$pageTitle = 'Disponibilidade dos Médicos';

$mensagem = '';
$tipoMensagem = 'success';

$medicos = [];
$disponibilidades = [];

$dias = [
    'Segunda', 'Terça', 'Quarta', 'Quinta',
    'Sexta', 'Sábado', 'Domingo'
];

$idEdicao = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
$registoEdicao = null;

try {
    // Guardar ou actualizar disponibilidade
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_validate();

        $acao = $_POST['acao'] ?? '';

        if ($acao === 'guardar') {
            $id = filter_input(INPUT_POST, 'id_disponibilidade', FILTER_VALIDATE_INT);
            $idMedico = filter_input(INPUT_POST, 'id_medico', FILTER_VALIDATE_INT);
            $dia = trim($_POST['dia_semana'] ?? '');
            $inicio = trim($_POST['hora_inicio'] ?? '');
            $fim = trim($_POST['hora_fim'] ?? '');

            if (!$idMedico || !in_array($dia, $dias, true)) {
                throw new RuntimeException('Preencha correctamente o médico e o dia.');
            }

            if (!preg_match('/^\d{2}:\d{2}$/', $inicio) ||
                !preg_match('/^\d{2}:\d{2}$/', $fim)) {
                throw new RuntimeException('Indique horários válidos.');
            }

            if ($inicio >= $fim) {
                throw new RuntimeException('A hora final deve ser posterior à hora inicial.');
            }

            // Confirmar se o médico existe e está activo
            $stmt = $pdo->prepare("
                SELECT id_medico
                FROM medicos
                WHERE id_medico = ?
                  AND deleted_at IS NULL
            ");
            $stmt->execute([$idMedico]);

            if (!$stmt->fetch()) {
                throw new RuntimeException('Médico não encontrado ou inactivo.');
            }

            // Impedir horários sobrepostos para o mesmo médico e dia.
            $stmt = $pdo->prepare("
                SELECT 1
                FROM disponibilidade_medicos
                WHERE id_medico = ?
                  AND dia_semana = ?
                  AND hora_inicio < ?
                  AND hora_fim > ?
                  AND id_disponibilidade <> ?
                LIMIT 1
            ");
            $stmt->execute([$idMedico, $dia, $fim, $inicio, (int) $id]);

            if ($stmt->fetchColumn()) {
                throw new RuntimeException(
                    'Este horário sobrepõe-se a outro já registado para o médico nesse dia.'
                );
            }

            if ($id) {
                $stmt = $pdo->prepare("
                    UPDATE disponibilidade_medicos
                    SET id_medico = ?,
                        dia_semana = ?,
                        hora_inicio = ?,
                        hora_fim = ?
                    WHERE id_disponibilidade = ?
                ");

                $stmt->execute([
                    $idMedico, $dia, $inicio, $fim, $id
                ]);

                $mensagem = 'Disponibilidade actualizada com sucesso.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO disponibilidade_medicos
                    (id_medico, dia_semana, hora_inicio, hora_fim)
                    VALUES (?, ?, ?, ?)
                ");

                $stmt->execute([
                    $idMedico, $dia, $inicio, $fim
                ]);

                $mensagem = 'Disponibilidade registada com sucesso.';
            }
        }

        // Eliminar disponibilidade
        elseif ($acao === 'eliminar') {
            $id = filter_input(INPUT_POST, 'id_disponibilidade', FILTER_VALIDATE_INT);

            if (!$id) {
                throw new RuntimeException('Registo inválido.');
            }

            // Validar dependências: não eliminar horários com consultas futuras.
            $stmt = $pdo->prepare("
                SELECT id_medico, dia_semana, hora_inicio, hora_fim
                FROM disponibilidade_medicos
                WHERE id_disponibilidade = ?
            ");
            $stmt->execute([$id]);
            $horario = $stmt->fetch();

            if (!$horario) {
                throw new RuntimeException('Horário não encontrado.');
            }

            // DAYOFWEEK(): 1 = domingo ... 7 = sábado.
            $diasMysql = [
                'Domingo' => 1, 'Segunda' => 2, 'Terça' => 3, 'Quarta' => 4,
                'Quinta' => 5, 'Sexta' => 6, 'Sábado' => 7
            ];

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM consultas
                WHERE id_medico = ?
                  AND estado IN ('Marcada', 'Remarcada')
                  AND data_consulta >= CURDATE()
                  AND DAYOFWEEK(data_consulta) = ?
                  AND hora >= ?
                  AND hora < ?
            ");
            $stmt->execute([
                $horario['id_medico'],
                $diasMysql[$horario['dia_semana']] ?? 0,
                $horario['hora_inicio'],
                $horario['hora_fim']
            ]);

            $futuras = (int) $stmt->fetchColumn();

            if ($futuras > 0) {
                throw new RuntimeException(
                    'Não é possível eliminar: existem ' . $futuras
                    . ' consulta(s) futura(s) marcada(s) neste horário. Remarque ou cancele-as primeiro.'
                );
            }

            $stmt = $pdo->prepare("
                DELETE FROM disponibilidade_medicos
                WHERE id_disponibilidade = ?
            ");
            $stmt->execute([$id]);

            $mensagem = 'Disponibilidade eliminada com sucesso.';
        }

        flash_set('sucesso', $mensagem);
        redirect('admin/disponibilidade.php');
    }

    $flash = flash_get();

    if ($flash !== null) {
        $mensagem = $flash['mensagem'];
    }

    // Médicos activos
   $stmt = $pdo->query("
    SELECT
        m.id_medico,
        u.nome,
        e.nome AS nome_especialidade
    FROM medicos m
    INNER JOIN utilizadores u
        ON u.id_utilizador = m.id_utilizador
    LEFT JOIN especialidades e
        ON e.id_especialidade = m.id_especialidade
    WHERE m.deleted_at IS NULL
      AND u.deleted_at IS NULL
    ORDER BY u.nome
");
$medicos = $stmt->fetchAll();

    // Carregar registo para edição
    if ($idEdicao) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM disponibilidade_medicos
            WHERE id_disponibilidade = ?
        ");
        $stmt->execute([$idEdicao]);
        $registoEdicao = $stmt->fetch();

        if (!$registoEdicao) {
            $mensagem = 'Registo de disponibilidade não encontrado.';
            $tipoMensagem = 'error';
        }
    }


// Listagem geral
$stmt = $pdo->query("
    SELECT
        d.*,
        u.nome,
        e.nome AS nome_especialidade
    FROM disponibilidade_medicos d
    INNER JOIN medicos m
        ON m.id_medico = d.id_medico
    INNER JOIN utilizadores u
        ON u.id_utilizador = m.id_utilizador
    LEFT JOIN especialidades e
        ON e.id_especialidade = m.id_especialidade
    WHERE m.deleted_at IS NULL
    ORDER BY u.nome,
        FIELD(d.dia_semana,
            'Segunda', 'Terça', 'Quarta',
            'Quinta', 'Sexta', 'Sábado', 'Domingo'
        ),
        d.hora_inicio
");

$disponibilidades = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log($e->getMessage());

    $mensagem = 'Não foi possível executar a operação. Verifique se o horário não se sobrepõe a outro.';
    $tipoMensagem = 'error';

} catch (RuntimeException $e) {
    $mensagem = $e->getMessage();
    $tipoMensagem = 'error';
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.conteudo-disponibilidade {
    padding: 24px;
}

.painel {
    background: #fff;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 24px;
    box-shadow: 0 2px 10px rgba(0,0,0,.06);
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.campo label {
    font-weight: 600;
}

.campo input,
.campo select {
    padding: 11px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
    width: 100%;
}

.acoes {
    display: flex;
    gap: 10px;
    margin-top: 18px;
}

.botao {
    padding: 10px 16px;
    border: 0;
    border-radius: 7px;
    cursor: pointer;
    text-decoration: none;
    display: inline-block;
}

.botao-primario {
    background: #2563eb;
    color: white;
}

.botao-secundario {
    background: #e5e7eb;
    color: #111827;
}

.botao-eliminar {
    background: #fee2e2;
    color: #991b1b;
}

.tabela-container {
    overflow-x: auto;
}

.tabela {
    width: 100%;
    border-collapse: collapse;
}

.tabela th,
.tabela td {
    padding: 12px;
    border-bottom: 1px solid #e5e7eb;
    text-align: left;
}

.tabela th {
    background: #f8fafc;
}

.alerta {
    padding: 12px;
    margin-bottom: 18px;
    border-radius: 7px;
    background: #dcfce7;
    color: #166534;
}

.alerta.error {
    background: #fee2e2;
    color: #991b1b;
}

@media(max-width:700px) {
    .form-grid {
        grid-template-columns: 1fr;
    }

    .conteudo-disponibilidade {
        padding: 14px;
    }
}
</style>

<div class="conteudo-disponibilidade">

    <h2>Disponibilidade dos Médicos</h2>
    <p>Registe e gira os horários semanais de atendimento dos médicos.</p>

    <?php if ($mensagem): ?>
        <div class="alerta <?= $tipoMensagem === 'error' ? 'error' : '' ?>">
            <?= e($mensagem) ?>
        </div>
    <?php endif; ?>

    <section class="painel">

        <h3>
            <?= $registoEdicao ? 'Editar Disponibilidade' : 'Registar Disponibilidade' ?>
        </h3>

        <form method="POST">

            <?= csrf_field() ?>

            <input type="hidden" name="acao" value="guardar">

            <input type="hidden"
                   name="id_disponibilidade"
                   value="<?= e((string)($registoEdicao['id_disponibilidade'] ?? '')) ?>">

            <div class="form-grid">

                <div class="campo">
                    <label>Médico</label>

                    <select name="id_medico" required>
                        <option value="">Seleccione o médico</option>

                        <?php foreach ($medicos as $medico): ?>
                            <option
                                value="<?= (int)$medico['id_medico'] ?>"
                                <?= (int)($registoEdicao['id_medico'] ?? 0) === (int)$medico['id_medico'] ? 'selected' : '' ?>
                            >
                                <?= e($medico['nome']) ?>
                                - <?= e($medico['nome_especialidade'] ?? 'Sem especialidade') ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="campo">
                    <label>Dia da semana</label>

                    <select name="dia_semana" required>
                        <option value="">Seleccione o dia</option>

                        <?php foreach ($dias as $dia): ?>
                            <option
                                value="<?= e($dia) ?>"
                                <?= ($registoEdicao['dia_semana'] ?? '') === $dia ? 'selected' : '' ?>
                            >
                                <?= e($dia) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="campo">
                    <label>Hora de início</label>

                    <input
                        type="time"
                        name="hora_inicio"
                        required
                        value="<?= e(substr($registoEdicao['hora_inicio'] ?? '', 0, 5)) ?>"
                    >
                </div>

                <div class="campo">
                    <label>Hora de fim</label>

                    <input
                        type="time"
                        name="hora_fim"
                        required
                        value="<?= e(substr($registoEdicao['hora_fim'] ?? '', 0, 5)) ?>"
                    >
                </div>

            </div>

            <div class="acoes">
                <button type="submit" class="botao botao-primario">
                    <?= $registoEdicao ? 'Actualizar Horário' : 'Guardar Horário' ?>
                </button>

                <?php if ($registoEdicao): ?>
                    <a href="disponibilidade.php" class="botao botao-secundario">
                        Cancelar
                    </a>
                <?php endif; ?>
            </div>

        </form>

    </section>

    <section class="painel">

        <h3>Horários Registados</h3>

        <div class="tabela-container">

            <table class="tabela">
                <thead>
                    <tr>
                        <th>Médico</th>
                        <th>Especialidade</th>
                        <th>Dia</th>
                        <th>Início</th>
                        <th>Fim</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!$disponibilidades): ?>

                    <tr>
                        <td colspan="6">Nenhum horário registado.</td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($disponibilidades as $item): ?>

                        <tr>
                            <td><?= e($item['nome']) ?></td>

                            <td><?= e($item['nome_especialidade'] ?? '—') ?></td>

                            <td><?= e($item['dia_semana']) ?></td>

                            <td><?= e(substr($item['hora_inicio'], 0, 5)) ?></td>

                            <td><?= e(substr($item['hora_fim'], 0, 5)) ?></td>

                            <td>
                                <a
                                    class="botao botao-secundario"
                                    href="disponibilidade.php?editar=<?= (int)$item['id_disponibilidade'] ?>"
                                >
                                    Editar
                                </a>

                                <form method="POST"
                                      style="display:inline"
                                      onsubmit="return confirm('Tem certeza que deseja eliminar este horário?');">

                                    <?= csrf_field() ?>

                                    <input type="hidden" name="acao" value="eliminar">

                                    <input type="hidden"
                                           name="id_disponibilidade"
                                           value="<?= (int)$item['id_disponibilidade'] ?>">

                                    <button type="submit" class="botao botao-eliminar">
                                        Eliminar
                                    </button>

                                </form>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>

        </div>

    </section>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
