<?php
declare(strict_types=1);

/**
 * Sub-rotina: View Catálogo Home (/) com Hero Split + Filtros + Grid (12/pág.) + Bloco LLM + Schema completo
 */

function hz_render_catalog_page(PDO $db, ?Redis $redis, array $env, callable $cacheRemember, string $baseUrl, array $brokerCtx, string $waHeaderUrl): void {
    $loc = hz_resolve_territorial_filters($_GET, 'i');
    $q = $loc['filters']['q'];
    $estadoF = $loc['filters']['estado'];
    $cidadeF = $loc['filters']['cidade'];
    $zonaF = $loc['filters']['zona'];
    $distritoF = $loc['filters']['distrito'];
    $bairroF = $loc['filters']['bairro'] !== '' ? $loc['filters']['bairro'] : 'todos';
    $ruaF = $loc['filters']['rua'];
    $cepF = $loc['filters']['cep'];
    $tipologiaF = trim((string) ($_GET['tipologia'] ?? 'todas'));
    $dormsF = (int) ($_GET['dorms'] ?? 0);
    $statusF = trim((string) ($_GET['status'] ?? 'todos'));
    $perPage = 12;
    $page = max(1, (int) ($_GET['pagina'] ?? $_GET['page'] ?? 1));

    $locOpts = hz_get_cascading_location_options($db, $cacheRemember, $loc['filters']);
    $estadosList = array_map(static fn($r) => (string) ($r['estado'] ?? ''), $locOpts['estados'] ?? []);
    if (empty($estadosList)) $estadosList = ['SP'];
    $cidadesList = $locOpts['cidades'] ?? [];
    $bairrosList = $locOpts['bairros'] ?? [];
    $distritosAll = hz_sp_distritos_oficiais();
    $distritosList = $locOpts['distritos'] ?? [];
    $faixasCepAll = hz_sp_faixas_cep();
    $faixasCepList = $locOpts['faixas_cep'] ?? [];
    $isSpContext = (bool) ($locOpts['is_sp_context'] ?? true);

    $where = array_merge(['i.ativo = 1'], $loc['where']);
    $params = $loc['params'];
    if ($tipologiaF !== '' && $tipologiaF !== 'todas') {
        $where[] = 'i.tipologia = ?';
        $params[] = $tipologiaF;
    }
    if ($dormsF > 0) {
        $where[] = 'i.dormitorios_max >= ?';
        $params[] = $dormsF;
    }
    if ($statusF !== '' && $statusF !== 'todos') {
        $where[] = 'i.status_obra = ?';
        $params[] = $statusF;
    }
    $whereSql = implode(' AND ', $where);
    $filterHash = md5(json_encode([$loc['filters'], $tipologiaF, $dormsF, $statusF]));

    $totalImoveis = (int) $cacheRemember('hz:busca:cnt:' . $filterHash, 120, static function () use ($db, $whereSql, $params): int {
        $st = $db->prepare("SELECT COUNT(*) FROM hz_imoveis i WHERE {$whereSql}");
        $st->execute($params);
        return (int) $st->fetchColumn();
    });
    $totalPages = max(1, (int) ceil($totalImoveis / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $searchKey = 'hz:busca:v3:' . $filterHash . ':p' . $page;
    $imoveis = $cacheRemember($searchKey, 120, static function () use ($db, $whereSql, $params, $perPage, $offset): array {
        $sql = 'SELECT i.id, i.slug, i.titulo, i.bairro, i.cidade, i.estado, i.cep, i.logradouro, i.status_obra, i.tipologia, i.preco_min, i.area_min, i.area_max, i.dormitorios_min, i.dormitorios_max, i.suites_min, i.vagas_min, i.resumo_llm, i.blocos_llm_json, '
            . '(SELECT url_original FROM hz_fotos WHERE imovel_id = i.id ORDER BY is_capa DESC, ordem ASC LIMIT 1) AS capa '
            . "FROM hz_imoveis i WHERE {$whereSql} ORDER BY EXISTS (SELECT 1 FROM hz_fotos f WHERE f.imovel_id = i.id AND f.url_original <> '') DESC, i.preco_min DESC, i.id DESC LIMIT {$perPage} OFFSET {$offset}";
        $st = $db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll() ?: [];
        if (!empty($rows)) {
            try {
                $ids = array_values(array_filter(array_map(static fn($r) => (int) ($r['id'] ?? 0), $rows)));
                if (!empty($ids)) {
                    $ph = implode(',', array_fill(0, count($ids), '?'));
                    $ust = $db->prepare("SELECT imovel_id, COUNT(*) AS cnt FROM hz_unidades WHERE ativo = 1 AND imovel_id IN ({$ph}) GROUP BY imovel_id");
                    $ust->execute($ids);
                    $unitCounts = [];
                    foreach ($ust->fetchAll() ?: [] as $ur) {
                        $unitCounts[(int) $ur['imovel_id']] = (int) $ur['cnt'];
                    }
                    foreach ($rows as &$r) {
                        $r['total_unidades'] = $unitCounts[(int) $r['id']] ?? 0;
                    }
                    unset($r);
                }
            } catch (Throwable) {
                foreach ($rows as &$r) {
                    $r['total_unidades'] = 0;
                }
                unset($r);
            }
        }
        return $rows;
    });

    $pageUrl = static function (int $p) use ($q, $estadoF, $cidadeF, $zonaF, $distritoF, $bairroF, $ruaF, $cepF, $tipologiaF, $dormsF, $statusF): string {
        $qp = [];
        if ($q !== '') $qp['q'] = $q;
        if ($estadoF !== '') $qp['estado'] = $estadoF;
        if ($cidadeF !== '') $qp['cidade'] = $cidadeF;
        if ($zonaF !== '') $qp['zona'] = $zonaF;
        if ($distritoF !== '') $qp['distrito'] = $distritoF;
        if ($bairroF !== '' && $bairroF !== 'todos') $qp['bairro'] = $bairroF;
        if ($ruaF !== '') $qp['rua'] = $ruaF;
        if ($cepF !== '') $qp['cep'] = $cepF;
        if ($tipologiaF !== '' && $tipologiaF !== 'todas') $qp['tipologia'] = $tipologiaF;
        if ($dormsF > 0) $qp['dorms'] = $dormsF;
        if ($statusF !== '' && $statusF !== 'todos') $qp['status'] = $statusF;
        if ($p > 1) $qp['pagina'] = $p;
        $qs = http_build_query($qp);
        return '/' . ($qs !== '' ? '?' . $qs : '');
    };

    $heroImovel = $cacheRemember('hz:busca:hero_v2', 180, static function () use ($db): ?array {
        $sql = 'SELECT i.slug, i.titulo, i.bairro, i.cidade, i.estado, i.logradouro, i.area_min, i.area_max, i.dormitorios_min, i.dormitorios_max, i.suites_min, i.tipologia, i.status_obra, '
            . '(SELECT url_original FROM hz_fotos WHERE imovel_id = i.id ORDER BY is_capa DESC, ordem ASC LIMIT 1) AS capa '
            . "FROM hz_imoveis i WHERE i.ativo = 1 AND EXISTS (SELECT 1 FROM hz_fotos f WHERE f.imovel_id = i.id AND f.url_original <> '') ORDER BY i.preco_min DESC, i.id DESC LIMIT 1";
        return $db->query($sql)->fetch() ?: null;
    });
    if (!$heroImovel && !empty($imoveis[0])) {
        $heroImovel = $imoveis[0];
    }

    $hasAnyFilter = $loc['has_active'] || $tipologiaF !== 'todas' || $dormsF > 0 || $statusF !== 'todos';
    $canonicalPage = $hasAnyFilter ? ($baseUrl . '/') : ($baseUrl . $pageUrl($page));
    $catalogLlm = hz_llm_for_page($db, $redis, $env, 'catalog', 'catalog:' . $filterHash, [
        'totalImoveis' => $totalImoveis,
        'bairro' => $bairroF,
    ]);
    $catalogSchema = hz_build_catalog_schema($baseUrl, $canonicalPage, $imoveis, $totalImoveis, $brokerCtx);
    $isProdEnv = (($env['APP_ENV'] ?? 'staging') === 'production');
    $headRobots = !$isProdEnv
        ? 'noindex, nofollow, noarchive'
        : ($hasAnyFilter ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1');
    $prevRelUrl = (!$hasAnyFilter && $page > 1) ? ($baseUrl . $pageUrl($page - 1)) : '';
    $nextRelUrl = (!$hasAnyFilter && $page < $totalPages) ? ($baseUrl . $pageUrl($page + 1)) : '';

    hz_render_head(
        'Houzez V2 — Curadoria Imobiliária & Mapa POS',
        'Catálogo sincronizado com a API Órulo em MariaDB espacial e cache Redis, com atendimento direto por CRECI.',
        $canonicalPage,
        $catalogSchema,
        [
            'app_env' => $env['APP_ENV'] ?? 'staging',
            'robots' => $headRobots,
            'og_image' => (string) ($heroImovel['capa'] ?? ''),
            'prev_url' => $prevRelUrl,
            'next_url' => $nextRelUrl,
        ]
    );
    $headerTab = $statusF === 'pronto' ? 'pronto' : ($statusF === 'lancamento' ? 'lancamento' : 'catalogo');
    hz_render_header($headerTab, $waHeaderUrl, $brokerCtx['headerBrokerLabel'], $brokerCtx);
    $rangeStart = $totalImoveis > 0 ? $offset + 1 : 0;
    $rangeEnd = $offset + count($imoveis);
    ?>
<main>
  <section class="hz-wrap hz-hero">
    <div class="hz-hero-grid">
      <div class="hz-hero-panel">
        <div>
          <p class="hz-eyebrow">Curadoria Imobiliária São Paulo · <?= hz_e(parse_url($baseUrl, PHP_URL_HOST) ?: 'v2.houzez.com.br') ?></p>
          <h1 class="hz-h1">Imóveis selecionados com entrega rápida e atendimento direto por CRECI</h1>
          <p class="hz-lead">Catálogo sincronizado com a API Órulo em MariaDB espacial e servido direto da RAM via Redis, preservando o vínculo com o seu consultor por 15 dias.</p>
        </div>
        <div class="hz-hero-actions">
          <a href="/mapa" class="hz-btn-primary">Explorar Mapa POS</a>
          <?php if (!empty($heroImovel['slug'])): ?>
          <a href="/empreendimento/<?= hz_e($heroImovel['slug']) ?>" class="hz-btn-sec">Ver destaque do catálogo →</a>
          <?php endif; ?>
        </div>
      </div>

      <div class="hz-hero-media">
        <?php $heroTitle = !empty($heroImovel) ? hz_seo_title($heroImovel) : 'Imóvel em destaque'; ?>
        <?php if (!empty($heroImovel['capa'])): ?>
        <img src="<?= hz_e($heroImovel['capa']) ?>" alt="<?= hz_e($heroTitle) ?>" referrerpolicy="no-referrer">
        <?php else: ?>
        <div class="hz-card-placeholder" style="min-height:340px">Houzez V2 · Curadoria Imobiliária</div>
        <?php endif; ?>
        <?php if (!empty($heroImovel['titulo'])): ?>
        <?php $heroStreet = hz_clean_street((string) ($heroImovel['logradouro'] ?? '')); ?>
        <div class="hz-hero-cap">
          <p class="hz-hero-cap-meta"><?= $heroStreet !== '' ? hz_e($heroStreet) . ' · ' : '' ?><?= hz_e($heroImovel['bairro'] ?? '') ?> · <?= (int) round((float) ($heroImovel['area_min'] ?? 0)) ?> m² · <?= hz_e(hz_status_label((string) ($heroImovel['status_obra'] ?? 'lancamento'))) ?></p>
          <p class="hz-hero-cap-title"><?= hz_e($heroTitle) ?></p>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="hz-wrap" id="catalogo-lista" aria-label="Filtros territoriais e de catálogo">
    <form id="hz-catalog-filter-form" method="get" action="/#catalogo-lista" class="hz-filter-box">
      <?php if ($statusF !== '' && $statusF !== 'todos'): ?>
      <input type="hidden" name="status" value="<?= hz_e($statusF) ?>">
      <?php endif; ?>
      <div class="hz-filter-grid">
        <input class="hz-input" type="search" name="q" value="<?= hz_e($q) ?>" placeholder="Buscar UF, cidade, zona, distrito, bairro, rua ou CEP (ex: 04500-000 a 04599-999)...">
        <select id="hz-filter-tipologia" class="hz-select" name="tipologia" aria-label="Tipologia">
          <option value="todas">Todas as tipologias</option>
          <option value="apartamento" <?= $tipologiaF === 'apartamento' ? 'selected' : '' ?>>Apartamento</option>
          <option value="cobertura" <?= $tipologiaF === 'cobertura' ? 'selected' : '' ?>>Cobertura</option>
          <option value="casa" <?= $tipologiaF === 'casa' ? 'selected' : '' ?>>Casa suspensa</option>
          <option value="studio" <?= $tipologiaF === 'studio' ? 'selected' : '' ?>>Studio / Loft</option>
        </select>
        <select id="hz-filter-dorms" class="hz-select" name="dorms" aria-label="Dormitórios mínimos">
          <option value="0">Qualquer dorm.</option>
          <option value="2" <?= $dormsF === 2 ? 'selected' : '' ?>>2+ dormitórios</option>
          <option value="3" <?= $dormsF === 3 ? 'selected' : '' ?>>3+ dormitórios</option>
          <option value="4" <?= $dormsF === 4 ? 'selected' : '' ?>>4+ dormitórios</option>
        </select>
        <input id="hz-loc-cep" class="hz-input" type="text" name="cep" value="<?= hz_e($cepF) ?>" placeholder="CEP ou Faixa (ex: 045 ou 04500-000 a 04599-999)" style="font-family:var(--font-mono);font-size:12px">
        <button type="submit" class="hz-btn-primary" style="border:0;cursor:pointer;justify-content:center">Filtrar</button>
      </div>

      <div class="hz-loc-grid">
        <div>
          <label class="hz-loc-label" for="hz-loc-estado">Estado (UF)</label>
          <select id="hz-loc-estado" class="hz-select" name="estado">
            <option value="">Todos os estados</option>
            <?php foreach ($estadosList as $uf): ?>
            <option value="<?= hz_e($uf) ?>" <?= $estadoF === $uf ? 'selected' : '' ?>><?= hz_e($uf) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="hz-loc-label" for="hz-loc-cidade">Cidade</label>
          <select id="hz-loc-cidade" class="hz-select" name="cidade">
            <option value="">Todas as cidades</option>
            <?php foreach ($cidadesList as $cRow): $cid = (string) ($cRow['cidade'] ?? $cRow); $cCnt = (int) ($cRow['cnt'] ?? 0); ?>
            <option value="<?= hz_e($cid) ?>" <?= $cidadeF === $cid ? 'selected' : '' ?>><?= hz_e($cid) ?><?= $cCnt > 0 ? " ({$cCnt})" : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="hz-loc-label" for="hz-loc-zona">Zona (SP)</label>
          <select id="hz-loc-zona" class="hz-select" name="zona" <?= !$isSpContext ? 'disabled' : '' ?>>
            <option value="">Todas as zonas</option>
            <?php foreach (['Centro', 'Zona Sul', 'Zona Oeste', 'Zona Norte', 'Zona Leste'] as $zn): ?>
            <option value="<?= hz_e($zn) ?>" <?= $zonaF === $zn ? 'selected' : '' ?>><?= hz_e($zn) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="hz-loc-label" for="hz-loc-distrito">Distrito (96 PMSP)</label>
          <select id="hz-loc-distrito" class="hz-select" name="distrito" <?= !$isSpContext ? 'disabled' : '' ?>>
            <option value="">Todos os distritos<?= $zonaF !== '' ? ' (' . hz_e($zonaF) . ')' : '' ?></option>
            <?php foreach ($distritosList as $d): ?>
            <option value="<?= hz_e($d['distrito']) ?>" data-zona="<?= hz_e($d['zona']) ?>" <?= $distritoF === $d['distrito'] ? 'selected' : '' ?>><?= hz_e($d['distrito']) ?> (<?= hz_e($d['zona']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="hz-loc-label" for="hz-loc-bairro">Bairro</label>
          <select id="hz-loc-bairro" class="hz-select" name="bairro">
            <option value="todos">Todos os bairros</option>
            <?php foreach ($bairrosList as $bRow): $b = (string) ($bRow['bairro'] ?? $bRow); $bCnt = (int) ($bRow['cnt'] ?? 0); ?>
            <option value="<?= hz_e($b) ?>" <?= $bairroF === $b ? 'selected' : '' ?>><?= hz_e($b) ?><?= $bCnt > 0 ? " ({$bCnt})" : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="hz-loc-label" for="hz-loc-rua">Rua / Logradouro (sem nº)</label>
          <input id="hz-loc-rua" class="hz-input" type="text" name="rua" value="<?= hz_e($ruaF) ?>" placeholder="Ex.: Alameda Itu, Rua Haddock Lobo">
        </div>
        <div style="grid-column:span 2">
          <label class="hz-loc-label" for="hz-loc-faixa">Faixa de CEP oficial de São Paulo (50 faixas)</label>
          <select id="hz-loc-faixa" class="hz-select" <?= !$isSpContext ? 'disabled' : '' ?>>
            <option value="">Selecionar faixa oficial de CEP (01000-000 a 08499-999)...</option>
            <?php foreach ($faixasCepList as $fc): $rng = $fc['inicio'] . ' a ' . $fc['fim']; ?>
            <option value="<?= hz_e($rng) ?>" <?= $cepF === $rng ? 'selected' : '' ?>><?= hz_e($fc['inicio']) ?>–<?= hz_e($fc['fim']) ?> · <?= hz_e($fc['zona_cep']) ?> · <?= hz_e(implode(', ', array_slice($fc['bairros'], 0, 3))) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="hz-filter-meta">
        <div>
          <strong style="color:var(--ink)"><?= $totalImoveis === 0 ? '0 imóveis encontrados' : "Exibindo {$rangeStart}–{$rangeEnd} de {$totalImoveis} imóveis" ?></strong>
          <?php if (!empty($loc['summary'])): ?>
          · <strong style="color:var(--cypress)"><?= hz_e(implode(' · ', $loc['summary'])) ?></strong>
          <?php endif; ?>
          · Página <?= $page ?> de <?= $totalPages ?> (12/pág.)
          · <?= $redis ? 'Leitura em RAM (Redis hz:busca)' : 'Leitura MariaDB' ?>
          · Consultor ativo (15 dias): <strong style="color:var(--ink)"><?= hz_e($brokerCtx['brokerName']) ?></strong> (<?= hz_e($brokerCtx['brokerCreci']) ?>)
        </div>
        <?php if ($hasAnyFilter): ?>
        <a href="/#catalogo-lista" style="color:var(--cypress);font-weight:600">Limpar filtros</a>
        <?php endif; ?>
      </div>
    </form>
    <script>
    (function(){
      var form = document.getElementById('hz-catalog-filter-form');
      if (!form) return;
      var elEstado = document.getElementById('hz-loc-estado');
      var elCidade = document.getElementById('hz-loc-cidade');
      var elZona = document.getElementById('hz-loc-zona');
      var elDistrito = document.getElementById('hz-loc-distrito');
      var elBairro = document.getElementById('hz-loc-bairro');
      var elCep = document.getElementById('hz-loc-cep');
      var elFaixa = document.getElementById('hz-loc-faixa');
      var elTipologia = document.getElementById('hz-filter-tipologia');
      var elDorms = document.getElementById('hz-filter-dorms');
      var allDistritos = <?= json_encode($distritosAll, JSON_UNESCAPED_UNICODE) ?>;
      var allFaixas = <?= json_encode($faixasCepAll, JSON_UNESCAPED_UNICODE) ?>;
      var distZonaMap = {};
      allDistritos.forEach(function(d){ distZonaMap[d.distrito] = d.zona; });

      function norm(s){
        return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
      }
      function isSp(){
        var est = elEstado ? elEstado.value : '';
        var cid = elCidade ? elCidade.value : '';
        return (!est || est === 'SP') && (!cid || norm(cid) === 'sao paulo');
      }
      function rebuildSpChildren(){
        var sp = isSp();
        var z = sp && elZona ? elZona.value : '';
        if (elZona) elZona.disabled = !sp;
        if (elDistrito) {
          elDistrito.disabled = !sp;
          var curD = elDistrito.value;
          var optsD = '<option value="">Todos os distritos' + (z ? ' (' + z + ')' : '') + '</option>';
          if (sp) {
            allDistritos.filter(function(d){ return !z || d.zona === z; }).forEach(function(d){
              var sel = d.distrito === curD ? ' selected' : '';
              optsD += '<option value="' + d.distrito.replace(/"/g, '&quot;') + '"' + sel + '>' + d.distrito + ' (' + d.zona + ')</option>';
            });
          }
          elDistrito.innerHTML = optsD;
        }
        if (elFaixa) {
          elFaixa.disabled = !sp;
          var curCep = elCep ? elCep.value.trim() : '';
          var curDistNorm = elDistrito && elDistrito.value ? norm(elDistrito.value) : '';
          var optsF = '<option value="">Selecionar faixa oficial de CEP (01000-000 a 08499-999)...</option>';
          if (sp) {
            allFaixas.filter(function(f){
              if (z) {
                var okZ = f.zona_cep === z || (f.distritos || []).some(function(dn){ return distZonaMap[dn] === z; });
                if (!okZ) return false;
              }
              if (curDistNorm) {
                var okD = (f.distritos || []).some(function(dn){ return norm(dn) === curDistNorm; });
                if (!okD) return false;
              }
              return true;
            }).forEach(function(f){
              var rng = f.inicio + ' a ' + f.fim;
              var sel = curCep === rng ? ' selected' : '';
              optsF += '<option value="' + rng + '"' + sel + '>' + f.inicio + '–' + f.fim + ' · ' + f.zona_cep + ' · ' + (f.bairros || []).slice(0, 3).join(', ') + '</option>';
            });
          }
          elFaixa.innerHTML = optsF;
        }
      }
      function submitClean(){
        var params = new URLSearchParams();
        Array.prototype.forEach.call(form.elements, function(field){
          if (!field.name || field.disabled) return;
          var val = String(field.value || '').trim();
          if (!val) return;
          if ((field.name === 'bairro' || field.name === 'status') && val === 'todos') return;
          if (field.name === 'tipologia' && val === 'todas') return;
          if (field.name === 'dorms' && val === '0') return;
          params.set(field.name, val);
        });
        var qs = params.toString();
        window.location.href = (qs ? '/?' + qs : '/') + '#catalogo-lista';
      }

      if (elEstado) elEstado.addEventListener('change', function(){
        if (elCidade) elCidade.value = '';
        if (elZona) elZona.value = '';
        if (elDistrito) elDistrito.value = '';
        if (elBairro) elBairro.value = 'todos';
        if (elCep && elEstado.value && elEstado.value !== 'SP') elCep.value = '';
        rebuildSpChildren();
        submitClean();
      });
      if (elCidade) elCidade.addEventListener('change', function(){
        if (elCidade.value && norm(elCidade.value) === 'sao paulo' && elEstado && !elEstado.value) {
          elEstado.value = 'SP';
        }
        if (elZona) elZona.value = '';
        if (elDistrito) elDistrito.value = '';
        if (elBairro) elBairro.value = 'todos';
        if (elCep && elCidade.value && norm(elCidade.value) !== 'sao paulo') elCep.value = '';
        rebuildSpChildren();
        submitClean();
      });
      if (elZona) elZona.addEventListener('change', function(){
        if (elZona.value) {
          if (elEstado && !elEstado.value) elEstado.value = 'SP';
          if (elCidade && !elCidade.value) elCidade.value = 'São Paulo';
        }
        if (elDistrito) elDistrito.value = '';
        if (elBairro) elBairro.value = 'todos';
        rebuildSpChildren();
        submitClean();
      });
      if (elDistrito) elDistrito.addEventListener('change', function(){
        if (elDistrito.value) {
          if (elEstado && !elEstado.value) elEstado.value = 'SP';
          if (elCidade && !elCidade.value) elCidade.value = 'São Paulo';
          var dz = distZonaMap[elDistrito.value] || '';
          if (dz && elZona) elZona.value = dz;
        }
        if (elBairro) elBairro.value = 'todos';
        rebuildSpChildren();
        submitClean();
      });
      if (elBairro) elBairro.addEventListener('change', submitClean);
      if (elTipologia) elTipologia.addEventListener('change', submitClean);
      if (elDorms) elDorms.addEventListener('change', submitClean);
      if (elFaixa) elFaixa.addEventListener('change', function(){
        if (elCep) elCep.value = elFaixa.value || '';
        if (elFaixa.value) {
          if (elEstado && !elEstado.value) elEstado.value = 'SP';
          if (elCidade && !elCidade.value) elCidade.value = 'São Paulo';
        }
        submitClean();
      });
      form.addEventListener('submit', function(ev){
        ev.preventDefault();
        submitClean();
      });
    })();
    </script>
  </section>

  <section class="hz-wrap">
    <?php if (empty($imoveis)): ?>
    <div class="hz-panel" style="text-align:center;padding:48px">
      <h2 style="font-family:var(--font-serif);margin:0">Nenhum imóvel encontrado com esses filtros</h2>
      <p style="color:var(--subtle);margin:10px 0 18px">Tente limpar a busca ou escolher outro bairro.</p>
      <a href="/" class="hz-btn-primary">Ver todos os imóveis</a>
    </div>
    <?php else: ?>
    <div class="hz-cards">
      <?php foreach ($imoveis as $item):
          $suites = (int) ($item['suites_min'] ?? 0);
          $aMin = (int) round((float) ($item['area_min'] ?? 0));
          $aMax = (int) round((float) ($item['area_max'] ?? 0));
          $cardStreet = hz_clean_street((string) ($item['logradouro'] ?? ''));
          $cardTitle = hz_seo_title($item);
          $cardBlocos = json_decode((string) ($item['blocos_llm_json'] ?? ''), true) ?: [];
          $cardDiffs = hz_normalize_features($cardBlocos['diferenciais'] ?? [], (string) $item['bairro']);
          $cardDesc = hz_full_description($item, $cardDiffs, '', [], true);
          $uCount = (int) ($item['total_unidades'] ?? 0);
      ?>
      <article class="hz-card">
        <a href="/empreendimento/<?= hz_e($item['slug']) ?>" class="hz-card-img">
          <?php if (!empty($item['capa'])): ?>
          <img src="<?= hz_e($item['capa']) ?>" alt="<?= hz_e($cardTitle) ?>" loading="lazy" referrerpolicy="no-referrer">
          <?php else: ?>
          <div class="hz-card-placeholder">Houzez V2 · Curadoria Imobiliária</div>
          <?php endif; ?>
          <div class="hz-card-cap">
            <div class="hz-card-kicker"><?= $cardStreet !== '' ? hz_e($cardStreet) . ' · ' : '' ?><?= hz_e($item['bairro']) ?> · <?= hz_e(hz_tipologia_label((string) $item['tipologia'])) ?> · <?= hz_e(hz_status_label((string) $item['status_obra'])) ?></div>
            <h2 class="hz-card-title"><?= hz_e($cardTitle) ?></h2>
          </div>
        </a>
        <div class="hz-card-body">
          <p class="hz-card-desc"><?= hz_e($cardDesc) ?></p>
          <div class="hz-card-foot">
            <div class="hz-card-metrics">
              <p class="hz-price"><?= hz_e(hz_money((float) $item['preco_min'])) ?></p>
              <p class="hz-area"><?= $aMin ?><?= $aMax > $aMin ? '–' . $aMax : '' ?> m² · <?= $suites ?> <?= $suites === 1 ? 'suíte' : 'suítes' ?><?= $uCount > 0 ? " · {$uCount} unid." : '' ?></p>
            </div>
            <a href="/empreendimento/<?= hz_e($item['slug']) ?>" class="hz-card-btn">Ver empreendimento e unidades →</a>
          </div>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php if ($totalPages > 1):
        $winStart = max(1, $page - 2);
        $winEnd = min($totalPages, $page + 2);
    ?>
    <nav class="hz-pagination" aria-label="Paginação do catálogo">
      <a href="<?= $page > 1 ? hz_e($pageUrl($page - 1)) . '#catalogo-lista' : '#' ?>" class="hz-page-btn <?= $page <= 1 ? 'is-disabled' : '' ?>" <?= $page <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>← Anterior</a>
      <?php if ($winStart > 1): ?>
      <a href="<?= hz_e($pageUrl(1)) ?>#catalogo-lista" class="hz-page-btn">1</a>
      <?php if ($winStart > 2): ?><span class="hz-page-dots">…</span><?php endif; ?>
      <?php endif; ?>
      <?php for ($pn = $winStart; $pn <= $winEnd; $pn++): ?>
      <a href="<?= hz_e($pageUrl($pn)) ?>#catalogo-lista" class="hz-page-btn <?= $pn === $page ? 'is-active' : '' ?>" <?= $pn === $page ? 'aria-current="page"' : '' ?>><?= $pn ?></a>
      <?php endfor; ?>
      <?php if ($winEnd < $totalPages): ?>
      <?php if ($winEnd < $totalPages - 1): ?><span class="hz-page-dots">…</span><?php endif; ?>
      <a href="<?= hz_e($pageUrl($totalPages)) ?>#catalogo-lista" class="hz-page-btn"><?= $totalPages ?></a>
      <?php endif; ?>
      <a href="<?= $page < $totalPages ? hz_e($pageUrl($page + 1)) . '#catalogo-lista' : '#' ?>" class="hz-page-btn <?= $page >= $totalPages ? 'is-disabled' : '' ?>" <?= $page >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>>Próxima →</a>
    </nav>
    <?php endif; ?>
    <?php endif; ?>

    <div class="hz-llm-box">
      <p class="hz-eyebrow"><?= hz_e($catalogLlm['eyebrow'] ?? 'Curadoria LLM da Página') ?></p>
      <h2 style="font-family:var(--font-serif);font-size:22px;font-weight:500;margin:6px 0 8px"><?= hz_e($catalogLlm['headline'] ?? '') ?></h2>
      <p style="margin:0;font-size:14px;color:#4A4742;line-height:1.65"><?= hz_e(($catalogLlm['summary'] ?? '') . ' ' . ($catalogLlm['market_insight'] ?? '')) ?></p>
      <?php if (!empty($catalogLlm['keywords'])): ?>
      <p style="margin:10px 0 0;font-size:12px;color:var(--subtle)"><?= hz_e(implode(' · ', (array) $catalogLlm['keywords'])) ?></p>
      <?php endif; ?>
    </div>
  </section>
</main>
<?php
    hz_render_footer($env, $brokerCtx, $catalogLlm);
}
