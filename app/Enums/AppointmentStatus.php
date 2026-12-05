<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case ARRIVED = 'arrived';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case NO_SHOW = 'no_show';

    // Statuses that actively reserve a doctor's time slot.
    public static function activeValues(): array {
        return [
            self::PENDING->value,
            self::CONFIRMED->value,
            self::ARRIVED->value,
        ];
    }

    // Terminal statuses that cannot transition further.
    public static function terminalValues(): array{
        return [
            self::COMPLETED->value,
            self::CANCELLED->value,
            self::NO_SHOW->value,
        ];
    }

    /**
     * All allowed status string values.
     *
     * @return array<int, string>
     */
    public static function values(): array {return array_column(self::cases(), 'value');}

    public function isActive(): bool{ return in_array($this->value, self::activeValues(), true);}

    public function isTerminal(): bool { return in_array($this->value, self::terminalValues(), true);}
}