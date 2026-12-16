<?php

namespace Tests\Feature;

use App\Models\OfficeLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaAssetsAndManifestTest extends TestCase
{
    use RefreshDatabase;

    public function test_pwa_manifest_icons_service_worker_and_offline_page_are_valid(): void
    {
        $manifestPath = public_path('manifest.webmanifest');
        $swPath = public_path('sw.js');
        $offlinePath = public_path('offline.html');

        $this->assertFileExists($manifestPath);
        $this->assertFileExists($swPath);
        $this->assertFileExists($offlinePath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#4A5578', $manifest['theme_color']);
        $this->assertSame('#F7F8FA', $manifest['background_color']);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertNotEmpty($manifest['icons']);

        $hasAny192 = false;
        $hasAny512 = false;
        $hasMaskable512 = false;

        foreach ($manifest['icons'] as $icon) {
            $iconFile = public_path(ltrim($icon['src'], '/'));
            $this->assertFileExists($iconFile);
            $dimensions = getimagesize($iconFile);
            $this->assertNotFalse($dimensions);
            $this->assertSame($icon['sizes'], "{$dimensions[0]}x{$dimensions[1]}");

            if ($icon['sizes'] === '192x192' && ($icon['purpose'] ?? 'any') === 'any') {
                $hasAny192 = true;
            }
            if ($icon['sizes'] === '512x512' && ($icon['purpose'] ?? 'any') === 'any') {
                $hasAny512 = true;
            }
            if ($icon['sizes'] === '512x512' && ($icon['purpose'] ?? '') === 'maskable') {
                $hasMaskable512 = true;
            }
        }

        $this->assertTrue($hasAny192);
        $this->assertTrue($hasAny512);
        $this->assertTrue($hasMaskable512);

        // Verify iOS apple-touch-icon is 180x180
        $appleIcon = public_path('apple-touch-icon.png');
        $this->assertFileExists($appleIcon);
        $appleInfo = getimagesize($appleIcon);
        $this->assertSame(180, $appleInfo[0]);
        $this->assertSame(180, $appleInfo[1]);

        // Verify Service Worker strictly excludes private media, export downloads, and non-GET requests
        $swContent = (string) file_get_contents($swPath);
        $this->assertStringContainsString("request.method !== 'GET'", $swContent);
        $this->assertStringContainsString('/media/', $swContent);
        $this->assertStringContainsString('/export/', $swContent);
        $this->assertStringContainsString('/offline.html', $swContent);
    }

    public function test_guest_and_authenticated_layouts_render_android_and_ios_pwa_meta_tags(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('name="theme-color" content="#4A5578"', false)
            ->assertSee('name="mobile-web-app-capable" content="yes"', false)
            ->assertSee('name="apple-mobile-web-app-capable" content="yes"', false)
            ->assertSee('name="apple-mobile-web-app-status-bar-style" content="black-translucent"', false)
            ->assertSee('name="apple-mobile-web-app-title" content="Absensi GayuhNet"', false)
            ->assertSee('apple-touch-icon.png', false)
            ->assertSee('Install di iPhone / iOS')
            ->assertSee('Add to Home Screen')
            ->assertSee('Pasang Aplikasi Absensi');

        $office = OfficeLocation::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);

        $this->actingAs($employee)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('name="apple-mobile-web-app-capable" content="yes"', false)
            ->assertSee('name="apple-mobile-web-app-status-bar-style" content="black-translucent"', false)
            ->assertSee('apple-touch-icon.png', false)
            ->assertSee('Install di iPhone / iOS')
            ->assertSee('Pasang Aplikasi (PWA)')
            ->assertSee('Pasang Aplikasi Absensi');

        // Ensure JS detection covers both Safari and Chrome iOS (CriOS) when not standalone
        $pwaJs = (string) file_get_contents(resource_path('js/pwa.js'));
        $this->assertStringContainsString('CriOS', $pwaJs);
        $this->assertStringContainsString('window.navigator.standalone === true', $pwaJs);
    }

    public function test_pwa_shortcuts_route_each_role_without_forbidden_errors(): void
    {
        $office = OfficeLocation::factory()->create();
        $employee = User::factory()->create(['default_office_id' => $office->id]);
        $intern = User::factory()->intern()->create(['default_office_id' => $office->id]);
        $hrd = User::factory()->hrd()->create(['default_office_id' => $office->id]);
        $admin = User::factory()->admin()->create(['default_office_id' => $office->id]);

        $this->actingAs($employee)->get('/shortcut/absensi')->assertRedirect(route('employee.attendance.index'));
        $this->actingAs($employee)->get('/shortcut/riwayat')->assertRedirect(route('employee.attendance.history'));

        $this->actingAs($intern)->get('/shortcut/absensi')->assertRedirect(route('employee.attendance.index'));
        $this->actingAs($intern)->get('/shortcut/riwayat')->assertRedirect(route('employee.attendance.history'));

        $this->actingAs($hrd)->get('/shortcut/absensi')->assertRedirect(route('admin.attendance.self'));
        $this->actingAs($hrd)->get('/shortcut/riwayat')->assertRedirect(route('admin.attendance.history'));

        $this->actingAs($admin)->get('/shortcut/absensi')->assertRedirect(route('admin.dashboard'));
        $this->actingAs($admin)->get('/shortcut/riwayat')->assertRedirect(route('admin.reports.index'));
    }
}
