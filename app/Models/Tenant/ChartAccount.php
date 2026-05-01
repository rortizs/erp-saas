<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class ChartAccount extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $table = 'chart_accounts';

    protected $fillable = [
        'code',
        'name',
        'description',
        'type',
        'level',
        'parent_id',
        'is_active',
        'settings',
    ];

    protected $casts = [
        'settings' => 'array',
        'is_active' => 'boolean',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    // Constantes para los tipos de cuenta
    public const TYPE_ASSET = 'asset';
    public const TYPE_LIABILITY = 'liability';
    public const TYPE_EQUITY = 'equity';
    public const TYPE_REVENUE = 'revenue';
    public const TYPE_EXPENSE = 'expense';
    public const TYPE_COST = 'cost';
    public const TYPE_RESULT = 'result';

    public const TYPES = [
        self::TYPE_ASSET => 'Activo',
        self::TYPE_LIABILITY => 'Pasivo',
        self::TYPE_EQUITY => 'Patrimonio',
        self::TYPE_REVENUE => 'Ingresos',
        self::TYPE_EXPENSE => 'Gastos',
        self::TYPE_COST => 'Costos',
        self::TYPE_RESULT => 'Resultado',
    ];

    // Relaciones
    public function parent()
    {
        return $this->belongsTo(ChartAccount::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(ChartAccount::class, 'parent_id');
    }

    public function allChildren()
    {
        return $this->children()->with('allChildren');
    }

    // Scopes
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopeOfLevel(Builder $query, int $level): Builder
    {
        return $query->where('level', $level);
    }

    public function scopeRootAccounts(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function scopeLeafAccounts(Builder $query): Builder
    {
        return $query->whereDoesntHave('children');
    }

    // Métodos auxiliares
    public function getFullCodeAttribute(): string
    {
        if (!$this->parent) {
            return $this->code;
        }

        return $this->parent->full_code . '.' . $this->code;
    }

    public function getFullNameAttribute(): string
    {
        if (!$this->parent) {
            return $this->name;
        }

        return $this->parent->full_name . ' > ' . $this->name;
    }

    public function getTypeNameAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function isRootAccount(): bool
    {
        return is_null($this->parent_id);
    }

    public function isLeafAccount(): bool
    {
        return $this->children()->count() === 0;
    }

    public function hasChildren(): bool
    {
        return $this->children()->exists();
    }

    public function canBeDeleted(): bool
    {
        return !$this->hasChildren();
    }

    public function getHierarchyPath(): Collection
    {
        $path = collect([$this]);
        
        $current = $this;
        while ($current->parent) {
            $current = $current->parent;
            $path->prepend($current);
        }
        
        return $path;
    }

    public function getAllDescendants(): Collection
    {
        $descendants = collect();
        
        foreach ($this->children as $child) {
            $descendants->push($child);
            $descendants = $descendants->merge($child->getAllDescendants());
        }
        
        return $descendants;
    }

    // Validación personalizada
    public static function boot()
    {
        parent::boot();

        static::deleting(function ($account) {
            if ($account->hasChildren()) {
                throw new \Exception('No se puede eliminar una cuenta que tiene subcuentas.');
            }
        });
    }
}