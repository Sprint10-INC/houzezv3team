# Sub-rotina de Busca Territorial & Faixas de CEP (Houzez V2)

Entrega uma sub-rotina completa de busca territorial hierárquica (**Estado → Cidade → Zona → Distrito → Bairro → Rua → CEP / Faixa de CEP**) unificando a tabela oficial dos 96 distritos e 31 subprefeituras da Prefeitura de São Paulo com as 50 faixas de CEP dos Correios, integrada tanto no Portal React quanto na arquitetura modular PHP 8.5 + MariaDB + Redis + instalador `hz-painel.php`.

## User Review & Critical Decisions

> [!IMPORTANT]
> Todas as decisões-chave foram confirmadas na etapa de alinhamento. Revise o desenho abaixo e clique em **Proceed** para iniciar a implementação completa com testes unitários e verificação visual no navegador.

- **Escopo de Integração (Confirmado)**: Implementação completa no Portal React (Catálogo e Mapa POS), nova sub-rotina PHP 8.5 no core modular, novo endpoint JSON de resolução territorial, atualização do schema MariaDB e geração automática no instalador `hz-painel.php`.
- **Experiência de Filtros (Confirmado)**: Barra de busca inteligente unificada (capaz de detectar automaticamente UF, cidade, zona, distrito, bairro, logradouro, CEP exato, prefixo e intervalo `início–fim`) combinada com selects em cascata (`Estado → Cidade → Zona → Distrito → Bairro`) e campo dedicado de CEP/Faixa de CEP.
- **Cruzamento Taxonômico (Confirmado)**: Unificação inteligente das duas bases oficiais anexadas — os 96 Distritos e 31 Subprefeituras da Prefeitura de São Paulo (Lei nº 11.220/1992) atuam como referência primária de Zona e Distrito, cruzados com as 50 Faixas de CEP de São Paulo (`01000-000` a `08499-999`), preservando compatibilidade nos casos limítrofes (ex.: Jardim Paulista, Itaim Bibi, Barra Funda, Campo Limpo) sem perder resultados.
- **Resolução de CEP e Faixa de CEP (Confirmado)**: Suporte simultâneo a CEP exato (`04510-040`), prefixo numérico (`045`, `0142`), faixa explícita (`04500-000 a 04599-999` ou `04500000-04599999`), seleção rápida de faixas oficiais da zona e inferência automática de Zona, Distrito, Subprefeitura e bairros abrangidos.

---

## 1. Overview & Core Concept

- **What It Does**: Introduz um motor territorial determinístico compartilhado entre o frontend React e o backend PHP 8.5 que interpreta qualquer combinação de filtros geográficos — desde buscas amplas por **Estado** ou **Zona** até buscas cirúrgicas por **Distrito Municipal**, **Subprefeitura**, **Bairro**, **Rua** (sempre preservando o mascaramento público do número predial) ou **CEP / Faixa de CEP**.
- **Target Audience / Persona**: Compradores de imóveis, investidores e corretores credenciados CRECI navegando pelo catálogo ou pelo Mapa POS em busca de empreendimentos em micro-regiões específicas de São Paulo ou de outras cidades do Brasil.
- **Key Value**: Elimina buscas vazias causadas por diferenças entre nomes de distritos oficiais, bairros populares e faixas postais (como buscar por "Jardins" vs. distrito "Jardim Paulista" vs. faixa `01400-000 a 01499-999`), entregando filtragem instantânea em memória no navegador e consultas indexadas + cache Redis no servidor DirectAdmin.

---

## 2. User Experience & Visual Design

### Key User Flows

1. **Busca Inteligente Unificada (Catálogo & Mapa POS)**:
   - O usuário digita um termo livre na barra principal — por exemplo `04510-040`, `04500-000 a 04599-999`, `014`, `Zona Oeste`, `Distrito Pinheiros`, `Alameda Itu` ou `Vila Nova Conceição`.
   - O motor classifica instantaneamente a intenção territorial e exibe uma linha discreta de interpretação tipográfica (sem pílulas coloridas) mostrando o recorte resolvido: ex. `Faixa 04500-000 a 04599-999 · Zona Sul (CEP) / Subprefeitura Pinheiros · Distritos: Itaim Bibi, Moema`.
   - O grid de imóveis (12 por página no Catálogo) ou os pinos e o enquadramento do Mapa POS atualizam imediatamente, mantendo os demais filtros (Tipologia, Status da Obra, Dormitórios).

2. **Navegação Hierárquica em Cascata (`Estado → Cidade → Zona → Distrito → Bairro → Rua / CEP`)**:
   - Logo abaixo da barra inteligente, o painel de filtros oferece selects encadeados em uma linha limpa e responsiva:
     - **Estado (UF)** → filtra automaticamente as **Cidades** disponíveis.
     - **Cidade** → habilita as **Zonas** (Centro, Zona Norte, Zona Sul, Zona Leste, Zona Oeste) e carrega os **Distritos Municipais** correspondentes.
     - **Zona** → restringe a lista de **Distritos** (entre os 96 oficiais) e **Faixas de CEP** daquela zona.
     - **Distrito** → restringe os **Bairros** pertencentes ao distrito e destaca sua Subprefeitura.
     - **Bairro** e **Rua / Logradouro** → refinam até a via específica (ex.: `Alameda Itu`, `Rua Domingos Leme`), mantendo a privacidade do número do prédio.
     - **CEP ou Faixa de CEP** → aceita digitação direta (`04510-040`, `045`, `04500-000 a 04599-999`) ou escolha de uma faixa pré-mapeada da tabela oficial de São Paulo.
   - Um botão único **Limpar filtros** restaura o estado inicial em um clique.

3. **Integração no Mapa POS & Painel de Deploy**:
   - No **Mapa POS**, o filtro territorial filtra os imóveis elegíveis e reenquadra automaticamente o viewport geográfico (`fitGeoBoundsToPoints`) nos resultados encontrados, atualizando também a prévia da consulta SQL MariaDB (`MBRContains` + filtros de `estado`, `cidade`, `zona`, `distrito`, `bairro`, `logradouro` e faixa numérica de `cep`).
   - Na aba **Deploy & hz-painel.php**, a nova sub-rotina PHP 8.5 aparece automaticamente no seletor de inspeção de código modular, no instalador gráfico (`Aba 3 — Portal Modular`) e no download/comando SSH.

### Visual Identity & Theme

- **Aesthetic Direction**: Editorial imobiliário de alto padrão (continuidade fiel à identidade atual do Houzez V2, inspirada em catálogos arquitetônicos e boutiques de curadoria).
- **Color Palette & Mood (60-30-10)**:
  - **60% Canvas Neutro**: Papel quente (`#FAF9F6`) e superfícies estruturais sutis (`#F2EFE9`) com cartões brancos (`#FFFFFF`) de elevação única e borda fina (`#E5E0D8`).
  - **30% Superfícies & Tipografia**: Tinta carvão profunda (`#161614`), texto secundário (`#4A4742`) e metadados silenciosos (`#6B6760`).
  - **10% Acentos de Intenção**: Verde cipreste profundo (`#183B2E`) estritamente para ações primárias, estados ativos e anéis de foco; bronze editorial (`#8F6B3E`) apenas para marcadores de seção e destaques discretos.
- **Typography & Hierarchy**:
  - **Display / Títulos**: `Fraunces` (peso médio/semibold, `text-wrap: balance`).
  - **Corpo / Controles**: `Plus Jakarta Sans` (14px–16px, controles de linha única `whitespace-nowrap`).
  - **CEPs, Faixas, Contadores & SQL**: `JetBrains Mono` com `tabular-nums` para alinhamento perfeito de intervalos numéricos (`04500-000 – 04599-999`).
- **Component Styling & Restraint**:
  - **Zero-Pill Metadata**: Nenhum rótulo estático de zona, distrito ou faixa de CEP será embalado em pílulas coloridas; toda leitura territorial ativa será exibida como texto tipográfico limpo separado por `·` ou `/` dentro do rodapé de metadados do formulário.
  - **Sem Cards Dentro de Cards**: O painel de busca territorial usa um único contêiner branco com divisores hairline (`border-[#EFECE6]`) separando a busca principal, a cascata hierárquica e a barra de resumo/limpeza.
  - **Responsividade & Alvos de Toque**: Grid adaptativo 12 colunas no desktop (1440px) que empilha em 1–2 colunas confortáveis no mobile (390px), sem overflow horizontal e com altura mínima de 40–44px nos campos.

### Interactive Feedback & Motion

- Transições suaves de foco e hover (`≤ 150ms`), feedback imediato da contagem de imóveis e da interpretação de CEP/Faixa de CEP conforme o usuário digita ou altera qualquer nível da cascata.
- **Estado Vazio Orientado à Ação**: Quando a combinação de filtros (ou uma faixa de CEP sem imóveis no catálogo atual) retorna zero resultados, exibe mensagem contextual indicando a Zona/Distrito/Faixa consultada e botão direto para ampliar para a Zona inteira ou limpar os filtros.

---

## 3. Key Product Decisions & Trade-Offs

- **Decision 1 — Taxonomia Territorial Híbrida (Prefeitura + Correios)**
  - *Chosen Approach*: Embutir na sub-rotina o catálogo completo e verificado dos **96 Distritos / 31 Subprefeituras / 5 Zonas da Prefeitura de SP** cruzado com as **50 Faixas de CEP oficiais (`01000-000` a `08499-999`)**, mapeando aliases de bairros populares (ex.: `Jardins` → Distrito `Jardim Paulista`, `Vila Nova Conceição` → Distrito `Moema`, `Brooklin` → Distrito `Itaim Bibi` / `Campo Belo`, `Higienópolis` → Distrito `Consolação`, `Paraíso` → Distrito `Vila Mariana`, `Vila Madalena` → Distrito `Pinheiros`).
  - *Why*: Os dois PDFs divergem em bairros limítrofes (ex.: Jardim Paulista é `Centro` na faixa 014xx dos Correios e `Zona Oeste` na Subprefeitura Pinheiros; Itaim Bibi é `Zona Sul` na faixa 045xx e `Zona Oeste` na Prefeitura). O cruzamento inteligente garante que o usuário encontre o imóvel independente de buscar pela zona postal ou pela divisão municipal oficial, exibindo sempre o enquadramento claro.
  - *Alternatives Considered*: Usar apenas um dos dois PDFs causaria falsos negativos quando o cliente filtra pela convenção oposta (ex.: buscar "Zona Sul" esperando encontrar Brooklin/Itaim ou buscar "Zona Oeste" esperando encontrar Jardins).

- **Decision 2 — Parsing Determinístico de CEP e Faixas Sem Dependência Externa**
  - *Chosen Approach*: Criar parser puro que aceita 4 formatos: CEP completo (`04510-040` ou `04510040`), prefixo (`045` → expandido automaticamente para `04500000..04599999`), faixa explícita (`04500-000 a 04599-999`, `04500-000..04599-999`, `04500000-04599999`) e seleção de faixa nominal da tabela. A correspondência usa comparação inteira (`cepInt >= min && cepInt <= max`) e, para CEP único sem correspondência exata na rua, opcionalmente destaca imóveis na mesma faixa oficial de CEP com indicação explícita.
  - *Why*: Zero latência, funcionamento offline/hermético sem depender de APIs externas (ViaCEP/Correios) e consistência 100% idêntica entre TypeScript (React) e PHP 8.5 (MariaDB + Redis).
  - *Alternatives Considered*: Consultar API externa de CEP em tempo real introduziria latência, falhas de rede em ambiente sandbox e não resolveria buscas por faixas (`inicio–fim`) nem por distritos municipais.

- **Decision 3 — Paridade Total Entre React, Sub-rotina PHP 8.5 e MariaDB**
  - *Chosen Approach*: Adicionar a 11ª sub-rotina modular (`location_search.php`) no gerador de deploy PHP e nos arquivos de deploy, com funções dedicadas para catálogo SSR (`/`), Mapa POS (`/mapa`), API JSON (`/api/localidades` e `/api/mapa`), e colunas/índices opcionais compatíveis com retrocompatibilidade (`zona`, `distrito`, `cep_num`) no MariaDB (usando fallback dinâmico quando o banco existente ainda não tiver populado `zona`/`distrito`).
  - *Why*: Garante que o servidor DirectAdmin existente não quebre durante uma atualização incremental (zero downtime), enquanto aproveita índices rápidos e cache Redis (`hz:busca:*`) assim que o schema for atualizado via `hz-painel.php`.

---

## 4. Technical Architecture & Data Strategy *(Technical Reference)*

### Architecture & Component Diagram

```text
┌───────────────────────────────────────────────────────────────────────────┐
│              Base Territorial Canônica (Prefeitura SP + CEP)              │
│  • 5 Zonas · 31 Subprefeituras · 96 Distritos (Lei 11.220/1992)           │
│  • 50 Faixas de CEP de São Paulo (01000-000 a 08499-999)                  │
│  • Normalizador PT-BR (acentos, aliases de bairros, parser CEP/Faixa)     │
└──────────────────┬───────────────────────────────────────┬────────────────┘
                   │                                       │
                   ▼                                       ▼
┌─────────────────────────────────────────┐ ┌─────────────────────────────────────────┐
│    Sub-rotina Domain TypeScript (SPA)   │ │  Sub-rotina Modular PHP 8.5 (DirectAdmin)│
│  • Resolução de imóvel -> Zona/Distrito │ │  • Carregada pelo Front Controller      │
│  • Opções em cascata (UF→Cidade→Zona→   │ │  • Constrói WHERE parametrizado MariaDB │
│    Distrito→Bairro→Faixa CEP)           │ │  • Cache Redis (hz:busca / hz:loc)      │
│  • Parser inteligente de consulta livre │ │  • Endpoint JSON /api/localidades       │
│  • Suite de testes unitários (node:test)│ │  • Empacotada no hz-painel.php          │
└──────────┬──────────────────┬───────────┘ └──────────┬──────────────────┬───────────┘
           │                  │                        │                  │
           ▼                  ▼                        ▼                  ▼
┌───────────────────┐ ┌──────────────────┐  ┌──────────────────┐ ┌──────────────────┐
│  Catálogo React   │ │  Mapa POS React  │  │ Catálogo SSR PHP │ │  Mapa POS & API  │
│  • Busca livre    │ │  • Cascata + CEP │  │  • Query params  │ │  • MBRContains + │
│  • Cascata UF→CEP │ │  • Auto-enquadr. │  │    uf/cidade/zona│ │    filtros terr. │
│  • Grid 12/pág.   │ │  • SQL preview   │  │    distrito/rua/ │ │  • JSON filtrado │
│  • Metadados 0-pil│ │  • Pinos ativos  │  │    cep/cep_ini/f │ │    por CEP/Zona  │
└───────────────────┘ └──────────────────┘  └──────────────────┘ └──────────────────┘
```

### Data Model & State

- **Entidade `TerritorialLocationMeta` (enriquecimento derivado por imóvel)**:
  - `estado` (UF de 2 letras), `cidade`, `zonaOficial` (Prefeitura), `zonaCep` (Correios), `zonasRelacionadas` (união de ambas para busca sem perda), `subprefeitura`, `distrito`, `bairro`, `ruaPublica` (logradouro mascarado sem número), `cepFormatado`, `cepNumerico` (inteiro 8 dígitos), `faixaCepInicio`, `faixaCepFim`.
- **Estado de Filtro `TerritorialSearchFilter`**:
  - `query`: texto livre inteligente (detecta CEP, faixa de CEP, zona, distrito, bairro, rua, título).
  - `estado`: UF selecionada (`'todos'` ou `'SP'`, etc.).
  - `cidade`: cidade selecionada (`'todas'` ou `'São Paulo'`, etc.).
  - `zona`: zona selecionada (`'todas'`, `'Centro'`, `'Zona Norte'`, `'Zona Sul'`, `'Zona Leste'`, `'Zona Oeste'`).
  - `distrito`: distrito municipal selecionado (`'todos'` ou qualquer um dos 96 distritos / distritos ativos).
  - `bairro`: bairro selecionado (`'todos'` ou nome do bairro).
  - `rua`: texto livre de logradouro/via (busca parcial insensível a acentos sobre a via pública mascarada).
  - `cepInput`: entrada de CEP exato, prefixo (`045`), faixa explícita (`04500-000 a 04599-999`) ou chave de faixa selecionada.
- **Schema MariaDB (evolução retrocompatível)**:
  - Adição das colunas `zona VARCHAR(40) NULL`, `distrito VARCHAR(100) NULL` e `cep_num INT UNSIGNED NULL` (com índice `idx_territorial_busca (ativo, estado, cidade, zona, distrito, bairro, cep_num)`) e preenchimento/fallback dinâmico via `REPLACE(i.cep, '-', '')` na sub-rotina PHP para funcionar imediatamente mesmo em bancos já populados.

### Interactive Component & State Mapping

- **Barra de Busca Territorial Reutilizável (usada no Catálogo e em modo compacto no Mapa POS)**:
  - Alterar **Estado** → limpa `cidade`, `zona`, `distrito`, `bairro` se incompatíveis e recalcula opções.
  - Alterar **Cidade** → limpa `zona`, `distrito`, `bairro` incompatíveis; quando `São Paulo`, expõe as 5 Zonas, os 96 Distritos e as 50 Faixas de CEP.
  - Alterar **Zona** → filtra os selects de `Distrito`, `Bairro` e sugestões de `Faixa de CEP` pertencentes àquela zona.
  - Alterar **Distrito** → sincroniza `Zona` (se vazia) e filtra os `Bairros` vinculados.
  - Digitar no campo **CEP / Faixa de CEP** ou escolher uma **Faixa Oficial** → dispara parser de CEP/faixa, valida dígitos/intervalo, exibe o resumo territorial resolvido (faixa, zona, subprefeitura/distritos) e filtra a listagem + redefine paginação para página 1.
  - Digitar na **Busca Unificada** → combina detecção automática de CEP/faixa/zona/distrito com busca textual em título, bairro, rua, cidade e resumo editorial.
  - Clicar em **Limpar filtros** → reseta todos os níveis territoriais e filtros de produto (`tipologia`, `status`, `dormitórios`) de forma atômica.
  - **Presets do Rodapé & Sincronização do Mapa**: Presets de bairro do rodapé continuam pré-selecionando o bairro no catálogo; no Mapa POS, qualquer mudança territorial recalcula o bounding box dos imóveis filtrados para mantê-los enquadrados no canvas.

### Verification & Quality Strategy

- **Testes Unitários (`node:test` via `tsx`)**:
  - Validar contagem integral da base: 96 distritos municipais de SP, 31 subprefeituras, 5 zonas e 50 faixas de CEP sem lacunas de parsing.
  - Testar parsing de CEP exato (`04510-040`), sem hífen (`04510040`), prefixo (`045`, `014`), faixa com separadores variados (`04500-000 a 04599-999`, `04500000-04599999`, faixa invertida normalizada).
  - Testar cruzamento híbrido Prefeitura × Correios (ex.: Jardim Paulista/Jardins em `01421-004`, Itaim Bibi em `04534-003`, Perdizes em `05013-001`, Santana em `02402-200`, Mooca em `03165-000`, Ipiranga em `04203-051`).
  - Testar busca por Rua preservando sigilo do número predial e filtragem em cascata completa.
  - Atualizar os testes do gerador PHP (`painelGenerator.test.ts`) para garantir que a nova sub-rotina esteja registrada, empacotada no `hz-painel.php` e referenciada no `index.php`.
- **Verificação em Navegador Real**:
  - Testar jornadas ponta a ponta no Catálogo (cascata Estado → Cidade → Zona → Distrito → Bairro, busca por Rua, busca por CEP e Faixa de CEP, estado vazio e limpeza), no Mapa POS (filtragem territorial + enquadramento) e na aba Deploy (inspeção da nova sub-rotina PHP), em desktop (1440×900) e mobile (390×844).
