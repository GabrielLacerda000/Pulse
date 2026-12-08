<?php

namespace App\Models;

use App\Enums\AiProvider;
use App\Enums\ResponseMode;
use App\Models\Scopes\AgentSettingOwnerScope;
use Database\Factories\AgentSettingFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * A User's single set of Agent settings. Reached through {@see User::agentSetting()}.
 *
 * @property int $user_id
 * @property AiProvider|null $provider
 * @property string|null $model
 * @property string|null $base_url
 * @property string|null $region
 * @property string|null $api_key
 * @property string|null $name
 * @property string|null $tone
 * @property string|null $instructions
 * @property ResponseMode $default_response_mode
 * @property int $reply_delay_seconds
 */
#[ScopedBy([AgentSettingOwnerScope::class])]
class AgentSetting extends Model
{
    /** @use HasFactory<AgentSettingFactory> */
    use HasFactory;

    protected $fillable = [
        'provider',
        'model',
        'base_url',
        'region',
        'name',
        'tone',
        'instructions',
        'default_response_mode',
        'reply_delay_seconds',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected $attributes = [
        'default_response_mode' => ResponseMode::AUTOMATIC->value,
        'reply_delay_seconds' => 15,
    ];

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (AgentSetting $setting): void {
            $setting->user_id ??= (int) Auth::id();
        });
    }

    /**
     * Whether everything the provider needs has been saved.
     */
    public function isConfigured(): bool
    {
        return $this->provider !== null
            && filled($this->model)
            && (! $this->provider->requiresApiKey() || $this->getRawOriginal('api_key') !== null)
            && (! $this->provider->requiresBaseUrl() || filled($this->base_url))
            && (! $this->provider->requiresRegion() || filled($this->region));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => AiProvider::class,
            'api_key' => 'encrypted',
            'default_response_mode' => ResponseMode::class,
            'reply_delay_seconds' => 'integer',
        ];
    }
}
