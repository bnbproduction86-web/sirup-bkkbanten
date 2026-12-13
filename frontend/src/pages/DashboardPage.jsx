import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Wallet,
  ClipboardList,
  Building2,
  Users2,
  Clock,
  CheckCircle2,
  AlertCircle,
  TrendingUp,
  ArrowRight,
  FileSpreadsheet,
  ShieldCheck,
  PlusCircle,
} from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { formatDateTime, formatRupiah } from '../utils/format';
import { RupStatusBadge } from '../components/StatusBadge';
import { useAuth } from '../contexts/AuthContext';

export default function DashboardPage() {
  const { user, fiscalYear, hasRole } = useAuth();
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    (async () => {
      setLoading(true);
      try {
        const res = await api.get('/dashboard');
        if (active) setData(res.data);
      } catch (err) {
        if (active) setError(extractErrorMessage(err, 'Gagal memuat dashboard.'));
      } finally {
        if (active) setLoading(false);
      }
    })();
    return () => {
      active = false;
    };
  }, [fiscalYear?.id]);

  if (loading) {
    return <div className="p-8 text-center text-slate-500">Memuat ringkasan dashboard TA {fiscalYear?.year}...</div>;
  }

  if (error) {
    return <div className="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800">{error}</div>;
  }

  const stats = data?.stats || {};
  const charts = data?.charts || {};
  const role = data?.role || user?.roles?.[0] || '-';
  const compPct = Math.min(100, Number(stats.compilation_percentage || 0));

  const roleActionBanner = () => {
    if (hasRole('Superadmin')) {
      return {
        desc: 'Kontrol penuh RKA, manajemen pengguna, tahun anggaran, monitoring persetujuan, dan kesiapan SiRUP LKPP.',
        ctaLabel: 'Import RKA Excel',
        ctaTo: '/rka-imports',
        ctaIcon: FileSpreadsheet,
      };
    }
    if (hasRole('Tim Kerja')) {
      return {
        desc: 'Identifikasi rincian anggaran RKA yang belum disusun menjadi paket RUP dan ajukan ke PPK.',
        ctaLabel: 'Pilih Anggaran & Susun RUP',
        ctaTo: '/budget-accounts',
        ctaIcon: PlusCircle,
      };
    }
    if (hasRole('PPK')) {
      return {
        desc: `Terdapat ${stats.waiting_ppk || 0} paket pengadaan dalam kewenangan Anda yang menunggu pemeriksaan PPK.`,
        ctaLabel: 'Periksa Antrean PPK',
        ctaTo: '/approvals',
        ctaIcon: CheckCircle2,
      };
    }
    return {
      desc: `Terdapat ${stats.waiting_kpa || 0} paket yang telah disetujui PPK dan menunggu persetujuan akhir KPA.`,
      ctaLabel: 'Pemeriksaan Akhir KPA',
      ctaTo: '/approvals',
      ctaIcon: ShieldCheck,
    };
  };

  const bannerMeta = roleActionBanner();
  const BannerIcon = bannerMeta.ctaIcon;

  const statCards = [
    { label: 'Total Pagu RKA', value: formatRupiah(stats.total_pagu_rka), sub: `TA ${fiscalYear?.year}`, icon: Wallet, tone: 'bg-navy-900 text-white' },
    { label: 'Total Nilai Paket RUP', value: formatRupiah(stats.total_package_value), sub: `${stats.total_packages || 0} Paket RUP`, icon: ClipboardList, tone: 'bg-white text-navy-900 border border-slate-200' },
    { label: 'Sisa Anggaran Belum Dialokasikan', value: formatRupiah(stats.remaining_budget), sub: `${stats.uncompiled_accounts_count || 0} item belum disusun`, icon: AlertCircle, tone: 'bg-white text-navy-900 border border-slate-200' },
    { label: 'Paket Penyedia', value: `${stats.total_penyedia || 0} Paket`, sub: formatRupiah(stats.total_penyedia_value), icon: Building2, tone: 'bg-white text-navy-900 border border-slate-200' },
    { label: 'Paket Swakelola', value: `${stats.total_swakelola || 0} Paket`, sub: formatRupiah(stats.total_swakelola_value), icon: Users2, tone: 'bg-white text-navy-900 border border-slate-200' },
    { label: 'Menunggu PPK', value: `${stats.waiting_ppk || 0} Paket`, sub: 'Tahap pemeriksaan PPK', icon: Clock, tone: 'bg-amber-50 text-amber-900 border border-amber-200' },
    { label: 'Menunggu KPA', value: `${stats.waiting_kpa || 0} Paket`, sub: 'Tahap persetujuan akhir', icon: Clock, tone: 'bg-indigo-50 text-indigo-900 border border-indigo-200' },
    { label: 'Disetujui KPA / Siap Publikasi', value: `${stats.approved_packages || 0} Paket`, sub: `${stats.published_sirup || 0} terpublikasi SiRUP`, icon: CheckCircle2, tone: 'bg-emerald-50 text-emerald-900 border border-emerald-200' },
  ];

  const maxTypeVal = Math.max(1, ...(charts.by_procurement_type || []).map((i) => Number(i.value || 0)));
  const maxMethodCount = Math.max(1, ...(charts.by_procurement_method || []).map((i) => Number(i.count || 0)));
  const maxProgPagu = Math.max(1, ...(charts.budget_by_program || []).map((i) => Number(i.total_pagu || 0)));

  const radius = 44;
  const circumference = 2 * Math.PI * radius;
  const strokeDashoffset = circumference - (compPct / 100) * circumference;

  return (
    <div className="space-y-6">
      {/* Header Banner */}
      <div className="bg-white rounded-2xl border border-slate-200 p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
          <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-navy-50 text-navy-800 text-xs font-semibold mb-2">
            Dashboard {role} • Tahun Anggaran {fiscalYear?.year}
          </div>
          <h2 className="text-xl font-bold text-navy-900">Selamat datang, {user?.name}</h2>
          <p className="text-sm text-slate-600 mt-0.5">{bannerMeta.desc}</p>
        </div>
        <div className="flex flex-wrap items-center gap-4">
          <Link
            to={bannerMeta.ctaTo}
            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-navy-900 hover:bg-navy-800 text-white text-xs font-semibold"
          >
            <BannerIcon className="w-4 h-4" />
            {bannerMeta.ctaLabel}
          </Link>
        </div>
      </div>

      {/* Stat Cards Grid */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {statCards.map((card) => {
          const Icon = card.icon;
          return (
            <div key={card.label} className={`rounded-2xl p-4 shadow-xs ${card.tone}`}>
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <div className="text-xs font-medium opacity-80 truncate">{card.label}</div>
                  <div className="text-lg sm:text-xl font-bold mt-1 truncate">{card.value}</div>
                  <div className="text-xs opacity-75 mt-1 truncate">{card.sub}</div>
                </div>
                <div className="p-2 rounded-xl bg-black/5 shrink-0">
                  <Icon className="w-5 h-5" />
                </div>
              </div>
            </div>
          );
        })}
      </div>

      {/* Grafik Penyusunan RUP + Jenis + Metode + Persetujuan + Program */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Donut Grafik Penyusunan RUP */}
        <div className="bg-white rounded-2xl border border-slate-200 p-5 flex flex-col justify-between">
          <h3 className="font-bold text-navy-900">Grafik Penyusunan RUP</h3>
          <div className="flex items-center justify-center py-4">
            <div className="relative w-36 h-36 flex items-center justify-center">
              <svg className="w-36 h-36 -rotate-90" viewBox="0 0 110 110">
                <circle cx="55" cy="55" r={radius} stroke="#e2e8f0" strokeWidth="12" fill="none" />
                <circle
                  cx="55"
                  cy="55"
                  r={radius}
                  stroke="#12315B"
                  strokeWidth="12"
                  fill="none"
                  strokeDasharray={circumference}
                  strokeDashoffset={strokeDashoffset}
                  strokeLinecap="round"
                />
              </svg>
              <div className="absolute text-center">
                <div className="text-xl font-bold text-navy-900">{compPct}%</div>
                <div className="text-[10px] text-slate-500">Tersusun</div>
              </div>
            </div>
          </div>
          <div className="space-y-1.5 text-xs border-t border-slate-100 pt-3">
            <div className="flex justify-between">
              <span className="text-slate-600">Teralokasi ke RUP</span>
              <span className="font-bold text-navy-900">{formatRupiah(stats.total_allocated)}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-slate-600">Belum Dialokasikan</span>
              <span className="font-bold text-emerald-700">{formatRupiah(stats.remaining_budget)}</span>
            </div>
          </div>
        </div>

        {/* Jenis Pengadaan */}
        <div className="bg-white rounded-2xl border border-slate-200 p-5">
          <h3 className="font-bold text-navy-900 flex items-center gap-2 mb-4">
            <TrendingUp className="w-4 h-4 text-navy-700" />
            Jenis Pengadaan
          </h3>
          {(charts.by_procurement_type || []).length === 0 ? (
            <p className="text-sm text-slate-500 py-8 text-center">Belum ada paket RUP pada tahun anggaran ini.</p>
          ) : (
            <div className="space-y-3">
              {charts.by_procurement_type.map((item) => {
                const pct = Math.round((Number(item.value || 0) / maxTypeVal) * 100);
                return (
                  <div key={item.label}>
                    <div className="flex justify-between text-xs font-medium text-slate-700 mb-1">
                      <span>{item.label} ({item.count})</span>
                      <span className="font-semibold">{formatRupiah(item.value)}</span>
                    </div>
                    <div className="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                      <div className="h-full bg-navy-700 rounded-full" style={{ width: `${pct}%` }} />
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>

        {/* Metode Pemilihan */}
        <div className="bg-white rounded-2xl border border-slate-200 p-5">
          <h3 className="font-bold text-navy-900 mb-4">Metode Pengadaan</h3>
          {(charts.by_procurement_method || []).length === 0 ? (
            <p className="text-sm text-slate-500 py-8 text-center">Belum ada paket RUP pada tahun anggaran ini.</p>
          ) : (
            <div className="space-y-3">
              {charts.by_procurement_method.map((item) => {
                const pct = Math.round((Number(item.count || 0) / maxMethodCount) * 100);
                return (
                  <div key={item.label}>
                    <div className="flex justify-between text-xs font-medium text-slate-700 mb-1">
                      <span>{item.label}</span>
                      <span className="font-semibold">{item.count} paket • {formatRupiah(item.value)}</span>
                    </div>
                    <div className="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden">
                      <div className="h-full bg-sky-600 rounded-full" style={{ width: `${pct}%` }} />
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* Progres Persetujuan & Penggunaan Anggaran per Program */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-white rounded-2xl border border-slate-200 p-5">
          <h3 className="font-bold text-navy-900 mb-4">Progres Persetujuan</h3>
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
            {(charts.approval_progress || []).map((st) => (
              <div key={st.status} className="p-3 rounded-xl border border-slate-200 bg-slate-50/70">
                <div className="text-[11px] font-medium text-slate-500 truncate">{st.label}</div>
                <div className="text-lg font-bold text-navy-900 mt-0.5">{st.count}</div>
                <div className="text-[11px] text-slate-600 truncate">{formatRupiah(st.value)}</div>
              </div>
            ))}
          </div>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 p-5">
          <h3 className="font-bold text-navy-900 mb-4">Penggunaan Anggaran RKA per Program</h3>
          {(charts.budget_by_program || []).length === 0 ? (
            <p className="text-sm text-slate-500 py-8 text-center">Belum ada data anggaran RKA yang diimport.</p>
          ) : (
            <div className="space-y-4">
              {charts.budget_by_program.map((prog) => {
                const totalPct = Math.round((Number(prog.total_pagu) / maxProgPagu) * 100);
                const allocPct = Number(prog.total_pagu) > 0
                  ? Math.round((Number(prog.allocated) / Number(prog.total_pagu)) * 100)
                  : 0;
                return (
                  <div key={prog.program_code} className="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div className="flex justify-between text-xs font-semibold text-slate-800">
                      <span>Program {prog.program_code}</span>
                      <span>Pagu: {formatRupiah(prog.total_pagu)}</span>
                    </div>
                    <div className="w-full h-3 bg-slate-200 rounded-full overflow-hidden mt-2" style={{ width: `${Math.max(20, totalPct)}%` }}>
                      <div className="h-full bg-emerald-600 rounded-full" style={{ width: `${allocPct}%` }} />
                    </div>
                    <div className="flex justify-between text-[11px] text-slate-600 mt-1">
                      <span>Teralokasi: {formatRupiah(prog.allocated)} ({allocPct}%)</span>
                      <span>Sisa: {formatRupiah(prog.remaining)}</span>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>
      </div>

      {/* Action Queue & Recent Approvals */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 className="font-bold text-navy-900">Antrean Tindak Lanjut ({role})</h3>
            <Link to="/approvals" className="text-xs font-semibold text-navy-700 hover:underline inline-flex items-center gap-1">
              Lihat Semua <ArrowRight className="w-3.5 h-3.5" />
            </Link>
          </div>
          <div className="divide-y divide-slate-100">
            {(data?.action_queue || []).length === 0 ? (
              <div className="p-6 text-center text-sm text-slate-500">Tidak ada paket yang menunggu tindak lanjut saat ini.</div>
            ) : (
              data.action_queue.map((pkg) => (
                <div key={pkg.id} className="px-5 py-3.5 flex items-center justify-between gap-3 hover:bg-slate-50">
                  <div className="min-w-0">
                    <div className="text-xs font-semibold text-navy-700">{pkg.package_code}</div>
                    <div className="text-sm font-medium text-slate-900 truncate">{pkg.name}</div>
                    <div className="text-xs text-slate-500">{formatRupiah(pkg.total_pagu)} • PPK: {pkg.ppk_user?.name || '-'}</div>
                  </div>
                  <RupStatusBadge status={pkg.status} />
                </div>
              ))
            )}
          </div>
        </div>

        <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden">
          <div className="px-5 py-4 border-b border-slate-200">
            <h3 className="font-bold text-navy-900">Aktivitas Persetujuan Terbaru</h3>
          </div>
          <div className="divide-y divide-slate-100">
            {(data?.recent_approvals || []).length === 0 ? (
              <div className="p-6 text-center text-sm text-slate-500">Belum ada riwayat persetujuan pada tahun anggaran ini.</div>
            ) : (
              data.recent_approvals.map((app) => (
                <div key={app.id} className="px-5 py-3.5 flex items-start justify-between gap-3">
                  <div className="min-w-0">
                    <div className="text-sm font-medium text-slate-900 truncate">
                      {app.rup_package?.package_code} — {app.rup_package?.name}
                    </div>
                    <div className="text-xs text-slate-500 mt-0.5">
                      {app.user?.name} ({app.role_name}) • {app.notes || app.action}
                    </div>
                  </div>
                  <div className="text-[11px] text-slate-400 shrink-0">{formatDateTime(app.acted_at)}</div>
                </div>
              ))
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
