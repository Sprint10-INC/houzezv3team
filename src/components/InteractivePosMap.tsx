import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  AlertCircle,
  Compass,
  Crosshair,
  Locate,
  LocateFixed,
  MapPin,
  Minus,
  Navigation,
  Plus,
  Radio,
  RotateCcw,
  X,
} from 'lucide-react';
import type { Corretor, GeoBounds, Imovel, PosPoi } from '../domain/types';
import {
  calculateDistanceSphereMeters,
  filterImoveisByBounds,
  filterImoveisByRadius,
  fitGeoBoundsToPoints,
  formatDistanceBr,
  getRadiusBounds,
  isWithinBounds,
  panGeoBounds,
  spreadOverlappingPins,
  zoomGeoBounds,
} from '../domain/geoSpatial';
import {
  EMPTY_TERRITORIAL_FILTER,
  filterImoveisByLocation,
  getCascadingLocationOptions,
  type TerritorialSearchFilter,
} from '../domain/locationSearch';
import { buildPageLlmContent, buildSeoDisplayTitle, maskPublicStreet } from '../domain/propertyContent';
import { buildMapSchemaGraph } from '../domain/schemaBuilder';
import { CORRETORES_SEED } from '../data/properties';
import { TerritorialSearchBar } from './TerritorialSearchBar';

interface InteractivePosMapProps {
  imoveis: Imovel[];
  pois: PosPoi[];
  corretor?: Corretor;
  onSelectImovel: (imovel: Imovel) => void;
}

interface MapViewportPreset {
  id: string;
  label: string;
  bounds: GeoBounds;
}

const VIEWPORT_PRESETS: MapViewportPreset[] = [
  {
    id: 'sp-eixo-sul-oeste',
    label: 'SP Centro-Sul (Enquadrado)',
    bounds: { minLat: -23.628, maxLat: -23.540, minLng: -46.706, maxLng: -46.632 },
  },
  {
    id: 'jardins-pinheiros',
    label: 'Jardins, Perdizes & Pinheiros',
    bounds: { minLat: -23.578, maxLat: -23.532, minLng: -46.698, maxLng: -46.650 },
  },
  {
    id: 'itaim-vila-nova',
    label: 'Itaim, Vila Nova & Moema',
    bounds: { minLat: -23.615, maxLat: -23.575, minLng: -46.696, maxLng: -46.648 },
  },
  {
    id: 'grande-sp',
    label: 'Toda Grande São Paulo',
    bounds: { minLat: -23.700, maxLat: -23.490, minLng: -46.790, maxLng: -46.530 },
  },
];

const RIO_PINHEIROS_COORDS: Array<[number, number]> = [
  [-23.530, -46.728],
  [-23.562, -46.707],
  [-23.588, -46.697],
  [-23.622, -46.703],
  [-23.662, -46.716],
];

const AVENIDAS_COORDS: Array<[number, number, number, number]> = [
  [-23.556, -46.663, -23.571, -46.645], // Paulista
  [-23.564, -46.694, -23.598, -46.680], // Faria Lima
  [-23.553, -46.646, -23.622, -46.658], // 23 de Maio
  [-23.558, -46.666, -23.580, -46.686], // Reboucas
];

const shortPriceFmt = new Intl.NumberFormat('pt-BR', {
  notation: 'compact',
  maximumFractionDigits: 1,
});

const fullCurrencyFmt = new Intl.NumberFormat('pt-BR', {
  style: 'currency',
  currency: 'BRL',
  maximumFractionDigits: 0,
});

export const InteractivePosMap: React.FC<InteractivePosMapProps> = ({
  imoveis,
  pois,
  corretor,
  onSelectImovel,
}) => {
  const [presetId, setPresetId] = useState<string>('sp-eixo-sul-oeste');
  const [locFilter, setLocFilter] = useState<TerritorialSearchFilter>(EMPTY_TERRITORIAL_FILTER);
  const [bounds, setBounds] = useState<GeoBounds>(() =>
    fitGeoBoundsToPoints(imoveis.slice(0, 12), 0.035, 0.22)
  );
  const [activePoiId, setActivePoiId] = useState<string>(pois[0]?.id ?? '');
  const [hoveredImovelId, setHoveredImovelId] = useState<number | null>(null);
  const [selectedPinId, setSelectedPinId] = useState<number | null>(imoveis[0]?.id ?? null);
  const [isDragging, setIsDragging] = useState(false);

  // Seletor de Raio (1km, 3km, 5km) via Geolocalização
  const [selectedRadiusKm, setSelectedRadiusKm] = useState<1 | 3 | 5>(3);
  const [isRadiusActive, setIsRadiusActive] = useState<boolean>(false);
  const [userCoords, setUserCoords] = useState<{ lat: number; lng: number } | null>(null);
  const [userLocationLabel, setUserLocationLabel] = useState<string>('');
  const [geoStatus, setGeoStatus] = useState<'idle' | 'loading' | 'success' | 'error'>('idle');
  const [geoError, setGeoError] = useState<string | null>(null);

  const canvasRef = useRef<HTMLDivElement | null>(null);
  const dragOriginRef = useRef<{ x: number; y: number; startBounds: GeoBounds } | null>(null);

  const locationOptions = useMemo(
    () => getCascadingLocationOptions(imoveis, locFilter),
    [imoveis, locFilter]
  );

  const locationResult = useMemo(
    () => filterImoveisByLocation(imoveis, locFilter),
    [imoveis, locFilter]
  );

  const territorialImoveis = locationResult.items;

  useEffect(() => {
    if (territorialImoveis.length > 0 && !isRadiusActive) {
      setBounds(fitGeoBoundsToPoints(territorialImoveis.slice(0, 16), 0.028, 0.24));
      setSelectedPinId(territorialImoveis[0].id);
    }
  }, [territorialImoveis, isRadiusActive]);

  const activePreset = useMemo(
    () => VIEWPORT_PRESETS.find((p) => p.id === presetId) ?? VIEWPORT_PRESETS[0],
    [presetId]
  );

  const visibleImoveis = useMemo(
    () => filterImoveisByBounds(territorialImoveis, bounds),
    [territorialImoveis, bounds]
  );

  const activePoi = useMemo(
    () => pois.find((p) => p.id === activePoiId) ?? pois[0],
    [pois, activePoiId]
  );

  const sortedByPoi = useMemo(() => {
    if (!activePoi) return visibleImoveis.map((i) => ({ imovel: i, distanceMeters: 0 }));
    return visibleImoveis
      .map((imovel) => ({
        imovel,
        distanceMeters: calculateDistanceSphereMeters(
          imovel.latitude,
          imovel.longitude,
          activePoi.latitude,
          activePoi.longitude
        ),
      }))
      .sort((a, b) => a.distanceMeters - b.distanceMeters);
  }, [visibleImoveis, activePoi]);

  const handleRequestUserLocation = () => {
    if (typeof navigator === 'undefined' || !navigator.geolocation) {
      setGeoStatus('error');
      setGeoError('Geolocalização não é suportada por este navegador.');
      return;
    }
    setGeoStatus('loading');
    setGeoError(null);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        const coords = {
          lat: pos.coords.latitude,
          lng: pos.coords.longitude,
        };
        setUserCoords(coords);
        setUserLocationLabel('Minha Localização (GPS)');
        setIsRadiusActive(true);
        setGeoStatus('success');
        setBounds(getRadiusBounds(coords.lat, coords.lng, selectedRadiusKm * 1000));
      },
      (err) => {
        setGeoStatus('error');
        if (err.code === 1) {
          setGeoError('Permissão de geolocalização negada pelo navegador.');
        } else if (err.code === 2) {
          setGeoError('Posição GPS indisponível no momento.');
        } else {
          setGeoError('Tempo limite esgotado ao buscar localização.');
        }
      },
      { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 }
    );
  };

  const handleSimulateLocation = (
    coords = { lat: -23.5656, lng: -46.6649 },
    label = 'Jardins / Paulista (Simulado)'
  ) => {
    setUserCoords(coords);
    setUserLocationLabel(label);
    setIsRadiusActive(true);
    setGeoStatus('success');
    setGeoError(null);
    setBounds(getRadiusBounds(coords.lat, coords.lng, selectedRadiusKm * 1000));
  };

  const handleSelectRadius = (radius: 1 | 3 | 5) => {
    setSelectedRadiusKm(radius);
    if (userCoords) {
      setIsRadiusActive(true);
      setBounds(getRadiusBounds(userCoords.lat, userCoords.lng, radius * 1000));
    } else {
      handleRequestUserLocation();
    }
  };

  const handleClearRadius = () => {
    setIsRadiusActive(false);
    setGeoStatus('idle');
    setGeoError(null);
    if (territorialImoveis.length > 0) {
      setBounds(fitGeoBoundsToPoints(territorialImoveis.slice(0, 16), 0.028, 0.24));
    }
  };

  const radiusFiltered = useMemo(() => {
    if (!isRadiusActive || !userCoords) return null;
    return filterImoveisByRadius(
      territorialImoveis,
      userCoords.lat,
      userCoords.lng,
      selectedRadiusKm * 1000
    );
  }, [isRadiusActive, userCoords, territorialImoveis, selectedRadiusKm]);

  const displayedList = useMemo(() => {
    if (radiusFiltered !== null) {
      return radiusFiltered;
    }
    return sortedByPoi;
  }, [radiusFiltered, sortedByPoi]);

  const projectRaw = (lat: number, lng: number) => {
    const xPct = ((lng - bounds.minLng) / (bounds.maxLng - bounds.minLng)) * 100;
    const yPct = ((bounds.maxLat - lat) / (bounds.maxLat - bounds.minLat)) * 100;
    return { x: xPct, y: yPct };
  };

  const userPt = useMemo(() => {
    if (!userCoords) return null;
    return projectRaw(userCoords.lat, userCoords.lng);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [userCoords, bounds]);

  const userRadiusSvg = useMemo(() => {
    if (!userCoords || !isRadiusActive) return null;
    const rMeters = selectedRadiusKm * 1000;
    const deltaLat = rMeters / 111_320;
    const cosLat = Math.cos((userCoords.lat * Math.PI) / 180);
    const deltaLng = rMeters / (111_320 * Math.max(0.2, cosLat));
    const rx = ((deltaLng / (bounds.maxLng - bounds.minLng)) * 1000).toFixed(1);
    const ry = ((deltaLat / (bounds.maxLat - bounds.minLat)) * 600).toFixed(1);
    return { rx, ry };
  }, [userCoords, isRadiusActive, selectedRadiusKm, bounds]);

  const visiblePois = useMemo(
    () =>
      pois
        .filter((poi) => isWithinBounds(poi.latitude, poi.longitude, bounds))
        .map((poi) => {
          const pt = projectRaw(poi.latitude, poi.longitude);
          return { poi, x: Math.min(90, Math.max(10, pt.x)), y: Math.min(68, Math.max(12, pt.y)) };
        }),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [pois, bounds]
  );

  const positionedPins = useMemo(() => {
    const anchors = visiblePois.map((p) => ({ imovel: null as unknown as Imovel, x: p.x, y: p.y, fixed: true }));
    if (isRadiusActive && userPt) {
      anchors.push({ imovel: null as unknown as Imovel, x: userPt.x, y: userPt.y, fixed: true });
    }
    const raw = displayedList.slice(0, 16).map(({ imovel }) => {
      const pt = projectRaw(imovel.latitude, imovel.longitude);
      return { imovel, x: pt.x, y: pt.y, fixed: false };
    });
    return spreadOverlappingPins([...anchors, ...raw], {
      minDx: 15,
      minDy: 9,
      xMin: 8,
      xMax: 92,
      yMin: 14,
      yMax: 66,
    }).filter((p) => !p.fixed);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [displayedList, visiblePois, isRadiusActive, userPt, bounds]);

  const selectedProperty = useMemo(() => {
    if (selectedPinId) {
      const match = imoveis.find((i) => i.id === selectedPinId);
      if (match) return match;
    }
    return displayedList[0]?.imovel ?? visibleImoveis[0] ?? null;
  }, [imoveis, selectedPinId, displayedList, visibleImoveis]);

  const viewportWidthKm = useMemo(() => {
    const midLat = (bounds.minLat + bounds.maxLat) / 2;
    const meters = calculateDistanceSphereMeters(midLat, bounds.minLng, midLat, bounds.maxLng);
    return formatDistanceBr(meters);
  }, [bounds]);

  const handleSelectPreset = (preset: MapViewportPreset) => {
    setPresetId(preset.id);
    if (preset.id === 'sp-eixo-sul-oeste') {
      setBounds(fitGeoBoundsToPoints(territorialImoveis.length ? territorialImoveis : imoveis, 0.035, 0.22));
    } else {
      setBounds(preset.bounds);
    }
  };

  const handleFitVisible = () => {
    const pts = visibleImoveis.length > 0 ? visibleImoveis : territorialImoveis.length > 0 ? territorialImoveis : imoveis;
    setBounds(fitGeoBoundsToPoints(pts.slice(0, 16), 0.022, 0.24));
  };

  const handleZoomIn = () => setBounds((prev) => zoomGeoBounds(prev, 0.62));
  const handleZoomOut = () => setBounds((prev) => zoomGeoBounds(prev, 1.55));

  const handleWheel = (e: React.WheelEvent<HTMLDivElement>) => {
    e.preventDefault();
    setBounds((prev) => zoomGeoBounds(prev, e.deltaY > 0 ? 1.24 : 0.8));
  };

  const handlePointerDown = (e: React.PointerEvent<HTMLDivElement>) => {
    if ((e.target as HTMLElement).closest('button, a')) return;
    dragOriginRef.current = { x: e.clientX, y: e.clientY, startBounds: bounds };
    setIsDragging(true);
    e.currentTarget.setPointerCapture(e.pointerId);
  };

  const handlePointerMove = (e: React.PointerEvent<HTMLDivElement>) => {
    const origin = dragOriginRef.current;
    const el = canvasRef.current;
    if (!origin || !el) return;
    const dx = e.clientX - origin.x;
    const dy = e.clientY - origin.y;
    const lngPerPx = (origin.startBounds.maxLng - origin.startBounds.minLng) / Math.max(1, el.clientWidth);
    const latPerPx = (origin.startBounds.maxLat - origin.startBounds.minLat) / Math.max(1, el.clientHeight);
    setBounds(panGeoBounds(origin.startBounds, dy * latPerPx, -dx * lngPerPx));
  };

  const handlePointerUp = () => {
    dragOriginRef.current = null;
    setIsDragging(false);
  };

  const svgPoint = (lat: number, lng: number) => {
    const pt = projectRaw(lat, lng);
    return `${(pt.x * 10).toFixed(1)},${(pt.y * 6).toFixed(1)}`;
  };

  const ibiraCenter = projectRaw(-23.5874, -46.6576);
  const ibiraRx = ((0.008 / (bounds.maxLng - bounds.minLng)) * 1000).toFixed(1);
  const ibiraRy = ((0.0065 / (bounds.maxLat - bounds.minLat)) * 600).toFixed(1);

  const activeCorretor = useMemo(
    () => corretor ?? CORRETORES_SEED.find((c) => c.isAvulso) ?? CORRETORES_SEED[0],
    [corretor]
  );

  const currentActiveImoveis = useMemo(() => {
    return displayedList.map((item) => item.imovel);
  }, [displayedList]);

  const pageLlm = useMemo(
    () =>
      buildPageLlmContent('map', {
        imoveis: currentActiveImoveis.length ? currentActiveImoveis : visibleImoveis,
        pois,
        activePoi,
        visibleCount: displayedList.length,
      }),
    [currentActiveImoveis, visibleImoveis, pois, activePoi, displayedList.length]
  );

  const mapSchema = useMemo(
    () =>
      buildMapSchemaGraph(
        currentActiveImoveis.length ? currentActiveImoveis : visibleImoveis,
        pois,
        activeCorretor
      ),
    [currentActiveImoveis, visibleImoveis, pois, activeCorretor]
  );

  const polygonWkt = `POLYGON((${bounds.minLng.toFixed(4)} ${bounds.minLat.toFixed(4)}, ${bounds.maxLng.toFixed(4)} ${bounds.minLat.toFixed(4)}, ${bounds.maxLng.toFixed(4)} ${bounds.maxLat.toFixed(4)}, ${bounds.minLng.toFixed(4)} ${bounds.maxLat.toFixed(4)}, ${bounds.minLng.toFixed(4)} ${bounds.minLat.toFixed(4)}))`;

  const spatialSql =
    isRadiusActive && userCoords
      ? `SELECT id, slug, titulo, bairro, preco_min,\n       ST_Distance_Sphere(coordenadas, ST_GeomFromText('POINT(${userCoords.lng.toFixed(4)} ${userCoords.lat.toFixed(4)})')) AS dist_usuario_m\nFROM hz_imoveis i\nWHERE ${locationResult.sqlPreviewWhere}\n  AND ST_Distance_Sphere(coordenadas, ST_GeomFromText('POINT(${userCoords.lng.toFixed(4)} ${userCoords.lat.toFixed(4)})')) <= ${selectedRadiusKm * 1000}\nORDER BY dist_usuario_m ASC LIMIT 60;`
      : `SELECT id, slug, titulo, ST_Distance_Sphere(coordenadas, ST_GeomFromText('POINT(${activePoi?.longitude ?? -46.66} ${activePoi?.latitude ?? -23.58})')) AS dist_m\nFROM hz_imoveis i\nWHERE ${locationResult.sqlPreviewWhere}\n  AND MBRContains(ST_GeomFromText('${polygonWkt}'), i.coordenadas)\nORDER BY dist_m ASC LIMIT 60;`;

  return (
    <div className="mx-auto max-w-[1360px] px-6 py-8">
      <script
        type="application/ld+json"
        data-testid="page-schema-jsonld"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(mapSchema) }}
      />
      <div className="mb-6 flex flex-col justify-between gap-4 md:flex-row md:items-end">
        <div>
          <p className="text-xs font-semibold tracking-wide text-[#8F6B3E]">
            Busca Espacial MariaDB 10.11 · MBRContains + ST_Distance_Sphere
          </p>
          <h1 className="font-editorial mt-1 text-3xl font-medium text-[#161614]">
            Mapa POS Interativo
          </h1>
          <p className="mt-1 text-sm text-[#57544E]">
            Arraste o mapa, ajuste o zoom (+/-) ou selecione uma região e ponto de interesse para
            ordenar os imóveis em metros.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {VIEWPORT_PRESETS.map((preset) => {
            const active = preset.id === presetId;
            return (
              <button
                key={preset.id}
                type="button"
                onClick={() => handleSelectPreset(preset)}
                className={`rounded-lg px-3.5 py-2 text-xs font-medium transition-colors whitespace-nowrap shrink-0 cursor-pointer ${
                  active
                    ? 'bg-[#183B2E] text-white'
                    : 'border border-[#E5E0D8] bg-white text-[#4A4742] hover:bg-[#F2EFE9]'
                }`}
              >
                {preset.label}
              </button>
            );
          })}
          {presetId !== 'sp-eixo-sul-oeste' && (
            <button
              type="button"
              onClick={() => handleSelectPreset(VIEWPORT_PRESETS[0])}
              aria-label="Resetar recorte do mapa"
              className="inline-flex items-center gap-1 rounded-lg border border-[#E5E0D8] bg-white px-3 py-2 text-xs font-medium text-[#57544E] hover:text-[#161614] cursor-pointer"
            >
              <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
              <span>Resetar</span>
            </button>
          )}
        </div>
      </div>

      <div className="mb-6">
        <TerritorialSearchBar
          mode="map"
          filter={locFilter}
          options={locationOptions}
          result={locationResult}
          onChangeFilter={setLocFilter}
          onResetAll={() => setLocFilter(EMPTY_TERRITORIAL_FILTER)}
          totalFiltered={territorialImoveis.length}
        />
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        {/* Left column: Spatial results ordered by ST_Distance_Sphere */}
        <div className="space-y-4 lg:col-span-5">
          {/* Seletor de Raio (1km, 3km, 5km) com Geolocalização */}
          <div
            className={`rounded-xl border p-4 transition-all duration-200 ${
              isRadiusActive
                ? 'border-[#2563EB] bg-[#EFF6FF]'
                : 'border-[#E5E0D8] bg-white'
            }`}
            data-testid="pos-map-radius-selector"
          >
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2.5">
                <div
                  className={`flex h-8 w-8 items-center justify-center rounded-lg transition-colors ${
                    isRadiusActive
                      ? 'bg-[#2563EB] text-white shadow-xs'
                      : 'border border-[#E5E0D8] bg-[#FAF9F6] text-[#183B2E]'
                  }`}
                >
                  <Radio className="h-4 w-4" aria-hidden="true" />
                </div>
                <div>
                  <h2 className="text-xs font-semibold text-[#161614] flex items-center gap-1.5">
                    <span>Raio da Minha Localização</span>
                    {isRadiusActive && (
                      <span className="inline-flex items-center gap-1 rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-700">
                        <span className="h-1.5 w-1.5 rounded-full bg-blue-600 animate-pulse" />
                        Ativo ({selectedRadiusKm} km)
                      </span>
                    )}
                  </h2>
                  <p className="text-[11px] text-[#6B6760]">
                    {isRadiusActive && userCoords
                      ? `${userLocationLabel || 'Localização ativa'} · Raio de ${selectedRadiusKm} km`
                      : 'Filtre imóveis próximos de onde você está'}
                  </p>
                </div>
              </div>

              {isRadiusActive ? (
                <button
                  type="button"
                  onClick={handleClearRadius}
                  className="inline-flex items-center gap-1 rounded-lg border border-[#BFDBFE] bg-white px-2.5 py-1.5 text-xs font-semibold text-[#1D4ED8] hover:bg-[#DBEAFE] transition-colors cursor-pointer"
                >
                  <X className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>Desativar raio</span>
                </button>
              ) : (
                <button
                  type="button"
                  onClick={handleRequestUserLocation}
                  disabled={geoStatus === 'loading'}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-[#183B2E] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#122D23] transition-colors disabled:opacity-50 cursor-pointer shadow-xs"
                >
                  <Locate className="h-3.5 w-3.5" aria-hidden="true" />
                  <span>{geoStatus === 'loading' ? 'Obtendo GPS...' : 'Minha localização'}</span>
                </button>
              )}
            </div>

            {/* Radius Options: 1km, 3km, 5km */}
            <div className="mt-3">
              <div className="flex items-center justify-between gap-2 mb-1.5">
                <span className="text-[11px] font-medium text-[#4A4742]">
                  Selecione o raio de proximidade:
                </span>
                {isRadiusActive && (
                  <span className="font-mono text-[11px] font-semibold text-[#1D4ED8] tabular-nums">
                    {displayedList.length} {displayedList.length === 1 ? 'imóvel' : 'imóveis'} dentro de {selectedRadiusKm} km
                  </span>
                )}
              </div>

              <div className="grid grid-cols-3 gap-2">
                {([1, 3, 5] as const).map((km) => {
                  const isSelected = isRadiusActive && selectedRadiusKm === km;
                  return (
                    <button
                      key={km}
                      type="button"
                      onClick={() => handleSelectRadius(km)}
                      className={`flex flex-col items-center justify-center rounded-lg border py-2 px-1 text-center transition-all cursor-pointer ${
                        isSelected
                          ? 'border-[#2563EB] bg-[#2563EB] text-white shadow-sm ring-2 ring-blue-300/60'
                          : 'border-[#E5E0D8] bg-white text-[#161614] hover:bg-[#FAF9F6] hover:border-[#CBD5E1]'
                      }`}
                    >
                      <span className="font-mono text-sm font-bold leading-tight">
                        {km} km
                      </span>
                      <span
                        className={`text-[10px] mt-0.5 leading-tight ${
                          isSelected ? 'text-blue-100' : 'text-[#6B6760]'
                        }`}
                      >
                        {km === 1 ? 'A pé (~12 min)' : km === 3 ? 'Bairro (~10 min)' : 'Metropolitano'}
                      </span>
                    </button>
                  );
                })}
              </div>
            </div>

            {/* Feedback de erro ou fallback para simulação */}
            {geoError && (
              <div className="mt-3 rounded-lg border border-[#FCA5A5] bg-[#FEF2F2] p-2.5 text-xs text-[#991B1B]">
                <div className="flex items-start gap-1.5">
                  <AlertCircle className="h-4 w-4 shrink-0 mt-0.5" aria-hidden="true" />
                  <div className="flex-1">
                    <p className="font-medium">{geoError}</p>
                    <button
                      type="button"
                      onClick={() => handleSimulateLocation()}
                      className="mt-1.5 inline-flex items-center gap-1 rounded bg-[#161614] px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-[#2A2925] cursor-pointer"
                    >
                      <Crosshair className="h-3 w-3" aria-hidden="true" />
                      <span>Testar raio em SP (Jardins / Paulista)</span>
                    </button>
                  </div>
                </div>
              </div>
            )}

            {!isRadiusActive && !geoError && (
              <div className="mt-2.5 flex items-center justify-between text-[11px] text-[#6B6760] pt-2 border-t border-[#EFECE6]">
                <span>Ou experimente num ponto de SP:</span>
                <button
                  type="button"
                  onClick={() => handleSimulateLocation()}
                  className="font-medium text-[#183B2E] underline underline-offset-2 hover:text-[#122D23] cursor-pointer"
                >
                  Jardins / Paulista (SP)
                </button>
              </div>
            )}
          </div>

          <div className="rounded-xl border border-[#E5E0D8] bg-white p-4">
            <div className="flex items-center justify-between gap-2">
              <span className="text-xs font-semibold text-[#161614]">
                Ponto de referência POS (ST_Distance_Sphere)
              </span>
              <span className="font-mono text-xs tabular-nums text-[#6B6760]">
                {displayedList.length} no recorte
              </span>
            </div>

            <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
              {pois.map((poi) => {
                const selected = !isRadiusActive && activePoi?.id === poi.id;
                return (
                  <button
                    key={poi.id}
                    type="button"
                    onClick={() => {
                      if (isRadiusActive) {
                        setIsRadiusActive(false);
                      }
                      setActivePoiId(poi.id);
                    }}
                    className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-left text-xs transition-colors cursor-pointer ${
                      selected
                        ? 'border-[#183B2E] bg-[#183B2E]/5 font-semibold text-[#183B2E]'
                        : 'border-[#E5E0D8] bg-[#FAF9F6] text-[#4A4742] hover:bg-[#F2EFE9]'
                    }`}
                  >
                    <Navigation className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span className="truncate">{poi.nome}</span>
                  </button>
                );
              })}
            </div>
          </div>

          <div className="max-h-[440px] space-y-3 overflow-y-auto pr-1" data-testid="pos-map-results">
            {displayedList.map(({ imovel, distanceMeters }) => {
              const isSelected = selectedProperty?.id === imovel.id;
              return (
                <div
                  key={imovel.id}
                  onMouseEnter={() => setHoveredImovelId(imovel.id)}
                  onMouseLeave={() => setHoveredImovelId(null)}
                  className={`rounded-xl border p-4 transition-colors ${
                    isSelected
                      ? 'border-[#183B2E] bg-white shadow-xs'
                      : 'border-[#E5E0D8] bg-white hover:border-[#C7BFB3]'
                  }`}
                >
                  <div className="flex items-start justify-between gap-3">
                    <div>
                      <p className="text-xs text-[#6B6760]">
                        {imovel.bairro} · {imovel.areaMin} m² · {imovel.suitesMin}{' '}
                        {imovel.suitesMin === 1 ? 'suíte' : 'suítes'}
                      </p>
                      <h3 className="font-editorial mt-0.5 text-lg font-medium text-[#161614]">
                        {buildSeoDisplayTitle(imovel)}
                      </h3>
                    </div>
                    {isRadiusActive ? (
                      <span className="font-mono text-xs font-semibold tabular-nums text-[#1D4ED8] shrink-0 bg-blue-50 border border-blue-200/80 px-2 py-0.5 rounded-md">
                        {formatDistanceBr(distanceMeters)} de você
                      </span>
                    ) : (
                      <span className="font-mono text-xs font-medium tabular-nums text-[#183B2E] shrink-0">
                        {formatDistanceBr(distanceMeters)} do POI
                      </span>
                    )}
                  </div>

                  <div className="mt-3 flex items-center justify-between gap-3 border-t border-[#EFECE6] pt-3">
                    <span className="font-mono text-sm font-semibold tabular-nums text-[#161614]">
                      {fullCurrencyFmt.format(imovel.precoMin)}
                    </span>
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => setSelectedPinId(imovel.id)}
                        className="rounded-md border border-[#E5E0D8] px-2.5 py-1.5 text-xs font-medium text-[#4A4742] hover:bg-[#F2EFE9] cursor-pointer"
                      >
                        Destacar pino
                      </button>
                      <button
                        type="button"
                        onClick={() => onSelectImovel(imovel)}
                        className="rounded-md bg-[#183B2E] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#122D23] cursor-pointer"
                      >
                        Abrir ficha
                      </button>
                    </div>
                  </div>
                </div>
              );
            })}
            {displayedList.length === 0 && (
              <div className="rounded-xl border border-[#E5E0D8] bg-white p-6 text-center text-sm text-[#57544E]">
                {isRadiusActive ? (
                  <>
                    <p className="font-medium text-[#161614]">
                      Nenhum imóvel encontrado no raio de {selectedRadiusKm} km.
                    </p>
                    <p className="mt-1 text-xs text-[#6B6760]">
                      Tente ampliar o raio para ver opções na vizinhança.
                    </p>
                    <div className="mt-4 flex flex-wrap items-center justify-center gap-2">
                      {selectedRadiusKm < 5 && (
                        <button
                          type="button"
                          onClick={() => handleSelectRadius((selectedRadiusKm === 1 ? 3 : 5) as 1 | 3 | 5)}
                          className="rounded-md bg-[#2563EB] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#1D4ED8] cursor-pointer"
                        >
                          Ampliar para {selectedRadiusKm === 1 ? '3 km' : '5 km'}
                        </button>
                      )}
                      <button
                        type="button"
                        onClick={handleClearRadius}
                        className="rounded-md border border-[#D4CEC3] bg-white px-3 py-1.5 text-xs font-semibold text-[#161614] hover:bg-[#FAF9F6] cursor-pointer"
                      >
                        Desativar filtro de raio
                      </button>
                    </div>
                  </>
                ) : (
                  <>
                    Nenhum imóvel neste recorte. Clique em <strong>Afastar (−)</strong> ou{' '}
                    <strong>Enquadrar</strong> no mapa.
                  </>
                )}
              </div>
            )}
          </div>
        </div>

        {/* Right column: Interactive SVG + DOM Spatial Canvas */}
        <div className="space-y-4 lg:col-span-7">
          <div
            ref={canvasRef}
            data-testid="pos-map-canvas"
            onWheel={handleWheel}
            onPointerDown={handlePointerDown}
            onPointerMove={handlePointerMove}
            onPointerUp={handlePointerUp}
            onPointerCancel={handlePointerUp}
            className={`relative h-[520px] w-full overflow-hidden rounded-xl border border-[#E5E0D8] bg-[#EDE9DF] select-none ${
              isDragging ? 'cursor-grabbing' : 'cursor-grab'
            }`}
          >
            {/* Dynamic Geographic SVG Grid & Landmarks */}
            <svg
              aria-hidden="true"
              className="pointer-events-none absolute inset-0 h-full w-full"
              viewBox="0 0 1000 600"
              preserveAspectRatio="none"
            >
              <defs>
                <pattern id="sp-grid" width="50" height="50" patternUnits="userSpaceOnUse">
                  <path d="M 50 0 L 0 0 0 50" fill="none" stroke="#DED8CB" strokeWidth="1" />
                </pattern>
              </defs>
              <rect width="1000" height="600" fill="url(#sp-grid)" />
              <polyline
                points={RIO_PINHEIROS_COORDS.map(([la, ln]) => svgPoint(la, ln)).join(' ')}
                fill="none"
                stroke="#C9D7DB"
                strokeWidth="16"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
              <ellipse
                cx={(ibiraCenter.x * 10).toFixed(1)}
                cy={(ibiraCenter.y * 6).toFixed(1)}
                rx={ibiraRx}
                ry={ibiraRy}
                fill="#D5E0D2"
                stroke="#B7C9B2"
                strokeWidth="2"
              />
              {AVENIDAS_COORDS.map(([la1, ln1, la2, ln2], idx) => {
                const p1 = projectRaw(la1, ln1);
                const p2 = projectRaw(la2, ln2);
                return (
                  <line
                    key={idx}
                    x1={(p1.x * 10).toFixed(1)}
                    y1={(p1.y * 6).toFixed(1)}
                    x2={(p2.x * 10).toFixed(1)}
                    y2={(p2.y * 6).toFixed(1)}
                    stroke="#D7D0C2"
                    strokeWidth="5"
                    strokeLinecap="round"
                  />
                );
              })}

              {/* User Geolocation Radius Ellipse (1km, 3km, 5km) */}
              {isRadiusActive && userCoords && userPt && userRadiusSvg && (
                <g data-testid="user-radius-svg-layer">
                  <ellipse
                    cx={(userPt.x * 10).toFixed(1)}
                    cy={(userPt.y * 6).toFixed(1)}
                    rx={userRadiusSvg.rx}
                    ry={userRadiusSvg.ry}
                    fill="#3B82F6"
                    fillOpacity="0.09"
                    stroke="#2563EB"
                    strokeWidth="2.5"
                    strokeDasharray="8 5"
                  />
                  <circle
                    cx={(userPt.x * 10).toFixed(1)}
                    cy={(userPt.y * 6).toFixed(1)}
                    r="18"
                    fill="#3B82F6"
                    fillOpacity="0.22"
                  />
                  <circle
                    cx={(userPt.x * 10).toFixed(1)}
                    cy={(userPt.y * 6).toFixed(1)}
                    r="7"
                    fill="#1D4ED8"
                    stroke="#FFFFFF"
                    strokeWidth="2.5"
                  />
                </g>
              )}
            </svg>

            {/* User Location Badge on Canvas */}
            {isRadiusActive && userCoords && userPt && (
              <div
                style={{ left: `${userPt.x}%`, top: `${userPt.y}%` }}
                className="pointer-events-none absolute z-30 -translate-x-1/2 -translate-y-[145%] transition-all duration-200"
              >
                <div className="flex items-center gap-1.5 rounded-full border border-blue-600 bg-blue-600 px-2.5 py-1 text-[11px] font-bold text-white shadow-lg whitespace-nowrap">
                  <span className="relative flex h-2 w-2">
                    <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-200 opacity-75" />
                    <span className="relative inline-flex h-2 w-2 rounded-full bg-white" />
                  </span>
                  <span>Você ({selectedRadiusKm} km)</span>
                </div>
              </div>
            )}

            {/* Top-left Map Legend / Scale */}
            <div className="pointer-events-none absolute left-4 top-4 z-30 flex items-center gap-2 rounded-lg border border-[#D9D3C7] bg-[#FAF9F6]/95 px-3 py-1.5 text-xs text-[#4A4742]">
              <Compass className="h-3.5 w-3.5 text-[#183B2E]" aria-hidden="true" />
              <span>{activePreset.label}</span>
              <span className="font-mono text-[11px] text-[#6B6760] tabular-nums">
                · {viewportWidthKm}
              </span>
            </div>

            {/* Top-right Zoom Controls */}
            <div className="absolute right-4 top-4 z-30 flex items-center gap-1 rounded-lg border border-[#D9D3C7] bg-[#FAF9F6]/95 p-1 shadow-sm">
              {isRadiusActive && userCoords && (
                <button
                  type="button"
                  onClick={() =>
                    setBounds(
                      getRadiusBounds(userCoords.lat, userCoords.lng, selectedRadiusKm * 1000)
                    )
                  }
                  aria-label="Enquadrar raio ativo"
                  title="Enquadrar raio ativo"
                  className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-[11px] font-semibold text-[#1D4ED8] hover:bg-[#DBEAFE] cursor-pointer"
                >
                  <Crosshair className="h-3 w-3" aria-hidden="true" />
                  <span>Raio {selectedRadiusKm}km</span>
                </button>
              )}
              <button
                type="button"
                onClick={handleZoomIn}
                aria-label="Aproximar zoom"
                title="Aproximar zoom"
                className="inline-flex h-7 w-7 items-center justify-center rounded-md text-[#161614] hover:bg-[#E5E0D8] cursor-pointer"
              >
                <Plus className="h-3.5 w-3.5" aria-hidden="true" />
              </button>
              <button
                type="button"
                onClick={handleZoomOut}
                aria-label="Afastar zoom"
                title="Afastar zoom"
                className="inline-flex h-7 w-7 items-center justify-center rounded-md text-[#161614] hover:bg-[#E5E0D8] cursor-pointer"
              >
                <Minus className="h-3.5 w-3.5" aria-hidden="true" />
              </button>
              <button
                type="button"
                onClick={handleFitVisible}
                aria-label="Enquadrar imóveis"
                title="Enquadrar imóveis"
                className="inline-flex h-7 items-center gap-1 rounded-md px-2 text-[11px] font-semibold text-[#183B2E] hover:bg-[#E5E0D8] cursor-pointer"
              >
                <LocateFixed className="h-3 w-3" aria-hidden="true" />
                <span>Enquadrar</span>
              </button>
            </div>

            {/* POI Markers */}
            {visiblePois.map(({ poi, x, y }) => {
              const isActive = activePoi?.id === poi.id;
              return (
                <button
                  key={poi.id}
                  type="button"
                  onClick={() => setActivePoiId(poi.id)}
                  style={{ left: `${x}%`, top: `${y}%` }}
                  aria-label={`POI ${poi.nome}`}
                  className={`absolute z-10 -translate-x-1/2 -translate-y-1/2 rounded-md border px-2 py-0.5 text-[11px] font-medium transition-transform cursor-pointer whitespace-nowrap ${
                    isActive
                      ? 'scale-105 border-[#8F6B3E] bg-[#8F6B3E] text-white'
                      : 'border-[#C9C1B3] bg-[#FAF9F6]/95 text-[#4A4742] hover:border-[#8F6B3E]'
                  }`}
                >
                  {poi.nome.split('(')[0].trim()}
                </button>
              );
            })}

            {/* Property Price Pins (anti-overlap separated) */}
            {positionedPins.map(({ imovel, x, y }) => {
              const isSelected = selectedProperty?.id === imovel.id;
              const isHovered = hoveredImovelId === imovel.id;
              return (
                <button
                  key={imovel.id}
                  type="button"
                  onClick={() => setSelectedPinId(imovel.id)}
                  style={{ left: `${x}%`, top: `${y}%` }}
                  aria-label={`Imóvel ${buildSeoDisplayTitle(imovel)} - ${fullCurrencyFmt.format(imovel.precoMin)}`}
                  className={`absolute z-20 -translate-x-1/2 -translate-y-1/2 inline-flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono text-[11px] font-semibold tabular-nums transition-transform cursor-pointer whitespace-nowrap shadow-sm ${
                    isSelected || isHovered
                      ? 'z-30 scale-110 border-[#161614] bg-[#161614] text-white shadow-md'
                      : 'border-[#183B2E] bg-[#183B2E] text-white hover:scale-105'
                  }`}
                >
                  <MapPin className="h-3 w-3 shrink-0" aria-hidden="true" />
                  <span>R$ {shortPriceFmt.format(imovel.precoMin)}</span>
                </button>
              );
            })}

            {/* Selected Property Floating Card */}
            {selectedProperty && (
              <div className="absolute bottom-4 left-4 right-4 z-30 flex flex-col justify-between gap-3 rounded-xl border border-[#E5E0D8] bg-white/95 p-4 backdrop-blur-sm sm:flex-row sm:items-center">
                <div>
                  <p className="text-xs text-[#6B6760]">
                    {maskPublicStreet(selectedProperty.logradouro)
                      ? `${maskPublicStreet(selectedProperty.logradouro)} · `
                      : ''}
                    {selectedProperty.bairro}
                  </p>
                  <p className="font-editorial text-lg font-medium text-[#161614]">
                    {buildSeoDisplayTitle(selectedProperty)}
                  </p>
                  <p className="font-mono text-xs tabular-nums text-[#183B2E]">
                    {fullCurrencyFmt.format(selectedProperty.precoMin)} · {selectedProperty.areaMin} m² ·{' '}
                    {selectedProperty.latitude.toFixed(4)}, {selectedProperty.longitude.toFixed(4)}
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => onSelectImovel(selectedProperty)}
                  className="rounded-lg bg-[#183B2E] px-4 py-2 text-xs font-semibold text-white hover:bg-[#122D23] whitespace-nowrap shrink-0 cursor-pointer"
                >
                  Ver ficha completa
                </button>
              </div>
            )}
          </div>

          {/* Spatial SQL Query Preview */}
          <div className="rounded-xl border border-[#E5E0D8] bg-white p-4">
            <p className="text-xs font-semibold text-[#161614]">
              {isRadiusActive
                ? `Consulta Espacial por Raio de ${selectedRadiusKm} km (MariaDB 10.11 ST_Distance_Sphere + Redis)`
                : 'Consulta Spatial Index executada para este recorte (MariaDB 10.11 + Redis)'}
            </p>
            <pre
              data-testid="pos-map-sql-preview"
              className="mt-2 overflow-x-auto rounded-lg bg-[#161614] p-3 font-mono text-[11px] leading-relaxed text-[#E7E3DA]"
            >
              {spatialSql}
            </pre>
          </div>
        </div>
      </div>

      {/* Bloco LLM por página (/mapa) */}
      <section className="mt-8 rounded-xl border border-[#E5E0D8] bg-[#F2EFE9] p-6" data-testid="page-llm-block">
        <p className="text-xs font-semibold text-[#8F6B3E]">{pageLlm.eyebrow}</p>
        <h2 className="font-editorial mt-1 text-xl font-medium text-[#161614]">{pageLlm.headline}</h2>
        <p className="mt-2 text-sm leading-relaxed text-[#4A4742]">
          {pageLlm.summary} {pageLlm.marketInsight}
        </p>
        <p className="mt-2 text-xs text-[#6B6760]">{pageLlm.keywords.join(' · ')}</p>
      </section>
    </div>
  );
};
