<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Tests;

use Illuminate\Support\ServiceProvider;
use SloukaPetr\Fio\FioServiceProvider;

final class ConfigTest extends TestCase
{
    public function test_package_config_loads_with_documented_defaults(): void
    {
        $this->assertSame('https://fioapi.fio.cz/v1/rest', config('fio.base_url'));
        $this->assertNull(config('fio.token'));
        $this->assertSame(30, config('fio.timeout'));
        $this->assertSame(10, config('fio.connect_timeout'));
        $this->assertSame(30, config('fio.throttle.interval'));
        $this->assertSame(35, config('fio.throttle.max_wait'));
        $this->assertSame(30, config('fio.initial_days'));
        $this->assertSame(3, config('fio.overlap_days'));
    }

    public function test_config_is_published_under_the_fio_config_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(FioServiceProvider::class, 'fio-config');

        $this->assertCount(1, $paths);

        $source = array_key_first($paths);

        $this->assertSame(realpath(dirname(__DIR__).'/config/fio.php'), realpath($source));
        $this->assertSame(config_path('fio.php'), $paths[$source]);
    }
}
