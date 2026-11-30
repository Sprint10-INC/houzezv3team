import React from 'react';
import { Building2, MessageCircle } from 'lucide-react';
import type { BrokerResolution } from '../domain/types';
import { buildBrokerWhatsappUrl } from '../domain/brokerCookie';

export type ActiveTab = 'catalogo' | 'mapa' | 'redirects' | 'arquitetura';

interface HeaderProps {
  activeTab: ActiveTab;
  onSelectTab: (tab: ActiveTab) => void;
  brokerResolution: BrokerResolution;
  onOpenBrokerModal: () => void;
  onOpenCaptacaoModal: () => void;
}

function formatBrPhoneDisplay(digits: string): string {
  const clean = digits.replace(/\D+/g, '');
  if (clean.length === 13 && clean.startsWith('55')) {
    return `(${clean.slice(2, 4)}) ${clean.slice(4, 9)}-${clean.slice(9, 13)}`;
  }
  if (clean.length === 11) {
    return `(${clean.slice(0, 2)}) ${clean.slice(2, 7)}-${clean.slice(7, 11)}`;
  }
  return '(11) 96576-5090';
}

export const Header: React.FC<HeaderProps> = ({
  activeTab,
  onSelectTab,
  brokerResolution,
  onOpenBrokerModal,
  onOpenCaptacaoModal,
}) => {
  const navItems: { id: ActiveTab; label: string }[] = [
    { id: 'catalogo', label: 'Catálogo' },
    { id: 'mapa', label: 'Mapa POS' },
  ];

  const isAssociateBroker =
    !brokerResolution.corretor.isAvulso &&
    brokerResolution.corretor.creciNormalizado !== '231640F';

  const activePhoneDisplay = formatBrPhoneDisplay(brokerResolution.corretor.whatsappE164);
  const whatsappDirect = buildBrokerWhatsappUrl(
    brokerResolution.corretor,
    'Seleção Houzez V2',
    'https://v2.houzez.com.br/'
  );

  return (
    <>
      {/* Faixa 1: Topo institucional (NÃO fixa ao rolar) */}
      <div
        data-testid="header-top-strip"
        className="bg-[#111312] text-[#D6D1C7] border-b border-[#232624]"
      >
        <div className="mx-auto max-w-[1360px] px-4 md:px-6 py-2 text-center text-[11px] font-semibold tracking-[0.14em] uppercase">
          Compra · Venda · Aluguel · Permuta · Captação de Imóveis em São Paulo
        </div>
      </div>

      {/* Faixa 2: Linha do Corretor e Plantão (ÚNICA faixa fixa ao rolar a tela) */}
      <div
        data-testid="sticky-broker-bar"
        className="sticky top-0 z-50 border-b border-[#2B3E35] bg-[#181C1A]/95 backdrop-blur-md text-[#FAF9F6] shadow-[0_4px_14px_rgba(0,0,0,0.16)]"
      >
        <div className="mx-auto flex max-w-[1360px] flex-wrap items-center justify-between gap-y-1.5 gap-x-4 px-4 md:px-6 py-2.5 text-xs">
          <div className="flex flex-wrap items-center gap-2 min-w-0">
            <button
              type="button"
              onClick={onOpenBrokerModal}
              className="inline-flex flex-wrap items-center gap-2 text-left hover:opacity-90 transition-opacity cursor-pointer"
              title="Alterar ou inspecionar atribuição por CRECI"
            >
              <span className="font-semibold text-white">
                {brokerResolution.corretor.nome}
              </span>
              <span className="text-[#8E8A82]" aria-hidden="true">·</span>
              <span className="text-[#D6D1C7]">
                {isAssociateBroker ? 'Corretor Associado' : 'Corretor de Imóveis'}
              </span>
              <span className="text-[#8E8A82] hidden sm:inline" aria-hidden="true">·</span>
              <span className="rounded bg-[#15803D] border border-[#22C55E]/40 px-2.5 py-0.5 font-mono text-[11px] font-bold tracking-wide text-white shadow-xs">
                {brokerResolution.corretor.creciExibicao}
              </span>
            </button>
          </div>

          <div className="flex flex-wrap items-center gap-2 text-xs">
            <span className="text-[#B8B2A6] font-medium">Plantão:</span>
            <a
              href={whatsappDirect}
              target="_blank"
              rel="noopener noreferrer"
              className="font-mono font-semibold text-[#4ADE80] underline decoration-[#4ADE80]/60 underline-offset-4 hover:text-[#86EFAC] whitespace-nowrap"
            >
              {activePhoneDisplay}
            </a>
            {brokerResolution.corretor.email && (
              <>
                <span className="text-[#6B6760]" aria-hidden="true">·</span>
                <a
                  href={`mailto:${brokerResolution.corretor.email}`}
                  className="text-[#E5E0D8] underline decoration-[#6B6760] underline-offset-4 hover:text-white truncate max-w-[220px]"
                >
                  {brokerResolution.corretor.email}
                </a>
              </>
            )}
          </div>
        </div>
      </div>

      {/* Faixa 3: Barra principal da marca, navegação e CTAs (NÃO fixa ao rolar) */}
      <header
        data-testid="header-main-bar"
        className="border-b border-[#E5E0D8] bg-[#FAF9F6]"
      >
        <div className="mx-auto flex max-w-[1360px] flex-wrap items-center justify-between gap-4 px-4 md:px-6 py-4">
          {/* Marca + CRECI */}
          <div className="flex items-center gap-3 shrink-0">
            <a
              href="#catalogo"
              onClick={(e) => {
                e.preventDefault();
                onSelectTab('catalogo');
              }}
              className="font-editorial text-2xl font-bold tracking-tight text-[#161614] whitespace-nowrap"
            >
              Houzez <span className="text-[#183B2E]">V2</span>
            </a>
            <span className="hidden sm:inline-block rounded border border-[#D4CEC3] bg-[#F2EFE9] px-2.5 py-0.5 font-mono text-[11px] font-semibold text-[#4A4742]">
              {brokerResolution.corretor.creciExibicao}
            </span>
          </div>

          {/* Navegação principal desktop */}
          <nav
            aria-label="Navegação principal"
            className="hidden lg:flex items-center gap-6 text-sm font-medium"
          >
            {navItems.map((item) => {
              const isActive = activeTab === item.id;
              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => onSelectTab(item.id)}
                  aria-current={isActive ? 'page' : undefined}
                  className={`border-b-2 pb-0.5 transition-colors whitespace-nowrap shrink-0 cursor-pointer ${
                    isActive
                      ? 'border-[#183B2E] text-[#161614] font-semibold'
                      : 'border-transparent text-[#57544E] hover:text-[#161614]'
                  }`}
                >
                  {item.label}
                </button>
              );
            })}
          </nav>

          {/* Ações de Captação e WhatsApp */}
          <div className="flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
            <button
              type="button"
              onClick={onOpenCaptacaoModal}
              className="inline-flex flex-1 sm:flex-initial items-center justify-center gap-2 rounded-lg border border-[#183B2E]/30 bg-[#F2EFE9] px-3.5 py-2.5 text-xs font-semibold text-[#161614] hover:border-[#183B2E] hover:bg-[#EAE5DC] transition-colors whitespace-nowrap cursor-pointer"
            >
              <Building2 className="h-3.5 w-3.5 text-[#8F6B3E] shrink-0" aria-hidden="true" />
              <span>
                Captação / Anunciar<span className="hidden sm:inline"> Imóvel</span>
              </span>
            </button>
            <a
              href={whatsappDirect}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex flex-1 sm:flex-initial items-center justify-center gap-2 rounded-lg bg-[#15803D] px-3.5 md:px-4 py-2.5 text-xs font-semibold text-white shadow-xs transition-colors hover:bg-[#166534] whitespace-nowrap"
            >
              <MessageCircle className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
              <span>WhatsApp {activePhoneDisplay}</span>
            </a>
          </div>
        </div>

        {/* Navegação secundária mobile/tablet */}
        <nav
          aria-label="Navegação móvel"
          className="flex lg:hidden items-center justify-between gap-2 border-t border-[#ECE8DF] px-4 py-2 text-xs font-medium overflow-x-auto"
        >
          {navItems.map((item) => {
            const isActive = activeTab === item.id;
            return (
              <button
                key={item.id}
                type="button"
                onClick={() => onSelectTab(item.id)}
                aria-current={isActive ? 'page' : undefined}
                className={`rounded-md px-2.5 py-1.5 whitespace-nowrap shrink-0 cursor-pointer ${
                  isActive
                    ? 'bg-[#183B2E] text-white font-semibold'
                    : 'text-[#57544E] hover:text-[#161614]'
                }`}
              >
                {item.label}
              </button>
            );
          })}
        </nav>
      </header>
    </>
  );
};
