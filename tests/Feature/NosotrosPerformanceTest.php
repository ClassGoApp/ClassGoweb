<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NosotrosPerformanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::connection('sqlite')->create('optionbuilder__settings', function (Blueprint $table) {
            $table->id();
            $table->string('section')->nullable();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
        });
    }
    public function test_nosotros_and_alianzas_render_without_base64_and_with_lazy_loading(): void
    {
        $alianzas = new Collection();
        for ($i = 1; $i <= 10; $i++) {
            $alianzas->push((object) [
                'id' => $i,
                'titulo' => "Alianza {$i}",
                'categoria' => 'Educación',
                'enlace' => "https://example.com/{$i}",
                'imagen' => "alianzas/logo_{$i}.webp",
                'descripcion' => "Descripción de la alianza {$i}",
            ]);
        }

        $teamGroups = new Collection([
            1 => new Collection([
                (object) ['name' => 'Member 1', 'last_name' => 'One', 'role' => 'Dev', 'photo' => 'team/m1.webp', 'platform' => 'linkedin', 'platform_link' => 'https://linkedin.com'],
                (object) ['name' => 'Member 2', 'last_name' => 'Two', 'role' => 'QA', 'photo' => 'team/m2.webp', 'platform' => 'github', 'platform_link' => 'https://github.com'],
            ]),
        ]);

        $start = microtime(true);
        $nosotrosHtml = view('vistas.view.pages.nosotros', [
            'alianzas' => $alianzas,
            'teamGroups' => $teamGroups,
        ])->render();
        $alianzasHtml = view('components.alianzas', [
            'alianzas' => $alianzas,
        ])->render();
        $elapsedMs = (microtime(true) - $start) * 1000;

        $this->assertStringNotContainsString('data:image/', $nosotrosHtml);
        $this->assertStringNotContainsString('data:image/', $alianzasHtml);
        $this->assertStringContainsString('loading="lazy"', $nosotrosHtml);
        $this->assertStringContainsString('decoding="async"', $nosotrosHtml);
        $this->assertStringContainsString('loading="lazy"', $alianzasHtml);
        $this->assertStringContainsString('storage/alianzas/logo_1.webp', $nosotrosHtml);
        $this->assertStringContainsString('storage/team/m1.webp', $nosotrosHtml);
        $this->assertStringContainsString('storage/alianzas/logo_1.webp', $alianzasHtml);

        $totalKb = round((strlen($nosotrosHtml) + strlen($alianzasHtml)) / 1024, 2);
        $nosotrosKb = round(strlen($nosotrosHtml) / 1024, 2);
        $alianzasKb = round(strlen($alianzasHtml) / 1024, 2);
        fwrite(STDOUT, "\n[Metrics] nosotros.blade.php={$nosotrosKb} KB | components/alianzas.blade.php={$alianzasKb} KB | total={$totalKb} KB | render_time=" . round($elapsedMs, 2) . " ms\n");
        $this->assertLessThan(150, $totalKb, "HTML rendered size ({$totalKb} KB) should be well under 150 KB.");
        $this->assertLessThan(3000, $elapsedMs, "Render time ({$elapsedMs} ms) should be under 3000 ms.");
    }
}
