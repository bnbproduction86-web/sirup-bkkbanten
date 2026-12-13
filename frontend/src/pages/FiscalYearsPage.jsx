import { useCallback, useEffect, useState } from 'react';
import { Plus, Star, Power, Users, Pencil } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import Modal from '../components/Modal';

export default function FiscalYearsPage() {
  const [years, setYears] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const [formModal, setFormModal] = useState(false);
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState({ year: '2028', name: '', description: '', is_active: true, is_default: false });

  const [accessModal, setAccessModal] = useState(null);
  const [yearUsers, setYearUsers] = useState([]);

  const loadYears = useCallback(async () => {
    setLoading(true);
    try {
      const { data } = await api.get('/fiscal-years');
      setYears(data.data || []);
    } catch (err) {
      setError(extractErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    loadYears();
  }, [loadYears]);

  const handleSave = async (e) => {
    e.preventDefault();
    setError('');
    try {
      if (editing) {
        const { data } = await api.put(`/fiscal-years/${editing.id}`, form);
        setMessage(data.message);
      } else {
        const { data } = await api.post('/fiscal-years', { ...form, year: Number(form.year) });
        setMessage(data.message);
      }
      setFormModal(false);
      loadYears();
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const handleToggleActive = async (fy) => {
    setError('');
    try {
      const { data } = await api.post(`/fiscal-years/${fy.id}/toggle-active`);
      setMessage(data.message);
      loadYears();
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const handleSetDefault = async (fy) => {
    setError('');
    try {
      const { data } = await api.post(`/fiscal-years/${fy.id}/set-default`);
      setMessage(data.message);
      loadYears();
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const openAccessModal = async (fy) => {
    try {
      const { data } = await api.get(`/fiscal-years/${fy.id}/users`);
      setAccessModal(fy);
      setYearUsers(data.data || []);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const saveAccess = async (e) => {
    e.preventDefault();
    const userIds = yearUsers.filter((u) => u.has_access).map((u) => u.id);
    try {
      const { data } = await api.put(`/fiscal-years/${accessModal.id}/users`, { user_ids: userIds });
      setMessage(data.message);
      setAccessModal(null);
      loadYears();
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  return (
    <div className="space-y-5">
      <div className="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-navy-900">Manajemen Tahun Anggaran</h2>
          <p className="text-xs text-slate-500">Kelola tahun anggaran, default login, status aktif, dan hak akses pengguna per tahun.</p>
        </div>
        <button
          type="button"
          onClick={() => {
            setEditing(null);
            setForm({ year: String(new Date().getFullYear() + 1), name: `Tahun Anggaran ${new Date().getFullYear() + 1}`, description: '', is_active: true, is_default: false });
            setFormModal(true);
          }}
          className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-navy-900 text-white text-sm font-semibold self-start"
        >
          <Plus className="w-4 h-4" /> Tambah Tahun Anggaran
        </button>
      </div>

      {error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}
      {message && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800">{message}</div>}

      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead className="bg-navy-900 text-white">
              <tr>
                <th className="px-4 py-3 text-left">Tahun</th>
                <th className="px-4 py-3 text-left">Nama / Keterangan</th>
                <th className="px-4 py-3 text-center">Item RKA</th>
                <th className="px-4 py-3 text-center">Paket RUP</th>
                <th className="px-4 py-3 text-center">Akses User</th>
                <th className="px-4 py-3 text-left">Status</th>
                <th className="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-500">Memuat tahun anggaran...</td></tr>
              ) : (
                years.map((fy) => (
                  <tr key={fy.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3 font-bold text-base text-navy-900">
                      {fy.year}
                      {fy.is_default && (
                        <span className="ml-2 px-2 py-0.5 rounded-full text-[10px] bg-amber-100 text-amber-800 font-semibold">DEFAULT</span>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-semibold">{fy.name}</div>
                      <div className="text-slate-500">{fy.description || '-'}</div>
                    </td>
                    <td className="px-4 py-3 text-center font-semibold">{fy.budget_accounts_count}</td>
                    <td className="px-4 py-3 text-center font-semibold">{fy.rup_packages_count}</td>
                    <td className="px-4 py-3 text-center font-semibold">{fy.user_accesses_count}</td>
                    <td className="px-4 py-3">
                      <span className={`px-2.5 py-0.5 rounded-full font-semibold ${fy.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-200 text-slate-700'}`}>
                        {fy.is_active ? 'Aktif' : 'Nonaktif'}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                      <button
                        type="button"
                        onClick={() => {
                          setEditing(fy);
                          setForm({ year: String(fy.year), name: fy.name, description: fy.description || '', is_active: fy.is_active, is_default: fy.is_default });
                          setFormModal(true);
                        }}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 hover:bg-slate-100"
                      >
                        <Pencil className="w-3.5 h-3.5" /> Edit
                      </button>
                      <button
                        type="button"
                        onClick={() => openAccessModal(fy)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 hover:bg-slate-100"
                      >
                        <Users className="w-3.5 h-3.5" /> Akses User
                      </button>
                      {!fy.is_default && fy.is_active && (
                        <button
                          type="button"
                          onClick={() => handleSetDefault(fy)}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-amber-300 text-amber-800 hover:bg-amber-50"
                        >
                          <Star className="w-3.5 h-3.5" /> Jadikan Default
                        </button>
                      )}
                      <button
                        type="button"
                        onClick={() => handleToggleActive(fy)}
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 hover:bg-slate-100"
                      >
                        <Power className="w-3.5 h-3.5" /> {fy.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      <Modal open={formModal} onClose={() => setFormModal(false)} title={editing ? `Edit TA ${editing.year}` : 'Tambah Tahun Anggaran'} maxWidth="max-w-lg">
        <form onSubmit={handleSave} className="space-y-4">
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">Tahun *</label>
            <input type="number" required min="2020" max="2100" value={form.year} onChange={(e) => setForm({ ...form, year: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">Nama Tahun Anggaran *</label>
            <input type="text" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">Deskripsi</label>
            <textarea rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} className="w-full rounded-xl border border-slate-300 p-2.5 text-sm" />
          </div>
          <div className="flex gap-4 text-xs">
            <label className="inline-flex items-center gap-2"><input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} /> Aktif</label>
            <label className="inline-flex items-center gap-2"><input type="checkbox" checked={form.is_default} onChange={(e) => setForm({ ...form, is_default: e.target.checked })} /> Jadikan Default</label>
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setFormModal(false)} className="px-4 py-2 rounded-xl border border-slate-300 text-sm">Batal</button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-navy-900 text-white text-sm font-semibold">Simpan</button>
          </div>
        </form>
      </Modal>

      <Modal open={Boolean(accessModal)} onClose={() => setAccessModal(null)} title={`Hak Akses Pengguna — TA ${accessModal?.year || ''}`} maxWidth="max-w-2xl">
        <form onSubmit={saveAccess} className="space-y-4">
          <div className="max-h-80 overflow-y-auto divide-y divide-slate-100 border border-slate-200 rounded-xl">
            {yearUsers.map((u) => (
              <label key={u.id} className="flex items-center justify-between px-4 py-2.5 hover:bg-slate-50 cursor-pointer text-xs">
                <div>
                  <div className="font-semibold text-slate-900">{u.name} ({u.username})</div>
                  <div className="text-slate-500">{(u.roles || []).join(', ')} • {u.jabatan || '-'}</div>
                </div>
                <input
                  type="checkbox"
                  checked={Boolean(u.has_access)}
                  onChange={(e) =>
                    setYearUsers((prev) => prev.map((x) => (x.id === u.id ? { ...x, has_access: e.target.checked } : x)))
                  }
                />
              </label>
            ))}
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setAccessModal(null)} className="px-4 py-2 rounded-xl border border-slate-300 text-sm">Batal</button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-navy-900 text-white text-sm font-semibold">Simpan Hak Akses</button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
