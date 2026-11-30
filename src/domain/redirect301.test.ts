import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeLegacyPath, resolve301Redirect } from './redirect301';
import { REDIRECTS_301_SEED } from '../data/properties';

test('normaliza URLs completas ou com barra final mantendo o path limpo', () => {
  assert.equal(normalizeLegacyPath('https://houzez.com.br/property/ed-jardins/?utm_source=ig'), '/property/ed-jardins');
  assert.equal(normalizeLegacyPath('/bairro/vila-nova-conceicao/'), '/bairro/vila-nova-conceicao');
});

test('resolve padrões WordPress no LiteSpeed e rotas exatas no Redis Hash hz:301', () => {
  const wpProp = resolve301Redirect('/property/residencial-alameda-itu/', REDIRECTS_301_SEED);
  assert.equal(wpProp.statusCode, 301);
  assert.equal(wpProp.layer, 'litespeed_htaccess');
  assert.equal(wpProp.targetUrl, '/imovel/residencial-alameda-itu');

  const redisExact = resolve301Redirect('https://houzez.com.br/bairro/vila-nova-conceicao/', REDIRECTS_301_SEED);
  assert.equal(redisExact.statusCode, 301);
  assert.equal(redisExact.layer, 'redis_hash_hz301');
  assert.equal(redisExact.targetUrl, '/imoveis/sao-paulo/vila-nova-conceicao');

  const directV2 = resolve301Redirect('/imovel/casa-jardins-alameda-itu-90412', REDIRECTS_301_SEED);
  assert.equal(directV2.statusCode, 200);
  assert.equal(directV2.layer, 'direct_v2');
});
