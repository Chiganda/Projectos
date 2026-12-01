<?php

// Identificadores dos perfis
define('PERFIL_ADMIN', 'administrador');
define('PERFIL_RECEPCIONISTA', 'recepcionista');
define('PERFIL_MEDICO', 'medico');
define('PERFIL_PACIENTE', 'paciente');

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

    return $perfil === 'admin' ? PERFIL_ADMIN : $perfil;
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
    return match ($chave) {
        PERFIL_ADMIN => 'admin/dashboard.php',
        PERFIL_RECEPCIONISTA => 'recepcao/dashboard.php',
        PERFIL_MEDICO => 'medico/dashboard.php',
        PERFIL_PACIENTE => 'paciente/dashboard.php',
        default => 'login.php',
    };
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
        exit('Acesso negado. Não tens permissão para aceder a esta página.');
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
 * Menu lateral de cada perfil.
 */
function menu_do_perfil(): array
{
    $menus = [

        // ADMINISTRADOR
        PERFIL_ADMIN => [
            ['Dashboard', 'admin/dashboard.php', '▦'],
            ['Utilizadores', 'admin/utilizadores.php', '♙'],
            ['Perfis', 'admin/perfis.php', '♧'],
            ['Médicos', 'admin/medicos.php', '✚'],
            ['Pacientes', 'admin/pacientes.php', '♡'],
            ['Especialidades', 'admin/especialidades.php', '✚'],
            ['Consultas', 'admin/consultas.php', '▣'],
            ['Serviços', 'admin/servicos.php', '▤'],
            ['Facturas', 'admin/facturas.php', '▧'],
            ['Pagamentos', 'admin/pagamentos.php', '◆'],
            ['IVA', 'admin/iva.php', '%'],
            ['Relatórios', 'admin/relatorios.php', '▥'],
            ['Auditoria', 'admin/auditoria.php', '◉'],
            ['Configurações', 'admin/configuracoes.php', '⚙'],
        ],

        // RECEPCIONISTA
        PERFIL_RECEPCIONISTA => [
            ['Dashboard', 'recepcao/dashboard.php', '▦'],
            ['Pacientes', 'recepcao/pacientes.php', '♡'],
            ['Consultas', 'recepcao/consultas.php', '▣'],
        ],

        // MÉDICO
        PERFIL_MEDICO => [
            ['Dashboard', 'medico/dashboard.php', '▦'],
            ['Agenda', 'medico/agenda.php', '▣'],
            ['Minhas Consultas', 'medico/consultas.php', '▤'],
            ['Pacientes', 'medico/pacientes.php', '✚'],
            ['Histórico Clínico', 'medico/historico-clinico.php', '▥'],
            ['Diagnósticos', 'medico/diagnosticos.php', '✚'],
            ['Prescrições', 'medico/prescricoes.php', '▧'],
            ['Pedidos de Exames', 'medico/pedidos_exames.php', '⚕'],
            ['Relatórios', 'medico/relatorios.php', '▤'],
        ],

        // PACIENTE
        PERFIL_PACIENTE => [
            ['Dashboard', 'paciente/dashboard.php', '▦'],
        ],
    ];

    return $menus[perfil_actual()] ?? [];
}
