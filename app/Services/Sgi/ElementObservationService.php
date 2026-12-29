<?php

namespace App\Services\Sgi;

use App\Security\Sgi\SgiAccess;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ElementObservationService
{
    public const CATEGORIES = ['general' => 'Observación general', 'falla' => 'Falla detectada', 'revision' => 'Revisión'];

    public function __construct(private readonly Connection $db, private readonly SgiAccess $access) {}

    public function history(Guard $guard, int $id, ?int $execution = null): array
    {
        return $this->access->authorized($guard, 'sgi.read', function () use ($id, $execution) {
            $element = $this->db->table('sgi_elements')->where('id', $id)->first();
            abort_unless($element, 404);
            $ready = $this->db->getSchemaBuilder()->hasTable('sgi_element_notes');
            // Membership comes from the immutable execution snapshot, not the current plan.
            $executions = $this->db->table('sgi_executions as x')
                ->join('sgi_schedules as s', 's.id', '=', 'x.schedule_id')
                ->where('s.snapshot->element->id', $id);
            $executionDetail = null;
            if ($execution !== null) {
                $executionDetail = (clone $executions)->where('x.id', $execution)
                    ->select('x.*', 's.scheduled_on', 's.snapshot')->first();
                abort_unless($executionDetail, 404);
                $executionDetail->snapshot = json_decode($executionDetail->snapshot, true, 512, JSON_THROW_ON_ERROR);
                $executions->where('x.id', $execution);
            }
            $executions->whereNotNull('x.observations')->whereRaw("TRIM(x.observations) <> ''")
                ->select('x.id', 'x.observations as body', 'x.actor_reference', 'x.created_at',
                    'x.executed_on', 'x.performed_by', 'x.evidence_path')
                ->selectRaw("'execution' as kind, NULL as category, NULL as actor_name");
            $query = $executions;
            if ($ready && $execution === null) {
                $notes = $this->db->table('sgi_element_notes')->where('element_id', $id)
                    ->select('id', 'body', 'actor_reference', 'created_at')
                    ->selectRaw('NULL as executed_on, NULL as performed_by, NULL as evidence_path')
                    ->addSelect($this->db->raw("'general' as kind"), 'category', 'actor_name');
                $query = $executions->unionAll($notes);
            }
            $entries = $this->db->query()->fromSub($query, 'history')
                ->orderByDesc('created_at')->orderByDesc('kind')->orderByDesc('id')
                ->paginate(15)->withQueryString();
            // Resolve the real account independently of the manually entered performer.
            $actors = $this->db->table('usuarios_sistema')
                ->whereIn('id', $entries->getCollection()->map(fn ($entry) => (int) substr($entry->actor_reference, strlen('usuario_sistema:'))))
                ->pluck('nombre', 'id');
            foreach ($entries as $entry) {
                $actorId = (int) substr($entry->actor_reference, strlen('usuario_sistema:'));
                $entry->registered_by = $entry->actor_name ?: ($actors[$actorId] ?? $entry->actor_reference);
            }
            return compact('element', 'entries', 'ready', 'execution', 'executionDetail') + ['categories' => self::CATEGORIES];
        });
    }

    public function add(Guard $guard, int $id, array $input): void
    {
        if (is_string($input['body'] ?? null)) $input['body'] = trim($input['body']);
        $data = Validator::make($input, [
            'body' => ['required', 'string', 'max:16000'],
            'category' => ['required', Rule::in(array_keys(self::CATEGORIES))],
            'request_id' => ['required', 'uuid'],
        ])->validate();

        $this->access->authorized($guard, 'sgi.execute', function ($actor) use ($guard, $id, $data) {
            $this->access->actor($guard, 'sgi.read');
            abort_unless($this->db->getSchemaBuilder()->hasTable('sgi_element_notes'), 503, 'Historial pendiente de activar.');
            abort_unless($this->db->table('sgi_elements')->where('id', $id)->lockForUpdate()->first(), 404);
            $existing = $this->db->table('sgi_element_notes')->where('request_id', $data['request_id'])->first();
            if ($existing) {
                if ((int) $existing->element_id === $id && $existing->actor_reference === $actor
                    && $existing->body === $data['body'] && $existing->category === $data['category']) return;
                throw ValidationException::withMessages(['body' => 'La solicitud ya fue utilizada. Recarga la ficha antes de continuar.']);
            }
            $values = ['element_id' => $id, 'request_id' => $data['request_id'],
                'category' => $data['category'], 'body' => $data['body'], 'actor_reference' => $actor,
                'actor_name' => $guard->user()->nombre, 'created_at' => now()];
            $note = $this->db->table('sgi_element_notes')->insertGetId($values);
            $this->db->table('sgi_planning_audit')->insert([
                'action' => 'element.note_added', 'subject' => (string) $id, 'actor_reference' => $actor,
                'before_state' => null, 'after_state' => json_encode(['note_id' => $note, 'element_id' => $id], JSON_THROW_ON_ERROR),
                'reason' => 'Observación registrada en el activo', 'created_at' => now(),
            ]);
        });
    }
}
