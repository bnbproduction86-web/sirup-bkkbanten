import { useState } from 'react';
import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import {
  LayoutDashboard,
  FileSpreadsheet,
  Wallet,
  ClipboardList,
  CheckCircle2,
  BarChart3,
  Globe2,
  CalendarRange,
  Users,
  Settings,
  LogOut,
  Menu,
  X,
  Landmark,
  ChevronDown,
} from 'lucide-react';
import { useAuth } from '../contexts/AuthContext';

export default function MainLayout() {
  const { user, fiscalYear, agency, logout, switchFiscalYear, hasPermission } = useAuth();
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [switchingYear, setSwitchingYear] = useState(false);
  const navigate = useNavigate();

  const roleName = user?.roles?.[0] || '-';
  const accessibleYears = user?.accessible_fiscal_years || [];

  const navItems = [
    { to: '/', label: 'Dashboard', icon: LayoutDashboard, show: hasPermission('dashboard.view') },
    { to: '/rka-imports', label: 'Import RKA Excel', icon: FileSpreadsheet, show: hasPermission('rka.import') },
    { to: '/budget-accounts', label: 'Data Anggaran RKA', icon: Wallet, show: hasPermission('budget.view') },
    { to: '/rup-packages', label: 'Paket RUP', icon: ClipboardList, show: hasPermission('rup.view') },
    { to: '/approvals', label: 'Persetujuan & Revisi', icon: CheckCircle2, show: hasPermission('rup.view') },
    { to: '/reports', label: 'Laporan', icon: BarChart3, show: hasPermission('reports.view') },
    { to: '/sirup-lkpp', label: 'Integrasi SiRUP LKPP', icon: Globe2, show: hasPermission('sirup_lkpp.manage') },
    { to: '/fiscal-years', label: 'Tahun Anggaran', icon: CalendarRange, show: hasPermission('fiscal_years.manage') },
    { to: '/users-roles', label: 'Pengguna & Role', icon: Users, show: hasPermission('users.manage') || hasPermission('roles.manage') },
    { to: '/settings-audit', label: 'Pengaturan & Audit Log', icon: Settings, show: hasPermission('settings.manage') || hasPermission('audit_logs.view') },
  ].filter((item) => item.show);

  const handleYearSwitch = async (e) => {
    const nextId = Number(e.target.value);
    if (!nextId || nextId === fiscalYear?.id) return;
    setSwitchingYear(true);
    try {
      await switchFiscalYear(nextId);
      window.location.reload();
    } catch {
      setSwitchingYear(false);
    }
  };

  const handleLogout = async () => {
    await logout();
    navigate('/login');
  };

  return (
    <div className="min-h-screen flex bg-[#f4f6f9] text-slate-900">
      {/* Mobile overlay */}
      {sidebarOpen && (
        <div
          className="fixed inset-0 z-30 bg-slate-950/50 lg:hidden"
          onClick={() => setSidebarOpen(false)}
        />
      )}

      {/* Left Sidebar */}
      <aside
        className={`no-print fixed lg:sticky top-0 left-0 z-40 h-screen w-72 bg-navy-900 text-white flex flex-col shrink-0 transition-transform duration-200 ${
          sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
        }`}
      >
        <div className="px-5 py-5 border-b border-white/10 flex items-center justify-between gap-3">
          <div className="flex items-center gap-3 min-w-0">
            <div className="w-10 h-10 rounded-xl bg-white/10 border border-white/20 flex items-center justify-center shrink-0">
              <Landmark className="w-5 h-5 text-sky-300" />
            </div>
            <div className="min-w-0">
              <div className="font-bold tracking-wide text-sm text-white truncate">SIRUP BKK BANTEN</div>
              <div className="text-[11px] text-slate-300 leading-tight truncate">
                {agency?.name || 'Balai Kekarantinaan Kesehatan Kelas I Banten'}
              </div>
            </div>
          </div>
          <button
            type="button"
            onClick={() => setSidebarOpen(false)}
            className="lg:hidden p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-white/10"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <nav className="flex-1 overflow-y-auto px-3 py-4 space-y-1">
          {navItems.map((item) => {
            const Icon = item.icon;
            return (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.to === '/'}
                onClick={() => setSidebarOpen(false)}
                className={({ isActive }) =>
                  `flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-medium transition ${
                    isActive
                      ? 'bg-navy-700 text-white shadow-sm border border-white/15'
                      : 'text-slate-300 hover:bg-white/10 hover:text-white'
                  }`
                }
              >
                <Icon className="w-4 h-4 shrink-0" />
                <span className="truncate">{item.label}</span>
              </NavLink>
            );
          })}
        </nav>

        <div className="p-4 border-t border-white/10 bg-navy-950/60">
          <div className="text-xs text-slate-400">Satker: {agency?.satker_code || '415950'}</div>
          <div className="text-xs font-medium text-slate-200 mt-0.5 truncate">{user?.name}</div>
          <button
            type="button"
            onClick={handleLogout}
            className="mt-3 w-full inline-flex items-center justify-center gap-2 px-3 py-2 rounded-lg bg-white/10 hover:bg-rose-600/80 text-xs font-semibold text-white transition"
          >
            <LogOut className="w-4 h-4" />
            Keluar Aplikasi
          </button>
        </div>
      </aside>

      {/* Main content area */}
      <div className="flex-1 flex flex-col min-w-0">
        {/* Top Header */}
        <header className="no-print sticky top-0 z-20 bg-white border-b border-slate-200 px-4 sm:px-6 py-3 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            <button
              type="button"
              onClick={() => setSidebarOpen(true)}
              className="lg:hidden p-2 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100"
            >
              <Menu className="w-5 h-5" />
            </button>
            <div className="min-w-0">
              <h1 className="text-sm sm:text-base font-bold text-navy-900 truncate">
                {agency?.name || 'Balai Kekarantinaan Kesehatan Kelas I Banten'}
              </h1>
              <p className="text-xs text-slate-500 hidden sm:block">
                Sistem Informasi Penyusunan Rencana Umum Pengadaan
              </p>
            </div>
          </div>

          <div className="flex items-center gap-3 shrink-0">
            {/* Fiscal Year Badge / Switcher */}
            <div className="relative">
              <select
                aria-label="Tahun Anggaran Aktif"
                disabled={switchingYear || accessibleYears.length <= 1}
                value={fiscalYear?.id || ''}
                onChange={handleYearSwitch}
                className="appearance-none bg-navy-50 border border-navy-600/30 text-navy-900 font-semibold text-xs sm:text-sm rounded-lg pl-3 pr-8 py-1.5 focus:outline-none focus:ring-2 focus:ring-navy-600 disabled:opacity-90"
              >
                {accessibleYears.length > 0 ? (
                  accessibleYears.map((fy) => (
                    <option key={fy.id} value={fy.id}>
                      TA {fy.year}
                    </option>
                  ))
                ) : (
                  <option value={fiscalYear?.id || ''}>TA {fiscalYear?.year || '-'}</option>
                )}
              </select>
              <ChevronDown className="w-3.5 h-3.5 text-navy-700 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
            </div>

            {/* User Pill */}
            <div className="hidden sm:flex items-center gap-2.5 pl-3 border-l border-slate-200">
              <div className="w-8 h-8 rounded-full bg-navy-900 text-white flex items-center justify-center text-xs font-bold">
                {(user?.name || 'U').slice(0, 2).toUpperCase()}
              </div>
              <div className="text-right">
                <div className="text-xs font-semibold text-slate-900 leading-tight">{user?.name}</div>
                <div className="text-[11px] font-medium text-navy-700">{roleName}</div>
              </div>
            </div>
          </div>
        </header>

        <main className="flex-1 p-4 sm:p-6 max-w-[1600px] w-full mx-auto">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
