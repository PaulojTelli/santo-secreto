<?php
session_start();

$file = __DIR__ . '/santos.json';

/**
 * Lê o arquivo de santos como array PHP
 */
function lerSantos(string $file): array {
    if (!file_exists($file)) {
        return [];
    }

    $json = file_get_contents($file);
    $data = json_decode($json, true);

    if (!is_array($data)) {
        return [];
    }

    return $data;
}

/**
 * Salva o array de santos no arquivo JSON com segurança
 */
function salvarSantos(string $file, array $santos): bool {
    $json = json_encode($santos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }

    // LOCK_EX ajuda a evitar escrita simultânea
    return file_put_contents($file, $json, LOCK_EX) !== false;
}

/**
 * Busca um santo pelo id
 */
function buscarSantoPorId(array $santos, $id) {
    foreach ($santos as $santo) {
        if (isset($santo['id']) && (string)$santo['id'] === (string)$id) {
            return $santo;
        }
    }
    return null;
}

// Se já temos um santo salvo na sessão, carrega ele
$santos = lerSantos($file);
$meuSanto = null;

if (isset($_SESSION['santo_id'])) {
    $meuSanto = buscarSantoPorId($santos, $_SESSION['santo_id']);
}

// Tratamento de requisição AJAX para sortear
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'sortear') {
    header('Content-Type: application/json; charset=utf-8');

    // Se o usuário já tem um santo definido na sessão, devolve o mesmo
    if ($meuSanto) {
        echo json_encode([
            'status' => 'ok',
            'santo'  => $meuSanto,
            'jaTemSanto' => true
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Releitura do arquivo para evitar desatualização
    $santos = lerSantos($file);

    // Filtra santos disponíveis (escolhido = false ou ausente)
    $indicesDisponiveis = [];
    foreach ($santos as $index => $santo) {
        if (empty($santo['escolhido'])) {
            $indicesDisponiveis[] = $index;
        }
    }

    if (empty($indicesDisponiveis)) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Todos os santos já foram sorteados. 🙏'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Escolhe um índice aleatório dentre os disponíveis
    $indiceEscolhido = $indicesDisponiveis[array_rand($indicesDisponiveis)];
    $santos[$indiceEscolhido]['escolhido'] = true;
    $santoEscolhido = $santos[$indiceEscolhido];

    // Salva no JSON
    if (!salvarSantos($file, $santos)) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Erro ao salvar o sorteio. Tente novamente.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Guarda na sessão para esse visitante
    $_SESSION['santo_id'] = $santoEscolhido['id'];

    echo json_encode([
        'status'      => 'ok',
        'santo'       => $santoEscolhido,
        'jaTemSanto'  => false
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Lista de nomes para a roleta (frontend)
$nomesParaRoleta = array_map(function ($s) {
    return $s['nome'] ?? 'Santo Desconhecido';
}, $santos);

$jaTemSanto = $meuSanto ? true : false;

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Sorteio de Santos</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: radial-gradient(circle at top, #f3f4ff, #e5e7eb);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            background: #ffffff;
            max-width: 480px;
            width: 100%;
            padding: 24px 20px 28px;
            border-radius: 18px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.15);
            text-align: center;
        }

        h1 {
            font-size: 1.6rem;
            margin-bottom: 0.25rem;
        }

        .subtitle {
            font-size: 0.95rem;
            color: #6b7280;
            margin-bottom: 1.5rem;
        }

        .halo {
            width: 70px;
            height: 70px;
            border-radius: 999px;
            background: conic-gradient(from 180deg, #fbbf24, #fed7aa, #fbbf24);
            margin: 0 auto 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .halo-inner {
            width: 52px;
            height: 52px;
            border-radius: 999px;
            background: #fff7ed;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
        }

        

        .roleta-wrapper {
            margin: 1.5rem 0 1.25rem;
            position: relative;
        }

        .roleta-display {
            border-radius: 999px;
            padding: 10px 16px;
            background: #f3f4ff;
            border: 1px solid #e5e7eb;
            font-weight: 600;
            font-size: 0.95rem;
            color: #4b5563;
            overflow: hidden;
            white-space: nowrap;
        }

        .roleta-display span {
            display: inline-block;
            transition: transform 0.15s ease-out;
        }

        .indicator {
            position: absolute;
            top: 50%;
            right: -8px;
            transform: translateY(-50%);
            width: 18px;
            height: 18px;
            border-radius: 999px;
            background: #6366f1;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.2);
        }

        .btn-sortear {
            margin-top: 0.75rem;
            background: linear-gradient(135deg, #4f46e5, #6366f1);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 999px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 12px 24px rgba(79, 70, 229, 0.35);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform 0.12s ease, box-shadow 0.12s ease, opacity 0.2s;
        }

        .btn-sortear:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(79, 70, 229, 0.45);
        }

        .btn-sortear:active {
            transform: translateY(1px) scale(0.99);
            box-shadow: 0 8px 16px rgba(79, 70, 229, 0.28);
        }

        .btn-sortear[disabled] {
            opacity: 0.6;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }

        .btn-sortear-icon {
            font-size: 1.1rem;
        }

        .resultado {
            margin-top: 1.75rem;
            padding: 14px 16px 16px;
            border-radius: 16px;
            background: #f9fafb;
            border: 1px dashed #e5e7eb;
            opacity: 0;
            transform: translateY(10px) scale(0.97);
            pointer-events: none;
            transition: opacity 0.28s ease, transform 0.28s ease;
        }

        .resultado.visible {
            opacity: 1;
            transform: translateY(0) scale(1);
            pointer-events: auto;
        }

        .resultado-titulo {
            font-size: 0.85rem;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 0.3rem;
        }

        .resultado-nome {
            font-size: 1.25rem;
            font-weight: 700;
            color: #111827;
            margin-bottom: 0.25rem;
        }

        .resultado-descricao {
            font-size: 0.9rem;
            color: #4b5563;
        }

        .badge-fixado {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.78rem;
            padding: 5px 10px;
            border-radius: 999px;
            background: #ecfdf5;
            color: #166534;
            margin-top: 0.75rem;
        }

        .mensagem {
            margin-top: 1rem;
            font-size: 0.85rem;
            color: #6b7280;
        }

        .erro {
            margin-top: 1.25rem;
            padding: 10px 12px;
            border-radius: 10px;
            background: #fef2f2;
            color: #b91c1c;
            font-size: 0.9rem;
        }

        .footer-note {
            margin-top: 1.5rem;
            font-size: 0.75rem;
            color: #9ca3af;
        }

    </style>
</head>
<body>
<div class="container">
    <div class="halo">
        <div class="halo-inner">✨</div>
    </div>

    <h1>Santo Secreto</h1>
    <h3>Confraternização Acólitos e Coroinhas</h2>
    <p class="subtitle">
        Clique no botão para sortear um santo especial.
        Cada visitante recebe um santo único.
    </p>

    <div class="roleta-wrapper">
        <div class="roleta-display">
            <span id="roletaTexto">
                <?php echo $jaTemSanto && $meuSanto ? htmlspecialchars($meuSanto['nome'], ENT_QUOTES, 'UTF-8') : 'Pronto para girar a roleta...'; ?>
            </span>
        </div>
        <div class="indicator"></div>
    </div>

    <button id="btnSortear" class="btn-sortear" <?php echo $jaTemSanto ? 'disabled' : ''; ?>>
        <span class="btn-sortear-icon">🎲</span>
        <?php echo $jaTemSanto ? 'Você já tem um santo' : 'Sortear meu santo'; ?>
    </button>

    <div id="resultado" class="resultado <?php echo $jaTemSanto ? 'visible' : ''; ?>">
        <div class="resultado-titulo">Seu santo sorteado</div>
        <div id="santoNome" class="resultado-nome">
            <?php echo $jaTemSanto && $meuSanto ? htmlspecialchars($meuSanto['nome'], ENT_QUOTES, 'UTF-8') : ''; ?>
        </div>
        <div id="santoDescricao" class="resultado-descricao">
            <?php echo $jaTemSanto && !empty($meuSanto['descricao']) ? htmlspecialchars($meuSanto['descricao'], ENT_QUOTES, 'UTF-8') : ''; ?>
        </div>

        <?php if ($jaTemSanto): ?>
            <div class="badge-fixado">
                <span>🔒</span>
                <span>Este é o seu santo neste navegador.</span>
            </div>
        <?php endif; ?>
    </div>

    <div id="mensagem" class="mensagem">
        <?php if ($jaTemSanto): ?>
            Se você recarregar a página, seu santo continuará o mesmo. 🙏
        <?php else: ?>
            Um santo sorteado não poderá ser escolhido novamente por outra pessoa. Valor aproximado do presente: 20 reais.
        <?php endif; ?>
    </div>

    <div id="erro" class="erro" style="display: none;"></div>

    
</div>

<script>
    const nomesSantos = <?php echo json_encode($nomesParaRoleta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const btnSortear = document.getElementById('btnSortear');
    const roletaTexto = document.getElementById('roletaTexto');
    const resultado = document.getElementById('resultado');
    const santoNomeEl = document.getElementById('santoNome');
    const santoDescricaoEl = document.getElementById('santoDescricao');
    const erroEl = document.getElementById('erro');
    const mensagemEl = document.getElementById('mensagem');

    let animInterval = null;
    let animTimeout = null;

    function startRoleta() {
        if (!nomesSantos.length) {
            roletaTexto.textContent = 'Carregando nomes...';
            return;
        }

        let i = 0;
        const total = nomesSantos.length;

        animInterval = setInterval(() => {
            roletaTexto.style.transform = 'translateY(-6px)';
            setTimeout(() => {
                roletaTexto.textContent = nomesSantos[i % total];
                roletaTexto.style.transform = 'translateY(0)';
            }, 50);
            i++;
        }, 90);
    }

    function stopRoleta() {
        if (animInterval) {
            clearInterval(animInterval);
            animInterval = null;
        }
        if (animTimeout) {
            clearTimeout(animTimeout);
            animTimeout = null;
        }
    }

    function mostrarErro(msg) {
        erroEl.textContent = msg;
        erroEl.style.display = 'block';
    }

    function limparErro() {
        erroEl.style.display = 'none';
        erroEl.textContent = '';
    }

    function revelarSanto(santo, jaTemSanto) {
        resultado.classList.add('visible');
        santoNomeEl.textContent = santo.nome || 'Santo desconhecido';
        santoDescricaoEl.textContent = santo.descricao || '';

        roletaTexto.textContent = santo.nome || 'Santo desconhecido';

        if (jaTemSanto) {
            mensagemEl.textContent = 'Este é o santo que já havia sido sorteado para você. 🙏';
        } else {
            mensagemEl.textContent = 'Santo sorteado com sucesso! Ele ficará salvo neste navegador.';
        }
    }

    async function sortear() {
        limparErro();
        btnSortear.disabled = true;

        // Inicia animação de roleta
        startRoleta();

        try {
            const formData = new FormData();
            formData.append('action', 'sortear');

            const resposta = await fetch(window.location.href, {
                method: 'POST',
                body: formData
            });

            const data = await resposta.json();

            // Garante pelo menos ~1.2s de roleta
            animTimeout = setTimeout(() => {
                stopRoleta();

                if (data.status === 'ok') {
                    revelarSanto(data.santo, data.jaTemSanto);

                    // Depois do primeiro sorteio, trava o botão
                    btnSortear.disabled = true;
                    btnSortear.textContent = 'Você já tem um santo';
                } else {
                    mostrarErro(data.message || 'Erro ao realizar o sorteio.');
                }
            }, 1200);

        } catch (e) {
            stopRoleta();
            mostrarErro('Erro inesperado. Tente novamente em alguns instantes.');
            btnSortear.disabled = false;
        }
    }

    if (btnSortear && !btnSortear.disabled) {
        btnSortear.addEventListener('click', sortear);
    }
</script>
</body>
</html>
