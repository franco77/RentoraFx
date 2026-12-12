<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContractTemplate;
use App\Services\AuditTrail;
use App\Support\ContractClauses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Textos legales de contrato, escritos por cada organización para su país. */
class ContractTemplateController extends Controller
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_if($request->user()->role === 'tenant', 403, 'No tienes permisos para consultar las plantillas.');

        return response()->json([
            'data' => ContractTemplate::query()->where('organization_id', $request->user()->organization_id)->orderBy('name')->get(),
            'meta' => [
                'variables' => ContractClauses::VARIABLES,
                'starter' => ['title' => ContractClauses::TITLE, 'clauses' => ContractClauses::defaults()],
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->save($request, new ContractTemplate(['organization_id' => $request->user()->organization_id]))], 201);
    }

    /** Solo afecta a borradores: un contrato activo conserva el texto con el que se activó. */
    public function update(Request $request, string $template): JsonResponse
    {
        return response()->json(['data' => $this->save($request, $this->find($request, $template))]);
    }

    public function destroy(Request $request, string $template): JsonResponse
    {
        $this->ensureAdmin($request);
        $record = $this->find($request, $template);
        $record->delete();
        $this->audit->record($request, 'contract_template.deleted', 'contract_template', $record->id, ['name' => $record->name]);

        return response()->json(null, 204);
    }

    private function save(Request $request, ContractTemplate $record): ContractTemplate
    {
        $this->ensureAdmin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('contract_templates', 'name')->where('organization_id', $record->organization_id)->ignore($record->id)],
            'title' => ['required', 'string', 'max:120'],
            'clauses' => ['required', 'array', 'min:1', 'max:60'],
            'clauses.*.title' => ['required', 'string', 'max:160'],
            'clauses.*.body' => ['required', 'string', 'max:10000'],
            'is_default' => ['boolean'],
        ]);
        $data['clauses'] = array_map(fn (array $clause) => ['title' => $clause['title'], 'body' => $clause['body']], array_values($data['clauses']));
        $unknown = ContractClauses::unknownVariables(collect($data['clauses'])->map(fn (array $clause) => "{$clause['title']} {$clause['body']}")->join(' '));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['clauses' => 'Estas variables no existen: {{'.implode('}}, {{', $unknown).'}}.']);
        }

        return DB::transaction(function () use ($request, $record, $data) {
            if ($data['is_default'] ?? false) {
                ContractTemplate::query()->where('organization_id', $record->organization_id)->update(['is_default' => false]);
                $record->is_default = false;
                $record->syncOriginalAttribute('is_default');
            }
            $record->fill($data)->save();
            $this->audit->record($request, 'contract_template.saved', 'contract_template', $record->id, ['name' => $record->name, 'clauses' => count($record->clauses)]);

            return $record->fresh();
        });
    }

    private function find(Request $request, string $id): ContractTemplate
    {
        return ContractTemplate::query()->where('organization_id', $request->user()->organization_id)->findOrFail($id);
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless($request->user()->role === 'admin', 403, 'Solo un administrador puede modificar las plantillas de contrato.');
    }
}
