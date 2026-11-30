import type { BrokerResolution, Corretor } from './types';

export const BROKER_COOKIE_TTL_SECONDS = 15 * 24 * 60 * 60; // 1.296.000s (15 dias)
export const BROKER_COOKIE_TTL_MS = BROKER_COOKIE_TTL_SECONDS * 1000;
export const BROKER_COOKIE_NAME = 'hz_broker_15d';

export interface StoredBrokerCookie {
  creci: string;
  origem: 'creci_url' | 'corretor_avulso';
  expiresAtMs: number;
}

export function normalizeCreci(raw: string | null | undefined): string | null {
  if (!raw) return null;
  let cleaned = raw.replace(/[^a-zA-Z0-9]/g, '').toUpperCase();
  cleaned = cleaned.replace(/^CRECI(SP|RJ|MG|PR|SC|RS|BA|DF)?/, '');
  return cleaned.length >= 4 ? cleaned : null;
}

export function resolveBrokerAttribution(params: {
  creciParam?: string | null;
  cookie?: StoredBrokerCookie | null;
  corretores: Corretor[];
  nowMs?: number;
  avulsoPicker?: (pool: Corretor[]) => Corretor;
}): BrokerResolution {
  const nowMs = params.nowMs ?? Date.now();
  const ativos = params.corretores.filter((c) => c.ativo);

  const requestedCreci = normalizeCreci(params.creciParam);
  if (requestedCreci) {
    const found = ativos.find((c) => c.creciNormalizado === requestedCreci);
    if (found) {
      const expiresAtMs = nowMs + BROKER_COOKIE_TTL_MS;
      return {
        corretor: found,
        origem: 'creci_url',
        expiresAtMs,
        diasRestantes: 15,
      };
    }
  }

  if (params.cookie && params.cookie.expiresAtMs > nowMs) {
    const cookieCreci = normalizeCreci(params.cookie.creci);
    if (cookieCreci) {
      const found = ativos.find((c) => c.creciNormalizado === cookieCreci);
      if (found) {
        const remainingMs = Math.max(0, params.cookie.expiresAtMs - nowMs);
        return {
          corretor: found,
          origem: 'cookie_15d',
          expiresAtMs: params.cookie.expiresAtMs,
          diasRestantes: Math.max(1, Math.ceil(remainingMs / (24 * 60 * 60 * 1000))),
        };
      }
    }
  }

  const avulsoPool = ativos.filter((c) => c.isAvulso);
  const fallbackPool = avulsoPool.length > 0 ? avulsoPool : ativos;
  if (fallbackPool.length === 0) {
    throw new Error('Nenhum corretor ativo disponível para atribuição.');
  }

  const picked = params.avulsoPicker ? params.avulsoPicker(fallbackPool) : fallbackPool[0];
  return {
    corretor: picked,
    origem: 'corretor_avulso',
    expiresAtMs: nowMs + BROKER_COOKIE_TTL_MS,
    diasRestantes: 15,
  };
}

/**
 * Gera link exclusivo de WhatsApp com contexto do imóvel e CRECI.
 * Regra obrigatória: NUNCA retornar esquema tel: ou botão "Ligar Agora".
 */
export function buildBrokerWhatsappUrl(
  corretor: Corretor,
  imovelTitulo: string,
  canonicalUrl: string
): string {
  const digits = corretor.whatsappE164.replace(/\D/g, '');
  const message = `Olá ${corretor.nome} (${corretor.creciExibicao}), gostaria de receber a tabela e agendar visita para o ${imovelTitulo} (${canonicalUrl}).`;
  return `https://wa.me/${digits}?text=${encodeURIComponent(message)}`;
}
