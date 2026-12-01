# Houzez V2 — Portal Imobiliário (PHP 8.5 + MariaDB + Redis)

Portal de empreendimentos imobiliários com catálogo geoespacial, mapa POS, páginas de
empreendimento otimizadas para SEO (JSON-LD, blocos e FAQ gerados por LLM), atribuição de
corretor por CRECI e importação do catálogo pela API Órulo.

O projeto tem duas partes:

| Pasta | O que é |
| --- | --- |
| `src/`, `public/`, `index.html` | Interface em React + Vite (export do Google AI Studio) usada como referência visual. |
| `deploy/` | Aplicação de produção em PHP puro, pronta para DirectAdmin/LiteSpeed: front controller, painel, importador, fila de fotos, instalador e SQL. |

## Requisitos

- PHP 8.3+ com `pdo_mysql`, `curl`, `mbstring`, `zip`
- MariaDB 10.11+ (usa `SPATIAL INDEX` / `ST_GeomFromText`)
- Redis (opcional; sem ele o cache é desligado e a fila de fotos usa o banco)
- Node.js 20+ apenas para a interface React

## Rodando a interface React

```bash
npm install
cp .env.example .env.local   # preencha GEMINI_API_KEY
npm run dev
```

## Rodando a aplicação PHP

A aplicação lê toda a configuração de `hz_v2_core/.env`. Comece pelo modelo:

```bash
cp deploy/php/public/.env.example deploy/php/public/.env
# edite deploy/php/public/.env com as credenciais do seu ambiente
php -S 127.0.0.1:8080 -t deploy/php/public
```

Variáveis reconhecidas (valores ficam só no `.env`, nunca no repositório):

| Variável | Para que serve |
| --- | --- |
| `APP_ENV`, `APP_URL` | Ambiente (`staging` liga `noindex`) e URL pública. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SOCKET` | Conexão MariaDB. |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_SOCKET` | Cache e travas da fila. |
| `ORULO_CLIENT_ID`, `ORULO_CLIENT_SECRET` | API Órulo (importação do catálogo). |
| `LLM_PROVIDER`, `LLM_API_KEY`, `LLM_MODEL` | Textos gerados por LLM. |
| `MASTER_NOME`, `MASTER_CRECI`, `MASTER_EMAIL`, `MASTER_WHATSAPP` | Corretor padrão das páginas. |
| `HZ_BASIC_USER`, `HZ_BASIC_PASS` | Basic Auth do ambiente restrito (também usado pelo auto-agendamento da fila). |
| `HZ_PAINEL_PASS` | Senha do `hz-painel.php` (sem ela o painel não abre). |
| `COOKIE_HMAC_SECRET` | Assinatura do cookie de atribuição de corretor. |

## Estrutura do deploy

```
deploy/php/public/
  index.php            front controller (rotas /, /empreendimento/{slug}, /mapa, /api/*)
  hz-painel.php        painel de operação (gera .env, .htpasswd, schema)
  hz-diag.php          diagnóstico somente-leitura
  hz-import-orulo.php  importador do catálogo (1 capa por imóvel)
  hz-fotos-sync.php    fila lenta das demais fotos, auto-reagendada
  hz-instalar.php      instalador que sobrescreve o docroot e confere md5
  .htaccess            Basic Auth + noindex + front controller
deploy/php/src/        bibliotecas (views, catálogo, mapa, helpers da Órulo)
deploy/sql/            schema MariaDB
deploy/cron/           importador Python de referência
```

Aplicação em produção: envie o pacote gerado em `deploy/` para o docroot isolado, rode
`hz-instalar.php`, confira `hz-diag.php` e importe o catálogo. O passo a passo está em
`deploy/LEIA-ME-INSTALACAO-v3.txt`.

## Segurança

- Nenhuma credencial é versionada: `.env`, `.htpasswd` e os pacotes `.zip` estão no
  `.gitignore`. O `.htaccess` versionado não carrega senha de banco.
- O ambiente de homologação responde com `X-Robots-Tag: noindex` e Basic Auth.
- O cache e as listas são paginados com limite por rodada para não sobrecarregar a API externa.

## Licença

Sem licença definida — todos os direitos reservados ao autor.
