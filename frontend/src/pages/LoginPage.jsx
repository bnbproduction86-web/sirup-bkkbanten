import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Eye, EyeOff, Landmark, Lock, ShieldCheck, User as UserIcon, Calendar } from 'lucide-react';
import api, { extractErrorMessage } from '../services/api';
import { useAuth } from '../contexts/AuthContext';

export default function LoginPage() {
  const { login, isAuthenticated } = useAuth();
  const navigate = useNavigate();

  const [fiscalYears, setFiscalYears] = useState([]);
  const [loadingYears, setLoadingYears] = useState(true);
  const [form, setForm] = useState({ username: '', password: '', fiscal_year_id: '' });
  const [showPassword, setShowPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    if (isAuthenticated) {
      navigate('/', { replace: true });
    }
  }, [isAuthenticated, navigate]);

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const { data } = await api.get('/auth/fiscal-years');
        if (!active) return;
        const years = data.data || [];
        setFiscalYears(years);
        const def = years.find((y) => y.is_default) || years[0];
        if (def) {
          setForm((prev) => ({ ...prev, fiscal_year_id: String(def.id) }));
        }
      } catch (err) {
        if (active) setError(extractErrorMessage(err, 'Gagal memuat daftar tahun anggaran.'));
      } finally {
        if (active) setLoadingYears(false);
      }
    })();
    return () => {
      active = false;
    };
  }, []);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');
    if (!form.fiscal_year_id) {
      setError('Silakan pilih Tahun Anggaran terlebih dahulu.');
      return;
    }
    setSubmitting(true);
    try {
      await login({
        username: form.username.trim(),
        password: form.password,
        fiscal_year_id: Number(form.fiscal_year_id),
      });
      navigate('/', { replace: true });
    } catch (err) {
      setError(extractErrorMessage(err, 'Login gagal. Periksa kembali kredensial Anda.'));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen bg-gradient-to-br from-navy-950 via-navy-900 to-navy-800 flex items-center justify-center p-4">
      <div className="w-full max-w-4xl grid grid-cols-1 md:grid-cols-12 bg-white rounded-3xl shadow-2xl overflow-hidden border border-white/10">
        {/* Left Identity Panel */}
        <div className="md:col-span-5 bg-navy-900 text-white p-8 flex flex-col justify-between relative overflow-hidden">
          <div className="absolute -right-14 -top-14 w-48 h-48 rounded-full bg-white/5" />
          <div className="absolute -left-10 -bottom-12 w-40 h-40 rounded-full bg-sky-400/10" />

          <div className="relative z-10">
            <div className="w-14 h-14 rounded-2xl bg-white/10 border border-white/20 flex items-center justify-center mb-6">
              <Landmark className="w-7 h-7 text-sky-300" />
            </div>
            <p className="text-xs font-semibold uppercase tracking-widest text-sky-300">
              Kementerian Kesehatan RI
            </p>
            <h1 className="text-xl font-bold mt-1 leading-snug">
              Balai Kekarantinaan Kesehatan Kelas I Banten
            </h1>
            <div className="mt-5 inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white/10 border border-white/15 text-xs font-semibold">
              <ShieldCheck className="w-4 h-4 text-emerald-300" />
              SIRUP BKK BANTEN
            </div>
            <p className="mt-4 text-xs text-slate-300 leading-relaxed">
              Sistem Informasi Penyusunan Rencana Umum Pengadaan berbasis RKA-K/L dengan kontrol pagu anggaran dan persetujuan berjenjang Tim Kerja, PPK, dan KPA.
            </p>
          </div>

          <div className="relative z-10 pt-8 border-t border-white/10 text-[11px] text-slate-400">
            Satker Kode: <span className="text-slate-200 font-semibold">415950</span> • Akses dibatasi per Tahun Anggaran
          </div>
        </div>

        {/* Right Login Form */}
        <div className="md:col-span-7 p-8 sm:p-10 flex flex-col justify-center">
          <div className="mb-6">
            <h2 className="text-2xl font-bold text-navy-900">Masuk ke SIRUP BKK BANTEN</h2>
            <p className="text-sm text-slate-500 mt-1">
              Pilih Tahun Anggaran aktif dan masukkan akun Anda untuk melanjutkan.
            </p>
          </div>

          {error && (
            <div className="mb-4 rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">
              {error}
            </div>
          )}

          <form onSubmit={handleSubmit} className="space-y-4">
            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                Tahun Anggaran
              </label>
              <div className="relative">
                <Calendar className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <select
                  required
                  disabled={loadingYears}
                  value={form.fiscal_year_id}
                  onChange={(e) => setForm({ ...form, fiscal_year_id: e.target.value })}
                  className="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-300 bg-slate-50 text-sm font-medium text-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-navy-600"
                >
                  {loadingYears && <option value="">Memuat tahun anggaran...</option>}
                  {!loadingYears && fiscalYears.length === 0 && (
                    <option value="">Tidak ada tahun anggaran aktif</option>
                  )}
                  {fiscalYears.map((fy) => (
                    <option key={fy.id} value={fy.id}>
                      {fy.year} — {fy.name} {fy.is_default ? '(Default)' : ''}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                Username
              </label>
              <div className="relative">
                <UserIcon className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                  type="text"
                  required
                  autoComplete="username"
                  placeholder="Masukkan username"
                  value={form.username}
                  onChange={(e) => setForm({ ...form, username: e.target.value })}
                  className="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-navy-600"
                />
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold uppercase tracking-wide text-slate-600 mb-1.5">
                Password
              </label>
              <div className="relative">
                <Lock className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                  type={showPassword ? 'text' : 'password'}
                  required
                  autoComplete="current-password"
                  placeholder="Masukkan password"
                  value={form.password}
                  onChange={(e) => setForm({ ...form, password: e.target.value })}
                  className="w-full pl-10 pr-10 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-navy-600"
                />
                <button
                  type="button"
                  onClick={() => setShowPassword((prev) => !prev)}
                  className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                >
                  {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                </button>
              </div>
            </div>

            <button
              type="submit"
              disabled={submitting || loadingYears}
              className="w-full py-2.5 px-4 rounded-xl bg-navy-900 hover:bg-navy-800 text-white font-semibold text-sm shadow-md transition disabled:opacity-50"
            >
              {submitting ? 'Memverifikasi Akses...' : 'Masuk ke Aplikasi'}
            </button>
          </form>
        </div>
      </div>
    </div>
  );
}
