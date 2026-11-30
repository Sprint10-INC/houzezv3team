import type { Imovel } from './types';
import { buildSeoDisplayTitle, maskPublicStreet } from './propertyContent';

export type SpZona = 'Centro' | 'Zona Norte' | 'Zona Sul' | 'Zona Leste' | 'Zona Oeste';

export interface SpDistritoOficial {
  distrito: string;
  subprefeitura: string;
  zona: SpZona;
}

export interface SpCepRange {
  id: string;
  zonaCep: SpZona;
  inicio: string;
  fim: string;
  inicioNum: number;
  fimNum: number;
  bairros: string[];
  distritosRelacionados: string[];
}

export interface TerritorialSearchFilter {
  query: string;
  estado: string;
  cidade: string;
  zona: string;
  distrito: string;
  bairro: string;
  rua: string;
  cepInput: string;
}

export const EMPTY_TERRITORIAL_FILTER: TerritorialSearchFilter = {
  query: '',
  estado: 'todos',
  cidade: 'todas',
  zona: 'todas',
  distrito: 'todos',
  bairro: 'todos',
  rua: '',
  cepInput: '',
};

export interface ParsedCepQuery {
  kind: 'exact' | 'prefix' | 'range';
  raw: string;
  minNum: number;
  maxNum: number;
  minFormatted: string;
  maxFormatted: string;
  label: string;
  matchedRanges: SpCepRange[];
  inferredZonas: SpZona[];
  inferredDistritos: string[];
  inferredSubprefeituras: string[];
  inferredBairros: string[];
}

export interface ImovelLocationMeta {
  estado: string;
  cidade: string;
  zonaOficial: SpZona | null;
  zonaCep: SpZona | null;
  zonasMatch: SpZona[];
  subprefeitura: string | null;
  distrito: string | null;
  bairro: string;
  ruaPublica: string;
  cepFormatado: string;
  cepNumerico: number | null;
  faixaCep: SpCepRange | null;
}

export interface CascadingOptionCount {
  value: string;
  label: string;
  count: number;
  meta?: string;
}

export interface CascadingLocationOptions {
  estados: CascadingOptionCount[];
  cidades: CascadingOptionCount[];
  zonas: CascadingOptionCount[];
  distritos: CascadingOptionCount[];
  bairros: CascadingOptionCount[];
  faixasCep: Array<SpCepRange & { count: number }>;
  isSaoPauloContext: boolean;
}

export interface TerritorialSearchResult {
  items: Imovel[];
  cepResolution: ParsedCepQuery | null;
  queryDetectedType: 'none' | 'cep' | 'zona' | 'distrito' | 'bairro' | 'rua' | 'cidade' | 'estado' | 'texto';
  resolvedSummary: string[];
  fallbackZonaSuggestion: SpZona | null;
  sqlPreviewWhere: string;
}

export const SP_ZONAS_ORDENADAS: readonly SpZona[] = [
  'Centro',
  'Zona Sul',
  'Zona Oeste',
  'Zona Norte',
  'Zona Leste',
] as const;

/**
 * Tabela 11 Oficial da Prefeitura do Município de São Paulo (Sempla/Dipro):
 * 5 Regiões/Zonas · 31 Subprefeituras · 96 Distritos Municipais (Lei nº 11.220/1992).
 */
export const SP_DISTRITOS_OFICIAIS: readonly SpDistritoOficial[] = [
  // Centro — Subprefeitura Sé (8 distritos)
  { zona: 'Centro', subprefeitura: 'Sé', distrito: 'Bela Vista' },
  { zona: 'Centro', subprefeitura: 'Sé', distrito: 'Bom Retiro' },
  { zona: 'Centro', subprefeitura: 'Sé', distrito: 'Cambuci' },
  { zona: 'Centro', subprefeitura: 'Sé', distrito: 'Consolação' },
  { zona: 'Centro', subprefeitura: 'Sé', distrito: 'Liberdade' },
  { zona: 'Centro', subprefeitura: 'Sé', distrito: 'República' },
  { zona: 'Centro', subprefeitura: 'Sé', distrito: 'Santa Cecília' },
  { zona: 'Centro', subprefeitura: 'Sé', distrito: 'Sé' },

  // Zona Leste — 11 Subprefeituras (33 distritos)
  { zona: 'Zona Leste', subprefeitura: 'Aricanduva/Formosa/Carrão', distrito: 'Aricanduva' },
  { zona: 'Zona Leste', subprefeitura: 'Aricanduva/Formosa/Carrão', distrito: 'Carrão' },
  { zona: 'Zona Leste', subprefeitura: 'Aricanduva/Formosa/Carrão', distrito: 'Vila Formosa' },
  { zona: 'Zona Leste', subprefeitura: 'Cidade Tiradentes', distrito: 'Cidade Tiradentes' },
  { zona: 'Zona Leste', subprefeitura: 'Ermelino Matarazzo', distrito: 'Ermelino Matarazzo' },
  { zona: 'Zona Leste', subprefeitura: 'Ermelino Matarazzo', distrito: 'Ponte Rasa' },
  { zona: 'Zona Leste', subprefeitura: 'Guaianases', distrito: 'Guaianases' },
  { zona: 'Zona Leste', subprefeitura: 'Guaianases', distrito: 'Lajeado' },
  { zona: 'Zona Leste', subprefeitura: 'Itaim Paulista', distrito: 'Itaim Paulista' },
  { zona: 'Zona Leste', subprefeitura: 'Itaim Paulista', distrito: 'Vila Curuçá' },
  { zona: 'Zona Leste', subprefeitura: 'Itaquera', distrito: 'Cidade Líder' },
  { zona: 'Zona Leste', subprefeitura: 'Itaquera', distrito: 'Itaquera' },
  { zona: 'Zona Leste', subprefeitura: 'Itaquera', distrito: 'José Bonifácio' },
  { zona: 'Zona Leste', subprefeitura: 'Itaquera', distrito: 'Parque do Carmo' },
  { zona: 'Zona Leste', subprefeitura: 'Mooca', distrito: 'Água Rasa' },
  { zona: 'Zona Leste', subprefeitura: 'Mooca', distrito: 'Belém' },
  { zona: 'Zona Leste', subprefeitura: 'Mooca', distrito: 'Brás' },
  { zona: 'Zona Leste', subprefeitura: 'Mooca', distrito: 'Moóca' },
  { zona: 'Zona Leste', subprefeitura: 'Mooca', distrito: 'Pari' },
  { zona: 'Zona Leste', subprefeitura: 'Mooca', distrito: 'Tatuapé' },
  { zona: 'Zona Leste', subprefeitura: 'Penha', distrito: 'Artur Alvim' },
  { zona: 'Zona Leste', subprefeitura: 'Penha', distrito: 'Cangaíba' },
  { zona: 'Zona Leste', subprefeitura: 'Penha', distrito: 'Penha' },
  { zona: 'Zona Leste', subprefeitura: 'Penha', distrito: 'Vila Matilde' },
  { zona: 'Zona Leste', subprefeitura: 'São Mateus', distrito: 'Iguatemi' },
  { zona: 'Zona Leste', subprefeitura: 'São Mateus', distrito: 'São Mateus' },
  { zona: 'Zona Leste', subprefeitura: 'São Mateus', distrito: 'São Rafael' },
  { zona: 'Zona Leste', subprefeitura: 'São Miguel', distrito: 'Jardim Helena' },
  { zona: 'Zona Leste', subprefeitura: 'São Miguel', distrito: 'São Miguel' },
  { zona: 'Zona Leste', subprefeitura: 'São Miguel', distrito: 'Vila Jacuí' },
  { zona: 'Zona Leste', subprefeitura: 'Vila Prudente/Sapopemba', distrito: 'São Lucas' },
  { zona: 'Zona Leste', subprefeitura: 'Vila Prudente/Sapopemba', distrito: 'Sapopemba' },
  { zona: 'Zona Leste', subprefeitura: 'Vila Prudente/Sapopemba', distrito: 'Vila Prudente' },

  // Zona Norte — 7 Subprefeituras (18 distritos)
  { zona: 'Zona Norte', subprefeitura: 'Casa Verde/Cachoeirinha', distrito: 'Cachoeirinha' },
  { zona: 'Zona Norte', subprefeitura: 'Casa Verde/Cachoeirinha', distrito: 'Casa Verde' },
  { zona: 'Zona Norte', subprefeitura: 'Casa Verde/Cachoeirinha', distrito: 'Limão' },
  { zona: 'Zona Norte', subprefeitura: 'Freguesia/Brasilândia', distrito: 'Brasilândia' },
  { zona: 'Zona Norte', subprefeitura: 'Freguesia/Brasilândia', distrito: 'Freguesia do Ó' },
  { zona: 'Zona Norte', subprefeitura: 'Jaçanã/Tremembé', distrito: 'Jaçanã' },
  { zona: 'Zona Norte', subprefeitura: 'Jaçanã/Tremembé', distrito: 'Tremembé' },
  { zona: 'Zona Norte', subprefeitura: 'Perus', distrito: 'Anhanguera' },
  { zona: 'Zona Norte', subprefeitura: 'Perus', distrito: 'Perus' },
  { zona: 'Zona Norte', subprefeitura: 'Pirituba', distrito: 'Jaraguá' },
  { zona: 'Zona Norte', subprefeitura: 'Pirituba', distrito: 'Pirituba' },
  { zona: 'Zona Norte', subprefeitura: 'Pirituba', distrito: 'São Domingos' },
  { zona: 'Zona Norte', subprefeitura: 'Santana/Tucuruvi', distrito: 'Mandaqui' },
  { zona: 'Zona Norte', subprefeitura: 'Santana/Tucuruvi', distrito: 'Santana' },
  { zona: 'Zona Norte', subprefeitura: 'Santana/Tucuruvi', distrito: 'Tucuruvi' },
  { zona: 'Zona Norte', subprefeitura: 'Vila Maria/Vila Guilherme', distrito: 'Vila Guilherme' },
  { zona: 'Zona Norte', subprefeitura: 'Vila Maria/Vila Guilherme', distrito: 'Vila Maria' },
  { zona: 'Zona Norte', subprefeitura: 'Vila Maria/Vila Guilherme', distrito: 'Vila Medeiros' },

  // Zona Oeste — 3 Subprefeituras (15 distritos)
  { zona: 'Zona Oeste', subprefeitura: 'Butantã', distrito: 'Butantã' },
  { zona: 'Zona Oeste', subprefeitura: 'Butantã', distrito: 'Morumbi' },
  { zona: 'Zona Oeste', subprefeitura: 'Butantã', distrito: 'Raposo Tavares' },
  { zona: 'Zona Oeste', subprefeitura: 'Butantã', distrito: 'Rio Pequeno' },
  { zona: 'Zona Oeste', subprefeitura: 'Butantã', distrito: 'Vila Sônia' },
  { zona: 'Zona Oeste', subprefeitura: 'Lapa', distrito: 'Barra Funda' },
  { zona: 'Zona Oeste', subprefeitura: 'Lapa', distrito: 'Jaguara' },
  { zona: 'Zona Oeste', subprefeitura: 'Lapa', distrito: 'Jaguaré' },
  { zona: 'Zona Oeste', subprefeitura: 'Lapa', distrito: 'Lapa' },
  { zona: 'Zona Oeste', subprefeitura: 'Lapa', distrito: 'Perdizes' },
  { zona: 'Zona Oeste', subprefeitura: 'Lapa', distrito: 'Vila Leopoldina' },
  { zona: 'Zona Oeste', subprefeitura: 'Pinheiros', distrito: 'Alto de Pinheiros' },
  { zona: 'Zona Oeste', subprefeitura: 'Pinheiros', distrito: 'Itaim Bibi' },
  { zona: 'Zona Oeste', subprefeitura: 'Pinheiros', distrito: 'Jardim Paulista' },
  { zona: 'Zona Oeste', subprefeitura: 'Pinheiros', distrito: 'Pinheiros' },

  // Zona Sul — 9 Subprefeituras (22 distritos)
  { zona: 'Zona Sul', subprefeitura: 'Campo Limpo', distrito: 'Campo Limpo' },
  { zona: 'Zona Sul', subprefeitura: 'Campo Limpo', distrito: 'Capão Redondo' },
  { zona: 'Zona Sul', subprefeitura: 'Campo Limpo', distrito: 'Vila Andrade' },
  { zona: 'Zona Sul', subprefeitura: 'Capela do Socorro', distrito: 'Cidade Dutra' },
  { zona: 'Zona Sul', subprefeitura: 'Capela do Socorro', distrito: 'Grajaú' },
  { zona: 'Zona Sul', subprefeitura: 'Capela do Socorro', distrito: 'Socorro' },
  { zona: 'Zona Sul', subprefeitura: 'Cidade Ademar', distrito: 'Cidade Ademar' },
  { zona: 'Zona Sul', subprefeitura: 'Cidade Ademar', distrito: 'Pedreira' },
  { zona: 'Zona Sul', subprefeitura: 'Ipiranga', distrito: 'Cursino' },
  { zona: 'Zona Sul', subprefeitura: 'Ipiranga', distrito: 'Ipiranga' },
  { zona: 'Zona Sul', subprefeitura: 'Ipiranga', distrito: 'Sacomã' },
  { zona: 'Zona Sul', subprefeitura: 'Jabaquara', distrito: 'Jabaquara' },
  { zona: 'Zona Sul', subprefeitura: "M'Boi Mirim", distrito: 'Jardim Ângela' },
  { zona: 'Zona Sul', subprefeitura: "M'Boi Mirim", distrito: 'Jardim São Luís' },
  { zona: 'Zona Sul', subprefeitura: 'Parelheiros', distrito: 'Marsilac' },
  { zona: 'Zona Sul', subprefeitura: 'Parelheiros', distrito: 'Parelheiros' },
  { zona: 'Zona Sul', subprefeitura: 'Santo Amaro', distrito: 'Campo Belo' },
  { zona: 'Zona Sul', subprefeitura: 'Santo Amaro', distrito: 'Campo Grande' },
  { zona: 'Zona Sul', subprefeitura: 'Santo Amaro', distrito: 'Santo Amaro' },
  { zona: 'Zona Sul', subprefeitura: 'Vila Mariana', distrito: 'Moema' },
  { zona: 'Zona Sul', subprefeitura: 'Vila Mariana', distrito: 'Saúde' },
  { zona: 'Zona Sul', subprefeitura: 'Vila Mariana', distrito: 'Vila Mariana' },
];

function makeCepRange(
  zonaCep: SpZona,
  inicio: string,
  fim: string,
  bairros: string[],
  distritosRelacionados: string[]
): SpCepRange {
  const inicioNum = Number(inicio.replace(/\D/g, ''));
  const fimNum = Number(fim.replace(/\D/g, ''));
  return {
    id: `${inicio.replace('-', '')}-${fim.replace('-', '')}`,
    zonaCep,
    inicio,
    fim,
    inicioNum,
    fimNum,
    bairros,
    distritosRelacionados,
  };
}

/**
 * 50 Faixas de CEP oficiais por bairros e zonas da cidade de São Paulo (01000-000 a 08499-999),
 * cruzadas com os Distritos Municipais da Prefeitura.
 */
export const SP_FAIXAS_CEP: readonly SpCepRange[] = [
  // Centro (6 faixas)
  makeCepRange('Centro', '01000-000', '01099-999', ['Sé', 'Santa Efigênia', 'República', 'Centro'], ['Sé', 'República']),
  makeCepRange('Centro', '01100-000', '01199-999', ['Barra Funda', 'Bom Retiro', 'Luz', 'Ponte Pequena'], ['Barra Funda', 'Bom Retiro']),
  makeCepRange('Centro', '01200-000', '01299-999', ['Santa Cecília', 'Pacaembu', 'Sumaré', 'Higienópolis', 'Consolação'], ['Santa Cecília', 'Consolação', 'Perdizes']),
  makeCepRange('Centro', '01300-000', '01399-999', ['Consolação', 'Bela Vista', 'Paraíso'], ['Consolação', 'Bela Vista', 'Vila Mariana']),
  makeCepRange('Centro', '01400-000', '01499-999', ['Cerqueira César', 'Jardim Paulista', 'Jardim América', 'Jardim Europa', 'Jardins'], ['Jardim Paulista', 'Pinheiros']),
  makeCepRange('Centro', '01500-000', '01599-999', ['Liberdade', 'Cambuci', 'Aclimação', 'Vila Monumento', 'Jardim da Glória'], ['Liberdade', 'Cambuci', 'Vila Mariana']),

  // Zona Norte (10 faixas)
  makeCepRange('Zona Norte', '02000-000', '02099-999', ['Santana', 'Carandiru', 'Vila Guilherme', 'Jardim São Paulo'], ['Santana', 'Vila Guilherme']),
  makeCepRange('Zona Norte', '02100-000', '02199-999', ['Vila Maria', 'Parque Novo Mundo', 'Jardim Japão'], ['Vila Maria']),
  makeCepRange('Zona Norte', '02200-000', '02299-999', ['Tucuruvi', 'Jaçanã', 'Parque Edu Chaves', 'Vila Medeiros', 'Vila Ede'], ['Tucuruvi', 'Jaçanã', 'Vila Medeiros']),
  makeCepRange('Zona Norte', '02300-000', '02399-999', ['Jardim Tremembé', 'Barro Branco', 'Água Fria'], ['Tremembé', 'Tucuruvi', 'Santana']),
  makeCepRange('Zona Norte', '02400-000', '02499-999', ['Mandaqui', 'Imirim', 'Lauzane Paulista', 'Santa Teresinha', 'Santana'], ['Mandaqui', 'Santana']),
  makeCepRange('Zona Norte', '02500-000', '02599-999', ['Casa Verde', 'Parque Peruche'], ['Casa Verde']),
  makeCepRange('Zona Norte', '02600-000', '02699-999', ['Vila Nova Cachoeirinha', 'Jardim Peri Peri'], ['Cachoeirinha']),
  makeCepRange('Zona Norte', '02700-000', '02799-999', ['Limão', 'Nossa Senhora do Ó', 'Itaberaba'], ['Limão', 'Freguesia do Ó']),
  makeCepRange('Zona Norte', '02800-000', '02899-999', ['Brasilândia', 'Morro Grande'], ['Brasilândia']),
  makeCepRange('Zona Norte', '02900-000', '02999-999', ['Freguesia do Ó', 'Pirituba', 'Piqueri'], ['Freguesia do Ó', 'Pirituba']),

  // Zona Leste (15 faixas: 030xx–039xx e 080xx–084xx)
  makeCepRange('Zona Leste', '03000-000', '03099-999', ['Belenzinho', 'Brás', 'Belém', 'Pari', 'Canindé', 'Catumbi', 'Parque São Jorge'], ['Belém', 'Brás', 'Pari', 'Tatuapé']),
  makeCepRange('Zona Leste', '03100-000', '03199-999', ['Mooca', 'Alto da Mooca', 'Vila Prudente', 'Água Rasa', 'Quarta Parada', 'Parque Mooca', 'Vila Zelina'], ['Moóca', 'Vila Prudente', 'Água Rasa']),
  makeCepRange('Zona Leste', '03200-000', '03299-999', ['Vila Ema', 'Parque São Lucas', 'Vila Alpina', 'Sapopemba'], ['São Lucas', 'Vila Prudente', 'Sapopemba']),
  makeCepRange('Zona Leste', '03300-000', '03399-999', ['Tatuapé', 'Vila Formosa', 'Jardim Colorado', 'Vila Gomes Cardim', 'Jardim Anália Franco'], ['Tatuapé', 'Vila Formosa', 'Água Rasa']),
  makeCepRange('Zona Leste', '03400-000', '03499-999', ['Vila Carrão', 'Carrãozinho'], ['Carrão', 'Aricanduva']),
  makeCepRange('Zona Leste', '03500-000', '03599-999', ['Vila Matilde', 'Cidade Patriarca', 'Artur Alvim'], ['Vila Matilde', 'Artur Alvim']),
  makeCepRange('Zona Leste', '03600-000', '03699-999', ['Penha', 'Vila Esperança', 'Vila Ré', 'Cidade A. E. Carvalho'], ['Penha', 'Artur Alvim']),
  makeCepRange('Zona Leste', '03700-000', '03799-999', ['Cangaíba', 'Engenho Goulart', 'Ponte Rasa'], ['Cangaíba', 'Ponte Rasa']),
  makeCepRange('Zona Leste', '03800-000', '03899-999', ['Ermelino Matarazzo', 'Vila Paranaguá'], ['Ermelino Matarazzo']),
  makeCepRange('Zona Leste', '03900-000', '03999-999', ['São Mateus', 'Iguaçu'], ['São Mateus', 'Sapopemba']),
  makeCepRange('Zona Leste', '08000-000', '08099-999', ['São Miguel Paulista', 'Vila Jacuí', 'Jardim Helena'], ['São Miguel', 'Vila Jacuí', 'Jardim Helena']),
  makeCepRange('Zona Leste', '08100-000', '08199-999', ['Itaim Paulista', 'Vila Curuçá'], ['Itaim Paulista', 'Vila Curuçá']),
  makeCepRange('Zona Leste', '08200-000', '08299-999', ['Itaquera', 'Cidade Líder', 'José Bonifácio', 'Parque do Carmo'], ['Itaquera', 'Cidade Líder', 'José Bonifácio', 'Parque do Carmo']),
  makeCepRange('Zona Leste', '08300-000', '08399-999', ['São Mateus', 'São Rafael', 'Iguatemi'], ['São Mateus', 'São Rafael', 'Iguatemi']),
  makeCepRange('Zona Leste', '08400-000', '08499-999', ['Guaianases', 'Lajeado', 'Cidade Tiradentes'], ['Guaianases', 'Lajeado', 'Cidade Tiradentes']),

  // Zona Sul (10 faixas)
  makeCepRange('Zona Sul', '04000-000', '04099-999', ['Vila Mariana', 'Vila Clementino', 'Paraíso', 'Indianópolis', 'Moema', 'Planalto Paulista', 'Mirandópolis'], ['Vila Mariana', 'Moema', 'Saúde']),
  makeCepRange('Zona Sul', '04100-000', '04199-999', ['Jardim Glória', 'Saúde', 'Água Funda', 'Vila Mercês', 'Vila Liviero'], ['Saúde', 'Cursino', 'Vila Mariana']),
  makeCepRange('Zona Sul', '04200-000', '04299-999', ['Ipiranga', 'Vila Carioca', 'Sacomã', 'Moinho Velho', 'São João Clímaco'], ['Ipiranga', 'Sacomã']),
  makeCepRange('Zona Sul', '04300-000', '04399-999', ['Jabaquara', 'Jardim Aeroporto', 'Vila Santa Catarina', 'Vila Guarani', 'Vila Mascote'], ['Jabaquara', 'Campo Belo']),
  makeCepRange('Zona Sul', '04400-000', '04499-999', ['Cidade Ademar', 'Pedreira', 'Jardim Miriam', 'Americanópolis'], ['Cidade Ademar', 'Pedreira']),
  makeCepRange('Zona Sul', '04500-000', '04599-999', ['Brooklin Novo', 'Brooklin', 'Itaim Bibi', 'Vila Olímpia', 'Moema', 'Vila Nova Conceição'], ['Itaim Bibi', 'Moema']),
  makeCepRange('Zona Sul', '04600-000', '04699-999', ['Brooklin Paulista', 'Campo Belo', 'Aeroporto', 'Cidade Ademar', 'Campo Grande', 'Jurubatuba', 'Chácara Flora', 'Chácara Monte Alegre'], ['Campo Belo', 'Campo Grande', 'Santo Amaro']),
  makeCepRange('Zona Sul', '04700-000', '04799-999', ['Santo Amaro', 'Chácara Santo Antônio', 'Granja Julieta', 'Socorro', 'Veleiros', 'Interlagos', 'Alto da Boa Vista'], ['Santo Amaro', 'Socorro']),
  makeCepRange('Zona Sul', '04800-000', '04899-999', ['Cidade Dutra', 'Rio Bonito', 'Parque Grajaú', 'Parelheiros'], ['Cidade Dutra', 'Grajaú', 'Parelheiros', 'Marsilac']),
  makeCepRange('Zona Sul', '04900-000', '04999-999', ['Guarapiranga', 'Capela do Socorro', 'Jardim Ângela', 'Jardim São Luís'], ['Socorro', 'Jardim Ângela', 'Jardim São Luís']),

  // Zona Oeste (9 faixas)
  makeCepRange('Zona Oeste', '05000-000', '05099-999', ['Lapa', 'Perdizes', 'Água Branca', 'Alto da Lapa', 'Vila Anastácia', 'Pompéia', 'Vila Romana'], ['Lapa', 'Perdizes', 'Barra Funda']),
  makeCepRange('Zona Oeste', '05100-000', '05199-999', ['Vila Jaguara', 'Pirituba', 'Parque São Domingos'], ['Jaguara', 'Pirituba', 'São Domingos']),
  makeCepRange('Zona Oeste', '05200-000', '05299-999', ['Jaraguá', 'Perus', 'Anhanguera'], ['Jaraguá', 'Perus', 'Anhanguera']),
  makeCepRange('Zona Oeste', '05300-000', '05399-999', ['Vila Leopoldina', 'Ceasa', 'Jaguaré', 'Rio Pequeno', 'Vila Hamburguesa', 'Vila Remédios'], ['Vila Leopoldina', 'Jaguaré', 'Rio Pequeno']),
  makeCepRange('Zona Oeste', '05400-000', '05499-999', ['Pinheiros', 'Vila Madalena', 'Alto de Pinheiros'], ['Pinheiros', 'Alto de Pinheiros']),
  makeCepRange('Zona Oeste', '05500-000', '05599-999', ['Butantã', 'Caxingui', 'Cidade Universitária (USP)', 'Jardim Peri-Peri', 'Jardim Bonfiglioli'], ['Butantã', 'Raposo Tavares', 'Rio Pequeno']),
  makeCepRange('Zona Oeste', '05600-000', '05699-999', ['Cidade Jardim', 'Morumbi', 'Vila Sônia', 'Jardim Guedala', 'Jardim Leonor', 'Real Parque'], ['Morumbi', 'Vila Sônia', 'Vila Andrade']),
  makeCepRange('Zona Oeste', '05700-000', '05799-999', ['Campo Limpo', 'Pirajuçara', 'Vila Andrade'], ['Campo Limpo', 'Vila Andrade']),
  makeCepRange('Zona Oeste', '05800-000', '05899-999', ['Capão Redondo', 'Vila Das Belezas', 'Jardim São Luís'], ['Capão Redondo', 'Jardim São Luís']),
];

/**
 * Mapeamento de bairros populares / sub-bairros de São Paulo para seus Distritos Municipais oficiais.
 */
export const SP_BAIRRO_TO_DISTRITO_ALIASES: Record<string, string> = {
  jardins: 'Jardim Paulista',
  'jardim america': 'Jardim Paulista',
  'jardim europa': 'Jardim Paulista',
  'cerqueira cesar': 'Jardim Paulista',
  'vila nova conceicao': 'Moema',
  indianopolis: 'Moema',
  'moema passaros': 'Moema',
  'moema indios': 'Moema',
  brooklin: 'Itaim Bibi',
  'brooklin novo': 'Itaim Bibi',
  'brooklin velho': 'Santo Amaro',
  'brooklin paulista': 'Campo Belo',
  'vila olimpia': 'Itaim Bibi',
  higienopolis: 'Consolação',
  pacaembu: 'Consolação',
  sumare: 'Perdizes',
  pompeia: 'Perdizes',
  'vila pompeia': 'Perdizes',
  'agua branca': 'Barra Funda',
  'vila madalena': 'Pinheiros',
  paraiso: 'Vila Mariana',
  'vila clementino': 'Vila Mariana',
  aclimacao: 'Liberdade',
  'alto de santana': 'Santana',
  carandiru: 'Santana',
  'jardim sao paulo': 'Santana',
  'jardim analia franco': 'Vila Formosa',
  'analia franco': 'Vila Formosa',
  belenzinho: 'Belém',
  'alto da mooca': 'Moóca',
  'parque mooca': 'Moóca',
  mooca: 'Moóca',
  'vila carrao': 'Carrão',
  'chacara santo antonio': 'Santo Amaro',
  'granja julieta': 'Santo Amaro',
  'alto da boa vista': 'Santo Amaro',
  interlagos: 'Socorro',
  'real parque': 'Morumbi',
  'cidade jardim': 'Morumbi',
  'jardim guedala': 'Morumbi',
  panamby: 'Vila Andrade',
  'vila nova cachoeirinha': 'Cachoeirinha',
  'sao miguel paulista': 'São Miguel',
  'parque sao lucas': 'São Lucas',
  'santa efigenia': 'República',
  luz: 'Bom Retiro',
  centro: 'Sé',
};

export function normalizeLocationText(value: string): string {
  return (value || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/['’]/g, '')
    .replace(/[^a-z0-9\s/-]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

const DISTRITO_BY_NORM = new Map<string, SpDistritoOficial>();
for (const entry of SP_DISTRITOS_OFICIAIS) {
  DISTRITO_BY_NORM.set(normalizeLocationText(entry.distrito), entry);
}

export function formatCep(digitsOrNum: string | number): string {
  const digits = String(digitsOrNum).replace(/\D/g, '').padStart(8, '0').slice(0, 8);
  return `${digits.slice(0, 5)}-${digits.slice(5, 8)}`;
}

export function normalizeCepDigits(raw: string | undefined | null): number | null {
  const digits = (raw || '').replace(/\D/g, '');
  if (digits.length !== 8) return null;
  const num = Number(digits);
  return Number.isFinite(num) ? num : null;
}

export function findCepRangeByNumber(cepNum: number): SpCepRange | null {
  for (const r of SP_FAIXAS_CEP) {
    if (cepNum >= r.inicioNum && cepNum <= r.fimNum) {
      return r;
    }
  }
  return null;
}

export function normalizeZonaInput(raw: string): SpZona | null {
  const n = normalizeLocationText(raw);
  if (!n || n === 'todas' || n === 'todos') return null;
  if (n === 'centro' || n === 'regiao central' || n === 'zona central') return 'Centro';
  if (n === 'norte' || n === 'zona norte' || n === 'zn') return 'Zona Norte';
  if (n === 'sul' || n === 'zona sul' || n === 'zs') return 'Zona Sul';
  if (n === 'leste' || n === 'zona leste' || n === 'zl') return 'Zona Leste';
  if (n === 'oeste' || n === 'zona oeste' || n === 'zo') return 'Zona Oeste';
  return null;
}

function expandCepBound(rawDigits: string, side: 'min' | 'max'): number {
  const clean = rawDigits.replace(/\D/g, '').slice(0, 8);
  const padChar = side === 'min' ? '0' : '9';
  return Number(clean.padEnd(8, padChar));
}

function enrichParsedCep(
  kind: ParsedCepQuery['kind'],
  raw: string,
  minNum: number,
  maxNum: number
): ParsedCepQuery {
  const low = Math.min(minNum, maxNum);
  const high = Math.max(minNum, maxNum);
  const minFormatted = formatCep(low);
  const maxFormatted = formatCep(high);

  const matchedRanges = SP_FAIXAS_CEP.filter((r) => r.inicioNum <= high && r.fimNum >= low);

  const zonasSet = new Set<SpZona>();
  const distritosSet = new Set<string>();
  const subprefSet = new Set<string>();
  const bairrosSet = new Set<string>();

  for (const r of matchedRanges) {
    zonasSet.add(r.zonaCep);
    for (const d of r.distritosRelacionados) {
      distritosSet.add(d);
      const info = DISTRITO_BY_NORM.get(normalizeLocationText(d));
      if (info) {
        zonasSet.add(info.zona);
        subprefSet.add(info.subprefeitura);
      }
    }
    for (const b of r.bairros) {
      bairrosSet.add(b);
    }
  }

  const label =
    kind === 'exact'
      ? `CEP ${minFormatted}`
      : `Faixa ${minFormatted} a ${maxFormatted}`;

  return {
    kind,
    raw: raw.trim(),
    minNum: low,
    maxNum: high,
    minFormatted,
    maxFormatted,
    label,
    matchedRanges,
    inferredZonas: Array.from(zonasSet),
    inferredDistritos: Array.from(distritosSet),
    inferredSubprefeituras: Array.from(subprefSet),
    inferredBairros: Array.from(bairrosSet),
  };
}

/**
 * Interpreta CEP exato (04510-040 / 04510040), prefixo (045 / 0142) ou Faixa de CEP
 * (04500-000 a 04599-999, 04500000-04599999, 04500..04599, etc.).
 */
export function parseCepQuery(input: string): ParsedCepQuery | null {
  const raw = (input || '').trim();
  if (!raw) return null;

  // Ignora textos puramente alfabéticos sem dígitos de CEP
  const strippedLabel = raw.replace(/^faixa\s*(?:de\s*)?cep\s*:?\s*/i, '').replace(/^cep\s*:?\s*/i, '').trim();

  // 1) Faixa explícita: "04500-000 a 04599-999", "04500000 - 04599999", "04500..04599", "04500 ate 04599"
  const rangeMatch = strippedLabel.match(
    /^(\d{2,5}-?\d{0,3})\s*(?:a|ate|até|to|\.\.|–|—|\/|\s-\s|(?<=\d{8})-)\s*(\d{2,5}-?\d{0,3})$/i
  );
  if (rangeMatch) {
    const d1 = rangeMatch[1].replace(/\D/g, '');
    const d2 = rangeMatch[2].replace(/\D/g, '');
    if (d1.length >= 2 && d2.length >= 2) {
      return enrichParsedCep('range', raw, expandCepBound(d1, 'min'), expandCepBound(d2, 'max'));
    }
  }

  // 1b) Faixa compacta de 16 dígitos separada por hífen (ex: 04500000-04599999)
  const compactRange = strippedLabel.match(/^(\d{8})\s*-\s*(\d{8})$/);
  if (compactRange) {
    return enrichParsedCep('range', raw, Number(compactRange[1]), Number(compactRange[2]));
  }

  // 2) CEP único completo (04510-040 ou 04510040)
  const exactMatch = strippedLabel.match(/^(\d{5})-?(\d{3})$/);
  if (exactMatch) {
    const num = Number(`${exactMatch[1]}${exactMatch[2]}`);
    return enrichParsedCep('exact', raw, num, num);
  }

  // 3) Prefixo numérico de CEP (2 a 7 dígitos, ex: 045, 0142, 05404)
  const prefixMatch = strippedLabel.match(/^(\d{2,5})-?(\d{0,2})$/);
  if (prefixMatch) {
    const digits = `${prefixMatch[1]}${prefixMatch[2]}`;
    if (digits.length >= 2 && digits.length <= 7) {
      return enrichParsedCep('prefix', raw, expandCepBound(digits, 'min'), expandCepBound(digits, 'max'));
    }
  }

  return null;
}

export function resolveDistritoByBairro(bairro: string, cepNum: number | null): SpDistritoOficial | null {
  const normBairro = normalizeLocationText(bairro);
  if (normBairro) {
    const direct = DISTRITO_BY_NORM.get(normBairro);
    if (direct) return direct;

    const aliasDistrito = SP_BAIRRO_TO_DISTRITO_ALIASES[normBairro];
    if (aliasDistrito) {
      const fromAlias = DISTRITO_BY_NORM.get(normalizeLocationText(aliasDistrito));
      if (fromAlias) return fromAlias;
    }

    // Busca parcial em nomes oficiais de distrito
    for (const entry of SP_DISTRITOS_OFICIAIS) {
      const dn = normalizeLocationText(entry.distrito);
      if (normBairro.includes(dn) || dn.includes(normBairro)) {
        return entry;
      }
    }
  }

  if (cepNum !== null) {
    const range = findCepRangeByNumber(cepNum);
    if (range && range.distritosRelacionados.length > 0) {
      const primary = DISTRITO_BY_NORM.get(normalizeLocationText(range.distritosRelacionados[0]));
      if (primary) return primary;
    }
  }

  return null;
}

export function resolveImovelLocation(imovel: Imovel): ImovelLocationMeta {
  const estado = (imovel.estado || 'SP').trim().toUpperCase();
  const cidade = (imovel.cidade || 'São Paulo').trim();
  const bairro = (imovel.bairro || '').trim();
  const ruaPublica = maskPublicStreet(imovel.logradouro || '');
  const cepNumerico = normalizeCepDigits(imovel.cep);
  const cepFormatado = cepNumerico !== null ? formatCep(cepNumerico) : (imovel.cep || '').trim();

  const isSaoPauloCapital =
    estado === 'SP' && normalizeLocationText(cidade) === 'sao paulo';

  if (!isSaoPauloCapital) {
    return {
      estado,
      cidade,
      zonaOficial: null,
      zonaCep: null,
      zonasMatch: [],
      subprefeitura: null,
      distrito: null,
      bairro,
      ruaPublica,
      cepFormatado,
      cepNumerico,
      faixaCep: null,
    };
  }

  const faixaCep = cepNumerico !== null ? findCepRangeByNumber(cepNumerico) : null;
  const distritoInfo = resolveDistritoByBairro(bairro, cepNumerico);

  const zonaOficial = distritoInfo?.zona ?? faixaCep?.zonaCep ?? null;
  const zonaCep = faixaCep?.zonaCep ?? null;

  const zonasSet = new Set<SpZona>();
  if (zonaOficial) zonasSet.add(zonaOficial);
  if (zonaCep) zonasSet.add(zonaCep);

  return {
    estado,
    cidade,
    zonaOficial,
    zonaCep,
    zonasMatch: Array.from(zonasSet),
    subprefeitura: distritoInfo?.subprefeitura ?? null,
    distrito: distritoInfo?.distrito ?? null,
    bairro,
    ruaPublica,
    cepFormatado,
    cepNumerico,
    faixaCep,
  };
}

function matchesEstado(meta: ImovelLocationMeta, estado: string): boolean {
  if (!estado || estado === 'todos') return true;
  return meta.estado.toUpperCase() === estado.trim().toUpperCase();
}

function matchesCidade(meta: ImovelLocationMeta, cidade: string): boolean {
  if (!cidade || cidade === 'todas' || cidade === 'todos') return true;
  return normalizeLocationText(meta.cidade) === normalizeLocationText(cidade);
}

function matchesZona(meta: ImovelLocationMeta, zona: string): boolean {
  const z = normalizeZonaInput(zona);
  if (!z) return true;
  return meta.zonasMatch.includes(z);
}

function matchesDistrito(meta: ImovelLocationMeta, distrito: string): boolean {
  if (!distrito || distrito === 'todos') return true;
  const target = normalizeLocationText(distrito);
  if (meta.distrito && normalizeLocationText(meta.distrito) === target) return true;
  if (meta.faixaCep) {
    const hasDistritoInRange = meta.faixaCep.distritosRelacionados.some(
      (d) => normalizeLocationText(d) === target
    );
    if (hasDistritoInRange && normalizeLocationText(meta.bairro) === target) return true;
  }
  return false;
}

function matchesBairro(meta: ImovelLocationMeta, bairro: string): boolean {
  if (!bairro || bairro === 'todos') return true;
  return normalizeLocationText(meta.bairro) === normalizeLocationText(bairro);
}

function matchesRua(meta: ImovelLocationMeta, rua: string): boolean {
  const q = normalizeLocationText(rua);
  if (!q) return true;
  return normalizeLocationText(meta.ruaPublica).includes(q);
}

function matchesCepParsed(meta: ImovelLocationMeta, parsed: ParsedCepQuery): boolean {
  if (meta.cepNumerico !== null) {
    if (meta.cepNumerico >= parsed.minNum && meta.cepNumerico <= parsed.maxNum) {
      return true;
    }
  }
  // Se digitou CEP exato que não bateu na mesma rua mas pertence a uma faixa oficial de SP,
  // só expande quando for prefixo/faixa; para CEP exato mantém precisão estrita primeiro.
  return false;
}

export function getCascadingLocationOptions(
  imoveis: Imovel[],
  filter: TerritorialSearchFilter
): CascadingLocationOptions {
  const enriched = imoveis.map((im) => ({ im, meta: resolveImovelLocation(im) }));

  // 1. Estados disponíveis
  const estadoCounts = new Map<string, number>();
  for (const { meta } of enriched) {
    estadoCounts.set(meta.estado, (estadoCounts.get(meta.estado) ?? 0) + 1);
  }
  const estados: CascadingOptionCount[] = Array.from(estadoCounts.entries())
    .sort((a, b) => a[0].localeCompare(b[0], 'pt-BR'))
    .map(([uf, count]) => ({ value: uf, label: uf, count }));

  // 2. Cidades filtradas por Estado
  const afterEstado = enriched.filter(({ meta }) => matchesEstado(meta, filter.estado));
  const cidadeCounts = new Map<string, number>();
  for (const { meta } of afterEstado) {
    cidadeCounts.set(meta.cidade, (cidadeCounts.get(meta.cidade) ?? 0) + 1);
  }
  const cidades: CascadingOptionCount[] = Array.from(cidadeCounts.entries())
    .sort((a, b) => a[0].localeCompare(b[0], 'pt-BR'))
    .map(([cidade, count]) => ({ value: cidade, label: cidade, count }));

  // 3. Zonas (SP Capital sempre lista as 5 zonas oficiais com contagem do catálogo)
  const afterCidade = afterEstado.filter(({ meta }) => matchesCidade(meta, filter.cidade));
  const isSaoPauloContext =
    (filter.estado === 'todos' || filter.estado === 'SP') &&
    (filter.cidade === 'todas' || normalizeLocationText(filter.cidade) === 'sao paulo') &&
    afterCidade.some(({ meta }) => meta.estado === 'SP' && normalizeLocationText(meta.cidade) === 'sao paulo');

  const zonas: CascadingOptionCount[] = isSaoPauloContext
    ? SP_ZONAS_ORDENADAS.map((z) => ({
        value: z,
        label: z,
        count: afterCidade.filter(({ meta }) => meta.zonasMatch.includes(z)).length,
      }))
    : [];

  // 4. Distritos (96 oficiais de SP filtrados pela Zona selecionada, ordenando os com imóveis primeiro)
  const afterZona = afterCidade.filter(({ meta }) => matchesZona(meta, filter.zona));
  const selectedZonaNorm = normalizeZonaInput(filter.zona);

  const distritos: CascadingOptionCount[] = isSaoPauloContext
    ? SP_DISTRITOS_OFICIAIS.filter((d) => !selectedZonaNorm || d.zona === selectedZonaNorm)
        .map((d) => {
          const count = afterZona.filter(({ meta }) => matchesDistrito(meta, d.distrito)).length;
          return {
            value: d.distrito,
            label: d.distrito,
            count,
            meta: `${d.subprefeitura} · ${d.zona}`,
          };
        })
        .sort((a, b) => {
          if (a.count > 0 && b.count === 0) return -1;
          if (a.count === 0 && b.count > 0) return 1;
          return a.label.localeCompare(b.label, 'pt-BR');
        })
    : [];

  // 5. Bairros filtrados por Estado > Cidade > Zona > Distrito
  const afterDistrito = afterZona.filter(({ meta }) => matchesDistrito(meta, filter.distrito));
  const bairroCounts = new Map<string, number>();
  for (const { meta } of afterDistrito) {
    bairroCounts.set(meta.bairro, (bairroCounts.get(meta.bairro) ?? 0) + 1);
  }
  const bairros: CascadingOptionCount[] = Array.from(bairroCounts.entries())
    .sort((a, b) => a[0].localeCompare(b[0], 'pt-BR'))
    .map(([bairro, count]) => ({ value: bairro, label: bairro, count }));

  // 6. Faixas de CEP oficiais de SP filtradas por Zona / Distrito
  const selectedDistritoNorm = filter.distrito !== 'todos' ? normalizeLocationText(filter.distrito) : '';
  const faixasCep = isSaoPauloContext
    ? SP_FAIXAS_CEP.filter((r) => {
        if (selectedZonaNorm) {
          const matchesRangeZona =
            r.zonaCep === selectedZonaNorm ||
            r.distritosRelacionados.some((d) => {
              const info = DISTRITO_BY_NORM.get(normalizeLocationText(d));
              return info?.zona === selectedZonaNorm;
            });
          if (!matchesRangeZona) return false;
        }
        if (selectedDistritoNorm) {
          const hasD = r.distritosRelacionados.some(
            (d) => normalizeLocationText(d) === selectedDistritoNorm
          );
          if (!hasD) return false;
        }
        return true;
      }).map((r) => ({
        ...r,
        count: afterCidade.filter(
          ({ meta }) =>
            meta.cepNumerico !== null &&
            meta.cepNumerico >= r.inicioNum &&
            meta.cepNumerico <= r.fimNum
        ).length,
      }))
    : [];

  return {
    estados,
    cidades,
    zonas,
    distritos,
    bairros,
    faixasCep,
    isSaoPauloContext,
  };
}

function buildSqlPreviewWhere(
  filter: TerritorialSearchFilter,
  cepParsed: ParsedCepQuery | null
): string {
  const clauses: string[] = ['i.ativo = 1'];
  if (filter.estado !== 'todos') {
    clauses.push(`i.estado = '${filter.estado.replace(/'/g, '')}'`);
  }
  if (filter.cidade !== 'todas') {
    clauses.push(`i.cidade = '${filter.cidade.replace(/'/g, '')}'`);
  }
  const z = normalizeZonaInput(filter.zona);
  if (z) {
    clauses.push(`i.zona = '${z}'`);
  }
  if (filter.distrito !== 'todos') {
    clauses.push(`i.distrito = '${filter.distrito.replace(/'/g, '')}'`);
  }
  if (filter.bairro !== 'todos') {
    clauses.push(`i.bairro = '${filter.bairro.replace(/'/g, '')}'`);
  }
  if (filter.rua.trim()) {
    clauses.push(`i.logradouro LIKE '%${filter.rua.trim().replace(/'/g, '')}%'`);
  }
  if (cepParsed) {
    clauses.push(`i.cep_num BETWEEN ${cepParsed.minNum} AND ${cepParsed.maxNum}`);
  }
  return clauses.join(' AND ');
}

export function filterImoveisByLocation(
  imoveis: Imovel[],
  filter: TerritorialSearchFilter
): TerritorialSearchResult {
  const cepFromField = parseCepQuery(filter.cepInput);
  const queryTrimmed = filter.query.trim();
  const cepFromQuery = !cepFromField && queryTrimmed ? parseCepQuery(queryTrimmed) : null;
  const activeCep = cepFromField ?? cepFromQuery;

  const queryZona = !activeCep && queryTrimmed ? normalizeZonaInput(queryTrimmed) : null;
  const queryNorm = normalizeLocationText(queryTrimmed);
  const queryDistrito =
    !activeCep && !queryZona && queryNorm ? DISTRITO_BY_NORM.get(queryNorm) ?? null : null;

  let queryDetectedType: TerritorialSearchResult['queryDetectedType'] = 'none';
  if (cepFromQuery) {
    queryDetectedType = 'cep';
  } else if (queryZona) {
    queryDetectedType = 'zona';
  } else if (queryDistrito) {
    queryDetectedType = 'distrito';
  } else if (queryNorm) {
    queryDetectedType = 'texto';
  }

  const enriched = imoveis.map((imovel) => ({
    imovel,
    meta: resolveImovelLocation(imovel),
  }));

  const matchesBase = ({ imovel, meta }: { imovel: Imovel; meta: ImovelLocationMeta }): boolean => {
    if (!matchesEstado(meta, filter.estado)) return false;
    if (!matchesCidade(meta, filter.cidade)) return false;
    if (!matchesZona(meta, filter.zona)) return false;
    if (!matchesDistrito(meta, filter.distrito)) return false;
    if (!matchesBairro(meta, filter.bairro)) return false;
    if (!matchesRua(meta, filter.rua)) return false;

    if (activeCep && !matchesCepParsed(meta, activeCep)) {
      return false;
    }

    if (queryTrimmed && !cepFromQuery) {
      if (queryZona) {
        if (!meta.zonasMatch.includes(queryZona)) return false;
      } else if (queryDistrito) {
        if (!matchesDistrito(meta, queryDistrito.distrito)) return false;
      } else {
        const hay = normalizeLocationText(
          [
            imovel.titulo,
            buildSeoDisplayTitle(imovel),
            meta.estado,
            meta.cidade,
            meta.zonaOficial ?? '',
            meta.zonaCep ?? '',
            meta.subprefeitura ?? '',
            meta.distrito ?? '',
            meta.bairro,
            meta.ruaPublica,
            meta.cepFormatado,
            imovel.resumoLlm,
          ].join(' ')
        );
        if (!hay.includes(queryNorm)) return false;
      }
    }

    return true;
  };

  let matched = enriched.filter(matchesBase).map((e) => e.imovel);

  // Fallback inteligente para CEP exato: se nenhum imóvel tem o CEP exato daquela rua,
  // verifica imóveis na mesma faixa oficial de CEP (ex: 04510-000 -> faixa 04500-000 a 04599-999)
  let expandedExactCepRange = false;
  if (matched.length === 0 && activeCep && activeCep.kind === 'exact' && activeCep.matchedRanges.length > 0) {
    const primaryRange = activeCep.matchedRanges[0];
    const rangeParsed = enrichParsedCep('range', activeCep.raw, primaryRange.inicioNum, primaryRange.fimNum);
    const expanded = enriched
      .filter(({ imovel, meta }) => {
        if (!matchesEstado(meta, filter.estado)) return false;
        if (!matchesCidade(meta, filter.cidade)) return false;
        if (!matchesZona(meta, filter.zona)) return false;
        if (!matchesDistrito(meta, filter.distrito)) return false;
        if (!matchesBairro(meta, filter.bairro)) return false;
        if (!matchesRua(meta, filter.rua)) return false;
        return matchesCepParsed(meta, rangeParsed);
      })
      .map((e) => e.imovel);
    if (expanded.length > 0) {
      matched = expanded;
      expandedExactCepRange = true;
    }
  }

  // Monta leitura editorial limpa (zero-pill) da resolução territorial ativa
  const resolvedSummary: string[] = [];
  if (filter.estado !== 'todos') resolvedSummary.push(`UF ${filter.estado}`);
  if (filter.cidade !== 'todas') resolvedSummary.push(filter.cidade);
  const activeZona = normalizeZonaInput(filter.zona) ?? queryZona;
  if (activeZona) resolvedSummary.push(activeZona);

  const activeDistritoName =
    filter.distrito !== 'todos' ? filter.distrito : queryDistrito?.distrito ?? null;
  if (activeDistritoName) {
    const dInfo = DISTRITO_BY_NORM.get(normalizeLocationText(activeDistritoName));
    resolvedSummary.push(
      dInfo
        ? `Distrito ${dInfo.distrito} (Subprefeitura ${dInfo.subprefeitura})`
        : `Distrito ${activeDistritoName}`
    );
  }
  if (filter.bairro !== 'todos') resolvedSummary.push(`Bairro ${filter.bairro}`);
  if (filter.rua.trim()) resolvedSummary.push(`Rua "${filter.rua.trim()}"`);

  if (activeCep) {
    if (expandedExactCepRange && activeCep.matchedRanges[0]) {
      const r = activeCep.matchedRanges[0];
      resolvedSummary.push(
        `${activeCep.label} ampliado para faixa ${r.inicio} a ${r.fim} (${r.zonaCep} · ${r.bairros.slice(0, 3).join(', ')})`
      );
    } else if (activeCep.matchedRanges.length > 0) {
      const zonesStr = activeCep.inferredZonas.join(' / ');
      const distStr = activeCep.inferredDistritos.slice(0, 3).join(', ');
      resolvedSummary.push(
        `${activeCep.label} · ${zonesStr}${distStr ? ` · Distritos: ${distStr}` : ''}`
      );
    } else {
      resolvedSummary.push(activeCep.label);
    }
  }

  let fallbackZonaSuggestion: SpZona | null = null;
  if (matched.length === 0) {
    if (activeCep?.inferredZonas[0]) {
      fallbackZonaSuggestion = activeCep.inferredZonas[0];
    } else if (activeDistritoName) {
      fallbackZonaSuggestion = DISTRITO_BY_NORM.get(normalizeLocationText(activeDistritoName))?.zona ?? null;
    } else if (activeZona) {
      fallbackZonaSuggestion = activeZona;
    }
  }

  return {
    items: matched,
    cepResolution: activeCep,
    queryDetectedType,
    resolvedSummary,
    fallbackZonaSuggestion,
    sqlPreviewWhere: buildSqlPreviewWhere(filter, activeCep),
  };
}
