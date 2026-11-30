import type { FaqItem, Imovel, PageLlmContent, PosPoi, StatusObra, Tipologia, UnidadeImovel } from './types';
import { formatDistanceBr, getNearestPois } from './geoSpatial';

const TIPOLOGIA_LABEL: Record<Tipologia, string> = {
  apartamento: 'Apartamento',
  cobertura: 'Cobertura',
  casa: 'Casa suspensa',
  studio: 'Studio / Loft',
  comercial: 'Imóvel comercial',
};

const TIPOLOGIA_PROSE: Record<Tipologia, string> = {
  apartamento: 'apartamento',
  cobertura: 'cobertura',
  casa: 'casa suspensa',
  studio: 'studio / loft',
  comercial: 'conjunto comercial',
};

const STATUS_PROSE: Record<StatusObra, string> = {
  lancamento: 'em fase de lançamento',
  em_construcao: 'em construção',
  pronto: 'pronto para morar',
  usado: 'de revenda selecionada',
};

const currencyFmt = new Intl.NumberFormat('pt-BR', {
  style: 'currency',
  currency: 'BRL',
  maximumFractionDigits: 0,
});

function escapeRegExp(value: string): string {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Remove número da rua e número de apartamento/unidade/bloco para exibição pública.
 * Mantém nomes de logradouros que possuem números próprios (ex.: "Rua 24 de Maio", "Av. 9 de Julho").
 */
export function maskPublicStreet(logradouro: string): string {
  let s = (logradouro || '').trim();
  if (!s) return '';

  // Remove complementos de unidade/apto/bloco/torre
  s = s.replace(
    /(?:\s*[-–,/]\s*|\s+)(?:apto?\.?|apartamento|ap\.?|unid(?:ade)?\.?|conj(?:unto)?\.?|cj\.?|sala|sl\.?|bloco|bl\.?|torre|lote|quadra|andar|pav(?:imento)?\.?|cobertura|loja|lj\.?)\b.*$/i,
    ''
  );

  // Remove indicação explícita nº / número / s/n
  s = s.replace(/,?\s*(?:n[º°o\.]*|num(?:ero|éro)?\.?)\s*(?:\d+[a-zA-Z0-9\-\/]*|s\/n).*$/i, '');

  // Remove vírgula seguida do número da rua (ex.: "Alameda Itu, 1140" -> "Alameda Itu")
  s = s.replace(/,\s*(?:\d+[a-zA-Z0-9\-\/]*|s\/n).*$/i, '');

  // Remove número solto ao final da via (ex.: "Rua Oscar Freire 1234"), preservando ex.: "Rua 15"
  if (!/^(?:Rua|R\.|Avenida|Av\.|Alameda|Al\.|Travessa|Tv\.|Praça|Praca|Largo)\s+\d+[a-zA-Z]?$/i.test(s)) {
    s = s.replace(/\s+\d+[a-zA-Z]?$/, '');
  }

  s = s.replace(/[,;\-\s]+$/, '').trim();
  if (
    !s ||
    /^(?:rua|r\.?|avenida|av\.?|alameda|al\.?|travessa|tv\.?|estrada|est\.?|praça|praca|pç\.?|largo|rodovia|rod\.?)$/i.test(
      s
    )
  ) {
    return '';
  }

  return s;
}

/**
 * Remove números de rua e números de apartamento/unidade dentro de textos livres (descrições/FAQs),
 * preservando metragens, dormitórios, suítes e vagas.
 */
export function maskSensitiveAddressInText(text: string): string {
  let out = (text || '').trim();
  if (!out) return '';

  // Remove número após nome de logradouro
  out = out.replace(
    /(\b(?:Rua|R\.|Avenida|Av\.|Alameda|Al\.|Travessa|Tv\.|Estrada|Est\.|Praça|Praca|Pç\.|Largo|Rodovia|Rod\.)\s+[^,.\n;]{2,65}?)\s*(?:,\s*|\s+n[º°o\.]*\s*)(?:\d+[a-zA-Z0-9\-\/]*|s\/n)(?:\s*[-–,]?\s*(?:apto?\.?|apartamento|ap\.?|unid(?:ade)?\.?|conj(?:unto)?\.?|cj\.?|bloco|bl\.?|torre)\s*[a-zA-Z0-9º°ª\-/]*)?/gi,
    '$1'
  );

  // Remove referências explícitas de apartamento/unidade/conjunto com número sem afetar "apartamento 3 dormitórios"
  out = out.replace(
    /(?:,\s*|\s*[-–]\s*|\s+)?\b(?:apto?\.?|ap\.?|apartamento(?=\s+(?:n[º°\.]*\s*)?\d+\b(?!\s*(?:dorm|su[íi]te|quarto|vaga|m²|m2|metro|andar|banheiro|por\s+andar)))|unid(?:ade)?\.?|conj(?:unto)?\.?|cj\.?)\s*(?:n[º°\.]*\s*)?\d+[a-zA-Z0-9\-\/]*\b/gi,
    ''
  );

  return out.replace(/\s{2,}/g, ' ').replace(/\s+([,.;])/g, '$1').trim();
}

/**
 * Gera o título comercial/SEO alterado (sem o nome original do empreendimento e sem número de rua/apto).
 */
export function buildSeoDisplayTitle(imovel: Imovel): string {
  const tipo = TIPOLOGIA_LABEL[imovel.tipologia] ?? 'Apartamento';
  const dormsPart =
    imovel.suitesMin >= 2
      ? `com ${imovel.suitesMin} suítes`
      : imovel.suitesMin === 1 && imovel.dormitoriosMin <= 1
        ? 'com 1 suíte'
        : imovel.dormitoriosMax > imovel.dormitoriosMin
          ? `com ${imovel.dormitoriosMin} a ${imovel.dormitoriosMax} dormitórios`
          : imovel.dormitoriosMin === 1
            ? 'com 1 dormitório'
            : `com ${imovel.dormitoriosMin}+ dormitórios`;

  const areaMin = Math.round(imovel.areaMin);
  const areaMax = Math.round(imovel.areaMax);
  const areaPart =
    areaMin > 0
      ? areaMax > areaMin
        ? ` · ${areaMin}–${areaMax} m²`
        : ` · ${areaMin} m²`
      : '';

  return `${tipo} ${dormsPart}${areaPart} em ${imovel.bairro}`;
}

/**
 * Formata endereço público completo para exibição ao cliente (rua sem número + bairro + cidade/UF).
 */
export function formatPublicAddress(imovel: Imovel): string {
  const street = maskPublicStreet(imovel.logradouro);
  return [street, imovel.bairro, `${imovel.cidade}/${imovel.estado}`].filter(Boolean).join(' · ');
}

/**
 * Gera o streetAddress completo para JSON-LD Schema e uso geográfico interno (mantendo número da rua e apto).
 */
export function buildSchemaStreetAddress(imovel: Imovel): string {
  return (imovel.logradouro || imovel.bairro).trim();
}

/**
 * Gera descrição completa, contextualizada e rica em dados do empreendimento,
 * mascarando números de rua/apto e mantendo o título original obrigatoriamente ao final.
 */
export function buildEnrichedDescription(
  imovel: Imovel,
  pois: PosPoi[] = [],
  options?: { compact?: boolean }
): string {
  const originalTitle = (imovel.titulo || '').trim();
  const publicStreet = maskPublicStreet(imovel.logradouro);
  const tipoProse = TIPOLOGIA_PROSE[imovel.tipologia] ?? 'apartamento';
  const statusProse = STATUS_PROSE[imovel.statusObra] ?? 'selecionado';

  const areaMin = Math.round(imovel.areaMin);
  const areaMax = Math.round(imovel.areaMax);
  const areaText =
    areaMin > 0
      ? areaMax > areaMin
        ? `${areaMin} a ${areaMax} m² privativos`
        : `${areaMin} m² privativos`
      : 'metragens amplas';

  const dormsText =
    imovel.dormitoriosMax > imovel.dormitoriosMin
      ? `${imovel.dormitoriosMin} a ${imovel.dormitoriosMax} dormitórios`
      : imovel.dormitoriosMin === 1
        ? '1 dormitório'
        : `${imovel.dormitoriosMin}+ dormitórios`;

  const suitesText =
    imovel.suitesMin > 0
      ? `, ${imovel.suitesMin} ${imovel.suitesMin === 1 ? 'suíte' : 'suítes'}`
      : '';

  const vagasText =
    imovel.vagasMin > 0
      ? ` e ${imovel.vagasMin} ${imovel.vagasMin === 1 ? 'vaga de garagem' : 'vagas de garagem'}`
      : '';

  const priceText =
    imovel.precoMin >= 1000 ? `, com unidades a partir de ${currencyFmt.format(imovel.precoMin)}` : '';

  const streetClause = publicStreet ? `na ${publicStreet}, ` : '';
  const p1 = options?.compact
    ? `${TIPOLOGIA_LABEL[imovel.tipologia] ?? 'Apartamento'} ${statusProse} ${publicStreet ? `na ${publicStreet}, ` : 'em '}${imovel.bairro}, com ${areaText}, ${dormsText}${suitesText}.`
    : `Localizado ${streetClause}em ${imovel.bairro}, ${imovel.cidade}/${imovel.estado}, este ${tipoProse} ${statusProse} reúne plantas de ${areaText}, com ${dormsText}${suitesText}${vagasText}${priceText}.`;

  // Incorpora descrição existente sem repetir o título original no início e sem vazar número de rua/apto
  let cleanedBase = maskSensitiveAddressInText(imovel.resumoLlm || '');
  if (originalTitle) {
    const escaped = escapeRegExp(originalTitle);
    cleanedBase = cleanedBase
      .replace(new RegExp(`^(?:o|a|os|as)?\\s*${escaped}(?:\\s+em\\s+[^:]+:)?\\s*(?:entrega|oferece|apresenta|reúne)?\\s*`, 'i'), '')
      .replace(new RegExp(`refer[êe]ncia\\s+original(?:\\s+do\\s+empreendimento)?:\\s*${escaped}\\.?`, 'gi'), '')
      .replace(new RegExp(escaped, 'gi'), 'este empreendimento')
      .trim();
  }

  const diffs = (imovel.blocosLlm?.diferenciais || [])
    .map((d) => maskSensitiveAddressInText(d))
    .filter(Boolean)
    .slice(0, 5);
  const diffSentence =
    diffs.length > 0
      ? ` Entre os principais diferenciais do projeto estão: ${diffs.join('; ')}.`
      : '';

  const entregaText =
    imovel.entregaPrevista && !/pronto/i.test(imovel.entregaPrevista)
      ? ` Previsão de entrega: ${imovel.entregaPrevista}.`
      : '';

  const perfil = maskSensitiveAddressInText(imovel.blocosLlm?.perfilIdeal || '');
  const contexto = maskSensitiveAddressInText(imovel.blocosLlm?.contextoUrbano || '');
  const nearest = pois.length > 0 ? getNearestPois(imovel.latitude, imovel.longitude, pois, 2) : [];
  const poiClause =
    nearest.length > 0
      ? ` Proximidade estratégica medida a ${nearest
          .map((n) => `${n.poi.nome.split('(')[0].trim()} (${formatDistanceBr(n.distanceMeters)})`)
          .join(' e ')}.`
      : '';

  const bodyParts: string[] = [p1];
  if (!options?.compact) {
    if (cleanedBase && cleanedBase.length > 24 && !/^plantas\s+de\s+\d+/i.test(cleanedBase)) {
      const capitalized = cleanedBase.charAt(0).toUpperCase() + cleanedBase.slice(1);
      bodyParts.push(capitalized.endsWith('.') ? capitalized : `${capitalized}.`);
    }
    if (diffSentence || entregaText) {
      bodyParts.push(`${diffSentence.trim()}${entregaText}`.trim());
    }
    if (perfil || contexto || poiClause) {
      bodyParts.push(`${perfil} ${contexto}${poiClause}`.replace(/\s{2,}/g, ' ').trim());
    }
  }

  const tailRef = originalTitle ? `Título original do empreendimento: ${originalTitle}.` : '';
  return [...bodyParts.filter(Boolean), tailRef].filter(Boolean).join(' ').replace(/\s{2,}/g, ' ').trim();
}

/**
 * Retorna a lista pública de imóveis/unidades dentro do empreendimento,
 * ocultando completamente código interno / número de apartamento e número da rua.
 */
export function getPublicEmpreendimentoUnits(imovel: Imovel): Array<Omit<UnidadeImovel, 'codigoInterno'>> {
  const rawUnits = imovel.unidades && imovel.unidades.length > 0
    ? imovel.unidades
    : [
        {
          id: `u-${imovel.id}-default`,
          tipologiaNome: `${TIPOLOGIA_LABEL[imovel.tipologia] ?? 'Apartamento'} · Planta Tipo`,
          statusUnidade: 'disponivel' as const,
          tipologia: imovel.tipologia,
          areaPrivativa: imovel.areaMin,
          areaTotal: imovel.areaMax > imovel.areaMin ? imovel.areaMax : undefined,
          dormitorios: imovel.dormitoriosMin,
          suites: imovel.suitesMin,
          vagas: imovel.vagasMin,
          preco: imovel.precoMin,
        },
      ];

  return [...rawUnits]
    .sort((a, b) => (a.preco || Number.MAX_SAFE_INTEGER) - (b.preco || Number.MAX_SAFE_INTEGER))
    .map(({ codigoInterno: _hiddenUnitCode, ...unit }) => ({
      ...unit,
      tipologiaNome: maskSensitiveAddressInText(unit.tipologiaNome) || `${TIPOLOGIA_LABEL[unit.tipologia] ?? 'Apartamento'} selecionada`,
    }));
}

function slugifyToken(value: string): string {
  return (value || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');
}

/**
 * Gera slug determinístico, limpo e único para a página individual de cada imóvel/unidade
 * sem nunca incluir codigoInterno ou número de apartamento.
 */
export function buildUnitSlug(unit: Pick<UnidadeImovel, 'id' | 'tipologiaNome' | 'tipologia' | 'areaPrivativa' | 'dormitorios'>): string {
  const baseName = slugifyToken(
    maskSensitiveAddressInText(unit.tipologiaNome || TIPOLOGIA_LABEL[unit.tipologia] || 'imovel')
  ).slice(0, 48);
  const area = Math.max(0, Math.round(unit.areaPrivativa || 0));
  const dorms = Math.max(1, Math.round(unit.dormitorios || 1));
  const rawKey = slugifyToken(String(unit.id || 'u1')).slice(-16) || 'u1';
  const parts = [
    baseName || 'imovel',
    area > 0 ? `${area}m2` : '',
    `${dorms}-dorm`,
    rawKey,
  ].filter(Boolean);
  return parts.join('-').replace(/-+/g, '-');
}

/**
 * Gera título comercial/SEO próprio para a página individual de cada unidade/imóvel.
 */
export function buildUnitSeoDisplayTitle(
  imovel: Imovel,
  unit: Omit<UnidadeImovel, 'codigoInterno'>
): string {
  const tipo = TIPOLOGIA_LABEL[unit.tipologia] ?? TIPOLOGIA_LABEL[imovel.tipologia] ?? 'Apartamento';
  const area = Math.round(unit.areaPrivativa || imovel.areaMin);
  const dormsPart =
    unit.suites >= 2
      ? `com ${unit.suites} suítes`
      : unit.suites === 1 && unit.dormitorios <= 1
        ? 'com 1 suíte'
        : unit.dormitorios === 1
          ? 'com 1 dormitório'
          : `com ${unit.dormitorios} dormitórios`;
  const vagasPart =
    unit.vagas > 0 ? ` e ${unit.vagas} ${unit.vagas === 1 ? 'vaga' : 'vagas'}` : '';
  const areaPart = area > 0 ? ` de ${area} m²` : '';

  return `${tipo}${areaPart} ${dormsPart}${vagasPart} em ${imovel.bairro}`;
}

/**
 * Gera descrição completa focada exclusivamente nas características desta unidade/imóvel individual,
 * preservando privacidade do número da rua e do número de apartamento.
 */
export function buildUnitEnrichedDescription(
  imovel: Imovel,
  unit: Omit<UnidadeImovel, 'codigoInterno'>,
  pois: PosPoi[] = [],
  options?: { compact?: boolean }
): string {
  const originalTitle = (imovel.titulo || '').trim();
  const publicStreet = maskPublicStreet(imovel.logradouro);
  const tipoProse = TIPOLOGIA_PROSE[unit.tipologia] ?? TIPOLOGIA_PROSE[imovel.tipologia] ?? 'apartamento';
  const statusProse = STATUS_PROSE[imovel.statusObra] ?? 'selecionado';
  const unitName = maskSensitiveAddressInText(unit.tipologiaNome) || (TIPOLOGIA_LABEL[unit.tipologia] ?? 'Imóvel');
  const area = Math.round(unit.areaPrivativa || imovel.areaMin);
  const areaTot = unit.areaTotal && unit.areaTotal > unit.areaPrivativa ? Math.round(unit.areaTotal) : 0;
  const pricePerSqm = unit.preco >= 1000 && area > 0 ? Math.round(unit.preco / area) : 0;

  const areaClause = area > 0
    ? areaTot > area
      ? `${area} m² privativos (${areaTot} m² totais)`
      : `${area} m² privativos`
    : 'planta selecionada';
  const suitesClause = unit.suites > 0 ? `, ${unit.suites} ${unit.suites === 1 ? 'suíte' : 'suítes'}` : '';
  const vagasClause = unit.vagas > 0 ? ` e ${unit.vagas} ${unit.vagas === 1 ? 'vaga de garagem' : 'vagas de garagem'}` : '';
  const priceClause =
    unit.preco >= 1000
      ? `, valor de ${currencyFmt.format(unit.preco)}${pricePerSqm > 0 ? ` (${currencyFmt.format(pricePerSqm)}/m²)` : ''}`
      : ', com valor sob consulta direta';
  const streetClause = publicStreet ? `na ${publicStreet}, ` : '';

  const p1 = options?.compact
    ? `${unitName} (${tipoProse} ${statusProse}) ${publicStreet ? `na ${publicStreet}, ` : 'em '}${imovel.bairro}: ${areaClause}, ${unit.dormitorios} ${unit.dormitorios === 1 ? 'dormitório' : 'dormitórios'}${suitesClause}${vagasClause}${priceClause}.`
    : `Unidade individual ${unitName} — ${tipoProse} ${statusProse} localizado ${streetClause}em ${imovel.bairro}, ${imovel.cidade}/${imovel.estado}, com exatamente ${areaClause}, ${unit.dormitorios} ${unit.dormitorios === 1 ? 'dormitório' : 'dormitórios'}${suitesClause}${vagasClause}${priceClause}.`;

  if (options?.compact) {
    const tail = originalTitle ? ` Empreendimento: ${originalTitle}.` : '';
    return `${p1}${tail}`.replace(/\s{2,}/g, ' ').trim();
  }

  const diffs = (imovel.blocosLlm?.diferenciais || [])
    .map((d) => maskSensitiveAddressInText(d))
    .filter(Boolean)
    .slice(0, 5);
  const diffSentence =
    diffs.length > 0
      ? `O condomínio oferece: ${diffs.join('; ')}.`
      : '';

  const entregaSentence =
    imovel.entregaPrevista && !/pronto/i.test(imovel.entregaPrevista)
      ? `Previsão de entrega do empreendimento: ${imovel.entregaPrevista}.`
      : imovel.statusObra === 'pronto'
        ? 'Imóvel pronto para morar com visitação privativa mediante agendamento.'
        : '';

  const nearest = pois.length > 0 ? getNearestPois(imovel.latitude, imovel.longitude, pois, 2) : [];
  const poiSentence =
    nearest.length > 0
      ? `Localização com proximidade medida a ${nearest
          .map((n) => `${n.poi.nome.split('(')[0].trim()} (${formatDistanceBr(n.distanceMeters)})`)
          .join(' e ')}.`
      : '';

  const tailRef = originalTitle ? `Empreendimento de referência: ${originalTitle}.` : '';

  return [p1, diffSentence, entregaSentence, poiSentence, tailRef]
    .filter(Boolean)
    .join(' ')
    .replace(/\s{2,}/g, ' ')
    .trim();
}

/**
 * Gera FAQ completo (>= 6 perguntas) exclusivo da página individual da unidade/imóvel.
 */
export function buildCompleteUnitFaq(
  imovel: Imovel,
  unit: Omit<UnidadeImovel, 'codigoInterno'>,
  pois: PosPoi[] = []
): FaqItem[] {
  const unitTitle = buildUnitSeoDisplayTitle(imovel, unit);
  const unitName = maskSensitiveAddressInText(unit.tipologiaNome) || (TIPOLOGIA_LABEL[unit.tipologia] ?? 'Imóvel');
  const area = Math.round(unit.areaPrivativa || imovel.areaMin);
  const areaTot = unit.areaTotal && unit.areaTotal > unit.areaPrivativa ? Math.round(unit.areaTotal) : 0;
  const pricePerSqm = unit.preco >= 1000 && area > 0 ? Math.round(unit.preco / area) : 0;
  const publicStreet = maskPublicStreet(imovel.logradouro);
  const diffs = (imovel.blocosLlm?.diferenciais || [])
    .map((d) => maskSensitiveAddressInText(d))
    .filter(Boolean);
  const nearest = pois.length > 0 ? getNearestPois(imovel.latitude, imovel.longitude, pois, 3) : [];
  const nearestText =
    nearest.length > 0
      ? ` Entre as referências próximas estão ${nearest
          .map((n) => `${n.poi.nome.split('(')[0].trim()} (${formatDistanceBr(n.distanceMeters)})`)
          .join(', ')}.`
      : '';

  const statusText =
    unit.statusUnidade === 'vendido'
      ? 'consta como vendida no espelho mais recente (consulte unidades similares no mesmo empreendimento)'
      : unit.statusUnidade === 'reservado'
        ? 'encontra-se reservada com possibilidade de lista de espera ou plantas equivalentes'
        : 'encontra-se disponível mediante confirmação no espelho vigente';

  return [
    {
      pergunta: `Quais são as medidas exatas, dormitórios e vagas desta unidade "${unitName}" em ${imovel.bairro}?`,
      resposta: `Esta unidade oferece ${area} m² privativos${areaTot > area ? ` (${areaTot} m² de área total)` : ''}, com ${unit.dormitorios} ${unit.dormitorios === 1 ? 'dormitório' : 'dormitórios'}, ${unit.suites} ${unit.suites === 1 ? 'suíte' : 'suítes'} e ${unit.vagas} ${unit.vagas === 1 ? 'vaga de garagem' : 'vagas de garagem'}, e ${statusText}.`,
    },
    {
      pergunta: `Qual é o valor e o preço por m² deste imóvel de ${area} m² em ${imovel.bairro}?`,
      resposta:
        unit.preco >= 1000
          ? `O valor de referência desta unidade é ${currencyFmt.format(unit.preco)}${pricePerSqm > 0 ? `, equivalente a ${currencyFmt.format(pricePerSqm)} por m² privativo` : ''}. ${
              imovel.statusObra === 'pronto'
                ? 'Aceita financiamento bancário imediato e FGTS conforme enquadramento.'
                : 'Durante a obra permite fluxo direto com a incorporadora e financiamento bancário na entrega.'
            }`
          : 'O valor desta unidade é informado mediante consulta direta da tabela vigente pelo WhatsApp com o consultor CRECI.',
    },
    {
      pergunta: `Qual o estágio da obra e previsão de entrega para "${unitTitle}"?`,
      resposta:
        imovel.statusObra === 'pronto'
          ? `O empreendimento está pronto para morar (${imovel.entregaPrevista || 'entrega imediata'}), com visita privativa agendada.`
          : `O projeto encontra-se ${STATUS_PROSE[imovel.statusObra] ?? 'em desenvolvimento'}, com previsão de entrega para ${imovel.entregaPrevista || 'cronograma vigente'}.`,
    },
    {
      pergunta: `Quais diferenciais do condomínio acompanham esta unidade de ${area} m²?`,
      resposta:
        diffs.length > 0
          ? `Os moradores contam com: ${diffs.join('; ')}.`
          : `Infraestrutura completa de lazer, segurança e arquitetura contemporânea em ${imovel.bairro}.`,
    },
    {
      pergunta: `Onde fica localizada esta unidade em ${imovel.bairro} e quais pontos estão próximos?`,
      resposta: `${
        publicStreet
          ? `Localizada na região da ${publicStreet}, em ${imovel.bairro} (${imovel.cidade}/${imovel.estado})`
          : `Localizada em ${imovel.bairro} (${imovel.cidade}/${imovel.estado})`
      }.${nearestText} Por privacidade comercial, número exato da via e numeração de unidade são informados diretamente pelo corretor credenciado.`,
    },
    {
      pergunta: 'Posso comparar esta unidade com outras plantas do mesmo empreendimento?',
      resposta:
        'Sim. Esta página vincula diretamente à página completa do empreendimento e às demais unidades disponíveis, permitindo comparar metragens, suítes, vagas e valores antes de agendar visita no WhatsApp.',
    },
  ].map((item) => ({
    pergunta: maskSensitiveAddressInText(item.pergunta),
    resposta: maskSensitiveAddressInText(item.resposta),
  }));
}

/**
 * Gera FAQ completo com no mínimo 6 perguntas e respostas ricas e estruturadas para SEO/FAQPage,
 * sem vazar número da rua ou número de apartamento/unidade.
 */
export function buildCompletePropertyFaq(imovel: Imovel, pois: PosPoi[] = []): FaqItem[] {
  const seoTitle = buildSeoDisplayTitle(imovel);
  const publicStreet = maskPublicStreet(imovel.logradouro);
  const units = getPublicEmpreendimentoUnits(imovel);
  const areaMin = Math.round(imovel.areaMin);
  const areaMax = Math.round(imovel.areaMax);
  const areaRange = areaMax > areaMin ? `${areaMin} a ${areaMax} m²` : `${areaMin} m²`;
  const dormsRange =
    imovel.dormitoriosMax > imovel.dormitoriosMin
      ? `${imovel.dormitoriosMin} a ${imovel.dormitoriosMax} dormitórios`
      : `${imovel.dormitoriosMin} ${imovel.dormitoriosMin === 1 ? 'dormitório' : 'dormitórios'}`;
  const priceStr =
    imovel.precoMin >= 1000
      ? imovel.precoMax > imovel.precoMin
        ? `entre ${currencyFmt.format(imovel.precoMin)} e ${currencyFmt.format(imovel.precoMax)}`
        : `a partir de ${currencyFmt.format(imovel.precoMin)}`
      : 'mediante consulta direta da tabela vigente';
  const nearest = pois.length > 0 ? getNearestPois(imovel.latitude, imovel.longitude, pois, 3) : [];
  const nearestText =
    nearest.length > 0
      ? ` Entre as referências medidas em raio urbano estão ${nearest
          .map((n) => `${n.poi.nome.split('(')[0].trim()} (${formatDistanceBr(n.distanceMeters)})`)
          .join(', ')}.`
      : '';

  const diffs = (imovel.blocosLlm?.diferenciais || [])
    .map((d) => maskSensitiveAddressInText(d))
    .filter(Boolean);

  const generated: FaqItem[] = [
    {
      pergunta: `Quais metragens, dormitórios e vagas estão disponíveis neste ${TIPOLOGIA_PROSE[imovel.tipologia] ?? 'imóvel'} em ${imovel.bairro}?`,
      resposta: `O projeto conta com ${units.length} tipologias mapeadas de ${areaRange} privativos, configuradas com ${dormsRange}, ${imovel.suitesMin} ${imovel.suitesMin === 1 ? 'suíte' : 'suítes'} e ${imovel.vagasMin} ${imovel.vagasMin === 1 ? 'vaga de garagem' : 'vagas de garagem'}.`,
    },
    {
      pergunta: `Qual é a faixa de preço atual e como funciona o financiamento ou fluxo de pagamento em ${imovel.bairro}?`,
      resposta: `As unidades disponíveis possuem valores ${priceStr}, sujeitos ao espelho atualizado da incorporadora. ${
        imovel.statusObra === 'pronto'
          ? 'Por tratar-se de imóvel pronto com Habite-se, aceita financiamento bancário imediato, uso de FGTS conforme enquadramento e escritura.'
          : 'Durante a fase de obra é possível estruturar fluxo direto com a incorporadora (entrada + mensais corrigidas pelo INCC) e saldo financiado na entrega das chaves.'
      }`,
    },
    {
      pergunta: `Qual o estágio da obra e a previsão de entrega para "${seoTitle}"?`,
      resposta:
        imovel.statusObra === 'pronto'
          ? `Este empreendimento encontra-se pronto para morar (${imovel.entregaPrevista || 'entrega imediata'}), com visitação privativa agendada mediante confirmação prévia.`
          : `O empreendimento está ${STATUS_PROSE[imovel.statusObra] ?? 'em desenvolvimento'}, com previsão de entrega informada para ${imovel.entregaPrevista || 'cronograma vigente da incorporadora'}.`,
    },
    {
      pergunta: `Quais são os diferenciais construtivos e itens de lazer incluídos no condomínio?`,
      resposta:
        diffs.length > 0
          ? `Entre os destaques técnicos e condominiais estão: ${diffs.join('; ')}.`
          : `Projeto com arquitetura contemporânea, áreas comuns equipadas, controle de acesso e infraestrutura completa em ${imovel.bairro}.`,
    },
    {
      pergunta: `Onde fica localizado o empreendimento e quais pontos de referência estão próximos?`,
      resposta: `${
        publicStreet
          ? `Situado na região da ${publicStreet}, em ${imovel.bairro} (${imovel.cidade}/${imovel.estado})`
          : `Situado em área valorizada de ${imovel.bairro} (${imovel.cidade}/${imovel.estado})`
      }, com acesso facilitado a serviços, comércio e mobilidade.${nearestText} O endereço completo exato é fornecido no atendimento consultivo antes da visita presencial.`,
    },
    {
      pergunta: 'Como receber o book completo, plantas em alta resolução e agendar visita com corretor CRECI?',
      resposta:
        'Basta clicar no botão de WhatsApp nesta página para falar diretamente com o consultor responsável, que envia o material em PDF, o espelho de disponibilidade atualizado e confirma o melhor horário de visita.',
    },
  ];

  const merged: FaqItem[] = [];
  const seenQuestions = new Set<string>();
  const pushFaq = (item: FaqItem) => {
    const q = maskSensitiveAddressInText(item.pergunta);
    const a = maskSensitiveAddressInText(item.resposta);
    if (!q || !a) return;
    const key = q.toLowerCase();
    if (seenQuestions.has(key)) return;
    seenQuestions.add(key);
    merged.push({ pergunta: q, resposta: a });
  };

  for (const existing of imovel.faq || []) {
    pushFaq(existing);
  }
  for (const autoItem of generated) {
    pushFaq(autoItem);
  }

  return merged.slice(0, 8);
}

/**
 * Gera conteúdo editorial LLM estruturado para cada rota (/ catálogo, /mapa POS e /imovel/{slug}).
 * Em produção no PHP, a sub-rotina llm_engine.php enriquece via Gemini/OpenAI quando configurado em .env,
 * mantendo este mesmo formato determinístico como fallback instantâneo em cache Redis/MariaDB.
 */
export function buildPageLlmContent(
  route: 'catalog' | 'map' | 'property' | 'unit',
  ctx: {
    imoveis?: Imovel[];
    imovel?: Imovel;
    unit?: Omit<UnidadeImovel, 'codigoInterno'>;
    pois?: PosPoi[];
    activePoi?: PosPoi;
    bairro?: string;
    visibleCount?: number;
  } = {}
): PageLlmContent {
  if (route === 'unit' && ctx.imovel && ctx.unit) {
    const im = ctx.imovel;
    const u = ctx.unit;
    const area = Math.round(u.areaPrivativa || im.areaMin);
    const pricePerSqm = u.preco >= 1000 && area > 0 ? Math.round(u.preco / area) : 0;
    const unitTitle = buildUnitSeoDisplayTitle(im, u);
    const nearest = ctx.pois?.length ? getNearestPois(im.latitude, im.longitude, ctx.pois, 2) : [];
    const distSummary = nearest.length
      ? ` Distâncias geográficas reais via ST_Distance_Sphere: ${nearest
          .map((n) => `${n.poi.nome.split('(')[0].trim()} a ${formatDistanceBr(n.distanceMeters)}`)
          .join(' e ')}.`
      : '';
    return {
      route: 'unit',
      eyebrow: `Síntese Editorial LLM · Página Individual do Imóvel (${area} m²)`,
      headline: `${unitTitle} — ficha exclusiva da unidade`,
      summary: `${maskSensitiveAddressInText(im.blocosLlm?.perfilIdeal || '')} Planta dedicada de ${area} m² com ${u.dormitorios} dormitórios, ${u.suites} ${u.suites === 1 ? 'suíte' : 'suítes'} e ${u.vagas} ${u.vagas === 1 ? 'vaga' : 'vagas'}.${distSummary}`.trim(),
      marketInsight:
        u.preco >= 1000
          ? `Unidade cotada em ${currencyFmt.format(u.preco)}${pricePerSqm > 0 ? ` (${currencyFmt.format(pricePerSqm)}/m² privativo)` : ''} em ${im.bairro}, com página indexável própria vinculada ao empreendimento.`
          : `Unidade de ${area} m² sob consulta direta com o consultor CRECI em ${im.bairro}.`,
      ctaText: maskSensitiveAddressInText(im.ctaPorque),
      keywords: [
        `${(TIPOLOGIA_PROSE[u.tipologia] ?? 'imóvel')} ${area} m² ${im.bairro}`,
        `${u.dormitorios} dormitórios ${u.suites} suítes ${im.bairro}`,
        ...im.keywordsLocais.slice(0, 3),
      ],
      providerLabel: 'LLM Contextualizador por Unidade (Schema + MariaDB + Redis)',
    };
  }

  if (route === 'property' && ctx.imovel) {
    const im = ctx.imovel;
    const units = getPublicEmpreendimentoUnits(im);
    const seoTitle = buildSeoDisplayTitle(im);
    const nearest = ctx.pois?.length ? getNearestPois(im.latitude, im.longitude, ctx.pois, 2) : [];
    const distSummary = nearest.length
      ? ` Distâncias geográficas reais via ST_Distance_Sphere: ${nearest
          .map((n) => `${n.poi.nome.split('(')[0].trim()} a ${formatDistanceBr(n.distanceMeters)}`)
          .join(' e ')}.`
      : '';
    return {
      route: 'property',
      eyebrow: `Síntese Editorial LLM · Página do Empreendimento (${units.length} ${units.length === 1 ? 'unidade' : 'tipologias'})`,
      headline: `${seoTitle} com análise técnica e espelho de tipologias`,
      summary: `${maskSensitiveAddressInText(im.blocosLlm?.perfilIdeal || '')} ${maskSensitiveAddressInText(im.blocosLlm?.contextoUrbano || '')}${distSummary}`.trim(),
      marketInsight:
        im.precoMin >= 1000
          ? `Faixa entre ${currencyFmt.format(im.precoMin)} e ${currencyFmt.format(Math.max(im.precoMin, im.precoMax))}, com ${units.length} configurações de planta de ${Math.round(im.areaMin)} a ${Math.round(im.areaMax)} m² em ${im.bairro}.`
          : `Tabela sob consulta com ${units.length} configurações mapeadas em ${im.bairro}.`,
      ctaText: maskSensitiveAddressInText(im.ctaPorque),
      keywords: im.keywordsLocais,
      providerLabel: 'LLM Contextualizador por Página (Schema + MariaDB + Redis)',
    };
  }

  if (route === 'map') {
    const count = ctx.visibleCount ?? ctx.imoveis?.length ?? 0;
    const poiName = ctx.activePoi?.nome ?? 'pontos estratégicos de São Paulo';
    const topNeighborhoods = Array.from(new Set((ctx.imoveis || []).map((i) => i.bairro))).slice(0, 4);
    return {
      route: 'map',
      eyebrow: 'Curadoria Espacial LLM · Rota /mapa',
      headline: `Leitura georreferenciada de ${count} imóveis no recorte de ${poiName}`,
      summary: `O índice espacial MBRContains + ST_Distance_Sphere ordena em tempo real os empreendimentos disponíveis${topNeighborhoods.length ? ` nos bairros ${topNeighborhoods.join(', ')}` : ''} a partir de ${poiName}, ocultando número exato da rua ao cliente e mantendo precisão absoluta nos metadados.`,
      marketInsight:
        'A proximidade a eixos de metrô, parques e corredores corporativos sustenta liquidez de locação e revenda acima da média da capital.',
      ctaText: 'Clique em qualquer pino de preço para abrir as unidades disponíveis do empreendimento ou acionar o corretor CRECI no WhatsApp.',
      keywords: [
        'mapa de imóveis São Paulo por distância em metros',
        `imóveis próximos a ${poiName}`,
        ...topNeighborhoods.map((b) => `empreendimentos em ${b}`),
      ],
      providerLabel: 'LLM Contextualizador por Página (/mapa)',
    };
  }

  const list = ctx.imoveis || [];
  const activeBairro = ctx.bairro && ctx.bairro !== 'todos' ? ctx.bairro : '';
  const bairrosCount = new Set(list.map((i) => i.bairro)).size;
  const totalUnits = list.reduce((acc, i) => acc + (i.unidades?.length || 1), 0);
  const priced = list.filter((i) => i.precoMin >= 1000);
  const minPrice = priced.length ? Math.min(...priced.map((i) => i.precoMin)) : 0;

  return {
    route: 'catalog',
    eyebrow: activeBairro
      ? `Curadoria LLM da Página · Bairro ${activeBairro}`
      : 'Curadoria LLM da Página · Catálogo Principal (/)',
    headline: activeBairro
      ? `Seleção de ${list.length} empreendimentos e ${totalUnits} tipologias em ${activeBairro}`
      : `Portfólio com ${list.length} empreendimentos e ${totalUnits} tipologias em ${bairrosCount} bairros de São Paulo`,
    summary: activeBairro
      ? `Panorama atualizado para busca em ${activeBairro} com plantas revisadas, métricas de suítes e vagas e endereçamento público protegido até o contato com o consultor CRECI.`
      : `Páginas organizadas em lotes de 12 imóveis com cache Redis em RAM, comparativo de tipologias dentro de cada empreendimento e dados estruturados completos (@graph) para buscadores.`,
    marketInsight:
      minPrice >= 1000
        ? `Ticket inicial a partir de ${currencyFmt.format(minPrice)} neste recorte, cobrindo lançamentos, obras em andamento e prontos para morar.`
        : 'Condições sob consulta diretamente com o corretor responsável por CRECI.',
    ctaText: 'Explore a ficha de qualquer empreendimento para comparar todas as unidades disponíveis por metragem e dormitórios.',
    keywords: [
      activeBairro ? `apartamentos e lançamentos em ${activeBairro}` : 'imóveis selecionados São Paulo',
      'catálogo imobiliário com atendimento CRECI',
      'empreendimentos com unidades e plantas detalhadas',
    ],
    providerLabel: 'LLM Contextualizador por Página (/)',
  };
}

