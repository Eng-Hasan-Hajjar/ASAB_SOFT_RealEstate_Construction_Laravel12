<?php

namespace App\Http\Controllers;

use App\Support\Workspace;
use Illuminate\Http\JsonResponse;

final class PwaController extends CompanyBaseController
{
    public function manifest(): JsonResponse
    {
        $company = Workspace::company();
        abort_unless($company && !Workspace::ownerHome(), 404);
        $appName = trim((string) $company->setting('branding.app_name', $company->name)) ?: $company->name;
        return response()->json([
            'name' => 'عصب سوفت — '.$appName,
            'short_name' => mb_strimwidth($appName, 0, 30, '…'),
            'description' => 'مساحة عمل داخلية من عصب سوفت لإدارة العمليات.',
            'lang' => 'ar', 'dir' => 'rtl',
            'start_url' => route('dashboard'), 'scope' => url('/'), 'display' => 'standalone', 'orientation' => 'any',
            'background_color' => '#0B2439', 'theme_color' => '#0B2439',
            'icons' => [
                ['src' => asset('assets/images/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('assets/images/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('assets/images/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ])->withHeaders([
            'Content-Type' => 'application/manifest+json; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
