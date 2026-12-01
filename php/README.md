# SocialMedia IA — versão PHP

Port do produto para **PHP 8.0+ puro**, pensado para hospedagem compartilhada
(cPanel): sobe os arquivos e funciona. Sem Composer, sem Node, sem Passenger.

> Estado atual: **produto completo** — instalador de 3 telas, login, dashboard,
> banco SQLite, sessão/CSRF, tratamento de subpasta, portfólio de clientes
> (perfil, identidade visual, logo e referências), calendário editorial com IA,
> criação de artes com prancheta, histórico de versões e exportação, revisão pelo
> cliente em portal próprio com histórico e ciclos, a prévia do feed montada a
> partir do que já foi produzido, o relatório operacional com exportação em CSV e
> o módulo **Meta**: conexões de Páginas Facebook/Instagram por OAuth, agenda
> interna e publicação manual real (com resultado incerto quando a Meta não
> responde), e o editor de arte que avisa, desfaz e envia para aprovação.

## Baixar o pacote pronto

**Última versão: [`php-v1.31`](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.31)** — todos os módulos,
incluindo Meta (conexões e publicação real) e IA com os modelos atuais da OpenAI.

> **O pacote não está anexado como asset das releases** (o upload de binário
> falha no ambiente que as publica). Os links da coluna *Pacote* apontam para o
> arquivo dentro da branch — funcionam igual para baixar, e o `SHA256SUMS.txt`
> confere a integridade.
>
> Se um dia o asset subir, os dois caminhos levam ao mesmo arquivo.

| Versão | O que entrou | Release | Pacote |
|---|---|---|---|
| **v1.31** | **Cada Página Meta é a conta de um cliente**: em Conexões Meta a agência diz de quem é cada Página (vínculo por cliente, com auditoria) e o cartão passa a mostrar **foto do perfil, seguidores, curtidas e Instagram**. O **Testar conexão** aproveita para ler o retrato da conta no Graph, então o **Relatório ganhou a seção "Conta do cliente"** com perfil e **crescimento medido entre duas leituras reais** — sem comparação, a tela diz “primeira leitura”; campo que o Graph não devolve aparece como “—”, nunca zero; leitura anterior ao período é sinalizada | [php-v1.31](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.31) | [`SOCIALMEDIA-IA-php-v1.31.zip`](downloads/SOCIALMEDIA-IA-php-v1.31.zip) |
| **v1.30** | **A lista da revisão do cliente, na mesma língua da tela de decisão**: a porta do portal deixa de ser grade de miniaturas recortadas em 4:3 com quatro caixas de número no topo. Agora abre com a saudação, **o que espera decisão vem primeiro** (com a contagem em destaque), cartões largos com **a peça inteira** (`contain`, sem corte), canal, **data prevista** (`datasDasArtes`, uma consulta para a lista toda) e um botão que diz o que acontece; os respondidos ficam em bloco próprio, a contagem vira uma linha de texto no fim e o vazio explica o que vai acontecer. No celular, cartão de uma coluna e letra maior | [php-v1.30](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.30) | [`SOCIALMEDIA-IA-php-v1.30.zip`](downloads/SOCIALMEDIA-IA-php-v1.30.zip) |
| **v1.29** | **Aprovação do cliente, refeita para o celular**: `/portal/approvals/{id}` segue a composição da referência — saudação, faixa de etapas e um cartão de **quatro colunas** no desktop (peça · dados · decisão · resumo) com **uma coluna no celular**; decidir virou **dois cartões grandes** ("Aprovar" / "Solicitar ajustes") e **um botão de envio**, com contador de caracteres e exigência de motivo só no pedido de ajuste; **letra maior no celular que no desktop** (dados e legenda 16 px, botões 18 px, alvo 52 px); contraste medido nos dois temas; e nada de campanha, peças de campanha ou "publicado" inventados | [php-v1.29](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.29) | [`SOCIALMEDIA-IA-php-v1.29.zip`](downloads/SOCIALMEDIA-IA-php-v1.29.zip) |
| **v1.28** | **Acabamento em todo o produto**: **nenhum CSS lê abaixo de 11 px** (eram 113 declarações entre 7 e 10 px no `app.css` e dezenas nos outros arquivos), **foco de teclado visível em tudo que é clicável** (approvals e reports não tinham nenhum), **alvos de 44 px no celular** e **"Pular para o conteúdo"** em toda tela — com teste que reprova qualquer fonte ilegível futura | [php-v1.28](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.28) | [`SOCIALMEDIA-IA-php-v1.28.zip`](downloads/SOCIALMEDIA-IA-php-v1.28.zip) |
| **v1.27** | **As quatro telas que faltavam**: **Clientes** com busca e status **no servidor** (o filtro era só JS e sumia ao recarregar), **Planejamento** com busca, marca e ordem nos calendários, **Aprovações** com busca e limite na lista de envio (despejava todas as pautas numa coluna de rádio) e **Relatórios** com data em pt-BR, a linha "sem rede informada" na tabela e o CSV levando rede e consumo de IA | [php-v1.27](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.27) | [`SOCIALMEDIA-IA-php-v1.27.zip`](downloads/SOCIALMEDIA-IA-php-v1.27.zip) |
| **v1.26** | **Feed 2.0**: a grade era montada **só arrastando**, e arrastar do HTML5 não existe no celular — agora cada item tem **↑ ↓ ⇤ ⇥** (mover um passo, para o começo ou para o fim) que gravam na hora; as **fontes** (artes e pautas fora da grade) pararam de despejar tudo, com **busca**, **12 por vez**, **"mostrando X de Y"** e **"ver todas"**; **miniatura de verdade** das artes; e a tela inteira ganhou **fonte legível** (era 7–9 px) e **par no modo escuro** | [php-v1.26](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.26) | [`SOCIALMEDIA-IA-php-v1.26.zip`](downloads/SOCIALMEDIA-IA-php-v1.26.zip) |
| **v1.25** | **Visão geral 2.0**: o dashboard deixou de ser a ficha técnica da instalação e passou a mostrar o **trabalho** — posts à frente, revisões com o cliente (e as paradas há mais de 3 dias), fila da agenda com vencidos e rascunhos — com bloco **"Pede atenção agora"**, as próximas publicações, a fila e os atalhos com número | [php-v1.25](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.25) | [`SOCIALMEDIA-IA-php-v1.25.zip`](downloads/SOCIALMEDIA-IA-php-v1.25.zip) |
| **v1.24** | **Agenda 2.0**: a agenda existia pronta e **sem link nenhum no produto** — agora tem item no menu, **abas** (Tudo · Na fila · Histórico) com contagem, **filtro de cliente que vale para a fila**, **fila agrupada por dia** ("Hoje", "Amanhã") e aviso de **horários vencidos** esperando decisão | [php-v1.24](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.24) | [`SOCIALMEDIA-IA-php-v1.24.zip`](downloads/SOCIALMEDIA-IA-php-v1.24.zip) |
| **v1.23** | **Estúdio 3.0**: galeria com **busca** (título, cliente e legenda), **abas de status com contagem**, **ordenação** e **paginação**; **ações em lote** (publicada, rascunho, excluir) e **rascunho do editor na sessão** — o texto digitado não se perde mais ao sair. E as **hashtags/assinatura da agência** finalmente entram na legenda | [php-v1.23](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.23) | [`SOCIALMEDIA-IA-php-v1.23.zip`](downloads/SOCIALMEDIA-IA-php-v1.23.zip) |
| **v1.22** | **Publicação do calendário 2.0**: a tela mostra a **arte da publicação** (criar a partir do texto, vincular uma existente e abrir no Estúdio), **contador com o limite da rede** e **prévia** de como o texto aparece no feed | [php-v1.22](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.22) | [`SOCIALMEDIA-IA-php-v1.22.zip`](downloads/SOCIALMEDIA-IA-php-v1.22.zip) |
| **v1.21** | **Editor de arte 3.0**: avisa o que não foi salvo, desfaz e refaz de verdade, edita o texto na própria prancheta, miniatura na aba Legenda, **reescrever só a legenda/hashtags**, **enviar para aprovação** de dentro do editor, grade de alinhamento e barra de salvar fixa no celular | [php-v1.21](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.21) | [`SOCIALMEDIA-IA-php-v1.21.zip`](downloads/SOCIALMEDIA-IA-php-v1.21.zip) |
| **v1.20** | **Modo escuro** com botão no topo, **aba Sistema só para o dono** e **análise do perfil social** no cadastro de cliente (a IA preenche os campos e você revisa) | [php-v1.20](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.20) | [`SOCIALMEDIA-IA-php-v1.20.zip`](downloads/SOCIALMEDIA-IA-php-v1.20.zip) |
| v1.19 | **Menu lateral**: cartão da agência virou troca de agência de verdade (só o dono alterna), avatar abre menu com **Sair da conta** e o menu rola/fecha certo no celular | [php-v1.19](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.19) | [`SOCIALMEDIA-IA-php-v1.19.zip`](downloads/SOCIALMEDIA-IA-php-v1.19.zip) |
| v1.18 | **Atualização pelo painel do dono** (GitHub ou zip enviado, com cópia automática e restauração) e **responsivo** corrigido no celular | [php-v1.18](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.18) | [`SOCIALMEDIA-IA-php-v1.18.zip`](downloads/SOCIALMEDIA-IA-php-v1.18.zip) |
| v1.17 | **Configurações em abas**: IA, agência, preferências do estúdio, minha conta e sistema (versões, permissões e backup do banco) | [php-v1.17](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.17) | [`SOCIALMEDIA-IA-php-v1.17.zip`](downloads/SOCIALMEDIA-IA-php-v1.17.zip) |
| v1.16 | **Estúdio 2.0**: criação em etapas (rede, objetivo, tom, imagem), prancheta com enquadramento, guias, zoom e desfazer, legenda com contador e cópia | [php-v1.16](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.16) | [`SOCIALMEDIA-IA-php-v1.16.zip`](downloads/SOCIALMEDIA-IA-php-v1.16.zip) |
| v1.15 | **Área do dono, Usuários e Configurações**: a chave de IA entra pela tela e é testada no servidor | [php-v1.15](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.15) | [`SOCIALMEDIA-IA-php-v1.15.zip`](downloads/SOCIALMEDIA-IA-php-v1.15.zip) |
| v1.14 | **Diagnóstico da chave de IA e do `.env`**: testa a chave no servidor e aponta o erro exato do arquivo | [php-v1.14](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.14) | [`SOCIALMEDIA-IA-php-v1.14.zip`](downloads/SOCIALMEDIA-IA-php-v1.14.zip) |
| v1.13 | **Correção do 403 na confirmação**: o formulário de revisão não enviava o token | [php-v1.13](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.13) | [`SOCIALMEDIA-IA-php-v1.13.zip`](downloads/SOCIALMEDIA-IA-php-v1.13.zip) |
| v1.12 | **Trilha da confirmação**: o diagnóstico mostra em que etapa a instalação parou | [php-v1.12](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.12) | [`SOCIALMEDIA-IA-php-v1.12.zip`](downloads/SOCIALMEDIA-IA-php-v1.12.zip) |
| v1.11 | **Diagnóstico** em `/install/diagnostico` e falhas que dizem a causa (arquivo:linha) | [php-v1.11](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.11) | [`SOCIALMEDIA-IA-php-v1.11.zip`](downloads/SOCIALMEDIA-IA-php-v1.11.zip) |
| v1.10 | **Token do instalador**: não se perde no fluxo e a tela de 403 aceita colar o token | [php-v1.10](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.10) | [`SOCIALMEDIA-IA-php-v1.11.zip`](downloads/SOCIALMEDIA-IA-php-v1.10.zip) |
| v1.9 | **Instalador completo**: tela final "Instância pronta" e `/install/run` sem 405 | [php-v1.9](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.9) | [`SOCIALMEDIA-IA-php-v1.9.zip`](downloads/SOCIALMEDIA-IA-php-v1.9.zip) |
| v1.8 | **IA em dia**: modelos padrão atuais (`gpt-6-luna`, `gpt-image-2`) e erro que diz qual modelo falhou | [php-v1.8](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.8) | [`SOCIALMEDIA-IA-php-v1.8.zip`](downloads/SOCIALMEDIA-IA-php-v1.8.zip) |
| v1.7 | Meta: conexões Facebook/Instagram, agenda interna e publicação manual real | [php-v1.7](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.7) | [`SOCIALMEDIA-IA-php-v1.7.zip`](downloads/SOCIALMEDIA-IA-php-v1.7.zip) |
| v1.6 | Relatórios com recorte de período e CSV | [php-v1.6](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.6) | [`SOCIALMEDIA-IA-php-v1.6.zip`](downloads/SOCIALMEDIA-IA-php-v1.6.zip) |
| v1.5 | Feed: grade 3×3 e reordenação | [php-v1.5](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.5) | [`SOCIALMEDIA-IA-php-v1.5.zip`](downloads/SOCIALMEDIA-IA-php-v1.5.zip) |
| v1.4 | Aprovações e portal do cliente | [php-v1.4](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.4) | [`SOCIALMEDIA-IA-php-v1.4.zip`](downloads/SOCIALMEDIA-IA-php-v1.4.zip) |
| v1.3 | Base + clientes + planejamento + estúdio | [php-v1.3](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.3) | [`SOCIALMEDIA-IA-php-v1.3.zip`](downloads/SOCIALMEDIA-IA-php-v1.3.zip) |
| v1.2 | Base + clientes + planejamento | [php-v1.2](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.2) | [`SOCIALMEDIA-IA-php-v1.2.zip`](downloads/SOCIALMEDIA-IA-php-v1.2.zip) |
| v1.1 | Base + clientes | [php-v1.1](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases/tag/php-v1.1) | [`SOCIALMEDIA-IA-php-v1.1.zip`](downloads/SOCIALMEDIA-IA-php-v1.1.zip) |

Atalhos:

- Todas as releases: <https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases>
- Todos os pacotes: [`php/downloads/`](https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/tree/arena/4b255bc3-socialmedia-ia/php/downloads)
- Integridade: [`php/downloads/SHA256SUMS.txt`](downloads/SHA256SUMS.txt)

> A pasta `php/downloads/` está na branch de entrega do port. Se o link acima
> ainda não abrir na `main`, é porque a branch ainda não foi mesclada — os
> arquivos `.zip`/`.tar.gz` também vão junto no download do repositório.

Cada `.zip` é o pacote completo (`.env` com o endereço preenchido,
`COMECE-AQUI.txt`, `data/` protegido) e tem um `.tar.gz` irmão. Para conferir o
download:

```sh
sha256sum SOCIALMEDIA-IA-php-v1.15.zip   # compare com SHA256SUMS.txt
```

O pacote publicado **não contém segredos seus**: o `.env` vem com `SECRET_KEY` e
`SOCIALMEDIA_INSTALL_TOKEN` gerados na hora do empacotamento — troque o token e
apague-o depois de instalar (instruções no `COMECE-AQUI.txt`).

Para gerar um pacote a partir do código desta branch:

```sh
git archive --format=zip -o socialai-php.zip HEAD:php
```

### Descrição de cada módulo

- **v1.31 — Cada Página Meta é a conta de um cliente (e o relatório mostra).**
  Até aqui a Página conectada era da agência e ponto: o OAuth trazia todas as
  Páginas do usuário e nenhuma sabia de quem era. Não existia "conta do
  cliente" — e o relatório contava o que a agência produziu sem mostrar para
  quem.
  Agora, em **Conexões Meta**, cada Página tem um seletor de cliente (vínculo
  auditado, só com clientes da própria agência) e o cartão mostra a **foto do
  perfil**, **seguidores**, **curtidas** e os **seguidores do Instagram**
  vinculado.
  O **Testar conexão** passou a aproveitar a leitura para fotografar a conta no
  Graph (schema 11: tabela `meta_page_snapshots`). É o que permite falar de
  **crescimento sem inventar**: o relatório compara **duas leituras reais** e
  mostra a data de cada uma. Sem a segunda leitura, a tela escreve "primeira
  leitura"; campo que o Graph não devolve aparece como **"—"**, nunca zero; e
  quando o retrato é anterior ao período, o cartão avisa em vez de parecer
  atual.
  A seção **"Conta do cliente"** no relatório respeita o filtro de cliente e o
  de período, e diz com todas as letras que **não há coleta automática** — o
  número é sempre o da última leitura que alguém fez.
- **v1.30 — A lista de revisão do cliente, refeita na língua da decisão.**
  A porta de entrada do portal ainda era a tela antiga: quatro caixas de número
  no topo (aguardando, alterações, aprovados, total) e uma grade de cartões
  pequenos, com a **arte cortada em 4:3** — o texto desenhado pelo estúdio
  aparecia mutilado. "Quantos aprovados" não muda decisão nenhuma, e a data de
  ir ao ar não existia no cartão.
  Agora a lista abre com a saudação e **o que espera decisão vem primeiro**,
  com a contagem em destaque e uma linha explicando que decidir são dois
  botões. Cada cartão mostra **a peça inteira** (sem recorte), o canal (quando a
  arte tem rede), a **data prevista** e um botão que diz o que acontece — "Ver a
  arte e decidir" ou "Ler a pauta e decidir". Os já respondidos ficam num bloco
  próprio, menor, com "Abrir o histórico".
  A contagem saiu do topo e virou **uma linha de texto no fim**; o estado vazio
  agora distingue "nunca recebi nada" de "já respondi tudo"; e o texto do portal
  parou de escrever "(s)" — é "1 comentário", "2 comentários".
  A data prevista de até 60 revisões sai em **uma consulta** (`datasDasArtes`),
  com a mesma regra do detalhe: arte ligada a mais de uma pauta não mostra data.
- **v1.29 — A tela de aprovação, na altura de quem só quer decidir.**
  Quem abre o portal é o cliente da agência, muitas vezes no celular, sem
  conhecer o vocabulário do produto. A tela antiga era uma lista: arte, textos,
  dois formulários empilhados e o histórico, tudo do mesmo tamanho — para
  aprovar um post era preciso atravessar dois campos de texto, e no celular o
  botão "Aprovar" só aparecia depois deles.
  Agora a tela segue a composição da referência pedida: **saudação** com o nome
  do cliente, **faixa de etapas** (Aprovação · Histórico · Publicações) e um
  cartão de **quatro colunas no desktop** — a peça, os dados (formato, data
  prevista, envio, ciclo, legenda com "Copiar legenda"), **a decisão** e o
  **resumo** — tudo visível sem rolar. No celular é **uma coluna, na ordem em
  que se lê**: peça, dados, decisão, resumo.
  **Decidir virou dois cartões grandes** ("Aprovar" / "Solicitar ajustes") e
  **um botão de envio** com contador de caracteres; o motivo do ajuste só é
  exigido nesse caso — aprovar não pede justificativa. "Rejeitar" continua
  atrás de um link, porque é a saída rara.
  **Letra maior no celular que no desktop**: dados e legenda em 16 px (eram
  13–14), textos de apoio em 14–15, botões com 18 px de texto e **52 px de
  altura**. O teste compara os dois tamanhos e reprova se o celular ler igual
  ou menor, e o contraste é medido nos dois temas (mínimo 5,7:1 no bloco novo).
  O resumo mostra o que o produto sabe: marca, tipo de conteúdo, data prevista,
  quantos conteúdos esperam o cliente e o canal — **o canal só aparece quando a
  arte tem rede gravada**, nada de "Instagram" por padrão. Não existem campanha,
  peças da campanha nem status "publicado" no banco, então as duas últimas
  etapas do andamento ficam nomeadas e **vazias ("—")** em vez de inventadas.
- **v1.28 — O acabamento que faltava em todas as telas.**
  Depois de modernizar módulo por módulo, sobrou o que atravessa o produto
  inteiro — e que ninguém vê num módulo só:
  **tipografia**: o `app.css` tinha **113 declarações entre 7 e 10 px** e os
  CSS de Aprovações, Meta, Relatórios e Instalador repetiam o padrão. Todo texto
  de leitura agora tem no mínimo **11 px**; só o selo sobre a miniatura do Feed
  e o rótulo do polegar seguem em 9 px, porque são desenho sobre a imagem, não
  leitura — e a exceção está nomeada no teste;
  **foco de teclado**: `approvals.css` e `reports.css` **não tinham nenhum**
  `:focus-visible`. Agora é regra global para link, botão, select, checkbox,
  radio e `[tabindex]`, com tom claro no modo escuro (o azul da marca perde
  contraste no fundo escuro);
  **alvos de toque**: botões de 24–30 px (fechar a gaveta, ícones do topo,
  abas, atalhos) passam a **44 px no celular**, sem mexer no tamanho visual
  de quem usa mouse;
  **"Pular para o conteúdo"**: primeiro Tab da página, invisível até receber
  foco — antes, chegar ao conteúdo pelo teclado exigia atravessar o menu
  inteiro em toda navegação;
  **anúncio de mudança**: a mensagem "Salvando…/Ordem salva" da grade do Feed
  agora é `aria-live`, então o leitor de tela avisa em vez de mudar em silêncio.
- **v1.27 — As quatro telas que faltavam.**
  Com Estúdio, Agenda, Feed e a visão geral modernizados, sobravam quatro
  telas intocadas — e cada uma tinha um defeito de fundo, não de acabamento:
  **Clientes**: a busca por nome ou segmento era **só JavaScript**. Recarregar,
  salvar o link ou abrir no celular perdia o filtro, e sem JS a lista vinha
  inteira e sem explicação. Agora a busca e o filtro de **status** são do
  servidor (GET), com "mostrando X de Y", vazio próprio ("nenhum cliente com
  esse filtro", com o link para ver todos) e o filtro instantâneo do JS
  mantido como atalho enquanto se digita;
  **Planejamento**: os calendários não tinham busca nem filtro — só "os 60 mais
  recentes". Ganharam **busca por título ou marca**, **filtro de marca** e
  **ordem** (mais recentes, mais antigos, mais publicações);
  **Aprovações**: o seletor de envio despejava **todas** as artes e **todas**
  as pautas do cliente numa coluna de rádio, com o botão "Enviar" no fim da
  rolagem. Agora mostra **8**, com busca que procura em todas, "ver todas" e
  as pautas ordenadas pela data mais próxima;
  **Relatórios**: datas em **pt-BR** (aparecia `2026-11-30`), a linha
  **"sem rede informada"** na tabela de redes — a pauta criada sem rede sumia e
  o total não fechava — e o **CSV** passou a levar as duas seções que só
  existiam na tela (rede e consumo de IA).
- **v1.26 — O Feed passou a funcionar no celular.**
  A grade do Instagram é a tela do produto em que o cliente reconhece o
  resultado, e ela tinha um problema de fundo: **a única forma de mudar a
  ordem era arrastar** — e arrastar do HTML5 não funciona em tela de toque.
  No celular, a grade ficava na ordem em que nasceu. Agora:
  **↑ ↓ em cada item**, mais **⇤ ⇥** para mandar ao começo ou ao fim, gravando
  na hora (sem barra de "salvar" fora da tela); a dica de arrastar **só aparece
  para quem usa mouse**, e o arrastar continua funcionando;
  **as fontes pararam de despejar tudo**: 12 itens por painel, com **busca**
  por assunto/pauta que procura **em todas** (não só nas 12) e um link
  **"ver todas"** — antes uma marca com seis meses de planejamento via uma
  rolagem infinita e a pauta 40 era inalcançável na prática;
  **miniatura de verdade** das artes do estúdio em vez da inicial do assunto;
  **legibilidade**: o painel de fontes estava em **7–9 px**, agora é **11–12 px**
  em tudo que é texto de leitura (o selo do card segue menor, de propósito);
  **modo escuro** com par de contraste conferido para os painéis, a busca, os
  botões de mover e o modal.
  O que a tela **não** faz continua dito no rodapé: a grade é prévia interna,
  nada ali agenda ou publica.
- **v1.25 — A visão geral passou a mostrar o trabalho.**
  A primeira tela depois do login mostrava a ficha da instância: versão do PHP,
  data de instalação, quantos módulos estavam prontos. Numa agência com seis
  posts planejados, três revisões e um horário na agenda, os cartões diziam
  **"0"** — nada sobre o que precisava ser feito. Agora:
  **quatro cartões de trabalho** (posts à frente no planejamento, revisões com
  o cliente, horários na agenda, rascunhos no estúdio), cada um levando ao
  módulo;
  **"Pede atenção agora"** com só o que está travado — horário vencido, revisão
  parada há mais de 3 dias, nenhuma marca cadastrada — e o bloco desaparece
  quando não há nada travado;
  **três listas**: próximas publicações do calendário (com selo "com arte"),
  fila da agenda na ordem em que vai acontecer (dia relativo e hora, vencido em
  destaque) e revisões esperando o cliente, das mais antigas para as mais novas,
  com os dias de espera;
  **atalhos com número** e um ponto de alerta nos módulos que precisam de ação.
  A ficha técnica não sumiu: virou a linha "Ficha da instância" no rodapé.
  Se o cliente aprovou e ninguém marcou horário, a agenda vazia agora diz
  **quantos aprovados estão sem horário** — antes só dizia "nenhum horário".
- **v1.24 — A Agenda saiu do esconderijo.**
  O módulo estava inteiro (fila, reagendar, cancelar, publicar via Meta,
  conciliação de tentativa incerta e auditoria) e **não aparecia em lugar
  nenhum**: sem item no menu, sem link em tela alguma. Só chegava lá quem
  digitasse `/schedule` na barra de endereço. Agora:
  **item "Agenda" no menu**, com o realce indo para ele (antes ia para
  "Conexões Meta", que também usa o mesmo CSS);
  **abas Tudo · Na fila · Histórico com contagem**, e um resumo no topo com
  quantas já foram publicadas e **quantos horários venceram sem decisão**;
  **filtro de cliente aplicado à fila** — antes ele recortava só a lista de
  aprovados, então escolher "Padaria" e continuar vendo os horários dos outros
  clientes parecia defeito; cliente de outra agência na URL dá 404;
  **fila agrupada por dia** no fuso de cada horário ("Hoje", "Amanhã",
  "Ontem", depois `dd/mm`), com o rótulo "horário vencido" na linha;
  e um aviso no topo lembrando, em texto, que **a agenda não publica sozinha**:
  no horário, alguém da equipe decide enviar à Meta ou cancelar/reagendar.
- **v1.23 — O Estúdio virou uma galeria de trabalho.**
  Com poucas artes, a lista dava conta; com trinta, achar uma era rolar até
  encontrar. A galeria agora tem:
  **busca por texto** (título da arte, nome do cliente e legenda — o JSON do
  conteúdo é pesquisado no servidor, sem inventar índice), **abas de status com
  contagem** (Todas · Rascunhos · Exportadas), **ordenação** (mais recentes,
  mais antigas, editadas por último, assunto A–Z) e **paginação de 24 em 24**
  com o intervalo dito por extenso. Página fora do intervalo cai na última:
  `/studio?pagina=99` mostrando galeria vazia parecia perda de dados.
  **Ações em lote**: marcar como publicada, voltar para rascunho e excluir
  várias artes de uma vez — com confirmação, CSRF e restrito à empresa (arte de
  outro workspace na lista é simplesmente ignorada). **Rascunho do editor**: o
  que foi digitado vai para a sessão depois de uma pausa na digitação e, ao
  voltar, o editor oferece **Recuperar texto** em vez de aplicar sozinho — o
  banco continua sendo a verdade. E um erro antigo foi corrigido: as
  **hashtags padrão e a assinatura** configuradas em Configurações →
  Preferências eram prometidas na tela e nunca chegavam à legenda; agora entram
  na criação (o que a IA escreveu não é sobrescrito).
- **v1.22 — A publicação do calendário passou a ter arte.**
  Antes, o texto do planejamento e a arte do Estúdio eram dois mundos: criar a
  arte a partir do calendário gerava um texto parecido e nenhum vínculo, e não
  havia como voltar para ela depois. Agora a tela de edição tem uma coluna com
  a **arte da publicação**:
  **Criar arte desta publicação** usa o que já está escrito — tema no título,
  legenda, hashtags e CTA no texto, briefing e sugestão de imagem no painel
  Imagem, cor e marca da identidade do cliente, e a rede do post vira o limite
  de caracteres da arte. Nasce ligada ao post, e a ligação impede criar duas.
  **Vincular uma arte que já existe** (só do mesmo cliente: arte de outro
  cliente ou de outra agência é recusada sem revelar se existe) e **Abrir no
  Estúdio** para editar. Editar a arte não mexe no texto do calendário, e a tela
  diz isso — são coisas separadas de propósito.
  **Contador com o limite da rede**: a legenda mostra `1234/2200 · limite do
  Instagram` e, ao passar, quantos caracteres sobram para cortar; as hashtags
  contam pelo formato `#tag` contra o máximo daquela rede. Antes o limite só
  aparecia no fim do fluxo.
  **Prévia da publicação** ao lado do formulário, atualizada enquanto se digita
  — legenda, hashtags e chamada para ação como o cliente vai ler. Sem
  JavaScript, a prévia mostra o que está salvo.
  Migração: coluna `posts.creative_id` (esquema v10), com `ON DELETE SET NULL`
  para o post não apontar para uma arte apagada.

- **v1.21 — O editor de arte passou a avisar o que faz.**
  Treze correções que só aparecem quando se usa a prancheta de verdade.
  **Nada se perde sem aviso**: mover, redimensionar, girar, trocar cor, tamanho,
  alinhamento ou digitar marcam a arte como alterada, a barra de status diz
  “Alterações não salvas” e sair da tela pede confirmação (antes só o botão
  Salvar marcava, então um gesto na prancheta saía em silêncio; desfazer, ao
  contrário, avisava sem motivo).
  **Salvar ficou à mão**: `Ctrl+S` salva de qualquer aba e, no celular, uma
  barra fixa no rodapé faz o mesmo sem rolar a página até o fim.
  **Desfazer e refazer**: `Ctrl+Shift+Z` (ou `Ctrl+Y`) refaz, o contador mostra
  quantos passos existem e o botão **Guias** — que nascia ligado e não fazia
  nada — agora liga e desliga margem segura e centro. Novo botão **Grade**
  desenha a grade e os terços sobre a arte, só na tela: a exportação continua
  limpa.
  **Editar no lugar**: duplo clique em um texto da prancheta abre uma caixa de
  edição em cima dele (Enter confirma, Esc cancela) e o resultado volta para o
  campo do painel.
  **A aba Legenda mostra a arte**: uma miniatura fixa acompanha o que está na
  prancheta, para escrever a legenda no celular sem rolar para cima.
  **Reescrever sem refazer**: os botões **Reescrever legenda** e
  **Reescrever só hashtags** mudam apenas o texto pedido, no tom da marca e
  dentro do limite da rede — título, data, CTA e arte ficam como estavam, e
  cada reescrita vira uma versão no histórico. Sem chave de IA, o botão fica
  desligado e diz o motivo.
  **Desfazer este salvamento**: logo depois de salvar aparece o atalho para
  voltar ao estado anterior (a versão de antes já está no histórico).
  **Enviar para aprovação** de dentro do editor, sem passar pela tela de
  Aprovações: usa o mesmo caminho (exige arte exportada, avisa quem tem acesso
  ao portal) e, com revisão já aberta, mostra “aguardando o cliente” e o link
  em vez de oferecer enviar de novo. Sem portal, o aviso é explícito.
  Também: canvas com alternativa textual para leitor de tela, upload sem
  `required` em campo escondido (Safari/Android recusavam enviar) com feedback
  de envio, e o prompt de imagem duplicado virou um campo só.

- **v1.20 — Três coisas que faltavam no dia a dia.**
  **Modo escuro** com botão ao lado de “Instância local”, no topo: a escolha
  fica no navegador, sem piscar branco ao navegar (o tema é aplicado antes do
  CSS) e, para quem nunca escolheu, o sistema segue a preferência do aparelho.
  O contraste foi medido, não estimado: texto pequeno tem pelo menos 4,5:1 e a
  suíte confere os pares principais.
  **A aba Sistema das Configurações virou exclusiva do dono da instalação**
  (`is_super`). Ela mostra versões dos arquivos, caminhos do servidor e baixa o
  banco inteiro — diagnóstico da instalação, não da agência. Proprietário de
  agência continua vendo as outras quatro abas e o aviso de onde fica o
  Sistema; a rota e o download do backup também recusam quem não é dono.
  No **cadastro de cliente** há agora **rede social** e **endereço do perfil**,
  com o botão **“Analisar perfil e preencher”**: a IA lê o que você informou
  (nome da marca, perfil, o que já estava escrito) e propõe segmento, descrição,
  produtos, público, objetivos e os @ dos perfis. É proposta, não cadastro —
  nada é gravado até você salvar, e campo que você já preencheu não é
  sobrescrito. Sem chave de IA, o botão devolve um esqueleto e **diz que é
  esqueleto**. Importante: o sistema **não raspa** Instagram/Facebook (isso
  exige a API da Meta, que é o módulo Meta) e a IA é instruída a não inventar
  preço, endereço, prêmio ou número de seguidores.
- **v1.19 — O menu lateral passou a fazer o que aparentava fazer.**
  O cartão da agência tinha um `›` que não abria nada. Agora ele **abre a lista
  de agências** e troca de verdade: a escolha vale para todas as telas, porque
  a agência ativa da sessão é lida no mesmo lugar em que o login acontece
  (`Authenticator::user()`), e a página em que você estava é preservada.
  O **isolamento continua fechado**: só o dono da instalação (`is_super`)
  alterna; qualquer outra conta recebe a própria agência na lista e o servidor
  recusa outro id — a lista de agências é a autorização, não o formulário. Cada
  troca fica na trilha do dono (`company.switched`).
  O **avatar** agora abre o menu da conta (nome, e-mail, agência, minha conta,
  configurações e **Sair da conta**), e o `⏻` continua ao lado para quem
  prefere um clique. No **celular**, o menu lateral virou gaveta de verdade:
  rola quando o conteúdo passa da tela (antes os últimos itens, justamente
  ajuda e conta, ficavam inalcançáveis), tem **✕** para fechar, véu atrás,
  fecha com `Esc` e o corpo não rola por baixo. Em telas baixas, os respiros
  diminuem em vez de esconder itens.
- **v1.18 — Atualizar deixou de ser trabalho de FTP, e o celular deixou de quebrar.**
  Na **Área do dono** há uma seção **Atualização do sistema**: ela consulta a
  última release do pacote PHP. Se houver versão nova, mostra o que muda e
  aplica em um clique. Antes de trocar qualquer arquivo, o sistema **confere a
  versão lida de dentro do zip** (um zip renomeado não se passa por novo),
  recusa pacote com caminho suspeito, guarda uma **cópia de `app/` e do banco**
  em `data/backups/` e só então substitui `app/` e `public/`. Se algo falhar no
  meio, a cópia volta sozinha — e há o botão **Restaurar** com a lista de
  cópias. Para hospedagem **sem saída para a internet**, o mesmo painel aceita
  o **zip enviado** do computador. `data/`, `.env` e tudo fora de `app/` e
  `public/` nunca são tocados.
  No **responsivo**, o que estava quebrado no celular foi corrigido: tabelas de
  6 colunas viram rolagem horizontal (e a área do dono vira blocos com rótulo),
  as abas rolam em vez de quebrar linha, o portal perdeu a largura fixa de
  1140 px, cartões de resumo se reorganizam em 1 coluna, e nenhum campo tem
  largura maior que a tela.
- **v1.17 — Configurações é uma área, não uma chave.** A tela `/settings`
  virou cinco abas: **IA** (o que já existia: chave cifrada, teste no servidor
  e modelos), **Agência** (nome, razão social, documento, e-mail, telefone e
  site — os dados que vão na sua identidade), **Preferências** (rede, tom,
  hashtags e assinatura padrão; toda arte nova já nasce com eles, e cada arte
  pode mudar depois), **Minha conta** (seu nome, seu e-mail e a troca da
  própria senha, pedindo a atual) e **Sistema** (versão do app e do banco,
  PHP, extensões, permissões das pastas e **baixar cópia do banco** com
  `VACUUM INTO` — arquivo consistente mesmo com a instância em uso).
  **Todos veem; só proprietário/admin altera** — para os demais os campos
  aparecem bloqueados com a explicação, e "Minha conta" continua sendo de cada
  um. A troca de senha com a atual errada salva o perfil e avisa exatamente
  isso, em vez de perder tudo. Migração aditiva para o esquema **v9**.
- **v1.16 — O estúdio ficou de usar, não só de existir.**
  A criação virou cinco etapas com prévia: para quem, onde publica (rede com
  limite real de legenda), formato, como falar (objetivo, tom e o que não pode
  faltar) e imagem — que pode ser gerada na hora. A galeria ganhou filtro por
  cliente/formato/status, **duplicar** e baixar direto no card. No editor, a
  prancheta aprendeu o que faltava: enquadramento da foto (preencher, conter,
  moldura), imagem como elemento solto, subtom ligável, **giro**, guias de
  encaixe, zoom, **desfazer** (Ctrl+Z), setas para 1 px de ajuste e duplo
  clique para editar o texto na própria arte. Os textos viraram abas (Arte,
  Legenda, Imagem) com contador por rede, botão **copiar legenda + hashtags**
  e campo de descrição da imagem para leitor de tela.
  Migração aditiva para o esquema **v8** (rede, objetivo, tom e referência na
  arte); nada do que estava salvo deixa de abrir.
- **v1.15 — A chave de IA entra pela tela; o dono vê todas as agências.**
  Três módulos que faltavam para o produto ser administrável sem editar
  arquivo: **Configurações** (`/settings`) recebe a chave da OpenAI, testa no
  servidor com uma chamada de 1 token e troca os modelos; **Usuários**
  (`/settings#equipe`) mostra quem entra na agência; e a **Área do dono**
  (`/admin`) lista todas as agências e todos os usuários, cria agência, cria
  usuário, troca senha e desativa conta. A chave fica no banco, cifrada com
  AES-256-GCM sob o `SECRET_KEY`, e **nunca** volta para a tela — nem pedaço.
  Precedência explícita: banco > `.env` > ambiente. Travas: ninguém desativa a
  própria conta, ninguém deixa uma agência sem administrador e ninguém remove o
  último dono da instalação. Quem instala já nasce como dono do sistema.
- **v1.14 — A chave de IA responde por si.** O diagnóstico passou a **testar
  a chave no servidor** (uma chamada de 1 token) e dizer o desfecho: aceita,
  recusada (401/403), modelo desligado (404), sem cota (429), chave de
  administração (`sk-admin-`, não gera conteúdo), servidor sem CA ou sem saída
  de rede. E a linha **Arquivo .env** mostra de onde veio o valor em uso —
  inclusive quando uma variável do painel do cPanel **vence o arquivo** (a
  causa de “editei o `.env` e nada mudou”), quando uma linha foi descartada por
  erro de escrita (`:` em vez de `=`) e quando o ` #` **cortou** a chave. Nada
  disso imprime a chave: a tela mostra só o tamanho.
- **v1.13 — Correção do 403 na confirmação.** A trilha da v1.12 apontou
  `recusa:token_invalido` na confirmação. Causa: `review()` não passava
  `token_required` para a view, então **os campos `access_token` do formulário
  de revisão nunca eram renderizados** — o passo 1 herdava o token, a revisão
  não. Três correções: a view deriva `token_required` de `$config->installToken`
  (não de uma variável opcional), o formulário sempre inclui o campo, e o
  controlador aceita o token **da URL ou do POST**.
- **v1.12 — Trilha da confirmação.** Cada tentativa de instalar registra as
  etapas em `data/installer-last-run.json` (**inclusive as recusas**: token
  inválido, CSRF inválido, rascunho expirado, “já instalado”). O diagnóstico
  mostra essa trilha em ordem — a primeira etapa que falta é onde parou, e o
  arquivo sobrevive a erro fatal do PHP. Foi assim que se descobriu que “cria
  arquivo em `data/` e não instala” pode ser uma tentativa recusada antes de
  tocar no banco.
- **v1.11 — Diagnóstico.** `GET /install/diagnostico` mostra, sem pedir token e
  sem exibir segredo, o estado real do servidor: versão do pacote, PHP, sessão,
  CSRF, pasta de dados (gravável?), banco, se já está instalado e a data dos
  arquivos-chave. É o primeiro lugar a olhar quando algo não fecha. Além disso,
  falha na confirmação passou a separar **gravar** de **acabar**: se a conta já
  existe, a tela diz isso e leva ao login; se não existe, mostra a causa com
  **arquivo:linha**. O layout do instalador também passou a exibir as mensagens
  da requisição anterior (antes, "sessão expirada" era gravada e nunca vista).
- **v1.10 — Token do instalador.** Todo redirecionamento interno carrega o
  `?access_token=` adiante: antes um "voltar" caía em `/install` sem o token e a
  própria proteção devolvia **403** no meio do assistente. A tela de 403 ganhou
  um campo para colar o token (`POST /install/access`) e guarda de onde a pessoa
  veio. O rodapé do instalador passou a mostrar a versão (`v1.10`), para saber
  se o arquivo enviado é o novo.
- **v1.9 — Instalador completo.** O assistente agora termina na tela
  **“Instância pronta”**, com o registro da instalação e o botão de entrar —
  antes a confirmação pulava direto para o login. Abrir `/install/run` no
  navegador deixou de devolver **405**: num servidor ainda virgem ele explica e
  volta ao passo 1; depois de instalar, mostra a conclusão. O F5 não reenvia
  mais o formulário (o POST redireciona). Abrir `/install` continua 410.
- **v1.8 — IA em dia.** Os modelos padrão passaram a ser os atuais da OpenAI
  (`gpt-6-luna` para texto, `gpt-image-2` para imagem) e a chamada usa
  `max_completion_tokens` com `reasoning_effort: none`. Quando a OpenAI
  desliga um modelo, a tela agora diz **qual modelo** falhou, o HTTP e a
  variável a ajustar — antes isso virava "tente mais tarde". Nada de dado
  antigo muda: é migração nenhuma, só configuração.
- **v1.7 — Meta.** Conectar Páginas do Facebook e contas profissionais do
  Instagram por OAuth, com token da Página cifrado em repouso e painel de
  evidências (configuração → OAuth → leitura Graph → TLS → mídia pública →
  publicação comprovada pela API). Agenda interna em UTC + fuso e publicação
  **manual**, num clique em horário vencido. Se a Meta não responde, a tentativa
  fica **incerta** e bloqueia repetição até alguém conferir a conta. Guia:
  [`docs/meta.md`](docs/meta.md).
- **v1.6 — Relatórios.** O que a agência fez no período (recorte de até 366 dias,
  filtro por cliente) e exportação CSV para planilha. Sem métrica de rede
  inventada.
- **v1.5 — Feed.** Grade 3×3 montada com artes e pautas, reordenação por arrastar
  com 409 quando outra aba mudou a lista. É prévia: nada é publicado.
- **v1.4 — Aprovações.** Envio de arte/pauta para o cliente revisar no portal,
  com fotografia do conteúdo aprovado, ciclos, comentários e avisos.
- **v1.3 — Base + clientes + planejamento + estúdio.** Instalador de 3 telas,
  login, dashboard, portfólio de clientes, calendário editorial e criação de
  artes com prancheta.
- **v1.1 / v1.2** — primeiras entregas (base instalável, clientes e
  planejamento). Ficam publicadas para quem precisa reproduzir uma instalação
  antiga; a v1.15 já contém tudo delas.

Atualizando de qualquer versão anterior: envie **por cima apenas `app/` e
`public/`**, mantenha `.env` e `data/`. O esquema migra sozinho e nada é
apagado.

## Por que existe

O endereço `https://projetoredesnordeste.com.br/edijalmemoura/socialai/`
respondia `403` porque a pasta não tinha aplicação PHP/Python atendendo. PHP é
nativo no cPanel: nenhum processo extra, nenhum `.htaccess` de CGI, nenhuma
dependência para instalar.

## Instalação no cPanel (3 minutos)

0. **Baixe o pacote** (não precisa clonar nada):

   ```sh
   curl -LO https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/raw/php-v1.14/php/downloads/SOCIALMEDIA-IA-php-v1.15.zip
   unzip SOCIALMEDIA-IA-php-v1.15.zip -d socialai-php
   ```

   Versão mais nova: <https://github.com/EdijalmeMoura/SOCIALMEDIA-IA/releases>.
   Se o link acima mudar de nome, os mesmos arquivos estão em
   [`php/downloads/`](downloads/) com os hashes em `SHA256SUMS.txt`.

1. Envie o conteúdo desta pasta (`php/`) para `~/socialai-php` — **fora** de
   `public_html` — e aponte o domínio/subpasta para `~/socialai-php/public`.

   Se preferir o caminho tradicional do cPanel, envie a pasta inteira para
   `~/public_html/edijalmemoura/socialai/`. O `.htaccess` da raiz do projeto
   (versionado) manda tudo para `public/` e bloqueia `.env`, `data/`, `app/`
   e `tests/`, então nada fica exposto nem precisa ser configurado à mão.

2. Copie `.env.example` para `.env` e ajuste **só o endereço e o token**
   (o `SECRET_KEY` pode ficar vazio: o instalador gera e grava um):

   ```sh
   SOCIALMEDIA_BASE_PATH=/edijalmemoura/socialai
   SOCIALMEDIA_PUBLIC_ORIGIN=https://projetoredesnordeste.com.br/edijalmemoura/socialai
   SOCIALMEDIA_INSTALL_TOKEN=<invente um token>
   COOKIE_SECURE=1
   # SECRET_KEY fica vazio: o instalador gera e grava em data/installer.env
   ```

3. Permissões: `chmod 600 .env` e `chmod 755 data`.

4. Abra `https://seu-dominio/edijalmemoura/socialai/` → redireciona para
   `/install`. Com token configurado, use
   `.../socialai/install?access_token=SEU_TOKEN`.

5. Conclua o assistente: **ambiente → revisão → pronto**. Nada é gravado antes
   da confirmação. Ao final ele cria o workspace, o proprietário, o banco, o
   `data/installer.env` (0600) e **se fecha** (`410`); você entra por `/login`.

### O instalador pelo navegador

Três telas, nenhum comando e nenhum segredo digitado no navegador além da senha
do proprietário.

| Rota | Método | O que faz |
|---|---|---|
| `/install` | GET | verificações do ambiente + formulário do workspace |
| `/install/validate` | POST | valida e grava um **rascunho criptografado** em `data/installer-drafts/` |
| `/install/review` | GET | revisão com segredos **mascarados** (a senha nunca volta) |
| `/install/run` | POST (e GET) | confirma: cria empresa, proprietário e arquivo de segredos |
| `/install/cancel` | POST (e GET) | descarta o rascunho |

O fim do assistente é a tela **“Instância pronta”** (`/install/run`): ela mostra o
registro da instalação (agência, e-mail do proprietário, data e URL) e o botão
para entrar. Depois da confirmação:

- `POST` cria tudo e **redireciona** para `/install/run` — por isso o F5 não
  reenvia o formulário nem dá erro de “sessão expirada”;
- abrir `/install/run` no navegador (GET) nessa hora mostra a mesma tela de
  conclusão, sem criar nada e sem 405;
- `/install` passa a responder **410** com o resumo da instalação.

> Caiu em `/install/run` sem passar pela revisão? A tela explica o que fazer e
> devolve para `/install` — nada é criado sem o botão de confirmação.

O que ele garante:

- **Só existe enquanto não há conta.** Com qualquer usuário no banco, todas as
  rotas do instalador respondem **410** com o resumo da instalação.
- **Token obrigatório** quando `SOCIALMEDIA_INSTALL_TOKEN` está no `.env`:
  sem token (ou com token errado) a resposta é **403** — e essa tela tem um
  **campo para colar o token** (`POST /install/access`). Antes ela só mandava
  procurar no `.env`, sem saída: quem abria o endereço sem o parâmetro ficava
  preso. Sem a variável, a tela avisa em âmbar que qualquer pessoa com a URL
  pode instalar.
- **O token nunca se perde no caminho**: todo redirecionamento interno do
  assistente carrega o `?access_token=` adiante. Era o que fazia a instalação
  "voltar para o início" com 403 no meio do fluxo.
- **Versão visível**: o rodapé do instalador mostra `v1.10` — serve para saber,
  sem adivinhar, se o arquivo enviado ao servidor é o pacote novo.
- **Nada gravado antes da confirmação.** O que fica em disco entre as telas é um
  rascunho JSON em `data/installer-drafts/` (0600, validade de 30 min). A senha
  já vai como hash — nunca em texto.
- **Senha**: mínimo de 8 caracteres, recusa as óbvias (`12345678`, `senha123`,
  `instagram`…) e a senha igual ao e-mail. Hash com **Argon2id** (ou
  `PASSWORD_DEFAULT` onde não houver).
- **URL pública**: aceita subpasta (`https://dominio/edijalmemoura/socialai`),
  exige HTTPS (HTTP só em `localhost`), recusa credenciais, query e `..`.
  É essa URL que define o callback da Meta.
- **Verificações de ambiente**: PHP ≥ 8.0, extensões `pdo_sqlite`, `mbstring`,
  `json` e `openssl`, escrita **real** na pasta de dados (cria e apaga um
  arquivo de teste), HTTPS e se há token configurado.
- **Segredos no servidor**: o `data/installer.env` sai com `0600` e guarda o
  `SECRET_KEY`, a origem pública e `COOKIE_SECURE`. Como a precedência é
  **ambiente do servidor > `.env` > `installer.env`**, o `.env` continua
  mandando — e reiniciar o servidor não perde nada.
- Páginas do instalador saem com `Cache-Control: private, no-store` e
  `X-Robots-Tag: noindex, nofollow`.

> **Nunca troque o `SECRET_KEY` depois de instalar:** ele assina as URLs de
> mídia enviadas à Meta. Já `META_TOKEN_ENCRYPTION_KEY`, se mudar, torna
> ilegíveis os tokens das Páginas guardados no banco.

### Alternativa: sem rewrite na raiz

Se o servidor não honrar o `.htaccess` da raiz (raro no cPanel), crie
`public_html/edijalmemoura/socialai/index.php` apenas com:

```php
<?php require __DIR__ . '/public/index.php';
```

O `SOCIALMEDIA_BASE_PATH` continua mandando no prefixo das URLs.

## Estrutura

```
php/
├── public/            ← única pasta exposta pelo servidor
│   ├── index.php      ← front controller
│   ├── .htaccess      ← rewrite portátil (RewriteBase /)
│   └── assets/        ← CSS/JS compartilhados com a versão Python
├── app/
│   ├── Application.php      ← monta rotas, banco, sessão
│   ├── Http/                ← Request, Response, Router
│   ├── Support/             ← Config, EnvFile, Session, View, Upload, Modules
│   ├── Database/            ← conexão SQLite + esquema versionado
│   ├── Installer/           ← regras de instalação (espelham o Python)
│   ├── Auth/                ← login, trava de tentativas, rehash
│   ├── Clients/             ← regras dos clientes (multi-tenant, cores, arquivos)
│   ├── Controllers/         ← instalador, autenticação, dashboard, clientes
│   └── views/               ← templates PHP com escape obrigatório
├── .htaccess          ← raiz: manda para public/ e bloqueia app/, data/, tests/
├── data/              ← SQLite, .env gerado e rascunhos (conteúdo ignorado no Git;
│                        o .htaccess que nega acesso é versionado)
└── tests/             ← suíte que roda em PHP 8.3 real (php-wasm)
```

## Módulos

### Clientes (pronto)

Portfólio de marcas do workspace, com o mesmo modelo de dados da versão Python.

| Rota | Método | O que faz | Quem pode |
|---|---|---|---|
| `/clients` | GET | grade de clientes com busca instantânea | todos |
| `/clients/new` | GET/POST | cadastro (negócio + canais) | owner, admin, editor |
| `/clients/{id}` | GET/POST | perfil: dados, identidade visual, referências | ver: todos · editar: owner/admin/editor |
| `/clients/{id}/delete` | POST | exclui cliente, logo e referências | owner, admin |
| `/clients/{id}/logo` | POST | envia/substitui o logotipo | owner, admin, editor |
| `/clients/{id}/assets` | POST | adiciona imagem de referência | owner, admin, editor |
| `/clients/{id}/assets/{a}/delete` | POST | remove uma referência | owner, admin, editor |
| `/clients/file?file=…` | GET | serve logo/referência **só da própria empresa** | todos |

Regras que valem a pena saber:

- Toda consulta filtra por `company_id`: id de outro workspace responde 404,
  sem revelar que existe.
- Cores aceitam apenas `#rrggbb`; valor inválido cai no padrão da marca
  (`#3158d8`, `#f57a45`, `#16a68a`).
- Upload aceita PNG/JPG/WEBP até 8 MB e valida a **assinatura dos bytes** —
  renomear um `.php` para `.png` não passa. O nome salvo é gerado pelo sistema.
- Excluir o cliente remove em cascata identidade visual e referências, e apaga
  os arquivos do disco.
- Cada escrita (criar, editar, excluir, upload) deixa evento no `audit_log`,
  visível no dashboard.

### Planejamento (pronto)

Calendário editorial por cliente: a IA lê o perfil e a identidade visual da marca
e devolve as publicações do período, com tema, objetivo, legenda, CTA e briefing
visual.

| Rota | Método | O que faz | Quem pode |
|---|---|---|---|
| `/planner` | GET | formulário de geração + lista de calendários | todos |
| `/planner/generate` | POST | cria o calendário (IA ou rascunho local) | owner, admin, editor |
| `/planner/{id}` | GET | calendário: fatos, grade semanal e publicações | todos |
| `/planner/{id}/production` | POST | envia plano e publicações para produção | owner, admin, editor |
| `/planner/{id}/delete` | POST | exclui o calendário e as publicações | owner, admin |
| `/planner/posts/{id}/edit` | GET/POST | edita uma publicação | ver: todos · editar: owner/admin/editor |
| `/planner/posts/{id}/duplicate` | POST | duplica a publicação ao fim do plano | owner, admin, editor |
| `/planner/posts/{id}/delete` | POST | remove a publicação | owner, admin, editor |

Regras que valem a pena saber:

- **Sem `OPENAI_API_KEY` o planejamento continua funcionando**: ele cria um
  *rascunho local* marcado como tal (`ai_model = local-draft`, 0 tokens) e a tela
  diz "Rascunho local (sem IA)". O produto nunca apresenta texto de template como
  se fosse IA.
- Com chave, a chamada usa o mesmo contrato da versão Python (JSON com os 11
  campos por post, `temperature 0.7`, `max_tokens 10000`) e o consumo fica em
  `ai_generations`. `OPENAI_ENDPOINT` permite apontar para Azure ou um proxy.
- **Nada entra no banco sem validação**: quantidade exata de posts, datas dentro
  do período (inclusivo), redes apenas as escolhidas, campos essenciais
  preenchidos. Resposta fora disso vira mensagem tratada, nunca erro 500.
- A quantidade de publicações é limitada a 45 por período (7, 15 ou 30 dias).
- O conteúdo gerado é tratado como **não confiável** e escapado na tela.
- Toda consulta filtra por `company_id`: calendário de outra agência responde 404.
- Excluir o calendário remove as publicações em cascata; duplicar soma 1 ao alvo
  do plano, remover subtrai 1 (nunca abaixo de zero).
- Escritas deixam evento no `audit_log` (`planner.created`, `planner.production`,
  `planner.deleted`).

### Estúdio (pronto)

Um assunto vira arte pronta: texto, imagem de fundo, ajuste na prancheta e
arquivo final para publicar.

| Rota | Método | O que faz | Quem pode |
|---|---|---|---|
| `/studio` | GET | formulário de criação + galeria de artes | todos |
| `/studio/generate` | POST | cria a arte (IA ou rascunho local) | owner, admin, editor |
| `/studio/posts/{id}` | GET | editor com prancheta, controles e versões | todos |
| `/studio/posts/{id}/save` | POST | salva texto, layout e cor numa nova versão | owner, admin, editor |
| `/studio/posts/{id}/image` | POST | gera a imagem de fundo com IA | owner, admin, editor |
| `/studio/posts/{id}/image/upload` | POST | envia sua imagem (ajustada ao formato) | owner, admin, editor |
| `/studio/posts/{id}/export` | POST | recebe o PNG/JPG renderizado e libera o download | owner, admin, editor |
| `/studio/posts/{id}/download` | GET | baixa a arte exportada | todos |
| `/studio/posts/{id}/variation` | POST | cria uma versão criativa alternativa | owner, admin, editor |
| `/studio/posts/{id}/versions/{v}/restore` | POST | restaura uma versão anterior | owner, admin, editor |
| `/studio/posts/{id}/delete` | POST | exclui a arte, as versões e os arquivos | owner, admin, editor |
| `/studio/files?file=…` | GET | serve imagem/exportação **só da própria empresa** | todos |

Sete formatos com as mesmas medidas do produto Python: post quadrado (1080×1080),
post vertical e anúncio (1080×1350), stories (1080×1920), carrossel (1080×1350),
banner (1200×628) e capa (1640×624).

Regras que valem a pena saber:

- **A prancheta desenha no navegador**, não no servidor: título, subtítulo, CTA e
  assinatura da marca seguem um layout JSON validado no PHP (quatro elementos,
  coordenadas dentro do canvas, cores `#rrggbb`). Sem biblioteca gráfica no
  servidor — funciona em qualquer cPanel.
- A exportação manda o PNG/JPG renderizado de volta ao PHP, que confere a
  assinatura dos bytes, grava o arquivo e libera o download nomeado
  (`socialmedia-ia-{id}.png`).
- **Sem `OPENAI_API_KEY`** o estúdio cria um *rascunho local* marcado como tal e
  deixa o botão de imagem desabilitado; enviar a própria imagem funciona.
- Com chave: texto pelo Chat Completions e imagem pelo endpoint de imagens
  (`OPENAI_IMAGE_MODEL`, padrão `gpt-image-2`). O consumo entra em
  `ai_generations` (`studio_copy`, `studio_image`, `studio_variation`).
- **Qual chave usar**: `OPENAI_API_KEY` aceita uma chave de *service account*
  (`sk-svcacct-…`), que é a certa para servidor — ela pertence ao projeto e não
  morre quando alguém sai da equipe. Chave de usuário (`sk-proj-…`) funciona,
  mas cai junto com o acesso da pessoa; chave de organização (`sk-admin-…`)
  **não** serve para chamar modelo. Recomendado: um projeto só para este
  produto, permissão **Restricted** (só Chat Completions + Images, escrita) e
  um limite de gasto no projeto.
- **Modelo desligado**: se a OpenAI aposentar o modelo, a geração falha com
  HTTP 404 e a tela mostra o erro citando o modelo e mandando ajustar a
  variável — não é preciso mexer no código. Os padrões atuais são
  `gpt-6-luna` (texto) e `gpt-image-2` (imagem); `gpt-image-1`, que era o
  padrão antigo, foi desligado em 23/10/2026 e não funciona mais.
- **Por que `reasoning_effort: none`**: os modelos atuais de texto são de
  raciocínio e recusam `max_tokens` e recusam `temperature` com raciocínio
  ligado. A chamada usa `max_completion_tokens` e o esforço `none`, que é o
  que mantém temperatura, custo e latência previsíveis para este uso.
- **Cada ação vira versão**: gerar, editar, trocar imagem, exportar e restaurar
  guardam uma cópia do estado — dá para voltar atrás sem perder trabalho.
- A imagem é sempre reenquadrada para o formato (cobre e corta o excesso,
  centralizada) e validada pela assinatura dos bytes; limite de 8 MB.
- Conteúdo da IA é entrada não confiável: escapado na tela e limitado no layout.
- Isolamento por `company_id` em tudo, inclusive no arquivo servido; a exclusão
  remove arte, versões em cascata e os arquivos do disco.

### Aprovações (pronto)

O conteúdo sai da agência, é revisado pelo cliente e volta com histórico. Cada
envio é uma **fotografia**: o que o cliente aprovou continua sendo exatamente
aquilo, mesmo que a arte mude depois no estúdio.

**Agencia** (menu lateral → Aprovações):

| Rota | Método | O que faz | Quem pode |
|---|---|---|---|
| `/approvals` | GET | fila de revisões, conteúdos disponíveis e acessos do portal | todos |
| `/approvals` | POST | envia arte exportada ou pauta para o cliente | owner, admin, editor |
| `/approvals/{id}` | GET | fotografia enviada + histórico + comentários | todos |
| `/approvals/{id}/comment` | POST | comenta (com imagem opcional) e avisa o cliente | owner, admin, editor |
| `/approvals/{id}/cancel` | POST | cancela a revisão e libera o conteúdo | owner, admin, editor |
| `/approvals/{id}/media/{arquivo}` | GET | serve a arte ou um anexo **daquela revisão** | todos |
| `/approvals/portal-users` | POST | cria acesso do cliente ao portal | owner, admin |
| `/approvals/portal-users/{id}/toggle` | POST | pausa/reativa o acesso | owner, admin |
| `/approvals/notifications/read` | POST | marca os avisos da equipe como lidos | todos |

**Portal do cliente** (endereço separado, `/portal`):

| Rota | Método | O que faz |
|---|---|---|
| `/portal/login` | GET/POST | entrada do cliente (e-mail e senha próprios) |
| `/portal/logout` | POST | sai do portal |
| `/portal/approvals` | GET | meus conteúdos, pendentes primeiro |
| `/portal/approvals/{id}` | GET | conteúdo aberto, histórico e comentários |
| `/portal/approvals/{id}/respond` | POST | aprova, pede alterações ou rejeita |
| `/portal/approvals/{id}/comment` | POST | comenta (com imagem opcional) |
| `/portal/approvals/{id}/media/{arquivo}` | GET | vê a arte e os anexos da revisão |
| `/portal/notifications/read` | POST | marca os avisos do cliente como lidos |

Regras que valem a pena saber:

- **Fotografia, não link vivo**: no envio, o conteúdo é congelado em
  `approvals.snapshot_json` (arte: formato, medidas, texto, imagem e arquivo
  exportado; pauta: rede, data, objetivo, texto, legenda, CTA e briefing). O
  cliente revisa o que foi enviado, não o que o estúdio tem agora.
- **Uma pendência por conteúdo**, garantida por índice único parcial: dois
  cliques ao mesmo tempo não criam duas revisões. Enviar de novo um conteúdo já
  pendente responde com "Este conteúdo já está aguardando aprovação."
- **Ciclos**: responder encerra o ciclo; um novo envio cria o ciclo 2, 3… com o
  histórico anterior intacto (é o que torna a revisão auditável).
- Só entra em revisão **arte exportada** (`status='exported'` com arquivo) ou
  pauta do planejamento. Rascunho do estúdio não aparece na lista.
- O cliente decide **uma vez**: responder de novo devolve **409** em vez de
  sobrescrever. Pedir alterações exige texto ou imagem anexada.
- **Sessões separadas**: o portal usa `portal_user_id`, o painel usa `user_id`.
  Entrar como cliente não abre a agência; entrar na agência encerra a sessão do
  portal no mesmo navegador. Desativar a conta derruba o acesso na hora, mesmo
  com a sessão aberta.
- **Avisos dentro do produto** (não por e-mail, que cPanel compartilhado não
  entrega): a equipe recebe "Retorno do cliente" e "Novo comentário do cliente";
  o cliente recebe "Novo conteúdo para revisão" e "Novo comentário da agência".
- Entrada do portal tem trava de **10 tentativas por 5 minutos**; a mensagem é
  sempre a mesma para e-mail inexistente e senha errada.
- Mídia só é servida se o arquivo estiver na fotografia daquela revisão ou for
  anexo de um comentário dela, sempre no escopo da empresa (agência) ou da
  empresa + cliente (portal), com `Cache-Control: private, no-store`.
- Escritas deixam evento em `approval_events` e rastro em `audit_log`
  (`approval.sent`, `approval.cancelled`, `portal.user_created`).

O cliente entra por `https://seu-dominio/.../socialai/portal/login` — mande esse
endereço junto com o e-mail e a senha temporária. Ele nunca vê o painel da
agência, nem outros clientes.

### Feed (pronto)

A grade 3×3 do Instagram montada com o que a agência já produziu — para ver a
sequência como o seguidor veria antes de mandar para aprovação.

| Rota | Método | O que faz | Quem pode |
|---|---|---|---|
| `/feed` | GET | perfil da marca, grade 3×3 e fontes fora da grade | todos |
| `/feed/{cliente}/add/creative/{arte}` | POST | coloca uma arte do estúdio no fim da grade | owner, admin, editor |
| `/feed/{cliente}/add/post/{pauta}` | POST | coloca uma pauta do planejamento no fim da grade | owner, admin, editor |
| `/feed/{cliente}/remove/{item}` | POST | tira o item da prévia (o conteúdo original fica) | owner, admin, editor |
| `/feed/{cliente}/reorder` | POST | grava a nova ordem (JSON `{"order":[ids]}`) | owner, admin, editor |

Regras que valem a pena saber:

- **É prévia, não agenda**: nada é publicado nem agendado. Datas editoriais são
  recomendação e o rodapé da tela diz isso explicitamente.
- A ordem é sua, não da data: cada item tem `position`, refeita a cada
  reorganização. Arrastar só muda a tela; gravar é um clique em "Salvar ordem".
- **Reordenar é tudo ou nada**: a lista enviada precisa ser exatamente a lista
  atual. Se outra aba adicionou/removeu algo, a resposta é **409** com "atualize
  a página" — nunca embaralha o que outra pessoa mexeu.
- Arte e pauta convivem na mesma grade com o mesmo formato: arte mostra a imagem
  exportada (ou o rascunho com selo), pauta mostra tema, rede e briefing no bloco
  de texto.
- **Excluir a origem remove o item** (cascata): a prévia nunca aponta para um
  arquivo que não existe mais. Remover da grade, por outro lado, não exclui o
  conteúdo — ele volta para a lista de fontes.
- O mesmo conteúdo não entra duas vezes (índice único por arte/pauta na grade),
  nem em marcas diferentes: a checagem é por empresa + cliente.
- Escritas deixam rastro em `audit_log` (`feed.added`, `feed.removed`,
  `feed.reordered`).

### Relatórios (pronto)

O que a agência **fez** no período, contado a partir dos registros do próprio
produto — e nada além disso.

| Rota | Método | O que faz | Quem pode |
|---|---|---|---|
| `/reports` | GET | recorte por período, números do mês, quebras e registros | todos |
| `/reports/export.csv` | GET | o mesmo recorte em CSV para planilha | todos |

Parâmetros (todos opcionais): `start_date`, `end_date` (AAAA-MM-DD) e
`client_id`.

Regras que valem a pena saber:

- **Não existe métrica de rede aqui.** Alcance, curtidas, impressões e cliques
  só viriam de API de rede social; sem isso, o relatório não mostra — e a tela
  diz isso em um aviso fixo. Um número honesto a menos vale mais que um gráfico
  inventado.
- O recorte é por **data de registro** em UTC (quando o item entrou no produto),
  não pela data editorial da pauta. O padrão é do dia 1º do mês até hoje.
- Período máximo de **366 dias**. `fim` antes de `início` é recusado.
- Recorte inválido **não derruba a tela**: a página volta ao padrão com um aviso
  âmbar. No CSV, o mesmo recorte inválido responde **400** com o motivo em texto
  puro — planilha não deve receber um arquivo pela metade.
- `client_id` de outra empresa → **404** (a marca nem existe para você). Id
  malformado volta com "Escolha um cliente válido." e o relatório completo.
- A lista de registros mostra os **300 mais recentes** e avisa quando cortou; o
  CSV tem o mesmo limite, para tela e planilha contarem a mesma história.
- O CSV sai com `;` (padrão do Excel em português), BOM UTF-8 e apóstrofo antes
  de `=`, `+`, `-`, `@`, tabulação e retorno de carro: texto vindo do banco nunca
  vira fórmula na sua planilha.
- Dois painéis só existem aqui: **Consumo de IA** (`ai_generations` — chamadas,
  modelo e tokens por recurso; rascunho local aparece como `local-draft` com
  zero token) e o card **Na prévia do feed** (`feed_items`).
- Relatório é leitura: **nenhuma tabela nova**, nenhuma auditoria, nenhum dado
  alterado. A versão do esquema continua a mesma do feed (5).

### Meta — conexões e publicação (pronto)

O módulo que fecha o produto: conectar Páginas do Facebook e contas profissionais
do Instagram e publicar, na mão, o que o cliente aprovou. Guia completo em
[`docs/meta.md`](docs/meta.md).

| Rota | Método | O que faz | Quem pode |
|---|---|---|---|
| `/meta` | GET | painel de conexões e evidências | owner/admin |
| `/meta/connect` | POST | inicia o OAuth (state na sessão, 600 s) | owner/admin |
| `/integrations/meta/callback` | GET | troca código por token e grava as Páginas | owner/admin |
| `/meta/{id}/test` | POST | teste de leitura do Graph na Página | owner/admin |
| `/meta/{id}/disconnect` | POST | remove a Página e o token cifrado | owner/admin |
| `/meta/graph-check` | POST | handshake TLS com `graph.facebook.com` | owner/admin |
| `/meta/media/{arquivo}` | GET | imagem assinada que a Meta baixa (sem sessão) | qualquer um com assinatura |
| `/schedule` | GET/POST | agenda interna e inclusão de ciclo aprovado | todos leem; owner/admin/editor escrevem |
| `/schedule/{id}/reschedule` | POST | novo horário (UTC + fuso) | owner/admin/editor |
| `/schedule/{id}/cancel` | POST | cancela mantendo o histórico | owner/admin/editor |
| `/schedule/{id}/publish` | POST | publica **agora** na Página escolhida | owner/admin/editor |
| `/schedule/meta-attempt/{id}/reconcile` | POST | registra a conferência manual de um resultado incerto | owner/admin |

O que vale saber antes de confiar no módulo:

- **Falha fechado.** Sem `META_APP_ID`, `META_APP_SECRET`, `META_REDIRECT_URI`,
  `META_GRAPH_VERSION` e `META_TOKEN_ENCRYPTION_KEY` no `.env`, nenhuma chamada
  é feita e a tela lista o que falta. As chaves estão no `.env.example`.
- **Token cifrado em repouso** (AES-256-GCM, prefixo `v1:`) e nunca exibido.
  Trocar `META_TOKEN_ENCRYPTION_KEY` torna os tokens ilegíveis: é preciso
  reconectar as Páginas.
- **Ler o Graph ≠ poder publicar.** Cada evidência do painel diz o que provou; a
  publicação só fica verde com ID devolvido pela Meta.
- **Publicação é manual** e só depois do horário agendado. Não há robô, cron nem
  agendamento do lado da Meta — e a tela diz isso.
- **Resultado incerto é um estado de primeira classe**: 5xx, timeout ou resposta
  ilegível marcam a tentativa como `unknown`, bloqueiam nova tentativa e pedem
  conferência na conta. Tentativa parada em `publishing` por 10 min vira
  `unknown` sozinha ao abrir a agenda.
- **Facebook** publica foto (com arte aprovada) ou texto; **Instagram** passa por
  contêiner + verificação de estado + `media_publish`, com PNG convertido para
  JPEG temporário. **TikTok e LinkedIn** ficam só como registro interno da
  agenda.
- **Mídia pública assinada**: HMAC com a `SECRET_KEY`, prazo de 10 min, só
  PNG/JPG da pasta de uploads, `noindex`. A rota é pública porque quem busca é a
  Meta.
- **Reconciliação não é confirmação da API.** A conferência humana fica
  registrada e move a fila, mas o relatório continua contando apenas o que a Meta
  respondeu.
- Esquema **6**: as dez tabelas novas entram por migração aditiva; atualizar o
  pacote nunca apaga dados de uma instalação em uso.

## Subpasta: como é resolvido

O `Request::resolvePaths()` cobre os casos que aparecem em cPanel:

| Servidor entrega | Resultado |
| --- | --- |
| `REQUEST_URI=/edijalmemoura/socialai/install` | prefixo `/edijalmemoura/socialai`, rota `/install` |
| `SCRIPT_NAME=/.../index.php` + `PATH_INFO=/install` | usa o `PATH_INFO` |
| Só `PATH_INFO=/install` | usa o prefixo do script |
| `SOCIALMEDIA_BASE_PATH` declarado | tem prioridade sobre a detecção |

Com isso, `url()`, o cookie de sessão, o CSRF e os redirecionamentos saem
sempre com o prefixo — inclusive quando o servidor não anuncia nada.

## Testes

A suíte roda **PHP 8.3 de verdade** (WebAssembly), sem precisar de PHP
instalado na máquina:

```sh
cd php
npm install        # @php-wasm/universal + @php-wasm/node (só para testes)
npm test           # parse de todos os arquivos + 895 verificações funcionais
```

Cobre: normalização de subpasta, `.env`, detecção de caminho, token do
instalador, CSRF, validação de formulário, regras de URL pública (com
subpasta e rejeições), instalação completa, hash da senha, permissão 0600 do
arquivo de segredos, login, logout, dashboard, 404/405, isolamento entre
instâncias e o módulo de clientes (cadastro, edição, cores, upload validado
por assinatura, permissões por papel, exclusão em cascata), planejamento, estúdio
e aprovações (envio com fotografia, ciclos, decisão do cliente, 409 em resposta
dupla, anexos, contas do portal, sessões separadas, mídia restrita, migração
aditiva sobre banco antigo), feed (grade 3×3, fontes, arrastar com 409 quando a
lista muda, remoção sem excluir o original, cascata ao excluir a arte),
relatórios (recorte de período com limite de 366 dias, contagem por registro,
isolamento por empresa, CSV com BOM e proteção contra fórmula, limite de 300
linhas e migração sem tabela nova) e Meta (configuração que falha fechado,
`state` de 600 s consumido uma vez, callback com subpasta, permissões guardadas
por conexão, token cifrado, URL de mídia assinada servida de verdade, agenda com
fuso, publicação real de foto/texto no Facebook e de contêiner + `media_publish`
no Instagram **contra um Graph simulado**, erro 5xx virando resultado incerto,
reconciliação manual com nota mínima, prazo de token, desconexão apagando o token
e preservando o histórico).

O servidor falso do Graph (`tests/fake-graph.mjs`) é o que permite testar
publicação de verdade sem internet: a suíte sobe o processo, escreve o endereço
em `tests/.grafo-falso` e aponta `META_GRAPH_ENDPOINT` para ele. Em produção essa
variável fica vazia.

Para exercitar o caminho HTTP completo (cookies, redirecionamentos, HTML):

```sh
node tests/serve.mjs 8099 /edijalmemoura/socialai
```

## Dados e backup

| Arquivo | Permissão | Backup |
| --- | --- | --- |
| `data/socialmedia.sqlite` | 0600 | sim (contém tudo) |
| `data/installer.env` | 0600 | sim (SECRET_KEY e segredos) |
| `.env` | 0600 | sim |

Sem `SECRET_KEY` persistente a sessão não sobrevive a reinícios; sem
`META_TOKEN_ENCRYPTION_KEY` os tokens da Meta ficam ilegíveis. Guarde os dois.

## Diferenças em relação à versão Python (por enquanto)

- Todos os módulos do produto estão portados; não há mais "EM BREVE" no painel.
- A publicação automática por agendador continua fora de escopo nas duas
  versões: publicar é uma ação humana em horário vencido.
- Instalação automática por variáveis (`SOCIALMEDIA_AUTO_INSTALL`) entra junto
  com o módulo de configurações.
- O `requirements.txt`/Docker continuam válidos para a versão Python, que
  permanece na raiz do repositório e não foi alterada.
