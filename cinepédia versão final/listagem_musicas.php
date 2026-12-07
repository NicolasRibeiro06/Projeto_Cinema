<?php
/*
 * =============================================
 * ARQUIVO: listagem_musicas.php
 * FUNÇÃO: Biblioteca de Filmes — listar e filtrar
 * =============================================
 */
include('valida_sessao.php');
include('conexao.php');

mysqli_report(MYSQLI_REPORT_OFF);

$mensagem = null;
$tipo_msg = null;

// -----------------------------------------------
// FUNÇÃO: Extrair ID do vídeo do YouTube
// -----------------------------------------------
function getYoutubeVideoId(string $url): string {
    $patterns = [
        '/youtube\.com\/watch\?v=([^\&\?\/]+)/',
        '/youtube\.com\/embed\/([^\&\?\/]+)/',
        '/youtube\.com\/v\/([^\&\?\/]+)/',
        '/youtu\.be\/([^\&\?\/]+)/'
    ];
    foreach ($patterns as $p) {
        if (preg_match($p, $url, $m)) {
            return $m[1];
        }
    }
    return "";
}

// -----------------------------------------------
// DELETE
// -----------------------------------------------
if (isset($_GET['delete_id'])) {
    $id = intval($_GET['delete_id']);
    if ($id > 0) {
        $stmt = $conn->prepare("SELECT imagem_capa FROM filmes WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $arq = $res ? $res->fetch_assoc() : null;
            $stmt->close();

            if ($arq && !empty($arq['imagem_capa']) && file_exists($arq['imagem_capa'])) {
                @unlink($arq['imagem_capa']);
            }
        }

        $stmt = $conn->prepare("DELETE FROM filmes WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $tipo_msg = "success";
                $mensagem = "Filme excluído!";
            } else {
                $tipo_msg = "error";
                $mensagem = "Erro ao excluir: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $tipo_msg = "error";
            $mensagem = "Erro ao preparar exclusão: " . $conn->error;
        }
    }
}

// -----------------------------------------------
// MONTAGEM DOS FILTROS DINÂMICOS
// -----------------------------------------------
$where  = "1=1";
$params = [];
$types  = "";

if (!empty($_GET['ator'])) {
    $where   .= " AND a.id = ?";
    $params[] = intval($_GET['ator']);
    $types   .= "i";
}

if (!empty($_GET['genero'])) {
    $where   .= " AND f.genero LIKE ?";
    $params[] = "%" . trim($_GET['genero']) . "%";
    $types   .= "s";
}

if (!empty($_GET['busca'])) {
    $where   .= " AND (f.titulo LIKE ? OR f.Diretor LIKE ? OR a.nome LIKE ?)";
    $busca    = "%" . trim($_GET['busca']) . "%";
    $params[] = $busca;
    $params[] = $busca;
    $params[] = $busca;
    $types   .= "sss";
}

// Carrega os selects de filtro
$atores  = $conn->query("SELECT id, nome FROM atores ORDER BY nome");
$generos = $conn->query("SELECT DISTINCT genero FROM filmes WHERE genero IS NOT NULL AND genero != '' ORDER BY genero");

if (!$atores || !$generos) {
    die("Erro ao carregar filtros do banco: " . $conn->error);
}

// -----------------------------------------------
// CONSULTA PRINCIPAL COM FILTROS
// -----------------------------------------------
$sql = "SELECT f.*, a.nome AS ator_nome
        FROM filmes f
        LEFT JOIN atores a ON f.atores_id = a.id
        WHERE $where
        ORDER BY a.nome, f.titulo";

$filmes = false;

if (!empty($params)) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Erro na consulta SQL: " . $conn->error);
    }
    $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) {
        die("Erro ao executar consulta: " . $stmt->error);
    }
    $filmes = $stmt->get_result();
    $stmt->close();
} else {
    $filmes = $conn->query($sql);
    if (!$filmes) {
        die("Erro na consulta SQL: " . $conn->error);
    }
}

// Preserva filtros sem incluir delete_id
$query_sem_delete = $_GET;
unset($query_sem_delete['delete_id']);
$query_string = !empty($query_sem_delete) ? '&' . http_build_query($query_sem_delete) : '';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Biblioteca de Filmes — Cinepédia</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 100 100%27><text y=%27.9em%27 font-size=%2790%27>🎬</text></svg>">
    <link rel="stylesheet" href="styles.css">
</head>
<body class="biblioteca-page">
<div class="container">

    <div class="page-header-bar">
        <h2>🎬 Biblioteca de Filmes</h2>
        <div class="header-actions">
            <a href="index.php" class="btn-back">⬅ Voltar ao Menu</a>
            <a href="cadastro_musica.php" class="btn-primary">➕ Novo Filme</a>
        </div>
    </div>

    <div class="filters">
        <form method="get" action="listagem_musicas.php" class="filter-form">
            <div class="filter-group">
                <div class="filter-item">
                    <label for="busca">Busca geral</label>
                    <input type="text" name="busca" id="busca"
                           value="<?php echo htmlspecialchars($_GET['busca'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="Título, diretor ou ator…">
                </div>
                <div class="filter-item">
                    <label for="ator">Ator</label>
                    <select name="ator" id="ator">
                        <option value="">Todos os atores</option>
                        <?php while ($a = $atores->fetch_assoc()): ?>
                            <option value="<?php echo (int)$a['id']; ?>"
                                <?php echo (isset($_GET['ator']) && (int)$_GET['ator'] === (int)$a['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($a['nome'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="filter-item">
                    <label for="genero">Gênero</label>
                    <select name="genero" id="genero">
                        <option value="">Todos os gêneros</option>
                        <?php while ($g = $generos->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($g['genero'], ENT_QUOTES, 'UTF-8'); ?>"
                                <?php echo (isset($_GET['genero']) && ($_GET['genero'] ?? '') === $g['genero']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($g['genero'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn-primary">🔍 Filtrar</button>
                <?php if (!empty($query_sem_delete)): ?>
                    <a href="listagem_musicas.php" class="btn-back">✖ Limpar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if ($mensagem !== null): ?>
        <div class="message <?php echo htmlspecialchars($tipo_msg ?? '', ENT_QUOTES, 'UTF-8'); ?>">
            <?php echo $tipo_msg === 'success' ? '✅' : '⚠️'; ?>
            <?php echo htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th class="col-capa">Capa</th>
                    <th>Título</th>
                    <th>Ator</th>
                    <th>Diretor</th>
                    <th>Gênero</th>
                    <th class="col-youtube">YouTube</th>
                    <th class="col-acoes">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($filmes && $filmes->num_rows > 0): ?>
                    <?php while ($row = $filmes->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <?php if (!empty($row['imagem_capa'])): ?>
                                    <img src="<?php echo htmlspecialchars($row['imagem_capa'], ENT_QUOTES, 'UTF-8'); ?>"
                                         alt="Capa" class="table-thumbnail" loading="lazy">
                                <?php else: ?>
                                    <div class="no-image">Sem<br>capa</div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($row['titulo'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($row['ator_nome'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($row['Diretor'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($row['genero'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <?php
                                $vid = getYoutubeVideoId($row['youtube_link'] ?? '');
                                if ($vid !== ''):
                                    $watch = "https://www.youtube.com/watch?v=" . urlencode($vid);
                                ?>
                                    <a href="<?php echo htmlspecialchars($watch, ENT_QUOTES, 'UTF-8'); ?>"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="btn-youtube">▶ Assistir</a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="cadastro_musica.php?edit_id=<?php echo (int)$row['id']; ?>"
                                       class="btn-edit">✏️ Editar</a>
                                    <a href="listagem_musicas.php?delete_id=<?php echo (int)$row['id']; ?><?php echo htmlspecialchars($query_string, ENT_QUOTES, 'UTF-8'); ?>"
                                       onclick="return confirm('Excluir <?php echo htmlspecialchars(addslashes($row['titulo'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>?')"
                                       class="btn-delete">🗑️</a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty-cell">
                            <?php echo !empty($query_sem_delete) ? 'Nenhum filme encontrado com esses filtros.' : 'Nenhum filme cadastrado ainda.'; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>
</body>
</html>