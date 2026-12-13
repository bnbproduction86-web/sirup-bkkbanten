import axios from 'axios';

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  headers: {
    Accept: 'application/json',
  },
});

api.interceptors.request.use((config) => {
  const token = localStorage.getItem('sirup_token');
  const fiscalYearRaw = localStorage.getItem('sirup_fiscal_year');

  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  if (fiscalYearRaw) {
    try {
      const fy = JSON.parse(fiscalYearRaw);
      if (fy?.id) {
        config.headers['X-Fiscal-Year-Id'] = String(fy.id);
      }
    } catch {
      // ignore invalid JSON
    }
  }

  return config;
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      const isLoginRequest = error.config?.url?.includes('/auth/login');
      if (!isLoginRequest) {
        localStorage.removeItem('sirup_token');
        localStorage.removeItem('sirup_user');
        localStorage.removeItem('sirup_fiscal_year');
        if (window.location.pathname !== '/login') {
          window.location.href = '/login';
        }
      }
    }
    return Promise.reject(error);
  }
);

export async function downloadBlob(url, fallbackFilename, params = {}) {
  const response = await api.get(url, {
    params,
    responseType: 'blob',
  });

  const disposition = response.headers['content-disposition'];
  let filename = fallbackFilename;
  if (disposition) {
    const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
    if (match?.[1]) {
      filename = match[1].replace(/['"]/g, '');
    }
  }

  const blobUrl = window.URL.createObjectURL(new Blob([response.data]));
  const link = document.createElement('a');
  link.href = blobUrl;
  link.setAttribute('download', filename);
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.URL.revokeObjectURL(blobUrl);
}

export function extractErrorMessage(err, fallback = 'Terjadi kesalahan pada sistem.') {
  const data = err?.response?.data;
  if (data?.errors) {
    const firstKey = Object.keys(data.errors)[0];
    if (firstKey && Array.isArray(data.errors[firstKey])) {
      return data.errors[firstKey][0];
    }
  }
  return data?.message || err?.message || fallback;
}

export default api;
