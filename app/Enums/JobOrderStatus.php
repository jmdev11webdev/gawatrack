<?php

namespace App\Enums;

enum JobOrderStatus: string
{
    case Diagnosing = 'diagnosing';
    case AwaitingApproval = 'awaiting_approval';
    case WaitingParts = 'waiting_parts';
    case Repairing = 'repairing';
    case Testing = 'testing';
    case ReadyPickup = 'ready_pickup';
    case Claimed = 'claimed';

    public function label(): string
    {
        return match ($this) {
            self::Diagnosing => 'Diagnosing',
            self::AwaitingApproval => 'Awaiting Approval',
            self::WaitingParts => 'Waiting for Parts',
            self::Repairing => 'Repairing',
            self::Testing => 'Testing',
            self::ReadyPickup => 'Ready for Pickup',
            self::Claimed => 'Claimed',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Diagnosing, self::Claimed => 'zinc',
            self::AwaitingApproval, self::WaitingParts => 'amber',
            self::Repairing, self::Testing => 'blue',
            self::ReadyPickup => 'emerald',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Diagnosing => [
                self::AwaitingApproval,
                self::WaitingParts,
                self::Repairing,
                self::ReadyPickup,
            ],
            self::AwaitingApproval => [
                self::Repairing,
                self::WaitingParts,
                self::ReadyPickup,
            ],
            self::WaitingParts => [
                self::Repairing,
                self::AwaitingApproval,
                self::ReadyPickup,
            ],
            self::Repairing => [
                self::Testing,
                self::WaitingParts,
                self::AwaitingApproval,
                self::ReadyPickup,
            ],
            self::Testing => [
                self::ReadyPickup,
                self::Repairing,
            ],
            self::ReadyPickup => [
                self::Claimed,
                self::Repairing,
            ],
            self::Claimed => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }
}
