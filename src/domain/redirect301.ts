import type { RedirectRule } from './types';

export interface RedirectResolution {
  matched: boolean;
  statusCode: 301 | 200;
  targetUrl: string;
  layer: 'litespeed_htaccess' | 'redis_hash_hz301' | 'direct_v2';
  normalizedPath: string;
}

export function normalizeLegacyPath(rawUrlOrPath: string): string {
  const withoutDomain = rawUrlOrPath.replace(/^https?:\/\/[^/]+/i, '');
  const [pathOnly] = withoutDomain.split(/[?#]/);
  const trimmed = pathOnly.replace(/\/+$/, '');
  return trimmed.startsWith('/') ? trimmed || '/' : `/${trimmed}`;
}

export function resolve301Redirect(
  rawUrlOrPath: string,
  redisRules: RedirectRule[]
): RedirectResolution {
  const normalizedPath = normalizeLegacyPath(rawUrlOrPath);

  // 1. Camada de borda: regras estruturais do LiteSpeed (.htaccess)
  const propertyMatch = normalizedPath.match(/^\/property\/([a-zA-Z0-9-]+)$/i);
  if (propertyMatch) {
    return {
      matched: true,
      statusCode: 301,
      targetUrl: `/imovel/${propertyMatch[1].toLowerCase()}`,
      layer: 'litespeed_htaccess',
      normalizedPath,
    };
  }

  const cityMatch = normalizedPath.match(/^\/property-city\/([a-zA-Z0-9-]+)$/i);
  if (cityMatch) {
    return {
      matched: true,
      statusCode: 301,
      targetUrl: `/imoveis/${cityMatch[1].toLowerCase()}`,
      layer: 'litespeed_htaccess',
      normalizedPath,
    };
  }

  const typeMatch = normalizedPath.match(/^\/property-type\/([a-zA-Z0-9-]+)$/i);
  if (typeMatch) {
    return {
      matched: true,
      statusCode: 301,
      targetUrl: `/imoveis?tipologia=${typeMatch[1].toLowerCase()}`,
      layer: 'litespeed_htaccess',
      normalizedPath,
    };
  }

  // 2. Lookup O(1) em Redis Hash (hz:301) antes de tocar MariaDB
  const exactRule = redisRules.find(
    (rule) => normalizeLegacyPath(rule.origemPath) === normalizedPath
  );
  if (exactRule) {
    return {
      matched: true,
      statusCode: 301,
      targetUrl: exactRule.destinoUrl,
      layer: 'redis_hash_hz301',
      normalizedPath,
    };
  }

  return {
    matched: false,
    statusCode: 200,
    targetUrl: normalizedPath,
    layer: 'direct_v2',
    normalizedPath,
  };
}
