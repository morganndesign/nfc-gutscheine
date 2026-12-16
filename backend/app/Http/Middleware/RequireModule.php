<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Module;
use App\Exceptions\Domain\ModuleDisabledException;
use App\Services\Modules\ModuleService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `module:<name>` — refuses a request when the module is switched off for the platform or for the
 * request's restaurant (403 MODULE_DISABLED). Hiding it in the clients is only a convenience; this is the rule.
 */
final class RequireModule
{
    public function __construct(
        private readonly ModuleService $modules,
        private readonly TenantContext $tenant,
    ) {}

    public function handle(Request $request, Closure $next, string ...$names): Response
    {
        foreach ($names as $name) {
            $module = Module::from($name);
            if (! $this->modules->enabled($module, $this->tenant->restaurant())) {
                throw new ModuleDisabledException($module);
            }
        }

        return $next($request);
    }
}
