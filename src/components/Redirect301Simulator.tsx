import React, { useMemo, useState } from 'react';
import { ArrowRight, Shuffle } from 'lucide-react';
import type { RedirectRule } from '../domain/types';
import { resolve301Redirect } from '../domain/redirect301';

interface Redirect301SimulatorProps {
  rules: RedirectRule[];
}

const SAMPLE_URLS = [
  '/property/residencial-alameda-itu/',
  '/property-city/sao-paulo/',
  '/property-type/cobertura/',
  '/imovel/apartamento-jardins-alameda-itu-antigo',
  '/bairro/vila-nova-conceicao/',
  '/lancamentos-itaim-bibi-guia-2025',
];

export const Redirect301Simulator: React.FC<Redirect301SimulatorProps> = ({ rules }) => {
  const [inputUrl, setInputUrl] = useState(SAMPLE_URLS[0]);

  const result = useMemo(() => resolve301Redirect(inputUrl, rules), [inputUrl, rules]);

  return (
    <div className="mx-auto max-w-[1360px] px-6 py-8 space-y-8">
      <div>
        <p className="text-xs font-semibold tracking-wide text-[#8F6B3E]">
          Preservação de SEO na virada · LiteSpeed .htaccess + Redis Hash hz:301
        </p>
        <h1 className="font-editorial mt-1 text-3xl font-medium text-[#161614]">
          Mapa de Redirecionamento 301 (WordPress → Houzez V2)
        </h1>
        <p className="mt-1 max-w-2xl text-sm text-[#57544E]">
          Valide antes da virada como URLs antigas do tema Houzez WordPress respondem{' '}
          <code className="font-mono">301 Moved Permanently</code> sem consultar o MariaDB.
        </p>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <div className="rounded-xl border border-[#E5E0D8] bg-white p-6 lg:col-span-7">
          <label htmlFor="redirect-test-input" className="text-xs font-semibold text-[#161614]">
            URL ou path antigo do WordPress para testar
          </label>
          <input
            id="redirect-test-input"
            type="text"
            value={inputUrl}
            onChange={(e) => setInputUrl(e.target.value)}
            className="mt-2 w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-4 py-2.5 font-mono text-sm text-[#161614] focus:border-[#183B2E] focus:outline-none"
          />

          <div className="mt-3 flex flex-wrap gap-2">
            {SAMPLE_URLS.map((sample) => (
              <button
                key={sample}
                type="button"
                onClick={() => setInputUrl(sample)}
                className="rounded-md border border-[#E5E0D8] bg-[#FAF9F6] px-2.5 py-1 font-mono text-xs text-[#4A4742] hover:bg-[#F2EFE9] cursor-pointer"
              >
                {sample}
              </button>
            ))}
          </div>

          <div
            data-testid="redirect-result"
            className="mt-6 rounded-xl border border-[#E5E0D8] bg-[#F2EFE9] p-5"
          >
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="font-mono text-xs font-semibold text-[#183B2E]">
                HTTP {result.statusCode}{' '}
                {result.statusCode === 301 ? 'Moved Permanently' : 'OK (Rota nativa V2)'}
              </span>
              <span className="text-xs text-[#6B6760]">Camada: {result.layer}</span>
            </div>

            <div className="mt-3 flex flex-wrap items-center gap-3 font-mono text-sm text-[#161614]">
              <span>{result.normalizedPath}</span>
              <ArrowRight className="h-4 w-4 text-[#8F6B3E]" aria-hidden="true" />
              <span className="font-semibold text-[#183B2E]">{result.targetUrl}</span>
            </div>
          </div>
        </div>

        <div className="rounded-xl border border-[#E5E0D8] bg-white p-6 lg:col-span-5">
          <div className="flex items-center gap-2">
            <Shuffle className="h-4 w-4 text-[#183B2E]" aria-hidden="true" />
            <h2 className="text-sm font-semibold text-[#161614]">
              Tabela carregada no Redis Hash (hz:301)
            </h2>
          </div>

          <div className="mt-4 divide-y divide-[#EFECE6]">
            {rules.map((rule) => (
              <div key={rule.origemPath} className="py-3 text-xs">
                <p className="font-mono text-[#6B6760]">{rule.origemPath}</p>
                <p className="mt-1 font-mono font-semibold text-[#183B2E]">→ {rule.destinoUrl}</p>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
};
