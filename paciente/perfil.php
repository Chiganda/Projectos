<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_PACIENTE]);

$pageTitle = 'Meu Perfil';
$menuActivo = 'paciente/perfil.php';

$idUtilizador = utilizador_actual_id();

$mensagemErro = '';
$mensagemSucesso = '';

$dados = [
    'nome' => '',
    'email' => '',
    'telefone' => '',
    'bi' => '',
    'sexo' => '',
    'data_nascimento' => '',
    'endereco' => '',
    'tipo_sanguineo' => '',
    'alergias' => '',
    'contacto_emergencia' => '',
    'telefone_emergencia' => ''
];

$tiposSanguineos = [
    'A+', 'A-', 'B+', 'B-',
    'AB+', 'AB-', 'O+', 'O-'
];

try {

    // Identificar o paciente e carregar os seus dados.
    $stmt = $pdo->prepare("
        SELECT
            u.id_utilizador,
            u.nome,
            u.email,
            u.telefone,
            p.id_paciente,
            p.bi,
            p.sexo,
            p.data_nascimento,
            p.endereco,
            p.tipo_sanguineo,
            p.alergias,
            p.contacto_emergencia,
            p.telefone_emergencia
        FROM utilizadores u
        INNER JOIN pacientes p
            ON p.id_utilizador = u.id_utilizador
        WHERE u.id_utilizador = :id_utilizador
          AND u.deleted_at IS NULL
          AND p.deleted_at IS NULL
        LIMIT 1
    ");

    $stmt->execute([
        'id_utilizador' => $idUtilizador
    ]);

    $paciente = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$paciente) {
        throw new RuntimeException(
            'Não foi encontrado um registo de paciente associado à tua conta.'
        );
    }

    $idPaciente = (int)$paciente['id_paciente'];

    foreach ($dados as $campo => $valor) {
        $dados[$campo] = $paciente[$campo] ?? '';
    }

    // Processar actualização do perfil.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        csrf_validate();

        foreach ($dados as $campo => $valor) {
            $dados[$campo] = trim((string)($_POST[$campo] ?? ''));
        }

        // Validações dos campos obrigatórios.
        if (
            $dados['nome'] === '' ||
            $dados['email'] === '' ||
            $dados['sexo'] === '' ||
            $dados['data_nascimento'] === ''
        ) {
            throw new RuntimeException(
                'Preenche todos os campos obrigatórios.'
            );
        }

        if (!filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Introduz um endereço de email válido.');
        }

        if (!in_array($dados['sexo'], ['Masculino', 'Feminino'], true)) {
            throw new RuntimeException('Selecciona um sexo válido.');
        }

        // Validar data de nascimento.
        $dataNascimento = DateTime::createFromFormat(
            '!Y-m-d',
            $dados['data_nascimento']
        );

        if (
            !$dataNascimento ||
            $dataNascimento->format('Y-m-d') !== $dados['data_nascimento']
        ) {
            throw new RuntimeException('A data de nascimento é inválida.');
        }

        if ($dataNascimento > new DateTime('today')) {
            throw new RuntimeException(
                'A data de nascimento não pode ser futura.'
            );
        }

        // Validar tipo sanguíneo.
        if (
            $dados['tipo_sanguineo'] !== '' &&
            !in_array($dados['tipo_sanguineo'], $tiposSanguineos, true)
        ) {
            throw new RuntimeException('Selecciona um tipo sanguíneo válido.');
        }

        if (strlen($dados['nome']) > 150) {
            throw new RuntimeException('O nome é demasiado longo.');
        }

        if (strlen($dados['email']) > 150) {
            throw new RuntimeException('O email é demasiado longo.');
        }

        if (strlen($dados['telefone']) > 30) {
            throw new RuntimeException('O telefone é demasiado longo.');
        }

        if (strlen($dados['bi']) > 20) {
            throw new RuntimeException('O BI é demasiado longo.');
        }

        if (strlen($dados['contacto_emergencia']) > 100) {
            throw new RuntimeException(
                'O nome do contacto de emergência é demasiado longo.'
            );
        }

        if (strlen($dados['telefone_emergencia']) > 30) {
            throw new RuntimeException(
                'O telefone de emergência é demasiado longo.'
            );
        }

        $pdo->beginTransaction();

        // Verificar se o email já pertence a outro utilizador.
        $stmtEmail = $pdo->prepare("
            SELECT id_utilizador
            FROM utilizadores
            WHERE email = :email
              AND id_utilizador <> :id_utilizador
              AND deleted_at IS NULL
            LIMIT 1
        ");

        $stmtEmail->execute([
            'email' => $dados['email'],
            'id_utilizador' => $idUtilizador
        ]);

        if ($stmtEmail->fetch()) {
            throw new RuntimeException(
                'Este email já está associado a outra conta.'
            );
        }

        // Verificar se o BI já pertence a outro paciente.
        if ($dados['bi'] !== '') {

            $stmtBI = $pdo->prepare("
                SELECT id_paciente
                FROM pacientes
                WHERE bi = :bi
                  AND id_paciente <> :id_paciente
                LIMIT 1
            ");

            $stmtBI->execute([
                'bi' => $dados['bi'],
                'id_paciente' => $idPaciente
            ]);

            if ($stmtBI->fetch()) {
                throw new RuntimeException(
                    'Este número de BI já está associado a outro paciente.'
                );
            }
        }

        // Actualizar dados da conta.
        $stmtUtilizador = $pdo->prepare("
            UPDATE utilizadores
            SET
                nome = :nome,
                email = :email,
                telefone = :telefone
            WHERE id_utilizador = :id_utilizador
        ");

        $stmtUtilizador->execute([
            'nome' => $dados['nome'],
            'email' => $dados['email'],
            'telefone' => $dados['telefone'] !== ''
                ? $dados['telefone']
                : null,
            'id_utilizador' => $idUtilizador
        ]);

        // Actualizar dados complementares do paciente.
        $stmtPaciente = $pdo->prepare("
            UPDATE pacientes
            SET
                bi = :bi,
                sexo = :sexo,
                data_nascimento = :data_nascimento,
                endereco = :endereco,
                tipo_sanguineo = :tipo_sanguineo,
                alergias = :alergias,
                contacto_emergencia = :contacto_emergencia,
                telefone_emergencia = :telefone_emergencia
            WHERE id_paciente = :id_paciente
        ");

        $stmtPaciente->execute([
            'bi' => $dados['bi'] !== '' ? $dados['bi'] : null,
            'sexo' => $dados['sexo'],
            'data_nascimento' => $dados['data_nascimento'],
            'endereco' => $dados['endereco'] !== ''
                ? $dados['endereco']
                : null,
            'tipo_sanguineo' => $dados['tipo_sanguineo'] !== ''
                ? $dados['tipo_sanguineo']
                : null,
            'alergias' => $dados['alergias'] !== ''
                ? $dados['alergias']
                : null,
            'contacto_emergencia' => $dados['contacto_emergencia'] !== ''
                ? $dados['contacto_emergencia']
                : null,
            'telefone_emergencia' => $dados['telefone_emergencia'] !== ''
                ? $dados['telefone_emergencia']
                : null,
            'id_paciente' => $idPaciente
        ]);

        $pdo->commit();

        $mensagemSucesso = 'O teu perfil foi actualizado com sucesso.';
    }

} catch (Throwable $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $mensagemErro = $e->getMessage();
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">

    <div class="page-header">
        <div>
            <h1>Meu Perfil</h1>
            <p>Consulta e actualiza os teus dados pessoais.</p>
        </div>
    </div>

    <?php if ($mensagemErro !== ''): ?>
        <div class="alert alert-danger">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <?php if ($mensagemSucesso !== ''): ?>
        <div class="alert alert-success">
            <?= e($mensagemSucesso) ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="content-section">

        <?= csrf_field() ?>

        <!-- DADOS PESSOAIS -->
        <div class="section-header">
            <h2>Dados pessoais</h2>
        </div>

        <div class="form-grid">

            <div class="form-group">
                <label for="nome">Nome completo *</label>
                <input
                    type="text"
                    id="nome"
                    name="nome"
                    value="<?= e($dados['nome']) ?>"
                    maxlength="150"
                    required
                >
            </div>

            <div class="form-group">
                <label for="email">Email *</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($dados['email']) ?>"
                    maxlength="150"
                    required
                >
            </div>

            <div class="form-group">
                <label for="telefone">Telefone</label>
                <input
                    type="text"
                    id="telefone"
                    name="telefone"
                    value="<?= e($dados['telefone']) ?>"
                    maxlength="30"
                >
            </div>

            <div class="form-group">
                <label for="bi">Bilhete de Identidade</label>
                <input
                    type="text"
                    id="bi"
                    name="bi"
                    value="<?= e($dados['bi']) ?>"
                    maxlength="20"
                >
            </div>

            <div class="form-group">
                <label for="sexo">Sexo *</label>
                <select id="sexo" name="sexo" required>
                    <option value="">Seleccionar</option>
                    <option value="Masculino"
                        <?= $dados['sexo'] === 'Masculino' ? 'selected' : '' ?>>
                        Masculino
                    </option>
                    <option value="Feminino"
                        <?= $dados['sexo'] === 'Feminino' ? 'selected' : '' ?>>
                        Feminino
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="data_nascimento">Data de nascimento *</label>
                <input
                    type="date"
                    id="data_nascimento"
                    name="data_nascimento"
                    value="<?= e($dados['data_nascimento']) ?>"
                    max="<?= date('Y-m-d') ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="endereco">Endereço</label>
                <textarea
                    id="endereco"
                    name="endereco"
                    rows="3"
                ><?= e($dados['endereco']) ?></textarea>
            </div>

        </div>

        <hr>

        <!-- INFORMAÇÕES COMPLEMENTARES -->
        <div class="section-header">
            <h2>Informações complementares</h2>
        </div>

        <div class="form-grid">

            <div class="form-group">
                <label for="tipo_sanguineo">Tipo sanguíneo</label>
                <select id="tipo_sanguineo" name="tipo_sanguineo">
                    <option value="">Não informado</option>

                    <?php foreach ($tiposSanguineos as $tipo): ?>
                        <option value="<?= e($tipo) ?>"
                            <?= $dados['tipo_sanguineo'] === $tipo
                                ? 'selected'
                                : '' ?>>
                            <?= e($tipo) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="form-group">
                <label for="alergias">Alergias</label>
                <textarea
                    id="alergias"
                    name="alergias"
                    rows="3"
                    placeholder="Indica alergias conhecidas, se existirem."
                ><?= e($dados['alergias']) ?></textarea>
            </div>

            <div class="form-group">
                <label for="contacto_emergencia">
                    Nome do contacto de emergência
                </label>
                <input
                    type="text"
                    id="contacto_emergencia"
                    name="contacto_emergencia"
                    value="<?= e($dados['contacto_emergencia']) ?>"
                    maxlength="100"
                >
            </div>

            <div class="form-group">
                <label for="telefone_emergencia">
                    Telefone de emergência
                </label>
                <input
                    type="text"
                    id="telefone_emergencia"
                    name="telefone_emergencia"
                    value="<?= e($dados['telefone_emergencia']) ?>"
                    maxlength="30"
                >
            </div>

        </div>

        <hr>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                Guardar alterações
            </button>

            <a href="<?= e(url('paciente/dashboard.php')) ?>"
               class="btn btn-secondary">
                Cancelar
            </a>
        </div>

    </form>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
