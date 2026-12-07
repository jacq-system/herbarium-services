<?php

declare(strict_types=1);

namespace App\Service;

use JACQ\Repository\Herbarinput\HerbCollectionRepository;
use JACQ\Repository\Herbarinput\InstitutionRepository;

/**
 * Read only access to institutions (herbaria) and their subcollections.
 *
 * The data sources are `herbarinput.metadata` (institutions) and
 * `herbarinput.tbl_management_collections` (subcollections, linked to an
 * institution by `source_id`).
 *
 * All lists are ordered by the query of the repository: by name, with the ID as
 * tie breaker. Failures of the database layer are not handled here, the
 * controller reports them.
 */
class InstitutionService
{
    public function __construct(
        protected readonly InstitutionRepository $institutionRepository,
        protected readonly HerbCollectionRepository $herbCollectionRepository,
    ) {}

    /**
     * All known institutions, every one of them exactly once.
     *
     * @return list<array{id:int,name:?string,code:?string}>
     */
    public function getInstitutions(): array
    {
        return $this->institutionRepository->getPublicAll();
    }

    /**
     * One known institution or null, if it does not exist.
     *
     * @return null|array{id:int,name:?string,code:?string}
     */
    public function getInstitution(int $institutionId): ?array
    {
        return $this->institutionRepository->getPublicById($institutionId);
    }

    /**
     * Existence check, without the data of the institution itself.
     */
    public function hasInstitution(int $institutionId): bool
    {
        return null !== $this->getInstitution($institutionId);
    }

    /**
     * All subcollections of an institution, an institution without subcollections
     * gives an empty list. Duplicate short names are kept as separate records.
     *
     * @return list<array{id:int,name:string,shortName:string,description:?string}>
     */
    public function getSubcollections(int $institutionId): array
    {
        return $this->herbCollectionRepository->getPublicByInstitution($institutionId);
    }

    /**
     * One subcollection of an institution or null, if the subcollection does not
     * exist or belongs to another institution.
     *
     * @return null|array{id:int,name:string,shortName:string,description:?string}
     */
    public function getSubcollection(int $institutionId, int $collectionId): ?array
    {
        return $this->herbCollectionRepository->getPublicByInstitutionAndId($institutionId, $collectionId);
    }
}
