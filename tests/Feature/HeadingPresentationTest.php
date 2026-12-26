<?php

namespace Tests\Feature;

use Tests\TestCase;

final class HeadingPresentationTest extends TestCase
{
    public function test_templates_do_not_render_retired_decorative_heading_classes(): void
    {
        $violations = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($files as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) continue;
            $html = file_get_contents($file->getPathname());
            preg_match_all('/class\s*=\s*([\'"])(.*?)\1/s', $html, $classes);
            foreach ($classes[2] as $class) {
                if (preg_match('/\b(?:section-kicker|module-header-kicker|page-header-kicker|modal-panel-kicker|app-context-kicker|auth-eyebrow)\b/', $class)) {
                    $violations[] = $file->getFilename().': '.$class;
                }
            }
        }
        self::assertSame([], $violations);
    }

    public function test_filter_title_remains_a_heading_without_duplicate_subtitle(): void
    {
        $html = (string) $this->blade('<x-panel.filter-bar title="Periodo de consulta" subtitle="Periodo de consulta"><input name="anio" value="2026"></x-panel.filter-bar>');
        self::assertSame(1, substr_count($html, 'Periodo de consulta'));
        self::assertStringContainsString('<h2 class="panel-section-title panel-filter-title">', $html);
        self::assertStringContainsString('name="anio"', $html);
    }

    public function test_compiled_styles_preserve_the_existing_shell_and_retire_overline_rules(): void
    {
        $styles = file_get_contents(public_path('css/app.css'));
        self::assertStringContainsString('grid-template-columns: var(--app-sidebar-width) minmax(0, 1fr)', $styles);
        self::assertStringContainsString('var(--panel-font-base)', $styles);
        self::assertStringNotContainsString('kicker', $styles);
    }

    public function test_useful_filter_description_is_preserved(): void
    {
        $html = (string) $this->blade('<x-panel.filter-bar title="Periodo" subtitle="Selecciona el año y semestre." />');
        self::assertStringContainsString('Selecciona el año y semestre.', $html);
    }

    public function test_page_header_deduplicates_case_and_html_entities(): void
    {
        $html = view('panel.partials.page-header', [
            'title'=>'Configuración', 'subtitle'=>' CONFIGURACI&Oacute;N ', 'kicker'=>'Decorativo retirado',
        ])->render();
        self::assertStringContainsString('<h1', $html);
        self::assertStringNotContainsString('page-header-subtitle', $html);
        self::assertStringNotContainsString('Decorativo retirado', $html);
    }

    public function test_topbar_keeps_one_context_title_and_no_identical_subtitle(): void
    {
        $html = view('panel.partials.topbar-saas', [
            'module'=>'sgi', 'pageTitle'=>'Dashboard SGI', 'pageSubtitle'=>'Dashboard SGI', 'showModuleContext'=>true,
        ])->render();
        self::assertStringContainsString('<strong>Dashboard SGI</strong>', $html);
        self::assertStringNotContainsString('<span>Dashboard SGI</span>', $html);
        self::assertStringNotContainsString('app-context-kicker', $html);
        $hidden = view('panel.partials.topbar-saas', [
            'module'=>'sgi', 'pageTitle'=>'Dashboard SGI', 'showModuleContext'=>false,
        ])->render();
        self::assertStringNotContainsString('<strong>Dashboard SGI</strong>', $hidden);
    }
}
