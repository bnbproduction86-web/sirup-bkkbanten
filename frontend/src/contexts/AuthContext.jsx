import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import api from '../services/api';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(() => {
    try {
      const raw = localStorage.getItem('sirup_user');
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  });
  const [fiscalYear, setFiscalYear] = useState(() => {
    try {
      const raw = localStorage.getItem('sirup_fiscal_year');
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  });
  const [agency, setAgency] = useState({
    name: 'Balai Kekarantinaan Kesehatan Kelas I Banten',
    satker_code: '415950',
    allow_multi_budget_per_package: true,
  });
  const [loading, setLoading] = useState(Boolean(localStorage.getItem('sirup_token')));

  const persistSession = useCallback((token, nextUser, nextFy, nextAgency) => {
    if (token) localStorage.setItem('sirup_token', token);
    if (nextUser) {
      localStorage.setItem('sirup_user', JSON.stringify(nextUser));
      setUser(nextUser);
    }
    if (nextFy) {
      localStorage.setItem('sirup_fiscal_year', JSON.stringify(nextFy));
      setFiscalYear(nextFy);
    }
    if (nextAgency) {
      setAgency(nextAgency);
    }
  }, []);

  const clearSession = useCallback(() => {
    localStorage.removeItem('sirup_token');
    localStorage.removeItem('sirup_user');
    localStorage.removeItem('sirup_fiscal_year');
    setUser(null);
    setFiscalYear(null);
  }, []);

  const refreshMe = useCallback(async () => {
    const token = localStorage.getItem('sirup_token');
    if (!token) {
      setLoading(false);
      return;
    }
    try {
      const { data } = await api.get('/auth/me');
      persistSession(null, data.user, data.active_fiscal_year, data.agency);
    } catch {
      clearSession();
    } finally {
      setLoading(false);
    }
  }, [clearSession, persistSession]);

  useEffect(() => {
    refreshMe();
  }, [refreshMe]);

  const login = async ({ username, password, fiscal_year_id }) => {
    const { data } = await api.post('/auth/login', { username, password, fiscal_year_id });
    persistSession(data.token, data.user, data.active_fiscal_year);
    await refreshMe();
    return data;
  };

  const switchFiscalYear = async (fiscal_year_id) => {
    const { data } = await api.post('/auth/switch-year', { fiscal_year_id });
    persistSession(data.token, data.user, data.active_fiscal_year);
    return data;
  };

  const logout = async () => {
    try {
      await api.post('/auth/logout');
    } catch {
      // ignore logout error if token expired
    } finally {
      clearSession();
    }
  };

  const hasPermission = useCallback(
    (perm) => {
      if (!user) return false;
      return (user.permissions || []).includes(perm);
    },
    [user]
  );

  const hasRole = useCallback(
    (roleName) => {
      if (!user) return false;
      return (user.roles || []).includes(roleName);
    },
    [user]
  );

  return (
    <AuthContext.Provider
      value={{
        user,
        fiscalYear,
        agency,
        loading,
        isAuthenticated: Boolean(user && localStorage.getItem('sirup_token')),
        login,
        logout,
        switchFiscalYear,
        refreshMe,
        hasPermission,
        hasRole,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
