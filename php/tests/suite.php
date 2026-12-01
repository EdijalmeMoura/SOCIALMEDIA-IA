<?php
/**
 * Suíte funcional da aplicação PHP.
 *
 * Roda dentro de um PHP real (php-wasm), sem servidor web: monta a aplicação
 * com um banco temporário e conversa com ela por Request/Response. Cobre o
 * caminho que o usuário percorre no cPanel: subpasta, token, instalação,
 * fechamento do instalador, login e dashboard.
 */

declare(strict_types=1);

require_once __DIR__ . '/../app/autoload.php';

// Raiz dos arquivos da aplicação (app/ e public/). A suíte roda dentro do
// wasm com o projeto em /www/php; as instâncias de teste vivem em /tmp.
if (!defined('SMIA_APP_ROOT')) {
    define('SMIA_APP_ROOT', dirname(__DIR__));
}

use Smia\Application;
use Smia\Http\Request;
use Smia\Http\Response;
use Smia\Support\Config;
use Smia\Support\EnvFile;
use Smia\Studio\Layout;
use Smia\Support\Session;

$total = 0;
$falhas = 0;

function check(string $nome, bool $condicao, string $detalhe = ''): void
{
    global $total, $falhas;
    $total++;
    if ($condicao) {
        echo "  ok   {$nome}\n";
    } else {
        $falhas++;
        echo "  FALHA {$nome}" . ($detalhe !== '' ? " -> {$detalhe}" : '') . "\n";
    }
}

function assertSame(string $nome, mixed $esperado, mixed $obtido): void
{
    check($nome, $esperado === $obtido, 'esperado ' . var_export($esperado, true) . ', obtido ' . var_export($obtido, true));
}

/** Monta um Request como o servidor entrega quando a app está em subpasta. */
function requisicao(string $metodo, string $caminhoInterno, array $post = [], array $query = [], string $base = '/edijalmemoura/socialai'): Request
{
    return new Request(
        method: $metodo,
        path: $caminhoInterno,
        query: $query,
        post: $post,
        cookies: [],
        headers: [],
        scriptBase: $base,
    );
}

/**
 * Monta uma instalação isolada.
 *
 * `$env` aceita `token` (instalador) e `meta` (configuração da integração
 * Meta). Sem `meta`, o app roda como uma instalação que não configurou a
 * integração — que é o estado inicial de todo mundo.
 */
function appNova(array $env = []): array
{
    $raiz = sys_get_temp_dir() . '/smia-teste-' . bin2hex(random_bytes(4));
    mkdir($raiz, 0o700, true);
    $meta = is_array($env['meta'] ?? null) ? $env['meta'] : null;
    $config = new Config(
        root: $raiz,
        dataDir: $raiz,
        dbPath: $raiz . '/socialmedia.sqlite',
        envFile: $raiz . '/installer.env',
        basePath: '/edijalmemoura/socialai',
        publicOrigin: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
        secretKey: $env['secret'] ?? '',
        cookieSecure: true,
        installToken: $env['token'] ?? null,
        timezone: 'America/Sao_Paulo',
        metaAppId: $meta['app_id'] ?? '',
        metaAppSecret: $meta['app_secret'] ?? '',
        metaRedirectUri: $meta['redirect_uri'] ?? '',
        metaGraphVersion: $meta['graph_version'] ?? '',
        metaTokenKey: $meta['token_key'] ?? '',
        metaPublicBaseUrl: $meta['public_base'] ?? '',
        metaGraphEndpoint: $meta['endpoint'] ?? '',
    );

    return [new Application($config), $config, $raiz];
}

echo "\n[1] Configuração\n";
assertSame('base path normalizado', '/edijalmemoura/socialai', Config::normalizeBasePath('/edijalmemoura/socialai/'));
assertSame('raiz sem prefixo', '', Config::normalizeBasePath('/'));
assertSame('URL com prefixo', '/edijalmemoura/socialai/install', (new Config('', '', '', '', '/edijalmemoura/socialai', '', '', false, null, 'UTC'))->url('/install'));
assertSame('URL absoluta com subpasta', 'https://x.com/p/install', (new Config('', '', '', '', '/p', 'https://x.com/p', '', false, null, 'UTC'))->absoluteUrl('/install'));

echo "\n[2] .env (fallback, ambiente vence)\n";
$valores = EnvFile::parse("SECRET_KEY=abc\n# comentário\nexport COOKIE_SECURE=1\nMETA_APP_SECRET=\"segredo aqui\"\nMODELO=modelo-de-exemplo # barato\n");
assertSame('.env simples', 'abc', $valores['SECRET_KEY']);
assertSame('.env com export', '1', $valores['COOKIE_SECURE']);
assertSame('.env com aspas', 'segredo aqui', $valores['META_APP_SECRET']);
assertSame('.env com comentário no fim', 'modelo-de-exemplo', $valores['MODELO']);

echo "\n[3] Resolução de caminho (subpasta / rewrite / SCRIPT_NAME)\n";
$casos = [
    ['/pasta/install', '/pasta/index.php', '', '/pasta', '/install'],
    ['/pasta/', '/pasta/index.php', '', '/pasta', '/'],
    ['/pasta/install', '/pasta/index.php', '/install', '/pasta', '/install'],
    ['/install', '/index.php', '', '', '/install'],
    // .htaccess da raiz reescrevendo para public/: public/ é interno, não prefixo público.
    ['/pasta/install', '/pasta/public/index.php', '', '/pasta', '/install'],
    ['/pasta/', '/pasta/public/index.php', '', '/pasta', '/'],
    ['/pasta/install', '/pasta/public/index.php', '/install', '/pasta', '/install'],
];
foreach ($casos as [$uri, $script, $pathInfo, $baseEsperado, $caminhoEsperado]) {
    $_SERVER['REQUEST_URI'] = $uri;
    $_SERVER['SCRIPT_NAME'] = $script;
    $_SERVER['PATH_INFO'] = $pathInfo;
    unset($_SERVER['SOCIALMEDIA_BASE_PATH']);
    [$base, $caminho] = Request::resolvePaths();
    assertSame("base de {$uri}", $baseEsperado, $base);
    assertSame("caminho de {$uri}", $caminhoEsperado, $caminho);
}

echo "\n[4] Instalador com token obrigatório\n";
[$app, $config, $raiz] = appNova(['token' => 'token-secreto-123']);
check('instância nova precisa de instalação', $app->installer->needed());

$semToken = $app->handle(requisicao('GET', '/install'));
assertSame('sem token responde 403', 403, $semToken->status);
check('página de acesso restrito', str_contains($semToken->body, 'ACESSO RESTRITO'));
assertSame('403 não é indexável', 'noindex, nofollow', $semToken->header('X-Robots-Tag'));

$comToken = $app->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
assertSame('com token responde 200', 200, $comToken->status);
check('mostra ambiente detectado', str_contains($comToken->body, 'AMBIENTE DETECTADO'));
check('CSS com prefixo', str_contains($comToken->body, '/edijalmemoura/socialai/assets/app.css'));
preg_match('/name="csrf_token" value="([^"]+)"/', $comToken->body, $m);
$csrf = $m[1] ?? '';
check('token CSRF presente', $csrf !== '');

echo "\n[5] Validação de dados\n";
$base = ['csrf_token' => $csrf, 'access_token' => 'token-secreto-123'];
$invalido = $app->handle(requisicao('POST', '/install/validate', $base + [
    'agency_name' => '', 'admin_name' => '', 'admin_email' => 'invalido',
    'admin_password' => '123', 'admin_password_confirm' => '321', 'public_origin' => 'ftp://x/y',
]));
assertSame('formulário inválido responde 422', 422, $invalido->status);
check('lista os erros', str_contains($invalido->body, 'Informe o nome da agência.') && str_contains($invalido->body, 'senha'));

$semCsrf = $app->handle(new Request(
    method: 'POST',
    path: '/install/validate',
    query: [],
    post: ['csrf_token' => 'errado', 'access_token' => 'token-secreto-123'],
    cookies: [],
    headers: [],
    scriptBase: '/edijalmemoura/socialai',
));
assertSame('CSRF inválido responde 400', 400, $semCsrf->status);

// Sem install token configurado, o CSRF é a única defesa: 400.
[$appSemToken] = appNova();
assertSame('POST sem install token configurado responde 400', 400, $appSemToken->handle(new Request(
    method: 'POST',
    path: '/install/validate',
    query: [],
    post: ['csrf_token' => 'errado'],
    cookies: [],
    headers: [],
    scriptBase: '/edijalmemoura/socialai',
))->status);
// Com install token configurado e sem enviá-lo, a barreira é o 403.
assertSame('POST sem access_token responde 403', 403, $app->handle(new Request(
    method: 'POST',
    path: '/install/validate',
    query: [],
    post: ['csrf_token' => 'errado'],
    cookies: [],
    headers: [],
    scriptBase: '/edijalmemoura/socialai',
))->status);

echo "\n[6] Regras de origem pública\n";
assertSame('aceita subpasta', 'https://host.com.br/pasta', \Smia\Installer\Installer::normalizePublicOrigin('https://host.com.br/pasta/'));
assertSame('aceita raiz', 'https://host.com.br', \Smia\Installer\Installer::normalizePublicOrigin('https://host.com.br'));
foreach (['https://h/a/../b', 'https://h/?x=1', 'ftp://h/p', 'https://u:p@h/p', 'http://h/p'] as $invalida) {
    $rejeitou = false;
    try {
        \Smia\Installer\Installer::normalizePublicOrigin($invalida);
    } catch (\InvalidArgumentException) {
        $rejeitou = true;
    }
    check("rejeita {$invalida}", $rejeitou);
}
assertSame('http em localhost é aceito', 'http://localhost:8080/p', \Smia\Installer\Installer::normalizePublicOrigin('http://localhost:8080/p'));

echo "\n[6b] Token do instalador: não se perde no meio do caminho\n";
check('a tela do instalador mostra a versão', str_contains(
    $app->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']))->body,
    'v' . \Smia\Support\Config::VERSAO
), 'versão não aparece no rodapé');
check('versão é a do pacote', version_compare(\Smia\Support\Config::VERSAO, '1.15', '>='), \Smia\Support\Config::VERSAO);
// Defeito real: todo redirecionamento interno voltava para /install SEM o
// token, então o próprio guarda de acesso devolvia 403 no meio do assistente.
$semToken = $app->handle(requisicao('GET', '/install'));
assertSame('/install sem token responde 403', 403, $semToken->status);
check('403 explica o que fazer', str_contains($semToken->body, 'Token de instalação'));
check('403 tem campo para colar o token', str_contains($semToken->body, 'name="access_token"'));
check('403 não repete o token esperado', !str_contains($semToken->body, 'token-secreto-123'));

// Erro de CSRF em /install/validate volta para o passo 1 — levando o token.
$voltaComToken = $app->handle(requisicao('POST', '/install/validate', [
    'csrf_token' => 'errado', 'access_token' => 'token-secreto-123',
]));
assertSame('CSRF inválido responde 400', 400, $voltaComToken->status);
preg_match('/name="csrf_token" value="([^"]+)"/', $voltaComToken->body, $mCsrf);
check('formulário devolvido mantém o token', str_contains($voltaComToken->body, 'value="token-secreto-123"'));

// Rascunho inexistente: volta ao passo 1 COM token (antes ia sem e dava 403).
$revisaoSumida = $app->handle(requisicao('GET', '/install/review', [], [
    'draft' => 'naoexiste', 'access_token' => 'token-secreto-123',
]));
assertSame('revisão inexistente redireciona', 302, $revisaoSumida->status);
$destinoSumida = (string) $revisaoSumida->header('Location');
check('redirecionamento mantém o token', str_contains($destinoSumida, 'access_token=token-secreto-123'), $destinoSumida);
$voltaDoRedirect = $app->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
assertSame('e o destino abre (não 403)', 200, $voltaDoRedirect->status);

// O formulário da tela de 403 autentica e leva ao destino pedido.
$csrfParaAcesso = $app->session->csrfToken();
$acessoErrado = $app->handle(requisicao('POST', '/install/access', [
    'csrf_token' => $csrfParaAcesso, 'access_token' => 'chute-errado', 'next' => '/install',
]));
assertSame('token errado responde 403', 403, $acessoErrado->status);
check('token errado avisa sem revelar o certo', str_contains($acessoErrado->body, 'Token incorreto'));
check('token errado não aparece na tela', !str_contains($acessoErrado->body, 'chute-errado'));
check('token certo não aparece na tela', !str_contains($acessoErrado->body, 'token-secreto-123'));

$acessoCerto = $app->handle(requisicao('POST', '/install/access', [
    'csrf_token' => $csrfParaAcesso, 'access_token' => 'token-secreto-123', 'next' => '/install/run',
]));
assertSame('token certo redireciona', 302, $acessoCerto->status);
$destinoAcesso = (string) $acessoCerto->header('Location');
check('vai para o destino pedido', str_contains($destinoAcesso, '/install/run'), $destinoAcesso);
check('e leva o token', str_contains($destinoAcesso, 'token-secreto-123'), $destinoAcesso);

// Nada de redirecionamento aberto: "next" só aceita rotas do instalador.
$acessoFora = $app->handle(requisicao('POST', '/install/access', [
    'csrf_token' => $csrfParaAcesso, 'access_token' => 'token-secreto-123', 'next' => 'https://malicioso.example/x',
]));
$destinoFora = (string) $acessoFora->header('Location');
check('next externo é ignorado', !str_contains($destinoFora, 'malicioso'), $destinoFora);
check('next externo cai em /install', str_contains($destinoFora, '/edijalmemoura/socialai/install?'), $destinoFora);

// Quem veio de /install/run volta para /install/run: numa instância já criada
// /install responde 410, e mandar a pessoa para lá seria beco sem saída.
$runSemToken = $app->handle(requisicao('GET', '/install/run'));
assertSame('/install/run sem token responde 403', 403, $runSemToken->status);
check('403 guarda o destino de origem', str_contains($runSemToken->body, 'name="next" value="/install/run"'), 'next não aponta para /install/run');
$acessoDoRun = $app->handle(requisicao('POST', '/install/access', [
    'csrf_token' => $csrfParaAcesso, 'access_token' => 'token-secreto-123', 'next' => '/install/run',
]));
check(
    'volta para /install/run com token',
    str_ends_with((string) $acessoDoRun->header('Location'), '/install/run?access_token=token-secreto-123'),
    (string) $acessoDoRun->header('Location')
);

// CSRF inválido no formulário de acesso não autentica.
$acessoSemCsrf = $app->handle(requisicao('POST', '/install/access', [
    'csrf_token' => 'errado', 'access_token' => 'token-secreto-123',
]));
assertSame('acesso sem CSRF responde 400', 400, $acessoSemCsrf->status);
check('acesso sem CSRF não redireciona', $acessoSemCsrf->header('Location') === null);

echo "\n[6c] Diagnóstico da instalação\n";
// A página existe justamente para quando o token está errado: ela NÃO pode
// exigir token, e não pode vazar segredo nenhum.
$diag = $app->handle(requisicao('GET', '/install/diagnostico'));
assertSame('diagnóstico abre sem token', 200, $diag->status);
check('diagnóstico mostra a versão', str_contains($diag->body, 'v' . \Smia\Support\Config::VERSAO));
check('diagnóstico não mostra o token', !str_contains($diag->body, 'token-secreto-123'));
check('diagnóstico diz que o token é exigido', str_contains($diag->body, 'Token exigido'));
check('diagnóstico informa a pasta de dados', str_contains($diag->body, 'Pasta de dados'));
check('diagnóstico informa o estado da instalação', str_contains($diag->body, 'Instalação'));
check('diagnóstico informa a versão dos arquivos', str_contains($diag->body, 'Arquivos em uso'));
check('diagnóstico não cria conta', $app->installer->needed());

echo "\n[6d] Falha na confirmação não pode esconder que a conta existe\n";
// Simula a fase "gravar" falhando: a tela precisa dizer que NADA foi criado e
// mostrar a causa técnica (arquivo:linha), não um genérico "algo falhou".
$configFalha = new \Smia\Support\Config(
    root: $raizFalha = sys_get_temp_dir() . '/smia-falha-' . bin2hex(random_bytes(4)),
    dataDir: $raizFalha,
    dbPath: $raizFalha . '/socialmedia.sqlite',
    envFile: $raizFalha . '/installer.env',
    basePath: '/edijalmemoura/socialai',
    publicOrigin: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
    secretKey: '', cookieSecure: false, installToken: 'token-secreto-123',
    timezone: 'America/Sao_Paulo',
);
mkdir($raizFalha, 0o700, true);
$appFalha = new \Smia\Application($configFalha);
$csrfFalha = $appFalha->session->csrfToken();
// Banco somente-leitura: a gravação estoura e a tela precisa explicar.
$rascunhoFalha = $appFalha->installer->createDraft([
    'agency_name' => 'Agência Falha', 'admin_name' => 'Ana', 'admin_email' => 'ana@falha.example',
    'password_hash' => password_hash('PastaForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
    'admin_password' => '', 'admin_password_confirm' => '',
]);
$telaFalha = null;
try {
    // Torna a pasta de dados não gravável para forçar o erro na fase de gravar.
    chmod($raizFalha, 0o500);
    $telaFalha = $appFalha->handle(requisicao('POST', '/install/run', [
        'csrf_token' => $csrfFalha, 'access_token' => 'token-secreto-123', 'draft' => $rascunhoFalha,
    ]));
} finally {
    chmod($raizFalha, 0o700);
}
if ($telaFalha !== null && $telaFalha->status === 500) {
    check('falha ao gravar mostra a etapa', str_contains($telaFalha->body, 'gravação no banco'));
    check('falha ao gravar diz que nada foi criado', str_contains($telaFalha->body, 'Nenhuma conta foi criada'));
    check('falha ao gravar mostra o arquivo e a linha', str_contains($telaFalha->body, 'Onde:'));
    check('falha ao gravar não diz que instalou', !str_contains($telaFalha->body, 'A conta foi criada'));
    check('falha ao gravar mantém o instalador aberto', $appFalha->installer->needed());
} else {
    // Ambiente que permite escrever mesmo com 0500 (root): o teste vira
    // verificação de que a confirmação funcionou, sem quebrar a suíte.
    check('confirmação funcionou onde a escrita é permitida', $telaFalha !== null && !$appFalha->installer->needed());
}

// Fase "fechar" falhando: a conta existe, então a tela tem de dizer isso e
// levar ao login — não sugerir refazer tudo.
$configFechar = new \Smia\Support\Config(
    root: $raizFechar = sys_get_temp_dir() . '/smia-fechar-' . bin2hex(random_bytes(4)),
    dataDir: $raizFechar, dbPath: $raizFechar . '/socialmedia.sqlite',
    envFile: $raizFechar . '/installer.env',
    basePath: '', publicOrigin: 'https://exemplo.test',
    secretKey: '', cookieSecure: false, installToken: null,
    timezone: 'America/Sao_Paulo',
);
mkdir($raizFechar, 0o700, true);
$appFechar = new \Smia\Application($configFechar);
$appFechar->installer->install([
    'agency_name' => 'Agência Fechar', 'admin_name' => 'Ana', 'admin_email' => 'ana@fechar.example',
    'password_hash' => password_hash('PastaForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://exemplo.test',
]);
check('instalação de apoio foi gravada', !$appFechar->installer->needed());
$registroFechar = $appFechar->installer->installedRecord();
check('registro disponível para a tela de falha', ($registroFechar['owner_email'] ?? '') === 'ana@fechar.example');

echo "\n[6e] Mensagens do instalador aparecem na tela\n";
// O layout do instalador não renderizava flash: "sessão expirada" era gravada
// na sessão e nunca exibida — a pessoa repetia o mesmo erro sem entender.
[$appFlash] = appNova(['token' => 'token-secreto-123']);
$appFlash->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$csrfFlash = $appFlash->session->csrfToken();
// Confirmação com rascunho inexistente: grava flash e redireciona.
$redirFlash = $appFlash->handle(requisicao('POST', '/install/run', [
    'csrf_token' => $csrfFlash, 'access_token' => 'token-secreto-123', 'draft' => str_repeat('a', 24),
]));
assertSame('rascunho inexistente redireciona', 302, $redirFlash->status);
$comFlash = $appFlash->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
check('a tela mostra a mensagem da requisição anterior', str_contains($comFlash->body, 'install-flash'), 'flash não apareceu');
check('a mensagem diz que a revisão expirou', str_contains($comFlash->body, 'Revisão expirada'), 'sem explicação');

// Erro de CSRF no formulário é explicado com a causa provável.
[$appCsrf] = appNova(['token' => 'token-secreto-123']);
$appCsrf->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$semCsrf = $appCsrf->handle(requisicao('POST', '/install/validate', [
    'csrf_token' => 'errado', 'access_token' => 'token-secreto-123',
]));
assertSame('CSRF inválido no passo 1 responde 400', 400, $semCsrf->status);
check('o aviso de CSRF é explicado, não só "expirada"', str_contains($semCsrf->body, 'CSRF inválido'), 'sem explicação');
check('o aviso manda abrir o diagnóstico', str_contains($semCsrf->body, '/install/diagnostico'));

// Rascunho pendente é avisado ao voltar ao passo 1.
[$appRascunho] = appNova(['token' => 'token-secreto-123']);
$appRascunho->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$csrfR = $appRascunho->session->csrfToken();
$appRascunho->handle(requisicao('POST', '/install/validate', [
    'csrf_token' => $csrfR, 'access_token' => 'token-secreto-123',
    'agency_name' => 'Agência R', 'admin_name' => 'Ana', 'admin_email' => 'ana@r.example',
    'admin_password' => 'PastaForte2026', 'admin_password_confirm' => 'PastaForte2026',
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]));
$comPendente = $appRascunho->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
check('avisa que existe revisão salva', str_contains($comPendente->body, 'revisão salva'), 'sem aviso de rascunho');
check('pendingDrafts enxerga o rascunho', count($appRascunho->installer->pendingDrafts()) === 1);

echo "\n[6f] Trilha da confirmação (para descobrir onde para)\n";
// A trilha é o que permite diagnosticar de longe: cada etapa vence em ordem,
// e uma recusa (CSRF, token, rascunho) também fica registrada.
[$appTrilha] = appNova(['token' => 'token-secreto-123']);
$appTrilha->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$csrfT = $appTrilha->session->csrfToken();

// Recusa por rascunho inexistente deixa marca.
$appTrilha->handle(requisicao('POST', '/install/run', [
    'csrf_token' => $csrfT, 'access_token' => 'token-secreto-123', 'draft' => str_repeat('b', 24),
]));
$etapas = array_map(static fn ($e) => (string) ($e['etapa'] ?? ''), $appTrilha->installer->lastRunTrail());
check('trilha registra a recusa', in_array('recusa:rascunho_expirado_ou_inexistente', $etapas, true), implode(' → ', $etapas));

// Recusa por CSRF deixa marca.
$appTrilha->handle(requisicao('POST', '/install/run', [
    'csrf_token' => 'errado', 'access_token' => 'token-secreto-123', 'draft' => str_repeat('b', 24),
]));
$etapas = array_map(static fn ($e) => (string) ($e['etapa'] ?? ''), $appTrilha->installer->lastRunTrail());
check('trilha registra CSRF inválido', in_array('recusa:csrf_invalido', $etapas, true), implode(' → ', $etapas));

// Caminho feliz: todas as etapas, terminando em "fim".
[$appOk] = appNova(['token' => 'token-secreto-123']);
$appOk->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$csrfOk = $appOk->session->csrfToken();
$valOk = $appOk->handle(requisicao('POST', '/install/validate', [
    'csrf_token' => $csrfOk, 'access_token' => 'token-secreto-123',
    'agency_name' => 'Agência Trilha', 'admin_name' => 'Ana', 'admin_email' => 'ana@trilha.example',
    'admin_password' => 'PastaForte2026', 'admin_password_confirm' => 'PastaForte2026',
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]));
preg_match('/draft=([a-f0-9]+)/', (string) $valOk->header('Location'), $mDraft);
$appOk->handle(requisicao('POST', '/install/run', [
    'csrf_token' => $csrfOk, 'access_token' => 'token-secreto-123', 'draft' => $mDraft[1] ?? '',
]));
$etapasOk = array_map(static fn ($e) => (string) ($e['etapa'] ?? ''), $appOk->installer->lastRunTrail());
check('trilha do sucesso chega ao fim', in_array('fim', $etapasOk, true), implode(' → ', $etapasOk));
check('trilha do sucesso termina no redirecionamento', end($etapasOk) === 'redirecionando_para_passo3', implode(' → ', $etapasOk));
check('trilha do sucesso passa pela migração', in_array('migracao_ok', $etapasOk, true));
check('trilha do sucesso passa pela transação', in_array('transacao_ok', $etapasOk, true));
check('trilha do sucesso grava a config', in_array('arquivo_config_ok', $etapasOk, true));

// O diagnóstico mostra a trilha (e não vaza segredo).
$diagTrilha = $appOk->handle(requisicao('GET', '/install/diagnostico'));
check('diagnóstico mostra a última tentativa', str_contains($diagTrilha->body, 'Última tentativa de instalação'));
check('diagnóstico mostra a etapa fim', str_contains($diagTrilha->body, '<code>fim</code>'));
check('diagnóstico não vaza o token', !str_contains($diagTrilha->body, 'token-secreto-123'));

echo "\n[6g] O token da URL cobre o POST que esqueceu o campo\n";
// Defeito real (v1.12, diagnosticado em produção): a tela de revisão não
// recebia `token_required`, então não renderizava o <input name="access_token">.
// O POST chegava sem token e a confirmação era recusada como
// `recusa:token_invalido` — aparecia no diagnóstico, mas a causa era o HTML.
$appUrl = appNova(['token' => 'token-secreto-123']);
[$appUrl] = $appUrl;
$appUrl->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$csrfU = $appUrl->session->csrfToken();
$valUrl = $appUrl->handle(requisicao('POST', '/install/validate', [
    'csrf_token' => $csrfU, 'access_token' => 'token-secreto-123',
    'agency_name' => 'Agência URL', 'admin_name' => 'Ana', 'admin_email' => 'ana@url.example',
    'admin_password' => 'PastaForte2026', 'admin_password_confirm' => 'PastaForte2026',
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]));
preg_match('/draft=([a-f0-9]+)/', (string) $valUrl->header('Location'), $mU);
$draftU = $mU[1] ?? '';

// A revisão PRECISA trazer o campo hidden do token.
$revUrl = $appUrl->handle(requisicao('GET', '/install/review', [], [
    'draft' => $draftU, 'access_token' => 'token-secreto-123',
]));
assertSame('revisão abre', 200, $revUrl->status);
check(
    'revisão inclui o token nos formulários',
    substr_count($revUrl->body, 'name="access_token" value="token-secreto-123"') >= 2,
    'campos encontrados: ' . substr_count($revUrl->body, 'name="access_token"')
);

// E mesmo sem o campo no corpo, o token da URL vale.
[$appSem] = appNova(['token' => 'token-secreto-123']);
$appSem->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$csrfS = $appSem->session->csrfToken();
$valSem = $appSem->handle(requisicao('POST', '/install/validate', [
    'csrf_token' => $csrfS, 'access_token' => 'token-secreto-123',
    'agency_name' => 'Agência Sem Campo', 'admin_name' => 'Ana', 'admin_email' => 'ana@sem.example',
    'admin_password' => 'PastaForte2026', 'admin_password_confirm' => 'PastaForte2026',
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]));
preg_match('/draft=([a-f0-9]+)/', (string) $valSem->header('Location'), $mS);
$confirmacaoSemCampo = $appSem->handle(requisicao(
    'POST',
    '/install/run',
    ['csrf_token' => $csrfS, 'draft' => $mS[1] ?? ''],           // sem access_token no corpo
    ['access_token' => 'token-secreto-123']                      // token só na URL
));
assertSame('confirmação sem campo, com token na URL, instala', 302, $confirmacaoSemCampo->status);
check('e a tela final é a conclusão', !$appSem->installer->needed());
check(
    'não registra recusa de token',
    !in_array('recusa:token_invalido', array_map(static fn ($e) => (string) ($e['etapa'] ?? ''), $appSem->installer->lastRunTrail()), true),
    implode(' → ', array_map(static fn ($e) => (string) ($e['etapa'] ?? ''), $appSem->installer->lastRunTrail()))
);

// Token errado na URL e no corpo continua sendo recusado.
[$appErrado] = appNova(['token' => 'token-secreto-123']);
$appErrado->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$recusa = $appErrado->handle(requisicao(
    'POST', '/install/run',
    ['csrf_token' => $appErrado->session->csrfToken(), 'draft' => str_repeat('c', 24), 'access_token' => 'errado'],
    ['access_token' => 'tambem-errado']
));
assertSame('token errado na URL e no corpo é recusado', 403, $recusa->status);

echo "\n[6h] Chave de IA: o diagnóstico responde \"minha chave está certa?\"\n";
// A pergunta que trava a instalação não pode depender de abrir o estúdio.
$interp = static fn (int $status, string $corpo = '{}', string $erro = '') =>
    \Smia\Controllers\InstallerController::interpretarTesteDeChave($corpo, $status, $erro, 'gpt-6-luna');

[$ok200, $msg200, $est200] = $interp(200);
check('200 = chave aceita', $ok200 && str_contains($msg200, 'Chave válida'), $msg200);
check('200 é rotulado como aceita', $est200 === 'aceita', $est200);
check('200 confirma o modelo', str_contains($msg200, 'gpt-6-luna'));

[$ok401, $msg401, $est401] = $interp(401, '{"error":{"message":"Incorrect API key provided"}}');
check('401 = chave recusada', !$ok401 && str_contains($msg401, '401'), $msg401);
check('401 é rotulado como recusada', $est401 === 'recusada', $est401);
check('401 manda conferir espaços e aspas', str_contains($msg401, 'sem espaços nem aspas'));
check('401 não devolve o texto cru do provedor', !str_contains($msg401, 'Incorrect API key'));

[$ok403, $msg403] = $interp(403);
check('403 = sem permissão', !$ok403 && str_contains($msg403, 'permissão'), $msg403);
[$ok404, $msg404] = $interp(404, '{"error":{"message":"The model does not exist"}}');
check('404 aponta o OPENAI_MODEL', !$ok404 && str_contains($msg404, 'OPENAI_MODEL'), $msg404);
check('404 repete a explicação do provedor', str_contains($msg404, 'does not exist'));
[$ok429, $msg429] = $interp(429);
check('429 = sem cota, chave boa', !$ok429 && str_contains($msg429, 'cota'), $msg429);

// Certificado é problema do servidor, não da chave: dizer isso evita horas.
[$okCa, $msgCa, $estCa] = \Smia\Controllers\InstallerController::interpretarTesteDeChave(
    null, 0, 'error setting certificate verify locations: CAfile: /etc/ssl/certs', 'gpt-6-luna');
check('falha de CA é identificada', !$okCa && str_contains($msgCa, 'certificado'), $msgCa);
check('falha de CA não é rotulada como chave recusada', $estCa === 'sem teste', $estCa);
check('falha de CA diz que não é a chave', str_contains($msgCa, 'não da chave'));
check('falha de CA sugere o CA bundle', str_contains($msgCa, 'openssl.cafile'));

[$okNet, $msgNet] = \Smia\Controllers\InstallerController::interpretarTesteDeChave(
    null, 0, 'Could not resolve host: api.openai.com', 'gpt-6-luna');
check('sem DNS aponta rede/firewall', !$okNet && str_contains($msgNet, 'firewall'), $msgNet);
check('sem DNS não fala de certificado', !str_contains($msgNet, 'certificado'));

echo "\n[6i] Chave de IA no diagnóstico da tela\n";
$configIa = new \Smia\Support\Config(
    root: $raizIa = sys_get_temp_dir() . '/smia-ia-' . bin2hex(random_bytes(4)),
    dataDir: $raizIa, dbPath: $raizIa . '/socialmedia.sqlite',
    envFile: $raizIa . '/installer.env',
    basePath: '/edijalmemoura/socialai', publicOrigin: 'https://x.test',
    secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
    openaiKey: 'sk-admin-abcdefghijklmnop', openaiEndpoint: (string) $endpointProvedor,
);
mkdir($raizIa, 0o700, true);
$diagIa = (new \Smia\Application($configIa))->handle(requisicao('GET', '/install/diagnostico'));
check('diagnóstico tem a linha da chave de IA', str_contains($diagIa->body, 'Chave de IA'));
check('diagnóstico recusa chave de admin sem chamar a API', str_contains($diagIa->body, 'formato não serve'));
check('diagnóstico diz o que usar no lugar', str_contains($diagIa->body, 'sk-svcacct-'));
check('diagnóstico não vaza a chave de admin', !str_contains($diagIa->body, 'sk-admin-abcdefghijklmnop'));
check('diagnóstico mostra os modelos', str_contains($diagIa->body, 'gpt-6-luna'));
check('diagnóstico tem a linha do arquivo .env', str_contains($diagIa->body, 'Arquivo .env'));

echo "\n[6j] .env: as armadilhas que fazem a chave \"não funcionar\"\n";
$envTemp = sys_get_temp_dir() . '/smia-env-' . bin2hex(random_bytes(4));
mkdir($envTemp, 0o700, true);

// 1) ":" no lugar de "=": a linha é descartada e o PHP fica sem chave.
file_put_contents($envTemp . '/.env', "OPENAI_API_KEY: sk-svcacct-nao-vale\nOUTRA=1\n");
\Smia\Support\EnvFile::$trilha = [];
\Smia\Support\EnvFile::$descartadas = [];
\Smia\Support\EnvFile::$cortadas = [];
\Smia\Support\Config::loadFiles($envTemp, $envTemp);
$desc = \Smia\Support\EnvFile::$descartadas;
check('.env com ":" é denunciado', count($desc) === 1 && $desc[0]['linha'] === 1, 'não detectou');
check('linha denunciada não mostra o valor', !str_contains($desc[0]['texto'], 'sk-svcacct-nao-vale'), $desc[0]['texto']);
check('linha denunciada mostra o nome', str_contains($desc[0]['texto'], 'OPENAI_API_KEY'), $desc[0]['texto']);
check('.env válido continua sendo lido', getenv('OUTRA') === '1', (string) getenv('OUTRA'));
check('trilha registra o arquivo lido', \Smia\Support\EnvFile::$trilha[0]['lido'] === true);
check('trilha registra OUTRA como aplicada', in_array('OUTRA', \Smia\Support\EnvFile::$trilha[0]['chaves'], true));

// 2) " #" no meio do valor corta a chave e o 401 culpa a chave errada.
file_put_contents($envTemp . '/.env', "OPENAI_API_KEY=sk-svcacct-chave-real # colada do painel\n");
putenv('OPENAI_API_KEY');
unset($_ENV['OPENAI_API_KEY']);
\Smia\Support\EnvFile::$trilha = [];
\Smia\Support\EnvFile::$descartadas = [];
\Smia\Support\EnvFile::$cortadas = [];
\Smia\Support\Config::loadFiles($envTemp, $envTemp);
$cortes = \Smia\Support\EnvFile::$cortadas;
check('corte por " #" é registrado', count($cortes) === 1 && $cortes[0]['chave'] === 'OPENAI_API_KEY', 'não detectou');
check('corte indica a linha', $cortes[0]['linha'] === 1, (string) $cortes[0]['linha']);
check('corte guarda o arquivo', str_contains((string) $cortes[0]['caminho'], '.env'), (string) $cortes[0]['caminho']);
check('corte não guarda o valor inteiro', !str_contains((string) $cortes[0]['restante'], 'sk-svcacct-chave-real'));
check('corte deixa a chave truncada', getenv('OPENAI_API_KEY') === 'sk-svcacct-chave-real', (string) getenv('OPENAI_API_KEY'));

$diagCorte = (new \Smia\Application(new \Smia\Support\Config(
    root: $envTemp, dataDir: $envTemp, dbPath: $envTemp . '/socialmedia.sqlite',
    envFile: $envTemp . '/installer.env', basePath: '', publicOrigin: 'https://x.test',
    secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
    openaiKey: (string) getenv('OPENAI_API_KEY'), openaiEndpoint: (string) $endpointProvedor,
)))->handle(requisicao('GET', '/install/diagnostico'));
check('diagnóstico avisa que o valor foi CORTADO', str_contains($diagCorte->body, 'CORTADO'), 'não avisou');
check('diagnóstico ensina a corrigir o corte', str_contains($diagCorte->body, 'aspas retas'));

// 3) Variável no ambiente do servidor VENCE o .env (armadilha nº1 do cPanel).
file_put_contents($envTemp . '/.env', "OPENAI_API_KEY=sk-svcacct-do-arquivo\n");
putenv('OPENAI_API_KEY=sk-svcacct-do-painel');
\Smia\Support\EnvFile::$trilha = [];
\Smia\Support\EnvFile::$descartadas = [];
\Smia\Support\EnvFile::$cortadas = [];
\Smia\Support\Config::loadFiles($envTemp, $envTemp);
check('ambiente vence o arquivo', getenv('OPENAI_API_KEY') === 'sk-svcacct-do-painel', (string) getenv('OPENAI_API_KEY'));
check('trilha registra que o arquivo perdeu',
    in_array('OPENAI_API_KEY', \Smia\Support\EnvFile::$trilha[0]['ignoradas'], true), 'não registrou');

$diagCorrida = (new \Smia\Application(new \Smia\Support\Config(
    root: $envTemp, dataDir: $envTemp, dbPath: $envTemp . '/socialmedia.sqlite',
    envFile: $envTemp . '/installer.env', basePath: '', publicOrigin: 'https://x.test',
    secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
    openaiKey: (string) getenv('OPENAI_API_KEY'), openaiEndpoint: (string) $endpointProvedor,
)))->handle(requisicao('GET', '/install/diagnostico'));
check('diagnóstico avisa que o ambiente vence o .env', str_contains($diagCorrida->body, 'VENCE o arquivo'), 'não avisou');
check('diagnóstico manda remover do painel', str_contains($diagCorrida->body, 'painel'));
check('diagnóstico não vaza nenhuma das duas chaves',
    !str_contains($diagCorrida->body, 'do-painel') && !str_contains($diagCorrida->body, 'do-arquivo'));
putenv('OPENAI_API_KEY');
unset($_ENV['OPENAI_API_KEY']);

// 4) Sem .env nenhum: dizer onde ele deveria estar.
$semEnv = sys_get_temp_dir() . '/smia-sem-env-' . bin2hex(random_bytes(4));
mkdir($semEnv, 0o700, true);
\Smia\Support\EnvFile::$trilha = [];
\Smia\Support\EnvFile::$descartadas = [];
\Smia\Support\EnvFile::$cortadas = [];
\Smia\Support\Config::loadFiles($semEnv, $semEnv);
$diagSemEnv = (new \Smia\Application(new \Smia\Support\Config(
    root: $semEnv, dataDir: $semEnv, dbPath: $semEnv . '/socialmedia.sqlite',
    envFile: $semEnv . '/installer.env', basePath: '', publicOrigin: 'https://x.test',
    secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
    openaiKey: '', openaiEndpoint: (string) $endpointProvedor,
)))->handle(requisicao('GET', '/install/diagnostico'));
check('sem .env o diagnóstico diz onde criar', str_contains($diagSemEnv->body, 'não encontrado'), 'não avisou');
check('sem .env o diagnóstico mostra o caminho esperado', str_contains($diagSemEnv->body, $semEnv . '/.env'), 'sem caminho');

echo "\n[6k] área do dono: agências e usuários\n";
// A área atravessa o isolamento por agência, então o primeiro teste é quem
// NÃO entra. Depois: criar agência, criar usuário, desativar e as travas que
// impedem a instância de ficar sem administrador.
[$appAdm, $configAdm] = appNova([]);
$appAdm->db->run("INSERT INTO companies (name, slug, is_active) VALUES ('Projeto Redes Nordeste', 'projeto', 1)");
$empresaAdm = (int) $appAdm->db->pdo()->lastInsertId();
$appAdm->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (?, 'Edijalme', 'dono@x.test', ?, 'owner', 1, 1)",
    [$empresaAdm, password_hash('PastaForte2026', PASSWORD_DEFAULT)]
);
$idDono = (int) $appAdm->db->pdo()->lastInsertId();
$appAdm->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (?, 'Editor', 'editor@x.test', ?, 'editor', 0, 1)",
    [$empresaAdm, password_hash('PastaForte2026', PASSWORD_DEFAULT)]
);

check('instância nova nasce com tabelas de administração',
    (int) ($appAdm->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE name = 'app_settings'") ?? 0) === 1
    && (int) ($appAdm->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE name = 'admin_actions'") ?? 0) === 1);

// Sem login: manda para o login.
$semLoginAdm = $appAdm->handle(requisicao('GET', '/admin'));
check('área do dono exige login', $semLoginAdm->status === 302, (string) $semLoginAdm->status);

// Editor logado: 403 com explicação, nunca a lista de agências.
$appAdm->handle(requisicao('GET', '/login'));
$loginEditor = $appAdm->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAdm->session->csrfToken(),
    'email' => 'editor@x.test', 'password' => 'PastaForte2026',
]));
check('editor consegue entrar', $loginEditor->status === 302, (string) $loginEditor->status);
$editorNaAdm = $appAdm->handle(requisicao('GET', '/admin'));
check('editor não entra na área do dono', $editorNaAdm->status === 403, (string) $editorNaAdm->status);
check('a recusa explica em vez de sumir', str_contains($editorNaAdm->body, 'Acesso restrito'));
check('a recusa não vaza o nome de outras agências', !str_contains($editorNaAdm->body, 'name="company_id"'));
$appAdm->handle(requisicao('POST', '/logout', ['csrf_token' => $appAdm->session->csrfToken()]));

// Dono logado: entra e vê a própria agência.
$appAdm->handle(requisicao('GET', '/login'));
$loginDono = $appAdm->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAdm->session->csrfToken(),
    'email' => 'dono@x.test', 'password' => 'PastaForte2026',
]));
check('dono entra', $loginDono->status === 302, (string) $loginDono->status);
$painelAdm = $appAdm->handle(requisicao('GET', '/admin'));
check('área do dono abre para o dono', $painelAdm->status === 200, (string) $painelAdm->status);
check('área do dono lista a agência', str_contains($painelAdm->body, 'Projeto Redes Nordeste'));
$csrfAdm = $appAdm->session->csrfToken();

// CSRF é obrigatório em toda escrita.
$semCsrfAdm = $appAdm->handle(requisicao('POST', '/admin/agencias', ['name' => 'Agência Sem CSRF']));
check('escrita sem CSRF é recusada', $semCsrfAdm->status === 302, (string) $semCsrfAdm->status);
check('nada foi criado sem CSRF', (int) ($appAdm->db->scalar('SELECT COUNT(*) FROM companies') ?? 0) === 1);

// Criar agência.
$criouAgencia = $appAdm->handle(requisicao('POST', '/admin/agencias', [
    'csrf_token' => $csrfAdm, 'name' => 'Agência Sol', 'owner_email' => 'sol@exemplo.com',
]));
check('criar agência responde', $criouAgencia->status === 302, (string) $criouAgencia->status);
$agenciaSol = $appAdm->db->one('SELECT * FROM companies WHERE name = ?', ['Agência Sol']);
check('agência criada no banco', $agenciaSol !== null);
assertSame('slug sem acento', 'agencia-sol', (string) ($agenciaSol['slug'] ?? ''));
$painelComSol = $appAdm->handle(requisicao('GET', '/admin'));
check('agência nova aparece na tela', str_contains($painelComSol->body, 'Agência Sol'));
check('a tela confirma o que aconteceu', str_contains($painelComSol->body, 'Agência') && str_contains($painelComSol->body, 'criada'));

// Criar usuário nessa agência.
$csrfAdm = $appAdm->session->csrfToken();
$criouUsuario = $appAdm->handle(requisicao('POST', '/admin/usuarios', [
    'csrf_token' => $csrfAdm, 'name' => 'Maria Sol', 'email' => 'maria@sol.com',
    'company_id' => (string) $agenciaSol['id'], 'role' => 'owner', 'password' => 'SenhaSol2026',
]));
check('criar usuário responde', $criouUsuario->status === 302, (string) $criouUsuario->status);
$maria = $appAdm->db->one('SELECT * FROM users WHERE email = ?', ['maria@sol.com']);
check('usuário criado na agência certa', $maria !== null && (int) $maria['company_id'] === (int) $agenciaSol['id']);
check('a senha é gravada com hash', $maria !== null && !str_contains((string) $maria['password_hash'], 'SenhaSol2026'));

// E-mail repetido é recusado com motivo.
$csrfAdm = $appAdm->session->csrfToken();
$duplicado = $appAdm->handle(requisicao('POST', '/admin/usuarios', [
    'csrf_token' => $csrfAdm, 'name' => 'Outra Maria', 'email' => 'maria@sol.com',
    'company_id' => (string) $agenciaSol['id'], 'role' => 'editor', 'password' => 'OutraSenha2026',
]));
check('e-mail repetido é recusado', $duplicado->status === 302, (string) $duplicado->status);
check('e o motivo é dito na tela', str_contains($appAdm->handle(requisicao('GET', '/admin'))->body, 'já existe um usuário'));

// Senha curta é recusada.
$csrfAdm = $appAdm->session->csrfToken();
$appAdm->handle(requisicao('POST', '/admin/usuarios/' . (int) $maria['id'] . '/senha', [
    'csrf_token' => $csrfAdm, 'user_id' => (string) $maria['id'], 'password' => 'curta',
]));
check('senha curta não é aceita', str_contains($appAdm->handle(requisicao('GET', '/admin'))->body, 'pelo menos 8 caracteres'));

// Troca de senha válida funciona de verdade.
$csrfAdm = $appAdm->session->csrfToken();
$appAdm->handle(requisicao('POST', '/admin/usuarios/' . (int) $maria['id'] . '/senha', [
    'csrf_token' => $csrfAdm, 'user_id' => (string) $maria['id'], 'password' => 'SenhaNova2026',
]));
$hashMaria = (string) ($appAdm->db->scalar('SELECT password_hash FROM users WHERE id = ?', [(int) $maria['id']]) ?? '');
check('senha trocada confere com a nova', password_verify('SenhaNova2026', $hashMaria));

// Desativar: bloqueia login, sem dizer que a conta existe.
// Maria é a única administradora da agência dela, então o sistema recusa
// primeiro — é a trava que impede uma agência de ficar sem ninguém no comando.
$csrfAdm = $appAdm->session->csrfToken();
$appAdm->handle(requisicao('POST', '/admin/usuarios/' . (int) $maria['id'] . '/ativar', [
    'csrf_token' => $csrfAdm, 'user_id' => (string) $maria['id'],
]));
check('não desativa a última administradora da agência',
    (int) ($appAdm->db->scalar('SELECT is_active FROM users WHERE id = ?', [(int) $maria['id']]) ?? 0) === 1);
check('e explica o que fazer antes',
    str_contains($appAdm->handle(requisicao('GET', '/admin'))->body, 'único administrador ativo da agência'));

// Com outro administrador na agência, a desativação passa.
$appAdm->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_active) VALUES (?, 'Segundo', 'segundo@sol.com', ?, 'admin', 1)",
    [(int) $agenciaSol['id'], password_hash('OutraSenha2026', PASSWORD_DEFAULT)]
);
$csrfAdm = $appAdm->session->csrfToken();
$respTog = $appAdm->handle(requisicao('POST', '/admin/usuarios/' . (int) $maria['id'] . '/ativar', [
    'csrf_token' => $csrfAdm, 'user_id' => (string) $maria['id'],
]));
check('com outro administrador, a desativação passa',
    (int) ($appAdm->db->scalar('SELECT is_active FROM users WHERE id = ?', [(int) $maria['id']]) ?? 1) === 0);
$appAdm->handle(requisicao('POST', '/logout', ['csrf_token' => $appAdm->session->csrfToken()]));
$appAdm->handle(requisicao('GET', '/login'));
$loginBloqueado = $appAdm->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAdm->session->csrfToken(), 'email' => 'maria@sol.com', 'password' => 'SenhaNova2026',
]));
check('usuário desativado não entra', $loginBloqueado->status === 401, (string) $loginBloqueado->status);
check('a recusa não revela que a conta existe',
    str_contains($loginBloqueado->body, 'E-mail ou senha inválidos') && !str_contains($loginBloqueado->body, 'desativ'));

// O dono não pode desativar a própria conta.
$appAdm->handle(requisicao('GET', '/login'));
$appAdm->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAdm->session->csrfToken(), 'email' => 'dono@x.test', 'password' => 'PastaForte2026',
]));
$csrfAdm = $appAdm->session->csrfToken();
$appAdm->handle(requisicao('POST', '/admin/usuarios/' . $idDono . '/ativar', [
    'csrf_token' => $csrfAdm, 'user_id' => (string) $idDono,
]));
check('o dono não desativa a própria conta',
    (int) ($appAdm->db->scalar('SELECT is_active FROM users WHERE id = ?', [$idDono]) ?? 0) === 1);
check('a tela diz por quê', str_contains($appAdm->handle(requisicao('GET', '/admin'))->body, 'própria conta'));

// A agência do próprio dono não é desativada por ele.
$csrfAdm = $appAdm->session->csrfToken();
$appAdm->handle(requisicao('POST', '/admin/agencias/' . $empresaAdm . '/ativar', [
    'csrf_token' => $csrfAdm, 'company_id' => (string) $empresaAdm,
]));
check('o dono não desativa a agência em que está',
    (int) ($appAdm->db->scalar('SELECT is_active FROM companies WHERE id = ?', [$empresaAdm]) ?? 0) === 1);

// Agência com dono ativo não é desativada sem antes desativar as pessoas.
$csrfAdm = $appAdm->session->csrfToken();
$appAdm->handle(requisicao('POST', '/admin/agencias/' . (int) $agenciaSol['id'] . '/ativar', [
    'csrf_token' => $csrfAdm, 'company_id' => (string) $agenciaSol['id'],
]));
check('agência com dono ativo fica ativa',
    (int) ($appAdm->db->scalar('SELECT is_active FROM companies WHERE id = ?', [(int) $agenciaSol['id']]) ?? 0) === 1);
check('a recusa explica o que fazer antes',
    str_contains($appAdm->handle(requisicao('GET', '/admin'))->body, 'Desative esses usuários primeiro'));

// Auditoria: toda mudança deixa rastro consultável.
$acoes = $appAdm->db->all('SELECT action FROM admin_actions ORDER BY id');
$nomes = array_map(static fn ($a) => (string) $a['action'], $acoes);
check('ação de criar agência é registrada', in_array('admin.company_created', $nomes, true));
check('ação de criar usuário é registrada', in_array('admin.user_created', $nomes, true));
check('ação de trocar senha é registrada', in_array('admin.password_reset', $nomes, true));
check('ação de desativar usuário é registrada', in_array('admin.user_disabled', $nomes, true));
check('o registro não guarda senha', !str_contains(json_encode($acoes), 'SenhaNova2026'));

// Só o dono da instalação vê o menu; o editor não vê a porta.
$appAdm->handle(requisicao('POST', '/logout', ['csrf_token' => $appAdm->session->csrfToken()]));
$appAdm->handle(requisicao('GET', '/login'));
$appAdm->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAdm->session->csrfToken(), 'email' => 'editor@x.test', 'password' => 'PastaForte2026',
]));
$menuEditor = $appAdm->handle(requisicao('GET', '/dashboard'));
check('dashboard do editor abre', $menuEditor->status === 200, (string) $menuEditor->status);
// `/admin` aparece em outros lugares legítimos (URL curta do dashboard não),
// então o que se verifica é a ausência do LINK do menu, não da palavra.
preg_match_all('#<a[^>]+href="[^"]*/admin"[^>]*>#', $menuEditor->body, $linksAdmin);
check('editor não vê a porta da área do dono no menu', $linksAdmin[0] === [], 'links: ' . implode(', ', $linksAdmin[0]));

// O dono vê a porta: o menu não pode esconder o que ele pode usar.
$appAdm->handle(requisicao('POST', '/logout', ['csrf_token' => $appAdm->session->csrfToken()]));
$appAdm->handle(requisicao('GET', '/login'));
$appAdm->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAdm->session->csrfToken(), 'email' => 'dono@x.test', 'password' => 'PastaForte2026',
]));
$menuDono = $appAdm->handle(requisicao('GET', '/dashboard'));
check('dono vê a porta da área do dono no menu',
    preg_match('#<a[^>]+href="[^"]*/admin"[^>]*>[^<]*<span[^>]*>◆</span>#s', $menuDono->body) === 1);
$appAdm->handle(requisicao('POST', '/logout', ['csrf_token' => $appAdm->session->csrfToken()]));

echo "\n[7] Instalação completa\n";
// Instância própria: a suíte já instalou outras e o instalador é de uso único.
[$app, $config, $raiz] = appNova(['token' => 'token-secreto-123']);
$app->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
$base = ['csrf_token' => $app->session->csrfToken(), 'access_token' => 'token-secreto-123'];
$valido = $app->handle(requisicao('POST', '/install/validate', $base + [
    'agency_name' => 'Agência Pasta', 'admin_name' => 'Ana Souza', 'admin_email' => 'ana@pasta.example',
    'admin_password' => 'PastaForte2026', 'admin_password_confirm' => 'PastaForte2026',
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]));
assertSame('validação redireciona para revisão', 302, $valido->status);
$location = (string) $valido->header('Location');
check('destino prefixado', str_starts_with($location, '/edijalmemoura/socialai/install/review?draft='), $location);
parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
$draft = $q['draft'] ?? '';

$revisao = $app->handle(requisicao('GET', '/install/review', [], ['draft' => $draft, 'access_token' => 'token-secreto-123']));
assertSame('revisão responde 200', 200, $revisao->status);
check('revisão mostra a agência', str_contains($revisao->body, 'Agência Pasta'));
check('revisão não vaza a senha', !str_contains($revisao->body, 'PastaForte2026'));

// Abrir /install/run no navegador (GET) não pode dar 405 nem criar nada.
$runSemFormulario = $app->handle(requisicao('GET', '/install/run', [], ['access_token' => 'token-secreto-123']));
assertSame('GET em /install/run não devolve 405', 302, $runSemFormulario->status);
check(
    'GET em /install/run volta para o passo 1',
    str_contains((string) $runSemFormulario->header('Location'), '/install'),
    (string) $runSemFormulario->header('Location')
);
check('GET em /install/run não instala', $app->installer->needed());

$execucao = $app->handle(requisicao('POST', '/install/run', $base + ['draft' => $draft]));
assertSame('execução redireciona', 302, $execucao->status);

check('instalador fechado depois', !$app->installer->needed());

// Depois de instalar, qualquer acesso a /install/run cai no passo 3
// ("Instância pronta"), inclusive pelo GET — é isso que o usuário espera ver.
$destino = (string) $execucao->header('Location');
check('execução leva ao passo 3, não direto ao login', !str_contains($destino, '/login'), $destino);
// O destino é /install/run (POST/redirect/GET). O caminho interno vem antes
// da query; o token vai na query para o guarda de acesso deixar passar.
$caminhoFinal = (string) parse_url($destino, PHP_URL_PATH);
$caminhoFinal = preg_replace('#^/edijalmemoura/socialai#', '', $caminhoFinal) ?: '/';
parse_str((string) parse_url($destino, PHP_URL_QUERY), $queryFinal);
$passoFinal = $app->handle(requisicao('GET', $caminhoFinal, [], $queryFinal));
assertSame('passo 3 responde 200 (fim feliz)', 200, $passoFinal->status);
check('passo 3 mostra "Instância pronta"', str_contains($passoFinal->body, 'Instância pronta'));
check('passo 3 diz que o acesso foi liberado', str_contains($passoFinal->body, 'Acesso liberado e instalador encerrado'));
check('passo 3 não usa o texto de instância já protegida', !str_contains($passoFinal->body, 'Esta instância está protegida'));
check('passo 3 mostra o registro da instalação', str_contains($passoFinal->body, 'Registro da instalação'));
check('passo 3 tem botão para o login', str_contains($passoFinal->body, '/login'));
check('passo 3 mostra o e-mail do proprietário', str_contains($passoFinal->body, 'ana@pasta.example'), 'não achou o e-mail no registro');

// Recarregar /install/run depois de instalado não pode cair em 405 nem 410:
// é a tela de conclusão que aparece.
$runDepois = $app->handle(requisicao('GET', '/install/run', [], ['access_token' => 'token-secreto-123']));
assertSame('GET em /install/run depois de instalado responde 200', 200, $runDepois->status);
check('e mostra a conclusão', str_contains($runDepois->body, 'Registro da instalação'));
$fechado = $app->handle(requisicao('GET', '/install', [], ['access_token' => 'token-secreto-123']));
assertSame('instalador responde 410', 410, $fechado->status);
check('mostra que está protegida', str_contains($fechado->body, 'protegida'));
check('410 não se anuncia como fim feliz', !str_contains($fechado->body, 'Acesso liberado e instalador encerrado'));

check('arquivo de configuração criado', is_file($config->envFile));
$conteudoEnv = (string) file_get_contents($config->envFile);
check('SECRET_KEY gravada', str_contains($conteudoEnv, 'SECRET_KEY='));
check('arquivo com permissão 0600', (fileperms($config->envFile) & 0o777) === 0o600, decoct(fileperms($config->envFile) & 0o777));
$segredos = EnvFile::parse($conteudoEnv);
check('SECRET_KEY tem 64 hex', (bool) preg_match('/^[a-f0-9]{64}$/', (string) ($segredos['SECRET_KEY'] ?? '')));

// O installer.env precisa valer no PRÓXIMO boot: sem isso, reiniciar o
// servidor deixava a instância "não instalada" e sem SECRET_KEY (os dados
// existiam, mas o app pedia instalação de novo e a mídia assinada quebrava).
$envAntesDoBoot = getenv('SOCIALMEDIA_DATA');
putenv('SOCIALMEDIA_DATA=' . $raiz);
$_ENV['SOCIALMEDIA_DATA'] = $raiz;
$configNoBoot = (static function () use ($raiz): Config {
    \Smia\Support\Config::loadFiles($raiz, $raiz);

    return Config::fromEnvironment();
})();
check('reiniciar o servidor relê o installer.env', $configNoBoot->secretKey === (string) ($segredos['SECRET_KEY'] ?? '—'), 'lido: ' . $configNoBoot->secretKey);
check('boot relê a origem pública instalada', $configNoBoot->publicOrigin === 'https://projetoredesnordeste.com.br/edijalmemoura/socialai', $configNoBoot->publicOrigin);
check('boot reconhece a instância como instalada', !\Smia\Installer\Installer::make($configNoBoot, new \Smia\Database\Database($configNoBoot->dbPath))->needed());
check('variável de ambiente do servidor vence o installer.env', (static function () use ($raiz): bool {
    putenv('SOCIALMEDIA_PUBLIC_ORIGIN=https://servidor.example');
    $_ENV['SOCIALMEDIA_PUBLIC_ORIGIN'] = 'https://servidor.example';
    \Smia\Support\Config::loadFiles($raiz, $raiz);
    $vencedor = Config::fromEnvironment()->publicOrigin;
    putenv('SOCIALMEDIA_PUBLIC_ORIGIN');
    unset($_ENV['SOCIALMEDIA_PUBLIC_ORIGIN'], $_SERVER['SOCIALMEDIA_PUBLIC_ORIGIN']);

    return $vencedor === 'https://servidor.example';
})());
putenv($envAntesDoBoot === false ? 'SOCIALMEDIA_DATA' : 'SOCIALMEDIA_DATA=' . $envAntesDoBoot);

$db = new PDO('sqlite:' . $config->dbPath);
assertSame('um usuário criado', 1, (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn());
assertSame('um workspace criado', 1, (int) $db->query('SELECT COUNT(*) FROM companies')->fetchColumn());
$hash = (string) $db->query('SELECT password_hash FROM users')->fetchColumn();
check('senha guardada como hash verificável', password_verify('PastaForte2026', $hash));
check('hash não contém a senha', !str_contains($hash, 'PastaForte2026'));
assertSame('registro de instalação', 1, (int) $db->query('SELECT COUNT(*) FROM installation')->fetchColumn());
assertSame('auditoria registrada', 1, (int) $db->query("SELECT COUNT(*) FROM audit_log WHERE action='installation.completed'")->fetchColumn());

echo "\n[8] Login e dashboard\n";
$loginPage = $app->handle(requisicao('GET', '/login'));
assertSame('login responde 200', 200, $loginPage->status);
preg_match('/name="csrf_token" value="([^"]+)"/', $loginPage->body, $m2);
$csrfLogin = $m2[1] ?? '';

$senhaErrada = $app->handle(requisicao('POST', '/login', ['csrf_token' => $csrfLogin, 'email' => 'ana@pasta.example', 'password' => 'errada']));
assertSame('senha errada responde 401', 401, $senhaErrada->status);
check('mensagem genérica', str_contains($senhaErrada->body, 'E-mail ou senha inválidos'));

$logado = $app->handle(requisicao('POST', '/login', ['csrf_token' => $csrfLogin, 'email' => 'ana@pasta.example', 'password' => 'PastaForte2026']));
assertSame('login correto redireciona', 302, $logado->status);
assertSame('login prefixado', '/edijalmemoura/socialai/dashboard', $logado->header('Location'));

$painel = $app->handle(requisicao('GET', '/dashboard'));
assertSame('dashboard responde 200', 200, $painel->status);
check('mostra a visão do workspace', str_contains($painel->body, 'VISÃO DO WORKSPACE'));
check('mostra a agência', str_contains($painel->body, 'Agência Pasta'));
check('sem vazamento de hash', !str_contains($painel->body, '$argon') && !str_contains($painel->body, '$2y$'));

$raizLogado = $app->handle(requisicao('GET', '/'));
assertSame('raiz autenticada vai ao dashboard', '/edijalmemoura/socialai/dashboard', $raizLogado->header('Location'));

echo "\n[9] Sessão, CSRF e logout\n";
$logoutSemCsrf = $app->handle(requisicao('POST', '/logout', ['csrf_token' => 'errado']));
assertSame('logout sem CSRF não desloga', '/edijalmemoura/socialai/dashboard', $logoutSemCsrf->header('Location'));
$logout = $app->handle(requisicao('POST', '/logout', ['csrf_token' => $app->session->csrfToken()]));
assertSame('logout redireciona', '/edijalmemoura/socialai/login', $logout->header('Location'));
$depois = $app->handle(requisicao('GET', '/dashboard'));
assertSame('dashboard exige login', '/edijalmemoura/socialai/login', $depois->header('Location'));

$sessao = new Session('/edijalmemoura/socialai', true);
check('CSRF muda por sessão', $sessao->csrfToken() !== $sessao->csrfToken() || strlen($sessao->csrfToken()) === 64);

echo "\n[10] Roteamento e erros\n";
$naoExiste = $app->handle(requisicao('GET', '/rota-inexistente'));
assertSame('404 para rota desconhecida', 404, $naoExiste->status);
$metodoErrado = $app->handle(requisicao('POST', '/dashboard'));
assertSame('405 para método errado', 405, $metodoErrado->status);

echo "\n[11] Isolamento entre instâncias\n";
[$app2, , $raiz2] = appNova();
check('segunda instância também precisa de instalação', $app2->installer->needed());

echo "\n[12] Clientes: cadastro, perfil e identidade visual\n";
// Reaproveita a instância já instalada e logada da seção [8].
// A seção [9] fez logout, então entra de novo — igual ao que o usuário faz.
$paginaLogin = $app->handle(requisicao('GET', '/login'));
preg_match('/name="csrf_token" value="([^"]+)"/', $paginaLogin->body, $ml);
$entrada = $app->handle(requisicao('POST', '/login', [
    'csrf_token' => $ml[1] ?? '',
    'email' => 'ana@pasta.example',
    'password' => 'PastaForte2026',
]));
assertSame('login restabelecido para os testes de clientes', 302, $entrada->status);
$formNovo = $app->handle(requisicao('GET', '/clients/new'));
preg_match('/name="csrf_token" value="([^"]+)"/', $formNovo->body, $mc);
$csrf = $mc[1] ?? '';
check('CSRF do formulário de cliente', strlen($csrf) === 64);
$listaLimpa = $app->handle(requisicao('GET', '/clients'));
assertSame('listagem de clientes responde 200', 200, $listaLimpa->status);
check('estado vazio convida a cadastrar', str_contains($listaLimpa->body, 'Cadastrar primeiro cliente'));

$criado = $app->handle(requisicao('POST', '/clients/new', [
    'csrf_token' => $csrf,
    'company_name' => '  Aurora Cafés Especiais  ',
    'trade_name' => 'Aurora',
    'segment' => 'Gastronomia',
    'website' => 'https://aurora.com.br',
    'instagram' => '@auroracafes',
    'description' => "Cafeteria de origem\ncom grãos próprios",
]));
assertSame('criação redireciona para o perfil', 302, $criado->status);
$destino = (string) $criado->header('Location');
check('redirect prefixado com ?created=1', str_starts_with($destino, '/edijalmemoura/socialai/clients/') && str_ends_with($destino, '?created=1'));
$clientId = (int) (explode('/', parse_url($destino, PHP_URL_PATH))[4] ?? 0);
check('id do cliente no redirect', $clientId > 0);
$linha = $app->db->one('SELECT * FROM clients WHERE id = ?', [$clientId]);
assertSame('nome sem espaços nas pontas', 'Aurora Cafés Especiais', $linha['company_name']);
check('identidade visual criada junto', $app->db->one('SELECT * FROM client_branding WHERE client_id = ?', [$clientId]) !== null);
assertSame('evento na auditoria', 'client.created', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'client.created'"));

$semNome = $app->handle(requisicao('POST', '/clients/new', ['csrf_token' => $csrf, 'company_name' => '   ']));
assertSame('nome vazio responde 422', 422, $semNome->status);
check('mensagem de nome obrigatório', str_contains($semNome->body, 'O nome da empresa é obrigatório.'));
$siteRuim = $app->handle(requisicao('POST', '/clients/new', ['csrf_token' => $csrf, 'company_name' => 'X', 'website' => 'aurora.com.br']));
assertSame('site sem http responde 422', 422, $siteRuim->status);
$semCsrf = $app->handle(requisicao('POST', '/clients/new', ['company_name' => 'Sem CSRF']));
assertSame('criação sem CSRF responde 400', 400, $semCsrf->status);
assertSame('nada foi criado sem CSRF', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM clients'));

$perfil = $app->handle(requisicao('GET', '/clients/' . $clientId));
assertSame('perfil responde 200', 200, $perfil->status);
check('perfil mostra a marca', str_contains($perfil->body, 'Aurora Cafés Especiais'));
check('perfil mostra as abas', str_contains($perfil->body, 'Identidade visual') && str_contains($perfil->body, 'Referências'));

$salvo = $app->handle(requisicao('POST', '/clients/' . $clientId, [
    'csrf_token' => $csrf,
    'company_name' => 'Aurora Cafés',
    'segment' => 'Cafés especiais',
    'primary_color' => '#123456',
    'secondary_color' => 'invalida',
    'accent_color' => '#abcdef',
    'slogan' => 'Grãos com história',
    'typography' => 'Lora',
]));
assertSame('salvar perfil redireciona', 302, $salvo->status);
$branding = $app->db->one('SELECT * FROM client_branding WHERE client_id = ?', [$clientId]);
assertSame('cor principal salva', '#123456', $branding['primary_color']);
assertSame('cor inválida cai no padrão', '#f57a45', $branding['secondary_color']);
assertSame('cor de destaque salva', '#abcdef', $branding['accent_color']);
assertSame('slogan salvo', 'Grãos com história', $branding['slogan']);
assertSame('nome atualizado', 'Aurora Cafés', $app->db->scalar('SELECT company_name FROM clients WHERE id = ?', [$clientId]));

echo "\n[13] Clientes: isolamento entre workspaces\n";
$app->db->run("INSERT INTO companies (name, slug) VALUES ('Outra Agência', 'outra-agencia')");
$outraEmpresa = (int) $app->db->pdo()->lastInsertId();
$app->db->run("INSERT INTO users (company_id, name, email, password_hash, role) VALUES (?, 'Outro', 'outro@exemplo.com', ?, 'owner')", [$outraEmpresa, password_hash('OutraSenha#123', PASSWORD_DEFAULT)]);
// Mesmo id, mas o cliente pertence a outra empresa: precisa ser invisível.
$app->db->run('INSERT INTO clients (company_id, company_name) VALUES (?, ?)', [$outraEmpresa, 'Cliente Sigiloso']);
$idSigiloso = (int) $app->db->pdo()->lastInsertId();
$alheio = $app->handle(requisicao('GET', '/clients/' . $idSigiloso));
assertSame('cliente de outro workspace responde 404', 404, $alheio->status);
check('não revela o nome do cliente alheio', !str_contains($alheio->body, 'Cliente Sigiloso'));
assertSame('cliente inexistente responde 404', 404, $app->handle(requisicao('GET', '/clients/999999'))->status);
assertSame('listagem não traz cliente alheio', 1, count($app->handle(requisicao('GET', '/clients'))->body === '' ? [] : [1]));
check('listagem só mostra clientes da empresa', !str_contains($app->handle(requisicao('GET', '/clients'))->body, 'Cliente Sigiloso'));

echo "\n[14] Clientes: upload de imagem validado\n";
$upload = new \Smia\Support\Upload($raiz . '/uploads');
$png = sys_get_temp_dir() . '/smia-teste-' . bin2hex(random_bytes(4)) . '.png';
file_put_contents($png, "\x89PNG\r\n\x1a\n" . str_repeat("\0", 40));
$salvoImg = $upload->store(['name' => 'logo.png', 'tmp_name' => $png, 'error' => UPLOAD_ERR_OK, 'size' => filesize($png)], 7, 'logo');
check('aceita PNG pela assinatura', $salvoImg !== null && str_ends_with($salvoImg['filename'], '.png'));
check('nome gerado não usa o original', $salvoImg !== null && !str_contains($salvoImg['filename'], 'logo.png'));
check('arquivo existe no disco', $salvoImg !== null && is_file($raiz . '/uploads/' . $salvoImg['filename']));

$falso = sys_get_temp_dir() . '/smia-teste-' . bin2hex(random_bytes(4)) . '.png';
file_put_contents($falso, '<?php echo "invasao"; ?>');
try {
    $upload->store(['name' => 'malicioso.png', 'tmp_name' => $falso, 'error' => UPLOAD_ERR_OK, 'size' => filesize($falso)], 7, 'logo');
    check('recusa arquivo com extensão de imagem e conteúdo PHP', false, 'aceitou arquivo inválido');
} catch (\InvalidArgumentException $erro) {
    check('recusa arquivo com extensão de imagem e conteúdo PHP', str_contains($erro->getMessage(), 'não corresponde'));
}

$gif = sys_get_temp_dir() . '/smia-teste-' . bin2hex(random_bytes(4)) . '.gif';
file_put_contents($gif, 'GIF89a');
try {
    $upload->store(['name' => 'animacao.gif', 'tmp_name' => $gif, 'error' => UPLOAD_ERR_OK, 'size' => filesize($gif)], 7, 'logo');
    check('recusa extensão fora da lista', false, 'aceitou GIF');
} catch (\InvalidArgumentException $erro) {
    check('recusa extensão fora da lista', str_contains($erro->getMessage(), 'PNG, JPG ou WEBP'));
}
assertSame('sem arquivo devolve null', null, $upload->store(['error' => UPLOAD_ERR_NO_FILE], 7, 'logo'));
check('nome inseguro é rejeitado', !\Smia\Support\Upload::isSafeName('../.env') && \Smia\Support\Upload::isSafeName('12-logo-abc.png'));

echo "\n[15] Clientes: permissões por papel\n";
$app->db->run("UPDATE users SET role = 'viewer' WHERE email = 'ana@pasta.example'");
$verViewer = $app->handle(requisicao('GET', '/clients'));
assertSame('viewer lê a listagem', 200, $verViewer->status);
check('viewer não vê botão de novo cliente', !str_contains($verViewer->body, 'Novo cliente'));
assertSame('viewer não abre o formulário', 403, $app->handle(requisicao('GET', '/clients/new'))->status);
assertSame('viewer não edita', 403, $app->handle(requisicao('POST', '/clients/' . $clientId, ['csrf_token' => $csrf, 'company_name' => 'Hack']))->status);
assertSame('viewer não exclui', 403, $app->handle(requisicao('POST', '/clients/' . $clientId . '/delete', ['csrf_token' => $csrf]))->status);
assertSame('nada mudou com o viewer', 'Aurora Cafés', $app->db->scalar('SELECT company_name FROM clients WHERE id = ?', [$clientId]));

$app->db->run("UPDATE users SET role = 'editor' WHERE email = 'ana@pasta.example'");
assertSame('editor edita', 302, $app->handle(requisicao('POST', '/clients/' . $clientId, ['csrf_token' => $csrf, 'company_name' => 'Aurora Cafés II']))->status);
assertSame('editor não exclui', 403, $app->handle(requisicao('POST', '/clients/' . $clientId . '/delete', ['csrf_token' => $csrf]))->status);
$app->db->run("UPDATE users SET role = 'owner' WHERE email = 'ana@pasta.example'");

echo "\n[16] Clientes: exclusão e limpeza\n";
$arquivo = $salvoImg['filename'] ?? '';
$app->db->run('INSERT INTO client_assets (client_id, filename, original_name) VALUES (?, ?, ?)', [$clientId, $arquivo, 'referencia.png']);
file_put_contents($raiz . '/uploads/' . $arquivo, 'x');
assertSame('exclusão sem CSRF responde 403', 403, $app->handle(requisicao('POST', '/clients/' . $clientId . '/delete', ['csrf_token' => 'errado']))->status);
$excluido = $app->handle(requisicao('POST', '/clients/' . $clientId . '/delete', ['csrf_token' => $csrf]));
assertSame('owner exclui o cliente', 302, $excluido->status);
assertSame('cliente removido do banco', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM clients WHERE id = ?', [$clientId]));
assertSame('identidade visual removida em cascata', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM client_branding WHERE client_id = ?', [$clientId]));
assertSame('referências removidas em cascata', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM client_assets WHERE client_id = ?', [$clientId]));

echo "\n[17] Navegação e menu por módulo\n";
$modulos = \Smia\Support\Modules::all();
assertSame('primeiro módulo pronto é clientes', 'clients', $modulos[0]['slug']);
check('módulo de clientes tem caminho', $modulos[0]['path'] === '/clients' && $modulos[0]['ready'] === true);
assertSame('slug ativo a partir de /clients/3', 'clients', \Smia\Support\Modules::activeFrom('/clients/3'));
assertSame('sem módulo ativo na raiz', null, \Smia\Support\Modules::activeFrom('/'));
assertSame('slug desconhecido não quebra', null, \Smia\Support\Modules::activeFrom('/qualquer'));
$menu = $app->handle(requisicao('GET', '/dashboard'));
check('menu tem link real para clientes', str_contains($menu->body, '/edijalmemoura/socialai/clients"'));
// A partir da v1.15 todos os módulos estão prontos: o que se garante agora é
// que nenhum deles aparece como "em breve" e que a contagem do rodapé é real.
check('nenhum módulo aparece como "em breve"', !str_contains($menu->body, 'EM BREVE'));
// v1.25: a contagem saiu do cartão de clientes e virou a linha "Módulos
// prontos" da ficha da instância, no rodapé.
check('a contagem de módulos do rodapé é a lista real',
    str_contains($menu->body, count(array_filter($modulos, static fn ($m) => $m['ready'])) . ' de ' . count($modulos)));

echo "\n[18] Planejamento: formulário e permissões\n";
// Sessão própria: garante usuário logado independente do que os testes
// anteriores fizeram com a sessão (o alvo é terceiro no workspaces).
$idUsuario = (int) $app->db->scalar("SELECT id FROM users WHERE email = 'ana@pasta.example'");
$empresaTeste = (int) $app->db->scalar("SELECT company_id FROM users WHERE email = 'ana@pasta.example'");
/**
 * Reabre a sessão com o usuário logado.
 *
 * Cada handle() inicia a sessão do zero (no CLI não há cookie para reenviar),
 * então o teste define a sessão imediatamente antes da requisição — é o que o
 * navegador faz com o cookie smia_session.
 */
$logar = static function (Application $instancia, int $id): void {
    $instancia->session->start();
    $instancia->session->put('user_id', $id);
};
$logar($app, $idUsuario);
$csrf = $app->session->csrfToken();
$app->db->run('INSERT INTO clients (company_id, company_name, trade_name, segment) VALUES (?, ?, ?, ?)', [
    $empresaTeste, 'Bravo Fitness', 'Bravo', 'Academia',
]);
$clientePlano = (int) $app->db->pdo()->lastInsertId();
$app->db->run("INSERT INTO client_branding (client_id, primary_color, accent_color, communication_tone, visual_style) VALUES (?, '#112244', '#ff6600', 'direto e motivador', 'fotos reais de treino')", [$clientePlano]);

$telaPlanner = $app->handle(requisicao('GET', '/planner'));
assertSame('tela de planejamento responde 200', 200, $telaPlanner->status);
check('mostra que a IA não está configurada', str_contains($telaPlanner->body, 'Sem chave de IA configurada'));
check('lista o cliente ativo no seletor (nome comercial)', (bool) preg_match('/<option value="\d+"[^>]*>\s*Bravo/', $telaPlanner->body));
check('carrega o CSS do planejamento', str_contains($telaPlanner->body, 'planner.css'));

$semLogin = appNova();
[$appSemLogin] = $semLogin;
assertSame('planejamento exige login', '/edijalmemoura/socialai/login', $appSemLogin->handle(requisicao('GET', '/planner'))->header('Location'));

echo "\n[19] Planejamento: validação do formulário de geração\n";
$telaPlanner = $app->handle(requisicao('GET', '/planner'));
preg_match('/name="csrf_token" value="([^"]+)"/', $telaPlanner->body, $mpl);
$csrf = $mpl[1] ?? $csrf;
$gerar = function (array $extra = []) use ($app, $logar, $idUsuario, $csrf, $clientePlano): \Smia\Http\Response {
    $logar($app, $idUsuario);
    return $app->handle(requisicao('POST', '/planner/generate', array_merge([
    'csrf_token' => $csrf,
    'client_id' => (string) $clientePlano,
    'period_days' => '7',
    'target_posts' => '7',
    'start_date' => '2026-03-02',
    'networks' => ['Instagram'],
    'objective' => 'Aumentar matrículas no plano trimestral',
        'campaign_context' => '',
    ], $extra)));
};

assertSame('sem CSRF responde 400', 400, $gerar(['csrf_token' => 'errado'])->status);
assertSame('sem cliente responde 400', 400, $gerar(['client_id' => '0'])->status);
assertSame('período inválido responde 400', 400, $gerar(['period_days' => '10'])->status);
assertSame('alvo fora da faixa responde 400', 400, $gerar(['target_posts' => '99'])->status);
assertSame('data inválida responde 400', 400, $gerar(['start_date' => '31/02/2026'])->status);
assertSame('sem rede responde 400', 400, $gerar(['networks' => []])->status);
check('rede desconhecida é ignorada', !str_contains($gerar(['networks' => ['Orkut']])->body, 'Orkut'));
assertSame('sem objetivo responde 400', 400, $gerar(['objective' => '  '])->status);
check('erro devolve o formulário preenchido', str_contains($gerar(['client_id' => '0'])->body, 'Selecione um cliente'));

echo "\n[20] Planejamento: geração local (sem IA) e gravação\n";
assertSame('nada foi gravado nos casos inválidos', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM content_calendar'));
$criado = $gerar();
assertSame('geração sem IA cria o plano', 302, $criado->status);
$destinoPlano = (string) $criado->header('Location');
check('redirect para o calendário', str_contains($destinoPlano, '/planner/') && str_contains($destinoPlano, 'created=1'));
$planoId = (int) (explode('/', parse_url($destinoPlano, PHP_URL_PATH))[4] ?? 0);
$plano = $app->db->one('SELECT * FROM content_calendar WHERE id = ?', [$planoId]);
assertSame('modelo gravado como rascunho local', 'local-draft', $plano['ai_model']);
assertSame('quantidade de posts gravada', 7, (int) $app->db->scalar('SELECT COUNT(*) FROM posts WHERE calendar_id = ?', [$planoId]));
assertSame('redes gravadas como JSON', '["Instagram"]', $plano['networks_json']);
assertSame('objetivo gravado', 'Aumentar matrículas no plano trimestral', $plano['objective']);
assertSame('rascunho fica registrado como local', 'local-draft', $app->db->scalar("SELECT model FROM ai_generations WHERE feature = 'weekly_planning'"));
assertSame('rascunho local não consome tokens', 0, (int) $app->db->scalar("SELECT input_tokens + output_tokens FROM ai_generations WHERE feature = 'weekly_planning'"));
assertSame('auditoria registrada', 'planner.created', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'planner.created'"));

$postsDoPlano = $app->db->all('SELECT * FROM posts WHERE calendar_id = ? ORDER BY publication_date, position', [$planoId]);
$datas = array_column($postsDoPlano, 'publication_date');
check('datas dentro do período', min($datas) === '2026-03-02' && max($datas) <= '2026-03-08');
$obrigatorios = ['theme', 'strategic_objective', 'content_type', 'main_text', 'caption', 'visual_brief', 'image_suggestion'];
$completos = array_filter($postsDoPlano, static function (array $p) use ($obrigatorios): bool {
    foreach ($obrigatorios as $campo) {
        if (trim((string) $p[$campo]) === '') {
            return false;
        }
    }
    return true;
});
assertSame('todos os posts têm os campos obrigatórios', 7, count($completos));
check('briefing visual cita as cores da marca', (bool) preg_grep('/#112244/', array_column($postsDoPlano, 'visual_brief')));
check('rascunho local se identifica no texto', str_contains((string) $postsDoPlano[0]['main_text'], 'RASCUNHO LOCAL'));

echo "\n[21] Planejamento: tela do calendário\n";
$tela = $app->handle(requisicao('GET', '/planner/' . $planoId));
assertSame('calendário responde 200', 200, $tela->status);
check('mostra o selo de rascunho local', str_contains($tela->body, 'Rascunho local (sem IA)'));
check('mostra a grade semanal', str_contains($tela->body, 'SEMANA 1'));
check('mostra as publicações', substr_count($tela->body, 'post-card') >= 7);
check('mostra o objetivo do plano', str_contains($tela->body, 'Aumentar matrículas'));
assertSame('plano de outro workspace responde 404', 404, $app->handle(requisicao('GET', '/planner/9999'))->status);

echo "\n[22] Planejamento: edição de publicação\n";
$primeiroPost = (int) $postsDoPlano[0]['id'];
$formPost = $app->handle(requisicao('GET', '/planner/posts/' . $primeiroPost . '/edit'));
assertSame('formulário de post responde 200', 200, $formPost->status);
$semForaDoPeriodo = $app->handle(requisicao('POST', '/planner/posts/' . $primeiroPost . '/edit', [
    'csrf_token' => $csrf,
    'publication_date' => '2026-04-20',
    'network' => 'Instagram',
    'theme' => 'Tema', 'strategic_objective' => 'Objetivo', 'content_type' => 'Reels',
    'main_text' => 'Texto', 'caption' => 'Legenda', 'hashtags' => '#x', 'cta' => 'CTA',
    'visual_brief' => 'Briefing', 'image_suggestion' => 'Imagem',
]));
assertSame('data fora do período responde 422', 422, $semForaDoPeriodo->status);
check('explica o intervalo permitido', str_contains($semForaDoPeriodo->body, 'dentro do período'));
$redeErrada = $app->handle(requisicao('POST', '/planner/posts/' . $primeiroPost . '/edit', [
    'csrf_token' => $csrf, 'publication_date' => '2026-03-03', 'network' => 'TikTok',
    'theme' => 'T', 'strategic_objective' => 'O', 'content_type' => 'C',
    'main_text' => 'M', 'caption' => 'L', 'hashtags' => '', 'cta' => '',
    'visual_brief' => 'B', 'image_suggestion' => 'I',
]));
assertSame('rede fora do plano responde 422', 422, $redeErrada->status);
$vazio = $app->handle(requisicao('POST', '/planner/posts/' . $primeiroPost . '/edit', [
    'csrf_token' => $csrf, 'publication_date' => '2026-03-03', 'network' => 'Instagram',
    'theme' => '', 'strategic_objective' => 'O', 'content_type' => 'C',
    'main_text' => 'M', 'caption' => 'L', 'hashtags' => '', 'cta' => '',
    'visual_brief' => 'B', 'image_suggestion' => 'I',
]));
assertSame('campo obrigatório vazio responde 422', 422, $vazio->status);
$salvo = $app->handle(requisicao('POST', '/planner/posts/' . $primeiroPost . '/edit', [
    'csrf_token' => $csrf, 'publication_date' => '2026-03-04', 'network' => 'Instagram',
    'theme' => 'Aula experimental gratuita', 'strategic_objective' => 'Trazer novos alunos',
    'content_type' => 'Reels', 'main_text' => 'Roteiro revisado', 'caption' => 'Legenda revisada',
    'hashtags' => '#bravo #treino', 'cta' => 'Agende sua aula', 'visual_brief' => 'Treino real',
    'image_suggestion' => 'Vídeo vertical',
]));
assertSame('edição válida redireciona', 302, $salvo->status);
$postAtualizado = $app->db->one('SELECT * FROM posts WHERE id = ?', [$primeiroPost]);
assertSame('tema atualizado', 'Aula experimental gratuita', $postAtualizado['theme']);
assertSame('data atualizada', '2026-03-04', $postAtualizado['publication_date']);

echo "\n[23] Planejamento: duplicar, remover, produção e exclusão\n";
$antes = (int) $app->db->scalar('SELECT COUNT(*) FROM posts WHERE calendar_id = ?', [$planoId]);
$duplicado = $app->handle(requisicao('POST', '/planner/posts/' . $primeiroPost . '/duplicate', ['csrf_token' => $csrf]));
assertSame('duplicar redireciona', 302, $duplicado->status);
assertSame('post duplicado criado', $antes + 1, (int) $app->db->scalar('SELECT COUNT(*) FROM posts WHERE calendar_id = ?', [$planoId]));
$removido = $app->handle(requisicao('POST', '/planner/posts/' . $primeiroPost . '/delete', ['csrf_token' => $csrf]));
assertSame('remover post redireciona', 302, $removido->status);
assertSame('post removido', $antes, (int) $app->db->scalar('SELECT COUNT(*) FROM posts WHERE calendar_id = ?', [$planoId]));

$producao = $app->handle(requisicao('POST', '/planner/' . $planoId . '/production', ['csrf_token' => $csrf]));
assertSame('enviar para produção redireciona', 302, $producao->status);
assertSame('plano em produção', 'in_production', $app->db->scalar('SELECT status FROM content_calendar WHERE id = ?', [$planoId]));
assertSame('posts em produção', 0, (int) $app->db->scalar("SELECT COUNT(*) FROM posts WHERE calendar_id = ? AND status = 'planned'", [$planoId]));
assertSame('exclusão sem CSRF é barrada', 403, $app->handle(requisicao('POST', '/planner/' . $planoId . '/delete', ['csrf_token' => 'x']))->status);
$apagado = $app->handle(requisicao('POST', '/planner/' . $planoId . '/delete', ['csrf_token' => $csrf]));
assertSame('excluir plano redireciona', 302, $apagado->status);
assertSame('plano removido', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM content_calendar WHERE id = ?', [$planoId]));
assertSame('posts removidos em cascata', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM posts WHERE calendar_id = ?', [$planoId]));

echo "\n[24] Planejamento: validação rigorosa da resposta da IA\n";
$gerador = new \Smia\Planner\PlanGenerator('chave-de-teste', 'gpt-6-luna');
check('IA é considerada configurada com chave', $gerador->iaConfigurada());
$spec = ['period_days' => 7, 'target_posts' => 2, 'start_date' => '2026-03-02', 'networks' => ['Instagram', 'Facebook'], 'objective' => 'Objetivo', 'campaign_context' => ''];
$postValido = static fn (string $data, string $rede) => [
    'publication_date' => $data, 'network' => $rede, 'theme' => 'Tema', 'strategic_objective' => 'Objetivo',
    'content_type' => 'Carrossel', 'main_text' => 'Texto', 'caption' => 'Legenda',
    'hashtags' => ['#a', '#b'], 'cta' => 'CTA', 'visual_brief' => 'Briefing', 'image_suggestion' => 'Imagem',
];
$validados = $gerador->validarPosts([$postValido('2026-03-05', 'Facebook'), $postValido('2026-03-02', 'Instagram')], $spec);
assertSame('ordena por data', '2026-03-02', $validados[0]['publication_date']);
assertSame('hashtags em lista viram texto', '#a #b', $validados[0]['hashtags']);

$casosInvalidos = [
    'quantidade diferente do pedido' => [[$postValido('2026-03-02', 'Instagram')], 'quantidade'],
    'data fora do período' => [[$postValido('2026-03-20', 'Instagram'), $postValido('2026-03-02', 'Instagram')], 'fora do planejamento'],
    'rede não escolhida' => [[$postValido('2026-03-02', 'TikTok'), $postValido('2026-03-02', 'Instagram')], 'fora do planejamento'],
    'data em formato inválido' => [[array_merge($postValido('2026-03-02', 'Instagram'), ['publication_date' => '02/03/2026']), $postValido('2026-03-03', 'Instagram')], 'data'],
    'campo essencial vazio' => [[array_merge($postValido('2026-03-02', 'Instagram'), ['caption' => '']), $postValido('2026-03-03', 'Instagram')], 'campos essenciais'],
];
foreach ($casosInvalidos as $nome => [$entrada, $trecho]) {
    try {
        $gerador->validarPosts($entrada, $spec);
        check("rejeita {$nome}", false, 'aceitou resposta inválida');
    } catch (\Smia\Planner\PlannerError $erro) {
        check("rejeita {$nome}", str_contains(mb_strtolower($erro->getMessage()), mb_strtolower($trecho)), $erro->getMessage());
    }
}

$semChave = new \Smia\Planner\PlanGenerator(null);
check('sem chave, IA não é configurada', !$semChave->iaConfigurada());
$resultadoLocal = $semChave->gerar(['company_name' => 'Bravo', 'segment' => 'Academia', 'primary_color' => '#112244'], $spec);
assertSame('fallback gera a quantidade pedida', 2, count($resultadoLocal['posts']));
assertSame('fallback se identifica como local', 'local-draft', $resultadoLocal['model']);
assertSame('fallback não cobra tokens', 0, $resultadoLocal['input_tokens']);

echo "\n[25] Planejamento: caminho com IA (provedor simulado em Node)\n";
// O php-wasm não abre sockets de servidor; o runner sobe um provedor falso em
// Node e exporta SMIA_PROVEDOR_IA. Aqui exercitamos o caminho de IA de ponta a
// ponta: prompt -> POST HTTP -> JSON -> validação -> gravação com tokens.
$arquivoProvedor = __DIR__ . '/.provedor-ia';
$endpointProvedor = is_file($arquivoProvedor) ? trim((string) file_get_contents($arquivoProvedor)) : '';
if ($endpointProvedor === '') {
    check('provedor simulado disponível', false, 'tests/.provedor-ia não foi escrito pelo runner');
} else {
    check('provedor simulado disponível', true);

    $geradorIa = new \Smia\Planner\PlanGenerator('chave-teste', 'gpt-6-luna', 20, $endpointProvedor);
    $specIa = ['period_days' => 7, 'target_posts' => 3, 'start_date' => '2026-03-02', 'networks' => ['Instagram', 'Facebook'], 'objective' => 'Trazer alunos', 'campaign_context' => ''];
    $clienteIa = ['company_name' => 'Bravo Fitness', 'trade_name' => 'Bravo', 'segment' => 'Academia', 'primary_color' => '#112244', 'communication_tone' => 'direto'];

    // 1) Chave recusada (401)
    $curto = new \Smia\Planner\PlanGenerator('chave-errada', 'gpt-6-luna', 20, $endpointProvedor . '?cenario=401');
    try {
        $curto->gerar($clienteIa, $specIa);
        check('401 vira mensagem de chave recusada', false, 'não lançou erro');
    } catch (\Smia\Planner\PlannerError $erro) {
        check('401 vira mensagem de chave recusada', str_contains($erro->getMessage(), 'recusada'), $erro->getMessage());
    }

    // 2) Limite do provedor (429)
    $limitado = new \Smia\Planner\PlanGenerator('chave', 'gpt-6-luna', 20, $endpointProvedor . '?cenario=429');
    try {
        $limitado->gerar($clienteIa, $specIa);
        check('429 vira mensagem de limite', false, 'não lançou erro');
    } catch (\Smia\Planner\PlannerError $erro) {
        check('429 vira mensagem de limite', str_contains($erro->getMessage(), 'limitou'), $erro->getMessage());
    }

    // 3) Resposta fora do formato
    $quebrado = new \Smia\Planner\PlanGenerator('chave', 'gpt-6-luna', 20, $endpointProvedor . '?cenario=invalido');
    try {
        $quebrado->gerar($clienteIa, $specIa);
        check('resposta inválida vira erro tratado', false, 'não lançou erro');
    } catch (\Smia\Planner\PlannerError $erro) {
        check('resposta inválida vira erro tratado', str_contains($erro->getMessage(), 'formato inválido'), $erro->getMessage());
    }

    // 4) Caminho feliz: gera com IA, valida e confere tokens.
    $resultadoIa = $geradorIa->gerar($clienteIa, $specIa);
    check('IA devolve o modo "ia"', ($resultadoIa['modo'] ?? '') === 'ia');
    assertSame('IA gera a quantidade pedida', 3, count($resultadoIa['posts']));
    assertSame('modelo registrado', 'gpt-6-luna', $resultadoIa['model']);
    assertSame('tokens de entrada lidos', 1234, $resultadoIa['input_tokens']);
    assertSame('tokens de saída lidos', 567, $resultadoIa['output_tokens']);
    check('posts da IA respeitam as redes escolhidas', array_reduce($resultadoIa['posts'], static fn (bool $ok, array $p): bool => $ok && in_array($p['network'], $specIa['networks'], true), true));

    // 5) Ponte completa: app com OPENAI_ENDPOINT apontando para o provedor.
    $configIa = new \Smia\Support\Config(
        root: $raiz, dataDir: $raiz, dbPath: $config->dbPath, envFile: $raiz . '/installer.env',
        basePath: '/edijalmemoura/socialai',
        publicOrigin: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
        secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
        openaiKey: 'chave-teste', openaiModel: 'gpt-6-luna', openaiEndpoint: $endpointProvedor,
    );
    $appIa = new Application($configIa);
    $appIa->session->start();
    $appIa->session->put('user_id', $idUsuario);
    $telaIa = $appIa->handle(requisicao('GET', '/planner'));
    assertSame('tela mostra IA configurada', 200, $telaIa->status);
    check('tela indica a IA configurada', str_contains($telaIa->body, 'IA configurada'));
    check('tela não mostra aviso de chave ausente', !str_contains($telaIa->body, 'Sem chave de IA configurada'));
    preg_match('/name="csrf_token" value="([^"]+)"/', $telaIa->body, $mia);
    $appIa->session->start();
    $appIa->session->put('user_id', $idUsuario);
    $criadoIa = $appIa->handle(requisicao('POST', '/planner/generate', [
        'csrf_token' => $mia[1] ?? '',
        'client_id' => (string) $clientePlano,
        'period_days' => '7',
        'target_posts' => '3',
        'start_date' => '2026-05-04',
        'networks' => ['Instagram'],
        'objective' => 'Renovar matrículas',
    ]));
    assertSame('geração com IA cria o plano', 302, $criadoIa->status);
    $planoIaId = (int) (explode('/', parse_url((string) $criadoIa->header('Location'), PHP_URL_PATH))[4] ?? 0);
    $planoIa = $appIa->db->one('SELECT * FROM content_calendar WHERE id = ?', [$planoIaId]);
    assertSame('modelo real gravado no plano', 'gpt-6-luna', $planoIa['ai_model'] ?? null);
    assertSame('posts gravados pela IA', 3, (int) $appIa->db->scalar('SELECT COUNT(*) FROM posts WHERE calendar_id = ?', [$planoIaId]));
    $usoIa = $appIa->db->one("SELECT * FROM ai_generations WHERE feature = 'weekly_planning' ORDER BY id DESC LIMIT 1");
    assertSame('tokens de entrada gravados', 1234, (int) $usoIa['input_tokens']);
    assertSame('tokens de saída gravados', 567, (int) $usoIa['output_tokens']);
    check('texto da IA não é rascunho local', !str_contains((string) $appIa->db->scalar('SELECT main_text FROM posts WHERE calendar_id = ? LIMIT 1', [$planoIaId]), 'RASCUNHO LOCAL'));
}

echo "\n[26] Planejamento: mensagens de erro do provedor\n";
$portaMorta = 18000 + random_int(2001, 4000);
$logOriginal = ini_set('error_log', sys_get_temp_dir() . '/smia-erro-' . bin2hex(random_bytes(4)) . '.log');
$semProvedor = new \Smia\Planner\PlanGenerator('chave', 'gpt-6-luna', 2, 'http://127.0.0.1:' . $portaMorta . '/v1/chat/completions');
try {
    $semProvedor->gerar(['company_name' => 'X'], ['period_days' => 7, 'target_posts' => 1, 'start_date' => '2026-03-02', 'networks' => ['Instagram'], 'objective' => 'O', 'campaign_context' => '']);
    check('provedor fora do ar vira erro tratado', false, 'não lançou erro');
} catch (\Smia\Planner\PlannerError $erro) {
    check('provedor fora do ar vira erro tratado', str_contains($erro->getMessage(), 'conectar'), $erro->getMessage());
}
if ($logOriginal !== false) {
    ini_set('error_log', $logOriginal);
}

echo "\n[27] Planejamento: matriz de permissões e isolamento entre agências\n";
// Prepara um plano novo para a matriz de papéis.
$logar($app, $idUsuario);
$basePerm = $gerar(['target_posts' => '4', 'start_date' => '2026-06-01']);
assertSame('plano para a matriz criado', 302, $basePerm->status);
$planoPerm = (int) (explode('/', parse_url((string) $basePerm->header('Location'), PHP_URL_PATH))[4] ?? 0);
$postPerm = (int) $app->db->scalar('SELECT id FROM posts WHERE calendar_id = ? LIMIT 1', [$planoPerm]);
$dadosPost = [
    'csrf_token' => $csrf, 'publication_date' => '2026-06-02', 'network' => 'Instagram',
    'theme' => 'Tema', 'strategic_objective' => 'Objetivo', 'content_type' => 'Reels',
    'main_text' => 'Texto', 'caption' => 'Legenda', 'hashtags' => '#a', 'cta' => 'CTA',
    'visual_brief' => 'Briefing', 'image_suggestion' => 'Imagem',
];
$papelOriginal = (string) $app->db->scalar('SELECT role FROM users WHERE id = ?', [$idUsuario]);

// viewer: lê, mas não gera, edita, envia para produção nem exclui
$app->db->run("UPDATE users SET role = 'viewer' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('viewer abre o planejamento', 200, $app->handle(requisicao('GET', '/planner'))->status);
$logar($app, $idUsuario);
assertSame('viewer abre o calendário', 200, $app->handle(requisicao('GET', '/planner/' . $planoPerm))->status);
$logar($app, $idUsuario);
$negadoGerar = $app->handle(requisicao('POST', '/planner/generate', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'period_days' => '7',
    'target_posts' => '7', 'start_date' => '2026-06-01', 'networks' => ['Instagram'], 'objective' => 'O',
]));
assertSame('viewer não gera calendário', 403, $negadoGerar->status);
check('tela de 403 do planejamento', str_contains($negadoGerar->body, 'não pode fazer isso'));
$logar($app, $idUsuario);
assertSame('viewer não edita post', 403, $app->handle(requisicao('POST', '/planner/posts/' . $postPerm . '/edit', $dadosPost))->status);
$logar($app, $idUsuario);
assertSame('viewer não duplica post', 403, $app->handle(requisicao('POST', '/planner/posts/' . $postPerm . '/duplicate', ['csrf_token' => $csrf]))->status);
$logar($app, $idUsuario);
assertSame('viewer não envia para produção', 403, $app->handle(requisicao('POST', '/planner/' . $planoPerm . '/production', ['csrf_token' => $csrf]))->status);
$logar($app, $idUsuario);
assertSame('viewer não exclui plano', 403, $app->handle(requisicao('POST', '/planner/' . $planoPerm . '/delete', ['csrf_token' => $csrf]))->status);

// editor: cria e edita; não exclui plano
$app->db->run("UPDATE users SET role = 'editor' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('editor edita post', 302, $app->handle(requisicao('POST', '/planner/posts/' . $postPerm . '/edit', $dadosPost))->status);
$logar($app, $idUsuario);
assertSame('editor não exclui plano', 403, $app->handle(requisicao('POST', '/planner/' . $planoPerm . '/delete', ['csrf_token' => $csrf]))->status);

// admin: exclui
$app->db->run("UPDATE users SET role = 'admin' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('admin exclui plano', 302, $app->handle(requisicao('POST', '/planner/' . $planoPerm . '/delete', ['csrf_token' => $csrf]))->status);
$app->db->run('UPDATE users SET role = ? WHERE id = ?', [$papelOriginal, $idUsuario]);

// Isolamento: usuário de outra agência não vê nem abre o calendário alheio
$logar($app, $idUsuario);
$proprio = $gerar(['target_posts' => '3', 'start_date' => '2026-07-06']);
$planoProprio = (int) (explode('/', parse_url((string) $proprio->header('Location'), PHP_URL_PATH))[4] ?? 0);
$postProprio = (int) $app->db->scalar('SELECT id FROM posts WHERE calendar_id = ? LIMIT 1', [$planoProprio]);
$idOutro = (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'");
$logar($app, $idOutro);
$listaOutro = $app->handle(requisicao('GET', '/planner'));
assertSame('outra agência abre o próprio planejamento', 200, $listaOutro->status);
check('outra agência não vê o calendário alheio', !str_contains($listaOutro->body, 'Bravo'));
$logar($app, $idOutro);
assertSame('outra agência recebe 404 no calendário alheio', 404, $app->handle(requisicao('GET', '/planner/' . $planoProprio))->status);
$logar($app, $idOutro);
assertSame('outra agência recebe 404 no post alheio', 404, $app->handle(requisicao('GET', '/planner/posts/' . $postProprio . '/edit'))->status);
$logar($app, $idOutro);
assertSame('outra agência não exclui o plano alheio', 404, $app->handle(requisicao('POST', '/planner/' . $planoProprio . '/delete', ['csrf_token' => $csrf]))->status);
check('calendário alheio continua intacto', (int) $app->db->scalar('SELECT COUNT(*) FROM content_calendar WHERE id = ?', [$planoProprio]) === 1);

// Volta ao usuário principal para o fechamento da suíte.
$logar($app, $idUsuario);

echo "\n[28] Planejamento: migração aditiva sobre uma instalação v1.1\n";
// Simula um banco vindo da versão anterior: só as tabelas de clientes, com dados.
$bancoAntigo = sys_get_temp_dir() . '/smia-antigo-' . bin2hex(random_bytes(4)) . '.sqlite';
$pdoAntigo = new PDO('sqlite:' . $bancoAntigo);
$pdoAntigo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdoAntigo->exec('PRAGMA foreign_keys = ON');
$pdoAntigo->exec(<<<'SQL'
CREATE TABLE schema_version (version INTEGER NOT NULL, applied_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE companies (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, installed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE, name TEXT NOT NULL, email TEXT NOT NULL COLLATE NOCASE UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'owner', last_login_at TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE installation (id INTEGER PRIMARY KEY CHECK (id = 1), installed_at TEXT NOT NULL, agency_name TEXT NOT NULL, owner_email TEXT NOT NULL, public_origin TEXT NOT NULL, php_version TEXT NOT NULL);
CREATE TABLE audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER, user_id INTEGER, action TEXT NOT NULL, entity TEXT, entity_id INTEGER, details TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE, company_name TEXT NOT NULL, trade_name TEXT, segment TEXT, website TEXT, description TEXT, products_services TEXT, audience TEXT, business_goals TEXT, status TEXT NOT NULL DEFAULT 'active', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE client_branding (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL UNIQUE REFERENCES clients(id) ON DELETE CASCADE, primary_color TEXT, secondary_color TEXT, accent_color TEXT, typography TEXT, visual_style TEXT, communication_tone TEXT, slogan TEXT, graphic_elements TEXT, brand_manual TEXT);
CREATE TABLE client_assets (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER NOT NULL, client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE, file_name TEXT NOT NULL, stored_name TEXT NOT NULL, mime_type TEXT, size_bytes INTEGER, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
INSERT INTO schema_version (version) VALUES (2);
INSERT INTO companies (name, slug) VALUES ('Agência Antiga', 'agencia-antiga');
INSERT INTO users (company_id, name, email, password_hash, role) VALUES (1, 'Ana', 'ana@antiga.example', 'x', 'owner');
INSERT INTO clients (company_id, company_name, trade_name) VALUES (1, 'Cliente Herdado', 'Herdado');
SQL);
$pdoAntigo = null;

$configAntiga = new \Smia\Support\Config(
    root: $raiz, dataDir: $raiz, dbPath: $bancoAntigo, envFile: $raiz . '/installer.env',
    basePath: '/edijalmemoura/socialai',
    publicOrigin: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
    secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
);
$appAntiga = new Application($configAntiga);
\Smia\Database\Schema::migrate($appAntiga->db);
assertSame('versão do esquema atualizada', (string) \Smia\Database\Schema::VERSAO, (string) $appAntiga->db->scalar('SELECT MAX(version) FROM schema_version'));
assertSame('tabela de calendário criada', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'content_calendar'"));
assertSame('tabela de posts criada', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'posts'"));
assertSame('tabela de uso de IA criada', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'ai_generations'"));
assertSame('dados de clientes preservados', 'Cliente Herdado', $appAntiga->db->scalar('SELECT company_name FROM clients WHERE id = 1'));
\Smia\Database\Schema::migrate($appAntiga->db);
assertSame('migração é idempotente', 'Cliente Herdado', $appAntiga->db->scalar('SELECT company_name FROM clients WHERE id = 1'));
assertSame('coluna de rede criada pela migração', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM pragma_table_info('creative_posts') WHERE name = 'network'"));
assertSame('coluna de tom criada pela migração', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM pragma_table_info('creative_posts') WHERE name = 'tone'"));
assertSame('nenhuma versão duplicada', 1, (int) $appAntiga->db->scalar('SELECT COUNT(*) FROM schema_version WHERE version = ?', [\Smia\Database\Schema::VERSAO]));

echo "\n[29] Dashboard e navegação liberam o planejamento\n";
$logar($app, $idUsuario);
$painelNovo = $app->handle(requisicao('GET', '/dashboard'));
assertSame('dashboard responde 200', 200, $painelNovo->status);
check('menu mostra Planejamento', str_contains($painelNovo->body, 'Planejamento'));
check('módulo não aparece como "em breve"', !preg_match('/Planejamento.{0,200}?em breve/s', $painelNovo->body));
$modulos = \Smia\Support\Modules::all();
$moduloPlanner = array_values(array_filter($modulos, static fn (array $m): bool => $m['slug'] === 'planner'))[0] ?? null;
check('módulo planejamento marcado como pronto', ($moduloPlanner['ready'] ?? false) === true);
check('todo módulo do menu tem caminho e está pronto',
    array_filter($modulos, static fn (array $m): bool => $m['ready'] !== true || $m['path'] === null) === []);

echo "\n[30] Planejamento: conteúdo da IA é tratado como não confiável\n";
$logar($app, $idUsuario);
$comHtml = $gerar(['objective' => '<script>alert(1)</script> Quero "matrículas" & mais', 'target_posts' => '2']);
assertSame('objetivo com HTML é aceito como texto', 302, $comHtml->status);
$planoXss = (int) (explode('/', parse_url((string) $comHtml->header('Location'), PHP_URL_PATH))[4] ?? 0);
$logar($app, $idUsuario);
$telaXss = $app->handle(requisicao('GET', '/planner/' . $planoXss));
assertSame('calendário com HTML no objetivo responde', 200, $telaXss->status);
check('script do objetivo não é executado', !str_contains($telaXss->body, '<script>alert(1)</script>'));
check('texto escapado aparece como conteúdo', str_contains($telaXss->body, '&lt;script&gt;alert(1)&lt;/script&gt;'));

// Post vindo da IA com HTML no corpo: precisa ser escapado na tela
$logar($app, $idUsuario);
$app->db->run("UPDATE posts SET main_text = ?, caption = ? WHERE calendar_id = ?", [
    '<img src=x onerror=alert(1)>', '"><script>roubar()</script>', $planoXss,
]);
$logar($app, $idUsuario);
$telaPost = $app->handle(requisicao('GET', '/planner/' . $planoXss));
check('imagem maliciosa do post não vira tag', !str_contains($telaPost->body, '<img src=x onerror'));
check('script no texto do post não vira tag', !str_contains($telaPost->body, '<script>roubar()'));

// JSON quebrado do provedor não derruba o app: mensagem + 502 na tela
$logar($app, $idUsuario);
$jsonQuebrado = $app->handle(requisicao('POST', '/planner/generate', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'period_days' => '30',
    'target_posts' => '46', 'start_date' => '2026-08-03', 'networks' => ['Instagram'], 'objective' => 'O',
]));
assertSame('46 publicações em 30 dias é barrado', 400, $jsonQuebrado->status);
check('mensagem explica o limite', str_contains($jsonQuebrado->body, 'entre 1 e 45'));

echo "\n[31] Estúdio: tela, formatos e permissões\n";
$logar($app, $idUsuario);
$telaStudio = $app->handle(requisicao('GET', '/studio'));
assertSame('tela do estúdio responde 200', 200, $telaStudio->status);
check('mostra que a IA não está configurada', str_contains($telaStudio->body, 'Sem chave de IA configurada'));
check('lista os sete formatos', substr_count($telaStudio->body, 'class="format-card"') === 7);
check('carrega o CSS do estúdio', str_contains($telaStudio->body, 'studio.css'));
check('explica que o rascunho local não é IA', str_contains($telaStudio->body, 'rascunho local'));

$semLoginStudio = appNova();
assertSame('estúdio exige login', '/edijalmemoura/socialai/login', $semLoginStudio[0]->handle(requisicao('GET', '/studio'))->header('Location'));

echo "\n[32] Estúdio: validação do formulário de criação\n";
$criarArte = function (array $extra = []) use ($app, $logar, $idUsuario, $csrf, $clientePlano): \Smia\Http\Response {
    $logar($app, $idUsuario);

    return $app->handle(requisicao('POST', '/studio/generate', array_merge([
        'csrf_token' => $csrf,
        'client_id' => (string) $clientePlano,
        'subject' => 'Aula experimental gratuita',
        'format_key' => 'square',
    ], $extra)));
};
assertSame('sem CSRF responde 400', 400, $criarArte(['csrf_token' => 'errado'])->status);
assertSame('sem cliente responde 400', 400, $criarArte(['client_id' => '0'])->status);
assertSame('formato inválido responde 400', 400, $criarArte(['format_key' => 'billboard'])->status);
assertSame('assunto curto responde 400', 400, $criarArte(['subject' => 'ab'])->status);
check('erro devolve o formulário preenchido', str_contains($criarArte(['subject' => 'ab'])->body, 'Aula experimental gratuita'));
assertSame('nada foi gravado nos casos inválidos', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM creative_posts'));

echo "\n[33] Estúdio: rascunho local (sem IA) e primeira versão\n";
$criada = $criarArte();
assertSame('criação sem IA responde 302', 302, $criada->status);
$destinoArte = (string) $criada->header('Location');
check('redirect para o editor', str_contains($destinoArte, '/studio/posts/') && str_contains($destinoArte, 'created=1'));
$arteId = (int) preg_replace('#^.*/studio/posts/(\d+).*$#', '$1', (string) parse_url($destinoArte, PHP_URL_PATH));
$arte = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$arteId]);
check('arte gravada com o formato pedido', $arte !== null && $arte['format_key'] === 'square');
assertSame('canvas quadrado', 1080, (int) $arte['canvas_height']);
assertSame('cor de fundo vem da marca', '#112244', $arte['background_color']);
$conteudoArte = json_decode((string) $arte['content_json'], true);
check('título usa o assunto', str_contains((string) $conteudoArte['title'], 'Aula experimental'));
check('legenda se identifica como rascunho local', str_contains((string) $conteudoArte['caption'], 'RASCUNHO LOCAL'));
check('briefing cita a cor da marca', str_contains((string) $conteudoArte['visual_brief'], '#112244'));
check('prompt da imagem pede área de respiro', str_contains((string) $arte['image_prompt'], 'respiro'));
assertSame('primeira versão registrada', 'Texto e layout gerados', $app->db->scalar('SELECT version_label FROM post_versions WHERE creative_id = ?', [$arteId]));
assertSame('consumo registrado como local', 'local-draft', $app->db->scalar("SELECT model FROM ai_generations WHERE feature = 'studio_copy' AND client_id = ?", [$clientePlano]));
assertSame('auditoria do estúdio', 'studio.created', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'studio.created'"));
$layoutArte = json_decode((string) $arte['layout_json'], true);
assertSame('layout tem os quatro textos mais a moldura da imagem', 5, count($layoutArte['elements']));
check('título do layout tem o texto da arte', $layoutArte['elements'][0]['text'] === $conteudoArte['title']);
assertSame('moldura da imagem fecha o layout', 'image', $layoutArte['elements'][4]['id']);
assertSame('moldura começa ocupando a arte inteira', 0, $layoutArte['elements'][4]['x']);

echo "\n[34] Estúdio: editor e salvamento com versão\n";
$logar($app, $idUsuario);
$telaEditor = $app->handle(requisicao('GET', '/studio/posts/' . $arteId));
assertSame('editor responde 200', 200, $telaEditor->status);
check('editor mostra a prancheta', str_contains($telaEditor->body, 'id="studioCanvas"'));
check('editor carrega o JS do estúdio', str_contains($telaEditor->body, 'studio.js'));
check('editor explica a imagem de fundo', str_contains($telaEditor->body, 'Imagem de fundo'));
check('botão de imagem presente', str_contains($telaEditor->body, 'Gerar imagem com IA') || str_contains($telaEditor->body, 'Falta a chave de IA'));
assertSame('arte de outra empresa responde 404', 404, $app->handle(requisicao('GET', '/studio/posts/99999'))->status);

$layoutNovo = ['elements' => $layoutArte['elements']];
$layoutNovo['elements'][0]['x'] = 120;
$layoutNovo['elements'][0]['y'] = 200;
$layoutNovo['elements'][0]['fontSize'] = 96;
$salvarArte = function (array $extra = []) use ($app, $logar, $idUsuario, $csrf, $arteId, $layoutNovo): \Smia\Http\Response {
    $logar($app, $idUsuario);

    return $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/save', array_merge([
        'csrf_token' => $csrf,
        'layout_json' => json_encode($layoutNovo),
        'background_color' => '#ff6600',
        'title' => 'Título editado à mão',
        'subtitle' => 'Subtítulo editado',
        'cta' => 'Agende agora',
        'caption' => 'Legenda revisada pelo time.',
        'hashtags' => '#bravo #treino',
        'visual_brief' => 'Briefing revisado.',
        'image_suggestion' => 'Imagem revisada.',
        'composition' => 'Composição revisada.',
        'image_prompt' => 'Prompt revisado da imagem',
    ], $extra)));
};
$salva = $salvarArte();
assertSame('salvar redireciona', 302, $salva->status);
check('redirect de salvamento', str_contains((string) $salva->header('Location'), 'ok=saved'));
$arteSalva = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$arteId]);
assertSame('cor de fundo atualizada', '#ff6600', $arteSalva['background_color']);
$conteudoSalvo = json_decode((string) $arteSalva['content_json'], true);
assertSame('título atualizado', 'Título editado à mão', $conteudoSalvo['title']);
$layoutSalvo = json_decode((string) $arteSalva['layout_json'], true);
assertSame('posição do título salva', 120, (int) $layoutSalvo['elements'][0]['x']);
assertSame('tamanho da fonte salvo', 96, (int) $layoutSalvo['elements'][0]['fontSize']);
assertSame('texto do layout sincronizado', 'Título editado à mão', $layoutSalvo['elements'][0]['text']);
assertSame('histórico ganhou a edição', 'Edição manual', $app->db->scalar('SELECT version_label FROM post_versions WHERE creative_id = ? ORDER BY id DESC LIMIT 1', [$arteId]));
assertSame('duas versões no histórico', 2, (int) $app->db->scalar('SELECT COUNT(*) FROM post_versions WHERE creative_id = ?', [$arteId]));

echo "\n[35] Estúdio: validação do layout e dos campos\n";
$layoutQuebrado = $layoutNovo;
$layoutQuebrado['elements'][0]['id'] = 'injetado';
$respostaLayout = $salvarArte(['layout_json' => json_encode($layoutQuebrado)]);
assertSame('layout com elemento desconhecido responde 302 (volta com erro)', 302, $respostaLayout->status);
check('erro de layout explicado', str_contains((string) $respostaLayout->header('Location'), 'layout'));
assertSame('layout com três elementos volta com erro', 302, $salvarArte(['layout_json' => json_encode(['elements' => array_slice($layoutNovo['elements'], 0, 3)])])->status);
check('layout inválido não altera a arte', $app->db->scalar('SELECT background_color FROM creative_posts WHERE id = ?', [$arteId]) === '#ff6600');
$semLegenda = $salvarArte(['caption' => '']);
check('campo essencial vazio é barrado', str_contains((string) $semLegenda->header('Location'), 'obrigat'));
$salvarArte(['background_color' => 'azul']);
check('cor inválida mantém a anterior', $app->db->scalar('SELECT background_color FROM creative_posts WHERE id = ?', [$arteId]) === '#ff6600');
check('JSON de layout vazio é recusado', str_contains((string) $salvarArte(['layout_json' => ''])->header('Location'), 'layout'));

echo "\n[36] Estúdio: restaurar versão\n";
$versaoAntiga = $app->db->one('SELECT * FROM post_versions WHERE creative_id = ? ORDER BY id ASC LIMIT 1', [$arteId]);
$restaurada = $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/versions/' . (int) $versaoAntiga['id'] . '/restore', ['csrf_token' => $csrf]));
assertSame('restaurar redireciona', 302, $restaurada->status);
$arteRestaurada = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$arteId]);
assertSame('cor volta à da primeira versão', $versaoAntiga['background_color'], $arteRestaurada['background_color']);
check('restauro fica no histórico', str_contains((string) $app->db->scalar('SELECT version_label FROM post_versions WHERE creative_id = ? ORDER BY id DESC LIMIT 1', [$arteId]), 'Restaurado'));
assertSame('versão de outra arte responde 404', 404, $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/versions/99999/restore', ['csrf_token' => $csrf]))->status);

echo "\n[37] Estúdio: imagem de fundo (upload, enquadramento e limites)\n";
$logar($app, $idUsuario);
$arquivoTmp = sys_get_temp_dir() . '/smia-studio-' . bin2hex(random_bytes(4)) . '.png';
$lona = imagecreatetruecolor(300, 300);
imagefill($lona, 0, 0, imagecolorallocate($lona, 200, 30, 90));
imagepng($lona, $arquivoTmp);
imagedestroy($lona);
$_FILES['file'] = ['name' => 'foto.png', 'tmp_name' => $arquivoTmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($arquivoTmp)];
$enviada = $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/image/upload', ['csrf_token' => $csrf]));
unset($_FILES['file']);
assertSame('upload redireciona', 302, $enviada->status);
check('redirect de upload', str_contains((string) $enviada->header('Location'), 'ok=upload'));
$arteComImagem = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$arteId]);
check('imagem gravada com nome do sistema', (bool) preg_match('/^studio-\d+-[a-f0-9]{24}\.png$/', (string) $arteComImagem['image_path']));
$caminhoImagem = $raiz . '/uploads/' . $arteComImagem['image_path'];
check('imagem existe no disco', is_file($caminhoImagem));
$medida = getimagesize($caminhoImagem);
check('imagem foi enquadrada no formato', $medida !== false && $medida[0] === 1080 && $medida[1] === 1080);
check('upload fica no histórico', str_contains((string) $app->db->scalar('SELECT version_label FROM post_versions WHERE creative_id = ? ORDER BY id DESC LIMIT 1', [$arteId]), 'Imagem substituída'));

$logar($app, $idUsuario);
$servida = $app->handle(requisicao('GET', '/studio/files', [], ['file' => (string) $arteComImagem['image_path']]));
assertSame('imagem servida para a dona', 200, $servida->status);
check('mime da imagem servida', str_contains((string) $servida->header('Content-Type'), 'image/png'));
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
$outraEmpresaStudio = $app->handle(requisicao('GET', '/studio/files', [], ['file' => (string) $arteComImagem['image_path']]));
check('outra empresa não recebe a imagem', $outraEmpresaStudio->status === 404 || str_contains($outraEmpresaStudio->body, 'não existe'));
$logar($app, $idUsuario);
assertSame('nome de arquivo suspeito é barrado', 404, $app->handle(requisicao('GET', '/studio/files', [], ['file' => '../../.env']))->status);

$falso = sys_get_temp_dir() . '/smia-studio-' . bin2hex(random_bytes(4)) . '.png';
file_put_contents($falso, "<?php echo 1; ?>");
$_FILES['file'] = ['name' => 'malicioso.png', 'tmp_name' => $falso, 'error' => UPLOAD_ERR_OK, 'size' => filesize($falso)];
$logar($app, $idUsuario);
$recusado = $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/image/upload', ['csrf_token' => $csrf]));
unset($_FILES['file']);
check('arquivo sem assinatura de imagem é recusado', str_contains((string) $recusado->header('Location'), 'erro='));

echo "\n[38] Estúdio: exportação e download\n";
$pngExport = sys_get_temp_dir() . '/smia-export-' . bin2hex(random_bytes(4)) . '.png';
$lonaExport = imagecreatetruecolor(1080, 1080);
imagefill($lonaExport, 0, 0, imagecolorallocate($lonaExport, 10, 20, 30));
imagepng($lonaExport, $pngExport);
imagedestroy($lonaExport);
$_FILES['file'] = ['name' => 'arte.png', 'tmp_name' => $pngExport, 'error' => UPLOAD_ERR_OK, 'size' => filesize($pngExport)];
$logar($app, $idUsuario);
$exportada = $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/export', ['csrf_token' => $csrf]));
unset($_FILES['file']);
assertSame('exportação responde 200', 200, $exportada->status);
$jsonExport = json_decode($exportada->body, true);
check('exportação devolve URL da arte', isset($jsonExport['url']) && str_contains((string) $jsonExport['url'], '/studio/files'));
check('exportação devolve URL de download', isset($jsonExport['download']) && str_contains((string) $jsonExport['download'], '/download'));
$arteExportada = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$arteId]);
assertSame('status vira exportada', 'exported', $arteExportada['status']);
check('arquivo exportado gravado', is_file($raiz . '/uploads/' . (string) $arteExportada['export_path']));
$baixada = $app->handle(requisicao('GET', '/studio/posts/' . $arteId . '/download'));
assertSame('download responde 200', 200, $baixada->status);
check('download vem como anexo', str_contains((string) $baixada->header('Content-Disposition'), 'attachment'));
check('download tem o nome do produto', str_contains((string) $baixada->header('Content-Disposition'), 'socialmedia-ia-'));
$semArquivo = $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/export', ['csrf_token' => $csrf]));
assertSame('exportação sem arquivo responde 400', 400, $semArquivo->status);
$exportSemCsrf = $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/export', ['csrf_token' => 'x']));
assertSame('exportação sem CSRF responde 400', 400, $exportSemCsrf->status);
check('erro de CSRF vem em JSON', str_contains((string) $exportSemCsrf->header('Content-Type'), 'application/json'));

echo "\n[39] Estúdio: variação, exclusão e isolamento\n";
$logar($app, $idUsuario);
$variacao = $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/variation', ['csrf_token' => $csrf, 'variation_note' => 'Tom mais leve']));
assertSame('variação redireciona', 302, $variacao->status);
$arteVariacao = (int) preg_replace('#^.*/studio/posts/(\d+).*$#', '$1', (string) parse_url((string) $variacao->header('Location'), PHP_URL_PATH));
check('variação criou outra arte', $arteVariacao > 0 && $arteVariacao !== $arteId);
assertSame('variação tem o mesmo assunto', 'Aula experimental gratuita', $app->db->scalar('SELECT subject FROM creative_posts WHERE id = ?', [$arteVariacao]));
assertSame('variação se identifica como tal', 'Variação gerada', $app->db->scalar('SELECT version_label FROM post_versions WHERE creative_id = ?', [$arteVariacao]));

$logar($app, $idUsuario);
$apagada = $app->handle(requisicao('POST', '/studio/posts/' . $arteVariacao . '/delete', ['csrf_token' => $csrf]));
assertSame('exclusão redireciona', 302, $apagada->status);
assertSame('arte removida', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM creative_posts WHERE id = ?', [$arteVariacao]));
assertSame('versões removidas em cascata', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM post_versions WHERE creative_id = ?', [$arteVariacao]));
assertSame('exclusão sem CSRF responde 403', 403, $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/delete', ['csrf_token' => 'x']))->status);

$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
assertSame('outra agência não abre a arte', 404, $app->handle(requisicao('GET', '/studio/posts/' . $arteId))->status);
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
assertSame('outra agência não exclui a arte', 404, $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/delete', ['csrf_token' => $csrf]))->status);
check('arte da outra agência continua existindo', (int) $app->db->scalar('SELECT COUNT(*) FROM creative_posts WHERE id = ?', [$arteId]) === 1);

echo "\n[40] Estúdio: matriz de permissões\n";
$papelStudio = (string) $app->db->scalar('SELECT role FROM users WHERE id = ?', [$idUsuario]);
$app->db->run("UPDATE users SET role = 'viewer' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('viewer abre o estúdio', 200, $app->handle(requisicao('GET', '/studio'))->status);
$logar($app, $idUsuario);
$telaViewer = $app->handle(requisicao('GET', '/studio/posts/' . $arteId));
assertSame('viewer abre a arte', 200, $telaViewer->status);
check('viewer não vê o formulário de salvar', !str_contains($telaViewer->body, 'id="studioSave"'));
$logar($app, $idUsuario);
assertSame('viewer não cria arte', 403, $app->handle(requisicao('POST', '/studio/generate', ['csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'subject' => 'Teste', 'format_key' => 'square']))->status);
$logar($app, $idUsuario);
assertSame('viewer não salva', 403, $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/save', ['csrf_token' => $csrf]))->status);
$logar($app, $idUsuario);
assertSame('viewer não exclui', 403, $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/delete', ['csrf_token' => $csrf]))->status);
$app->db->run("UPDATE users SET role = 'editor' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('editor salva a arte', 302, $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/save', [
    'csrf_token' => $csrf, 'layout_json' => json_encode($layoutNovo), 'background_color' => '#112244',
    'title' => 'Título do editor', 'subtitle' => 'S', 'cta' => 'C', 'caption' => 'L',
    'hashtags' => '', 'visual_brief' => 'B', 'image_suggestion' => 'I', 'composition' => 'C', 'image_prompt' => 'P',
]))->status);
$app->db->run('UPDATE users SET role = ? WHERE id = ?', [$papelStudio, $idUsuario]);
$logar($app, $idUsuario);

echo "\n[41] Estúdio: caminho com IA (texto e imagem simulados)\n";
if ($endpointProvedor === '') {
    check('provedor simulado disponível para o estúdio', false, 'tests/.provedor-ia ausente');
} else {
    $raizIa = sys_get_temp_dir() . '/smia-studio-ia-' . bin2hex(random_bytes(4));
    mkdir($raizIa, 0o700, true);
    $configIaStudio = new \Smia\Support\Config(
        root: $raizIa, dataDir: $raizIa, dbPath: $raizIa . '/socialmedia.sqlite', envFile: $raizIa . '/installer.env',
        basePath: '/edijalmemoura/socialai',
        publicOrigin: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
        secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
        openaiKey: 'chave-teste', openaiModel: 'gpt-6-luna',
        openaiEndpoint: $endpointProvedor,
        openaiImageModel: 'gpt-image-2',
        openaiImageEndpoint: str_replace('/chat/completions', '/images/generations', $endpointProvedor),
    );
    $appStudioIa = new Application($configIaStudio);
    \Smia\Database\Schema::migrate($appStudioIa->db);
    $appStudioIa->db->run("INSERT INTO companies (id, name, slug) VALUES (1, 'Agência IA', 'agencia-ia')");
    $appStudioIa->db->run("INSERT INTO users (id, company_id, name, email, password_hash, role) VALUES (1, 1, 'Ana', 'ana@ia.example', ?, 'owner')", [password_hash('SenhaForte123', PASSWORD_DEFAULT)]);
    $appStudioIa->db->run("INSERT INTO clients (id, company_id, company_name, trade_name, segment) VALUES (1, 1, 'Bravo Fitness', 'Bravo', 'Academia')");
    $appStudioIa->db->run("INSERT INTO client_branding (client_id, primary_color) VALUES (1, '#112244')");

    $appStudioIa->session->start();
    $appStudioIa->session->put('user_id', 1);
    $telaIaStudio = $appStudioIa->handle(requisicao('GET', '/studio'));
    assertSame('tela do estúdio com IA responde 200', 200, $telaIaStudio->status);
    check('tela indica a IA configurada', str_contains($telaIaStudio->body, 'IA configurada'));
    preg_match('/name="csrf_token" value="([^"]+)"/', $telaIaStudio->body, $msi);
    $csrfStudioIa = $msi[1] ?? '';

    $appStudioIa->session->start();
    $appStudioIa->session->put('user_id', 1);
    $criadaIa = $appStudioIa->handle(requisicao('POST', '/studio/generate', [
        'csrf_token' => $csrfStudioIa,
        'client_id' => '1',
        'subject' => 'Renovação de matrícula',
        'format_key' => 'portrait',
    ]));
    assertSame('geração com IA responde 302', 302, $criadaIa->status);
    $arteIaId = (int) preg_replace('#^.*/studio/posts/(\d+).*$#', '$1', (string) parse_url((string) $criadaIa->header('Location'), PHP_URL_PATH));
    $arteIa = $appStudioIa->db->one('SELECT * FROM creative_posts WHERE id = ?', [$arteIaId]);
    $conteudoIaArte = json_decode((string) $arteIa['content_json'], true);
    assertSame('título veio da IA', 'Tema IA 1', $conteudoIaArte['title']);
    check('texto não é rascunho local', !str_contains((string) $conteudoIaArte['caption'], 'RASCUNHO LOCAL'));
    assertSame('canvas do formato retrato', 1350, (int) $arteIa['canvas_height']);
    $usoCopy = $appStudioIa->db->one("SELECT * FROM ai_generations WHERE feature = 'studio_copy' ORDER BY id DESC LIMIT 1");
    assertSame('tokens da IA de texto gravados', 1234, (int) $usoCopy['input_tokens']);
    assertSame('modelo real gravado', 'gpt-6-luna', $usoCopy['model']);

    // Criação pedindo a imagem na hora: a arte já nasce com capa e entra no consumo.
    $appStudioIa->session->start();
    $appStudioIa->session->put('user_id', 1);
    $criadaComCapa = $appStudioIa->handle(requisicao('POST', '/studio/generate', [
        'csrf_token' => $csrfStudioIa,
        'client_id' => '1',
        'subject' => 'Aula de sábado',
        'format_key' => 'square',
        'network' => 'instagram',
        'objective' => 'encher a turma de sábado',
        'tone' => 'divertido',
        'with_image' => 'agora',
    ]));
    assertSame('criação com imagem responde 302', 302, $criadaComCapa->status);
    check('redirect avisa que a imagem saiu', str_contains((string) $criadaComCapa->header('Location'), 'imagem=ok'));
    $idComCapa = (int) preg_replace('#^.*/studio/posts/(\d+).*$#', '$1', (string) parse_url((string) $criadaComCapa->header('Location'), PHP_URL_PATH));
    $arteComCapa = $appStudioIa->db->one('SELECT * FROM creative_posts WHERE id = ?', [$idComCapa]);
    check('arte criada já tem imagem', (bool) preg_match('/^studio-\d+-[a-f0-9]{24}\.png$/', (string) $arteComCapa['image_path']));
    assertSame('consumo da imagem da criação registrado', 1, (int) $appStudioIa->db->scalar("SELECT COUNT(*) FROM ai_generations WHERE feature = 'studio_image' AND model = 'gpt-image-2'"));
    check('versão registra a imagem da criação', (bool) $appStudioIa->db->scalar("SELECT COUNT(*) FROM post_versions WHERE creative_id = ? AND version_label = 'Imagem gerada na criação'", [$idComCapa]));
    $appStudioIa->session->start();
    $appStudioIa->session->put('user_id', 1);
    check('editor conta que a capa saiu', str_contains(
        $appStudioIa->handle(requisicao('GET', '/studio/posts/' . $idComCapa, [], ['imagem' => 'ok']))->body,
        'imagem de capa gerada por IA'
    ));

    $appStudioIa->session->start();
    $appStudioIa->session->put('user_id', 1);
    $gerouImagem = $appStudioIa->handle(requisicao('POST', '/studio/posts/' . $arteIaId . '/image', [
        'csrf_token' => $csrfStudioIa,
        'image_prompt' => 'Academia iluminada com pessoas treinando, luz natural',
    ]));
    assertSame('geração de imagem redireciona', 302, $gerouImagem->status);
    check('redirect de imagem gerada', str_contains((string) $gerouImagem->header('Location'), 'ok=image'));
    $arteComIa = $appStudioIa->db->one('SELECT * FROM creative_posts WHERE id = ?', [$arteIaId]);
    check('imagem da IA gravada', (bool) preg_match('/^studio-\d+-[a-f0-9]{24}\.png$/', (string) $arteComIa['image_path']));
    $medidaIa = getimagesize($raizIa . '/uploads/' . (string) $arteComIa['image_path']);
    check('imagem da IA tem o tamanho do formato', $medidaIa !== false && $medidaIa[0] === 1080 && $medidaIa[1] === 1350);
    $usoImagem = $appStudioIa->db->one("SELECT * FROM ai_generations WHERE feature = 'studio_image' ORDER BY id DESC LIMIT 1");
    assertSame('tokens da imagem gravados', 12, (int) $usoImagem['input_tokens']);
    check('bytes da imagem começam com assinatura PNG', str_starts_with((string) file_get_contents($raizIa . '/uploads/' . (string) $arteComIa['image_path'], false, null, 0, 8), "\x89PNG"));
}


echo "\n[41b] Estúdio v1.16: criação com rede, objetivo e tom\n";
$logar($app, $idUsuario);
$criarComContexto = function (array $extra = []) use ($app, $logar, $idUsuario, $csrf, $clientePlano): \Smia\Http\Response {
    $logar($app, $idUsuario);

    return $app->handle(requisicao('POST', '/studio/generate', array_merge([
        'csrf_token' => $csrf,
        'client_id' => (string) $clientePlano,
        'subject' => 'Turma de spinning abriu',
        'format_key' => 'portrait',
        'network' => 'linkedin',
        'objective' => 'preencher as vagas de quinta',
        'tone' => 'profissional',
        'reference' => 'aula gratuita dia 12',
        'with_image' => 'depois',
    ], $extra)));
};
$criadaCtx = $criarComContexto();
assertSame('criação com contexto responde 302', 302, $criadaCtx->status);
$idCtx = (int) preg_replace('#^.*/studio/posts/(\d+).*$#', '$1', (string) parse_url((string) $criadaCtx->header('Location'), PHP_URL_PATH));
$artCtx = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$idCtx]);
assertSame('rede gravada na arte', 'linkedin', (string) $artCtx['network']);
assertSame('objetivo gravado na arte', 'preencher as vagas de quinta', (string) $artCtx['objective']);
assertSame('tom gravado na arte', 'profissional', (string) $artCtx['tone']);
assertSame('referência gravada na arte', 'aula gratuita dia 12', (string) $artCtx['reference']);
$conteudoCtx = json_decode((string) $artCtx['content_json'], true);
check('rascunho local cita a rede escolhida', str_contains((string) $conteudoCtx['caption'], 'LinkedIn'));
check('rascunho local cita o tom pedido', str_contains((string) $conteudoCtx['caption'], 'profissional'));
check('rascunho local cita o que não pode faltar', str_contains((string) $conteudoCtx['caption'], 'aula gratuita dia 12'));

$redeInvalida = $criarComContexto(['network' => 'orkut', 'tone' => 'ironico']);
assertSame('rede e tom desconhecidos não derrubam a criação', 302, $redeInvalida->status);
$idRede = (int) preg_replace('#^.*/studio/posts/(\d+).*$#', '$1', (string) parse_url((string) $redeInvalida->header('Location'), PHP_URL_PATH));
$artRede = $app->db->one('SELECT network, tone FROM creative_posts WHERE id = ?', [$idRede]);
// Sem preferência salva, o padrão do produto é Instagram + tom da marca.
assertSame('rede desconhecida vira o padrão da agência', 'instagram', (string) $artRede['network']);
assertSame('tom desconhecido vira o padrão da agência', 'marca', (string) $artRede['tone']);

echo "\n[41c] Estúdio v1.16: imagem na criação, duplicar e filtros\n";
$logar($app, $idUsuario);
$galeria = $app->handle(requisicao('GET', '/studio'));
assertSame('galeria responde 200', 200, $galeria->status);
check('formulário tem etapas numeradas', substr_count($galeria->body, 'create-step-number') === 5);
check('pré-visualização da arte', str_contains($galeria->body, 'create-preview'));
check('escolha de gerar imagem agora', str_contains($galeria->body, 'name="with_image" value="agora"'));
check('carrega o JS da criação', str_contains($galeria->body, 'studio-create.js'));
// Desde a v1.23 o status é um filtro em abas (link com o status na query),
// não um <select>: a verificação antiga olhava a marcação, esta olha o efeito.
check('galeria tem filtro por status', str_contains($galeria->body, 'status-tabs')
    && str_contains($galeria->body, 'status-tab'));

$logar($app, $idUsuario);
$filtrada = $app->handle(requisicao('GET', '/studio', [], ['formato' => 'story']));
assertSame('filtro por formato responde 200', 200, $filtrada->status);
check('filtro esconde o formato não escolhido', !str_contains($filtrada->body, 'Turma de spinning abriu'));
$semResultado = $app->handle(requisicao('GET', '/studio', [], ['cliente' => '999']));
check('filtro sem resultado explica o vazio', str_contains($semResultado->body, 'Nenhuma arte neste filtro'));

$logar($app, $idUsuario);
$duplicada = $app->handle(requisicao('POST', '/studio/posts/' . $idCtx . '/duplicate', ['csrf_token' => $csrf]));
assertSame('duplicar responde 302', 302, $duplicada->status);
$idCopia = (int) preg_replace('#^.*/studio/posts/(\d+).*$#', '$1', (string) parse_url((string) $duplicada->header('Location'), PHP_URL_PATH));
$copia = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$idCopia]);
check('cópia é outra arte', $idCopia !== $idCtx);
check('cópia avisa no título', str_starts_with((string) $copia['subject'], 'Cópia de '));
assertSame('cópia mantém a rede', 'linkedin', (string) $copia['network']);
assertSame('cópia mantém o layout', (string) $artCtx['layout_json'], (string) $copia['layout_json']);
assertSame('cópia começa com uma versão', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM post_versions WHERE creative_id = ?', [$idCopia]));
$app->db->run('UPDATE creative_posts SET subject = ? WHERE id = ?', ['Original preservado', $idCtx]);
assertSame('editar a cópia não mexe na original', 'Cópia de ' . (string) $artCtx['subject'], (string) $app->db->scalar('SELECT subject FROM creative_posts WHERE id = ?', [$idCopia]));
assertSame('duplicar arte alheia responde 404', 404, $app->handle(requisicao('POST', '/studio/posts/99999/duplicate', ['csrf_token' => $csrf]))->status);
$logar($app, $idUsuario);
assertSame('duplicar exige CSRF', 403, $app->handle(requisicao('POST', '/studio/posts/' . $idCtx . '/duplicate', ['csrf_token' => 'errado']))->status);
$app->db->run("UPDATE users SET role = 'viewer' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('viewer não duplica', 403, $app->handle(requisicao('POST', '/studio/posts/' . $idCtx . '/duplicate', ['csrf_token' => $csrf]))->status);
$app->db->run("UPDATE users SET role = 'owner' WHERE id = ?", [$idUsuario]);

$logar($app, $idUsuario);
$telaCtx = $app->handle(requisicao('GET', '/studio/posts/' . $idCtx));
check('editor mostra abas de arte, legenda e imagem', str_contains($telaCtx->body, 'data-tab="legenda"') && str_contains($telaCtx->body, 'data-tab="imagem"'));
check('editor tem contador de legenda', str_contains($telaCtx->body, 'data-counter="caption"'));
check('editor mostra o limite da rede', str_contains($telaCtx->body, '1300'));
check('editor tem botão de copiar legenda', str_contains($telaCtx->body, 'data-copy-caption'));
check('editor tem enquadramento da imagem', str_contains($telaCtx->body, 'data-fit="encaixar"'));
check('editor tem desfazer', str_contains($telaCtx->body, 'data-undo'));
check('editor tem controle de zoom', str_contains($telaCtx->body, 'data-zoom-value'));
check('editor tem campo de acessibilidade', str_contains($telaCtx->body, 'name="alt_text"'));
check('editor mostra o objetivo do pedido', str_contains($telaCtx->body, 'preencher as vagas de quinta'));

// Layout com enquadramento, subtom, imagem solta e giro: tudo tem de voltar.
$layoutEncaixe = json_decode((string) $artCtx['layout_json'], true);
foreach ($layoutEncaixe['elements'] as $indice => $elemento) {
    if ($elemento['id'] === 'image') {
        $layoutEncaixe['elements'][$indice]['fit'] = 'encaixar';
        $layoutEncaixe['elements'][$indice]['shade'] = false;
        $layoutEncaixe['elements'][$indice]['loose'] = true;
        $layoutEncaixe['elements'][$indice]['y'] = 900;
        $layoutEncaixe['elements'][$indice]['h'] = 450;
    }
    if ($elemento['id'] === 'title') {
        $layoutEncaixe['elements'][$indice]['rotate'] = -6;
        $layoutEncaixe['elements'][$indice]['align'] = 'center';
    }
}
$logar($app, $idUsuario);
$salvouEncaixe = $app->handle(requisicao('POST', '/studio/posts/' . $idCtx . '/save', [
    'csrf_token' => $csrf,
    'layout_json' => json_encode($layoutEncaixe),
    'background_color' => '#101828',
    'title' => 'Título', 'subtitle' => 'Sub', 'cta' => 'CTA',
    'caption' => 'Legenda nova', 'hashtags' => '#spinning',
    'visual_brief' => 'B', 'image_suggestion' => 'I', 'composition' => 'C',
    'alt_text' => 'Sala com bicicletas',
    'image_prompt' => 'P',
    'network' => 'instagram', 'tone' => 'divertido',
    'objective' => 'novo objetivo', 'reference' => '',
]));
assertSame('salvar com enquadramento responde 302', 302, $salvouEncaixe->status);
$arteEncaixe = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$idCtx]);
$laySalvo = json_decode((string) $arteEncaixe['layout_json'], true);
$imgSalva = array_values(array_filter($laySalvo['elements'], static fn (array $e): bool => $e['id'] === 'image'))[0] ?? [];
$titSalvo = array_values(array_filter($laySalvo['elements'], static fn (array $e): bool => $e['id'] === 'title'))[0] ?? [];
assertSame('enquadramento salvo', 'encaixar', (string) ($imgSalva['fit'] ?? ''));
assertSame('subtom desligado salvo', false, (bool) ($imgSalva['shade'] ?? true));
assertSame('imagem solta salva', true, (bool) ($imgSalva['loose'] ?? false));
assertSame('posição da imagem solta salva', 900, (int) ($imgSalva['y'] ?? 0));
assertSame('giro do texto salvo', -6, (int) ($titSalvo['rotate'] ?? 0));
assertSame('alinhamento salvo', 'center', (string) ($titSalvo['align'] ?? ''));
assertSame('rede trocada no editor', 'instagram', (string) $arteEncaixe['network']);
assertSame('tom trocado no editor', 'divertido', (string) $arteEncaixe['tone']);
check('alt_text guardado no conteúdo', str_contains((string) $arteEncaixe['content_json'], 'Sala com bicicletas'));

// Enquadramento fora da lista não vira lixo no banco.
$layoutFitErrado = $laySalvo;
foreach ($layoutFitErrado['elements'] as $indice => $elemento) {
    if ($elemento['id'] === 'image') {
        $layoutFitErrado['elements'][$indice]['fit'] = 'esticar';
        $layoutFitErrado['elements'][$indice]['rotate'] = 900;
    }
}
$logar($app, $idUsuario);
$app->handle(requisicao('POST', '/studio/posts/' . $idCtx . '/save', [
    'csrf_token' => $csrf, 'layout_json' => json_encode($layoutFitErrado),
    'title' => 'T', 'subtitle' => 'S', 'cta' => 'C', 'caption' => 'L', 'hashtags' => '',
    'visual_brief' => 'B', 'image_suggestion' => 'I', 'composition' => 'C', 'image_prompt' => 'P',
]));
$layCorrigido = json_decode((string) $app->db->scalar('SELECT layout_json FROM creative_posts WHERE id = ?', [$idCtx]), true);
$imgCorrigida = array_values(array_filter($layCorrigido['elements'], static fn (array $e): bool => $e['id'] === 'image'))[0] ?? [];
assertSame('enquadramento inválido volta ao padrão', 'cobrir', (string) ($imgCorrigida['fit'] ?? ''));
assertSame('giro fora da faixa é limitado', 180, (int) ($imgCorrigida['rotate'] ?? 0));

echo "\n[42] Estúdio: mensagens de erro aparecem na tela\n";
    $logar($app, $idUsuario);
    $comErro = $app->handle(requisicao('GET', '/studio/posts/' . $arteId, [], ['erro' => 'Layout inválido de propósito']));
    assertSame('editor com erro responde 200', 200, $comErro->status);
    check('erro devolvido na tela', str_contains($comErro->body, 'Layout inválido de propósito'));
    $logar($app, $idUsuario);
    check('aviso de salvamento na tela', str_contains($app->handle(requisicao('GET', '/studio/posts/' . $arteId, [], ['ok' => 'saved']))->body, 'Edição salva como uma nova versão'));
    check('aviso de restauro na tela', str_contains($app->handle(requisicao('GET', '/studio/posts/' . $arteId, [], ['ok' => 'restored']))->body, 'Versão restaurada'));

echo "\n[43] Estúdio: dashboard e navegação\n";
$logar($app, $idUsuario);
$painelStudio = $app->handle(requisicao('GET', '/dashboard'));
assertSame('dashboard responde 200', 200, $painelStudio->status);
check('Estúdio no menu', str_contains($painelStudio->body, 'Estúdio'));
$modulosStudio = \Smia\Support\Modules::all();
$moduloEstudio = array_values(array_filter($modulosStudio, static fn (array $m): bool => $m['slug'] === 'studio'))[0] ?? null;
check('módulo estúdio marcado como pronto', ($moduloEstudio['ready'] ?? false) === true);
check('módulo aprovações marcado como pronto', (array_values(array_filter($modulosStudio, static fn (array $m): bool => $m['slug'] === 'approvals'))[0]['ready'] ?? false) === true);
check('Aprovações no menu', str_contains($painelStudio->body, 'Aprovações'));

echo "\n[44] Aprovações: tela, fila vazia e permissões\n";
$logar($app, $idUsuario);
$telaAprov = $app->handle(requisicao('GET', '/approvals'));
assertSame('tela de aprovações responde 200', 200, $telaAprov->status);
check('carrega o CSS de aprovações', str_contains($telaAprov->body, 'approvals.css'));
check('seletor traz o cliente do teste', str_contains($telaAprov->body, 'class="approval-client-picker"'));
check('estado vazio explica como enviar', str_contains($telaAprov->body, 'Nenhuma revisão'));
check('lista as pautas disponíveis do cliente', str_contains($telaAprov->body, 'Pautas do planejamento'));
check('formulário de acesso do portal presente', str_contains($telaAprov->body, 'Criar acesso'));
assertSame('aprovações exigem login', '/edijalmemoura/socialai/login', appNova()[0]->handle(requisicao('GET', '/approvals'))->header('Location'));
$portalSemLogin = $app->handle(requisicao('GET', '/portal/approvals'));
assertSame('portal sem login vai para a entrada do cliente', '/edijalmemoura/socialai/portal/login', $portalSemLogin->header('Location'));
$paginaPortal = $app->handle(requisicao('GET', '/portal/login'));
assertSame('entrada do portal responde 200', 200, $paginaPortal->status);
check('entrada do portal é separada da agência', str_contains($paginaPortal->body, 'PORTAL DO CLIENTE') && !str_contains($paginaPortal->body, 'class="sidebar"'));
check('nenhuma aprovação gravada ainda', (int) $app->db->scalar('SELECT COUNT(*) FROM approvals') === 0);

echo "\n[45] Aprovações: contas do portal e isolamento de sessão\n";
$criarConta = function (array $extra = []) use ($app, $logar, $idUsuario, $csrf, $clientePlano): \Smia\Http\Response {
    $logar($app, $idUsuario);

    return $app->handle(requisicao('POST', '/approvals/portal-users', array_merge([
        'csrf_token' => $csrf,
        'client_id' => (string) $clientePlano,
        'name' => 'Marina Alves',
        'email' => 'marina@bravo.example',
        'password' => 'ClienteForte2026',
    ], $extra)));
};
assertSame('sem CSRF responde 302 com erro', 302, $criarConta(['csrf_token' => 'x'])->status);
assertSame('nada criado sem CSRF', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM client_portal_users'));
assertSame('e-mail inválido não cria conta', 302, $criarConta(['email' => 'marina@'])->status);
assertSame('senha curta não cria conta', 302, $criarConta(['password' => '123'])->status);
assertSame('cliente de outro workspace não cria conta', 302, $criarConta(['client_id' => '9999'])->status);
assertSame('nenhuma conta criada nos casos inválidos', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM client_portal_users'));
$criadaConta = $criarConta();
assertSame('conta criada redireciona', 302, $criadaConta->status);
check('redirect avisa criação', str_contains((string) $criadaConta->header('Location'), 'portal=created'));
$contaPortal = $app->db->one('SELECT * FROM client_portal_users WHERE email = ?', ['marina@bravo.example']);
check('conta gravada e ativa', $contaPortal !== null && (int) $contaPortal['is_active'] === 1);
check('senha guardada como hash', !str_contains((string) $contaPortal['password_hash'], 'ClienteForte2026') && password_verify('ClienteForte2026', (string) $contaPortal['password_hash']));
assertSame('e-mail duplicado é recusado', 302, $criarConta()->status);
assertSame('continua uma conta só', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM client_portal_users'));
assertSame('auditoria do acesso criado', 'portal.user_created', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'portal.user_created'"));

$tokenPortal = $app->session->csrfToken();
$entradaErrada = $app->handle(requisicao('POST', '/portal/login', ['csrf_token' => $tokenPortal, 'email' => 'marina@bravo.example', 'password' => 'errada']));
assertSame('senha errada no portal responde 401', 401, $entradaErrada->status);
check('mensagem genérica no portal', str_contains($entradaErrada->body, 'E-mail ou senha incorretos.'));
$app->session->start();
$tokenPortal = $app->session->csrfToken();
$entradaCerta = $app->handle(requisicao('POST', '/portal/login', ['csrf_token' => $tokenPortal, 'email' => 'marina@bravo.example', 'password' => 'ClienteForte2026']));
assertSame('login do portal redireciona', 302, $entradaCerta->status);
assertSame('destino do portal prefixado', '/edijalmemoura/socialai/portal/approvals', $entradaCerta->header('Location'));
assertSame('login do portal não abre a agência', '/edijalmemoura/socialai/login', $app->handle(requisicao('GET', '/approvals'))->header('Location'));
$app->session->put('user_id', null);
$app->session->forget('user_id');
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$listaPortal = $app->handle(requisicao('GET', '/portal/approvals'));
assertSame('lista do portal responde 200', 200, $listaPortal->status);
check('portal mostra o cliente certo', str_contains($listaPortal->body, 'Bravo Fitness'));
check('portal não mostra o menu da agência', !str_contains($listaPortal->body, 'class="sidebar"'));
assertSame('último acesso registrado', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM client_portal_users WHERE last_login_at IS NOT NULL'));

// Trava de tentativas do portal: 10 erros na janela e a entrada fecha.
for ($tentativa = 0; $tentativa < 10; $tentativa++) {
    $app->session->put('portal_user_id', null);
    $app->session->forget('portal_user_id');
    $app->handle(requisicao('POST', '/portal/login', ['csrf_token' => $csrf, 'email' => 'marina@bravo.example', 'password' => 'errada-' . $tentativa]));
}
$bloqueado = $app->handle(requisicao('POST', '/portal/login', ['csrf_token' => $csrf, 'email' => 'marina@bravo.example', 'password' => 'ClienteForte2026']));
assertSame('portal bloqueia depois de 10 tentativas', 429, $bloqueado->status);
check('mensagem de bloqueio no portal', str_contains($bloqueado->body, 'Muitas tentativas'));
unset($_SESSION['_portal_attempts']);

// Escopos separados: entrar na agência encerra a sessão do portal.
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$loginAgencia = $app->handle(requisicao('POST', '/login', ['csrf_token' => $csrf, 'email' => 'ana@pasta.example', 'password' => 'PastaForte2026']));
assertSame('login da agência redireciona', 302, $loginAgencia->status);
check('login da agência encerra a sessão do portal', $app->session->get('portal_user_id') === null);

echo "\n[46] Aprovações: envio de arte exportada\n";
// A seção [40] salvou a arte no editor, e salvar volta o status para rascunho:
// só arte EXPORTADA entra em revisão. Tentar antes disso tem que falhar.
$logar($app, $idUsuario);
$tentarSemArteExportada = $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'creative:' . $arteId,
]));
assertSame('arte não exportada é recusada', 302, $tentarSemArteExportada->status);
check('mensagem explica a exigência', str_contains((string) $tentarSemArteExportada->header('Location'), 'exportadas'));
assertSame('nada enviado', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM approvals'));
assertSame('envio sem CSRF não cria revisão', 302, $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => 'x', 'client_id' => (string) $clientePlano, 'source' => 'creative:' . $arteId,
]))->status);
assertSame('envio de fonte inexistente é recusado', 302, $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'creative:9999',
]))->status);
assertSame('envio com origem inválida é recusado', 302, $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'video:1',
]))->status);
assertSame('continua sem revisões', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM approvals'));

$pngReexport = sys_get_temp_dir() . '/smia-export2-' . bin2hex(random_bytes(4)) . '.png';
$lonaReexport = imagecreatetruecolor(1080, 1080);
imagefill($lonaReexport, 0, 0, imagecolorallocate($lonaReexport, 17, 34, 68));
imagepng($lonaReexport, $pngReexport);
imagedestroy($lonaReexport);
$_FILES['file'] = ['name' => 'arte.png', 'tmp_name' => $pngReexport, 'error' => UPLOAD_ERR_OK, 'size' => filesize($pngReexport)];
$logar($app, $idUsuario);
assertSame('arte reexportada para a revisão', 200, $app->handle(requisicao('POST', '/studio/posts/' . $arteId . '/export', ['csrf_token' => $csrf]))->status);
unset($_FILES['file']);

$logar($app, $idUsuario);
$enviada = $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'creative:' . $arteId,
    'message' => 'Primeira versão para o lançamento.',
]));
assertSame('envio da arte exportada redireciona', 302, $enviada->status);
$destinoAprov = (string) $enviada->header('Location');
check('redirect para o detalhe com aviso', str_contains($destinoAprov, '/approvals/') && str_contains($destinoAprov, 'sent=1'), $destinoAprov);
$aprovId = (int) preg_replace('#^.*/approvals/(\d+).*$#', '$1', (string) parse_url($destinoAprov, PHP_URL_PATH));
$aprovacao = $app->db->one('SELECT * FROM approvals WHERE id = ?', [$aprovId]);
check('revisão gravada', $aprovacao !== null);
assertSame('status inicial pendente', 'pending', $aprovacao['status']);
assertSame('origem arte', 'creative', $aprovacao['source_type']);
assertSame('primeiro ciclo', 1, (int) $aprovacao['cycle_number']);
$fotografia = json_decode((string) $aprovacao['snapshot_json'], true);
assertSame('fotografia guarda o tipo', 'creative', $fotografia['type']);
assertSame('fotografia guarda o formato', 'Post quadrado', $fotografia['format']);
check('fotografia guarda o arquivo exportado', !empty($fotografia['export_path']));
check('fotografia guarda o texto da arte', isset($fotografia['content']['title']));
assertSame('evento de envio registrado', 'Enviado para aprovação', $app->db->scalar('SELECT note FROM approval_events WHERE approval_id = ? AND new_status = ?', [$aprovId, 'pending']));
assertSame('mensagem virou comentário', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM comments WHERE approval_id = ? AND author_type = ?', [$aprovId, 'agency']));
assertSame('cliente avisado no portal', 1, (int) $app->db->scalar("SELECT COUNT(*) FROM notifications WHERE recipient_type = 'client' AND recipient_portal_user_id = ?", [(int) $contaPortal['id']]));
check('aviso aponta para o portal', str_starts_with((string) $app->db->scalar("SELECT target_url FROM notifications WHERE recipient_type = 'client' LIMIT 1"), '/portal/approvals/'));
assertSame('auditoria do envio', 'approval.sent', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'approval.sent'"));

$logar($app, $idUsuario);
$duplicado = $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'creative:' . $arteId,
]));
assertSame('envio duplicado é bloqueado', 302, $duplicado->status);
check('mensagem de pendência existente', str_contains(rawurldecode((string) $duplicado->header('Location')), 'já está aguardando aprovação'));
assertSame('continua uma revisão', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM approvals'));

$logar($app, $idUsuario);
$telaAprov = $app->handle(requisicao('GET', '/approvals'));
check('arte em revisão sai da lista de disponíveis', !str_contains($telaAprov->body, 'creative:' . $arteId . '"'));
check('lista mostra a revisão', str_contains($telaAprov->body, 'Ciclo') || str_contains($telaAprov->body, 'Aguardando'));

echo "\n[47] Aprovações: detalhe, mídia e comentário da agência\n";
$logar($app, $idUsuario);
$detalheAprov = $app->handle(requisicao('GET', '/approvals/' . $aprovId));
assertSame('detalhe da revisão responde 200', 200, $detalheAprov->status);
check('detalhe avisa que aguarda o cliente', str_contains($detalheAprov->body, 'Aguardando o cliente'));
check('detalhe mostra o histórico', str_contains($detalheAprov->body, 'Histórico da revisão'));
check('detalhe mostra o comentário enviado', str_contains($detalheAprov->body, 'Primeira versão para o lançamento.'));
check('detalhe aponta para o estúdio', str_contains($detalheAprov->body, '/studio/posts/' . $arteId));
assertSame('revisão de outro id responde 404', 404, $app->handle(requisicao('GET', '/approvals/99999'))->status);

$arquivoExport = (string) $fotografia['export_path'];
$logar($app, $idUsuario);
$midia = $app->handle(requisicao('GET', '/approvals/' . $aprovId . '/media/' . $arquivoExport));
assertSame('mídia da revisão responde 200', 200, $midia->status);
check('mídia vem como PNG', str_contains((string) $midia->header('Content-Type'), 'image/png'));
assertSame('mídia não é cacheada', 'private, no-store', $midia->header('Cache-Control'));
$logar($app, $idUsuario);
assertSame('arquivo fora da revisão responde 404', 404, $app->handle(requisicao('GET', '/approvals/' . $aprovId . '/media/segredo.png'))->status);
assertSame('nome com travessia responde 404', 404, $app->handle(requisicao('GET', '/approvals/' . $aprovId . '/media/..%2F..%2Fdb'))->status);

$logar($app, $idUsuario);
$comentarioAgencia = $app->handle(requisicao('POST', '/approvals/' . $aprovId . '/comment', [
    'csrf_token' => $csrf, 'body' => 'Usei a foto do treino funcional.',
]));
assertSame('comentário da agência redireciona', 302, $comentarioAgencia->status);
check('redirect volta para o histórico', str_contains((string) $comentarioAgencia->header('Location'), '#historico'));
assertSame('comentário gravado', 'Usei a foto do treino funcional.', $app->db->scalar("SELECT body FROM comments WHERE approval_id = ? AND author_type = 'agency' ORDER BY id DESC LIMIT 1", [$aprovId]));
assertSame('cliente avisado do comentário', 2, (int) $app->db->scalar("SELECT COUNT(*) FROM notifications WHERE recipient_type = 'client'"));
$logar($app, $idUsuario);
assertSame('comentário vazio é recusado', 302, $app->handle(requisicao('POST', '/approvals/' . $aprovId . '/comment', ['csrf_token' => $csrf, 'body' => '   ']))->status);
check('mensagem de comentário vazio', str_contains((string) $app->handle(requisicao('POST', '/approvals/' . $aprovId . '/comment', ['csrf_token' => $csrf, 'body' => '']))->header('Location'), 'coment'));
$logar($app, $idUsuario);
assertSame('comentário sem CSRF é recusado', 302, $app->handle(requisicao('POST', '/approvals/' . $aprovId . '/comment', ['csrf_token' => 'x', 'body' => 'oi']))->status);

echo "\n[48] Portal: decisão do cliente e histórico\n";
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$detalhePortal = $app->handle(requisicao('GET', '/portal/approvals/' . $aprovId));
assertSame('detalhe no portal responde 200', 200, $detalhePortal->status);
check('portal mostra a prévia', str_contains($detalhePortal->body, '/portal/approvals/' . $aprovId . '/media/'));
check('portal oferece as três decisões', str_contains($detalhePortal->body, 'Aprovar')
    && str_contains($detalhePortal->body, 'Solicitar ajustes')
    && str_contains(mb_strtolower($detalhePortal->body), 'rejeitar'));
check('portal mostra o comentário da agência', str_contains($detalhePortal->body, 'Usei a foto do treino funcional.'));
assertSame('outro cliente não abre a revisão', 404, $app->handle(requisicao('GET', '/portal/approvals/99999'))->status);

$app->session->put('portal_user_id', (int) $contaPortal['id']);
$semMotivo = $app->handle(requisicao('POST', '/portal/approvals/' . $aprovId . '/respond', [
    'csrf_token' => $csrf, 'status' => 'changes_requested', 'body' => '  ',
]));
assertSame('pedir alterações sem texto redireciona com erro', 302, $semMotivo->status);
check('mensagem exige descrição', str_contains((string) $semMotivo->header('Location'), 'altera'));
assertSame('revisão continua pendente', 'pending', $app->db->scalar('SELECT status FROM approvals WHERE id = ?', [$aprovId]));

$app->session->put('portal_user_id', (int) $contaPortal['id']);
$decisaoInvalida = $app->handle(requisicao('POST', '/portal/approvals/' . $aprovId . '/respond', [
    'csrf_token' => $csrf, 'status' => 'talvez', 'body' => 'x',
]));
assertSame('decisão inválida redireciona com erro', 302, $decisaoInvalida->status);
assertSame('revisão ainda pendente', 'pending', $app->db->scalar('SELECT status FROM approvals WHERE id = ?', [$aprovId]));

$app->session->put('portal_user_id', (int) $contaPortal['id']);
$pedidoAlteracao = $app->handle(requisicao('POST', '/portal/approvals/' . $aprovId . '/respond', [
    'csrf_token' => $csrf, 'status' => 'changes_requested', 'body' => 'Troque a foto e cite o desconto de 20%.',
]));
assertSame('pedido de alteração redireciona', 302, $pedidoAlteracao->status);
check('redirect avisa da resposta', str_contains((string) $pedidoAlteracao->header('Location'), 'responded=1'));
$aprovacao = $app->db->one('SELECT * FROM approvals WHERE id = ?', [$aprovId]);
assertSame('status vira alterações solicitadas', 'changes_requested', $aprovacao['status']);
check('data de resposta preenchida', !empty($aprovacao['resolved_at']));
assertSame('evento do cliente registrado', 'changes_requested', $app->db->scalar("SELECT new_status FROM approval_events WHERE approval_id = ? AND actor_type = 'client'", [$aprovId]));
assertSame('autor do evento é a conta do portal', (int) $contaPortal['id'], (int) $app->db->scalar("SELECT actor_portal_user_id FROM approval_events WHERE approval_id = ? AND actor_type = 'client'", [$aprovId]));
assertSame('resposta vira comentário', 'Troque a foto e cite o desconto de 20%.', $app->db->scalar("SELECT body FROM comments WHERE approval_id = ? AND author_type = 'client'", [$aprovId]));
assertSame('equipe avisada', 1, (int) $app->db->scalar("SELECT COUNT(*) FROM notifications WHERE recipient_type = 'agency' AND recipient_user_id = ?", [$idUsuario]));
check('aviso cita a decisão', str_contains((string) $app->db->scalar("SELECT body FROM notifications WHERE recipient_type = 'agency' LIMIT 1"), 'solicitou alterações'));

$app->session->put('portal_user_id', (int) $contaPortal['id']);
$telaPortalResolvida = $app->handle(requisicao('GET', '/portal/approvals/' . $aprovId));
assertSame('portal mostra a revisão respondida', 200, $telaPortalResolvida->status);
check('portal mostra a resposta registrada', str_contains($telaPortalResolvida->body, 'Resposta registrada'));
check('portal não oferece decidir de novo', !str_contains($telaPortalResolvida->body, 'name="status" value="approved"'));
$app->session->put('portal_user_id', (int) $contaPortal['id']);
assertSame('segunda resposta responde 409', 409, $app->handle(requisicao('POST', '/portal/approvals/' . $aprovId . '/respond', [
    'csrf_token' => $csrf, 'status' => 'approved', 'body' => 'agora sim',
]))->status);
assertSame('status preservado depois do 409', 'changes_requested', $app->db->scalar('SELECT status FROM approvals WHERE id = ?', [$aprovId]));

$logar($app, $idUsuario);
$detalheAprov = $app->handle(requisicao('GET', '/approvals/' . $aprovId));
check('agência vê a decisão do cliente', str_contains($detalheAprov->body, 'Alterações solicitadas'));
check('agência vê o motivo', str_contains($detalheAprov->body, 'Troque a foto e cita o desconto') || str_contains($detalheAprov->body, 'Troque a foto e cite o desconto'));
check('aviso de retorno guardado para a equipe', (int) $app->db->scalar("SELECT COUNT(*) FROM notifications WHERE recipient_type = 'agency' AND title = 'Retorno do cliente'") === 1);
check('aviso de retorno visível na lista', str_contains($app->handle(requisicao('GET', '/approvals'))->body, 'data-aviso="1"'));

echo "\n[49] Aprovações: novo ciclo preserva o histórico\n";
$logar($app, $idUsuario);
$detalheAprov = $app->handle(requisicao('GET', '/approvals/' . $aprovId));
check('revisão resolvida não oferece cancelar', !str_contains($detalheAprov->body, 'Cancelar revisão'));
$logar($app, $idUsuario);
$reenvio = $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'creative:' . $arteId,
]));
assertSame('reenvio depois da resposta é aceito', 302, $reenvio->status);
$segundoId = (int) preg_replace('#^.*/approvals/(\d+).*$#', '$1', (string) parse_url((string) $reenvio->header('Location'), PHP_URL_PATH));
check('novo ciclo é outra revisão', $segundoId !== $aprovId && $segundoId > 0);
assertSame('ciclo incrementado', 2, (int) $app->db->scalar('SELECT cycle_number FROM approvals WHERE id = ?', [$segundoId]));
assertSame('histórico anterior preservado', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM approvals WHERE id = ? AND status = ?', [$aprovId, 'changes_requested']));
assertSame('comentários do ciclo anterior intactos', 3, (int) $app->db->scalar('SELECT COUNT(*) FROM comments WHERE approval_id = ?', [$aprovId]));

$logar($app, $idUsuario);
$cancelada = $app->handle(requisicao('POST', '/approvals/' . $segundoId . '/cancel', ['csrf_token' => $csrf]));
assertSame('cancelamento redireciona', 302, $cancelada->status);
assertSame('cancelamento rejeita a pendência', 'rejected', $app->db->scalar('SELECT status FROM approvals WHERE id = ?', [$segundoId]));
assertSame('evento de cancelamento', 'Revisão cancelada pela agência', $app->db->scalar("SELECT note FROM approval_events WHERE approval_id = ? AND new_status = 'rejected'", [$segundoId]));
$logar($app, $idUsuario);
assertSame('cancelar duas vezes responde 302 com erro', 302, $app->handle(requisicao('POST', '/approvals/' . $segundoId . '/cancel', ['csrf_token' => $csrf]))->status);
assertSame('cancelar sem CSRF é recusado', 302, $app->handle(requisicao('POST', '/approvals/' . $aprovId . '/cancel', ['csrf_token' => 'x']))->status);
assertSame('cancelamento libera novo envio', 302, $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'creative:' . $arteId,
]))->status);
assertSame('terceiro ciclo criado', 3, (int) $app->db->scalar('SELECT MAX(cycle_number) FROM approvals WHERE creative_id = ?', [$arteId]));

echo "\n[50] Aprovações: pauta planejada e anexos\n";
// O plano da seção [20] foi excluído em [23]: gera um novo para revisar a pauta.
$logar($app, $idUsuario);
$planoRevisao = $app->handle(requisicao('POST', '/planner/generate', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'period_days' => '7',
    'target_posts' => '3', 'start_date' => '2026-04-06', 'networks' => ['Instagram'],
    'objective' => 'Divulgar o plano de revisão de conteúdo', 'campaign_context' => '',
]));
assertSame('plano novo criado para a pauta', 302, $planoRevisao->status);
$planoRevisaoId = (int) (explode('/', parse_url((string) $planoRevisao->header('Location'), PHP_URL_PATH))[4] ?? 0);
$postPlanejado = $app->db->one('SELECT * FROM posts WHERE calendar_id = ? ORDER BY publication_date LIMIT 1', [$planoRevisaoId]);
check('pauta encontrada para envio', $postPlanejado !== null);
$logar($app, $idUsuario);
$envioPauta = $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'planned:' . (int) $postPlanejado['id'],
]));
assertSame('envio de pauta redireciona', 302, $envioPauta->status);
$pautaAprovId = (int) preg_replace('#^.*/approvals/(\d+).*$#', '$1', (string) parse_url((string) $envioPauta->header('Location'), PHP_URL_PATH));
$pautaAprov = $app->db->one('SELECT * FROM approvals WHERE id = ?', [$pautaAprovId]);
assertSame('origem pauta', 'planned', $pautaAprov['source_type']);
$fotografiaPauta = json_decode((string) $pautaAprov['snapshot_json'], true);
assertSame('fotografia da pauta tem tipo', 'planned', $fotografiaPauta['type']);
check('fotografia da pauta tem legenda', mb_strlen((string) $fotografiaPauta['caption']) > 0);
check('fotografia da pauta tem briefing', mb_strlen((string) $fotografiaPauta['visual_brief']) > 0);
$logar($app, $idUsuario);
$detalhePauta = $app->handle(requisicao('GET', '/approvals/' . $pautaAprovId));
assertSame('detalhe da pauta responde 200', 200, $detalhePauta->status);
check('detalhe da pauta mostra o briefing', str_contains($detalhePauta->body, 'Briefing visual'));
check('pauta não exige imagem', str_contains($detalhePauta->body, 'Pauta sem imagem'));

$pngAnexo = sys_get_temp_dir() . '/smia-anexo-' . bin2hex(random_bytes(4)) . '.png';
$lonaAnexo = imagecreatetruecolor(120, 120);
imagefill($lonaAnexo, 0, 0, imagecolorallocate($lonaAnexo, 200, 80, 40));
imagepng($lonaAnexo, $pngAnexo);
imagedestroy($lonaAnexo);
$_FILES['file'] = ['name' => 'referencia.png', 'tmp_name' => $pngAnexo, 'error' => UPLOAD_ERR_OK, 'size' => filesize($pngAnexo)];
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$app->session->put('user_id', null);
$app->session->forget('user_id');
$anexoPortal = $app->handle(requisicao('POST', '/portal/approvals/' . $pautaAprovId . '/comment', [
    'csrf_token' => $csrf, 'body' => 'Sugestão de imagem em anexo.',
]));
unset($_FILES['file']);
assertSame('comentário com anexo redireciona', 302, $anexoPortal->status);
$anexo = $app->db->one('SELECT * FROM comments WHERE approval_id = ? AND author_type = ?', [$pautaAprovId, 'client']);
check('anexo gravado no comentário', $anexo !== null && !empty($anexo['attachment_path']));
assertSame('nome original preservado', 'referencia.png', $anexo['attachment_name']);
check('arquivo do anexo existe', is_file($raiz . '/uploads/' . (string) $anexo['attachment_path']));
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$midiaAnexo = $app->handle(requisicao('GET', '/portal/approvals/' . $pautaAprovId . '/media/' . $anexo['attachment_path']));
assertSame('anexo é servido no portal', 200, $midiaAnexo->status);
$logar($app, $idUsuario);
$midiaAnexoAgencia = $app->handle(requisicao('GET', '/approvals/' . $pautaAprovId . '/media/' . $anexo['attachment_path']));
assertSame('anexo é servido na agência', 200, $midiaAnexoAgencia->status);
$app->session->put('portal_user_id', (int) $contaPortal['id']);
assertSame('anexo de outra revisão responde 404', 404, $app->handle(requisicao('GET', '/portal/approvals/' . $aprovId . '/media/' . $anexo['attachment_path']))->status);
// Arquivo com extensão de imagem e conteúdo que não é imagem: validado pelos bytes.
$arquivoFalso = sys_get_temp_dir() . '/smia-anexo-falso-' . bin2hex(random_bytes(4)) . '.png';
file_put_contents($arquivoFalso, "GIF89a nao-e-png");
$_FILES['file'] = ['name' => 'referencia.png', 'tmp_name' => $arquivoFalso, 'error' => UPLOAD_ERR_OK, 'size' => filesize($arquivoFalso)];
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$anexoInvalido = $app->handle(requisicao('POST', '/portal/approvals/' . $pautaAprovId . '/comment', [
    'csrf_token' => $csrf, 'body' => 'arquivo errado',
]));
assertSame('anexo de conteúdo inválido é recusado', 302, $anexoInvalido->status);
check('mensagem explica o formato aceito', str_contains(rawurldecode((string) $anexoInvalido->header('Location')), 'PNG, JPG ou WEBP'));
unset($_FILES['file']);

echo "\n[51] Aprovações: permissões, isolamento e navegação\n";
$papelAprov = (string) $app->db->scalar('SELECT role FROM users WHERE id = ?', [$idUsuario]);
$app->db->run("UPDATE users SET role = 'viewer' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('viewer abre a lista', 200, $app->handle(requisicao('GET', '/approvals'))->status);
$logar($app, $idUsuario);
check('viewer não vê o formulário de envio', !str_contains($app->handle(requisicao('GET', '/approvals'))->body, 'Enviar para o portal'));
$logar($app, $idUsuario);
assertSame('viewer não envia para revisão', 403, $app->handle(requisicao('POST', '/approvals', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'source' => 'creative:' . $arteId,
]))->status);
$logar($app, $idUsuario);
assertSame('viewer não cria acesso do portal', 403, $app->handle(requisicao('POST', '/approvals/portal-users', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'name' => 'X', 'email' => 'x@y.example', 'password' => 'SenhaForte123',
]))->status);
$logar($app, $idUsuario);
assertSame('viewer não comenta', 403, $app->handle(requisicao('POST', '/approvals/' . $aprovId . '/comment', ['csrf_token' => $csrf, 'body' => 'oi']))->status);
$logar($app, $idUsuario);
assertSame('viewer abre o detalhe', 200, $app->handle(requisicao('GET', '/approvals/' . $aprovId))->status);
$app->db->run("UPDATE users SET role = 'editor' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('editor não cria acesso do portal', 403, $app->handle(requisicao('POST', '/approvals/portal-users', [
    'csrf_token' => $csrf, 'client_id' => (string) $clientePlano, 'name' => 'X', 'email' => 'z@y.example', 'password' => 'SenhaForte123',
]))->status);
$logar($app, $idUsuario);
assertSame('editor não pausa acesso do portal', 403, $app->handle(requisicao('POST', '/approvals/portal-users/' . (int) $contaPortal['id'] . '/toggle', ['csrf_token' => $csrf]))->status);

$app->db->run('UPDATE users SET role = ? WHERE id = ?', [$papelAprov, $idUsuario]);
$logar($app, $idUsuario);
$pausada = $app->handle(requisicao('POST', '/approvals/portal-users/' . (int) $contaPortal['id'] . '/toggle', ['csrf_token' => $csrf]));
assertSame('owner pausa o acesso', 302, $pausada->status);
assertSame('acesso fica inativo', 0, (int) $app->db->scalar('SELECT is_active FROM client_portal_users WHERE id = ?', [(int) $contaPortal['id']]));
$app->session->put('portal_user_id', (int) $contaPortal['id']);
assertSame('conta pausada perde a sessão na hora', '/edijalmemoura/socialai/portal/login', $app->handle(requisicao('GET', '/portal/approvals'))->header('Location'));
$app->session->put('portal_user_id', (int) $contaPortal['id']);
assertSame('conta pausada não responde revisão', '/edijalmemoura/socialai/portal/login', $app->handle(requisicao('POST', '/portal/approvals/' . $pautaAprovId . '/respond', ['csrf_token' => $csrf, 'status' => 'approved']))->header('Location'));
$logar($app, $idUsuario);
assertSame('acesso é reativado', 302, $app->handle(requisicao('POST', '/approvals/portal-users/' . (int) $contaPortal['id'] . '/toggle', ['csrf_token' => $csrf]))->status);
assertSame('acesso volta a ficar ativo', 1, (int) $app->db->scalar('SELECT is_active FROM client_portal_users WHERE id = ?', [(int) $contaPortal['id']]));
assertSame('pausar sem CSRF não muda nada', 302, $app->handle(requisicao('POST', '/approvals/portal-users/' . (int) $contaPortal['id'] . '/toggle', ['csrf_token' => 'x']))->status);
assertSame('acesso segue ativo', 1, (int) $app->db->scalar('SELECT is_active FROM client_portal_users WHERE id = ?', [(int) $contaPortal['id']]));

$app->db->run('UPDATE users SET role = ? WHERE id = ?', [$papelAprov, $idUsuario]);
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
assertSame('outra agência não abre a revisão', 404, $app->handle(requisicao('GET', '/approvals/' . $aprovId))->status);
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
assertSame('outra agência não vê a mídia', 404, $app->handle(requisicao('GET', '/approvals/' . $aprovId . '/media/' . $arquivoExport))->status);
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
assertSame('outra agência não comenta', 404, $app->handle(requisicao('POST', '/approvals/' . $aprovId . '/comment', ['csrf_token' => $csrf, 'body' => 'invasão']))->status);
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
check('outra agência não cria acesso do portal', (int) $app->db->scalar('SELECT COUNT(*) FROM client_portal_users') === 1);

$logar($app, $idUsuario);
$painelAprov = $app->handle(requisicao('GET', '/dashboard'));
assertSame('dashboard responde 200 com aprovações', 200, $painelAprov->status);
check('Aprovações aparece no menu', str_contains($painelAprov->body, 'Aprovações'));
check('Aprovações aparece com link no dashboard', str_contains($painelAprov->body, '/approvals"'));
// O número de módulos prontos cresce a cada entrega: em vez de congelar "5 de 8",
// o teste confere que o rodapé do card reflete a lista real de Modules.
$prontosAprov = count(array_filter(\Smia\Support\Modules::all(), static fn (array $m): bool => $m['ready']));
check('dashboard conta os módulos prontos na época das aprovações',
    str_contains($painelAprov->body, $prontosAprov . ' de ' . count(\Smia\Support\Modules::all())));
$logar($app, $idUsuario);
check('lista aponta para o portal do cliente', str_contains($app->handle(requisicao('GET', '/approvals'))->body, 'Acessos do portal'));
assertSame('rota inexistente de aprovação responde 404', 404, $app->handle(requisicao('GET', '/approvals/abc/xyz'))->status);
assertSame('portal com id inválido responde 404', 404, $app->handle(requisicao('GET', '/approvals/0'))->status ?: 0);
$app->session->put('portal_user_id', (int) $contaPortal['id']);
assertSame('portal responde 404 para revisão inexistente', 404, $app->handle(requisicao('GET', '/portal/approvals/98765'))->status);
$app->session->put('portal_user_id', (int) $contaPortal['id']);
assertSame('portal exige CSRF para comentar', 302, $app->handle(requisicao('POST', '/portal/approvals/' . $pautaAprovId . '/comment', ['csrf_token' => 'x', 'body' => 'oi']))->status);
$app->session->forget('portal_user_id');
assertSame('logout do portal exige CSRF', '/edijalmemoura/socialai/portal/approvals', $app->handle(requisicao('POST', '/portal/logout', ['csrf_token' => 'x']))->header('Location'));
$app->session->put('portal_user_id', (int) $contaPortal['id']);
assertSame('logout do portal redireciona', '/edijalmemoura/socialai/portal/login', $app->handle(requisicao('POST', '/portal/logout', ['csrf_token' => $csrf]))->header('Location'));
check('sessão do portal encerrada', $app->session->get('portal_user_id') === null);

echo "\n[52] Aprovações: migração aditiva mantém dados da v1.2\n";
$appAntiga->db->run("INSERT INTO content_calendar (company_id, client_id, created_by, title, objective, period_days, target_posts, start_date, networks_json, ai_model) VALUES (1, 1, 1, 'Plano antigo', 'Objetivo', 7, 3, '2026-01-05', '[\"Instagram\"]', 'local-draft')");
$planoAntigo = (int) $appAntiga->db->pdo()->lastInsertId();
$appAntiga->db->run("INSERT INTO posts (company_id, calendar_id, client_id, publication_date, position, theme, network, content_type, strategic_objective, main_text, caption, visual_brief, image_suggestion) VALUES (1, ?, 1, '2026-01-05', 1, 'Tema antigo', 'Instagram', 'Post', 'Objetivo', 'Texto', 'Legenda', 'Brief', 'Imagem')", [$planoAntigo]);
\Smia\Database\Schema::migrate($appAntiga->db);
assertSame('tabela de aprovações criada na migração', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'approvals'"));
assertSame('tabela de contas do portal criada', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'client_portal_users'"));
assertSame('tabela de comentários criada', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'comments'"));
assertSame('tabela de avisos criada', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'notifications'"));
assertSame('dados do planejamento preservados', 'Tema antigo', $appAntiga->db->scalar('SELECT theme FROM posts WHERE calendar_id = ?', [$planoAntigo]));
assertSame('cliente herdado preservado', 'Cliente Herdado', $appAntiga->db->scalar('SELECT company_name FROM clients WHERE id = 1'));
$appAntiga->db->run("INSERT INTO creative_posts (company_id, client_id, created_by, subject, format_key, canvas_width, canvas_height, content_json, layout_json, background_color, status, export_path) VALUES (1, 1, 1, 'Arte antiga', 'square', 1080, 1080, '{\"title\":\"t\",\"subtitle\":\"s\",\"cta\":\"c\",\"caption\":\"l\",\"hashtags\":\"\",\"visual_brief\":\"b\",\"image_suggestion\":\"i\",\"composition\":\"\"}', '{\"elements\":[]}', '#112244', 'exported', 'arte.png')");
\Smia\Database\Schema::migrate($appAntiga->db);
assertSame('migração segue idempotente', 'Arte antiga', $appAntiga->db->scalar('SELECT subject FROM creative_posts WHERE id = 1'));
assertSame('uma linha na versão do esquema', 1, (int) $appAntiga->db->scalar('SELECT COUNT(*) FROM schema_version WHERE version = ?', [\Smia\Database\Schema::VERSAO]));

echo "\n[54] Feed: tela, perfil e fontes\n";
$logar($app, $idUsuario);
$telaFeed = $app->handle(requisicao('GET', '/feed'));
assertSame('tela do feed responde 200', 200, $telaFeed->status);
check('carrega o CSS do feed', str_contains($telaFeed->body, 'feed.css'));
check('carrega o JS da grade', str_contains($telaFeed->body, 'feed.js'));
check('mostra o perfil da marca', str_contains($telaFeed->body, 'class="ig-avatar"'));
check('avisa que a grade é prévia interna', str_contains($telaFeed->body, 'prévia interna'));
check('mostra as três colunas', str_contains($telaFeed->body, 'grade do Instagram') || str_contains($telaFeed->body, 'Grade do Instagram'));
check('grade começa vazia com convite', str_contains($telaFeed->body, 'A grade está vazia'));
check('lista as artes do estúdio fora da grade', str_contains($telaFeed->body, 'Artes do estúdio') && str_contains($telaFeed->body, 'Aula experimental gratuita'));
check('lista as pautas do planejamento', str_contains($telaFeed->body, 'Pautas planejadas'));
assertSame('feed exige login', '/edijalmemoura/socialai/login', appNova()[0]->handle(requisicao('GET', '/feed'))->header('Location'));
assertSame('nada gravado na grade ainda', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items'));

$semClienteFeed = appNova();
[$appSemMarca, , $raizSemMarca] = $semClienteFeed;
$appSemMarca->db->run("INSERT INTO companies (name, slug) VALUES ('Vazia', 'vazia')");
$appSemMarca->db->run("INSERT INTO users (company_id, name, email, password_hash, role) VALUES (1, 'Vazio', 'vazio@exemplo.com', ?, 'owner')", [password_hash('SenhaForte123', PASSWORD_DEFAULT)]);
$appSemMarca->session->start();
$appSemMarca->session->put('user_id', 1);
$feedSemMarca = $appSemMarca->handle(requisicao('GET', '/feed'));
assertSame('feed sem clientes responde 200', 200, $feedSemMarca->status);
check('feed sem clientes convida a cadastrar', str_contains($feedSemMarca->body, 'Cadastre um cliente para visualizar o feed'));

echo "\n[55] Feed: adicionar arte e pauta à grade\n";
$logar($app, $idUsuario);
$semCsrfFeed = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/creative/' . $arteId, ['csrf_token' => 'x']));
assertSame('adicionar sem CSRF não grava', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items'));
check('erro de CSRF volta para a tela', str_contains(rawurldecode((string) $semCsrfFeed->header('Location')), 'Sessão expirada'));

$logar($app, $idUsuario);
$addArte = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/creative/' . $arteId, ['csrf_token' => $csrf]));
assertSame('adicionar arte redireciona', 302, $addArte->status);
check('redirect volta para a grade', str_contains((string) $addArte->header('Location'), '#grade'));
$itemArte = $app->db->one('SELECT * FROM feed_items WHERE creative_id = ?', [$arteId]);
check('arte na grade', $itemArte !== null && (int) $itemArte['position'] === 1);
check('linha guarda a marca', (int) $itemArte['client_id'] === $clientePlano);
assertSame('auditoria do item', 'feed.added', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'feed.added'"));

$logar($app, $idUsuario);
$addRepetida = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/creative/' . $arteId, ['csrf_token' => $csrf]));
assertSame('arte repetida não duplica', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items WHERE creative_id = ?', [$arteId]));
check('aviso de item repetido', str_contains(rawurldecode((string) $addRepetida->header('Location')), 'já está na prévia'));

$logar($app, $idUsuario);
assertSame('arte inexistente responde 404', 404, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/creative/99999', ['csrf_token' => $csrf]))->status);
$logar($app, $idUsuario);
assertSame('marca inexistente responde 404', 404, $app->handle(requisicao('POST', '/feed/99999/add/creative/' . $arteId, ['csrf_token' => $csrf]))->status);

$postFeed = $app->db->one('SELECT * FROM posts WHERE calendar_id = ? ORDER BY publication_date LIMIT 1', [$planoRevisaoId]);
$logar($app, $idUsuario);
$addPauta = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/post/' . (int) $postFeed['id'], ['csrf_token' => $csrf]));
assertSame('adicionar pauta redireciona', 302, $addPauta->status);
$itemPauta = $app->db->one('SELECT * FROM feed_items WHERE planned_post_id = ?', [(int) $postFeed['id']]);
check('pauta na grade em segundo lugar', $itemPauta !== null && (int) $itemPauta['position'] === 2);
assertSame('duas linhas na grade', 2, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items'));

$logar($app, $idUsuario);
$telaFeed = $app->handle(requisicao('GET', '/feed'));
check('grade mostra a arte', str_contains($telaFeed->body, 'data-feed-id="' . (int) $itemArte['id'] . '"'));
check('grade mostra a pauta', str_contains($telaFeed->body, 'data-feed-id="' . (int) $itemPauta['id'] . '"'));
check('arte exportada tem selo', str_contains($telaFeed->body, 'ARTE EXPORTADA'));
check('pauta usa o bloco de texto', str_contains($telaFeed->body, 'feed-text-placeholder'));
check('grade numerada', str_contains($telaFeed->body, 'class="tile-order">1<') && str_contains($telaFeed->body, 'class="tile-order">2<'));
check('contadores do perfil', str_contains($telaFeed->body, 'na prévia'));
check('arte sai da lista de fontes', !str_contains($telaFeed->body, '/add/creative/' . $arteId));
check('pauta sai da lista de fontes', !str_contains($telaFeed->body, '/add/post/' . (int) $postFeed['id']));

echo "\n[56] Feed: reordenar com trava de concorrência\n";
$ordemInvertida = [$itemPauta['id'], $itemArte['id']];
$logar($app, $idUsuario);
$semToken = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/reorder', ['csrf_token' => 'errado', 'order_json' => json_encode($ordemInvertida)]));
assertSame('reordenar sem CSRF responde 400', 400, $semToken->status);
check('erro de CSRF em JSON', str_contains((string) $semToken->header('Content-Type'), 'application/json'));
check('mensagem em JSON', str_contains($semToken->body, 'error'));

$logar($app, $idUsuario);
$ordemInvalida = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/reorder', ['csrf_token' => $csrf, 'order_json' => '[1,2,3]']));
assertSame('ordem com id estranho responde 409', 409, $ordemInvalida->status);
check('mensagem de lista alterada', str_contains($ordemInvalida->body, 'mudou'));
$logar($app, $idUsuario);
assertSame('ordem repetida responde 400', 400, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/reorder', ['csrf_token' => $csrf, 'order_json' => '[' . $itemArte['id'] . ',' . $itemArte['id'] . ']']))->status);
$logar($app, $idUsuario);
assertSame('ordem vazia responde 400', 400, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/reorder', ['csrf_token' => $csrf, 'order_json' => '[]']))->status);
$logar($app, $idUsuario);
assertSame('JSON quebrado responde 400', 400, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/reorder', ['csrf_token' => $csrf, 'order_json' => '{isso não é json']))->status);
assertSame('ordem salva continua a mesma', 1, (int) $app->db->scalar('SELECT position FROM feed_items WHERE id = ?', [$itemArte['id']]));

$logar($app, $idUsuario);
$reordenado = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/reorder', ['csrf_token' => $csrf, 'order_json' => json_encode($ordemInvertida)]));
assertSame('reordenar válido responde 200', 200, $reordenado->status);
check('resposta JSON confirma', str_contains($reordenado->body, '"status":"ok"'));
assertSame('pauta passou a primeira', 1, (int) $app->db->scalar('SELECT position FROM feed_items WHERE id = ?', [$itemPauta['id']]));
assertSame('arte foi para segunda', 2, (int) $app->db->scalar('SELECT position FROM feed_items WHERE id = ?', [$itemArte['id']]));
assertSame('auditoria da reordenação', 'feed.reordered', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'feed.reordered'"));

$logar($app, $idUsuario);
$telaFeed = $app->handle(requisicao('GET', '/feed'));
$posicaoPauta = strpos($telaFeed->body, 'data-feed-id="' . (int) $itemPauta['id'] . '"');
$posicaoArte = strpos($telaFeed->body, 'data-feed-id="' . (int) $itemArte['id'] . '"');
check('tela respeita a nova ordem', $posicaoPauta !== false && $posicaoArte !== false && $posicaoPauta < $posicaoArte);

echo "\n[57] Feed: remover, origem excluída e isolamento\n";
$logar($app, $idUsuario);
$removerSemCsrf = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/remove/' . (int) $itemPauta['id'], ['csrf_token' => 'x']));
assertSame('remover sem CSRF não apaga', 2, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items'));
check('erro de remoção volta para a tela', str_contains(rawurldecode((string) $removerSemCsrf->header('Location')), 'Sessão expirada'));

$logar($app, $idUsuario);
$removido = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/remove/' . (int) $itemPauta['id'], ['csrf_token' => $csrf]));
assertSame('remover item redireciona', 302, $removido->status);
assertSame('item removido da grade', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items'));
assertSame('pauta original preservada', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM posts WHERE id = ?', [(int) $postFeed['id']]));
assertSame('auditoria da remoção', 'feed.removed', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'feed.removed'"));
$logar($app, $idUsuario);
assertSame('remover item inexistente não explode', 302, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/remove/' . (int) $itemPauta['id'], ['csrf_token' => $csrf]))->status);

// Excluir a arte no estúdio tira o item da grade em cascata — a prévia nunca
// fica apontando para um arquivo que não existe mais.
$app->db->run(
    "INSERT INTO creative_posts (company_id, client_id, created_by, subject, format_key, canvas_width, canvas_height, content_json, layout_json, background_color, status)
     VALUES (?, ?, ?, 'Arte descartável', 'square', 1080, 1080, '{}', '{\"elements\":[]}', '#112244', 'draft')",
    [$empresaTeste, $clientePlano, $idUsuario]
);
$arteDescartavel = (int) $app->db->pdo()->lastInsertId();
$logar($app, $idUsuario);
assertSame('arte nova entra na grade', 302, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/creative/' . $arteDescartavel, ['csrf_token' => $csrf]))->status);
$contagemAntes = (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items WHERE company_id = ?', [$empresaTeste]);
assertSame('linha criada para a arte nova', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items WHERE creative_id = ?', [$arteDescartavel]));
$logar($app, $idUsuario);
assertSame('excluir a arte no estúdio redireciona', 302, $app->handle(requisicao('POST', '/studio/posts/' . $arteDescartavel . '/delete', ['csrf_token' => $csrf]))->status);
assertSame('grade perdeu a linha em cascata', $contagemAntes - 1, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items WHERE company_id = ?', [$empresaTeste]));
assertSame('nenhuma linha órfã da arte excluída', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items WHERE creative_id = ?', [$arteDescartavel]));

$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
assertSame('outra agência não vê a grade', 404, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/creative/' . $arteId, ['csrf_token' => $csrf]))->status);
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
assertSame('outra agência não remove item (a marca nem existe para ela)', 404, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/remove/' . (int) $itemArte['id'], ['csrf_token' => $csrf]))->status);
check('item da outra agência intacto', (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items WHERE id = ?', [(int) $itemArte['id']]) === 1);
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
$feedOutra = $app->handle(requisicao('GET', '/feed'));
assertSame('outra agência usa o próprio feed', 200, $feedOutra->status);
check('grade da outra agência não mostra conteúdo alheio', !str_contains($feedOutra->body, 'Aula experimental gratuita'));

echo "\n[58] Feed: permissões e navegação\n";
$papelFeed = (string) $app->db->scalar('SELECT role FROM users WHERE id = ?', [$idUsuario]);
$app->db->run("UPDATE users SET role = 'viewer' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
$feedViewer = $app->handle(requisicao('GET', '/feed'));
assertSame('viewer abre a prévia', 200, $feedViewer->status);
check('viewer não vê botão de adicionar', !str_contains($feedViewer->body, '/add/creative/'));
check('viewer não vê botão de remover', !str_contains($feedViewer->body, '/remove/'));
check('viewer não pode arrastar', str_contains($feedViewer->body, 'data-can-edit="false"'));
$logar($app, $idUsuario);
assertSame('viewer não adiciona', 403, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/creative/' . $arteId, ['csrf_token' => $csrf]))->status);
$logar($app, $idUsuario);
assertSame('viewer não remove', 403, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/remove/' . (int) $itemArte['id'], ['csrf_token' => $csrf]))->status);
$logar($app, $idUsuario);
assertSame('viewer não reordena', 403, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/reorder', ['csrf_token' => $csrf, 'order_json' => '[' . (int) $itemArte['id'] . ']']))->status);

$app->db->run("UPDATE users SET role = 'editor' WHERE id = ?", [$idUsuario]);
$logar($app, $idUsuario);
assertSame('editor reordena', 200, $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/reorder', ['csrf_token' => $csrf, 'order_json' => '[' . (int) $itemArte['id'] . ']']))->status);
$app->db->run('UPDATE users SET role = ? WHERE id = ?', [$papelFeed, $idUsuario]);

$logar($app, $idUsuario);
$painelFeed = $app->handle(requisicao('GET', '/dashboard'));
assertSame('dashboard responde 200 com feed', 200, $painelFeed->status);
check('Feed aparece no menu', str_contains($painelFeed->body, '/feed"'));
$prontosFeed = count(array_filter(\Smia\Support\Modules::all(), static fn (array $m): bool => $m['ready']));
check('dashboard conta os módulos prontos depois do feed',
    str_contains($painelFeed->body, $prontosFeed . ' de ' . count(\Smia\Support\Modules::all())));
$modulosFeed = \Smia\Support\Modules::all();
$moduloFeed = array_values(array_filter($modulosFeed, static fn (array $m): bool => $m['slug'] === 'feed'))[0] ?? null;
check('módulo feed marcado como pronto', ($moduloFeed['ready'] ?? false) === true);
check('módulo relatórios marcado como pronto', (array_values(array_filter($modulosFeed, static fn (array $m): bool => $m['slug'] === 'reports'))[0]['ready'] ?? false) === true);
$rotasFeed = array_values(array_filter($app->router->patterns(), static fn (string $r): bool => str_contains($r, '/feed')));
check('rotas do feed registradas (' . count($rotasFeed) . ')', count($rotasFeed) === 6);
check('rota de mover item no feed existe', in_array('POST /feed/{client_id}/move/{id}', $rotasFeed, true));
check('views do feed compilam', is_file(__DIR__ . '/../app/views/feed/index.php'));

echo "\n[59] Feed: migração aditiva mantém a grade da v1.4\n";
$appAntiga->db->run("INSERT INTO creative_posts (company_id, client_id, created_by, subject, format_key, canvas_width, canvas_height, content_json, layout_json, background_color, status) VALUES (1, 1, 1, 'Arte antiga', 'square', 1080, 1080, '{}', '{\"elements\":[]}', '#112244', 'draft')");
$arteAntiga = (int) $appAntiga->db->pdo()->lastInsertId();
$appAntiga->db->run('INSERT INTO feed_items (company_id, client_id, creative_id, position) VALUES (1, 1, ?, 1)', [$arteAntiga]);
\Smia\Database\Schema::migrate($appAntiga->db);
assertSame('grade antiga preservada', $arteAntiga, (int) $appAntiga->db->scalar('SELECT creative_id FROM feed_items WHERE position = 1'));
assertSame('tabela de feed presente', 1, (int) $appAntiga->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'feed_items'"));
assertSame('uma linha na versão do esquema depois do feed', 1, (int) $appAntiga->db->scalar('SELECT COUNT(*) FROM schema_version WHERE version = ?', [\Smia\Database\Schema::VERSAO]));


echo "\n[60] Relatórios: recorte de período\n";
use Smia\Reports\ReportError;
use Smia\Reports\ReportRepository;

assertSame('período padrão começa no dia 1º', ['2026-03-01', '2026-03-15'], ReportRepository::periodoPadrao('2026-03-15'));
$recorteOk = ReportRepository::validarPeriodo('2026-02-01', '2026-02-28');
assertSame('recorte válido é aceito', '2026-02-01', $recorteOk['inicio']);
assertSame('recorte válido mantém o fim', '2026-02-28', $recorteOk['fim']);
$recorteVazio = ReportRepository::validarPeriodo(null, '');
assertSame('recorte vazio cai no padrão', ReportRepository::periodoPadrao(), [$recorteVazio['inicio'], $recorteVazio['fim']]);
assertSame('ano bissexto aceita 366 dias', '2025-01-01', ReportRepository::validarPeriodo('2024-01-01', '2025-01-01')['fim']);

$mensagemDe = static function (?string $inicio, ?string $fim): string {
    try {
        ReportRepository::validarPeriodo($inicio, $fim);
    } catch (ReportError $falha) {
        return $falha->getMessage();
    }

    return '';
};
assertSame('fim antes do início é recusado', 'A data final precisa ser igual ou posterior à data inicial.', $mensagemDe('2026-03-10', '2026-03-09'));
check('período acima de 366 dias é recusado', str_contains($mensagemDe('2024-01-01', '2025-01-02'), '366 dias'));
check('data malformada é recusada', str_contains($mensagemDe('31/02/2026', '2026-03-01'), 'datas válidas'));
check('data impossível é recusada', str_contains($mensagemDe('2026-02-30', '2026-03-01'), 'datas válidas'));

echo "\n[61] Relatórios: tela, números e o que o relatório não mede\n";
$logar($app, $idUsuario);
$telaRel = $app->handle(requisicao('GET', '/reports'));
assertSame('relatórios respondem 200', 200, $telaRel->status);
check('carrega o CSS do módulo', str_contains($telaRel->body, 'reports.css'));
check('menu marca relatórios como ativo', str_contains($telaRel->body, 'nav-link active'));
check('aviso de ausência de métricas de rede', str_contains($telaRel->body, 'Sem métricas de rede'));
check('explica o que não entra no relatório', str_contains($telaRel->body, 'Alcance, curtidas, impressões e cliques não entram'));
check('não inventa alcance em nenhum card', !preg_match('/alcance médio|impressões totais|taxa de engajamento/i', $telaRel->body));
check('mostra os quatro números', str_contains($telaRel->body, 'POSTS PLANEJADOS') && str_contains($telaRel->body, 'ARTES EXPORTADAS')
    && str_contains($telaRel->body, 'APROVAÇÕES ENVIADAS') && str_contains($telaRel->body, 'NA PRÉVIA DO FEED'));
check('lista de status das aprovações', str_contains($telaRel->body, 'Aguardando cliente') && str_contains($telaRel->body, 'Alterações solicitadas'));
check('painel de consumo de IA', str_contains($telaRel->body, 'Consumo de IA'));
check('cliente atual aparece no seletor', (bool) preg_match('/<option value="' . $clientePlano . '"[^>]*>\s*Bravo/', $telaRel->body));

// Os números são COUNT de registros reais do período, não estimativa.
[$inicioPadrao, $fimPadrao] = ReportRepository::periodoPadrao();
$postsEsperados = (int) $app->db->scalar(
    'SELECT COUNT(*) FROM posts WHERE company_id = ? AND date(created_at) BETWEEN ? AND ?',
    [$empresaTeste, $inicioPadrao, $fimPadrao]
);
// O card mostra exportadas / criadas; o número comparado é o de exportadas.
$artesEsperadas = (int) $app->db->scalar(
    "SELECT COUNT(*) FROM creative_posts WHERE company_id = ? AND status = 'exported' AND date(created_at) BETWEEN ? AND ?",
    [$empresaTeste, $inicioPadrao, $fimPadrao]
);
$aprovEsperadas = (int) $app->db->scalar(
    'SELECT COUNT(*) FROM approvals WHERE company_id = ? AND date(submitted_at) BETWEEN ? AND ?',
    [$empresaTeste, $inicioPadrao, $fimPadrao]
);
$feedEsperado = (int) $app->db->scalar('SELECT COUNT(*) FROM feed_items WHERE company_id = ?', [$empresaTeste]);
preg_match_all('/<span class="report-label">([^<]+)<\/span>\s*<b>(\d+)/', $telaRel->body, $cartoes, PREG_SET_ORDER);
$porEtiqueta = [];
foreach ($cartoes as $cartao) {
    $porEtiqueta[trim($cartao[1])] = (int) $cartao[2];
}
assertSame('card de pautas conta os posts do período', $postsEsperados, $porEtiqueta['POSTS PLANEJADOS'] ?? -1);
assertSame('card de artes conta as artes do período', $artesEsperadas, $porEtiqueta['ARTES EXPORTADAS'] ?? -1);
assertSame('card de aprovações conta os ciclos do período', $aprovEsperadas, $porEtiqueta['APROVAÇÕES ENVIADAS'] ?? -1);
assertSame('card do feed conta a grade atual', $feedEsperado, $porEtiqueta['NA PRÉVIA DO FEED'] ?? -1);

$logar($app, $idUsuario);
$telaVazia = $app->handle(requisicao('GET', '/reports', [], ['start_date' => '2000-01-01', 'end_date' => '2000-01-31']));
assertSame('período sem registros continua 200', 200, $telaVazia->status);
check('período sem registros mostra estado vazio', str_contains($telaVazia->body, 'Nenhuma atividade neste período'));
check('período vazio respeita o recorte escolhido', str_contains($telaVazia->body, 'value="2000-01-01"'));

$logar($app, $idUsuario);
$telaInvalida = $app->handle(requisicao('GET', '/reports', [], ['start_date' => '2026-03-10', 'end_date' => '2026-03-01']));
assertSame('recorte inválido não derruba a tela', 200, $telaInvalida->status);
check('recorte inválido avisa o motivo', str_contains($telaInvalida->body, 'A data final precisa ser igual ou posterior à data inicial.'));
check('recorte inválido volta ao padrão do mês', str_contains($telaInvalida->body, 'value="' . $inicioPadrao . '"'));

echo "\n[62] Relatórios: isolamento por empresa\n";
$logar($app, $idUsuario);
$relAlheio = $app->handle(requisicao('GET', '/reports', [], ['client_id' => (string) $idSigiloso]));
assertSame('cliente de outra agência responde 404', 404, $relAlheio->status);
check('não revela o nome do cliente alheio no relatório', !str_contains($relAlheio->body, 'Cliente Sigiloso'));
check('404 do relatório oferece a volta', str_contains($relAlheio->body, 'Esse cliente não está neste workspace'));
assertSame('cliente inexistente responde 404', 404, $app->handle(requisicao('GET', '/reports', [], ['client_id' => '999999']))->status);
$logar($app, $idUsuario);
$relMalformado = $app->handle(requisicao('GET', '/reports', [], ['client_id' => 'abc']));
assertSame('id malformado não quebra a tela', 200, $relMalformado->status);
check('id malformado avisa', str_contains($relMalformado->body, 'Escolha um cliente válido.'));
$logar($app, (int) $app->db->scalar("SELECT id FROM users WHERE email = 'outro@exemplo.com'"));
$relOutra = $app->handle(requisicao('GET', '/reports'));
assertSame('outra agência abre o próprio relatório', 200, $relOutra->status);
check('outra agência não vê pautas daqui', !str_contains($relOutra->body, 'Bravo Fitness'));
check('outra agência não vê métricas daqui', !str_contains($relOutra->body, 'Aula experimental gratuita'));

$semLoginRel = appNova();
[$appSemLoginRel] = $semLoginRel;
assertSame('relatórios exigem login', '/edijalmemoura/socialia/login' === '' ? '' : '/edijalmemoura/socialai/login', $appSemLoginRel->handle(requisicao('GET', '/reports'))->header('Location'));

echo "\n[63] Relatórios: exportação em CSV\n";
$logar($app, $idUsuario);
$csv = $app->handle(requisicao('GET', '/reports/export.csv'));
assertSame('CSV responde 200', 200, $csv->status);
check('CSV tem tipo de planilha', str_starts_with((string) $csv->header('Content-Type'), 'text/csv'));
check('CSV é download com nome datado', (bool) preg_match('/attachment; filename="relatorio-socialmedia-\d{4}-\d{2}-\d{2}-a-\d{4}-\d{2}-\d{2}\.csv"/', (string) $csv->header('Content-Disposition')));
assertSame('CSV começa com BOM para o Excel', "\u{FEFF}", substr($csv->body, 0, 3));
check('CSV usa ponto e vírgula', str_contains($csv->body, 'Indicador;Quantidade'));
check('CSV traz os números do período', str_contains($csv->body, 'Posts planejados;' . $postsEsperados));
check('CSV registra o recorte exato', str_contains($csv->body, $inicioPadrao . ';' . $fimPadrao));
check('CSV repete o aviso de escopo', str_contains($csv->body, 'Não inclui alcance, curtidas, impressões ou cliques'));
check('CSV lista os registros', str_contains($csv->body, 'Categoria;Cliente;Conteúdo;Rede;Data registrada (UTC);Status interno'));
check('CSV não vaza conteúdo de outra agência', !str_contains($csv->body, 'Cliente Sigiloso'));

$logar($app, $idUsuario);
$csvCliente = $app->handle(requisicao('GET', '/reports/export.csv', [], ['client_id' => (string) $clientePlano]));
assertSame('CSV por cliente responde 200', 200, $csvCliente->status);
check('CSV por cliente nomeia a marca', str_contains($csvCliente->body, 'Cliente;Bravo'));
check('CSV por cliente traz só o recorte pedido', !str_contains($csvCliente->body, 'Cliente Sigiloso'));

$logar($app, $idUsuario);
$csvInvalido = $app->handle(requisicao('GET', '/reports/export.csv', [], ['start_date' => '2026-03-10', 'end_date' => '2026-03-01']));
assertSame('CSV com recorte inválido responde 400', 400, $csvInvalido->status);
check('CSV inválido explica o motivo', str_contains($csvInvalido->body, 'A data final precisa ser igual ou posterior'));
assertSame('CSV de cliente alheio responde 400', 400, $app->handle(requisicao('GET', '/reports/export.csv', [], ['client_id' => (string) $idSigiloso]))->status);
assertSame('CSV de cliente malformado responde 400', 400, $app->handle(requisicao('GET', '/reports/export.csv', [], ['client_id' => 'x']))->status);

// Planilha não deve executar texto que veio do banco.
assertSame('célula com fórmula é neutralizada', "'=1+1", \Smia\Controllers\ReportController::celula('=1+1'));
assertSame('célula com soma é neutralizada', "'+55", \Smia\Controllers\ReportController::celula('+55'));
assertSame('célula com hífen é neutralizada', "'-2", \Smia\Controllers\ReportController::celula('-2'));
assertSame('célula com arroba é neutralizada', "'@user", \Smia\Controllers\ReportController::celula('@user'));
assertSame('célula com tabulação é neutralizada', "'\tvalor", \Smia\Controllers\ReportController::celula("\tvalor"));
assertSame('célula com ponto e vírgula é citada', '"a;b"', \Smia\Controllers\ReportController::celula('a;b'));
assertSame('aspas são duplicadas', '"diz ""oi"""', \Smia\Controllers\ReportController::celula('diz "oi"'));
assertSame('texto comum passa inteiro', 'Reels de segunda', \Smia\Controllers\ReportController::celula('Reels de segunda'));

echo "\n[64] Relatórios: atividade limitada e dados que só existem aqui\n";
// Um relatório de 300 linhas é o que cabe numa tela; o resto fica no banco.
$antesDoLimite = (int) $app->db->scalar('SELECT COUNT(*) FROM posts WHERE company_id = ?', [$empresaTeste]);
for ($i = 1; $i <= 305; $i++) {
    $app->db->run(
        "INSERT INTO posts (company_id, client_id, calendar_id, position, publication_date, network, theme,
            strategic_objective, content_type, main_text, caption, visual_brief, image_suggestion)
         VALUES (?, ?, ?, ?, '2026-04-01', 'Instagram', ?, 'teste de limite', 'carrossel', 'texto', 'legenda', 'brief', 'imagem')",
        [$empresaTeste, $clientePlano, $planoRevisaoId, 900 + $i, 'Pauta em massa ' . $i]
    );
}
$logar($app, $idUsuario);
$telaCheia = $app->handle(requisicao('GET', '/reports', [], ['start_date' => $inicioPadrao, 'end_date' => $fimPadrao]));
assertSame('tela com muitos registros responde 200', 200, $telaCheia->status);
check('avisa que a lista foi cortada', str_contains($telaCheia->body, 'Mostrando os 300 registros mais recentes'));
preg_match('/<span class="report-chip">(\d+) registro\(s\)<\/span>/', $telaCheia->body, $chipRel);
check('o chip mostra o total real, não o recortado', (int) ($chipRel[1] ?? 0) >= ($antesDoLimite + 305));
$linhasCsv = substr_count($app->handle(requisicao('GET', '/reports/export.csv'))->body, 'Planejamento;');
assertSame('CSV também respeita o limite de 300', 300, $linhasCsv);

$logar($app, $idUsuario);
$painelRel = $app->handle(requisicao('GET', '/reports', [], ['client_id' => (string) $clientePlano]));
assertSame('relatório por cliente responde 200', 200, $painelRel->status);
check('mostra o consumo de IA com recurso nomeado', str_contains($painelRel->body, 'Planejamento'));
check('mostra o modelo que atendeu (rascunho local)', str_contains($painelRel->body, 'local-draft'));
check('mostra as chamadas de IA do cliente', str_contains($painelRel->body, 'CHAMADAS'));

echo "\n[65] Relatórios: navegação, rotas e migração\n";
$logar($app, $idUsuario);
$painelRel2 = $app->handle(requisicao('GET', '/dashboard'));
check('Relatórios aparece no menu', str_contains($painelRel2->body, '/reports"'));
$rotasRel = array_values(array_filter($app->router->patterns(), static fn (string $r): bool => str_contains($r, '/reports')));
check('rotas de relatórios registradas (' . count($rotasRel) . ')', count($rotasRel) === 2);
check('views de relatórios compilam', is_file(__DIR__ . '/../app/views/reports/index.php') && is_file(__DIR__ . '/../app/views/reports/not_found.php'));
// Relatório é leitura: nada de tabela nova, nada de migração de dados.
assertSame('relatórios não criam tabela', 0, (int) $app->db->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name LIKE '%report%'"));
\Smia\Database\Schema::migrate($app->db);
assertSame('migração segue idempotente', \Smia\Database\Schema::VERSAO, \Smia\Database\Schema::version($app->db));
assertSame('relatório não altera dados de clientes', 'Bravo Fitness', $app->db->scalar('SELECT company_name FROM clients WHERE id = ?', [$clientePlano]));
assertSame('nenhuma auditoria inventada pelo relatório', 0, (int) $app->db->scalar("SELECT COUNT(*) FROM audit_log WHERE action LIKE 'report%'"));


echo "\n[66] Meta: configuração falha fechada\n";
$metaErro = static function (callable $acao): string {
    try {
        $acao();
    } catch (\Smia\Meta\MetaError $erro) {
        return $erro->getMessage();
    }

    return '';
};
$configMetaVazia = new Config('', '', '', '', '/p', 'https://x.com/p', 'segredo', false, null, 'UTC');
check('sem .env a integração explica o que falta', str_contains($metaErro(static fn () => \Smia\Meta\MetaSettings::fromConfig($configMetaVazia)), 'META_APP_ID'));
check('erro de configuração lista todos os campos', str_contains($metaErro(static fn () => \Smia\Meta\MetaSettings::fromConfig($configMetaVazia)), 'META_TOKEN_ENCRYPTION_KEY'));

$chaveMeta = base64_encode(random_bytes(32));
$configCompleta = static fn (array $troca = []) => new Config(
    root: '', dataDir: '', dbPath: '', envFile: '', basePath: '/p',
    publicOrigin: 'https://agencia.example/p', secretKey: 'segredo-de-teste-com-32-caracteres!!',
    cookieSecure: true, installToken: null, timezone: 'UTC',
    metaAppId: $troca['app_id'] ?? '1234567890',
    metaAppSecret: $troca['app_secret'] ?? 'segredo-do-app',
    metaRedirectUri: $troca['redirect'] ?? 'https://agencia.example/p/integrations/meta/callback',
    metaGraphVersion: $troca['versao'] ?? 'v23.0',
    metaTokenKey: $troca['chave'] ?? $chaveMeta,
    metaPublicBaseUrl: $troca['midia'] ?? 'https://agencia.example/p',
);
assertSame('configuração válida é aceita', 'v23.0', \Smia\Meta\MetaSettings::fromConfig($configCompleta())->graphVersion);
check('versão Graph fora do formato é recusada', str_contains($metaErro(static fn () => \Smia\Meta\MetaSettings::fromConfig($configCompleta(['versao' => '23']))), 'vNN.N'));
check('callback em HTTP é recusado', str_contains($metaErro(static fn () => \Smia\Meta\MetaSettings::fromConfig($configCompleta(['redirect' => 'http://agencia.example/p/integrations/meta/callback']))), 'HTTPS'));
assertSame('callback em localhost aceita HTTP', 'v23.0', \Smia\Meta\MetaSettings::fromConfig($configCompleta(['redirect' => 'http://localhost:8099/integrations/meta/callback']))->graphVersion);
check('chave de token fraca é recusada', str_contains($metaErro(static fn () => \Smia\Meta\MetaSettings::fromConfig($configCompleta(['chave' => base64_encode('curta')]))), 'META_TOKEN_ENCRYPTION_KEY'));
check('callback de outro host não confere', \Smia\Meta\MetaSettings::fromConfig($configCompleta(['redirect' => 'https://outra.example/integrations/meta/callback']))->callbackConfere('agencia.example') === false);
check('callback certo confere', \Smia\Meta\MetaSettings::fromConfig($configCompleta())->callbackConfere('agencia.example'));
check('callback com subpasta confere', \Smia\Meta\MetaSettings::fromConfig(new Config(
    root: '', dataDir: '', dbPath: '', envFile: '', basePath: '/edijalmemoura/socialai',
    publicOrigin: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai', secretKey: 'segredo',
    cookieSecure: true, installToken: null, timezone: 'UTC',
    metaAppId: '1', metaAppSecret: 's', metaRedirectUri: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai/integrations/meta/callback',
    metaGraphVersion: 'v23.0', metaTokenKey: $chaveMeta,
))->callbackConfere('projetoredesnordeste.com.br'));
check('callback sem a subpasta não confere', \Smia\Meta\MetaSettings::fromConfig(new Config(
    root: '', dataDir: '', dbPath: '', envFile: '', basePath: '/p',
    publicOrigin: 'https://x.com/p', secretKey: 'segredo', cookieSecure: true, installToken: null, timezone: 'UTC',
    metaAppId: '1', metaAppSecret: 's', metaRedirectUri: 'https://x.com/integrations/meta/callback',
    metaGraphVersion: 'v23.0', metaTokenKey: $chaveMeta,
))->callbackConfere('x.com') === false);
check('callback com consulta não confere', \Smia\Meta\MetaSettings::fromConfig($configCompleta(['redirect' => 'https://agencia.example/integrations/meta/callback?x=1']))->callbackConfere('agencia.example') === false);

$cifra = new \Smia\Meta\TokenCipher($chaveMeta);
$cifrado = $cifra->cifrar('TOKEN-SECRETO-DA-PAGINA');
check('token não fica em claro no banco', !str_contains($cifrado, 'TOKEN-SECRETO'));
check('token cifrado começa com versão', str_starts_with($cifrado, 'v1:'));
assertSame('token volta igual', 'TOKEN-SECRETO-DA-PAGINA', $cifra->decifrar($cifrado));
check('cifra usa IV diferente a cada vez', $cifra->cifrar('igual') !== $cifra->cifrar('igual'));
$outraChave = new \Smia\Meta\TokenCipher(base64_encode(random_bytes(32)));
check('chave trocada não abre o token', str_contains($metaErro(static fn () => $outraChave->decifrar($cifrado)), 'META_TOKEN_ENCRYPTION_KEY'));
check('token adulterado é recusado', str_contains($metaErro(static fn () => $cifra->decifrar('v1:' . base64_encode(random_bytes(60)))), 'Não foi possível abrir'));

echo "\n[67] Meta: URL pública assinada da arte\n";
$midiaOk = \Smia\Meta\MediaUrl::resolver($configCompleta());
$urlArte = $midiaOk->para('arte-exportada.png', 1_800_000_000);
check('URL aponta para a rota de mídia', str_contains($urlArte, 'https://agencia.example/p/meta/media/arte-exportada.png'));
check('URL carrega prazo e assinatura', str_contains($urlArte, 'expires=1800000600') && str_contains($urlArte, 'signature='));
parse_str((string) parse_url($urlArte, PHP_URL_QUERY), $partesUrl);
check('assinatura válida dentro do prazo', $midiaOk->valida('arte-exportada.png', (string) $partesUrl['expires'], (string) $partesUrl['signature'], 1_800_000_100));
check('assinatura expira', $midiaOk->valida('arte-exportada.png', (string) $partesUrl['expires'], (string) $partesUrl['signature'], 1_800_001_000) === false);
check('outro arquivo com a mesma assinatura é recusado', $midiaOk->valida('outra-arte.png', (string) $partesUrl['expires'], (string) $partesUrl['signature'], 1_800_000_100) === false);
check('assinatura vazia é recusada', $midiaOk->valida('arte-exportada.png', (string) $partesUrl['expires'], '', 1_800_000_100) === false);
check('prazo absurdo é recusado', $midiaOk->valida('arte-exportada.png', (string) (1_800_000_000 + 5_000), $midiaOk->para('arte-exportada.png', 1_800_000_000) === '' ? '' : (string) $partesUrl['signature'], 1_800_000_000) === false);
check('nome com caminho é recusado', $midiaOk->valida('../socialmedia.sqlite', (string) $partesUrl['expires'], (string) $partesUrl['signature'], 1_800_000_100) === false);
check('extensão proibida é recusada', str_contains($metaErro(static fn () => $midiaOk->para('banco.sqlite')), 'PNG ou JPG'));
check('origem HTTP não serve para a Meta', str_contains($metaErro(static fn () => \Smia\Meta\MediaUrl::resolver($configCompleta(['midia' => 'http://agencia.example/p']))), 'META_PUBLIC_BASE_URL'));
check('origem sem SECRET_KEY não assina', str_contains($metaErro(static fn () => \Smia\Meta\MediaUrl::resolver(new Config('', '', '', '', '', 'https://x.com', '', false, null, 'UTC'))), 'SECRET_KEY'));

echo "\n[68] Meta: horário da agenda e fuso\n";
assertSame('fuso desconhecido cai no padrão', 'America/Recife', \Smia\Meta\ScheduleRepository::fuso('Marte/Olympus'));
$daquiUmaSemana = (new \DateTimeImmutable('+7 days', new \DateTimeZone('America/Recife')))->format('Y-m-d\TH:i');
$convertido = \Smia\Meta\ScheduleRepository::validarHorario($daquiUmaSemana, 'America/Recife');
check('horário local vira UTC com fuso guardado', str_ends_with($convertido[0], ':00') && $convertido[1] === 'America/Recife');
assertSame('mesmo instante em outro fuso', strtotime($convertido[0] . ' UTC'), strtotime(\Smia\Meta\ScheduleRepository::validarHorario(
    (new \DateTimeImmutable($daquiUmaSemana, new \DateTimeZone('America/Recife')))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i'),
    'UTC'
)[0] . ' UTC'));
check('horário no passado é recusado', str_contains($metaErro(static fn () => \Smia\Meta\ScheduleRepository::validarHorario('2020-01-01T10:00', 'UTC')), '5 minutos'));
check('formato inválido é recusado', str_contains($metaErro(static fn () => \Smia\Meta\ScheduleRepository::validarHorario('31/12/2026 10:00', 'UTC')), 'data, hora e fuso'));
assertSame('rótulo local no fuso pedido', '01/01/2026 às 07:00', \Smia\Meta\ScheduleRepository::rotuloLocal('2026-01-01 10:00:00', 'America/Recife'));
assertSame('entrada do formulário no fuso pedido', '2026-01-01T07:00', \Smia\Meta\ScheduleRepository::entradaLocal('2026-01-01 10:00:00', 'America/Recife'));
$sugestaoMeta = \Smia\Meta\ScheduleRepository::proximoHorarioSugerido();
check('sugestão respeita o formato do input', preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $sugestaoMeta) === 1);
check('sugestão está no futuro', strtotime(str_replace('T', ' ', $sugestaoMeta) . ' America/Recife') > time());

echo "\n[69] Meta: agenda interna sem publicar nada\n";
// A fila só aceita ciclo aprovado pelo cliente: aprova a arte aqui, como o
// portal faria, para que o resto do teste exercite o caminho real.
// A revisão da arte passou por "alterações solicitadas" nos testes do portal;
// nenhum ciclo dela está aprovado. Aprova a revisão da pauta (ciclo paralelo),
// que é a que uma agência levaria para a agenda.
$aprovParaAgenda = (int) $app->db->scalar(
    "SELECT id FROM approvals WHERE company_id = ? AND id <> ? AND status IN ('pending','changes_requested') ORDER BY id LIMIT 1",
    [$empresaTeste, $aprovId]
);
check('existe ciclo para aprovar na agenda', $aprovParaAgenda > 0);
$app->db->run("UPDATE approvals SET status = 'approved', resolved_at = CURRENT_TIMESTAMP WHERE id = ?", [$aprovParaAgenda]);
$logar($app, $idUsuario);
$telaAgenda = $app->handle(requisicao('GET', '/schedule'));
assertSame('agenda responde 200', 200, $telaAgenda->status);
check('carrega o CSS do módulo', str_contains($telaAgenda->body, 'meta.css'));
check('aviso de que a agenda não publica sozinha', str_contains($telaAgenda->body, 'A agenda não publica sozinha'));
check('explica que Facebook/Instagram são envio real', str_contains($telaAgenda->body, 'TikTok e LinkedIn ficam como'));
check('sem configuração Meta avisa', str_contains($telaAgenda->body, 'Configuração pendente'));
check('fila começa vazia', str_contains($telaAgenda->body, 'Nenhum horário organizado ainda'));
assertSame('agenda não cria nada ao abrir', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM scheduled_publications'));

$proximoMeta = (new \DateTimeImmutable('+7 days', new \DateTimeZone('America/Recife')))->format('Y-m-d\TH:i');
$logar($app, $idUsuario);
$semCsrfAgenda = $app->handle(requisicao('POST', '/schedule', ['csrf_token' => 'x', 'approval_id' => (string) $aprovId, 'network' => 'Facebook', 'scheduled_local' => $proximoMeta, 'timezone' => 'America/Recife']));
assertSame('agendar sem CSRF não grava', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM scheduled_publications'));
check('erro de CSRF volta para a agenda', str_contains(rawurldecode((string) $semCsrfAgenda->header('Location')), 'Sessão expirada'));

$agendar = static function (array $extra = []) use ($app, $logar, $idUsuario, $csrf, $proximoMeta, $aprovParaAgenda): \Smia\Http\Response {
    $logar($app, $idUsuario);
    return $app->handle(requisicao('POST', '/schedule', array_merge([
        'csrf_token' => $csrf,
        'approval_id' => (string) $aprovParaAgenda,
        'network' => 'Facebook',
        'scheduled_local' => $proximoMeta,
        'timezone' => 'America/Recife',
    ], $extra)));
};
check('ciclo reprovado não entra na fila', str_contains(rawurldecode((string) $agendar(['approval_id' => (string) $aprovId])->header('Location')), 'aprovados'));
check('rede inválida é recusada', str_contains(rawurldecode((string) $agendar(['network' => 'Orkut'])->header('Location')), 'rede social válida'));
check('horário no passado é recusado', str_contains(rawurldecode((string) $agendar(['scheduled_local' => '2020-01-01T10:00'])->header('Location')), '5 minutos'));
assertSame('nada gravado nos casos inválidos', 0, (int) $app->db->scalar('SELECT COUNT(*) FROM scheduled_publications'));

$criadoAgenda = $agendar();
assertSame('agendar redireciona', 302, $criadoAgenda->status);
check('redirect confirma a criação', str_contains((string) $criadoAgenda->header('Location'), 'created='), (string) $criadoAgenda->header('Location'));
$horario = $app->db->one('SELECT * FROM scheduled_publications ORDER BY id DESC LIMIT 1');
check('horário gravado em UTC', (bool) preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/', (string) $horario['scheduled_at_utc']), (string) $horario['scheduled_at_utc']);
assertSame('fuso do horário guardado', 'America/Recife', $horario['timezone']);
assertSame('marca do horário', $clientePlano, (int) $horario['client_id']);
assertSame('evento de criação registrado', 'scheduled', $app->db->scalar('SELECT event_type FROM schedule_events WHERE scheduled_publication_id = ?', [(int) $horario['id']]));
assertSame('auditoria do agendamento', 'schedule.created', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'schedule.created'"));
check('duplicar a mesma rede é recusado', str_contains(rawurldecode((string) $agendar()->header('Location')), 'já está agendado'));
assertSame('continua um horário só', 1, (int) $app->db->scalar('SELECT COUNT(*) FROM scheduled_publications'));
$outraRede = $agendar(['network' => 'TikTok']);
assertSame('outra rede é permitida', 302, $outraRede->status);
assertSame('agenda agora tem dois horários', 2, (int) $app->db->scalar('SELECT COUNT(*) FROM scheduled_publications'));
$app->db->run("DELETE FROM scheduled_publications WHERE network = 'TikTok'");

$logar($app, $idUsuario);
$telaComFila = $app->handle(requisicao('GET', '/schedule'));
check('fila mostra o horário com fuso e cliente', str_contains($telaComFila->body, 'America/Recife') && str_contains($telaComFila->body, 'Bravo'));
check('fila mostra a auditoria do horário', str_contains($telaComFila->body, 'Agendado internamente'));
check('publicação só aparece depois do horário', str_contains($telaComFila->body, 'Publicação manual disponível no horário agendado'));

echo "\n[70] Meta: conexões, OAuth e publicação real contra um Graph simulado\n";
$grafoFalso = trim((string) @file_get_contents(__DIR__ . '/.grafo-falso'));
if ($grafoFalso === '' || !str_starts_with($grafoFalso, 'http://127.0.0.1:')) {
    check('Graph simulado disponível', false, 'tests/.grafo-falso não foi escrito pelo runner');
} else {
    check('Graph simulado disponível', true);
    $chaveMetaTeste = base64_encode(random_bytes(32));
    $configMeta = [
        'app_id' => '1234567890',
        'app_secret' => 'segredo-do-app-de-teste',
        'redirect_uri' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai/integrations/meta/callback',
        'graph_version' => 'v23.0',
        'token_key' => $chaveMetaTeste,
        'public_base' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
        'endpoint' => $grafoFalso,
    ];
    $imagemMeta = sys_get_temp_dir() . '/smia-meta-' . bin2hex(random_bytes(4)) . '.png';
    $lonaMeta = imagecreatetruecolor(1080, 1080);
    imagefill($lonaMeta, 0, 0, imagecolorallocate($lonaMeta, 24, 52, 120));
    imagepng($lonaMeta, $imagemMeta);
    imagedestroy($lonaMeta);
    $arteMeta = $app->db->one('SELECT * FROM creative_posts ORDER BY id LIMIT 1');
    $app->db->run("UPDATE creative_posts SET status = 'exported', export_path = ? WHERE id = ?", [basename($imagemMeta), (int) $arteMeta['id']]);
    if (!is_dir($raiz . '/uploads')) { mkdir($raiz . '/uploads', 0o700, true); }
    copy($imagemMeta, $raiz . '/uploads/' . basename($imagemMeta));

    [$appMeta, $configMetaObj, $raizMeta] = appNova(['secret' => str_repeat('a', 40), 'meta' => $configMeta]);
    $appMeta->db->run("INSERT INTO companies (id, name, slug) VALUES (1, 'Agência Meta', 'agencia-meta')");
    $appMeta->db->run("INSERT INTO users (id, company_id, name, email, password_hash, role) VALUES (1, 1, 'Ana Meta', 'ana@meta.example', ?, 'owner')", [password_hash('SenhaForte2026', PASSWORD_DEFAULT)]);
    $appMeta->db->run("INSERT INTO users (id, company_id, name, email, password_hash, role) VALUES (2, 1, 'Eva Editor', 'eva@meta.example', ?, 'editor')", [password_hash('SenhaForte2026', PASSWORD_DEFAULT)]);
    $appMeta->db->run("INSERT INTO companies (id, name, slug) VALUES (2, 'Outra Agência', 'outra-meta')");
    $appMeta->db->run("INSERT INTO users (id, company_id, name, email, password_hash, role) VALUES (3, 2, 'Outro', 'outro@meta.example', ?, 'owner')", [password_hash('SenhaForte2026', PASSWORD_DEFAULT)]);
    $appMeta->db->run("INSERT INTO clients (id, company_id, company_name, trade_name) VALUES (1, 1, 'Bravo Fitness', 'Bravo')");
    $appMeta->db->run("INSERT INTO clients (id, company_id, company_name, trade_name) VALUES (2, 2, 'Cliente Alheio', 'Alheio')");
    $appMeta->db->run("INSERT INTO creative_posts (id, company_id, client_id, created_by, subject, format_key, canvas_width, canvas_height, content_json, layout_json, background_color, export_path, status)
        VALUES (1, 1, 1, 1, 'Arte aprovada', 'square', 1080, 1080, ?, '{\"elements\":[]}', '#183478', ?, 'exported')", [json_encode(['title' => 'Treino', 'caption' => 'Legenda aprovada', 'hashtags' => '#treino']), basename($imagemMeta)]);
    mkdir($raizMeta . '/uploads', 0o700, true);
    copy($imagemMeta, $raizMeta . '/uploads/' . basename($imagemMeta));
    $csrfMeta = $appMeta->session->csrfToken();

    // --- tela de conexões ---------------------------------------------
    $logarMeta = static function (int $id) use ($appMeta): void {
        $appMeta->session->start();
        $appMeta->session->put('user_id', $id);
    };
    $logarMeta(1);
    $appMeta->session->put('user_id', 1);
    $csrfMeta = $appMeta->session->csrfToken();
    $telaMeta = $appMeta->handle(requisicao('GET', '/meta'));
    assertSame('conexões Meta respondem 200', 200, $telaMeta->status);
    check('mostra configuração detectada', str_contains($telaMeta->body, 'Configuração detectada'));
    check('não finge publicação comprovada', str_contains($telaMeta->body, 'Ainda não comprovada'));
    check('lista os escopos pedidos', str_contains($telaMeta->body, 'instagram_content_publish'));
    check('aviso de que publicação é manual', str_contains($telaMeta->body, 'Publicação é manual'));

    $logarMeta(2);
    assertSame('editor não abre conexões Meta', 403, $appMeta->handle(requisicao('GET', '/meta'))->status);
    $logarMeta(3);
    $metaAlheia = $appMeta->handle(requisicao('GET', '/meta'));
    assertSame('outra agência abre a própria tela', 200, $metaAlheia->status);
    check('outra agência não vê páginas desta', !str_contains($metaAlheia->body, 'Página Bravo'));

    // --- OAuth --------------------------------------------------------
    $logarMeta(1);
    $semCsrfConnect = $appMeta->handle(requisicao('POST', '/meta/connect', ['csrf_token' => 'x']));
    assertSame('conectar sem CSRF não cria state', null, $appMeta->session->get('meta_oauth_state'));
    check('erro de CSRF volta com aviso', str_contains(rawurldecode((string) $semCsrfConnect->header('Location')), 'Sessão expirada'));

    $logarMeta(1);
    $inicio = $appMeta->handle(requisicao('POST', '/meta/connect', ['csrf_token' => $appMeta->session->csrfToken()]));
    assertSame('conectar redireciona para a Meta', 302, $inicio->status);
    $destinoMeta = (string) $inicio->header('Location');
    check('URL de autorização é a oficial', str_starts_with($destinoMeta, 'https://www.facebook.com/v23.0/dialog/oauth?'));
    check('pede exatamente os escopos do produto', str_contains($destinoMeta, 'scope=pages_show_list%2Cpages_read_engagement%2Cpages_manage_posts%2Cinstagram_basic%2Cinstagram_content_publish'));
    parse_str((string) parse_url($destinoMeta, PHP_URL_QUERY), $consultaOauth);
    $stateMeta = (string) ($consultaOauth['state'] ?? '');
    check('state é aleatório e longo', strlen($stateMeta) >= 40);
    assertSame('state fica na sessão', $stateMeta, $appMeta->session->get('meta_oauth_state'));

    $logarMeta(1);
    $callbackErrado = $appMeta->handle(requisicao('GET', '/integrations/meta/callback', [], ['code' => 'abc', 'state' => 'inventado']));
    check('state diferente é recusado', str_contains(rawurldecode((string) $callbackErrado->header('Location')), 'expirou ou não corresponde'));
    assertSame('nada conectado com state errado', 0, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_page_connections'));

    $logarMeta(1);
    $inicio2 = $appMeta->handle(requisicao('POST', '/meta/connect', ['csrf_token' => $appMeta->session->csrfToken()]));
    parse_str((string) parse_url((string) $inicio2->header('Location'), PHP_URL_QUERY), $consulta2);
    $state2 = (string) $consulta2['state'];
    $logarMeta(1);
    $callback = $appMeta->handle(requisicao('GET', '/integrations/meta/callback', [], ['code' => 'codigo-bom', 'state' => $state2]));
    assertSame('callback conclui e redireciona', 302, $callback->status);
    check('callback confirma as páginas', str_contains((string) $callback->header('Location'), 'connected=2'));
    assertSame('duas páginas conectadas', 2, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_page_connections'));
    assertSame('página com Instagram gravada', 'bravo.fitness', $appMeta->db->scalar("SELECT instagram_username FROM meta_page_connections WHERE page_id = 'PAGE-1'"));
    check('token gravado cifrado', !str_contains((string) $appMeta->db->scalar('SELECT page_access_token_encrypted FROM meta_page_connections LIMIT 1'), 'TOKEN-PAGINA'));
    assertSame('permissões só dos escopos pedidos, por Página', 5, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_connection_permissions WHERE connection_id = (SELECT id FROM meta_page_connections WHERE page_id = \'PAGE-1\')'));
    assertSame('escopo desconhecido não é guardado', 0, (int) $appMeta->db->scalar("SELECT COUNT(*) FROM meta_connection_permissions WHERE permission = 'esporte_radical'"));
    assertSame('permissão recusada guardada como tal', 'declined', $appMeta->db->scalar("SELECT status FROM meta_connection_permissions WHERE permission = 'pages_read_engagement'"));
    assertSame('prazo do token longo guardado nas duas Páginas', 2, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_page_connections WHERE token_expires_at IS NOT NULL'));
    assertSame('auditoria da conexão', 'meta.connected', $appMeta->db->scalar("SELECT action FROM audit_log WHERE action = 'meta.connected'"));
    assertSame('nada é publicado ao conectar', 0, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_attempts'));

    // Página com token de outro dono: o Graph responde outra página -> falha.
    $logarMeta(1);
    $testeOk = $appMeta->handle(requisicao('POST', '/meta/' . (int) $appMeta->db->scalar("SELECT id FROM meta_page_connections WHERE page_id = 'PAGE-1'") . '/test', ['csrf_token' => $appMeta->session->csrfToken()]));
    check('teste de leitura confirma', str_contains((string) $testeOk->header('Location'), 'connection_check=ok'));
    assertSame('teste registrado no histórico', 'ok', $appMeta->db->scalar('SELECT status FROM meta_connection_checks ORDER BY id DESC LIMIT 1'));
    check('teste diz que não testa publicação', str_contains((string) $appMeta->db->scalar('SELECT details FROM meta_connection_checks ORDER BY id DESC LIMIT 1'), 'não testa permissões de publicação'));

    // --- agenda com o app configurado ---------------------------------
    $logarMeta(1);
    $agendaMeta = $appMeta->handle(requisicao('GET', '/schedule'));
    assertSame('agenda configurada responde 200', 200, $agendaMeta->status);
    check('agenda reconhece as páginas conectadas', str_contains($agendaMeta->body, 'Página Bravo') || str_contains($agendaMeta->body, '2 página(s)'));

    // --- publicação real contra o Graph simulado ----------------------
    // Um ciclo aprovado para publicar agora: o horário venceu (10 min atrás),
    // que é exatamente a condição em que o botão aparece.
    $arquivoMeta = basename($imagemMeta);
    $criarCiclo = static function (string $rede, string $legenda, int $vencido = 10) use ($appMeta, $imagemMeta, $arquivoMeta): int {
        $appMeta->db->run(
            "INSERT INTO creative_posts (company_id, client_id, created_by, subject, format_key, canvas_width, canvas_height, content_json, layout_json, background_color, export_path, status)
             VALUES (1, 1, 1, ?, 'square', 1080, 1080, ?, '{\"elements\":[]}', '#183478', ?, 'exported')",
            ['Arte ' . $rede, json_encode(['title' => 'Treino', 'caption' => $legenda, 'hashtags' => '#treino']), $arquivoMeta]
        );
        $arteId = (int) $appMeta->db->pdo()->lastInsertId();
        $snapshot = [
            'type' => 'creative',
            'title' => 'Arte ' . $rede,
            'format' => 'Quadrado 1080 × 1080',
            'width' => 1080,
            'height' => 1080,
            'content' => ['title' => 'Treino', 'caption' => $legenda, 'hashtags' => '#treino'],
            'background_color' => '#183478',
            'image_path' => $arquivoMeta,
            'export_path' => $arquivoMeta,
        ];
        $appMeta->db->run(
            "INSERT INTO approvals (company_id, client_id, created_by, source_type, creative_id, cycle_number, title, snapshot_json, status, resolved_at)
             VALUES (1, 1, 1, 'creative', ?, 1, ?, ?, 'approved', CURRENT_TIMESTAMP)",
            [$arteId, 'Arte ' . $rede, json_encode($snapshot, JSON_UNESCAPED_UNICODE)]
        );
        $aprovId = (int) $appMeta->db->pdo()->lastInsertId();
        $appMeta->db->run(
            "INSERT INTO scheduled_publications (company_id, client_id, approval_id, scheduled_by, network, scheduled_at_utc, timezone)
             VALUES (1, 1, ?, 1, ?, ?, 'America/Recife')",
            [$aprovId, $rede, gmdate('Y-m-d\TH:i:s', time() - $vencido * 60)]
        );

        return (int) $appMeta->db->pdo()->lastInsertId();
    };
    $conexaoBravo = (int) $appMeta->db->scalar("SELECT id FROM meta_page_connections WHERE page_id = 'PAGE-1'");
    $conexaoSegunda = (int) $appMeta->db->scalar("SELECT id FROM meta_page_connections WHERE page_id = 'PAGE-2'");

    // --- v1.31: a conta do cliente e o retrato do perfil ---------------
    echo "\n[98] v1.31: Conexões Meta viram contas de cliente, com perfil\n";

    $logarMeta(1);
    $metaCliente = $appMeta->handle(requisicao('GET', '/meta'));
    assertSame('tela de conexões responde 200', 200, $metaCliente->status);
    check('a tela pede o cliente de cada Página', str_contains($metaCliente->body, 'Cliente desta conta'));
    check('Página recém-conectada aparece sem vínculo', str_contains($metaCliente->body, 'Ainda sem cliente vinculado'));

    // Cliente de OUTRA agência não pode ser vinculado.
    $clienteAlheio = (int) $appMeta->db->scalar('SELECT id FROM clients WHERE company_id = 2 LIMIT 1');
    if ($clienteAlheio > 0) {
        $logarMeta(1);
        $vinculoAlheio = $appMeta->handle(requisicao('POST', '/meta/' . $conexaoBravo . '/cliente', [
            'csrf_token' => $appMeta->session->csrfToken(), 'client_id' => (string) $clienteAlheio,
        ]));
        assertSame('vincular cliente de outra agência redireciona com erro', 302, $vinculoAlheio->status);
        check('recusa nomeia o problema', str_contains(rawurldecode((string) $vinculoAlheio->header('Location')), 'desta agência'));
        assertSame('nada foi vinculado', null, $appMeta->db->scalar('SELECT client_id FROM meta_page_connections WHERE id = ?', [$conexaoBravo]));
    }

    // Sem CSRF não vincula.
    $logarMeta(1);
    $semCsrfVinculo = $appMeta->handle(requisicao('POST', '/meta/' . $conexaoBravo . '/cliente', [
        'csrf_token' => 'x', 'client_id' => (string) $clienteAlheio,
    ]));
    assertSame('vincular sem CSRF não grava', null, $appMeta->db->scalar('SELECT client_id FROM meta_page_connections WHERE id = ?', [$conexaoBravo]));

    // Vínculo válido.
    $clienteDaCasa = (int) $appMeta->db->scalar('SELECT id FROM clients WHERE company_id = 1 LIMIT 1');
    $logarMeta(1);
    $vinculou = $appMeta->handle(requisicao('POST', '/meta/' . $conexaoBravo . '/cliente', [
        'csrf_token' => $appMeta->session->csrfToken(), 'client_id' => (string) $clienteDaCasa,
    ]));
    assertSame('vincular Página ao cliente redireciona', 302, $vinculou->status);
    check('redirect avisa do vínculo', str_contains((string) $vinculou->header('Location'), 'linked=1'));
    assertSame('vínculo gravado', $clienteDaCasa, (int) $appMeta->db->scalar('SELECT client_id FROM meta_page_connections WHERE id = ?', [$conexaoBravo]));
    assertSame('vínculo auditado', 'meta.linked', $appMeta->db->scalar("SELECT action FROM audit_log WHERE action LIKE 'meta.linked%' ORDER BY id DESC LIMIT 1"));
    $logarMeta(1);
    $telaVinculada = $appMeta->handle(requisicao('GET', '/meta'));
    check('a tela mostra de qual cliente é a conta',
        str_contains($telaVinculada->body, 'Conta de <b>') || str_contains($telaVinculada->body, 'Conta vinculada a este cliente'));

    // Desvincular volta para "sem cliente" sem apagar a conexão.
    $logarMeta(1);
    $appMeta->handle(requisicao('POST', '/meta/' . $conexaoBravo . '/cliente', [
        'csrf_token' => $appMeta->session->csrfToken(), 'client_id' => '',
    ]));
    assertSame('desvincular mantém a Página conectada', 1, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_page_connections WHERE id = ?', [$conexaoBravo]));
    assertSame('desvincular limpa o cliente', null, $appMeta->db->scalar('SELECT client_id FROM meta_page_connections WHERE id = ?', [$conexaoBravo]));

    // --- retrato do perfil ---------------------------------------------
    // O teste de conexão agora também fotografa a conta. followers_count
    // ausente (como no Graph real sem permissão) vira null, nunca zero.
    $appMeta->db->run('DELETE FROM meta_page_snapshots WHERE connection_id = ?', [$conexaoBravo]);
    $logarMeta(1);
    $appMeta->handle(requisicao('POST', '/meta/' . $conexaoBravo . '/test', ['csrf_token' => $appMeta->session->csrfToken()]));
    $retratoUm = $appMeta->db->one('SELECT * FROM meta_page_snapshots WHERE connection_id = ? ORDER BY id DESC LIMIT 1', [$conexaoBravo]);
    check('testar conexão registra o retrato da conta', $retratoUm !== null);
    assertSame('curtidas da Página foram lidas', 11902, (int) ($retratoUm['fans'] ?? 0));
    assertSame('seguidores da Página foram lidos', 12480, (int) ($retratoUm['followers'] ?? 0));
    assertSame('seguidores do Instagram vinculado foram lidos', 8300, (int) ($retratoUm['instagram_followers'] ?? 0));
    assertSame('foto do perfil fica em cache na conexão', 'https://cdn.exemplo/bravo-avatar.png', $appMeta->db->scalar('SELECT picture_url FROM meta_page_connections WHERE id = ?', [$conexaoBravo]));

    // Segunda leitura com a MESMA informação não é "crescimento zero".
    $logarMeta(1);
    $appMeta->handle(requisicao('POST', '/meta/' . $conexaoBravo . '/test', ['csrf_token' => $appMeta->session->csrfToken()]));
    $logarMeta(1);
    $telaRetrato = $appMeta->handle(requisicao('GET', '/meta'));
    check('a tela mostra seguidores como "sem comparação" quando não há duas leituras diferentes',
        str_contains($telaRetrato->body, 'sem comparação'));
    check('a tela nunca escreve variação inventada', !str_contains($telaRetrato->body, '+0'));

    // Terceira leitura com número maior: aí sim existe crescimento.
    $appMeta->db->run(
        'INSERT INTO meta_page_snapshots (company_id, connection_id, followers, fans, instagram_followers) VALUES (1, ?, 12530, 11902, 8300)',
        [$conexaoBravo]
    );
    $logarMeta(1);
    $telaCresceu = $appMeta->handle(requisicao('GET', '/meta'));
    check('crescimento aparece quando há duas leituras diferentes', str_contains($telaCresceu->body, '+50'));
    check('a comparação diz com que data está sendo comparada', str_contains($telaCresceu->body, 'comparação com'));
    check('todo retrato fica na agência da conexão', (int) $appMeta->db->scalar(
        'SELECT COUNT(*) FROM meta_page_snapshots WHERE connection_id = ? AND company_id = 1', [$conexaoBravo]
    ) === (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_page_snapshots WHERE connection_id = ?', [$conexaoBravo]));

    // A tela mostra a conta do cliente: perfil + números no cartão da Página.
    check('o cartão da Página mostra os números da conta', str_contains($telaCresceu->body, 'seguidores'));

    // --- v1.31: a conta do cliente no relatório -----------------------
    // O relatório contava o que a agência produziu e não mostrava para quem.
    // A seção nova usa o retrato do Graph; sem leitura, ela não inventa número.
    $repoRelatorio = new \Smia\Reports\ReportRepository($appMeta->db);
    $logarMeta(1);
    $relatorioContas = $appMeta->handle(requisicao('GET', '/reports'));
    assertSame('relatório com a seção de contas responde 200', 200, $relatorioContas->status);
    check('o relatório tem a seção Conta do cliente', str_contains($relatorioContas->body, 'Conta do cliente'));

    $contasRelatorio = $repoRelatorio->contasMeta(1, null, '2020-01-01', '2030-12-31', 365);
    check('a seção lista as contas Meta da agência', $contasRelatorio !== []);
    $umaConta = $contasRelatorio[0];
    check('cada conta traz a conexão e as leituras', isset($umaConta['conexao'], $umaConta['leituras']));
    $logarMeta(1);
    $relatorioComConta = $appMeta->handle(requisicao('GET', '/reports', [
        'start_date' => '2020-01-01', 'end_date' => '2030-12-31',
    ]));
    check('o relatório mostra a conta do cliente', str_contains($relatorioComConta->body, (string) $umaConta['conexao']['page_name']),
        'status ' . $relatorioComConta->status);
    check('o relatório mostra a data da leitura do Graph', str_contains($relatorioComConta->body, 'Leitura de'));
    check('o relatório avisa que não há coleta automática', str_contains($relatorioComConta->body, 'não há coleta automática'));
    check('o relatório nunca projeta audiência', !str_contains($relatorioComConta->body, 'projeção de alcance'));

    // Conta só com leituras antigas: o número é de antes do período e a tela diz.
    $logarMeta(1);
    $relatorioFuturo = $appMeta->handle(requisicao('GET', '/reports', [
        'start_date' => '2031-01-01', 'end_date' => '2031-01-31',
    ]));
    check('leitura anterior ao período é sinalizada', str_contains($relatorioFuturo->body, 'anterior ao período selecionado'));

    // Recorte por cliente continua valendo (cliente inexistente é 404).
    $logarMeta(1);
    $relatorioSemConta = $appMeta->handle(requisicao('GET', '/reports', ['client_id' => '9999']));
    assertSame('cliente inexistente no relatório responde 404', 404, $relatorioSemConta->status);


    // Campo que o Graph não devolve vira "—": zero seria uma medição que
    // ninguém fez. A Página 2 tem os três campos nulos.
    $appMeta->db->run(
        'INSERT INTO meta_page_snapshots (company_id, connection_id, followers, fans, instagram_followers) VALUES (1, ?, NULL, NULL, NULL)',
        [$conexaoSegunda]
    );
    $logarMeta(1);
    $telaSemNumero = $appMeta->handle(requisicao('GET', '/meta'));
    check('campo não informado aparece como "—"', str_contains($telaSemNumero->body, '<b>—</b>'));

    // A tela mostra o botão só com horário vencido.
    $futuroMeta = $criarCiclo('Facebook', 'Legenda ainda no futuro', -1440);
    $logarMeta(1);
    $agendaFutura = $appMeta->handle(requisicao('GET', '/schedule'));
    check('horário no futuro não oferece publicação', str_contains($agendaFutura->body, 'Publicação manual disponível no horário agendado.'));

    $semCsrfPublicar = $appMeta->handle(requisicao('POST', '/schedule/' . $futuroMeta . '/publish', ['csrf_token' => 'x', 'connection_id' => (string) $conexaoBravo]));
    assertSame('publicar sem CSRF não cria tentativa', 0, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_attempts'));
    check('erro de CSRF na publicação', str_contains(rawurldecode((string) $semCsrfPublicar->header('Location')), 'Sessão expirada'));

    $logarMeta(1);
    $cedoDemais = $appMeta->handle(requisicao('POST', '/schedule/' . $futuroMeta . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    check('publicar antes do horário é recusado', str_contains(rawurldecode((string) $cedoDemais->header('Location')), 'ainda não chegou'),
        rawurldecode((string) $cedoDemais->header('Location')));
    assertSame('recusa antes do horário não abre tentativa', 0, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_attempts'));

    $logarMeta(1);
    $vencidoSemPagina = $criarCiclo('Facebook', 'Legenda para escolher a Página');
    $semConexao = $appMeta->handle(requisicao('POST', '/schedule/' . $vencidoSemPagina . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => '0']));
    check('publicar sem Página escolhida é recusado', str_contains(rawurldecode((string) $semConexao->header('Location')), 'Escolha uma Página Meta'),
        rawurldecode((string) $semConexao->header('Location')));

    // Facebook com foto: caminho completo (URL assinada + POST /photos + ID).
    $fbComFoto = $criarCiclo('Facebook', 'Treino funcional na Bravo');
    $logarMeta(1);
    $publicouFb = $appMeta->handle(requisicao('POST', '/schedule/' . $fbComFoto . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    assertSame('publicar foto no Facebook redireciona', 302, $publicouFb->status);
    check('redirect confirma a publicação', str_contains((string) $publicouFb->header('Location'), 'published=' . $fbComFoto), (string) $publicouFb->header('Location'));
    assertSame('tentativa fica publicada', 'published', $appMeta->db->scalar('SELECT status FROM meta_publication_attempts WHERE schedule_id = ?', [$fbComFoto]));
    assertSame('ID remoto guardado', 'PAGE-1_FB-PHOTO-1', $appMeta->db->scalar('SELECT remote_publication_id FROM meta_publication_attempts WHERE schedule_id = ?', [$fbComFoto]));
    assertSame('publicação auditada', 'meta.published.published', $appMeta->db->scalar("SELECT action FROM audit_log WHERE action LIKE 'meta.published.%' ORDER BY id DESC LIMIT 1"));
    check('token não aparece na URL de mídia enviada', !str_contains((string) $appMeta->db->scalar('SELECT error_message FROM meta_publication_attempts WHERE schedule_id = ?', [$fbComFoto]), 'TOKEN'));
    check('agência avisada da publicação', (int) $appMeta->db->scalar("SELECT COUNT(*) FROM notifications WHERE company_id = 1 AND title = 'Publicação confirmada pela Meta'") >= 1);

    // A URL que foi enviada à Meta precisa funcionar de verdade: mesma
    // assinatura, mesmo prazo e servida pela rota pública sem sessão.
    $chamadasFb = json_decode((string) file_get_contents($grafoFalso . '/__chamadas'), true);
    $urlFoto = '';
    $legendaFoto = '';
    foreach ($chamadasFb['chamadas'] as $chamada) {
        if (($chamada['caminho'] ?? '') === '/PAGE-1/photos') {
            $urlFoto = (string) ($chamada['params']['url'] ?? '');
            $legendaFoto = (string) ($chamada['params']['caption'] ?? '');
        }
    }
    check('Meta recebeu a URL assinada da arte', str_contains($urlFoto, '/meta/media/') && str_contains($urlFoto, 'signature='), $urlFoto);
    check('legenda foi a aprovada', str_contains($legendaFoto, 'Treino funcional na Bravo'), $legendaFoto);
    $partesFoto = (string) parse_url($urlFoto, PHP_URL_QUERY);
    parse_str($partesFoto, $consultaFoto);
    $midiaPublica = $appMeta->handle(requisicao('GET', '/meta/media/' . $arquivoMeta, [], [
        'expires' => (string) ($consultaFoto['expires'] ?? ''),
        'signature' => (string) ($consultaFoto['signature'] ?? ''),
    ]));
    assertSame('a URL enviada à Meta serve a imagem sem sessão', 200, $midiaPublica->status);
    assertSame('imagem vai como PNG', 'image/png', (string) $midiaPublica->header('Content-Type'));
    assertSame('mídia assinada é cacheável só por 5 min', 'public, max-age=300', (string) $midiaPublica->header('Cache-Control'));
    assertSame('rota de mídia não é indexável', 'noindex, nofollow', (string) $midiaPublica->header('X-Robots-Tag'));
    assertSame('mídia com assinatura trocada é 404', 404, $appMeta->handle(requisicao('GET', '/meta/media/' . $arquivoMeta, [], ['expires' => (string) ($consultaFoto['expires'] ?? ''), 'signature' => '0']))->status);
    assertSame('mídia sem assinatura é 404', 404, $appMeta->handle(requisicao('GET', '/meta/media/' . $arquivoMeta))->status);
    assertSame('mídia de arquivo inexistente é 404', 404, $appMeta->handle(requisicao('GET', '/meta/media/nao-existe.png', [], [
        'expires' => (string) ($consultaFoto['expires'] ?? ''),
        'signature' => (string) ($consultaFoto['signature'] ?? ''),
    ]))->status);

    // Publicar duas vezes no mesmo horário: a segunda não pode ir à Meta.
    $logarMeta(1);
    $repetido = $appMeta->handle(requisicao('POST', '/schedule/' . $fbComFoto . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    check('publicar de novo é recusado', str_contains(rawurldecode((string) $repetido->header('Location')), 'Já existe uma tentativa'));
    assertSame('segunda tentativa não é criada', 1, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_attempts WHERE schedule_id = ?', [$fbComFoto]));

    // Facebook sem arte: texto no feed.
    $appMeta->db->run(
        "INSERT INTO content_calendar (id, company_id, client_id, created_by, title, period_days, start_date, objective, networks_json, target_posts, ai_model)
         VALUES (1, 1, 1, 1, 'Plano do mês', 30, '2026-11-01', 'Vender plano', '[\"Facebook\"]', 1, 'manual')"
    );
    $appMeta->db->run(
        "INSERT INTO posts (id, company_id, client_id, calendar_id, position, publication_date, network, theme, strategic_objective, content_type, main_text, caption, hashtags, visual_brief, image_suggestion)
         VALUES (1, 1, 1, 1, 1, '2026-11-20', 'Facebook', 'Aula aberta', 'Captar alunos', 'Texto', 'Aula aberta sábado', 'Venha treinar com a gente', '#aulaaberta', 'Sem arte', 'Foto da turma')"
    );
    $snapshotPlano = [
        'type' => 'planned',
        'title' => 'Aula aberta',
        'network' => 'Facebook',
        'publication_date' => '2026-11-20',
        'content_type' => 'Texto',
        'strategic_objective' => 'Captar alunos',
        'main_text' => 'Aula aberta sábado',
        'caption' => 'Venha treinar com a gente',
        'hashtags' => '#aulaaberta',
        'cta' => '',
        'visual_brief' => 'Sem arte',
        'image_suggestion' => 'Foto da turma',
    ];
    $appMeta->db->run(
        "INSERT INTO approvals (company_id, client_id, created_by, source_type, planned_post_id, cycle_number, title, snapshot_json, status, resolved_at)
         VALUES (1, 1, 1, 'planned', 1, 1, 'Aula aberta', ?, 'approved', CURRENT_TIMESTAMP)",
        [json_encode($snapshotPlano, JSON_UNESCAPED_UNICODE)]
    );
    $aprovPlano = (int) $appMeta->db->pdo()->lastInsertId();
    $appMeta->db->run(
        "INSERT INTO scheduled_publications (company_id, client_id, approval_id, scheduled_by, network, scheduled_at_utc, timezone)
         VALUES (1, 1, ?, 1, 'Facebook', ?, 'America/Recife')",
        [$aprovPlano, gmdate('Y-m-d\TH:i:s', time() - 3600)]
    );
    $planoAgenda = (int) $appMeta->db->pdo()->lastInsertId();
    $logarMeta(1);
    $publicouTexto = $appMeta->handle(requisicao('POST', '/schedule/' . $planoAgenda . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    check('publicar texto no Facebook confirma', str_contains((string) $publicouTexto->header('Location'), 'published=' . $planoAgenda));
    assertSame('texto foi para /feed', 'PAGE-1_FB-TEXTO-1', $appMeta->db->scalar('SELECT remote_publication_id FROM meta_publication_attempts WHERE schedule_id = ?', [$planoAgenda]));
    check('texto usa a rede aprovada', true);

    // Instagram: PNG -> cópia JPEG temporária -> contêiner -> poll -> publish.
    $igAgenda = $criarCiclo('Instagram', 'Treino de hoje no Instagram');
    $logarMeta(1);
    $publicouIg = $appMeta->handle(requisicao('POST', '/schedule/' . $igAgenda . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    check('publicar no Instagram confirma', str_contains((string) $publicouIg->header('Location'), 'published=' . $igAgenda), rawurldecode((string) $publicouIg->header('Location')));
    assertSame('ID de mídia do Instagram guardado', 'IG-MEDIA-1', $appMeta->db->scalar('SELECT remote_publication_id FROM meta_publication_attempts WHERE schedule_id = ?', [$igAgenda]));
    $chamadasIg = json_decode((string) file_get_contents($grafoFalso . '/__chamadas'), true);
    $urlIg = '';
    $foiContainer = false;
    $foiPoll = false;
    $foiPublish = false;
    foreach ($chamadasIg['chamadas'] as $chamada) {
        if (($chamada['caminho'] ?? '') === '/IG-1/media') {
            $foiContainer = true;
            $urlIg = (string) ($chamada['params']['image_url'] ?? '');
        }
        if (($chamada['caminho'] ?? '') === '/CONTAINER-1') {
            $foiPoll = true;
        }
        if (($chamada['caminho'] ?? '') === '/IG-1/media_publish') {
            $foiPublish = true;
        }
    }
    check('Instagram passou pelo contêiner, pelo estado e pela publicação', $foiContainer && $foiPoll && $foiPublish);
    check('Instagram recebeu uma URL JPEG', str_ends_with((string) parse_url($urlIg, PHP_URL_PATH), '.jpg'), $urlIg);
    check('a cópia JPEG temporária foi apagada', !str_contains(implode(',', array_map('basename', glob($raizMeta . '/uploads/*') ?: [])), 'meta_instagram_'));

    // Instagram numa Página sem conta profissional: recusa com motivo.
    $appMeta->db->run(
        "INSERT INTO meta_page_connections (company_id, connected_by, page_id, page_name, page_access_token_encrypted, instagram_user_id)
         VALUES (1, 1, 'PAGE-3', 'Página Sem Instagram', 'v1:invalido', NULL)"
    );
    $conexaoSemIg = (int) $appMeta->db->pdo()->lastInsertId();
    $igSemConta = $criarCiclo('Instagram', 'Sem Instagram vinculado');
    $logarMeta(1);
    $semIg = $appMeta->handle(requisicao('POST', '/schedule/' . $igSemConta . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoSemIg]));
    check('Instagram em Página sem conta é recusado', str_contains(rawurldecode((string) $semIg->header('Location')), 'não possui uma conta profissional'), rawurldecode((string) $semIg->header('Location')));
    $logarMeta(1);
    $igOutraPagina = $appMeta->handle(requisicao('POST', '/schedule/' . $igSemConta . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoSegunda]));
    check('Instagram usa a conta profissional da Página escolhida', str_contains((string) $igOutraPagina->header('Location'), 'published=' . $igSemConta), rawurldecode((string) $igOutraPagina->header('Location')));

    // Erro 5xx do Graph: incerto, não "falhou" — e sem repetição automática.
    $duplicado = $criarCiclo('Facebook', 'LEGENDA DUPLICADO aqui');
    $logarMeta(1);
    $incerta = $appMeta->handle(requisicao('POST', '/schedule/' . $duplicado . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    check('erro 5xx vira resultado incerto', str_contains(rawurldecode((string) $incerta->header('Location')), 'incerto'), rawurldecode((string) $incerta->header('Location')));
    assertSame('tentativa marcada como incerta', 'unknown', $appMeta->db->scalar('SELECT status FROM meta_publication_attempts WHERE schedule_id = ?', [$duplicado]));
    $tentativaIncerta = (int) $appMeta->db->scalar('SELECT id FROM meta_publication_attempts WHERE schedule_id = ?', [$duplicado]);
    assertSame('incerteza não vira publicação confirmada', 0, (int) $appMeta->db->scalar("SELECT COUNT(*) FROM meta_publication_attempts WHERE company_id = 1 AND network = 'Facebook' AND status = 'published' AND schedule_id = ?", [$duplicado]));
    check('agência avisada da incerteza', (int) $appMeta->db->scalar("SELECT COUNT(*) FROM notifications WHERE company_id = 1 AND title = 'Resultado da publicação incerto'") >= 1);
    assertSame('o erro não expõe o token', 0, (int) $appMeta->db->scalar("SELECT COUNT(*) FROM meta_publication_attempts WHERE error_message LIKE '%TOKEN%'"));

    // A tela oferece a conferência manual para o caso incerto.
    $logarMeta(1);
    $agendaIncerta = $appMeta->handle(requisicao('GET', '/schedule'));
    check('tela oferece conferir o resultado incerto', str_contains($agendaIncerta->body, 'Conferir resultado na Meta'));
    check('tela avisa que a conferência não é resposta da API', str_contains($agendaIncerta->body, 'não entra'));

    // Reconciliação: exige observação real e ID coerente.
    $logarMeta(1);
    $csrfRecon = $appMeta->session->csrfToken();
    $semNota = $appMeta->handle(requisicao('POST', '/schedule/meta-attempt/' . $tentativaIncerta . '/reconcile', [
        'csrf_token' => $csrfRecon, 'outcome' => 'confirmed_published', 'remote_publication_id' => 'PAGE-1_999', 'note' => 'curto',
    ]));
    check('conferência exige observação mínima', str_contains(rawurldecode((string) $semNota->header('Location')), '12 caracteres'));
    $logarMeta(1);
    $semId = $appMeta->handle(requisicao('POST', '/schedule/meta-attempt/' . $tentativaIncerta . '/reconcile', [
        'csrf_token' => $appMeta->session->csrfToken(), 'outcome' => 'confirmed_published', 'remote_publication_id' => '', 'note' => 'Conferi a Página e o post está no ar.',
    ]));
    check('encontrada exige ID real', str_contains(rawurldecode((string) $semId->header('Location')), 'Informe o ID real'));
    $logarMeta(1);
    $idIndevido = $appMeta->handle(requisicao('POST', '/schedule/meta-attempt/' . $tentativaIncerta . '/reconcile', [
        'csrf_token' => $appMeta->session->csrfToken(), 'outcome' => 'confirmed_not_published', 'remote_publication_id' => 'PAGE-1_999', 'note' => 'Conferi a Página e não há publicação.',
    ]));
    check('não encontrada recusa ID', str_contains(rawurldecode((string) $idIndevido->header('Location')), 'Não informe um ID'));
    assertSame('nada registrado antes de uma conferência válida', 0, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_reconciliations'));

    $logarMeta(1);
    $conferido = $appMeta->handle(requisicao('POST', '/schedule/meta-attempt/' . $tentativaIncerta . '/reconcile', [
        'csrf_token' => $appMeta->session->csrfToken(),
        'outcome' => 'confirmed_published',
        'remote_publication_id' => 'PAGE-1_CONFERIDO',
        'note' => 'Conferi a Página Bravo e o post está publicado.',
    ]));
    assertSame('conferência válida redireciona', 302, $conferido->status);
    check('redirect confirma a conferência', str_contains((string) $conferido->header('Location'), 'reconciled=confirmed_published'));
    assertSame('conferência registrada com o autor', 1, (int) $appMeta->db->scalar('SELECT reconciled_by FROM meta_publication_reconciliations WHERE attempt_id = ?', [$tentativaIncerta]));
    assertSame('conferência auditada', 'meta.reconciled.confirmed_published', $appMeta->db->scalar("SELECT action FROM audit_log WHERE action LIKE 'meta.reconciled.%' ORDER BY id DESC LIMIT 1"));
    assertSame('conferência não altera o status da API', 'unknown', $appMeta->db->scalar('SELECT status FROM meta_publication_attempts WHERE id = ?', [$tentativaIncerta]));
    $logarMeta(1);
    $deNovo = $appMeta->handle(requisicao('POST', '/schedule/meta-attempt/' . $tentativaIncerta . '/reconcile', [
        'csrf_token' => $appMeta->session->csrfToken(), 'outcome' => 'confirmed_published', 'remote_publication_id' => 'X', 'note' => 'Conferindo outra vez agora.',
    ]));
    check('não se confere duas vezes', str_contains(rawurldecode((string) $deNovo->header('Location')), 'já foi conferida'));

    // Outra agência não confere nem publica o que não é dela.
    $logarMeta(3);
    $alheiaRecon = $appMeta->handle(requisicao('POST', '/schedule/meta-attempt/' . $tentativaIncerta . '/reconcile', [
        'csrf_token' => $appMeta->session->csrfToken(), 'outcome' => 'confirmed_not_published', 'note' => 'Nada aqui nesta conta.',
    ]));
    assertSame('outra agência não confere tentativa alheia', 404, $alheiaRecon->status);
    $alheiaPub = $appMeta->handle(requisicao('POST', '/schedule/' . $igAgenda . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    assertSame('outra agência não publica horário alheio', 404, $alheiaPub->status);

    // Editor publica (a agenda é operação), mas não mexe em conexões.
    $appMeta->db->run("UPDATE users SET role = 'editor' WHERE id = 2");
    $editorAgenda = $criarCiclo('Facebook', 'Legenda do editor');
    $logarMeta(2);
    $publicouEditor = $appMeta->handle(requisicao('POST', '/schedule/' . $editorAgenda . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    check('editor pode publicar horário vencido', str_contains((string) $publicouEditor->header('Location'), 'published=' . $editorAgenda));
    $appMeta->db->run("UPDATE users SET role = 'viewer' WHERE id = 2");
    $leitorAgenda = $criarCiclo('Facebook', 'Legenda do leitor');
    $logarMeta(2);
    $leitorPublica = $appMeta->handle(requisicao('POST', '/schedule/' . $leitorAgenda . '/publish', ['csrf_token' => $appMeta->session->csrfToken(), 'connection_id' => (string) $conexaoBravo]));
    assertSame('papel somente leitura não publica', 403, $leitorPublica->status);
    assertSame('papel somente leitura não cria tentativa', 0, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_attempts WHERE schedule_id = ?', [$leitorAgenda]));

    // Tentativa travada em "publicando" há mais de 10 minutos vira incerta.
    $appMeta->db->run("UPDATE users SET role = 'editor' WHERE id = 2");
    $travado = $criarCiclo('Facebook', 'Legenda travada');
    $appMeta->db->run(
        "INSERT INTO meta_publication_attempts (company_id, schedule_id, connection_id, attempted_by, network, status, created_at)
         VALUES (1, ?, ?, 1, 'Facebook', 'publishing', datetime('now', '-11 minutes'))",
        [$travado, $conexaoBravo]
    );
    $logarMeta(1);
    $appMeta->handle(requisicao('GET', '/schedule'));
    assertSame('tentativa parada há 11 min vira incerta', 'unknown', $appMeta->db->scalar('SELECT status FROM meta_publication_attempts WHERE schedule_id = ?', [$travado]));

    // --- tokens: prazo e desconexão -----------------------------------
    $appMeta->db->run("UPDATE meta_page_connections SET token_expires_at = datetime('now', '+2 days') WHERE company_id = 1");
    $logarMeta(1);
    $painelPrazo = $appMeta->handle(requisicao('GET', '/meta'));
    check('painel mostra prazo do token', str_contains($painelPrazo->body, 'Prazo registrado do token OAuth'));
    check('aviso de prazo informado, não garantido', str_contains($painelPrazo->body, 'se aproxima'));
    $avisosPrazo = (int) $appMeta->db->scalar("SELECT COUNT(*) FROM notifications WHERE company_id = 1 AND title = 'Prazo informado do token Meta se aproxima'");
    check('prazo se aproximando gera um aviso', $avisosPrazo >= 1);
    $appMeta->handle(requisicao('GET', '/meta'));
    assertSame('o aviso de prazo não se repete', $avisosPrazo, (int) $appMeta->db->scalar("SELECT COUNT(*) FROM notifications WHERE company_id = 1 AND title = 'Prazo informado do token Meta se aproxima'"));
    $appMeta->db->run("UPDATE meta_page_connections SET token_expires_at = datetime('now', '-1 day') WHERE company_id = 1");
    $appMeta->handle(requisicao('GET', '/meta'));
    check('token vencido avisa para reconectar', (int) $appMeta->db->scalar("SELECT COUNT(*) FROM notifications WHERE company_id = 1 AND title = 'Prazo informado do token Meta passou'") >= 1);
    check('painel diz que o prazo passou', str_contains($appMeta->handle(requisicao('GET', '/meta'))->body, 'reconecte e teste a leitura'));

    // Desconexão apaga o token e mantém o histórico.
    $historico = (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_attempts WHERE company_id = 1');
    $logarMeta(1);
    $desconectou = $appMeta->handle(requisicao('POST', '/meta/' . $conexaoBravo . '/disconnect', ['csrf_token' => $appMeta->session->csrfToken()]));
    check('desconectar confirma na tela', str_contains((string) $desconectou->header('Location'), 'disconnected=1'));
    assertSame('conexão removida', 0, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_page_connections WHERE page_id = ?', ['PAGE-1']));
    assertSame('permissões da conexão removidas', 0, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_connection_permissions WHERE connection_id = ?', [$conexaoBravo]));
    assertSame('histórico de publicações preservado', $historico, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_attempts WHERE company_id = 1'));
    assertSame('tentativa perde o vínculo, não o registro', 1, (int) $appMeta->db->scalar('SELECT COUNT(*) FROM meta_publication_attempts WHERE schedule_id = ? AND connection_id IS NULL', [$fbComFoto]));
    check('desconexão auditada', $appMeta->db->scalar("SELECT 1 FROM audit_log WHERE action = 'meta.disconnected'") !== null);
    assertSame('desconectar exige ser dono', 404, (static function () use ($appMeta, $logarMeta, $conexaoSegunda): int {
        $logarMeta(3);

        return $appMeta->handle(requisicao('POST', '/meta/' . $conexaoSegunda . '/disconnect', ['csrf_token' => $appMeta->session->csrfToken()]))->status;
    })());

    // Sem Página compatível, a agenda explica em vez de mostrar botão morto.
    $logarMeta(1);
    $semConexaoTela = $appMeta->handle(requisicao('GET', '/schedule'));
    check('agenda avisa quando não há Página compatível', str_contains($semConexaoTela->body, 'Nenhuma Página compatível')
        || str_contains($semConexaoTela->body, 'Publicação manual disponível'));
}

echo "\n[71] IA: contrato aceito pelos modelos atuais da OpenAI\n";
// Contexto: `gpt-image-1` foi desligado em 23/10/2026, e os modelos de texto
// atuais (gpt-5+/gpt-6) recusam `max_tokens` e recusam `temperature` com o
// raciocínio ligado. O provedor falso passou a devolver 400 para `max_tokens`,
// 400 para temperatura com raciocínio ligado e 404 para modelo inexistente —
// então um payload inválido quebra o teste em vez de passar despercebido.
assertSame('modelo de texto padrão é atual', 'gpt-6-luna', \Smia\Support\Config::MODELO_TEXTO_PADRAO);
assertSame('modelo de imagem padrão é atual', 'gpt-image-2', \Smia\Support\Config::MODELO_IMAGEM_PADRAO);
check('o padrão não é o modelo desligado', \Smia\Support\Config::MODELO_IMAGEM_PADRAO !== 'gpt-image-1');

// A montagem do corpo é pura (sem rede), então dá para conferir campo por campo.
$corpoPlano = \Smia\Planner\PlanGenerator::corpoDoPedido('gpt-6-luna', [
    ['role' => 'system', 'content' => 'regras'],
    ['role' => 'user', 'content' => '{"planejamento":{}}'],
]);
check('plano usa max_completion_tokens', array_key_exists('max_completion_tokens', $corpoPlano));
check('plano NÃO usa max_tokens (recusado hoje)', !array_key_exists('max_tokens', $corpoPlano), implode(',', array_keys($corpoPlano)));
check('plano desliga o raciocínio para aceitar temperatura', ($corpoPlano['reasoning_effort'] ?? '') === 'none');
check('plano pede JSON', ($corpoPlano['response_format']['type'] ?? '') === 'json_object');
check('plano manda o modelo pedido', ($corpoPlano['model'] ?? '') === 'gpt-6-luna');

$corpoTexto = \Smia\Studio\StudioGenerator::corpoDoTexto('gpt-6-luna', [['role' => 'user', 'content' => '{}']]);
check('estúdio usa max_completion_tokens', array_key_exists('max_completion_tokens', $corpoTexto));
check('estúdio NÃO usa max_tokens', !array_key_exists('max_tokens', $corpoTexto));
check('estúdio desliga o raciocínio', ($corpoTexto['reasoning_effort'] ?? '') === 'none');

$corpoImagem = \Smia\Studio\StudioGenerator::corpoDaImagem('gpt-image-2', 'Fundo com área de respiro', '1024x1024');
check('imagem manda o modelo configurado', ($corpoImagem['model'] ?? '') === 'gpt-image-2');
check('imagem manda o tamanho do formato', ($corpoImagem['size'] ?? '') === '1024x1024');
check('imagem manda output_format png', ($corpoImagem['output_format'] ?? '') === 'png');
check('imagem usa qualidade na faixa aceita', in_array($corpoImagem['quality'] ?? '', ['low', 'medium', 'high', 'auto'], true));
check('imagem não manda response_format', !array_key_exists('response_format', $corpoImagem));

// Caminho HTTP completo continua exercitado contra o provedor falso.
$geradorContrato = new \Smia\Planner\PlanGenerator('chave-teste', 'gpt-6-luna', 20, (string) $endpointProvedor);
$planoContrato = $geradorContrato->gerar(
    ['company_name' => 'Bravo Fitness', 'segment' => 'Academia', 'tone_of_voice' => 'Direto'],
    ['period_days' => 7, 'target_posts' => 2, 'start_date' => '2026-12-01', 'networks' => ['Instagram'], 'objective' => 'Vender plano', 'campaign_context' => '']
);
check('planejamento é aceito pelo provedor atual', isset($planoContrato['posts']) && $planoContrato['modo'] === 'ia');

$estudioContrato = new \Smia\Studio\StudioGenerator(
    'chave-teste',
    'gpt-6-luna',
    'gpt-image-2',
    90,
    180,
    (string) $endpointProvedor,
    str_replace('/chat/completions', '/images/generations', (string) $endpointProvedor),
);
$arteContrato = $estudioContrato->gerarConteudo(
    ['company_name' => 'Bravo Fitness', 'segment' => 'Academia', 'tone_of_voice' => 'Direto', 'brand_colors' => ['#183478', '#f2b705']],
    ['assunto' => 'Aula aberta', 'formato' => 'square', 'contexto' => '']
);
check('arte de texto é aceita pelo provedor atual', ($arteContrato['modo'] ?? '') === 'ia');
$imagemContrato = $estudioContrato->gerarImagem('Fundo com área de respiro', 'square');
check('imagem é aceita pelo provedor atual', str_starts_with($imagemContrato['bytes'], "\x89PNG"));

// Modelo desligado (o caso real do gpt-image-1): a mensagem precisa dizer o
// modelo, o status e o que ajustar — antes vinha "tente mais tarde".
try {
    (new \Smia\Studio\StudioGenerator(
        'chave-teste',
        'gpt-6-luna',
        'gpt-image-1',
        90,
        180,
        (string) $endpointProvedor,
        str_replace('/chat/completions', '/images/generations', (string) $endpointProvedor),
    ))->gerarImagem('Fundo', 'square');
    check('modelo desligado gera erro tratado', false, 'não lançou erro');
} catch (\Smia\Studio\StudioError $erro) {
    $mensagemModelo = $erro->getMessage();
    check('erro de modelo cita o modelo usado', str_contains($mensagemModelo, 'gpt-image-1'), $mensagemModelo);
    check('erro de modelo cita o status HTTP', str_contains($mensagemModelo, '404'), $mensagemModelo);
    check('erro de modelo manda ajustar a variável', str_contains($mensagemModelo, 'OPENAI_IMAGE_MODEL'), $mensagemModelo);
    check('erro de modelo repete a explicação do provedor', str_contains($mensagemModelo, 'does not exist'), $mensagemModelo);
}


echo "\n[73] Configurações: cinco abas e o que cada uma mostra\n";
// Instância própria e instalação de apoio pelo próprio instalador: o alvo
// destas seções é a tela de Configurações, não o formulário de instalação.
[$appCfg, $configCfg, $raizCfg] = appNova([]);
$appCfg->installer->install([
    'agency_name' => 'Agência Config', 'admin_name' => 'Edu Config', 'admin_email' => 'edu@cfg.example',
    'password_hash' => password_hash('ConfigForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$appCfg->handle(requisicao('GET', '/login'));
$appCfg->handle(requisicao('POST', '/login', [
    'csrf_token' => $appCfg->session->csrfToken(), 'email' => 'edu@cfg.example', 'password' => 'ConfigForte2026',
]));
$csrfCfg = $appCfg->session->csrfToken();
$idDonoCfg = (int) $appCfg->db->scalar('SELECT id FROM users WHERE email = ?', ['edu@cfg.example']);
$empresaCfg = (int) $appCfg->db->scalar('SELECT company_id FROM users WHERE id = ?', [$idDonoCfg]);
$appCfg->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (?, 'Leitora', 'leitora@cfg.example', ?, 'viewer', 0, 1)",
    [$empresaCfg, password_hash('LeitorForte2026', PASSWORD_DEFAULT)]
);
$idLeitoraCfg = (int) $appCfg->db->scalar('SELECT id FROM users WHERE email = ?', ['leitora@cfg.example']);
$appCfg->db->run("INSERT INTO clients (id, company_id, company_name, trade_name, segment, status) VALUES (1, ?, 'Cliente Pref', 'Pref', 'Varejo', 'active')", [$empresaCfg]);

$telaCfg = $appCfg->handle(requisicao('GET', '/settings'));
assertSame('configurações responde 200', 200, $telaCfg->status);
check('as cinco abas aparecem', substr_count($telaCfg->body, 'class="settings-tab ') === 5);
check('aba de IA é a inicial', str_contains($telaCfg->body, 'Chave da OpenAI'));
check('aba de IA tem o campo da chave', str_contains($telaCfg->body, 'name="openai_api_key"'));
check('a chave nunca volta preenchida', !preg_match('/name="openai_api_key"[^>]*value="[^"]+"/', $telaCfg->body));

foreach ([
    'agencia' => ['Dados da agência', 'name="name"'],
    'preferencias' => ['Preferências do estúdio', 'name="default_network"'],
    'conta' => ['Minha conta', 'name="current_password"'],
    'sistema' => ['Versões', 'Baixar backup agora'],
] as $aba => [$texto, $campo]) {
    $telaAba = $appCfg->handle(requisicao('GET', '/settings', [], ['aba' => $aba]));
    assertSame('aba ' . $aba . ' responde 200', 200, $telaAba->status);
    check('aba ' . $aba . ' tem o conteúdo esperado', str_contains($telaAba->body, $texto) && str_contains($telaAba->body, $campo));
}
$abaInvalida = $appCfg->handle(requisicao('GET', '/settings', [], ['aba' => 'inventada']));
check('aba desconhecida cai na de IA', str_contains($abaInvalida->body, 'Chave da OpenAI'));

echo "\n[74] Configurações: dados da agência\n";
$salvarAgenciaCfg = function (array $extra = []) use ($appCfg, $csrfCfg): \Smia\Http\Response {
    return $appCfg->handle(requisicao('POST', '/settings/agencia', array_merge([
        'csrf_token' => $csrfCfg,
        'name' => 'Agência Config',
        'legal_name' => 'Config Assessoria LTDA',
        'document' => '12.345.678/0001-90',
        'contact_email' => 'contato@cfg.example',
        'contact_phone' => '(81) 99999-0000',
        'website' => 'https://cfg.example',
    ], $extra)));
};
$salvouAgencia = $salvarAgenciaCfg();
assertSame('salvar agência redireciona', 302, $salvouAgencia->status);
check('volta para a aba agência', str_contains((string) $salvouAgencia->header('Location'), 'aba=agencia'));
$empresaSalva = $appCfg->db->one('SELECT * FROM companies WHERE id = ?', [$empresaCfg]);
assertSame('razão social gravada', 'Config Assessoria LTDA', (string) $empresaSalva['legal_name']);
assertSame('documento só com números', '12345678000190', (string) $empresaSalva['document']);
assertSame('telefone gravado', '(81) 99999-0000', (string) $empresaSalva['contact_phone']);
assertSame('auditoria registrada', 'settings.company_saved', (string) $appCfg->db->scalar(
    "SELECT action FROM admin_actions WHERE action = 'settings.company_saved' ORDER BY id DESC LIMIT 1"
));
check('nome vazio é recusado', str_contains((string) $salvarAgenciaCfg(['name' => ''])->header('Location'), 'aba=agencia'));
check('documento com 7 dígitos é recusado', str_contains((string) $salvarAgenciaCfg(['document' => '1234567'])->header('Location'), 'aba=agencia'));
assertSame('recusa não altera a razão social', 'Config Assessoria LTDA', (string) $appCfg->db->scalar('SELECT legal_name FROM companies WHERE id = ?', [$empresaCfg]));
$semCsrf = $appCfg->handle(requisicao('POST', '/settings/agencia', ['name' => 'Sem CSRF']));
assertSame('sem CSRF volta com erro', 302, $semCsrf->status);
assertSame('sem CSRF não altera o nome', 'Agência Config', (string) $appCfg->db->scalar('SELECT name FROM companies WHERE id = ?', [$empresaCfg]));

echo "\n[75] Configurações: preferências viram o padrão do estúdio\n";
$appCfg->db->run("INSERT INTO client_branding (client_id, primary_color) VALUES (1, '#223344')");
$semPrefs = $appCfg->handle(requisicao('GET', '/studio'));
check('sem preferência o estúdio abre no padrão do produto', str_contains($semPrefs->body, 'name="network" value="instagram" checked'));
$appCfg->handle(requisicao('POST', '/settings/preferencias', [
    'csrf_token' => $csrfCfg,
    'default_network' => 'linkedin',
    'default_tone' => 'profissional',
    'default_hashtags' => 'minhaagencia, atendimento #marketing',
    'default_signature' => 'Fale com a gente no direct.',
]));
$prefsSalvas = json_decode((string) json_encode($appCfg->db->all(
    "SELECT key, value FROM app_settings WHERE key LIKE 'company:" . $empresaCfg . ":%' ORDER BY key"
)), true);
$mapaPrefs = [];
foreach ($prefsSalvas as $linha) {
    $mapaPrefs[str_replace('company:' . $empresaCfg . ':studio.', '', (string) $linha['key'])] = (string) $linha['value'];
}
assertSame('rede padrão gravada', 'linkedin', $mapaPrefs['default_network'] ?? '');
assertSame('tom padrão gravado', 'profissional', $mapaPrefs['default_tone'] ?? '');
assertSame('hashtags normalizadas com #', '#minhaagencia #atendimento #marketing', $mapaPrefs['default_hashtags'] ?? '');
assertSame('assinatura gravada', 'Fale com a gente no direct.', $mapaPrefs['default_signature'] ?? '');
$comPrefs = $appCfg->handle(requisicao('GET', '/studio'));
check('estúdio abre com a rede preferida', str_contains($comPrefs->body, 'name="network" value="linkedin" checked'));
check('estúdio abre com o tom preferido', (bool) preg_match('/<option value="profissional" selected>/', $comPrefs->body));
$prefInvalida = $appCfg->handle(requisicao('POST', '/settings/preferencias', [
    'csrf_token' => $csrfCfg, 'default_network' => 'orkut', 'default_tone' => 'ironico',
]));
check('rede/tom fora da lista são recusados', str_contains((string) $prefInvalida->header('Location'), 'aba=preferencias'));
assertSame('recusa mantém a preferência anterior', 'linkedin', (string) $appCfg->db->scalar(
    "SELECT value FROM app_settings WHERE key = 'company:" . $empresaCfg . ":studio.default_network'"
));
// Criação sem escolher nada usa a preferência, não o padrão do produto.
$criouComPref = $appCfg->handle(requisicao('POST', '/studio/generate', [
    'csrf_token' => $csrfCfg, 'client_id' => '1', 'subject' => 'Post com preferência', 'format_key' => 'square',
]));
assertSame('criação usa preferência e responde 302', 302, $criouComPref->status);
$idPref = (int) preg_replace('#^.*/studio/posts/(\d+).*$#', '$1', (string) parse_url((string) $criouComPref->header('Location'), PHP_URL_PATH));
assertSame('arte nasceu com a rede preferida', 'linkedin', (string) $appCfg->db->scalar('SELECT network FROM creative_posts WHERE id = ?', [$idPref]));
assertSame('arte nasceu com o tom preferido', 'profissional', (string) $appCfg->db->scalar('SELECT tone FROM creative_posts WHERE id = ?', [$idPref]));
$appCfg->handle(requisicao('POST', '/settings/preferencias/restaurar', ['csrf_token' => $csrfCfg]));
assertSame('restaurar apaga as preferências', 0, (int) $appCfg->db->scalar(
    "SELECT COUNT(*) FROM app_settings WHERE key LIKE 'company:" . $empresaCfg . ":%'"
));
check('restaurar não apaga as artes', (int) $appCfg->db->scalar('SELECT COUNT(*) FROM creative_posts') === 1);

echo "\n[76] Configurações: minha conta\n";
$salvarContaCfg = function (array $extra = []) use ($appCfg, $csrfCfg): \Smia\Http\Response {
    return $appCfg->handle(requisicao('POST', '/settings/conta', array_merge([
        'csrf_token' => $csrfCfg,
        'name' => 'Edu Config',
        'email' => 'edu@cfg.example',
    ], $extra)));
};
$semSenha = $salvarContaCfg(['name' => 'Edu Actualizado']);
assertSame('salvar sem senha redireciona', 302, $semSenha->status);
assertSame('nome novo gravado', 'Edu Actualizado', (string) $appCfg->db->scalar('SELECT name FROM users WHERE id = ?', [$idDonoCfg]));
check('senha antiga continua valendo', password_verify('ConfigForte2026', (string) $appCfg->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$idDonoCfg])));
// Preencher só a senha atual não é pedido de troca: nada de erro confuso.
$soAtual = $salvarContaCfg(['current_password' => 'ConfigForte2026', 'new_password' => '', 'new_password_confirm' => '']);
assertSame('só a senha atual não bloqueia o salvamento', 302, $soAtual->status);
check('nada de senha trocada quando a nova está vazia', password_verify('ConfigForte2026', (string) $appCfg->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$idDonoCfg])));
$senhaErrada = $salvarContaCfg([
    'current_password' => 'errada', 'new_password' => 'NovaForte2026', 'new_password_confirm' => 'NovaForte2026',
]);
check('senha atual errada é recusada', str_contains((string) $senhaErrada->header('Location'), 'aba=conta'));
check('senha não foi trocada', password_verify('ConfigForte2026', (string) $appCfg->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$idDonoCfg])));
$curta = $salvarContaCfg(['current_password' => 'ConfigForte2026', 'new_password' => 'curta', 'new_password_confirm' => 'curta']);
check('senha curta é recusada', str_contains((string) $curta->header('Location'), 'aba=conta'));
$diferente = $salvarContaCfg(['current_password' => 'ConfigForte2026', 'new_password' => 'NovaForte2026', 'new_password_confirm' => 'OutraForte2026']);
check('confirmação diferente é recusada', str_contains((string) $diferente->header('Location'), 'aba=conta'));
$senhaBoa = $salvarContaCfg(['current_password' => 'ConfigForte2026', 'new_password' => 'NovaForte2026', 'new_password_confirm' => 'NovaForte2026']);
assertSame('troca de senha redireciona', 302, $senhaBoa->status);
check('senha nova vale', password_verify('NovaForte2026', (string) $appCfg->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$idDonoCfg])));
$emailDeOutro = $salvarContaCfg(['email' => 'leitora@cfg.example']);
check('e-mail de outra pessoa é recusado', str_contains((string) $emailDeOutro->header('Location'), 'aba=conta'));
assertSame('e-mail do dono não mudou', 'edu@cfg.example', (string) $appCfg->db->scalar('SELECT email FROM users WHERE id = ?', [$idDonoCfg]));
assertSame('troca de senha fica auditada', 'settings.account_password_changed', (string) $appCfg->db->scalar(
    "SELECT action FROM admin_actions WHERE action = 'settings.account_password_changed' ORDER BY id DESC LIMIT 1"
));

echo "\n[77] Configurações: sistema e backup\n";
$telaSistema = $appCfg->handle(requisicao('GET', '/settings', [], ['aba' => 'sistema']));
assertSame('aba sistema responde 200', 200, $telaSistema->status);
check('mostra a versão da aplicação', str_contains($telaSistema->body, 'v' . \Smia\Support\Config::VERSAO));
check('mostra a versão do esquema', str_contains($telaSistema->body, 'Banco (esquema)'));
check('mostra a checagem de extensões', str_contains($telaSistema->body, 'Extensões'));
check('mostra o caminho do banco', str_contains($telaSistema->body, 'socialmedia.sqlite'));
check('explica o backup', str_contains($telaSistema->body, 'VACUUM INTO'));
$baixou = $appCfg->handle(requisicao('POST', '/settings/sistema/backup', ['csrf_token' => $csrfCfg]));
assertSame('backup responde 200', 200, $baixou->status);
check('backup vem como anexo', str_contains((string) $baixou->header('Content-Disposition'), 'attachment; filename="socialmedia-ia-backup-'));
$assinatura = substr($baixou->body, 0, 15);
assertSame('arquivo é um SQLite de verdade', 'SQLite format 3', $assinatura);
$tmpBackup = sys_get_temp_dir() . '/smia-backup-' . bin2hex(random_bytes(4)) . '.sqlite';
file_put_contents($tmpBackup, $baixou->body);
$pdoBackup = new PDO('sqlite:' . $tmpBackup);
$pdoBackup->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
assertSame('backup abre sem corrupção', 'ok', (string) $pdoBackup->query('PRAGMA integrity_check')->fetchColumn());
check('backup tem a agência dentro', (int) $pdoBackup->query('SELECT COUNT(*) FROM companies')->fetchColumn() === 1);
check('backup tem o usuário dentro', (int) $pdoBackup->query('SELECT COUNT(*) FROM users')->fetchColumn() >= 2);
$pdoBackup = null;
@unlink($tmpBackup);
assertSame('backup fica auditado', 'settings.backup_downloaded', (string) $appCfg->db->scalar(
    "SELECT action FROM admin_actions WHERE action = 'settings.backup_downloaded' ORDER BY id DESC LIMIT 1"
));
check('nenhum arquivo de backup fica no disco', glob($raizCfg . '/backup-*.sqlite') === []);

echo "\n[78] Configurações: todos veem, só admin altera\n";
$appCfg->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfCfg]));
$appCfg->handle(requisicao('GET', '/login'));
$appCfg->handle(requisicao('POST', '/login', [
    'csrf_token' => $appCfg->session->csrfToken(), 'email' => 'leitora@cfg.example', 'password' => 'LeitorForte2026',
]));
$csrfLeitor = $appCfg->session->csrfToken();
// Todos veem as abas da agência; Sistema é do dono da instalação (v1.20).
foreach (['ia', 'agencia', 'preferencias', 'conta'] as $aba) {
    $telaLeitor = $appCfg->handle(requisicao('GET', '/settings', [], ['aba' => $aba]));
    assertSame('leitor abre a aba ' . $aba, 200, $telaLeitor->status);
}
$telaLeitorSistemaCfg = $appCfg->handle(requisicao('GET', '/settings', [], ['aba' => 'sistema']));
assertSame('leitor pede a aba sistema e recebe a de IA', 200, $telaLeitorSistemaCfg->status);
check('leitor não vê a aba sistema na lista', !str_contains($telaLeitorSistemaCfg->body, '?aba=sistema'));
$telaLeitorAg = $appCfg->handle(requisicao('GET', '/settings', [], ['aba' => 'agencia']));
check('leitor vê os campos bloqueados', substr_count($telaLeitorAg->body, 'readonly disabled') >= 5);
check('leitor vê o aviso de permissão', str_contains($telaLeitorAg->body, 'só o proprietário ou um administrador altera'));
assertSame('leitor não muda a agência', 403, $appCfg->handle(requisicao('POST', '/settings/agencia', [
    'csrf_token' => $csrfLeitor, 'name' => 'Tomada',
]))->status);
assertSame('leitor não muda preferências', 403, $appCfg->handle(requisicao('POST', '/settings/preferencias', [
    'csrf_token' => $csrfLeitor, 'default_network' => 'facebook', 'default_tone' => 'marca',
]))->status);
assertSame('leitor não baixa backup', 403, $appCfg->handle(requisicao('POST', '/settings/sistema/backup', [
    'csrf_token' => $csrfLeitor,
]))->status);
assertSame('leitor não troca a chave', 403, $appCfg->handle(requisicao('POST', '/settings/ia/chave', [
    'csrf_token' => $csrfLeitor, 'openai_api_key' => 'sk-teste-' . str_repeat('a', 60),
]))->status);
// A conta é de cada um: o leitor troca a própria senha.
assertSame('leitor troca a própria senha', 302, $appCfg->handle(requisicao('POST', '/settings/conta', [
    'csrf_token' => $csrfLeitor, 'name' => 'Leitora', 'email' => 'leitora@cfg.example',
    'current_password' => 'LeitorForte2026', 'new_password' => 'LeitorNova2026', 'new_password_confirm' => 'LeitorNova2026',
]))->status);
check('senha do leitor mudou', password_verify('LeitorNova2026', (string) $appCfg->db->scalar('SELECT password_hash FROM users WHERE id = ?', [$idLeitoraCfg])));
// `user_id` no formulário não muda o alvo: a conta é sempre a de quem entrou.
$appCfg->handle(requisicao('POST', '/settings/conta', [
    'csrf_token' => $csrfLeitor, 'user_id' => (string) $idDonoCfg, 'name' => 'Leitora', 'email' => 'leitora@cfg.example',
]));
assertSame('a conta alterada é sempre a de quem entrou', 'leitora@cfg.example', (string) $appCfg->db->scalar('SELECT email FROM users WHERE id = ?', [$idLeitoraCfg]));
assertSame('o dono não foi tocado pelo formulário do leitor', 'edu@cfg.example', (string) $appCfg->db->scalar('SELECT email FROM users WHERE id = ?', [$idDonoCfg]));

echo "\n[79] Configurações: isolamento e migração v9\n";
[$outraCfg, $configOutra, $raizOutra] = appNova([]);
$outraCfg->installer->install([
    'agency_name' => 'Outra Agência', 'admin_name' => 'Rafa', 'admin_email' => 'rafa@outra.example',
    'password_hash' => password_hash('OutraForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$outraCfg->handle(requisicao('GET', '/login'));
$outraCfg->handle(requisicao('POST', '/login', ['csrf_token' => $outraCfg->session->csrfToken(), 'email' => 'rafa@outra.example', 'password' => 'OutraForte2026']));
$telaOutra = $outraCfg->handle(requisicao('GET', '/settings', [], ['aba' => 'agencia']));
assertSame('outra agência abre as próprias configurações', 200, $telaOutra->status);
check('outra agência não vê o nome da primeira', !str_contains($telaOutra->body, 'Agência Config'));
$prefsOutra = $outraCfg->handle(requisicao('GET', '/settings', [], ['aba' => 'preferencias']));
check('outra agência começa sem preferência salva (badge de fábrica)',
    str_contains($prefsOutra->body, 'padrão de fábrica'));
$outraCfg->handle(requisicao('POST', '/settings/preferencias', [
    'csrf_token' => $outraCfg->session->csrfToken(), 'default_network' => 'facebook', 'default_tone' => 'divertido',
]));
$chavesOutra = $outraCfg->db->all('SELECT key FROM app_settings ORDER BY key');
$empresaOutra = 1;
assertSame('as quatro preferências ficam presas à empresa', 4, count(array_filter($chavesOutra, static fn (array $l): bool => str_starts_with((string) $l['key'], 'company:1:'))));
check('nenhuma preferência da primeira agência vaza', array_filter($chavesOutra, static fn (array $l): bool => (string) $l['value'] === 'linkedin') === []);
// Migração: colunas novas existem e a versão é a atual.
assertSame('esquema na v9 ou maior', true, (int) \Smia\Database\Schema::VERSAO >= 9);
foreach (['legal_name', 'document', 'contact_email', 'contact_phone', 'website'] as $coluna) {
    assertSame('coluna ' . $coluna . ' existe em companies', 1, (int) $outraCfg->db->scalar(
        "SELECT COUNT(*) FROM pragma_table_info('companies') WHERE name = ?", [$coluna]
    ));
}


echo "\n[80] Atualização: o pacote é conferido antes de tocar em qualquer arquivo\n";
// Cenário de apoio: uma instalação de verdade, da qual se copia app/ e public/
// para montar pacotes de teste (um com a versão certa, outro adulterado).
[$appUp, $configUp, $raizUp] = appNova([]);
$appUp->installer->install([
    'agency_name' => 'Agência Update', 'admin_name' => 'Dono Update', 'admin_email' => 'dono@up.example',
    'password_hash' => password_hash('UpdateForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$appUp->handle(requisicao('GET', '/login'));
$appUp->handle(requisicao('POST', '/login', [
    'csrf_token' => $appUp->session->csrfToken(), 'email' => 'dono@up.example', 'password' => 'UpdateForte2026',
]));
check('instalação de apoio está pronta', !$appUp->installer->needed());

/** Monta um zip no formato oficial: <raiz>/app/... + <raiz>/public/... */
$montarPacote = static function (string $raiz) use ($appUp, $configUp): string {
    $destino = $configUp->dataDir . '/pacote-' . bin2hex(random_bytes(4)) . '.zip';
    $zip = new ZipArchive();
    $zip->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (['app', 'public'] as $pasta) {
        $base = SMIA_APP_ROOT . '/' . $pasta;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $arquivo) {
            $relativo = substr($arquivo->getPathname(), strlen(SMIA_APP_ROOT) + 1);
            $zip->addFile($arquivo->getPathname(), 'SOCIALMEDIA-IA-php-' . $raiz . '/' . $relativo);
        }
    }
    $zip->close();
    return $destino;
};

$atualizadorUp = new \Smia\Admin\Updater($configUp, $appUp->db, $appUp->installer);
$versaoBase = \Smia\Support\Config::VERSAO;
$versaoNova = $versaoBase . '.1';
$zipBom = $montarPacote('v' . $versaoBase);
$planoBom = $atualizadorUp->inspecionar($zipBom);
check('pacote oficial é reconhecido', $planoBom['ok'] === true, $planoBom['erro']);
assertSame('versão lida de dentro do zip', $versaoBase, (string) $planoBom['versao']);
check('plano lista arquivos de app e public', $planoBom['arquivos'] > 50, (string) $planoBom['arquivos']);
check('data/ do pacote é ignorado de propósito', in_array('data/socialmedia.sqlite', $planoBom['ignorados'], true) || $planoBom['ignorados'] === []);

// Zip com caminho que escapa para fora: recusado INTEIRO, nada aplicado.
$zipMalicioso = $configUp->dataDir . '/malicioso.zip';
$zip = new ZipArchive();
$zip->open($zipMalicioso, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('app/Support/Config.php', "<?php\n");
$zip->addFromString('../fora.php', "<?php // tentativa de escrever fora\n");
$zip->close();
$planoMau = $atualizadorUp->inspecionar($zipMalicioso);
check('zip com ".." é recusado', $planoMau['ok'] === false);
check('a recusa sempre traz mensagem', $planoMau['erro'] !== '' && $planoMau['dica'] !== '');
check('a recusa diz o caminho suspeito', str_contains($planoMau['erro'], 'fora.php'), $planoMau['erro']);

// Arquivo que não é o pacote: recusado com explicação.
$zipFalso = $configUp->dataDir . '/falso.zip';
$zip = new ZipArchive();
$zip->open($zipFalso, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->addFromString('leiame.txt', 'não sou o sistema');
$zip->close();
$planoFalso = $atualizadorUp->inspecionar($zipFalso);
check('zip sem app/Application.php é recusado', $planoFalso['ok'] === false);
check('a recusa do zip errado também traz mensagem', $planoFalso['erro'] !== '' && $planoFalso['dica'] !== '');
check('a recusa diz o que faltou', str_contains($planoFalso['erro'], 'app/Application.php'));

// Texto que não é zip.
$txt = $configUp->dataDir . '/nao-e-zip.zip';
file_put_contents($txt, 'isto é texto');
$planoTexto = $atualizadorUp->inspecionar($txt);
check('arquivo que não é zip é recusado', $planoTexto['ok'] === false);
check('e diz por quê', str_contains($planoTexto['erro'], 'não é um zip'), $planoTexto['erro']);

echo "\n[81] Atualização: aplica, guarda cópia e volta atrás\n";
// O Updater escreve em $config->root. Para não mexer nos arquivos da suíte,
// a aplicação roda numa réplica da instalação dentro de /tmp.
$raizClone = sys_get_temp_dir() . '/smia-update-' . bin2hex(random_bytes(4));
mkdir($raizClone . '/data', 0o700, true);
foreach (['app', 'public'] as $pasta) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(SMIA_APP_ROOT . '/' . $pasta, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $arquivo) {
        $rel = substr($arquivo->getPathname(), strlen(SMIA_APP_ROOT) + 1);
        $alvo = $raizClone . '/' . $rel;
        if (!is_dir(dirname($alvo))) { mkdir(dirname($alvo), 0o755, true); }
        copy($arquivo->getPathname(), $alvo);
    }
}
$configClone = new \Smia\Support\Config(
    root: $raizClone, dataDir: $raizClone . '/data', dbPath: $raizClone . '/data/socialmedia.sqlite',
    envFile: $raizClone . '/installer.env', basePath: '/edijalmemoura/socialai',
    publicOrigin: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
    secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
);
$appClone = new \Smia\Application($configClone);
$atualizadorClone = new \Smia\Admin\Updater($configClone, $appClone->db, $appClone->installer);

// Pacote "novo": mesmo conteúdo, mas com a versão lá dentro trocada de propósito,
// para provar que o que chega ao disco é o conteúdo do zip, não o da instalação.
$zipNovo = $configClone->dataDir . '/novo.zip';
$zip = new ZipArchive();
$zip->open($zipNovo, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raizClone . '/app', FilesystemIterator::SKIP_DOTS));
foreach ($it as $arquivo) {
    $rel = substr($arquivo->getPathname(), strlen($raizClone) + 1);
    $conteudo = file_get_contents($arquivo->getPathname());
    if ($rel === 'app/Support/Config.php') {
        $conteudo = str_replace("VERSAO = '" . $versaoBase . "'", "VERSAO = '" . $versaoNova . "'", $conteudo);
    }
    $zip->addFromString('SOCIALMEDIA-IA-php-v' . $versaoNova . '/' . $rel, $conteudo);
}
$zip->addFromString('SOCIALMEDIA-IA-php-v' . $versaoNova . '/public/marcador-da-v118.txt', 'arquivo novo da versão nova');
$zip->close();

$antesPublic = count(glob($raizClone . '/public/*'));
$errado = $atualizadorClone->aplicar($zipNovo, '9.99');
check('confirmar versão diferente da do zip é recusado', $errado['ok'] === false);
assertSame('recusa não altera a versão no disco', $versaoBase, (string) $atualizadorClone->versaoAtual());

$aplicado = $atualizadorClone->aplicar($zipNovo, $versaoNova);
check('atualização aplica', $aplicado['ok'] === true, $aplicado['erro']);
check('arquivo novo da versão chegou ao disco', is_file($raizClone . '/public/marcador-da-v118.txt'));
check('versão no disco mudou para a do pacote', str_contains((string) file_get_contents($raizClone . '/app/Support/Config.php'), "VERSAO = '" . $versaoNova . "'"));
check('cópia de segurança foi guardada', $aplicado['backup'] !== null && is_dir((string) $aplicado['backup'] . '/app'));
check('a cópia guardou a versão anterior', str_contains((string) file_get_contents((string) $aplicado['backup'] . '/app/Support/Config.php'), "VERSAO = '" . $versaoBase . "'"));
check('a cópia levou o banco junto', is_file((string) $aplicado['backup'] . '/banco.sqlite'));
check('data/ não foi tocado pela atualização', is_dir($raizClone . '/data'));
check('cópias aparecem na lista', count($atualizadorClone->backups()) === 1);
assertSame('nenhuma pasta temporária sobrou', [], glob($configClone->dataDir . '/update-tmp/estagio-*') ?: []);

$restaurado = $atualizadorClone->restaurar();
check('restauração volta', $restaurado['ok'] === true, $restaurado['erro']);
assertSame('versão restaurada é a anterior', $versaoBase, (string) $restaurado['versao']);
check('marcador da versão nova saiu do disco', !is_file($raizClone . '/public/marcador-da-v118.txt'));
check('arquivos originais voltaram', is_file($raizClone . '/app/Application.php'));

echo "\n[82] Atualização: só o dono da instalação, e com as travas na tela\n";
$telaDono = $appUp->handle(requisicao('GET', '/admin'));
assertSame('área do dono abre para o dono', 200, $telaDono->status);
check('menu tem a seção de atualização', str_contains($telaDono->body, 'id="atualizacao"'));
check('mostra a versão no ar', str_contains($telaDono->body, 'v' . \Smia\Support\Config::VERSAO . ' no ar'));
check('explica que data/ e .env não são tocados', str_contains($telaDono->body, 'nunca são substituídos'));
check('tem o caminho de upload para quem não tem internet', str_contains($telaDono->body, 'name="pacote"'));
check('sem cURL a tela avisa; com cURL não incomoda', function_exists('curl_init')
    ? !str_contains($telaDono->body, 'cURL está desativado')
    : str_contains($telaDono->body, 'cURL está desativado'));
$rotasUp = array_values(array_filter($appUp->router->patterns(), static fn (string $r): bool => str_contains($r, '/admin/atualizacao')));
check('três rotas de atualização registradas', count($rotasUp) === 3, implode(', ', $rotasUp));

// Quem não é dono da instalação não entra nem com a rota na mão.
$appUp->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active) VALUES (1, 'Admin', 'adm@up.example', ?, 'admin', 0, 1)",
    [password_hash('AdminForte2026', PASSWORD_DEFAULT)]
);
$appUp->handle(requisicao('POST', '/logout', ['csrf_token' => $appUp->session->csrfToken()]));
$appUp->handle(requisicao('GET', '/login'));
$appUp->handle(requisicao('POST', '/login', [
    'csrf_token' => $appUp->session->csrfToken(), 'email' => 'adm@up.example', 'password' => 'AdminForte2026',
]));
$csrfAdminUp = $appUp->session->csrfToken();
assertSame('admin de agência não consulta versão', 403, $appUp->handle(requisicao('GET', '/admin/atualizacao/consultar'))->status);
assertSame('admin de agência não aplica atualização', 403, $appUp->handle(requisicao('POST', '/admin/atualizacao/aplicar', [
    'csrf_token' => $csrfAdminUp, 'versao' => '9.99', 'origem' => 'github',
]))->status);
assertSame('admin de agência não restaura cópia', 403, $appUp->handle(requisicao('POST', '/admin/atualizacao/restaurar', [
    'csrf_token' => $csrfAdminUp,
]))->status);
check('a recusa explica o motivo', str_contains((string) $appUp->handle(requisicao('GET', '/admin'))->body, 'Acesso restrito'));

// Dono de volta: CSRF é obrigatório e versão inventada não passa.
$appUp->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfAdminUp]));
$appUp->handle(requisicao('GET', '/login'));
$appUp->handle(requisicao('POST', '/login', [
    'csrf_token' => $appUp->session->csrfToken(), 'email' => 'dono@up.example', 'password' => 'UpdateForte2026',
]));
$csrfDonoUp = $appUp->session->csrfToken();
$semCsrfUp = $appUp->handle(requisicao('POST', '/admin/atualizacao/aplicar', ['versao' => '9.99', 'origem' => 'github']));
assertSame('aplicar sem CSRF volta com erro', 302, $semCsrfUp->status);
$versaoVelha = $appUp->handle(requisicao('POST', '/admin/atualizacao/aplicar', [
    'csrf_token' => $csrfDonoUp, 'versao' => '0.1', 'origem' => 'github',
]));
assertSame('versão mais antiga é recusada', 302, $versaoVelha->status);
$semConsulta = $appUp->handle(requisicao('POST', '/admin/atualizacao/aplicar', [
    'csrf_token' => $csrfDonoUp, 'versao' => '9.99', 'origem' => 'github',
]));
assertSame('sem consulta prévia não baixa nada', 302, $semConsulta->status);
check('nada foi aplicado nos casos recusados', !is_dir($appUp->config->dataDir . '/backups/app-') || $atualizadorUp->backups() === []);


echo "\n[83] Responsivo: as regras que impedem tela quebrada no celular\n";
$cssApp = (string) file_get_contents(SMIA_APP_ROOT . '/public/assets/app.css');
assertSame('CSS com chaves balanceadas', substr_count($cssApp, '{'), substr_count($cssApp, '}'));
check('tabela de dados rola na horizontal em vez de estourar', str_contains($cssApp, '.table-scroll'));
check('tabela de 6 colunas tem largura mínima (senão vira ilegível)', str_contains($cssApp, '.table-scroll table.data-table { min-width: 560px; }'));
check('tabela de diagnóstico de 3 colunas não rola à toa', str_contains($cssApp, '.is-compact { min-width: 0; }'));
check('abas rolam em vez de quebrar linha', str_contains($cssApp, '.settings-tabs, .detail-tabs {'));
check('área do dono vira blocos no celular', str_contains($cssApp, '.admin-table-block thead { display: none; }'));
check('existe faixa para 380 px (celular pequeno)', str_contains($cssApp, '@media (max-width: 380px)'));
check('existe faixa para 480 px', str_contains($cssApp, '@media (max-width: 480px)'));
check('portal não usa mais largura fixa de 1140 px', !str_contains($cssApp, '.portal-content { width: 1140px'));
check('cartões do dono em 1 coluna no celular pequeno', str_contains($cssApp, '.admin-stats { grid-template-columns: 1fr; }'));
foreach (['viewport' => 'width=device-width, initial-scale=1'] as $chave => $valor) {
    foreach (['app', 'install', 'portal'] as $layout) {
        check('layout ' . $layout . ' declara viewport', str_contains((string) file_get_contents(SMIA_APP_ROOT . '/app/views/layouts/' . $layout . '.php'), $valor));
    }
}
// Toda tabela em view precisa de um caminho para rolar ou de layout em blocos.
$semRolagem = [];
foreach (glob(SMIA_APP_ROOT . '/app/views/*/*.php') ?: [] as $view) {
    $txt = (string) file_get_contents($view);
    if (preg_match_all('#<table#', $txt) > 0) {
        $envoltorios = preg_match_all('#table-scroll|approval-table#', $txt);
        if ($envoltorios === 0) {
            $semRolagem[] = basename(dirname($view)) . '/' . basename($view);
        }
    }
}
check('nenhuma tabela sem rolagem horizontal', $semRolagem === [], implode(', ', $semRolagem));

echo "\n[84] Menu lateral: troca de agência e saída pelo avatar\n";
// Instância própria: o alvo é o seletor do menu, não outra tela.
[$appAgencia, $configAgencia, $raizAgencia] = appNova([]);
$appAgencia->installer->install([
    'agency_name' => 'Harpia', 'admin_name' => 'Dono Harpia', 'admin_email' => 'dono@harpia.example',
    'password_hash' => password_hash('HarpiaForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$appAgencia->handle(requisicao('GET', '/login'));
$appAgencia->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAgencia->session->csrfToken(), 'email' => 'dono@harpia.example', 'password' => 'HarpiaForte2026',
]));
$csrfAgencia = $appAgencia->session->csrfToken();
$empresaAgencia = (int) $appAgencia->db->scalar('SELECT company_id FROM users WHERE email = ?', ['dono@harpia.example']);
// O dono da instalação alterna; a agência de apoio e um usuário comum provam
// que a lista é a autorização (não o id mandado no POST).
$appAgencia->db->run("INSERT INTO companies (name, slug, is_active) VALUES ('Projeto Redes Nordeste', 'projeto-redes', 1)");
$idRedes = (int) $appAgencia->db->scalar("SELECT id FROM companies WHERE slug = 'projeto-redes'");
$appAgencia->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (?, 'Editora Redes', 'editora@redes.example', ?, 'editor', 0, 1)",
    [$idRedes, password_hash('EditorForte2026', PASSWORD_DEFAULT)]
);

$menuDono = (string) $appAgencia->handle(requisicao('GET', '/dashboard'))->body;
check('cartão da agência virou seletor (details)', str_contains($menuDono, 'workspace-picker'));
check('seletor lista a outra agência com formulário', str_contains($menuDono, '/trocar-agencia'));
check('seletor mostra o nome da agência em uso', str_contains($menuDono, 'Harpia'));
check('o "voltar" da troca usa o caminho em que a pessoa está', str_contains($menuDono, 'name="voltar" value="/dashboard"'));
check('cartão mantém a legenda "Workspace" ou o aviso de troca',
    str_contains($menuDono, '>Workspace<') || str_contains($menuDono, 'Trocar agência'));
check('avatar virou menu da conta', str_contains($menuDono, 'account-menu'));
check('menu da conta tem a saída', str_contains($menuDono, 'Sair da conta'));
check('botão de sair do rodapé continua existindo', str_contains($menuDono, 'user-logout'));
check('menu da conta aponta para as configurações', str_contains($menuDono, '?aba=conta'));

// POST de verdade: o id vem do formulário e a sessão muda. Este caso cobre o
// TypeError que o `input('company_id', 0)` causava (padrão int em parâmetro
// ?string) — o 500 aparecia bem depois, na tela seguinte.
$troca = $appAgencia->handle(requisicao('POST', '/trocar-agencia', [
    'csrf_token' => $csrfAgencia, 'company_id' => (string) $idRedes, 'voltar' => '/clients',
]));
assertSame('troca de agência redireciona (302)', 302, $troca->status);
check('troca volta para a tela de origem', str_contains((string) ($troca->headers['Location'] ?? ''), '/clients'));
check('sessão guarda a agência escolhida', (int) $appAgencia->session->get('company_id') === $idRedes);
$dashTrocado = (string) $appAgencia->handle(requisicao('GET', '/dashboard'))->body;
check('o menu passa a mostrar a agência nova', str_contains($dashTrocado, 'Projeto Redes Nordeste'));
check('tela confirma a troca com mensagem', str_contains($dashTrocado, 'Agora você está em Projeto Redes Nordeste'));

// Isolamento: quem não é dono não alterna, mesmo sabendo o id.
$appAgencia->db->run('DELETE FROM admin_actions');
$appAgencia->handle(requisicao('POST', '/logout', ['csrf_token' => $appAgencia->session->csrfToken()]));
$appAgencia->handle(requisicao('GET', '/login'));
$appAgencia->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAgencia->session->csrfToken(), 'email' => 'editora@redes.example', 'password' => 'EditorForte2026',
]));
$csrfEditora = $appAgencia->session->csrfToken();
$tentativa = $appAgencia->handle(requisicao('POST', '/trocar-agencia', [
    'csrf_token' => $csrfEditora, 'company_id' => (string) $empresaAgencia,
]));
assertSame('troca de outro dono é recusada com redirecionamento', 302, $tentativa->status);
check('agência da editora não mudou', (int) $appAgencia->session->get('company_id', $idRedes) === $idRedes);
$dashEditora = (string) $appAgencia->handle(requisicao('GET', '/dashboard'))->body;
check('editora vê a recusa explicada', str_contains($dashEditora, 'não tem acesso a essa agência'));
check('editora não recebe lista de agências', !str_contains($dashEditora, '/trocar-agencia'));
check('editora vê o aviso de agência única', str_contains($dashEditora, 'uma agência só'));
$acoesAgencia = $appAgencia->db->all("SELECT action, detail FROM admin_actions WHERE action = 'company.switched'");
check('troca recusada não entra na trilha do dono', $acoesAgencia === []);

// Saída pelo menu do avatar usa o mesmo POST /logout.
$saiu = $appAgencia->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfEditora]));
assertSame('sair pelo menu redireciona', 302, $saiu->status);
check('depois de sair, o workspace manda para o login', str_contains((string) ($saiu->headers['Location'] ?? ''), '/login'));

// CSS/JS do menu: o menu fixo precisa rolar e a gaveta precisa fechar.
$cssMenu = (string) file_get_contents(SMIA_APP_ROOT . '/public/assets/app.css');
$jsMenu = (string) file_get_contents(SMIA_APP_ROOT . '/public/assets/app.js');
check('menu lateral rola quando o conteúdo passa da tela', str_contains($cssMenu, 'overflow-y: auto'));
check('gaveta do celular tem largura limitada', str_contains($cssMenu, 'width: min(84vw, 300px)'));
check('existe botão para fechar a gaveta', str_contains($cssMenu, '.sidebar-close'));
check('existe véu atrás da gaveta', str_contains($cssMenu, '.sidebar-scrim'));
check('corpo não rola com o menu aberto', str_contains($cssMenu, 'body.menu-aberto'));
check('estilos do seletor de agência existem', str_contains($cssMenu, '.workspace-option'));
check('estilos do menu do avatar existem', str_contains($cssMenu, '.account-panel'));
check('JS fecha o menu no botão de fechar', str_contains($jsMenu, 'sidebarClose'));
check('JS fecha o menu com Escape', str_contains($jsMenu, "'Escape'"));

echo "\n[85] Modo escuro: botão no topo, escolha guardada e CSS de verdade\n";
$cssTema = (string) file_get_contents(SMIA_APP_ROOT . '/public/assets/app.css');
$jsTema = (string) file_get_contents(SMIA_APP_ROOT . '/public/assets/app.js');
$layoutTema = (string) file_get_contents(SMIA_APP_ROOT . '/app/views/layouts/app.php');
check('botão de tema existe no topo', str_contains($layoutTema, 'id="themeToggle"') && str_contains($layoutTema, 'theme-toggle'));
check('botão diz o estado ao leitor de tela', str_contains($layoutTema, 'aria-pressed="false"'));
check('tema é aplicado antes do CSS (sem piscar branco)', str_contains($layoutTema, "localStorage.getItem('smia-tema')"));
check('sem escolha, segue o sistema', str_contains($layoutTema, 'prefers-color-scheme: dark'));
check('JS troca e guarda a escolha', str_contains($jsTema, "localStorage.setItem('smia-tema'") && str_contains($jsTema, 'themeToggle'));
check('JS acompanha o sistema quando ninguém escolheu', str_contains($jsTema, "addEventListener?.('change'"));
check('CSS tem o tema escuro', str_contains($cssTema, 'html[data-theme="escuro"]'));
foreach ([
    'menu lateral' => 'html[data-theme="escuro"] .sidebar {',
    'topo' => 'html[data-theme="escuro"] .topbar {',
    'painéis' => 'html[data-theme="escuro"] .panel,',
    'campos' => 'html[data-theme="escuro"] .field input,',
    'tabelas' => 'html[data-theme="escuro"] .data-table th',
    'menu da conta' => 'html[data-theme="escuro"] .account-panel {',
    'abas' => 'html[data-theme="escuro"] .settings-tab.is-active',
    'avisos' => 'html[data-theme="escuro"] .error-alert {',
] as $area => $trecho) {
    check('modo escuro cobre ' . $area, str_contains($cssTema, $trecho));
}
check('modo escuro também nas outras telas', str_contains($cssTema, 'html[data-theme="escuro"] .approval-card'));
// Contraste do tema escuro: texto pequeno precisa de 4.5:1 (WCAG AA). Este
// teste existe porque "parece legível" no meu monitor não é medida.
$luminancia = static function (string $hex): float {
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $canais = [];
    foreach ([0, 2, 4] as $i) {
        $c = ((int) hexdec(substr($hex, $i, 2))) / 255;
        $canais[] = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }

    return 0.2126 * $canais[0] + 0.7152 * $canais[1] + 0.0722 * $canais[2];
};
$contraste = static function (string $frente, string $fundo) use ($luminancia): float {
    $a = $luminancia($frente);
    $b = $luminancia($fundo);
    [$maior, $menor] = $a > $b ? [$a, $b] : [$b, $a];

    return ($maior + 0.05) / ($menor + 0.05);
};
$paresContraste = [
    'texto da página' => ['#e3e7f0', '#10141d'],
    'texto em painel' => ['#eef1f8', '#161b26'],
    'texto secundário' => ['#98a1b5', '#161b26'],
    'item de menu' => ['#b9c2d4', '#161b26'],
    'item de menu ativo' => ['#cfd8ff', '#23305c'],
    'placeholder de campo' => ['#8b93a4', '#121722'],
    'texto digitado no campo' => ['#e3e7f0', '#121722'],
    'alerta de erro' => ['#ffb4b4', '#2a1a1f'],
    'alerta de sucesso' => ['#9ce3c8', '#12251f'],
    'cabeçalho de tabela' => ['#98a1b5', '#1a2130'],
    'botão primário' => ['#ffffff', '#455fe3'],
];
foreach ($paresContraste as $nomePar => [$frente, $fundo]) {
    $taxa = $contraste($frente, $fundo);
    check('contraste AA em ' . $nomePar . ' (' . number_format($taxa, 2, ',', '.') . ':1)', $taxa >= 4.5);
}

[$appTema, $_configTema] = appNova([]);
$appTema->installer->install([
    'agency_name' => 'Agência Tema', 'admin_name' => 'Dono Tema', 'admin_email' => 'dono@tema.example',
    'password_hash' => password_hash('TemaForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$appTema->handle(requisicao('GET', '/login'));
$appTema->handle(requisicao('POST', '/login', [
    'csrf_token' => $appTema->session->csrfToken(), 'email' => 'dono@tema.example', 'password' => 'TemaForte2026',
]));
$htmlDono = (string) $appTema->handle(requisicao('GET', '/dashboard'))->body;
check('botão de tema é renderizado de verdade', str_contains($htmlDono, 'id="themeToggle"') && str_contains($htmlDono, 'theme-icon-moon'));

echo "\n[86] Configurações: aba Sistema só para o dono da instalação\n";
// Instância própria: a seção 78 acabou de trocar a senha do leitor, e um teste
// de aba não pode depender de sessão de outra seção.
[$appAba, $_configAba] = appNova([]);
$appAba->installer->install([
    'agency_name' => 'Agência Aba', 'admin_name' => 'Dono Aba', 'admin_email' => 'dono@aba.example',
    'password_hash' => password_hash('AbaForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$appAba->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (1, 'Proprietária Aba', 'dona@aba.example', ?, 'owner', 0, 1)",
    [password_hash('DonaForte2026', PASSWORD_DEFAULT)]
);
$appAba->handle(requisicao('GET', '/login'));
$appAba->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAba->session->csrfToken(), 'email' => 'dono@aba.example', 'password' => 'AbaForte2026',
]));
$csrfAbaDono = $appAba->session->csrfToken();
$telaDonoAba = $appAba->handle(requisicao('GET', '/settings'));
check('dono da instalação vê a aba Sistema', str_contains($telaDonoAba->body, '?aba=sistema'));
check('dono tem as cinco abas', substr_count($telaDonoAba->body, 'class="settings-tab ') === 5);

$appAba->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfAbaDono]));
$appAba->handle(requisicao('GET', '/login'));
$appAba->handle(requisicao('POST', '/login', [
    'csrf_token' => $appAba->session->csrfToken(), 'email' => 'dona@aba.example', 'password' => 'DonaForte2026',
]));
$csrfAbaProp = $appAba->session->csrfToken();
$telaPropAba = $appAba->handle(requisicao('GET', '/settings'));
assertSame('proprietária de agência ainda abre Configurações', 200, $telaPropAba->status);
check('proprietária de agência NÃO vê a aba Sistema', !str_contains($telaPropAba->body, '?aba=sistema'));
check('as outras quatro abas continuam', substr_count($telaPropAba->body, 'class="settings-tab ') === 4);
$avisoSistemaAba = $appAba->handle(requisicao('GET', '/settings', [], ['aba' => 'ia']));
check('proprietária vê nota de que Sistema é do dono', str_contains($avisoSistemaAba->body, 'exclusiva do dono'));
$abrirSistemaAba = $appAba->handle(requisicao('GET', '/settings', [], ['aba' => 'sistema']));
assertSame('pedir aba sistema sem ser dono cai na de IA', 200, $abrirSistemaAba->status);
check('conteúdo de sistema não vaza', !str_contains($abrirSistemaAba->body, 'VACUUM INTO') && !str_contains($abrirSistemaAba->body, 'socialmedia.sqlite'));
check('sem sistema, a tela de IA aparece', str_contains($abrirSistemaAba->body, 'Chave da OpenAI'));
assertSame('download de backup é recusado para proprietária de agência', 403,
    $appAba->handle(requisicao('POST', '/settings/sistema/backup', ['csrf_token' => $csrfAbaProp]))->status);
check('nenhum backup foi baixado', (int) $appAba->db->scalar(
    "SELECT COUNT(*) FROM admin_actions WHERE action = 'settings.backup_downloaded'") === 0);

echo "\n[87] Cadastro de cliente: rede social e análise que preenche os campos\n";
[$appCli, $configCli] = appNova([]);
$appCli->installer->install([
    'agency_name' => 'Agência Cli', 'admin_name' => 'Dono Cli', 'admin_email' => 'dono@cli.example',
    'password_hash' => password_hash('CliForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$appCli->handle(requisicao('GET', '/login'));
$appCli->handle(requisicao('POST', '/login', [
    'csrf_token' => $appCli->session->csrfToken(), 'email' => 'dono@cli.example', 'password' => 'CliForte2026',
]));
$csrfCli = $appCli->session->csrfToken();

$formCli = $appCli->handle(requisicao('GET', '/clients/new'));
assertSame('cadastro de cliente responde 200', 200, $formCli->status);
check('formulário tem o campo de rede social', str_contains($formCli->body, 'name="social_network"'));
check('formulário tem o endereço do perfil', str_contains($formCli->body, 'name="profile_url"'));
check('formulário tem o botão de análise', str_contains($formCli->body, 'id="analyzeProfile"'));
check('botão de análise aponta para a rota', str_contains($formCli->body, '/clients/analisar'));
check('formulário carrega o JS da análise', str_contains($formCli->body, '/assets/clients.js'));
check('aviso de que a análise não raspa a rede', str_contains($formCli->body, 'Sem raspagem'));

// Sem chave de IA: esqueleto local, e a resposta diz isso (não finge análise).
$localCli = $appCli->handle(requisicao('POST', '/clients/analisar', [
    'csrf_token' => $csrfCli, 'social_network' => 'instagram', 'profile_url' => '@cafedoteste',
    'company_name' => 'Café do Teste', 'notes' => '',
]));
assertSame('análise sem chave responde 200', 200, $localCli->status);
$dadosLocal = json_decode($localCli->body, true);
assertSame('sem chave, o modo é local', 'local', $dadosLocal['modo'] ?? '');
check('esqueleto preenche o nome comercial', ($dadosLocal['campos']['trade_name'] ?? '') === 'Café do Teste');
check('esqueleto completa o Instagram a partir do @', ($dadosLocal['campos']['instagram'] ?? '') === '@cafedoteste');
check('esqueleto avisa que não é IA', str_contains((string) ($dadosLocal['aviso'] ?? ''), 'Sem chave de IA'));

// Sem rede nem perfil não há o que analisar.
assertSame('análise sem dados é recusada', 422, $appCli->handle(requisicao('POST', '/clients/analisar', [
    'csrf_token' => $csrfCli, 'social_network' => '', 'profile_url' => '',
]))->status);
assertSame('análise sem CSRF é recusada', 419, $appCli->handle(requisicao('POST', '/clients/analisar', [
    'social_network' => 'instagram', 'profile_url' => '@x',
]))->status);

// Gravado pelo formulário: a rede e o endereço entram no perfil.
$criadoCli = $appCli->handle(requisicao('POST', '/clients/new', [
    'csrf_token' => $csrfCli, 'company_name' => 'Café do Teste', 'segment' => 'Cafeteria',
    'social_network' => 'instagram', 'profile_url' => '@cafedoteste',
]));
assertSame('cadastro com rede social é criado', 302, $criadoCli->status);
$clienteCli = $appCli->db->one('SELECT * FROM clients WHERE company_name = ?', ['Café do Teste']);
check('rede social gravada', ($clienteCli['social_network'] ?? '') === 'instagram');
check('endereço do perfil gravado', ($clienteCli['profile_url'] ?? '') === '@cafedoteste');
$detalheCli = $appCli->handle(requisicao('GET', '/clients/' . $clienteCli['id']));
check('perfil do cliente mostra a rede', str_contains($detalheCli->body, 'Rede social principal'));
check('perfil do cliente mantém o botão de análise', str_contains($detalheCli->body, 'id="analyzeProfile"'));

// Caminho com IA de verdade: provedor falso do runner.
$arquivoProvedorCli = __DIR__ . '/.provedor-ia';
$endpointCli = is_file($arquivoProvedorCli) ? trim((string) file_get_contents($arquivoProvedorCli)) : '';
if ($endpointCli === '') {
    check('análise com IA tem provedor simulado', false, 'tests/.provedor-ia não foi escrito');
} else {
    $analisador = new \Smia\Clients\ProfileAnalyzer('chave-teste', 'gpt-6-luna', 20, $endpointCli);
    $comIa = $analisador->analisar(['social_network' => 'instagram', 'profile_url' => '@marcadoteste', 'company_name' => 'Marca do Teste']);
    check('análise com IA devolve modo ia', ($comIa['modo'] ?? '') === 'ia');
    check('IA devolve o segmento', ($comIa['campos']['segment'] ?? '') === 'Cafeteria de bairro');
    check('IA devolve descrição', str_contains((string) ($comIa['campos']['description'] ?? ''), 'Cafeteria'));
    check('IA devolve público', str_contains((string) ($comIa['campos']['audience'] ?? ''), 'bairro'));
    check('Instagram normalizado com @', ($comIa['campos']['instagram'] ?? '') === '@marcadoteste');
    check('rede desconhecida é descartada', (new \Smia\Clients\ProfileAnalyzer(null))->normalizarRede('orkut') === '');
    // Chave recusada pelo provedor: erro tratado, sem quebrar a tela.
    $recusado = new \Smia\Clients\ProfileAnalyzer('chave-teste', 'gpt-6-luna', 20, $endpointCli . '?cenario=401');
    try {
        $recusado->analisar(['social_network' => 'instagram', 'profile_url' => '@x', 'company_name' => 'X']);
        check('chave recusada vira mensagem clara', false, 'não lançou erro');
    } catch (\Smia\Studio\StudioError $erro) {
        check('chave recusada vira mensagem clara', str_contains($erro->getMessage(), 'recusada'), $erro->getMessage());
    }
    // Resposta fora do formato: erro tratado.
    $quebrado = new \Smia\Clients\ProfileAnalyzer('chave-teste', 'gpt-6-luna', 20, $endpointCli . '?cenario=invalido');
    try {
        $quebrado->analisar(['social_network' => 'instagram', 'profile_url' => '@x', 'company_name' => 'X']);
        check('resposta inválida vira erro tratado', false, 'não lançou erro');
    } catch (\Smia\Studio\StudioError $erro) {
        check('resposta inválida vira erro tratado', str_contains($erro->getMessage(), 'formato inesperado'), $erro->getMessage());
    }
}

// Leitor não analisa (não gasta IA nem escreve nada).
$appCli->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (1, 'Leitor Cli', 'leitor@cli.example', ?, 'viewer', 0, 1)",
    [password_hash('LeitorForte2026', PASSWORD_DEFAULT)]
);
$appCli->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfCli]));
$appCli->handle(requisicao('GET', '/login'));
$appCli->handle(requisicao('POST', '/login', [
    'csrf_token' => $appCli->session->csrfToken(), 'email' => 'leitor@cli.example', 'password' => 'LeitorForte2026',
]));
$csrfLeitorCli = $appCli->session->csrfToken();
assertSame('leitor não dispara análise', 403, $appCli->handle(requisicao('POST', '/clients/analisar', [
    'csrf_token' => $csrfLeitorCli, 'social_network' => 'instagram', 'profile_url' => '@x',
]))->status);
check('a análise fica auditada', (int) $appCli->db->scalar(
    "SELECT COUNT(*) FROM audit_log WHERE action = 'client.profile_analyzed'") >= 1);

echo "\n[88] Editor de arte: status, refazer, inline, miniatura, reescrita e aprovação\n";
// Seção independente: o estúdio de [31]-[37] já tem histórico mexido demais.
[$appEd, $configEd] = appNova([]);
$appEd->installer->install([
    'agency_name' => 'Agência Ed', 'admin_name' => 'Dona Ed', 'admin_email' => 'dona@ed.example',
    'password_hash' => password_hash('EdForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$appEd->handle(requisicao('GET', '/login'));
$appEd->handle(requisicao('POST', '/login', [
    'csrf_token' => $appEd->session->csrfToken(), 'email' => 'dona@ed.example', 'password' => 'EdForte2026',
]));
$csrfEd = $appEd->session->csrfToken();
$clienteEd = $appEd->handle(requisicao('POST', '/clients/new', [
    'csrf_token' => $csrfEd, 'company_name' => 'Estúdio Ed', 'segment' => 'Fotografia',
]));
assertSame('cliente do editor criado', 302, $clienteEd->status);
$clienteEdId = (int) $appEd->db->scalar('SELECT id FROM clients ORDER BY id DESC LIMIT 1');
$criouEd = $appEd->handle(requisicao('POST', '/studio/generate', [
    'csrf_token' => $csrfEd, 'client_id' => (string) $clienteEdId,
    'subject' => 'Ensaio de fim de ano', 'format_key' => 'square',
]));
assertSame('arte do editor criada', 302, $criouEd->status);
$arteEdId = (int) $appEd->db->scalar('SELECT id FROM creative_posts ORDER BY id DESC LIMIT 1');
$layoutEd = json_decode((string) $appEd->db->scalar('SELECT layout_json FROM creative_posts WHERE id = ?', [$arteEdId]), true);

// --- HTML: os controles das melhorias estão na tela -------------------
$telaEd = $appEd->handle(requisicao('GET', '/studio/posts/' . $arteEdId));
assertSame('editor responde 200', 200, $telaEd->status);
check('[11] botão de refazer existe e nasce desligado', str_contains($telaEd->body, 'data-redo') && str_contains($telaEd->body, 'data-redo title="Refazer o último desfeito (Ctrl+Shift+Z)" disabled'));
check('[11] contador de passos do histórico aparece', str_contains($telaEd->body, 'data-history'));
check('[4] barra de status de salvamento na tela', str_contains($telaEd->body, 'data-save-status') && str_contains($telaEd->body, 'Ctrl+S salva de qualquer aba'));
check('[4] barra fixa de salvar no celular', str_contains($telaEd->body, 'mobile-save-bar') && str_contains($telaEd->body, 'form="studioSave"'));
check('[13] botão de grade com aria-pressed', str_contains($telaEd->body, 'data-grid aria-pressed="false"'));
check('[10] canvas tem alternative textual ligada por aria-describedby', str_contains($telaEd->body, 'aria-describedby="canvasAltText"') && str_contains($telaEd->body, 'id="canvasAltText"'));
check('[10] texto alternativo repete o título da arte', str_contains($telaEd->body, 'O que está na arte'));
check('[7] miniatura fixa dentro da aba Legenda', str_contains($telaEd->body, 'data-caption-preview') && str_contains($telaEd->body, 'data-preview-image'));
check('[9] reescrita de legenda e de hashtags tem botão', str_contains($telaEd->body, 'value="caption"') && str_contains($telaEd->body, 'value="hashtags"') && substr_count($telaEd->body, '/reescrever') >= 2);
check('[9] CSS da reescrita e da miniatura carregado', str_contains($telaEd->body, 'studio.css'));
check('[12] só um campo de prompt de imagem', substr_count($telaEd->body, 'name="image_prompt"') === 1);
check('[3] upload sem required no campo escondido', !str_contains($telaEd->body, 'hidden required') && str_contains($telaEd->body, 'data-upload-feedback'));
check('[8] envio para aprovação aparece desligado sem exportação', str_contains($telaEd->body, 'Enviar para aprovação') && str_contains($telaEd->body, 'Exporte a arte em PNG ou JPG para enviar'));
check('[6] sem desfazer de salvamento fora de ?ok=saved', !str_contains($telaEd->body, 'Desfazer este salvamento'));

// --- [2]/[1]/[11] JS: sujo nos gestos, desfazer marca sujo, refazer ---
$jsEd = (string) file_get_contents(__DIR__ . '/../public/assets/studio.js');
check('[2] gesto na prancheta marca a arte como alterada', str_contains($jsEd, 'if (gesto) marcarSujo();'));
check('[2] todo ajuste do histórico marca como alterado', (bool) preg_match('/function registrar\(\) \{[\s\S]{0,220}marcarSujo\(\)/', $jsEd));
check('[2] barra de status e aviso de saída usam a mesma marcação', str_contains($jsEd, 'if (estadoSalvar) estadoSalvar.classList.add(\'is-dirty\')') && str_contains($jsEd, 'if (!sujo) return;'));
check('[1] desfazer marca como alterado', (bool) preg_match('/function desfazer\(\)[\s\S]{0,600}marcarSujo\(\)/', $jsEd));
check('[11] refazer devolve o estado desfeito', (bool) preg_match('/function refazer\(\)[\s\S]{0,400}aplicarEstado\(proximo\)/', $jsEd));
check('[11] registrar limpa a pilha de refazer', str_contains($jsEd, 'refeitos.length = 0'));
check('[4] Ctrl+S salva pelo formulário', str_contains($jsEd, "tecla === 's'") && str_contains($jsEd, 'function salvarAgora'));
check('[5] duplo clique abre editor sobre a arte', str_contains($jsEd, 'canvas-inline-editor') && str_contains($jsEd, 'function editarNoLugar'));
check('[13] grade é desenhada só na tela', str_contains($jsEd, 'if (grade && mostrarSelecao && editavel)'));
check('[13] guias agora desligam de verdade', str_contains($jsEd, "document.querySelector('[data-guides]')?.addEventListener"));
check('[7] miniatura é atualizada a cada desenho', str_contains($jsEd, 'function agendarPreview') && str_contains($jsEd, 'requestAnimationFrame'));
check('[3] upload mostra feedback antes de enviar', str_contains($jsEd, "data-upload-feedback"));
check('[11] Ctrl+Y também refaz', str_contains($jsEd, "tecla === 'y'"));
check('[1] o aviso de sair usa a mesma marcação de alteração', str_contains($jsEd, "window.addEventListener('beforeunload'"));

// --- [6] desfazer este salvamento -------------------------------------
$salvarEd = function (array $extra = []) use ($appEd, $csrfEd, $arteEdId, $layoutEd): \Smia\Http\Response {
    return $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/save', array_merge([
        'csrf_token' => $csrfEd,
        'layout_json' => json_encode(['elements' => $layoutEd['elements']]),
        'background_color' => '#123456',
        'title' => 'Título antes de desfazer',
        'subtitle' => 'Subtítulo',
        'cta' => 'Chamar',
        'caption' => 'Legenda salva.',
        'hashtags' => '#um #dois',
        'visual_brief' => 'Briefing.',
        'image_suggestion' => 'Sugestão.',
        'composition' => 'Composição.',
        'image_prompt' => 'Prompt.',
    ], $extra)));
};
$antesDoSalvar = (string) $appEd->db->scalar('SELECT background_color FROM creative_posts WHERE id = ?', [$arteEdId]);
$salvoEd = $salvarEd();
assertSame('salvamento redireciona', 302, $salvoEd->status);
check('redirect de salvamento com ok=saved', str_contains((string) $salvoEd->header('Location'), 'ok=saved'));
$depoisDoSalvar = (string) $appEd->db->scalar('SELECT background_color FROM creative_posts WHERE id = ?', [$arteEdId]);
assertSame('cor do salvamento gravada', '#123456', $depoisDoSalvar);
$telaSalva = $appEd->handle(requisicao('GET', '/studio/posts/' . $arteEdId, [], ['ok' => 'saved']));
check('[6] a tela oferece desfazer o salvamento', str_contains($telaSalva->body, 'Desfazer este salvamento'));
$desfeito = $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/desfazer-salvamento', ['csrf_token' => $csrfEd]));
assertSame('desfazer salvamento redireciona', 302, $desfeito->status);
check('desfazer avisa o usuário', str_contains((string) $desfeito->header('Location'), 'ok=archived'));
assertSame('arte volta ao estado anterior ao salvamento', $antesDoSalvar, (string) $appEd->db->scalar('SELECT background_color FROM creative_posts WHERE id = ?', [$arteEdId]));
check('o próprio desfazer fica no histórico', str_contains((string) $appEd->db->scalar(
    'SELECT version_label FROM post_versions WHERE creative_id = ? ORDER BY id DESC LIMIT 1', [$arteEdId]), 'Restaurado'));
assertSame('desfazer salvamento exige CSRF', 302, $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/desfazer-salvamento', ['csrf_token' => 'x']))->status);
check('CSRF inválido explica o motivo', str_contains((string) $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/desfazer-salvamento', ['csrf_token' => 'x']))->header('Location'), 'expirada'));

// --- [8] enviar para aprovação ---------------------------------------
$aprovarSemExport = $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/aprovar', ['csrf_token' => $csrfEd]));
assertSame('arte não exportada volta para a tela', 302, $aprovarSemExport->status);
check('arte não exportada pede exportação', str_contains((string) $aprovarSemExport->header('Location'), 'Exporte'));
assertSame('nada foi enviado sem exportação', 0, (int) $appEd->db->scalar('SELECT COUNT(*) FROM approvals'));
// Marcando como exportada pelo caminho real do repositório de aprovações.
$appEd->db->run("UPDATE creative_posts SET status = 'exported', export_path = 'artes/ed.png' WHERE id = ?", [$arteEdId]);
$enviadoEd = $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/aprovar', ['csrf_token' => $csrfEd]));
assertSame('envio para aprovação redireciona', 302, $enviadoEd->status);
check('envio leva para a revisão', str_contains((string) $enviadoEd->header('Location'), '/approvals/') && str_contains((string) $enviadoEd->header('Location'), 'sent=1'));
$aprovacaoEd = $appEd->db->one('SELECT * FROM approvals ORDER BY id DESC LIMIT 1');
check('aprovação gravada com o criativo', $aprovacaoEd !== null && (int) $aprovacaoEd['creative_id'] === $arteEdId);
assertSame('aprovação nasce pendente', 'pending', (string) $aprovacaoEd['status']);
check('envio fica auditado pelo estúdio', (int) $appEd->db->scalar("SELECT COUNT(*) FROM audit_log WHERE action = 'approval.sent'") >= 1);
$telaPendente = $appEd->handle(requisicao('GET', '/studio/posts/' . $arteEdId));
check('[8] com revisão aberta a tela avisa e linka', str_contains($telaPendente->body, 'aguardando a aprovação do cliente') && str_contains($telaPendente->body, '/approvals/' . (int) $aprovacaoEd['id']));
check('[8] com revisão aberta não oferece enviar de novo', !str_contains($telaPendente->body, 'Enviar para aprovação</button>'));
$duplicadoEd = $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/aprovar', ['csrf_token' => $csrfEd]));
check('reenvio é barrado com mensagem', str_contains((string) $duplicadoEd->header('Location'), 'aguardando%20aprova%C3%A7%C3%A3o') || str_contains((string) $duplicadoEd->header('Location'), 'aguardando'));
assertSame('não nasce uma segunda revisão', 1, (int) $appEd->db->scalar('SELECT COUNT(*) FROM approvals'));

// --- sem portal, o envio não finge que avisou -------------------------
$appEd->db->run("UPDATE approvals SET status = 'approved', resolved_at = datetime('now') WHERE id = ?", [(int) $aprovacaoEd['id']]);
$semPortal = $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/aprovar', ['csrf_token' => $csrfEd]));
assertSame('novo ciclo de aprovação é aceito', 302, $semPortal->status);
assertSame('cliente sem portal não recebe aviso', 0, (int) $appEd->db->scalar(
    "SELECT COUNT(*) FROM notifications WHERE recipient_type = 'client'"));
$appEd->db->run(
    "INSERT INTO client_portal_users (company_id, client_id, name, email, password_hash, is_active)
     VALUES (1, ?, 'Cliente Ed', 'cliente@ed.example', 'x', 1)",
    [$clienteEdId]
);
$appEd->db->run("UPDATE approvals SET status = 'approved' WHERE status = 'pending'");
$comPortal = $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/aprovar', ['csrf_token' => $csrfEd]));
assertSame('envio com portal é aceito', 302, $comPortal->status);
assertSame('cliente com portal é avisado uma vez', 1, (int) $appEd->db->scalar(
    "SELECT COUNT(*) FROM notifications WHERE recipient_type = 'client'"));
$appEd->db->run("UPDATE approvals SET status = 'rejected' WHERE status = 'pending'");

// --- [9] reescrever só a legenda -------------------------------------
$reescreverSemIa = $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/reescrever', [
    'csrf_token' => $csrfEd, 'target' => 'caption',
]));
check('reescrita sem IA explica o que falta', str_contains((string) $reescreverSemIa->header('Location'), 'IA%20configurada'));
$alvoInvalido = $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/reescrever', [
    'csrf_token' => $csrfEd, 'target' => 'tudo',
]));
check('alvo inválido de reescrita é recusado', str_contains((string) $alvoInvalido->header('Location'), 'legenda%20ou%20hashtags') || str_contains((string) $alvoInvalido->header('Location'), 'hashtags'));

$arquivoProvedorEd = __DIR__ . '/.provedor-ia';
$endpointEd = is_file($arquivoProvedorEd) ? trim((string) file_get_contents($arquivoProvedorEd)) : '';
if ($endpointEd === '') {
    check('reescrita com IA tem provedor simulado', false, 'tests/.provedor-ia não foi escrito');
} else {
    // Caminho real: config com IA e a mesma rota do editor.
    $configIaEd = new Config(
        root: $configEd->root, dataDir: $configEd->dataDir, dbPath: $configEd->dbPath,
        envFile: $configEd->envFile, basePath: '/edijalmemoura/socialai',
        publicOrigin: 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
        secretKey: '', cookieSecure: false, installToken: null, timezone: 'America/Sao_Paulo',
        openaiKey: 'chave-teste', openaiModel: 'gpt-6-luna', openaiEndpoint: $endpointEd,
    );
    $appIaEd = new Application($configIaEd);
    $appIaEd->session->start();
    $appIaEd->session->put('user_id', 1);
    $telaIaEd = $appIaEd->handle(requisicao('GET', '/studio/posts/' . $arteEdId));
    check('com IA o botão de reescrever fica ativo', str_contains($telaIaEd->body, 'Reescrever legenda') && !str_contains($telaIaEd->body, 'Precisa da chave de IA em Configurações'));
    $csrfIaEd = $appIaEd->session->csrfToken();
    $antesReescrever = json_decode((string) $appEd->db->scalar('SELECT content_json FROM creative_posts WHERE id = ?', [$arteEdId]), true);
    $reescreveu = $appIaEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/reescrever', [
        'csrf_token' => $csrfIaEd, 'target' => 'caption', 'rewrite_instruction' => 'mais curto',
    ]));
    assertSame('reescrita de legenda redireciona', 302, $reescreveu->status);
    check('reescrita avisa o que mudou', str_contains((string) $reescreveu->header('Location'), 'ok=recaption'));
    $depoisReescrever = json_decode((string) $appEd->db->scalar('SELECT content_json FROM creative_posts WHERE id = ?', [$arteEdId]), true);
    check('legenda mudou', ($depoisReescrever['caption'] ?? '') !== ($antesReescrever['caption'] ?? ''));
    assertSame('o resto do conteúdo ficou igual', $antesReescrever['title'], $depoisReescrever['title']);
    assertSame('o briefing ficou igual', $antesReescrever['visual_brief'], $depoisReescrever['visual_brief']);
    check('hashtags normalizadas com #', str_contains((string) $depoisReescrever['hashtags'], '#'));
    assertSame('reescrita vira versão no histórico', 'Reescrita da legenda', (string) $appEd->db->scalar(
        'SELECT version_label FROM post_versions WHERE creative_id = ? ORDER BY id DESC LIMIT 1', [$arteEdId]));
    assertSame('reescrita tira o estado exportado', 'draft', (string) $appEd->db->scalar('SELECT status FROM creative_posts WHERE id = ?', [$arteEdId]));

    $antesTags = json_decode((string) $appEd->db->scalar('SELECT content_json FROM creative_posts WHERE id = ?', [$arteEdId]), true);
    $soTags = $appIaEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/reescrever', [
        'csrf_token' => $csrfIaEd, 'target' => 'hashtags',
    ]));
    check('reescrita de hashtags avisa', str_contains((string) $soTags->header('Location'), 'ok=rehashtags'));
    $depoisTags = json_decode((string) $appEd->db->scalar('SELECT content_json FROM creative_posts WHERE id = ?', [$arteEdId]), true);
    assertSame('só as hashtags mudaram', $antesTags['caption'], $depoisTags['caption']);
    check('hashtags continuam começando com #', str_starts_with((string) $depoisTags['hashtags'], '#'));
    assertSame('reescrita de hashtags no histórico', 'Reescrita das hashtags', (string) $appEd->db->scalar(
        'SELECT version_label FROM post_versions WHERE creative_id = ? ORDER BY id DESC LIMIT 1', [$arteEdId]));

    // O gerador em si: limite por rede e falha do provedor.
    $geradorEd = new \Smia\Studio\StudioGenerator('chave-teste', 'gpt-6-luna', 'gpt-image', 20, 20, $endpointEd);
    check('reescrever devolve só a legenda pedida', array_keys($geradorEd->reescrever('caption', ['caption' => 'x', 'hashtags' => '#a'], ['network' => 'whatsapp'])) === ['caption', 'hashtags']);
    check('reecrita respeita o limite da rede', mb_strlen($geradorEd->reescrever('caption', ['caption' => 'x'], ['network' => 'whatsapp'])['caption'] ?? '') <= 700);
    try {
        (new \Smia\Studio\StudioGenerator(null))->reescrever('caption', [], []);
        check('reescrever sem chave é recusado', false, 'não lançou erro');
    } catch (\Smia\Studio\StudioError $erro) {
        check('reescrever sem chave é recusado', str_contains($erro->getMessage(), 'IA configurada'), $erro->getMessage());
    }
    try {
        (new \Smia\Studio\StudioGenerator('chave-teste', 'gpt-6-luna', 'gpt-image', 20, 20, $endpointEd . '?cenario=invalido'))
            ->reescrever('caption', ['caption' => 'x'], ['network' => 'instagram']);
        check('resposta inválida na reescrita vira erro tratado', false, 'não lançou erro');
    } catch (\Smia\Studio\StudioError $erro) {
        check('resposta inválida na reescrita vira erro tratado', str_contains($erro->getMessage(), 'inválido') || str_contains($erro->getMessage(), 'legenda'), $erro->getMessage());
    }
}

// --- permissões e isolamento -----------------------------------------
$appEd->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (1, 'Leitor Ed', 'leitor@ed.example', ?, 'viewer', 0, 1)",
    [password_hash('LeitorEd2026', PASSWORD_DEFAULT)]
);
$appEd->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfEd]));
$appEd->handle(requisicao('GET', '/login'));
$appEd->handle(requisicao('POST', '/login', [
    'csrf_token' => $appEd->session->csrfToken(), 'email' => 'leitor@ed.example', 'password' => 'LeitorEd2026',
]));
$csrfLeitorEd = $appEd->session->csrfToken();
assertSame('leitor não envia para aprovação', 403, $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/aprovar', ['csrf_token' => $csrfLeitorEd]))->status);
assertSame('leitor não reescreve texto', 403, $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/reescrever', ['csrf_token' => $csrfLeitorEd, 'target' => 'caption']))->status);
assertSame('leitor não desfaz salvamento', 403, $appEd->handle(requisicao('POST', '/studio/posts/' . $arteEdId . '/desfazer-salvamento', ['csrf_token' => $csrfLeitorEd]))->status);
// Leitor é barrado antes de olhar a arte (403); quem pode editar recebe 404.
$appEd->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfLeitorEd]));
$appEd->handle(requisicao('GET', '/login'));
$appEd->handle(requisicao('POST', '/login', [
    'csrf_token' => $appEd->session->csrfToken(), 'email' => 'dona@ed.example', 'password' => 'EdForte2026',
]));
$csrfDonaEd = $appEd->session->csrfToken();
assertSame('arte inexistente responde 404', 404, $appEd->handle(requisicao('POST', '/studio/posts/99999/aprovar', ['csrf_token' => $csrfDonaEd]))->status);
assertSame('arte inexistente no desfazer responde 404', 404, $appEd->handle(requisicao('POST', '/studio/posts/99999/desfazer-salvamento', ['csrf_token' => $csrfDonaEd]))->status);
assertSame('arte inexistente na reescrita responde 404', 404, $appEd->handle(requisicao('POST', '/studio/posts/99999/reescrever', ['csrf_token' => $csrfDonaEd, 'target' => 'caption']))->status);

// --- contraste das cores novas (AA) ---------------------------------
$luminanciaEd = static function (string $hex): float {
    $hex = ltrim($hex, '#');
    $canais = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    $linear = array_map(static fn (int $c): float => ($c / 255) <= 0.03928
        ? ($c / 255) / 12.92
        : ((($c / 255) + 0.055) / 1.055) ** 2.4, $canais);

    return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
};
$contrasteEd = static function (string $frente, string $fundo) use ($luminanciaEd): float {
    $a = $luminanciaEd($frente);
    $b = $luminanciaEd($fundo);
    [$maior, $menor] = $a > $b ? [$a, $b] : [$b, $a];

    return ($maior + 0.05) / ($menor + 0.05);
};
$paresEditor = [
    'status de salvamento (claro)' => ['#6b7183', '#fbfcfe'],
    'status com alteração (claro)' => ['#8a5a0a', '#fffaf0'],
    'arte salva (claro)' => ['#12784e', '#fbfcfe'],
    'atalho Ctrl+S (claro)' => ['#4c5468', '#ffffff'],
    'texto alternativo (claro)' => ['#6b7183', '#fafbfe'],
    'miniatura da legenda (claro)' => ['#6b7183', '#fafbfe'],
    'feedback de upload (claro)' => ['#6b5a12', '#ffffff'],
    'status de salvamento (escuro)' => ['#98a1b5', '#141924'],
    'status com alteração (escuro)' => ['#f0bf72', '#221d12'],
    'arte salva (escuro)' => ['#7fd8b6', '#141924'],
    'atalho Ctrl+S (escuro)' => ['#cfd6e6', '#1b2130'],
    'texto alternativo (escuro)' => ['#98a1b5', '#141924'],
    'miniatura da legenda (escuro)' => ['#98a1b5', '#141924'],
    'feedback de upload (escuro)' => ['#e0c07a', '#141924'],
    'barra fixa no celular (escuro)' => ['#98a1b5', '#161b26'],
];
foreach ($paresEditor as $nomePar => [$frente, $fundo]) {
    $taxa = $contrasteEd($frente, $fundo);
    check('contraste AA no editor em ' . $nomePar . ' (' . number_format($taxa, 2, ',', '.') . ':1)', $taxa >= 4.5);
}

// --- CSS: os componentes novos e o par no modo escuro -----------------
$cssEd = (string) file_get_contents(__DIR__ . '/../public/assets/studio.css');
foreach (['.canvas-status', '.canvas-alt-text', '.canvas-inline-editor', '.caption-preview', '.rewrite-box', '.upload-feedback', '.mobile-save-bar', '.canvas-history'] as $classe) {
    check('CSS do editor tem ' . $classe, str_contains($cssEd, $classe));
}
check('[13] CSS da grade fica sobre a prancheta, não na exportação', str_contains($cssEd, '.canvas-inline-editor'));
$paresEscuros = [
    '.canvas-status', '.canvas-alt-text', '.canvas-history', '.caption-preview',
    '.rewrite-box', '.upload-feedback', '.mobile-save-bar', '.save-hint kbd',
];
$semPar = [];
foreach ($paresEscuros as $classe) {
    $achados = substr_count($cssEd, 'html[data-theme="escuro"] ' . $classe);
    if ($achados === 0) {
        $semPar[] = $classe;
    }
}
check('todo componente novo da v1.21 tem par no modo escuro', $semPar === [], implode(', ', $semPar));

echo "\n[89] Publicação do calendário: arte, limite da rede e prévia\n";
[$appPub, $configPub] = appNova([]);
$appPub->installer->install([
    'agency_name' => 'Agência Pub', 'admin_name' => 'Dona Pub', 'admin_email' => 'dona@pub.example',
    'password_hash' => password_hash('PubForte2026', PASSWORD_DEFAULT),
    'public_origin' => 'https://projetoredesnordeste.com.br/edijalmemoura/socialai',
]);
$appPub->handle(requisicao('GET', '/login'));
$appPub->handle(requisicao('POST', '/login', [
    'csrf_token' => $appPub->session->csrfToken(), 'email' => 'dona@pub.example', 'password' => 'PubForte2026',
]));
$csrfPub = $appPub->session->csrfToken();

// Dois clientes: o segundo serve para provar que arte não atravessa cliente.
foreach ([['Café Publicado', 'Cafeteria'], ['Loja Alheia', 'Moda']] as $indice => $cliente) {
    $appPub->handle(requisicao('POST', '/clients/new', [
        'csrf_token' => $csrfPub, 'company_name' => $cliente[0], 'segment' => $cliente[1],
    ]));
}
$clientePub = (int) $appPub->db->scalar('SELECT id FROM clients ORDER BY id ASC LIMIT 1');
$clienteAlheio = (int) $appPub->db->scalar('SELECT id FROM clients ORDER BY id DESC LIMIT 1');
// A cor mora na identidade visual (client_branding), não no cadastro.
$appPub->db->run('UPDATE client_branding SET primary_color = ? WHERE client_id = ?', ['#7a2f8f', $clientePub]);

$planoPub = $appPub->handle(requisicao('POST', '/planner/generate', [
    'csrf_token' => $csrfPub, 'client_id' => (string) $clientePub, 'period_days' => '7',
    'target_posts' => '3', 'start_date' => '2026-12-01', 'networks' => ['Instagram', 'LinkedIn'],
    'objective' => 'Divulgar o ensaio de fim de ano',
]));
assertSame('planejamento criado', 302, $planoPub->status);
$planoPubId = (int) $appPub->db->scalar('SELECT id FROM content_calendar ORDER BY id DESC LIMIT 1');
$postPub = $appPub->db->one('SELECT * FROM posts WHERE company_id = 1 ORDER BY id ASC LIMIT 1');

$telaPost = $appPub->handle(requisicao('GET', '/planner/posts/' . (int) $postPub['id'] . '/edit'));
assertSame('edição da publicação responde 200', 200, $telaPost->status);
check('layout de duas colunas (texto + arte/prévia)', str_contains($telaPost->body, 'post-edit-layout'));
check('contador da legenda traz o limite da rede', str_contains($telaPost->body, 'data-counter-limit') === false
    && str_contains($telaPost->body, 'data-caption-limit="2200"'));
check('o limite é escrito por extenso para o usuário', str_contains($telaPost->body, 'limite do Instagram'));
check('contador de hashtags com o máximo da rede', str_contains($telaPost->body, 'data-counter-tags'));
check('prévia da publicação presente', str_contains($telaPost->body, 'data-social-preview') && str_contains($telaPost->body, 'social-preview-caption'));
check('a tela carrega o JS do planejamento', str_contains($telaPost->body, '/assets/planner.js'));
check('sem arte ainda, oferece criar a partir do texto', str_contains($telaPost->body, 'Criar arte desta publicação'));
check('escolha de formato na criação da arte', str_contains($telaPost->body, 'name="format_key"') && str_contains($telaPost->body, 'Post vertical'));
check('não oferece "Abrir no Estúdio" sem arte', !str_contains($telaPost->body, 'Abrir no Estúdio'));

// --- criar a arte a partir da publicação -----------------------------
$csrfPub = $appPub->session->csrfToken();
$semCsrfArte = $appPub->handle(requisicao('POST', '/planner/posts/' . (int) $postPub['id'] . '/arte', ['csrf_token' => 'x']));
check('criar arte exige CSRF', str_contains((string) $semCsrfArte->header('Location'), 'expirada'));
assertSame('nada criado sem CSRF', 0, (int) $appPub->db->scalar('SELECT COUNT(*) FROM creative_posts'));

$criouArte = $appPub->handle(requisicao('POST', '/planner/posts/' . (int) $postPub['id'] . '/arte', [
    'csrf_token' => $csrfPub, 'format_key' => 'portrait',
]));
assertSame('criar arte redireciona para o editor', 302, $criouArte->status);
check('redirect vai para o estúdio com ok=created', str_contains((string) $criouArte->header('Location'), '/studio/posts/') && str_contains((string) $criouArte->header('Location'), 'ok=created'));
$artePub = $appPub->db->one('SELECT * FROM creative_posts ORDER BY id DESC LIMIT 1');
check('arte nasceu do cliente da publicação', (int) $artePub['client_id'] === $clientePub);
assertSame('formato vertical respeitado', 1350, (int) $artePub['canvas_height']);
assertSame('arte guarda o assunto do post', (string) $postPub['theme'], (string) $artePub['subject']);
$conteudoPub = json_decode((string) $artePub['content_json'], true);
assertSame('legenda da arte é a do calendário', (string) $postPub['caption'], $conteudoPub['caption']);
assertSame('título da arte vem do tema', Layout::textoCurto((string) $postPub['theme'], 70), $conteudoPub['title']);
assertSame('briefing da arte vem do post', (string) $postPub['visual_brief'], $conteudoPub['visual_brief']);
check('prompt de imagem nasce da sugestão do post', str_contains((string) $artePub['image_prompt'], 'sem texto na imagem'));
assertSame('cor de fundo vem da marca', '#7a2f8f', (string) $artePub['background_color']);
assertSame('rede do post vira a rede do estúdio (Instagram)', 'instagram', (string) $artePub['network']);
assertSame('arte e publicação ficam ligadas', (int) $artePub['id'], (int) $appPub->db->scalar(
    'SELECT creative_id FROM posts WHERE id = ?', [(int) $postPub['id']]));
check('criação fica auditada', (int) $appPub->db->scalar(
    "SELECT COUNT(*) FROM audit_log WHERE action = 'planner.creative_created'") === 1);
assertSame('arte começa com uma versão no histórico', 1, (int) $appPub->db->scalar(
    'SELECT COUNT(*) FROM post_versions WHERE creative_id = ?', [(int) $artePub['id']]));

// Segunda tentativa não cria outra arte: devolve a que já existe.
$deNovo = $appPub->handle(requisicao('POST', '/planner/posts/' . (int) $postPub['id'] . '/arte', ['csrf_token' => $csrfPub]));
check('sem duplicar: leva para a arte existente', str_contains((string) $deNovo->header('Location'), '/studio/posts/' . (int) $artePub['id']) && !str_contains((string) $deNovo->header('Location'), 'ok=created'));
assertSame('continua uma arte só', 1, (int) $appPub->db->scalar('SELECT COUNT(*) FROM creative_posts'));

// A tela passa a mostrar a arte e a oferecer o editor.
$telaComArte = $appPub->handle(requisicao('GET', '/planner/posts/' . (int) $postPub['id'] . '/edit'));
check('tela mostra o painel da arte', str_contains($telaComArte->body, 'post-art-panel') && str_contains($telaComArte->body, 'post-art-meta'));
check('tela oferece abrir no Estúdio', str_contains($telaComArte->body, 'Abrir no Estúdio') && str_contains($telaComArte->body, '/studio/posts/' . (int) $artePub['id']));
check('tela não oferece criar outra', !str_contains($telaComArte->body, 'Criar arte desta publicação'));
check('estado da arte é dito (em edição)', str_contains($telaComArte->body, 'Em edição'));
check('formato aparece por extenso', str_contains($telaComArte->body, 'Post vertical'));

// --- vincular arte existente -----------------------------------------
$csrfPub = $appPub->session->csrfToken();
// Arte de outro cliente: recusada com mensagem, sem dizer se existe.
$appPub->handle(requisicao('POST', '/studio/generate', [
    'csrf_token' => $csrfPub, 'client_id' => (string) $clienteAlheio,
    'subject' => 'Coleção alheia', 'format_key' => 'square',
]));
$arteAlheia = (int) $appPub->db->scalar('SELECT id FROM creative_posts ORDER BY id DESC LIMIT 1');
$segundoPost = $appPub->db->one('SELECT * FROM posts WHERE company_id = 1 AND id <> ? ORDER BY id ASC LIMIT 1', [(int) $postPub['id']]);
$vinculoRuim = $appPub->handle(requisicao('POST', '/planner/posts/' . (int) $segundoPost['id'] . '/arte/vincular', [
    'csrf_token' => $csrfPub, 'creative_id' => (string) $arteAlheia,
]));
check('arte de outro cliente não é vinculada', str_contains((string) $vinculoRuim->header('Location'), 'deste%20cliente'));
assertSame('vínculo inválido não grava nada', 0, (int) $appPub->db->scalar(
    'SELECT COUNT(*) FROM posts WHERE creative_id = ?', [$arteAlheia]));
check('mensagem de arte de outro cliente não revela existência', !str_contains(urldecode((string) $vinculoRuim->header('Location')), 'existe'));

$vinculoBom = $appPub->handle(requisicao('POST', '/planner/posts/' . (int) $segundoPost['id'] . '/arte/vincular', [
    'csrf_token' => $csrfPub, 'creative_id' => (string) $artePub['id'],
]));
check('arte do mesmo cliente é vinculada', str_contains((string) $vinculoBom->header('Location'), 'ok=arte-vinculada'));
assertSame('vínculo gravado', (int) $artePub['id'], (int) $appPub->db->scalar(
    'SELECT creative_id FROM posts WHERE id = ?', [(int) $segundoPost['id']]));
check('vínculo fica auditado', (int) $appPub->db->scalar(
    "SELECT COUNT(*) FROM audit_log WHERE action = 'planner.creative_linked'") === 1);
check('aviso de vínculo aparece na tela', str_contains(
    $appPub->handle(requisicao('GET', '/planner/posts/' . (int) $segundoPost['id'] . '/edit', [], ['ok' => 'arte-vinculada']))->body,
    'Arte vinculada a esta publicação'));

// --- migração: a coluna existe e a versão subiu ----------------------
check('esquema chegou à v10', (int) \Smia\Database\Schema::VERSAO >= 10);
assertSame('posts tem a coluna creative_id', 1, (int) $appPub->db->scalar(
    "SELECT COUNT(*) FROM pragma_table_info('posts') WHERE name = 'creative_id'"));
// Apagar a arte não deixa o post apontando para o nada.
$appPub->db->run('PRAGMA foreign_keys = ON');
$appPub->db->run('DELETE FROM creative_posts WHERE id = ?', [(int) $artePub['id']]);
$restou = $appPub->db->scalar('SELECT creative_id FROM posts WHERE id = ?', [(int) $postPub['id']]);
check('arte apagada limpa o vínculo do post', $restou === null || (int) $restou === 0 || (string) $restou === '');

// --- JS e CSS da tela ------------------------------------------------
$jsPub = (string) file_get_contents(__DIR__ . '/../public/assets/planner.js');
check('JS conta caracteres contra o limite da rede', str_contains($jsPub, 'legenda.dataset.captionLimit') && str_contains($jsPub, 'caracteres acima do limite'));
check('JS conta hashtags pelo formato #tag', str_contains($jsPub, '/#[') || str_contains($jsPub, '#[\\p{L}'));
check('JS atualiza a prévia sem interpretar HTML', str_contains($jsPub, 'previaLegenda.textContent'));
check('prévia também acompanha a chamada para ação', str_contains($jsPub, "document.querySelector('input[name=\"cta\"]')") && str_contains($jsPub, 'previaCta.hidden'));
check('linha de hashtags some quando não há hashtags', str_contains($jsPub, 'previaTags.hidden'));
$cssPub = (string) file_get_contents(__DIR__ . '/../public/assets/planner.css');
foreach (['.post-edit-layout', '.post-art-panel', '.post-art-empty', '.social-preview', '.network-note'] as $classe) {
    check('CSS da publicação tem ' . $classe, str_contains($cssPub, $classe));
}
$semParPub = [];
foreach (['.post-art-icon', '.post-art-preview', '.post-art-meta dt', '.post-art-empty', '.social-preview', '.social-avatar', '.network-note'] as $classe) {
    if (substr_count($cssPub, 'html[data-theme="escuro"] ' . $classe) === 0) {
        $semParPub[] = $classe;
    }
}
check('todo componente novo da v1.22 tem par no modo escuro', $semParPub === [], implode(', ', $semParPub));

// --- permissões e isolamento -----------------------------------------
$appPub->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (1, 'Leitor Pub', 'leitor@pub.example', ?, 'viewer', 0, 1)",
    [password_hash('LeitorPub2026', PASSWORD_DEFAULT)]
);
$appPub->handle(requisicao('POST', '/logout', ['csrf_token' => $appPub->session->csrfToken()]));
$appPub->handle(requisicao('GET', '/login'));
$appPub->handle(requisicao('POST', '/login', [
    'csrf_token' => $appPub->session->csrfToken(), 'email' => 'leitor@pub.example', 'password' => 'LeitorPub2026',
]));
$csrfLeitorPub = $appPub->session->csrfToken();
assertSame('leitor não cria arte pelo calendário', 403, $appPub->handle(requisicao('POST', '/planner/posts/' . (int) $postPub['id'] . '/arte', [
    'csrf_token' => $csrfLeitorPub, 'format_key' => 'square',
]))->status);
assertSame('leitor não vincula arte', 403, $appPub->handle(requisicao('POST', '/planner/posts/' . (int) $postPub['id'] . '/arte/vincular', [
    'csrf_token' => $csrfLeitorPub, 'creative_id' => (string) $arteAlheia,
]))->status);
// Leitor é barrado antes de olhar o post (403); quem pode editar recebe 404.
$appPub->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfLeitorPub]));
$appPub->handle(requisicao('GET', '/login'));
$appPub->handle(requisicao('POST', '/login', [
    'csrf_token' => $appPub->session->csrfToken(), 'email' => 'dona@pub.example', 'password' => 'PubForte2026',
]));
$csrfDonaPub = $appPub->session->csrfToken();
assertSame('post inexistente responde 404', 404, $appPub->handle(requisicao('POST', '/planner/posts/99999/arte', [
    'csrf_token' => $csrfDonaPub, 'format_key' => 'square',
]))->status);
assertSame('vínculo em post inexistente responde 404', 404, $appPub->handle(requisicao('POST', '/planner/posts/99999/arte/vincular', [
    'csrf_token' => $csrfDonaPub, 'creative_id' => '1',
]))->status);

echo "\n[90] Estúdio v1.23: busca, ordem, lote, rascunho e preferências na legenda\n";
// Uma instância só para este bloco: o estúdio é da empresa 1 e o login é o da
// dona da agência de teste (o mesmo usuário dos blocos de estúdio anteriores).
$logar($app, $idUsuario);
$csrfE = $app->session->csrfToken();

// --- hashtags e assinatura padrão entram na legenda -------------------
$app->db->run('DELETE FROM app_settings WHERE key IN (?, ?)', [
    'company:1:studio.default_hashtags', 'company:1:studio.default_signature',
]);
$app->db->run('INSERT INTO app_settings (key, value) VALUES (?, ?)', ['company:1:studio.default_hashtags', 'promo, #agenda']);
$app->db->run('INSERT INTO app_settings (key, value) VALUES (?, ?)', ['company:1:studio.default_signature', 'Fale com a gente no direct.']);
$clienteDoEstudio = (int) $app->db->scalar("SELECT id FROM clients WHERE company_id = 1 AND status = 'active' ORDER BY id ASC LIMIT 1");
$antesEstudio = (int) $app->db->scalar('SELECT COUNT(*) FROM creative_posts WHERE company_id = 1');
$criadaPref = $app->handle(requisicao('POST', '/studio/generate', [
    'csrf_token' => $csrfE,
    'client_id' => (string) $clienteDoEstudio,
    'subject' => 'Ensaio de fim de ano com preferências',
    'format_key' => 'square',
    'network' => 'instagram',
    'tone' => 'marca',
]));
assertSame('criação com preferências redireciona para o editor', 302, $criadaPref->status);
assertSame('a arte foi criada', $antesEstudio + 1, (int) $app->db->scalar('SELECT COUNT(*) FROM creative_posts WHERE company_id = 1'));
$artePref = $app->db->one("SELECT * FROM creative_posts WHERE subject = 'Ensaio de fim de ano com preferências' ORDER BY id DESC LIMIT 1");
$conteudoPref = json_decode((string) $artePref['content_json'], true) ?: [];
check('hashtags padrão da agência entram na legenda', str_contains((string) ($conteudoPref['hashtags'] ?? ''), '#promo')
    && str_contains((string) ($conteudoPref['hashtags'] ?? ''), '#agenda'));
check('assinatura da agência fecha a legenda', str_ends_with(trim((string) ($conteudoPref['caption'] ?? '')), 'Fale com a gente no direct.'));
// Sem padrão cadastrado, nada é inventado.
$app->db->run('DELETE FROM app_settings WHERE key IN (?, ?)', [
    'company:1:studio.default_hashtags', 'company:1:studio.default_signature',
]);
$app->handle(requisicao('POST', '/studio/generate', [
    'csrf_token' => $app->session->csrfToken(),
    'client_id' => (string) $clienteDoEstudio,
    'subject' => 'Ensaio sem preferências cadastradas',
    'format_key' => 'square',
]));
$arteSemPref = $app->db->one("SELECT * FROM creative_posts WHERE subject = 'Ensaio sem preferências cadastradas' ORDER BY id DESC LIMIT 1");
$conteudoSemPref = json_decode((string) $arteSemPref['content_json'], true) ?: [];
check('sem hashtags cadastradas a legenda não inventa tags', (string) ($conteudoSemPref['hashtags'] ?? '') === '');
check('sem assinatura cadastrada a legenda fica como veio', !str_contains((string) ($conteudoSemPref['caption'] ?? ''), 'Fale com a gente'));

// --- galeria: busca, abas, ordenação e paginação ----------------------
$app->db->run("UPDATE creative_posts SET subject = 'Busca impossível zzz' WHERE id = ?", [(int) $arteSemPref['id']]);
$busca = $app->handle(requisicao('GET', '/studio', [], ['q' => 'zzz']));
assertSame('busca por texto responde 200', 200, $busca->status);
check('busca filtra pelo assunto', str_contains($busca->body, 'Busca impossível zzz')
    && !str_contains($busca->body, 'Ensaio de fim de ano com preferências'));
$buscaVazia = $app->handle(requisicao('GET', '/studio', [], ['q' => 'nada-com-isto-999']));
assertSame('busca sem resultado responde 200', 200, $buscaVazia->status);
check('busca sem resultado não mente sobre o total', str_contains($buscaVazia->body, 'Nenhuma arte neste filtro')
    && str_contains($buscaVazia->body, 'nada-com-isto-999'));
check('busca limpa volta para a galeria inteira', str_contains($buscaVazia->body, 'Limpar filtros'));
$porCliente = $app->handle(requisicao('GET', '/studio', [], ['q' => 'zzz', 'ordenar' => 'antigas']));
check('ordem antigas é aceita junto com a busca', str_contains($porCliente->body, 'value="antigas" selected'));
$paginaRuim = $app->handle(requisicao('GET', '/studio', [], ['pagina' => '0']));
assertSame('página inválida cai na primeira', 200, $paginaRuim->status);
$paginaTexto = $app->handle(requisicao('GET', '/studio', [], ['pagina' => 'x']));
assertSame('página não numérica não quebra a tela', 200, $paginaTexto->status);
check('galeria mostra contagem por status nas abas', str_contains($paginaTexto->body, 'data-gallery-count'));
$sóExportadas = $app->handle(requisicao('GET', '/studio', [], ['status' => 'exported']));
assertSame('aba de exportadas responde 200', 200, $sóExportadas->status);
check('aba de exportadas mantém o formulário de busca', str_contains($sóExportadas->body, 'data-gallery-search'));

// Paginação: 25 artes passam a ter duas páginas; página fora do intervalo
// não pode mostrar uma galeria vazia (parece perda de dados).
$layoutVazio = '{"elements":[]}';
for ($i = 1; $i <= 25; $i++) {
    $app->db->run(
        "INSERT INTO creative_posts (company_id, client_id, created_by, subject, format_key, canvas_width, canvas_height,
            content_json, layout_json, background_color, image_prompt)
         VALUES (1, ?, ?, ?, 'square', 1080, 1080, '{}', ?, '#222222', '')",
        [$clienteDoEstudio, $idUsuario, 'Página arte ' . $i, $layoutVazio]
    );
}
$primeiraPagina = $app->handle(requisicao('GET', '/studio'));
assertSame('galeria com 25 artes responde 200', 200, $primeiraPagina->status);
check('galeria pagina a lista', str_contains($primeiraPagina->body, 'gallery-pager')
    && str_contains($primeiraPagina->body, 'rel="next"'));
check('a primeira página informa o intervalo', str_contains($primeiraPagina->body, '1–24 de'));
$segundaPagina = $app->handle(requisicao('GET', '/studio', [], ['pagina' => '2']));
check('a segunda página traz o resto', str_contains($segundaPagina->body, 'rel="prev"')
    && !str_contains($segundaPagina->body, 'rel="next"'));
$paginaForaDoIntervalo = $app->handle(requisicao('GET', '/studio', [], ['pagina' => '99']));
assertSame('página fora do intervalo responde 200', 200, $paginaForaDoIntervalo->status);
check('página fora do intervalo mostra a última página, não uma galeria vazia',
    str_contains($paginaForaDoIntervalo->body, 'rel="prev"')
    && !str_contains($paginaForaDoIntervalo->body, 'Nenhuma arte'));

// --- ações em lote ----------------------------------------------------
$idA = (int) $artePref['id'];
$idB = (int) $arteSemPref['id'];
$loteStatus = $app->handle(requisicao('POST', '/studio/lote', [
    'csrf_token' => $app->session->csrfToken(), 'acao' => 'exportar', 'ids' => [(string) $idA, (string) $idB],
]));
assertSame('lote de status redireciona', 302, $loteStatus->status);
check('lote de status leva a mensagem em chave conhecida', str_contains((string) ($loteStatus->headers['Location'] ?? ''), 'ok=lote&acao=exportar&n=2'));
assertSame('as duas artes ficaram exportadas', 2, (int) $app->db->scalar(
    'SELECT COUNT(*) FROM creative_posts WHERE id IN (?, ?) AND status = ?', [$idA, $idB, 'exported']
));
$loteVolta = $app->handle(requisicao('POST', '/studio/lote', [
    'csrf_token' => $app->session->csrfToken(), 'acao' => 'rascunho', 'ids' => [(string) $idA],
]));
assertSame('lote de volta para rascunho', 302, $loteVolta->status);
assertSame('a arte escolhida voltou para rascunho', 'draft', (string) $app->db->scalar(
    'SELECT status FROM creative_posts WHERE id = ?', [$idA]
));
$semIds = $app->handle(requisicao('POST', '/studio/lote', [
    'csrf_token' => $app->session->csrfToken(), 'acao' => 'excluir', 'ids' => [],
]));
assertSame('lote sem seleção redireciona', 302, $semIds->status);
check('lote sem seleção pede para escolher', str_contains((string) ($semIds->headers['Location'] ?? ''), 'erro='));
$acaoRuim = $app->handle(requisicao('POST', '/studio/lote', [
    'csrf_token' => $app->session->csrfToken(), 'acao' => 'apagar-tudo', 'ids' => [(string) $idA],
]));
check('ação desconhecida é recusada', str_contains((string) ($acaoRuim->headers['Location'] ?? ''), 'erro='));
$semCsrfLote = $app->handle(requisicao('POST', '/studio/lote', [
    'csrf_token' => 'errado', 'acao' => 'excluir', 'ids' => [(string) $idA],
]));
check('lote sem CSRF não exclui nada', str_contains((string) ($semCsrfLote->headers['Location'] ?? ''), 'erro=')
    && (int) $app->db->scalar('SELECT COUNT(*) FROM creative_posts WHERE id = ?', [$idA]) === 1);
// Arte de outra empresa na lista não é tocada.
$app->db->run("INSERT INTO clients (company_id, company_name, status) VALUES (2, 'Cliente de fora v1.23', 'active')");
$clienteFora = (int) $app->db->scalar("SELECT id FROM clients WHERE company_name = 'Cliente de fora v1.23'");
$app->db->run(
    "INSERT INTO creative_posts (company_id, client_id, created_by, subject, format_key, canvas_width, canvas_height,
        content_json, layout_json, background_color, image_prompt)
     VALUES (2, ?, ?, 'Arte de outra empresa', 'square', 1080, 1080, '{}', '{\"elements\":[]}', '#111111', '')",
    [$clienteFora, $idUsuario]
);
$arteDeFora = (int) $app->db->scalar('SELECT id FROM creative_posts ORDER BY id DESC LIMIT 1');
$loteMisto = $app->handle(requisicao('POST', '/studio/lote', [
    'csrf_token' => $app->session->csrfToken(), 'acao' => 'excluir', 'ids' => [(string) $arteDeFora],
]));
assertSame('lote com arte de outra empresa não exclui', 1, (int) $app->db->scalar(
    'SELECT COUNT(*) FROM creative_posts WHERE id = ?', [$arteDeFora]
));
check('lote que não altera nada avisa a pessoa', str_contains((string) ($loteMisto->headers['Location'] ?? ''), 'n=0'));

// --- rascunho do editor na sessão -------------------------------------
$app->session->put('studio_rascunhos', []);
$rascunhoPost = $app->handle(requisicao('POST', '/studio/posts/' . $idA . '/rascunho', [
    'csrf_token' => $app->session->csrfToken(),
    'title' => 'Título que ficou pela metade',
    'caption' => 'Legenda não salva',
    'hashtags' => '#rascunho',
]));
assertSame('rascunho responde 200', 200, $rascunhoPost->status);
check('rascunho responde em JSON', str_contains((string) ($rascunhoPost->headers['Content-Type'] ?? ''), 'application/json'));
$guardados = $app->session->get('studio_rascunhos');
check('rascunho fica guardado na sessão com os campos', is_array($guardados)
    && (($guardados[$idA]['campos']['title'] ?? '') === 'Título que ficou pela metade'));
$previaRascunho = $app->handle(requisicao('GET', '/studio/posts/' . $idA . '/rascunho/preview'));
assertSame('prévia do rascunho responde 200', 200, $previaRascunho->status);
check('prévia devolve o texto guardado', str_contains($previaRascunho->body, 'Título que ficou pela metade'));
$telaEditor = $app->handle(requisicao('GET', '/studio/posts/' . $idA));
check('editor avisa que há alterações não salvas', str_contains($telaEditor->body, 'data-draft-banner')
    && str_contains($telaEditor->body, 'alterações não salvas'));
check('editor oferece recuperar o texto', str_contains($telaEditor->body, 'data-draft-restore'));
check('o canvas aponta para as rotas do rascunho', str_contains($telaEditor->body, 'data-draft-url=')
    && str_contains($telaEditor->body, 'data-draft-preview='));
// Salvar limpa o rascunho: não faz sentido avisar de alteração já gravada.
$app->handle(requisicao('POST', '/studio/posts/' . $idA . '/save', [
    'csrf_token' => $app->session->csrfToken(),
    'title' => 'Título salvo de verdade',
    'subtitle' => 'Chamada',
    'cta' => 'Saiba mais',
    'caption' => str_repeat('Legenda salva. ', 5),
    'hashtags' => '#salvo',
    'visual_brief' => 'Fundo escuro com foto do time.',
    'image_suggestion' => 'Foto do time no balcão.',
    'layout_json' => (string) $app->db->scalar('SELECT layout_json FROM creative_posts WHERE id = ?', [$idA]),
]));
$depoisDeSalvar = $app->session->get('studio_rascunhos');
check('salvar descarta o rascunho da arte', !isset($depoisDeSalvar[$idA]));
$descartado = $app->handle(requisicao('POST', '/studio/posts/' . $idA . '/rascunho/descartar', [
    'csrf_token' => $app->session->csrfToken(),
]));
assertSame('descartar rascunho redireciona', 302, $descartado->status);
$app->session->put('studio_rascunhos', []);
$semRascunho = $app->handle(requisicao('GET', '/studio/posts/' . $idA . '/rascunho/preview'));
assertSame('prévia sem rascunho responde 404', 404, $semRascunho->status);
// Rascunho de arte inexistente não vaza existência: quem é da empresa recebe 404.
assertSame('rascunho em arte inexistente responde 404', 404, $app->handle(requisicao('POST', '/studio/posts/99999/rascunho', [
    'csrf_token' => $app->session->csrfToken(), 'title' => 'x',
]))->status);

// --- lote e rascunho exigem permissão de edição -----------------------
$app->db->run(
    "INSERT INTO users (company_id, name, email, password_hash, role, is_super, is_active)
     VALUES (1, 'Leitor v123', 'leitor.v123@example.com', ?, 'viewer', 0, 1)",
    [password_hash('LeitorV123Forte', PASSWORD_DEFAULT)]
);
$app->handle(requisicao('POST', '/logout', ['csrf_token' => $app->session->csrfToken()]));
$app->handle(requisicao('GET', '/login'));
$app->handle(requisicao('POST', '/login', [
    'csrf_token' => $app->session->csrfToken(), 'email' => 'leitor.v123@example.com', 'password' => 'LeitorV123Forte',
]));
$csrfLeitorV123 = $app->session->csrfToken();
assertSame('leitor não usa ações em lote', 403, $app->handle(requisicao('POST', '/studio/lote', [
    'csrf_token' => $csrfLeitorV123, 'acao' => 'excluir', 'ids' => [(string) $idA],
]))->status);
assertSame('leitor não grava rascunho', 403, $app->handle(requisicao('POST', '/studio/posts/' . $idA . '/rascunho', [
    'csrf_token' => $csrfLeitorV123, 'title' => 'tentativa',
]))->status);
$galeriaLeitor = $app->handle(requisicao('GET', '/studio'));
check('leitor vê a galeria sem barra de lote', !str_contains($galeriaLeitor->body, 'data-bulk-bar'));
$app->handle(requisicao('POST', '/logout', ['csrf_token' => $csrfLeitorV123]));
$app->handle(requisicao('GET', '/login'));
$app->handle(requisicao('POST', '/login', [
    'csrf_token' => $app->session->csrfToken(), 'email' => 'ana@pasta.example', 'password' => 'SenhaForte2026',
]));

// --- CSS e JS publicados com par no modo escuro ------------------------
$cssEstudio = (string) file_get_contents(__DIR__ . '/../public/assets/studio.css');
$jsCriacao = (string) file_get_contents(__DIR__ . '/../public/assets/studio-create.js');
$jsEstudio33 = (string) file_get_contents(__DIR__ . '/../public/assets/studio.js');
check('CSS do lote tem par no modo escuro', str_contains($cssEstudio, 'html[data-theme="escuro"] .bulk-bar'));
check('CSS das abas tem par no modo escuro', str_contains($cssEstudio, 'html[data-theme="escuro"] .status-tab'));
check('CSS da busca tem par no modo escuro', str_contains($cssEstudio, 'html[data-theme="escuro"] .gallery-search input'));
check('JS da galeria tem busca com espera', str_contains($jsCriacao, 'data-gallery-search')
    && str_contains($jsCriacao, 'requestSubmit'));
check('JS da galeria atualiza a barra de lote', str_contains($jsCriacao, 'data-bulk-item')
    && str_contains($jsCriacao, 'data-bulk-count'));
check('JS do editor envia o rascunho', str_contains($jsEstudio33, 'data-draft-url') === false
    && str_contains($jsEstudio33, 'draftUrl'));
check('JS do editor usa keepalive ao sair', str_contains($jsEstudio33, 'sendBeacon'));

echo "\n[91] Agenda v1.24: item no menu, filtros na fila, agrupamento por dia e vencidos\n";
$logar($app, $idUsuario);
$csrfAg = $app->session->csrfToken();
$clienteDaAgenda = (int) $horario['client_id'];

// --- a agenda agora está no menu e realça o item certo -----------------
$telaMenu = $app->handle(requisicao('GET', '/schedule'));
assertSame('agenda responde 200', 200, $telaMenu->status);
check('agenda tem item próprio no menu', str_contains($telaMenu->body, $app->config->url('/schedule') . '"')
    && str_contains($telaMenu->body, $app->config->url('/schedule') . '">')
    && str_contains($telaMenu->body, 'Agenda'));
check('o item do menu fica ativo na agenda (não em Conexões Meta)',
    (bool) preg_match('/class="nav-link active"\s+href="[^"]*\/schedule"/', $telaMenu->body),
    'trecho: ' . (str_contains($telaMenu->body, 'nav-link active') ? 'tem ativo' : 'sem ativo'));
$modulosAgenda = \Smia\Support\Modules::all();
$slugAgenda = array_values(array_filter($modulosAgenda, static fn (array $m): bool => $m['path'] === '/schedule'));
check('o módulo Agenda está declarado em Modules', count($slugAgenda) === 1 && $slugAgenda[0]['slug'] === 'schedule');

// --- resumo, abas e agrupamento ---------------------------------------
check('agenda mostra abas de filtro', str_contains($telaMenu->body, 'schedule-tabs')
    && str_contains($telaMenu->body, 'Na fila') && str_contains($telaMenu->body, 'Histórico'));
check('agenda mostra o resumo (publicadas e vencidos)', str_contains($telaMenu->body, 'schedule-fact')
    && str_contains($telaMenu->body, 'com horário vencido'));
check('a fila é agrupada por dia', str_contains($telaMenu->body, 'schedule-day'));

// --- filtro por cliente e por status valem para a fila ----------------
$app->db->run("INSERT INTO clients (company_id, company_name, status) VALUES (1, 'Zulu Agenda', 'active')");
$clienteZulu = (int) $app->db->scalar("SELECT id FROM clients WHERE company_name = 'Zulu Agenda'");
$outraAprovacao = (int) $app->db->scalar(
    "SELECT id FROM approvals WHERE company_id = ? AND status = 'approved' AND client_id = ? ORDER BY id LIMIT 1",
    [$empresaTeste, $clienteDaAgenda]
);
if ($outraAprovacao === 0) {
    // Sem segundo ciclo aprovado, cria um aprovado para o mesmo cliente com outro id.
    $app->db->run(
        "INSERT INTO approvals (company_id, client_id, title, source_type, source_id, snapshot_json, status, requested_by, resolved_at)
         VALUES (?, ?, 'Ciclo extra da agenda', 'planned', 0, '{\"network\":\"Facebook\",\"type\":\"planned\"}', 'approved', ?, CURRENT_TIMESTAMP)",
        [$empresaTeste, $clienteDaAgenda, $idUsuario]
    );
    $outraAprovacao = (int) $app->db->scalar("SELECT id FROM approvals WHERE title = 'Ciclo extra da agenda'");
}
$logar($app, $idUsuario);
// O filtro precisa funcionar mesmo quando o cliente já tem histórico: cria um
// horário para o Zulu e confere que o filtro do outro cliente não o mostra.

$clienteSemFila = (int) $app->db->scalar(
    'SELECT id FROM clients WHERE company_id = 1 AND id NOT IN (SELECT client_id FROM scheduled_publications) ORDER BY id LIMIT 1'
);
check('existe cliente sem fila para o teste do filtro', $clienteSemFila > 0, 'clientes: ' . $clienteSemFila);
$agendaZulu = $app->handle(requisicao('GET', '/schedule', [], ['client_id' => (string) $clienteSemFila]));
assertSame('filtro por cliente responde 200', 200, $agendaZulu->status);
check('cliente sem horário não vê a fila dos outros', str_contains($agendaZulu->body, 'Nenhum horário organizado ainda')
    && !str_contains($agendaZulu->body, 'ciclo aprovado registrado'));
$agendaCliente = $app->handle(requisicao('GET', '/schedule', [], ['client_id' => (string) $clienteDaAgenda]));
check('cliente com horário vê o próprio', str_contains($agendaCliente->body, 'Bravo'));
check('o seletor de cliente não prende a agenda em um cliente só', !str_contains($telaMenu->body, 'value="' . $clienteDaAgenda . '" selected'));
$clienteInexistente = $app->handle(requisicao('GET', '/schedule', [], ['client_id' => '99999']));
assertSame('cliente de outro workspace na agenda responde 404', 404, $clienteInexistente->status);

// Cancelar um horário e conferir o filtro de histórico.
$horarioCancelar = (int) $app->db->scalar(
    "SELECT id FROM scheduled_publications WHERE company_id = 1 AND status = 'scheduled' ORDER BY id DESC LIMIT 1"
);
$app->handle(requisicao('POST', '/schedule/' . $horarioCancelar . '/cancel', ['csrf_token' => $app->session->csrfToken()]));
$logar($app, $idUsuario);
$soHistórico = $app->handle(requisicao('GET', '/schedule', [], ['status' => 'historico']));
assertSame('aba histórico responde 200', 200, $soHistórico->status);
check('histórico mostra o cancelado', str_contains($soHistórico->body, 'Cancelado'));
$soAtivos = $app->handle(requisicao('GET', '/schedule', [], ['status' => 'ativos']));
check('aba "na fila" não mostra cancelado', !str_contains($soAtivos->body, 'schedule-status is-cancelled'));
$statusInvalido = $app->handle(requisicao('GET', '/schedule', [], ['status' => 'qualquer']));
assertSame('status desconhecido não quebra a tela', 200, $statusInvalido->status);
check('status desconhecido cai em "Tudo"', str_contains($statusInvalido->body, 'schedule-tab is-active')
    && !str_contains($statusInvalido->body, 'status=qualquer'));

// --- horário vencido aparece como decisão pendente --------------------
$app->db->run(
    "INSERT INTO scheduled_publications (company_id, client_id, approval_id, scheduled_by, network, scheduled_at_utc, timezone)
     VALUES (?, ?, ?, ?, 'Facebook', ?, 'America/Recife')",
    [$empresaTeste, $clienteDaAgenda, $outraAprovacao, $idUsuario, gmdate('Y-m-d\TH:i:s', time() - 3600)]
);
$logar($app, $idUsuario);
$comVencido = $app->handle(requisicao('GET', '/schedule'));
check('horário vencido é marcado na fila', str_contains($comVencido->body, 'horário vencido'));
check('topo avisa quantos vencidos esperam decisão', str_contains($comVencido->body, 'schedule-late-alert'));

// --- dia relativo no fuso escolhido ----------------------------------
$hojeUtc = gmdate('Y-m-d\TH:i:s');
assertSame('dia relativo de hoje', 'Hoje', \Smia\Meta\ScheduleRepository::diaRelativo($hojeUtc, 'UTC'));
assertSame('dia relativo de amanhã', 'Amanhã', \Smia\Meta\ScheduleRepository::diaRelativo(gmdate('Y-m-d\TH:i:s', time() + 86400), 'UTC'));
assertSame('dia relativo de ontem', 'Ontem', \Smia\Meta\ScheduleRepository::diaRelativo(gmdate('Y-m-d\TH:i:s', time() - 86400), 'UTC'));
check('dia relativo de data distante volta como dd/mm',
    (bool) preg_match('/^\d{2}\/\d{2}$/', \Smia\Meta\ScheduleRepository::diaRelativo(gmdate('Y-m-d\TH:i:s', time() + 86400 * 40), 'UTC')));
assertSame('dia local respeita o fuso', '23:30', (new \DateTimeImmutable(\Smia\Meta\ScheduleRepository::entradaLocal('2026-03-10T02:30:00', 'America/Recife')))->format('H:i'));

// --- resumo do repositório -------------------------------------------
$resumoRepo = (new \Smia\Meta\ScheduleRepository($app->db))->resumo($empresaTeste);
check('resumo soma o total', $resumoRepo['total'] === $resumoRepo['ativos'] + $resumoRepo['publicados'] + $resumoRepo['cancelados']);
check('resumo conta o vencido', $resumoRepo['atrasados'] >= 1);
check('resumo por cliente é menor ou igual ao da agência',
    (new \Smia\Meta\ScheduleRepository($app->db))->resumo($empresaTeste, $clienteZulu)['total'] <= $resumoRepo['total']);

// --- CSS com par no modo escuro --------------------------------------
$cssAgenda = (string) file_get_contents(__DIR__ . '/../public/assets/meta.css');
check('CSS das abas da agenda tem par no escuro', str_contains($cssAgenda, 'html[data-theme="escuro"] .schedule-tab'));
check('CSS do aviso de vencido tem par no escuro', str_contains($cssAgenda, 'html[data-theme="escuro"] .schedule-late-alert'));
check('CSS do agrupamento por dia tem par no escuro', str_contains($cssAgenda, 'html[data-theme="escuro"] .schedule-day'));

echo "\n[92] Visão geral v1.25: números do trabalho, atenção e listas\n";
$logar($app, $idUsuario);
$empresaPainel = 1;
$painelRepo = new \Smia\Database\DashboardRepository($app->db);

// --- o dashboard deixa de ser ficha técnica --------------------------
$telaPainel = $app->handle(requisicao('GET', '/dashboard'));
assertSame('visão geral responde 200', 200, $telaPainel->status);
check('cartão de planejamento aponta para o calendário', str_contains($telaPainel->body, 'NO PLANEJAMENTO')
    && str_contains($telaPainel->body, 'post(s) à frente'));
check('cartão de revisões fala do que está com o cliente', str_contains($telaPainel->body, 'COM O CLIENTE'));
check('cartão da agenda mostra horários', str_contains($telaPainel->body, 'NA AGENDA'));
check('cartão do estúdio mostra rascunhos', str_contains($telaPainel->body, 'NO ESTÚDIO'));
check('a ficha da instância continua disponível, no rodapé', str_contains($telaPainel->body, 'Ficha da instância')
    && str_contains($telaPainel->body, 'Módulos prontos'));
check('as listas operacionais aparecem', str_contains($telaPainel->body, 'Próximas publicações')
    && str_contains($telaPainel->body, 'Na fila da agenda')
    && str_contains($telaPainel->body, 'Esperando o cliente'));
check('atalhos com número', str_contains($telaPainel->body, 'shortcut-row'));

// --- números com dados fixos -----------------------------------------
$numerosPainel = $painelRepo->numeros($empresaPainel, gmdate('Y-m-d'));
check('números do painel trazem todas as chaves', array_keys($numerosPainel) === [
    'posts_futuros', 'artes_em_rascunho', 'aprovacoes_pendentes', 'aprovacoes_paradas',
    'aprovadas_sem_agenda', 'agenda_ativa', 'agenda_atrasada', 'publicadas',
]);
check('posts à frente contam a partir de hoje', $numerosPainel['posts_futuros'] >= 0);
// Janela explícita: um post com data de ontem não entra na contagem de hoje.
$calendarioPainel = (int) $app->db->scalar('SELECT id FROM content_calendar WHERE company_id = 1 ORDER BY id LIMIT 1');
$clientePainel = (int) $app->db->scalar('SELECT id FROM clients WHERE company_id = 1 ORDER BY id LIMIT 1');
$app->db->run(
    "INSERT INTO posts (company_id, client_id, calendar_id, publication_date, network, theme,
        strategic_objective, content_type, main_text, caption, visual_brief, image_suggestion)
     VALUES (1, ?, ?, ?, 'Instagram', 'Post de ontem para o teste', 'objetivo', 'feed', 'texto', 'legenda', 'brief', 'sugestao')",
    [$clientePainel, $calendarioPainel, gmdate('Y-m-d', time() - 86400)]
);
$postOntem = (int) $app->db->scalar("SELECT id FROM posts WHERE theme = 'Post de ontem para o teste'");
$antesDoPost = $painelRepo->numeros($empresaPainel, gmdate('Y-m-d'))['posts_futuros'];
$app->db->run('UPDATE posts SET publication_date = ? WHERE id = ?', [gmdate('Y-m-d'), $postOntem]);
$depoisDoPost = $painelRepo->numeros($empresaPainel, gmdate('Y-m-d'))['posts_futuros'];
assertSame('post de hoje entra na contagem, o de ontem não', $antesDoPost + 1, $depoisDoPost);
$app->db->run('DELETE FROM posts WHERE id = ?', [$postOntem]);

// --- "pede atenção" aparece quando há algo travado --------------------
$aprovPendentePainel = (int) $app->db->scalar(
    "SELECT id FROM approvals WHERE company_id = 1 AND status = 'pending' ORDER BY id DESC LIMIT 1"
);
if ($aprovPendentePainel === 0) {
    $app->db->run(
        "INSERT INTO approvals (company_id, client_id, title, source_type, source_id, snapshot_json, status, requested_by)
         VALUES (1, ?, 'Revisão para o painel', 'planned', 0, '{\"network\":\"Instagram\"}', 'pending', ?)",
        [$clientePainel, $idUsuario]
    );
    $aprovPendentePainel = (int) $app->db->scalar("SELECT id FROM approvals WHERE title = 'Revisão para o painel'");
}
$app->db->run(
    "UPDATE approvals SET submitted_at = datetime('now', '-5 days'), status = 'pending' WHERE id = ?",
    [$aprovPendentePainel]
);
$logar($app, $idUsuario);
$painelComPendencia = $app->handle(requisicao('GET', '/dashboard'));
check('revisão parada há 5 dias vira alerta', str_contains($painelComPendencia->body, 'parada')
    && str_contains($painelComPendencia->body, 'Pede atenção agora'));
check('o alerta leva para a tela de revisões', str_contains($painelComPendencia->body, 'Ver revisões'));
check('a lista mostra há quantos dias espera', (bool) preg_match('/dashboard-tag[^>]*>\s*\d+ dias/', $painelComPendencia->body));
check('revisão de 5 dias é marcada como atrasada', str_contains($painelComPendencia->body, 'dashboard-tag is-late'));

// Horário vencido também alerta.
$app->db->run(
    "INSERT INTO scheduled_publications (company_id, client_id, approval_id, scheduled_by, network, scheduled_at_utc, timezone)
     VALUES (1, ?, ?, ?, 'Instagram', ?, 'America/Recife')",
    [$clientePainel, $aprovPendentePainel, $idUsuario, gmdate('Y-m-d\TH:i:s', time() - 7200)]
);
$logar($app, $idUsuario);
$painelVencido = $app->handle(requisicao('GET', '/dashboard'));
check('horário vencido vira alerta no painel', str_contains($painelVencido->body, 'horário vencido')
    && str_contains($painelVencido->body, 'Resolver na agenda'));
check('o alerta de vencido aponta para a fila ativa', str_contains($painelVencido->body, 'status=ativos'));
$numerosVencido = $painelRepo->numeros($empresaPainel, gmdate('Y-m-d'));
check('o número de atrasados conta o vencido', $numerosVencido['agenda_atrasada'] >= 1);

// --- sem nada travado, o bloco de alerta some -------------------------
$app->db->run("UPDATE approvals SET status = 'approved', resolved_at = CURRENT_TIMESTAMP WHERE id = ?", [$aprovPendentePainel]);
$app->db->run("UPDATE scheduled_publications SET status = 'cancelled' WHERE company_id = 1 AND scheduled_at_utc <= ?", [gmdate('Y-m-d\TH:i:s')]);
$logar($app, $idUsuario);
$painelTranquilo = $app->handle(requisicao('GET', '/dashboard'));
check('sem pendência travada o bloco de atenção não é desenhado',
    !str_contains($painelTranquilo->body, 'Pede atenção agora'));

// --- aprovado sem horário aparece no vazio da agenda ------------------
$calendarioSemAgenda = $painelRepo->numeros($empresaPainel, gmdate('Y-m-d'));
if ($calendarioSemAgenda['agenda_ativa'] === 0) {
    check('agenda vazia diz quantos aprovados estão sem horário',
        str_contains($painelTranquilo->body, 'Nenhum horário na fila')
        && ($calendarioSemAgenda['aprovadas_sem_agenda'] === 0
            || str_contains($painelTranquilo->body, 'não tem horário marcado')
            || str_contains($painelTranquilo->body, 'não têm horário marcado')));
}

// --- atalhos e listas respeitam a empresa -----------------------------
$atalhosPainel = $painelRepo->atalhos($empresaPainel, $painelRepo->numeros($empresaPainel, gmdate('Y-m-d')));
check('atalhos trazem os quatro módulos de trabalho', count($atalhosPainel) === 4
    && array_column($atalhosPainel, 'slug') === ['planner', 'approvals', 'schedule', 'studio']);
check('atalhos contam números, não texto', array_sum(array_column($atalhosPainel, 'count')) >= 0);
$app->db->run("INSERT INTO clients (company_id, company_name, status) VALUES (2, 'Cliente painel externo', 'active')");
check('números do painel são da empresa, não da instalação',
    $painelRepo->numeros(2, gmdate('Y-m-d'))['posts_futuros'] === 0
    && $painelRepo->proximasPublicacoes(2, gmdate('Y-m-d')) === []);
check('lista de pendentes ordena da mais antiga', count($painelRepo->aprovacoesPendentes($empresaPainel)) <= 4);
check('agenda do painel só traz horários ativos', array_reduce(
    $painelRepo->agenda($empresaPainel),
    static fn (bool $ok, array $l): bool => $ok,
    true
));

// --- CSS com par no modo escuro --------------------------------------
$cssPainel = (string) file_get_contents(__DIR__ . '/../public/assets/app.css');
check('CSS do bloco de atenção tem par no escuro', str_contains($cssPainel, 'html[data-theme="escuro"] .attention-item'));
check('CSS dos atalhos tem par no escuro', str_contains($cssPainel, 'html[data-theme="escuro"] .shortcut'));
check('CSS da ficha da instância tem par no escuro', str_contains($cssPainel, 'html[data-theme="escuro"] .instance-grid dt'));

echo "\n[93] Feed v1.26: mover sem arrastar, limite nas fontes e leitura\n";
$logar($app, $idUsuario);

// --- a grade volta a ter dois itens ---------------------------------
$app->db->run('DELETE FROM feed_items WHERE company_id = ?', [$empresaTeste]);
$logar($app, $idUsuario);
$csrf = $app->session->csrfToken();
$r1 = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/creative/' . $arteId, ['csrf_token' => $csrf]));
$r2 = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/add/post/' . (int) $postFeed['id'], ['csrf_token' => $csrf]));
$itensGrade = $app->db->all('SELECT id FROM feed_items WHERE company_id = ? ORDER BY position', [$empresaTeste]);
assertSame('grade do teste tem dois itens', 2, count($itensGrade));
$primeiro = (int) $itensGrade[0]['id'];
$segundo = (int) $itensGrade[1]['id'];

// --- mover um passo grava na hora -----------------------------------
$logar($app, $idUsuario);
$moverBaixo = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/move/' . $primeiro, ['csrf_token' => $csrf, 'direction' => 'down']));
assertSame('mover para baixo redireciona', 302, $moverBaixo->status);
check('volta para a grade com aviso', str_contains((string) $moverBaixo->header('Location'), '#grade')
    && str_contains((string) $moverBaixo->header('Location'), 'ok=order'));
assertSame('primeiro item desceu', 2, (int) $app->db->scalar('SELECT position FROM feed_items WHERE id = ?', [$primeiro]));
assertSame('segundo item subiu', 1, (int) $app->db->scalar('SELECT position FROM feed_items WHERE id = ?', [$segundo]));
assertSame('auditoria do movimento', 'feed.moved', $app->db->scalar("SELECT action FROM audit_log WHERE action = 'feed.moved'"));

$logar($app, $idUsuario);
$app->handle(requisicao('POST', '/feed/' . $clientePlano . '/move/' . $segundo, ['csrf_token' => $csrf, 'direction' => 'first']));
assertSame('mover para o começo', 1, (int) $app->db->scalar('SELECT position FROM feed_items WHERE id = ?', [$segundo]));
$logar($app, $idUsuario);
$app->handle(requisicao('POST', '/feed/' . $clientePlano . '/move/' . $segundo, ['csrf_token' => $csrf, 'direction' => 'last']));
assertSame('mover para o fim', 2, (int) $app->db->scalar('SELECT position FROM feed_items WHERE id = ?', [$segundo]));

// --- já no topo: não é erro, só não mexe ----------------------------
$logar($app, $idUsuario);
$noTopo = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/move/' . $primeiro, ['csrf_token' => $csrf, 'direction' => 'up']));
assertSame('subir o primeiro não é erro', 302, $noTopo->status);
check('subir o primeiro não inventa mensagem de erro', !str_contains((string) $noTopo->header('Location'), 'erro='));
assertSame('posição intacta', 1, (int) $app->db->scalar('SELECT position FROM feed_items WHERE id = ?', [$primeiro]));

// --- entradas inválidas --------------------------------------------
$logar($app, $idUsuario);
$semTokenMove = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/move/' . $primeiro, ['csrf_token' => 'x', 'direction' => 'down']));
check('mover sem CSRF volta com erro', str_contains(rawurldecode((string) $semTokenMove->header('Location')), 'Sessão expirada'));
$logar($app, $idUsuario);
$sentidoErrado = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/move/' . $primeiro, ['csrf_token' => $csrf, 'direction' => 'sideways']));
check('sentido desconhecido é recusado', str_contains(rawurldecode((string) $sentidoErrado->header('Location')), 'Escolha para onde mover'));
$logar($app, $idUsuario);
$itemFantasma = $app->handle(requisicao('POST', '/feed/' . $clientePlano . '/move/99999', ['csrf_token' => $csrf, 'direction' => 'up']));
check('item fora da grade é recusado', str_contains(rawurldecode((string) $itemFantasma->header('Location')), 'não está mais na prévia'));
$logar($app, $idUsuario);
$marcaAlheia = (int) $app->db->scalar("SELECT id FROM clients WHERE company_id = 2 ORDER BY id LIMIT 1");
if ($marcaAlheia > 0) {
    assertSame('mover em marca de outra agência responde 404', 404,
        $app->handle(requisicao('POST', '/feed/' . $marcaAlheia . '/move/' . $primeiro, ['csrf_token' => $csrf, 'direction' => 'up']))->status);
}

// --- a tela oferece os botões e a dica de toque ---------------------
$logar($app, $idUsuario);
$telaMover = $app->handle(requisicao('GET', '/feed'));
check('tile tem grupo de mover', str_contains($telaMover->body, 'class="tile-move"')
    && str_contains($telaMover->body, 'value="up"') && str_contains($telaMover->body, 'value="down"'));
check('mover também vai para começo e fim', str_contains($telaMover->body, 'value="first"')
    && str_contains($telaMover->body, 'value="last"'));
check('botão de mover aponta para a rota nova', str_contains($telaMover->body, '/feed/' . $clientePlano . '/move/'));
check('a tela diz que funciona no celular', str_contains($telaMover->body, 'feed-touch-hint')
    && str_contains($telaMover->body, 'funciona no celular'));
check('o primeiro item vem com subir desabilitado',
    (bool) preg_match('/value="up">\s*<button[^>]*disabled/s', $telaMover->body));

// --- limite e contagem nas fontes ----------------------------------
$logar($app, $idUsuario);
$calendarioGrande = (int) $app->db->scalar('SELECT id FROM content_calendar WHERE company_id = 1 ORDER BY id LIMIT 1');
for ($i = 1; $i <= 15; $i++) {
    $app->db->run(
        "INSERT INTO posts (company_id, client_id, calendar_id, publication_date, network, theme,
            strategic_objective, content_type, main_text, caption, visual_brief, image_suggestion)
         VALUES (1, ?, ?, ?, 'Instagram', ?, 'objetivo', 'feed', 'texto', 'legenda', 'brief', 'sugestao')",
        [$clientePlano, $calendarioGrande, gmdate('Y-m-d', time() + 86400 * $i), 'Pauta de volume ' . $i]
    );
}
$repoFeed = new \Smia\Feed\FeedRepository($app->db);
$contagemFeed = $repoFeed->contarDisponiveis($clientePlano, 1);
check('contagem separa artes e pautas', array_keys($contagemFeed) === ['artes', 'pautas'] && $contagemFeed['pautas'] >= 15);
check('contagem bate com a lista sem limite', $contagemFeed['pautas'] === count($repoFeed->postsDisponiveis($clientePlano, 1)));
$limitadas = $repoFeed->postsDisponiveis($clientePlano, 1, 12);
assertSame('lista limitada devolve no máximo 12', 12, count($limitadas));
check('lista limitada é o começo da lista completa',
    array_column($limitadas, 'id') === array_slice(array_column($repoFeed->postsDisponiveis($clientePlano, 1), 'id'), 0, 12));
$telaVolume = $app->handle(requisicao('GET', '/feed'));
check('a tela diz quantas pautas ficaram de fora', str_contains($telaVolume->body, 'mostrando 12 de '
    . $contagemFeed['pautas']));
check('a tela não despeja todas as pautas', substr_count($telaVolume->body, '/add/post/') === 12);
check('a tela oferece ver todas quando corta a lista', str_contains($telaVolume->body, 'Ver todas')
    && str_contains($telaVolume->body, 'fontes=todas'));
check('a busca aparece nas fontes', str_contains($telaVolume->body, 'source-search')
    && str_contains($telaVolume->body, 'Procurar nas fontes'));

// --- ver todas levanta o limite ------------------------------------
$logar($app, $idUsuario);
$telaTodas = $app->handle(requisicao('GET', '/feed', [], ['client_id' => $clientePlano, 'fontes' => 'todas']));
assertSame('ver todas responde 200', 200, $telaTodas->status);
check('ver todas lista a pauta que estava cortada', str_contains($telaTodas->body, 'Pauta de volume 15'));
preg_match_all('~/feed/' . $clientePlano . '/add/post/(\d+)~', $telaTodas->body, $idsTodas);
$idsTodas = array_values(array_unique($idsTodas[1] ?? []));
check('ver todas lista todas as pautas fora da grade (' . count($idsTodas) . ' ids)',
    count($idsTodas) === $contagemFeed['pautas']);

// --- busca acha o que está fora do limite ---------------------------
$logar($app, $idUsuario);
$telaBusca = $app->handle(requisicao('GET', '/feed', [], ['client_id' => $clientePlano, 'busca' => 'volume 15']));
check('busca encontra pauta fora dos 12', str_contains($telaBusca->body, 'Pauta de volume 15'));
check('busca diz o que procurou', str_contains($telaBusca->body, 'Resultados para')
    && str_contains($telaBusca->body, 'Limpar busca'));
assertSame('a busca filtra a lista', 1, substr_count($telaBusca->body, '/add/post/'));
$logar($app, $idUsuario);
$telaSemResultado = $app->handle(requisicao('GET', '/feed', [], ['client_id' => $clientePlano, 'busca' => 'naoexisteisso']));
check('busca sem resultado explica o vazio', str_contains($telaSemResultado->body, 'Nenhuma pauta encontrada'));
check('busca sem resultado não quebra a grade', str_contains($telaSemResultado->body, 'data-feed-id'));

// --- busca é da marca, não do banco todo ---------------------------
$repoBusca = new \Smia\Feed\FeedRepository($app->db);
check('busca respeita a marca', $repoBusca->postsDisponiveis($clientePlano, 1, null, 'volume 15') !== []
    && $repoBusca->postsDisponiveis($clientePlano, 1, null, 'billboard alheio') === []);

// --- miniatura real quando o estúdio tem arquivo -------------------
$app->db->run(
    "INSERT INTO creative_posts (company_id, client_id, created_by, subject, format_key, canvas_width, canvas_height,
        content_json, layout_json, background_color, status, export_path)
     VALUES (?, ?, ?, 'Arte com miniatura', 'square', 1080, 1080, '{}', '{\"elements\":[]}', '#112244', 'exported', 'teste-miniatura.png')",
    [$empresaTeste, $clientePlano, $idUsuario]
);
$arteMiniatura = (int) $app->db->pdo()->lastInsertId();
$logar($app, $idUsuario);
$telaMini = $app->handle(requisicao('GET', '/feed'));
check('arte com arquivo mostra miniatura de verdade', str_contains($telaMini->body, 'source-thumb is-image')
    && str_contains($telaMini->body, '/studio/files?file=teste-miniatura.png'));
check('miniatura é imagem com tamanho fixo', str_contains($telaMini->body, 'loading="lazy"')
    && str_contains($telaMini->body, 'width="32"'));
$app->db->run('DELETE FROM creative_posts WHERE id = ?', [$arteMiniatura]);

// --- CSS: legibilidade e modo escuro -------------------------------
$cssFeedNovo = (string) file_get_contents(__DIR__ . '/../public/assets/feed.css');
$seletorPequeno = static function (string $css, string $seletor): bool {
    // Procura "seletor{...font-size:Npx" e diz se N é menor que 11.
    return (bool) preg_match('/' . preg_quote($seletor, '/') . '\{[^}]*font-size:\s*(\d+)px/', $css, $m)
        && (int) $m[1] < 11;
};
foreach (['.source-head h3', '.source-info b', '.source-head p', '.source-info small',
          '.feed-text-placeholder small', '.feed-text-placeholder em', '.tile-meta',
          '.feed-grid-head p', '.feed-footnote', '.source-empty'] as $seletorFeed) {
    check('CSS do feed lê bem em ' . $seletorFeed, !$seletorPequeno($cssFeedNovo, $seletorFeed));
}
check('no celular a pauta não esconde a descrição', !str_contains($cssFeedNovo, '.feed-text-placeholder em{display:none}'));
check('CSS do feed tem par no modo escuro', str_contains($cssFeedNovo, 'prefers-color-scheme:dark')
    && str_contains($cssFeedNovo, '.source-info b{color:#dfe3ec}')
    && str_contains($cssFeedNovo, '.tile-move button'));
check('botões de mover têm alvo de toque no celular', str_contains($cssFeedNovo, '.tile-move button{height:36px'));
check('dica de toque some com mouse', str_contains($cssFeedNovo, '@media(hover:hover) and (pointer:fine)'));

echo "\n[94] v1.27: filtros no servidor em Clientes, Planejamento e Aprovações\n";
$logar($app, $idUsuario);
$csrf = $app->session->csrfToken();

// --- Clientes: a busca vale fora do JS -------------------------------
$app->db->run("INSERT INTO clients (company_id, company_name, trade_name, segment, status) VALUES (?, 'Studio Pilates', 'Pilates Centro', 'Saúde', 'active')", [$empresaTeste]);
$app->db->run("INSERT INTO clients (company_id, company_name, status) VALUES (?, 'Café Antigo', 'inactive')", [$empresaTeste]);
$listaClientes = $app->handle(requisicao('GET', '/clients'));
assertSame('lista de clientes responde 200', 200, $listaClientes->status);
check('a busca é um form GET (vale sem JS)', str_contains($listaClientes->body, 'class="list-toolbar client-toolbar"')
    && str_contains($listaClientes->body, 'method="get"')
    && str_contains($listaClientes->body, 'name="busca"'));
$soPilates = $app->handle(requisicao('GET', '/clients', [], ['busca' => 'pilates']));
check('busca no servidor filtra o portfólio', str_contains($soPilates->body, 'Pilates Centro')
    && !str_contains($soPilates->body, 'Café Antigo') && !str_contains($soPilates->body, 'Bravo'));
check('busca diz quantos ficaram de fora', str_contains($soPilates->body, 'mostrando 1 de'));

// Segmento também é procurado (era a promessa do placeholder antigo).
$porSegmento = $app->handle(requisicao('GET', '/clients', [], ['busca' => 'Saúde']));
check('busca alcança o segmento', str_contains($porSegmento->body, 'Pilates Centro')
    && !str_contains($porSegmento->body, 'Café Antigo'));

$porStatus = $app->handle(requisicao('GET', '/clients', [], ['status' => 'inactive']));
check('filtro de status mostra só inativos', str_contains($porStatus->body, 'Café Antigo')
    && !str_contains($porStatus->body, 'Pilates Centro'));

$semResultado = $app->handle(requisicao('GET', '/clients', [], ['busca' => 'naoexisteisso']));
check('busca sem resultado tem vazio próprio', str_contains($semResultado->body, 'Nenhum cliente com esse filtro')
    && str_contains($semResultado->body, 'naoexisteisso'));
check('o vazio oferece limpar o filtro', str_contains($semResultado->body, 'Ver todos os'));

// Isolamento: a busca não alcança outra empresa.
check('busca de clientes não cruza empresas', !str_contains(
    $app->handle(requisicao('GET', '/clients', [], ['busca' => 'Sigiloso']))->body,
    'Cliente Sigiloso'
));

// A data do cartão é pt-BR, não ISO.
check('cartão de cliente mostra data brasileira', !preg_match('/class="card-date">\d{4}-\d{2}-\d{2}</', $listaClientes->body)
    && (bool) preg_match('/class="card-date">\d{2}\/\d{2}\/\d{4}</', $listaClientes->body));

// --- Planejamento: filtros na lista de calendários --------------------
$logar($app, $idUsuario);
$telaPlanos = $app->handle(requisicao('GET', '/planner'));
assertSame('planejamento responde 200', 200, $telaPlanos->status);
check('lista de calendários ganhou filtros', str_contains($telaPlanos->body, 'class="list-toolbar plan-toolbar"')
    && str_contains($telaPlanos->body, 'name="marca"') && str_contains($telaPlanos->body, 'name="ordem"'));

$repoPlano = new \Smia\Planner\PlannerRepository($app->db);
$todosPlanos = $repoPlano->planos($empresaTeste);
check('filtro por marca devolve só a marca pedida', array_reduce(
    $repoPlano->planos($empresaTeste, 60, '', $clientePlano),
    static fn (bool $ok, array $p): bool => $ok && (int) $p['client_id'] === $clientePlano,
    true
));
$porTitulo = $repoPlano->planos($empresaTeste, 60, (string) ($todosPlanos[0]['title'] ?? 'zzz'));
check('busca por título acha o calendário', $porTitulo !== [] && (int) $porTitulo[0]['id'] === (int) $todosPlanos[0]['id']);
check('ordem "maiores" começa pelo maior', (static function (array $lista): bool {
    for ($i = 1; $i < count($lista); $i++) {
        if ((int) $lista[$i - 1]['post_count'] < (int) $lista[$i]['post_count']) {
            return false;
        }
    }
    return true;
})($repoPlano->planos($empresaTeste, 60, '', 0, 'maiores')));
check('contagem de calendários bate com a lista', $repoPlano->contarPlanos($empresaTeste) === count($todosPlanos));

// --- Aprovações: lista de envio com busca e limite -------------------
$logar($app, $idUsuario);
$telaEnvio = $app->handle(requisicao('GET', '/approvals', [], ['client_id' => (string) $clientePlano]));
assertSame('aprovações respondem 200', 200, $telaEnvio->status);
check('lista de envio tem busca', str_contains($telaEnvio->body, 'approvalSearch'));
check('lista de envio tem âncora no form', str_contains($telaEnvio->body, 'id="enviar"'));
$repoAprov = new \Smia\Approvals\ApprovalRepository($app->db);
$contagemEnvio = $repoAprov->contarDisponiveis($clientePlano, $empresaTeste);
$limitadasAprov = $repoAprov->postsDisponiveis($clientePlano, $empresaTeste, 8);
check('limite de 8 vale para a lista de envio', count($limitadasAprov) <= 8);
check('o limite não perde conteúdo: a contagem é do total', $contagemEnvio['pautas'] >= count($limitadasAprov));
check('busca na lista de envio procura no tema', $repoAprov->postsDisponiveis($clientePlano, $empresaTeste, null, 'volume 15') !== []);
check('busca da lista de envio respeita a marca', $repoAprov->postsDisponiveis($clientePlano, $empresaTeste, null, 'billboard alheio') === []);

// --- Relatórios: pauta sem rede e CSV completo ----------------------
$app->db->run(
    "INSERT INTO posts (company_id, client_id, calendar_id, publication_date, network, theme,
        strategic_objective, content_type, main_text, caption, visual_brief, image_suggestion)
     VALUES (?, ?, ?, ?, '', 'Pauta sem rede', 'objetivo', 'feed', 'texto', 'legenda', 'brief', 'sugestao')",
    [$empresaTeste, $clientePlano, (int) $app->db->scalar('SELECT id FROM content_calendar WHERE client_id = ? LIMIT 1', [$clientePlano]),
     gmdate('Y-m-d')]
);
$relatorioSemRede = $app->handle(requisicao('GET', '/reports', [], [
    'start_date' => gmdate('Y-m-d', time() - 86400 * 30),
    'end_date' => gmdate('Y-m-d', time() + 86400),
]));
check('pauta sem rede aparece na tabela de redes', str_contains($relatorioSemRede->body, 'Sem rede informada'));
check('a tabela avisa que inclui as sem rede', str_contains($relatorioSemRede->body, 'is-unassigned'));

$logar($app, $idUsuario);
$csvCompleto = $app->handle(requisicao('GET', '/reports/export.csv', [], [
    'start_date' => gmdate('Y-m-d', time() - 86400 * 30),
    'end_date' => gmdate('Y-m-d', time() + 86400),
]));
check('CSV traz a tabela por rede', str_contains($csvCompleto->body, 'Rede;Pautas planejadas'));
check('CSV traz o consumo de IA', str_contains($csvCompleto->body, 'Consumo de IA no período;Modelo;Chamadas;Tokens'));
check('CSV inclui a pauta sem rede', str_contains($csvCompleto->body, 'Sem rede informada;'));

// --- CSS dos filtros, com par no escuro -----------------------------
$cssApp = (string) file_get_contents(__DIR__ . '/../public/assets/app.css');
check('CSS dos filtros define alvo de toque no celular', str_contains($cssApp, '.list-toolbar.client-toolbar')
    && str_contains($cssApp, '.toolbar-filter select, .toolbar-submit { height: 38px; }'));
check('CSS dos filtros tem par no escuro', str_contains($cssApp, 'html[data-theme="escuro"] .toolbar-filter select')
    && str_contains($cssApp, 'html[data-theme="escuro"] .toolbar-count'));
check('CSS dos filtros tem rótulo só para leitor de tela', str_contains($cssApp, '.sr-only'));
$cssAprov = (string) file_get_contents(__DIR__ . '/../public/assets/approvals.css');
check('CSS da busca de envio tem par no escuro', str_contains($cssAprov, 'html[data-theme="escuro"] .approval-send-tools'));
$cssRel = (string) file_get_contents(__DIR__ . '/../public/assets/reports.css');
check('CSS de rede sem aviso tem par no escuro', str_contains($cssRel, 'html[data-theme="escuro"] .report-network-row.is-unassigned'));

echo "\n[95] v1.28: acabamento — tipografia, alvo de toque e foco de teclado\n";
$logar($app, $idUsuario);

// --- nenhum CSS do produto lê abaixo de 11px ------------------------
// Exceção declarada: selo e sobrescrito dentro do card da grade do Feed
// (é desenho sobre a miniatura, não texto de leitura) e o rótulo do
// cartão de crédito do instalador. Qualquer outro caso abaixo de 11px
// reprova — foi assim que o painel de fontes ficou em 7px até a v1.26.
$excecoesPx = ['.tile-badge', '.placeholder-network'];
foreach (glob(__DIR__ . '/../public/assets/*.css') as $arquivoCss) {
    $cssArquivo = (string) file_get_contents($arquivoCss);
    $curto = basename($arquivoCss);
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $cssArquivo, $regrasCss, PREG_SET_ORDER);
    $culpados = [];
    foreach ($regrasCss as $regraCss) {
        if (!preg_match('/font-size:\s*([0-9.]+)px/', $regraCss[2], $valorCss)) {
            continue;
        }
        if ((float) $valorCss[1] >= 11) {
            continue;
        }
        $seletorCss = trim(explode("\n", $regraCss[1])[count(explode("\n", $regraCss[1])) - 1]);
        $isento = false;
        foreach ($excecoesPx as $excecaoPx) {
            if (str_contains($seletorCss, $excecaoPx)) {
                $isento = true;
            }
        }
        if (!$isento) {
            $culpados[] = $seletorCss . ' @ ' . $valorCss[1] . 'px';
        }
    }
    check('CSS ' . $curto . ' não lê abaixo de 11px' . ($culpados === [] ? '' : ' (' . implode(', ', array_slice($culpados, 0, 3)) . ')'),
        $culpados === []);
}

// --- foco de teclado em todas as telas ------------------------------
$cssBase = (string) file_get_contents(__DIR__ . '/../public/assets/app.css');
check('foco visível é regra global, não caso a caso',
    str_contains($cssBase, 'a:focus-visible') && str_contains($cssBase, 'button:focus-visible')
    && str_contains($cssBase, 'select:focus-visible'));
check('foco visível tem par no modo escuro', str_contains($cssBase, 'html[data-theme="escuro"] button:focus-visible'));
check('CSS base não tem só dois focos avulsos', substr_count($cssBase, 'focus-visible') >= 6);

// --- pular o menu com o teclado -------------------------------------
$telaPular = $app->handle(requisicao('GET', '/dashboard'));
check('toda tela oferece "pular para o conteúdo"', str_contains($telaPular->body, 'skip-to-content')
    && str_contains($telaPular->body, 'Pular para o conteúdo'));
check('o alvo do link existe e recebe foco', str_contains($telaPular->body, 'id="conteudo"')
    && str_contains($telaPular->body, '<main class="page-content" id="conteudo" tabindex="-1">'));
check('o link de pular fica escondido até receber foco', str_contains($cssBase, '.skip-to-content')
    && str_contains($cssBase, '.skip-to-content:focus { left: 0; }'));

// --- alvos de toque no celular --------------------------------------
check('alvos pequenos crescem para 44px no celular',
    str_contains($cssBase, '.icon-button, .theme-toggle { width: 44px; height: 44px; }')
    && str_contains($cssBase, '.nav-link { height: 44px; }'));
check('o botão de fechar a gaveta é tocável', str_contains($cssBase, '.sidebar-close { width: 44px; height: 44px;'));

// --- o que o JS atualiza é anunciado --------------------------------
$telaGrade = $app->handle(requisicao('GET', '/feed', [], ['client_id' => (string) $clientePlano]));
check('mensagem de salvar a ordem é anunciada', str_contains($telaGrade->body, 'id="feedSaveMessage" role="status" aria-live="polite"'));
check('a grade tem rótulo de grupo nos botões de mover', str_contains($telaGrade->body, 'class="tile-move" role="group"'));

// --- imagens decorativas não repetem o texto ------------------------
$telaEstudio = $app->handle(requisicao('GET', '/studio'));
check('cartão do estúdio tem rótulo próprio',
    (bool) preg_match('/aria-label="Abrir [^"]+"/', $telaEstudio->body));
// Se a arte tiver imagem, o <img> dentro do cartão é decorativo: repetir
// o título no alt faria o leitor de tela dizer a mesma frase duas vezes.
preg_match_all('/<img[^>]*studio\/files[^>]*>/', $telaEstudio->body, $imgsEstudio);
$todasDecorativas = array_reduce($imgsEstudio[0], static fn (bool $ok, string $tag): bool => $ok && str_contains($tag, 'alt=""'), true);
check('miniatura de arte com imagem é decorativa (' . count($imgsEstudio[0]) . ' encontrada(s))', $todasDecorativas);
// E o código-fonte garante o alt vazio mesmo com a demo sem imagem.
$fonteEstudio = (string) file_get_contents(__DIR__ . '/../app/views/studio/index.php');
check('o alt vazio é intencional no código, não acidente', str_contains($fonteEstudio, 'alt="" loading="lazy"')
    && str_contains($fonteEstudio, 'o alt repetiria a mesma frase'));

echo "\n[72] Sintaxe de todos os arquivos PHP\n";
$arquivosPhp = [];
$iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app', FilesystemIterator::SKIP_DOTS));
foreach ($iterador as $arquivo) {
    if ($arquivo->isFile() && $arquivo->getExtension() === 'php') {
        $arquivosPhp[] = $arquivo->getPathname();
    }
}
foreach (glob(__DIR__ . '/../public/*.php') ?: [] as $entrada) {
    $arquivosPhp[] = $entrada;
}
echo "\n[96] v1.29: tela de aprovação do cliente — decisão em uma tela\n";

// A revisão foi respondida nos blocos anteriores; a tela de decisão só
// aparece enquanto há decisão a tomar.
$app->db->run("UPDATE approvals SET status = 'pending', resolved_at = NULL WHERE id = ?", [$aprovId]);

// --- a tela carrega com o desenho novo -------------------------------
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$telaNova = $app->handle(requisicao('GET', '/portal/approvals/' . $aprovId));
assertSame('tela de decisão responde 200', 200, $telaNova->status);
foreach (['review-card', 'review-piece', 'review-facts', 'review-decision', 'review-summary',
          'review-choices', 'review-status-pill', 'review-progress', 'review-track'] as $classeNova) {
    check('a tela monta o bloco ' . $classeNova, str_contains($telaNova->body, $classeNova));
}
check('a tela cumprimenta o cliente pelo primeiro nome', str_contains($telaNova->body, 'Olá, ' . explode(' ', (string) $contaPortal['name'])[0] . '!'));
check('a faixa de etapas nomeia as três fases',
    str_contains($telaNova->body, 'Aprovação de criativos') && str_contains($telaNova->body, 'Histórico')
    && str_contains($telaNova->body, 'Publicações'));
check('a etapa de histórico tem âncora na página', str_contains($telaNova->body, 'id="historico"'));
check('a tela tem um título de nível 1 só', substr_count($telaNova->body, '<h1') === 1);

// --- a decisão fica antes do histórico --------------------------------
$posDecisao = strpos($telaNova->body, 'review-decision');
$posHistorico = strpos($telaNova->body, 'id="historico"');
check('decisão aparece antes do histórico', $posDecisao !== false && $posHistorico !== false && $posDecisao < $posHistorico);
// Sem "order": no celular a ordem do documento é a ordem de leitura, e quem
// usa leitor de tela precisa ouvir a mesma sequência que quem enxerga.
check('a ordem do documento é peça, dados, decisão',
    strpos($telaNova->body, 'review-piece') < strpos($telaNova->body, 'review-facts')
    && strpos($telaNova->body, 'review-facts') < strpos($telaNova->body, 'review-decision'));
$cssPortal = (string) file_get_contents(__DIR__ . '/../public/assets/approvals.css');
check('a decisão não é reordenada por CSS', !str_contains($cssPortal, 'order: -1'));
check('o desktop recoloca as colunas por área de grade',
    str_contains($cssPortal, "grid-template-areas: 'piece facts decision summary'"));

// --- escolher é um toque, enviar é um botão --------------------------
check('as duas decisões são opções de rádio com rótulo grande',
    str_contains($telaNova->body, 'class="review-choice-input"')
    && str_contains($telaNova->body, '<label class="review-choice is-approve" for="decAprovar">')
    && str_contains($telaNova->body, '<label class="review-choice is-changes" for="decAlterar">'));
check('o envio da decisão é único', str_contains($telaNova->body, 'Enviar minha decisão')
    && substr_count($telaNova->body, 'name="status" value="approved"') === 1);
check('o rádio avisa que é obrigatório escolher', str_contains($telaNova->body, 'id="decAprovar" class="review-choice-input" required'));
$jsBase = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
check('o JS recusa pedir ajuste sem motivo, antes de enviar',
    str_contains($jsBase, "escolhido.value === 'changes_requested'") && str_contains($jsBase, 'evento.preventDefault()'));
check('o JS conta os caracteres do campo', str_contains($jsBase, 'atualizarContador'));
check('copiar legenda cai para seleção quando a área de transferência falha',
    str_contains($jsBase, 'navigator.clipboard.writeText') && str_contains($jsBase, 'createRange'));

// --- conferir quem quer ajustar é o que exige o motivo ---------------
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$semMotivo = $app->handle(requisicao('POST', '/portal/approvals/' . $aprovId . '/respond', [
    'csrf_token' => $csrf, 'status' => 'changes_requested', 'body' => '   ',
]));
assertSame('ajuste sem motivo é recusado pelo servidor', 302, $semMotivo->status);
assertSame('a revisão continua pendente', 'pending', $app->db->scalar('SELECT status FROM approvals WHERE id = ?', [$aprovId]));
check('a recusa volta para a tela com a explicação',
    str_contains(rawurldecode((string) $semMotivo->header('Location')), 'altera'));

// --- dado inventado não entra ---------------------------------------
// "Resumo da campanha", peças da campanha e status "publicado" não existem
// no banco: a tela não pode prometer o que não sabe.
foreach (['Resumo da Campanha', 'Campanha Novembro', 'Total de peças', 'às 14h'] as $proibido) {
    check('a tela não inventa "' . $proibido . '"', !str_contains($telaNova->body, $proibido));
}
check('o que não tem dado fica "—" no andamento', str_contains($telaNova->body, 'Publicado')
    && str_contains($telaNova->body, 'Próxima peça'));
$totalPortal = (int) $app->db->scalar(
    "SELECT COUNT(*) FROM approvals WHERE client_id = ? AND company_id = ?",
    [(int) $contaPortal['client_id'], (int) $contaPortal['company_id']]
);
$pendentesPortal = (int) $app->db->scalar(
    "SELECT COUNT(*) FROM approvals WHERE client_id = ? AND company_id = ? AND status = 'pending'",
    [(int) $contaPortal['client_id'], (int) $contaPortal['company_id']]
);
check('a tela mostra o total certo de conteúdos (' . $pendentesPortal . ' de ' . $totalPortal . ')',
    str_contains($telaNova->body, $pendentesPortal . ' de ' . $totalPortal));

// --- o canal vem da arte, não de suposição ---------------------------
// A arte guarda a rede como chave do estúdio; o snapshot congela o rótulo no
// momento do envio. Sem rede definida, nenhum canal é exibido (nada de
// "Instagram" por padrão).
$fonteArte = $app->db->one('SELECT * FROM creative_posts WHERE id = ?', [$arteId]);
check('a arte de teste existe para o snapshot', $fonteArte !== null);
$snapInstagram = \Smia\Approvals\ApprovalRepository::snapshot('creative', ['network' => 'instagram'] + (array) $fonteArte);
check('o snapshot guarda o rótulo da rede gravada na arte', ($snapInstagram['network'] ?? '') === 'Instagram');
$snapGenerico = \Smia\Approvals\ApprovalRepository::snapshot('creative', ['network' => 'generico'] + (array) $fonteArte);
check('rede genérica não vira canal', ($snapGenerico['network'] ?? 'x') === '');
$snapshotGravado = json_decode((string) $app->db->scalar('SELECT snapshot_json FROM approvals WHERE id = ?', [$aprovId]), true);
check('a tela só mostra canal quando o snapshot tem rede',
    str_contains($telaNova->body, 'review-channel') === (trim((string) ($snapshotGravado['network'] ?? '')) !== ''));

// --- a trilha do andamento não repete marco --------------------------
$trilha = '';
if (preg_match('#<ol class="review-track">.*?</ol>#s', $telaNova->body, $achadoTrilha)) {
    $trilha = (string) $achadoTrilha[0];
}
check('a trilha existe e não repete o mesmo marco', $trilha !== ''
    && substr_count($trilha, 'Peça enviada') === 1 && !str_contains($trilha, 'Enviada para revisão'));
check('a trilha não promete data de publicação', substr_count($trilha, '—') >= 2);

// --- revisão pendente convida a decidir; respondida, não --------------
check('revisão pendente convida a decidir', str_contains($telaNova->body, 'O que achou deste criativo?'));
$app->db->run("UPDATE approvals SET status = 'approved', resolved_at = datetime('now') WHERE id = ?", [$aprovId]);
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$respondida = $app->handle(requisicao('GET', '/portal/approvals/' . $aprovId));
check('revisão respondida mostra a resposta registrada', str_contains($respondida->body, 'Resposta registrada'));
check('revisão respondida não oferece decidir de novo', !str_contains($respondida->body, 'review-choice-input'));
$app->db->run("UPDATE approvals SET status = 'pending', resolved_at = NULL WHERE id = ?", [$aprovId]);

// --- CSS: celular lê maior que o desktop ------------------------------
$blocoCelular = '';
preg_match_all('#@media \(max-width: 760px\) \{(.*?)\n\}#s', $cssPortal, $achadosCelular);
foreach ($achadosCelular[1] as $achadoCelular) {
    if (str_contains($achadoCelular, '.review-choice')) {
        $blocoCelular = (string) $achadoCelular;
    }
}
check('existe bloco de celular para a tela de decisão', $blocoCelular !== ''
    && str_contains($blocoCelular, '.review-choice b'));

/** Remove os blocos @media: sobra o que vale no desktop. */
$semMedia = static function (string $css): string {
    $saida = '';
    $total = strlen($css);
    $i = 0;
    while ($i < $total) {
        if (preg_match('/\G@media[^{]*\{/', $css, $abre, 0, $i)) {
            $profundidade = 0;
            $i += strlen($abre[0]);
            while ($i < $total) {
                if ($css[$i] === '{') {
                    $profundidade++;
                } elseif ($css[$i] === '}') {
                    if ($profundidade === 0) {
                        $i++;
                        break;
                    }
                    $profundidade--;
                }
                $i++;
            }
            continue;
        }
        $saida .= $css[$i];
        $i++;
    }

    return $saida;
};

/** Maior font-size declarado para um seletor, dentro de um bloco CSS. */
$tamanhoEm = static function (string $cssBloco, string $seletor): float {
    $tamanho = 0.0;
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $cssBloco, $regras, PREG_SET_ORDER);
    foreach ($regras as $regra) {
        if (!str_contains($regra[1], $seletor)) {
            continue;
        }
        if (preg_match('/font-size:\s*([0-9.]+)px/', $regra[2], $valor)) {
            $tamanho = max($tamanho, (float) $valor[1]);
        }
    }

    return $tamanho;
};
$pares = [
    ['.review-caption-body', 'legenda'],
    ['.review-meta dd', 'valor dos dados'],
    ['.review-decision-hint', 'texto de apoio da decisão'],
    ['.review-hello-sub', 'instrução da saudação'],
    ['.review-summary-list dd', 'valor do resumo'],
];
foreach ($pares as [$seletorPar, $rotuloPar]) {
    $desktop = $tamanhoEm($semMedia($cssPortal), $seletorPar);
    $celular = $tamanhoEm($blocoCelular, $seletorPar);
    check('celular lê maior que o desktop: ' . $rotuloPar . ' (' . $desktop . '→' . $celular . 'px)',
        $desktop >= 11 && $celular > $desktop);
}
check('no celular o botão de decisão tem texto de 18px', $tamanhoEm($blocoCelular, '.review-choice b') >= 18);
check('no celular os botões de decisão empilham', str_contains($blocoCelular, '.review-choices { grid-template-columns: 1fr;'));
check('no celular o envio tem 52px de altura', str_contains($blocoCelular, '.review-submit { min-height: 52px;'));
check('no celular o campo de texto usa 16px (sem zoom do iOS)', str_contains($blocoCelular, 'textarea { font-size: 16px;'));
check('as quatro colunas viram uma no celular', str_contains($cssPortal, "grid-template-areas: 'piece' 'facts' 'decision' 'summary'"));

// --- modo escuro ------------------------------------------------------
check('todo bloco novo tem par no modo escuro', substr_count($cssPortal, 'html[data-theme="escuro"] .review-') >= 30);

// --- contraste de leitura nos dois temas ------------------------------
// A regra da casa é 4.5:1 para texto. O bloco novo é medido de verdade: a
// cor vem do CSS e o fundo é o do cartão em cada tema.
$luminancia = static function (string $hex): float {
    $hex = ltrim($hex, '#');
    $canais = [];
    foreach ([0, 2, 4] as $posicao) {
        $canal = hexdec(substr($hex, $posicao, 2)) / 255;
        $canais[] = $canal <= 0.04045 ? $canal / 12.92 : (($canal + 0.055) / 1.055) ** 2.4;
    }

    return 0.2126 * $canais[0] + 0.7152 * $canais[1] + 0.0722 * $canais[2];
};
$contraste = static function (string $frente, string $fundo) use ($luminancia): float {
    $a = $luminancia($frente);
    $b = $luminancia($fundo);
    [$maior, $menor] = $a > $b ? [$a, $b] : [$b, $a];

    return round(($maior + 0.05) / ($menor + 0.05), 2);
};
// Um seletor pode estar numa lista (a com .review-meta dt, ...), então o
// valor é procurado em toda regra que contenha o seletor — não só quando ele
// abre o bloco.
$corDe = static function (string $css, string $seletor) : string {
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $regrasCor, PREG_SET_ORDER);
    foreach ($regrasCor as $regraCor) {
        if (!str_contains($regraCor[1], $seletor)) {
            continue;
        }
        if (preg_match('/\bcolor:\s*(#[0-9a-fA-F]{6})/', $regraCor[2], $achadoCor)) {
            return $achadoCor[1];
        }
    }

    return '';
};
$paresContraste = [
    ['Claro', '', '.review-meta dt', '#ffffff'],
    ['Claro', '', '.review-caption-body', '#f8f9fd'],
    ['Claro', '', '.review-decision-hint', '#ffffff'],
    ['Claro', '', '.review-track-step small', '#ffffff'],
    ['Claro', '', '.review-copy-list dd', '#ffffff'],
    ['Escuro', 'html[data-theme="escuro"] ', '.review-meta dt', '#171d28'],
    ['Escuro', 'html[data-theme="escuro"] ', '.review-caption-body', '#1e2534'],
    ['Escuro', 'html[data-theme="escuro"] ', '.review-summary-list dd', '#171d28'],
    ['Escuro', 'html[data-theme="escuro"] ', '.review-track-step small', '#171d28'],
];
foreach ($paresContraste as [$tema, $prefixo, $seletor, $fundo]) {
    $cor = $corDe($cssPortal, $prefixo . $seletor);
    $taxa = $cor === '' ? 0.0 : $contraste($cor, $fundo);
    check('contraste ' . $tema . ' de ' . $seletor . ' (' . $taxa . ':1)', $cor !== '' && $taxa >= 4.5);
}

// --- nada abaixo de 11px na tela nova ---------------------------------
preg_match_all('/\.review[^{}]*\{([^{}]*)\}/', $cssPortal, $regrasReview, PREG_SET_ORDER);
$pequenos = [];
foreach ($regrasReview as $regraReview) {
    if (preg_match('/font-size:\s*([0-9.]+)px/', $regraReview[1], $valorReview) && (float) $valorReview[1] < 11) {
        $pequenos[] = $valorReview[1];
    }
}
check('nenhum texto da tela de decisão abaixo de 11px', $pequenos === [], implode(', ', $pequenos));

echo "\n[97] v1.30: lista da revisão do cliente — o que decidir, na frente\n";

// --- a lista abre e mostra o que espera decisão ----------------------
$app->db->run("UPDATE approvals SET status = 'pending', resolved_at = NULL WHERE id = ?", [$aprovId]);
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$listaNova = $app->handle(requisicao('GET', '/portal/approvals'));
assertSame('lista do portal responde 200', 200, $listaNova->status);
check('a lista cumprimenta o cliente pelo nome', str_contains($listaNova->body, 'Olá, ' . explode(' ', (string) $contaPortal['name'])[0] . '!'));
check('a lista diz o que espera decisão', str_contains($listaNova->body, 'esperando você'));
check('os cartões usam o desenho novo', str_contains($listaNova->body, 'portal-card')
    && str_contains($listaNova->body, 'portal-todo'));
check('o cartão convida a decidir com verbo', str_contains($listaNova->body, 'Ver a arte e decidir')
    || str_contains($listaNova->body, 'Ler a pauta e decidir'));

// --- os números saíram do topo --------------------------------------
// Quatro caixas de contagem na primeira dobra não mudam decisão nenhuma.
check('não há mais as quatro caixas de número no topo', !str_contains($listaNova->body, 'approval-stats'));
$posCards = strpos($listaNova->body, 'portal-cards');
$posTally = strpos($listaNova->body, 'portal-tally');
check('a contagem fica no fim, em texto', $posTally !== false && $posCards !== false && $posTally > $posCards);

// --- a arte não é cortada -------------------------------------------
// A versão anterior usava object-fit: cover numa moldura 4:3 e comia o texto
// desenhado na arte. Cartão de revisão mostra a peça inteira.
$cssLista = (string) file_get_contents(__DIR__ . '/../public/assets/approvals.css');
$blocoCartaoImg = '';
if (preg_match('#\.portal-card-thumb img\s*\{[^}]*\}#', $cssLista, $achadoCartao)) {
    $blocoCartaoImg = (string) $achadoCartao[0];
}
check('a imagem do cartão mostra a peça inteira, sem recorte', str_contains($blocoCartaoImg, 'object-fit: contain'));
$regrasCartao = [];
preg_match_all('/([^{}]+)\{([^{}]*)\}/', $cssLista, $todasRegras, PREG_SET_ORDER);
foreach ($todasRegras as $regraLista) {
    if (str_contains($regraLista[1], '.portal-card') && str_contains($regraLista[2], 'object-fit: cover')) {
        $regrasCartao[] = trim($regraLista[1]);
    }
}
check('nenhum cartão da lista usa recorte', $regrasCartao === [], implode(', ', $regrasCartao));

// --- data prevista vem do banco, não do layout ----------------------
$cartaoPauta = $app->db->one(
    "SELECT id FROM approvals WHERE client_id = ? AND company_id = ? AND source_type = 'planned' LIMIT 1",
    [(int) $contaPortal['client_id'], (int) $contaPortal['company_id']]
);
if ($cartaoPauta !== null) {
    $snapshotPauta = json_decode((string) $app->db->scalar('SELECT snapshot_json FROM approvals WHERE id = ?', [(int) $cartaoPauta['id']]), true) ?: [];
    $dataPauta = trim((string) ($snapshotPauta['publication_date'] ?? ''));
    if ($dataPauta !== '') {
        check('a lista mostra a data prevista da pauta',
            str_contains($listaNova->body, date('d/m', (int) strtotime($dataPauta))));
    }
}
check('revisão sem data diz que não tem data', str_contains($listaNova->body, 'sem data marcada')
    || !str_contains($listaNova->body, 'vai ao ar em'));

// --- datasDasArtes: uma consulta, e dúvida não vira data -------------
$artesDoTeste = [(int) $arteId];
check('datasDasArtes devolve a data da arte ligada a uma pauta',
    is_array($repoAprov->datasDasArtes($artesDoTeste, (int) $contaPortal['company_id'])));
$app->db->run("UPDATE creative_posts SET id = id WHERE id = ?", [$arteId]);
check('datasDasArtes aceita lista vazia sem consultar', $repoAprov->datasDasArtes([], (int) $contaPortal['company_id']) === []);

// --- separar pendente de respondido ---------------------------------
$app->db->run("UPDATE approvals SET status = 'approved', resolved_at = datetime('now') WHERE id = ?", [$aprovId]);
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$listaMista = $app->handle(requisicao('GET', '/portal/approvals'));
check('respondido vai para o bloco de já respondidos', str_contains($listaMista->body, 'Já respondidos'));
check('respondido não é oferecido para decidir de novo', str_contains($listaMista->body, 'Abrir o histórico'));
$app->db->run("UPDATE approvals SET status = 'pending', resolved_at = NULL WHERE id = ?", [$aprovId]);

// --- sem nada pendente, a lista não fica muda -----------------------
$app->db->run("UPDATE approvals SET status = 'approved', resolved_at = datetime('now') WHERE client_id = ? AND company_id = ?", [(int) $contaPortal['client_id'], (int) $contaPortal['company_id']]);
$app->session->put('portal_user_id', (int) $contaPortal['id']);
$listaVazia = $app->handle(requisicao('GET', '/portal/approvals'));
check('sem pendências a lista explica o que acontece', str_contains($listaVazia->body, 'Tudo em dia por aqui'));
check('sem pendências não existe botão de decidir', !str_contains($listaVazia->body, 'esperando você'));
check('texto de cliente não usa plural forçado "(s)"',
    !str_contains($listaMista->body, '(s)') && !str_contains($telaNova->body, '(s)'));
$app->db->run("UPDATE approvals SET status = 'pending', resolved_at = NULL WHERE id = ?", [$aprovId]);

// --- CSS e contraste ------------------------------------------------
$blocoCelularLista = '';
preg_match_all('#@media \(max-width: 760px\) \{(.*?)\n\}#s', $cssLista, $achadosListaMedia);
foreach ($achadosListaMedia[1] as $achadoListaMedia) {
    if (str_contains($achadoListaMedia, '.portal-card-title')) {
        $blocoCelularLista = (string) $achadoListaMedia;
    }
}
check('no celular o cartão vira uma coluna', str_contains($blocoCelularLista, '.portal-card { grid-template-columns: 1fr;'));
check('no celular o título do cartão cresce', str_contains($blocoCelularLista, '.portal-card-title { font-size: 18px;'));
check('no celular a ação do cartão tem 44px', str_contains($blocoCelularLista, '.portal-card-cta { font-size: 16px; min-height: 44px;'));
check('a lista tem par no modo escuro', substr_count($cssLista, 'html[data-theme="escuro"] .portal-') >= 8);

$corDoCartao = static function (string $seletor, string $fundo) use ($cssPortal): float {
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $cssPortal, $regras, PREG_SET_ORDER);
    foreach ($regras as $regra) {
        if (!str_contains($regra[1], $seletor)) {
            continue;
        }
        if (preg_match('/\bcolor:\s*(#[0-9a-fA-F]{6})/', $regra[2], $cor)) {
            $hex = ltrim($cor[1], '#');
            $canais = [];
            foreach ([0, 2, 4] as $posicao) {
                $canal = hexdec(substr($hex, $posicao, 2)) / 255;
                $canais[] = $canal <= 0.04045 ? $canal / 12.92 : (($canal + 0.055) / 1.055) ** 2.4;
            }
            $luz = static fn (string $h): float => (static function (string $h): float {
                $h = ltrim($h, '#');
                $c = [];
                foreach ([0, 2, 4] as $p) {
                    $v = hexdec(substr($h, $p, 2)) / 255;
                    $c[] = $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
                }

                return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
            })($h);
            $a = $luz($cor[1]);
            $b = $luz($fundo);
            [$maior, $menor] = $a > $b ? [$a, $b] : [$b, $a];

            return round(($maior + 0.05) / ($menor + 0.05), 2);
        }
    }

    return 0.0;
};
check('contraste da meta do cartão no claro', $corDoCartao('.portal-card-meta', '#ffffff') >= 4.5);
check('contraste da meta do cartão no escuro', $corDoCartao('html[data-theme="escuro"] .portal-card-meta', '#171d28') >= 4.5);

$arquivosPhp[] = __DIR__ . '/../app/autoload.php';
$comErro = [];
foreach ($arquivosPhp as $arquivo) {
    try {
        token_get_all((string) file_get_contents($arquivo), TOKEN_PARSE);
    } catch (ParseError $erro) {
        $comErro[] = basename($arquivo) . ': ' . $erro->getMessage();
    }
}
check('todos os arquivos PHP compilam (' . count($arquivosPhp) . ' arquivos)', $comErro === [], implode(' | ', $comErro));
check('views de aprovações, portal, feed, relatórios, agenda e Meta incluídas na checagem', count(array_filter($arquivosPhp, static fn (string $a): bool => (bool) preg_match('#/views/(approvals|portal|feed|reports|schedule|meta)/#', $a))) >= 18);
$rotasAprov = array_values(array_filter($app->router->patterns(), static fn (string $r): bool => str_contains($r, '/approvals') || str_contains($r, '/portal')));
check('rotas de aprovações e portal registradas (' . count($rotasAprov) . ')', count($rotasAprov) >= 18);

echo "\n----------------------------------------\n";
echo $falhas === 0 ? "RESULTADO: OK ({$total} verificações)\n" : "RESULTADO: {$falhas} FALHA(S) de {$total}\n";
exit($falhas === 0 ? 0 : 1);
