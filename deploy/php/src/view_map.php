<?php
declare(strict_types=1);

/**
 * Sub-rotina: View Mapa POS Interativo (/mapa) com MBRContains + ST_Distance_Sphere + Bloco LLM + Schema
 */

function hz_render_map_page(PDO $db, ?Redis $redis, array $env, string $baseUrl, array $pois, array $brokerCtx, string $waHeaderUrl): void {
    $totalActive = 0;
    try {
        $totalActive = (int) $db->query('SELECT COUNT(*) FROM hz_imoveis WHERE ativo = 1')->fetchColumn();
    } catch (Throwable) {}
    $mapLlm = hz_llm_for_page($db, $redis, $env, 'map', 'map:default', [
        'totalImoveis' => $totalActive,
        'poiNome' => $pois[0]['nome'] ?? 'Parque Ibirapuera',
    ]);
    $mapSchema = hz_build_map_schema($baseUrl, $pois, $brokerCtx);

    $distritosMapAll = hz_sp_distritos_oficiais();
    hz_render_head('Mapa POS Interativo · Houzez V2', 'Explore imóveis por região e distância real em metros (ST_Distance_Sphere) no Mapa POS.', $baseUrl . '/mapa', $mapSchema, [
        'app_env' => $env['APP_ENV'] ?? 'staging',
    ]);
    hz_render_header('mapa', $waHeaderUrl, $brokerCtx['headerBrokerLabel'], $brokerCtx);
    ?>
<main class="hz-wrap">
  <div style="padding-top:28px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-end;gap:16px">
    <div>
      <p class="hz-eyebrow">Busca Espacial MariaDB 10.11 · MBRContains + ST_Distance_Sphere</p>
      <h1 class="hz-h1" style="margin-top:6px">Mapa POS Interativo</h1>
      <p style="margin:6px 0 0;font-size:14px;color:var(--muted)">Arraste o mapa, use o zoom (+/-) ou selecione um eixo e ponto de referência para ordenar imóveis em metros.</p>
    </div>
    <div id="hz-presets" style="display:flex;flex-wrap:wrap;gap:8px">
      <button type="button" class="hz-btn-primary" data-autofit="1" data-bounds="-23.628,-46.706,-23.540,-46.632" style="padding:8px 13px;font-size:12px;border:0;cursor:pointer">SP Centro-Sul (Enquadrado)</button>
      <button type="button" class="hz-btn-sec" data-autofit="0" data-bounds="-23.580,-46.700,-23.532,-46.650" style="padding:8px 13px;font-size:12px;cursor:pointer">Jardins, Perdizes &amp; Pinheiros</button>
      <button type="button" class="hz-btn-sec" data-autofit="0" data-bounds="-23.615,-46.698,-23.572,-46.644" style="padding:8px 13px;font-size:12px;cursor:pointer">Itaim, Vila Nova &amp; Moema</button>
      <button type="button" class="hz-btn-sec" data-autofit="0" data-bounds="-23.700,-46.790,-23.490,-46.530" style="padding:8px 13px;font-size:12px;cursor:pointer">Toda Grande São Paulo</button>
    </div>
  </div>

  <div class="hz-filter-box" style="margin:20px 0 0;padding:14px 16px">
    <div class="hz-loc-grid" style="margin-top:0;padding-top:0;border-top:0">
      <div>
        <label class="hz-loc-label" for="hz-map-zona">Zona (SP)</label>
        <select id="hz-map-zona" class="hz-select">
          <option value="">Todas as zonas</option>
          <option value="Centro">Centro</option>
          <option value="Zona Sul">Zona Sul</option>
          <option value="Zona Oeste">Zona Oeste</option>
          <option value="Zona Norte">Zona Norte</option>
          <option value="Zona Leste">Zona Leste</option>
        </select>
      </div>
      <div>
        <label class="hz-loc-label" for="hz-map-distrito">Distrito (96 PMSP)</label>
        <select id="hz-map-distrito" class="hz-select">
          <option value="">Todos os distritos</option>
          <?php foreach ($distritosMapAll as $dm): ?>
          <option value="<?= hz_e($dm['distrito']) ?>"><?= hz_e($dm['distrito']) ?> (<?= hz_e($dm['zona']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="hz-loc-label" for="hz-map-rua">Rua / Logradouro (sem nº)</label>
        <input id="hz-map-rua" class="hz-input" type="text" placeholder="Ex.: Alameda Itu, Av. Brasil...">
      </div>
      <div>
        <label class="hz-loc-label" for="hz-map-cep">CEP ou Faixa de CEP</label>
        <input id="hz-map-cep" class="hz-input" type="text" placeholder="Ex.: 045 ou 04500-000 a 04599-999" style="font-family:var(--font-mono);font-size:12px">
      </div>
    </div>
  </div>

  <div class="hz-map-grid">
    <div>
      <div class="hz-panel" style="padding:16px;margin-bottom:16px">
        <div style="font-size:12px;font-weight:600;margin-bottom:10px">Ponto de referência POS (ST_Distance_Sphere)</div>
        <div id="hz-poi-buttons" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px">
          <?php foreach ($pois as $idx => $p): ?>
          <button type="button" data-lat="<?= $p['lat'] ?>" data-lng="<?= $p['lng'] ?>" data-name="<?= hz_e($p['nome']) ?>" class="<?= $idx === 0 ? 'hz-btn-primary' : 'hz-btn-sec' ?>" style="padding:8px 10px;font-size:12px;justify-content:flex-start;border-width:1px;cursor:pointer"><?= hz_e($p['nome']) ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <div id="hz-map-list" style="display:flex;flex-direction:column;gap:12px;max-height:460px;overflow-y:auto;padding-right:4px"></div>
    </div>

    <div>
      <div class="hz-map-canvas" id="hz-map-canvas">
        <svg id="hz-map-svg" aria-hidden="true" style="position:absolute;inset:0;width:100%;height:100%;pointer-events:none" viewBox="0 0 1000 600" preserveAspectRatio="none"></svg>
        <div class="hz-map-scale" id="hz-map-scale">Enquadramento</div>
        <div class="hz-map-toolbar">
          <button type="button" class="hz-zoom-btn" id="hz-zoom-in" aria-label="Aproximar zoom" title="Aproximar zoom">+</button>
          <button type="button" class="hz-zoom-btn" id="hz-zoom-out" aria-label="Afastar zoom" title="Afastar zoom">−</button>
          <button type="button" class="hz-zoom-btn" id="hz-zoom-fit" aria-label="Enquadrar imóveis" title="Enquadrar imóveis" style="color:var(--cypress);font-size:11px">Enquadrar</button>
        </div>
        <div id="hz-pins-layer"></div>
        <div class="hz-map-float" id="hz-map-float" style="display:none"></div>
      </div>
    </div>
  </div>

  <div class="hz-llm-box">
    <p class="hz-eyebrow"><?= hz_e($mapLlm['eyebrow'] ?? 'Curadoria Espacial LLM · /mapa') ?></p>
    <h2 style="font-family:var(--font-serif);font-size:21px;font-weight:500;margin:6px 0 8px"><?= hz_e($mapLlm['headline'] ?? '') ?></h2>
    <p style="margin:0;font-size:14px;color:#4A4742;line-height:1.65"><?= hz_e(($mapLlm['summary'] ?? '') . ' ' . ($mapLlm['market_insight'] ?? '')) ?></p>
  </div>
</main>
<script>
(function(){
  var bounds = [-23.628, -46.706, -23.540, -46.632];
  var shouldAutoFit = true;
  var poi = { lat: <?= $pois[0]['lat'] ?>, lng: <?= $pois[0]['lng'] ?>, nome: <?= json_encode($pois[0]['nome']) ?> };
  var allPois = <?= json_encode($pois, JSON_UNESCAPED_UNICODE) ?>;
  var items = [];
  var selectedId = null;
  var dragState = null;

  var rioCoords = [[-23.530,-46.728],[-23.562,-46.707],[-23.588,-46.697],[-23.622,-46.703],[-23.662,-46.716]];
  var avenidas = [
    [-23.556,-46.663,-23.571,-46.645],
    [-23.564,-46.694,-23.598,-46.680],
    [-23.553,-46.646,-23.622,-46.658],
    [-23.558,-46.666,-23.580,-46.686]
  ];

  function fmtMoney(v){
    var n = Number(v || 0);
    return n < 1000 ? 'Sob consulta' : 'R$ ' + Math.round(n).toLocaleString('pt-BR');
  }
  function shortMoney(v){
    var n = Number(v || 0);
    if (n < 1000) return 'Consultar';
    if (n >= 1000000) return 'R$ ' + (n/1000000).toFixed(1).replace('.', ',') + ' mi';
    return 'R$ ' + Math.round(n/1000) + ' mil';
  }
  function fmtDist(m){
    var d = Math.round(Number(m || 0));
    return d < 1000 ? d + ' m' : (d/1000).toFixed(1).replace('.', ',') + ' km';
  }
  function esc(s){
    return String(s || '').replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; });
  }
  function inBounds(lat, lng){
    return lat >= bounds[0] && lat <= bounds[2] && lng >= bounds[1] && lng <= bounds[3];
  }
  function projRaw(lat, lng){
    var minLat=bounds[0], minLng=bounds[1], maxLat=bounds[2], maxLng=bounds[3];
    return {
      x: ((lng - minLng) / (maxLng - minLng)) * 100,
      y: ((maxLat - lat) / (maxLat - minLat)) * 100
    };
  }
  function spreadPins(pins){
    var minDx = 15.0, minDy = 9.0, xMin = 8, xMax = 92, yMin = 14, yMax = 66;
    var out = pins.map(function(p){
      return { item: p.item, fixed: !!p.fixed, x: p.fixed ? p.x : Math.min(xMax, Math.max(xMin, p.x)), y: p.fixed ? p.y : Math.min(yMax, Math.max(yMin, p.y)) };
    });
    for (var iter = 0; iter < 20; iter++) {
      var moved = false;
      for (var i = 0; i < out.length; i++) {
        for (var j = i + 1; j < out.length; j++) {
          if (out[i].fixed && out[j].fixed) continue;
          var dx = out[j].x - out[i].x;
          var dy = out[j].y - out[i].y;
          if (Math.abs(dx) < 0.01 && Math.abs(dy) < 0.01) {
            var ang = ((j * 137.5) % 360) * Math.PI / 180;
            dx = Math.cos(ang) * 0.5;
            dy = Math.sin(ang) * 0.5;
          }
          var ox = minDx - Math.abs(dx);
          var oy = minDy - Math.abs(dy);
          if (ox > 0 && oy > 0) {
            moved = true;
            if (ox < oy) {
              var sx = (ox + 0.3) * (dx >= 0 ? 1 : -1);
              if (out[i].fixed) out[j].x = Math.min(xMax, Math.max(xMin, out[j].x + sx));
              else if (out[j].fixed) out[i].x = Math.min(xMax, Math.max(xMin, out[i].x - sx));
              else { out[i].x = Math.min(xMax, Math.max(xMin, out[i].x - sx / 2)); out[j].x = Math.min(xMax, Math.max(xMin, out[j].x + sx / 2)); }
            } else {
              var sy = (oy + 0.3) * (dy >= 0 ? 1 : -1);
              if (out[i].fixed) out[j].y = Math.min(yMax, Math.max(yMin, out[j].y + sy));
              else if (out[j].fixed) out[i].y = Math.min(yMax, Math.max(yMin, out[i].y - sy));
              else { out[i].y = Math.min(yMax, Math.max(yMin, out[i].y - sy / 2)); out[j].y = Math.min(yMax, Math.max(yMin, out[j].y + sy / 2)); }
            }
          }
        }
      }
      if (!moved) break;
    }
    return out.filter(function(p){ return !p.fixed; });
  }
  function fitToItems(list){
    var pts = list.slice(0, 14).map(function(it){ return { lat: Number(it.latitude), lng: Number(it.longitude) }; });
    if (!pts.length) return;
    var minLa = pts[0].lat, maxLa = pts[0].lat, minLn = pts[0].lng, maxLn = pts[0].lng;
    pts.forEach(function(p){
      if (p.lat < minLa) minLa = p.lat;
      if (p.lat > maxLa) maxLa = p.lat;
      if (p.lng < minLn) minLn = p.lng;
      if (p.lng > maxLn) maxLn = p.lng;
    });
    var latSpan = Math.max(0.022, maxLa - minLa);
    var lngSpan = Math.max(0.028, maxLn - minLn);
    var cLa = (minLa + maxLa) / 2, cLn = (minLn + maxLn) / 2;
    bounds = [cLa - latSpan * 0.64, cLn - lngSpan * 0.64, cLa + latSpan * 0.64, cLn + lngSpan * 0.64];
  }
  function zoomBy(factor){
    shouldAutoFit = false;
    var cLa = (bounds[0] + bounds[2]) / 2, cLn = (bounds[1] + bounds[3]) / 2;
    var laS = Math.min(0.42, Math.max(0.005, (bounds[2] - bounds[0]) * factor));
    var lnS = Math.min(0.52, Math.max(0.006, (bounds[3] - bounds[1]) * factor));
    bounds = [cLa - laS / 2, cLn - lnS / 2, cLa + laS / 2, cLn + lnS / 2];
    loadMap();
  }
  function renderSvgBg(){
    var svg = document.getElementById('hz-map-svg');
    var scaleBox = document.getElementById('hz-map-scale');
    var rioPts = rioCoords.map(function(c){ var p = projRaw(c[0], c[1]); return (p.x*10).toFixed(1)+','+(p.y*6).toFixed(1); }).join(' ');
    var ib = projRaw(-23.5874, -46.6576);
    var rx = ((0.008 / (bounds[3] - bounds[1])) * 1000).toFixed(1);
    var ry = ((0.0065 / (bounds[2] - bounds[0])) * 600).toFixed(1);
    var avHtml = avenidas.map(function(a){
      var p1 = projRaw(a[0], a[1]), p2 = projRaw(a[2], a[3]);
      return '<line x1="'+(p1.x*10).toFixed(1)+'" y1="'+(p1.y*6).toFixed(1)+'" x2="'+(p2.x*10).toFixed(1)+'" y2="'+(p2.y*6).toFixed(1)+'" stroke="#D7D0C2" stroke-width="5" stroke-linecap="round"/>';
    }).join('');
    svg.innerHTML = '<defs><pattern id="sp-g" width="50" height="50" patternUnits="userSpaceOnUse"><path d="M 50 0 L 0 0 0 50" fill="none" stroke="#DED8CB" stroke-width="1"/></pattern></defs>'
      + '<rect width="1000" height="600" fill="url(#sp-g)"/>'
      + '<polyline points="'+rioPts+'" fill="none" stroke="#C9D7DB" stroke-width="16" stroke-linecap="round" stroke-linejoin="round"/>'
      + '<ellipse cx="'+(ib.x*10).toFixed(1)+'" cy="'+(ib.y*6).toFixed(1)+'" rx="'+rx+'" ry="'+ry+'" fill="#D5E0D2" stroke="#B7C9B2" stroke-width="2"/>'
      + avHtml;
    var spanKm = ((bounds[3] - bounds[1]) * 102).toFixed(1).replace('.', ',');
    scaleBox.textContent = items.length + ' imóveis · ~' + spanKm + ' km de largura';
  }
  function render(){
    renderSvgBg();
    var layer = document.getElementById('hz-pins-layer');
    var list = document.getElementById('hz-map-list');
    var floatBox = document.getElementById('hz-map-float');
    var pinsHtml = '';
    var rawPins = [];
    allPois.forEach(function(p){
      if (!inBounds(p.lat, p.lng)) return;
      var pt = projRaw(p.lat, p.lng);
      var px = Math.min(90, Math.max(10, pt.x)), py = Math.min(68, Math.max(12, pt.y));
      var act = (p.nome === poi.nome) ? ' is-active' : '';
      pinsHtml += '<div class="hz-poi-pin' + act + '" style="left:' + px + '%;top:' + py + '%">' + esc(p.nome) + '</div>';
      rawPins.push({ item: null, x: px, y: py, fixed: true });
    });
    if (!selectedId && items.length) selectedId = items[0].id;
    var selItem = null;
    items.forEach(function(it){ if (it.id == selectedId) selItem = it; });

    items.slice(0, 15).forEach(function(it){
      var la = Number(it.latitude), ln = Number(it.longitude);
      if (!inBounds(la, ln)) return;
      var pt = projRaw(la, ln);
      rawPins.push({ item: it, x: pt.x, y: pt.y, fixed: false });
    });
    spreadPins(rawPins).forEach(function(p){
      var it = p.item;
      var act = (it.id == selectedId) ? ' is-active' : '';
      pinsHtml += '<button type="button" class="hz-pin' + act + '" data-id="' + it.id + '" style="left:' + p.x.toFixed(2) + '%;top:' + p.y.toFixed(2) + '%">' + shortMoney(it.preco_min) + '</button>';
    });
    layer.innerHTML = pinsHtml;

    var listHtml = '';
    items.slice(0, 15).forEach(function(it){
      var brd = (it.id == selectedId) ? 'var(--cypress)' : 'var(--border)';
      var titleDisp = it.titulo_seo || it.titulo;
      listHtml += '<div class="hz-panel" style="padding:16px;margin:0;border-color:' + brd + '">'
        + '<div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">'
        + '<div><div style="font-size:12px;color:var(--subtle)">' + esc(it.bairro) + ' · ' + Math.round(Number(it.area_min||0)) + ' m²</div>'
        + '<h2 style="font-family:var(--font-serif);font-size:18px;font-weight:500;margin:4px 0 0">' + esc(titleDisp) + '</h2></div>'
        + '<span style="font-family:var(--font-mono);font-size:12px;font-weight:600;color:var(--cypress);white-space:nowrap">' + fmtDist(it.dist_m) + '</span></div>'
        + '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;padding-top:10px;border-top:1px solid #EFECE6">'
        + '<strong style="font-family:var(--font-mono);font-size:14px">' + fmtMoney(it.preco_min) + '</strong>'
        + '<div style="display:flex;gap:8px"><button type="button" class="hz-btn-sec hz-sel-pin" data-id="' + it.id + '" style="padding:6px 10px;font-size:12px;cursor:pointer">Pino</button>'
        + '<a href="/empreendimento/' + encodeURIComponent(it.slug) + '" class="hz-btn-primary" style="padding:6px 12px;font-size:12px">Abrir ficha</a></div></div></div>';
    });
    list.innerHTML = listHtml || '<div class="hz-panel">Nenhum imóvel encontrado neste recorte. Use <strong>−</strong> ou <strong>Enquadrar</strong> no mapa.</div>';

    if (selItem) {
      floatBox.style.display = 'flex';
      var selStreet = selItem.logradouro_publico ? (esc(selItem.logradouro_publico) + ' · ') : '';
      floatBox.innerHTML = '<div><div style="font-size:12px;color:var(--subtle)">' + selStreet + esc(selItem.bairro) + ' · ' + esc(selItem.cidade) + '</div>'
        + '<div style="font-family:var(--font-serif);font-size:18px;font-weight:500">' + esc(selItem.titulo_seo || selItem.titulo) + '</div>'
        + '<div style="font-family:var(--font-mono);font-size:12px;color:var(--cypress)">' + fmtMoney(selItem.preco_min) + ' · ' + Math.round(Number(selItem.area_min||0)) + ' m² · ' + fmtDist(selItem.dist_m) + ' do POI</div></div>'
        + '<a href="/empreendimento/' + encodeURIComponent(selItem.slug) + '" class="hz-btn-primary" style="padding:9px 14px;font-size:12px">Ver ficha completa</a>';
    } else {
      floatBox.style.display = 'none';
    }
    document.querySelectorAll('[data-id]').forEach(function(el){
      el.addEventListener('click', function(){ selectedId = this.getAttribute('data-id'); render(); });
    });
  }
  var mapDistritosAll = <?= json_encode($distritosMapAll, JSON_UNESCAPED_UNICODE) ?>;
  var mapDistZona = {};
  mapDistritosAll.forEach(function(d){ mapDistZona[d.distrito] = d.zona; });
  function cascadeMapDistritos(){
    var elZ = document.getElementById('hz-map-zona');
    var elD = document.getElementById('hz-map-distrito');
    if (!elZ || !elD) return;
    var z = elZ.value || '';
    var cur = elD.value || '';
    var html = '<option value="">Todos os distritos' + (z ? ' (' + esc(z) + ')' : '') + '</option>';
    mapDistritosAll.filter(function(d){ return !z || d.zona === z; }).forEach(function(d){
      html += '<option value="' + esc(d.distrito) + '"' + (d.distrito === cur ? ' selected' : '') + '>' + esc(d.distrito) + ' (' + esc(d.zona) + ')</option>';
    });
    elD.innerHTML = html;
  }
  function loadMap(){
    var fZona = (document.getElementById('hz-map-zona') || {}).value || '';
    var fDist = ((document.getElementById('hz-map-distrito') || {}).value || '').trim();
    var fRua = ((document.getElementById('hz-map-rua') || {}).value || '').trim();
    var fCep = ((document.getElementById('hz-map-cep') || {}).value || '').trim();
    var qs = 'minLat=' + bounds[0] + '&minLng=' + bounds[1] + '&maxLat=' + bounds[2] + '&maxLng=' + bounds[3] + '&cLat=' + poi.lat + '&cLng=' + poi.lng;
    if (fZona) qs += '&zona=' + encodeURIComponent(fZona);
    if (fDist) qs += '&distrito=' + encodeURIComponent(fDist);
    if (fRua) qs += '&rua=' + encodeURIComponent(fRua);
    if (fCep) qs += '&cep=' + encodeURIComponent(fCep);
    fetch('/api/mapa?' + qs).then(function(r){ return r.json(); }).then(function(d){
      items = d.items || [];
      if (shouldAutoFit && items.length) {
        shouldAutoFit = false;
        fitToItems(items);
      }
      selectedId = items[0] ? items[0].id : null;
      render();
    });
  }
  var mapZonaEl = document.getElementById('hz-map-zona');
  var mapDistEl = document.getElementById('hz-map-distrito');
  if (mapZonaEl) mapZonaEl.addEventListener('change', function(){
    if (mapDistEl) mapDistEl.value = '';
    cascadeMapDistritos();
    shouldAutoFit = true;
    bounds = [-23.720, -46.820, -23.450, -46.420];
    loadMap();
  });
  if (mapDistEl) mapDistEl.addEventListener('change', function(){
    var chosenDist = mapDistEl.value;
    if (chosenDist && mapZonaEl && !mapZonaEl.value && mapDistZona[chosenDist]) {
      mapZonaEl.value = mapDistZona[chosenDist];
      cascadeMapDistritos();
      mapDistEl.value = chosenDist;
    }
    shouldAutoFit = true;
    bounds = [-23.720, -46.820, -23.450, -46.420];
    loadMap();
  });
  ['hz-map-rua','hz-map-cep'].forEach(function(fid){
    var el = document.getElementById(fid);
    if (!el) return;
    el.addEventListener('input', function(){
      shouldAutoFit = true;
      bounds = [-23.720, -46.820, -23.450, -46.420];
      loadMap();
    });
  });
  document.getElementById('hz-zoom-in').addEventListener('click', function(){ zoomBy(0.62); });
  document.getElementById('hz-zoom-out').addEventListener('click', function(){ zoomBy(1.55); });
  document.getElementById('hz-zoom-fit').addEventListener('click', function(){
    if (items.length) { fitToItems(items); render(); }
    else { shouldAutoFit = true; bounds = [-23.628, -46.706, -23.540, -46.632]; loadMap(); }
  });
  var canvas = document.getElementById('hz-map-canvas');
  canvas.addEventListener('wheel', function(e){
    e.preventDefault();
    zoomBy(e.deltaY > 0 ? 1.25 : 0.8);
  }, { passive: false });
  canvas.addEventListener('pointerdown', function(e){
    if (e.target.closest('button, a')) return;
    dragState = { x: e.clientX, y: e.clientY, start: bounds.slice(), moved: false };
    canvas.classList.add('is-dragging');
  });
  window.addEventListener('pointermove', function(e){
    if (!dragState) return;
    var dx = e.clientX - dragState.x, dy = e.clientY - dragState.y;
    if (Math.abs(dx) > 3 || Math.abs(dy) > 3) dragState.moved = true;
    var lngPx = (dragState.start[3] - dragState.start[1]) / Math.max(1, canvas.clientWidth);
    var latPx = (dragState.start[2] - dragState.start[0]) / Math.max(1, canvas.clientHeight);
    bounds = [
      dragState.start[0] + dy * latPx,
      dragState.start[1] - dx * lngPx,
      dragState.start[2] + dy * latPx,
      dragState.start[3] - dx * lngPx
    ];
    render();
  });
  window.addEventListener('pointerup', function(){
    if (!dragState) return;
    var didMove = dragState.moved;
    dragState = null;
    canvas.classList.remove('is-dragging');
    if (didMove) {
      shouldAutoFit = false;
      loadMap();
    }
  });
  document.querySelectorAll('#hz-presets button').forEach(function(btn){
    btn.addEventListener('click', function(){
      document.querySelectorAll('#hz-presets button').forEach(function(b){ b.className = 'hz-btn-sec'; });
      this.className = 'hz-btn-primary';
      shouldAutoFit = this.getAttribute('data-autofit') === '1';
      bounds = this.getAttribute('data-bounds').split(',').map(Number);
      loadMap();
    });
  });
  document.querySelectorAll('#hz-poi-buttons button').forEach(function(btn){
    btn.addEventListener('click', function(){
      document.querySelectorAll('#hz-poi-buttons button').forEach(function(b){ b.className = 'hz-btn-sec'; });
      this.className = 'hz-btn-primary';
      poi = { lat: Number(this.getAttribute('data-lat')), lng: Number(this.getAttribute('data-lng')), nome: this.getAttribute('data-name') };
      shouldAutoFit = true;
      loadMap();
    });
  });
  loadMap();
})();
</script>
<?php
    hz_render_footer($env, $brokerCtx, $mapLlm);
}
