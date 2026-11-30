import { useCallback, useEffect, useState } from 'react';
import { X } from 'lucide-react';
import {
  BROKER_COOKIE_NAME,
  BROKER_COOKIE_TTL_SECONDS,
  resolveBrokerAttribution,
  type StoredBrokerCookie,
} from './domain/brokerCookie';
import type { BrokerResolution, Imovel } from './domain/types';
import {
  CORRETORES_SEED,
  IMOVEIS_SEED,
  POS_POIS_SEED,
  REDIRECTS_301_SEED,
} from './data/properties';
import { DEPLOY_ARTIFACTS } from './data/deployArtifacts';
import { Header, type ActiveTab } from './components/Header';
import { Footer, type CatalogPresetFilter } from './components/Footer';
import { CaptacaoModal } from './components/CaptacaoModal';
import { PortalCatalog } from './components/PortalCatalog';
import { InteractivePosMap } from './components/InteractivePosMap';
import { PropertyDetail } from './components/PropertyDetail';
import { Redirect301Simulator } from './components/Redirect301Simulator';
import { DirectAdminBlueprint } from './components/DirectAdminBlueprint';

function readStoredCookie(): StoredBrokerCookie | null {
  try {
    const cookieMatch = document.cookie
      .split('; ')
      .find((row) => row.startsWith(`${BROKER_COOKIE_NAME}=`));
    if (cookieMatch) {
      const raw = decodeURIComponent(cookieMatch.split('=').slice(1).join('='));
      const parsed = JSON.parse(raw) as StoredBrokerCookie;
      if (parsed?.creci && typeof parsed.expiresAtMs === 'number') {
        return parsed;
      }
    }
    const localRaw = localStorage.getItem(BROKER_COOKIE_NAME);
    if (localRaw) {
      return JSON.parse(localRaw) as StoredBrokerCookie;
    }
  } catch {
    return null;
  }
  return null;
}

function writeStoredCookie(resolution: BrokerResolution): void {
  const payload: StoredBrokerCookie = {
    creci: resolution.corretor.creciNormalizado,
    origem: resolution.origem === 'corretor_avulso' ? 'corretor_avulso' : 'creci_url',
    expiresAtMs: resolution.expiresAtMs,
  };
  const encoded = encodeURIComponent(JSON.stringify(payload));
  document.cookie = `${BROKER_COOKIE_NAME}=${encoded}; max-age=${BROKER_COOKIE_TTL_SECONDS}; path=/; SameSite=Lax`;
  try {
    localStorage.setItem(BROKER_COOKIE_NAME, JSON.stringify(payload));
  } catch {
    // Ignore storage quota errors
  }
}

function clearStoredCookie(): void {
  document.cookie = `${BROKER_COOKIE_NAME}=; max-age=0; path=/; SameSite=Lax`;
  try {
    localStorage.removeItem(BROKER_COOKIE_NAME);
  } catch {
    // Ignore storage errors
  }
}

export default function App() {
  const [activeTab, setActiveTab] = useState<ActiveTab>('catalogo');
  const [selectedImovel, setSelectedImovel] = useState<Imovel | null>(null);
  const [brokerModalOpen, setBrokerModalOpen] = useState(false);
  const [captacaoOpen, setCaptacaoOpen] = useState(false);
  const [catalogPreset, setCatalogPreset] = useState<CatalogPresetFilter | null>(null);

  const [brokerResolution, setBrokerResolution] = useState<BrokerResolution>(() => {
    const params = new URLSearchParams(
      typeof window !== 'undefined' ? window.location.search : ''
    );
    const creciParam = params.get('creci');
    const existingCookie = typeof document !== 'undefined' ? readStoredCookie() : null;

    const resolved = resolveBrokerAttribution({
      creciParam,
      cookie: existingCookie,
      corretores: CORRETORES_SEED,
    });

    if (typeof document !== 'undefined' && (creciParam || !existingCookie)) {
      writeStoredCookie(resolved);
    }
    return resolved;
  });

  useEffect(() => {
    if (brokerResolution.origem !== 'cookie_15d') {
      writeStoredCookie(brokerResolution);
    }
  }, [brokerResolution]);

  useEffect(() => {
    window.scrollTo(0, 0);
  }, [selectedImovel, activeTab]);

  const handleApplyCreci = useCallback((creci: string) => {
    const resolved = resolveBrokerAttribution({
      creciParam: creci,
      corretores: CORRETORES_SEED,
    });
    writeStoredCookie(resolved);
    setBrokerResolution(resolved);
  }, []);

  const handleResetCookie = useCallback(() => {
    clearStoredCookie();
    const resolved = resolveBrokerAttribution({
      creciParam: null,
      cookie: null,
      corretores: CORRETORES_SEED,
    });
    writeStoredCookie(resolved);
    setBrokerResolution(resolved);
  }, []);

  const handleSelectTab = (tab: ActiveTab) => {
    setSelectedImovel(null);
    setActiveTab(tab);
  };

  const handleApplyCatalogPreset = useCallback((preset: Omit<CatalogPresetFilter, 'token'>) => {
    setSelectedImovel(null);
    setActiveTab('catalogo');
    setCatalogPreset({ ...preset, token: Date.now() });
  }, []);

  return (
    <div className="min-h-screen flex flex-col bg-[#FAF9F6] text-[#161614]">
      <Header
        activeTab={activeTab}
        onSelectTab={handleSelectTab}
        brokerResolution={brokerResolution}
        onOpenBrokerModal={() => setBrokerModalOpen(true)}
        onOpenCaptacaoModal={() => setCaptacaoOpen(true)}
      />

      <main className="flex-1">
        {selectedImovel ? (
          <PropertyDetail
            imovel={selectedImovel}
            pois={POS_POIS_SEED}
            corretores={CORRETORES_SEED}
            brokerResolution={brokerResolution}
            onApplyCreci={handleApplyCreci}
            onResetCookie={handleResetCookie}
            onBack={() => setSelectedImovel(null)}
          />
        ) : activeTab === 'catalogo' ? (
          <PortalCatalog
            imoveis={IMOVEIS_SEED}
            corretor={brokerResolution.corretor}
            presetFilter={catalogPreset}
            onSelectImovel={(imovel) => setSelectedImovel(imovel)}
            onOpenMapaPos={() => setActiveTab('mapa')}
          />
        ) : activeTab === 'mapa' ? (
          <InteractivePosMap
            imoveis={IMOVEIS_SEED}
            pois={POS_POIS_SEED}
            corretor={brokerResolution.corretor}
            onSelectImovel={(imovel) => setSelectedImovel(imovel)}
          />
        ) : activeTab === 'redirects' ? (
          <Redirect301Simulator rules={REDIRECTS_301_SEED} />
        ) : (
          <DirectAdminBlueprint artifacts={DEPLOY_ARTIFACTS} />
        )}
      </main>

      <Footer
        onSelectTab={handleSelectTab}
        onApplyCatalogPreset={handleApplyCatalogPreset}
        onOpenCaptacaoModal={() => setCaptacaoOpen(true)}
      />

      <CaptacaoModal
        open={captacaoOpen}
        onClose={() => setCaptacaoOpen(false)}
        corretor={brokerResolution.corretor}
      />

      {brokerModalOpen && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="broker-dialog-title"
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4"
        >
          <div className="w-full max-w-md rounded-xl border border-[#E5E0D8] bg-white p-6 shadow-xl">
            <div className="flex items-start justify-between gap-4">
              <div>
                <p className="text-xs font-semibold text-[#8F6B3E]">Cookie de 15 dias ativo</p>
                <h2 id="broker-dialog-title" className="font-editorial mt-1 text-xl font-medium text-[#161614]">
                  Atribuição de Corretor (CRECI)
                </h2>
              </div>
              <button
                type="button"
                aria-label="Fechar janela de corretor"
                onClick={() => setBrokerModalOpen(false)}
                className="rounded-md p-1.5 text-[#57544E] hover:bg-[#FAF9F6] hover:text-[#161614] cursor-pointer"
              >
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>

            <div className="mt-4 rounded-lg border border-[#EFECE6] bg-[#FAF9F6] p-4 text-sm">
              <p className="font-semibold text-[#161614]">{brokerResolution.corretor.nome}</p>
              <p className="font-mono text-xs text-[#183B2E]">
                {brokerResolution.corretor.creciExibicao}
              </p>
              <p className="mt-1 text-xs text-[#6B6760]">
                Origem: {brokerResolution.origem} · Validade restante: {brokerResolution.diasRestantes} dias
              </p>
            </div>

            <div className="mt-4 space-y-2">
              <p className="text-xs font-semibold text-[#161614]">Alternar consultor por CRECI</p>
              <div className="grid grid-cols-1 gap-2">
                {CORRETORES_SEED.map((c) => (
                  <button
                    key={c.id}
                    type="button"
                    onClick={() => {
                      if (c.isAvulso) {
                        handleResetCookie();
                      } else {
                        handleApplyCreci(c.creciNormalizado);
                      }
                      setBrokerModalOpen(false);
                    }}
                    className={`flex items-center justify-between rounded-lg border px-3 py-2 text-left text-xs transition-colors cursor-pointer ${
                      brokerResolution.corretor.id === c.id
                        ? 'border-[#183B2E] bg-[#183B2E]/5 font-semibold text-[#183B2E]'
                        : 'border-[#E5E0D8] hover:bg-[#FAF9F6]'
                    }`}
                  >
                    <span>{c.nome}</span>
                    <span className="font-mono">{c.creciExibicao}</span>
                  </button>
                ))}
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
