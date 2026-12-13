import { useCallback, useEffect, useState } from 'react';
import { Plus, Pencil, Power, Shield } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import Pagination from '../components/Pagination';
import Modal from '../components/Modal';

export default function UsersRolesPage() {
  const [tab, setTab] = useState('users');
  const [users, setUsers] = useState({ data: [], meta: null });
  const [roles, setRoles] = useState([]);
  const [permissions, setPermissions] = useState([]);
  const [allYears, setAllYears] = useState([]);
  const [search, setSearch] = useState('');
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const [userModal, setUserModal] = useState(false);
  const [editingUser, setEditingUser] = useState(null);
  const [userForm, setUserForm] = useState({
    name: '',
    username: '',
    email: '',
    nip: '',
    jabatan: '',
    phone: '',
    password: '',
    role: 'Tim Kerja',
    is_active: true,
    fiscal_year_ids: [],
  });

  const loadUsers = useCallback(async (page = 1) => {
    try {
      const { data } = await api.get('/users', { params: { search, page, per_page: 15 } });
      setUsers({
        data: data.data || [],
        meta: { current_page: data.current_page, last_page: data.last_page, per_page: data.per_page, total: data.total },
      });
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  }, [search]);

  const loadRolesAndYears = useCallback(async () => {
    try {
      const [rRes, yRes] = await Promise.all([api.get('/roles'), api.get('/fiscal-years')]);
      setRoles(rRes.data.roles || []);
      setPermissions(rRes.data.permissions || []);
      setAllYears(yRes.data.data || []);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  }, []);

  useEffect(() => {
    loadUsers(1);
    loadRolesAndYears();
  }, [loadUsers, loadRolesAndYears]);

  const openCreateUser = () => {
    setEditingUser(null);
    setUserForm({
      name: '',
      username: '',
      email: '',
      nip: '',
      jabatan: '',
      phone: '',
      password: '',
      role: 'Tim Kerja',
      is_active: true,
      fiscal_year_ids: allYears.filter((y) => y.is_active).map((y) => y.id),
    });
    setUserModal(true);
  };

  const openEditUser = (u) => {
    setEditingUser(u);
    setUserForm({
      name: u.name,
      username: u.username,
      email: u.email,
      nip: u.nip || '',
      jabatan: u.jabatan || '',
      phone: u.phone || '',
      password: '',
      role: u.roles?.[0]?.name || 'Tim Kerja',
      is_active: Boolean(u.is_active),
      fiscal_year_ids: (u.fiscal_years || []).map((y) => y.id),
    });
    setUserModal(true);
  };

  const handleSaveUser = async (e) => {
    e.preventDefault();
    setError('');
    try {
      const payload = { ...userForm };
      if (!payload.password) delete payload.password;
      if (editingUser) {
        const { data } = await api.put(`/users/${editingUser.id}`, payload);
        setMessage(data.message);
      } else {
        const { data } = await api.post('/users', payload);
        setMessage(data.message);
      }
      setUserModal(false);
      loadUsers(1);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const handleToggleUser = async (u) => {
    try {
      const { data } = await api.post(`/users/${u.id}/toggle-active`);
      setMessage(data.message);
      loadUsers(users.meta?.current_page || 1);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const handleSaveRolePermissions = async (role) => {
    setError('');
    try {
      const permNames = (role.permissions || []).map((p) => p.name);
      const { data } = await api.put(`/roles/${role.id}/permissions`, { permissions: permNames });
      setMessage(data.message);
      loadRolesAndYears();
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  return (
    <div className="space-y-5">
      <div className="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-navy-900">Manajemen Pengguna, Role & Permission</h2>
          <p className="text-xs text-slate-500">Atur akun pegawai, penugasan role, hak akses tahun anggaran, dan matriks permission.</p>
        </div>
        <div className="flex gap-2">
          <button type="button" onClick={() => setTab('users')} className={`px-4 py-2 rounded-xl text-xs font-semibold ${tab === 'users' ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-700'}`}>
            Pengguna
          </button>
          <button type="button" onClick={() => setTab('roles')} className={`px-4 py-2 rounded-xl text-xs font-semibold ${tab === 'roles' ? 'bg-navy-900 text-white' : 'bg-slate-100 text-slate-700'}`}>
            Role & Permission
          </button>
        </div>
      </div>

      {error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}
      {message && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800">{message}</div>}

      {tab === 'users' ? (
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="p-4 border-b border-slate-200 flex flex-col sm:flex-row justify-between gap-3">
            <input
              type="text"
              placeholder="Cari nama, username, NIP..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="rounded-xl border border-slate-300 px-3 py-2 text-sm sm:w-72"
            />
            <button type="button" onClick={openCreateUser} className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-navy-900 text-white text-xs font-semibold">
              <Plus className="w-4 h-4" /> Tambah Pengguna
            </button>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-navy-900 text-white">
                <tr>
                  <th className="px-4 py-3 text-left">Nama / NIP</th>
                  <th className="px-4 py-3 text-left">Username / Email</th>
                  <th className="px-4 py-3 text-left">Role</th>
                  <th className="px-4 py-3 text-left">Akses Tahun</th>
                  <th className="px-4 py-3 text-left">Status</th>
                  <th className="px-4 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {users.data.map((u) => (
                  <tr key={u.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3">
                      <div className="font-semibold text-slate-900">{u.name}</div>
                      <div className="text-slate-500">NIP: {u.nip || '-'} • {u.jabatan || '-'}</div>
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-mono font-semibold">{u.username}</div>
                      <div className="text-slate-500">{u.email}</div>
                    </td>
                    <td className="px-4 py-3">
                      <span className="px-2.5 py-0.5 rounded-full bg-navy-50 text-navy-900 font-semibold">
                        {u.roles?.[0]?.name || '-'}
                      </span>
                    </td>
                    <td className="px-4 py-3">
                      {(u.fiscal_years || []).map((y) => y.year).join(', ') || '-'}
                    </td>
                    <td className="px-4 py-3">
                      <span className={`px-2 py-0.5 rounded-full font-semibold ${u.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`}>
                        {u.is_active ? 'Aktif' : 'Nonaktif'}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                      <button type="button" onClick={() => openEditUser(u)} className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 hover:bg-slate-100">
                        <Pencil className="w-3.5 h-3.5" /> Edit
                      </button>
                      <button type="button" onClick={() => handleToggleUser(u)} className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 hover:bg-slate-100">
                        <Power className="w-3.5 h-3.5" /> {u.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination meta={users.meta} onPageChange={loadUsers} />
        </div>
      ) : (
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-5">
          {roles.map((role) => (
            <div key={role.id} className="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
              <div className="flex items-center justify-between">
                <div className="flex items-center gap-2 font-bold text-navy-900">
                  <Shield className="w-4 h-4" /> Role: {role.name}
                </div>
                <button
                  type="button"
                  onClick={() => handleSaveRolePermissions(role)}
                  className="px-3 py-1.5 rounded-lg bg-navy-900 text-white text-xs font-semibold"
                >
                  Simpan Permission
                </button>
              </div>
              <div className="grid grid-cols-2 gap-2 max-h-72 overflow-y-auto text-xs">
                {permissions.map((perm) => {
                  const checked = (role.permissions || []).some((p) => p.name === perm.name);
                  return (
                    <label key={perm.id} className="flex items-center gap-2 p-1.5 rounded hover:bg-slate-50 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={checked}
                        onChange={(e) => {
                          setRoles((prev) =>
                            prev.map((r) => {
                              if (r.id !== role.id) return r;
                              const nextPerms = e.target.checked
                                ? [...(r.permissions || []), perm]
                                : (r.permissions || []).filter((p) => p.name !== perm.name);
                              return { ...r, permissions: nextPerms };
                            })
                          );
                        }}
                      />
                      <span className="font-mono text-[11px]">{perm.name}</span>
                    </label>
                  );
                })}
              </div>
            </div>
          ))}
        </div>
      )}

      <Modal open={userModal} onClose={() => setUserModal(false)} title={editingUser ? `Edit Pengguna: ${editingUser.username}` : 'Tambah Pengguna Baru'} maxWidth="max-w-2xl">
        <form onSubmit={handleSaveUser} className="space-y-4 text-sm">
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Nama Lengkap *</label>
              <input type="text" required value={userForm.name} onChange={(e) => setUserForm({ ...userForm, name: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Username *</label>
              <input type="text" required value={userForm.username} onChange={(e) => setUserForm({ ...userForm, username: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Email *</label>
              <input type="email" required value={userForm.email} onChange={(e) => setUserForm({ ...userForm, email: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Password {editingUser ? '(Kosongkan jika tetap)' : '*'}</label>
              <input type="password" required={!editingUser} minLength={8} value={userForm.password} onChange={(e) => setUserForm({ ...userForm, password: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">NIP</label>
              <input type="text" value={userForm.nip} onChange={(e) => setUserForm({ ...userForm, nip: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Jabatan</label>
              <input type="text" value={userForm.jabatan} onChange={(e) => setUserForm({ ...userForm, jabatan: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Role *</label>
              <select value={userForm.role} onChange={(e) => setUserForm({ ...userForm, role: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2">
                {roles.map((r) => <option key={r.id} value={r.name}>{r.name}</option>)}
              </select>
            </div>
            <div className="flex items-end pb-2">
              <label className="inline-flex items-center gap-2 text-xs font-semibold">
                <input type="checkbox" checked={userForm.is_active} onChange={(e) => setUserForm({ ...userForm, is_active: e.target.checked })} />
                Akun Aktif
              </label>
            </div>
          </div>

          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1.5">Akses Tahun Anggaran *</label>
            <div className="flex flex-wrap gap-3">
              {allYears.map((fy) => {
                const checked = userForm.fiscal_year_ids.includes(fy.id);
                return (
                  <label key={fy.id} className="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border border-slate-300 text-xs cursor-pointer">
                    <input
                      type="checkbox"
                      checked={checked}
                      onChange={(e) => {
                        setUserForm((prev) => ({
                          ...prev,
                          fiscal_year_ids: e.target.checked
                            ? [...prev.fiscal_year_ids, fy.id]
                            : prev.fiscal_year_ids.filter((id) => id !== fy.id),
                        }));
                      }}
                    />
                    TA {fy.year}
                  </label>
                );
              })}
            </div>
          </div>

          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setUserModal(false)} className="px-4 py-2 rounded-xl border border-slate-300 text-sm">Batal</button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-navy-900 text-white text-sm font-semibold">Simpan</button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
