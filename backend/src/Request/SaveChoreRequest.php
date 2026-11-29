<?php

declare(strict_types = 1);

namespace App\Request;

use App\Enum\ScheduleType;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Payload for both POST (create) and PUT (full update); the two verbs accept the same fields. */
final readonly class SaveChoreRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $name,

        #[Assert\NotBlank]
        #[Assert\Choice(choices: ['interval', 'fixed_weekly', 'fixed_monthly'])]
        public string $scheduleType,

        #[Assert\NotBlank]
        #[Assert\Positive]
        // The per-type maximum is checked in validateScheduleValue(), which nelmio cannot read.
        #[OA\Property(x: ['maximum-by-schedule-type' => ScheduleType::MAX_VALUE])]
        public int $scheduleValue,

        #[Assert\Length(max: 100)]
        public ?string $assignee = null
    ) {
    }

    #[Assert\Callback]
    public function validateScheduleValue(ExecutionContextInterface $context): void
    {
        $type = ScheduleType::tryFrom($this->scheduleType);

        // Invalid schedule_type is already reported by Assert\Choice; don't add a
        // second, confusing violation here.
        if ($type === null) {
            return;
        }

        $max = $type->maxValue();

        if ($this->scheduleValue < 1 || $this->scheduleValue > $max) {
            $context
                ->buildViolation('schedule_value must be between 1 and {{ max }} for schedule_type "{{ type }}".')
                ->setParameter('{{ max }}', (string) $max)
                ->setParameter('{{ type }}', $this->scheduleType)
                ->atPath('scheduleValue')
                ->addViolation();
        }
    }
}
