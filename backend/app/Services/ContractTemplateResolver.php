<?php

namespace App\Services;

use App\Models\ContractTemplate;
use App\Models\Lease;
use App\Support\ContractClauses;

class ContractTemplateResolver
{
    /** Texto del contrato: el fijado al activarlo o, en un borrador, el de su plantilla actual. */
    public static function for(Lease $lease): array
    {
        if ($lease->contract_snapshot) {
            return $lease->contract_snapshot;
        }
        // Activado antes de que existieran las plantillas: conserva el texto original.
        if ($lease->exists && $lease->status !== 'draft') {
            return self::builtIn();
        }

        return self::current($lease);
    }

    /** Plantilla elegida, la predeterminada de la organización o la inicial de Rentora. */
    public static function current(Lease $lease): array
    {
        $templates = ContractTemplate::query()->where('organization_id', $lease->organization_id);
        $template = $lease->contract_template_id
            ? $templates->find($lease->contract_template_id)
            : $templates->where('is_default', true)->first();

        return $template ? [...$template->only(['name', 'title', 'clauses']), 'built_in' => false] : self::builtIn();
    }

    private static function builtIn(): array
    {
        return ['name' => null, 'title' => ContractClauses::TITLE, 'clauses' => ContractClauses::defaults(), 'built_in' => true];
    }
}
