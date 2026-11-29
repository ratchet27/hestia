<?php

declare(strict_types = 1);

namespace App\Service;

use App\Exception\ApiException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Uniqueness (category/location/product names, barcodes) has one authority: the
 * database's unique constraints. No pre-check, so the concurrent-create race and
 * the plain duplicate take the same path and both become a 409.
 */
final class UniqueConstraint
{
    /**
     * Flush; if the database rejects it with a unique violation, throw the domain
     * conflict $conflict returns instead (or the original exception when it returns
     * null, i.e. the conflict could not be identified).
     *
     * A failed flush closes the EntityManager. That is acceptable only because every
     * caller flushes as the last write of its request: the exception goes straight to
     * ApiExceptionListener, nothing in the request touches the ORM again, and
     * DoctrineBundle resets a closed manager before the next request. $conflict may
     * still read through the DBAL connection, which stays usable.
     *
     * @param \Closure(): ?ApiException $conflict
     */
    public static function flushOr(EntityManagerInterface $em, \Closure $conflict): void
    {
        try {
            $em->flush();
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            throw $conflict() ?? $uniqueConstraintViolationException;
        }
    }
}
