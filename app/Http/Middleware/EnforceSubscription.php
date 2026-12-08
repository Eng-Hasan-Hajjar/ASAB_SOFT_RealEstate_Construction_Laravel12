<?php
namespace App\Http\Middleware;

use App\Support\{Subscriptions, Workspace};
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * V11-F67/F90 — read-only mode after expiry (only when SUBSCRIPTION_ENFORCEMENT=read_only).
 * Reading and exporting always stay available; only writes answer 402 with a clear message.
 */
class EnforceSubscription
{
    public function handle(Request $request, Closure $next): Response
    {
        $write = !in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        $exempt = $request->routeIs('logout', 'profile.*', 'platform.*', 'support-access.*', 'mfa.*');
        if ($write && !$exempt && (Subscriptions::readOnly(Workspace::company()) || \App\Support\License::restrictsWrites())) {
            abort(402, 'انتهى اشتراك الشركة: البيانات متاحة للقراءة والتصدير، والإضافة والتعديل متوقفان حتى التجديد. تواصل مع عصب سوفت.');
        }
        return $next($request);
    }
}
