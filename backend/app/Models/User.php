<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Permission as PermissionEnum;
use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Services\Users\UserService;
use Database\Factories\UserFactory;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * Users are not tenant-scoped by global scope (authentication must resolve them before a tenant
 * exists); every query for restaurant staff goes through {@see UserService}
 * which constrains by restaurant explicitly.
 *
 * @property string $id
 * @property string|null $restaurant_id
 * @property string $role_id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property UserStatus $status
 * @property bool $can_give_loyalty A manager the owner allowed to give loyalty (decision 2026-10-05).
 * @property bool|null $can_sell_vouchers The owner's choice for this manager or waiter; null: as the role (decision 2026-12-22).
 * @property string $locale
 * @property Carbon|null $last_login_at
 * @property string|null $last_login_ip
 * @property Carbon|null $password_changed_at
 * @property int $failed_login_attempts
 * @property Carbon|null $locked_until
 * @property Carbon|null $sessions_revoked_at Browser sessions signed in before this end (e-mail change, deactivation)
 * @property Carbon $created_at
 * @property-read Role $role
 * @property-read Restaurant|null $restaurant
 */
class User extends Authenticatable implements CanResetPasswordContract
{
    use CanResetPassword;
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasUuids;
    use Notifiable;
    use SoftDeletes;

    /**
     * Invitation state for API output (set by the platform admin controllers, see InvitationService::summaries()).
     * A plain property, never an attribute: it can not be saved by accident.
     *
     * @var array<string, mixed>|null
     */
    public ?array $invitationSummary = null;

    protected $fillable = ['name', 'email', 'password', 'locale'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'locked_until' => 'datetime',
            'sessions_revoked_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'failed_login_attempts' => 'integer',
            'can_give_loyalty' => 'boolean',
            'can_sell_vouchers' => 'boolean',
        ];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Restaurant, $this> */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function roleSlug(): RoleSlug
    {
        return $this->role->slug;
    }

    public function isPlatformAdmin(): bool
    {
        return $this->roleSlug() === RoleSlug::PlatformAdmin;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /**
     * The role's permissions plus what the owner granted this person: a manager may give loyalty when the owner
     * allowed it (`can_give_loyalty`, decision 2026-10-05), and managers and waiters take money for vouchers (sell,
     * top up) as the owner chose (`can_sell_vouchers`, decision 2026-12-22). Never more than the owner has.
     *
     * @return list<string>
     */
    public function permissionSlugs(): array
    {
        $slugs = $this->role->permissionSlugs();
        if ($this->mayBeGrantedLoyalty() && $this->can_give_loyalty && ! in_array(PermissionEnum::VouchersSellComplimentary->value, $slugs, true)) {
            $slugs[] = PermissionEnum::VouchersSellComplimentary->value;
        }
        if ($this->mayBeGrantedSelling() && $this->can_sell_vouchers !== null) {
            $selling = [PermissionEnum::VouchersSell->value, PermissionEnum::VouchersReload->value];
            $slugs = $this->can_sell_vouchers
                ? array_values(array_unique([...$slugs, ...$selling]))
                // Without selling there is nothing to give loyalty with either.
                : array_values(array_diff($slugs, [...$selling, PermissionEnum::VouchersSellComplimentary->value]));
        }

        return $slugs;
    }

    /** The owner chooses for managers (yes unless taken back) and waiters (no unless allowed); owners always sell. */
    public function mayBeGrantedSelling(): bool
    {
        return in_array($this->roleSlug(), [RoleSlug::Manager, RoleSlug::Waiter], true);
    }

    /** Only managers can be granted loyalty; owners have it by role, waiters never. */
    public function mayBeGrantedLoyalty(): bool
    {
        return $this->roleSlug() === RoleSlug::Manager;
    }

    public function hasPermission(PermissionEnum|string $permission): bool
    {
        $slug = $permission instanceof PermissionEnum ? $permission->value : $permission;

        if (! in_array($slug, $this->permissionSlugs(), true)) {
            return false;
        }

        // API tokens may be further restricted to a subset of abilities.
        $token = $this->currentAccessToken();

        return $token === null || $token->can($slug);
    }

    /** @return list<string> */
    public function effectivePermissions(): array
    {
        return array_values(array_filter(
            $this->permissionSlugs(),
            fn (string $slug): bool => $this->hasPermission($slug),
        ));
    }

    public function belongsToRestaurant(Restaurant|string|null $restaurant): bool
    {
        $id = $restaurant instanceof Restaurant ? $restaurant->getKey() : $restaurant;

        return $id !== null && $this->restaurant_id === $id;
    }

    public function canManageRole(Role $role): bool
    {
        return $this->roleSlug()->rank() > $role->slug->rank()
            || ($this->roleSlug() === RoleSlug::Owner && $role->slug === RoleSlug::Owner);
    }
}
