<?php
// Projeto Final - Painel ENADE - Grupo 02
// Salva (INSERT/UPDATE) uma ação de acompanhamento e processa o upload de anexo.
// Leonardo de Bortoli

require __DIR__ . '/../includes/conexao.php';
require __DIR__ . '/../includes/autenticacao.php';
exigir_login('../login.php');

const TAMANHO_MAXIMO_ANEXO = 2 * 1024 * 1024;
const EXTENSOES_PERMITIDAS = ['pdf', 'png', 'jpg', 'jpeg'];
const SITUACOES_ACAO = ['Planejada', 'Em andamento', 'Concluída'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
$removerAnexo = isset($_POST['remover_anexo']) && $_POST['remover_anexo'] === '1';

$dados = [
    'oferta_id'   => trim((string) ($_POST['oferta_id'] ?? '')),
    'titulo'      => trim((string) ($_POST['titulo'] ?? '')),
    'descricao'   => trim((string) ($_POST['descricao'] ?? '')),
    'situacao'    => trim((string) ($_POST['situacao'] ?? '')),
    'responsavel' => trim((string) ($_POST['responsavel'] ?? '')),
    'prazo'       => trim((string) ($_POST['prazo'] ?? '')),
];

// Se for edição, busca o registro atual no banco:
$atual = null;
if ($id > 0) {
    $stmt = $conexao->prepare('SELECT * FROM acoes WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $atual = $stmt->get_result()->fetch_assoc();

    if (!$atual) {
        http_response_code(404);
        exit('Ação não encontrada.');
    }
}

// Validação no servidor:
$erros = [];

$stmtOferta = $conexao->prepare('SELECT id FROM ofertas WHERE id = ?');
$stmtOferta->bind_param('s', $dados['oferta_id']);
$stmtOferta->execute();
if (!$stmtOferta->get_result()->fetch_assoc()) {
    $erros[] = 'Selecione uma oferta válida.';
}

if ($dados['titulo'] === '' || mb_strlen($dados['titulo']) > 120) {
    $erros[] = 'Informe um título com até 120 caracteres.';
}
if ($dados['descricao'] === '') {
    $erros[] = 'Informe a descrição da ação.';
}
if (!in_array($dados['situacao'], SITUACOES_ACAO, true)) {
    $erros[] = 'Selecione uma situação válida.';
}
if ($dados['responsavel'] === '' || mb_strlen($dados['responsavel']) > 100) {
    $erros[] = 'Informe o responsável com até 100 caracteres.';
}
$dataValida = DateTime::createFromFormat('Y-m-d', $dados['prazo']);
if (!$dataValida || $dataValida->format('Y-m-d') !== $dados['prazo']) {
    $erros[] = 'Informe uma data de prazo válida.';
}

// Validação do upload (ordem da Aula 12: erro -> tamanho -> extensão -> novo nome -> mover):
$arquivo = $_FILES['anexo'] ?? null;
$diretorioUploads = __DIR__ . '/../uploads';
$novoNomeArquivo = null;
$novoNomeOriginal = null;
$destinoNovo = null;

if ($arquivo && $arquivo['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($arquivo['error'] === UPLOAD_ERR_INI_SIZE || $arquivo['error'] === UPLOAD_ERR_FORM_SIZE) {
        $erros[] = 'O anexo deve ter no máximo 2 MB.';
    } elseif ($arquivo['error'] !== UPLOAD_ERR_OK) {
        $erros[] = 'Falha ao enviar o anexo (código ' . $arquivo['error'] . ').';
    } elseif ($arquivo['size'] > TAMANHO_MAXIMO_ANEXO) {
        $erros[] = 'O anexo deve ter no máximo 2 MB.';
    } else {
        $extensao = strtolower(pathinfo($arquivo['name'], PATHINFO_EXTENSION));
        if (!in_array($extensao, EXTENSOES_PERMITIDAS, true)) {
            $erros[] = 'Formato não permitido. Envie PDF, PNG, JPG ou JPEG.';
        } else {
            if (!is_dir($diretorioUploads)) {
                mkdir($diretorioUploads, 0775, true);
            }
            $novoNomeArquivo = bin2hex(random_bytes(8)) . '.' . $extensao;
            $novoNomeOriginal = basename($arquivo['name']);
            $destinoNovo = $diretorioUploads . '/' . $novoNomeArquivo;
        }
    }
}

// Se houve erro, volta para o formulário (PRG):
if ($erros) {
    $_SESSION['erros_formulario'] = $erros;
    $_SESSION['dados_formulario'] = $dados;
    header('Location: formulario.php' . ($id > 0 ? '?id=' . $id : ''));
    exit;
}

// Define como fica o anexo no banco (manter, substituir ou remover):
$anexoArquivo = $atual['anexo_arquivo'] ?? null;
$anexoNomeOriginal = $atual['anexo_nome_original'] ?? null;
$arquivoAntigoParaApagar = null;

if ($novoNomeArquivo !== null) {
    // Move primeiro; se falhar, não grava no banco:
    if (!move_uploaded_file($arquivo['tmp_name'], $destinoNovo)) {
        $_SESSION['erros_formulario'] = ['Não foi possível gravar o anexo na pasta uploads/.'];
        $_SESSION['dados_formulario'] = $dados;
        header('Location: formulario.php' . ($id > 0 ? '?id=' . $id : ''));
        exit;
    }
    if (!empty($atual['anexo_arquivo'])) {
        $arquivoAntigoParaApagar = $atual['anexo_arquivo'];
    }
    $anexoArquivo = $novoNomeArquivo;
    $anexoNomeOriginal = $novoNomeOriginal;
} elseif ($removerAnexo && !empty($atual['anexo_arquivo'])) {
    $arquivoAntigoParaApagar = $atual['anexo_arquivo'];
    $anexoArquivo = null;
    $anexoNomeOriginal = null;
}

// Grava no banco:
if ($id > 0) {
    $stmt = $conexao->prepare(
        'UPDATE acoes
         SET oferta_id = ?, titulo = ?, descricao = ?, situacao = ?, responsavel = ?, prazo = ?, anexo_nome_original = ?, anexo_arquivo = ?
         WHERE id = ?'
    );
    $stmt->bind_param(
        'ssssssssi',
        $dados['oferta_id'],
        $dados['titulo'],
        $dados['descricao'],
        $dados['situacao'],
        $dados['responsavel'],
        $dados['prazo'],
        $anexoNomeOriginal,
        $anexoArquivo,
        $id
    );
    $stmt->execute();
    $_SESSION['mensagem_sucesso'] = 'Ação atualizada com sucesso.';
} else {
    $stmt = $conexao->prepare(
        'INSERT INTO acoes (oferta_id, titulo, descricao, situacao, responsavel, prazo, anexo_nome_original, anexo_arquivo)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'ssssssss',
        $dados['oferta_id'],
        $dados['titulo'],
        $dados['descricao'],
        $dados['situacao'],
        $dados['responsavel'],
        $dados['prazo'],
        $anexoNomeOriginal,
        $anexoArquivo
    );
    $stmt->execute();
    $_SESSION['mensagem_sucesso'] = 'Ação cadastrada com sucesso.';
}

// Apaga o arquivo antigo se foi substituído ou removido:
if ($arquivoAntigoParaApagar !== null) {
    $caminhoAntigo = $diretorioUploads . '/' . basename($arquivoAntigoParaApagar);
    if (is_file($caminhoAntigo)) {
        unlink($caminhoAntigo);
    }
}

header('Location: ../painel.php?oferta=' . urlencode($dados['oferta_id']));
exit;