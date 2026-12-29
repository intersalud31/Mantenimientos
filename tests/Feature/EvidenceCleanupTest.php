<?php

namespace Tests\Feature;

use App\Support\EvidenceCleanup;
use App\Http\Controllers\EditarMantenimientoController;
use App\Services\Legacy\MantenimientoEventoRepository;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

final class EvidenceCleanupTest extends TestCase
{
    public function test_cleanup_removes_only_the_new_file(): void
    {
        $disk = Storage::fake('local');
        $disk->put('sgi/constancias/old.pdf', 'historic');
        $disk->put('sgi/constancias/new.pdf', 'new');
        self::assertTrue(EvidenceCleanup::remove('local', 'sgi/constancias/new.pdf'));
        $disk->assertMissing('sgi/constancias/new.pdf');
        self::assertSame('historic', $disk->get('sgi/constancias/old.pdf'));
    }

    public function test_cleanup_logs_failure_without_disclosing_the_path(): void
    {
        $disk = Mockery::mock(Storage::fake('local'))->makePartial();
        $disk->shouldReceive('delete')->once()->andReturnFalse();
        Storage::set('local', $disk);
        Log::shouldReceive('error')->once()->withArgs(function ($message, $context) {
            return $context['disk'] === 'local' && $context['error'] === 'delete_returned_false'
                && $context['path_hash'] === hash('sha256', 'private/new.pdf')
                && !str_contains(json_encode($context), 'private/new.pdf');
        });
        self::assertFalse(EvidenceCleanup::remove('local', 'private/new.pdf'));
    }

    public function test_cleanup_logs_exceptions_and_preserves_the_original_error_flow(): void
    {
        $disk = Mockery::mock(Storage::fake('local'))->makePartial();
        $disk->shouldReceive('delete')->once()->andThrow(new \RuntimeException('Sensitive path'));
        Storage::set('local', $disk);
        Log::shouldReceive('error')->once()->withArgs(fn ($message, $context) =>
            $context['error'] === \RuntimeException::class && !str_contains(json_encode($context), 'Sensitive path'));
        self::assertFalse(EvidenceCleanup::remove('local', 'private/new.pdf'));
    }

    public function test_edit_cleans_a_partial_new_upload_and_keeps_the_previous_pdf(): void
    {
        $disk=Storage::fake('public');
        $disk->put('constancias/old.pdf', '%PDF-1.4 historical');
        $file=UploadedFile::fake()->createWithContent('new.pdf', "%PDF-1.4\nnew");
        $newPath='constancias/'.$file->hashName();
        $adapter=Mockery::mock($disk)->makePartial();
        $adapter->shouldReceive('putFileAs')->once()->andReturnUsing(function () use ($disk,$newPath) {
            $disk->put($newPath, 'partial');
            return false;
        });
        Storage::set('public',$adapter);
        $record=(object)['id'=>123,'estado'=>'realizado','evidencia_pdf'=>'constancias/old.pdf'];
        $query=Mockery::mock();
        $query->shouldReceive('where')->once()->with('id',123)->andReturnSelf();
        $query->shouldReceive('lockForUpdate')->once()->andReturnSelf();
        $query->shouldReceive('first')->once()->andReturn($record);
        DB::shouldReceive('transaction')->once()->andReturnUsing(fn ($callback)=>$callback());
        DB::shouldReceive('table')->once()->with('mantenimientos')->andReturn($query);
        $request=Request::create('/test','POST',[
            'fecha_ejecucion'=>'2026-01-01','version'=>hash('sha256',json_encode((array)$record)),
        ],[],['acta'=>$file]);
        try {
            app(EditarMantenimientoController::class)->update($request,123,Mockery::mock(MantenimientoEventoRepository::class));
            self::fail('A failed upload was accepted.');
        } catch (\RuntimeException $exception) {
            self::assertSame('No se pudo guardar el acta.',$exception->getMessage());
        }
        $disk->assertMissing($newPath);
        self::assertSame('%PDF-1.4 historical',$disk->get('constancias/old.pdf'));
    }
}
