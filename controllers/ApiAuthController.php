<?php
declare(strict_types=1);

class ApiAuthController extends ApiController
{
    /** Perfis que podem usar a aplicação móvel. */
    private const PERFIS_PERMITIDOS = [PERFIL_PACIENTE, PERFIL_MEDICO];

    /** POST /auth/login  {"username": "...", "password": "...", "dispositivo": "..."} */
    public function login(): never
    {
        $corpo = $this->pedido->corpo();

        $username = trim((string) ($corpo['username'] ?? ''));
        $password = (string) ($corpo['password'] ?? '');
        $dispositivo = isset($corpo['dispositivo']) ? trim((string) $corpo['dispositivo']) : null;

        if ($username === '' || $password === '') {
            throw new ApiException(422, 'validacao', 'Preenche o utilizador e a palavra-passe.');
        }

        $modelo = new Utilizador($this->pdo);
        $ip = $this->pedido->ip();

        if ($modelo->bloqueado($username, $ip)) {
            Log::aviso('login_bloqueado', 'Demasiadas tentativas falhadas.', [
                'username'    => $username,
                'dispositivo' => $dispositivo,
            ]);

            throw new ApiException(
                429,
                'demasiadas_tentativas',
                'Demasiadas tentativas falhadas. Aguarda ' . Utilizador::JANELA_MINUTOS . ' minutos e tenta novamente.'
            );
        }

        $utilizador = $modelo->autenticar($username, $password);

        if ($utilizador === null) {
            $modelo->registarFalha($username, $ip);

            Log::aviso('login_falhado', 'Credenciais inválidas.', [
                'username'    => $username,
                'dispositivo' => $dispositivo,
            ]);

            throw new ApiException(401, 'credenciais_invalidas', 'Credenciais inválidas.');
        }

        if (!in_array($utilizador['perfil'], self::PERFIS_PERMITIDOS, true)) {
            Log::aviso('login_sem_acesso', 'Perfil sem acesso à aplicação móvel.', [
                'id_utilizador' => (int) $utilizador['id_utilizador'],
                'perfil'        => $utilizador['perfil'],
            ]);

            throw new ApiException(403, 'perfil_sem_acesso', 'Este perfil não tem acesso à aplicação móvel.');
        }

        $modelo->limparFalhas($username, $ip);

        $token = (new ApiToken($this->pdo))->criar((int) $utilizador['id_utilizador'], $dispositivo);

        Log::info('login_ok', '', [
            'id_utilizador' => (int) $utilizador['id_utilizador'],
            'perfil'        => $utilizador['perfil'],
            'dispositivo'   => $dispositivo,
        ]);

        Resposta::dados([
            'token'      => $token['token'],
            'tipo'       => 'Bearer',
            'expira_em'  => $token['expira_em'],
            'utilizador' => [
                'id_utilizador' => (int) $utilizador['id_utilizador'],
                'nome'          => $utilizador['nome'],
                'username'      => $utilizador['username'],
                'perfil'        => $utilizador['perfil'],
            ],
        ]);
    }

    /** POST /auth/logout: revoga o token usado no pedido. */
    public function logout(): never
    {
        $token = $this->pedido->token();

        if ($token !== null) {
            (new ApiToken($this->pdo))->revogar($token);
            Log::info('logout', '', ['id_utilizador' => $this->utilizador['id_utilizador'] ?? null]);
        }

        Resposta::semConteudo();
    }
}
