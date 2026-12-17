<?php

/**
 * Devolve o URL completo de uma página do projecto.
 * Exemplo: url('admin/dashboard.php')
 */
if (!function_exists('url')) {
    function url(string $caminho = ''): string
    {
        return BASE_URL . '/' . ltrim($caminho, '/');
    }
}

/**
  * Redirecciona o utilizador para outra página do projecto.
 * Aceita caminhos relativos ('login.php', 'admin/facturas.php') e caminhos
 * já prefixados com BASE_URL.
 */
if (!function_exists('redirect')) {
    function redirect(string $pagina): void
    {
        // Só destinos internos: caminhos relativos ao projecto ou já prefixados
        // com BASE_URL. URLs externos são tratados como caminhos (evita open redirect).
        $interno = str_starts_with($pagina, BASE_URL . '/');

        header('Location: ' . ($interno ? $pagina : url($pagina)));
        exit;
    }
}

/**
 * Verifica se existe um utilizador autenticado.
 */
if (!function_exists('esta_autenticado')) {
    function esta_autenticado(): bool
    {
        return !empty($_SESSION['id_utilizador']);
    }
}

/**
 * Devolve o ID do utilizador autenticado.
 */
if (!function_exists('utilizador_actual_id')) {
    function utilizador_actual_id(): ?int
    {
        if (!esta_autenticado()) {
            return null;
        }

        return (int) $_SESSION['id_utilizador'];
    }
}

/**
 * Devolve o nome do utilizador autenticado.
 */
if (!function_exists('utilizador_actual_nome')) {
    function utilizador_actual_nome(): string
    {
        return (string) ($_SESSION['nome'] ?? 'Utilizador');
    }
}

/**
 * Obsoleta: usa perfil_actual(). Mantida só para não partir páginas
 * antigas. Devolve o perfil normalizado (ex.: 'medico', sem acento).
 */
if (!function_exists('utilizador_actual_perfil')) {
    function utilizador_actual_perfil(): string
    {
        return perfil_actual();
    }
}

/**
 * Configurações do sistema, lidas uma única vez por pedido.
 * Devolve $padrao se a chave não existir ou estiver vazia.
 */
if (!function_exists('config')) {
    function config(string $chave, ?string $padrao = null): ?string
    {
        $cache = config_cache();
        $valor = $cache[$chave] ?? '';

        return trim($valor) !== '' ? $valor : $padrao;
    }
}

/**
 * Cache interno das configurações. Chama config_cache(true) depois de
 * gravar configurações para forçar nova leitura.
 */
if (!function_exists('config_cache')) {
    function config_cache(bool $recarregar = false): array
    {
        static $cache = null;

        if ($cache === null || $recarregar) {
            $cache = [];

            try {
                global $pdo;

                foreach ($pdo->query('SELECT chave, valor FROM configuracoes') as $linha) {
                    $cache[$linha['chave']] = (string) $linha['valor'];
                }
            } catch (Throwable $e) {
                error_log('Erro ao ler configuracoes: ' . $e->getMessage());
            }
        }

        return $cache;
    }
}

/**
 * Mensagens flash (uma só forma em todo o sistema).
 * Tipos: sucesso, erro, aviso, info.
 */
if (!function_exists('flash_set')) {
    function flash_set(string $tipo, string $mensagem): void
    {
        $_SESSION['flash'] = ['tipo' => $tipo, 'mensagem' => $mensagem];
    }
}

if (!function_exists('flash_get')) {
    function flash_get(): ?array
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return is_array($flash) ? $flash : null;
    }
}

/**
 * Escreve o HTML da mensagem flash, se existir.
 */
if (!function_exists('flash_render')) {
    function flash_render(): void
    {
        $flash = flash_get();

        if ($flash === null) {
            return;
        }

        echo '<div class="alert ' . e(classe_alerta((string) $flash['tipo'])) . '">'
            . e($flash['mensagem']) . '</div>';
    }
}

/**
 * Lê um valor monetário escrito pelo utilizador e devolve-o como float,
 * ou null se o formato for inválido ou ambíguo.
 *
 * Aceita:  10.499,86 | 10499,86 | 10499.86 | 10499 | 500,5
 * Rejeita: 10.499 (seria 10,50 ou 10 499?), 1,234,56, texto, negativos.
 */
if (!function_exists('ler_valor_monetario')) {
    function ler_valor_monetario(string $texto): ?float
    {
        $texto = str_replace([' ', "\u{00A0}"], '', trim($texto));

        if ($texto === '') {
            return null;
        }

        // Milhares com ponto e cêntimos com vírgula: 10.499,86
        if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $texto)) {
            return (float) str_replace(['.', ','], ['', '.'], $texto);
        }

        // Cêntimos com vírgula, sem milhares: 10499,86
        if (preg_match('/^\d+,\d{1,2}$/', $texto)) {
            return (float) str_replace(',', '.', $texto);
        }

        // Cêntimos com ponto (1 ou 2 casas), ou inteiro: 10499.86 | 10499
        if (preg_match('/^\d+(\.\d{1,2})?$/', $texto)) {
            return (float) $texto;
        }

        return null;
    }
}

/**
 * Valida uma data no formato AAAA-MM-DD. Uma data vazia é considerada
 * válida (campo opcional); os campos obrigatórios verificam isso à parte.
 */
if (!function_exists('validar_data')) {
    function validar_data(string $data): bool
    {
        if ($data === '') {
            return true;
        }

        $objecto = DateTime::createFromFormat('!Y-m-d', $data);

        return $objecto !== false && $objecto->format('Y-m-d') === $data;
    }
}

/**
 * Valida um telefone moçambicano (opcional): móvel com 9 dígitos começado
 * por 8, ou fixo com 8 dígitos começado por 2, com ou sem +258/00258,
 * espaços, hífenes ou parêntesis.
 */
if (!function_exists('validar_telefone')) {
    function validar_telefone(string $telefone): bool
    {
        $telefone = preg_replace('/[\s\-().]/', '', trim($telefone));

        if ($telefone === '') {
            return true;
        }

        return preg_match('/^(?:\+258|00258)?(?:8\d{8}|2\d{7})$/', $telefone) === 1;
    }
}

/**
 * Classes CSS de um alerta a partir do tipo ('success', 'error', 'danger'...).
 * Devolve as duas convenções usadas no projecto (alert-success / success),
 * para funcionar com qualquer uma delas no admin.css.
 */
if (!function_exists('classe_alerta')) {
    function classe_alerta(string $tipo): string
    {
        return match ($tipo) {
            'success', 'sucesso' => 'alert-success success',
            'warning', 'aviso'   => 'alert-warning warning',
            'info'               => 'alert-info info',
            default              => 'alert-danger error',
        };
    }
}

