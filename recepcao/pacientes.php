<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_RECEPCIONISTA]);

$pageTitle = 'Gestão de Pacientes';
$menuActivo = 'recepcao/pacientes.php';

$mensagemErro = '';
$mensagemSucesso = '';

/*
|--------------------------------------------------------------------------
| Protecção CSRF
|--------------------------------------------------------------------------
*/
if (empty($_SESSION['csrf_recepcao_pacientes'])) {
    $_SESSION['csrf_recepcao_pacientes'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_recepcao_pacientes'];

/*
|--------------------------------------------------------------------------
| Valores iniciais
|--------------------------------------------------------------------------
*/
$dadosFormulario = [
    'id_paciente' => '',
    'nome' => '',
    'email' => '',
    'telefone' => '',
    'username' => '',
    'bi' => '',
    'sexo' => '',
    'data_nascimento' => '',
    'endereco' => '',
    'tipo_sanguineo' => '',
    'alergias' => '',
    'contacto_emergencia' => '',
    'telefone_emergencia' => '',
];

$modoEdicao = false;
$detalhesPaciente = null;

$tiposSanguineos = [
    'A+', 'A-', 'B+', 'B-',
    'AB+', 'AB-', 'O+', 'O-'
];


/*
|--------------------------------------------------------------------------
| Função de redireccionamento
|--------------------------------------------------------------------------
*/
function redireccionar_pacientes(string $destino = ''): never
{
    $script = str_replace(
        '\\',
        '/',
        $_SERVER['SCRIPT_NAME'] ?? ''
    );

    $raizAplicacao = rtrim(
        dirname(dirname($script)),
        '/'
    );

    $url = $raizAplicacao
        . '/recepcao/pacientes.php'
        . $destino;

    header('Location: ' . $url);
    exit;
}


/*
|--------------------------------------------------------------------------
| Processamento dos formulários
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $tokenRecebido = $_POST['csrf_token'] ?? '';

    if (
        !is_string($tokenRecebido) ||
        !hash_equals($csrfToken, $tokenRecebido)
    ) {
        $mensagemErro = 'A sessão do formulário expirou. Actualiza a página e tenta novamente.';

    } else {

        $acao = $_POST['acao'] ?? '';

        /*
        |--------------------------------------------------------------------------
        | Registar ou actualizar paciente
        |--------------------------------------------------------------------------
        */
        if ($acao === 'guardar') {

            $idPaciente = (int) ($_POST['id_paciente'] ?? 0);

            $nome = trim($_POST['nome'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $telefone = trim($_POST['telefone'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $senha = $_POST['senha'] ?? '';

            $bi = trim($_POST['bi'] ?? '');
            $sexo = trim($_POST['sexo'] ?? '');
            $dataNascimento = trim($_POST['data_nascimento'] ?? '');
            $endereco = trim($_POST['endereco'] ?? '');
            $tipoSanguineo = trim($_POST['tipo_sanguineo'] ?? '');
            $alergias = trim($_POST['alergias'] ?? '');
            $contactoEmergencia = trim($_POST['contacto_emergencia'] ?? '');
            $telefoneEmergencia = trim($_POST['telefone_emergencia'] ?? '');

            $dadosFormulario = [
                'id_paciente' => (string) $idPaciente,
                'nome' => $nome,
                'email' => $email,
                'telefone' => $telefone,
                'username' => $username,
                'bi' => $bi,
                'sexo' => $sexo,
                'data_nascimento' => $dataNascimento,
                'endereco' => $endereco,
                'tipo_sanguineo' => $tipoSanguineo,
                'alergias' => $alergias,
                'contacto_emergencia' => $contactoEmergencia,
                'telefone_emergencia' => $telefoneEmergencia,
            ];

            /*
             * Validações
             */
            if (
                $nome === '' ||
                $email === '' ||
                $username === '' ||
                $sexo === '' ||
                $dataNascimento === ''
            ) {
                $mensagemErro = 'Preenche todos os campos obrigatórios.';

            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $mensagemErro = 'Introduz um endereço de email válido.';

            } elseif (!in_array($sexo, ['Masculino', 'Feminino'], true)) {
                $mensagemErro = 'Selecciona um sexo válido.';

            } elseif (
                $tipoSanguineo !== '' &&
                !in_array($tipoSanguineo, $tiposSanguineos, true)
            ) {
                $mensagemErro = 'Selecciona um tipo sanguíneo válido.';

            } elseif (
                $idPaciente === 0 &&
                strlen($senha) < 8
            ) {
                $mensagemErro = 'A senha inicial deve ter pelo menos 8 caracteres.';

            } elseif (
                $senha !== '' &&
                strlen($senha) < 8
            ) {
                $mensagemErro = 'A nova senha deve ter pelo menos 8 caracteres.';

            } else {

                $dataValida = DateTime::createFromFormat(
                    '!Y-m-d',
                    $dataNascimento
                );

                if (
                    !$dataValida ||
                    $dataValida->format('Y-m-d') !== $dataNascimento ||
                    $dataNascimento > date('Y-m-d')
                ) {
                    $mensagemErro = 'Introduz uma data de nascimento válida.';

                } else {

                    try {

                        /*
                         * Obter o perfil paciente.
                         */
                        $stmtPerfil = $pdo->prepare("
                            SELECT id_perfil
                            FROM perfis
                            WHERE nome = :nome
                            LIMIT 1
                        ");

                        $stmtPerfil->execute([
                            ':nome' => 'paciente'
                        ]);

                        $idPerfilPaciente = $stmtPerfil->fetchColumn();

                        if (!$idPerfilPaciente) {
                            throw new RuntimeException(
                                'O perfil paciente não foi encontrado.'
                            );
                        }

                        $pdo->beginTransaction();

                        if ($idPaciente > 0) {

                            /*
                             * Confirmar que o paciente existe
                             * e está activo.
                             */
                            $stmtExiste = $pdo->prepare("
                                SELECT id_utilizador
                                FROM pacientes
                                WHERE id_paciente = :id
                                  AND deleted_at IS NULL
                                LIMIT 1
                            ");

                            $stmtExiste->execute([
                                ':id' => $idPaciente
                            ]);

                            $idUtilizador = $stmtExiste->fetchColumn();

                            if (!$idUtilizador) {
                                throw new RuntimeException(
                                    'O paciente seleccionado não existe ou está desactivado.'
                                );
                            }

                            /*
                             * Actualizar conta do utilizador.
                             */
                            if ($senha !== '') {

                                $senhaHash = password_hash(
                                    $senha,
                                    PASSWORD_DEFAULT
                                );

                                $stmtUtilizador = $pdo->prepare("
                                    UPDATE utilizadores
                                    SET
                                        nome = :nome,
                                        email = :email,
                                        telefone = :telefone,
                                        username = :username,
                                        senha = :senha
                                    WHERE id_utilizador = :id
                                      AND id_perfil = :perfil
                                      AND deleted_at IS NULL
                                ");

                                $stmtUtilizador->execute([
                                    ':nome' => $nome,
                                    ':email' => $email,
                                    ':telefone' => $telefone ?: null,
                                    ':username' => $username,
                                    ':senha' => $senhaHash,
                                    ':id' => $idUtilizador,
                                    ':perfil' => $idPerfilPaciente,
                                ]);

                            } else {

                                $stmtUtilizador = $pdo->prepare("
                                    UPDATE utilizadores
                                    SET
                                        nome = :nome,
                                        email = :email,
                                        telefone = :telefone,
                                        username = :username
                                    WHERE id_utilizador = :id
                                      AND id_perfil = :perfil
                                      AND deleted_at IS NULL
                                ");

                                $stmtUtilizador->execute([
                                    ':nome' => $nome,
                                    ':email' => $email,
                                    ':telefone' => $telefone ?: null,
                                    ':username' => $username,
                                    ':id' => $idUtilizador,
                                    ':perfil' => $idPerfilPaciente,
                                ]);
                            }

                            /*
                             * Actualizar dados do paciente.
                             */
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
                                WHERE id_paciente = :id
                                  AND deleted_at IS NULL
                            ");

                            $stmtPaciente->execute([
                                ':bi' => $bi ?: null,
                                ':sexo' => $sexo,
                                ':data_nascimento' => $dataNascimento,
                                ':endereco' => $endereco ?: null,
                                ':tipo_sanguineo' => $tipoSanguineo ?: null,
                                ':alergias' => $alergias ?: null,
                                ':contacto_emergencia' => $contactoEmergencia ?: null,
                                ':telefone_emergencia' => $telefoneEmergencia ?: null,
                                ':id' => $idPaciente,
                            ]);

                        } else {

                            /*
                             * Criar conta de utilizador.
                             */
                            $senhaHash = password_hash(
                                $senha,
                                PASSWORD_DEFAULT
                            );

                            $stmtUtilizador = $pdo->prepare("
                                INSERT INTO utilizadores (
                                    nome,
                                    email,
                                    telefone,
                                    username,
                                    senha,
                                    id_perfil
                                ) VALUES (
                                    :nome,
                                    :email,
                                    :telefone,
                                    :username,
                                    :senha,
                                    :perfil
                                )
                            ");

                            $stmtUtilizador->execute([
                                ':nome' => $nome,
                                ':email' => $email,
                                ':telefone' => $telefone ?: null,
                                ':username' => $username,
                                ':senha' => $senhaHash,
                                ':perfil' => $idPerfilPaciente,
                            ]);

                            $idUtilizador = (int) $pdo->lastInsertId();

                            /*
                             * Criar registo de paciente.
                             */
                            $stmtPaciente = $pdo->prepare("
                                INSERT INTO pacientes (
                                    id_utilizador,
                                    bi,
                                    sexo,
                                    data_nascimento,
                                    endereco,
                                    tipo_sanguineo,
                                    alergias,
                                    contacto_emergencia,
                                    telefone_emergencia
                                ) VALUES (
                                    :id_utilizador,
                                    :bi,
                                    :sexo,
                                    :data_nascimento,
                                    :endereco,
                                    :tipo_sanguineo,
                                    :alergias,
                                    :contacto_emergencia,
                                    :telefone_emergencia
                                )
                            ");

                            $stmtPaciente->execute([
                                ':id_utilizador' => $idUtilizador,
                                ':bi' => $bi ?: null,
                                ':sexo' => $sexo,
                                ':data_nascimento' => $dataNascimento,
                                ':endereco' => $endereco ?: null,
                                ':tipo_sanguineo' => $tipoSanguineo ?: null,
                                ':alergias' => $alergias ?: null,
                                ':contacto_emergencia' => $contactoEmergencia ?: null,
                                ':telefone_emergencia' => $telefoneEmergencia ?: null,
                            ]);
                        }

                        $pdo->commit();

                        redireccionar_pacientes(
                            '?sucesso=' . ($idPaciente > 0 ? 'actualizado' : 'registado')
                        );

                    } catch (Throwable $e) {

                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }

                        error_log(
                            'Erro na gestão de pacientes da recepção: ' .
                            $e->getMessage()
                        );

                        if ($e instanceof PDOException && $e->getCode() === '23000') {
                            $mensagemErro = 'O email, nome de utilizador ou BI já está registado. Verifica os dados.';

                        } else {
                            $mensagemErro = $e instanceof RuntimeException
                                ? $e->getMessage()
                                : 'Não foi possível guardar o paciente. Verifica os dados e tenta novamente.';
                        }
                    }
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Desactivar paciente
        |--------------------------------------------------------------------------
        */
        elseif ($acao === 'desactivar') {

            $idPaciente = (int) ($_POST['id_paciente'] ?? 0);

            if ($idPaciente <= 0) {
                $mensagemErro = 'Paciente inválido.';

            } else {

                try {

                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("
                        SELECT id_utilizador
                        FROM pacientes
                        WHERE id_paciente = :id
                          AND deleted_at IS NULL
                        LIMIT 1
                    ");

                    $stmt->execute([
                        ':id' => $idPaciente
                    ]);

                    $idUtilizador = $stmt->fetchColumn();

                    if (!$idUtilizador) {
                        throw new RuntimeException(
                            'O paciente não foi encontrado ou já está desactivado.'
                        );
                    }

                    $stmt = $pdo->prepare("
                        UPDATE pacientes
                        SET deleted_at = CURRENT_TIMESTAMP
                        WHERE id_paciente = :id
                    ");

                    $stmt->execute([
                        ':id' => $idPaciente
                    ]);

                    $stmt = $pdo->prepare("
                        UPDATE utilizadores
                        SET deleted_at = CURRENT_TIMESTAMP
                        WHERE id_utilizador = :id
                          AND id_perfil = 4
                    ");

                    $stmt->execute([
                        ':id' => $idUtilizador
                    ]);

                    $pdo->commit();

                    redireccionar_pacientes('?sucesso=desactivado');

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log(
                        'Erro ao desactivar paciente: ' . $e->getMessage()
                    );

                    $mensagemErro = $e instanceof RuntimeException
                        ? $e->getMessage()
                        : 'Não foi possível desactivar o paciente.';
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Mensagens após redireccionamento
|--------------------------------------------------------------------------
*/
if (isset($_GET['sucesso'])) {

    $mensagemSucesso = match ($_GET['sucesso']) {
        'registado' => 'Paciente registado com sucesso.',
        'actualizado' => 'Dados do paciente actualizados com sucesso.',
        'desactivado' => 'Paciente desactivado com sucesso.',
        default => '',
    };
}

/*
|--------------------------------------------------------------------------
| Carregar dados para edição
|--------------------------------------------------------------------------
*/
if (isset($_GET['editar'])) {

    $idEditar = (int) $_GET['editar'];

    if ($idEditar > 0) {

        $stmt = $pdo->prepare("
            SELECT
                p.*,
                u.nome,
                u.email,
                u.telefone,
                u.username

            FROM pacientes p

            INNER JOIN utilizadores u
                ON u.id_utilizador = p.id_utilizador

            WHERE p.id_paciente = :id
              AND p.deleted_at IS NULL
              AND u.deleted_at IS NULL
              AND u.id_perfil = 4

            LIMIT 1
        ");

        $stmt->execute([
            ':id' => $idEditar
        ]);

        $pacienteEdicao = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($pacienteEdicao) {
            $dadosFormulario = array_merge(
                $dadosFormulario,
                $pacienteEdicao
            );

            $modoEdicao = true;
        } else {
            $mensagemErro = 'O paciente seleccionado não foi encontrado.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Consultar detalhes do paciente
|--------------------------------------------------------------------------
*/
if (isset($_GET['ver'])) {

    $idVer = (int) $_GET['ver'];

    if ($idVer > 0) {

        $stmt = $pdo->prepare("
            SELECT
                p.*,
                u.nome,
                u.email,
                u.telefone,
                u.username

            FROM pacientes p

            INNER JOIN utilizadores u
                ON u.id_utilizador = p.id_utilizador

            WHERE p.id_paciente = :id
              AND p.deleted_at IS NULL
              AND u.deleted_at IS NULL
              AND u.id_perfil = 4

            LIMIT 1
        ");

        $stmt->execute([
            ':id' => $idVer
        ]);

        $detalhesPaciente = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$detalhesPaciente) {
            $mensagemErro = 'Não foi possível encontrar o paciente seleccionado.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Pesquisa e paginação
|--------------------------------------------------------------------------
*/
$pesquisa = trim($_GET['q'] ?? '');

$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
$registosPorPagina = 10;
$offset = ($pagina - 1) * $registosPorPagina;

$condicaoPesquisa = "
    WHERE p.deleted_at IS NULL
      AND u.deleted_at IS NULL
      AND u.id_perfil = 4
";

$parametros = [];

if ($pesquisa !== '') {

    $condicaoPesquisa .= "
        AND (
            u.nome LIKE :nome
            OR p.bi LIKE :bi
            OR u.telefone LIKE :telefone
            OR u.email LIKE :email
        )
    ";

    $termo = '%' . $pesquisa . '%';

    $parametros = [
        ':nome' => $termo,
        ':bi' => $termo,
        ':telefone' => $termo,
        ':email' => $termo,
    ];
}

/*
|--------------------------------------------------------------------------
| Total de pacientes e listagem
|--------------------------------------------------------------------------
*/
$totalRegistos = 0;
$totalPaginas = 1;
$pacientes = [];

try {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM pacientes p
        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador
        $condicaoPesquisa
    ");

    $stmt->execute($parametros);

    $totalRegistos = (int) $stmt->fetchColumn();

    $totalPaginas = max(
        1,
        (int) ceil($totalRegistos / $registosPorPagina)
    );

    $pagina = min($pagina, $totalPaginas);

    $offset = ($pagina - 1) * $registosPorPagina;

    $stmt = $pdo->prepare("
        SELECT
            p.id_paciente,
            p.bi,
            p.sexo,
            p.data_nascimento,
            p.created_at,
            u.nome,
            u.email,
            u.telefone

        FROM pacientes p

        INNER JOIN utilizadores u
            ON u.id_utilizador = p.id_utilizador

        $condicaoPesquisa

        ORDER BY u.nome ASC

        LIMIT $registosPorPagina OFFSET $offset
    ");

    $stmt->execute($parametros);

    $pacientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        'Erro ao listar pacientes da recepção: ' . $e->getMessage()
    );

    $mensagemErro = 'Não foi possível carregar a lista de pacientes.';
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.pacientes-recepcao {
    padding: 20px;
}

.pacientes-recepcao .topo-pagina {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 22px;
}

.pacientes-recepcao .painel {
    background: #fff;
    border: 1px solid #eee;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 22px;
    box-shadow: 0 2px 10px rgba(0,0,0,.05);
}

.pacientes-recepcao .form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.pacientes-recepcao .campo {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.pacientes-recepcao .campo.completo {
    grid-column: 1 / -1;
}

.pacientes-recepcao label {
    font-weight: 600;
    font-size: 14px;
}

.pacientes-recepcao input,
.pacientes-recepcao select,
.pacientes-recepcao textarea {
    width: 100%;
    padding: 11px 12px;
    border: 1px solid #d5dce5;
    border-radius: 7px;
    font: inherit;
    box-sizing: border-box;
}

.pacientes-recepcao textarea {
    min-height: 85px;
    resize: vertical;
}

.pacientes-recepcao .obrigatorio {
    color: #c62828;
}

.pacientes-recepcao .acoes {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}

.pacientes-recepcao .botao {
    display: inline-block;
    padding: 10px 15px;
    border: 0;
    border-radius: 7px;
    cursor: pointer;
    text-decoration: none;
    font-weight: 600;
    font-size: 13px;
}

.pacientes-recepcao .botao-principal {
    background: #2459a6;
    color: #fff;
}

.pacientes-recepcao .botao-secundario {
    background: #e9edf2;
    color: #334155;
}

.pacientes-recepcao .botao-detalhes {
    background: #e5f0ff;
    color: #2459a6;
}

.pacientes-recepcao .botao-editar {
    background: #fff3d6;
    color: #805500;
}

.pacientes-recepcao .botao-desactivar {
    background: #ffe8e8;
    color: #a12626;
}

.pacientes-recepcao .mensagem {
    padding: 13px 16px;
    border-radius: 8px;
    margin-bottom: 18px;
}

.pacientes-recepcao .sucesso {
    background: #e8f7ed;
    color: #21683a;
}

.pacientes-recepcao .erro {
    background: #fff0f0;
    color: #a12626;
}

.pacientes-recepcao .pesquisa {
    display: flex;
    gap: 10px;
    margin-bottom: 18px;
}

.pacientes-recepcao .pesquisa input {
    max-width: 450px;
}

.pacientes-recepcao .tabela-responsiva {
    width: 100%;
    overflow-x: auto;
}

.pacientes-recepcao table {
    width: 100%;
    border-collapse: collapse;
}

.pacientes-recepcao th,
.pacientes-recepcao td {
    padding: 12px;
    border-bottom: 1px solid #eee;
    text-align: left;
    font-size: 13px;
}

.pacientes-recepcao th {
    background: #f7f9fc;
    color: #475569;
}

.pacientes-recepcao .paginacao {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 7px;
    margin-top: 20px;
}

.pacientes-recepcao .paginacao a,
.pacientes-recepcao .paginacao span {
    padding: 8px 12px;
    border-radius: 6px;
    text-decoration: none;
    background: #edf1f6;
    color: #334155;
}

.pacientes-recepcao .paginacao .actual {
    background: #2459a6;
    color: #fff;
}

.pacientes-recepcao .detalhes-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
}

.pacientes-recepcao .detalhe-item {
    padding: 10px;
    background: #f8fafc;
    border-radius: 7px;
}

.pacientes-recepcao .detalhe-item strong {
    display: block;
    margin-bottom: 5px;
    color: #64748b;
    font-size: 12px;
}

.pacientes-recepcao .detalhe-item span {
    overflow-wrap: anywhere;
}

.pacientes-recepcao .nota {
    color: #64748b;
    font-size: 12px;
}

@media (max-width: 700px) {
    .pacientes-recepcao {
        padding: 12px;
    }

    .pacientes-recepcao .form-grid,
    .pacientes-recepcao .detalhes-grid {
        grid-template-columns: 1fr;
    }

    .pacientes-recepcao .pesquisa {
        flex-direction: column;
    }
}
</style>

<main class="dashboard-content pacientes-recepcao">

    <div class="topo-pagina">
        <div>
            <h2>Gestão de Pacientes</h2>
            <p>Registo e gestão dos dados administrativos dos pacientes.</p>
        </div>

        <div>
            <strong>Total de pacientes: </strong>
            <?= number_format($totalRegistos, 0, ',', '.') ?>
        </div>
    </div>

    <?php if ($mensagemSucesso !== ''): ?>
        <div class="mensagem sucesso">
            <?= e($mensagemSucesso) ?>
        </div>
    <?php endif; ?>

    <?php if ($mensagemErro !== ''): ?>
        <div class="mensagem erro">
            <?= e($mensagemErro) ?>
        </div>
    <?php endif; ?>

    <!-- Formulário de registo e edição -->
    <section class="painel">

        <h3>
            <?= $modoEdicao ? 'Editar Paciente' : 'Registar Novo Paciente' ?>
        </h3>

        <form method="POST" action="">

            <input type="hidden" name="csrf_token"
                   value="<?= e($csrfToken) ?>">

            <input type="hidden" name="acao" value="guardar">

            <input type="hidden" name="id_paciente"
                   value="<?= e((string) $dadosFormulario['id_paciente']) ?>">

            <div class="form-grid">

                <div class="campo">
                    <label>Nome completo <span class="obrigatorio">*</span></label>
                    <input type="text" name="nome" maxlength="150"
                           value="<?= e((string) $dadosFormulario['nome']) ?>"
                           required>
                </div>

                <div class="campo">
                    <label>Email <span class="obrigatorio">*</span></label>
                    <input type="email" name="email" maxlength="150"
                           value="<?= e((string) $dadosFormulario['email']) ?>"
                           required>
                </div>

                <div class="campo">
                    <label>Telefone</label>
                    <input type="text" name="telefone" maxlength="30"
                           value="<?= e((string) $dadosFormulario['telefone']) ?>">
                </div>

                <div class="campo">
                    <label>Nome de utilizador <span class="obrigatorio">*</span></label>
                    <input type="text" name="username" maxlength="50"
                           value="<?= e((string) $dadosFormulario['username']) ?>"
                           required>
                </div>

                <div class="campo">
                    <label>
                        <?= $modoEdicao ? 'Nova senha' : 'Senha inicial' ?>
                        <?php if (!$modoEdicao): ?>
                            <span class="obrigatorio">*</span>
                        <?php endif; ?>
                    </label>

                    <input type="password" name="senha"
                           minlength="8"
                           autocomplete="new-password"
                           <?= $modoEdicao ? '' : 'required' ?>>

                    <?php if ($modoEdicao): ?>
                        <span class="nota">Deixa vazio para manter a senha actual.</span>
                    <?php else: ?>
                        <span class="nota">Mínimo de 8 caracteres.</span>
                    <?php endif; ?>
                </div>

                <div class="campo">
                    <label>Bilhete de Identidade</label>
                    <input type="text" name="bi" maxlength="20"
                           value="<?= e((string) $dadosFormulario['bi']) ?>">
                </div>

                <div class="campo">
                    <label>Sexo <span class="obrigatorio">*</span></label>

                    <select name="sexo" required>
                        <option value="">Seleccionar</option>

                        <option value="Masculino"
                            <?= $dadosFormulario['sexo'] === 'Masculino' ? 'selected' : '' ?>>
                            Masculino
                        </option>

                        <option value="Feminino"
                            <?= $dadosFormulario['sexo'] === 'Feminino' ? 'selected' : '' ?>>
                            Feminino
                        </option>
                    </select>
                </div>

                <div class="campo">
                    <label>Data de nascimento <span class="obrigatorio">*</span></label>
                    <input type="date" name="data_nascimento"
                           max="<?= date('Y-m-d') ?>"
                           value="<?= e((string) $dadosFormulario['data_nascimento']) ?>"
                           required>
                </div>

                <div class="campo">
                    <label>Tipo sanguíneo</label>

                    <select name="tipo_sanguineo">
                        <option value="">Não informado</option>

                        <?php foreach ($tiposSanguineos as $tipo): ?>
                            <option value="<?= e($tipo) ?>"
                                <?= $dadosFormulario['tipo_sanguineo'] === $tipo ? 'selected' : '' ?>>
                                <?= e($tipo) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="campo">
                    <label>Contacto de emergência</label>
                    <input type="text" name="contacto_emergencia"
                           maxlength="100"
                           value="<?= e((string) $dadosFormulario['contacto_emergencia']) ?>">
                </div>

                <div class="campo">
                    <label>Telefone de emergência</label>
                    <input type="text" name="telefone_emergencia"
                           maxlength="30"
                           value="<?= e((string) $dadosFormulario['telefone_emergencia']) ?>">
                </div>

                <div class="campo completo">
                    <label>Endereço</label>
                    <textarea name="endereco"><?= e((string) $dadosFormulario['endereco']) ?></textarea>
                </div>

                <div class="campo completo">
                    <label>Alergias</label>
                    <textarea name="alergias"><?= e((string) $dadosFormulario['alergias']) ?></textarea>
                    <span class="nota">
                        Campo administrativo de registo. A avaliação clínica
                        e o acompanhamento das alergias são da responsabilidade do médico.
                    </span>
                </div>

            </div>

            <div class="acoes" style="margin-top:20px;">

                <button type="submit" class="botao botao-principal">
                    <?= $modoEdicao ? 'Guardar Alterações' : 'Registar Paciente' ?>
                </button>

                <?php if ($modoEdicao): ?>
                    <a href="<?= e($baseUrl . '/recepcao/pacientes.php') ?>"
                       class="botao botao-secundario">
                        Cancelar Edição
                    </a>
                <?php else: ?>
                    <button type="reset" class="botao botao-secundario">
                        Limpar Formulário
                    </button>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- Detalhes do paciente -->
    <?php if ($detalhesPaciente): ?>

        <section class="painel">

            <div class="topo-pagina">
                <h3>Detalhes do Paciente</h3>

                <a href="<?= e($baseUrl . '/recepcao/pacientes.php') ?>"
                   class="botao botao-secundario">
                    Fechar Detalhes
                </a>
            </div>

            <div class="detalhes-grid">

                <div class="detalhe-item">
                    <strong>Nome completo</strong>
                    <span><?= e($detalhesPaciente['nome']) ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>BI</strong>
                    <span><?= e($detalhesPaciente['bi'] ?: 'Não informado') ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Email</strong>
                    <span><?= e($detalhesPaciente['email']) ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Telefone</strong>
                    <span><?= e($detalhesPaciente['telefone'] ?: 'Não informado') ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Nome de utilizador</strong>
                    <span><?= e($detalhesPaciente['username']) ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Sexo</strong>
                    <span><?= e($detalhesPaciente['sexo']) ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Data de nascimento</strong>
                    <span><?= e(date('d/m/Y', strtotime($detalhesPaciente['data_nascimento']))) ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Tipo sanguíneo</strong>
                    <span><?= e($detalhesPaciente['tipo_sanguineo'] ?: 'Não informado') ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Endereço</strong>
                    <span><?= e($detalhesPaciente['endereco'] ?: 'Não informado') ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Contacto de emergência</strong>
                    <span><?= e($detalhesPaciente['contacto_emergencia'] ?: 'Não informado') ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Telefone de emergência</strong>
                    <span><?= e($detalhesPaciente['telefone_emergencia'] ?: 'Não informado') ?></span>
                </div>

                <div class="detalhe-item">
                    <strong>Data de registo</strong>
                    <span><?= e(date('d/m/Y', strtotime($detalhesPaciente['created_at']))) ?></span>
                </div>

                <div class="detalhe-item" style="grid-column:1/-1;">
                    <strong>Alergias registadas</strong>
                    <span><?= nl2br(e($detalhesPaciente['alergias'] ?: 'Não informado')) ?></span>
                </div>

            </div>

            <div class="acoes" style="margin-top:18px;">
                <a href="<?= e($baseUrl . '/recepcao/pacientes.php?editar=' . (int) $detalhesPaciente['id_paciente']) ?>"
                   class="botao botao-editar">
                    Editar Paciente
                </a>
            </div>

        </section>

    <?php endif; ?>

    <!-- Pesquisa e listagem -->
    <section class="painel">

        <h3>Lista de Pacientes</h3>

        <form method="GET" class="pesquisa">

            <input type="search"
                   name="q"
                   placeholder="Pesquisar por nome, BI, telefone ou email..."
                   value="<?= e($pesquisa) ?>">

            <button type="submit" class="botao botao-principal">
                Pesquisar
            </button>

            <a href="<?= e($baseUrl . '/recepcao/pacientes.php') ?>"
               class="botao botao-secundario">
                Limpar
            </a>

        </form>

        <div class="tabela-responsiva">

            <table>

                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>BI</th>
                        <th>Telefone</th>
                        <th>Sexo</th>
                        <th>Nascimento</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($pacientes)): ?>

                        <tr>
                            <td colspan="6" style="text-align:center;padding:25px;">
                                Nenhum paciente encontrado.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($pacientes as $paciente): ?>

                            <tr>

                                <td><?= e($paciente['nome']) ?></td>

                                <td><?= e($paciente['bi'] ?: '—') ?></td>

                                <td><?= e($paciente['telefone'] ?: '—') ?></td>

                                <td><?= e($paciente['sexo']) ?></td>

                                <td>
                                    <?= e(date('d/m/Y', strtotime($paciente['data_nascimento']))) ?>
                                </td>

                                <td>

                                    <div class="acoes">

                                        <a href="<?= e($baseUrl . '/recepcao/pacientes.php?ver=' . (int) $paciente['id_paciente']) ?>"
                                           class="botao botao-detalhes">
                                            Ver
                                        </a>

                                        <a href="<?= e($baseUrl . '/recepcao/pacientes.php?editar=' . (int) $paciente['id_paciente']) ?>"
                                           class="botao botao-editar">
                                            Editar
                                        </a>

                                        <form method="POST"
                                              action=""
                                              onsubmit="return confirm('Tens a certeza de que pretendes desactivar este paciente?');">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?= e($csrfToken) ?>">

                                            <input type="hidden" name="acao"
                                                   value="desactivar">

                                            <input type="hidden" name="id_paciente"
                                                   value="<?= (int) $paciente['id_paciente'] ?>">

                                            <button type="submit"
                                                    class="botao botao-desactivar">
                                                Desactivar
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- Paginação -->
        <?php if ($totalPaginas > 1): ?>

            <div class="paginacao">

                <?php if ($pagina > 1): ?>
                    <a href="?pagina=<?= $pagina - 1 ?>&q=<?= urlencode($pesquisa) ?>">
                        Anterior
                    </a>
                <?php endif; ?>

                <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>

                    <?php if ($i === $pagina): ?>
                        <span class="actual"><?= $i ?></span>
                    <?php else: ?>
                        <a href="?pagina=<?= $i ?>&q=<?= urlencode($pesquisa) ?>">
                            <?= $i ?>
                        </a>
                    <?php endif; ?>

                <?php endfor; ?>

                <?php if ($pagina < $totalPaginas): ?>
                    <a href="?pagina=<?= $pagina + 1 ?>&q=<?= urlencode($pesquisa) ?>">
                        Seguinte
                    </a>
                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
