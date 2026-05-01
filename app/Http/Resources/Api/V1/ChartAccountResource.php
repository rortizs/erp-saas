<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @OA\Schema(
 *     schema="ChartAccount",
 *     type="object",
 *     title="Chart Account",
 *     description="Cuenta contable del plan de cuentas",
 *     @OA\Property(property="id", type="integer", description="ID único de la cuenta"),
 *     @OA\Property(property="code", type="string", description="Código único de la cuenta"),
 *     @OA\Property(property="name", type="string", description="Nombre de la cuenta"),
 *     @OA\Property(property="description", type="string", description="Descripción de la cuenta"),
 *     @OA\Property(property="type", type="string", enum={"asset", "liability", "equity", "revenue", "expense", "cost", "result"}, description="Tipo de cuenta"),
 *     @OA\Property(property="type_name", type="string", description="Nombre del tipo de cuenta"),
 *     @OA\Property(property="level", type="integer", description="Nivel en la jerarquía"),
 *     @OA\Property(property="parent_id", type="integer", nullable=true, description="ID de la cuenta padre"),
 *     @OA\Property(property="is_active", type="boolean", description="Si la cuenta está activa"),
 *     @OA\Property(property="full_code", type="string", description="Código completo con jerarquía"),
 *     @OA\Property(property="full_name", type="string", description="Nombre completo con jerarquía"),
 *     @OA\Property(property="is_root", type="boolean", description="Si es cuenta raíz"),
 *     @OA\Property(property="is_leaf", type="boolean", description="Si es cuenta hoja"),
 *     @OA\Property(property="has_children", type="boolean", description="Si tiene subcuentas"),
 *     @OA\Property(property="can_be_deleted", type="boolean", description="Si se puede eliminar"),
 *     @OA\Property(property="settings", type="object", description="Configuraciones adicionales"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time"),
 *     @OA\Property(property="parent", ref="#/components/schemas/ChartAccount", nullable=true),
 *     @OA\Property(property="children", type="array", @OA\Items(ref="#/components/schemas/ChartAccount")),
 * )
 */
class ChartAccountResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'type' => $this->type,
            'type_name' => $this->type_name,
            'level' => $this->level,
            'parent_id' => $this->parent_id,
            'is_active' => $this->is_active,
            'full_code' => $this->full_code,
            'full_name' => $this->full_name,
            'is_root' => $this->isRootAccount(),
            'is_leaf' => $this->isLeafAccount(),
            'has_children' => $this->hasChildren(),
            'can_be_deleted' => $this->canBeDeleted(),
            'settings' => $this->settings,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            
            // Relaciones condicionales
            'parent' => $this->when(
                $this->relationLoaded('parent'),
                fn() => $this->parent ? new ChartAccountResource($this->parent) : null
            ),
            'children' => $this->when(
                $this->relationLoaded('children'),
                fn() => ChartAccountResource::collection($this->children)
            ),
            'all_children' => $this->when(
                $this->relationLoaded('allChildren'),
                fn() => ChartAccountResource::collection($this->allChildren)
            ),
        ];
    }
}
