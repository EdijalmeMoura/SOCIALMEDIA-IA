/**
 * Comportamentos compartilhados das telas autenticadas (PHP).
 *
 * Tudo aqui é progressivo: sem JS, os formulários continuam funcionando —
 * exceto o envio de imagem, que tem um `<noscript>`-style de fallback no
 * próprio formulário (input type=file dentro do form principal).
 */
document.addEventListener('DOMContentLoaded', () => {
  // Menu lateral no celular (gaveta): abre, fecha, escurece o fundo e
  // mantém aria-expanded em dia, para leitor de tela saber o estado.
  const menu = document.getElementById('mobileMenu');
  const sidebar = document.getElementById('sidebar');
  const scrim = document.getElementById('sidebarScrim');
  const fecharMenu = document.getElementById('sidebarClose');

  const definirMenu = (aberto) => {
    if (!sidebar) return;
    sidebar.classList.toggle('open', aberto);
    scrim?.classList.toggle('is-on', aberto);
    menu?.setAttribute('aria-expanded', aberto ? 'true' : 'false');
    document.body.classList.toggle('menu-aberto', aberto);
  };

  menu?.addEventListener('click', () => definirMenu(!sidebar?.classList.contains('open')));
  fecharMenu?.addEventListener('click', () => definirMenu(false));
  scrim?.addEventListener('click', () => definirMenu(false));
  document.addEventListener('click', (evento) => {
    if (sidebar?.classList.contains('open') && !sidebar.contains(evento.target) && !menu?.contains(evento.target)) {
      definirMenu(false);
    }
  });

  // Menus nativos (<details>): abrir um fecha o outro e clicar fora fecha.
  // Sem JS eles continuam funcionando — isto é só conforto.
  const menus = document.querySelectorAll('details[data-menu]');
  menus.forEach((menu) => {
    menu.addEventListener('toggle', () => {
      if (!menu.open) return;
      menus.forEach((outro) => { if (outro !== menu) outro.open = false; });
    });
  });
  document.addEventListener('click', (evento) => {
    menus.forEach((menu) => {
      if (menu.open && !menu.contains(evento.target)) menu.open = false;
    });
  });
  document.addEventListener('keydown', (evento) => {
    if (evento.key !== 'Escape') return;
    menus.forEach((menu) => { menu.open = false; });
    definirMenu(false);
  });

  // Fecha a gaveta ao escolher uma agência ou um link: o navegador vai
  // recarregar, mas até lá o menu aberto parece travado no celular.
  sidebar?.querySelectorAll('.workspace-list form').forEach((form) => {
    form.addEventListener('submit', () => definirMenu(false));
  });
  sidebar?.querySelectorAll('a.nav-link, a.brand').forEach((link) => {
    link.addEventListener('click', () => definirMenu(false));
  });

  // Tema claro/escuro. O <html data-theme> já vem definido pelo script do
  // <head>; aqui o botão troca, guarda a escolha e conta o estado ao leitor de
  // tela via aria-pressed. A escolha vale para o navegador inteiro (localStorage),
  // não por usuário — quem entra em outro computador vê o padrão do sistema.
  const raiz = document.documentElement;
  const alternador = document.getElementById('themeToggle');
  const temaAtual = () => (raiz.getAttribute('data-theme') === 'escuro' ? 'escuro' : 'claro');
  const pintarBotao = () => {
    const escuro = temaAtual() === 'escuro';
    alternador?.setAttribute('aria-pressed', escuro ? 'true' : 'false');
    alternador?.setAttribute('aria-label', escuro ? 'Desativar modo escuro' : 'Ativar modo escuro');
    alternador?.setAttribute('title', escuro ? 'Voltar ao modo claro' : 'Ativar modo escuro');
  };
  pintarBotao();
  alternador?.addEventListener('click', () => {
    const novo = temaAtual() === 'escuro' ? 'claro' : 'escuro';
    if (novo === 'escuro') raiz.setAttribute('data-theme', 'escuro');
    else raiz.removeAttribute('data-theme');
    try { localStorage.setItem('smia-tema', novo); } catch (e) { /* sem storage, só nesta página */ }
    pintarBotao();
  });
  // Quem nunca escolheu acompanha o sistema quando ele muda ao vivo.
  window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener?.('change', (evento) => {
    let escolhido = null;
    try { escolhido = localStorage.getItem('smia-tema'); } catch (e) { escolhido = null; }
    if (escolhido) return;
    if (evento.matches) raiz.setAttribute('data-theme', 'escuro');
    else raiz.removeAttribute('data-theme');
    pintarBotao();
  });

  // Confirmação antes de ações destrutivas
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (evento) => {
      if (!window.confirm(form.dataset.confirm)) evento.preventDefault();
    });
  });

  // Botão externo que envia o formulário principal do perfil
  document.querySelectorAll('[data-submit-form]').forEach((botao) => {
    botao.addEventListener('click', () => document.getElementById(botao.dataset.submitForm)?.requestSubmit());
  });

  // Abas da tela de detalhe (ancoradas na mesma página)
  document.querySelectorAll('.detail-tabs a[href^="#"]').forEach((aba) => {
    aba.addEventListener('click', () => {
      document.querySelectorAll('.detail-tabs a').forEach((item) => item.classList.remove('selected'));
      aba.classList.add('selected');
    });
  });

  // Busca instantânea na listagem de clientes
  const busca = document.getElementById('clientSearch');
  busca?.addEventListener('input', () => {
    const termo = busca.value.trim().toLowerCase();
    let visiveis = 0;
    document.querySelectorAll('.client-card').forEach((cartao) => {
      const combina = (cartao.dataset.search || '').includes(termo);
      cartao.hidden = !combina;
      if (combina) visiveis++;
    });
    const semResultado = document.getElementById('noSearchResults');
    if (semResultado) semResultado.hidden = visiveis > 0;
  });

  // Campo de cor: color picker <-> texto hexadecimal
  document.querySelectorAll('[data-color-picker]').forEach((cor) => {
    const texto = cor.parentElement.querySelector('[data-color-value]');
    if (!texto) return;
    cor.addEventListener('input', () => { texto.value = cor.value; });
    texto.addEventListener('input', () => {
      if (/^#[\da-f]{6}$/i.test(texto.value)) cor.value = texto.value;
    });
  });

  // Upload de imagem com barra de progresso simples no próprio botão
  document.querySelectorAll('[data-upload-url]').forEach((input) => {
    input.addEventListener('change', async () => {
      if (!input.files || !input.files.length) return;
      const rotulo = input.closest('label');
      rotulo?.classList.add('is-loading');
      rotulo?.setAttribute('aria-busy', 'true');
      const dados = new FormData();
      dados.append('csrf_token', input.dataset.csrf || '');
      dados.append('file', input.files[0]);
      try {
        const resposta = await fetch(input.dataset.uploadUrl, { method: 'POST', body: dados });
        if (!resposta.ok && resposta.status !== 302 && resposta.status !== 200) {
          throw new Error('status ' + resposta.status);
        }
        window.location.reload();
      } catch (_erro) {
        rotulo?.classList.remove('is-loading');
        rotulo?.removeAttribute('aria-busy');
        window.alert('Não foi possível enviar a imagem. Use PNG, JPG ou WEBP de até 8 MB.');
      }
    });
  });

  /* --- Portal: decisão de uma tela só -------------------------------
   *
   * Os dois botões são rádio com rótulo grande: escolher é um toque e o
   * estado fica visível. O envio é único. Se a pessoa escolheu "Solicitar
   * ajustes" sem escrever o motivo, o servidor recusaria — então o próprio
   * navegador impede e leva o foco ao campo, em vez de enviar e voltar com
   * erro. "Rejeitar" é a saída rara e fica atrás de um link.
   */
  const decisao = document.getElementById('decisaoForm');
  if (decisao) {
    const campoAjuste = document.getElementById('corpoAjustes');
    const notaAjuste = document.getElementById('notaAjuste');
    const contador = decisao.querySelector('[data-counter-for="corpoAjustes"]');
    const limite = Number(campoAjuste?.getAttribute('maxlength') || 3000);

    const atualizarContador = () => {
      if (contador && campoAjuste) {
        contador.textContent = campoAjuste.value.length + '/' + limite;
      }
    };
    campoAjuste?.addEventListener('input', atualizarContador);
    atualizarContador();

    decisao.addEventListener('change', (evento) => {
      if (evento.target?.name !== 'status') return;
      const pedindoAjuste = evento.target.value === 'changes_requested';
      // A caixa de observações serve aos dois casos, mas só é obrigatória no
      // pedido de ajuste: aprovar não precisa de justificativa.
      campoAjuste?.setAttribute('required', pedindoAjuste ? 'required' : 'false');
      if (notaAjuste) {
        notaAjuste.textContent = pedindoAjuste
          ? 'Escreva o que precisa mudar — é por aqui que a agência entende.'
          : 'Se quiser, deixe uma observação para a agência.';
      }
      if (pedindoAjuste) campoAjuste?.focus();
    });

    decisao.addEventListener('submit', (evento) => {
      const escolhido = decisao.querySelector('input[name="status"]:checked');
      if (!escolhido) {
        evento.preventDefault();
        decisao.querySelector('input[name="status"]')?.focus();
        return;
      }
      if (escolhido.value === 'changes_requested' && !(campoAjuste?.value || '').trim()) {
        evento.preventDefault();
        campoAjuste?.focus();
        if (notaAjuste) notaAjuste.textContent = 'Para pedir ajustes, escreva o que precisa mudar.';
      }
    });
  }

  const revelar = (gatilho, alvo, focar) => {
    if (!gatilho || !alvo) return;
    gatilho.addEventListener('click', () => {
      const aberto = alvo.hidden;
      alvo.hidden = !aberto;
      gatilho.setAttribute('aria-expanded', aberto ? 'true' : 'false');
      if (aberto && focar) document.getElementById(focar)?.focus();
    });
  };
  revelar(document.getElementById('abrirRejeitar'), document.getElementById('rejeitar'), 'motivoRejeicao');

  document.querySelectorAll('[data-copy-caption]').forEach((botao) => {
    botao.addEventListener('click', async () => {
      const alvo = document.getElementById(botao.dataset.copyTarget || '');
      if (!alvo) return;
      const texto = alvo.innerText.trim();
      const rotuloOriginal = botao.textContent;
      try {
        await navigator.clipboard.writeText(texto);
        botao.textContent = '✓ Copiado';
      } catch (_erro) {
        // Navegador antigo ou sem permissão: seleciona o texto para copiar à mão.
        const intervalo = document.createRange();
        intervalo.selectNodeContents(alvo);
        const selecao = window.getSelection();
        selecao.removeAllRanges();
        selecao.addRange(intervalo);
        botao.textContent = 'Selecionado — use Ctrl+C';
      }
      window.setTimeout(() => { botao.textContent = rotuloOriginal; }, 2400);
    });
  });
});
