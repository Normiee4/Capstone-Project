<?php

namespace App\Models;

use Database\Factories\ModuleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    /** @use HasFactory<ModuleFactory> */
    use HasFactory;

    public const HIDDEN = '********';

    protected $primaryKey = 'module_id';

    protected $keyType = 'int';

    public $incrementing = true;

    protected $fillable = [
        'department_id',
        'name',
        'address_key',
        'aggregate_record',
        'description',
        'type',
        'status',
        'connection_status',
        'connection_config',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'department_id' => 'integer',
            'connection_config' => 'array',
            'created_by' => 'integer',
        ];
    }

    /**
     * The connection config as shown to users. Webhook URLs carry their token in the path or
     * query, so only the address up to the host is kept.
     *
     * @return array<string, mixed>|null
     */
    public function maskedConnectionConfig(): ?array
    {
        $config = $this->connection_config;

        foreach ($config ?? [] as $key => $value) {
            if (is_string($value) && ($key === 'endpoint' || str_contains($value, '://'))) {
                $config[$key] = self::maskUrl(trim($value));
            }
        }

        return $config;
    }

    private static function maskUrl(string $url): string
    {
        if ($url === '') {
            return $url;
        }

        $parts = parse_url($url);
        if (! isset($parts['scheme'], $parts['host'])) {
            return self::HIDDEN;
        }

        $address = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        return rtrim($url, '/') === $address ? $url : $address.'/'.self::HIDDEN;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'department_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function fields(): HasMany
    {
        return $this->hasMany(ModuleField::class, 'module_id', 'module_id')
            ->orderBy('sort_order')
            ->orderBy('field_id');
    }

    public function pipelineRules(): HasMany
    {
        return $this->hasMany(ModulePipelineRule::class, 'module_id', 'module_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(ModuleRecord::class, 'module_id', 'module_id');
    }
}
