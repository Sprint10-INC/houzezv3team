import React, { useEffect, useMemo, useRef, useState } from 'react';
import { AnimatePresence, motion } from 'motion/react';
import { ArrowRight, ChevronLeft, ChevronRight, MapPin } from 'lucide-react';
import type { Corretor, Imovel, StatusObra, Tipologia } from '../domain/types';
import type { CatalogPresetFilter } from './Footer';
import {
  buildEnrichedDescription,
  buildPageLlmContent,
  buildSeoDisplayTitle,
  maskPublicStreet,
} from '../domain/propertyContent';
import {
  EMPTY_TERRITORIAL_FILTER,
  filterImoveisByLocation,
  getCascadingLocationOptions,
  resolveImovelLocation,
  type TerritorialSearchFilter,
} from '../domain/locationSearch';
import { buildCatalogSchemaGraph } from '../domain/schemaBuilder';
import { CORRETORES_SEED, IMG_HERO_PENTHOUSE } from '../data/properties';
import { TerritorialSearchBar } from './TerritorialSearchBar';

const ITEMS_PER_PAGE = 12;

interface PortalCatalogProps {
  imoveis: Imovel[];
  corretor?: Corretor;
  presetFilter?: CatalogPresetFilter | null;
  onSelectImovel: (imovel: Imovel) => void;
  onOpenMapaPos: () => void;
}

const currencyFmt = new Intl.NumberFormat('pt-BR', {
  style: 'currency',
  currency: 'BRL',
  maximumFractionDigits: 0,
});

const statusLabel: Record<Imovel['statusObra'], string> = {
  lancamento: 'Lançamento',
  em_construcao: 'Em construção',
  pronto: 'Pronto para morar',
  usado: 'Revenda curada',
};

const tipologiaLabel: Record<Tipologia, string> = {
  apartamento: 'Apartamento',
  cobertura: 'Cobertura',
  casa: 'Casa suspensa',
  studio: 'Studio / Loft',
  comercial: 'Comercial',
};

export const PortalCatalog: React.FC<PortalCatalogProps> = ({
  imoveis,
  corretor,
  presetFilter,
  onSelectImovel,
  onOpenMapaPos,
}) => {
  const [locFilter, setLocFilter] = useState<TerritorialSearchFilter>(EMPTY_TERRITORIAL_FILTER);
  const [tipologiaFilter, setTipologiaFilter] = useState<'todas' | Tipologia>('todas');
  const [statusFilter, setStatusFilter] = useState<'todos' | StatusObra>('todos');
  const [dormsMinFilter, setDormsMinFilter] = useState<number>(0);
  const [currentPage, setCurrentPage] = useState<number>(1);
  const gridTopRef = useRef<HTMLElement | null>(null);

  useEffect(() => {
    if (!presetFilter) return;
    setLocFilter({
      ...EMPTY_TERRITORIAL_FILTER,
      bairro: presetFilter.bairro ?? 'todos',
    });
    setTipologiaFilter(presetFilter.tipologia ?? 'todas');
    setStatusFilter(presetFilter.statusObra ?? 'todos');
    setDormsMinFilter(0);
    setCurrentPage(1);
    const timer = window.setTimeout(() => {
      document.getElementById('catalogo-lista')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 60);
    return () => window.clearTimeout(timer);
  }, [presetFilter]);

  const locationOptions = useMemo(
    () => getCascadingLocationOptions(imoveis, locFilter),
    [imoveis, locFilter]
  );

  const locationResult = useMemo(
    () => filterImoveisByLocation(imoveis, locFilter),
    [imoveis, locFilter]
  );

  const filtered = useMemo(() => {
    return locationResult.items.filter((item) => {
      if (tipologiaFilter !== 'todas' && item.tipologia !== tipologiaFilter) return false;
      if (statusFilter !== 'todos' && item.statusObra !== statusFilter) return false;
      if (dormsMinFilter > 0 && item.dormitoriosMax < dormsMinFilter) return false;
      return true;
    });
  }, [locationResult.items, tipologiaFilter, statusFilter, dormsMinFilter]);

  useEffect(() => {
    setCurrentPage(1);
  }, [locFilter, tipologiaFilter, statusFilter, dormsMinFilter]);

  const totalPages = Math.max(1, Math.ceil(filtered.length / ITEMS_PER_PAGE));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * ITEMS_PER_PAGE;
  const paginatedImoveis = filtered.slice(startIdx, startIdx + ITEMS_PER_PAGE);

  const activeCorretor = useMemo(
    () => corretor ?? CORRETORES_SEED.find((c) => c.isAvulso) ?? CORRETORES_SEED[0],
    [corretor]
  );

  const pageLlm = useMemo(
    () => buildPageLlmContent('catalog', { imoveis: filtered, bairro: locFilter.bairro }),
    [filtered, locFilter.bairro]
  );

  const catalogSchema = useMemo(
    () => buildCatalogSchemaGraph(filtered, activeCorretor, 'https://v2.houzez.com.br', safePage),
    [filtered, activeCorretor, safePage]
  );

  const goToPage = (page: number) => {
    const next = Math.max(1, Math.min(totalPages, page));
    setCurrentPage(next);
    gridTopRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  const resetAllFilters = () => {
    setLocFilter(EMPTY_TERRITORIAL_FILTER);
    setTipologiaFilter('todas');
    setStatusFilter('todos');
    setDormsMinFilter(0);
    setCurrentPage(1);
  };

  return (
    <div className="space-y-12 pb-16">
      <script
        type="application/ld+json"
        data-testid="page-schema-jsonld"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(catalogSchema) }}
      />
      {/* Hero Split Section */}
      <section className="mx-auto max-w-[1360px] px-6 pt-8">
        <div className="grid grid-cols-1 items-stretch gap-8 lg:grid-cols-12">
          <div className="flex flex-col justify-between rounded-xl border border-[#E5E0D8] bg-[#F2EFE9] p-8 lg:col-span-5 lg:p-10">
            <div className="space-y-5">
              <p className="text-xs font-semibold tracking-wide text-[#8F6B3E]">
                Curadoria Imobiliária São Paulo · v2.houzez.com.br
              </p>
              <h1
                className="font-editorial text-3xl font-medium leading-[1.12] text-[#161614] sm:text-4xl lg:text-[44px]"
                style={{ textWrap: 'balance' }}
              >
                Imóveis selecionados com entrega rápida e atendimento direto por CRECI
              </h1>
              <p className="max-w-prose text-base leading-relaxed text-[#4A4742]">
                Catálogo sincronizado com a API Órulo em MariaDB espacial e servido direto da RAM via
                Redis, preservando o vínculo com o seu consultor por 15 dias.
              </p>
            </div>

            <div className="mt-8 flex flex-wrap items-center gap-4 pt-6 border-t border-[#E5E0D8]">
              <button
                type="button"
                onClick={onOpenMapaPos}
                className="inline-flex items-center gap-2 rounded-lg bg-[#183B2E] px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#122D23] whitespace-nowrap shrink-0 cursor-pointer"
              >
                <MapPin className="h-4 w-4" aria-hidden="true" />
                <span>Explorar Mapa POS</span>
              </button>
              <button
                type="button"
                onClick={() => onSelectImovel(imoveis[1] ?? imoveis[0])}
                className="inline-flex items-center gap-1.5 rounded-lg border border-[#D4CEC3] bg-white px-4 py-2.5 text-sm font-medium text-[#161614] transition-colors hover:bg-[#FAF9F6] whitespace-nowrap shrink-0 cursor-pointer"
              >
                <span>Ver cobertura destaque</span>
                <ArrowRight className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>
          </div>

          <div className="relative min-h-[320px] overflow-hidden rounded-xl border border-[#E5E0D8] bg-[#E8E4DC] lg:col-span-7">
            <img
              src={IMG_HERO_PENTHOUSE}
              alt="Living panorâmico voltado para área verde em cobertura na Vila Nova Conceição"
              referrerPolicy="no-referrer"
              className="h-full w-full object-cover lg:h-full"
            />
            <div className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/90 via-black/50 to-transparent p-6 pt-12">
              <p className="text-xs font-bold text-white [text-shadow:0_1px_6px_rgba(0,0,0,0.65)]">
                Vila Nova Conceição · 265 m² · 4 suítes · Pronto para morar
              </p>
              <p className="font-editorial mt-1 text-xl font-bold text-white [text-shadow:0_2px_10px_rgba(0,0,0,0.7)]">
                Cobertura de 4 suítes · 265–340 m² com vista Parque Ibirapuera
              </p>
            </div>
          </div>
        </div>
      </section>

      {/* Territorial Filter Bar (Estado / Cidade / Zona / Distrito / Bairro / Rua / CEP & Faixa) */}
      <section
        id="catalogo-lista"
        aria-label="Filtros territoriais do catálogo"
        className="mx-auto max-w-[1360px] px-6 scroll-mt-16"
      >
        <TerritorialSearchBar
          mode="catalog"
          filter={locFilter}
          options={locationOptions}
          result={locationResult}
          onChangeFilter={setLocFilter}
          onResetAll={resetAllFilters}
          tipologiaFilter={tipologiaFilter}
          onChangeTipologia={setTipologiaFilter}
          statusFilter={statusFilter}
          onChangeStatus={setStatusFilter}
          dormsMinFilter={dormsMinFilter}
          onChangeDormsMin={setDormsMinFilter}
          totalFiltered={filtered.length}
          rangeStart={startIdx + 1}
          rangeEnd={Math.min(startIdx + ITEMS_PER_PAGE, filtered.length)}
          currentPage={safePage}
          totalPages={totalPages}
          hasExtraFilters={
            tipologiaFilter !== 'todas' || statusFilter !== 'todos' || dormsMinFilter > 0
          }
        />
      </section>

      {/* Catalog Grid */}
      <section ref={gridTopRef} className="mx-auto max-w-[1360px] px-6">
        <AnimatePresence mode="wait">
          {filtered.length === 0 ? (
            <motion.div
              key="catalog-empty-state"
              initial={{ opacity: 0, y: 16 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, y: -12 }}
              transition={{ duration: 0.3, ease: [0.22, 1, 0.36, 1] }}
              className="rounded-xl border border-[#E5E0D8] bg-white p-10 text-center"
              data-testid="catalog-empty-state"
            >
              <h2 className="font-editorial text-xl font-medium text-[#161614]">
                Nenhum imóvel corresponde ao recorte territorial selecionado
              </h2>
              <p className="mx-auto mt-2 max-w-xl text-sm text-[#6B6760]">
                {locationResult.resolvedSummary.length > 0
                  ? `Recorte consultado: ${locationResult.resolvedSummary.join(' · ')}. Amplie para a zona inteira ou limpe os filtros para ver opções próximas.`
                  : 'Ajuste a zona, distrito, bairro ou faixa de CEP para visualizar empreendimentos disponíveis.'}
              </p>
              <div className="mt-5 flex flex-wrap items-center justify-center gap-3">
                {locationResult.fallbackZonaSuggestion && (
                  <button
                    type="button"
                    onClick={() =>
                      setLocFilter({
                        ...EMPTY_TERRITORIAL_FILTER,
                        estado: 'SP',
                        cidade: 'São Paulo',
                        zona: locationResult.fallbackZonaSuggestion ?? 'todas',
                      })
                    }
                    className="rounded-lg bg-[#183B2E] px-4 py-2 text-xs font-semibold text-white transition-colors hover:bg-[#122D23] whitespace-nowrap cursor-pointer"
                  >
                    Ampliar para {locationResult.fallbackZonaSuggestion}
                  </button>
                )}
                <button
                  type="button"
                  onClick={resetAllFilters}
                  className="rounded-lg border border-[#D4CEC3] bg-white px-4 py-2 text-xs font-semibold text-[#161614] transition-colors hover:bg-[#F2EFE9] whitespace-nowrap cursor-pointer"
                >
                  Limpar todos os filtros
                </button>
              </div>
            </motion.div>
          ) : (
            <motion.div
              key="catalog-results-block"
              initial={{ opacity: 0 }}
              animate={{ opacity: 1 }}
              exit={{ opacity: 0 }}
              transition={{ duration: 0.22 }}
            >
              <motion.div
                layout
                className="grid grid-cols-1 gap-7 md:grid-cols-2 lg:grid-cols-3"
              >
                <AnimatePresence mode="popLayout">
                  {paginatedImoveis.map((imovel, index) => {
                    const capa = imovel.fotos.find((f) => f.isCapa) ?? imovel.fotos[0];
                    const locMeta = resolveImovelLocation(imovel);
                    return (
                      <motion.article
                        key={imovel.id}
                        layout
                        initial={{ opacity: 0, y: 22, scale: 0.97 }}
                        animate={{ opacity: 1, y: 0, scale: 1 }}
                        exit={{
                          opacity: 0,
                          scale: 0.94,
                          transition: { duration: 0.2, ease: 'easeIn' },
                        }}
                        transition={{
                          duration: 0.35,
                          delay: Math.min(index * 0.035, 0.22),
                          ease: [0.22, 1, 0.36, 1],
                          layout: { duration: 0.32, ease: [0.22, 1, 0.36, 1] },
                        }}
                        whileHover={{
                          y: -3,
                          transition: { duration: 0.18, ease: 'easeOut' },
                        }}
                        className="group flex flex-col overflow-hidden rounded-xl border border-[#E5E0D8] bg-white transition-shadow duration-200 hover:shadow-md"
                      >
                        <div className="relative aspect-[4/3] w-full overflow-hidden bg-[#EAE6DF]">
                          {capa ? (
                            <img
                              src={capa.url}
                              alt={capa.alt}
                              referrerPolicy="no-referrer"
                              className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
                            />
                          ) : (
                            <div className="flex h-full w-full items-center justify-center text-xs text-[#6B6760]">
                              Houzez V2 · Curadoria Imobiliária
                            </div>
                          )}
                          <div className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/90 via-black/50 to-transparent p-4 pt-12">
                            <p className="text-xs font-bold text-white [text-shadow:0_1px_6px_rgba(0,0,0,0.65)]">
                              {maskPublicStreet(imovel.logradouro) ? `${maskPublicStreet(imovel.logradouro)} · ` : ''}
                              {imovel.bairro}
                              {locMeta.zonaOficial ? ` · ${locMeta.zonaOficial}` : ''} · {tipologiaLabel[imovel.tipologia]} · {statusLabel[imovel.statusObra]}
                            </p>
                            <h2 className="font-editorial mt-1 text-xl font-bold leading-snug text-white [text-shadow:0_2px_10px_rgba(0,0,0,0.7)]">
                              {buildSeoDisplayTitle(imovel)}
                            </h2>
                          </div>
                        </div>

                        <div className="flex flex-1 flex-col justify-between p-5">
                          <div>
                            <p className="mb-2 font-mono text-[11px] tabular-nums text-[#6B6760]">
                              {locMeta.distrito ? `Distrito ${locMeta.distrito} · ` : ''}
                              CEP {locMeta.cepFormatado}
                            </p>
                            <p className="line-clamp-4 text-sm leading-relaxed text-[#57544E]">
                              {buildEnrichedDescription(imovel, [], { compact: true })}
                            </p>
                          </div>

                          <div className="mt-4 border-t border-[#EFECE6] pt-4">
                            <div className="flex items-baseline justify-between gap-3">
                              <p className="font-mono text-base font-medium tabular-nums text-[#161614]">
                                {currencyFmt.format(imovel.precoMin)}
                              </p>
                              <p className="text-xs tabular-nums text-[#6B6760]">
                                {imovel.areaMin}–{imovel.areaMax} m² · {imovel.suitesMin}{' '}
                                {imovel.suitesMin === 1 ? 'suíte' : 'suítes'}
                              </p>
                            </div>

                            <button
                              type="button"
                              onClick={() => onSelectImovel(imovel)}
                              className="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-[#183B2E] bg-white px-4 py-2 text-sm font-semibold text-[#183B2E] transition-colors hover:bg-[#183B2E] hover:text-white whitespace-nowrap cursor-pointer"
                            >
                              <span>Ver ficha e disponibilidade</span>
                              <ArrowRight className="h-4 w-4" aria-hidden="true" />
                            </button>
                          </div>
                        </div>
                      </motion.article>
                    );
                  })}
                </AnimatePresence>
              </motion.div>
              {totalPages > 1 && (
                <nav
                  aria-label="Paginação do catálogo"
                  className="mt-10 flex flex-wrap items-center justify-center gap-2"
                >
                  <button
                    type="button"
                    onClick={() => goToPage(safePage - 1)}
                    disabled={safePage <= 1}
                    className="inline-flex items-center gap-1 rounded-lg border border-[#E5E0D8] bg-white px-3.5 py-2 text-xs font-semibold text-[#161614] transition-colors hover:bg-[#F2EFE9] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                  >
                    <ChevronLeft className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Anterior</span>
                  </button>

                  {Array.from({ length: totalPages }, (_, idx) => idx + 1).map((pageNum) => {
                    const isActive = pageNum === safePage;
                    return (
                      <button
                        key={pageNum}
                        type="button"
                        onClick={() => goToPage(pageNum)}
                        aria-current={isActive ? 'page' : undefined}
                        className={`min-w-9 rounded-lg border px-3 py-2 text-xs font-semibold tabular-nums transition-colors cursor-pointer ${
                          isActive
                            ? 'border-[#183B2E] bg-[#183B2E] text-white'
                            : 'border-[#E5E0D8] bg-white text-[#161614] hover:bg-[#F2EFE9]'
                        }`}
                      >
                        {pageNum}
                      </button>
                    );
                  })}

                  <button
                    type="button"
                    onClick={() => goToPage(safePage + 1)}
                    disabled={safePage >= totalPages}
                    className="inline-flex items-center gap-1 rounded-lg border border-[#E5E0D8] bg-white px-3.5 py-2 text-xs font-semibold text-[#161614] transition-colors hover:bg-[#F2EFE9] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                  >
                    <span>Próxima</span>
                    <ChevronRight className="h-3.5 w-3.5" aria-hidden="true" />
                  </button>
                </nav>
              )}
            </motion.div>
          )}
        </AnimatePresence>
      </section>

      {/* Curadoria LLM por Página (/) */}
      {filtered.length > 0 && (
        <section className="mx-auto max-w-[1360px] px-6" data-testid="page-llm-block">
          <div className="rounded-xl border border-[#E5E0D8] bg-[#F2EFE9] p-6 sm:p-8">
            <p className="text-xs font-semibold text-[#8F6B3E]">{pageLlm.eyebrow}</p>
            <h2 className="font-editorial mt-1 text-2xl font-medium text-[#161614]">
              {pageLlm.headline}
            </h2>
            <p className="mt-2 max-w-4xl text-sm leading-relaxed text-[#4A4742]">
              {pageLlm.summary} {pageLlm.marketInsight}
            </p>
            <p className="mt-3 text-xs text-[#6B6760]">
              {pageLlm.keywords.join(' · ')}
            </p>
          </div>
        </section>
      )}
    </div>
  );
};
