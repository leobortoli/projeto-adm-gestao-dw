<?php
declare(strict_types=1);

function exigir_login(string $caminhoLogin = 'login.php'): void
{
    if (!isset($_SESSION['usuario_id'])) {
        header('Location: ' . $caminhoLogin . '?bloqueado=1');
        exit;
    }
}
