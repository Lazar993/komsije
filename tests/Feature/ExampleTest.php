<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Localization\SiteLocale;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_redirects_guests_to_login(): void
    {
        $this->get('/')
            ->assertRedirect(route('login'));
    }

    public function test_digital_presentation_shows_both_themes_on_desktop_and_mobile(): void
    {
        $this->get(route('pages.professionals'))
            ->assertOk()
            ->assertSee('Komšije na svakom ekranu')
            ->assertSee('images/presentation/desktop-light.webp')
            ->assertSee('images/presentation/desktop-dark.webp')
            ->assertSee('images/presentation/mobile-light.webp?v=2')
            ->assertSee('images/presentation/mobile-dark.webp?v=2');

        $this->withSession([SiteLocale::SESSION_KEY => 'en'])
            ->get(route('pages.professionals'))
            ->assertOk()
            ->assertSee('Komšije on every screen')
            ->assertSee('Mobile view of the app in dark theme');
    }
}
