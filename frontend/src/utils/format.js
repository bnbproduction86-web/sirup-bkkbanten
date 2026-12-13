export function formatRupiah(value) {
  const num = Number(value || 0);
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  }).format(num);
}

export function formatNumber(value) {
  const num = Number(value || 0);
  return new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 2,
  }).format(num);
}

export function formatDateTime(value) {
  if (!value) return '-';
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return String(value);
  return new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(d);
}

export const RUP_STATUS_META = {
  draft: { label: 'Draft', cls: 'bg-slate-100 text-slate-700 border-slate-300' },
  submitted_to_ppk: { label: 'Diajukan ke PPK', cls: 'bg-amber-50 text-amber-800 border-amber-300' },
  revision_ppk: { label: 'Revisi PPK', cls: 'bg-rose-50 text-rose-800 border-rose-300' },
  approved_ppk: { label: 'Disetujui PPK', cls: 'bg-sky-50 text-sky-800 border-sky-300' },
  submitted_to_kpa: { label: 'Diajukan ke KPA', cls: 'bg-indigo-50 text-indigo-800 border-indigo-300' },
  revision_kpa: { label: 'Revisi KPA', cls: 'bg-rose-50 text-rose-800 border-rose-300' },
  approved_kpa: { label: 'Disetujui KPA', cls: 'bg-emerald-50 text-emerald-800 border-emerald-300' },
  ready_for_publication: { label: 'Siap Publikasi', cls: 'bg-emerald-100 text-emerald-900 border-emerald-400' },
};

export const SIRUP_INTEGRATION_META = {
  not_synced: { label: 'Belum Siap', cls: 'bg-slate-100 text-slate-700 border-slate-300' },
  ready_to_export: { label: 'Siap Export', cls: 'bg-sky-50 text-sky-800 border-sky-300' },
  exported: { label: 'Sudah Export', cls: 'bg-amber-50 text-amber-800 border-amber-300' },
  published_manual: { label: 'Terpublikasi SiRUP', cls: 'bg-emerald-100 text-emerald-900 border-emerald-400' },
  sync_failed: { label: 'Gagal Validasi', cls: 'bg-rose-50 text-rose-800 border-rose-300' },
};
