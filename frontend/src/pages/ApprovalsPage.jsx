import { useCallback, useEffect, useState } from 'react';
import { CheckCircle2, RotateCcw, History, ListChecks, Eye } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { formatDateTime, formatNumber, formatRupiah } from '../utils/format';
import { useAuth } from '../contexts/AuthContext';
import { RupStatusBadge } from '../components/StatusBadge';
import Pagination from '../components/Pagination';
import Modal from '../components/Modal';

export default function ApprovalsPage() {
  const { fiscalYear, hasPermission, hasRole } = useAuth();
  const [tab, setTab] = useState('queue');
  const [scope, setScope] = useState('pending');
  const [queue, setQueue] = useState({ data: [], meta: null });
  const [history, setHistory] = useState({ data: [], meta: null });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const [detailPkg, setDetailPkg] = useState(null);
  const [actionModal, setActionModal] = useState(null);
  const [notes, setNotes] = useState('');

  const loadQueue = useCallback(async (page = 1) => {
    setLoading(true);
    setError('');
    try {
      const { data } = await api.get('/approvals/queue', { params: { scope, page, per_page: 15 } });
      setQueue({
        data: data.data || [],
        meta: { current_page: data.current_page, last_page: data.last_page, per_page: data.per_page, total: data.total },
      });
    } catch (err) {
      setError(extractErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [scope]);

  const loadHistory = useCallback(async (page = 1) => {
    setLoading(true);
    setError('');
    try {
      const { data } = await api.get('/approvals/history', { params: { page, per_page: 20 } });
      setHistory({
        data: data.data || [],
        meta: { current_page: data.current_page, last_page: data.last_page, per_page: data.per_page, total: data.total },
      });
    } catch (err) {
      setError(extractErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (tab === 'queue') loadQueue(1);
    else loadHistory(1);
  }, [tab, loadQueue, loadHistory, fiscalYear?.id]);

  const handleAction = async (e) => {
    e.preventDefault();
    if (!actionModal) return;
    const { type, pkg } = actionModal;
    const urls = {
      approve_ppk: `/rup-packages/${pkg.id}/approve-ppk`,
      revise_ppk: `/rup-packages/${pkg.id}/revise-ppk`,
      approve_kpa: `/rup-packages/${pkg.id}/approve-kpa`,
      revise_kpa: `/rup-packages/${pkg.id}/revise-kpa`,
    };

    try {
      const { data } = await api.post(urls[type], { notes });
      setMessage(data.message);
      setActionModal(null);
      setNotes('');
      loadQueue(queue.meta?.current_page || 1);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  return (
    <div className="space-y-5">
      <div className="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-navy-900">Workflow Persetujuan & Revisi Paket RUP</h2>
          <p className="text-xs text-slate-500">Alur berjenjang: Tim Kerja → PPK → KPA → Siap Publikasi (TA {fiscalYear?.year})</p>
        </div>
        <div className="flex gap-2">
          <button
            type="button"
            onClick={() => setTab('queue')}
            className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold ${
              tab === 'queue' ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            <ListChecks className="w-4 h-4" /> Antrean Pemeriksaan
          </button>
          <button
            type="button"
            onClick={() => setTab('history')}
            className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold ${
              tab === 'history' ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-700'
            }`}
          >
            <History className="w-4 h-4" /> Riwayat Persetujuan
          </button>
        </div>
      </div>

      {error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}
      {message && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800">{message}</div>}

      {tab === 'queue' ? (
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="px-5 py-3 border-b border-slate-200 flex items-center gap-2">
            <button
              type="button"
              onClick={() => setScope('pending')}
              className={`px-3 py-1.5 rounded-lg text-xs font-semibold ${scope === 'pending' ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-700'}`}
            >
              Menunggu Persetujuan
            </button>
            <button
              type="button"
              onClick={() => setScope('all')}
              className={`px-3 py-1.5 rounded-lg text-xs font-semibold ${scope === 'all' ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-700'}`}
            >
              Semua dalam Kewenangan
            </button>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-navy-900 text-white">
                <tr>
                  <th className="px-4 py-3 text-left">Kode Paket</th>
                  <th className="px-4 py-3 text-left">Nama Paket</th>
                  <th className="px-4 py-3 text-left">Jenis / Metode</th>
                  <th className="px-4 py-3 text-left">PPK</th>
                  <th className="px-4 py-3 text-right">Pagu</th>
                  <th className="px-4 py-3 text-left">Status</th>
                  <th className="px-4 py-3 text-right">Tindakan</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-500">Memuat antrean...</td></tr>
                ) : queue.data.length === 0 ? (
                  <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-500">Tidak ada paket pada antrean ini.</td></tr>
                ) : (
                  queue.data.map((pkg) => (
                    <tr key={pkg.id} className="hover:bg-slate-50">
                      <td className="px-4 py-3 font-mono font-semibold">{pkg.package_code}</td>
                      <td className="px-4 py-3">
                        <div className="font-semibold text-slate-900">{pkg.name}</div>
                        <div className="text-[11px] text-slate-500">Penyusun: {pkg.creator?.name}</div>
                      </td>
                      <td className="px-4 py-3">{pkg.procurement_type?.name} • {pkg.procurement_method?.name}</td>
                      <td className="px-4 py-3">{pkg.ppk_user?.name || '-'}</td>
                      <td className="px-4 py-3 text-right font-bold">{formatRupiah(pkg.total_pagu)}</td>
                      <td className="px-4 py-3"><RupStatusBadge status={pkg.status} /></td>
                      <td className="px-4 py-3 text-right whitespace-nowrap space-x-1.5">
                        <button
                          type="button"
                          onClick={async () => {
                            try {
                              const { data } = await api.get(`/rup-packages/${pkg.id}`);
                              setDetailPkg(data.data);
                            } catch (err) {
                              setError(extractErrorMessage(err));
                            }
                          }}
                          className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-300 hover:bg-slate-100"
                        >
                          <Eye className="w-3.5 h-3.5" /> Detail
                        </button>
                        {(hasRole('PPK') || hasRole('Superadmin')) && hasPermission('rup.approve_ppk') && pkg.status === 'submitted_to_ppk' && (
                          <>
                            <button
                              type="button"
                              onClick={() => { setNotes(''); setActionModal({ type: 'approve_ppk', pkg }); }}
                              className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold"
                            >
                              <CheckCircle2 className="w-3.5 h-3.5" /> Setujui PPK
                            </button>
                            <button
                              type="button"
                              onClick={() => { setNotes(''); setActionModal({ type: 'revise_ppk', pkg }); }}
                              className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-600 text-white font-semibold"
                            >
                              <RotateCcw className="w-3.5 h-3.5" /> Revisi
                            </button>
                          </>
                        )}
                        {(hasRole('KPA') || hasRole('Superadmin')) && hasPermission('rup.approve_kpa') && pkg.status === 'submitted_to_kpa' && (
                          <>
                            <button
                              type="button"
                              onClick={() => { setNotes(''); setActionModal({ type: 'approve_kpa', pkg }); }}
                              className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white font-semibold"
                            >
                              <CheckCircle2 className="w-3.5 h-3.5" /> Setujui KPA
                            </button>
                            <button
                              type="button"
                              onClick={() => { setNotes(''); setActionModal({ type: 'revise_kpa', pkg }); }}
                              className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-600 text-white font-semibold"
                            >
                              <RotateCcw className="w-3.5 h-3.5" /> Revisi
                            </button>
                          </>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
          <Pagination meta={queue.meta} onPageChange={loadQueue} />
        </div>
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-navy-900 text-white">
                <tr>
                  <th className="px-4 py-3 text-left">Waktu</th>
                  <th className="px-4 py-3 text-left">Paket RUP</th>
                  <th className="px-4 py-3 text-left">Pengguna / Role</th>
                  <th className="px-4 py-3 text-left">Transisi Status</th>
                  <th className="px-4 py-3 text-left">Catatan</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {history.data.map((row) => (
                  <tr key={row.id}>
                    <td className="px-4 py-3 text-slate-500 whitespace-nowrap">{formatDateTime(row.acted_at)}</td>
                    <td className="px-4 py-3">
                      <span className="font-mono font-semibold">{row.rup_package?.package_code}</span> — {row.rup_package?.name}
                    </td>
                    <td className="px-4 py-3">{row.user?.name} ({row.role_name})</td>
                    <td className="px-4 py-3">{row.from_status} → <strong>{row.to_status}</strong></td>
                    <td className="px-4 py-3">{row.notes || '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination meta={history.meta} onPageChange={loadHistory} />
        </div>
      )}

      <Modal
        open={Boolean(detailPkg)}
        onClose={() => setDetailPkg(null)}
        title={detailPkg ? `Detail Paket: ${detailPkg.package_code}` : ''}
        subtitle={detailPkg?.name}
        maxWidth="max-w-3xl"
      >
        {detailPkg && (
          <div className="space-y-4 text-xs">
            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
              <div><span className="text-slate-500">Pagu Paket:</span><div className="font-bold text-navy-900">{formatRupiah(detailPkg.total_pagu)}</div></div>
              <div><span className="text-slate-500">Cara / Jenis:</span><div className="font-semibold uppercase">{detailPkg.procurement_way} • {detailPkg.procurement_type?.name}</div></div>
              <div><span className="text-slate-500">Metode:</span><div className="font-semibold">{detailPkg.procurement_method?.name}</div></div>
              <div><span className="text-slate-500">Volume / Satuan:</span><div className="font-semibold">{formatNumber(detailPkg.volume)} {detailPkg.unit}</div></div>
              <div><span className="text-slate-500">Penggunaan PDN:</span><div className="font-semibold">{detailPkg.domestic_product_usage === 'tidak' ? 'Tidak (Non-PDN)' : 'Ya (Produk Dalam Negeri)'}</div></div>
              <div><span className="text-slate-500">Waktu Pemilihan:</span><div className="font-semibold">{detailPkg.selection_schedule || '-'}</div></div>
              <div><span className="text-slate-500">Waktu Pelaksanaan:</span><div className="font-semibold">{detailPkg.execution_schedule || '-'}</div></div>
              <div><span className="text-slate-500">Waktu Pemanfaatan:</span><div className="font-semibold">{detailPkg.utilization_schedule || '-'}</div></div>
              <div><span className="text-slate-500">Lokasi:</span><div className="font-semibold">{detailPkg.location || '-'}</div></div>
              <div className="col-span-2 sm:col-span-3"><span className="text-slate-500">Spesifikasi:</span><div className="font-medium mt-0.5">{detailPkg.specification || '-'}</div></div>
            </div>
            <div>
              <h4 className="font-bold text-navy-900 mb-1.5">Sumber Anggaran RKA</h4>
              <div className="border border-slate-200 rounded-xl overflow-hidden">
                <table className="w-full">
                  <thead className="bg-slate-100">
                    <tr><th className="px-3 py-2 text-left">Akun</th><th className="px-3 py-2 text-left">Uraian</th><th className="px-3 py-2 text-right">Alokasi</th></tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {(detailPkg.budgets || []).map((b) => (
                      <tr key={b.id}>
                        <td className="px-3 py-2 font-mono">{b.budget_account?.account_code}</td>
                        <td className="px-3 py-2">{b.budget_account?.description}</td>
                        <td className="px-3 py-2 text-right font-semibold">{formatRupiah(b.allocated_amount)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        )}
      </Modal>

      <Modal
        open={Boolean(actionModal)}
        onClose={() => setActionModal(null)}
        title={actionModal?.type?.startsWith('approve') ? 'Persetujuan Paket RUP' : 'Pengembalian Revisi Paket RUP'}
        subtitle={actionModal ? `${actionModal.pkg.package_code} — ${actionModal.pkg.name}` : ''}
        maxWidth="max-w-lg"
      >
        <form onSubmit={handleAction} className="space-y-4">
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">
              Catatan Pemeriksaan {actionModal?.type?.startsWith('revise') ? '*' : '(Opsional)'}
            </label>
            <textarea
              rows={3}
              required={Boolean(actionModal?.type?.startsWith('revise'))}
              minLength={actionModal?.type?.startsWith('revise') ? 5 : 0}
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              className="w-full rounded-xl border border-slate-300 p-2.5 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setActionModal(null)} className="px-4 py-2 rounded-xl border border-slate-300 text-sm">
              Batal
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-navy-900 text-white text-sm font-semibold">
              Simpan Keputusan
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
