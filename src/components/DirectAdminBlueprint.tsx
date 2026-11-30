import React, { useState } from 'react';
import { Check, Copy, FileCode2, Server } from 'lucide-react';
import type { DeployArtifact } from '../data/deployArtifacts';

interface DirectAdminBlueprintProps {
  artifacts: DeployArtifact[];
}

export const DirectAdminBlueprint: React.FC<DirectAdminBlueprintProps> = ({ artifacts }) => {
  const [selectedId, setSelectedId] = useState(artifacts[0]?.id ?? '');
  const [copiedId, setCopiedId] = useState<string | null>(null);

  const selected = artifacts.find((a) => a.id === selectedId) ?? artifacts[0];

  const handleCopy = async () => {
    if (!selected) return;
    try {
      await navigator.clipboard.writeText(selected.content);
      setCopiedId(selected.id);
      setTimeout(() => setCopiedId(null), 1800);
    } catch {
      setCopiedId(null);
    }
  };

  return (
    <div className="mx-auto max-w-[1360px] px-6 py-8 space-y-8">
      <div className="flex flex-col justify-between gap-4 md:flex-row md:items-end">
        <div>
          <p className="text-xs font-semibold tracking-wide text-[#8F6B3E]">
            DirectAdmin CloudLinux · 5 vCPUs · 3 GB RAM · 5 MB/s I/O · PHP 8.5 + Redis + MariaDB 10.11
          </p>
          <h1 className="font-editorial mt-1 text-3xl font-medium text-[#161614]">
            Arquitetura de Produção &amp; Código DirectAdmin
          </h1>
          <p className="mt-1 max-w-2xl text-sm text-[#57544E]">
            Todos os arquivos completos foram gerados na pasta <code className="font-mono">/deploy</code>{' '}
            prontos para subir no subdomínio protegido{' '}
            <code className="font-mono">v2.houzez.com.br</code>.
          </p>
        </div>
      </div>

      {/* Hardware Budget Summary */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div className="rounded-xl border border-[#E5E0D8] bg-white p-4">
          <p className="text-xs text-[#6B6760]">Camada de Borda &amp; Bloqueio</p>
          <p className="mt-1 text-sm font-semibold text-[#161614]">LiteSpeed + Basic Auth</p>
          <p className="mt-1 text-xs text-[#57544E]">
            X-Robots-Tag: noindex e 301 estruturais sem acordar PHP.
          </p>
        </div>
        <div className="rounded-xl border border-[#E5E0D8] bg-white p-4">
          <p className="text-xs text-[#6B6760]">SSR &amp; Cookie 15 dias</p>
          <p className="mt-1 text-sm font-semibold text-[#161614]">PHP 8.5.12 LSAPI</p>
          <p className="mt-1 text-xs text-[#57544E]">
            ~30 MB por worker ativo; zero processo Node em produção.
          </p>
        </div>
        <div className="rounded-xl border border-[#E5E0D8] bg-white p-4">
          <p className="text-xs text-[#6B6760]">Escudo de I/O (5 MB/s)</p>
          <p className="mt-1 text-sm font-semibold text-[#161614]">Redis via Unix Socket</p>
          <p className="mt-1 text-xs text-[#57544E]">
            Buscas, imóveis, corretores e redirects hz:301 direto da RAM.
          </p>
        </div>
        <div className="rounded-xl border border-[#E5E0D8] bg-white p-4">
          <p className="text-xs text-[#6B6760]">Banco Espacial &amp; ETL</p>
          <p className="mt-1 text-sm font-semibold text-[#161614]">MariaDB 10.11 + Python 3.9</p>
          <p className="mt-1 text-xs text-[#57544E]">
            POINT + SPATIAL INDEX e Cron Órulo com hash anti-escrita.
          </p>
        </div>
      </div>

      {/* File Explorer */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <div className="space-y-2 lg:col-span-4">
          {artifacts.map((art) => {
            const active = art.id === selected?.id;
            return (
              <button
                key={art.id}
                type="button"
                onClick={() => setSelectedId(art.id)}
                className={`w-full rounded-xl border p-4 text-left transition-colors cursor-pointer ${
                  active
                    ? 'border-[#183B2E] bg-white'
                    : 'border-[#E5E0D8] bg-[#FAF9F6] hover:bg-white'
                }`}
              >
                <div className="flex items-center justify-between gap-2">
                  <span className="inline-flex items-center gap-1.5 font-mono text-xs font-semibold text-[#183B2E]">
                    <FileCode2 className="h-3.5 w-3.5" aria-hidden="true" />
                    {art.path}
                  </span>
                </div>
                <p className="mt-1 text-xs font-medium text-[#161614]">{art.layer}</p>
                <p className="mt-1 line-clamp-2 text-xs text-[#6B6760]">{art.summary}</p>
              </button>
            );
          })}
        </div>

        {selected && (
          <div className="rounded-xl border border-[#E5E0D8] bg-white p-6 lg:col-span-8">
            <div className="flex flex-wrap items-start justify-between gap-4 border-b border-[#EFECE6] pb-4">
              <div>
                <div className="flex items-center gap-2 text-xs text-[#6B6760]">
                  <Server className="h-3.5 w-3.5 text-[#8F6B3E]" aria-hidden="true" />
                  <span>{selected.runtime}</span>
                </div>
                <h2 className="font-mono mt-1 text-base font-semibold text-[#161614]">
                  {selected.path}
                </h2>
                <p className="mt-1 text-sm text-[#4A4742]">{selected.summary}</p>
              </div>
              <button
                type="button"
                onClick={handleCopy}
                className="inline-flex items-center gap-1.5 rounded-lg border border-[#E5E0D8] px-3 py-2 text-xs font-medium text-[#161614] hover:bg-[#FAF9F6] cursor-pointer"
              >
                {copiedId === selected.id ? (
                  <>
                    <Check className="h-3.5 w-3.5 text-[#183B2E]" aria-hidden="true" />
                    <span>Copiado</span>
                  </>
                ) : (
                  <>
                    <Copy className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Copiar trecho</span>
                  </>
                )}
              </button>
            </div>

            <pre className="mt-4 max-h-[500px] overflow-auto rounded-lg bg-[#161614] p-4 font-mono text-xs leading-relaxed text-[#E7E3DA]">
              {selected.content}
            </pre>
          </div>
        )}
      </div>
    </div>
  );
};
