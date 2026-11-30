export type Tipologia = 'apartamento' | 'cobertura' | 'casa' | 'studio' | 'comercial';
export type StatusObra = 'lancamento' | 'em_construcao' | 'pronto' | 'usado';

export interface ImovelFoto {
  id: string;
  url: string;
  alt: string;
  tipo: 'fachada' | 'living' | 'suite' | 'varanda' | 'planta' | 'lazer';
  isCapa: boolean;
  ordem: number;
}

export interface FaqItem {
  pergunta: string;
  resposta: string;
}

export interface BlocosLlm {
  diferenciais: string[];
  perfilIdeal: string;
  contextoUrbano: string;
}

export interface UnidadeImovel {
  id: string;
  oruloUnitId?: string;
  tipologiaNome: string;
  codigoInterno?: string; // Exclusivo Schema / uso interno — nunca exibir ao cliente
  statusUnidade: 'disponivel' | 'reservado' | 'vendido';
  tipologia: Tipologia;
  areaPrivativa: number;
  areaTotal?: number;
  dormitorios: number;
  suites: number;
  vagas: number;
  andar?: number;
  preco: number;
}

export interface PageLlmContent {
  route: 'catalog' | 'map' | 'property' | 'unit';
  eyebrow: string;
  headline: string;
  summary: string;
  marketInsight: string;
  ctaText: string;
  keywords: string[];
  providerLabel: string;
}

export interface Imovel {
  id: number;
  oruloId: string;
  slug: string;
  titulo: string;
  subtitulo: string;
  statusObra: StatusObra;
  tipologia: Tipologia;
  cidade: string;
  estado: string;
  bairro: string;
  logradouro: string;
  cep: string;
  precoMin: number;
  precoMax: number;
  areaMin: number;
  areaMax: number;
  dormitoriosMin: number;
  dormitoriosMax: number;
  suitesMin: number;
  vagasMin: number;
  entregaPrevista: string;
  latitude: number;
  longitude: number;
  resumoLlm: string;
  blocosLlm: BlocosLlm;
  keywordsLocais: string[];
  faq: FaqItem[];
  ctaPorque: string;
  criadoEm: string;
  fotos: ImovelFoto[];
  unidades?: UnidadeImovel[];
}

export interface Corretor {
  id: number;
  creciNormalizado: string;
  creciExibicao: string;
  nome: string;
  whatsappE164: string;
  email: string;
  especialidade: string;
  isAvulso: boolean;
  ativo: boolean;
}

export type AttributionOrigin = 'creci_url' | 'cookie_15d' | 'corretor_avulso';

export interface BrokerResolution {
  corretor: Corretor;
  origem: AttributionOrigin;
  expiresAtMs: number;
  diasRestantes: number;
}

export interface PosPoi {
  id: string;
  nome: string;
  categoria: 'metro' | 'parque' | 'hospital' | 'shopping';
  latitude: number;
  longitude: number;
}

export interface GeoBounds {
  minLat: number;
  maxLat: number;
  minLng: number;
  maxLng: number;
}

export interface RedirectRule {
  origemPath: string;
  destinoUrl: string;
  origemTipo: 'wordpress_imovel' | 'wordpress_taxonomia' | 'wordpress_post' | 'manual';
}
