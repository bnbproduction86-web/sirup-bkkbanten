import { RUP_STATUS_META, SIRUP_INTEGRATION_META } from '../utils/format';

export function RupStatusBadge({ status }) {
  const meta = RUP_STATUS_META[status] || { label: status, cls: 'bg-slate-100 text-slate-700 border-slate-300' };
  return (
    <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ${meta.cls}`}>
      {meta.label}
    </span>
  );
}

export function SirupStatusBadge({ status }) {
  const meta = SIRUP_INTEGRATION_META[status] || { label: status, cls: 'bg-slate-100 text-slate-700 border-slate-300' };
  return (
    <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ${meta.cls}`}>
      {meta.label}
    </span>
  );
}
