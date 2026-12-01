<?php
/**
 * Portal: conteúdo aberto para decisão.
 *
 * Esta tela tem um trabalho só: fazer o cliente da agência decidir. Quem abre
 * isto muitas vezes é a dona de um pequeno negócio, no celular, sem conhecer o
 * vocabulário do produto. A composição segue a referência que o cliente pediu:
 * saudação, faixa de etapas, e um cartão com a peça à esquerda, os dados no
 * meio, a decisão logo depois e o resumo ao lado — no desktop, tudo visível
 * sem rolar.
 *
 * Regra dura desta tela: só aparece o que o banco sabe. Não existe nome de
 * campanha, contagem de peças da campanha nem status de publicação — então o
 * resumo mostra marca, tipo, data prevista, fila e canal, e a etapa de
 * publicação fica "—" em vez de um número inventado.
 *
 * @var array<string,mixed> $conta
 * @var array<string,mixed> $aprovacao
 * @var array<string,mixed> $snapshot
 * @var string|null $midia
 * @var array<int,array<string,mixed>> $comentarios
 * @var array<int,array<string,mixed>> $eventos
 * @var array{indice:int,total:int} $posicao
 * @var int $total_cliente
 * @var int $pendentes_cliente
 * @var string|null $data_prevista
 * @var string|null $aviso
 * @var string|null $erro
 */
$statusRotulos = [
    'pending' => 'Aguardando você',
    'approved' => 'Aprovado',
    'changes_requested' => 'Ajustes pedidos',
    'rejected' => 'Rejeitado',
];
$status = (string) $aprovacao['status'];
$pendente = $status === 'pending';
$acao = static fn (string $resto): string => '/portal/approvals/' . (int) $aprovacao['id'] . $resto;
$ehArte = ($snapshot['type'] ?? '') === 'creative';
// Só fala em fila quando a peça está de fato na lista do cliente e há mais de
// uma: "Post 0 de 2" seria um número inventado pelo layout.
$temFila = $posicao['indice'] > 0 && $posicao['total'] > 1;

$primeiroNome = trim(explode(' ', trim((string) $conta['name']))[0]);
$marca = trim((string) ($conta['trade_name'] ?? '')) ?: (string) $conta['company_name'];

// Datas em português, do jeito que o cliente fala: "04/12/2026 · sexta-feira".
$diasSemana = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$dataLonga = static function (string $iso) use ($diasSemana): string {
    $carimbo = strtotime($iso);
    if ($carimbo === false) {
        return $iso;
    }

    return date('d/m/Y', $carimbo) . ' · ' . $diasSemana[(int) date('w', $carimbo)];
};
$horaCurta = static function (string $iso): string {
    $carimbo = strtotime($iso);

    return $carimbo === false ? '' : date('d/m', $carimbo) . ' · ' . date('H:i', $carimbo);
};

$rotuloFormato = $ehArte
    ? trim((string) ($snapshot['format'] ?? '')) ?: 'Arte'
    : (trim((string) ($snapshot['content_type'] ?? '')) ?: 'Pauta');
$legenda = $ehArte
    ? trim((string) ($snapshot['content']['caption'] ?? ''))
    : trim((string) ($snapshot['caption'] ?? ''));
$hashtags = $ehArte
    ? trim((string) ($snapshot['content']['hashtags'] ?? ''))
    : trim((string) ($snapshot['hashtags'] ?? ''));
$rede = trim((string) ($snapshot['network'] ?? ''));

// O que a peça leva escrito. Na arte é o texto desenhado; na pauta é o
// planejamento. Sem isto, uma pauta (que não tem imagem) ficaria sem conteúdo.
$blocosTexto = [];
if ($ehArte) {
    foreach (['title' => 'Título', 'subtitle' => 'Subtítulo', 'cta' => 'Botão'] as $chaveCampo => $rotuloCampo) {
        $valorCampo = trim((string) ($snapshot['content'][$chaveCampo] ?? ''));
        if ($valorCampo !== '') {
            $blocosTexto[$rotuloCampo] = $valorCampo;
        }
    }
} else {
    foreach ([
        'strategic_objective' => 'Objetivo',
        'main_text' => 'Texto principal',
        'cta' => 'Chamada para ação',
        'visual_brief' => 'Orientação visual',
    ] as $chaveCampo => $rotuloCampo) {
        $valorCampo = trim((string) ($snapshot[$chaveCampo] ?? ''));
        if ($valorCampo !== '') {
            $blocosTexto[$rotuloCampo] = $valorCampo;
        }
    }
}

// Andamento: só o que aconteceu de fato. O evento "pending" que a agência grava
// ao enviar é o mesmo fato do submitted_at — mostrado duas vezes, viraria uma
// trilha com dois pontos idênticos.
$andamento = [
    ['rotulo' => 'Peça enviada', 'quando' => $horaCurta((string) $aprovacao['submitted_at']), 'estado' => 'done'],
];
foreach ($eventos as $evento) {
    $estadoEvento = (string) $evento['new_status'];
    if ($estadoEvento === 'pending') {
        continue;
    }
    $andamento[] = [
        'rotulo' => $statusRotulos[$estadoEvento] ?? $estadoEvento,
        'quando' => $horaCurta((string) $evento['created_at']),
        'estado' => $estadoEvento === 'approved' ? 'done' : 'att',
    ];
}
$andamento = array_slice($andamento, -2);
$andamento[] = [
    'rotulo' => $pendente ? 'Aguardando você' : 'Resposta registrada',
    'quando' => $pendente ? 'agora' : $horaCurta((string) ($aprovacao['resolved_at'] ?? $aprovacao['submitted_at'])),
    'estado' => $pendente ? 'next' : 'done',
];
// As duas etapas finais não têm dado por trás (o portal registra a decisão,
// não publica): ficam nomeadas e vazias, nunca com data inventada.
$andamento[] = ['rotulo' => 'Publicado', 'quando' => '—', 'estado' => 'future'];
$andamento[] = ['rotulo' => 'Próxima peça', 'quando' => '—', 'estado' => 'future'];

ob_start();
?>
<a class="back-link" href="<?= e($config->url('/portal/approvals')) ?>">← <span>Voltar aos meus conteúdos</span></a>

<div class="review-shell">
  <header class="review-head">
    <h1 class="review-hello">Olá, <?= e($primeiroNome) ?>!</h1>
    <p class="review-hello-sub">
      Confira os conteúdos programados e valide cada criativo antes de ele entrar no ar.
      <?php if ($temFila): ?>
        Este é o <b>conteúdo <?= (int) $posicao['indice'] ?> de <?= (int) $posicao['total'] ?></b> da sua lista.
      <?php endif; ?>
    </p>
    <ol class="review-steps" aria-label="Etapas da aprovação">
      <li class="review-steps-item <?= $pendente ? 'is-now' : 'is-done' ?>" <?= $pendente ? 'aria-current="step"' : '' ?>>
        <span class="review-step">1</span><b>Aprovação de criativos</b>
      </li>
      <li class="review-steps-rule" aria-hidden="true"></li>
      <li class="review-steps-item">
        <a href="#historico"><span class="review-step">2</span><b>Histórico</b></a>
      </li>
      <li class="review-steps-rule" aria-hidden="true"></li>
      <li class="review-steps-item">
        <span class="review-step">3</span><b>Publicações</b>
      </li>
    </ol>
  </header>

  <?php if (!empty($aviso)): ?>
    <div class="alert success-alert review-alert" role="status"><?= e($aviso) ?></div>
  <?php endif; ?>
  <?php if (!empty($erro)): ?>
    <div class="alert error-alert review-alert" role="alert"><?= e($erro) ?></div>
  <?php endif; ?>

  <div class="review-card">
    <!-- 1. A peça ------------------------------------------------------ -->
    <section class="review-piece" aria-label="Prévia do conteúdo">
      <div class="review-piece-top">
        <span class="review-count">
          <?php if ($temFila): ?>
            Post <?= (int) $posicao['indice'] ?> de <?= (int) $posicao['total'] ?>
          <?php else: ?>
            Post único
          <?php endif; ?>
        </span>
        <?php if ($rede !== ''): ?>
          <span class="review-channel"><i aria-hidden="true">◎</i> <?= e($rede) ?></span>
        <?php endif; ?>
      </div>

      <?php /* O <h1> é o nome da peça: é o que o leitor de tela anuncia ao
               entrar na página. Antes ele abria a tela antiga. */ ?>
      <h2 class="review-title"><?= e((string) $aprovacao['title']) ?></h2>

      <div class="review-stage">
        <?php if ($midia !== null): ?>
          <img src="<?= e($midia) ?>" alt="Prévia de <?= e((string) $aprovacao['title']) ?>" class="review-image">
        <?php else: ?>
          <div class="review-no-media">
            <span class="review-no-media-tag">PAUTA</span>
            <b><?= e((string) $aprovacao['title']) ?></b>
            <small>Este conteúdo é um planejamento de texto, sem arte anexada.</small>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- 2. Os dados ---------------------------------------------------- -->
    <section class="review-facts" aria-label="Dados da publicação">
      <p class="review-status-pill is-<?= e($status) ?>">
        <span aria-hidden="true">◷</span> <?= e($statusRotulos[$status] ?? $status) ?>
      </p>

      <dl class="review-meta">
        <div>
          <dt><span aria-hidden="true">▤</span> Formato</dt>
          <dd><?= e($rotuloFormato) ?><?= ($ehArte && (int) ($snapshot['width'] ?? 0) > 0) ? ' · ' . (int) $snapshot['width'] . ' × ' . (int) $snapshot['height'] : '' ?></dd>
        </div>
        <div>
          <dt><span aria-hidden="true">◷</span> Data prevista</dt>
          <dd><?= $data_prevista !== null ? e($dataLonga($data_prevista)) : 'Sem data marcada' ?></dd>
        </div>
        <div>
          <dt><span aria-hidden="true">✎</span> Enviado em</dt>
          <dd><?= e($dataLonga((string) $aprovacao['submitted_at'])) ?></dd>
        </div>
        <div>
          <dt><span aria-hidden="true">◫</span> Ciclo</dt>
          <dd><?= (int) $aprovacao['cycle_number'] ?></dd>
        </div>
      </dl>

      <?php if ($legenda !== ''): ?>
        <div class="review-caption">
          <div class="review-caption-head">
            <h3>Legenda da publicação</h3>
            <button class="review-copy-button" type="button" data-copy-caption
                    data-copy-target="legendaConteudo">⧉ Copiar legenda</button>
          </div>
          <div class="review-caption-body" id="legendaConteudo"><?= nl2br(e($legenda)) ?><?= $hashtags !== '' ? "\n\n" . e($hashtags) : '' ?></div>
        </div>
      <?php endif; ?>
    </section>

    <!-- 3. A decisão (no documento vem logo depois dos dados) ---------- -->
    <aside class="review-decision" aria-label="Sua decisão">
      <?php if ($pendente): ?>
        <h2>O que achou deste criativo?</h2>
        <p class="review-decision-hint">Escolha uma opção para registrar sua decisão.</p>

        <form method="post" action="<?= e($config->url($acao('/respond'))) ?>" enctype="multipart/form-data" class="review-form" id="decisaoForm">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

          <fieldset class="review-choices">
            <legend class="sr-only">Sua decisão sobre este criativo</legend>

            <input type="radio" name="status" value="approved" id="decAprovar" class="review-choice-input" required>
            <label class="review-choice is-approve" for="decAprovar">
              <span aria-hidden="true">♥</span>
              <b>Aprovar</b>
              <small>Pode publicar</small>
            </label>

            <input type="radio" name="status" value="changes_requested" id="decAlterar" class="review-choice-input">
            <label class="review-choice is-changes" for="decAlterar">
              <span aria-hidden="true">✕</span>
              <b>Solicitar ajustes</b>
              <small>Precisa melhorar</small>
            </label>
          </fieldset>

          <div class="review-adjust">
            <label class="field" for="corpoAjustes">Observações para a agência
              <textarea id="corpoAjustes" name="body" rows="4" maxlength="3000"
                        placeholder="Ex.: trocar a imagem, ajustar o texto do botão..."></textarea>
            </label>
            <p class="review-counter" data-counter-for="corpoAjustes" aria-live="polite">0/3000</p>
            <p class="review-note" id="notaAjuste">
              Ao solicitar ajustes, escreva o que precisa mudar — é por aqui que a agência entende.
            </p>
            <label class="field">Anexar referência (opcional)
              <input type="file" name="file" accept="image/png,image/jpeg,image/webp">
            </label>
          </div>

          <button class="button primary review-submit" type="submit">
            <span aria-hidden="true">➤</span> Enviar minha decisão
          </button>
        </form>

        <form method="post" action="<?= e($config->url($acao('/comment'))) ?>" enctype="multipart/form-data" class="review-comment-form">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <label class="field" for="comentarioLivre">Só um comentário, sem decidir agora
            <textarea id="comentarioLivre" name="body" rows="3" maxlength="3000"
                      placeholder="Alguma dúvida? Escreva para a agência."></textarea>
          </label>
          <button class="button outline review-submit" type="submit">Enviar comentário</button>
        </form>

        <button class="review-reject" type="button" id="abrirRejeitar" aria-controls="rejeitar" aria-expanded="false">
          Não faz sentido — rejeitar este conteúdo
        </button>
        <form method="post" action="<?= e($config->url($acao('/respond'))) ?>" class="review-reject-form" id="rejeitar" hidden>
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <input type="hidden" name="status" value="rejected">
          <label class="field" for="motivoRejeicao">Por que rejeitar?
            <textarea id="motivoRejeicao" name="body" rows="3" maxlength="3000"
                      placeholder="Ex.: o produto não está mais disponível nesta data."></textarea>
          </label>
          <button class="button danger-outline review-submit" type="submit">Confirmar rejeição</button>
          <p class="review-note">A agência precisa enviar um novo ciclo. Isto fica registrado no histórico.</p>
        </form>
      <?php else: ?>
        <h2>Resposta registrada</h2>
        <p class="review-decision-hint">Este conteúdo já foi respondido e a agência foi avisada.</p>
        <p class="approval-decision decision-<?= e($status) ?>"><?= e($statusRotulos[$status] ?? $status) ?></p>
        <?php if (!empty($aprovacao['resolved_at'])): ?>
          <p class="review-note">Em <?= e($dataLonga((string) $aprovacao['resolved_at'])) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= e($config->url($acao('/comment'))) ?>" enctype="multipart/form-data" class="review-comment-form">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <label class="field" for="comentarioLivre">Precisa falar mais alguma coisa?
            <textarea id="comentarioLivre" name="body" rows="3" maxlength="3000"
                      placeholder="Escreva para a equipe — a agência recebe o aviso."></textarea>
          </label>
          <label class="field">Anexar imagem (opcional)
            <input type="file" name="file" accept="image/png,image/jpeg,image/webp">
          </label>
          <button class="button outline review-submit" type="submit">Enviar comentário</button>
        </form>
      <?php endif; ?>
    </aside>

    <!-- 4. Resumo (o que o produto sabe) -------------------------------- -->
    <aside class="review-summary" aria-label="Resumo">
      <h2>Resumo</h2>
      <dl class="review-summary-list">
        <div>
          <dt>Marca</dt>
          <dd><?= e($marca) ?></dd>
        </div>
        <div>
          <dt>Conteúdo</dt>
          <dd><?= e($ehArte ? 'Arte do estúdio' : 'Pauta do planejamento') ?></dd>
        </div>
        <div>
          <dt>Data prevista</dt>
          <dd><?= $data_prevista !== null ? e(date('d/m/Y', (int) strtotime($data_prevista))) : 'sem data marcada' ?></dd>
        </div>
        <div>
          <dt>Aguardando você</dt>
          <dd><?= (int) $pendentes_cliente ?> de <?= (int) $total_cliente ?> <?= (int) $total_cliente === 1 ? 'conteúdo' : 'conteúdos' ?></dd>
        </div>
      </dl>
      <?php if ($rede !== ''): ?>
        <h3>Canais</h3>
        <p class="review-channels"><?= e($rede) ?></p>
      <?php endif; ?>
    </aside>
  </div>

  <!-- 5. O que a peça leva escrito -------------------------------------- -->
  <?php if ($blocosTexto !== []): ?>
    <section class="panel review-copy">
      <h2><?= $ehArte ? 'O que vai na arte' : 'O que vai ser publicado' ?></h2>
      <dl class="review-copy-list">
        <?php foreach ($blocosTexto as $rotuloBloco => $valorBloco): ?>
          <div>
            <dt><?= e($rotuloBloco) ?></dt>
            <dd><?= nl2br(e($valorBloco)) ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
    </section>
  <?php endif; ?>

  <!-- 6. Andamento e tranquilidade -------------------------------------- -->
  <div class="review-footer-grid">
    <section class="panel review-progress">
      <h2><span aria-hidden="true">◷</span> Acompanhe o andamento</h2>
      <ol class="review-track">
        <?php foreach ($andamento as $passo): ?>
          <li class="review-track-step is-<?= e($passo['estado']) ?>">
            <span class="review-track-dot" aria-hidden="true"></span>
            <b><?= e($passo['rotulo']) ?></b>
            <small><?= e($passo['quando']) ?></small>
          </li>
        <?php endforeach; ?>
      </ol>
      <p class="review-note">
        Publicação combinada com a agência — este portal registra a sua decisão, não publica sozinho.
      </p>
    </section>

    <section class="review-reassure">
      <h2><span aria-hidden="true">✓</span> Fique tranquilo!</h2>
      <p>Assim que você enviar sua decisão, a agência é avisada na hora e continua daqui.</p>
    </section>
  </div>

  <!-- 7. Histórico e comentários ---------------------------------------- -->
  <section class="panel approval-history" id="historico">
    <div class="panel-heading">
      <div>
        <h3>Histórico</h3>
        <p>Tudo o que aconteceu nesta revisão, em ordem, com autor e hora.</p>
      </div>
    </div>

    <ul class="timeline">
      <?php foreach ($eventos as $evento): ?>
        <?php
          $autor = $evento['actor_type'] === 'client'
              ? ((string) ($evento['client_name'] ?? 'Cliente') . ' · cliente')
              : ((string) ($evento['agency_name'] ?? 'Equipe') . ' · agência');
        ?>
        <li class="timeline-item is-<?= e((string) $evento['new_status']) ?>">
          <span class="timeline-dot"></span>
          <div>
            <b><?= e($autor) ?></b>
            <span><?= e($evento['new_status'] === 'pending'
                ? 'Enviado para aprovação'
                : ($statusRotulos[(string) $evento['new_status']] ?? (string) $evento['new_status'])) ?></span>
            <?php if (trim((string) $evento['note']) !== ''): ?>
              <p><?= nl2br(e((string) $evento['note'])) ?></p>
            <?php endif; ?>
            <small><?= e(date('d/m/Y H:i', (int) strtotime((string) $evento['created_at']))) ?></small>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>

    <?php if ($comentarios !== []): ?>
      <ul class="comment-list">
        <?php foreach ($comentarios as $comentario): ?>
          <li class="comment-item from-<?= e((string) $comentario['author_type']) ?>">
            <div class="comment-head">
              <b><?= e((string) ($comentario['agency_name'] ?? $comentario['client_name'] ?? 'Alguém')) ?></b>
              <span class="comment-role"><?= $comentario['author_type'] === 'client' ? 'cliente' : 'agência' ?></span>
              <small><?= e(date('d/m/Y H:i', (int) strtotime((string) $comentario['created_at']))) ?></small>
            </div>
            <?php if (trim((string) $comentario['body']) !== ''): ?>
              <p><?= nl2br(e((string) $comentario['body'])) ?></p>
            <?php endif; ?>
            <?php if (!empty($comentario['attachment_path'])): ?>
              <a class="comment-attachment" href="<?= e($config->url($acao('/media/' . $comentario['attachment_path']))) ?>" target="_blank" rel="noopener">
                <img src="<?= e($config->url($acao('/media/' . $comentario['attachment_path']))) ?>" alt="<?= e((string) ($comentario['attachment_name'] ?? 'Anexo')) ?>">
                <span><?= e((string) ($comentario['attachment_name'] ?? 'Anexo')) ?></span>
              </a>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
<?php
$content = ob_get_clean();
$title = (string) $aprovacao['title'];
// A tela de decisão usa quatro colunas no desktop: precisa de mais largura que
// as outras páginas do portal, que são listas.
$wide = true;
require __DIR__ . '/../layouts/portal.php';
