<?php
/*
- =============================================
- ARQUIVO: cadastro_filme.php (versão final — + capa do álbum)
- =============================================
 *
- Cada filme pertence a um ator (atores_id é
- chave estrangeira que referencia atores.id).
 *
- O link do YouTube é armazenado como URL completa
- e convertido para o ID do vídeo ao exibir.
 */
include('valida_sessao.php');
include('conexao.php');

function getYoutubeVideoId(string $url) {
    $patterns = [
        '/youtube\.com\/watch\?v=([^\&\?\/]+)/',
        '/youtube\.com\/embed\/([^\&\?\/]+)/',
        '/youtube\.com\/v\/([^\&\?\/]+)/',
        '/youtu\.be\/([^\&\?\/]+)/'
    ];
    foreach ($patterns as $p) {
        if (preg_match($p, $url, $m)) return $m[1];
    }
    return "";
}

// Mesma função de redimensionamento já usada em cadastro_artista.php
function redimensionarESalvarImagem(array $arquivo, $largura = 300, $altura = 300) {
    $caminho = "img/" . uniqid() . '_' . basename($arquivo["name"]);
    $tipo    = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));

    if (!getimagesize($arquivo["tmp_name"]))   return "Arquivo não é uma imagem válida.";
    if ($arquivo["size"] > 5000000)            return "Imagem muito grande. Máximo: 5 MB.";
    if (!in_array($tipo, ["jpg","jpeg","png"])) return "Apenas JPG e PNG são aceitos.";

    $orig = imagecreatefromstring(file_get_contents($arquivo["tmp_name"]));
    $w0   = imagesx($orig);
    $h0   = imagesy($orig);
    $r    = min($largura / $w0, $altura / $h0);
    $nw   = (int)($w0 * $r);
    $nh   = (int)($h0 * $r);
    $nova = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($nova, $orig, 0, 0, 0, 0, $nw, $nh, $w0, $h0);
    ($tipo === "png") ? imagepng($nova, $caminho) : imagejpeg($nova, $caminho, 90);
    imagedestroy($orig);
    imagedestroy($nova);
    return $caminho;
}


// -----------------------------------------------
// CREATE / UPDATE
// -----------------------------------------------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id           = $_POST['id']           ?? '';
    $atores_id    = $_POST['atores_id']    ?? '';
    $titulo       = $_POST['titulo']       ?? '';
    $album        = $_POST['album']        ?? '';
    $genero       = $_POST['genero']       ?? '';
    $letra        = $_POST['letra']        ?? '';
    $youtube_link = $_POST['youtube_link'] ?? '';

    if (empty(getYoutubeVideoId($youtube_link))) {
        $mensagem = "Insira um link válido do YouTube (ex: https://www.youtube.com/watch?v=...).";
        $class    = "error";
    } else {
        $imagem_capa = "";
        if (isset($_FILES['imagem_capa']) && $_FILES['imagem_capa']['error'] == 0) {
            $upload = redimensionarESalvarImagem($_FILES['imagem_capa']);
            if (str_starts_with($upload, 'img/')) {
                $imagem_capa = $upload;
            } else {
                $mensagem = $upload; $class = "error";
            }
        }

        if (!isset($class)) {
            if ($id) {
                // UPDATE — só troca a capa se uma nova foi enviada
                $sql    = "UPDATE filmes SET atores_id=?, titulo=?, album=?, genero=?, letra=?, youtube_link=?";
                $params = [$atores_id, $titulo, $album, $genero, $letra, $youtube_link];
                if ($imagem_capa) { $sql .= ", imagem_capa=?"; $params[] = $imagem_capa; }
                $sql .= " WHERE id=?"; $params[] = intval($id);
                $stmt  = $conn->prepare($sql);
                $tipos = str_repeat('s', count($params) - 1) . 'i';
                $stmt->bind_param($tipos, ...$params);
                $mensagem = "Filme atualizado com sucesso!";
            } else {
                // INSERT
                $stmt = $conn->prepare("INSERT INTO filmes (atores_id,titulo,album,genero,letra,youtube_link,imagem_capa) VALUES (?,?,?,?,?,?,?)");
                $stmt->bind_param("sssssss", $atores_id, $titulo, $album, $genero, $letra, $youtube_link, $imagem_capa);
                $mensagem = "Filme cadastrado com sucesso!";
            }
            $class = $stmt->execute() ? "success" : "error";
            if ($class === "error") $mensagem = "Erro: " . $stmt->error;
            $stmt->close();
        }
    }
}


// -----------------------------------------------
// DELETE (agora também remove o arquivo da capa)
// -----------------------------------------------
if (isset($_GET['delete_id'])) {
    $id   = intval($_GET['delete_id']);
    $stmt = $conn->prepare("SELECT imagem_capa FROM filmes WHERE id = ?");
    $stmt->bind_param("i", $id); $stmt->execute();
    $arq  = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Remove o arquivo físico da imagem, se existir
    if ($arq && !empty($arq['imagem_capa']) && file_exists($arq['imagem_capa'])) {
        unlink($arq['imagem_capa']); // unlink() = apagar arquivo do servidor
    }

    $stmt = $conn->prepare("DELETE FROM filmes WHERE id = ?");
    $stmt->bind_param("i", $id);
    $class    = $stmt->execute() ? "success" : "error";
    $mensagem = $class === "success" ? "Filme excluído!" : "Erro: " . $stmt->error;
    $stmt->close();
}


// -----------------------------------------------
// READ (edição e listagem)
// -----------------------------------------------
$filme = null;
if (isset($_GET['edit_id'])) {
    $eid  = intval($_GET['edit_id']);
    $stmt = $conn->prepare("SELECT * FROM filmes WHERE id = ?");
    $stmt->bind_param("i", $eid); $stmt->execute();
    $filme = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$atores           = $conn->query("SELECT id, nome FROM atores ORDER BY nome");
$atores_id_filtro = isset($_GET['atores_id']) ? intval($_GET['atores_id'])
                  : ($filme['atores_id'] ?? null);

$filmes = null;
if ($atores_id_filtro) {
    $stmt = $conn->prepare("
        SELECT m.*, a.nome AS atores_nome
        FROM filmes m
        JOIN atores a ON m.atores_id = a.id
        WHERE m.atores_id = ?
        ORDER BY m.titulo
    ");
    $stmt->bind_param("i", $atores_id_filtro); $stmt->execute();
    $filmes = $stmt->get_result();
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $filme ? 'Editar Filme' : 'Novo Filme'; ?> — Cinepédia</title>
    <link rel="icon" href="img/favincon.png">
    <link rel="stylesheet" href="styles.css">
</head>
<body class="Page-cadastro">
<div class="container">

    <div class="page-header-bar">
        <h2><?php echo $filme ? '✏️ Editar Filme' : '🎥 Cadastrar Novo Filme'; ?></h2>
        <div class="header-actions">
            <?php if ($atores_id_filtro): ?>
                <a href="cadastro_artista.php" class="btn-back">⬅ Voltar para Atores</a>
            <?php else: ?>
                <a href="index.php" class="btn-back">⬅ Voltar ao Menu</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (isset($mensagem)): ?>
        <div class="message <?php echo $class; ?>">
            <?php echo $class === 'success' ? '✅' : '⚠️'; ?> <?php echo $mensagem; ?>
        </div>
    <?php endif; ?>

    <!-- FORMULÁRIO -->
    <form method="post" action="" enctype="multipart/form-data">
        <input type="hidden" name="id" value="<?php echo $filme['id'] ?? ''; ?>">

        <div class="form-grid">

            <!-- Linha 1: Ator + Título -->
            <div class="form-group">
                <label for="atores_id">Atores <span style="color:var(--red)">*</span></label>
                <select name="atores_id" id="atores_id" required
                        <?php echo isset($_GET['atores_id']) ? 'disabled' : ''; ?>>
                    <option value="">Selecione um ator</option>
                    <?php while ($row = $atores->fetch_assoc()): ?>
                        <?php $sel = $filme['atores_id'] ?? ($_GET['atores_id'] ?? ''); ?>
                        <option value="<?php echo $row['id']; ?>"
                            <?php echo ($sel == $row['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($row['nome']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
                <?php if (isset($_GET['atores_id'])): ?>
                    <input type="hidden" name="atores_id" value="<?php echo intval($_GET['atores_id']); ?>">
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="titulo">Título <span style="color:var(--red)">*</span></label>
                <input type="text" id="titulo" name="titulo"
                       value="<?php echo htmlspecialchars($filme['titulo'] ?? ''); ?>"
                       required placeholder="Ex: Vitória, A odisseia…">
            </div>

            <!-- Linha 2: Filme/Álbum + Gênero -->
            <div class="form-group">
                <label for="album">Diretor</label>
                <input type="text" id="album" name="album"
                       value="<?php echo htmlspecialchars($filme['album'] ?? ''); ?>"
                       placeholder="Ex: Luz (opcional)">
            </div>

            <div class="form-group">
                <label for="genero">Gênero</label>
                <input type="text" id="genero" name="genero"
                       value="<?php echo htmlspecialchars($filme['genero'] ?? ''); ?>"
                       placeholder="Ex: Drama, Ação…">
            </div>

            <!-- Linha 3: YouTube + Capa -->
            <div class="form-group">
                <label for="youtube_link">Link do YouTube <span style="color:var(--red)">*</span></label>
                <input type="url" id="youtube_link" name="youtube_link"
                       value="<?php echo htmlspecialchars($filme['youtube_link'] ?? ''); ?>"
                       required placeholder="https://www.youtube.com/watch?v=…">
                <small>Cole a URL do vídeo (não do canal ou playlist).</small>
            </div>

            <div class="form-group">
                <label for="imagem_capa">Capa do Filme</label>
                <input type="file" id="imagem_capa" name="imagem_capa" accept="image/*">
                <small>JPG ou PNG · Máximo 5 MB<?php echo $filme ? ' · Deixe vazio para manter a capa atual' : ''; ?></small>
                <?php if (!empty($filme['imagem_capa'])): ?>
                    <div class="current-image">
                        <img src="<?php echo htmlspecialchars($filme['imagem_capa']); ?>" alt="Capa atual">
                        <small>Capa atual</small>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Linha 4: Sinopse (ocupa as 2 colunas) -->
            <div class="form-group full">
                <label for="letra">Sinopse do filme</label>
                <textarea id="letra" name="letra"
                          placeholder="Cole a sinopse aqui (opcional)…"><?php
                    echo htmlspecialchars($filme['letra'] ?? '');
                ?></textarea>
            </div>

        </div><!-- fim .form-grid -->

        <div class="form-actions">
            <button type="submit" class="btn-primary">
                <?php echo $filme ? '💾 Atualizar' : '➕ Cadastrar'; ?>
            </button>
            <?php if ($filme): ?>
                <a href="cadastro_filme.php<?php echo $atores_id_filtro ? '?atores_id='.$atores_id_filtro : ''; ?>"
                   class="btn-back">✖ Cancelar</a>
            <?php endif; ?>
        </div>
    </form>


    <!-- -----------------------------------------------
         TABELA DE FILMES DO ATOR SELECIONADO
    ----------------------------------------------- -->
    <?php if ($filmes && $filmes->num_rows > 0): ?>
        <h3 style="color: #ffff;">🎬 Filmes Cadastrados</h3>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th class="col-capa">Capa</th>
                        <th>Título</th>
                        <th>Filme</th>
                        <th class="col-youtube">YouTube</th>
                        <th class="col-acoes">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $filmes->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <?php if ($row['imagem_capa']): ?>
                                    <img src="<?php echo htmlspecialchars($row['imagem_capa']); ?>"
                                         alt="Capa" class="table-thumbnail" loading="lazy">
                                <?php else: ?>
                                    <div class="no-image">Sem<br>capa</div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($row['titulo']); ?></td>
                            <td><?php echo htmlspecialchars($row['album']) ?: '—'; ?></td>
                            <td>
                                <?php
                                $vid = getYoutubeVideoId($row['youtube_link'] ?? '');
                                if ($vid):
                                    $watch_url = "https://www.youtube.com/watch?v={$vid}";
                                ?>
                                    <a href="<?php echo $watch_url; ?>"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="btn-youtube">▶ Assistir</a>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <a href="?atores_id=<?php echo $atores_id_filtro; ?>&edit_id=<?php echo $row['id']; ?>"
                                       class="btn-edit">✏️ Editar</a>
                                    <a href="?atores_id=<?php echo $atores_id_filtro; ?>&delete_id=<?php echo $row['id']; ?>"
                                       onclick="return confirm('Excluir <?php echo addslashes($row['titulo']); ?>?')"
                                       class="btn-delete">🗑️</a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

</div>
</body>
</html>