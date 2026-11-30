<?php
declare(strict_types=1);

/**
 * Sub-rotina: View Empreendimento & Imóvel (/imovel/{slug} e /empreendimento/{slug})
 * - Lista todas as unidades/tipologias do empreendimento (hz_unidades) com filtro de dormitórios
 *   e sem nunca expor número da rua ou número de apartamento/codigo_interno ao cliente.
 * - FAQ completo (>= 6 perguntas), bloco LLM dedicado por página e Schema JSON-LD completo (@graph).
 */

function hz_render_detail_page(
    PDO $db,
    ?Redis $redis,
    array $env,
    callable $cacheRemember,
    string $baseUrl,
    array $pois,
    array $brokerCtx,
    string $waHeaderUrl,
    string $routeType,
    string $slug
): void {
    $payload = $cacheRemember("hz:imovel:{$slug}", 300, static function () use ($db, $slug): ?array {
        $st = $db->prepare('SELECT * FROM hz_imoveis WHERE slug = ? AND ativo = 1 LIMIT 1');
        $st->execute([$slug]);
        $im = $st->fetch();
        if (!$im) return null;
        $fst = $db->prepare('SELECT * FROM hz_fotos WHERE imovel_id = ? ORDER BY is_capa DESC, ordem ASC');
        $fst->execute([$im['id']]);
        $unidades = [];
        try {
            $ust = $db->prepare('SELECT * FROM hz_unidades WHERE imovel_id = ? AND ativo = 1 ORDER BY preco ASC, area_privativa ASC');
            $ust->execute([$im['id']]);
            $unidades = $ust->fetchAll() ?: [];
        } catch (Throwable) {}
        return ['imovel' => $im, 'fotos' => $fst->fetchAll() ?: [], 'unidades' => $unidades];
    });

    if (!$payload) {
        http_response_code(404);
        hz_render_head('Empreendimento não encontrado · Houzez V2', 'Empreendimento não encontrado.', $baseUrl . '/empreendimento/' . $slug, '', ['app_env' => $env['APP_ENV'] ?? 'staging', 'robots' => 'noindex, nofollow']);
        hz_render_header('catalogo', $waHeaderUrl, $brokerCtx['headerBrokerLabel'], $brokerCtx);
        echo '<main class="hz-wrap" style="padding:64px 24px"><div class="hz-panel"><h1>Imóvel ou empreendimento não encontrado</h1><p><a href="/" class="hz-btn-primary">Voltar ao catálogo</a></p></div></main>';
        hz_render_footer($env, $brokerCtx);
        exit;
    }

    $im = $payload['imovel'];
    $fotosRows = $payload['fotos'];
    $unidadesRows = $payload['unidades'] ?? [];
    $needsCacheUpdate = false;

    if (count($fotosRows) <= 24 && !empty($env['ORULO_CLIENT_ID'])) {
        $syncedFotos = hz_sync_building_photos($db, $redis, $env, $im);
        if (count($syncedFotos) > count($fotosRows)) {
            $fotosRows = $syncedFotos;
            $needsCacheUpdate = true;
        }
    }
    if (empty($unidadesRows) && !empty($env['ORULO_CLIENT_ID'])) {
        $syncedUnits = hz_sync_building_units($db, $redis, $env, $im);
        if (!empty($syncedUnits)) {
            $unidadesRows = $syncedUnits;
            $needsCacheUpdate = true;
        }
    }
    if ($needsCacheUpdate && $redis) {
        try {
            $redis->setex("hz:imovel:{$slug}", 300, json_encode(['imovel' => $im, 'fotos' => $fotosRows, 'unidades' => $unidadesRows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (Throwable) {}
    }

    if (empty($unidadesRows)) {
        $unidadesRows = [[
            'id' => 0,
            'tipologia_nome' => hz_tipologia_label((string) ($im['tipologia'] ?? 'apartamento')) . ' · Planta Tipo',
            'codigo_interno' => '',
            'status_unidade' => 'disponivel',
            'tipologia' => (string) ($im['tipologia'] ?? 'apartamento'),
            'area_privativa' => (float) ($im['area_min'] ?? 0),
            'area_total' => (float) ($im['area_max'] ?? $im['area_min'] ?? 0),
            'dormitorios' => (int) ($im['dormitorios_min'] ?? 1),
            'suites' => (int) ($im['suites_min'] ?? 0),
            'vagas' => (int) ($im['vagas_min'] ?? 0),
            'preco' => (float) ($im['preco_min'] ?? 0),
        ]];
    }

    $seoTitle = hz_seo_title($im);
    // Canonical único do Hub de Empreendimento evita duplicidade (/imovel/{slug} vs /empreendimento/{slug}) no Bing e Google
    $canonical = $baseUrl . '/empreendimento/' . $im['slug'];
    $brokerName = $brokerCtx['brokerName'];
    $brokerCreci = $brokerCtx['brokerCreci'];
    $brokerPhone = $brokerCtx['brokerPhone'];
    $brokerSpec = $brokerCtx['brokerSpec'];
    $brokerEmail = $brokerCtx['brokerEmail'];
    $brokerOrigin = $brokerCtx['brokerOrigin'];

    $waMsg = rawurlencode("Olá {$brokerName} ({$brokerCreci}), gostaria de receber a tabela e agendar visita para: {$seoTitle} ({$canonical}).");
    $waUrl = 'https://wa.me/' . $brokerPhone . '?text=' . $waMsg;

    $blocos = json_decode((string) ($im['blocos_llm_json'] ?? ''), true) ?: [];
    $diferenciais = hz_normalize_features($blocos['diferenciais'] ?? [], (string) $im['bairro']);
    $perfilIdeal = (string) ($blocos['perfil_ideal'] ?? ('Compradores e investidores buscando imóveis em ' . $im['bairro'] . '.'));
    $keywords = json_decode((string) ($im['keywords_locais_json'] ?? ''), true) ?: [];
    $rawFaq = json_decode((string) ($im['faq_json'] ?? ''), true) ?: [];

    $nearestPois = array_map(static function (array $p) use ($im): array {
        $p['dist'] = hz_dist_m((float) $im['latitude'], (float) $im['longitude'], (float) $p['lat'], (float) $p['lng']);
        return $p;
    }, $pois);
    usort($nearestPois, static fn($a, $b) => $a['dist'] <=> $b['dist']);

    $faqList = hz_build_complete_faq($im, $rawFaq, $diferenciais, $nearestPois, $unidadesRows);
    $fullDescription = hz_full_description($im, $diferenciais, $perfilIdeal, $nearestPois, false);
    $metaDescription = hz_full_description($im, $diferenciais, $perfilIdeal, $nearestPois, true);

    $pageLlm = hz_llm_for_page($db, $redis, $env, 'property', 'property:' . $im['slug'], [
        'imovel' => $im,
        'unidades' => $unidadesRows,
        'blocos' => $blocos,
        'nearestPois' => $nearestPois,
        'keywords' => $keywords,
    ]);

    $schemaJson = hz_build_property_schema($baseUrl, $canonical, $im, $fotosRows, $diferenciais, $faqList, $unidadesRows, $brokerCtx, $seoTitle, $fullDescription);
    $coverImg = !empty($fotosRows[0]['url_original']) ? (string) $fotosRows[0]['url_original'] : '';

    hz_render_head($seoTitle . ', ' . $im['cidade'] . ' · Houzez V2', $metaDescription, $canonical, $schemaJson, [
        'app_env' => $env['APP_ENV'] ?? 'staging',
        'og_type' => 'article',
        'og_image' => $coverImg,
    ]);
    hz_render_header('catalogo', $waUrl, $brokerCtx['headerBrokerLabel'], $brokerCtx);

    $suites = (int) ($im['suites_min'] ?? 0);
    $vagas = (int) ($im['vagas_min'] ?? 0);
    $dormsMin = (int) ($im['dormitorios_min'] ?? 0);
    $dormsMax = (int) ($im['dormitorios_max'] ?? 0);
    $dormFilters = array_values(array_unique(array_map(static fn($u) => (int) ($u['dormitorios'] ?? 1), $unidadesRows)));
    sort($dormFilters);
    ?>
<main class="hz-wrap">
  <div style="padding-top:24px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
    <a href="/" style="font-size:14px;font-weight:500;color:var(--muted)">← Voltar ao catálogo</a>
    <a href="/empreendimento/<?= hz_e($im['slug']) ?>" style="font-size:12px;font-weight:600;color:var(--cypress)">Link permanente do empreendimento (<?= count($unidadesRows) ?> <?= count($unidadesRows) === 1 ? 'tipologia' : 'tipologias' ?>)</a>
  </div>

  <div class="hz-detail-grid">
    <div>
      <div class="hz-panel" style="padding:0;overflow:hidden">
        <div class="hz-gallery-main">
          <?php if (!empty($fotosRows[0]['url_original'])): ?>
          <img id="hz-main-photo" src="<?= hz_e($fotosRows[0]['url_original']) ?>" alt="<?= hz_e($seoTitle) ?>" referrerpolicy="no-referrer">
          <?php else: ?>
          <div class="hz-card-placeholder" style="min-height:320px">Houzez V2 · Curadoria Imobiliária</div>
          <?php endif; ?>
          <?php if (count($fotosRows) > 1): ?>
          <div id="hz-photo-counter" class="hz-gallery-badge">1 / <?= count($fotosRows) ?> fotos</div>
          <button type="button" id="hz-photo-prev" class="hz-gallery-nav hz-gallery-prev" aria-label="Foto anterior">‹</button>
          <button type="button" id="hz-photo-next" class="hz-gallery-nav hz-gallery-next" aria-label="Próxima foto">›</button>
          <?php endif; ?>
          <div class="hz-photo-cap">
            <p class="hz-photo-addr"><?= hz_e(hz_format_address($im)) ?> · <span style="font-family:var(--font-mono)"><?= hz_e($im['orulo_id']) ?></span></p>
            <h1 class="hz-photo-title"><?= hz_e($seoTitle) ?></h1>
          </div>
        </div>
        <?php if (count($fotosRows) > 1): ?>
        <?php $galleryFotos = $fotosRows; ?>
        <div class="hz-thumbs">
          <?php foreach ($galleryFotos as $idx => $foto): ?>
          <button type="button" class="hz-thumb <?= $idx === 0 ? 'is-active' : '' ?>" data-idx="<?= $idx ?>" data-src="<?= hz_e($foto['url_original']) ?>">
            <img src="<?= hz_e($foto['url_original']) ?>" alt="<?= hz_e($seoTitle . ' — Foto ' . ($idx + 1)) ?>" loading="lazy" referrerpolicy="no-referrer">
          </button>
          <?php endforeach; ?>
        </div>
        <script>
        (function(){
          var thumbs = Array.prototype.slice.call(document.querySelectorAll('.hz-thumb'));
          if (!thumbs.length) return;
          var main = document.getElementById('hz-main-photo');
          var counter = document.getElementById('hz-photo-counter');
          var cur = 0;
          function show(i){
            cur = (i + thumbs.length) % thumbs.length;
            main.src = thumbs[cur].dataset.src;
            thumbs.forEach(function(b, idx){ b.classList.toggle('is-active', idx === cur); });
            if (counter) counter.textContent = (cur + 1) + ' / ' + thumbs.length + ' fotos';
            thumbs[cur].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
          }
          thumbs.forEach(function(b, idx){ b.addEventListener('click', function(){ show(idx); }); });
          var prev = document.getElementById('hz-photo-prev');
          var next = document.getElementById('hz-photo-next');
          if (prev) prev.addEventListener('click', function(){ show(cur - 1); });
          if (next) next.addEventListener('click', function(){ show(cur + 1); });
        })();
        </script>
        <?php endif; ?>
      </div>

      <section class="hz-panel">
        <h2 style="font-family:var(--font-serif);font-size:21px;font-weight:500;margin:0 0 10px">Descrição completa do empreendimento</h2>
        <p style="margin:0;font-size:16px;color:#4A4742;line-height:1.7"><?= hz_e($fullDescription) ?></p>

        <div class="hz-metrics-grid">
          <div><p class="hz-metric-lbl">A partir de</p><p class="hz-metric-val"><?= hz_e(hz_money((float) $im['preco_min'])) ?></p></div>
          <div><p class="hz-metric-lbl">Metragem privativa</p><p class="hz-metric-val"><?= (int) round((float) $im['area_min']) ?><?= (float) $im['area_max'] > (float) $im['area_min'] ? '–' . (int) round((float) $im['area_max']) : '' ?> m²</p></div>
          <div><p class="hz-metric-lbl">Status</p><p class="hz-metric-val"><?= hz_e(hz_status_label((string) $im['status_obra'])) ?></p></div>
          <div><p class="hz-metric-lbl">Dormitórios</p><p class="hz-metric-val"><?= $dormsMax > $dormsMin ? $dormsMin . '–' . $dormsMax . ' dorm.' : $dormsMin . '+ dorm.' ?></p></div>
          <div><p class="hz-metric-lbl">Suítes</p><p class="hz-metric-val"><?= $suites ?> <?= $suites === 1 ? 'suíte' : 'suítes' ?></p></div>
          <div><p class="hz-metric-lbl">Vagas</p><p class="hz-metric-val"><?= $vagas ?> <?= $vagas === 1 ? 'vaga' : 'vagas' ?></p></div>
        </div>
      </section>

      <section class="hz-panel" id="unidades-empreendimento">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:12px">
          <div>
            <p class="hz-eyebrow">Página do empreendimento · Espelho público de tipologias</p>
            <h2 style="font-family:var(--font-serif);font-size:24px;font-weight:500;margin:4px 0 0">Imóveis disponíveis neste empreendimento (<?= count($unidadesRows) ?>)</h2>
          </div>
          <?php if (count($dormFilters) > 1): ?>
          <div class="hz-unit-filters" id="hz-unit-filters">
            <button type="button" class="hz-unit-filter-btn is-active" data-dorms="0">Todas (<?= count($unidadesRows) ?>)</button>
            <?php foreach ($dormFilters as $df): ?>
            <button type="button" class="hz-unit-filter-btn" data-dorms="<?= $df ?>"><?= $df ?> dorm.</button>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>

        <div class="hz-units-grid" id="hz-units-grid">
          <?php foreach ($unidadesRows as $u):
              $uName = hz_mask_address_text((string) ($u['tipologia_nome'] ?? 'Planta selecionada'));
              $uArea = (int) round((float) ($u['area_privativa'] ?? 0));
              $uAreaTot = (int) round((float) ($u['area_total'] ?? 0));
              $uDorms = (int) ($u['dormitorios'] ?? 1);
              $uSuites = (int) ($u['suites'] ?? 0);
              $uVagas = (int) ($u['vagas'] ?? 0);
              $uPrice = (float) ($u['preco'] ?? 0);
              $uPriceSqm = ($uPrice >= 1000 && $uArea > 0) ? round($uPrice / $uArea) : 0;
              $uStatus = (string) ($u['status_unidade'] ?? 'disponivel');
              $uStatusLabel = $uStatus === 'vendido' ? 'Vendido' : ($uStatus === 'reservado' ? 'Reservado' : 'Disponível');
              $uSlug = hz_unit_slug($u);
              $uPath = '/imovel/' . rawurlencode((string) $im['slug']) . '/' . rawurlencode($uSlug);
              $uFullUrl = $baseUrl . $uPath;
              $unitWaUrl = 'https://wa.me/' . $brokerPhone . '?text=' . rawurlencode("Olá {$brokerName} ({$brokerCreci}), gostaria da disponibilidade da unidade {$uName} ({$uArea} m²) em {$seoTitle} ({$uFullUrl}).");
          ?>
          <article class="hz-unit-card" data-unit-dorms="<?= $uDorms ?>">
            <div>
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
                <h3 style="margin:0;font-size:15px;font-weight:600;color:var(--ink)">
                  <a href="<?= hz_e($uPath) ?>" class="hz-unit-title-link"><?= hz_e($uName) ?></a>
                </h3>
                <span style="font-family:var(--font-mono);font-size:11px;font-weight:600;color:var(--cypress);white-space:nowrap"><?= hz_e($uStatusLabel) ?></span>
              </div>
              <p style="margin:6px 0 0;font-family:var(--font-mono);font-size:12px;color:#4A4742">
                <?= $uArea ?> m² privativos<?= $uAreaTot > $uArea ? " ({$uAreaTot} m² total)" : '' ?> · <?= $uDorms ?> dorm. · <?= $uSuites ?> <?= $uSuites === 1 ? 'suíte' : 'suítes' ?> · <?= $uVagas ?> <?= $uVagas === 1 ? 'vaga' : 'vagas' ?>
              </p>
            </div>
            <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--border)">
              <div style="display:flex;justify-content:space-between;align-items:baseline;gap:8px;flex-wrap:wrap">
                <strong style="font-family:var(--font-mono);font-size:14px"><?= hz_e(hz_money($uPrice)) ?></strong>
                <?php if ($uPriceSqm > 0): ?>
                <span style="font-family:var(--font-mono);font-size:11px;color:var(--subtle)"><?= hz_e(hz_money((float) $uPriceSqm)) ?>/m²</span>
                <?php endif; ?>
              </div>
              <div class="hz-unit-actions">
                <a href="<?= hz_e($uPath) ?>" class="hz-unit-page-btn">Ver página do imóvel →</a>
                <a href="<?= hz_e($unitWaUrl) ?>" target="_blank" rel="noopener noreferrer" class="hz-btn-wa" style="padding:7px 12px;font-size:12px">Consultar unidade</a>
              </div>
            </div>
          </article>
          <?php endforeach; ?>
        </div>
        <p style="margin:12px 0 0;font-size:12px;color:var(--subtle)">Cada unidade possui página indexável dedicada (/imovel/<?= hz_e($im['slug']) ?>/...) com características próprias. Por privacidade comercial, número exato da via e numeração de apartamento ficam restritos ao atendimento consultivo e metadados estruturados.</p>
        <?php if (count($dormFilters) > 1): ?>
        <script>
        (function(){
          var btns = document.querySelectorAll('#hz-unit-filters button');
          var cards = document.querySelectorAll('#hz-units-grid [data-unit-dorms]');
          btns.forEach(function(btn){
            btn.addEventListener('click', function(){
              var target = Number(this.getAttribute('data-dorms') || 0);
              btns.forEach(function(b){ b.classList.toggle('is-active', b === btn); });
              cards.forEach(function(c){
                var d = Number(c.getAttribute('data-unit-dorms') || 0);
                c.style.display = (target === 0 || d === target) ? 'flex' : 'none';
              });
            });
          });
        })();
        </script>
        <?php endif; ?>
      </section>

      <section class="hz-panel">
        <p class="hz-eyebrow"><?= hz_e($pageLlm['eyebrow'] ?? 'Síntese Editorial LLM') ?></p>
        <h2 style="font-family:var(--font-serif);font-size:24px;font-weight:500;margin:6px 0 0">Análise do empreendimento e contexto urbano</h2>
        <?php if (!empty($pageLlm['market_insight'])): ?>
        <p style="margin:8px 0 0;font-size:14px;color:#4A4742;line-height:1.6"><?= hz_e((string) $pageLlm['market_insight']) ?></p>
        <?php endif; ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:20px;margin-top:18px">
          <div>
            <h3 style="font-size:14px;margin:0 0 10px;color:var(--cypress)">Diferenciais construtivos</h3>
            <ul style="margin:0;padding-left:18px;font-size:14px;color:#4A4742;display:flex;flex-direction:column;gap:8px">
              <?php foreach ($diferenciais as $dif): ?><li><?= hz_e($dif) ?></li><?php endforeach; ?>
            </ul>
          </div>
          <div>
            <h3 style="font-size:14px;margin:0 0 8px;color:var(--cypress)">Perfil indicado</h3>
            <p style="margin:0;font-size:14px;color:#4A4742;line-height:1.6"><?= hz_e((string) ($pageLlm['summary'] ?: $perfilIdeal)) ?></p>
          </div>
        </div>

        <div style="margin-top:22px;padding-top:18px;border-top:1px solid #EFECE6">
          <h3 style="font-size:14px;margin:0">Proximidades medidas (ST_Distance_Sphere)</h3>
          <div class="hz-poi-grid">
            <?php foreach ($nearestPois as $np): ?>
            <div class="hz-poi-item">
              <span><?= hz_e($np['nome']) ?></span>
              <strong style="font-family:var(--font-mono);color:var(--cypress)"><?= hz_e(hz_fmt_dist((int) $np['dist'])) ?></strong>
            </div>
            <?php endforeach; ?>
          </div>
        </div>

        <?php if (!empty($keywords)): ?>
        <div style="margin-top:18px;padding-top:16px;border-top:1px solid #EFECE6">
          <div style="font-size:12px;font-weight:600;color:var(--subtle)">Termos de busca semânticos atendidos nesta página</div>
          <p style="margin:6px 0 0;font-size:13px;color:#4A4742"><?= hz_e(implode(' · ', $keywords)) ?></p>
        </div>
        <?php endif; ?>
      </section>

      <?php if (!empty($faqList)): ?>
      <section class="hz-panel">
        <div style="display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:8px">
          <h2 style="font-family:var(--font-serif);font-size:24px;font-weight:500;margin:0">Perguntas frequentes sobre este empreendimento em <?= hz_e($im['bairro']) ?></h2>
          <span style="font-family:var(--font-mono);font-size:12px;color:var(--subtle)"><?= count($faqList) ?> tópicos no FAQPage Schema</span>
        </div>
        <dl style="margin:18px 0 0">
          <?php foreach ($faqList as $idx => $fq): ?>
          <div style="<?= $idx > 0 ? 'margin-top:14px;padding-top:14px;border-top:1px solid #EFECE6' : '' ?>">
            <dt style="font-size:14px;font-weight:600"><?= hz_e($fq['pergunta']) ?></dt>
            <dd style="margin:6px 0 0;font-size:14px;color:#4A4742"><?= hz_e($fq['resposta']) ?></dd>
          </div>
          <?php endforeach; ?>
        </dl>
      </section>
      <?php endif; ?>
    </div>

    <aside>
      <div class="hz-sticky">
        <div class="hz-panel">
          <p class="hz-eyebrow">Consultor responsável pelo atendimento</p>
          <h2 style="font-family:var(--font-serif);font-size:22px;font-weight:500;margin:10px 0 0"><?= hz_e($brokerName) ?></h2>
          <p style="font-family:var(--font-mono);font-size:12px;font-weight:600;color:var(--cypress);margin:4px 0 0"><?= hz_e($brokerCreci) ?></p>
          <p style="font-size:12px;color:var(--subtle);margin:4px 0 0"><?= hz_e($brokerSpec) ?></p>
          <?php if ($brokerEmail !== ''): ?>
          <p style="font-size:12px;color:#4A4742;margin:4px 0 0"><?= hz_e($brokerEmail) ?></p>
          <?php endif; ?>

          <div class="hz-porque-box">
            <div style="font-size:12px;font-weight:600">Por que consultar hoje</div>
            <p style="margin:6px 0 0;font-size:14px;color:#4A4742;line-height:1.55"><?= hz_e($im['cta_porque'] ?: "Solicite a tabela atualizada no WhatsApp porque as unidades em {$im['bairro']} têm alta procura.") ?></p>
          </div>

          <a href="<?= hz_e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="hz-btn-wa" style="width:100%;margin-top:16px;padding:13px 16px;font-size:14px">
            Receber tabela no WhatsApp
          </a>

          <p style="margin:14px 0 0;font-size:12px;color:var(--subtle)">
            <?= $brokerOrigin === 'creci_url' ? 'Atribuído por CRECI na URL' : ($brokerOrigin === 'cookie_15d' ? 'Persistido via cookie de 15 dias' : 'Corretor Master padrão (sem corretor associado)') ?> · válido por 15 dias.
          </p>
        </div>
      </div>
    </aside>
  </div>
</main>
<?php
    hz_render_footer($env, $brokerCtx, $pageLlm);
}

/**
 * Página Individual de Imóvel / Unidade (/imovel/{slug}/{unitSlug} e /empreendimento/{slug}/unidade/{unitSlug})
 * - Características próprias da unidade (m² privativo/total, preço exato, R$/m², dorms, suítes, vagas, disponibilidade)
 * - Breadcrumb estruturado, link de retorno ao empreendimento e links cruzados para unidades irmãs.
 */
function hz_render_unit_detail_page(
    PDO $db,
    ?Redis $redis,
    array $env,
    callable $cacheRemember,
    string $baseUrl,
    array $pois,
    array $brokerCtx,
    string $waHeaderUrl,
    string $slug,
    string $unitSlug
): void {
    $payload = $cacheRemember("hz:imovel:{$slug}", 300, static function () use ($db, $slug): ?array {
        $st = $db->prepare('SELECT * FROM hz_imoveis WHERE slug = ? AND ativo = 1 LIMIT 1');
        $st->execute([$slug]);
        $im = $st->fetch();
        if (!$im) return null;
        $fst = $db->prepare('SELECT * FROM hz_fotos WHERE imovel_id = ? ORDER BY is_capa DESC, ordem ASC');
        $fst->execute([$im['id']]);
        $unidades = [];
        try {
            $ust = $db->prepare('SELECT * FROM hz_unidades WHERE imovel_id = ? AND ativo = 1 ORDER BY preco ASC, area_privativa ASC');
            $ust->execute([$im['id']]);
            $unidades = $ust->fetchAll() ?: [];
        } catch (Throwable) {}
        return ['imovel' => $im, 'fotos' => $fst->fetchAll() ?: [], 'unidades' => $unidades];
    });

    if (!$payload) {
        http_response_code(404);
        hz_render_head('Imóvel não encontrado · Houzez V2', 'Imóvel não encontrado.', $baseUrl . '/imovel/' . $slug . '/' . $unitSlug, '', ['app_env' => $env['APP_ENV'] ?? 'staging', 'robots' => 'noindex, nofollow']);
        hz_render_header('catalogo', $waHeaderUrl, $brokerCtx['headerBrokerLabel'], $brokerCtx);
        echo '<main class="hz-wrap" style="padding:64px 24px"><div class="hz-panel"><h1>Imóvel não encontrado</h1><p><a href="/" class="hz-btn-primary">Voltar ao catálogo</a></p></div></main>';
        hz_render_footer($env, $brokerCtx);
        exit;
    }

    $im = $payload['imovel'];
    $fotosRows = $payload['fotos'];
    $unidadesRows = $payload['unidades'] ?? [];
    if (empty($unidadesRows)) {
        $unidadesRows = [[
            'id' => 0,
            'tipologia_nome' => hz_tipologia_label((string) ($im['tipologia'] ?? 'apartamento')) . ' · Planta Tipo',
            'codigo_interno' => '',
            'status_unidade' => 'disponivel',
            'tipologia' => (string) ($im['tipologia'] ?? 'apartamento'),
            'area_privativa' => (float) ($im['area_min'] ?? 0),
            'area_total' => (float) ($im['area_max'] ?? $im['area_min'] ?? 0),
            'dormitorios' => (int) ($im['dormitorios_min'] ?? 1),
            'suites' => (int) ($im['suites_min'] ?? 0),
            'vagas' => (int) ($im['vagas_min'] ?? 0),
            'preco' => (float) ($im['preco_min'] ?? 0),
        ]];
    }

    // Resolve unidade pelo slug determinístico ou pelo sufixo -u{id}
    $activeUnit = null;
    $reqUnitNorm = strtolower(trim($unitSlug));
    $idHint = 0;
    if (preg_match('/-u(\d+)$/', $reqUnitNorm, $um)) {
        $idHint = (int) $um[1];
    }
    foreach ($unidadesRows as $cand) {
        if (hz_unit_slug($cand) === $reqUnitNorm || ($idHint > 0 && (int) ($cand['id'] ?? 0) === $idHint)) {
            $activeUnit = $cand;
            break;
        }
    }

    if (!$activeUnit) {
        header('Location: ' . $baseUrl . '/empreendimento/' . rawurlencode((string) $im['slug']), true, 302);
        exit;
    }

    $resolvedUnitSlug = hz_unit_slug($activeUnit);
    $empPath = '/empreendimento/' . rawurlencode((string) $im['slug']);
    $empCanonical = $baseUrl . $empPath;
    $unitCanonical = $baseUrl . '/imovel/' . rawurlencode((string) $im['slug']) . '/' . rawurlencode($resolvedUnitSlug);

    $empTitle = hz_seo_title($im);
    $unitTitle = hz_unit_seo_title($im, $activeUnit);

    $brokerName = $brokerCtx['brokerName'];
    $brokerCreci = $brokerCtx['brokerCreci'];
    $brokerPhone = $brokerCtx['brokerPhone'];
    $brokerSpec = $brokerCtx['brokerSpec'];
    $brokerEmail = $brokerCtx['brokerEmail'];
    $brokerOrigin = $brokerCtx['brokerOrigin'];

    $waMsg = rawurlencode("Olá {$brokerName} ({$brokerCreci}), gostaria de consultar a disponibilidade e tabela desta unidade: {$unitTitle} ({$unitCanonical}).");
    $waUrl = 'https://wa.me/' . $brokerPhone . '?text=' . $waMsg;

    $blocos = json_decode((string) ($im['blocos_llm_json'] ?? ''), true) ?: [];
    $diferenciais = hz_normalize_features($blocos['diferenciais'] ?? [], (string) $im['bairro']);
    $perfilIdeal = (string) ($blocos['perfil_ideal'] ?? ('Compradores e investidores buscando imóveis em ' . $im['bairro'] . '.'));

    $nearestPois = array_map(static function (array $p) use ($im): array {
        $p['dist'] = hz_dist_m((float) $im['latitude'], (float) $im['longitude'], (float) $p['lat'], (float) $p['lng']);
        return $p;
    }, $pois);
    usort($nearestPois, static fn($a, $b) => $a['dist'] <=> $b['dist']);

    $faqList = hz_build_complete_unit_faq($im, $activeUnit, $diferenciais, $nearestPois, count($unidadesRows));
    $fullDescription = hz_unit_full_description($im, $activeUnit, $diferenciais, $perfilIdeal, $nearestPois, false);
    $metaDescription = hz_unit_full_description($im, $activeUnit, $diferenciais, $perfilIdeal, $nearestPois, true);

    $pageLlm = hz_llm_for_page($db, $redis, $env, 'unit', 'unit:' . $im['slug'] . ':' . $resolvedUnitSlug, [
        'imovel' => $im,
        'unidade' => $activeUnit,
        'nearestPois' => $nearestPois,
    ]);

    $schemaJson = hz_build_unit_schema($baseUrl, $unitCanonical, $empCanonical, $im, $activeUnit, $fotosRows, $diferenciais, $faqList, $brokerCtx, $unitTitle, $empTitle, $fullDescription);

    $unitCoverImg = !empty($fotosRows[0]['url_original']) ? (string) $fotosRows[0]['url_original'] : '';
    hz_render_head($unitTitle . ', ' . $im['cidade'] . ' · Houzez V2', $metaDescription, $unitCanonical, $schemaJson, [
        'app_env' => $env['APP_ENV'] ?? 'staging',
        'og_type' => 'article',
        'og_image' => $unitCoverImg,
    ]);
    hz_render_header('catalogo', $waUrl, $brokerCtx['headerBrokerLabel'], $brokerCtx);

    $uArea = (int) round((float) ($activeUnit['area_privativa'] ?? 0));
    $uAreaTot = (int) round((float) ($activeUnit['area_total'] ?? 0));
    $uDorms = max(1, (int) ($activeUnit['dormitorios'] ?? 1));
    $uSuites = max(0, (int) ($activeUnit['suites'] ?? 0));
    $uVagas = max(0, (int) ($activeUnit['vagas'] ?? 0));
    $uPrice = (float) ($activeUnit['preco'] ?? 0);
    $uPriceSqm = ($uPrice >= 1000 && $uArea > 0) ? round($uPrice / $uArea) : 0;
    $uStatus = (string) ($activeUnit['status_unidade'] ?? 'disponivel');
    $uStatusLabel = $uStatus === 'vendido' ? 'Vendido' : ($uStatus === 'reservado' ? 'Reservado' : 'Disponível');
    $siblings = array_values(array_filter($unidadesRows, static fn($cand) => hz_unit_slug($cand) !== $resolvedUnitSlug));
    ?>
<main class="hz-wrap">
  <div style="padding-top:24px">
    <nav class="hz-breadcrumb" aria-label="Navegação estrutural">
      <a href="/">Catálogo</a>
      <span>/</span>
      <a href="/?bairro=<?= rawurlencode((string) $im['bairro']) ?>"><?= hz_e($im['bairro']) ?></a>
      <span>/</span>
      <a href="<?= hz_e($empPath) ?>">Empreendimento (<?= count($unidadesRows) ?> <?= count($unidadesRows) === 1 ? 'unidade' : 'unidades' ?>)</a>
      <span>/</span>
      <span style="color:var(--ink);font-weight:600"><?= hz_e($unitTitle) ?></span>
    </nav>
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
      <a href="<?= hz_e($empPath) ?>" class="hz-btn-sec" style="padding:8px 14px;font-size:12px;font-weight:600">← Voltar à página do empreendimento</a>
      <a href="/" style="font-size:13px;color:var(--muted)">Explorar catálogo completo</a>
    </div>
  </div>

  <div class="hz-detail-grid">
    <div>
      <div class="hz-panel" style="padding:0;overflow:hidden">
        <div class="hz-gallery-main">
          <?php if (!empty($fotosRows[0]['url_original'])): ?>
          <img id="hz-main-photo" src="<?= hz_e($fotosRows[0]['url_original']) ?>" alt="<?= hz_e($unitTitle) ?>" referrerpolicy="no-referrer">
          <?php else: ?>
          <div class="hz-card-placeholder" style="min-height:320px">Houzez V2 · Curadoria Imobiliária</div>
          <?php endif; ?>
          <?php if (count($fotosRows) > 1): ?>
          <div id="hz-photo-counter" class="hz-gallery-badge">1 / <?= count($fotosRows) ?> fotos</div>
          <button type="button" id="hz-photo-prev" class="hz-gallery-nav hz-gallery-prev" aria-label="Foto anterior">‹</button>
          <button type="button" id="hz-photo-next" class="hz-gallery-nav hz-gallery-next" aria-label="Próxima foto">›</button>
          <?php endif; ?>
          <div class="hz-photo-cap">
            <p class="hz-photo-addr">Página individual do imóvel · <?= hz_e($uStatusLabel) ?> · <?= hz_e(hz_format_address($im)) ?></p>
            <h1 class="hz-photo-title"><?= hz_e($unitTitle) ?></h1>
          </div>
        </div>
        <?php if (count($fotosRows) > 1): ?>
        <div class="hz-thumbs">
          <?php foreach ($fotosRows as $idx => $foto): ?>
          <button type="button" class="hz-thumb <?= $idx === 0 ? 'is-active' : '' ?>" data-idx="<?= $idx ?>" data-src="<?= hz_e($foto['url_original']) ?>">
            <img src="<?= hz_e($foto['url_original']) ?>" alt="<?= hz_e($unitTitle . ' — Foto ' . ($idx + 1)) ?>" loading="lazy" referrerpolicy="no-referrer">
          </button>
          <?php endforeach; ?>
        </div>
        <script>
        (function(){
          var thumbs = Array.prototype.slice.call(document.querySelectorAll('.hz-thumb'));
          if (!thumbs.length) return;
          var main = document.getElementById('hz-main-photo');
          var counter = document.getElementById('hz-photo-counter');
          var cur = 0;
          function show(i){
            cur = (i + thumbs.length) % thumbs.length;
            main.src = thumbs[cur].dataset.src;
            thumbs.forEach(function(b, idx){ b.classList.toggle('is-active', idx === cur); });
            if (counter) counter.textContent = (cur + 1) + ' / ' + thumbs.length + ' fotos';
            thumbs[cur].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
          }
          thumbs.forEach(function(b, idx){ b.addEventListener('click', function(){ show(idx); }); });
          var prev = document.getElementById('hz-photo-prev');
          var next = document.getElementById('hz-photo-next');
          if (prev) prev.addEventListener('click', function(){ show(cur - 1); });
          if (next) next.addEventListener('click', function(){ show(cur + 1); });
        })();
        </script>
        <?php endif; ?>
      </div>

      <section class="hz-panel">
        <div style="display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:8px;margin-bottom:10px">
          <h2 style="font-family:var(--font-serif);font-size:21px;font-weight:500;margin:0">Características próprias desta unidade</h2>
          <span style="font-family:var(--font-mono);font-size:12px;font-weight:600;color:var(--cypress)"><?= hz_e($uStatusLabel) ?></span>
        </div>
        <p style="margin:0;font-size:16px;color:#4A4742;line-height:1.7"><?= hz_e($fullDescription) ?></p>

        <div class="hz-metrics-grid">
          <div><p class="hz-metric-lbl">Valor desta unidade</p><p class="hz-metric-val"><?= hz_e(hz_money($uPrice)) ?></p></div>
          <div><p class="hz-metric-lbl">Valor por m² privativo</p><p class="hz-metric-val" style="color:var(--cypress)"><?= $uPriceSqm > 0 ? hz_e(hz_money((float) $uPriceSqm) . '/m²') : 'Sob consulta' ?></p></div>
          <div><p class="hz-metric-lbl">Área privativa</p><p class="hz-metric-val"><?= $uArea ?> m²<?= $uAreaTot > $uArea ? " ({$uAreaTot} m² tot.)" : '' ?></p></div>
          <div><p class="hz-metric-lbl">Dormitórios</p><p class="hz-metric-val"><?= $uDorms ?> <?= $uDorms === 1 ? 'dormitório' : 'dormitórios' ?></p></div>
          <div><p class="hz-metric-lbl">Suítes</p><p class="hz-metric-val"><?= $uSuites ?> <?= $uSuites === 1 ? 'suíte' : 'suítes' ?></p></div>
          <div><p class="hz-metric-lbl">Vagas · Obra</p><p class="hz-metric-val"><?= $uVagas ?> <?= $uVagas === 1 ? 'vaga' : 'vagas' ?> · <?= hz_e(hz_status_label((string) $im['status_obra'])) ?></p></div>
        </div>
      </section>

      <section class="hz-panel">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:12px">
          <div>
            <p class="hz-eyebrow">Mesmo empreendimento em <?= hz_e($im['bairro']) ?> · Comparativo de plantas</p>
            <h2 style="font-family:var(--font-serif);font-size:23px;font-weight:500;margin:4px 0 0">
              <?= !empty($siblings) ? 'Outros imóveis disponíveis neste empreendimento (' . count($siblings) . ')' : 'Página principal do empreendimento' ?>
            </h2>
          </div>
          <a href="<?= hz_e($empPath) ?>" class="hz-btn-sec" style="padding:8px 14px;font-size:12px;font-weight:600">Ver página completa do empreendimento</a>
        </div>
        <?php if (!empty($siblings)): ?>
        <div class="hz-units-grid">
          <?php foreach ($siblings as $sib):
              $sName = hz_mask_address_text((string) ($sib['tipologia_nome'] ?? 'Planta selecionada'));
              $sArea = (int) round((float) ($sib['area_privativa'] ?? 0));
              $sDorms = (int) ($sib['dormitorios'] ?? 1);
              $sSuites = (int) ($sib['suites'] ?? 0);
              $sVagas = (int) ($sib['vagas'] ?? 0);
              $sPrice = (float) ($sib['preco'] ?? 0);
              $sPriceSqm = ($sPrice >= 1000 && $sArea > 0) ? round($sPrice / $sArea) : 0;
              $sPath = '/imovel/' . rawurlencode((string) $im['slug']) . '/' . rawurlencode(hz_unit_slug($sib));
          ?>
          <article class="hz-unit-card">
            <div>
              <h3 style="margin:0;font-size:15px;font-weight:600"><a href="<?= hz_e($sPath) ?>" class="hz-unit-title-link"><?= hz_e($sName) ?></a></h3>
              <p style="margin:6px 0 0;font-family:var(--font-mono);font-size:12px;color:#4A4742"><?= $sArea ?> m² privativos · <?= $sDorms ?> dorm. · <?= $sSuites ?> <?= $sSuites === 1 ? 'suíte' : 'suítes' ?> · <?= $sVagas ?> <?= $sVagas === 1 ? 'vaga' : 'vagas' ?></p>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:14px;padding-top:12px;border-top:1px solid var(--border)">
              <div>
                <strong style="font-family:var(--font-mono);font-size:14px;display:block"><?= hz_e(hz_money($sPrice)) ?></strong>
                <?php if ($sPriceSqm > 0): ?><span style="font-family:var(--font-mono);font-size:11px;color:var(--subtle)"><?= hz_e(hz_money((float) $sPriceSqm)) ?>/m²</span><?php endif; ?>
              </div>
              <a href="<?= hz_e($sPath) ?>" class="hz-unit-page-btn" style="flex:0 0 auto">Ver página do imóvel →</a>
            </div>
          </article>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </section>

      <section class="hz-panel">
        <p class="hz-eyebrow"><?= hz_e($pageLlm['eyebrow'] ?? 'Síntese Editorial LLM · Unidade Individual') ?></p>
        <h2 style="font-family:var(--font-serif);font-size:24px;font-weight:500;margin:6px 0 0">Análise editorial da unidade de <?= $uArea ?> m² e entorno</h2>
        <?php if (!empty($pageLlm['market_insight'])): ?>
        <p style="margin:8px 0 0;font-size:14px;color:#4A4742;line-height:1.6"><?= hz_e((string) $pageLlm['market_insight']) ?></p>
        <?php endif; ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:20px;margin-top:18px">
          <div>
            <h3 style="font-size:14px;margin:0 0 10px;color:var(--cypress)">Diferenciais do condomínio</h3>
            <ul style="margin:0;padding-left:18px;font-size:14px;color:#4A4742;display:flex;flex-direction:column;gap:8px">
              <?php foreach ($diferenciais as $dif): ?><li><?= hz_e($dif) ?></li><?php endforeach; ?>
            </ul>
          </div>
          <div>
            <h3 style="font-size:14px;margin:0 0 8px;color:var(--cypress)">Leitura técnica da unidade</h3>
            <p style="margin:0;font-size:14px;color:#4A4742;line-height:1.6"><?= hz_e((string) ($pageLlm['summary'] ?: $perfilIdeal)) ?></p>
          </div>
        </div>
        <div style="margin-top:22px;padding-top:18px;border-top:1px solid #EFECE6">
          <h3 style="font-size:14px;margin:0">Proximidades medidas (ST_Distance_Sphere)</h3>
          <div class="hz-poi-grid">
            <?php foreach ($nearestPois as $np): ?>
            <div class="hz-poi-item">
              <span><?= hz_e($np['nome']) ?></span>
              <strong style="font-family:var(--font-mono);color:var(--cypress)"><?= hz_e(hz_fmt_dist((int) $np['dist'])) ?></strong>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <?php if (!empty($faqList)): ?>
      <section class="hz-panel">
        <div style="display:flex;justify-content:space-between;align-items:baseline;flex-wrap:wrap;gap:8px">
          <h2 style="font-family:var(--font-serif);font-size:24px;font-weight:500;margin:0">Perguntas frequentes sobre esta unidade de <?= $uArea ?> m²</h2>
          <span style="font-family:var(--font-mono);font-size:12px;color:var(--subtle)"><?= count($faqList) ?> tópicos no FAQPage Schema</span>
        </div>
        <dl style="margin:18px 0 0">
          <?php foreach ($faqList as $idx => $fq): ?>
          <div style="<?= $idx > 0 ? 'margin-top:14px;padding-top:14px;border-top:1px solid #EFECE6' : '' ?>">
            <dt style="font-size:14px;font-weight:600"><?= hz_e($fq['pergunta']) ?></dt>
            <dd style="margin:6px 0 0;font-size:14px;color:#4A4742"><?= hz_e($fq['resposta']) ?></dd>
          </div>
          <?php endforeach; ?>
        </dl>
      </section>
      <?php endif; ?>
    </div>

    <aside>
      <div class="hz-sticky">
        <div class="hz-panel">
          <p class="hz-eyebrow">Consultor responsável pelo atendimento</p>
          <h2 style="font-family:var(--font-serif);font-size:22px;font-weight:500;margin:10px 0 0"><?= hz_e($brokerName) ?></h2>
          <p style="font-family:var(--font-mono);font-size:12px;font-weight:600;color:var(--cypress);margin:4px 0 0"><?= hz_e($brokerCreci) ?></p>
          <p style="font-size:12px;color:var(--subtle);margin:4px 0 0"><?= hz_e($brokerSpec) ?></p>
          <?php if ($brokerEmail !== ''): ?>
          <p style="font-size:12px;color:#4A4742;margin:4px 0 0"><?= hz_e($brokerEmail) ?></p>
          <?php endif; ?>

          <div style="margin-top:14px;padding:12px 14px;border:1px solid var(--border);border-radius:8px;background:var(--bg)">
            <div style="font-size:11px;font-weight:600;color:var(--bronze)">Unidade selecionada</div>
            <div style="font-size:14px;font-weight:600;margin-top:2px"><?= hz_e(hz_mask_address_text((string) ($activeUnit['tipologia_nome'] ?? 'Unidade'))) ?> · <?= $uArea ?> m²</div>
            <div style="font-family:var(--font-mono);font-size:13px;font-weight:600;color:var(--cypress);margin-top:4px"><?= hz_e(hz_money($uPrice)) ?><?= $uPriceSqm > 0 ? ' (' . hz_e(hz_money((float) $uPriceSqm)) . '/m²)' : '' ?></div>
          </div>

          <div class="hz-porque-box">
            <div style="font-size:12px;font-weight:600">Por que consultar hoje</div>
            <p style="margin:6px 0 0;font-size:14px;color:#4A4742;line-height:1.55">Consulte esta planta de <?= $uArea ?> m² no WhatsApp porque disponibilidade por andar, posição solar e condição comercial variam diariamente em <?= hz_e($im['bairro']) ?>.</p>
          </div>

          <a href="<?= hz_e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="hz-btn-wa" style="width:100%;margin-top:16px;padding:13px 16px;font-size:14px">
            Consultar esta unidade no WhatsApp
          </a>
          <a href="<?= hz_e($empPath) ?>" class="hz-btn-sec" style="width:100%;justify-content:center;margin-top:10px;padding:10px 14px;font-size:12px;font-weight:600">
            Ver todas as unidades do empreendimento
          </a>

          <p style="margin:14px 0 0;font-size:12px;color:var(--subtle)">
            <?= $brokerOrigin === 'creci_url' ? 'Atribuído por CRECI na URL' : ($brokerOrigin === 'cookie_15d' ? 'Persistido via cookie de 15 dias' : 'Corretor Master padrão (sem corretor associado)') ?> · válido por 15 dias.
          </p>
        </div>
      </div>
    </aside>
  </div>
</main>
<?php
    hz_render_footer($env, $brokerCtx, $pageLlm);
}
