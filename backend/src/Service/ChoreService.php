<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Chore;
use App\Enum\ScheduleType;
use App\Exception\Chore\ChoreNotFoundException;
use App\Repository\ChoreRepository;
use App\Request\SaveChoreRequest;
use App\Response\Chore\ChoreResponse;
use App\Service\Time\HouseholdCalendar;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

class ChoreService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ChoreRepository $choreRepository,
        private readonly HouseholdCalendar $calendar
    ) {
    }

    /**
     * @return ChoreResponse[]
     */
    public function listChores(): array
    {
        return array_map($this->toResponse(...), $this->choreRepository->findAllOrderedByNextDue());
    }

    public function showChore(Uuid $id): ChoreResponse
    {
        return $this->toResponse($this->getChore($id));
    }

    public function createChore(SaveChoreRequest $request): ChoreResponse
    {
        $chore = new Chore();
        $chore->setName($request->name);
        $chore->setScheduleType(ScheduleType::from($request->scheduleType));
        $chore->setScheduleValue($request->scheduleValue);
        $chore->setAssignee($request->assignee);
        $chore->initializeNextDueDate($this->calendar->now());

        $this->em->persist($chore);
        $this->em->flush();

        return $this->toResponse($chore);
    }

    public function updateChore(Uuid $id, SaveChoreRequest $request): ChoreResponse
    {
        $chore = $this->getChore($id);
        $chore->setName($request->name);
        $chore->setAssignee($request->assignee);

        $newType = ScheduleType::from($request->scheduleType);
        $scheduleChanged =
            $newType !== $chore->getScheduleType() || $request->scheduleValue !== $chore->getScheduleValue();

        // Recompute next-due only on a real schedule change; a name/assignee-only edit
        // must leave nextDueDate untouched. Anchored to now (clock restart) via reschedule.
        if ($scheduleChanged) {
            $chore->reschedule($newType, $request->scheduleValue, $this->calendar->now());
        }

        $this->em->flush();

        return $this->toResponse($chore);
    }

    public function deleteChore(Uuid $id): void
    {
        $this->em->remove($this->getChore($id));
        $this->em->flush();
    }

    public function markChoreDone(Uuid $id): ChoreResponse
    {
        $chore = $this->getChore($id);
        $chore->markDone($this->calendar->now());

        $this->em->flush();

        return $this->toResponse($chore);
    }

    private function getChore(Uuid $id): Chore
    {
        return $this->choreRepository->find($id) ?? throw new ChoreNotFoundException($id);
    }

    private function toResponse(Chore $chore): ChoreResponse
    {
        return ChoreResponse::fromEntity($chore, $this->calendar->daysUntil($chore->getNextDueDate()));
    }
}
