<?php

namespace App\Models;

use App\Services\TeamChatService;
use App\Support\AppFeatures;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'company_id',
        'site_id',
        'department_id',
        'role_id',
        'name',
        'username',
        'job_title',
        'avatar_path',
        'email',
        'password',
        'is_active',
        'permissions',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'permissions' => 'array',
        ];
    }

    private ?bool $adminCache = null;

    /** @var array<string, bool> */
    private array $featureAccessCache = [];

    protected static function booted(): void
    {
        static::saved(function (User $user): void {
            if ((int) $user->company_id <= 0) {
                return;
            }

            app(TeamChatService::class)->provisionForUser($user);
        });
    }

    public function avatarUrl(): ?string
    {
        if (! filled($this->avatar_path)) {
            return null;
        }

        $path = str_replace('\\', '/', ltrim((string) $this->avatar_path, '/'));

        if ($path === '' || str_contains($path, '..') || ! str_starts_with($path, 'users/avatars/')) {
            return null;
        }

        $published = public_path('uploads/'.$path);
        if (is_file($published)) {
            return '/uploads/'.$path.'?v='.(filemtime($published) ?: time());
        }

        if (Storage::disk('public')->exists($path)) {
            $version = Storage::disk('public')->lastModified($path);

            return '/media/'.$path.'?v='.$version;
        }

        return null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isSalesRep(): bool
    {
        return $this->role?->name === 'sales_rep';
    }

    public function isDelivery(): bool
    {
        return $this->role?->name === 'delivery';
    }

    public function isWarehouse(): bool
    {
        return $this->role?->name === 'warehouse';
    }

    /**
     * Active users with the delivery role only (assign / generate / men / history).
     */
    public static function assignableDeliveryDrivers(int $companyId, array $columns = ['id', 'name'])
    {
        $roleId = Role::query()->where('name', 'delivery')->value('id');

        return static::query()
            ->with('role:id,name,label')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->when($roleId, fn ($q) => $q->where('role_id', $roleId), fn ($q) => $q->whereRaw('0 = 1'))
            ->orderBy('name')
            ->get($columns);
    }

    public function deliveryRoutes(): HasMany
    {
        return $this->hasMany(DeliveryRoute::class, 'delivery_user_id');
    }

    /**
     * Users who can be assigned as sales rep on customers / orders (desktop POS).
     * Active company staff — not limited to role sales_rep (field app still is).
     */
    public static function assignableSalesRepsQuery(int $companyId, ?int $includeUserId = null)
    {
        return static::query()
            ->with('role:id,name,label')
            ->where('company_id', $companyId)
            ->where(function ($q) use ($includeUserId) {
                $q->where('is_active', true);
                if ($includeUserId) {
                    $q->orWhere('id', $includeUserId);
                }
            })
            ->orderBy('name');
    }

    public function isAdmin(): bool
    {
        if ($this->adminCache !== null) {
            return $this->adminCache;
        }

        $this->loadMissing('role');

        return $this->adminCache = (bool) $this->role?->isAdministrator();
    }

    public function canAccessFeature(string $feature, string $action = 'view'): bool
    {
        $cacheKey = $feature.'.'.$action;
        if (array_key_exists($cacheKey, $this->featureAccessCache)) {
            return $this->featureAccessCache[$cacheKey];
        }

        return $this->featureAccessCache[$cacheKey] = $this->resolveFeatureAccess($feature, $action);
    }

    protected function resolveFeatureAccess(string $feature, string $action): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        // Time Clock: available to every signed-in user.
        if ($feature === 'attendance.clock') {
            return true;
        }

        $this->loadMissing('role');

        // Attendance report: only when explicitly granted (opt-in).
        if ($feature === 'attendance.report') {
            if (is_array($this->permissions) && $this->permissions !== []) {
                return AppFeatures::grants($this->permissions, $feature, $action);
            }
            if (! $this->role || $this->role->permissions === null) {
                return false;
            }

            return AppFeatures::grants($this->role->permissions, $feature, $action);
        }

        if (is_array($this->permissions) && $this->permissions !== []) {
            return AppFeatures::grants($this->permissions, $feature, $action);
        }

        if (! $this->role) {
            return true;
        }

        return $this->role->allows($feature, $action);
    }

    /** Floating AI chat widget — View on POS AI Chat, or any POS AI Settings access. */
    public function canUsePosAiChat(): bool
    {
        return $this->canAccessFeature('admin.japsai_chat', 'view')
            || $this->canAccessFeature('admin.japsai', 'view');
    }

    /** File → POS AI settings (API key, enable widget). Not granted by chat-only View. */
    public function canManagePosAiSettings(): bool
    {
        return $this->canAccessFeature('admin.japsai', 'edit');
    }

    /** Create channels and add/remove members. Admins always can. */
    public function canManageTeamChatChannels(): bool
    {
        return $this->isAdmin() || $this->canAccessFeature('team.chat_manage', 'edit');
    }
}
