<?php
declare(strict_types=1);

/** Recursos comuns a pacientes e médicos. */
class ApiGeralController extends ApiController
{
    /** GET /me */
    public function eu(): never
    {
        $perfil = $this->utilizador['perfil'];

        $dados = $perfil === PERFIL_MEDICO
            ? (new Medico($this->pdo))->porUtilizador($this->idUtilizador())
            : (new Paciente($this->pdo))->porUtilizador($this->idUtilizador());

        if ($dados === null) {
            throw new ApiException(403, 'sem_registo', 'A tua conta não tem o registo associado ao perfil.');
        }

        Resposta::dados(['perfil' => $perfil] + $dados);
    }

    /** GET /especialidades */
    public function especialidades(): never
    {
        Resposta::dados((new Especialidade($this->pdo))->todas());
    }

    /** GET /notificacoes */
    public function notificacoes(): never
    {
        [$limite, $offset, $pagina] = $this->paginacao();
        $modelo = new Notificacao($this->pdo);

        $linhas = array_map(static function (array $n): array {
            $n['lida'] = (bool) $n['lida'];
            return $n;
        }, $modelo->doUtilizador($this->idUtilizador(), $limite, $offset));

        Resposta::dados($linhas, 200, [
            'pagina' => $pagina,
            'limite' => $limite,
            'quantidade' => count($linhas),
            'tem_mais' => count($linhas) === $limite,
            'nao_lidas' => $modelo->naoLidas($this->idUtilizador()),
        ]);
    }

    /** POST /notificacoes/{id}/lida */
    public function marcarLida(int $id): never
    {
        if (!(new Notificacao($this->pdo))->marcarLida($id, $this->idUtilizador())) {
            throw new ApiException(404, 'nao_encontrado', 'Notificação não encontrada.');
        }

        Resposta::semConteudo();
    }

    /** POST /notificacoes/lidas */
    public function marcarTodasLidas(): never
    {
        $quantidade = (new Notificacao($this->pdo))->marcarTodasLidas($this->idUtilizador());

        Resposta::dados(['marcadas' => $quantidade]);
    }
}
