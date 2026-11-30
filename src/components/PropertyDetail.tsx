import React, { useEffect, useMemo, useState } from 'react';
import {
  ArrowLeft,
  ArrowRight,
  Building2,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Code2,
  Cookie,
  Images,
  MapPin,
  MessageCircle,
  ShieldCheck,
} from 'lucide-react';
import type { BrokerResolution, Corretor, Imovel, PosPoi } from '../domain/types';
import { buildBrokerWhatsappUrl } from '../domain/brokerCookie';
import { formatDistanceBr, getNearestPois } from '../domain/geoSpatial';
import {
  buildCompletePropertyFaq,
  buildCompleteUnitFaq,
  buildEnrichedDescription,
  buildPageLlmContent,
  buildSeoDisplayTitle,
  buildUnitEnrichedDescription,
  buildUnitSeoDisplayTitle,
  buildUnitSlug,
  formatPublicAddress,
  getPublicEmpreendimentoUnits,
  maskSensitiveAddressInText,
} from '../domain/propertyContent';
import { validatePropertySchema, validateUnitSchema } from '../domain/schemaBuilder';

interface PropertyDetailProps {
  imovel: Imovel;
  pois: PosPoi[];
  corretores: Corretor[];
  brokerResolution: BrokerResolution;
  onApplyCreci: (creci: string) => void;
  onResetCookie: () => void;
  onBack: () => void;
}

const currencyFmt = new Intl.NumberFormat('pt-BR', {
  style: 'currency',
  currency: 'BRL',
  maximumFractionDigits: 0,
});

const originLabels: Record<BrokerResolution['origem'], string> = {
  creci_url: 'Atribuído por CRECI na URL (gravado por 15 dias)',
  cookie_15d: 'Persistido via cookie de 15 dias (hz_broker_15d)',
  corretor_avulso: 'Corretor Master padrão (sem corretor associado)',
};

function statusObraLabel(status: Imovel['statusObra']): string {
  switch (status) {
    case 'lancamento':
      return 'Lançamento';
    case 'em_construcao':
      return 'Em construção';
    case 'pronto':
      return 'Pronto para morar';
    default:
      return 'Revenda curada';
  }
}

export const PropertyDetail: React.FC<PropertyDetailProps> = ({
  imovel,
  pois,
  corretores,
  brokerResolution,
  onApplyCreci,
  onResetCookie,
  onBack,
}) => {
  const [selectedFotoIdx, setSelectedFotoIdx] = useState(0);
  const [showSchemaJson, setShowSchemaJson] = useState(false);
  const [unitDormsFilter, setUnitDormsFilter] = useState<number>(0);
  const [selectedUnitId, setSelectedUnitId] = useState<string | null>(null);

  useEffect(() => {
    setSelectedUnitId(null);
    setSelectedFotoIdx(0);
    setUnitDormsFilter(0);
    setShowSchemaJson(false);
  }, [imovel.id]);

  const openUnitPage = (unitId: string) => {
    setSelectedUnitId(unitId);
    setShowSchemaJson(false);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const backToEmpreendimento = () => {
    setSelectedUnitId(null);
    setShowSchemaJson(false);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const seoTitle = useMemo(() => buildSeoDisplayTitle(imovel), [imovel]);
  const publicAddress = useMemo(() => formatPublicAddress(imovel), [imovel]);
  const publicUnits = useMemo(() => getPublicEmpreendimentoUnits(imovel), [imovel]);

  const activeUnit = useMemo(
    () => (selectedUnitId ? publicUnits.find((u) => u.id === selectedUnitId) ?? null : null),
    [publicUnits, selectedUnitId]
  );

  const activeUnitSlug = useMemo(
    () => (activeUnit ? buildUnitSlug(activeUnit) : null),
    [activeUnit]
  );

  const activeTitle = useMemo(
    () => (activeUnit ? buildUnitSeoDisplayTitle(imovel, activeUnit) : seoTitle),
    [imovel, activeUnit, seoTitle]
  );

  const enrichedDescription = useMemo(
    () =>
      activeUnit
        ? buildUnitEnrichedDescription(imovel, activeUnit, pois)
        : buildEnrichedDescription(imovel, pois),
    [imovel, activeUnit, pois]
  );

  const empreendimentoCanonicalUrl = `https://v2.houzez.com.br/empreendimento/${imovel.slug}`;
  const canonicalUrl = activeUnit && activeUnitSlug
    ? `https://v2.houzez.com.br/imovel/${imovel.slug}/${activeUnitSlug}`
    : `https://v2.houzez.com.br/imovel/${imovel.slug}`;

  const whatsappUrl = buildBrokerWhatsappUrl(
    brokerResolution.corretor,
    activeTitle,
    canonicalUrl
  );

  const nearestPois = useMemo(
    () => getNearestPois(imovel.latitude, imovel.longitude, pois, 4),
    [imovel, pois]
  );

  const unitDormOptions = useMemo(
    () => Array.from(new Set(publicUnits.map((u) => u.dormitorios))).sort((a, b) => a - b),
    [publicUnits]
  );

  const filteredUnits = useMemo(
    () =>
      unitDormsFilter > 0
        ? publicUnits.filter((u) => u.dormitorios === unitDormsFilter)
        : publicUnits,
    [publicUnits, unitDormsFilter]
  );

  const siblingUnits = useMemo(
    () => (activeUnit ? publicUnits.filter((u) => u.id !== activeUnit.id) : []),
    [publicUnits, activeUnit]
  );

  const completeFaq = useMemo(
    () =>
      activeUnit
        ? buildCompleteUnitFaq(imovel, activeUnit, pois)
        : buildCompletePropertyFaq(imovel, pois),
    [imovel, activeUnit, pois]
  );

  const pageLlm = useMemo(
    () =>
      activeUnit
        ? buildPageLlmContent('unit', { imovel, unit: activeUnit, pois })
        : buildPageLlmContent('property', { imovel, pois }),
    [imovel, activeUnit, pois]
  );

  const schemaReport = useMemo(
    () =>
      activeUnit
        ? validateUnitSchema(imovel, activeUnit, brokerResolution.corretor, 'https://v2.houzez.com.br', pois)
        : validatePropertySchema(imovel, brokerResolution.corretor, 'https://v2.houzez.com.br', pois),
    [imovel, activeUnit, brokerResolution.corretor, pois]
  );

  const activeFoto = imovel.fotos[selectedFotoIdx] ?? imovel.fotos[0];

  const activeUnitPricePerSqm =
    activeUnit && activeUnit.preco >= 1000 && activeUnit.areaPrivativa > 0
      ? Math.round(activeUnit.preco / activeUnit.areaPrivativa)
      : null;

  const activeUnitStatusLabel =
    activeUnit?.statusUnidade === 'vendido'
      ? 'Vendido'
      : activeUnit?.statusUnidade === 'reservado'
        ? 'Reservado'
        : 'Disponível';

  return (
    <div className="mx-auto max-w-[1360px] px-4 py-6 sm:px-6 sm:py-8">
      <script
        type="application/ld+json"
        data-testid="page-schema-jsonld"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(schemaReport.graph) }}
      />

      {/* Navegação / Breadcrumb editorial */}
      {activeUnit ? (
        <div className="mb-6 space-y-3">
          <nav
            aria-label="Navegação estrutural do imóvel"
            data-testid="unit-breadcrumb"
            className="flex flex-wrap items-center gap-1.5 text-xs text-[#6B6760]"
          >
            <button
              type="button"
              onClick={onBack}
              className="font-medium text-[#57544E] hover:text-[#161614] cursor-pointer"
            >
              Catálogo
            </button>
            <span aria-hidden="true">/</span>
            <span>{imovel.bairro}</span>
            <span aria-hidden="true">/</span>
            <button
              type="button"
              onClick={backToEmpreendimento}
              className="font-medium text-[#183B2E] hover:underline cursor-pointer"
            >
              Empreendimento ({publicUnits.length} {publicUnits.length === 1 ? 'unidade' : 'unidades'})
            </button>
            <span aria-hidden="true">/</span>
            <span className="font-medium text-[#161614] break-words">{activeTitle}</span>
          </nav>

          <div className="flex flex-wrap items-center justify-between gap-3">
            <button
              type="button"
              data-testid="back-to-empreendimento-btn"
              onClick={backToEmpreendimento}
              className="inline-flex items-center gap-2 rounded-lg border border-[#D4CEC3] bg-white px-3.5 py-2 text-xs font-semibold text-[#161614] transition-colors hover:bg-[#F2EFE9] cursor-pointer"
            >
              <ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Voltar à página do empreendimento</span>
            </button>
            <span
              data-testid="unit-canonical-path"
              className="font-mono text-[11px] text-[#6B6760] break-all"
            >
              /imovel/{imovel.slug}/{activeUnitSlug}
            </span>
          </div>
        </div>
      ) : (
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
          <button
            type="button"
            onClick={onBack}
            className="inline-flex items-center gap-2 text-sm font-medium text-[#57544E] hover:text-[#161614] cursor-pointer"
          >
            <ArrowLeft className="h-4 w-4" aria-hidden="true" />
            <span>Voltar ao catálogo</span>
          </button>
          <span className="font-mono text-[11px] text-[#6B6760] break-all">
            /empreendimento/{imovel.slug} · {publicUnits.length}{' '}
            {publicUnits.length === 1 ? 'imóvel individual' : 'imóveis individuais'}
          </span>
        </div>
      )}

      <div className="grid grid-cols-1 gap-8 lg:grid-cols-12">
        {/* Left: Gallery + Metrics + Units/Siblings + LLM Blocks + FAQ + Schema */}
        <div className="min-w-0 space-y-8 lg:col-span-8">
          <div className="overflow-hidden rounded-xl border border-[#E5E0D8] bg-white">
            <div className="relative aspect-[16/10] w-full overflow-hidden bg-[#EAE6DF]">
              {activeFoto && (
                <img
                  src={activeFoto.url}
                  alt={maskSensitiveAddressInText(activeFoto.alt)}
                  referrerPolicy="no-referrer"
                  className="h-full w-full object-cover"
                />
              )}
              <div className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/90 via-black/55 to-transparent p-4 pt-12 sm:p-8 sm:pt-14">
                <p className="text-[11px] font-bold text-white sm:text-sm [text-shadow:0_1px_6px_rgba(0,0,0,0.65)]">
                  {activeUnit ? (
                    <>
                      <span>Página individual do imóvel · {activeUnitStatusLabel}</span>
                      {' · '}
                      <span>{publicAddress}</span>
                    </>
                  ) : (
                    <>
                      {publicAddress}{' '}
                      <span className="font-mono text-white/90">· {imovel.oruloId}</span>
                    </>
                  )}
                </p>
                <h1
                  data-testid="detail-page-title"
                  className="font-editorial mt-1 text-xl font-bold leading-tight text-white sm:mt-1.5 sm:text-4xl [text-shadow:0_2px_10px_rgba(0,0,0,0.7)]"
                >
                  {activeTitle}
                </h1>
              </div>
              {imovel.fotos.length > 1 && (
                <>
                  <div
                    data-testid="gallery-counter"
                    className="pointer-events-none absolute right-3 top-3 sm:right-4 sm:top-4 inline-flex items-center gap-1.5 rounded-lg bg-black/70 px-2.5 py-1 sm:px-3 sm:py-1.5 font-mono text-[11px] sm:text-xs font-semibold text-white backdrop-blur-sm"
                  >
                    <Images className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>
                      {selectedFotoIdx + 1} / {imovel.fotos.length} fotos
                    </span>
                  </div>
                  <button
                    type="button"
                    aria-label="Foto anterior"
                    onClick={() =>
                      setSelectedFotoIdx((prev) => (prev - 1 + imovel.fotos.length) % imovel.fotos.length)
                    }
                    className="absolute left-3 top-[30%] sm:top-1/2 -translate-y-1/2 inline-flex h-9 w-9 sm:h-10 sm:w-10 items-center justify-center rounded-full bg-black/55 text-white transition-colors hover:bg-black/80 cursor-pointer"
                  >
                    <ChevronLeft className="h-5 w-5" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    aria-label="Próxima foto"
                    onClick={() => setSelectedFotoIdx((prev) => (prev + 1) % imovel.fotos.length)}
                    className="absolute right-3 top-[30%] sm:top-1/2 -translate-y-1/2 inline-flex h-9 w-9 sm:h-10 sm:w-10 items-center justify-center rounded-full bg-black/55 text-white transition-colors hover:bg-black/80 cursor-pointer"
                  >
                    <ChevronRight className="h-5 w-5" aria-hidden="true" />
                  </button>
                </>
              )}
            </div>
            {imovel.fotos.length > 1 && (
              <div className="flex gap-3 overflow-x-auto border-t border-[#E5E0D8] bg-[#FAF9F6] p-3" data-testid="gallery-thumbs">
                {imovel.fotos.map((foto, idx) => (
                  <button
                    key={foto.id}
                    type="button"
                    onClick={() => setSelectedFotoIdx(idx)}
                    className={`relative h-16 w-24 shrink-0 overflow-hidden rounded-lg border-2 transition-opacity cursor-pointer ${
                      idx === selectedFotoIdx
                        ? 'border-[#183B2E] opacity-100'
                        : 'border-transparent opacity-70 hover:opacity-100'
                    }`}
                  >
                    <img
                      src={foto.url}
                      alt={foto.alt}
                      referrerPolicy="no-referrer"
                      className="h-full w-full object-cover"
                    />
                  </button>
                ))}
              </div>
            )}
          </div>

          {/* Core Summary & Metrics */}
          <section className="rounded-xl border border-[#E5E0D8] bg-white p-6 sm:p-8">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="font-editorial text-xl font-medium text-[#161614]">
                {activeUnit
                  ? 'Características próprias desta unidade'
                  : 'Descrição completa do empreendimento'}
              </h2>
              {activeUnit && (
                <span className="font-mono text-xs font-semibold text-[#183B2E]">
                  {activeUnitStatusLabel}
                </span>
              )}
            </div>

            <p className="mt-3 text-base leading-relaxed text-[#4A4742]" data-testid="property-description">
              {enrichedDescription}
            </p>

            {activeUnit ? (
              <div
                data-testid="unit-metrics"
                className="mt-6 grid grid-cols-2 gap-4 border-t border-[#EFECE6] pt-6 sm:grid-cols-4"
              >
                <div>
                  <p className="text-xs text-[#6B6760]">Valor desta unidade</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {activeUnit.preco >= 1000 ? currencyFmt.format(activeUnit.preco) : 'Sob consulta'}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Valor por m² privativo</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#183B2E]">
                    {activeUnitPricePerSqm ? `${currencyFmt.format(activeUnitPricePerSqm)}/m²` : 'Sob consulta'}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Área privativa</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {Math.round(activeUnit.areaPrivativa)} m²
                    {activeUnit.areaTotal && activeUnit.areaTotal > activeUnit.areaPrivativa
                      ? ` (${Math.round(activeUnit.areaTotal)} m² total)`
                      : ''}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Status da obra</p>
                  <p className="font-mono mt-1 text-base font-semibold text-[#161614]">
                    {statusObraLabel(imovel.statusObra)}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Dormitórios</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {activeUnit.dormitorios} {activeUnit.dormitorios === 1 ? 'dormitório' : 'dormitórios'}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Suítes</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {activeUnit.suites} {activeUnit.suites === 1 ? 'suíte' : 'suítes'}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Vagas de garagem</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {activeUnit.vagas} {activeUnit.vagas === 1 ? 'vaga' : 'vagas'}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Empreendimento</p>
                  <button
                    type="button"
                    onClick={backToEmpreendimento}
                    className="mt-1 text-left text-xs font-semibold text-[#183B2E] underline underline-offset-4 hover:text-[#122D23] cursor-pointer"
                  >
                    Ver todas as {publicUnits.length} unidades
                  </button>
                </div>
              </div>
            ) : (
              <div className="mt-6 grid grid-cols-2 gap-4 border-t border-[#EFECE6] pt-6 sm:grid-cols-3">
                <div>
                  <p className="text-xs text-[#6B6760]">A partir de</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {currencyFmt.format(imovel.precoMin)}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Metragem privativa</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {imovel.areaMin}–{imovel.areaMax} m²
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Status</p>
                  <p className="font-mono mt-1 text-base font-semibold text-[#161614]">
                    {statusObraLabel(imovel.statusObra)}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Dormitórios</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {imovel.dormitoriosMax > imovel.dormitoriosMin
                      ? `${imovel.dormitoriosMin}–${imovel.dormitoriosMax} dorm.`
                      : `${imovel.dormitoriosMin}+ dorm.`}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Suítes</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {imovel.suitesMin} {imovel.suitesMin === 1 ? 'suíte' : 'suítes'}
                  </p>
                </div>
                <div>
                  <p className="text-xs text-[#6B6760]">Vagas</p>
                  <p className="font-mono mt-1 text-base font-semibold tabular-nums text-[#161614]">
                    {imovel.vagasMin} {imovel.vagasMin === 1 ? 'vaga' : 'vagas'}
                  </p>
                </div>
              </div>
            )}
          </section>

          {/* Empreendimento -> Lista de páginas individuais OR Unidade -> Outras unidades irmãs */}
          {!activeUnit ? (
            <section
              data-testid="empreendimento-units"
              className="rounded-xl border border-[#E5E0D8] bg-white p-6 sm:p-8"
            >
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <p className="text-xs font-semibold text-[#8F6B3E]">
                    Página do empreendimento · Páginas individuais por imóvel e tipologia
                  </p>
                  <h2 className="font-editorial mt-1 text-2xl font-medium text-[#161614]">
                    Imóveis disponíveis neste empreendimento ({filteredUnits.length})
                  </h2>
                </div>
                {unitDormOptions.length > 1 && (
                  <div className="flex flex-wrap gap-1.5" aria-label="Filtrar unidades por dormitórios">
                    <button
                      type="button"
                      onClick={() => setUnitDormsFilter(0)}
                      className={`rounded-md border px-2.5 py-1 text-xs font-medium cursor-pointer ${
                        unitDormsFilter === 0
                          ? 'border-[#183B2E] bg-[#183B2E] text-white'
                          : 'border-[#E5E0D8] bg-[#FAF9F6] text-[#4A4742] hover:bg-[#F2EFE9]'
                      }`}
                    >
                      Todas ({publicUnits.length})
                    </button>
                    {unitDormOptions.map((d) => (
                      <button
                        key={d}
                        type="button"
                        onClick={() => setUnitDormsFilter(d)}
                        className={`rounded-md border px-2.5 py-1 text-xs font-medium cursor-pointer ${
                          unitDormsFilter === d
                            ? 'border-[#183B2E] bg-[#183B2E] text-white'
                            : 'border-[#E5E0D8] bg-[#FAF9F6] text-[#4A4742] hover:bg-[#F2EFE9]'
                        }`}
                      >
                        {d} dorm.
                      </button>
                    ))}
                  </div>
                )}
              </div>

              <div className="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
                {filteredUnits.map((unit) => {
                  const unitSlug = buildUnitSlug(unit);
                  const unitUrl = `https://v2.houzez.com.br/imovel/${imovel.slug}/${unitSlug}`;
                  const unitWa = buildBrokerWhatsappUrl(
                    brokerResolution.corretor,
                    `${seoTitle} — ${unit.tipologiaNome} (${Math.round(unit.areaPrivativa)} m²)`,
                    unitUrl
                  );
                  const statusTxt =
                    unit.statusUnidade === 'vendido'
                      ? 'Vendido'
                      : unit.statusUnidade === 'reservado'
                        ? 'Reservado'
                        : 'Disponível';
                  const priceSqm =
                    unit.preco >= 1000 && unit.areaPrivativa > 0
                      ? Math.round(unit.preco / unit.areaPrivativa)
                      : null;

                  return (
                    <article
                      key={unit.id}
                      data-testid={`unit-card-${unit.id}`}
                      className="flex flex-col justify-between rounded-xl border border-[#E5E0D8] bg-[#FAF9F6] p-4 transition-colors hover:border-[#C9C1B3]"
                    >
                      <div>
                        <div className="flex items-start justify-between gap-2">
                          <h3 className="text-sm font-semibold text-[#161614]">
                            <button
                              type="button"
                              onClick={() => openUnitPage(unit.id)}
                              className="text-left hover:text-[#183B2E] hover:underline underline-offset-4 cursor-pointer"
                            >
                              {unit.tipologiaNome}
                            </button>
                          </h3>
                          <span className="shrink-0 font-mono text-[11px] font-semibold text-[#183B2E]">
                            {statusTxt}
                          </span>
                        </div>
                        <p className="mt-1.5 font-mono text-xs tabular-nums text-[#4A4742]">
                          {Math.round(unit.areaPrivativa)} m² privativos
                          {unit.areaTotal && unit.areaTotal > unit.areaPrivativa
                            ? ` (${Math.round(unit.areaTotal)} m² total)`
                            : ''}{' '}
                          · {unit.dormitorios} dorm. · {unit.suites}{' '}
                          {unit.suites === 1 ? 'suíte' : 'suítes'} · {unit.vagas}{' '}
                          {unit.vagas === 1 ? 'vaga' : 'vagas'}
                        </p>
                      </div>

                      <div className="mt-4 space-y-3 border-t border-[#E5E0D8] pt-3">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                          <span className="font-mono text-sm font-semibold tabular-nums text-[#161614]">
                            {unit.preco >= 1000 ? currencyFmt.format(unit.preco) : 'Sob consulta'}
                          </span>
                          {priceSqm && (
                            <span className="font-mono text-[11px] tabular-nums text-[#6B6760]">
                              {currencyFmt.format(priceSqm)}/m²
                            </span>
                          )}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                          <button
                            type="button"
                            data-testid={`open-unit-page-${unit.id}`}
                            onClick={() => openUnitPage(unit.id)}
                            className="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg border border-[#183B2E] bg-white px-3 py-1.5 text-xs font-semibold text-[#183B2E] transition-colors hover:bg-[#183B2E] hover:text-white whitespace-nowrap cursor-pointer"
                          >
                            <span>Ver página do imóvel</span>
                            <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                          </button>
                          <a
                            href={unitWa}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-[#15803D] px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-[#166534] whitespace-nowrap"
                          >
                            <MessageCircle className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Consultar unidade</span>
                          </a>
                        </div>
                      </div>
                    </article>
                  );
                })}
              </div>
              <p className="mt-4 text-xs text-[#6B6760]">
                Cada unidade possui página indexável própria (/imovel/{imovel.slug}/...) com características dedicadas. Por privacidade comercial, numeração de apartamento e número exato da via ficam restritos ao atendimento consultivo e dados estruturados.
              </p>
            </section>
          ) : (
            <section
              data-testid="sibling-units-section"
              className="rounded-xl border border-[#E5E0D8] bg-white p-6 sm:p-8"
            >
              <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                  <p className="text-xs font-semibold text-[#8F6B3E]">
                    Mesmo empreendimento em {imovel.bairro} · Comparativo de plantas
                  </p>
                  <h2 className="font-editorial mt-1 text-2xl font-medium text-[#161614]">
                    {siblingUnits.length > 0
                      ? `Outros imóveis disponíveis neste empreendimento (${siblingUnits.length})`
                      : 'Página principal do empreendimento'}
                  </h2>
                </div>
                <button
                  type="button"
                  onClick={backToEmpreendimento}
                  className="inline-flex items-center gap-1.5 rounded-lg border border-[#D4CEC3] bg-[#FAF9F6] px-3.5 py-2 text-xs font-semibold text-[#161614] hover:bg-[#F2EFE9] cursor-pointer"
                >
                  <Building2 className="h-3.5 w-3.5 text-[#183B2E]" aria-hidden="true" />
                  <span>Ver página completa do empreendimento</span>
                </button>
              </div>

              {siblingUnits.length > 0 && (
                <div className="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
                  {siblingUnits.map((sib) => {
                    const sibPriceSqm =
                      sib.preco >= 1000 && sib.areaPrivativa > 0
                        ? Math.round(sib.preco / sib.areaPrivativa)
                        : null;
                    return (
                      <article
                        key={sib.id}
                        className="flex flex-col justify-between rounded-xl border border-[#E5E0D8] bg-[#FAF9F6] p-4"
                      >
                        <div>
                          <div className="flex items-start justify-between gap-2">
                            <h3 className="text-sm font-semibold text-[#161614]">
                              <button
                                type="button"
                                onClick={() => openUnitPage(sib.id)}
                                className="text-left hover:text-[#183B2E] hover:underline underline-offset-4 cursor-pointer"
                              >
                                {sib.tipologiaNome}
                              </button>
                            </h3>
                            <span className="shrink-0 font-mono text-[11px] font-semibold text-[#183B2E]">
                              {sib.statusUnidade === 'vendido'
                                ? 'Vendido'
                                : sib.statusUnidade === 'reservado'
                                  ? 'Reservado'
                                  : 'Disponível'}
                            </span>
                          </div>
                          <p className="mt-1.5 font-mono text-xs tabular-nums text-[#4A4742]">
                            {Math.round(sib.areaPrivativa)} m² privativos · {sib.dormitorios} dorm. ·{' '}
                            {sib.suites} {sib.suites === 1 ? 'suíte' : 'suítes'} · {sib.vagas}{' '}
                            {sib.vagas === 1 ? 'vaga' : 'vagas'}
                          </p>
                        </div>

                        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-[#E5E0D8] pt-3">
                          <div>
                            <p className="font-mono text-sm font-semibold tabular-nums text-[#161614]">
                              {sib.preco >= 1000 ? currencyFmt.format(sib.preco) : 'Sob consulta'}
                            </p>
                            {sibPriceSqm && (
                              <p className="font-mono text-[11px] tabular-nums text-[#6B6760]">
                                {currencyFmt.format(sibPriceSqm)}/m²
                              </p>
                            )}
                          </div>
                          <button
                            type="button"
                            data-testid={`open-sibling-unit-${sib.id}`}
                            onClick={() => openUnitPage(sib.id)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-[#183B2E] bg-white px-3 py-1.5 text-xs font-semibold text-[#183B2E] transition-colors hover:bg-[#183B2E] hover:text-white cursor-pointer"
                          >
                            <span>Ver página do imóvel</span>
                            <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
                          </button>
                        </div>
                      </article>
                    );
                  })}
                </div>
              )}
            </section>
          )}

          {/* Blocos LLM & Keywords Locais */}
          <section
            data-testid="page-llm-block"
            className="rounded-xl border border-[#E5E0D8] bg-white p-6 sm:p-8"
          >
            <p className="text-xs font-semibold text-[#8F6B3E]">{pageLlm.eyebrow}</p>
            <h2 className="font-editorial mt-1 text-2xl font-medium text-[#161614]">
              {activeUnit
                ? `Análise editorial da unidade de ${Math.round(activeUnit.areaPrivativa)} m² e entorno`
                : 'Análise do empreendimento e contexto urbano'}
            </h2>
            <p className="mt-2 text-sm leading-relaxed text-[#4A4742]">
              {pageLlm.marketInsight}
            </p>

            <div className="mt-5 grid grid-cols-1 gap-6 md:grid-cols-2">
              <div className="space-y-2">
                <h3 className="text-sm font-semibold text-[#183B2E]">Diferenciais construtivos</h3>
                <ul className="space-y-2 text-sm leading-relaxed text-[#4A4742]">
                  {imovel.blocosLlm.diferenciais.map((dif) => (
                    <li key={dif} className="flex items-start gap-2">
                      <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-[#183B2E]" aria-hidden="true" />
                      <span>{maskSensitiveAddressInText(dif)}</span>
                    </li>
                  ))}
                </ul>
              </div>

              <div className="space-y-4">
                <div>
                  <h3 className="text-sm font-semibold text-[#183B2E]">Perfil indicado</h3>
                  <p className="mt-1 text-sm leading-relaxed text-[#4A4742]">
                    {activeUnit ? pageLlm.summary : maskSensitiveAddressInText(imovel.blocosLlm.perfilIdeal)}
                  </p>
                </div>
                <div>
                  <h3 className="text-sm font-semibold text-[#183B2E]">Entorno e mobilidade</h3>
                  <p className="mt-1 text-sm leading-relaxed text-[#4A4742]">
                    {maskSensitiveAddressInText(imovel.blocosLlm.contextoUrbano)}
                  </p>
                </div>
              </div>
            </div>

            {/* Proximidades ST_Distance_Sphere */}
            <div className="mt-6 border-t border-[#EFECE6] pt-6">
              <h3 className="text-sm font-semibold text-[#161614]">
                Proximidades medidas (ST_Distance_Sphere)
              </h3>
              <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                {nearestPois.map(({ poi, distanceMeters }) => (
                  <div
                    key={poi.id}
                    className="flex items-center justify-between gap-2 rounded-lg border border-[#EFECE6] bg-[#FAF9F6] px-3.5 py-2.5 text-xs"
                  >
                    <span className="flex items-center gap-2 text-[#161614]">
                      <MapPin className="h-3.5 w-3.5 shrink-0 text-[#8F6B3E]" aria-hidden="true" />
                      <span>{poi.nome}</span>
                    </span>
                    <span className="shrink-0 font-mono font-semibold tabular-nums text-[#183B2E]">
                      {formatDistanceBr(distanceMeters)}
                    </span>
                  </div>
                ))}
              </div>
            </div>

            {/* Keywords Locais sem pill spam */}
            <div className="mt-6 border-t border-[#EFECE6] pt-5">
              <p className="text-xs font-semibold text-[#6B6760]">
                Termos de busca semânticos atendidos nesta página
              </p>
              <p className="mt-1.5 text-sm text-[#4A4742]">
                {(activeUnit ? pageLlm.keywords : imovel.keywordsLocais).join(' · ')}
              </p>
            </div>
          </section>

          {/* FAQ Estruturado Completo (FAQPage Schema >= 6 Q&As) */}
          <section
            data-testid="property-faq"
            className="rounded-xl border border-[#E5E0D8] bg-white p-6 sm:p-8"
          >
            <div className="flex flex-wrap items-baseline justify-between gap-2">
              <h2 className="font-editorial text-2xl font-medium text-[#161614]">
                {activeUnit
                  ? `Perguntas frequentes sobre esta unidade de ${Math.round(activeUnit.areaPrivativa)} m² em ${imovel.bairro}`
                  : `Perguntas frequentes sobre este imóvel em ${imovel.bairro}`}
              </h2>
              <span className="font-mono text-xs text-[#6B6760]">
                {completeFaq.length} tópicos no FAQPage Schema
              </span>
            </div>
            <dl className="mt-5 divide-y divide-[#EFECE6]">
              {completeFaq.map((item) => (
                <div key={item.pergunta} className="py-4 first:pt-0 last:pb-0">
                  <dt className="text-sm font-semibold text-[#161614]">
                    {item.pergunta}
                  </dt>
                  <dd className="mt-1.5 text-sm leading-relaxed text-[#4A4742]">
                    {item.resposta}
                  </dd>
                </div>
              ))}
            </dl>
          </section>

          {/* JSON-LD Rich Results Validator */}
          <section className="rounded-xl border border-[#E5E0D8] bg-white p-6">
            <div className="flex flex-wrap items-center justify-between gap-4">
              <div className="flex items-center gap-2.5">
                <ShieldCheck className="h-5 w-5 shrink-0 text-[#183B2E]" aria-hidden="true" />
                <div>
                  <h2 className="text-sm font-semibold text-[#161614]">
                    {activeUnit
                      ? 'Schema JSON-LD (@graph) da unidade individual validado'
                      : 'Schema JSON-LD (@graph) do empreendimento validado'}
                  </h2>
                  <p className="text-xs text-[#6B6760]">
                    {schemaReport.entityCount} entidades · {schemaReport.errors.length} erros ·{' '}
                    {schemaReport.warnings.length} avisos
                  </p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShowSchemaJson((prev) => !prev)}
                className="inline-flex items-center gap-1.5 rounded-lg border border-[#E5E0D8] px-3 py-1.5 text-xs font-medium text-[#161614] hover:bg-[#FAF9F6] cursor-pointer"
              >
                <Code2 className="h-3.5 w-3.5" aria-hidden="true" />
                <span>{showSchemaJson ? 'Ocultar JSON-LD' : 'Inspecionar JSON-LD'}</span>
              </button>
            </div>

            {showSchemaJson && (
              <pre className="mt-4 max-h-80 overflow-auto rounded-lg bg-[#161614] p-4 font-mono text-[11px] leading-relaxed text-[#E7E3DA]">
                {JSON.stringify(schemaReport.graph, null, 2)}
              </pre>
            )}
          </section>
        </div>

        {/* Right: Sticky Broker Card (15-day Cookie, CRECI/Avulso, CTA com "porque", ZERO "Ligar Agora") */}
        <aside className="min-w-0 space-y-5 lg:col-span-4">
          <div className="sticky top-24 space-y-5">
            <div
              data-testid="broker-card"
              className="rounded-xl border border-[#E5E0D8] bg-white p-6"
            >
              <p className="text-xs font-semibold text-[#8F6B3E]">
                Consultor responsável pelo atendimento
              </p>

              <div className="mt-4 flex items-start justify-between gap-3 border-b border-[#EFECE6] pb-4">
                <div>
                  <h2 className="font-editorial text-xl font-medium text-[#161614]">
                    {brokerResolution.corretor.nome}
                  </h2>
                  <p className="font-mono mt-0.5 text-xs font-medium text-[#183B2E]">
                    {brokerResolution.corretor.creciExibicao}
                  </p>
                  <p className="mt-1 text-xs text-[#6B6760]">
                    {brokerResolution.corretor.especialidade}
                  </p>
                  {brokerResolution.corretor.email && (
                    <p className="mt-1 text-xs text-[#57544E] break-all">
                      {brokerResolution.corretor.email}
                    </p>
                  )}
                </div>
              </div>

              {/* Resumo rápido da unidade quando em página individual */}
              {activeUnit && (
                <div className="mt-4 rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] p-3.5">
                  <p className="text-[11px] font-semibold text-[#8F6B3E]">Unidade selecionada</p>
                  <p className="mt-0.5 text-sm font-semibold text-[#161614]">
                    {activeUnit.tipologiaNome} · {Math.round(activeUnit.areaPrivativa)} m²
                  </p>
                  <p className="mt-1 font-mono text-sm font-semibold tabular-nums text-[#183B2E]">
                    {activeUnit.preco >= 1000 ? currencyFmt.format(activeUnit.preco) : 'Sob consulta'}
                    {activeUnitPricePerSqm ? ` (${currencyFmt.format(activeUnitPricePerSqm)}/m²)` : ''}
                  </p>
                </div>
              )}

              {/* CTA fundamentado com "porque" */}
              <div className="mt-4 rounded-lg bg-[#F2EFE9] p-4">
                <p className="text-xs font-semibold text-[#161614]">Por que consultar hoje</p>
                <p className="mt-1 text-sm leading-relaxed text-[#4A4742]">
                  {activeUnit
                    ? `Consulte a planta de ${Math.round(activeUnit.areaPrivativa)} m² no WhatsApp porque disponibilidade por andar, posição solar e condição comercial variam diariamente em ${imovel.bairro}.`
                    : imovel.ctaPorque}
                </p>
              </div>

              {/* Exclusivamente WhatsApp — regra obrigatória: SEM botão "Ligar Agora" */}
              <a
                href={whatsappUrl}
                target="_blank"
                rel="noopener noreferrer"
                className="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-[#15803D] px-5 py-3 text-sm font-semibold text-white transition-colors hover:bg-[#166534]"
              >
                <MessageCircle className="h-4 w-4" aria-hidden="true" />
                <span>
                  {activeUnit
                    ? 'Consultar esta unidade no WhatsApp'
                    : 'Receber tabela no WhatsApp'}
                </span>
              </a>

              {activeUnit && (
                <button
                  type="button"
                  onClick={backToEmpreendimento}
                  className="mt-2.5 inline-flex w-full items-center justify-center gap-2 rounded-lg border border-[#D4CEC3] bg-white px-4 py-2.5 text-xs font-semibold text-[#161614] transition-colors hover:bg-[#FAF9F6] cursor-pointer"
                >
                  <Building2 className="h-3.5 w-3.5 text-[#183B2E]" aria-hidden="true" />
                  <span>Ver todas as unidades do empreendimento</span>
                </button>
              )}

              <div className="mt-4 flex items-start gap-2 text-xs text-[#6B6760]">
                <Cookie className="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#8F6B3E]" aria-hidden="true" />
                <span>
                  {originLabels[brokerResolution.origem]} · válido por{' '}
                  <strong className="tabular-nums text-[#161614]">
                    {brokerResolution.diasRestantes} dias
                  </strong>
                  .
                </span>
              </div>
              <p className="mt-3 break-all font-mono text-[10px] text-[#8A857C]">
                Empreendimento: {empreendimentoCanonicalUrl.replace('https://', '')}
              </p>
            </div>

            {/* Simulador de Atribuição por CRECI / Avulso */}
            <div className="rounded-xl border border-[#E5E0D8] bg-white p-5">
              <p className="text-xs font-semibold text-[#161614]">
                Testar regra de CRECI dinâmico (Cookie 15 dias)
              </p>
              <p className="mt-1 text-xs text-[#6B6760]">
                Simula o acesso via parâmetro <code className="font-mono">?creci=...</code> ou
                limpeza do cookie para fallback no corretor avulso.
              </p>

              <div className="mt-3 flex flex-wrap gap-2">
                {corretores
                  .filter((c) => !c.isAvulso)
                  .map((c) => (
                    <button
                      key={c.id}
                      type="button"
                      onClick={() => onApplyCreci(c.creciNormalizado)}
                      className={`rounded-md border px-2.5 py-1.5 font-mono text-xs transition-colors cursor-pointer ${
                        brokerResolution.corretor.creciNormalizado === c.creciNormalizado
                          ? 'border-[#183B2E] bg-[#183B2E] text-white'
                          : 'border-[#E5E0D8] bg-[#FAF9F6] text-[#161614] hover:bg-[#F2EFE9]'
                      }`}
                    >
                      ?creci={c.creciNormalizado}
                    </button>
                  ))}
                <button
                  type="button"
                  onClick={onResetCookie}
                  className="rounded-md border border-[#D4CEC3] bg-white px-2.5 py-1.5 text-xs font-medium text-[#57544E] hover:bg-[#FAF9F6] cursor-pointer"
                >
                  Limpar cookie (Avulso)
                </button>
              </div>
            </div>
          </div>
        </aside>
      </div>
    </div>
  );
};
