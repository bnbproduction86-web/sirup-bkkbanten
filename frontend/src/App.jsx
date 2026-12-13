import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { AuthProvider, useAuth } from './contexts/AuthContext';
import MainLayout from './layouts/MainLayout';
import LoginPage from './pages/LoginPage';
import DashboardPage from './pages/DashboardPage';
import RkaImportPage from './pages/RkaImportPage';
import BudgetAccountsPage from './pages/BudgetAccountsPage';
import RupPackagesPage from './pages/RupPackagesPage';
import ApprovalsPage from './pages/ApprovalsPage';
import ReportsPage from './pages/ReportsPage';
import SirupLkppPage from './pages/SirupLkppPage';
import FiscalYearsPage from './pages/FiscalYearsPage';
import UsersRolesPage from './pages/UsersRolesPage';
import SettingsAuditPage from './pages/SettingsAuditPage';

function ProtectedRoute({ children, permission }) {
  const { isAuthenticated, loading, hasPermission } = useAuth();

  if (loading) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-[#f4f6f9] text-slate-600 text-sm">
        Memuat sesi SIRUP BKK BANTEN...
      </div>
    );
  }

  if (!isAuthenticated) {
    return <Navigate to="/login" replace />;
  }

  if (permission && !hasPermission(permission)) {
    return (
      <div className="p-6 bg-white rounded-2xl border border-rose-200 text-rose-800 text-sm">
        Anda tidak memiliki hak akses untuk membuka halaman ini.
      </div>
    );
  }

  return children;
}

export default function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route
            path="/"
            element={
              <ProtectedRoute>
                <MainLayout />
              </ProtectedRoute>
            }
          >
            <Route index element={<ProtectedRoute permission="dashboard.view"><DashboardPage /></ProtectedRoute>} />
            <Route path="rka-imports" element={<ProtectedRoute permission="rka.import"><RkaImportPage /></ProtectedRoute>} />
            <Route path="budget-accounts" element={<ProtectedRoute permission="budget.view"><BudgetAccountsPage /></ProtectedRoute>} />
            <Route path="rup-packages" element={<ProtectedRoute permission="rup.view"><RupPackagesPage /></ProtectedRoute>} />
            <Route path="approvals" element={<ProtectedRoute permission="rup.view"><ApprovalsPage /></ProtectedRoute>} />
            <Route path="reports" element={<ProtectedRoute permission="reports.view"><ReportsPage /></ProtectedRoute>} />
            <Route path="sirup-lkpp" element={<ProtectedRoute permission="sirup_lkpp.manage"><SirupLkppPage /></ProtectedRoute>} />
            <Route path="fiscal-years" element={<ProtectedRoute permission="fiscal_years.manage"><FiscalYearsPage /></ProtectedRoute>} />
            <Route path="users-roles" element={<ProtectedRoute permission="users.manage"><UsersRolesPage /></ProtectedRoute>} />
            <Route path="settings-audit" element={<ProtectedRoute permission="audit_logs.view"><SettingsAuditPage /></ProtectedRoute>} />
          </Route>
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </BrowserRouter>
    </AuthProvider>
  );
}
