<?php
// Projeto Final - Painel ENADE - Grupo 02
// Visualização detalhada de uma ação de acompanhamento.
// Leonardo de Bortoli

require __DIR__ . '/../includes/conexao.php';
require __DIR__ . '/../includes/autenticacao.php';
exigir_login('../login.php');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit('ID inválido.');
}

$stmt = $conexao->prepare(
    'SELECT a.*, o.curso, o.grau_academico, o.modalidade
     FROM acoes a
     JOIN ofertas o ON o.id = a.oferta_id
     WHERE a.id = ?'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$acao = $stmt->get_result()->fetch_assoc();

if (!$acao) {
    http_response_code(404);
    exit('Ação não encontrada.');
}

$prazoFormatado = date('d/m/Y', strtotime($acao['prazo']));
$criadoEm = date('d/m/Y H:i', strtotime($acao['criado_em']));
$atualizadoEm = date('d/m/Y H:i', strtotime($acao['atualizado_em']));
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Detalhes da ação - Painel ENADE</title>
    <link rel="stylesheet" href="../assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/estilo.css">
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-primary mb-4">
        <div class="container">
            <a class="navbar-brand" href="../painel.php">Painel ENADE</a>
            <span class="navbar-text ms-auto me-3">Olá, <?= htmlspecialchars($_SESSION['usuario_nome']) ?></span>
            <a class="btn btn-outline-light btn-sm" href="../logout.php">Sair</a>
        </div>
    </nav>

    <main class="container pb-5" style="max-width: 760px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h1 class="h3 mb-0">Detalhes da ação</h1>
            <a class="btn btn-outline-secondary btn-sm" href="../painel.php?oferta=<?= urlencode($acao['oferta_id']) ?>">Voltar ao painel</a>
        </div>

        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><?= htmlspecialchars($acao['titulo']) ?></strong>
                <span class="badge text-bg-primary"><?= htmlspecialchars($acao['situacao']) ?></span>
            </div>
            <div class="card-body">
                <p class="text-secondary mb-3">
                    <strong>Oferta:</strong>
                    <?= htmlspecialchars($acao['oferta_id'] . ' - ' . $acao['curso'] . ' (' . $acao['grau_academico'] . ' / ' . $acao['modalidade'] . ')') ?>
                </p>

                <h2 class="h6">Descrição</h2>
                <p class="mb-4"><?= nl2br(htmlspecialchars($acao['descricao'])) ?></p>

                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <strong>Responsável:</strong><br>
                        <?= htmlspecialchars($acao['responsavel']) ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <strong>Prazo:</strong><br>
                        <?= htmlspecialchars($prazoFormatado) ?>
                    </div>
                </div>

                <div class="mb-4">
                    <strong>Anexo:</strong><br>
                    <?php if (!empty($acao['anexo_arquivo'])): ?>
                        <a class="btn btn-outline-primary btn-sm mt-1" target="_blank" href="../uploads/<?= rawurlencode($acao['anexo_arquivo']) ?>">
                            Abrir anexo (<?= htmlspecialchars($acao['anexo_nome_original'] ?: $acao['anexo_arquivo']) ?>)
                        </a>
                    <?php else: ?>
                        <span class="text-secondary">Nenhum anexo enviado.</span>
                    <?php endif; ?>
                </div>

                <small class="text-muted d-block mb-3">
                    Criado em <?= $criadoEm ?> · Atualizado em <?= $atualizadoEm ?>
                </small>

                <div class="d-flex gap-2">
                    <a class="btn btn-primary" href="formulario.php?id=<?= (int) $acao['id'] ?>">Editar</a>
                    <form method="post" action="excluir.php" onsubmit="return confirm('Tem certeza que deseja excluir esta ação?');">
                        <input type="hidden" name="id" value="<?= (int) $acao['id'] ?>">
                        <button class="btn btn-outline-danger" type="submit">Excluir</button>
                    </form>
                </div>
            </div>
        </div>
    </main>
</body>
</html>