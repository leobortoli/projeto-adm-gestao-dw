<?php
// Projeto Final - Painel ENADE - Grupo 02
// Painel: filtro de oferta e edição, cards, barras, histórico, observações e ações da oferta.
// Murilo Alves (base) / Leo Quadros (parte B: cards, barras, histórico e observações).

//Só entra quem fez login:
require __DIR__ . '/includes/conexao.php';
require __DIR__ . '/includes/autenticacao.php';

const ORIGEM_OFICIAL = 'OFICIAL_INEP';

//Nota ou conceito no formato brasileiro (vírgula nos decimais):
function formatarNumero($valor, $casas = 2)
{
    return number_format((float) $valor, $casas, ',', '.');
}

//Participação = participantes / inscritos * 100 (ou null se não houver inscritos):
function calcularParticipacao($linha)
{
    if ($linha['inscritos'] > 0) {
        return $linha['participantes'] / $linha['inscritos'] * 100;
    }
    return null;
}

//Texto da participação para mostrar na tela:
function textoParticipacao($linha)
{
    $participacao = calcularParticipacao($linha);
    if ($participacao === null) {
        return 'Não disponível';
    }
    return formatarNumero($participacao) . '%';
}

//Largura da barra de 0 a 100 (nota fora da faixa não estoura a barra):
function larguraBarra($nota)
{
    return max(0, min(100, (float) $nota));
}

//Ofertas do recorte (se a oferta da URL não existir, usa a primeira):
$ofertas = $conexao->query('SELECT id, curso, grau_academico, modalidade FROM ofertas ORDER BY id')->fetch_all(MYSQLI_ASSOC);
$idOferta = $_GET['oferta'] ?? '';
if (!is_string($idOferta) || !in_array($idOferta, array_column($ofertas, 'id'), true)) {
    $idOferta = $ofertas[0]['id'];
}

//Histórico: todas as edições da oferta, da mais nova para a mais antiga:
$consulta = $conexao->prepare('SELECT * FROM resultados WHERE oferta_id = ? ORDER BY ano DESC');
$consulta->bind_param('s', $idOferta);
$consulta->execute();
$historico = $consulta->get_result()->fetch_all(MYSQLI_ASSOC);
$anos = array_column($historico, 'ano');

//Edição escolhida (se não vier ano ou o ano não existir na oferta, mostra a mais nova):
$anoPedido = filter_input(INPUT_GET, 'ano', FILTER_VALIDATE_INT);
$avisoAno = '';
if ($anoPedido !== null && $anoPedido !== false && !in_array((string) $anoPedido, $anos)) {
    $avisoAno = 'A edição ' . $anoPedido . ' não existe para esta oferta. Mostrando a mais recente.';
}
if (isset($_GET['ano']) && $anoPedido === false) {
    $avisoAno = 'Edição inválida. Mostrando a mais recente.';
}
$anoEscolhido = ($anoPedido && in_array((string) $anoPedido, $anos)) ? (int) $anoPedido : (int) ($anos[0] ?? 0);

//Resultado da edição escolhida e da edição anterior (para comparar):
$resultado = null;
$anterior = null;
foreach ($historico as $posicao => $linha) {
    if ((int) $linha['ano'] == $anoEscolhido) {
        $resultado = $linha;
        $anterior = $historico[$posicao + 1] ?? null;
        break;
    }
}

//Duas observações sobre os indicadores (calculadas com os números da edição escolhida):
$observacoes = [];
if ($resultado) {
    $diferenca = (float) $resultado['nota_formacao_geral'] - (float) $resultado['nota_componente_especifico'];
    if (abs($diferenca) < 0.005) {
        $observacoes[] = 'Em ' . $resultado['ano'] . ', a Formação Geral e o Componente Específico tiveram a mesma nota.';
    } elseif ($diferenca > 0) {
        $observacoes[] = 'Em ' . $resultado['ano'] . ', a Formação Geral (' . formatarNumero($resultado['nota_formacao_geral']) . ') ficou ' . formatarNumero($diferenca) . ' pontos acima do Componente Específico (' . formatarNumero($resultado['nota_componente_especifico']) . ').';
    } else {
        $observacoes[] = 'Em ' . $resultado['ano'] . ', o Componente Específico (' . formatarNumero($resultado['nota_componente_especifico']) . ') ficou ' . formatarNumero(-$diferenca) . ' pontos acima da Formação Geral (' . formatarNumero($resultado['nota_formacao_geral']) . ').';
    }

    if ($anterior) {
        $variacao = (float) $resultado['conceito_continuo'] - (float) $anterior['conceito_continuo'];
        if (abs($variacao) < 0.00005) {
            $textoVariacao = 'ficou estável';
        } elseif ($variacao > 0) {
            $textoVariacao = 'subiu ' . formatarNumero($variacao, 4);
        } else {
            $textoVariacao = 'caiu ' . formatarNumero(-$variacao, 4);
        }
        $observacao = 'O conceito ENADE contínuo ' . $textoVariacao . ' em relação a ' . $anterior['ano'] . ' (de ' . formatarNumero($anterior['conceito_continuo'], 4) . ' para ' . formatarNumero($resultado['conceito_continuo'], 4) . ').';
        if ($resultado['origem_dado'] != ORIGEM_OFICIAL || $anterior['origem_dado'] != ORIGEM_OFICIAL) {
            $observacao .= ' Atenção: pelo menos uma das edições comparadas é simulada, então isto não é evolução real do curso.';
        }
        $observacoes[] = $observacao;
    } else {
        $observacoes[] = 'Não há edição anterior para comparar: série histórica limitada.';
    }
}

//Ações de acompanhamento da oferta (CRUD em acoes/):
$consulta = $conexao->prepare('SELECT id, titulo, situacao, responsavel, prazo, anexo_nome_original, anexo_arquivo FROM acoes WHERE oferta_id = ? ORDER BY prazo ASC, id DESC');
$consulta->bind_param('s', $idOferta);
$consulta->execute();
$acoes = $consulta->get_result()->fetch_all(MYSQLI_ASSOC);

//Mensagem de sucesso deixada pelas páginas de ações (salvar e excluir):
$mensagemSucesso = $_SESSION['mensagem_sucesso'] ?? '';
unset($_SESSION['mensagem_sucesso']);
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Painel ENADE</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-primary mb-4">
        <div class="container">
            <a class="navbar-brand" href="painel.php">Painel ENADE</a>
            <span class="navbar-text ms-auto me-3">Olá, <?= htmlspecialchars($_SESSION['usuario_nome']) ?></span>
            <a class="btn btn-outline-light btn-sm" href="logout.php">Sair</a>
        </div>
    </nav>

    <main class="container pb-5">
        <h1 class="h3 mb-3">Painel de indicadores ENADE</h1>

        <?php if ($mensagemSucesso != ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($mensagemSucesso) ?></div>
        <?php endif; ?>
        <?php if ($avisoAno != ''): ?>
            <div class="alert alert-warning"><?= htmlspecialchars($avisoAno) ?></div>
        <?php endif; ?>

        <!-- Filtros: -->
        <form class="card card-body mb-4" method="get">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="oferta">Oferta</label>
                    <select class="form-select" id="oferta" name="oferta">
                        <?php foreach ($ofertas as $oferta): ?>
                            <option value="<?= htmlspecialchars($oferta['id']) ?>" <?= $oferta['id'] == $idOferta ? 'selected' : '' ?>>
                                <?= htmlspecialchars($oferta['curso'] . ' - ' . $oferta['grau_academico'] . ' - ' . $oferta['modalidade']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="ano">Edição</label>
                    <select class="form-select" id="ano" name="ano">
                        <?php foreach ($anos as $ano): ?>
                            <option value="<?= $ano ?>" <?= $ano == $anoEscolhido ? 'selected' : '' ?>><?= $ano ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <button class="btn btn-primary w-100" type="submit">Consultar</button>
                </div>
            </div>
        </form>

        <?php if (!$resultado): ?>
            <div class="alert alert-secondary">Sem dados para esta oferta/edição.</div>
        <?php else: ?>
            <?php $oficial = $resultado['origem_dado'] == ORIGEM_OFICIAL; ?>

            <!-- Título da edição e selo de origem: -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h5 mb-0"><?= htmlspecialchars($idOferta) ?> - edição <?= $resultado['ano'] ?></h2>
                <?php if ($oficial): ?>
                    <span class="badge text-bg-success">Oficial (Inep)</span>
                <?php else: ?>
                    <span class="badge text-bg-warning">Simulado didático</span>
                <?php endif; ?>
            </div>
            <?php if (!$oficial && $resultado['aviso'] != ''): ?>
                <div class="alert alert-warning py-2"><?= htmlspecialchars($resultado['aviso']) ?></div>
            <?php endif; ?>

            <!-- Cards: conceito contínuo, faixa e participação: -->
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-4">
                    <div class="card h-100">
                        <div class="card-body">
                            <h3 class="h6 text-secondary">Conceito ENADE contínuo</h3>
                            <p class="display-6 mb-0"><?= formatarNumero($resultado['conceito_continuo'], 4) ?></p>
                            <small class="text-secondary">escala de 0 a 5</small>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="card h-100">
                        <div class="card-body">
                            <h3 class="h6 text-secondary">Conceito ENADE faixa</h3>
                            <p class="display-6 mb-0"><?= htmlspecialchars($resultado['conceito_faixa']) ?></p>
                            <small class="text-secondary"><?= $resultado['conceito_faixa'] == 'SC' ? 'sem conceito' : 'de 1 a 5' ?></small>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="card h-100">
                        <div class="card-body">
                            <h3 class="h6 text-secondary">Participação</h3>
                            <p class="display-6 mb-0"><?= textoParticipacao($resultado) ?></p>
                            <small class="text-secondary"><?= $resultado['participantes'] ?> de <?= $resultado['inscritos'] ?> inscritos</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Barras de 0 a 100: Formação Geral e Componente Específico: -->
            <div class="card mb-4">
                <div class="card-body">
                    <h3 class="h6 mb-3">Desempenho por componente (nota de 0 a 100)</h3>
                    <?php
                    $barras = [
                        'Formação Geral' => $resultado['nota_formacao_geral'],
                        'Componente Específico' => $resultado['nota_componente_especifico'],
                    ];
                    ?>
                    <?php foreach ($barras as $nome => $nota): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between">
                                <span><?= $nome ?></span>
                                <strong><?= formatarNumero($nota) ?></strong>
                            </div>
                            <div class="progress" role="progressbar" aria-label="<?= $nome ?>" aria-valuenow="<?= larguraBarra($nota) ?>" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar" style="width: <?= larguraBarra($nota) ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Síntese: ponto forte, ponto de atenção e observações: -->
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-6">
                    <div class="card h-100 border-success border-start border-4">
                        <div class="card-body">
                            <h3 class="h6 text-success">Ponto forte</h3>
                            <p class="mb-0"><?= htmlspecialchars($resultado['ponto_forte']) ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <div class="card h-100 border-warning border-start border-4">
                        <div class="card-body">
                            <h3 class="h6 text-warning-emphasis">Ponto de atenção</h3>
                            <p class="mb-0"><?= htmlspecialchars($resultado['ponto_atencao']) ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-body">
                    <h3 class="h6">Observações sobre os indicadores</h3>
                    <ol class="mb-0">
                        <?php foreach ($observacoes as $observacao): ?>
                            <li><?= htmlspecialchars($observacao) ?></li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            </div>

            <!-- Fonte do dado oficial: -->
            <?php if ($oficial && $resultado['fonte_oficial'] != ''): ?>
                <p class="small text-secondary">Fonte oficial: <a href="<?= htmlspecialchars($resultado['fonte_oficial']) ?>" target="_blank" rel="noopener">arquivo do Inep (<?= $resultado['ano'] ?>)</a></p>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Histórico: todas as edições da oferta: -->
        <section class="card mb-4">
            <div class="card-header"><strong>Histórico da oferta <?= htmlspecialchars($idOferta) ?></strong></div>
            <div class="card-body">
                <?php if (count($historico) == 0): ?>
                    <p class="text-secondary mb-0">Sem dados para esta oferta.</p>
                <?php else: ?>
                    <?php if (count($historico) == 1): ?>
                        <div class="alert alert-info">Série histórica limitada: só há uma edição cadastrada para esta oferta.</div>
                    <?php endif; ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Edição</th>
                                    <th scope="col" class="text-end">Contínuo</th>
                                    <th scope="col" class="text-end">Variação</th>
                                    <th scope="col">Faixa</th>
                                    <th scope="col" class="text-end">Participação</th>
                                    <th scope="col" class="text-end">Form. Geral</th>
                                    <th scope="col" class="text-end">Comp. Específico</th>
                                    <th scope="col">Origem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($historico as $posicao => $linha): ?>
                                    <?php
                                    $linhaAnterior = $historico[$posicao + 1] ?? null;
                                    $variacaoLinha = $linhaAnterior ? (float) $linha['conceito_continuo'] - (float) $linhaAnterior['conceito_continuo'] : null;
                                    ?>
                                    <tr class="<?= (int) $linha['ano'] == $anoEscolhido ? 'table-primary' : '' ?>">
                                        <th scope="row"><a href="painel.php?oferta=<?= urlencode($idOferta) ?>&amp;ano=<?= (int) $linha['ano'] ?>"><?= $linha['ano'] ?></a></th>
                                        <td class="text-end"><?= formatarNumero($linha['conceito_continuo'], 4) ?></td>
                                        <td class="text-end">
                                            <?php if ($variacaoLinha === null): ?>
                                                <span class="text-secondary">-</span>
                                            <?php elseif (abs($variacaoLinha) < 0.00005): ?>
                                                <span class="text-secondary">0,0000</span>
                                            <?php elseif ($variacaoLinha > 0): ?>
                                                <span class="text-success">+<?= formatarNumero($variacaoLinha, 4) ?></span>
                                            <?php else: ?>
                                                <span class="text-danger">-<?= formatarNumero(-$variacaoLinha, 4) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($linha['conceito_faixa']) ?></td>
                                        <td class="text-end"><?= textoParticipacao($linha) ?></td>
                                        <td class="text-end"><?= formatarNumero($linha['nota_formacao_geral']) ?></td>
                                        <td class="text-end"><?= formatarNumero($linha['nota_componente_especifico']) ?></td>
                                        <td>
                                            <?php if ($linha['origem_dado'] == ORIGEM_OFICIAL): ?>
                                                <span class="badge text-bg-success">Oficial</span>
                                            <?php else: ?>
                                                <span class="badge text-bg-warning">Simulado</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Ações de acompanhamento da oferta (CRUD em acoes/): -->
        <section class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <strong>Ações de acompanhamento (<?= htmlspecialchars($idOferta) ?>)</strong>
                <a class="btn btn-primary btn-sm" href="acoes/formulario.php?oferta=<?= urlencode($idOferta) ?>">+ Nova ação</a>
            </div>
            <div class="card-body">
                <?php if (!$acoes): ?>
                    <p class="text-secondary mb-0">Nenhuma ação cadastrada para esta oferta.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Título</th>
                                    <th scope="col">Situação</th>
                                    <th scope="col">Responsável</th>
                                    <th scope="col">Prazo</th>
                                    <th scope="col">Anexo</th>
                                    <th scope="col" class="text-end">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($acoes as $acao): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($acao['titulo']) ?></td>
                                        <td><span class="badge text-bg-secondary"><?= htmlspecialchars($acao['situacao']) ?></span></td>
                                        <td><?= htmlspecialchars($acao['responsavel']) ?></td>
                                        <td><?= date('d/m/Y', strtotime($acao['prazo'])) ?></td>
                                        <td>
                                            <?php if (!empty($acao['anexo_arquivo'])): ?>
                                                <a target="_blank" rel="noopener" href="uploads/<?= rawurlencode($acao['anexo_arquivo']) ?>"><?= htmlspecialchars($acao['anexo_nome_original'] ?: 'Abrir') ?></a>
                                            <?php else: ?>
                                                <span class="text-secondary">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a class="btn btn-outline-secondary btn-sm" href="acoes/visualizar.php?id=<?= (int) $acao['id'] ?>">Visualizar</a>
                                            <a class="btn btn-outline-primary btn-sm" href="acoes/formulario.php?id=<?= (int) $acao['id'] ?>">Editar</a>
                                            <form class="d-inline" method="post" action="acoes/excluir.php" onsubmit="return confirm('Tem certeza que deseja excluir esta ação?');">
                                                <input type="hidden" name="id" value="<?= (int) $acao['id'] ?>">
                                                <button class="btn btn-outline-danger btn-sm" type="submit">Excluir</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </main>
</body>
</html>
