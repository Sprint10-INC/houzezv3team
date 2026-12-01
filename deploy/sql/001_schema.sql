-- ============================================================================
-- Houzez V3 (v3.houzez.com.br) — Schema relacional MariaDB 10.11
-- Alinhado ao schema que hz-painel.php (Aba 3 · create_schema) executa:
--   hz_corretores, hz_imoveis (SPATIAL INDEX), hz_fotos, hz_unidades,
--   hz_llm_pages, hz_redirects_301
-- Importar em phpMyAdmin no banco v3houzez_v3team.
-- Idempotente: pode ser reimportado sem apagar dados.
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '-03:00';

CREATE TABLE IF NOT EXISTS hz_corretores (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    creci_normalizado VARCHAR(32) NOT NULL COMMENT 'Ex: 231640F (sem espacos ou pontuacao)',
    creci_exibicao VARCHAR(40) NOT NULL COMMENT 'Ex: CRECI 231640-F',
    nome VARCHAR(120) NOT NULL,
    whatsapp_e164 VARCHAR(20) NOT NULL COMMENT 'Somente digitos DDI+DDD+Numero',
    email VARCHAR(160) NULL,
    foto_url VARCHAR(512) NULL,
    especialidade VARCHAR(160) NULL,
    is_avulso TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = elegivel para fallback sem cookie/CRECI',
    rodizio_peso INT UNSIGNED NOT NULL DEFAULT 10,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_creci (creci_normalizado),
    KEY idx_avulso_ativo (is_avulso, ativo, rodizio_peso)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hz_imoveis (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    orulo_id VARCHAR(64) NOT NULL COMMENT 'ID unico do empreendimento na API Orulo',
    slug VARCHAR(180) NOT NULL,
    titulo VARCHAR(200) NOT NULL,
    subtitulo VARCHAR(260) NULL,
    status_obra ENUM('lancamento', 'em_construcao', 'pronto', 'usado') NOT NULL DEFAULT 'lancamento',
    tipologia ENUM('apartamento', 'cobertura', 'casa', 'studio', 'comercial') NOT NULL DEFAULT 'apartamento',
    cidade VARCHAR(100) NOT NULL,
    estado CHAR(2) NOT NULL DEFAULT 'SP',
    zona VARCHAR(40) NULL COMMENT 'Centro, Zona Norte, Zona Sul, Zona Leste, Zona Oeste',
    distrito VARCHAR(100) NULL COMMENT 'Distrito Municipal oficial PMSP',
    bairro VARCHAR(120) NOT NULL,
    logradouro VARCHAR(200) NULL,
    cep VARCHAR(10) NULL,
    cep_num INT UNSIGNED NULL COMMENT 'CEP numerico 8 digitos para consultas BETWEEN',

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

    -- Coluna espacial NOT NULL: exigencia do SPATIAL INDEX no InnoDB/MariaDB
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    coordenadas POINT NOT NULL COMMENT 'ST_GeomFromText(POINT(longitude latitude))',

    resumo_llm TEXT NULL,
    blocos_llm_json LONGTEXT NULL COMMENT 'JSON: diferenciais, contexto urbano, perfil ideal',
    keywords_locais_json LONGTEXT NULL COMMENT 'Array JSON de keywords semanticas',
    faq_json LONGTEXT NULL COMMENT 'Array JSON [{pergunta, resposta}] para FAQPage',
    cta_porque VARCHAR(360) NOT NULL DEFAULT '' COMMENT 'CTA fundamentado em "porque"',

    orulo_updated_at DATETIME NULL,
    conteudo_hash CHAR(64) NOT NULL COMMENT 'SHA-256 do payload normalizado da Orulo',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    arquivado_em DATETIME NULL COMMENT 'Removido na Orulo: ativo=0 e dados preservados',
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

-- Evolucao retrocompativel em bancos ja existentes. Precisa vir DEPOIS do
-- CREATE TABLE (antes dele o ALTER falhava com "Table doesn't exist").
ALTER TABLE hz_imoveis ADD COLUMN IF NOT EXISTS arquivado_em DATETIME NULL AFTER ativo;
ALTER TABLE hz_imoveis ADD COLUMN IF NOT EXISTS arquivado_motivo VARCHAR(160) NULL AFTER arquivado_em;
ALTER TABLE hz_imoveis ADD COLUMN IF NOT EXISTS zona VARCHAR(40) NULL AFTER estado;
ALTER TABLE hz_imoveis ADD COLUMN IF NOT EXISTS distrito VARCHAR(100) NULL AFTER zona;
ALTER TABLE hz_imoveis ADD COLUMN IF NOT EXISTS cep_num INT UNSIGNED NULL AFTER cep;
ALTER TABLE hz_imoveis ADD INDEX IF NOT EXISTS idx_territorial_busca (ativo, estado, cidade, zona, distrito, bairro, cep_num);

CREATE TABLE IF NOT EXISTS hz_fotos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    imovel_id BIGINT UNSIGNED NOT NULL,
    orulo_foto_hash CHAR(40) NOT NULL COMMENT 'SHA-1 da URL/ID da foto na Orulo',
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

CREATE TABLE IF NOT EXISTS hz_unidades (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    imovel_id BIGINT UNSIGNED NOT NULL,
    orulo_unit_id VARCHAR(64) NOT NULL,
    tipologia_nome VARCHAR(180) NOT NULL,
    codigo_interno VARCHAR(80) NOT NULL DEFAULT '',
    status_unidade ENUM('disponivel', 'reservado', 'vendido') NOT NULL DEFAULT 'disponivel',
    tipologia ENUM('apartamento', 'cobertura', 'casa', 'studio', 'comercial') NOT NULL DEFAULT 'apartamento',
    area_privativa DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    area_total DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    dormitorios TINYINT UNSIGNED NOT NULL DEFAULT 1,
    suites TINYINT UNSIGNED NOT NULL DEFAULT 0,
    vagas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    andar SMALLINT NULL,
    preco DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_imovel_unit (imovel_id, orulo_unit_id),
    KEY idx_unit_imovel_ativo (imovel_id, ativo, preco),
    CONSTRAINT fk_unidades_imovel
        FOREIGN KEY (imovel_id) REFERENCES hz_imoveis (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hz_llm_pages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    page_key VARCHAR(180) NOT NULL,
    route_type VARCHAR(40) NOT NULL,
    referencia_id BIGINT UNSIGNED NULL,
    conteudo_json LONGTEXT NOT NULL,
    provider VARCHAR(40) NOT NULL DEFAULT 'deterministic',
    model VARCHAR(80) NOT NULL DEFAULT 'hz-v2-editorial',
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_page_key (page_key),
    KEY idx_llm_route (route_type, referencia_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hz_redirects_301 (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    origem_path VARCHAR(255) NOT NULL COMMENT 'Ex: /property/ed-jardins',
    destino_url VARCHAR(255) NOT NULL COMMENT 'Ex: /imovel/ed-jardins-sao-paulo',
    origem_tipo ENUM('wordpress_imovel', 'wordpress_taxonomia', 'wordpress_post', 'manual') NOT NULL DEFAULT 'wordpress_imovel',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_origem_path (origem_path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Corretor Master (fallback quando nao ha cookie nem CRECI na URL)
INSERT INTO hz_corretores
    (creci_normalizado, creci_exibicao, nome, whatsapp_e164, email, especialidade, is_avulso, rodizio_peso, ativo)
VALUES
    ('231640F', 'CRECI 231640-F', 'Ricardo Jose Berardinelli', '5511965765090',
     'berardinelli@creci.org.br', 'Corretor Master · Curadoria Houzez V3', 1, 100, 1)
ON DUPLICATE KEY UPDATE
    creci_exibicao = VALUES(creci_exibicao),
    nome = VALUES(nome),
    whatsapp_e164 = VALUES(whatsapp_e164),
    email = VALUES(email),
    especialidade = VALUES(especialidade),
    is_avulso = 1,
    rodizio_peso = 100,
    ativo = 1;

-- Conferencia: rode manualmente na aba SQL depois da importacao (nao deixar
-- SELECT aqui, porque o usuario do banco nao tem privilegio em information_schema
-- e o phpMyAdmin mostra "#1044 Access denied" no fim de uma importacao que deu certo):
--   SHOW TABLES LIKE 'hz\_%';
--   SELECT COUNT(*) FROM hz_imoveis;
