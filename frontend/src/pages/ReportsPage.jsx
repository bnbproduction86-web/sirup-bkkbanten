import { useCallback, useEffect, useState } from 'react';
import { FileSpreadsheet, FileText, Printer } from 'lucide-react';
import api, { downloadBlob, extractErrorMessage } from '../services/api';
import { formatRupiah } from '../utils/format';
import { useAuth } from '../contexts/AuthContext';

export default function ReportsPage() {
  const { fiscalYear, hasPermission } = useAuth();
  const [catalog, setCatalog] = useState([]);
  const [users, setUsers] = useState([]);
  const [selectedType, setSelectedType] = useState('rka_vs_rup');
  const [filters, setFilters] = useState({
    user_id: '',
    status: '',
    procurement_way: '',
    date_from: '',
    date_to: '',
  });
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    api.get('/reports/catalog').then((res) => {
      setCatalog(res.data.data || []);
      setUsers(res.data.users || []);
    }).catch(() => {});
  }, [fiscalYear?.id]);

  const loadReport = useCallback(async () => {
    if (!selectedType) return;
    setLoading(true);
    setError('');
    try {
      const { data } = await api.get(`/reports/${selectedType}`, { params: filters });
      setReport(data);
    } catch (err) {
      setError(extractErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [selectedType, filters]);

  useEffect(() => {
    loadReport();
  }, [loadReport, fiscalYear?.id]);

  const numericCols = report?.numeric_columns || [];

  return (
    <div className="space-y-5">
      <div className="no-print bg-white rounded-2xl border border-slate-200 p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-navy-900">Laporan & Rekapitulasi (TA {fiscalYear?.year})</h2>
          <p className="text-xs text-slate-500">12 laporan terintegrasi sesuai hak akses, mendukung Export Excel, Export PDF, dan Cetak.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          {hasPermission('reports.export') && (
            <>
              <button
                type="button"
                onClick={() => downloadBlob(`/reports/${selectedType}/export-excel`, `laporan-${selectedType}-ta-${fiscalYear?.year}.xlsx`, filters)}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold"
              >
                <FileSpreadsheet className="w-4 h-4" /> Export Excel
              </button>
              <button
                type="button"
                onClick={() => downloadBlob(`/reports/${selectedType}/export-pdf`, `laporan-${selectedType}-ta-${fiscalYear?.year}.pdf`, filters)}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold"
              >
                <FileText className="w-4 h-4" /> Export PDF
              </button>
            </>
          )}
          <button
            type="button"
            onClick={() => window.print()}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-navy-900 hover:bg-navy-800 text-white text-xs font-semibold"
          >
            <Printer className="w-4 h-4" /> Print Laporan
          </button>
        </div>
      </div>

      {/* Filters */}
      <div className="no-print bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
        <div className="lg:col-span-2">
          <label className="block text-[11px] font-semibold text-slate-600 mb-1">Jenis Laporan</label>
          <select
            value={selectedType}
            onChange={(e) => setSelectedType(e.target.value)}
            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-medium"
          >
            {catalog.map((c) => (
              <option key={c.key} value={c.key}>{c.title}</option>
            ))}
          </select>
        </div>
        <div>
          <label className="block text-[11px] font-semibold text-slate-600 mb-1">Filter User</label>
          <select
            value={filters.user_id}
            onChange={(e) => setFilters({ ...filters, user_id: e.target.value })}
            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
          >
            <option value="">Semua User</option>
            {users.map((u) => (
              <option key={u.id} value={u.id}>{u.name} ({u.role})</option>
            ))}
          </select>
        </div>
        <div>
          <label className="block text-[11px] font-semibold text-slate-600 mb-1">Filter Status</label>
          <select
            value={filters.status}
            onChange={(e) => setFilters({ ...filters, status: e.target.value })}
            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
          >
            <option value="">Semua Status</option>
            <option value="draft">Draft</option>
            <option value="submitted_to_ppk">Diajukan ke PPK</option>
            <option value="revision_ppk">Revisi PPK</option>
            <option value="submitted_to_kpa">Diajukan ke KPA</option>
            <option value="revision_kpa">Revisi KPA</option>
            <option value="ready_for_publication">Siap Publikasi</option>
          </select>
        </div>
        <div>
          <label className="block text-[11px] font-semibold text-slate-600 mb-1">Cara Pengadaan</label>
          <select
            value={filters.procurement_way}
            onChange={(e) => setFilters({ ...filters, procurement_way: e.target.value })}
            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
          >
            <option value="">Semua</option>
            <option value="penyedia">Penyedia</option>
            <option value="swakelola">Swakelola</option>
          </select>
        </div>
        <div>
          <label className="block text-[11px] font-semibold text-slate-600 mb-1">Periode Dibuat (Dari)</label>
          <input
            type="date"
            value={filters.date_from}
            onChange={(e) => setFilters({ ...filters, date_from: e.target.value })}
            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
          />
        </div>
      </div>

      {error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}

      {/* Report Table */}
      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div className="px-6 py-4 border-b border-slate-200">
          <div className="text-xs font-semibold text-slate-500 uppercase">Balai Kekarantinaan Kesehatan Kelas I Banten</div>
          <h3 className="text-base font-bold text-navy-900">{report?.title || 'Laporan'} — TA {fiscalYear?.year}</h3>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead className="bg-navy-900 text-white">
              <tr>
                {(report?.headings || []).map((h, i) => (
                  <th key={i} className={`px-3 py-3 ${numericCols.includes(i) ? 'text-right' : 'text-left'}`}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr><td colSpan={report?.headings?.length || 13} className="px-4 py-8 text-center text-slate-500">Menghitung laporan...</td></tr>
              ) : (report?.rows || []).length === 0 ? (
                <tr><td colSpan={report?.headings?.length || 13} className="px-4 py-8 text-center text-slate-500">Tidak ada data untuk filter ini.</td></tr>
              ) : (
                report.rows.map((row, ri) => (
                  <tr key={ri} className="hover:bg-slate-50">
                    {row.map((cell, ci) => (
                      <td key={ci} className={`px-3 py-2.5 ${numericCols.includes(ci) ? 'text-right font-semibold whitespace-nowrap' : ''}`}>
                        {numericCols.includes(ci) ? formatRupiah(cell) : cell}
                      </td>
                    ))}
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        {report?.summary && (
          <div className="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-wrap gap-6 text-xs">
            {Object.entries(report.summary).map(([k, v]) => (
              <div key={k}>
                <span className="text-slate-500 capitalize">{k.replaceAll('_', ' ')}: </span>
                <strong className="text-navy-900">
                  {k.includes('pagu') || k.includes('nilai') || k.includes('sisa') || k.includes('teralokasi') || k.includes('anggaran')
                    ? formatRupiah(v)
                    : v}
                </strong>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
