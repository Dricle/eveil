<?php

namespace App\Enums;

/**
 * Everything the outreach strategist can do.
 */
enum OutreachDecisionType: string
{
    case PauseSegment = 'pause_segment';
    case RetireVariant = 'retire_variant';
    case AddChallenger = 'add_challenger';
    case UpdateCriteria = 'update_criteria';
    case CreateProfile = 'create_profile';

    /**
     * Stopping something that does not work never waits. Anything that changes
     * what is said, or to whom, waits for a person unless the project runs
     * fully on its own.
     */
    public function needsApproval(AutonomyLevel $level): bool
    {
        return match ($this) {
            self::PauseSegment, self::RetireVariant => false,
            self::AddChallenger, self::UpdateCriteria, self::CreateProfile => $level !== AutonomyLevel::Autonomous,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::PauseSegment => 'Pause audience',
            self::RetireVariant => 'Retire email version',
            self::AddChallenger => 'Test a new first email',
            self::UpdateCriteria => 'Adjust audience',
            self::CreateProfile => 'New audience',
        };
    }
}
