<?php

declare(strict_types=1);

/** Ponto de entrada: todas as requisições passam por aqui. */

// Servidor embutido do PHP (php -S): entrega arquivos estáticos direto
if (PHP_SAPI === 'cli-server') {
    $arquivo = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($arquivo)) {
        return false;
    }
}

$app = require __DIR__ . '/../config/bootstrap.php';
$app->run();
