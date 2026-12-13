import { useCallback, useEffect, useState } from 'react';
import {
  UploadCloud,
  CheckCircle2,
  AlertTriangle,
  Download,
  RotateCcw,
  FileSpreadsheet,
  Eye,
} from 'lucide-react';
import api, { downloadBlob, extractErrorMessage } from '../services/api';
import { formatDateTime, formatRupiah } from '../utils/format';
import { useAuth } from '../contexts/AuthContext';
import Pagination from '../components/Pagination';
import Modal from '../components/Modal';

export default function RkaImportPage() {
  const { fiscalYear, hasPermission } = useAuth();
  const [file, setFile] = useState(null);
  const [uploading, setUploading] = useState(false);
  const [committing, setCommitting] = useState(false);
  const [preview, setPreview] = useState(null);
  const [previewFilter, setPreviewFilter] = useState('all');
  const [skipDuplicates, setSkipDuplicates] = useState(false);
  const [headerError, setHeaderError] = useState(null);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  const [history, setHistory] = useState({ data: [], meta: null });
  const [page, setPage] = useState(1);

  const [rollbackModal, setRollbackModal] = useState(null);
  const [rollbackReason, setRollbackReason] = useState('');
  const [detailModal, setDetailModal] = useState(null);

  const loadHistory = useCallback(async (targetPage = 1) => {
    try {
      const { data } = await api.get('/rka-imports', { params: { page: targetPage, per_page: 10 } });
      setHistory({
        data: data.data || [],
        meta: {
          current_page: data.current_page,
          last_page: data.last_page,
          per_page: data.per_page,
          total: data.total,
        },
      });
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  }, []);

  useEffect(() => {
    loadHistory(page);
  }, [loadHistory, page, fiscalYear?.id]);

  const handlePreview = async (e) => {
    e.preventDefault();
    if (!file) return;
    setError('');
    setMessage('');
    setHeaderError(null);
    setPreview(null);
    setUploading(true);

    try {
      const formData = new FormData();
      formData.append('file', file);
      const { data } = await api.post('/rka-imports/preview', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      setPreview(data);
      setSkipDuplicates(false);
      loadHistory(1);
    } catch (err) {
      const resp = err?.response?.data;
      if (resp && resp.header_valid === false) {
        setHeaderError(resp);
      } else {
        setError(extractErrorMessage(err, 'Gagal membaca file Excel RKA.'));
      }
    } finally {
      setUploading(false);
    }
  };

  const handleCommit = async () => {
    if (!preview?.import?.id) return;
    setError('');
    setMessage('');
    setCommitting(true);
    try {
      const { data } = await api.post(`/rka-imports/${preview.import.id}/commit`, {
        skip_duplicates: skipDuplicates,
      });
      setMessage(data.message || 'Data RKA berhasil disimpan ke MySQL.');
      setPreview(null);
      setFile(null);
      loadHistory(1);
    } catch (err) {
      setError(extractErrorMessage(err, 'Gagal menyimpan hasil import.'));
    } finally {
      setCommitting(false);
    }
  };

  const handleRollback = async (e) => {
    e.preventDefault();
    if (!rollbackModal) return;
    setError('');
    setMessage('');
    try {
      const { data } = await api.post(`/rka-imports/${rollbackModal.id}/rollback`, {
        reason: rollbackReason,
      });
      setMessage(data.message);
      setRollbackModal(null);
      setRollbackReason('');
      loadHistory(page);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const openDetail = async (imp) => {
    try {
      const { data } = await api.get(`/rka-imports/${imp.id}`);
      setDetailModal(data);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const filteredPreviewRows = (preview?.preview_rows || []).filter((r) => {
    if (previewFilter === 'all') return true;
    return r.status === previewFilter;
  });

  return (
    <div className="space-y-6">
      <div className="bg-white rounded-2xl border border-slate-200 p-6">
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
          <div>
            <h2 className="text-lg font-bold text-navy-900">Import Data RKA-K/L (Excel)</h2>
            <p className="text-xs text-slate-500">
              Tahun Anggaran Aktif: <strong className="text-navy-900">{fiscalYear?.year} ({fiscalYear?.name})</strong> • Wajib 44 kolom standar (`thang` s.d. `pok12`)
            </p>
          </div>
        </div>

        {error && <div className="mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}
        {message && <div className="mb-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800">{message}</div>}

        {headerError && (
          <div className="mb-4 p-4 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-900 space-y-2">
            <div className="font-bold flex items-center gap-2">
              <AlertTriangle className="w-4 h-4" />
              {headerError.message}
            </div>
            {headerError.missing_columns?.length > 0 && (
              <div className="text-xs">Kolom yang hilang: <code className="bg-white px-1.5 py-0.5 rounded">{headerError.missing_columns.join(', ')}</code></div>
            )}
            {headerError.extra_columns?.length > 0 && (
              <div className="text-xs">Kolom tidak dikenal: <code className="bg-white px-1.5 py-0.5 rounded">{headerError.extra_columns.join(', ')}</code></div>
            )}
          </div>
        )}

        <form onSubmit={handlePreview} className="flex flex-col sm:flex-row items-stretch sm:items-end gap-4">
          <div className="flex-1">
            <label className="block text-xs font-semibold text-slate-600 mb-1.5">
              Pilih File Excel RKA (.xlsx / .xls)
            </label>
            <input
              type="file"
              accept=".xlsx,.xls"
              onChange={(e) => setFile(e.target.files?.[0] || null)}
              className="block w-full text-sm text-slate-700 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-navy-50 file:text-navy-900 hover:file:bg-navy-100 border border-slate-300 rounded-xl p-1.5"
            />
          </div>
          <button
            type="submit"
            disabled={!file || uploading}
            className="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold disabled:opacity-50"
          >
            <UploadCloud className="w-4 h-4" />
            {uploading ? 'Memeriksa File...' : 'Upload & Validasi Preview'}
          </button>
        </form>
      </div>

      {/* Preview Panel */}
      {preview && (
        <div className="bg-white rounded-2xl border border-navy-200 shadow-sm overflow-hidden">
          <div className="px-6 py-4 bg-navy-50 border-b border-navy-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
              <h3 className="font-bold text-navy-900">
                Preview Import: {preview.import.filename} (Sheet: {preview.import.sheet_name})
              </h3>
              <p className="text-xs text-slate-600">
                Kode Batch: {preview.import.import_code} • Header Grup: {preview.import.validation_summary?.header_rows || 0} baris • Item Belanja: {preview.import.validation_summary?.detail_item_rows || 0} baris
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-3">
              {preview.import.duplicate_rows > 0 && (
                <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-700 bg-white px-3 py-1.5 rounded-lg border border-slate-300">
                  <input
                    type="checkbox"
                    checked={skipDuplicates}
                    onChange={(e) => setSkipDuplicates(e.target.checked)}
                  />
                  Lewati {preview.import.duplicate_rows} baris duplikat
                </label>
              )}
              <button
                type="button"
                disabled={
                  committing ||
                  preview.import.invalid_rows > 0 ||
                  preview.import.valid_rows === 0 ||
                  (preview.import.duplicate_rows > 0 && !skipDuplicates)
                }
                onClick={handleCommit}
                className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold disabled:opacity-50"
              >
                <CheckCircle2 className="w-4 h-4" />
                {committing ? 'Menyimpan...' : 'Konfirmasi & Simpan ke Database'}
              </button>
            </div>
          </div>

          <div className="grid grid-cols-2 sm:grid-cols-5 gap-3 p-4 bg-slate-50 border-b border-slate-200">
            <div className="bg-white p-3 rounded-xl border border-slate-200">
              <div className="text-xs text-slate-500">Total Baris</div>
              <div className="text-lg font-bold text-navy-900">{preview.import.total_rows}</div>
            </div>
            <div className="bg-white p-3 rounded-xl border border-emerald-200">
              <div className="text-xs text-emerald-700">Baris Valid</div>
              <div className="text-lg font-bold text-emerald-700">{preview.import.valid_rows}</div>
            </div>
            <div className="bg-white p-3 rounded-xl border border-rose-200">
              <div className="text-xs text-rose-700">Baris Error</div>
              <div className="text-lg font-bold text-rose-700">{preview.import.invalid_rows}</div>
            </div>
            <div className="bg-white p-3 rounded-xl border border-amber-200">
              <div className="text-xs text-amber-700">Duplikat</div>
              <div className="text-lg font-bold text-amber-700">{preview.import.duplicate_rows}</div>
            </div>
            <div className="bg-white p-3 rounded-xl border border-navy-200 col-span-2 sm:col-span-1">
              <div className="text-xs text-slate-500">Total JMLANG Valid</div>
              <div className="text-base font-bold text-navy-900">{formatRupiah(preview.import.total_amount)}</div>
            </div>
          </div>

          <div className="px-4 py-3 border-b border-slate-200 flex items-center gap-2">
            {['all', 'valid', 'invalid', 'duplicate'].map((f) => (
              <button
                key={f}
                type="button"
                onClick={() => setPreviewFilter(f)}
                className={`px-3 py-1 rounded-lg text-xs font-semibold border ${
                  previewFilter === f
                    ? 'bg-navy-900 text-white border-navy-900'
                    : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                }`}
              >
                {f === 'all' ? 'Semua' : f.toUpperCase()}
              </button>
            ))}
          </div>

          <div className="overflow-x-auto max-h-96">
            <table className="w-full text-xs">
              <thead className="bg-slate-100 text-slate-700 sticky top-0">
                <tr>
                  <th className="px-3 py-2 text-left">Baris</th>
                  <th className="px-3 py-2 text-left">Status</th>
                  <th className="px-3 py-2 text-left">Prog/Keg/KRO/RO</th>
                  <th className="px-3 py-2 text-left">Akun / SD</th>
                  <th className="px-3 py-2 text-left">Uraian</th>
                  <th className="px-3 py-2 text-right">JMLANG</th>
                  <th className="px-3 py-2 text-left">Keterangan Validasi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredPreviewRows.slice(0, 200).map((row) => (
                  <tr key={row.row_number} className={row.is_header ? 'bg-slate-50/70' : ''}>
                    <td className="px-3 py-2 font-mono">{row.row_number}</td>
                    <td className="px-3 py-2">
                      <span
                        className={`px-2 py-0.5 rounded-full font-semibold ${
                          row.status === 'valid'
                            ? 'bg-emerald-50 text-emerald-700'
                            : row.status === 'duplicate'
                            ? 'bg-amber-50 text-amber-800'
                            : 'bg-rose-50 text-rose-700'
                        }`}
                      >
                        {row.status}
                      </span>
                    </td>
                    <td className="px-3 py-2 font-mono">{row.kdprog}.{row.kdkeg}.{row.kdkro}.{row.kdro}</td>
                    <td className="px-3 py-2 font-mono">{row.kdakun} ({row.kdsd || '-'})</td>
                    <td className="px-3 py-2 max-w-md truncate">
                      {row.is_header && <span className="mr-1 px-1.5 py-0.5 rounded bg-slate-200 text-[10px]">HEADER</span>}
                      {row.rincian}
                    </td>
                    <td className="px-3 py-2 text-right font-semibold">{formatRupiah(row.jmlang)}</td>
                    <td className="px-3 py-2 text-rose-700">{(row.errors || []).join('; ') || '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Import History */}
      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div className="px-6 py-4 border-b border-slate-200 flex items-center gap-2">
          <FileSpreadsheet className="w-5 h-5 text-navy-700" />
          <h3 className="font-bold text-navy-900">Riwayat Import RKA (TA {fiscalYear?.year})</h3>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-slate-50 text-xs text-slate-600 uppercase">
              <tr>
                <th className="px-4 py-3 text-left">Kode / File</th>
                <th className="px-4 py-3 text-left">Pengguna</th>
                <th className="px-4 py-3 text-right">Baris</th>
                <th className="px-4 py-3 text-right">Total Nilai</th>
                <th className="px-4 py-3 text-left">Status</th>
                <th className="px-4 py-3 text-left">Waktu</th>
                <th className="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {history.data.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-4 py-8 text-center text-slate-500">
                    Belum ada riwayat import pada tahun anggaran ini.
                  </td>
                </tr>
              ) : (
                history.data.map((imp) => (
                  <tr key={imp.id} className="hover:bg-slate-50/70">
                    <td className="px-4 py-3">
                      <div className="font-semibold text-navy-900">{imp.import_code}</div>
                      <div className="text-xs text-slate-500">{imp.filename}</div>
                    </td>
                    <td className="px-4 py-3 text-xs">{imp.user?.name || '-'}</td>
                    <td className="px-4 py-3 text-right text-xs">
                      {imp.valid_rows}/{imp.total_rows}
                    </td>
                    <td className="px-4 py-3 text-right font-semibold">{formatRupiah(imp.total_amount)}</td>
                    <td className="px-4 py-3">
                      <span
                        className={`inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold ${
                          imp.status === 'completed'
                            ? 'bg-emerald-50 text-emerald-700'
                            : imp.status === 'rolled_back'
                            ? 'bg-rose-50 text-rose-700'
                            : 'bg-amber-50 text-amber-800'
                        }`}
                      >
                        {imp.status}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-xs text-slate-500">{formatDateTime(imp.created_at)}</td>
                    <td className="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                      <button
                        type="button"
                        onClick={() => openDetail(imp)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 text-xs font-medium hover:bg-slate-100"
                      >
                        <Eye className="w-3.5 h-3.5" /> Detail
                      </button>
                      <button
                        type="button"
                        onClick={() => downloadBlob(`/rka-imports/${imp.id}/download`, `hasil-import-${imp.import_code}.xlsx`)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 text-xs font-medium hover:bg-slate-100"
                      >
                        <Download className="w-3.5 h-3.5" /> Hasil
                      </button>
                      {imp.status === 'completed' && hasPermission('rka.rollback') && (
                        <button
                          type="button"
                          onClick={() => setRollbackModal(imp)}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-rose-300 text-rose-700 text-xs font-medium hover:bg-rose-50"
                        >
                          <RotateCcw className="w-3.5 h-3.5" /> Rollback
                        </button>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <Pagination meta={history.meta} onPageChange={setPage} />
      </div>

      {/* Rollback Modal */}
      <Modal
        open={Boolean(rollbackModal)}
        onClose={() => setRollbackModal(null)}
        title="Konfirmasi Rollback Import RKA"
        subtitle={rollbackModal ? `${rollbackModal.import_code} — ${rollbackModal.filename}` : ''}
        maxWidth="max-w-lg"
      >
        <form onSubmit={handleRollback} className="space-y-4">
          <p className="text-sm text-slate-700">
            Rollback akan menghapus seluruh item RKA dan sumber anggaran yang berasal dari batch import ini (hanya diizinkan jika belum dialokasikan ke paket RUP).
          </p>
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">Alasan Rollback</label>
            <textarea
              rows={3}
              required
              value={rollbackReason}
              onChange={(e) => setRollbackReason(e.target.value)}
              placeholder="Contoh: Revisi data DIPA terbaru..."
              className="w-full rounded-xl border border-slate-300 p-2.5 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setRollbackModal(null)} className="px-4 py-2 rounded-xl border border-slate-300 text-sm">
              Batal
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-rose-600 text-white text-sm font-semibold">
              Jalankan Rollback
            </button>
          </div>
        </form>
      </Modal>

      {/* Detail Modal */}
      <Modal
        open={Boolean(detailModal)}
        onClose={() => setDetailModal(null)}
        title={`Detail Batch ${detailModal?.import?.import_code || ''}`}
        maxWidth="max-w-4xl"
      >
        {detailModal && (
          <div className="space-y-4 text-sm">
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-200">
              <div><span className="text-xs text-slate-500">File:</span><div className="font-semibold">{detailModal.import.filename}</div></div>
              <div><span className="text-xs text-slate-500">Status:</span><div className="font-semibold uppercase">{detailModal.import.status}</div></div>
              <div><span className="text-xs text-slate-500">Total Nilai:</span><div className="font-semibold">{formatRupiah(detailModal.import.total_amount)}</div></div>
              <div><span className="text-xs text-slate-500">User:</span><div className="font-semibold">{detailModal.import.user?.name}</div></div>
            </div>
            <div className="overflow-x-auto max-h-80 border border-slate-200 rounded-xl">
              <table className="w-full text-xs">
                <thead className="bg-slate-100">
                  <tr>
                    <th className="px-3 py-2 text-left">Baris</th>
                    <th className="px-3 py-2 text-left">Status</th>
                    <th className="px-3 py-2 text-left">Akun</th>
                    <th className="px-3 py-2 text-left">Uraian</th>
                    <th className="px-3 py-2 text-right">Jumlah</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {(detailModal.details?.data || []).map((d) => (
                    <tr key={d.id}>
                      <td className="px-3 py-2">{d.row_number}</td>
                      <td className="px-3 py-2">{d.status}</td>
                      <td className="px-3 py-2 font-mono">{d.raw_data?.kdakun}</td>
                      <td className="px-3 py-2">{d.raw_data?.rincian}</td>
                      <td className="px-3 py-2 text-right">{formatRupiah(d.raw_data?.jmlang)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
