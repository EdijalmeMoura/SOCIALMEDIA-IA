<?php
/**
 * Portal: conteúdo aberto para decisão.
 *
 * A tela existe para uma decisão só, e a decisão é grande de propósito: quem
 * abre isto é o cliente da agência, muitas vezes no celular, sem conhecer o
 * vocabulário do produto. Por isso:
 *  - a arte fica à esquerda, no maior tamanho que couber;
 *  - as informações factuais (quando publica, formato, legenda) ficam no meio;
 *  - a decisão fica à direita, com dois botões grandes — e "Pedir ajustes"
 *    pergunta o motivo antes de enviar, porque é o único caso em que a
 *    resposta precisa de texto;
 *  - o resumo ao lado diz em que pé está o pedido, sem inventar número:
 *    campanha e contagem de peças não existem no banco, então o cartão mostra
 *    o que existe (marca, envio, prazo, canais).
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
// Só fala em fila quando a peça está de fato na lista do cliente e há mais
// de uma: "Conteúdo 0 de 2" seria um número inventado pelo layout.
$temFila = $posicao['indice'] > 0 && $posicao['total'] > 1;

// Datas em português, do jeito que o cliente fala: "04/12/2026 · sexta-feira".
$diasSemana = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$dataLonga = static function (string $iso) use ($diasSemana): string {
    $carimbo = strtotime($iso);
    if ($carimbo === false) {
        return $iso;
    }

    return date('d/m/Y', $carimbo) . ' · ' . $diasSemana[(int) date('w', $carimbo)];
};

$canais = [];
if ($ehArte) {
    $rotuloFormato = (string) ($snapshot['format'] ?? '');
    // O rótulo do formato ("Post quadrado") já nomeia a peça; o canal só
    // aparece quando a pauta diz em qual rede ela vai.
    $canais = [];
} else {
    $rede = trim((string) ($snapshot['network'] ?? ''));
    if ($rede !== '') {
        $canais[] = $rede;
    }
}

$legenda = $ehArte
    ? trim((string) ($snapshot['content']['caption'] ?? ''))
    : trim((string) ($snapshot['caption'] ?? ''));
$hashtags = $ehArte
    ? trim((string) ($snapshot['content']['hashtags'] ?? ''))
    : trim((string) ($snapshot['hashtags'] ?? ''));

// Linha do tempo: só o que aconteceu de fato. O evento "pending" que a
// agência grava ao enviar é o mesmo fato do submitted_at — mostrado duas
// vezes, viraria uma trilha com dois pontos idênticos.
$linhaTempo = [['rotulo' => 'Peça enviada', 'quando' => (string) $aprovacao['submitted_at'], 'estado' => 'done']];
foreach ($eventos as $evento) {
    $estadoEvento = (string) $evento['new_status'];
    if ($estadoEvento === 'pending') {
        continue;
    }
    $linhaTempo[] = [
        'rotulo' => $statusRotulos[$estadoEvento] ?? $estadoEvento,
        'quando' => (string) $evento['created_at'],
        'estado' => $estadoEvento === 'approved' ? 'done' : 'att',
    ];
}
if (!$pendente && !empty($aprovacao['resolved_at'])) {
    $linhaTempo[] = ['rotulo' => 'Resposta do cliente', 'quando' => (string) $aprovacao['resolved_at'], 'estado' => 'done'];
}
$linhaTempo = array_slice($linhaTempo, -4);

ob_start();
?>
<a class="back-link" href="<?= e($config->url('/portal/approvals')) ?>">← <span>Voltar aos meus conteúdos</span></a>

<div class="review-shell">
  <header class="review-top">
    <div class="review-top-line">
      <span class="review-step <?= $pendente ? 'is-now' : 'is-done' ?>">1</span>
      <b><?= $pendente ? 'Aprovação de criativos' : 'Revisão respondida' ?></b>
      <span class="review-rule"></span>
      <span class="review-step is-done">2</span>
      <b>Histórico</b>
      <span class="review-rule"></span>
      <span class="review-step">3</span>
      <b>Publicações</b>
    </div>
    <p class="review-top-hint">
      Confira o conteúdo e valide cada criativo antes de ele entrar no ar.
      <?php if ($temFila): ?>
        Este é o <b>conteúdo <?= (int) $posicao['indice'] ?> de <?= (int) $posicao['total'] ?></b> da sua lista.
      <?php endif; ?>
    </p>
  </header>

  <?php if (!empty($aviso)): ?>
    <div class="alert success-alert review-alert" role="status"><?= e($aviso) ?></div>
  <?php endif; ?>
  <?php if (!empty($erro)): ?>
    <div class="alert error-alert review-alert"><?= e($erro) ?></div>
  <?php endif; ?>

  <div class="review-card">
    <!-- 1. A peça ------------------------------------------------------ -->
    <section class="review-piece">
      <div class="review-piece-top">
        <span class="review-count">
          <?php if ($temFila): ?>
            Conteúdo <?= (int) $posicao['indice'] ?> de <?= (int) $posicao['total'] ?>
          <?php else: ?>
            Conteúdo único
          <?php endif; ?>
        </span>
        <?php if ($canais !== []): ?>
          <span class="review-channel"><i aria-hidden="true">◎</i> <?= e($canais[0]) ?></span>
        <?php endif; ?>
        <span class="approval-status status-<?= e($status) ?> review-status"><?= e($statusRotulos[$status] ?? $status) ?></span>
      </div>

      <div class="review-stage">
        <?php if ($midia !== null): ?>
          <img src="<?= e($midia) ?>" alt="Prévia de <?= e((string) $aprovacao['title']) ?>" class="review-image">
        <?php else: ?>
          <?php /* Sem imagem: a pauta é texto. O cartão mostra o título como
                   se fosse a peça, para a leitura não começar num vazio. */ ?>
          <div class="review-no-media">
            <span class="review-no-media-tag">PAUTA</span>
            <b><?= e((string) $aprovacao['title']) ?></b>
            <small>Este conteúdo é um planejamento de texto, sem arte anexada.</small>
          </div>
        <?php endif; ?>
      </div>

      <div class="review-facts">
        <div>
          <span class="review-fact-icon" aria-hidden="true">▤</span>
          <div>
            <small>Formato</small>
            <b><?= e($ehArte ? (string) ($snapshot['format'] ?? 'Arte') : (string) ($snapshot['content_type'] ?? 'Pauta')) ?></b>
          </div>
        </div>
        <div>
          <span class="review-fact-icon" aria-hidden="true">◷</span>
          <div>
            <small>Data prevista</small>
            <?php if ($data_prevista !== null): ?>
              <b><?= e($dataLonga($data_prevista)) ?></b>
            <?php else: ?>
              <b>Sem data marcada</b>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($ehArte && ((int) ($snapshot['width'] ?? 0) > 0)): ?>
          <div>
            <span class="review-fact-icon" aria-hidden="true">▭</span>
            <div>
              <small>Tamanho</small>
              <b><?= (int) $snapshot['width'] ?> × <?= (int) $snapshot['height'] ?> px</b>
            </div>
          </div>
        <?php endif; ?>
        <div>
          <span class="review-fact-icon" aria-hidden="true">✎</span>
          <div>
            <small>Enviado em</small>
            <b><?= e($dataLonga((string) $aprovacao['submitted_at'])) ?></b>
          </div>
        </div>
      </div>
    </section>

    <!-- 2. A decisão (no documento vem logo depois da peça) ----------- -->
    <aside class="review-decision">
      <?php if ($pendente): ?>
        <h2>O que achou deste criativo?</h2>
        <p class="review-decision-hint">
          Escolha uma opção. Se quiser ajustes, você poderá explicar o que precisa mudar.
        </p>

        <form method="post" action="<?= e($config->url($acao('/respond'))) ?>" enctype="multipart/form-data" class="review-form" id="decisaoForm">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

          <div class="review-choices">
            <button class="review-choice is-approve" type="submit" name="status" value="approved">
              <span aria-hidden="true">♥</span>
              <b>Aprovar</b>
              <small>Pode publicar</small>
            </button>
            <button class="review-choice is-changes" type="button" id="pedirAjustes"
                    aria-controls="ajustes" aria-expanded="false">
              <span aria-hidden="true">✕</span>
              <b>Pedir alterações</b>
              <small>Ajustar antes de publicar</small>
            </button>
          </div>

          <div class="review-adjust" id="ajustes" hidden>
            <label class="field" for="corpoAjustes">O que precisa mudar?
              <textarea id="corpoAjustes" name="body" rows="4" maxlength="3000"
                        placeholder="Ex.: trocar a imagem, ajustar o texto do botão..."></textarea>
            </label>
            <label class="field">Anexar referência (opcional)
              <input type="file" name="file" accept="image/png,image/jpeg,image/webp">
            </label>
            <button class="button primary review-submit" type="submit" name="status" value="changes_requested">
              Enviar pedido de ajuste
            </button>
            <p class="review-note">A agência recebe este pedido e volta com uma nova versão.</p>
          </div>
        </form>

        <form method="post" action="<?= e($config->url($acao('/comment'))) ?>" enctype="multipart/form-data" class="review-comment-form">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <label class="field" for="comentarioLivre">Só um comentário
            <textarea id="comentarioLivre" name="body" rows="3" maxlength="3000"
                      placeholder="Alguma dúvida? Escreva para a agência — sem decidir agora."></textarea>
          </label>
          <label class="field">Anexar imagem (opcional)
            <input type="file" name="file" accept="image/png,image/jpeg,image/webp">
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
    <!-- 3. O conteúdo escrito (à direita no desktop, abaixo no celular) - -->
    <section class="review-copy">
      <?php if ($ehArte): ?>
        <h2>O que vai na arte</h2>
        <p class="review-copy-title"><?= e((string) ($snapshot['content']['title'] ?? '')) ?></p>
        <?php if (trim((string) ($snapshot['content']['subtitle'] ?? '')) !== ''): ?>
          <p><?= e((string) $snapshot['content']['subtitle']) ?></p>
        <?php endif; ?>
        <?php if (trim((string) ($snapshot['content']['cta'] ?? '')) !== ''): ?>
          <p class="review-copy-muted"><?= e((string) $snapshot['content']['cta']) ?></p>
        <?php endif; ?>
      <?php else: ?>
        <h2>O que vai ser publicado</h2>
        <h3>Objetivo</h3>
        <p><?= nl2br(e((string) ($snapshot['strategic_objective'] ?? ''))) ?></p>
        <h3>Texto principal</h3>
        <p><?= nl2br(e((string) ($snapshot['main_text'] ?? ''))) ?></p>
        <?php if (trim((string) ($snapshot['cta'] ?? '')) !== ''): ?>
          <h3>Chamada para ação</h3>
          <p><?= e((string) $snapshot['cta']) ?></p>
        <?php endif; ?>
        <?php if (trim((string) ($snapshot['visual_brief'] ?? '')) !== ''): ?>
          <h3>Orientação visual</h3>
          <p><?= nl2br(e((string) $snapshot['visual_brief'])) ?></p>
        <?php endif; ?>
      <?php endif; ?>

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

      <div class="review-facts review-facts-inline">
        <div>
          <small>Marca</small>
          <b><?= e(trim((string) ($conta['trade_name'] ?? '')) ?: (string) ($conta['company_name'] ?? '')) ?></b>
        </div>
        <div>
          <small>Ciclo</small>
          <b><?= (int) $aprovacao['cycle_number'] ?></b>
        </div>
      </div>
    </section>

  </div>

  <!-- 4. Resumo e andamento --------------------------------------------- -->
  <div class="review-footer-grid">
    <section class="panel review-progress">
      <h2>Acompanhe o andamento</h2>
      <ol class="review-track">
        <?php foreach ($linhaTempo as $passo): ?>
          <li class="review-track-step is-<?= e($passo['estado']) ?>">
            <span class="review-track-dot" aria-hidden="true"></span>
            <b><?= e($passo['rotulo']) ?></b>
            <small><?= e(date('d/m', (int) strtotime($passo['quando'])) . ' · ' . date('H:i', (int) strtotime($passo['quando']))) ?></small>
          </li>
        <?php endforeach; ?>
        <?php if ($pendente): ?>
          <li class="review-track-step is-next">
            <span class="review-track-dot" aria-hidden="true"></span>
            <b>Sua resposta</b>
            <small>agora</small>
          </li>
        <?php endif; ?>
      </ol>
      <p class="review-note">
        Publicação combinada com a agência — este portal registra a sua decisão, não publica sozinho.
      </p>
    </section>

    <section class="review-summary">
      <h2>Resumo</h2>
      <dl class="review-summary-list">
        <div>
          <dt>Marca</dt>
          <dd><?= e(trim((string) ($conta['trade_name'] ?? '')) ?: (string) ($conta['company_name'] ?? '')) ?></dd>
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
          <dd><?= (int) $pendentes_cliente ?> de <?= (int) $total_cliente ?> conteúdo(s)</dd>
        </div>
      </dl>
      <?php if ($canais !== []): ?>
        <h3>Canais</h3>
        <p class="review-channels"><?= e(implode(' · ', $canais)) ?></p>
      <?php endif; ?>
      <p class="review-reassure">
        <span aria-hidden="true">✓</span>
        Assim que você responder, a agência é avisada na hora.
      </p>
    </section>
  </div>

  <!-- 5. Histórico e comentários ---------------------------------------- -->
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
            <span><?= e($statusRotulos[(string) $evento['new_status']] ?? (string) $evento['new_status']) ?></span>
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
require __DIR__ . '/../layouts/portal.php';
