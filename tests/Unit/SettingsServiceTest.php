<?php

namespace Tests\Unit;

use Coderstm\Facades\Settings;
use Coderstm\Services\SettingsService;
use PHPUnit\Framework\Attributes\Test;
use Tests\BaseTestCase;

class SettingsServiceTest extends BaseTestCase
{
    protected string $tmpPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpPath = sys_get_temp_dir().'/settings-'.uniqid().'.json';
        config(['coderstm.settings_path' => $this->tmpPath]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tmpPath.'*') as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    #[Test]
    public function it_can_set_and_get_settings()
    {
        Settings::set('config', [
            'name' => 'Test App',
            'email' => 'test@example.com',
        ]);

        $this->assertEquals('Test App', Settings::get('config.name'));
        $this->assertEquals('test@example.com', Settings::get('config.email'));
        $this->assertEquals('Test App', Settings::get('config')['name']);
    }

    #[Test]
    public function it_returns_default_for_non_existent_key()
    {
        $this->assertEquals('default', Settings::get('config.non-existent', 'default'));
        $this->assertEquals([], Settings::get('missing', []));
    }

    #[Test]
    public function it_persists_to_the_json_file()
    {
        Settings::set('config', ['name' => 'Persisted']);

        $this->assertFileExists($this->tmpPath);

        $raw = json_decode(file_get_contents($this->tmpPath), true);
        $this->assertEquals('Persisted', $raw['config']['name']);
    }

    #[Test]
    public function it_maps_config_group_to_multiple_config_keys()
    {
        Settings::set('config', [
            'name' => 'Test Application',
            'email' => 'admin@example.com',
            'currency' => 'EUR',
            'timezone' => 'America/New_York',
        ]);

        Settings::syncConfig();

        $this->assertEquals('admin@example.com', config('coderstm.admin_email'));
        $this->assertEquals('admin@example.com', config('mail.from.address'));
        $this->assertEquals('Test Application', config('mail.from.name'));
        $this->assertEquals('EUR', config('stripe.currency'));
        $this->assertEquals('America/New_York', config('app.timezone'));
    }

    #[Test]
    public function it_maps_subscription_and_checkout_groups()
    {
        Settings::set('config', [
            'subscription' => ['anchor_from_invoice' => false, 'downgrade_timing' => 'immediate'],
            'checkout' => ['abandoned_cart_hours' => 4],
        ]);

        Settings::syncConfig();

        $this->assertArrayHasKey('anchor_from_invoice', config('coderstm.subscription'));
        $this->assertArrayHasKey('downgrade_timing', config('coderstm.subscription'));
        $this->assertEquals(4, config('coderstm.shop.abandoned_cart_hours'));
    }

    #[Test]
    public function it_merges_array_settings_onto_config_defaults_when_merge_enabled()
    {
        config([
            'coderstm.settings_override' => [
                'payment-providers' => [
                    'alias' => 'coderstm.payment-providers',
                    'merge' => true,
                ],
            ],
            'coderstm.payment-providers.stripe' => [
                'provider' => 'stripe',
                'enabled' => true,
                'order' => 1,
                'key' => 'default_key',
            ],
        ]);

        Settings::set('payment-providers', [
            'stripe' => ['key' => 'settings_key'],
        ]);

        $this->assertEquals('settings_key', config('coderstm.payment-providers.stripe.key'));
        $this->assertEquals(1, config('coderstm.payment-providers.stripe.order'));
        $this->assertTrue(config('coderstm.payment-providers.stripe.enabled'));
    }

    #[Test]
    public function it_applies_overrides_immediately_on_set()
    {
        Settings::set('config', ['email' => 'immediate@example.com']);

        $this->assertEquals('immediate@example.com', config('coderstm.admin_email'));
        $this->assertEquals('immediate@example.com', config('mail.from.address'));
    }

    #[Test]
    public function service_is_bindable_as_settings()
    {
        $this->assertInstanceOf(SettingsService::class, app('settings'));
    }

    #[Test]
    public function it_writes_atomically_without_leaving_temp_files()
    {
        Settings::set('config', ['name' => 'Atomic']);

        $this->assertFileExists($this->tmpPath);
        $this->assertSame([], glob(dirname($this->tmpPath).'/.settings-*'));
        $this->assertIsArray(json_decode(file_get_contents($this->tmpPath), true));
    }

    #[Test]
    public function it_creates_the_settings_directory_when_missing()
    {
        $directory = sys_get_temp_dir().'/coderstm-settings-'.uniqid();
        $nested = $directory.'/nested/settings.json';

        try {
            (new SettingsService)->setPath($nested)->set('config', ['name' => 'Nested']);

            $this->assertFileExists($nested);
        } finally {
            @unlink($nested);
            @rmdir(dirname($nested));
            @rmdir($directory);
        }
    }

    #[Test]
    public function it_preserves_existing_file_permissions()
    {
        file_put_contents($this->tmpPath, '{}');
        chmod($this->tmpPath, 0640);

        (new SettingsService)->setPath($this->tmpPath)->set('config', ['name' => 'Perm']);

        $this->assertSame(0640, fileperms($this->tmpPath) & 0777);
    }

    #[Test]
    public function it_acquires_a_lock_file_by_default()
    {
        (new SettingsService)->setPath($this->tmpPath)->set('config', ['name' => 'Locked']);

        $this->assertFileExists($this->tmpPath.'.lock');
    }

    #[Test]
    public function it_can_disable_locking()
    {
        (new SettingsService)->setPath($this->tmpPath)->withoutLock()->set('config', ['name' => 'Unlocked']);

        $this->assertFileExists($this->tmpPath);
        $this->assertFileDoesNotExist($this->tmpPath.'.lock');
    }

    #[Test]
    public function it_respects_the_settings_lock_config_option()
    {
        config(['coderstm.settings_lock' => false]);

        (new SettingsService)->setPath($this->tmpPath)->set('config', ['name' => 'Config']);

        $this->assertFileExists($this->tmpPath);
        $this->assertFileDoesNotExist($this->tmpPath.'.lock');
    }
}
