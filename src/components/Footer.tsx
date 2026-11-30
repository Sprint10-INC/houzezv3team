import React from 'react';
import { Building2, ChevronRight } from 'lucide-react';
import type { StatusObra, Tipologia } from '../domain/types';
import type { ActiveTab } from './Header';

export interface CatalogPresetFilter {
  bairro?: string;
  tipologia?: 'todas' | Tipologia;
  statusObra?: 'todos' | StatusObra;
  token: number;
}

interface FooterProps {
  onSelectTab: (tab: ActiveTab) => void;
  onApplyCatalogPreset: (preset: Omit<CatalogPresetFilter, 'token'>) => void;
  onOpenCaptacaoModal: () => void;
}

export const Footer: React.FC<FooterProps> = ({
  onSelectTab,
  onApplyCatalogPreset,
  onOpenCaptacaoModal,
}) => {
  const serviceTags = ['Compra', 'Venda', 'Aluguel', 'Permuta', 'Captação de Imóveis'];

  const portfolioLinksLeft: Array<{ label: string; preset: Omit<CatalogPresetFilter, 'token'> }> = [
    { label: 'Lançamentos na Planta', preset: { statusObra: 'lancamento', bairro: 'todos', tipologia: 'todas' } },
    { label: 'Apartamentos Selecionados', preset: { tipologia: 'apartamento', statusObra: 'todos', bairro: 'todos' } },
    { label: 'Casas Suspensas', preset: { tipologia: 'casa', statusObra: 'todos', bairro: 'todos' } },
    { label: 'Studios & Lofts', preset: { tipologia: 'studio', statusObra: 'todos', bairro: 'todos' } },
    { label: 'Jardins', preset: { bairro: 'Jardins', tipologia: 'todas', statusObra: 'todos' } },
    { label: 'Itaim Bibi', preset: { bairro: 'Itaim Bibi', tipologia: 'todas', statusObra: 'todos' } },
  ];

  const portfolioLinksRight: Array<{ label: string; preset?: Omit<CatalogPresetFilter, 'token'>; tab?: ActiveTab }> = [
    { label: 'Prontos para Morar', preset: { statusObra: 'pronto', bairro: 'todos', tipologia: 'todas' } },
    { label: 'Coberturas', preset: { tipologia: 'cobertura', statusObra: 'todos', bairro: 'todos' } },
    { label: 'Vila Nova Conceição', preset: { bairro: 'Vila Nova Conceição', tipologia: 'todas', statusObra: 'todos' } },
    { label: 'Moema', preset: { bairro: 'Moema', tipologia: 'todas', statusObra: 'todos' } },
    { label: 'Pinheiros', preset: { bairro: 'Pinheiros', tipologia: 'todas', statusObra: 'todos' } },
    { label: 'Mapa POS (Metros)', tab: 'mapa' },
  ];

  return (
    <footer className="border-t border-[#2A2925] bg-[#161614] text-[#D6D1C7]">
      <div className="mx-auto max-w-[1360px] px-6 py-12">
        {/* 3 Colunas Principais */}
        <div className="grid grid-cols-1 gap-10 lg:grid-cols-12">
          {/* Coluna 1: Marca + Corretor Master (sempre presente no rodapé) + Serviços */}
          <div className="space-y-4 lg:col-span-4">
            <p className="font-editorial text-2xl font-semibold tracking-tight text-white">
              Houzez V2
            </p>
            <div className="text-sm leading-relaxed text-[#B8B2A6]">
              <p>Atendimento personalizado com</p>
              <p className="font-semibold text-white">
                Ricardo José Berardinelli (CRECI 231640-F).
              </p>
            </div>
            <p className="text-xs leading-relaxed text-[#A8A39A]">
              Lançamentos e apartamentos na planta direto com as construtoras, prontos para morar,
              casas suspensas, studios, coberturas e imóveis selecionados nos principais bairros de São Paulo.
            </p>
            <div className="flex flex-wrap gap-2 pt-1">
              {serviceTags.map((tag) => (
                <span
                  key={tag}
                  className="rounded-md border border-[#2E3832] bg-[#1D2420] px-2.5 py-1 text-[11px] font-semibold tracking-wide text-[#9AE6B4] uppercase"
                >
                  {tag}
                </span>
              ))}
            </div>
          </div>

          {/* Coluna 2: Portfólio & Regiões (Clique para Filtrar) */}
          <div className="space-y-4 lg:col-span-5">
            <h2 className="text-sm font-semibold text-white">
              Portfólio &amp; Regiões (Clique para Filtrar)
            </h2>
            <div className="grid grid-cols-1 gap-x-6 gap-y-2.5 sm:grid-cols-2 text-xs">
              <div className="space-y-2.5">
                {portfolioLinksLeft.map((item) => (
                  <button
                    key={item.label}
                    type="button"
                    onClick={() => onApplyCatalogPreset(item.preset)}
                    className="flex w-full items-center gap-1.5 text-left text-[#D6D1C7] hover:text-[#6EE7B7] underline decoration-[#3A3832] underline-offset-4 transition-colors cursor-pointer"
                  >
                    <span aria-hidden="true">→</span>
                    <span>{item.label}</span>
                  </button>
                ))}
              </div>
              <div className="space-y-2.5">
                {portfolioLinksRight.map((item) => (
                  <button
                    key={item.label}
                    type="button"
                    onClick={() => {
                      if (item.tab) {
                        onSelectTab(item.tab);
                      } else if (item.preset) {
                        onApplyCatalogPreset(item.preset);
                      }
                    }}
                    className="flex w-full items-center gap-1.5 text-left text-[#D6D1C7] hover:text-[#6EE7B7] underline decoration-[#3A3832] underline-offset-4 transition-colors cursor-pointer"
                  >
                    <span aria-hidden="true">→</span>
                    <span>{item.label}</span>
                  </button>
                ))}
              </div>
            </div>
          </div>

          {/* Coluna 3: Contatos Diretos & Captação */}
          <div className="space-y-3.5 lg:col-span-3">
            <h2 className="text-sm font-semibold text-white">Contatos Diretos &amp; Captação</h2>
            <div className="space-y-2 text-xs text-[#B8B2A6]">
              <p>
                WhatsApp / Plantão:{' '}
                <a
                  href="https://wa.me/5511965765090?text=Ol%C3%A1%20Ricardo%20Jos%C3%A9%20Berardinelli%20(CRECI%20231640-F)%2C%20vim%20pelo%20rodap%C3%A9%20do%20Houzez%20V2."
                  target="_blank"
                  rel="noopener noreferrer"
                  className="font-mono font-semibold text-[#6EE7B7] hover:underline"
                >
                  (11) 96576-5090
                </a>
              </p>
              <p>
                E-mail:{' '}
                <a
                  href="mailto:berardinelli@creci.org.br"
                  className="font-medium text-white underline decoration-[#3A3832] underline-offset-4 hover:text-[#6EE7B7]"
                >
                  berardinelli@creci.org.br
                </a>
              </p>
              <p className="text-[#B8B2A6]">
                Sitemap XML (/sitemap.xml · Google SEO &amp; Rich Results)
              </p>
            </div>
            <div className="pt-1">
              <button
                type="button"
                onClick={onOpenCaptacaoModal}
                className="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-[#183B2E] border border-[#2E6B52] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#1E4A3A] transition-colors cursor-pointer"
              >
                <Building2 className="h-3.5 w-3.5 text-[#9AE6B4]" aria-hidden="true" />
                <span>Anunciar / Captar Meu Imóvel</span>
              </button>
            </div>
          </div>
        </div>

        {/* Barra de Assinatura & Navegação Secundária */}
        <div className="mt-10 flex flex-col justify-between gap-4 border-t border-[#2A2925] pt-6 text-xs lg:flex-row lg:items-center">
          <div className="flex flex-wrap items-center gap-4 text-[#A8A39A]">
            <span>Houzez V2 · v2.houzez.com.br (Basic Auth + noindex em staging)</span>
            <button
              type="button"
              onClick={() => onSelectTab('catalogo')}
              className="hover:text-white cursor-pointer"
            >
              Catálogo
            </button>
            <button
              type="button"
              onClick={() => onSelectTab('mapa')}
              className="hover:text-white cursor-pointer"
            >
              Mapa POS
            </button>
            <button
              type="button"
              onClick={() => onSelectTab('redirects')}
              className="hover:text-white cursor-pointer"
            >
              Mapa 301
            </button>
            <button
              type="button"
              onClick={() => onSelectTab('arquitetura')}
              className="hover:text-white cursor-pointer"
            >
              Arquitetura DirectAdmin
            </button>
          </div>

          <div className="rounded-lg border border-[#2E3832] bg-[#1C1F1D] px-4 py-2.5 font-mono text-[11px] text-[#FAF9F6] lg:shrink-0 xl:whitespace-nowrap">
            CRECI 231640-F | Corretor Master: Ricardo José Berardinelli |{' '}
            <a href="mailto:berardinelli@creci.org.br" className="text-[#D6F5E3] underline">
              berardinelli@creci.org.br
            </a>{' '}
            |{' '}
            <a
              href="https://wa.me/5511965765090"
              target="_blank"
              rel="noopener noreferrer"
              className="text-[#6EE7B7] font-semibold underline"
            >
              (11) 96576-5090
            </a>
          </div>
        </div>

        {/* Dossiê LLM Expansível para IA & Buscadores */}
        <details className="mt-6 rounded-lg border border-[#2A2925] bg-[#121210] px-4 py-3 text-xs text-[#B8B2A6]">
          <summary className="flex cursor-pointer list-none items-center justify-between gap-2 font-semibold text-[#E5E0D8]">
            <span className="inline-flex items-center gap-2">
              <ChevronRight className="h-3.5 w-3.5 text-[#6EE7B7]" aria-hidden="true" />
              <span>Dossiê LLM Completo para IA (Gemini / ChatGPT / Perplexity — Keywords + Schema @graph + FAQ) — Clique para expandir</span>
            </span>
          </summary>
          <div className="mt-3 grid grid-cols-1 gap-4 border-t border-[#2A2925] pt-3 md:grid-cols-3 text-[11px] leading-relaxed">
            <div>
              <p className="font-semibold text-white">Dados Estruturados (@graph)</p>
              <p className="mt-1">
                WebSite (SearchAction), CollectionPage, ItemList, WebPage, RealEstateListing (AggregateOffer),
                Apartment/SingleFamilyResidence (containsPlace + amenityFeature + MTK), BreadcrumbList, RealEstateAgent e FAQPage (6+ tópicos).
              </p>
            </div>
            <div>
              <p className="font-semibold text-white">Privacidade &amp; SEO Semântico</p>
              <p className="mt-1">
                Número da rua e número de apartamento/unidade preservados apenas no Schema JSON-LD e GeoCoordinates;
                títulos comerciais mascarados com título original do empreendimento ao final da descrição.
              </p>
            </div>
            <div>
              <p className="font-semibold text-white">Curadoria &amp; Arquitetura Modular</p>
              <p className="mt-1">
                Front Controller PHP 8.5 + 10 sub-rotinas modulares + MariaDB Spatial POINT + Redis RAM Shield +
                corretor master Ricardo José Berardinelli (CRECI 231640-F) com atribuição por cookie de 15 dias.
              </p>
            </div>
          </div>
        </details>
      </div>
    </footer>
  );
};
