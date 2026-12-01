<?php
/**
 * Portal do cliente: fila de revisões.
 *
 * Esta é a porta de entrada de quem revisa. A versão anterior mostrava quatro
 * caixas de número (aguardando, alterações, aprovados, total) e uma grade de
 * cartões pequenos com a capa cortada em 4:3 — a arte do cliente aparecia
 * mutilada e "quantos aprovados" não muda decisão nenhuma.
 *
 * Agora a lista fala a mesma língua da tela de decisão: saudação, um aviso
 * grande quando há algo esperando, e cartões com a peça inteira, o canal, a
 * data prevista e um botão que diz o que vai acontecer. Os números ficam no
 * fim, em texto, para quem quiser conferir — não em quatro caixas no topo.
 *
 * @var array<string,mixed> $conta
 * @var array<int,array<string,mixed>> $aprovacoes
 * @var array<int,array{linha:array<string,mixed>,snapshot:array<string,mixed>,data_prevista:string|null,pendente:bool}> $cartoes
 * @var int $pendentes
 * @var array<string,int> $contagem
 * @var array<int,array<string,mixed>> $avisos
 * @var string|null $aviso
 */
$statusRotulos = [
    'pending' => 'Aguardando você',
    'approved' => 'Aprovado',
    'changes_requested' => 'Alterações pedidas',
    'rejected' => 'Rejeitado',
];
$nomeMarca = trim((string) ($conta['trade_name'] ?? '')) ?: (string) $conta['company_name'];
$primeiroNome = trim(explode(' ', trim((string) $conta['name']))[0]);

// Texto de cliente não leva "(s)": ou é singular, ou é plural.
$plural = static fn (int $quantos, string $singular, string $muitos): string => $quantos === 1
    ? $quantos . ' ' . $singular
    : $quantos . ' ' . $muitos;

$diasSemana = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$dataCurta = static function (string $iso) use ($diasSemana): string {
    $carimbo = strtotime($iso);
    if ($carimbo === false) {
        return $iso;
    }

    return date('d/m', $carimbo) . ' · ' . $diasSemana[(int) date('w', $carimbo)];
};

// As pendências primeiro (o repositório já ordena assim), e o resto como
// histórico. O aviso grande só aparece quando há o que decidir.
$paraDecidir = array_values(array_filter($cartoes, static fn (array $c): bool => $c['pendente']));
$respondidas = array_values(array_filter($cartoes, static fn (array $c): bool => !$c['pendente']));

ob_start();
?>
<div class="portal-list">
  <header class="portal-list-head">
    <h1 class="review-hello">Olá, <?= e($primeiroNome) ?>!</h1>
    <p class="review-hello-sub">
      Conteúdos de <b><?= e($nomeMarca) ?></b>. Nada é publicado sem o seu aval — veja a peça,
      aprove ou diga exatamente o que precisa mudar.
    </p>
  </header>

  <?php if (!empty($aviso)): ?>
    <div class="alert success-alert review-alert" role="status"><?= e($aviso) ?></div>
  <?php endif; ?>

  <?php if ($paraDecidir !== []): ?>
    <section class="portal-todo" aria-labelledby="tituloEsperando">
      <div class="portal-todo-head">
        <h2 id="tituloEsperando">
          <span class="portal-todo-count"><?= count($paraDecidir) ?></span>
          <?= count($paraDecidir) === 1 ? 'conteúdo esperando você' : 'conteúdos esperando você' ?>
        </h2>
        <p>Cada um leva um minuto: a peça está inteira no cartão, e decidir são dois botões.</p>
      </div>

      <ul class="portal-cards">
        <?php foreach ($paraDecidir as $indice => $cartao): ?>
          <?php
            $item = $cartao['linha'];
            $fotografia = $cartao['snapshot'];
            $capa = (string) ($fotografia['export_path'] ?? $fotografia['image_path'] ?? '');
            $ehArte = ($fotografia['type'] ?? '') === 'creative';
            $rede = trim((string) ($fotografia['network'] ?? ''));
            $rotuloTipo = $ehArte
                ? (trim((string) ($fotografia['format'] ?? '')) ?: 'Arte')
                : (trim((string) ($fotografia['content_type'] ?? '')) ?: 'Pauta');
          ?>
          <li>
            <a class="portal-card" href="<?= e($config->url('/portal/approvals/' . (int) $item['id'])) ?>">
              <span class="portal-card-thumb">
                <?php if ($capa !== ''): ?>
                  <img src="<?= e($config->url('/portal/approvals/' . (int) $item['id'] . '/media/' . $capa)) ?>"
                       alt="Prévia de <?= e((string) $item['title']) ?>" loading="lazy">
                <?php else: ?>
                  <span class="portal-card-pauta">
                    <span class="review-no-media-tag">PAUTA</span>
                    <b><?= e((string) $item['title']) ?></b>
                  </span>
                <?php endif; ?>
              </span>

              <span class="portal-card-body">
                <span class="portal-card-top">
                  <span class="review-count">Conteúdo <?= $indice + 1 ?> de <?= count($paraDecidir) ?></span>
                  <?php if ($rede !== ''): ?>
                    <span class="review-channel"><i aria-hidden="true">◎</i> <?= e($rede) ?></span>
                  <?php endif; ?>
                </span>

                <b class="portal-card-title"><?= e((string) $item['title']) ?></b>

                <span class="portal-card-meta">
                  <span><?= e($rotuloTipo) ?></span>
                  <span>
                    <?php if ($cartao['data_prevista'] !== null): ?>
                      vai ao ar em <b><?= e($dataCurta($cartao['data_prevista'])) ?></b>
                    <?php else: ?>
                      sem data marcada
                    <?php endif; ?>
                  </span>
                  <?php if ((int) $item['comment_count'] > 0): ?>
                    <span><?= e($plural((int) $item['comment_count'], 'comentário', 'comentários')) ?></span>
                  <?php endif; ?>
                </span>

                <span class="portal-card-cta">
                  <?= $ehArte ? 'Ver a arte e decidir' : 'Ler a pauta e decidir' ?>
                  <span aria-hidden="true">→</span>
                </span>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php else: ?>
    <?php $jaRecebeu = (int) $contagem['total'] > 0; ?>
    <section class="panel portal-empty">
      <div class="portal-empty-mark" aria-hidden="true">✓</div>
      <h2><?= $jaRecebeu ? 'Tudo em dia por aqui' : 'Nada para revisar ainda' ?></h2>
      <p>
        <?php if ($jaRecebeu): ?>
          Você respondeu todos os conteúdos enviados até agora. Quando a agência mandar
          uma peça nova, ela aparece nesta página e você recebe um aviso.
        <?php else: ?>
          Assim que a agência enviar o primeiro conteúdo para o seu aval, ele aparece
          nesta página — com a peça inteira e os botões de decisão.
        <?php endif; ?>
      </p>
    </section>
  <?php endif; ?>

  <?php if ($respondidas !== []): ?>
    <section class="portal-done" aria-labelledby="tituloRespondidos">
      <div class="portal-done-head">
        <h2 id="tituloRespondidos">Já respondidos</h2>
        <p>Para conferir o que você decidiu, ou rever uma legenda, abra o cartão.</p>
      </div>
      <ul class="portal-cards is-compact">
        <?php foreach ($respondidas as $cartao): ?>
          <?php
            $item = $cartao['linha'];
            $fotografia = $cartao['snapshot'];
            $capa = (string) ($fotografia['export_path'] ?? $fotografia['image_path'] ?? '');
            $status = (string) $item['status'];
            $rede = trim((string) ($fotografia['network'] ?? ''));
          ?>
          <li>
            <a class="portal-card" href="<?= e($config->url('/portal/approvals/' . (int) $item['id'])) ?>">
              <span class="portal-card-thumb">
                <?php if ($capa !== ''): ?>
                  <img src="<?= e($config->url('/portal/approvals/' . (int) $item['id'] . '/media/' . $capa)) ?>"
                       alt="" loading="lazy">
                <?php else: ?>
                  <span class="portal-card-pauta"><span class="review-no-media-tag">PAUTA</span></span>
                <?php endif; ?>
              </span>
              <span class="portal-card-body">
                <span class="portal-card-top">
                  <span class="review-status-pill is-<?= e($status) ?>">
                    <?= e($statusRotulos[$status] ?? $status) ?>
                  </span>
                  <?php if ($rede !== ''): ?>
                    <span class="review-channel"><i aria-hidden="true">◎</i> <?= e($rede) ?></span>
                  <?php endif; ?>
                </span>
                <b class="portal-card-title"><?= e((string) $item['title']) ?></b>
                <span class="portal-card-meta">
                  <span>
                    <?php if (!empty($item['resolved_at'])): ?>
                      respondido em <?= e(date('d/m/Y', (int) strtotime((string) $item['resolved_at']))) ?>
                    <?php else: ?>
                      enviado em <?= e(date('d/m/Y', (int) strtotime((string) $item['submitted_at']))) ?>
                    <?php endif; ?>
                  </span>
                  <span><?= $cartao['data_prevista'] !== null ? 'vai ao ar em ' . e($dataCurta($cartao['data_prevista'])) : 'sem data marcada' ?></span>
                </span>
                <span class="portal-card-cta is-muted">Abrir o histórico <span aria-hidden="true">→</span></span>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <?php if ($contagem['total'] > 0): ?>
    <p class="portal-tally">
      No total: <b><?= e($plural((int) $contagem['pending'], 'aguardando você', 'aguardando você')) ?></b> ·
      <b><?= e($plural((int) $contagem['approved'], 'aprovado', 'aprovados')) ?></b> ·
      <b><?= e($plural((int) $contagem['changes_requested'], 'com alterações pedidas', 'com alterações pedidas')) ?></b><?php if ($contagem['rejected'] > 0): ?> ·
      <b><?= e($plural((int) $contagem['rejected'], 'rejeitado', 'rejeitados')) ?></b><?php endif; ?>.
    </p>
  <?php endif; ?>

  <?php if ($avisos !== []): ?>
    <section class="panel portal-notices">
      <div class="panel-heading">
        <div>
          <h3>Avisos</h3>
          <p>O que mudou desde a sua última visita.</p>
        </div>
        <form method="post" action="<?= e($config->url('/portal/notifications/read')) ?>">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <button class="text-link" type="submit">Marcar como lidos</button>
        </form>
      </div>
      <ul class="notice-list">
        <?php foreach ($avisos as $avisoItem): ?>
          <li class="<?= $avisoItem['read_at'] === null ? 'is-new' : '' ?>">
            <a href="<?= e($config->url((string) $avisoItem['target_url'])) ?>">
              <b><?= e((string) $avisoItem['title']) ?></b>
              <span><?= e((string) $avisoItem['body']) ?></span>
              <small><?= e(date('d/m/Y H:i', (int) strtotime((string) $avisoItem['created_at']))) ?></small>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
$title = 'Meus conteúdos';
require __DIR__ . '/../layouts/portal.php';
