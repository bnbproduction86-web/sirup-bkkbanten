<?php

namespace App\Http\Middleware;

use App\Models\FiscalYear;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFiscalYearAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Tidak terautentikasi.'], 401);
        }

        $token = $user->currentAccessToken();
        $tokenFiscalYearId = $this->extractFiscalYearIdFromAbilities($token?->abilities ?? []);

        if (! $tokenFiscalYearId) {
            return response()->json([
                'message' => 'Sesi login tidak memiliki konteks tahun anggaran yang valid. Silakan login ulang.',
            ], 403);
        }

        $headerFiscalYearId = $request->header('X-Fiscal-Year-Id');
        if ($headerFiscalYearId !== null && (int) $headerFiscalYearId !== $tokenFiscalYearId) {
            return response()->json([
                'message' => 'Akses lintas tahun anggaran ditolak. Silakan beralih tahun anggaran secara resmi.',
            ], 403);
        }

        $fiscalYear = FiscalYear::query()
            ->where('id', $tokenFiscalYearId)
            ->where('is_active', true)
            ->first();

        if (! $fiscalYear) {
            return response()->json([
                'message' => 'Tahun anggaran aktif tidak ditemukan atau telah dinonaktifkan.',
            ], 403);
        }

        if (! $user->hasFiscalYearAccess($fiscalYear->id)) {
            return response()->json([
                'message' => 'Anda tidak memiliki hak akses untuk tahun anggaran ini.',
            ], 403);
        }

        $request->attributes->set('fiscal_year_id', $fiscalYear->id);
        $request->attributes->set('fiscal_year', $fiscalYear);
        app()->instance('activeFiscalYear', $fiscalYear);

        return $next($request);
    }

    private function extractFiscalYearIdFromAbilities(array $abilities): ?int
    {
        foreach ($abilities as $ability) {
            if (is_string($ability) && str_starts_with($ability, 'fy:')) {
                $id = (int) substr($ability, 3);
                if ($id > 0) {
                    return $id;
                }
            }
        }

        return null;
    }
}
