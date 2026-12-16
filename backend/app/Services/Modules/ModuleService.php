<?php

declare(strict_types=1);

namespace App\Services\Modules;

use App\Enums\Module;
use App\Enums\VoucherStatus;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\SystemSetting;
use App\Models\Voucher;
use App\Services\Audit\AuditLogger;
use App\Support\Actor;

/**
 * Which product modules are on (decision 2026-12-16). A module is usable in a restaurant only when the platform
 * offers it (system setting `modules.<name>`) and the restaurant has it (`restaurant_settings.module_<name>`).
 */
final class ModuleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function platformEnabled(Module $module): bool
    {
        $value = SystemSetting::get($module->platformSettingKey(), $module->defaultForRestaurant());

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** @return list<string> */
    public function platformModules(): array
    {
        return array_values(array_map(
            static fn (Module $m): string => $m->value,
            array_filter(Module::cases(), fn (Module $m): bool => $this->platformEnabled($m)),
        ));
    }

    public function restaurantHas(Restaurant $restaurant, Module $module): bool
    {
        /** @var RestaurantSetting|null $settings */
        $settings = $restaurant->relationLoaded('settings') ? $restaurant->settings : $restaurant->settings()->first();
        if ($settings === null) {
            return $module->defaultForRestaurant();
        }
        $value = $settings->getAttribute($module->restaurantColumn());

        return $value === null ? $module->defaultForRestaurant() : (bool) $value;
    }

    /** Usable right now: offered by the platform and switched on for the restaurant (if there is one). */
    public function enabled(Module $module, ?Restaurant $restaurant): bool
    {
        if (! $this->platformEnabled($module)) {
            return false;
        }

        return $restaurant === null || $this->restaurantHas($restaurant, $module);
    }

    /** @return list<string> */
    public function enabledFor(?Restaurant $restaurant): array
    {
        return array_values(array_map(
            static fn (Module $m): string => $m->value,
            array_filter(Module::cases(), fn (Module $m): bool => $this->enabled($m, $restaurant)),
        ));
    }

    /** @return array<string, bool> the restaurant's own switches, regardless of the platform */
    public function restaurantSwitches(Restaurant $restaurant): array
    {
        $out = [];
        foreach (Module::cases() as $module) {
            $out[$module->value] = $this->restaurantHas($restaurant, $module);
        }

        return $out;
    }

    /**
     * Platform administrator switches modules for one restaurant.
     *
     * @param  array<string, bool>  $switches
     */
    public function setRestaurantModules(Actor $actor, Restaurant $restaurant, array $switches): Restaurant
    {
        /** @var RestaurantSetting $settings */
        $settings = $restaurant->settings()->firstOrCreate([]);
        $old = $this->restaurantSwitches($restaurant);

        foreach (Module::cases() as $module) {
            if (array_key_exists($module->value, $switches)) {
                $settings->setAttribute($module->restaurantColumn(), (bool) $switches[$module->value]);
            }
        }

        if ($settings->isDirty()) {
            $settings->save();
            $restaurant->setRelation('settings', $settings);
            $this->audit->log('restaurant.modules_updated', $actor, $restaurant, ['modules' => $old], ['modules' => $this->restaurantSwitches($restaurant)], restaurantId: $restaurant->getKey());
        }

        return $restaurant;
    }

    /**
     * Guests' money still on active, blocked or expired vouchers (expiry keeps the balance), per currency, in minor units. Shown before the
     * vouchers module is switched off, because that money belongs to guests.
     *
     * @return array<string, int>
     */
    public function outstandingVoucherBalance(?Restaurant $restaurant = null): array
    {
        $query = Voucher::query()->withoutGlobalScopes()
            ->join('restaurants', 'restaurants.id', '=', 'vouchers.restaurant_id')
            ->whereIn('vouchers.status', [VoucherStatus::Active->value, VoucherStatus::Blocked->value, VoucherStatus::Expired->value])
            ->where('vouchers.balance', '>', 0);
        if ($restaurant !== null) {
            $query->where('vouchers.restaurant_id', $restaurant->getKey());
        }

        /** @var array<string, int|string> $rows */
        $rows = $query->groupBy('restaurants.currency')->selectRaw('restaurants.currency as currency, SUM(vouchers.balance) as total')->pluck('total', 'currency')->all();

        return array_map(static fn (int|string $v): int => (int) $v, $rows);
    }
}
