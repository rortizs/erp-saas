<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class Category extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $fillable = [
        'uuid',
        'code',
        'name',
        'slug',
        'description',
        'parent_id',
        'level',
        'path',
        'icon',
        'color',
        'image',
        'is_active',
        'is_featured',
        'requires_serial_number',
        'requires_batch_tracking',
        'requires_expiry_date',
        'is_taxable',
        'tax_settings',
        'inventory_settings',
        'pricing_settings',
        'metadata',
        'sort_order',
        'products_count',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'requires_serial_number' => 'boolean',
        'requires_batch_tracking' => 'boolean',
        'requires_expiry_date' => 'boolean',
        'is_taxable' => 'boolean',
        'tax_settings' => 'array',
        'inventory_settings' => 'array',
        'pricing_settings' => 'array',
        'metadata' => 'array',
        'level' => 'integer',
        'sort_order' => 'integer',
        'products_count' => 'integer',
    ];

    protected $attributes = [
        'is_active' => true,
        'is_featured' => false,
        'requires_serial_number' => false,
        'requires_batch_tracking' => false,
        'requires_expiry_date' => false,
        'is_taxable' => true,
        'level' => 1,
        'sort_order' => 0,
        'products_count' => 0,
    ];

    // === RELACIONES ===
    
    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('sort_order');
    }

    public function allChildren()
    {
        return $this->children()->with('allChildren');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function activeProducts()
    {
        return $this->products()->where('is_active', true);
    }

    // === SCOPES ===
    
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeRootCategories(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function scopeOfLevel(Builder $query, int $level): Builder
    {
        return $query->where('level', $level);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    // === MUTATORS Y ACCESSORS ===
    
    public function setNameAttribute($value)
    {
        $this->attributes['name'] = $value;
        if (!isset($this->attributes['slug']) || empty($this->attributes['slug'])) {
            $this->attributes['slug'] = $this->generateUniqueSlug($value);
        }
    }

    public function getFullPathAttribute(): string
    {
        if (!$this->parent) {
            return $this->name;
        }

        return $this->parent->full_path . ' > ' . $this->name;
    }

    public function getFullCodeAttribute(): string
    {
        if (!$this->parent) {
            return $this->code;
        }

        return $this->parent->full_code . '.' . $this->code;
    }

    // === MÉTODOS AUXILIARES ===
    
    public function isRootCategory(): bool
    {
        return is_null($this->parent_id);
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

    protected function generateUniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $originalSlug = $slug;
        $counter = 1;

        while (static::where('slug', $slug)->where('id', '!=', $this->id ?? 0)->exists()) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    // === EVENTOS DEL MODELO ===
    
    public static function boot()
    {
        parent::boot();

        static::creating(function ($category) {
            if (empty($category->uuid)) {
                $category->uuid = Str::uuid();
            }
            
            if (empty($category->code)) {
                $category->code = static::generateUniqueCode();
            }
        });

        static::deleting(function ($category) {
            if (!$category->canBeDeleted()) {
                throw new \Exception('No se puede eliminar una categoría que tiene subcategorías.');
            }
        });
    }

    protected static function generateUniqueCode(): string
    {
        do {
            $code = 'CAT' . str_pad(rand(1, 99999), 5, '0', STR_PAD_LEFT);
        } while (static::where('code', $code)->exists());

        return $code;
    }
}