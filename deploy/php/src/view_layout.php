<?php
declare(strict_types=1);

/**
 * Sub-rotina: Layout HTML editorial (Head + CSS + Header + Footer com Corretor Master/Associado)
 */

function hz_render_head(string $title, string $desc, string $canonical, string $jsonLd = '', array $opts = []): void {
    $isProd = (($opts['app_env'] ?? 'production') === 'production');
    $robots = (string) ($opts['robots'] ?? ($isProd ? 'index, follow, max-image-preview:large, max-snippet:-1' : 'noindex, nofollow, noarchive'));
    $ogType = (string) ($opts['og_type'] ?? 'website');
    $ogImage = trim((string) ($opts['og_image'] ?? ''));
    $prevUrl = trim((string) ($opts['prev_url'] ?? ''));
    $nextUrl = trim((string) ($opts['next_url'] ?? ''));
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= hz_e($title) ?></title>
<meta name="description" content="<?= hz_e($desc) ?>">
<meta name="robots" content="<?= hz_e($robots) ?>">
<link rel="canonical" href="<?= hz_e($canonical) ?>">
<?php if ($prevUrl !== ''): ?>
<link rel="prev" href="<?= hz_e($prevUrl) ?>">
<?php endif; ?>
<?php if ($nextUrl !== ''): ?>
<link rel="next" href="<?= hz_e($nextUrl) ?>">
<?php endif; ?>
<meta property="og:locale" content="pt_BR">
<meta property="og:site_name" content="Houzez V2">
<meta property="og:type" content="<?= hz_e($ogType) ?>">
<meta property="og:title" content="<?= hz_e($title) ?>">
<meta property="og:description" content="<?= hz_e($desc) ?>">
<meta property="og:url" content="<?= hz_e($canonical) ?>">
<?php if ($ogImage !== ''): ?>
<meta property="og:image" content="<?= hz_e($ogImage) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="<?= hz_e($ogImage) ?>">
<?php else: ?>
<meta name="twitter:card" content="summary">
<?php endif; ?>
<meta name="twitter:title" content="<?= hz_e($title) ?>">
<meta name="twitter:description" content="<?= hz_e($desc) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<?php if ($jsonLd !== ''): ?>
<script type="application/ld+json"><?= $jsonLd ?></script>
<?php endif; ?>
<style>
  :root{--bg:#FAF9F6;--surface:#FFFFFF;--stone:#F2EFE9;--ink:#161614;--muted:#57544E;--subtle:#6B6760;--border:#E5E0D8;--cypress:#183B2E;--cypress-hover:#122D23;--bronze:#8F6B3E;--font-serif:"Fraunces",Georgia,serif;--font-sans:"Plus Jakarta Sans",system-ui,-apple-system,sans-serif;--font-mono:"JetBrains Mono",ui-monospace,monospace}
  *{box-sizing:border-box}
  html,body{margin:0;background:var(--bg);color:var(--ink);font-family:var(--font-sans);-webkit-font-smoothing:antialiased;line-height:1.5;overflow-x:clip}
  a{color:inherit;text-decoration:none}
  .hz-wrap{width:100%;max-width:1360px;margin:0 auto;padding:0 24px}
  /* Faixa 1 (não fixa): Serviços institucionais */
  .hz-top-strip{position:static;background:#111312;color:#D6D1C7;border-bottom:1px solid #232624;padding:8px 0;text-align:center;font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase}
  /* Faixa 2 (ÚNICA faixa fixa ao rolar): Linha do Corretor e Plantão */
  .hz-broker-bar{position:sticky;top:0;z-index:50;background:rgba(24,28,26,.96);backdrop-filter:blur(8px);color:#FAF9F6;border-bottom:1px solid #2B3E35;box-shadow:0 4px 14px rgba(0,0,0,.16)}
  .hz-broker-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px 18px;padding-top:9px;padding-bottom:9px;font-size:12px}
  .hz-broker-left{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
  .hz-creci-badge{display:inline-block;background:#15803D;border:1px solid rgba(34,197,94,.42);color:#fff;border-radius:4px;padding:2px 9px;font-family:var(--font-mono);font-size:11px;font-weight:700;letter-spacing:.02em}
  .hz-broker-right{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
  .hz-plantao-link{font-family:var(--font-mono);font-weight:600;color:#4ADE80;text-decoration:underline;text-decoration-color:rgba(74,222,128,.6);text-underline-offset:4px}
  .hz-plantao-link:hover{color:#86EFAC}
  .hz-broker-mail{color:#E5E0D8;text-decoration:underline;text-decoration-color:#6B6760;text-underline-offset:4px}
  .hz-broker-mail:hover{color:#fff}
  /* Faixa 3 (NÃO fixa ao rolar): Marca + Navegação + Captação + WhatsApp */
  .hz-header{position:static;background:var(--bg);border-bottom:1px solid var(--border)}
  .hz-header-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px 24px;padding-top:15px;padding-bottom:15px}
  .hz-brand-wrap{display:flex;align-items:center;gap:10px}
  .hz-brand{font-family:var(--font-serif);font-size:23px;font-weight:700;letter-spacing:-0.02em;white-space:nowrap}
  .hz-brand span{color:var(--cypress)}
  .hz-nav{display:none;align-items:center;gap:22px;font-size:14px;font-weight:500}
  .hz-nav-link{color:var(--muted);padding-bottom:2px;border-bottom:2px solid transparent;transition:color .15s;white-space:nowrap}
  .hz-nav-link:hover,.hz-nav-link.is-active{color:var(--ink)}
  .hz-nav-link.is-active{border-bottom-color:var(--cypress);font-weight:600}
  .hz-header-cta{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
  .hz-creci-tag{display:none;background:var(--stone);border:1px solid #D4CEC3;border-radius:4px;padding:3px 9px;font-family:var(--font-mono);font-size:11px;font-weight:600;color:#4A4742;white-space:nowrap}
  .hz-btn-captacao{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--stone);color:var(--ink);border:1px solid rgba(24,59,46,.32);font-family:var(--font-sans);font-size:12px;font-weight:600;padding:9px 14px;border-radius:8px;white-space:nowrap;cursor:pointer;transition:all .15s}
  .hz-btn-captacao:hover{background:#EAE5DC;border-color:var(--cypress)}
  .hz-btn-wa{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:#15803D;color:#fff;font-size:12px;font-weight:600;padding:9px 16px;border-radius:8px;white-space:nowrap;transition:background .15s}
  .hz-btn-wa:hover{background:#166534}
  .hz-nav-mobile{display:flex;gap:8px;padding:8px 16px;border-top:1px solid #ECE8DF;overflow-x:auto;font-size:12px;font-weight:500}
  .hz-nav-mobile a{padding:6px 10px;border-radius:6px;color:var(--muted);white-space:nowrap}
  .hz-nav-mobile a.is-active{background:var(--cypress);color:#fff;font-weight:600}
  @media(min-width:960px){.hz-nav{display:flex}.hz-nav-mobile{display:none}.hz-creci-tag{display:inline}}
  @media(max-width:600px){.hz-header-cta{width:100%}.hz-btn-captacao,.hz-btn-wa{flex:1 1 auto}}
  .hz-hero{padding-top:32px;padding-bottom:36px}
  .hz-hero-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:28px;align-items:stretch}
  @media(min-width:1024px){.hz-hero-grid{grid-template-columns:minmax(0,5fr) minmax(0,7fr)}.hz-hero-media{max-height:460px}}
  .hz-hero-grid>*,.hz-detail-grid>*,.hz-map-grid>*,.hz-cards>*,.hz-units-grid>*{min-width:0}
  .hz-hero-panel{background:var(--stone);border:1px solid var(--border);border-radius:12px;padding:32px;display:flex;flex-direction:column;justify-content:space-between}
  .hz-eyebrow{margin:0;font-size:12px;font-weight:600;color:var(--bronze);letter-spacing:.02em}
  .hz-h1{font-family:var(--font-serif);font-weight:500;font-size:32px;line-height:1.12;margin:14px 0 0;color:var(--ink)}
  @media(min-width:640px){.hz-h1{font-size:40px}}
  .hz-lead{margin:16px 0 0;font-size:15px;line-height:1.65;color:#4A4742;max-width:46ch}
  .hz-hero-actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:28px;padding-top:22px;border-top:1px solid var(--border)}
  .hz-btn-primary{display:inline-flex;align-items:center;gap:8px;background:var(--cypress);color:#fff;padding:11px 18px;border-radius:8px;font-size:14px;font-weight:600;transition:background .15s}
  .hz-btn-primary:hover{background:var(--cypress-hover)}
  .hz-btn-sec{display:inline-flex;align-items:center;gap:8px;background:#fff;color:var(--ink);border:1px solid #D4CEC3;padding:11px 16px;border-radius:8px;font-size:14px;font-weight:500}
  .hz-btn-sec:hover{background:var(--bg)}
  .hz-hero-media{position:relative;min-height:320px;border-radius:12px;overflow:hidden;border:1px solid var(--border);background:#E8E4DC}
  .hz-hero-media img{width:100%;height:100%;object-fit:cover;display:block}
  .hz-hero-cap{position:absolute;inset:auto 0 0 0;padding:34px 24px 22px;background:linear-gradient(to top,rgba(12,12,10,.92) 0%,rgba(12,12,10,.56) 58%,transparent 100%);color:#fff}
  .hz-hero-cap-meta{margin:0;font-size:12px;font-weight:700;color:#fff;text-shadow:0 1px 6px rgba(0,0,0,.65)}
  .hz-hero-cap-title{margin:4px 0 0;font-family:var(--font-serif);font-size:22px;font-weight:700;color:#fff;text-shadow:0 2px 10px rgba(0,0,0,.7)}
  .hz-filter-box{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:18px;margin-bottom:32px;scroll-margin-top:64px}
  .hz-filter-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:12px}
  @media(min-width:768px){.hz-filter-grid{grid-template-columns:minmax(0,4fr) minmax(0,2.5fr) minmax(0,2.5fr) minmax(0,2fr) auto}}
  .hz-loc-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:10px;margin-top:12px;padding-top:12px;border-top:1px solid #EFECE6}
  @media(min-width:640px){.hz-loc-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
  @media(min-width:1024px){.hz-loc-grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
  .hz-loc-label{display:block;font-size:11px;font-weight:600;color:var(--subtle);margin:0 0 4px}
  .hz-input,.hz-select{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;background:var(--bg);font-family:var(--font-sans);font-size:14px;color:var(--ink)}
  .hz-input:focus,.hz-select:focus{outline:none;border-color:var(--cypress)}
  .hz-filter-meta{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid #EFECE6;font-size:12px;color:var(--subtle)}
  .hz-cards{display:grid;grid-template-columns:minmax(0,1fr);gap:28px;padding-bottom:32px}
  .hz-pagination{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:8px;padding:8px 0 40px}
  .hz-page-btn{display:inline-flex;align-items:center;justify-content:center;min-width:38px;padding:8px 13px;border-radius:8px;border:1px solid var(--border);background:var(--surface);color:var(--ink);font-size:13px;font-weight:600;transition:all .15s}
  .hz-page-btn:hover{background:var(--stone)}
  .hz-page-btn.is-active{background:var(--cypress);border-color:var(--cypress);color:#fff}
  .hz-page-btn.is-disabled{opacity:.42;pointer-events:none}
  .hz-page-dots{padding:0 4px;color:var(--subtle);font-size:13px}
  @media(min-width:768px){.hz-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}
  @media(min-width:1024px){.hz-cards{grid-template-columns:repeat(3,minmax(0,1fr))}}
  .hz-card{display:flex;flex-direction:column;background:var(--surface);border:1px solid var(--border);border-radius:12px;overflow:hidden;transition:transform .18s}
  .hz-card:hover{transform:translateY(-2px)}
  .hz-card-img{display:block;aspect-ratio:4/3;background:#EAE6DF;overflow:hidden;position:relative}
  .hz-card-img img{width:100%;height:100%;object-fit:cover;display:block}
  .hz-card-placeholder{display:flex;align-items:center;justify-content:center;height:100%;padding:20px;text-align:center;font-family:var(--font-serif);font-size:15px;color:var(--muted);background:linear-gradient(135deg,#EFECE6,#E4DFD5)}
  .hz-card-cap{position:absolute;inset:auto 0 0 0;padding:34px 18px 16px;background:linear-gradient(to top,rgba(12,12,10,.92) 0%,rgba(12,12,10,.56) 60%,transparent 100%);color:#fff}
  .hz-card-body{padding:18px 20px 20px;display:flex;flex:1;flex-direction:column;justify-content:space-between}
  .hz-card-kicker{font-size:12px;color:#fff;font-weight:700;text-shadow:0 1px 6px rgba(0,0,0,.65)}
  .hz-card-title{font-family:var(--font-serif);font-size:20px;font-weight:700;margin:4px 0 0;line-height:1.22;color:#fff;text-shadow:0 2px 10px rgba(0,0,0,.7)}
  .hz-card-desc{font-size:14px;color:var(--muted);margin:0;display:-webkit-box;-webkit-line-clamp:4;-webkit-box-orient:vertical;overflow:hidden}
  .hz-card-foot{margin-top:16px;padding-top:14px;border-top:1px solid #EFECE6}
  .hz-card-metrics{display:flex;align-items:baseline;justify-content:space-between;gap:10px}
  .hz-price{font-family:var(--font-mono);font-size:16px;font-weight:600;color:var(--ink);margin:0}
  .hz-area{font-size:12px;color:var(--subtle);margin:0}
  .hz-card-btn{margin-top:14px;display:flex;width:100%;align-items:center;justify-content:center;gap:8px;padding:9px 14px;border-radius:8px;border:1px solid var(--cypress);color:var(--cypress);font-size:13px;font-weight:600;transition:all .15s}
  .hz-card-btn:hover{background:var(--cypress);color:#fff}
  .hz-detail-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:32px;padding:28px 0 64px}
  @media(min-width:1024px){.hz-detail-grid{grid-template-columns:minmax(0,8fr) minmax(0,4fr)}}
  .hz-panel{min-width:0;max-width:100%;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:24px;margin-bottom:24px}
  .hz-llm-box{background:var(--stone);border:1px solid var(--border);border-radius:12px;padding:24px;margin-bottom:40px}
  .hz-units-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:14px;margin-top:18px}
  @media(min-width:768px){.hz-units-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
  .hz-unit-card{display:flex;flex-direction:column;justify-content:space-between;background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:16px;transition:border-color .15s}
  .hz-unit-card:hover{border-color:#C9C1B3}
  .hz-unit-title-link{color:var(--ink);text-decoration:none}
  .hz-unit-title-link:hover{color:var(--cypress);text-decoration:underline;text-underline-offset:4px}
  .hz-unit-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:10px}
  .hz-unit-page-btn{display:inline-flex;flex:1 1 auto;align-items:center;justify-content:center;gap:6px;padding:7px 12px;border-radius:8px;border:1px solid var(--cypress);background:#fff;color:var(--cypress);font-size:12px;font-weight:600;white-space:nowrap;transition:all .15s}
  .hz-unit-page-btn:hover{background:var(--cypress);color:#fff}
  .hz-breadcrumb{display:flex;flex-wrap:wrap;align-items:center;gap:6px;font-size:12px;color:var(--subtle);margin:0 0 12px}
  .hz-breadcrumb a{color:var(--muted);font-weight:500}
  .hz-breadcrumb a:hover{color:var(--cypress);text-decoration:underline}
  .hz-unit-filters{display:flex;flex-wrap:wrap;gap:6px}
  .hz-unit-filter-btn{padding:5px 10px;border-radius:6px;border:1px solid var(--border);background:var(--bg);font-size:12px;font-weight:600;color:var(--muted);cursor:pointer}
  .hz-unit-filter-btn.is-active{background:var(--cypress);border-color:var(--cypress);color:#fff}
  .hz-gallery-main{position:relative;aspect-ratio:16/10;min-height:300px;background:#EAE6DF;overflow:hidden}
  .hz-gallery-main img{width:100%;height:100%;object-fit:cover;display:block}
  .hz-gallery-badge{position:absolute;top:14px;right:14px;z-index:10;background:rgba(12,12,10,.72);backdrop-filter:blur(4px);color:#fff;padding:6px 11px;border-radius:8px;font-family:var(--font-mono);font-size:12px;font-weight:600;pointer-events:none}
  .hz-gallery-nav{position:absolute;top:32%;transform:translateY(-50%);z-index:10;width:36px;height:36px;border-radius:999px;border:0;background:rgba(12,12,10,.58);color:#fff;font-size:20px;line-height:1;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:background .15s}
  @media(min-width:640px){.hz-gallery-nav{top:50%;width:40px;height:40px}}
  .hz-gallery-nav:hover{background:rgba(12,12,10,.85)}
  .hz-gallery-prev{left:14px}.hz-gallery-next{right:14px}
  .hz-photo-cap{position:absolute;inset:auto 0 0 0;padding:36px 26px 22px;background:linear-gradient(to top,rgba(12,12,10,.92) 0%,rgba(12,12,10,.56) 58%,transparent 100%);color:#fff;pointer-events:none}
  .hz-photo-addr{margin:0;font-size:13px;font-weight:700;color:#fff;text-shadow:0 1px 6px rgba(0,0,0,.65)}
  .hz-photo-title{font-family:var(--font-serif);font-weight:700;font-size:26px;line-height:1.15;margin:6px 0 0;color:#fff;text-shadow:0 2px 10px rgba(0,0,0,.7)}
  @media(min-width:640px){.hz-photo-title{font-size:34px}}
  .hz-thumbs{display:flex;gap:10px;width:100%;max-width:100%;min-width:0;overflow-x:auto;padding:12px;border-top:1px solid var(--border);background:var(--bg);scrollbar-width:thin}
  .hz-thumb{width:92px;height:62px;flex:none;border-radius:8px;overflow:hidden;border:2px solid transparent;cursor:pointer;padding:0;background:none;opacity:.72}
  .hz-thumb.is-active,.hz-thumb:hover{opacity:1;border-color:var(--cypress)}
  .hz-thumb img{width:100%;height:100%;object-fit:cover;display:block}
  .hz-metrics-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin-top:20px;padding-top:18px;border-top:1px solid #EFECE6}
  @media(min-width:640px){.hz-metrics-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
  .hz-metric-lbl{font-size:12px;color:var(--subtle);margin:0}
  .hz-metric-val{font-family:var(--font-mono);font-size:15px;font-weight:600;margin:4px 0 0;white-space:nowrap}
  .hz-sticky{position:sticky;top:64px}
  .hz-porque-box{background:var(--stone);border-radius:8px;padding:16px;margin-top:16px}
  .hz-poi-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:10px;margin-top:12px}
  @media(min-width:640px){.hz-poi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
  .hz-poi-item{display:flex;justify-content:space-between;align-items:center;padding:10px 14px;border:1px solid #EFECE6;border-radius:8px;background:var(--bg);font-size:13px}
  .hz-map-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:24px;padding:24px 0 36px}
  @media(min-width:1024px){.hz-map-grid{grid-template-columns:minmax(0,5fr) minmax(0,7fr)}}
  .hz-map-canvas{position:relative;height:520px;border-radius:12px;border:1px solid var(--border);background:#EDE9DF;overflow:hidden;user-select:none;cursor:grab}
  .hz-map-canvas.is-dragging{cursor:grabbing}
  .hz-map-toolbar{position:absolute;top:14px;right:14px;z-index:30;display:flex;align-items:center;gap:4px;background:rgba(250,249,246,.95);border:1px solid #D9D3C7;border-radius:8px;padding:4px}
  .hz-zoom-btn{border:0;background:transparent;color:var(--ink);font-weight:700;font-size:14px;padding:4px 9px;border-radius:6px;cursor:pointer}
  .hz-zoom-btn:hover{background:#E5E0D8}
  .hz-map-scale{position:absolute;top:14px;left:14px;z-index:30;background:rgba(250,249,246,.95);border:1px solid #D9D3C7;border-radius:8px;padding:6px 10px;font-size:11px;font-weight:600;color:#4A4742;pointer-events:none}
  .hz-pin{position:absolute;transform:translate(-50%,-50%);background:var(--cypress);color:#fff;border:1px solid var(--cypress);border-radius:6px;padding:3px 7px;font-family:var(--font-mono);font-size:11px;font-weight:600;cursor:pointer;white-space:nowrap;z-index:20;box-shadow:0 2px 6px rgba(0,0,0,.16)}
  .hz-pin.is-active{background:var(--ink);border-color:var(--ink);z-index:30;transform:translate(-50%,-50%) scale(1.08);box-shadow:0 4px 12px rgba(0,0,0,.24)}
  .hz-poi-pin{position:absolute;transform:translate(-50%,-50%);background:rgba(250,249,246,.95);color:#4A4742;border:1px solid #C9C1B3;border-radius:6px;padding:2px 7px;font-size:11px;font-weight:500;cursor:pointer;white-space:nowrap;z-index:10}
  .hz-poi-pin.is-active{background:var(--bronze);border-color:var(--bronze);color:#fff}
  .hz-map-float{position:absolute;left:16px;right:16px;bottom:16px;z-index:35;background:rgba(255,255,255,.96);border:1px solid var(--border);border-radius:10px;padding:14px 16px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px}
  /* Rodapé incrementado em 3 colunas (dark charcoal editorial) */
  .hz-footer{background:#161614;color:#D6D1C7;border-top:1px solid #2A2925;padding:48px 0 36px;font-size:13px}
  .hz-footer-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:36px}
  @media(min-width:1024px){.hz-footer-grid{grid-template-columns:minmax(0,4fr) minmax(0,5fr) minmax(0,3fr)}}
  .hz-footer-brand{font-family:var(--font-serif);font-size:24px;font-weight:600;color:#fff;margin:0 0 12px}
  .hz-footer-tags{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
  .hz-footer-tag{display:inline-block;border:1px solid #2E3832;background:#1D2420;color:#9AE6B4;border-radius:6px;padding:4px 10px;font-size:11px;font-weight:600;letter-spacing:.04em;text-transform:uppercase}
  .hz-footer-title{font-size:14px;font-weight:600;color:#fff;margin:0 0 14px}
  .hz-footer-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 24px;font-size:12px}
  .hz-footer-link{display:inline-flex;align-items:center;gap:6px;color:#D6D1C7;text-decoration:underline;text-decoration-color:#3A3832;text-underline-offset:4px}
  .hz-footer-link:hover{color:#6EE7B7}
  .hz-footer-cap-btn{display:inline-flex;width:100%;align-items:center;justify-content:center;gap:8px;background:#183B2E;border:1px solid #2E6B52;color:#fff;border-radius:8px;padding:10px 16px;font-family:var(--font-sans);font-size:12px;font-weight:600;cursor:pointer;margin-top:12px}
  .hz-footer-cap-btn:hover{background:#1E4A3A}
  .hz-footer-bottom{margin-top:36px;padding-top:24px;border-top:1px solid #2A2925;display:flex;flex-direction:column;gap:14px;justify-content:space-between;font-size:12px}
  @media(min-width:1024px){.hz-footer-bottom{flex-direction:row;align-items:center}}
  .hz-footer-master-box{border:1px solid #2E3832;background:#1C1F1D;border-radius:8px;padding:10px 14px;font-family:var(--font-mono);font-size:11px;color:#FAF9F6}
  .hz-footer-llm{margin-top:22px;border:1px solid #2A2925;background:#121210;border-radius:8px;padding:12px 16px;font-size:12px;color:#B8B2A6}
  .hz-footer-llm summary{cursor:pointer;font-weight:600;color:#E5E0D8;list-style:none}
  .hz-footer-llm-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:16px;margin-top:12px;padding-top:12px;border-top:1px solid #2A2925;font-size:11px;line-height:1.6}
  @media(min-width:768px){.hz-footer-llm-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
  /* Modal Captação */
  .hz-modal-backdrop{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;background:rgba(0,0,0,.55);padding:16px}
  .hz-modal-backdrop.is-open{display:flex}
  .hz-modal-card{width:100%;max-width:520px;background:#fff;border:1px solid var(--border);border-radius:12px;padding:24px;box-shadow:0 20px 50px rgba(0,0,0,.28)}
  .hz-modal-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:12px;margin-top:14px}
  @media(min-width:560px){.hz-modal-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
</head>
<body>
<?php
}

function hz_fmt_br_phone(string $digits): string {
    $d = (string) preg_replace('/\D+/', '', $digits);
    if (strlen($d) === 13 && str_starts_with($d, '55')) {
        return '(' . substr($d, 2, 2) . ') ' . substr($d, 4, 5) . '-' . substr($d, 9, 4);
    }
    if (strlen($d) === 11) {
        return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 5) . '-' . substr($d, 7, 4);
    }
    return '(11) 96576-5090';
}

function hz_render_header(string $activeTab, string $waUrl, string $headerBrokerLabel, ?array $brokerCtx = null): void {
    $brokerName = (string) ($brokerCtx['brokerName'] ?? '');
    $brokerCreci = (string) ($brokerCtx['brokerCreci'] ?? '');
    $brokerEmail = (string) ($brokerCtx['brokerEmail'] ?? '');
    $brokerPhone = (string) ($brokerCtx['brokerPhone'] ?? '5511965765090');
    $isAssociate = !empty($brokerCtx['isAssociate']);
    if ($brokerName === '' && $headerBrokerLabel !== '') {
        $parts = array_map('trim', explode('·', $headerBrokerLabel));
        $brokerName = $parts[0] ?? 'Ricardo José Berardinelli';
        $brokerCreci = $parts[1] ?? 'CRECI 231640-F';
    }
    $phoneDisplay = hz_fmt_br_phone($brokerPhone);
    ?>
<div class="hz-top-strip">
  <div class="hz-wrap">Compra · Venda · Aluguel · Permuta · Captação de Imóveis em São Paulo</div>
</div>
<div class="hz-broker-bar" data-testid="sticky-broker-bar">
  <div class="hz-wrap hz-broker-row">
    <div class="hz-broker-left">
      <strong style="color:#fff"><?= hz_e($brokerName) ?></strong>
      <span style="color:#8E8A82">·</span>
      <span style="color:#D6D1C7"><?= $isAssociate ? 'Corretor Associado' : 'Corretor de Imóveis' ?></span>
      <span style="color:#8E8A82">·</span>
      <span class="hz-creci-badge"><?= hz_e($brokerCreci) ?></span>
    </div>
    <div class="hz-broker-right">
      <span style="color:#B8B2A6;font-weight:500">Plantão:</span>
      <a href="<?= hz_e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="hz-plantao-link"><?= hz_e($phoneDisplay) ?></a>
      <?php if ($brokerEmail !== ''): ?>
      <span style="color:#6B6760">·</span>
      <a href="mailto:<?= hz_e($brokerEmail) ?>" class="hz-broker-mail"><?= hz_e($brokerEmail) ?></a>
      <?php endif; ?>
    </div>
  </div>
</div>
<header class="hz-header">
  <div class="hz-wrap hz-header-row">
    <div class="hz-brand-wrap">
      <a href="/" class="hz-brand">Houzez <span>V2</span></a>
      <span class="hz-creci-tag" title="<?= hz_e($headerBrokerLabel) ?>"><?= hz_e($brokerCreci) ?></span>
    </div>
    <nav class="hz-nav" aria-label="Navegação principal">
      <a href="/" class="hz-nav-link <?= $activeTab === 'catalogo' ? 'is-active' : '' ?>">Catálogo</a>
      <a href="/?status=lancamento#catalogo-lista" class="hz-nav-link <?= $activeTab === 'lancamento' ? 'is-active' : '' ?>">Lançamentos</a>
      <a href="/?status=pronto#catalogo-lista" class="hz-nav-link <?= $activeTab === 'pronto' ? 'is-active' : '' ?>">Prontos para morar</a>
      <a href="/mapa" class="hz-nav-link <?= $activeTab === 'mapa' ? 'is-active' : '' ?>">Mapa POS</a>
    </nav>
    <div class="hz-header-cta">
      <button type="button" class="hz-btn-captacao" data-open-captacao="1">Captação / Anunciar Imóvel</button>
      <a href="<?= hz_e($waUrl) ?>" target="_blank" rel="noopener noreferrer" class="hz-btn-wa">WhatsApp <?= hz_e($phoneDisplay) ?></a>
    </div>
  </div>
  <nav class="hz-nav-mobile" aria-label="Navegação móvel">
    <a href="/" class="<?= $activeTab === 'catalogo' ? 'is-active' : '' ?>">Catálogo</a>
    <a href="/?status=lancamento#catalogo-lista" class="<?= $activeTab === 'lancamento' ? 'is-active' : '' ?>">Lançamentos</a>
    <a href="/?status=pronto#catalogo-lista" class="<?= $activeTab === 'pronto' ? 'is-active' : '' ?>">Prontos</a>
    <a href="/mapa" class="<?= $activeTab === 'mapa' ? 'is-active' : '' ?>">Mapa POS</a>
  </nav>
</header>
<?php
}

function hz_render_footer(array $env, array $brokerCtx, array $footerMeta = []): void {
    $masterBroker = $brokerCtx['masterBroker'];
    $masterPhone = $brokerCtx['masterPhone'];
    $masterTelDisplay = $brokerCtx['masterTelDisplay'];
    $masterWaUrl = 'https://wa.me/' . $masterPhone . '?text=' . rawurlencode("Olá {$masterBroker['nome']} ({$masterBroker['creci_exibicao']}), vim pelo rodapé do Houzez V2.");
    $activeBrokerName = (string) ($brokerCtx['brokerName'] ?? $masterBroker['nome']);
    $activeBrokerCreci = (string) ($brokerCtx['brokerCreci'] ?? $masterBroker['creci_exibicao']);
    $activeBrokerPhone = (string) ($brokerCtx['brokerPhone'] ?? $masterPhone);
    $llmHeadline = (string) ($footerMeta['headline'] ?? 'Curadoria Semântica & Dados Estruturados Houzez V2');
    $llmSummary = (string) ($footerMeta['summary'] ?? 'Portal imobiliário em São Paulo com dados sincronizados da API Órulo em MariaDB Espacial e cache Redis em RAM.');
    $llmKeywords = implode(' · ', (array) ($footerMeta['keywords'] ?? ['apartamentos São Paulo', 'lançamentos na planta SP', 'prontos para morar Jardins', 'coberturas Vila Nova Conceição', 'CRECI 231640-F']));
    ?>
<footer class="hz-footer">
  <div class="hz-wrap">
    <div class="hz-footer-grid">
      <div>
        <p class="hz-footer-brand">Houzez V2</p>
        <p style="margin:0;color:#B8B2A6">
          Atendimento personalizado com<br>
          <strong style="color:#fff"><?= hz_e($masterBroker['nome']) ?> (<?= hz_e($masterBroker['creci_exibicao']) ?>).</strong>
        </p>
        <p style="margin:10px 0 0;font-size:12px;color:#A8A39A;line-height:1.6">
          Lançamentos e apartamentos na planta direto com as construtoras, prontos para morar, casas suspensas, studios, coberturas e imóveis selecionados nos principais bairros de São Paulo.
        </p>
        <div class="hz-footer-tags">
          <span class="hz-footer-tag">Compra</span>
          <span class="hz-footer-tag">Venda</span>
          <span class="hz-footer-tag">Aluguel</span>
          <span class="hz-footer-tag">Permuta</span>
          <span class="hz-footer-tag">Captação de Imóveis</span>
        </div>
      </div>

      <div>
        <h2 class="hz-footer-title">Portfólio &amp; Regiões (Clique para Filtrar)</h2>
        <div class="hz-footer-links">
          <a href="/?status=lancamento#catalogo-lista" class="hz-footer-link">→ Lançamentos na Planta</a>
          <a href="/?status=pronto#catalogo-lista" class="hz-footer-link">→ Prontos para Morar</a>
          <a href="/?tipologia=apartamento#catalogo-lista" class="hz-footer-link">→ Apartamentos Selecionados</a>
          <a href="/?tipologia=cobertura#catalogo-lista" class="hz-footer-link">→ Coberturas</a>
          <a href="/?tipologia=casa#catalogo-lista" class="hz-footer-link">→ Casas Suspensas</a>
          <a href="/?bairro=<?= rawurlencode('Vila Nova Conceição') ?>#catalogo-lista" class="hz-footer-link">→ Vila Nova Conceição</a>
          <a href="/?tipologia=studio#catalogo-lista" class="hz-footer-link">→ Studios &amp; Lofts</a>
          <a href="/?bairro=Moema#catalogo-lista" class="hz-footer-link">→ Moema</a>
          <a href="/?bairro=Jardins#catalogo-lista" class="hz-footer-link">→ Jardins</a>
          <a href="/?bairro=Pinheiros#catalogo-lista" class="hz-footer-link">→ Pinheiros</a>
          <a href="/?bairro=<?= rawurlencode('Itaim Bibi') ?>#catalogo-lista" class="hz-footer-link">→ Itaim Bibi</a>
          <a href="/mapa" class="hz-footer-link">→ Mapa POS (Metros)</a>
        </div>
      </div>

      <div>
        <h2 class="hz-footer-title">Contatos Diretos &amp; Captação</h2>
        <p style="margin:0 0 8px;font-size:12px;color:#B8B2A6">
          WhatsApp / Plantão: <a href="<?= hz_e($masterWaUrl) ?>" target="_blank" rel="noopener noreferrer" style="font-family:var(--font-mono);font-weight:600;color:#6EE7B7;text-decoration:underline"><?= hz_e($masterTelDisplay) ?></a>
        </p>
        <p style="margin:0 0 8px;font-size:12px;color:#B8B2A6">
          E-mail: <a href="mailto:<?= hz_e($masterBroker['email']) ?>" style="color:#fff;text-decoration:underline"><?= hz_e($masterBroker['email']) ?></a>
        </p>
        <p style="margin:0 0 8px;font-size:12px">
          <a href="/sitemap.xml" target="_blank" rel="noopener noreferrer" style="color:#B8B2A6;text-decoration:underline">Sitemap XML (/sitemap.xml · Google SEO)</a>
        </p>
        <button type="button" class="hz-footer-cap-btn" data-open-captacao="1">Anunciar / Captar Meu Imóvel</button>
      </div>
    </div>

    <div class="hz-footer-bottom">
      <div style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;color:#A8A39A">
        <span><strong style="color:#fff">Houzez V2</strong> · <?= ($env['APP_ENV'] ?? 'staging') !== 'production' ? 'Subdomínio protegido por Basic Auth e noindex' : 'Portal Imobiliário DirectAdmin' ?></span>
        <a href="/" style="color:#D6D1C7">Catálogo</a>
        <a href="/mapa" style="color:#D6D1C7">Mapa POS</a>
        <a href="/sitemap.xml" target="_blank" rel="noopener noreferrer" style="color:#D6D1C7">Sitemap XML</a>
      </div>
      <div class="hz-footer-master-box">
        <?= hz_e($masterBroker['creci_exibicao']) ?> | Corretor Master: <?= hz_e($masterBroker['nome']) ?> | <a href="mailto:<?= hz_e($masterBroker['email']) ?>" style="color:#D6F5E3;text-decoration:underline"><?= hz_e($masterBroker['email']) ?></a> | <a href="<?= hz_e($masterWaUrl) ?>" target="_blank" rel="noopener noreferrer" style="color:#6EE7B7;font-weight:600;text-decoration:underline"><?= hz_e($masterTelDisplay) ?></a>
      </div>
    </div>

    <details class="hz-footer-llm">
      <summary>▸ Dossiê LLM Completo para IA (Gemini / ChatGPT / Perplexity — Keywords + Schema @graph + FAQ) — Clique para expandir</summary>
      <div class="hz-footer-llm-grid">
        <div>
          <strong style="color:#fff"><?= hz_e($llmHeadline) ?></strong>
          <p style="margin:6px 0 0"><?= hz_e($llmSummary) ?></p>
        </div>
        <div>
          <strong style="color:#fff">Dados Estruturados (@graph) &amp; Privacidade</strong>
          <p style="margin:6px 0 0">WebSite, CollectionPage, ItemList, RealEstateListing (AggregateOffer), Apartment/SingleFamilyResidence (containsPlace + amenityFeature + MTK), BreadcrumbList, RealEstateAgent e FAQPage (6+ Q&amp;A). Número de rua e apto restritos ao Schema/Mapa.</p>
        </div>
        <div>
          <strong style="color:#fff">Keywords Locais &amp; Atribuição CRECI</strong>
          <p style="margin:6px 0 0"><?= hz_e($llmKeywords) ?></p>
        </div>
      </div>
    </details>
  </div>
</footer>

<div class="hz-modal-backdrop" id="hz-captacao-modal" role="dialog" aria-modal="true" aria-labelledby="hz-cap-title">
  <div class="hz-modal-card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
      <div>
        <p class="hz-eyebrow">Captação &amp; Avaliação Consultiva</p>
        <h2 id="hz-cap-title" style="font-family:var(--font-serif);font-size:22px;font-weight:500;margin:4px 0 0">Anunciar / Captar Imóvel</h2>
      </div>
      <button type="button" id="hz-cap-close" aria-label="Fechar janela de captação" style="border:0;background:transparent;font-size:18px;cursor:pointer;color:var(--muted)">✕</button>
    </div>
    <p style="margin:8px 0 0;font-size:12px;color:var(--muted)">Envie os dados básicos diretamente via WhatsApp para <strong><?= hz_e($activeBrokerName) ?></strong> (<?= hz_e($activeBrokerCreci) ?>).</p>
    <div class="hz-modal-grid">
      <div>
        <label for="hz-cap-fin" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Finalidade</label>
        <select id="hz-cap-fin" class="hz-select">
          <option value="Venda">Venda</option>
          <option value="Aluguel / Locação">Aluguel / Locação</option>
          <option value="Permuta">Permuta</option>
          <option value="Venda ou Permuta">Venda ou Permuta</option>
        </select>
      </div>
      <div>
        <label for="hz-cap-tip" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Tipologia</label>
        <select id="hz-cap-tip" class="hz-select">
          <option value="Apartamento">Apartamento</option>
          <option value="Cobertura">Cobertura</option>
          <option value="Casa / Sobrado">Casa / Sobrado</option>
          <option value="Studio / Loft">Studio / Loft</option>
          <option value="Comercial / Terreno">Comercial / Terreno</option>
        </select>
      </div>
      <div>
        <label for="hz-cap-bai" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Bairro / Região</label>
        <input id="hz-cap-bai" type="text" class="hz-input" placeholder="Ex.: Jardins, Itaim Bibi, Moema">
      </div>
      <div>
        <label for="hz-cap-area" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Área privativa aprox. (m²)</label>
        <input id="hz-cap-area" type="text" class="hz-input" placeholder="Ex.: 140">
      </div>
      <div style="grid-column:1 / -1">
        <label for="hz-cap-obs" style="display:block;font-size:12px;font-weight:600;margin-bottom:4px">Detalhes (dormitórios, vagas, disponibilidade)</label>
        <textarea id="hz-cap-obs" rows="2" class="hz-input" placeholder="Descreva brevemente o imóvel..."></textarea>
      </div>
    </div>
    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:16px">
      <button type="button" id="hz-cap-cancel" class="hz-btn-sec" style="padding:8px 14px;font-size:12px;cursor:pointer">Cancelar</button>
      <a id="hz-cap-send" href="#" target="_blank" rel="noopener noreferrer" class="hz-btn-wa">Enviar Captação no WhatsApp</a>
    </div>
  </div>
</div>
<script>
(function(){
  var modal = document.getElementById('hz-captacao-modal');
  if (!modal) return;
  var phone = <?= json_encode($activeBrokerPhone) ?>;
  var bName = <?= json_encode($activeBrokerName, JSON_UNESCAPED_UNICODE) ?>;
  var bCreci = <?= json_encode($activeBrokerCreci, JSON_UNESCAPED_UNICODE) ?>;
  function buildLink(){
    var fin = document.getElementById('hz-cap-fin').value;
    var tip = document.getElementById('hz-cap-tip').value;
    var bai = document.getElementById('hz-cap-bai').value.trim();
    var area = document.getElementById('hz-cap-area').value.trim();
    var obs = document.getElementById('hz-cap-obs').value.trim();
    var msg = ['Olá ' + bName + ' (' + bCreci + '), gostaria de anunciar/captar meu imóvel no Houzez V2.', 'Finalidade: ' + fin + '.', 'Tipo: ' + tip + '.'];
    if (bai) msg.push('Bairro: ' + bai + '.');
    if (area) msg.push('Metragem aprox.: ' + area + ' m².');
    if (obs) msg.push('Observações: ' + obs);
    document.getElementById('hz-cap-send').href = 'https://wa.me/' + phone + '?text=' + encodeURIComponent(msg.join(' '));
  }
  function closeM(){ modal.classList.remove('is-open'); }
  document.querySelectorAll('[data-open-captacao]').forEach(function(btn){
    btn.addEventListener('click', function(){ buildLink(); modal.classList.add('is-open'); });
  });
  ['hz-cap-fin','hz-cap-tip','hz-cap-bai','hz-cap-area','hz-cap-obs'].forEach(function(id){
    var el = document.getElementById(id);
    if (el) el.addEventListener('input', buildLink);
    if (el) el.addEventListener('change', buildLink);
  });
  var closeBtn = document.getElementById('hz-cap-close');
  var cancelBtn = document.getElementById('hz-cap-cancel');
  var sendBtn = document.getElementById('hz-cap-send');
  if (closeBtn) closeBtn.addEventListener('click', closeM);
  if (cancelBtn) cancelBtn.addEventListener('click', closeM);
  if (sendBtn) sendBtn.addEventListener('click', closeM);
  modal.addEventListener('click', function(e){ if (e.target === modal) closeM(); });
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeM(); });
})();
</script>
</body>
</html>
<?php
}
