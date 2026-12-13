import { useCallback, useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  Plus,
  Search,
  Eye,
  Pencil,
  Send,
  Trash2,
  CheckCircle2,
  RotateCcw,
  PlusCircle,
} from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { formatDateTime, formatNumber, formatRupiah } from '../utils/format';
import { useAuth } from '../contexts/AuthContext';
import { RupStatusBadge } from '../components/StatusBadge';
import Pagination from '../components/Pagination';
import Modal from '../components/Modal';

const EMPTY_FORM = {
  package_code: '',
  name: '',
  program_code: '',
  activity_code: '',
  kro_code: '',
  ro_code: '',
  component_code: '',
  subcomponent_code: '',
  account_code: '',
  source_of_fund: '',
  procurement_way: 'penyedia',
  procurement_type_id: '',
  procurement_method_id: '',
  self_managed_type_id: '',
  volume: '1',
  unit: 'Paket',
  specification: '',
  location: 'Kota Cilegon / Provinsi Banten',
  selection_schedule: '',
  selection_start_date: '',
  selection_end_date: '',
  execution_schedule: '',
  execution_start_date: '',
  execution_end_date: '',
  utilization_schedule: '',
  utilization_start_date: '',
  utilization_end_date: '',
  domestic_product_usage: 'ya',
  ppk_user_id: '',
  notes: '',
  allocations: [{ budget_account_id: '', allocated_amount: '' }],
};

export default function RupPackagesPage() {
  const { fiscalYear, hasPermission, hasRole } = useAuth();
  const [searchParams, setSearchParams] = useSearchParams();

  const [masters, setMasters] = useState({
    procurement_types: [],
    procurement_methods: [],
    self_managed_types: [],
    ppk_users: [],
    statuses: {},
    allow_multi_budget_per_package: true,
  });
  const [monitoring, setMonitoring] = useState(null);
  const [packages, setPackages] = useState({ data: [], meta: null });
  const [budgetPool, setBudgetPool] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const [filters, setFilters] = useState({
    search: '',
    status: '',
    procurement_way: '',
    procurement_type_id: '',
    page: 1,
  });

  const [formOpen, setFormOpen] = useState(false);
  const [editingPkg, setEditingPkg] = useState(null);
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState('');

  const [detailPkg, setDetailPkg] = useState(null);
  const [actionModal, setActionModal] = useState(null); // { type: 'submit'|'approve_ppk'|'revise_ppk'|'approve_kpa'|'revise_kpa', pkg }
  const [actionNotes, setActionNotes] = useState('');
  const [form, setForm] = useState(EMPTY_FORM);

  const loadAll = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const [mRes, monRes, pkgRes, poolRes] = await Promise.all([
        api.get('/rup/masters'),
        api.get('/rup-packages/monitoring'),
        api.get('/rup-packages', { params: { ...filters, per_page: 15 } }),
        api.get('/budget-accounts', { params: { per_page: 500 } }),
      ]);
      setMasters(mRes.data);
      setMonitoring(monRes.data);
      setPackages({
        data: pkgRes.data.data || [],
        meta: {
          current_page: pkgRes.data.current_page,
          last_page: pkgRes.data.last_page,
          per_page: pkgRes.data.per_page,
          total: pkgRes.data.total,
        },
      });
      setBudgetPool(poolRes.data.data || []);
    } catch (err) {
      setError(extractErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [filters]);

  useEffect(() => {
    loadAll();
  }, [loadAll, fiscalYear?.id]);

  // Pre-fill modal if navigated from Data Anggaran (?budget_account_id=... atau ?budget_account_ids=1,2,3&package_name=...)
  useEffect(() => {
    const baId = searchParams.get('budget_account_id');
    const baIdsRaw = searchParams.get('budget_account_ids');
    const pkgName = searchParams.get('package_name');
    if ((!baId && !baIdsRaw) || budgetPool.length === 0 || masters.procurement_types.length === 0) return;

    const defaultType = masters.procurement_types[0];
    const defaultMethod = masters.procurement_methods.find((m) => m.procurement_way === 'penyedia') || masters.procurement_methods[0];

    if (baIdsRaw) {
      const idSet = new Set(baIdsRaw.split(',').map((s) => s.trim()).filter(Boolean));
      const matched = budgetPool.filter((b) => idSet.has(String(b.id)) && Number(b.remaining_amount) > 0);
      if (matched.length > 0) {
        const first = matched[0];
        setEditingPkg(null);
        setForm({
          ...EMPTY_FORM,
          name: pkgName || first.description,
          program_code: first.program_code,
          activity_code: first.activity_code,
          kro_code: first.kro_code,
          ro_code: first.ro_code,
          component_code: first.component_code,
          subcomponent_code: first.subcomponent_code || '',
          account_code: first.account_code,
          source_of_fund: first.source_of_fund_code || '',
          volume: '1',
          unit: 'Paket',
          specification: `Gabungan ${matched.length} item anggaran: ${matched.map((m) => m.description).join('; ')}`,
          procurement_type_id: String(defaultType?.id || ''),
          procurement_method_id: String(defaultMethod?.id || ''),
          ppk_user_id: String(masters.ppk_users[0]?.id || ''),
          allocations: matched.map((m) => ({
            budget_account_id: String(m.id),
            allocated_amount: String(m.remaining_amount),
          })),
        });
        setFormError('');
        setFormOpen(true);
        setSearchParams({}, { replace: true });
      }
      return;
    }

    const acc = budgetPool.find((b) => String(b.id) === String(baId));
    if (acc) {
      setEditingPkg(null);
      setForm({
        ...EMPTY_FORM,
        name: acc.description,
        program_code: acc.program_code,
        activity_code: acc.activity_code,
        kro_code: acc.kro_code,
        ro_code: acc.ro_code,
        component_code: acc.component_code,
        subcomponent_code: acc.subcomponent_code || '',
        account_code: acc.account_code,
        source_of_fund: acc.source_of_fund_code || '',
        volume: String(acc.volume || 1),
        unit: acc.unit || 'Paket',
        procurement_type_id: String(defaultType?.id || ''),
        procurement_method_id: String(defaultMethod?.id || ''),
        ppk_user_id: String(masters.ppk_users[0]?.id || ''),
        allocations: [{ budget_account_id: String(acc.id), allocated_amount: String(acc.remaining_amount) }],
      });
      setFormError('');
      setFormOpen(true);
      setSearchParams({}, { replace: true });
    }
  }, [searchParams, budgetPool, masters, setSearchParams]);

  const availableMethods = useMemo(() => {
    const selectedType = masters.procurement_types.find((t) => String(t.id) === String(form.procurement_type_id));
    return masters.procurement_methods.filter((m) => {
      if (form.procurement_way === 'swakelola') {
        return m.procurement_way === 'swakelola' || m.procurement_way === 'both';
      }
      if (m.procurement_way !== 'penyedia' && m.procurement_way !== 'both') return false;
      if (selectedType && Array.isArray(m.allowed_type_codes) && m.allowed_type_codes.length > 0) {
        return m.allowed_type_codes.includes(selectedType.code);
      }
      return true;
    });
  }, [masters, form.procurement_way, form.procurement_type_id]);

  const totalAllocatedInForm = useMemo(
    () => form.allocations.reduce((sum, a) => sum + Number(a.allocated_amount || 0), 0),
    [form.allocations]
  );

  const openCreateModal = () => {
    const defaultType = masters.procurement_types[0];
    const defaultMethod = masters.procurement_methods.find((m) => m.procurement_way === 'penyedia');
    setEditingPkg(null);
    setForm({
      ...EMPTY_FORM,
      procurement_type_id: String(defaultType?.id || ''),
      procurement_method_id: String(defaultMethod?.id || ''),
      ppk_user_id: String(masters.ppk_users[0]?.id || ''),
    });
    setFormError('');
    setFormOpen(true);
  };

  const openEditModal = async (pkgId) => {
    try {
      const { data } = await api.get(`/rup-packages/${pkgId}`);
      const p = data.data;
      setEditingPkg(p);
      setForm({
        package_code: p.package_code || '',
        name: p.name || '',
        program_code: p.program_code || '',
        activity_code: p.activity_code || '',
        kro_code: p.kro_code || '',
        ro_code: p.ro_code || '',
        component_code: p.component_code || '',
        subcomponent_code: p.subcomponent_code || '',
        account_code: p.account_code || '',
        source_of_fund: p.source_of_fund || '',
        procurement_way: p.procurement_way || 'penyedia',
        procurement_type_id: String(p.procurement_type_id || ''),
        procurement_method_id: String(p.procurement_method_id || ''),
        self_managed_type_id: String(p.self_managed_type_id || ''),
        volume: String(p.volume || 1),
        unit: p.unit || 'Paket',
        specification: p.specification || '',
        location: p.location || '',
        selection_schedule: p.selection_schedule || '',
        selection_start_date: p.selection_start_date || '',
        selection_end_date: p.selection_end_date || '',
        execution_schedule: p.execution_schedule || '',
        execution_start_date: p.execution_start_date || '',
        execution_end_date: p.execution_end_date || '',
        utilization_schedule: p.utilization_schedule || '',
        utilization_start_date: p.utilization_start_date || '',
        utilization_end_date: p.utilization_end_date || '',
        domestic_product_usage: p.domestic_product_usage || 'ya',
        ppk_user_id: String(p.ppk_user_id || ''),
        notes: p.notes || '',
        allocations: (p.budgets || []).map((b) => ({
          budget_account_id: String(b.budget_account_id),
          allocated_amount: String(b.allocated_amount),
        })),
      });
      setFormError('');
      setFormOpen(true);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const openDetailModal = async (pkgId) => {
    try {
      const { data } = await api.get(`/rup-packages/${pkgId}`);
      setDetailPkg(data.data);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const handleSelectBudgetRow = (idx, budgetAccountId) => {
    const acc = budgetPool.find((b) => String(b.id) === String(budgetAccountId));
    setForm((prev) => {
      const nextAllocs = [...prev.allocations];
      nextAllocs[idx] = {
        ...nextAllocs[idx],
        budget_account_id: budgetAccountId,
        allocated_amount: acc && !nextAllocs[idx].allocated_amount ? String(acc.remaining_amount) : nextAllocs[idx].allocated_amount,
      };
      const patch = idx === 0 && acc ? {
        program_code: prev.program_code || acc.program_code,
        activity_code: prev.activity_code || acc.activity_code,
        kro_code: prev.kro_code || acc.kro_code,
        ro_code: prev.ro_code || acc.ro_code,
        component_code: prev.component_code || acc.component_code,
        subcomponent_code: prev.subcomponent_code || acc.subcomponent_code || '',
        account_code: prev.account_code || acc.account_code,
        source_of_fund: prev.source_of_fund || acc.source_of_fund_code || '',
      } : {};
      return { ...prev, ...patch, allocations: nextAllocs };
    });
  };

  const handleSavePackage = async (e) => {
    e.preventDefault();
    setFormError('');
    setSaving(true);
    try {
      const payload = {
        ...form,
        procurement_type_id: Number(form.procurement_type_id),
        procurement_method_id: Number(form.procurement_method_id),
        self_managed_type_id: form.procurement_way === 'swakelola' && form.self_managed_type_id ? Number(form.self_managed_type_id) : null,
        ppk_user_id: Number(form.ppk_user_id),
        volume: Number(form.volume || 1),
        allocations: form.allocations.map((a) => ({
          budget_account_id: Number(a.budget_account_id),
          allocated_amount: Number(a.allocated_amount),
        })),
      };

      if (editingPkg) {
        const { data } = await api.put(`/rup-packages/${editingPkg.id}`, payload);
        setMessage(data.message);
      } else {
        const { data } = await api.post('/rup-packages', payload);
        setMessage(data.message);
      }
      setFormOpen(false);
      loadAll();
    } catch (err) {
      setFormError(extractErrorMessage(err, 'Gagal menyimpan paket RUP.'));
    } finally {
      setSaving(false);
    }
  };

  const handleDeleteDraft = async (pkg) => {
    if (!window.confirm(`Hapus draft paket "${pkg.name}"? Alokasi anggaran akan dikembalikan.`)) return;
    try {
      const { data } = await api.delete(`/rup-packages/${pkg.id}`);
      setMessage(data.message);
      loadAll();
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const executeWorkflowAction = async (e) => {
    e.preventDefault();
    if (!actionModal) return;
    const { type, pkg } = actionModal;
    const endpointMap = {
      submit: `/rup-packages/${pkg.id}/submit`,
      approve_ppk: `/rup-packages/${pkg.id}/approve-ppk`,
      revise_ppk: `/rup-packages/${pkg.id}/revise-ppk`,
      approve_kpa: `/rup-packages/${pkg.id}/approve-kpa`,
      revise_kpa: `/rup-packages/${pkg.id}/revise-kpa`,
    };
    try {
      const { data } = await api.post(endpointMap[type], { notes: actionNotes });
      setMessage(data.message);
      setActionModal(null);
      setActionNotes('');
      setDetailPkg(null);
      loadAll();
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const canEditPkg = (pkg) =>
    hasPermission('rup.update') && ['draft', 'revision_ppk', 'revision_kpa'].includes(pkg.status);

  return (
    <div className="space-y-5">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-navy-900">Penyusunan & Monitoring Paket RUP (TA {fiscalYear?.year})</h2>
          <p className="text-xs text-slate-500">
            Kelola paket pengadaan dari anggaran RKA dengan kontrol pagu otomatis dan workflow persetujuan berjenjang.
          </p>
        </div>
        {hasPermission('rup.create') && (
          <button
            type="button"
            onClick={openCreateModal}
            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold self-start"
          >
            <Plus className="w-4 h-4" />
            Buat Paket RUP Baru
          </button>
        )}
      </div>

      {/* Monitoring Strip */}
      {monitoring && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
          <div className="bg-navy-900 text-white rounded-2xl p-4">
            <div className="text-xs text-slate-300">Total Anggaran RKA</div>
            <div className="text-base font-bold mt-1">{formatRupiah(monitoring.total_rka_pagu)}</div>
          </div>
          <div className="bg-white rounded-2xl border border-slate-200 p-4">
            <div className="text-xs text-slate-500">Anggaran Teralokasi</div>
            <div className="text-base font-bold text-sky-700 mt-1">{formatRupiah(monitoring.total_allocated)}</div>
          </div>
          <div className="bg-white rounded-2xl border border-slate-200 p-4">
            <div className="text-xs text-slate-500">Belum Dialokasikan</div>
            <div className="text-base font-bold text-emerald-700 mt-1">{formatRupiah(monitoring.total_unallocated)}</div>
          </div>
          <div className="bg-white rounded-2xl border border-slate-200 p-4">
            <div className="text-xs text-slate-500">Total Nilai Paket RUP</div>
            <div className="text-base font-bold text-navy-900 mt-1">{formatRupiah(monitoring.total_rup_value)}</div>
            <div className="text-[11px] text-slate-500">{monitoring.total_packages} paket</div>
          </div>
          <div className="bg-white rounded-2xl border border-slate-200 p-4">
            <div className="text-xs text-slate-500">Persentase Penyusunan RUP</div>
            <div className="text-lg font-bold text-navy-900 mt-1">{monitoring.compilation_percentage}%</div>
            <div className="w-full h-2 bg-slate-200 rounded-full mt-1.5 overflow-hidden">
              <div className="h-full bg-navy-700" style={{ width: `${Math.min(100, monitoring.compilation_percentage)}%` }} />
            </div>
          </div>
        </div>
      )}

      {error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}
      {message && <div className="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800">{message}</div>}

      {/* Filters */}
      <div className="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <div className="relative">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Cari kode/nama paket, akun..."
            value={filters.search}
            onChange={(e) => setFilters({ ...filters, search: e.target.value, page: 1 })}
            className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 text-sm"
          />
        </div>
        <select
          value={filters.status}
          onChange={(e) => setFilters({ ...filters, status: e.target.value, page: 1 })}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="">Semua Status</option>
          {Object.entries(masters.statuses || {}).map(([code, label]) => (
            <option key={code} value={code}>{label}</option>
          ))}
        </select>
        <select
          value={filters.procurement_way}
          onChange={(e) => setFilters({ ...filters, procurement_way: e.target.value, page: 1 })}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="">Semua Cara Pengadaan</option>
          <option value="penyedia">Penyedia</option>
          <option value="swakelola">Swakelola</option>
        </select>
        <select
          value={filters.procurement_type_id}
          onChange={(e) => setFilters({ ...filters, procurement_type_id: e.target.value, page: 1 })}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="">Semua Jenis Pengadaan</option>
          {masters.procurement_types.map((t) => (
            <option key={t.id} value={t.id}>{t.name}</option>
          ))}
        </select>
      </div>

      {/* Table */}
      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-xs">
            <thead className="bg-navy-900 text-white">
              <tr>
                <th className="px-4 py-3 text-left">Kode Paket</th>
                <th className="px-4 py-3 text-left">Nama Paket</th>
                <th className="px-4 py-3 text-left">Prog / Keg / Akun</th>
                <th className="px-4 py-3 text-left">Cara & Jenis</th>
                <th className="px-4 py-3 text-left">Metode</th>
                <th className="px-4 py-3 text-left">PPK</th>
                <th className="px-4 py-3 text-right">Pagu Paket</th>
                <th className="px-4 py-3 text-left">Status</th>
                <th className="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {loading ? (
                <tr><td colSpan={9} className="px-4 py-8 text-center text-slate-500">Memuat daftar paket RUP...</td></tr>
              ) : packages.data.length === 0 ? (
                <tr><td colSpan={9} className="px-4 py-8 text-center text-slate-500">Belum ada paket RUP pada filter ini.</td></tr>
              ) : (
                packages.data.map((pkg) => (
                  <tr key={pkg.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3 font-mono font-semibold text-navy-900 whitespace-nowrap">{pkg.package_code}</td>
                    <td className="px-4 py-3 max-w-xs">
                      <div className="font-semibold text-slate-900">{pkg.name}</div>
                      {pkg.revision_note && (
                        <div className="text-[11px] text-rose-700 mt-0.5">Catatan Revisi: {pkg.revision_note}</div>
                      )}
                    </td>
                    <td className="px-4 py-3 font-mono">{pkg.program_code}.{pkg.activity_code}.{pkg.account_code}</td>
                    <td className="px-4 py-3">
                      <span className="uppercase font-semibold">{pkg.procurement_way}</span>
                      <div className="text-slate-500">{pkg.procurement_type?.name}</div>
                    </td>
                    <td className="px-4 py-3">{pkg.procurement_method?.name}</td>
                    <td className="px-4 py-3">{pkg.ppk_user?.name || '-'}</td>
                    <td className="px-4 py-3 text-right font-bold">{formatRupiah(pkg.total_pagu)}</td>
                    <td className="px-4 py-3"><RupStatusBadge status={pkg.status} /></td>
                    <td className="px-4 py-3 text-right whitespace-nowrap space-x-1">
                      <button
                        type="button"
                        onClick={() => openDetailModal(pkg.id)}
                        className="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-300 hover:bg-slate-100"
                        title="Detail Paket"
                      >
                        <Eye className="w-3.5 h-3.5" />
                      </button>
                      {canEditPkg(pkg) && (
                        <button
                          type="button"
                          onClick={() => openEditModal(pkg.id)}
                          className="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-300 hover:bg-slate-100"
                          title="Edit Paket"
                        >
                          <Pencil className="w-3.5 h-3.5" />
                        </button>
                      )}
                      {hasPermission('rup.submit') && ['draft', 'revision_ppk', 'revision_kpa'].includes(pkg.status) && (
                        <button
                          type="button"
                          onClick={() => { setActionNotes(''); setActionModal({ type: 'submit', pkg }); }}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-navy-900 text-white font-semibold"
                        >
                          <Send className="w-3.5 h-3.5" /> Ajukan
                        </button>
                      )}
                      {pkg.status === 'draft' && hasPermission('rup.create') && (
                        <button
                          type="button"
                          onClick={() => handleDeleteDraft(pkg)}
                          className="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-rose-300 text-rose-700 hover:bg-rose-50"
                          title="Hapus Draft"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <Pagination meta={packages.meta} onPageChange={(p) => setFilters({ ...filters, page: p })} />
      </div>

      {/* Create / Edit Modal */}
      <Modal
        open={formOpen}
        onClose={() => setFormOpen(false)}
        title={editingPkg ? `Edit Paket RUP: ${editingPkg.package_code}` : 'Buat Paket RUP Baru'}
        subtitle={`Tahun Anggaran ${fiscalYear?.year}`}
        maxWidth="max-w-5xl"
      >
        <form onSubmit={handleSavePackage} className="space-y-5 text-sm">
          {formError && <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">{formError}</div>}

          {/* Budget Allocations */}
          <div className="p-4 rounded-2xl bg-navy-50 border border-navy-200 space-y-3">
            <div className="flex items-center justify-between">
              <div>
                <h4 className="font-bold text-navy-900 text-sm">Sumber Anggaran & Alokasi Pagu</h4>
                <p className="text-xs text-slate-600">Total alokasi otomatis menjadi pagu paket RUP dan dikunci secara transaksional.</p>
              </div>
              {masters.allow_multi_budget_per_package && (
                <button
                  type="button"
                  onClick={() => setForm((p) => ({ ...p, allocations: [...p.allocations, { budget_account_id: '', allocated_amount: '' }] }))}
                  className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-navy-900 text-white text-xs font-semibold"
                >
                  <PlusCircle className="w-3.5 h-3.5" /> Tambah Sumber Dana
                </button>
              )}
            </div>

            {form.allocations.map((alloc, idx) => {
              const selectedAcc = budgetPool.find((b) => String(b.id) === String(alloc.budget_account_id));
              return (
                <div key={idx} className="grid grid-cols-1 md:grid-cols-12 gap-2 items-end bg-white p-3 rounded-xl border border-slate-200">
                  <div className="md:col-span-7">
                    <label className="block text-[11px] font-semibold text-slate-600 mb-1">Item Anggaran RKA</label>
                    <select
                      required
                      value={alloc.budget_account_id}
                      onChange={(e) => handleSelectBudgetRow(idx, e.target.value)}
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs"
                    >
                      <option value="">-- Pilih Sumber Anggaran RKA --</option>
                      {budgetPool.map((b) => (
                        <option key={b.id} value={b.id}>
                          [{b.program_code}.{b.activity_code}.{b.account_code}] {b.description} (Sisa: {formatRupiah(b.remaining_amount)})
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="md:col-span-4">
                    <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                      Nominal Alokasi {selectedAcc ? `(Maks sisa: ${formatRupiah(selectedAcc.remaining_amount)})` : ''}
                    </label>
                    <input
                      type="number"
                      min="1"
                      step="1"
                      required
                      value={alloc.allocated_amount}
                      onChange={(e) => {
                        const next = [...form.allocations];
                        next[idx] = { ...next[idx], allocated_amount: e.target.value };
                        setForm({ ...form, allocations: next });
                      }}
                      className="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs font-semibold"
                    />
                  </div>
                  <div className="md:col-span-1 flex justify-end">
                    {form.allocations.length > 1 && (
                      <button
                        type="button"
                        onClick={() => setForm((p) => ({ ...p, allocations: p.allocations.filter((_, i) => i !== idx) }))}
                        className="p-2 text-rose-600 hover:bg-rose-50 rounded-lg"
                      >
                        <Trash2 className="w-4 h-4" />
                      </button>
                    )}
                  </div>
                </div>
              );
            })}

            <div className="flex justify-end text-sm font-bold text-navy-900">
              Total Pagu Paket RUP: {formatRupiah(totalAllocatedInForm)}
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Kode Paket RUP (Opsional / Otomatis)</label>
              <input
                type="text"
                placeholder="Otomatis jika dikosongkan"
                value={form.package_code}
                onChange={(e) => setForm({ ...form, package_code: e.target.value })}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
            <div className="sm:col-span-2">
              <label className="block text-xs font-semibold text-slate-600 mb-1">Nama Paket Pengadaan *</label>
              <input
                type="text"
                required
                value={form.name}
                onChange={(e) => setForm({ ...form, name: e.target.value })}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              />
            </div>
          </div>

          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Program</label>
              <input type="text" value={form.program_code} onChange={(e) => setForm({ ...form, program_code: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Kegiatan</label>
              <input type="text" value={form.activity_code} onChange={(e) => setForm({ ...form, activity_code: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">KRO / RO</label>
              <div className="flex gap-1">
                <input type="text" placeholder="KRO" value={form.kro_code} onChange={(e) => setForm({ ...form, kro_code: e.target.value })} className="w-1/2 rounded-xl border border-slate-300 px-2 py-2 text-xs font-mono" />
                <input type="text" placeholder="RO" value={form.ro_code} onChange={(e) => setForm({ ...form, ro_code: e.target.value })} className="w-1/2 rounded-xl border border-slate-300 px-2 py-2 text-xs font-mono" />
              </div>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Kode Akun / SD</label>
              <div className="flex gap-1">
                <input type="text" placeholder="Akun" value={form.account_code} onChange={(e) => setForm({ ...form, account_code: e.target.value })} className="w-2/3 rounded-xl border border-slate-300 px-2 py-2 text-xs font-mono" />
                <input type="text" placeholder="SD" value={form.source_of_fund} onChange={(e) => setForm({ ...form, source_of_fund: e.target.value })} className="w-1/3 rounded-xl border border-slate-300 px-2 py-2 text-xs font-mono" />
              </div>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Cara Pengadaan *</label>
              <select
                required
                value={form.procurement_way}
                onChange={(e) => {
                  const nextWay = e.target.value;
                  const firstMethod = masters.procurement_methods.find((m) =>
                    nextWay === 'swakelola' ? m.procurement_way === 'swakelola' : m.procurement_way === 'penyedia'
                  );
                  setForm({
                    ...form,
                    procurement_way: nextWay,
                    procurement_method_id: String(firstMethod?.id || ''),
                    self_managed_type_id: nextWay === 'swakelola' ? String(masters.self_managed_types[0]?.id || '') : '',
                  });
                }}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              >
                <option value="penyedia">Penyedia</option>
                <option value="swakelola">Swakelola</option>
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Jenis Pengadaan *</label>
              <select
                required
                value={form.procurement_type_id}
                onChange={(e) => setForm({ ...form, procurement_type_id: e.target.value })}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              >
                {masters.procurement_types.map((t) => (
                  <option key={t.id} value={t.id}>{t.name}</option>
                ))}
              </select>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Metode Pemilihan *</label>
              <select
                required
                value={form.procurement_method_id}
                onChange={(e) => setForm({ ...form, procurement_method_id: e.target.value })}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              >
                {availableMethods.map((m) => (
                  <option key={m.id} value={m.id}>{m.name}</option>
                ))}
              </select>
            </div>
            {form.procurement_way === 'swakelola' ? (
              <div>
                <label className="block text-xs font-semibold text-slate-600 mb-1">Tipe Swakelola *</label>
                <select
                  required
                  value={form.self_managed_type_id}
                  onChange={(e) => setForm({ ...form, self_managed_type_id: e.target.value })}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                >
                  <option value="">-- Pilih Tipe --</option>
                  {masters.self_managed_types.map((s) => (
                    <option key={s.id} value={s.id}>{s.name}</option>
                  ))}
                </select>
              </div>
            ) : (
              <div>
                <label className="block text-xs font-semibold text-slate-600 mb-1">Identitas PPK *</label>
                <select
                  required
                  value={form.ppk_user_id}
                  onChange={(e) => setForm({ ...form, ppk_user_id: e.target.value })}
                  className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                >
                  <option value="">-- Pilih PPK --</option>
                  {masters.ppk_users.map((u) => (
                    <option key={u.id} value={u.id}>{u.name}</option>
                  ))}
                </select>
              </div>
            )}
          </div>

          {form.procurement_way === 'swakelola' && (
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Identitas PPK *</label>
              <select
                required
                value={form.ppk_user_id}
                onChange={(e) => setForm({ ...form, ppk_user_id: e.target.value })}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
              >
                <option value="">-- Pilih PPK --</option>
                {masters.ppk_users.map((u) => (
                  <option key={u.id} value={u.id}>{u.name}</option>
                ))}
              </select>
            </div>
          )}

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Volume</label>
              <input type="number" step="0.01" min="0.01" value={form.volume} onChange={(e) => setForm({ ...form, volume: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Satuan</label>
              <input type="text" value={form.unit} onChange={(e) => setForm({ ...form, unit: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Penggunaan Produk Dalam Negeri *</label>
              <select
                required
                value={form.domestic_product_usage}
                onChange={(e) => setForm({ ...form, domestic_product_usage: e.target.value })}
                className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white"
              >
                <option value="ya">Ya — Produk Dalam Negeri (PDN)</option>
                <option value="tidak">Tidak — Produk Impor / Non-PDN</option>
              </select>
            </div>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div className="p-3 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
              <label className="block text-xs font-semibold text-navy-900">Waktu Pemilihan</label>
              <div className="grid grid-cols-2 gap-2">
                <div>
                  <span className="block text-[10px] text-slate-500 mb-0.5">Mulai</span>
                  <input
                    type="date"
                    value={form.selection_start_date}
                    onChange={(e) => setForm({ ...form, selection_start_date: e.target.value })}
                    className="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"
                  />
                </div>
                <div>
                  <span className="block text-[10px] text-slate-500 mb-0.5">Selesai</span>
                  <input
                    type="date"
                    min={form.selection_start_date || undefined}
                    value={form.selection_end_date}
                    onChange={(e) => setForm({ ...form, selection_end_date: e.target.value })}
                    className="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"
                  />
                </div>
              </div>
            </div>

            <div className="p-3 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
              <label className="block text-xs font-semibold text-navy-900">Waktu Pelaksanaan</label>
              <div className="grid grid-cols-2 gap-2">
                <div>
                  <span className="block text-[10px] text-slate-500 mb-0.5">Mulai</span>
                  <input
                    type="date"
                    value={form.execution_start_date}
                    onChange={(e) => setForm({ ...form, execution_start_date: e.target.value })}
                    className="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"
                  />
                </div>
                <div>
                  <span className="block text-[10px] text-slate-500 mb-0.5">Selesai</span>
                  <input
                    type="date"
                    min={form.execution_start_date || undefined}
                    value={form.execution_end_date}
                    onChange={(e) => setForm({ ...form, execution_end_date: e.target.value })}
                    className="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"
                  />
                </div>
              </div>
            </div>

            <div className="p-3 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
              <label className="block text-xs font-semibold text-navy-900">Waktu Pemanfaatan</label>
              <div className="grid grid-cols-2 gap-2">
                <div>
                  <span className="block text-[10px] text-slate-500 mb-0.5">Mulai</span>
                  <input
                    type="date"
                    value={form.utilization_start_date}
                    onChange={(e) => setForm({ ...form, utilization_start_date: e.target.value })}
                    className="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"
                  />
                </div>
                <div>
                  <span className="block text-[10px] text-slate-500 mb-0.5">Selesai</span>
                  <input
                    type="date"
                    min={form.utilization_start_date || undefined}
                    value={form.utilization_end_date}
                    onChange={(e) => setForm({ ...form, utilization_end_date: e.target.value })}
                    className="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"
                  />
                </div>
              </div>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Lokasi Pekerjaan</label>
              <input type="text" value={form.location} onChange={(e) => setForm({ ...form, location: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-600 mb-1">Keterangan</label>
              <input type="text" value={form.notes} onChange={(e) => setForm({ ...form, notes: e.target.value })} className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            </div>
          </div>

          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">Spesifikasi Pekerjaan</label>
            <textarea
              rows={3}
              value={form.specification}
              onChange={(e) => setForm({ ...form, specification: e.target.value })}
              className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
            />
          </div>

          <div className="flex justify-end gap-2 pt-2 border-t border-slate-200">
            <button type="button" onClick={() => setFormOpen(false)} className="px-4 py-2 rounded-xl border border-slate-300 text-sm">
              Batal
            </button>
            <button type="submit" disabled={saving} className="px-5 py-2 rounded-xl bg-navy-900 hover:bg-navy-800 text-white text-sm font-semibold disabled:opacity-50">
              {saving ? 'Menyimpan...' : editingPkg ? 'Simpan Perubahan' : 'Simpan sebagai Draft'}
            </button>
          </div>
        </form>
      </Modal>

      {/* Detail Modal */}
      <Modal
        open={Boolean(detailPkg)}
        onClose={() => setDetailPkg(null)}
        title={detailPkg ? `${detailPkg.package_code} — ${detailPkg.name}` : ''}
        subtitle={detailPkg ? `Pagu: ${formatRupiah(detailPkg.total_pagu)}` : ''}
        maxWidth="max-w-4xl"
      >
        {detailPkg && (
          <div className="space-y-5 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2 bg-slate-50 p-4 rounded-xl border border-slate-200">
              <div>
                <div className="text-xs text-slate-500">Status Saat Ini</div>
                <div className="mt-1"><RupStatusBadge status={detailPkg.status} /></div>
              </div>
              <div className="flex flex-wrap gap-2">
                {hasPermission('rup.submit') && ['draft', 'revision_ppk', 'revision_kpa'].includes(detailPkg.status) && (
                  <button
                    type="button"
                    onClick={() => { setActionNotes(''); setActionModal({ type: 'submit', pkg: detailPkg }); }}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-navy-900 text-white text-xs font-semibold"
                  >
                    <Send className="w-3.5 h-3.5" /> Ajukan ke PPK
                  </button>
                )}
                {(hasRole('PPK') || hasRole('Superadmin')) && hasPermission('rup.approve_ppk') && detailPkg.status === 'submitted_to_ppk' && (
                  <>
                    <button
                      type="button"
                      onClick={() => { setActionNotes(''); setActionModal({ type: 'approve_ppk', pkg: detailPkg }); }}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-semibold"
                    >
                      <CheckCircle2 className="w-3.5 h-3.5" /> Setujui (PPK)
                    </button>
                    <button
                      type="button"
                      onClick={() => { setActionNotes(''); setActionModal({ type: 'revise_ppk', pkg: detailPkg }); }}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-600 text-white text-xs font-semibold"
                    >
                      <RotateCcw className="w-3.5 h-3.5" /> Kembalikan Revisi
                    </button>
                  </>
                )}
                {(hasRole('KPA') || hasRole('Superadmin')) && hasPermission('rup.approve_kpa') && detailPkg.status === 'submitted_to_kpa' && (
                  <>
                    <button
                      type="button"
                      onClick={() => { setActionNotes(''); setActionModal({ type: 'approve_kpa', pkg: detailPkg }); }}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-semibold"
                    >
                      <CheckCircle2 className="w-3.5 h-3.5" /> Setujui Akhir (KPA)
                    </button>
                    <button
                      type="button"
                      onClick={() => { setActionNotes(''); setActionModal({ type: 'revise_kpa', pkg: detailPkg }); }}
                      className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-600 text-white text-xs font-semibold"
                    >
                      <RotateCcw className="w-3.5 h-3.5" /> Kembalikan Revisi
                    </button>
                  </>
                )}
              </div>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 text-xs">
              <div><span className="text-slate-500">Cara / Jenis:</span><div className="font-semibold uppercase">{detailPkg.procurement_way} • {detailPkg.procurement_type?.name}</div></div>
              <div><span className="text-slate-500">Metode Pemilihan:</span><div className="font-semibold">{detailPkg.procurement_method?.name}</div></div>
              <div><span className="text-slate-500">PPK:</span><div className="font-semibold">{detailPkg.ppk_user?.name || '-'}</div></div>
              <div><span className="text-slate-500">Volume / Satuan:</span><div className="font-semibold">{formatNumber(detailPkg.volume)} {detailPkg.unit}</div></div>
              <div><span className="text-slate-500">Penggunaan PDN:</span><div className="font-semibold">{detailPkg.domestic_product_usage === 'tidak' ? 'Tidak (Non-PDN)' : 'Ya (Produk Dalam Negeri)'}</div></div>
              <div><span className="text-slate-500">Waktu Pemilihan:</span><div className="font-semibold">{detailPkg.selection_schedule || '-'}</div></div>
              <div><span className="text-slate-500">Waktu Pelaksanaan:</span><div className="font-semibold">{detailPkg.execution_schedule || '-'}</div></div>
              <div><span className="text-slate-500">Waktu Pemanfaatan:</span><div className="font-semibold">{detailPkg.utilization_schedule || '-'}</div></div>
              <div className="col-span-2 sm:col-span-3"><span className="text-slate-500">Lokasi:</span><div className="font-semibold">{detailPkg.location || '-'}</div></div>
              <div className="col-span-2 sm:col-span-3"><span className="text-slate-500">Spesifikasi:</span><div className="font-medium">{detailPkg.specification || '-'}</div></div>
            </div>

            <div>
              <h4 className="font-bold text-navy-900 mb-2">Rincian Sumber Anggaran RKA</h4>
              <div className="border border-slate-200 rounded-xl overflow-hidden">
                <table className="w-full text-xs">
                  <thead className="bg-slate-100">
                    <tr>
                      <th className="px-3 py-2 text-left">Kode Akun</th>
                      <th className="px-3 py-2 text-left">Uraian RKA</th>
                      <th className="px-3 py-2 text-right">Alokasi</th>
                    </tr>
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

            <div>
              <h4 className="font-bold text-navy-900 mb-2">Riwayat Persetujuan & Revisi</h4>
              {(detailPkg.approvals || []).length === 0 ? (
                <p className="text-xs text-slate-500">Belum ada catatan persetujuan.</p>
              ) : (
                <div className="space-y-2">
                  {detailPkg.approvals.map((a) => (
                    <div key={a.id} className="p-3 rounded-xl border border-slate-200 text-xs flex items-start justify-between gap-3">
                      <div>
                        <div className="font-semibold text-navy-900">{a.user?.name} ({a.role_name})</div>
                        <div className="text-slate-600">{a.from_status} → <strong>{a.to_status}</strong></div>
                        {a.notes && <div className="text-slate-700 mt-0.5">Catatan: {a.notes}</div>}
                      </div>
                      <div className="text-slate-400 shrink-0">{formatDateTime(a.acted_at)}</div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        )}
      </Modal>

      {/* Workflow Action Modal */}
      <Modal
        open={Boolean(actionModal)}
        onClose={() => setActionModal(null)}
        title="Konfirmasi Tindakan Persetujuan"
        subtitle={actionModal?.pkg?.name}
        maxWidth="max-w-lg"
      >
        <form onSubmit={executeWorkflowAction} className="space-y-4">
          <div>
            <label className="block text-xs font-semibold text-slate-600 mb-1">
              Catatan {actionModal?.type?.startsWith('revise') ? '(Wajib diisi untuk revisi) *' : '(Opsional)'}
            </label>
            <textarea
              rows={3}
              required={Boolean(actionModal?.type?.startsWith('revise'))}
              minLength={actionModal?.type?.startsWith('revise') ? 5 : 0}
              value={actionNotes}
              onChange={(e) => setActionNotes(e.target.value)}
              placeholder="Tuliskan catatan pemeriksaan..."
              className="w-full rounded-xl border border-slate-300 p-2.5 text-sm"
            />
          </div>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setActionModal(null)} className="px-4 py-2 rounded-xl border border-slate-300 text-sm">
              Batal
            </button>
            <button type="submit" className="px-4 py-2 rounded-xl bg-navy-900 text-white text-sm font-semibold">
              Konfirmasi
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
