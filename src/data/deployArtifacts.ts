export interface DeployArtifact {
  id: string;
  path: string;
  layer: string;
  runtime: string;
  summary: string;
  content: string;
}

export const DEPLOY_ARTIFACTS: DeployArtifact[] = [
  {
    id: 'schema-sql',
    path: 'deploy/sql/001_schema.sql',
    layer: 'MariaDB 10.11.19',
    runtime: 'SQL / InnoDB Espacial',
    summary:
      'Tabelas hz_corretores, hz_imoveis (POINT NOT NULL + SPATIAL INDEX + conteudo_hash), hz_fotos (UNIQUE uk_imovel_foto + CASCADE) e hz_redirects_301.',
    content: `-- Houzez V2 (v2.houzez.com.br) — MariaDB 10.11.19
CREATE TABLE IF NOT EXISTS hz_corretores (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    creci_normalizado VARCHAR(32) NOT NULL,
    creci_exibicao VARCHAR(40) NOT NULL,
    nome VARCHAR(120) NOT NULL,
    whatsapp_e164 VARCHAR(20) NOT NULL,
    is_avulso TINYINT(1) NOT NULL DEFAULT 0,
    rodizio_peso INT UNSIGNED NOT NULL DEFAULT 10,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uk_creci (creci_normalizado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hz_imoveis (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    orulo_id VARCHAR(64) NOT NULL,
    slug VARCHAR(180) NOT NULL,
    titulo VARCHAR(200) NOT NULL,
    cidade VARCHAR(100) NOT NULL,
    bairro VARCHAR(120) NOT NULL,
    preco_min DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    area_min DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    dormitorios_min TINYINT UNSIGNED NOT NULL DEFAULT 1,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    coordenadas POINT NOT NULL,
    blocos_llm_json LONGTEXT NULL,
    keywords_locais_json LONGTEXT NULL,
    faq_json LONGTEXT NULL,
    cta_porque VARCHAR(360) NOT NULL DEFAULT '',
    conteudo_hash CHAR(64) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uk_orulo_id (orulo_id),
    UNIQUE KEY uk_slug (slug),
    SPATIAL INDEX sp_idx_coordenadas (coordenadas),
    KEY idx_catalogo_busca (ativo, cidade, bairro, preco_min, dormitorios_min)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hz_fotos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    imovel_id BIGINT UNSIGNED NOT NULL,
    orulo_foto_hash CHAR(40) NOT NULL,
    url_original VARCHAR(512) NOT NULL,
    ordem SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_capa TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_imovel_foto (imovel_id, orulo_foto_hash),
    CONSTRAINT fk_fotos_imovel FOREIGN KEY (imovel_id) REFERENCES hz_imoveis (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;`,
  },
  {
    id: 'htaccess',
    path: 'deploy/php/public/.htaccess',
    layer: 'LiteSpeed / Borda',
    runtime: 'Apache/LiteSpeed Rewrite + Auth',
    summary:
      'Bloqueia v2.houzez.com.br com Basic Auth + X-Robots-Tag: noindex antes da virada, cacheia estáticos e aplica 301 estruturais sem acordar PHP.',
    content: `Options -Indexes +FollowSymLinks
DirectoryIndex index.php

<IfModule mod_headers.c>
    Header always set X-Robots-Tag "noindex, nofollow, noarchive"
    Header always set X-Content-Type-Options "nosniff"
</IfModule>

<IfModule mod_auth_basic.c>
    AuthType Basic
    AuthName "Houzez V2 - Ambiente Restrito"
    AuthUserFile /home/SEU_USUARIO/domains/v2.houzez.com.br/.htpasswd
    Require valid-user
</IfModule>

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^property/([a-zA-Z0-9\\-]+)/?$ /imovel/$1 [R=301,L,NC]
    RewriteRule ^property-city/([a-zA-Z0-9\\-]+)/?$ /imoveis/$1 [R=301,L,NC]
    RewriteRule ^property-type/([a-zA-Z0-9\\-]+)/?$ /imoveis?tipologia=$1 [R=301,L,NC,QSA]

    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [L]
</IfModule>`,
  },
  {
    id: 'broker-php',
    path: 'deploy/php/src/BrokerResolver.php',
    layer: 'SSR PHP 8.5.12',
    runtime: 'PHP 8.5 + Redis',
    summary:
      'Resolve corretor por CRECI + fallback para corretor avulso, grava cookie assinado HMAC de 15 dias (1.296.000s) e gera exclusivamente links WhatsApp (zero tel:).',
    content: `final class BrokerResolver {
    public const COOKIE_NAME = 'hz_broker_15d';
    public const TTL_15_DAYS = 1_296_000;

    public function resolve(?string $creciParam = null): array {
        $requestedCreci = self::normalizeCreci($creciParam);
        if ($requestedCreci !== null && ($broker = $this->findByCreci($requestedCreci))) {
            $this->persistCookie($broker['creci_normalizado'], 'creci_url');
            return $broker + ['origem_atribuicao' => 'creci_url'];
        }
        if (($cookieCreci = $this->readSignedCookie()) && ($broker = $this->findByCreci($cookieCreci))) {
            return $broker + ['origem_atribuicao' => 'cookie_15d'];
        }
        $avulso = $this->pickAvulso();
        $this->persistCookie($avulso['creci_normalizado'], 'corretor_avulso');
        return $avulso + ['origem_atribuicao' => 'corretor_avulso'];
    }
}`,
  },
  {
    id: 'geo-php',
    path: 'deploy/php/src/GeoRepository.php',
    layer: 'Espacial + Redis',
    runtime: 'MariaDB 10.11 + phpredis',
    summary:
      'Usa MBRContains(ST_GeomFromText(POLYGON), coordenadas) com SPATIAL INDEX para recorte do Mapa POS + ST_Distance_Sphere para ordenar por proximidade, cacheado no Redis.',
    content: `SELECT
    i.id, i.slug, i.titulo, i.bairro, i.preco_min, i.latitude, i.longitude,
    ST_Distance_Sphere(i.coordenadas, ST_GeomFromText(:center_wkt)) AS distancia_metros
FROM hz_imoveis i
WHERE i.ativo = 1
  AND MBRContains(ST_GeomFromText(:polygon_wkt), i.coordenadas)
ORDER BY distancia_metros ASC
LIMIT :lim`,
  },
  {
    id: 'orulo-cron',
    path: 'deploy/cron/orulo_importer.py',
    layer: 'Importador Cron',
    runtime: 'Python 3.9.25 (DirectAdmin)',
    summary:
      'Sincroniza API Órulo v2 com lock no Redis, OAuth2 cacheado, retry backoff, hash SHA-256 anti-escrita desnecessária (poupa I/O 5 MB/s) e upsert espacial POINT.',
    content: `# Cron: 15 */2 * * * python orulo_importer.py --delta --warm-cache
# 1. Lock distribuído no Redis: r.set("hz:cron:orulo:lock", pid, nx=True, ex=1800)
# 2. Compara conteudo_hash SHA-256 antes do INSERT ... ON DUPLICATE KEY UPDATE
# 3. Grava POINT(longitude latitude) em hz_imoveis e fotos com uk_imovel_foto
# 4. Invalida apenas chaves hz:imovel:{slug} e hz:busca:* afetadas`,
  },
  {
    id: 'schema-php',
    path: 'deploy/php/src/SchemaBuilder.php',
    layer: 'SEO & Rich Results',
    runtime: 'PHP 8.5 JSON-LD @graph',
    summary:
      'Monta @graph com RealEstateListing, Apartment/SingleFamilyResidence, Offer (BRL), PostalAddress, GeoCoordinates, ImageObject, BreadcrumbList, FAQPage e RealEstateAgent sem avisos.',
    content: `return [
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'RealEstateListing', 'offers' => ['@type' => 'Offer', 'priceCurrency' => 'BRL']],
        ['@type' => $residenceType, 'address' => ['@type' => 'PostalAddress'], 'geo' => ['@type' => 'GeoCoordinates']],
        ['@type' => 'BreadcrumbList'],
        ['@type' => 'RealEstateAgent', 'identifier' => $broker['creci_exibicao']],
        ['@type' => 'FAQPage'],
    ],
];`,
  },
  {
    id: 'location-search-php',
    path: 'deploy/php/src/location_search.php',
    layer: 'Busca Territorial & CEP',
    runtime: 'PHP 8.5 + Redis + MariaDB',
    summary:
      'Sub-rotina #11: busca hierárquica Estado → Cidade → Zona → Distrito (96 PMSP / 31 Subprefeituras) → Bairro → Rua (sem nº) → CEP / Faixa de CEP (50 faixas SP 01000-000 a 08499-999) + endpoint /api/localidades.',
    content: `// Sub-rotina #11: location_search.php
// 1. 96 Distritos Municipais (PMSP) + 50 Faixas de CEP oficiais de São Paulo
// 2. hz_parse_cep_query('04500-000 a 04599-999' | '045' | '04510-040')
// 3. hz_resolve_territorial_filters($_GET, 'i') -> WHERE parametrizado PDO
//    CAST(REPLACE(COALESCE(i.cep, ''), '-', '') AS UNSIGNED) BETWEEN ? AND ?
// 4. Endpoint JSON /api/localidades cacheado no Redis (180s)`,
  },
];
