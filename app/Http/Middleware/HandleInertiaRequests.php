<?php

namespace App\Http\Middleware;

use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'first_name' => $request->user()->first_name,
                    'last_name' => $request->user()->last_name,
                    'email' => $request->user()->email,
                ] : null,
            ],
            'flash' => [
                'message'         => fn () => $request->session()->get('message'),
                'error'           => fn () => $request->session()->get('error'),
                'success'         => fn () => $request->session()->get('success'),
                'status'          => fn () => $request->session()->get('status'),
                'payment_receipt' => fn () => $request->session()->get('payment_receipt'),
                'payment_receipt' => fn () => $request->session()->get('payment_receipt'),
            ],
            'system_settings' => fn () => SystemSetting::first([
                'school_name',
                'school_tagline',
                'logo_path',
                'dashboard_theme',
                'theme_mode',
                'current_session_year',
                'currency_symbol',
                'phone',
                'email',
                'address',
                'receipt_footer_note',
                'registration_number',
            ]),
        ];
    }
}
