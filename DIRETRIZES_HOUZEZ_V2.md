# Diretrizes Técnicas — Projeto Portal Houzez V2 (`v2.houzez.com.br`)

> **Isolamento de Escopo:** Este repositório corresponde exclusivamente ao **Portal Imobiliário Houzez V2 (`v2.houzez.com.br`)**.
> Ele **NÃO** é uma landing page estática de subpasta (`/inc/[incorporadora]/[empreendimento]/`). Regras específicas do projeto de landing pages `/inc/` (ex.: 300 itens editoriais fixos em `index.html`, GA4 `G-WCGGHDYVGR` segmentado por subpasta, `public/downloads/*.zip` de landing page) **não se aplicam a este projeto**, salvo solicitação explícita.

---

## 1. Identidade Comercial e Corretor Master

- **Subdomínio / Portal:** `https://v2.houzez.com.br`
- **Servidor:** DirectAdmin (Apache + `.htaccess`) · `/home/houzez/domains/v2.houzez.com.br/public_html`
- **Stack de Produção:** PHP 8.5 (SSR modular) + MariaDB 10.11 (`houzez_v2`) + Redis (RAM Shield / cache de consultas) + Importador Python Cron (API Órulo)
- **Corretor Master (fallback para visitas avulsas):**
  - **Nome:** Ricardo José Berardinelli
  - **Registro:** `CRECI 231640-F`
  - **WhatsApp:** `(11) 96576-5090` (`https://wa.me/5511965765090`)
  - **E-mail:** `berardinelli@creci.org.br`
- **Regra de Contato (Obrigatória):**
  - Atendimento **exclusivamente via WhatsApp e e-mail**.
  - **NUNCA** incluir botão `Ligar Agora`, links `tel:` ou propriedade `telephone` em `RealEstateAgent` (React, PHP SSR ou JSON-LD).

---

## 2. Regras de Privacidade Comercial e Endereço

- **Na interface pública visível (HTML, títulos, H1, breadcrumbs, cards, slugs, descrições, FAQs e pins de mapa):**
  - **NUNCA** exibir o número exato da via (`streetNumber`) nem a numeração interna do apartamento/unidade (`codigoInterno`).
  - Exibir apenas cidade, zona, distrito, bairro, nome da rua sem número e distâncias/proximidades.
- **Nos metadados estruturados (Schema.org JSON-LD `PostalAddress`):**
  - Manter o endereço estruturado completo (`streetAddress`, `postalCode`, `GeoCoordinates`) exclusivamente no JSON-LD para indexação semântica.

---

## 3. Arquitetura do Repositório (Preview React + Gerador DirectAdmin PHP 8.5)

O projeto mantém paridade rigorosa entre o **Preview Interativo em React/TypeScript** e o **Portal SSR PHP 8.5** empacotado para DirectAdmin:

### 3.1. Camada de Domínio (TypeScript — Fonte Única de Verdade)
- `src/domain/types.ts` — Contratos de imóveis, unidades, corretores, localidades e blocos LLM.
- `src/domain/brokerCookie.ts` — Resolução de corretor indicado via URL/cookie (`hz_corretor`) com fallback para o Corretor Master.
- `src/domain/redirect301.ts` — Regras de redirecionamento 301 legado para URLs canônicas.
- `src/domain/geoSpatial.ts` — Busca espacial, distâncias e POIs de São Paulo.
- `src/domain/locationSearch.ts` — Busca territorial hierárquica em 7 níveis: **Estado → Cidade → Zona → Distrito (96 distritos PMSP) → Bairro → Rua → CEP / 50 Faixas de CEP SP**.
- `src/domain/propertyContent.ts` — Geração de slugs determinísticos, títulos SEO, descrições enriquecidas, FAQs (6+ perguntas) e blocos LLM para **Empreendimento** e **Unidade/Imóvel individual**.
- `src/domain/schemaBuilder.ts` — Geração e validação de Schema.org JSON-LD `@graph` para catálogo, empreendimento (`containsPlace`) e imóvel/unidade individual (`containedInPlace`, `BreadcrumbList` em 4 níveis, `Offer` individual).
- `src/domain/painelSubroutines.ts` — Fonte das **11 sub-rotinas modulares PHP 8.5** + roteador principal `index.php`:
  1. `bootstrap.php`
  2. `broker_resolver.php`
  3. `content_helpers.php`
  4. `location_search.php`
  5. `llm_engine.php`
  6. `schema_builder.php`
  7. `routes_api.php`
  8. `view_layout.php`
  9. `view_catalog.php`
  10. `view_detail.php`
  11. `view_map.php`
- `src/domain/painelGenerator.ts` — Gerador do instalador web `hz-painel.php`.
- `src/domain/deployZipBuilder.ts` — Construtor binário PKZIP 2.0 (`buildDirectAdminInstallZip`) que empacota todos os 20 arquivos prontos para extração no DirectAdmin.

### 3.2. Artefatos Sincronizados de Deploy (`/deploy/`)
- `deploy/php/public/index.php` e `deploy/php/public/hz-painel.php`
- `deploy/php/public/.htaccess`
- `deploy/php/src/*.php` (as 11 sub-rotinas)
- `deploy/sql/001_schema.sql`
- `deploy/cron/orulo_importer.py`, `requirements.txt`, `crontab.example`
- `deploy/houzez-v2-instalador-v2-houzez-com-br.zip` (pacote único pronto para upload/extração no DirectAdmin)

---

## 4. Arquitetura de URLs e SEO (Hub de Empreendimento + Páginas Individuais de Imóvel)

- **Catálogo & Busca Territorial:** `/` e `/api/localidades`
- **Mapa Interativo (POS / Raio / Bairro / CEP):** `/mapa` e `/api/mapa`
- **Hub do Empreendimento:** `/empreendimento/{slug}` (com retrocompatibilidade em `/imovel/{slug}`)
  - Lista todas as tipologias/unidades disponíveis com `R$/m²`, link direto `Ver página do imóvel →` e CTA de WhatsApp por unidade.
  - Schema.org com `containsPlace` e `Offer.url` apontando para cada página individual de imóvel.
- **Página Individual do Imóvel / Unidade:** `/imovel/{slug}/{unitSlug}` (alias `/empreendimento/{slug}/unidade/{unitSlug}`)
  - `unitSlug` determinístico: `{tipologia}-{area}m2-{dorms}-dorm-u{id}` (único mesmo com tipologias de mesmo nome, sem expor `codigoInterno`).
  - Conteúdo próprio: métricas exatas (`m²`, dormitórios, suítes, vagas, preço, `R$/m²`), descrição dedicada, bloco LLM próprio (`unit:{slug}:{unitSlug}`), FAQ exclusivo (6+ perguntas), JSON-LD com `containedInPlace` + `BreadcrumbList` em 4 níveis + `Offer` único e links cruzados para unidades irmãs do mesmo empreendimento.
- **Indexação:** `/sitemap.xml` lista catálogo, mapa, empreendimentos ativos e todas as páginas individuais de unidades ativas (`hz_unidades` + `hz_imoveis`).

---

## 5. Checklist Obrigatório em Toda Alteração

1. **Paridade React ↔ PHP 8.5:** Qualquer alteração funcional, visual ou de SEO no preview React deve ser espelhada em `src/domain/painelSubroutines.ts`.
2. **Sincronização do Deploy e ZIP:** Após alterar `painelSubroutines.ts` ou `painelGenerator.ts`, ressincronizar `deploy/php/*` e regerar `deploy/houzez-v2-instalador-v2-houzez-com-br.zip` (validando integridade ZIP).
3. **Testes Automatizados:** Executar `npx --yes tsx --test src/domain/*.test.ts` (todos os testes devem passar sem falhas).
4. **Build e Tipagem:** Executar verificação de build de produção e `tsc --noEmit` (zero erros).
5. **Qualidade Visual e Mobile:** Verificar desktop (`1440×900`) e mobile (`390×844`) garantindo zero overflow horizontal (`scrollWidth <= innerWidth`), zero sobreposição de botões/setas e tipografia numérica tabular (`tabular-nums`).
