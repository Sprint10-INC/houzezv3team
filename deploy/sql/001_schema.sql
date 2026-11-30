-- ============================================================================
-- Houzez V2 (v2.houzez.com.br) — Schema Relacional MariaDB 10.11.19
-- Otimizado para CloudLinux (3 GB RAM / 5 MB/s I/O):
--   - Chaves únicas anti-duplicidade (uk_orulo_id, uk_slug, uk_imovel_foto, uk_creci)
--   - Coluna espacial POINT NOT NULL + SPATIAL INDEX (MBRContains / ST_Distance_Sphere)
--   - Charset utf8mb4_unicode_ci + InnoDB com mínimo de escrita em disco
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '-03:00';

CREATE TABLE IF NOT EXISTS hz_corretores (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    creci_normalizado VARCHAR(32) NOT NULL COMMENT 'Ex: 218904F (sem espaços ou pontuação)',
    creci_exibicao VARCHAR(40) NOT NULL COMMENT 'Ex: CRECI-SP 218.904-F',
    nome VARCHAR(120) NOT NULL,
    whatsapp_e164 VARCHAR(20) NOT NULL COMMENT 'Somente dígitos DDI+DDD+Numero. Ex: 5511999990001',
    email VARCHAR(160) NULL,
    foto_url VARCHAR(512) NULL,
    especialidade VARCHAR(160) NULL,
    is_avulso TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = elegível para fallback sem cookie/CRECI',
    rodizio_peso INT UNSIGNED NOT NULL DEFAULT 10,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_creci (creci_normalizado),
    KEY idx_avulso_ativo (is_avulso, ativo, rodizio_peso)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Evolução retrocompatível: arquivamento em vez de DELETE (prova histórica).
ALTER TABLE hz_imoveis ADD COLUMN IF NOT EXISTS arquivado_em DATETIME NULL AFTER ativo;
ALTER TABLE hz_imoveis ADD COLUMN IF NOT EXISTS arquivado_motivo VARCHAR(160) NULL AFTER arquivado_em;

CREATE TABLE IF NOT EXISTS hz_imoveis (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    orulo_id VARCHAR(64) NOT NULL COMMENT 'ID único do empreendimento na API Órulo',
    slug VARCHAR(180) NOT NULL,
    titulo VARCHAR(200) NOT NULL,
    subtitulo VARCHAR(260) NULL,
    status_obra ENUM('lancamento', 'em_construcao', 'pronto', 'usado') NOT NULL DEFAULT 'lancamento',
    tipologia ENUM('apartamento', 'cobertura', 'casa', 'studio', 'comercial') NOT NULL DEFAULT 'apartamento',
    cidade VARCHAR(100) NOT NULL,
    estado CHAR(2) NOT NULL DEFAULT 'SP',
    zona VARCHAR(40) NULL COMMENT 'Centro, Zona Norte, Zona Sul, Zona Leste, Zona Oeste',
    distrito VARCHAR(100) NULL COMMENT 'Distrito Municipal oficial PMSP (96 distritos SP)',
    bairro VARCHAR(120) NOT NULL,
    logradouro VARCHAR(200) NULL,
    cep VARCHAR(10) NULL,
    cep_num INT UNSIGNED NULL COMMENT 'CEP numerico 8 digitos para consultas BETWEEN por faixa de CEP',

    -- Valores e especificações (usados nos filtros e no JSON-LD Offer/Apartment)
    preco_min DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    preco_max DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    area_min DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    area_max DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    dormitorios_min TINYINT UNSIGNED NOT NULL DEFAULT 1,
    dormitorios_max TINYINT UNSIGNED NOT NULL DEFAULT 1,
    suites_min TINYINT UNSIGNED NOT NULL DEFAULT 0,
    vagas_min TINYINT UNSIGNED NOT NULL DEFAULT 0,
    condominio_estimado DECIMAL(10,2) NULL,
    iptu_estimado DECIMAL(10,2) NULL,
    entrega_prevista VARCHAR(32) NULL COMMENT 'Ex: 2027-10 ou Pronto para morar',

    -- Coluna espacial obrigatória NOT NULL para SPATIAL INDEX no MariaDB 10.11
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    coordenadas POINT NOT NULL COMMENT 'ST_GeomFromText(POINT(longitude latitude))',

    -- Conteúdo semântico para SEO, LLMs e conversão (CTAs com "porque")
    resumo_llm TEXT NULL,
    blocos_llm_json LONGTEXT NULL COMMENT 'JSON estruturado: diferenciais, contexto urbano, perfil ideal',
    keywords_locais_json LONGTEXT NULL COMMENT 'Array JSON de keywords semânticas do bairro/produto',
    faq_json LONGTEXT NULL COMMENT 'Array JSON [{pergunta, resposta}] para FAQPage Schema',
    cta_porque VARCHAR(360) NOT NULL DEFAULT '' COMMENT 'CTA persuasivo obrigatoriamente fundamentado em "porque"',

    -- Controle incremental do importador (poupa I/O de disco de 5 MB/s)
    orulo_updated_at DATETIME NULL,
    conteudo_hash CHAR(64) NOT NULL COMMENT 'SHA-256 do payload normalizado da Órulo',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    arquivado_em DATETIME NULL COMMENT 'Removido na Órulo: ativo=0 e dados preservados (retenção >= 5 anos)',
    arquivado_motivo VARCHAR(160) NULL,
    arquivado_em DATETIME NULL COMMENT 'Removido na Órulo: ativo=0 e dados preservados (retenção >= 5 anos)',
    arquivado_motivo VARCHAR(160) NULL,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uk_orulo_id (orulo_id),
    UNIQUE KEY uk_slug (slug),
    SPATIAL INDEX sp_idx_coordenadas (coordenadas),
    KEY idx_catalogo_busca (ativo, cidade, bairro, tipologia, preco_min, dormitorios_min),
    KEY idx_territorial_busca (ativo, estado, cidade, zona, distrito, bairro, cep_num),
    KEY idx_orulo_sync (orulo_updated_at, ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hz_fotos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    imovel_id BIGINT UNSIGNED NOT NULL,
    orulo_foto_hash CHAR(40) NOT NULL COMMENT 'SHA-1 da URL/ID da foto na Órulo para impedir duplicatas',
    url_original VARCHAR(512) NOT NULL,
    url_otimizada VARCHAR(512) NULL,
    alt_text VARCHAR(220) NOT NULL,
    tipo ENUM('fachada', 'living', 'suite', 'varanda', 'planta', 'lazer', 'outro') NOT NULL DEFAULT 'outro',
    ordem SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_capa TINYINT(1) NOT NULL DEFAULT 0,
    largura SMALLINT UNSIGNED NULL,
    altura SMALLINT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_imovel_foto (imovel_id, orulo_foto_hash),
    KEY idx_imovel_ordem (imovel_id, is_capa, ordem),
    CONSTRAINT fk_fotos_imovel
        FOREIGN KEY (imovel_id) REFERENCES hz_imoveis (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hz_redirects_301 (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    origem_path VARCHAR(255) NOT NULL COMMENT 'Path normalizado com barra inicial, sem query. Ex: /property/ed-jardins',
    destino_url VARCHAR(255) NOT NULL COMMENT 'Destino na V2. Ex: /imovel/ed-jardins-sao-paulo',
    origem_tipo ENUM('wordpress_imovel', 'wordpress_taxonomia', 'wordpress_post', 'manual') NOT NULL DEFAULT 'wordpress_imovel',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_origem_path (origem_path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
