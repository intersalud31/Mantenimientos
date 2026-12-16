<?php

namespace App\Services\Legacy;

use App\Models\User;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class EquipoObservacionService
{
    public const CATEGORIES = ['general' => 'Observación general', 'falla' => 'Falla detectada', 'revision' => 'Revisión'];

    private function authorize(Guard $guard, bool $lock = false): User
    {
        $identity = $guard->user();
        abort_unless($identity instanceof User, 403);
        $query = User::whereKey($identity->getAuthIdentifier());
        if ($lock) $query->lockForUpdate();
        $user = $query->first();
        abort_unless($user && $user->estado === 1 && Gate::forUser($user)->allows('access-panel'), 403);
        return $user;
    }

    public function history(Guard $guard, int $id): array
    {
        $this->authorize($guard);
        $equipment = DB::table('usuarios as u')->leftJoin('areas as a', 'a.id', '=', 'u.area_id')
            ->where('u.id', $id)->select('u.*', 'a.nombre as area_nombre')->first();
        abort_unless($equipment, 404);
        $ready = Schema::hasTable('ti_equipo_observaciones');
        $notes = $ready ? DB::table('ti_equipo_observaciones')->where('equipo_id', $id)
            ->orderByDesc('id')->paginate(15, ['*'], 'notas_page')->withQueryString() : null;

        return ['equipment' => $equipment, 'notes' => $notes, 'ready' => $ready, 'categories' => self::CATEGORIES];
    }

    public function add(Guard $guard, int $id, array $input): void
    {
        $this->authorize($guard);
        abort_unless(Schema::hasTable('ti_equipo_observaciones'), 503, 'Bitácora pendiente de activar.');
        if (is_string($input['comentario'] ?? null)) $input['comentario'] = trim($input['comentario']);
        $data = Validator::make($input, [
            'comentario' => ['required', 'string', 'max:3000'],
            'categoria' => ['nullable', Rule::in(array_keys(self::CATEGORIES))],
            'request_id' => ['required', 'uuid'],
        ], [
            'comentario.required' => 'Escribe la descripción de la observación.',
            'comentario.string' => 'La descripción debe ser un texto.',
            'comentario.max' => 'La descripción no puede superar los 3000 caracteres.',
        ])->validate();
        $data['categoria'] = $data['categoria'] ?? 'general';

        DB::transaction(function () use ($guard, $id, $data) {
            $actor = $this->authorize($guard, true);
            // Serialize appends with assignment/deletion operations on this equipment.
            abort_unless(DB::table('usuarios')->where('id', $id)->lockForUpdate()->first(), 404);
            $existing = DB::table('ti_equipo_observaciones')->where('request_id', $data['request_id'])->first();
            if ($existing) {
                if ((int) $existing->equipo_id === $id && (int) $existing->autor_id === $actor->id
                    && $existing->comentario === $data['comentario'] && $existing->categoria === $data['categoria']) return;
                throw ValidationException::withMessages(['comentario' => 'La solicitud ya fue utilizada. Recarga la ficha antes de continuar.']);
            }
            DB::table('ti_equipo_observaciones')->insert([
                'equipo_id' => $id, 'autor_id' => $actor->id, 'autor_nombre' => $actor->nombre,
                'comentario' => $data['comentario'], 'categoria' => $data['categoria'],
                'request_id' => $data['request_id'], 'created_at' => now(),
            ]);
        });
    }
}
