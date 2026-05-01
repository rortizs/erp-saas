<?php

namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class Position extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'description',
        'department_id',
        'level',
        'min_salary',
        'max_salary',
        'requirements',
        'responsibilities',
        'settings',
        'is_active',
    ];

    protected $casts = [
        'min_salary' => 'decimal:2',
        'max_salary' => 'decimal:2',
        'requirements' => 'array',
        'responsibilities' => 'array',
        'settings' => 'array',
        'is_active' => 'boolean',
    ];

    protected $with = ['department'];

    /**
     * Constantes para niveles
     */
    const LEVELS = [
        'entry' => 'Nivel de Entrada',
        'junior' => 'Junior',
        'mid' => 'Intermedio',
        'senior' => 'Senior',
        'lead' => 'Líder',
        'manager' => 'Gerente',
        'director' => 'Director',
        'executive' => 'Ejecutivo',
    ];

    /**
     * Relación con el departamento
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Relación con usuarios en esta posición
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Scope para posiciones activas
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Scope por nivel
     */
    public function scopeByLevel(Builder $query, string $level): void
    {
        $query->where('level', $level);
    }

    /**
     * Scope por departamento
     */
    public function scopeByDepartment(Builder $query, int $departmentId): void
    {
        $query->where('department_id', $departmentId);
    }

    /**
     * Obtener nombre completo con departamento
     */
    public function getFullNameAttribute(): string
    {
        return $this->department->name . ' - ' . $this->name;
    }

    /**
     * Obtener rango salarial formateado
     */
    public function getSalaryRangeAttribute(): ?string
    {
        if (!$this->min_salary && !$this->max_salary) {
            return null;
        }
        
        if ($this->min_salary && $this->max_salary) {
            return 'Q' . number_format($this->min_salary, 2) . ' - Q' . number_format($this->max_salary, 2);
        }
        
        if ($this->min_salary) {
            return 'Desde Q' . number_format($this->min_salary, 2);
        }
        
        return 'Hasta Q' . number_format($this->max_salary, 2);
    }

    /**
     * Obtener nombre del nivel
     */
    public function getLevelNameAttribute(): ?string
    {
        return self::LEVELS[$this->level] ?? $this->level;
    }

    /**
     * Validar si un salario está dentro del rango
     */
    public function isValidSalary(float $salary): bool
    {
        $withinMin = !$this->min_salary || $salary >= $this->min_salary;
        $withinMax = !$this->max_salary || $salary <= $this->max_salary;
        
        return $withinMin && $withinMax;
    }

    /**
     * Generar código único para la posición
     */
    public static function generateCode(string $name, int $departmentId): string
    {
        $department = Department::find($departmentId);
        $deptCode = $department ? substr($department->code, 0, 2) : 'GEN';
        $nameCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 3));
        $code = $deptCode . '-' . $nameCode;
        $counter = 1;
        $originalCode = $code;
        
        while (self::where('code', $code)->exists()) {
            $code = $originalCode . '-' . str_pad($counter, 2, '0', STR_PAD_LEFT);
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
        $avgSalary = $this->users()->where('salary', '>', 0)->avg('salary');
        
        return [
            'total' => $totalUsers,
            'active' => $activeUsers,
            'vacant_positions' => max(0, ($this->settings['max_positions'] ?? 1) - $totalUsers),
            'avg_salary' => $avgSalary ? round($avgSalary, 2) : null,
        ];
    }

    /**
     * Verificar si hay vacantes disponibles
     */
    public function hasVacancies(): bool
    {
        $maxPositions = $this->settings['max_positions'] ?? 1;
        $currentUsers = $this->users()->count();
        
        return $currentUsers < $maxPositions;
    }

    /**
     * Obtener requisitos como texto
     */
    public function getRequirementsTextAttribute(): string
    {
        if (!$this->requirements) {
            return '';
        }
        
        $text = [];
        
        if (isset($this->requirements['education'])) {
            $text[] = 'Educación: ' . $this->requirements['education'];
        }
        
        if (isset($this->requirements['experience'])) {
            $text[] = 'Experiencia: ' . $this->requirements['experience'];
        }
        
        if (isset($this->requirements['skills']) && is_array($this->requirements['skills'])) {
            $text[] = 'Habilidades: ' . implode(', ', $this->requirements['skills']);
        }
        
        return implode('. ', $text);
    }

    /**
     * Obtener responsabilidades como texto
     */
    public function getResponsibilitiesTextAttribute(): string
    {
        if (!$this->responsibilities || !is_array($this->responsibilities)) {
            return '';
        }
        
        return '• ' . implode('\n• ', $this->responsibilities);
    }
}
