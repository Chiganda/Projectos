<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

(new RelatorioController($pdo))->mostrar('financeiro');
