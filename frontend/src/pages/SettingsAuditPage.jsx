import { useCallback, useEffect, useState } from 'react';
import { Save, ShieldAlert } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { formatDateTime } from '../utils/format';
import { useAuth } from '../contexts/AuthContext';
import Pagination from '../components/Pagination';

export default function SettingsAuditPage() {
  const { hasPermission, refreshMe } = useAuth();
  const [tab, setTab] = useState(hasPermission('settings.manage') ? 'settings' : 'audit');
  const [settings, setSettings] = useState([]);
  const [logs, setLogs] = useState({ data: [], meta: null });
  const [search, setSearch] = useState('');
  const [moduleFilter, setModuleFilter] = useState('');
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const loadSettings = useCallback(async () => {
    if (!hasPermission('settings.manage')) return;
    try {
      const { data } = await api.get('/settings');
      setSettings(data.data || []);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  }, [hasPermission]);

  const loadLogs = useCallback(async (page = 1) => {
    if (!hasPermission('audit_logs.view')) return;
    try {
      const { data } = await api.get('/audit-logs', {
        params: { search, module: moduleFilter, page, per_page: 20 },
      });
      setLogs({
        data: data.data || [],
        meta: { current_page: data.current_page, last_page: data.last_page, per_page: data.per_page, total: data.total },
      });
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  }, [hasPermission, search, moduleFilter]);

  useEffect(() => {
    loadSettings();
    loadLogs(1);
  }, [loadSettings, loadLogs]);

  const handleSaveSettings = async (e) => {
    e.preventDefault();
    setError('');
    setMessage('');
    try {
      const { data } = await api.put('/settings', {
        settings: settings.map((s) => ({ key: s.key, value: String(s.value ?? '') })),
      });
      setSettings(data.data || []);
      setMessage(data.message);
      await refreshMe();
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  return (
    <div className="space-y-5">
      <div className="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-navy-900">Pengaturan Aplikasi & Audit Log</h2>
          <p className="text-xs text-slate-500">Konfigurasi sistem SIRUP BKK BANTEN dan jejak audit seluruh aktivitas pengguna.</p>
        </div>
        <div className="flex gap-2">
          {hasPermission('settings.manage') && (
            <button type="button" onClick={() => setTab('settings')} className={`px-4 py-2 rounded-xl text-xs font-semibold ${tab === 'settings' ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-700'}`}>
              Pengaturan
            </button>
          )}
          {hasPermission('audit_logs.view') && (
            <button type="button" onClick={() => setTab('audit')} className={`px-4 py-2 rounded-xl text-xs font-semibold ${tab === 'audit' ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-700'}`}>
              Audit Log
            </button>
          )}
        </div>
      </div>

      {error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}
      {message && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800">{message}</div>}

      {tab === 'settings' ? (
        <form onSubmit={handleSaveSettings} className="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
          {settings.map((s) => (
            <div key={s.key} className="grid grid-cols-1 md:grid-cols-3 gap-3 items-center pb-4 border-b border-slate-100 last:border-0">
              <div>
                <div className="text-sm font-semibold text-navy-900">{s.label || s.key}</div>
                <div className="text-xs text-slate-500">{s.description}</div>
              </div>
              <div className="md:col-span-2">
                {s.type === 'boolean' ? (
                  <select
                    value={s.value}
                    onChange={(e) => setSettings((prev) => prev.map((x) => (x.key === s.key ? { ...x, value: e.target.value } : x)))}
                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                  >
                    <option value="true">Ya (Diizinkan)</option>
                    <option value="false">Tidak (Dibatasi)</option>
                  </select>
                ) : (
                  <input
                    type={s.type === 'integer' ? 'number' : 'text'}
                    value={s.value || ''}
                    onChange={(e) => setSettings((prev) => prev.map((x) => (x.key === s.key ? { ...x, value: e.target.value } : x)))}
                    className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                  />
                )}
              </div>
            </div>
          ))}
          <div className="flex justify-end">
            <button type="submit" className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-navy-900 text-white text-sm font-semibold">
              <Save className="w-4 h-4" /> Simpan Pengaturan
            </button>
          </div>
        </form>
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="p-4 border-b border-slate-200 flex flex-wrap gap-3">
            <input
              type="text"
              placeholder="Cari aktivitas..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="rounded-xl border border-slate-300 px-3 py-2 text-sm sm:w-72"
            />
            <select value={moduleFilter} onChange={(e) => setModuleFilter(e.target.value)} className="rounded-xl border border-slate-300 px-3 py-2 text-sm">
              <option value="">Semua Modul</option>
              <option value="auth">Auth</option>
              <option value="fiscal_years">Tahun Anggaran</option>
              <option value="users">Pengguna</option>
              <option value="rka_imports">Import RKA</option>
              <option value="rup_packages">Paket RUP</option>
              <option value="rup_approvals">Persetujuan</option>
              <option value="sirup_lkpp">SiRUP LKPP</option>
            </select>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-navy-900 text-white">
                <tr>
                  <th className="px-4 py-3 text-left">Waktu</th>
                  <th className="px-4 py-3 text-left">Pengguna</th>
                  <th className="px-4 py-3 text-left">Modul / Aksi</th>
                  <th className="px-4 py-3 text-left">Deskripsi</th>
                  <th className="px-4 py-3 text-left">IP</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {logs.data.map((log) => (
                  <tr key={log.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3 whitespace-nowrap text-slate-500">{formatDateTime(log.created_at)}</td>
                    <td className="px-4 py-3 font-medium">{log.user?.name || 'System'}</td>
                    <td className="px-4 py-3 font-mono">
                      <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100">
                        <ShieldAlert className="w-3 h-3 text-navy-700" />
                        {log.module}.{log.action}
                      </span>
                    </td>
                    <td className="px-4 py-3">{log.description}</td>
                    <td className="px-4 py-3 font-mono text-slate-500">{log.ip_address || '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination meta={logs.meta} onPageChange={loadLogs} />
        </div>
      )}
    </div>
  );
}
