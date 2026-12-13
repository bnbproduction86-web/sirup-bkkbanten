import { useCallback, useEffect, useState } from 'react';
import { Download, RefreshCw, CheckSquare, Info } from 'lucide-react';
import api, { downloadBlob, extractErrorMessage } from '../services/api';
import { formatDateTime, formatRupiah } from '../utils/format';
import { useAuth } from '../contexts/AuthContext';
import { SirupStatusBadge } from '../components/StatusBadge';
import Pagination from '../components/Pagination';
import Modal from '../components/Modal';

export default function SirupLkppPage() {
  const { fiscalYear } = useAuth();
  const [publications, setPublications] = useState({ data: [], meta: null });
  const [summary, setSummary] = useState({});
  const [statusFilter, setStatusFilter] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const [publishModal, setPublishModal] = useState(null);
  const [pubForm, setPubForm] = useState({ lkpp_rup_id: '', published_at: '', sync_notes: '' });

  const loadData = useCallback(async (page = 1) => {
    setLoading(true);
    setError('');
    try {
      const { data } = await api.get('/sirup-lkpp', {
        params: { integration_status: statusFilter, page, per_page: 15 },
      });
      setPublications({
        data: data.publications.data || [],
        meta: {
          current_page: data.publications.current_page,
          last_page: data.publications.last_page,
          per_page: data.publications.per_page,
          total: data.publications.total,
        },
      });
      setSummary(data.summary || {});
    } catch (err) {
      setError(extractErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [statusFilter]);

  useEffect(() => {
    loadData(1);
  }, [loadData, fiscalYear?.id]);

  const handleExport = async () => {
    setError('');
    try {
      await downloadBlob('/sirup-lkpp/export', `sirup-lkpp-export-${fiscalYear?.year}.xlsx`);
      setMessage('File siap publikasi SiRUP LKPP berhasil diekspor dan status paket diperbarui.');
      loadData(1);
    } catch (err) {
      setError(extractErrorMessage(err, 'Belum ada paket siap ekspor.'));
    }
  };

  const handleRevalidate = async (packageId) => {
    try {
      const { data } = await api.post(`/sirup-lkpp/${packageId}/revalidate`);
      setMessage(data.message);
      loadData(publications.meta?.current_page || 1);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const handleMarkPublished = async (e) => {
    e.preventDefault();
    if (!publishModal) return;
    try {
      const { data } = await api.post(`/sirup-lkpp/${publishModal.id}/mark-published`, pubForm);
      setMessage(data.message);
      setPublishModal(null);
      loadData(publications.meta?.current_page || 1);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  return (
    <div className="space-y-5">
      <div className="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-navy-900">Kesiapan Integrasi & Publikasi SiRUP LKPP</h2>
          <p className="text-xs text-slate-500">
            Lapisan staging terpisah untuk memetakan, memvalidasi, mengekspor, dan mencatat ID RUP LKPP pasca persetujuan KPA.
          </p>
        </div>
        <button
          type="button"
          onClick={handleExport}
          className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold self-start"
        >
          <Download className="w-4 h-4" />
          Export Data SiRUP LKPP (.xlsx)
        </button>
      </div>

      <div className="p-4 rounded-2xl bg-sky-50 border border-sky-200 text-xs text-sky-900 flex items-start gap-3">
        <Info className="w-5 h-5 text-sky-700 shrink-0 mt-0.5" />
        <div>
          <strong>Catatan Alur Publikasi:</strong> Persetujuan KPA menandai paket sebagai <em>Siap Publikasi</em> secara internal. Publikasi ke portal resmi SiRUP LKPP dilakukan dengan mengekspor template terpetakan di bawah ini, lalu mencatat nomor <strong>ID RUP LKPP</strong> resmi setelah paket diunggah/diumumkan pada portal LKPP.
        </div>
      </div>

      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white rounded-2xl border border-slate-200 p-4">
          <div className="text-xs text-slate-500">Siap Export</div>
          <div className="text-xl font-bold text-sky-700">{summary.ready_to_export || 0}</div>
        </div>
        <div className="bg-white rounded-2xl border border-slate-200 p-4">
          <div className="text-xs text-slate-500">Sudah Export (Batch)</div>
          <div className="text-xl font-bold text-amber-700">{summary.exported || 0}</div>
        </div>
        <div className="bg-white rounded-2xl border border-slate-200 p-4">
          <div className="text-xs text-slate-500">Terpublikasi SiRUP LKPP</div>
          <div className="text-xl font-bold text-emerald-700">{summary.published_manual || 0}</div>
        </div>
        <div className="bg-white rounded-2xl border border-slate-200 p-4">
          <div className="text-xs text-slate-500">Kelengkapan Belum Valid</div>
          <div className="text-xl font-bold text-rose-700">{summary.incomplete || 0}</div>
        </div>
      </div>

      {error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}
      {message && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800">{message}</div>}

      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div className="px-5 py-3 border-b border-slate-200 flex items-center justify-between gap-3">
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="rounded-xl border border-slate-300 px-3 py-1.5 text-xs"
          >
            <option value="">Semua Status Integrasi</option>
            <option value="ready_to_export">Siap Export</option>
            <option value="exported">Sudah Export</option>
            <option value="published_manual">Terpublikasi SiRUP</option>
            <option value="not_synced">Belum Lengkap</option>
          </select>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead className="bg-navy-900 text-white">
              <tr>
                <th className="px-4 py-3 text-left">Paket RUP</th>
                <th className="px-4 py-3 text-left">Jenis / Metode</th>
                <th className="px-4 py-3 text-right">Pagu</th>
                <th className="px-4 py-3 text-left">Validasi</th>
                <th className="px-4 py-3 text-left">Status Integrasi</th>
                <th className="px-4 py-3 text-left">ID RUP LKPP / Batch</th>
                <th className="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-500">Memuat data integrasi...</td></tr>
              ) : publications.data.length === 0 ? (
                <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-500">Belum ada paket yang disetujui KPA.</td></tr>
              ) : (
                publications.data.map((pub) => (
                  <tr key={pub.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3">
                      <div className="font-mono font-semibold text-navy-900">{pub.rup_package?.package_code}</div>
                      <div className="font-medium text-slate-800">{pub.rup_package?.name}</div>
                    </td>
                    <td className="px-4 py-3">{pub.rup_package?.procurement_type?.name} • {pub.rup_package?.procurement_method?.name}</td>
                    <td className="px-4 py-3 text-right font-bold">{formatRupiah(pub.rup_package?.total_pagu)}</td>
                    <td className="px-4 py-3">
                      {pub.is_complete ? (
                        <span className="text-emerald-700 font-semibold">Lengkap</span>
                      ) : (
                        <span className="text-rose-700">{(pub.validation_errors || []).join(', ')}</span>
                      )}
                    </td>
                    <td className="px-4 py-3"><SirupStatusBadge status={pub.integration_status} /></td>
                    <td className="px-4 py-3">
                      {pub.lkpp_rup_id ? <div className="font-mono font-bold text-emerald-800">{pub.lkpp_rup_id}</div> : <span className="text-slate-400">-</span>}
                      {pub.batch_code && <div className="text-[11px] text-slate-500">Batch: {pub.batch_code}</div>}
                      {pub.published_at && <div className="text-[11px] text-slate-500">{formatDateTime(pub.published_at)}</div>}
                    </td>
                    <td className="px-4 py-3 text-right whitespace-nowrap space-x-1.5">
                      <button
                        type="button"
                        onClick={() => handleRevalidate(pub.rup_package_id)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 hover:bg-slate-100"
                      >
                        <RefreshCw className="w-3.5 h-3.5" /> Validasi
                      </button>
                      {pub.is_complete && (
                        <button
                          type="button"
                          onClick={() => {
                            setPubForm({
                              lkpp_rup_id: pub.lkpp_rup_id || '',
                              published_at: '',
                              sync_notes: pub.sync_notes || '',
                            });
                            setPublishModal(pub);
                          }}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold"
                        >
                          <CheckSquare className="w-3.5 h-3.5" /> Catat ID LKPP
                        </button>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <Pagination meta={publications.meta} onPageChange={loadData} />
      </div>

      <Modal
        open={Boolean(publishModal)}
        onClose={() => setPublishModal(null)}
        title="Catat Referensi ID RUP LKPP"
        subtitle={publishModal?.rup_package?.name}
        maxWidth="max-w-lg"
      >
        <form onSubmit={handleMarkPublished} className="space-y-4">
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">Nomor ID RUP LKPP *</label>
            <input
              type="text"
              required
              placeholder="Contoh: 54128901"
              value={pubForm.lkpp_rup_id}
              onChange={(e) => setPubForm({ ...pubForm, lkpp_rup_id: e.target.value })}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">Tanggal Publikasi</label>
            <input
              type="datetime-local"
              value={pubForm.published_at}
              onChange={(e) => setPubForm({ ...pubForm, published_at: e.target.value })}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">Catatan Sinkronisasi</label>
            <textarea
              rows={2}
              value={pubForm.sync_notes}
              onChange={(e) => setPubForm({ ...pubForm, sync_notes: e.target.value })}
              className="w-full rounded-xl border border-slate-300 p-2.5 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setPublishModal(null)} className="px-4 py-2 rounded-xl border border-slate-300 text-sm">
              Batal
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm font-semibold">
              Simpan Status Publikasi
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
