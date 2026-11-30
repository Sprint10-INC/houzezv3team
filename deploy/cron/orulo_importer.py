#!/usr/bin/env python3
"""
Importador Órulo API v2 -> MariaDB 10.11.19 + Invalidação/Warmup Redis
Projetado para DirectAdmin CloudLinux (Python 3.9.25, 3 GB RAM, 5 MB/s I/O):
  - Lock distribuído no Redis (impede execuções sobrepostas do Cron)
  - Token OAuth2 Órulo cacheado no Redis
  - Retries exponenciais em 429/5xx via urllib3.Retry
  - Comparação por SHA-256 (conteudo_hash): só escreve no MariaDB se houve alteração real
  - Upsert atômico com ON DUPLICATE KEY UPDATE e POINT(lng, lat) espacial
  - gc.collect() por lote para manter consumo de RAM abaixo de 120 MB
"""

import argparse
import gc
import hashlib
import json
import logging
import os
import re
import sys
import time
import unicodedata
from datetime import datetime, timedelta
from typing import Any, Dict, List, Optional, Tuple

import pymysql
import redis
import requests
from dotenv import load_dotenv
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry

load_dotenv(override=True)

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S",
)
log = logging.getLogger("orulo_importer")

ORULO_BASE_URL = os.getenv("ORULO_API_URL", "https://www.orulo.com.br/api/v2")
ORULO_TOKEN_URL = os.getenv("ORULO_TOKEN_URL", "https://www.orulo.com.br/oauth/token")
ORULO_CLIENT_ID = os.getenv("ORULO_CLIENT_ID", "")
ORULO_CLIENT_SECRET = os.getenv("ORULO_CLIENT_SECRET", "")

DB_HOST = os.getenv("DB_HOST", "localhost")
DB_PORT = int(os.getenv("DB_PORT", "3306"))
DB_SOCKET = os.getenv("DB_SOCKET", "/var/lib/mysql/mysql.sock")
DB_NAME = os.getenv("DB_NAME", "houzez_v2")
DB_USER = os.getenv("DB_USER", "houzez_user")
DB_PASS = os.getenv("DB_PASS", "")

REDIS_SOCKET = os.getenv("REDIS_SOCKET", "")
REDIS_HOST = os.getenv("REDIS_HOST", "127.0.0.1")
REDIS_PORT = int(os.getenv("REDIS_PORT", "6379"))
REDIS_DB = int(os.getenv("REDIS_DB", "0"))
REDIS_PASSWORD = os.getenv("REDIS_PASSWORD") or None

LOCK_KEY = "hz:cron:orulo:lock"
TOKEN_KEY = "hz:orulo:oauth_token"
LAST_SYNC_KEY = "hz:cron:orulo:last_sync"


def make_http_session() -> requests.Session:
    session = requests.Session()
    retry = Retry(
        total=5,
        backoff_factor=1.5,
        status_forcelist=[429, 500, 502, 503, 504],
        allowed_methods=["GET", "POST"],
        respect_retry_after_header=True,
    )
    adapter = HTTPAdapter(max_retries=retry, pool_connections=4, pool_maxsize=4)
    session.mount("https://", adapter)
    session.headers.update({"Accept": "application/json", "User-Agent": "HouzezV2-Importer/2.0"})
    return session


def get_redis_client() -> redis.Redis:
    if REDIS_SOCKET and os.path.exists(REDIS_SOCKET):
        return redis.Redis(unix_socket_path=REDIS_SOCKET, db=REDIS_DB, password=REDIS_PASSWORD, decode_responses=True)
    return redis.Redis(host=REDIS_HOST, port=REDIS_PORT, db=REDIS_DB, password=REDIS_PASSWORD, decode_responses=True)


def get_db_connection() -> pymysql.connections.Connection:
    kwargs: Dict[str, Any] = {
        "user": DB_USER,
        "password": DB_PASS,
        "database": DB_NAME,
        "charset": "utf8mb4",
        "autocommit": False,
        "cursorclass": pymysql.cursors.DictCursor,
    }
    if DB_SOCKET and os.path.exists(DB_SOCKET):
        kwargs["unix_socket"] = DB_SOCKET
    else:
        kwargs["host"] = DB_HOST
        kwargs["port"] = DB_PORT
    return pymysql.connect(**kwargs)


def slugify(value: str) -> str:
    norm = unicodedata.normalize("NFKD", value).encode("ascii", "ignore").decode("ascii")
    cleaned = re.sub(r"[^a-zA-Z0-9]+", "-", norm.lower()).strip("-")
    return cleaned[:170] or "imovel"


def get_orulo_token(session: requests.Session, r: redis.Redis) -> str:
    cached = r.get(TOKEN_KEY)
    if cached:
        return cached

    if not ORULO_CLIENT_ID or not ORULO_CLIENT_SECRET:
        raise RuntimeError("ORULO_CLIENT_ID / ORULO_CLIENT_SECRET não configurados.")

    resp = session.post(
        ORULO_TOKEN_URL,
        data={
            "client_id": ORULO_CLIENT_ID,
            "client_secret": ORULO_CLIENT_SECRET,
            "grant_type": "client_credentials",
        },
        timeout=20,
    )
    resp.raise_for_status()
    data = resp.json()
    token = data["access_token"]
    ttl = max(60, int(data.get("expires_in", 3600)) - 120)
    r.setex(TOKEN_KEY, ttl, token)
    return token


def map_status(raw_status: str) -> str:
    s = (raw_status or "").lower()
    if "pronto" in s or "ready" in s:
        return "pronto"
    if "obra" in s or "constru" in s:
        return "em_construcao"
    return "lancamento"


def map_tipologia(raw_type: str) -> str:
    t = (raw_type or "").lower()
    if "cobertura" in t or "penthouse" in t:
        return "cobertura"
    if "casa" in t or "sobrado" in t:
        return "casa"
    if "studio" in t or "loft" in t:
        return "studio"
    if "comercial" in t or "sala" in t:
        return "comercial"
    return "apartamento"


def build_llm_and_cta(building: Dict[str, Any], bairro: str, cidade: str, dorms_min: int, area_min: float) -> Tuple[str, str, str, str, str]:
    nome = building.get("name", "Empreendimento")
    resumo = (
        f"{nome} em {bairro}, {cidade}: unidades a partir de {area_min:.0f} m² com {dorms_min}+ dormitórios. "
        f"Projeto selecionado para quem prioriza liquidez patrimonial, mobilidade urbana e insolação natural."
    )
    raw_feats = building.get("building_features") or []
    feats: List[str] = []
    for ft in raw_feats:
        if isinstance(ft, str) and ft.strip():
            feats.append(ft.strip())
        elif isinstance(ft, dict):
            fn = str(ft.get("name") or ft.get("title") or ft.get("label") or ft.get("description") or "").strip()
            if fn:
                feats.append(fn)
    blocos_llm = {
        "diferenciais": feats[:14] or [
            f"Localização estratégica em {bairro}",
            "Plantas inteligentes com foco em iluminação natural",
            "Áreas comuns equipadas e infraestrutura para veículos elétricos",
        ],
        "perfil_ideal": f"Compradores e investidores buscando imóveis em {bairro}, {cidade}, com alta demanda de locação e revenda.",
        "contexto_urbano": f"Inserido no eixo valorizado de {bairro}, próximo a eixos de mobilidade, serviços e áreas verdes.",
    }
    keywords = [
        f"apartamento à venda em {bairro}",
        f"lançamento imobiliário {bairro} {cidade}",
        f"imóvel {dorms_min} dormitórios {bairro}",
        f"{nome} {bairro}",
    ]
    faq = [
        {
            "pergunta": f"Qual a metragem e o perfil das unidades do {nome}?",
            "resposta": f"O {nome} oferece plantas a partir de {area_min:.0f} m² e configurações a partir de {dorms_min} dormitórios em {bairro}.",
        },
        {
            "pergunta": f"Como agendar uma visita ao {nome} em {bairro}?",
            "resposta": "O atendimento é realizado diretamente pelo WhatsApp com o consultor credenciado no CRECI responsável pelo seu atendimento.",
        },
    ]
    cta_porque = (
        f"Solicite a tabela atualizada pelo WhatsApp porque as unidades de {dorms_min} dormitórios "
        f"em {bairro} concentram a maior procura do empreendimento."
    )
    return (
        resumo,
        json.dumps(blocos_llm, ensure_ascii=False),
        json.dumps(keywords, ensure_ascii=False),
        json.dumps(faq, ensure_ascii=False),
        cta_porque,
    )


def extract_img_url(img: Any) -> Optional[str]:
    if isinstance(img, str) and img.startswith("http"):
        return img
    if isinstance(img, dict):
        for k in ("2000x1500", "1024x1024", "1000x1000", "original", "url", "520x280", "large", "medium", "200x140"):
            v = img.get(k)
            if isinstance(v, str) and v.startswith("http"):
                return v
            if isinstance(v, dict):
                nested = extract_img_url(v)
                if nested:
                    return nested
        for v in img.values():
            nested = extract_img_url(v)
            if nested:
                return nested
    if isinstance(img, list):
        for it in img:
            nested = extract_img_url(it)
            if nested:
                return nested
    return None


def normalize_building(
    b: Dict[str, Any],
    summary_b: Optional[Dict[str, Any]] = None,
    extra_images: Optional[List[Any]] = None,
) -> Optional[Dict[str, Any]]:
    addr = b.get("address") or {}
    lat = addr.get("latitude")
    lng = addr.get("longitude")
    if lat is None or lng is None:
        return None

    lat_f = float(lat)
    lng_f = float(lng)
    if not (-90 <= lat_f <= 90 and -180 <= lng_f <= 180):
        return None

    orulo_id = str(b["id"])
    nome = (b.get("name") or f"Empreendimento {orulo_id}").strip()
    cidade = (addr.get("city") or "São Paulo").strip()
    bairro = (addr.get("area") or addr.get("neighborhood") or "Centro").strip()
    estado = (addr.get("state") or "SP").strip()[:2].upper()
    slug = slugify(f"{nome}-{bairro}-{orulo_id}")

    min_price = float(b.get("min_price") or 0)
    max_price = float(b.get("max_price") or min_price)
    min_area = float(b.get("min_area") or 0)
    max_area = float(b.get("max_area") or min_area)
    dorms_min = int(b.get("min_bedrooms") or 1)
    dorms_max = int(b.get("max_bedrooms") or dorms_min)
    suites_min = int(b.get("min_suites") or 0)
    vagas_min = int(b.get("min_parking") or 0)

    resumo, blocos_llm_json, keywords_json, faq_json, cta_porque = build_llm_and_cta(
        b, bairro, cidade, dorms_min, min_area
    )

    candidate_entries: List[Tuple[str, str]] = []
    seen_urls = set()

    def add_url(u: Optional[str], tipo: str = "outro") -> None:
        if u and u not in seen_urls:
            seen_urls.add(u)
            candidate_entries.append((u, "fachada" if not candidate_entries and tipo == "outro" else tipo))

    add_url(extract_img_url(b.get("default_image")), "fachada")
    if summary_b:
        add_url(extract_img_url(summary_b.get("default_image")), "fachada")
    for img in (b.get("images") or []) + (extra_images or []):
        add_url(extract_img_url(img), "outro")
    for img in (b.get("mockups") or []):
        add_url(extract_img_url(img), "outro")
    for fp in (b.get("floor_plans") or []):
        add_url(extract_img_url(fp), "planta")

    fotos_norm = []
    for idx, (url_orig, tipo_foto) in enumerate(candidate_entries[:24]):
        foto_hash = hashlib.sha1(url_orig.encode("utf-8")).hexdigest()
        fotos_norm.append(
            {
                "hash": foto_hash,
                "url": url_orig[:510],
                "alt": f"{nome} em {bairro} — Foto {idx + 1}",
                "tipo": "fachada" if idx == 0 else tipo_foto,
                "ordem": idx,
                "is_capa": 1 if idx == 0 else 0,
            }
        )

    canonical_for_hash = {
        "nome": nome,
        "slug": slug,
        "status": map_status(b.get("status", "")),
        "tipologia": map_tipologia(b.get("type", "")),
        "preco_min": min_price,
        "preco_max": max_price,
        "area_min": min_area,
        "dorms_min": dorms_min,
        "lat": round(lat_f, 7),
        "lng": round(lng_f, 7),
        "fotos": [f["hash"] for f in fotos_norm],
    }
    conteudo_hash = hashlib.sha256(json.dumps(canonical_for_hash, sort_keys=True).encode("utf-8")).hexdigest()

    st_type = str(addr.get("street_type") or "").strip()
    st_name = str(addr.get("street") or addr.get("street_name") or addr.get("public_place") or "").strip()
    st_num = str(addr.get("number") or addr.get("street_number") or "").strip()
    logradouro_full = " ".join([p for p in (st_type, st_name) if p])
    if st_num and logradouro_full:
        logradouro_full = f"{logradouro_full}, {st_num}"
    elif st_num:
        logradouro_full = st_num

    return {
        "orulo_id": orulo_id,
        "slug": slug,
        "titulo": nome[:200],
        "subtitulo": f"{bairro} · {cidade}/{estado}"[:260],
        "status_obra": canonical_for_hash["status"],
        "tipologia": canonical_for_hash["tipologia"],
        "cidade": cidade[:100],
        "estado": estado,
        "bairro": bairro[:120],
        "logradouro": logradouro_full[:200],
        "cep": (addr.get("zip_code") or "")[:10],
        "preco_min": min_price,
        "preco_max": max_price,
        "area_min": min_area,
        "area_max": max_area,
        "dormitorios_min": dorms_min,
        "dormitorios_max": dorms_max,
        "suites_min": suites_min,
        "vagas_min": vagas_min,
        "entrega_prevista": str(b.get("opportunity", {}).get("launch_date") or "")[:32] or None,
        "latitude": lat_f,
        "longitude": lng_f,
        "resumo_llm": resumo,
        "blocos_llm_json": blocos_llm_json,
        "keywords_locais_json": keywords_json,
        "faq_json": faq_json,
        "cta_porque": cta_porque[:360],
        "orulo_updated_at": (b.get("updated_at") or "")[:19].replace("T", " ") or None,
        "conteudo_hash": conteudo_hash,
        "fotos": fotos_norm,
    }


def upsert_building(conn: pymysql.connections.Connection, item: Dict[str, Any], dry_run: bool) -> Tuple[str, Optional[int]]:
    with conn.cursor() as cur:
        cur.execute("SELECT id, conteudo_hash FROM hz_imoveis WHERE orulo_id = %s LIMIT 1", (item["orulo_id"],))
        existing = cur.fetchone()
        existing_photos = 0
        if existing:
            cur.execute("SELECT COUNT(*) AS c FROM hz_fotos WHERE imovel_id = %s", (existing["id"],))
            existing_photos = int((cur.fetchone() or {}).get("c") or 0)
        if existing and existing["conteudo_hash"] == item["conteudo_hash"] and existing_photos >= len(item["fotos"]):
            return ("skipped", existing["id"])

        if dry_run:
            return ("dry_run_upsert", existing["id"] if existing else None)

        point_wkt = f"POINT({item['longitude']} {item['latitude']})"
        sql = """
            INSERT INTO hz_imoveis (
                orulo_id, slug, titulo, subtitulo, status_obra, tipologia,
                cidade, estado, bairro, logradouro, cep,
                preco_min, preco_max, area_min, area_max,
                dormitorios_min, dormitorios_max, suites_min, vagas_min, entrega_prevista,
                latitude, longitude, coordenadas,
                resumo_llm, blocos_llm_json, keywords_locais_json, faq_json, cta_porque,
                orulo_updated_at, conteudo_hash, ativo
            ) VALUES (
                %s, %s, %s, %s, %s, %s,
                %s, %s, %s, %s, %s,
                %s, %s, %s, %s,
                %s, %s, %s, %s, %s,
                %s, %s, ST_GeomFromText(%s),
                %s, %s, %s, %s, %s,
                %s, %s, 1
            )
            ON DUPLICATE KEY UPDATE
                slug = VALUES(slug),
                titulo = VALUES(titulo),
                subtitulo = VALUES(subtitulo),
                status_obra = VALUES(status_obra),
                tipologia = VALUES(tipologia),
                cidade = VALUES(cidade),
                bairro = VALUES(bairro),
                logradouro = VALUES(logradouro),
                preco_min = VALUES(preco_min),
                preco_max = VALUES(preco_max),
                area_min = VALUES(area_min),
                area_max = VALUES(area_max),
                dormitorios_min = VALUES(dormitorios_min),
                dormitorios_max = VALUES(dormitorios_max),
                suites_min = VALUES(suites_min),
                vagas_min = VALUES(vagas_min),
                entrega_prevista = VALUES(entrega_prevista),
                latitude = VALUES(latitude),
                longitude = VALUES(longitude),
                coordenadas = VALUES(coordenadas),
                resumo_llm = VALUES(resumo_llm),
                blocos_llm_json = VALUES(blocos_llm_json),
                keywords_locais_json = VALUES(keywords_locais_json),
                faq_json = VALUES(faq_json),
                cta_porque = VALUES(cta_porque),
                orulo_updated_at = VALUES(orulo_updated_at),
                conteudo_hash = VALUES(conteudo_hash),
                ativo = 1,
                id = LAST_INSERT_ID(id)
        """
        cur.execute(
            sql,
            (
                item["orulo_id"], item["slug"], item["titulo"], item["subtitulo"], item["status_obra"], item["tipologia"],
                item["cidade"], item["estado"], item["bairro"], item["logradouro"], item["cep"],
                item["preco_min"], item["preco_max"], item["area_min"], item["area_max"],
                item["dormitorios_min"], item["dormitorios_max"], item["suites_min"], item["vagas_min"], item["entrega_prevista"],
                item["latitude"], item["longitude"], point_wkt,
                item["resumo_llm"], item["blocos_llm_json"], item["keywords_locais_json"], item["faq_json"], item["cta_porque"],
                item["orulo_updated_at"], item["conteudo_hash"],
            ),
        )
        imovel_id = cur.lastrowid

        for foto in item["fotos"]:
            cur.execute(
                """
                INSERT INTO hz_fotos (imovel_id, orulo_foto_hash, url_original, alt_text, tipo, ordem, is_capa)
                VALUES (%s, %s, %s, %s, %s, %s, %s)
                ON DUPLICATE KEY UPDATE
                    ordem = VALUES(ordem),
                    is_capa = VALUES(is_capa),
                    alt_text = VALUES(alt_text)
                """,
                (imovel_id, foto["hash"], foto["url"], foto["alt"], foto["tipo"], foto["ordem"], foto["is_capa"]),
            )
        conn.commit()
        return ("updated" if existing else "inserted", imovel_id)


def sync_redirects_to_redis(conn: pymysql.connections.Connection, r: redis.Redis) -> int:
    with conn.cursor() as cur:
        cur.execute("SELECT origem_path, destino_url FROM hz_redirects_301 WHERE ativo = 1")
        rows = cur.fetchall()
    if not rows:
        return 0
    pipe = r.pipeline()
    pipe.delete("hz:301")
    mapping = {row["origem_path"]: row["destino_url"] for row in rows}
    pipe.hset("hz:301", mapping=mapping)
    pipe.execute()
    return len(mapping)


def main() -> int:
    parser = argparse.ArgumentParser(description="Importador Órulo -> MariaDB + Redis (Houzez V2)")
    parser.add_argument("--delta", action="store_true", help="Importa apenas imóveis atualizados desde último sync")
    parser.add_argument("--full", action="store_true", help="Varre catálogo completo")
    parser.add_argument("--only-missing-photos", action="store_true", help="Sincroniza galerias de imóveis que ainda possuem <= 1 foto")
    parser.add_argument("--warm-cache", action="store_true", help="Invalida caches de busca afetados após sync")
    parser.add_argument("--sync-redirects", action="store_true", help="Recarrega Hash hz:301 no Redis")
    parser.add_argument("--dry-run", action="store_true", help="Simula sem gravar no MariaDB")
    parser.add_argument("--limit", type=int, default=0, help="Limita quantidade de imóveis nesta execução (0 = todos)")
    args = parser.parse_args()

    r = get_redis_client()
    if not r.set(LOCK_KEY, str(os.getpid()), nx=True, ex=1800):
        log.warning("Outro processo de importação já está em execução. Encerrando.")
        return 0

    conn = get_db_connection()
    session = make_http_session()
    stats = {"inserted": 0, "updated": 0, "skipped": 0, "errors": 0}

    try:
        if args.sync_redirects:
            total_301 = sync_redirects_to_redis(conn, r)
            log.info("Mapa 301 sincronizado no Redis: %d rotas.", total_301)

        token = get_orulo_token(session, r)
        session.headers["Authorization"] = f"Bearer {token}"

        if args.only_missing_photos:
            with conn.cursor() as cur:
                sql_pending = "SELECT id, orulo_id, slug, titulo FROM hz_imoveis WHERE ativo = 1 AND orulo_id NOT LIKE 'ORU-%' AND (SELECT COUNT(*) FROM hz_fotos f WHERE f.imovel_id = hz_imoveis.id) <= 1 ORDER BY id DESC"
                if args.limit:
                    sql_pending += f" LIMIT {int(args.limit)}"
                cur.execute(sql_pending)
                pending_rows = cur.fetchall() or []
            log.info("Backfill de fotos iniciado para %d imóveis com <=1 foto...", len(pending_rows))
            fixed_slugs: List[str] = []
            for idx_row, row in enumerate(pending_rows, start=1):
                try:
                    detail_resp = session.get(f"{ORULO_BASE_URL}/buildings/{row['orulo_id']}", timeout=20)
                    detail_resp.raise_for_status()
                    det_json = detail_resp.json()
                    extra_imgs = []
                    if not (det_json.get("images") or []):
                        ir = session.get(f"{ORULO_BASE_URL}/buildings/{row['orulo_id']}/images", params=[("dimensions[]", "2000x1500"), ("dimensions[]", "1024x1024"), ("dimensions[]", "520x280")], timeout=15)
                        if ir.ok:
                            idata = ir.json()
                            extra_imgs = idata.get("images") if isinstance(idata, dict) else (idata if isinstance(idata, list) else [])
                    norm_item = normalize_building(det_json, None, extra_imgs)
                    if norm_item and norm_item["fotos"] and not args.dry_run:
                        with conn.cursor() as cur:
                            for foto in norm_item["fotos"]:
                                cur.execute(
                                    "INSERT IGNORE INTO hz_fotos (imovel_id, orulo_foto_hash, url_original, alt_text, tipo, ordem, is_capa) VALUES (%s, %s, %s, %s, %s, %s, %s)",
                                    (row["id"], foto["hash"], foto["url"], foto["alt"], foto["tipo"], foto["ordem"], foto["is_capa"]),
                                )
                        conn.commit()
                        fixed_slugs.append(row["slug"])
                    log.info("[%d/%d] %s -> fotos: %d", idx_row, len(pending_rows), row["titulo"], len(norm_item["fotos"]) if norm_item else 0)
                    time.sleep(0.08)
                except Exception as exc:
                    conn.rollback()
                    log.error("Falha backfill fotos %s: %s", row.get("orulo_id"), exc)
            if fixed_slugs and not args.dry_run:
                for sl in fixed_slugs:
                    r.delete(f"hz:imovel:{sl}")
            return 0

        params: Dict[str, Any] = {"results_per_page": 25, "page": 1}
        if args.delta and not args.full:
            last_sync = r.get(LAST_SYNC_KEY)
            if last_sync:
                params["updated_after"] = last_sync
            else:
                params["updated_after"] = (datetime.utcnow() - timedelta(hours=6)).strftime("%Y-%m-%dT%H:%M:%SZ")

        changed_slugs: List[str] = []
        processed = 0
        while True:
            resp = session.get(f"{ORULO_BASE_URL}/buildings", params=params, timeout=25)
            resp.raise_for_status()
            payload = resp.json()
            buildings = payload.get("buildings") or []
            total_pages = int(payload.get("total_pages") or 1)
            log.info("Página %d/%d (%d empreendimentos nesta página)...", params["page"], total_pages, len(buildings))
            if not buildings:
                break

            for raw_b in buildings:
                if args.limit and processed >= args.limit:
                    break
                try:
                    detail_resp = session.get(f"{ORULO_BASE_URL}/buildings/{raw_b['id']}", timeout=20)
                    detail_resp.raise_for_status()
                    detail_json = detail_resp.json()
                    extra_imgs = []
                    if not (detail_json.get("images") or []):
                        try:
                            ir = session.get(f"{ORULO_BASE_URL}/buildings/{raw_b['id']}/images", params=[("dimensions[]", "2000x1500"), ("dimensions[]", "1024x1024"), ("dimensions[]", "520x280")], timeout=15)
                            if ir.ok:
                                idata = ir.json()
                                extra_imgs = idata.get("images") if isinstance(idata, dict) else (idata if isinstance(idata, list) else [])
                        except Exception:
                            extra_imgs = []
                    item = normalize_building(detail_json, raw_b, extra_imgs)
                    if not item:
                        stats["skipped"] += 1
                        continue
                    action, _ = upsert_building(conn, item, args.dry_run)
                    stats[action if action in stats else "updated"] += 1
                    processed += 1
                    log.info("[%d] %s (%s) -> %s (fotos: %d)", processed, item["titulo"], item["bairro"], action, len(item["fotos"]))
                    if action in ("inserted", "updated"):
                        changed_slugs.append(item["slug"])
                    time.sleep(0.15)  # Rate limit gentil para Órulo + I/O 5 MB/s
                except Exception as exc:
                    conn.rollback()
                    stats["errors"] += 1
                    log.error("Falha ao processar imóvel %s: %s", raw_b.get("id"), exc)

            if (args.limit and processed >= args.limit) or params["page"] >= total_pages:
                break
            params["page"] += 1
            gc.collect()

        if changed_slugs and args.warm_cache and not args.dry_run:
            pipe = r.pipeline()
            for slug in changed_slugs:
                pipe.delete(f"hz:imovel:{slug}")
            for key in r.scan_iter(match="hz:busca:*", count=200):
                pipe.delete(key)
            pipe.execute()
            log.info("Redis invalidado para %d imóveis alterados.", len(changed_slugs))

        if not args.dry_run:
            r.set(LAST_SYNC_KEY, datetime.utcnow().strftime("%Y-%m-%dT%H:%M:%SZ"))

        log.info("Sync Órulo finalizado: %s", stats)
        return 0
    finally:
        r.delete(LOCK_KEY)
        conn.close()


if __name__ == "__main__":
    sys.exit(main())
