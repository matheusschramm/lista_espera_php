// Configuração do Tailwind (versão CDN): mesmas cores e medidas do app original.
tailwind.config = {
  theme: {
    extend: {
      colors: {
        // Tokens neutros
        app: '#F6F5F2',            // fundo global
        card: '#FFFFFF',           // cards, tabelas, sidebar
        ink: '#18161E',            // texto principal
        'ink-muted': '#666666',    // texto secundário
        'ink-hint': '#999999',     // dicas / legendas
        'ink-label': '#AAAAAA',    // rótulos de tabela
        'border-soft': '#E8E5DE',  // borda principal
        'border-inner': '#F0ECE5', // divisores internos

        // Paletas de status (dot = bolinha, bg = fundo, text = texto)
        'status-sky-dot': '#0EA5E9',     'status-sky-bg': '#E0F2FE',     'status-sky-text': '#0C4A6E',
        'status-emerald-dot': '#10B981', 'status-emerald-bg': '#D1FAE5', 'status-emerald-text': '#064E3B',
        'status-rose-dot': '#F43F5E',    'status-rose-bg': '#FFE4E6',    'status-rose-text': '#881337',
        'status-amber-dot': '#F59E0B',   'status-amber-bg': '#FEF3C7',   'status-amber-text': '#78350F',
        'status-violet-dot': '#8B5CF6',  'status-violet-bg': '#EDE9FE',  'status-violet-text': '#4C1D95',
        'status-slate-dot': '#64748B',   'status-slate-bg': '#F1F5F9',   'status-slate-text': '#334155',
        'status-orange-dot': '#F97316',  'status-orange-bg': '#FFEDD5',  'status-orange-text': '#7C2D12',
        'status-teal-dot': '#14B8A6',    'status-teal-bg': '#CCFBF1',    'status-teal-text': '#134E4A',
        'status-red-dot': '#DC2626',     'status-red-bg': '#FEE2E2',     'status-red-text': '#7F1D1D',
      },
      fontFamily: {
        sans: ['Inter', "'Segoe UI'", 'system-ui', 'sans-serif'],
      },
      borderRadius: {
        card: '14px',
        btn: '8px',
        modal: '16px',
      },
      boxShadow: {
        modal: '0 24px 64px rgba(0,0,0,.18)',
      },
    },
  },
}
