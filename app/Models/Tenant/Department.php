<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class Department extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'description',
        'manager_id',
        'parent_id',
        'cost_center_code',
        'budget',
        'settings',
        'is_active',
    ];

    protected $casts = [
        'budget' => 'decimal:2',
        'settings' => 'array',
        'is_active' => 'boolean',
    ];

    protected $with = ['manager'];

    /**
     * Relación con el gerente del departamento
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * Relación con el departamento padre
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'parent_id');
    }

    /**
     * Relación con departamentos hijos
     */
    public function children(): HasMany
    {
        return $this->hasMany(Department::class, 'parent_id');
    }

    /**
     * Relación con usuarios del departamento
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Relación con posiciones del departamento
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    /**
     * Scope para departamentos activos
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Scope para departamentos principales (sin padre)
     */
    public function scopeMain(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    /**
     * Obtener la jerarquía completa del departamento
     */
    public function getHierarchyAttribute(): string
    {
        $hierarchy = [$this->name];
        $parent = $this->parent;
        
        while ($parent) {
            array_unshift($hierarchy, $parent->name);
            $parent = $parent->parent;
        }
        
        return implode(' > ', $hierarchy);
    }

    /**
     * Obtener todos los departamentos descendientes
     */
    public function getAllDescendants(): \Illuminate\Support\Collection
    {
        $descendants = collect();
        
        foreach ($this->children as $child) {
            $descendants->push($child);
            $descendants = $descendants->merge($child->getAllDescendants());
        }
        
        return $descendants;
    }

    /**
     * Verificar si es departamento padre de otro
     */
    public function isParentOf(Department $department): bool
    {
        return $this->getAllDescendants()->contains('id', $department->id);
    }

    /**
     * Generar código único para el departamento
     */
    public static function generateCode(string $name): string
    {
        $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 3));
        $counter = 1;
        $originalCode = $code;
        
        while (self::where('code', $code)->exists()) {
            $code = $originalCode . str_pad($counter, 2, '0', STR_PAD_LEFT);
            $counter++;
        }
        
        return $code;
    }

    /**
     * Obtener resumen de empleados
     */
    public function getEmployeeSummaryAttribute(): array
    {
        $totalUsers = $this->users()->count();
        $activeUsers = $this->users()->where('is_active', true)->count();
        $descendants = $this->getAllDescendants();
        $totalWithDescendants = $totalUsers + $descendants->sum(function ($dept) {
            return $dept->users()->count();
        });
        
        return [
            'direct' => $totalUsers,
            'active_direct' => $activeUsers,
            'total_with_subdepartments' => $totalWithDescendants,
        ];
    }
}
