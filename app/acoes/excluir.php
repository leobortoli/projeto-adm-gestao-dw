<?php
// Projeto Final - Painel ENADE - Grupo 02
// Exclui uma ação de acompanhamento e apaga o anexo físico, se houver.
// Leonardo de Bortoli

require __DIR__ . '/../includes/conexao.php';
require __DIR__ . '/../includes/autenticacao.php';
exigir_login('../login.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit('ID inválido.');
}

$stmt = $conexao->prepare('SELECT id, oferta_id, anexo_arquivo FROM acoes WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$acao = $stmt->get_result()->fetch_assoc();

if (!$acao) {
    http_response_code(404);
    exit('Ação não encontrada.');
}

$stmtDel = $conexao->prepare('DELETE FROM acoes WHERE id = ?');
$stmtDel->bind_param('i', $id);
$stmtDel->execute();

if (!empty($acao['anexo_arquivo'])) {
    $caminho = __DIR__ . '/../uploads/' . basename($acao['anexo_arquivo']);
    if (is_file($caminho)) {
        unlink($caminho);
    }
}

$_SESSION['mensagem_sucesso'] = 'Ação excluída com sucesso.';
header('Location: ../painel.php?oferta=' . urlencode($acao['oferta_id']));
exit;
