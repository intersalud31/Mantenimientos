<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

final class PanelPaginationTest extends TestCase
{
    public function test_pagination_shows_ranges_and_preserves_filters_on_first_middle_and_last_page(): void
    {
        foreach ([1, 2, 4] as $page) {
            $rows=new LengthAwarePaginator(range(1, 10), 40, 10, $page, ['path'=>'/synthetic','query'=>['q'=>'aire', 'mes'=>'2026-12']]);
            $view=$this->blade('<x-panel.pagination :paginator="$rows" />', ['rows'=>$rows]);
            $view->assertSee('Mostrando '.(($page-1)*10+1).'–'.($page*10).' de 40 registros')
                ->assertSee('Página '.$page.' de 4')->assertSee('nav role="navigation"', false);
            if ($page===1) $view->assertSee('aria-disabled="true"', false)->assertSee('page=2', false);
            elseif ($page===4) $view->assertSee('aria-disabled="true"', false)->assertSee('page=3', false);
            else $view->assertSee('page=1', false)->assertSee('page=3', false);
            $view->assertSee('q=aire', false)->assertSee('mes=2026-12', false);
        }
    }

    public function test_pagination_handles_empty_single_and_out_of_range_pages(): void
    {
        $this->blade('<x-panel.pagination :total="0" :count="0" />')->assertSee('Sin registros')->assertSee('Página 1 de 1');
        $this->blade('<x-panel.pagination :total="3" :count="3" />')->assertSee('Mostrando 1–3 de 3 registros');
        $this->blade('<x-panel.pagination :total="3" :current="2" :last="1" :count="0" />')
            ->assertSee('Sin registros en esta página')->assertDontSee('Mostrando 11');
    }
}
