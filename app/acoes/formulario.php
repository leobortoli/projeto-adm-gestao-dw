<?php
// Projeto Final - Painel ENADE - Grupo 02
// Formulário de cadastro e edição de ação de acompanhamento.
// Leonardo de Bortoli

require __DIR__ . '/../includes/conexao.php';
require __DIR__ . '/../includes/autenticacao.php';
exigir_login('../login.php');

const SITUACOES_ACAO = ['Planejada', 'Em andamento', 'Concluída'];

// Busca as ofertas para o select:
$ofertas = $conexao->query('SELECT id, curso, grau_academico, modalidade FROM ofertas ORDER BY id')->fetch_all(MYSQLI_ASSOC);

// Se veio ?id=, é edição:
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (isset($_GET['id']) && ($id === false || $id <= 0)) {
    http_response_code(400);
    exit('ID inválido.');
}

$acao = null;
if ($id) {
    $stmt = $conexao->prepare('SELECT * FROM acoes WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $acao = $stmt->get_result()->fetch_assoc();

    if (!$acao) {
        http_response_code(404);
        exit('Ação não encontrada.');
    }
} else {
    $acao = [
        'id' => '',
        'oferta_id' => $_GET['oferta'] ?? ($ofertas[0]['id'] ?? ''),
        'titulo' => '',
        'descricao' => '',
        'situacao' => 'Planejada',
        'responsavel' => '',
        'prazo' => '',
        'anexo_nome_original' => null,
        'anexo_arquivo' => null,
    ];
}

// Recupera erros e dados preenchidos caso o salvar.php tenha redirecionado de volta:
$erros = $_SESSION['erros_formulario'] ?? [];
$antigos = $_SESSION['dados_formulario'] ?? [];
unset($_SESSION['erros_formulario'], $_SESSION['dados_formulario']);
$acao = array_merge($acao, $antigos);

$tituloPagina = $id ? 'Editar ação' : 'Nova ação';
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($tituloPagina) ?> - Painel ENADE</title>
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
            <h1 class="h3 mb-0"><?= htmlspecialchars($tituloPagina) ?></h1>
            <a class="btn btn-outline-secondary btn-sm" href="../painel.php">Voltar ao painel</a>
        </div>

        <?php if ($erros): ?>
            <div class="alert alert-danger">
                <strong>Revise o formulário:</strong>
                <ul class="mb-1">
                    <?php foreach ($erros as $erro): ?>
                        <li><?= htmlspecialchars($erro) ?></li>
                    <?php endforeach; ?>
                </ul>
                <small>Se você havia escolhido um anexo, selecione o arquivo novamente antes de salvar.</small>
            </div>
        <?php endif; ?>

        <form class="card card-body shadow-sm" method="post" enctype="multipart/form-data" action="salvar.php" novalidate>
            <input type="hidden" name="id" value="<?= htmlspecialchars((string) $acao['id']) ?>">

            <div class="mb-3">
                <label class="form-label" for="oferta_id">Oferta</label>
                <select class="form-select" id="oferta_id" name="oferta_id" required>
                    <?php foreach ($ofertas as $oferta): ?>
                        <option value="<?= htmlspecialchars($oferta['id']) ?>" <?= $acao['oferta_id'] === $oferta['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($oferta['id'] . ' - ' . $oferta['curso'] . ' (' . $oferta['grau_academico'] . ' / ' . $oferta['modalidade'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label" for="titulo">Título</label>
                <input class="form-control" id="titulo" name="titulo" maxlength="120" required value="<?= htmlspecialchars($acao['titulo']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label" for="descricao">Descrição</label>
                <textarea class="form-control" id="descricao" name="descricao" rows="4" required><?= htmlspecialchars($acao['descricao']) ?></textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="situacao">Situação</label>
                    <select class="form-select" id="situacao" name="situacao" required>
                        <?php foreach (SITUACOES_ACAO as $sit): ?>
                            <option value="<?= htmlspecialchars($sit) ?>" <?= $acao['situacao'] === $sit ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sit) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label" for="responsavel">Responsável</label>
                    <input class="form-control" id="responsavel" name="responsavel" maxlength="100" required value="<?= htmlspecialchars($acao['responsavel']) ?>">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label" for="prazo">Prazo</label>
                    <input class="form-control" id="prazo" name="prazo" type="date" required value="<?= htmlspecialchars($acao['prazo']) ?>">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="anexo">Anexo (opcional)</label>
                <input class="form-control" id="anexo" name="anexo" type="file" accept=".pdf,.png,.jpg,.jpeg">
                <div class="form-text">PDF, PNG, JPG ou JPEG. Tamanho máximo: 2 MB.</div>
            </div>

            <?php if (!empty($acao['anexo_arquivo'])): ?>
                <div class="alert alert-secondary py-2 mb-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>
                            Anexo atual:
                            <a target="_blank" href="../uploads/<?= rawurlencode($acao['anexo_arquivo']) ?>">
                                <?= htmlspecialchars($acao['anexo_nome_original'] ?: $acao['anexo_arquivo']) ?>
                            </a>
                        </span>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="remover_anexo" name="remover_anexo" value="1">
                            <label class="form-check-label text-danger" for="remover_anexo">Remover anexo atual</label>
                        </div>
                    </div>
                    <small class="text-muted">Se enviar um novo arquivo acima, ele substituirá o atual automaticamente.</small>
                </div>
            <?php endif; ?>

            <div class="d-flex gap-2">
                <button class="btn btn-primary" type="submit">Salvar ação</button>
                <a class="btn btn-outline-secondary" href="../painel.php">Cancelar</a>
            </div>
        </form>
    </main>
</body>
</html>