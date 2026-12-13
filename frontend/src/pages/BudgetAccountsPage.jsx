import { Fragment, useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  Download,
  Eye,
  PlusCircle,
  Search,
  ArrowUpDown,
  ChevronRight,
  ChevronDown,
  GitBranch,
  Table2,
  ChevronsUpDown,
  ChevronsDownUp,
} from 'lucide-react';
import api, { downloadBlob, extractErrorMessage } from '../services/api';
import { formatNumber, formatRupiah } from '../utils/format';
import { useAuth } from '../contexts/AuthContext';
import Pagination from '../components/Pagination';
import Modal from '../components/Modal';

const LEVEL_META = {
  program: { badge: 'PROG', rowCls: 'bg-navy-100/80 font-bold text-navy-950', badgeCls: 'bg-navy-900 text-white' },
  kegiatan: { badge: 'KEG', rowCls: 'bg-slate-100 font-bold text-navy-900', badgeCls: 'bg-navy-700 text-white' },
  kro: { badge: 'KRO', rowCls: 'bg-slate-50 font-semibold text-slate-800', badgeCls: 'bg-sky-700 text-white' },
  ro: { badge: 'RO', rowCls: 'bg-white font-semibold text-slate-800', badgeCls: 'bg-sky-600 text-white' },
  komponen: { badge: 'KOMP', rowCls: 'bg-white font-medium text-slate-800', badgeCls: 'bg-indigo-600 text-white' },
  subkomponen: { badge: 'SUB', rowCls: 'bg-white font-medium text-slate-700', badgeCls: 'bg-slate-600 text-white' },
  akun: { badge: 'AKUN', rowCls: 'bg-sky-50/60 font-semibold text-navy-900', badgeCls: 'bg-emerald-700 text-white' },
  kelompok: { badge: 'GRUP', rowCls: 'bg-amber-50/50 italic font-medium text-slate-800', badgeCls: 'bg-amber-600 text-white' },
  item: { badge: 'ITEM', rowCls: 'bg-white hover:bg-slate-50', badgeCls: 'bg-slate-200 text-slate-700' },
};

function collectBranchKeys(nodes, acc = new Set()) {
  for (const node of nodes || []) {
    if (node.children && node.children.length > 0) {
      acc.add(node.key);
      collectBranchKeys(node.children, acc);
    }
  }
  return acc;
}

export default function BudgetAccountsPage() {
  const { fiscalYear, hasPermission } = useAuth();
  const navigate = useNavigate();

  const [viewMode, setViewMode] = useState('hierarchy'); // 'hierarchy' | 'flat'
  const [tree, setTree] = useState([]);
  const [expandedKeys, setExpandedKeys] = useState(() => new Set());

  const [rows, setRows] = useState([]);
  const [meta, setMeta] = useState(null);
  const [summary, setSummary] = useState({ total_rows: 0, total_pagu: 0, total_allocated: 0, total_remaining: 0 });
  const [filterOpts, setFilterOpts] = useState({ programs: [], activities: [], accounts: [], components: [] });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [filters, setFilters] = useState({
    search: '',
    program_code: '',
    activity_code: '',
    account_code: '',
    component_code: '',
    availability: '',
    sort_by: 'id',
    sort_dir: 'asc',
    page: 1,
  });

  const [updatingModeKey, setUpdatingModeKey] = useState(null);
  const [detailItem, setDetailItem] = useState(null);

  const loadData = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      if (viewMode === 'hierarchy') {
        const { data } = await api.get('/budget-accounts/hierarchy', { params: filters });
        const nextTree = data.tree || [];
        setTree(nextTree);
        setExpandedKeys(collectBranchKeys(nextTree));
        setSummary(data.summary || {});
        setFilterOpts(data.filters || { programs: [], activities: [], accounts: [], components: [] });
      } else {
        const { data } = await api.get('/budget-accounts', { params: { ...filters, per_page: 20 } });
        setRows(data.data || []);
        setMeta(data.meta);
        setSummary(data.summary || {});
        setFilterOpts(data.filters || { programs: [], activities: [], accounts: [], components: [] });
      }
    } catch (err) {
      setError(extractErrorMessage(err));
    } finally {
      setLoading(false);
    }
  }, [filters, viewMode]);

  useEffect(() => {
    loadData();
  }, [loadData, fiscalYear?.id]);

  const toggleSort = (col) => {
    setFilters((prev) => ({
      ...prev,
      sort_by: col,
      sort_dir: prev.sort_by === col && prev.sort_dir === 'asc' ? 'desc' : 'asc',
      page: 1,
    }));
  };

  const toggleExpand = (key) => {
    setExpandedKeys((prev) => {
      const next = new Set(prev);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });
  };

  const openDetail = async (id) => {
    try {
      const { data } = await api.get(`/budget-accounts/${id}`);
      setDetailItem(data.data);
    } catch (err) {
      setError(extractErrorMessage(err));
    }
  };

  const handleExport = () => {
    downloadBlob('/budget-accounts/export', `data-anggaran-rka-${fiscalYear?.year}.xlsx`, filters);
  };

  const handlePackagingModeChange = async (node, mode) => {
    if (!node?.direct_item_ids?.length || node.packaging_mode === mode) return;
    setUpdatingModeKey(node.key);
    setError('');
    try {
      await api.post('/budget-accounts/packaging-mode', {
        budget_account_ids: node.direct_item_ids,
        packaging_mode: mode,
      });

      const applyDescendantMode = (children, targetMode) =>
        (children || []).map((c) => {
          if (c.level === 'item') {
            return { ...c, packaging_mode: targetMode };
          }
          return {
            ...c,
            locked_by_subcomponent: targetMode === 'merge_subcomponent',
            packaging_mode: targetMode === 'merge_subcomponent' ? 'merge_subcomponent' : (c.can_merge ? targetMode : c.packaging_mode),
            children: applyDescendantMode(c.children, targetMode),
          };
        });

      const updateNodes = (nodes) =>
        nodes.map((n) => {
          if (n.key === node.key) {
            return {
              ...n,
              packaging_mode: mode,
              children: applyDescendantMode(n.children, mode),
            };
          }
          if (n.children && n.children.length > 0) {
            return { ...n, children: updateNodes(n.children) };
          }
          return n;
        });

      setTree((prev) => updateNodes(prev));
    } catch (err) {
      setError(extractErrorMessage(err, 'Gagal mengubah opsi penggabungan item.'));
    } finally {
      setUpdatingModeKey(null);
    }
  };

  const handleCreateMergedPackage = (node) => {
    const ids = node.available_item_ids || [];
    if (ids.length === 0) return;
    const params = new URLSearchParams({
      budget_account_ids: ids.join(','),
      package_name: node.merge_title || node.title || '',
    });
    navigate(`/rup-packages?${params.toString()}`);
  };

  const renderTreeRows = (nodes, depth = 0) =>
    nodes.map((node) => {
      const hasChildren = Array.isArray(node.children) && node.children.length > 0;
      const isExpanded = expandedKeys.has(node.key);
      const lmeta = LEVEL_META[node.level] || LEVEL_META.item;
      const indentPx = depth * 18;

      return (
        <Fragment key={node.key}>
          <tr className={`${lmeta.rowCls} border-b border-slate-100 transition-colors`}>
            <td className="px-3 py-2.5 font-mono whitespace-nowrap align-top">
              <span className={`inline-block px-1.5 py-0.5 rounded text-[10px] font-bold mr-1.5 ${lmeta.badgeCls}`}>
                {lmeta.badge}
              </span>
              <span>{node.code}</span>
            </td>
            <td className="px-3 py-2.5 align-top">
              <div className="flex items-start gap-1.5" style={{ paddingLeft: `${indentPx}px` }}>
                {hasChildren ? (
                  <button
                    type="button"
                    onClick={() => toggleExpand(node.key)}
                    className="mt-0.5 p-0.5 rounded hover:bg-black/10 shrink-0"
                    title={isExpanded ? 'Tutup cabang' : 'Buka cabang'}
                  >
                    {isExpanded ? <ChevronDown className="w-3.5 h-3.5" /> : <ChevronRight className="w-3.5 h-3.5" />}
                  </button>
                ) : (
                  <span className="w-4 inline-block shrink-0" />
                )}
                <div className="min-w-0">
                  <span
                    className={hasChildren ? 'cursor-pointer hover:underline' : ''}
                    onClick={() => hasChildren && toggleExpand(node.key)}
                  >
                    {node.title}
                  </span>
                  {hasChildren && (
                    <span className="ml-2 text-[10px] font-normal text-slate-500">
                      ({node.item_count} item)
                    </span>
                  )}
                </div>
              </div>
            </td>
            <td className="px-3 py-2.5 text-right whitespace-nowrap align-top">
              {node.level === 'item' ? `${formatNumber(node.volume)} ${node.unit || ''}` : '-'}
            </td>
            <td className="px-3 py-2.5 text-right whitespace-nowrap align-top">
              {node.level === 'item' ? formatRupiah(node.unit_price) : '-'}
            </td>
            <td className="px-3 py-2.5 text-right whitespace-nowrap font-semibold align-top">
              {formatRupiah(node.pagu_amount)}
            </td>
            <td className="px-3 py-2.5 text-right whitespace-nowrap text-sky-700 align-top">
              {formatRupiah(node.allocated_amount)}
            </td>
            <td className="px-3 py-2.5 text-right whitespace-nowrap text-emerald-700 font-semibold align-top">
              {formatRupiah(node.remaining_amount)}
            </td>
            <td className="px-3 py-2.5 whitespace-nowrap align-top">
              {node.can_merge ? (
                node.locked_by_subcomponent ? (
                  <span className="inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-100 text-indigo-800">
                    Ikut Subkomponen
                  </span>
                ) : (
                  <div className="inline-flex items-center gap-3 px-2.5 py-1 rounded-lg bg-white border border-slate-200 shadow-2xs">
                    <label className="inline-flex items-center gap-1 cursor-pointer text-[11px] font-medium text-slate-700">
                      <input
                        type="radio"
                        name={`merge-${node.key}`}
                        value="per_item"
                        disabled={!hasPermission('rup.create') || updatingModeKey === node.key}
                        checked={(node.packaging_mode || 'per_item') === 'per_item'}
                        onChange={() => handlePackagingModeChange(node, 'per_item')}
                        className="accent-navy-900"
                      />
                      {node.level === 'subkomponen' ? 'Per Anak' : 'Per Item'}
                    </label>
                    <label className="inline-flex items-center gap-1 cursor-pointer text-[11px] font-semibold text-navy-900">
                      <input
                        type="radio"
                        name={`merge-${node.key}`}
                        value={node.merge_target_mode || 'merge_header'}
                        disabled={!hasPermission('rup.create') || updatingModeKey === node.key}
                        checked={node.packaging_mode === (node.merge_target_mode || 'merge_header')}
                        onChange={() => handlePackagingModeChange(node, node.merge_target_mode || 'merge_header')}
                        className="accent-navy-900"
                      />
                      {node.level === 'subkomponen' ? 'Gabung Subkomponen' : 'Gabung Header'}
                    </label>
                  </div>
                )
              ) : node.level === 'item' ? (
                <span
                  className={`inline-flex px-2 py-0.5 rounded-full text-[10px] font-semibold ${
                    node.packaging_mode === 'merge_subcomponent'
                      ? 'bg-indigo-100 text-indigo-800'
                      : node.packaging_mode === 'merge_header'
                      ? 'bg-amber-100 text-amber-800'
                      : 'bg-slate-100 text-slate-600'
                  }`}
                >
                  {node.packaging_mode === 'merge_subcomponent'
                    ? 'Gabung Subkomponen'
                    : node.packaging_mode === 'merge_header'
                    ? 'Gabung ke Header'
                    : 'Per Item'}
                </span>
              ) : (
                <span className="text-slate-300">-</span>
              )}
            </td>
            <td className="px-3 py-2.5 text-right whitespace-nowrap align-top space-x-1">
              {node.can_merge &&
                !node.locked_by_subcomponent &&
                node.packaging_mode === (node.merge_target_mode || 'merge_header') &&
                hasPermission('rup.create') &&
                (node.available_item_ids || []).length > 0 && (
                  <button
                    type="button"
                    onClick={() => handleCreateMergedPackage(node)}
                    className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-white font-semibold ${
                      node.level === 'subkomponen'
                        ? 'bg-indigo-700 hover:bg-indigo-800'
                        : 'bg-amber-600 hover:bg-amber-700'
                    }`}
                    title="Buat 1 Paket RUP gabungan dari seluruh item di level ini"
                  >
                    <PlusCircle className="w-3.5 h-3.5" />
                    Buat Paket Gabungan ({node.available_item_ids.length} item)
                  </button>
                )}
              {node.level === 'item' && (
                <>
                  <button
                    type="button"
                    onClick={() => openDetail(node.id)}
                    className="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-100"
                    title="Detail RKA"
                  >
                    <Eye className="w-3.5 h-3.5" />
                  </button>
                  {hasPermission('rup.create') && Number(node.remaining_amount) > 0 && node.packaging_mode === 'per_item' && (
                    <button
                      type="button"
                      onClick={() => navigate(`/rup-packages?budget_account_id=${node.id}`)}
                      className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-navy-900 hover:bg-navy-800 text-white font-semibold"
                    >
                      <PlusCircle className="w-3.5 h-3.5" />
                      Buat Paket RUP
                    </button>
                  )}
                  {node.packaging_mode !== 'per_item' && Number(node.remaining_amount) > 0 && (
                    <span
                      className={`inline-flex items-center px-2 py-1 rounded-lg border text-[11px] font-medium ${
                        node.packaging_mode === 'merge_subcomponent'
                          ? 'bg-indigo-50 text-indigo-800 border-indigo-200'
                          : 'bg-amber-50 text-amber-800 border-amber-200'
                      }`}
                    >
                      {node.packaging_mode === 'merge_subcomponent' ? 'Ikut Subkomponen' : 'Ikut Header'}
                    </span>
                  )}
                </>
              )}
            </td>
          </tr>
          {hasChildren && isExpanded && renderTreeRows(node.children, depth + 1)}
        </Fragment>
      );
    });

  return (
    <div className="space-y-5">
      {/* Header */}
      <div className="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
          <h2 className="text-lg font-bold text-navy-900">Data Anggaran RKA (TA {fiscalYear?.year})</h2>
          <p className="text-xs text-slate-500">
            Struktur bertingkat Program → Kegiatan → KRO → RO → Komponen → Subkomponen → Akun → Kelompok → Item Belanja.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <div className="inline-flex rounded-xl border border-slate-300 p-0.5 bg-slate-100">
            <button
              type="button"
              onClick={() => setViewMode('hierarchy')}
              className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition ${
                viewMode === 'hierarchy' ? 'bg-navy-900 text-white shadow-xs' : 'text-slate-700 hover:text-navy-900'
              }`}
            >
              <GitBranch className="w-3.5 h-3.5" /> Hirarki Bertingkat
            </button>
            <button
              type="button"
              onClick={() => setViewMode('flat')}
              className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition ${
                viewMode === 'flat' ? 'bg-navy-900 text-white shadow-xs' : 'text-slate-700 hover:text-navy-900'
              }`}
            >
              <Table2 className="w-3.5 h-3.5" /> Tabel Datar
            </button>
          </div>
          {hasPermission('budget.export') && (
            <button
              type="button"
              onClick={handleExport}
              className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold"
            >
              <Download className="w-4 h-4" />
              Export Excel
            </button>
          )}
        </div>
      </div>

      {/* Summary Bar */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-navy-900 text-white rounded-2xl p-4">
          <div className="text-xs text-slate-300">Total Pagu (Sesuai Filter)</div>
          <div className="text-lg font-bold mt-1">{formatRupiah(summary.total_pagu)}</div>
          <div className="text-xs text-slate-300 mt-0.5">{summary.total_rows} item anggaran</div>
        </div>
        <div className="bg-white rounded-2xl border border-slate-200 p-4">
          <div className="text-xs text-slate-500">Sudah Dialokasikan ke RUP</div>
          <div className="text-lg font-bold text-sky-700 mt-1">{formatRupiah(summary.total_allocated)}</div>
        </div>
        <div className="bg-white rounded-2xl border border-slate-200 p-4">
          <div className="text-xs text-slate-500">Sisa Belum Dialokasikan</div>
          <div className="text-lg font-bold text-emerald-700 mt-1">{formatRupiah(summary.total_remaining)}</div>
        </div>
        <div className="bg-white rounded-2xl border border-slate-200 p-4">
          <div className="text-xs text-slate-500">Persentase Alokasi Filter</div>
          <div className="text-lg font-bold text-navy-900 mt-1">
            {summary.total_pagu > 0 ? ((summary.total_allocated / summary.total_pagu) * 100).toFixed(2) : '0.00'}%
          </div>
        </div>
      </div>

      {error && <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-800">{error}</div>}

      {/* Filters */}
      <div className="bg-white rounded-2xl border border-slate-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3">
        <div className="relative lg:col-span-2">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Cari uraian, akun, program..."
            value={filters.search}
            onChange={(e) => setFilters({ ...filters, search: e.target.value, page: 1 })}
            className="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 text-sm"
          />
        </div>
        <select
          value={filters.program_code}
          onChange={(e) => setFilters({ ...filters, program_code: e.target.value, page: 1 })}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="">Semua Program</option>
          {filterOpts.programs.map((p) => <option key={p} value={p}>{p}</option>)}
        </select>
        <select
          value={filters.activity_code}
          onChange={(e) => setFilters({ ...filters, activity_code: e.target.value, page: 1 })}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="">Semua Kegiatan</option>
          {filterOpts.activities.map((a) => <option key={a} value={a}>{a}</option>)}
        </select>
        <select
          value={filters.account_code}
          onChange={(e) => setFilters({ ...filters, account_code: e.target.value, page: 1 })}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="">Semua Kode Akun</option>
          {filterOpts.accounts.map((a) => <option key={a} value={a}>{a}</option>)}
        </select>
        <select
          value={filters.component_code}
          onChange={(e) => setFilters({ ...filters, component_code: e.target.value, page: 1 })}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="">Semua Komponen</option>
          {filterOpts.components.map((c) => <option key={c} value={c}>{c}</option>)}
        </select>
        <select
          value={filters.availability}
          onChange={(e) => setFilters({ ...filters, availability: e.target.value, page: 1 })}
          className="rounded-xl border border-slate-300 px-3 py-2 text-sm"
        >
          <option value="">Semua Status Pagu</option>
          <option value="available">Masih Tersedia</option>
          <option value="allocated">Sudah Dialokasikan</option>
          <option value="exhausted">Habis Dialokasikan</option>
        </select>
      </div>

      {/* Hierarchy or Flat Table */}
      {viewMode === 'hierarchy' ? (
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs">
            <span className="font-medium text-slate-600">
              Klik ikon panah atau judul level untuk membuka/menutup rincian anggaran di bawahnya.
            </span>
            <div className="flex gap-2">
              <button
                type="button"
                onClick={() => setExpandedKeys(collectBranchKeys(tree))}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 font-semibold"
              >
                <ChevronsUpDown className="w-3.5 h-3.5" /> Expand Semua
              </button>
              <button
                type="button"
                onClick={() => setExpandedKeys(new Set())}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 font-semibold"
              >
                <ChevronsDownUp className="w-3.5 h-3.5" /> Collapse Semua
              </button>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-navy-900 text-white">
                <tr>
                  <th className="px-3 py-3 text-left whitespace-nowrap">Level & Kode</th>
                  <th className="px-3 py-3 text-left">Uraian Hirarki RKA</th>
                  <th className="px-3 py-3 text-right">Volume / Sat</th>
                  <th className="px-3 py-3 text-right">Harga Satuan</th>
                  <th className="px-3 py-3 text-right">Jumlah Anggaran</th>
                  <th className="px-3 py-3 text-right">Teralokasi</th>
                  <th className="px-3 py-3 text-right">Sisa Anggaran</th>
                  <th className="px-3 py-3 text-left whitespace-nowrap">Opsi Penggabungan</th>
                  <th className="px-3 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody>
                {loading ? (
                  <tr><td colSpan={9} className="px-4 py-8 text-center text-slate-500">Memuat struktur hirarki anggaran...</td></tr>
                ) : tree.length === 0 ? (
                  <tr><td colSpan={9} className="px-4 py-8 text-center text-slate-500">Tidak ada data anggaran ditemukan.</td></tr>
                ) : (
                  renderTreeRows(tree)
                )}
              </tbody>
            </table>
          </div>
        </div>
      ) : (
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-navy-900 text-white">
                <tr>
                  <th className="px-3 py-3 text-left">No</th>
                  <th className="px-3 py-3 text-left cursor-pointer" onClick={() => toggleSort('program_code')}>
                    <span className="inline-flex items-center gap-1">Prog <ArrowUpDown className="w-3 h-3" /></span>
                  </th>
                  <th className="px-3 py-3 text-left cursor-pointer" onClick={() => toggleSort('activity_code')}>Keg</th>
                  <th className="px-3 py-3 text-left">KRO</th>
                  <th className="px-3 py-3 text-left">RO</th>
                  <th className="px-3 py-3 text-left">Komp</th>
                  <th className="px-3 py-3 text-left">Sub</th>
                  <th className="px-3 py-3 text-left cursor-pointer" onClick={() => toggleSort('account_code')}>Akun</th>
                  <th className="px-3 py-3 text-left">Item</th>
                  <th className="px-3 py-3 text-left cursor-pointer" onClick={() => toggleSort('description')}>Uraian</th>
                  <th className="px-3 py-3 text-right">Vol</th>
                  <th className="px-3 py-3 text-left">Sat</th>
                  <th className="px-3 py-3 text-right">Harga Satuan</th>
                  <th className="px-3 py-3 text-right cursor-pointer" onClick={() => toggleSort('pagu_amount')}>Jumlah Anggaran</th>
                  <th className="px-3 py-3 text-right cursor-pointer" onClick={() => toggleSort('remaining_amount')}>Sisa</th>
                  <th className="px-3 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {loading ? (
                  <tr><td colSpan={16} className="px-4 py-8 text-center text-slate-500">Memuat data anggaran...</td></tr>
                ) : rows.length === 0 ? (
                  <tr><td colSpan={16} className="px-4 py-8 text-center text-slate-500">Tidak ada data anggaran ditemukan.</td></tr>
                ) : (
                  rows.map((item, idx) => (
                    <tr key={item.id} className="hover:bg-slate-50">
                      <td className="px-3 py-2.5">{((meta?.current_page || 1) - 1) * (meta?.per_page || 20) + idx + 1}</td>
                      <td className="px-3 py-2.5 font-mono">{item.program_code}</td>
                      <td className="px-3 py-2.5 font-mono">{item.activity_code}</td>
                      <td className="px-3 py-2.5 font-mono">{item.kro_code}</td>
                      <td className="px-3 py-2.5 font-mono">{item.ro_code}</td>
                      <td className="px-3 py-2.5 font-mono">{item.component_code}</td>
                      <td className="px-3 py-2.5 font-mono">{item.subcomponent_code || '-'}</td>
                      <td className="px-3 py-2.5 font-mono font-semibold text-navy-800">{item.account_code}</td>
                      <td className="px-3 py-2.5 font-mono">{item.item_code || '-'}</td>
                      <td className="px-3 py-2.5 max-w-xs">{item.description}</td>
                      <td className="px-3 py-2.5 text-right">{formatNumber(item.volume)}</td>
                      <td className="px-3 py-2.5">{item.unit || '-'}</td>
                      <td className="px-3 py-2.5 text-right">{formatRupiah(item.unit_price)}</td>
                      <td className="px-3 py-2.5 text-right font-semibold">{formatRupiah(item.pagu_amount)}</td>
                      <td className="px-3 py-2.5 text-right font-semibold text-emerald-700">{formatRupiah(item.remaining_amount)}</td>
                      <td className="px-3 py-2.5 text-right whitespace-nowrap space-x-1">
                        <button
                          type="button"
                          onClick={() => openDetail(item.id)}
                          className="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-300 hover:bg-slate-100"
                          title="Detail RKA"
                        >
                          <Eye className="w-3.5 h-3.5" />
                        </button>
                        {hasPermission('rup.create') && Number(item.remaining_amount) > 0 && (
                          <button
                            type="button"
                            onClick={() => navigate(`/rup-packages?budget_account_id=${item.id}`)}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-navy-900 hover:bg-navy-800 text-white font-semibold"
                          >
                            <PlusCircle className="w-3.5 h-3.5" />
                            Buat Paket RUP
                          </button>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
          <Pagination meta={meta} onPageChange={(p) => setFilters({ ...filters, page: p })} />
        </div>
      )}

      {/* Detail Modal */}
      <Modal
        open={Boolean(detailItem)}
        onClose={() => setDetailItem(null)}
        title="Detail Rincian Anggaran RKA (44 Kolom Asli)"
        subtitle={detailItem ? `${detailItem.program_code}.${detailItem.activity_code}.${detailItem.kro_code}.${detailItem.ro_code}.${detailItem.component_code} • Akun ${detailItem.account_code}` : ''}
        maxWidth="max-w-4xl"
      >
        {detailItem && (
          <div className="space-y-4 text-sm">
            <div className="p-4 rounded-xl bg-slate-50 border border-slate-200">
              <div className="font-bold text-navy-900">{detailItem.description}</div>
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-3 text-xs">
                <div><span className="text-slate-500">Pagu Awal:</span><div className="font-bold">{formatRupiah(detailItem.pagu_amount)}</div></div>
                <div><span className="text-slate-500">Teralokasi:</span><div className="font-bold text-sky-700">{formatRupiah(detailItem.allocated_amount)}</div></div>
                <div><span className="text-slate-500">Sisa:</span><div className="font-bold text-emerald-700">{formatRupiah(detailItem.remaining_amount)}</div></div>
                <div><span className="text-slate-500">Sumber Dana:</span><div className="font-bold">{detailItem.source_of_fund_code || '-'}</div></div>
              </div>
            </div>

            {detailItem.rka_item && (
              <>
                <div>
                  <h4 className="font-semibold text-navy-900 mb-2">Metadata RKAKL & Komponen Volume</h4>
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs bg-white p-3 rounded-xl border border-slate-200">
                    <div><span className="text-slate-500">Satker / KL / Es:</span> <strong className="font-mono">{detailItem.rka_item.kdsatker} / {detailItem.rka_item.kdkl} / {detailItem.rka_item.kdes}</strong></div>
                    <div><span className="text-slate-500">Vol 1:</span> <strong>{formatNumber(detailItem.rka_item.vol1)} {detailItem.rka_item.sat1 || ''}</strong></div>
                    <div><span className="text-slate-500">Vol 2:</span> <strong>{formatNumber(detailItem.rka_item.vol2)} {detailItem.rka_item.sat2 || ''}</strong></div>
                    <div><span className="text-slate-500">Vol 3 / 4:</span> <strong>{formatNumber(detailItem.rka_item.vol3)} {detailItem.rka_item.sat3 || ''} / {formatNumber(detailItem.rka_item.vol4)} {detailItem.rka_item.sat4 || ''}</strong></div>
                  </div>
                </div>

                <div>
                  <h4 className="font-semibold text-navy-900 mb-2">Rencana Penarikan Bulanan (POK 1–12)</h4>
                  <div className="grid grid-cols-3 sm:grid-cols-6 gap-2 text-xs">
                    {Array.from({ length: 12 }, (_, idx) => idx + 1).map((m) => (
                      <div key={m} className="p-2 rounded-lg border border-slate-200 bg-white">
                        <div className="text-slate-500">Bulan {m}</div>
                        <div className="font-semibold">{formatRupiah(detailItem.rka_item[`pok${m}`])}</div>
                      </div>
                    ))}
                  </div>
                </div>
              </>
            )}

            <div>
              <h4 className="font-semibold text-navy-900 mb-2">Paket RUP Menggunakan Sumber Anggaran Ini</h4>
              {(detailItem.package_budgets || []).length === 0 ? (
                <p className="text-xs text-slate-500">Belum ada paket RUP yang dialokasikan dari item ini.</p>
              ) : (
                <div className="space-y-2">
                  {detailItem.package_budgets.map((pb) => (
                    <div key={pb.id} className="p-3 rounded-xl border border-slate-200 flex items-center justify-between text-xs">
                      <div>
                        <span className="font-bold text-navy-900">{pb.rup_package?.package_code}</span> — {pb.rup_package?.name}
                      </div>
                      <div className="font-semibold">{formatRupiah(pb.allocated_amount)}</div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
