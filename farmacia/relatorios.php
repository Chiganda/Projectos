<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_role([PERFIL_FARMACEUTICO,PERFIL_ADMIN]);

(new RelatorioController($pdo))->mostrar('farmacia');
