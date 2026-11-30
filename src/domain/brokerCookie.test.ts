import test from 'node:test';
import assert from 'node:assert/strict';
import {
  BROKER_COOKIE_TTL_MS,
  buildBrokerWhatsappUrl,
  normalizeCreci,
  resolveBrokerAttribution,
} from './brokerCookie';
import { CORRETORES_SEED } from '../data/properties';

test('normaliza códigos CRECI em diferentes formatos', () => {
  assert.equal(normalizeCreci('CRECI-SP 218.904-F'), '218904F');
  assert.equal(normalizeCreci('194520f'), '194520F');
  assert.equal(normalizeCreci('abc'), null);
});

test('prioriza CRECI da URL e define validade de 15 dias', () => {
  const now = 1_700_000_000_000;
  const res = resolveBrokerAttribution({
    creciParam: 'CRECI 218904-F',
    corretores: CORRETORES_SEED,
    nowMs: now,
  });

  assert.equal(res.corretor.creciNormalizado, '218904F');
  assert.equal(res.origem, 'creci_url');
  assert.equal(res.diasRestantes, 15);
  assert.equal(res.expiresAtMs, now + BROKER_COOKIE_TTL_MS);
});

test('mantém corretor do cookie de 15 dias quando não há CRECI na URL', () => {
  const now = 1_700_000_000_000;
  const res = resolveBrokerAttribution({
    creciParam: null,
    cookie: {
      creci: '194520F',
      origem: 'creci_url',
      expiresAtMs: now + 5 * 24 * 60 * 60 * 1000,
    },
    corretores: CORRETORES_SEED,
    nowMs: now,
  });

  assert.equal(res.corretor.creciNormalizado, '194520F');
  assert.equal(res.origem, 'cookie_15d');
  assert.equal(res.diasRestantes, 5);
});

test('faz fallback para corretor avulso quando cookie expirou e nunca gera tel:', () => {
  const now = 1_700_000_000_000;
  const res = resolveBrokerAttribution({
    creciParam: null,
    cookie: {
      creci: '194520F',
      origem: 'creci_url',
      expiresAtMs: now - 1000,
    },
    corretores: CORRETORES_SEED,
    nowMs: now,
  });

  assert.equal(res.corretor.isAvulso, true);
  assert.equal(res.origem, 'corretor_avulso');

  const waUrl = buildBrokerWhatsappUrl(
    res.corretor,
    'Residencial Alameda Itu',
    'https://v2.houzez.com.br/imovel/casa-jardins-alameda-itu-90412'
  );
  assert.equal(waUrl.startsWith('https://wa.me/'), true);
  assert.equal(waUrl.includes('tel:'), false);
});
