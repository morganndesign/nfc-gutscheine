<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use App\Enums\Module;

final class ModuleDisabledException extends DomainException
{
    public function __construct(Module $module)
    {
        parent::__construct('', ['module' => $module->value]);
    }

    public function errorCode(): string
    {
        return 'MODULE_DISABLED';
    }

    public function status(): int
    {
        return 403;
    }

    protected function defaultMessage(): string
    {
        return 'This feature is switched off.';
    }
}
