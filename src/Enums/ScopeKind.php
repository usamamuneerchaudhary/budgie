<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Budgie\Enums;

enum ScopeKind: string
{
    case Route = 'route';
    case Livewire = 'livewire';
    case LivewireAction = 'livewire-action';
    case Job = 'job';
    case Command = 'command';
    case Manual = 'manual';

    /**
     * The name shown in messages, tables and widgets.
     */
    public function label(): string
    {
        return match ($this) {
            self::Route => 'Route',
            self::Livewire => 'Livewire component',
            self::LivewireAction => 'Livewire action',
            self::Job => 'Job',
            self::Command => 'Command',
            self::Manual => 'Measured block',
        };
    }

    /**
     * The config key under budgie.defaults that applies to this kind.
     */
    public function defaultsKey(): ?string
    {
        return match ($this) {
            self::Route => 'routes',
            self::Livewire => 'livewire',
            self::LivewireAction => null,
            self::Job => 'jobs',
            self::Command => 'commands',
            self::Manual => null,
        };
    }
}
