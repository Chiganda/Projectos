<?php
declare(strict_types=1);

/**
 * Ponto de entrada e router da API móvel (pacientes e médicos).
 *
 * URL: BASE_URL/api/<rota>, ex.: POST /api/auth/login, GET /api/paciente/consultas.
 * Autenticação: "Authorization: Bearer <token>" (obtido em /auth/login).
 */

define('API_REQUEST', true);

require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/**
 * Tabela de rotas: [método, caminho, controller, acção, perfis permitidos].
 * perfis = null → rota pública; [] → qualquer perfil da app móvel.
 * {id} aceita só dígitos e chega à acção como int.
 */
$rotas = [
    ['POST', '/auth/login',  'ApiAuthController', 'login',  null],
    ['POST', '/auth/logout', 'ApiAuthController', 'logout', []],

    ['GET',  '/me',                     'ApiGeralController', 'eu',                [PERFIL_PACIENTE, PERFIL_MEDICO]],
    ['GET',  '/especialidades',         'ApiGeralController', 'especialidades',    [PERFIL_PACIENTE, PERFIL_MEDICO]],
    ['GET',  '/notificacoes',           'ApiGeralController', 'notificacoes',      [PERFIL_PACIENTE, PERFIL_MEDICO]],
    ['POST', '/notificacoes/lidas',     'ApiGeralController', 'marcarTodasLidas',  [PERFIL_PACIENTE, PERFIL_MEDICO]],
    ['POST', '/notificacoes/{id}/lida', 'ApiGeralController', 'marcarLida',        [PERFIL_PACIENTE, PERFIL_MEDICO]],

    ['GET',  '/paciente/consultas',        'ApiPacienteController', 'consultas',          [PERFIL_PACIENTE]],
    ['GET',  '/paciente/consultas/{id}',   'ApiPacienteController', 'consulta',           [PERFIL_PACIENTE]],
    ['GET',  '/paciente/pedidos-consulta', 'ApiPacienteController', 'pedidosConsulta',    [PERFIL_PACIENTE]],
    ['POST', '/paciente/pedidos-consulta', 'ApiPacienteController', 'criarPedidoConsulta', [PERFIL_PACIENTE]],
    ['GET',  '/paciente/historico',        'ApiPacienteController', 'historico',          [PERFIL_PACIENTE]],
    ['GET',  '/paciente/facturas',         'ApiPacienteController', 'facturas',           [PERFIL_PACIENTE]],
    ['GET',  '/paciente/facturas/{id}',    'ApiPacienteController', 'factura',            [PERFIL_PACIENTE]],
    ['GET',  '/paciente/prescricoes',      'ApiPacienteController', 'prescricoes',        [PERFIL_PACIENTE]],
    ['GET',  '/paciente/exames',           'ApiPacienteController', 'exames',             [PERFIL_PACIENTE]],

    ['GET',  '/medico/agenda',                         'ApiMedicoController', 'agenda',         [PERFIL_MEDICO]],
    ['GET',  '/medico/consultas',                      'ApiMedicoController', 'consultas',      [PERFIL_MEDICO]],
    ['GET',  '/medico/consultas/{id}',                 'ApiMedicoController', 'consulta',       [PERFIL_MEDICO]],
    ['PUT',  '/medico/consultas/{id}/registo-clinico', 'ApiMedicoController', 'guardarRegisto', [PERFIL_MEDICO]],
    ['GET',  '/medico/pacientes',                      'ApiMedicoController', 'pacientes',      [PERFIL_MEDICO]],
    ['GET',  '/medico/prescricoes',                    'ApiMedicoController', 'prescricoes',    [PERFIL_MEDICO]],
    ['GET',  '/medico/exames',                         'ApiMedicoController', 'exames',         [PERFIL_MEDICO]],
];

/** Procura a rota do pedido. Devolve [rota, argumentos] ou lança 404/405. */
function api_encontrar_rota(array $rotas, Pedido $pedido): array
{
    $metodosDoCaminho = [];

    foreach ($rotas as $rota) {
        $regex = '#^' . preg_replace('#\{id\}#', '(\d{1,10})', $rota[1]) . '$#';

        if (!preg_match($regex, $pedido->caminho(), $m)) {
            continue;
        }

        if ($rota[0] === $pedido->metodo()) {
            return [$rota, array_map('intval', array_slice($m, 1))];
        }

        $metodosDoCaminho[] = $rota[0];
    }

    if ($metodosDoCaminho !== []) {
        header('Allow: ' . implode(', ', array_unique($metodosDoCaminho)));

        throw new ApiException(405, 'metodo_nao_permitido', 'Método não permitido para este recurso.');
    }

    throw new ApiException(404, 'rota_nao_encontrada', 'Recurso não encontrado.');
}

try {
    $pedido = Pedido::doAmbiente(rtrim(BASE_URL, '/') . '/api');

    [$rota, $argumentos] = api_encontrar_rota($rotas, $pedido);
    [, , $classe, $accao, $perfis] = $rota;

    $utilizador = null;

    if ($perfis !== null) {
        $token = $pedido->token();
        $utilizador = $token !== null ? (new ApiToken($pdo))->validar($token) : null;

        if ($utilizador === null) {
            header('WWW-Authenticate: Bearer');

            throw new ApiException(401, 'nao_autenticado', 'Token em falta, inválido ou expirado.');
        }

        if ($perfis !== [] && !in_array($utilizador['perfil'], $perfis, true)) {
            Log::aviso('acesso_negado', 'Perfil sem permissão para o recurso.', [
                'id_utilizador' => (int) $utilizador['id_utilizador'],
                'perfil'        => $utilizador['perfil'],
                'recurso'       => $pedido->metodo() . ' ' . $pedido->caminho(),
            ]);

            throw new ApiException(403, 'perfil_sem_acesso', 'O teu perfil não tem acesso a este recurso.');
        }

        // Auditoria: quem fez a alteração (na web vem da sessão).
        definir_utilizador_auditoria((int) $utilizador['id_utilizador']);
        register_shutdown_function('limpar_utilizador_auditoria');
    }

    (new $classe($pdo, $pedido, $utilizador))->$accao(...$argumentos);
} catch (ApiException $e) {
    Resposta::erro($e->estado(), $e->codigo(), $e->getMessage());
} catch (DomainException $e) {
    // Regra de negócio dos models (ex.: "Selecciona uma especialidade válida.").
    Resposta::erro(422, 'validacao', $e->getMessage());
} catch (PDOException $e) {
    Log::excepcao('erro_bd', $e, ['recurso' => ($pedido ?? null)?->metodo() . ' ' . ($pedido ?? null)?->caminho()]);
    Resposta::erro(500, 'erro_interno', 'Erro interno. Tenta novamente mais tarde.');
} catch (Throwable $e) {
    Log::excepcao('erro_interno', $e, ['recurso' => ($pedido ?? null)?->metodo() . ' ' . ($pedido ?? null)?->caminho()]);
    Resposta::erro(500, 'erro_interno', 'Erro interno. Tenta novamente mais tarde.');
}
