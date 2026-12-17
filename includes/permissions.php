<?php

// Identificadores dos perfis
define('PERFIL_ADMIN', 'administrador');
define('PERFIL_RECEPCIONISTA', 'recepcionista');
define('PERFIL_MEDICO', 'medico');
define('PERFIL_PACIENTE', 'paciente');
define('PERFIL_TECNICO_LABORATORIO', 'tecnico_laboratorio');
define('PERFIL_FARMACEUTICO', 'farmaceutico');

/**
 * Normaliza o nome do perfil.
 */
function perfil_chave(?string $perfil): string
{
    $perfil = mb_strtolower(trim((string) $perfil), 'UTF-8');

    $perfil = strtr($perfil, [
        'á' => 'a',
        'à' => 'a',
        'ã' => 'a',
        'â' => 'a',
        'é' => 'e',
        'ê' => 'e',
        'í' => 'i',
        'ó' => 'o',
        'ô' => 'o',
        'õ' => 'o',
        'ú' => 'u',
        'ç' => 'c'
    ]);

    $perfil = trim((string) preg_replace('/\s+/', ' ', $perfil));

    $equivalentes = [
        PERFIL_ADMIN => [
            'admin', 'administrador', 'administradora', 'administrator'
        ],
        PERFIL_MEDICO => [
            'medico', 'medica'
        ],
        PERFIL_RECEPCIONISTA => [
            'recepcionista', 'recepcao'
        ],
        PERFIL_PACIENTE => [
            'paciente', 'utente'
        ],
        PERFIL_TECNICO_LABORATORIO => [
            'tecnico_laboratorio',
            'tecnico de laboratorio',
            'tecnico laboratorio'
        ],
        PERFIL_FARMACEUTICO => [
            'farmaceutico',
            'farmaceutica'
        ],
    ];

    foreach ($equivalentes as $chave => $nomes) {
        if (in_array($perfil, $nomes, true)) {
            return $chave;
        }
    }

    return $perfil;
}

/**
 * Devolve o perfil actual.
 */
function perfil_actual(): string
{
    return perfil_chave($_SESSION['perfil'] ?? '');
}

/**
 * Determina a página inicial de cada perfil.
 */
function pagina_inicial(string $chave): string
{
    $pagina = match (perfil_chave($chave)) {
        PERFIL_ADMIN => 'admin/dashboard.php',
        PERFIL_RECEPCIONISTA => 'recepcao/dashboard.php',
        PERFIL_MEDICO => 'medico/dashboard.php',
        PERFIL_PACIENTE => 'paciente/dashboard.php',
        PERFIL_TECNICO_LABORATORIO => 'laboratorio/dashboard.php',
        PERFIL_FARMACEUTICO => 'farmacia/dashboard.php',
        default => 'login.php',
    };

    // Módulo ainda por criar: página de aviso em vez de um 404.
    if (
        $pagina !== 'login.php'
        && !is_file(__DIR__ . '/../' . $pagina)
    ) {
        return 'em-construcao.php';
    }

    return $pagina;
}

/**
 * Verifica os perfis autorizados.
 */
function require_role(array $perfisPermitidos): void
{
    require_login();

    $perfisPermitidos = array_map(
        static fn($perfil) => perfil_chave((string) $perfil),
        $perfisPermitidos
    );

    if (!in_array(perfil_actual(), $perfisPermitidos, true)) {
        http_response_code(403);

        Log::aviso('acesso_negado', 'Perfil sem permissão para a página.', [
            'pagina'    => $_SERVER['SCRIPT_NAME'] ?? '',
            'perfil'    => perfil_actual(),
            'permitidos' => $perfisPermitidos,
        ]);

        $detalhe = (defined('APP_ENV') && APP_ENV === 'development')
            ? ' [página: ' . ($_SERVER['SCRIPT_NAME'] ?? '?')
                . ' | perfil na sessão: "' . (string) ($_SESSION['perfil'] ?? '') . '"'
                . ' → "' . perfil_actual() . '"'
                . ' | perfis permitidos aqui: ' . implode(', ', $perfisPermitidos) . ']'
            : '';

        exit(
            'Acesso negado. Não tens permissão para aceder a esta página.'
            . $detalhe
        );
    }
}

/**
 * Acesso exclusivo do administrador.
 */
function require_admin(): void
{
    require_role([PERFIL_ADMIN]);
}

/**
 * Acesso exclusivo do técnico de laboratório.
 */
function require_tecnico_laboratorio(): void
{
    require_role([PERFIL_TECNICO_LABORATORIO]);
}

/**
 * Acesso exclusivo do farmacêutico.
 */
function require_farmaceutico(): void
{
    require_role([PERFIL_FARMACEUTICO]);
}

/**
 * Menu lateral de cada perfil.
 * Só aparecem links cujo ficheiro já existe no projecto.
 */
function menu_do_perfil(): array
{
    $menus = [

        // ADMINISTRADOR
        PERFIL_ADMIN => [
            ['Dashboard', 'admin/dashboard.php', '▦'],
            ['Utilizadores', 'admin/utilizadores.php', '♙'],
            ['Perfis', 'admin/perfis.php', '♧'],
            ['Medicos', 'admin/medicos.php', '✚'],
            ['Pacientes', 'admin/pacientes.php', '♡'],
            ['Especialidades', 'admin/especialidades.php', '❖'],
            ['Disponibilidade', 'admin/disponibilidade.php', '◷'],
            ['Consultas', 'admin/consultas.php', '▣'],
            ['Serviços', 'admin/servicos.php', '▤'],
            ['Facturas', 'admin/facturas.php', '▧'],
            ['Pagamentos', 'admin/pagamentos.php', '◆'],
            ['IVA', 'admin/iva.php', '%'],
            ['Relatórios', 'admin/relatorios.php', '▥'],
            ['Auditoria', 'admin/auditoria.php', '◉'],
            ['Configurações', 'admin/configuracoes.php', '⚙'],
            ['Validação de Exames', 'admin/validacao_exames.php', '✓']
        ],

        // RECEPCIONISTA
        PERFIL_RECEPCIONISTA => [
            ['Dashboard', 'recepcao/dashboard.php', '▦'],
            ['Pacientes', 'recepcao/pacientes.php', '♡'],
            ['Consultas', 'recepcao/consultas.php', '▣'],
            ['Pedidos de Consulta', 'recepcao/pedidos-consulta.php', '◷'],
            ['Facturas', 'recepcao/facturas.php', '▧'],
            ['Pagamentos', 'recepcao/pagamentos.php', '◆'],
            ['Recibos', 'recepcao/recibos.php', '▤'],
            ['Relatórios', 'recepcao/relatorios.php', '▥'],
        ],

        // MÉDICO
        PERFIL_MEDICO => [
            ['Dashboard', 'medico/dashboard.php', '▦'],
            ['Agenda', 'medico/agenda.php', '◷'],
            ['Minhas Consultas', 'medico/consultas.php', '▣'],
            ['Pacientes', 'medico/pacientes.php', '♡'],
            ['Histórico Clínico', 'medico/historico-clinico.php', '▥'],
            ['Diagnósticos', 'medico/diagnosticos.php', '✎'],
            ['Prescrições', 'medico/prescricoes.php', '℞'],
            ['Pedidos de Exames', 'medico/pedidos_exames.php', '⚕'],
            ['Relatórios', 'medico/relatorios.php', '▤'],
            
        ],

        // PACIENTE
        PERFIL_PACIENTE => [
            ['Dashboard', 'paciente/dashboard.php', '▦'],
            ['Solicitar Consulta', 'paciente/solicitar-consulta.php', '＋'],
            ['Minhas Consultas', 'paciente/minhas-consulta.php', '▣'],
            ['Histórico Clínico', 'paciente/historico.php', '♡'],
            ['Notificações', 'paciente/notificacoes.php', '♢'],
            ['Meu Perfil', 'paciente/perfil.php', '⚙'],
        ],

        // TÉCNICO DE LABORATÓRIO
        PERFIL_TECNICO_LABORATORIO => [
            ['Dashboard', 'laboratorio/dashboard.php', '▦'],
            ['Pedidos de Exames', 'laboratorio/pedidos.php', '⚕'],
            ['Exames', 'laboratorio/exames.php', '▤'],
            ['Resultados', 'laboratorio/resultados.php', '▣'],
            ['Histórico', 'laboratorio/historico.php', '◷'],
            ['Relatórios', 'laboratorio/relatorios.php', '▥'],
            
        ],

        // FARMACÊUTICO
        PERFIL_FARMACEUTICO => [
            ['Dashboard', 'farmacia/dashboard.php', '▦'],
            ['Medicamentos', 'farmacia/medicamentos.php', '✚'],
            ['Stock', 'farmacia/stock.php', '▤'],
            ['Prescrições', 'farmacia/prescricoes.php', '℞'],
            ['Dispensas', 'farmacia/dispensas.php', '▣'],
            ['Movimentos de Stock', 'farmacia/movimentos-stock.php', '◷'],
            ['Alertas', 'farmacia/alertas.php', '⚠'],
            ['Fornecedores', 'farmacia/fornecedores.php', '♙'],
            ['Relatórios', 'farmacia/relatorios.php', '▥'],
        ],
    ];

    $itens = $menus[perfil_actual()] ?? [];

    // Esconder páginas ainda por criar.
    return array_values(array_filter(
        $itens,
        static fn(array $item): bool =>
            is_file(__DIR__ . '/../' . $item[1])
    ));
}
