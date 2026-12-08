<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Building;
use App\Services\Business\BuildingAccessService;
use App\Support\Localization\SiteLocale;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AuthenticatedSessionController
{
    use AuthorizesRequests;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);

        if (! Auth::attempt($credentials, (bool) $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => [__('The provided credentials are incorrect.')],
            ]);
        }

        if (! ($request->user()?->isActive() ?? false)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => [__('Your account has been deactivated. Please contact your building manager.')],
            ]);
        }

        $request->session()->regenerate();

        $user = $request->user();
        $locale = $user?->siteLocale() ?? SiteLocale::default();

        $request->session()->put(SiteLocale::SESSION_KEY, $locale);
        Cookie::queue(cookie()->forever(SiteLocale::COOKIE_NAME, $locale));

        $buildingId = Building::query()
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->whereIn('id', app(BuildingAccessService::class)->accessibleBuildingIds($user)))
            ->orderBy('name')
            ->value('id');

        if ($buildingId !== null) {
            $request->session()->put('current_building_id', $buildingId);
        } else {
            $request->session()->forget('current_building_id');
        }

        return redirect()->intended(route('portal.dashboard'));
    }

    public function destroy(): RedirectResponse
    {
        Auth::guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    }
}
