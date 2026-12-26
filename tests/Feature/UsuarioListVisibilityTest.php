<?php

namespace Tests\Feature;

use App\Http\Controllers\PanelController;
use App\Services\Legacy\UsuarioRepository;
use App\Services\Legacy\OrigenEquipoPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class UsuarioListVisibilityTest extends TestCase
{
    public function test_users_view_compiles_to_valid_php(): void
    {
        $source = file_get_contents(resource_path('views/panel/usuarios.blade.php'));
        $compiled = app('blade.compiler')->compileString($source);
        $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE));
    }

    public function test_default_list_includes_all_equipment(): void
    {
        $this->checkFilter([], null);
    }

    public function test_inactive_users_remain_explicitly_consultable(): void
    {
        $this->checkFilter(['estado_usuario' => '0'], 0);
    }

    private function checkFilter(array $query, ?int $expected): void
    {
        DB::shouldReceive('connection')->never();
        $repo = Mockery::mock(UsuarioRepository::class);
        $repo->shouldReceive('listarTodos')->once()->with('', $expected, null)->andReturn([]);
        $repo->shouldReceive('listarAreasActivas')->once()->andReturn([]);
        $presenter = Mockery::mock(OrigenEquipoPresenter::class);
        $presenter->shouldReceive('options')->once()->andReturn([]);
        $view = app(PanelController::class)->usuarios(
            Request::create('/panel/usuarios', 'GET', $query),
            $repo,
            $presenter
        );
        $this->assertSame($expected, $view->getData()['estadoUsuarioFiltro']);
        $this->assertSame([], $view->getData()['usuarios']);
    }
}
