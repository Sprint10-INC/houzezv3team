import React from 'react';
import { AnimatePresence, motion } from 'motion/react';
import { MapPin, Search, SlidersHorizontal } from 'lucide-react';
import type { StatusObra, Tipologia } from '../domain/types';
import {
  EMPTY_TERRITORIAL_FILTER,
  SP_DISTRITOS_OFICIAIS,
  type CascadingLocationOptions,
  type TerritorialSearchFilter,
  type TerritorialSearchResult,
} from '../domain/locationSearch';

interface TerritorialSearchBarProps {
  mode: 'catalog' | 'map';
  filter: TerritorialSearchFilter;
  options: CascadingLocationOptions;
  result: TerritorialSearchResult;
  onChangeFilter: (next: TerritorialSearchFilter) => void;
  onResetAll: () => void;
  // Catalog-only product filters
  tipologiaFilter?: 'todas' | Tipologia;
  onChangeTipologia?: (val: 'todas' | Tipologia) => void;
  statusFilter?: 'todos' | StatusObra;
  onChangeStatus?: (val: 'todos' | StatusObra) => void;
  dormsMinFilter?: number;
  onChangeDormsMin?: (val: number) => void;
  // Summary stats
  totalFiltered: number;
  rangeStart?: number;
  rangeEnd?: number;
  currentPage?: number;
  totalPages?: number;
  hasExtraFilters?: boolean;
}

export const TerritorialSearchBar: React.FC<TerritorialSearchBarProps> = ({
  mode,
  filter,
  options,
  result,
  onChangeFilter,
  onResetAll,
  tipologiaFilter = 'todas',
  onChangeTipologia,
  statusFilter = 'todos',
  onChangeStatus,
  dormsMinFilter = 0,
  onChangeDormsMin,
  totalFiltered,
  rangeStart,
  rangeEnd,
  currentPage,
  totalPages,
  hasExtraFilters = false,
}) => {
  const hasTerritorialFilter =
    Boolean(filter.query.trim()) ||
    filter.estado !== 'todos' ||
    filter.cidade !== 'todas' ||
    filter.zona !== 'todas' ||
    filter.distrito !== 'todos' ||
    filter.bairro !== 'todos' ||
    Boolean(filter.rua.trim()) ||
    Boolean(filter.cepInput.trim());

  const hasAnyFilter = hasTerritorialFilter || hasExtraFilters;

  const handleEstadoChange = (estado: string) => {
    onChangeFilter({
      ...filter,
      estado,
      cidade: 'todas',
      zona: 'todas',
      distrito: 'todos',
      bairro: 'todos',
      cepInput: estado !== 'todos' && estado !== 'SP' ? '' : filter.cepInput,
    });
  };

  const handleCidadeChange = (cidade: string) => {
    const isSpCapital = cidade === 'todas' || cidade.toLowerCase() === 'são paulo' || cidade.toLowerCase() === 'sao paulo';
    onChangeFilter({
      ...filter,
      estado: !isSpCapital ? filter.estado : filter.estado === 'todos' && cidade !== 'todas' ? 'SP' : filter.estado,
      cidade,
      zona: 'todas',
      distrito: 'todos',
      bairro: 'todos',
      cepInput: !isSpCapital ? '' : filter.cepInput,
    });
  };

  const handleZonaChange = (zona: string) => {
    const hasZona = zona !== 'todas';
    onChangeFilter({
      ...filter,
      estado: hasZona ? 'SP' : filter.estado,
      cidade: hasZona ? 'São Paulo' : filter.cidade,
      zona,
      distrito: 'todos',
      bairro: 'todos',
    });
  };

  const handleDistritoChange = (distrito: string) => {
    const hasDistrito = distrito !== 'todos';
    const matchedDistrito = hasDistrito
      ? SP_DISTRITOS_OFICIAIS.find((d) => d.distrito === distrito)
      : undefined;
    onChangeFilter({
      ...filter,
      estado: hasDistrito ? 'SP' : filter.estado,
      cidade: hasDistrito ? 'São Paulo' : filter.cidade,
      zona: matchedDistrito ? matchedDistrito.zona : filter.zona,
      distrito,
      bairro: 'todos',
    });
  };

  const selectedFaixaValue =
    options.faixasCep.find(
      (f) =>
        filter.cepInput.trim() === `${f.inicio} a ${f.fim}` ||
        (result.cepResolution?.kind === 'range' &&
          result.cepResolution.minNum === f.inicioNum &&
          result.cepResolution.maxNum === f.fimNum)
    )?.id ?? '';

  const handleFaixaPresetChange = (rangeId: string) => {
    if (!rangeId) {
      onChangeFilter({ ...filter, cepInput: '' });
      return;
    }
    const found = options.faixasCep.find((f) => f.id === rangeId);
    if (found) {
      onChangeFilter({
        ...filter,
        estado: 'SP',
        cidade: 'São Paulo',
        cepInput: `${found.inicio} a ${found.fim}`,
      });
    }
  };

  const idPrefix = mode === 'map' ? 'map' : 'catalog';

  return (
    <div
      className="rounded-xl border border-[#E5E0D8] bg-white p-4 sm:p-5 space-y-3.5"
      data-testid={`${idPrefix}-territorial-search`}
    >
      {/* Row 1: Unified Smart Search (+ Product filters in catalog mode) */}
      <div className="grid grid-cols-1 gap-3 md:grid-cols-12">
        <div className={mode === 'catalog' ? 'md:col-span-6' : 'md:col-span-7'}>
          <label htmlFor={`${idPrefix}-search`} className="sr-only">
            Busca inteligente por estado, cidade, zona, distrito, bairro, rua, CEP ou empreendimento
          </label>
          <div className="relative flex items-center">
            <Search
              className="pointer-events-none absolute left-3 h-4 w-4 text-[#736F68]"
              aria-hidden="true"
            />
            <input
              id={`${idPrefix}-search`}
              type="search"
              value={filter.query}
              onChange={(e) => onChangeFilter({ ...filter, query: e.target.value })}
              placeholder="Buscar cidade, zona, distrito, bairro, rua, CEP ou empreendimento..."
              className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] py-2.5 pl-9 pr-3 text-sm text-[#161614] placeholder:text-[#736F68] focus:border-[#183B2E] focus:outline-none"
            />
          </div>
        </div>

        {mode === 'catalog' ? (
          <>
            <div className="md:col-span-2">
              <label htmlFor="filter-tipologia" className="sr-only">
                Tipologia
              </label>
              <select
                id="filter-tipologia"
                value={tipologiaFilter}
                onChange={(e) => onChangeTipologia?.(e.target.value as 'todas' | Tipologia)}
                className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2.5 text-sm text-[#161614] focus:border-[#183B2E] focus:outline-none"
              >
                <option value="todas">Todas tipologias</option>
                <option value="apartamento">Apartamento</option>
                <option value="cobertura">Cobertura</option>
                <option value="casa">Casa suspensa</option>
                <option value="studio">Studio / Loft</option>
              </select>
            </div>

            <div className="md:col-span-2">
              <label htmlFor="filter-status" className="sr-only">
                Status da obra
              </label>
              <select
                id="filter-status"
                value={statusFilter}
                onChange={(e) => onChangeStatus?.(e.target.value as 'todos' | StatusObra)}
                className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2.5 text-sm text-[#161614] focus:border-[#183B2E] focus:outline-none"
              >
                <option value="todos">Todos os status</option>
                <option value="lancamento">Lançamento</option>
                <option value="em_construcao">Em construção</option>
                <option value="pronto">Pronto para morar</option>
                <option value="usado">Revenda curada</option>
              </select>
            </div>

            <div className="md:col-span-2">
              <label htmlFor="filter-dorms" className="sr-only">
                Dormitórios mínimos
              </label>
              <select
                id="filter-dorms"
                value={dormsMinFilter}
                onChange={(e) => onChangeDormsMin?.(Number(e.target.value))}
                className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2.5 text-sm text-[#161614] focus:border-[#183B2E] focus:outline-none"
              >
                <option value={0}>Qualquer dorm.</option>
                <option value={2}>2+ dormitórios</option>
                <option value={3}>3+ dormitórios</option>
                <option value={4}>4+ dormitórios</option>
              </select>
            </div>
          </>
        ) : (
          <div className="md:col-span-5">
            <label htmlFor={`${idPrefix}-cep`} className="sr-only">
              CEP ou Faixa de CEP
            </label>
            <div className="relative flex items-center">
              <MapPin
                className="pointer-events-none absolute left-3 h-4 w-4 text-[#736F68]"
                aria-hidden="true"
              />
              <input
                id={`${idPrefix}-cep`}
                type="text"
                value={filter.cepInput}
                onChange={(e) => onChangeFilter({ ...filter, cepInput: e.target.value })}
                placeholder="CEP ou faixa (ex.: 04510-040, 045 ou 04500-000 a 04599-999)"
                className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] py-2.5 pl-9 pr-3 font-mono text-xs tabular-nums text-[#161614] placeholder:font-sans placeholder:text-xs placeholder:text-[#736F68] focus:border-[#183B2E] focus:outline-none"
              />
            </div>
          </div>
        )}
      </div>

      {/* Row 2: Cascading Territorial Hierarchy (Estado -> Cidade -> Zona -> Distrito -> Bairro -> Rua) */}
      <div className="grid grid-cols-1 gap-3 border-t border-[#EFECE6] pt-3.5 sm:grid-cols-2 lg:grid-cols-12">
        <div className="lg:col-span-1">
          <label
            htmlFor={`${idPrefix}-estado`}
            className="mb-1 block text-[11px] font-medium text-[#6B6760]"
          >
            Estado
          </label>
          <select
            id={`${idPrefix}-estado`}
            value={filter.estado}
            onChange={(e) => handleEstadoChange(e.target.value)}
            className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-2.5 py-2 text-xs text-[#161614] focus:border-[#183B2E] focus:outline-none"
          >
            <option value="todos">UF</option>
            {options.estados.map((uf) => (
              <option key={uf.value} value={uf.value}>
                {uf.label}
              </option>
            ))}
          </select>
        </div>

        <div className="lg:col-span-2">
          <label
            htmlFor={`${idPrefix}-cidade`}
            className="mb-1 block text-[11px] font-medium text-[#6B6760]"
          >
            Cidade
          </label>
          <select
            id={`${idPrefix}-cidade`}
            value={filter.cidade}
            onChange={(e) => handleCidadeChange(e.target.value)}
            className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-2.5 py-2 text-xs text-[#161614] focus:border-[#183B2E] focus:outline-none"
          >
            <option value="todas">Todas cidades</option>
            {options.cidades.map((c) => (
              <option key={c.value} value={c.value}>
                {c.label} ({c.count})
              </option>
            ))}
          </select>
        </div>

        <div className="lg:col-span-2">
          <label
            htmlFor={`${idPrefix}-zona`}
            className="mb-1 block text-[11px] font-medium text-[#6B6760]"
          >
            Zona
          </label>
          <select
            id={`${idPrefix}-zona`}
            value={filter.zona}
            onChange={(e) => handleZonaChange(e.target.value)}
            disabled={!options.isSaoPauloContext}
            className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-2.5 py-2 text-xs text-[#161614] focus:border-[#183B2E] focus:outline-none disabled:opacity-50"
          >
            <option value="todas">Todas as zonas</option>
            {options.zonas.map((z) => (
              <option key={z.value} value={z.value}>
                {z.label} ({z.count})
              </option>
            ))}
          </select>
        </div>

        <div className="lg:col-span-2">
          <label
            htmlFor={`${idPrefix}-distrito`}
            className="mb-1 block text-[11px] font-medium text-[#6B6760]"
          >
            Distrito (96 SP)
          </label>
          <select
            id={`${idPrefix}-distrito`}
            value={filter.distrito}
            onChange={(e) => handleDistritoChange(e.target.value)}
            disabled={!options.isSaoPauloContext}
            className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-2.5 py-2 text-xs text-[#161614] focus:border-[#183B2E] focus:outline-none disabled:opacity-50"
          >
            <option value="todos">Todos distritos</option>
            {options.distritos.map((d) => (
              <option key={d.value} value={d.value}>
                {d.label}
                {d.count > 0 ? ` (${d.count})` : ''}
              </option>
            ))}
          </select>
        </div>

        <div className="lg:col-span-2">
          <label
            htmlFor={`${idPrefix}-bairro`}
            className="mb-1 block text-[11px] font-medium text-[#6B6760]"
          >
            Bairro
          </label>
          <select
            id={`${idPrefix}-bairro`}
            value={filter.bairro}
            onChange={(e) => onChangeFilter({ ...filter, bairro: e.target.value })}
            className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-2.5 py-2 text-xs text-[#161614] focus:border-[#183B2E] focus:outline-none"
          >
            <option value="todos">Todos os bairros</option>
            {options.bairros.map((b) => (
              <option key={b.value} value={b.value}>
                {b.label} ({b.count})
              </option>
            ))}
          </select>
        </div>

        <div className="lg:col-span-3">
          <label
            htmlFor={`${idPrefix}-rua`}
            className="mb-1 block text-[11px] font-medium text-[#6B6760]"
          >
            Rua / Logradouro (sem número)
          </label>
          <input
            id={`${idPrefix}-rua`}
            type="text"
            value={filter.rua}
            onChange={(e) => onChangeFilter({ ...filter, rua: e.target.value })}
            placeholder="Ex.: Alameda Itu, Rua Girassol..."
            className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-2.5 py-2 text-xs text-[#161614] placeholder:text-[#736F68] focus:border-[#183B2E] focus:outline-none"
          />
        </div>
      </div>

      {/* Row 3 (Catalog): CEP & Faixa de CEP input + Official SP CEP Ranges dropdown */}
      {mode === 'catalog' && (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-12">
          <div className="sm:col-span-5">
            <label
              htmlFor={`${idPrefix}-cep`}
              className="mb-1 block text-[11px] font-medium text-[#6B6760]"
            >
              CEP exato, prefixo ou faixa (início a fim)
            </label>
            <input
              id={`${idPrefix}-cep`}
              type="text"
              value={filter.cepInput}
              onChange={(e) => onChangeFilter({ ...filter, cepInput: e.target.value })}
              placeholder="Ex.: 04510-040, 045 ou 04500-000 a 04599-999"
              className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2 font-mono text-xs tabular-nums text-[#161614] placeholder:font-sans placeholder:text-xs placeholder:text-[#736F68] focus:border-[#183B2E] focus:outline-none"
            />
          </div>

          <div className="sm:col-span-7">
            <label
              htmlFor={`${idPrefix}-faixa-cep`}
              className="mb-1 block text-[11px] font-medium text-[#6B6760]"
            >
              Selecionar faixa oficial de CEP (São Paulo · 50 faixas)
            </label>
            <select
              id={`${idPrefix}-faixa-cep`}
              value={selectedFaixaValue}
              onChange={(e) => handleFaixaPresetChange(e.target.value)}
              disabled={!options.isSaoPauloContext}
              className="w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2 font-mono text-xs tabular-nums text-[#161614] focus:border-[#183B2E] focus:outline-none disabled:opacity-50"
            >
              <option value="">Todas as faixas de CEP (01000-000 a 08499-999)</option>
              {options.faixasCep.map((faixa) => (
                <option key={faixa.id} value={faixa.id}>
                  {faixa.inicio} a {faixa.fim} — {faixa.zonaCep}: {faixa.bairros.slice(0, 3).join(', ')}
                  {faixa.count > 0 ? ` (${faixa.count})` : ''}
                </option>
              ))}
            </select>
          </div>
        </div>
      )}

      {/* Footer Metadata Line (Zero-Pill Typography) */}
      <div className="flex flex-wrap items-center justify-between gap-2 border-t border-[#EFECE6] pt-3 text-xs text-[#6B6760]">
        <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
          <SlidersHorizontal className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
          <AnimatePresence mode="wait">
            <motion.span
              key={`${idPrefix}-${totalFiltered}-${rangeStart}-${rangeEnd}`}
              initial={{ opacity: 0, y: -4 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, y: 4 }}
              transition={{ duration: 0.18 }}
              className="tabular-nums font-medium text-[#161614] inline-block"
              data-testid={`${idPrefix}-result-count`}
            >
              {mode === 'catalog'
                ? totalFiltered === 0
                  ? '0 imóveis encontrados'
                  : `Exibindo ${rangeStart}–${rangeEnd} de ${totalFiltered} imóveis`
                : `${totalFiltered} ${totalFiltered === 1 ? 'imóvel elegível' : 'imóveis elegíveis'} no filtro territorial`}
            </motion.span>
          </AnimatePresence>
          {mode === 'catalog' && currentPage && totalPages && (
            <>
              <span aria-hidden="true">·</span>
              <span className="tabular-nums">
                Página {currentPage} de {totalPages} (12/pág.)
              </span>
            </>
          )}
          {result.resolvedSummary.length > 0 ? (
            <>
              <span aria-hidden="true">·</span>
              <AnimatePresence mode="wait">
                <motion.span
                  key={result.resolvedSummary.join('·')}
                  initial={{ opacity: 0, x: -6 }}
                  animate={{ opacity: 1, x: 0 }}
                  exit={{ opacity: 0, x: 6 }}
                  transition={{ duration: 0.2 }}
                  className="font-medium text-[#183B2E] inline-block"
                  data-testid={`${idPrefix}-territorial-summary`}
                >
                  {result.resolvedSummary.join(' · ')}
                </motion.span>
              </AnimatePresence>
            </>
          ) : (
            <>
              <span aria-hidden="true">·</span>
              <span>Leitura em RAM (Redis hz:busca · 96 distritos + 50 faixas CEP SP)</span>
            </>
          )}
        </div>

        {hasAnyFilter && (
          <button
            type="button"
            onClick={() => {
              onChangeFilter(EMPTY_TERRITORIAL_FILTER);
              onResetAll();
            }}
            className="font-medium text-[#183B2E] underline-offset-2 hover:underline whitespace-nowrap shrink-0 cursor-pointer"
          >
            Limpar filtros
          </button>
        )}
      </div>
    </div>
  );
};
