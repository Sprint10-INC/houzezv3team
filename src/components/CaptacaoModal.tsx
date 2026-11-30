import React, { useState } from 'react';
import { Building2, MessageCircle, X } from 'lucide-react';
import type { Corretor } from '../domain/types';

interface CaptacaoModalProps {
  open: boolean;
  onClose: () => void;
  corretor: Corretor;
}

export const CaptacaoModal: React.FC<CaptacaoModalProps> = ({ open, onClose, corretor }) => {
  const [finalidade, setFinalidade] = useState('Venda');
  const [bairro, setBairro] = useState('');
  const [tipoImovel, setTipoImovel] = useState('Apartamento');
  const [metragem, setMetragem] = useState('');
  const [observacao, setObservacao] = useState('');

  if (!open) return null;

  const waMessage = [
    `Olá ${corretor.nome} (${corretor.creciExibicao}), gostaria de anunciar/captar meu imóvel no Houzez V2.`,
    `Finalidade: ${finalidade}.`,
    `Tipo: ${tipoImovel}.`,
    bairro.trim() ? `Bairro: ${bairro.trim()}.` : '',
    metragem.trim() ? `Metragem aprox.: ${metragem.trim()} m².` : '',
    observacao.trim() ? `Observações: ${observacao.trim()}` : '',
  ]
    .filter(Boolean)
    .join(' ');

  const waHref = `https://wa.me/${corretor.whatsappE164.replace(/\D+/g, '')}?text=${encodeURIComponent(waMessage)}`;

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-labelledby="captacao-dialog-title"
      className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
    >
      <div className="w-full max-w-lg rounded-xl border border-[#E5E0D8] bg-white p-6 shadow-2xl">
        <div className="flex items-start justify-between gap-4">
          <div>
            <p className="text-xs font-semibold text-[#8F6B3E] flex items-center gap-1.5">
              <Building2 className="h-3.5 w-3.5" aria-hidden="true" />
              Captação &amp; Avaliação Consultiva
            </p>
            <h2 id="captacao-dialog-title" className="font-editorial mt-1 text-2xl font-medium text-[#161614]">
              Anunciar / Captar Imóvel
            </h2>
          </div>
          <button
            type="button"
            aria-label="Fechar janela de captação"
            onClick={onClose}
            className="rounded-md p-1.5 text-[#57544E] hover:bg-[#FAF9F6] hover:text-[#161614] cursor-pointer"
          >
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </div>

        <p className="mt-2 text-xs leading-relaxed text-[#57544E]">
          Preencha os dados básicos do seu imóvel para enviar diretamente via WhatsApp para{' '}
          <strong className="text-[#161614]">{corretor.nome}</strong> ({corretor.creciExibicao}).
        </p>

        <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label htmlFor="cap-finalidade" className="block text-xs font-semibold text-[#161614]">
              Finalidade
            </label>
            <select
              id="cap-finalidade"
              value={finalidade}
              onChange={(e) => setFinalidade(e.target.value)}
              className="mt-1 w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2 text-sm text-[#161614]"
            >
              <option value="Venda">Venda</option>
              <option value="Locação">Aluguel / Locação</option>
              <option value="Permuta">Permuta</option>
              <option value="Venda ou Permuta">Venda ou Permuta</option>
            </select>
          </div>
          <div>
            <label htmlFor="cap-tipo" className="block text-xs font-semibold text-[#161614]">
              Tipologia
            </label>
            <select
              id="cap-tipo"
              value={tipoImovel}
              onChange={(e) => setTipoImovel(e.target.value)}
              className="mt-1 w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2 text-sm text-[#161614]"
            >
              <option value="Apartamento">Apartamento</option>
              <option value="Cobertura">Cobertura</option>
              <option value="Casa / Sobrado">Casa / Sobrado</option>
              <option value="Studio / Loft">Studio / Loft</option>
              <option value="Comercial / Terreno">Comercial / Terreno</option>
            </select>
          </div>
          <div>
            <label htmlFor="cap-bairro" className="block text-xs font-semibold text-[#161614]">
              Bairro / Região
            </label>
            <input
              id="cap-bairro"
              type="text"
              value={bairro}
              onChange={(e) => setBairro(e.target.value)}
              placeholder="Ex.: Jardins, Itaim Bibi, Moema..."
              className="mt-1 w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2 text-sm text-[#161614]"
            />
          </div>
          <div>
            <label htmlFor="cap-metragem" className="block text-xs font-semibold text-[#161614]">
              Área privativa aprox. (m²)
            </label>
            <input
              id="cap-metragem"
              type="text"
              value={metragem}
              onChange={(e) => setMetragem(e.target.value)}
              placeholder="Ex.: 140"
              className="mt-1 w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2 text-sm text-[#161614]"
            />
          </div>
          <div className="sm:col-span-2">
            <label htmlFor="cap-obs" className="block text-xs font-semibold text-[#161614]">
              Detalhes (dormitórios, vagas, disponibilidade para fotos)
            </label>
            <textarea
              id="cap-obs"
              rows={2}
              value={observacao}
              onChange={(e) => setObservacao(e.target.value)}
              placeholder="Descreva brevemente o imóvel..."
              className="mt-1 w-full rounded-lg border border-[#E5E0D8] bg-[#FAF9F6] px-3 py-2 text-sm text-[#161614]"
            />
          </div>
        </div>

        <div className="mt-5 flex flex-wrap items-center justify-end gap-3">
          <button
            type="button"
            onClick={onClose}
            className="rounded-lg border border-[#E5E0D8] px-4 py-2 text-xs font-semibold text-[#57544E] hover:bg-[#FAF9F6] cursor-pointer"
          >
            Cancelar
          </button>
          <a
            href={waHref}
            target="_blank"
            rel="noopener noreferrer"
            onClick={onClose}
            className="inline-flex items-center gap-2 rounded-lg bg-[#183B2E] px-4 py-2.5 text-xs font-semibold text-white hover:bg-[#122D23]"
          >
            <MessageCircle className="h-3.5 w-3.5" aria-hidden="true" />
            <span>Enviar Captação no WhatsApp</span>
          </a>
        </div>
      </div>
    </div>
  );
};
