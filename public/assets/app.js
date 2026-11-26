/**
 * Interações das telas (JavaScript puro, sem framework).
 *
 * O PHP monta as páginas; este arquivo só cuida do que precisa acontecer
 * no navegador: filtros instantâneos, comboboxes, modais, avisos etc.
 * Cada bloco procura seus elementos pelo atributo data-* e não faz nada
 * se a página atual não tiver aquele componente.
 */
(function () {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  const escapeHtml = (s) => String(s).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  }[c]));

  const normalizar = (s) => String(s).toLowerCase().trim();

  const lerJson = (el) => {
    try { return JSON.parse(el?.textContent || 'null'); } catch { return null; }
  };

  const icon = (name, size = 14, cls = '') =>
    `<i data-lucide="${name}" width="${size}" height="${size}" class="shrink-0 ${cls}" aria-hidden="true"></i>`;

  const desenharIcones = () => window.lucide?.createIcons();

  // ─── Avisos (toasts) ───────────────────────────────────────────────────────

  function ativarToast(el) {
    const fechar = () => el.remove();
    el.querySelector('[data-toast-close]')?.addEventListener('click', fechar);
    setTimeout(fechar, 5000);
  }

  function mostrarErro(mensagem) {
    const tpl = $('#toast-template');
    const container = $('#toasts');
    if (!tpl || !container) return alert(mensagem);
    const el = tpl.content.firstElementChild.cloneNode(true);
    el.querySelector('[data-toast-message]').textContent = mensagem;
    container.innerHTML = '';
    container.appendChild(el);
    ativarToast(el);
    desenharIcones();
  }

  $$('[data-toast]').forEach(ativarToast);

  // ─── Botões com "carregando" ao enviar formulário ─────────────────────────

  document.addEventListener('submit', (e) => {
    if (e.defaultPrevented) return;
    const form = e.target;
    const botoes = [
      ...$$('[data-loading]', form),
      ...(form.id ? $$(`[data-loading][form="${form.id}"]`) : []),
    ];
    // Espera o restante dos handlers; se nenhum cancelou o envio, mostra o spinner
    setTimeout(() => {
      botoes.forEach((b) => {
        b.disabled = true;
        b.insertAdjacentHTML('afterbegin', '<span class="spinner"></span>');
      });
    }, 0);
  });

  // Ao voltar pelo histórico (cache do navegador), reativa os botões
  window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    $$('[data-loading]').forEach((b) => {
      b.disabled = false;
      b.querySelector('.spinner')?.remove();
    });
  });

  // ─── Botão "voltar" ────────────────────────────────────────────────────────

  $$('[data-back]').forEach((link) => {
    link.addEventListener('click', (e) => {
      const veioDoApp = document.referrer && new URL(document.referrer).origin === location.origin;
      if (veioDoApp && history.length > 1) {
        e.preventDefault();
        history.back();
      }
    });
  });

  // ─── Linhas de tabela clicáveis ────────────────────────────────────────────

  $$('tr[data-href]').forEach((tr) => {
    tr.addEventListener('click', (e) => {
      if (e.target.closest('a, button, form')) return;
      location.href = tr.dataset.href;
    });
  });

  // ─── Mostrar / ocultar senha ───────────────────────────────────────────────

  $$('[data-toggle-password]').forEach((btn) => {
    const input = $(btn.dataset.togglePassword);
    btn.addEventListener('click', () => {
      const mostrar = input.type === 'password';
      input.type = mostrar ? 'text' : 'password';
      btn.querySelector('[data-show]').classList.toggle('hidden', mostrar);
      btn.querySelector('[data-hide]').classList.toggle('hidden', !mostrar);
    });
  });

  // ─── Modal de confirmação ──────────────────────────────────────────────────
  // <form data-confirm data-confirm-title="..." data-confirm-message="..." data-confirm-label="..." data-confirm-danger>

  (function confirmacao() {
    const dialog = $('#confirm-dialog');
    if (!dialog) return;
    let formPendente = null;

    const fechar = () => {
      dialog.classList.add('hidden');
      dialog.classList.remove('flex');
      document.body.style.overflow = '';
      formPendente = null;
    };

    $$('[data-confirm-cancel]', dialog).forEach((el) => el.addEventListener('click', fechar));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') fechar(); });

    $('[data-confirm-ok]', dialog).addEventListener('click', () => {
      const form = formPendente;
      fechar();
      if (form) {
        form.dataset.confirmado = '1';
        form.requestSubmit();
      }
    });

    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (!form.matches('[data-confirm]') || form.dataset.confirmado) return;
      e.preventDefault();
      formPendente = form;

      const d = form.dataset;
      $('[data-confirm-title]', dialog).textContent = d.confirmTitle || 'Confirmar ação';
      $('[data-confirm-message]', dialog).textContent = d.confirmMessage || '';
      const ok = $('[data-confirm-ok]', dialog);
      ok.textContent = d.confirmLabel || 'Confirmar';
      ok.classList.toggle('bg-status-red-dot', 'confirmDanger' in d);
      ok.classList.toggle('bg-ink', !('confirmDanger' in d));

      dialog.classList.remove('hidden');
      dialog.classList.add('flex');
      document.body.style.overflow = 'hidden';
      ok.focus();
    }, true);
  })();

  // ─── Filtro de tabela (busca por nome + chips de status) ───────────────────

  function filtroDeTabela(root) {
    const busca = $('[data-busca]', root);
    const chips = $$('[data-filtro-status]', root);
    const limpar = $('[data-limpar-filtros]', root);
    const linhas = $$('[data-linha]', root);
    const vazio = $('[data-vazio]', root);
    const contador = $('[data-contador]', root);
    const statusAtivos = new Set();

    const aplicar = () => {
      const q = normalizar(busca?.value || '');
      let visiveis = 0;

      linhas.forEach((tr) => {
        const okNome = !q || tr.dataset.nome.includes(q);
        const okStatus = !statusAtivos.size || statusAtivos.has(tr.dataset.status);
        const mostrar = okNome && okStatus;
        tr.classList.toggle('hidden', !mostrar);
        if (mostrar) visiveis++;
      });

      if (contador) {
        contador.textContent = `${visiveis} ${visiveis === 1 ? contador.dataset.singular : contador.dataset.plural}`;
      }
      if (vazio) {
        vazio.classList.toggle('hidden', visiveis > 0);
        const msg = $('[data-vazio-filtro]', vazio);
        const filtrando = q || statusAtivos.size;
        msg.textContent = filtrando ? msg.dataset.vazioFiltro : msg.dataset.vazioGeral;
      }
      limpar?.classList.toggle('hidden', !statusAtivos.size);
    };

    chips.forEach((chip) => {
      chip.addEventListener('click', () => {
        const desc = chip.dataset.filtroStatus;
        const ativo = !statusAtivos.has(desc);
        ativo ? statusAtivos.add(desc) : statusAtivos.delete(desc);
        chip.classList.remove(...(ativo ? chip.dataset.classesInativo : chip.dataset.classesAtivo).split(/\s+/));
        chip.classList.add(...(ativo ? chip.dataset.classesAtivo : chip.dataset.classesInativo).split(/\s+/));
        aplicar();
      });
    });

    limpar?.addEventListener('click', () => {
      statusAtivos.clear();
      chips.forEach((chip) => {
        chip.classList.remove(...chip.dataset.classesAtivo.split(/\s+/));
        chip.classList.add(...chip.dataset.classesInativo.split(/\s+/));
      });
      aplicar();
    });

    busca?.addEventListener('input', aplicar);
  }

  $$('[data-lista-pessoas], [data-lista-atividades]').forEach(filtroDeTabela);

  // ─── Combobox de bairro (Cadastro) ─────────────────────────────────────────

  $$('[data-bairro-combobox]').forEach((root) => {
    const bairros = lerJson($('[data-options]', root)) || [];
    const valor = $('[data-valor]', root);
    const busca = $('[data-busca]', root);
    const lista = $('[data-list]', root);
    const dropdown = $('[data-dropdown]', root);
    const selecionado = $('[data-selecionado]', root);
    const buscaWrap = $('[data-busca-wrap]', root);
    const novoWrap = $('[data-novo-wrap]', root);
    const novo = $('[data-novo]', root);
    const criarLabel = $('[data-criar-label]', root);
    let cursor = -1;
    let filtrados = bairros;

    const mostrar = (el, sim, display = 'block') => {
      el.classList.toggle('hidden', !sim);
      if (display === 'flex') el.classList.toggle('flex', sim);
    };

    const estado = () => {
      const atual = bairros.find((b) => String(b.id) === valor.value);
      const criando = !atual && (novo.value.trim() !== '' || root.dataset.criando === '1');
      mostrar(selecionado, !!atual, 'flex');
      mostrar(buscaWrap, !atual && !criando);
      mostrar(novoWrap, criando);
      if (atual) $('[data-selecionado-nome]', root).textContent = atual.nome;
    };

    const abrir = (sim) => {
      dropdown.classList.toggle('hidden', !sim);
      if (!sim) cursor = -1;
    };

    const renderLista = () => {
      const q = normalizar(busca.value);
      filtrados = q ? bairros.filter((b) => normalizar(b.nome).includes(q)) : bairros;
      lista.innerHTML = filtrados.length
        ? filtrados.map((b, i) => `<li data-i="${i}" class="px-3 py-2 text-[13px] cursor-pointer transition-fast ${
            i === cursor ? 'bg-app text-ink font-medium' : 'text-ink-muted hover:bg-app'}">${escapeHtml(b.nome)}</li>`).join('')
        : '<li class="px-3 py-2.5 text-[12px] text-ink-hint text-center">Nenhum bairro encontrado</li>';
      criarLabel.textContent = 'Cadastrar novo bairro' + (busca.value.trim() ? `: "${busca.value.trim()}"` : '');
      lista.children[cursor]?.scrollIntoView({ block: 'nearest' });
    };

    const selecionar = (b) => {
      valor.value = b.id;
      novo.value = '';
      root.dataset.criando = '0';
      busca.value = '';
      abrir(false);
      estado();
    };

    busca.addEventListener('focus', () => { renderLista(); abrir(true); });
    busca.addEventListener('input', () => { cursor = -1; renderLista(); abrir(true); });
    busca.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        abrir(true);
        cursor = e.key === 'ArrowDown' ? Math.min(cursor + 1, filtrados.length - 1) : Math.max(cursor - 1, 0);
        renderLista();
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (filtrados[cursor]) selecionar(filtrados[cursor]);
      } else if (e.key === 'Escape') {
        abrir(false);
        busca.value = '';
      }
    });

    lista.addEventListener('mousedown', (e) => {
      const li = e.target.closest('li[data-i]');
      if (li) { e.preventDefault(); selecionar(filtrados[+li.dataset.i]); }
    });
    lista.addEventListener('mouseover', (e) => {
      const li = e.target.closest('li[data-i]');
      if (li && +li.dataset.i !== cursor) { cursor = +li.dataset.i; renderLista(); }
    });

    $('[data-criar]', root).addEventListener('mousedown', (e) => {
      e.preventDefault();
      valor.value = '';
      novo.value = busca.value.trim();
      busca.value = '';
      root.dataset.criando = '1';
      abrir(false);
      estado();
      novo.focus();
    });

    $('[data-cancelar-novo]', root).addEventListener('click', () => {
      novo.value = '';
      root.dataset.criando = '0';
      estado();
      busca.focus();
    });

    $('[data-limpar]', root).addEventListener('click', () => {
      valor.value = '';
      estado();
      busca.focus();
    });

    document.addEventListener('mousedown', (e) => {
      if (!root.contains(e.target)) { abrir(false); busca.value = ''; }
    });

    estado();
  });

  // ─── Combobox de atividades (múltipla escolha) ─────────────────────────────

  $$('[data-atividades-combobox]').forEach((root) => {
    const opcoes = lerJson($('[data-options]', root)) || [];
    let selecionadas = (lerJson($('[data-selected]', root)) || []).map(Number);
    const nomeCampo = root.dataset.name;
    const input = $('[data-input]', root);
    const dropdown = $('[data-dropdown]', root);
    const lista = $('[data-list]', root);
    const tags = $('[data-tags]', root);
    const hidden = $('[data-hidden]', root);
    let cursor = -1;
    let disponiveis = [];

    const abrir = (sim) => {
      dropdown.classList.toggle('hidden', !sim);
      $('[data-toggle] svg', root)?.classList.toggle('rotate-180', sim);
      if (!sim) cursor = -1;
      if (sim) renderLista();
    };

    const renderLista = () => {
      const q = normalizar(input.value);
      disponiveis = opcoes.filter((a) => !selecionadas.includes(a.id) && (!q || normalizar(a.descricao).includes(q)));

      if (!disponiveis.length) {
        const msg = !opcoes.length
          ? 'Nenhuma atividade cadastrada no sistema.'
          : q ? 'Nenhuma atividade encontrada para esta busca.'
            : 'Todas as atividades disponíveis já foram selecionadas.';
        lista.innerHTML = `<li class="px-3.5 py-3 text-[12px] text-ink-hint text-center">${msg}</li>`;
        return;
      }

      lista.innerHTML = disponiveis.map((a, i) => `
        <li data-i="${i}" class="flex items-center justify-between px-3.5 py-2 text-[13px] cursor-pointer transition-fast ${
          i === cursor ? 'bg-app text-ink font-semibold' : 'text-ink-muted hover:bg-app'}">
          <span>${escapeHtml(a.descricao)}</span>
          <span class="text-[11px] text-ink-hint font-normal">Clique para adicionar</span>
        </li>`).join('');
      lista.children[cursor]?.scrollIntoView({ block: 'nearest' });
    };

    const renderTags = () => {
      const itens = selecionadas.map((id) => opcoes.find((a) => a.id === id)).filter(Boolean);
      tags.classList.toggle('hidden', !itens.length);
      tags.classList.toggle('flex', itens.length > 0);
      tags.innerHTML = itens.map((a) => `
        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-ink text-white text-[12px] font-medium transition-fast">
          <span>${escapeHtml(a.descricao)}</span>
          <button type="button" data-remover="${a.id}" title="Remover ${escapeHtml(a.descricao)}" class="hover:bg-white/20 p-0.5 rounded-full transition-fast -mr-1">
            ${icon('x', 12)}
          </button>
        </span>`).join('') + (itens.length > 1
          ? '<button type="button" data-limpar-todas class="text-[11px] font-medium text-ink-hint hover:text-status-red-dot transition-fast px-2 py-0.5">Limpar todas</button>'
          : '');

      hidden.innerHTML = selecionadas
        .map((id) => `<input type="hidden" name="${escapeHtml(nomeCampo)}" value="${id}">`).join('');
      input.placeholder = itens.length ? 'Adicionar mais atividades…' : 'Buscar atividade para adicionar…';
      desenharIcones();
    };

    const atualizar = () => { renderTags(); if (!dropdown.classList.contains('hidden')) renderLista(); };

    const adicionar = (id) => {
      if (!selecionadas.includes(id)) selecionadas.push(id);
      input.value = '';
      cursor = -1;
      atualizar();
      input.focus();
    };

    input.addEventListener('focus', () => abrir(true));
    input.addEventListener('input', () => { cursor = -1; abrir(true); });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (dropdown.classList.contains('hidden')) return abrir(true);
        cursor = e.key === 'ArrowDown' ? Math.min(cursor + 1, disponiveis.length - 1) : Math.max(cursor - 1, 0);
        renderLista();
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (disponiveis[cursor]) adicionar(disponiveis[cursor].id);
      } else if (e.key === 'Backspace' && !input.value && selecionadas.length) {
        selecionadas.pop();
        atualizar();
      } else if (e.key === 'Escape') {
        abrir(false);
      }
    });

    $('[data-toggle]', root).addEventListener('click', () => abrir(dropdown.classList.contains('hidden')));

    lista.addEventListener('mousedown', (e) => {
      const li = e.target.closest('li[data-i]');
      if (li) { e.preventDefault(); adicionar(disponiveis[+li.dataset.i].id); }
    });
    lista.addEventListener('mouseover', (e) => {
      const li = e.target.closest('li[data-i]');
      if (li && +li.dataset.i !== cursor) { cursor = +li.dataset.i; renderLista(); }
    });

    tags.addEventListener('click', (e) => {
      const rem = e.target.closest('[data-remover]');
      if (rem) {
        selecionadas = selecionadas.filter((id) => id !== +rem.dataset.remover);
        atualizar();
      } else if (e.target.closest('[data-limpar-todas]')) {
        selecionadas = [];
        atualizar();
      }
    });

    document.addEventListener('mousedown', (e) => { if (!root.contains(e.target)) abrir(false); });

    renderTags();
  });

  // ─── Máscara de telefone: (47) 99812-3344 / (47) 3521-8899 ─────────────────

  const mascaraTelefone = (valor) => {
    const d = valor.replace(/\D/g, '').slice(0, 11);
    if (d.length <= 2) return d.length ? `(${d}` : '';
    if (d.length <= 6) return `(${d.slice(0, 2)}) ${d.slice(2)}`;
    if (d.length <= 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`;
    return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`;
  };

  document.addEventListener('input', (e) => {
    if (!e.target.matches('input[type="tel"]')) return;
    const apagando = e.inputType?.startsWith('delete');
    if (!apagando) e.target.value = mascaraTelefone(e.target.value);
  });
  $$('input[type="tel"]').forEach((el) => { if (el.value) el.value = mascaraTelefone(el.value); });

  // ─── Telefones do cadastro (adicionar / remover) ───────────────────────────

  $$('[data-contatos]').forEach((root) => {
    const lista = $('[data-contatos-lista]', root);
    const tpl = $('[data-contato-template]', root);

    // Renumera títulos e nomes dos campos (contatos[0][numero], contatos[1][numero]...)
    const renumerar = () => {
      const blocos = $$('[data-contato]', lista);
      blocos.forEach((bloco, i) => {
        $('[data-contato-titulo]', bloco).textContent = `Telefone ${i + 1}`;
        $$('[name^="contatos["]', bloco).forEach((el) => {
          el.name = el.name.replace(/^contatos\[[^\]]*\]/, `contatos[${i}]`);
        });
        $('[data-remover-contato]', bloco).classList.toggle('hidden', blocos.length === 1);
      });
    };

    $('[data-adicionar-contato]', root).addEventListener('click', () => {
      const novo = tpl.content.firstElementChild.cloneNode(true);
      lista.appendChild(novo);
      renumerar();
      desenharIcones();
      $('[data-numero]', novo).focus();
    });

    lista.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-remover-contato]');
      if (btn) { btn.closest('[data-contato]').remove(); renumerar(); }
    });

    renumerar();
  });

  // ─── Validação do cadastro antes de enviar ─────────────────────────────────

  $$('form[data-cadastro]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      const v = (name) => (form.elements[name]?.value || '').trim();
      const numeros = $$('[data-numero]', form).filter((el) => !el.closest('template'));

      const erro =
        !v('nome') ? 'O nome é obrigatório.'
        : !v('data_nascimento') ? 'A data de nascimento é obrigatória.'
        : !v('bairro_id') && !v('novo_bairro') ? 'Selecione ou informe um bairro.'
        : numeros.some((el) => !el.value.trim()) ? 'Preencha todos os números de telefone.'
        : null;

      if (erro) {
        e.preventDefault();
        mostrarErro(erro);
      }
    });
  });

  // ─── Ficha: editar atividades ──────────────────────────────────────────────

  $$('[data-editar-atividades]').forEach((root) => {
    $('[data-iniciar-edicao]', root)?.addEventListener('click', () => {
      $$('[data-modo-ver]', root).forEach((el) => el.classList.add('hidden'));
      $$('[data-modo-editar]', root).forEach((el) => {
        el.classList.remove('hidden');
        if (el.matches('div.items-center')) el.classList.add('flex');
      });
      $('[data-input]', root)?.focus();
    });
  });

  // Ficha: botão "Salvar" do status só habilita com um status escolhido
  $$('[data-status-form]').forEach((form) => {
    const select = $('[data-status-select]', form);
    const botao = $('button[type="submit"]', form);
    select.addEventListener('change', () => { botao.disabled = !select.value; });
  });

  // ─── Agendamento: seleção do resultado e data/hora ─────────────────────────

  $$('form[data-agendamento]').forEach((form) => {
    const secaoData = $('[data-secao-data]', form);
    const sufixo = $('[data-data-sufixo]', form);
    const erro = $('[data-erro]', form);

    const atualizar = () => {
      const valor = form.elements.resultado.value;
      $$('[data-opcao]', form).forEach((label) => {
        const marcado = $('input', label).checked;
        label.classList.toggle('border-ink', marcado);
        label.classList.toggle('bg-app', marcado);
        label.classList.toggle('border-border-soft', !marcado);
        label.classList.toggle('hover:border-ink-hint', !marcado);
        $('[data-opcao-titulo]', label).classList.toggle('text-ink', marcado);
        $('[data-opcao-titulo]', label).classList.toggle('text-ink-muted', !marcado);
      });
      const precisa = valor === 'agendado';
      secaoData.classList.toggle('border-ink', precisa);
      secaoData.classList.toggle('border-border-soft', !precisa);
      secaoData.classList.toggle('opacity-60', !precisa);
      secaoData.classList.toggle('pointer-events-none', !precisa);
      sufixo.textContent = precisa ? '*' : '(opcional)';
    };

    $$('input[name="resultado"]', form).forEach((r) => r.addEventListener('change', atualizar));

    form.addEventListener('submit', (e) => {
      if (form.elements.resultado.value === 'agendado' && !form.elements.dia_hora.value) {
        e.preventDefault();
        erro.textContent = 'Informe a data e hora do agendamento.';
        erro.classList.remove('hidden');
      }
    });
  });

  // ─── Tipos de atividades: modal de criação / edição ────────────────────────

  (function modalAtividade() {
    const modal = $('#modal-atividade');
    if (!modal) return;
    const form = $('form', modal);
    const campo = $('[name="descricao"]', modal);
    const titulo = $('[data-modal-titulo]', modal);
    const texto = $('[data-modal-texto]', modal);
    const botao = $('[data-modal-botao]', modal);
    const erro = $('[data-modal-erro]', modal);

    const abrir = (id, descricao) => {
      const editando = Boolean(id);
      form.action = editando ? modal.dataset.urlEditar + id : modal.dataset.urlCriar;
      campo.value = descricao || '';
      titulo.textContent = editando ? 'Editar Atividade' : 'Nova Atividade';
      texto.textContent = editando ? texto.dataset.textoEditar : texto.dataset.textoCriar;
      botao.textContent = editando ? botao.dataset.textoEditar : botao.dataset.textoCriar;
      erro.classList.add('hidden');
      erro.classList.remove('flex');
      modal.classList.remove('hidden');
      modal.classList.add('flex');
      setTimeout(() => campo.focus(), 50);
    };

    const fechar = () => {
      modal.classList.add('hidden');
      modal.classList.remove('flex');
    };

    $$('[data-abrir-modal]').forEach((btn) => {
      btn.addEventListener('click', () => abrir(btn.dataset.id, btn.dataset.descricao));
    });
    $$('[data-fechar-modal]', modal).forEach((el) => el.addEventListener('click', fechar));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') fechar(); });

    // Modal reaberto pelo servidor após erro de validação
    if (modal.classList.contains('flex')) setTimeout(() => campo.focus(), 50);
  })();

  desenharIcones();
})();
