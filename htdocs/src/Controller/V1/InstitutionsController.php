<?php

declare(strict_types=1);

namespace App\Controller\V1;

use App\Service\InstitutionService;
use OpenApi\Attributes\Get;
use OpenApi\Attributes\Header;
use OpenApi\Attributes\Items;
use OpenApi\Attributes\MediaType;
use OpenApi\Attributes\PathParameter;
use OpenApi\Attributes\Property;
use OpenApi\Attributes\Schema;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Institutions (herbaria) and their subcollections, as basis for selection,
 * validation and export of external services such as e-mesh.
 *
 * Contact and address data of the source view is intentionally not provided.
 *
 * Lists are complete (no pagination) and ordered by their name, with the ID as
 * deterministic tie breaker - how names compare is defined by the collation of
 * the columns. Neither names nor short names are unique, so records are never
 * collapsed.
 *
 * Caching is declared by the `#[Cache]` attribute and every successful response
 * carries an `ETag` derived from its content, so it can be revalidated with
 * `If-None-Match`; error responses are never cached
 * (see {@see AbstractApiController}).
 */
#[Cache(maxage: 3600, public: true)]
class InstitutionsController extends AbstractApiController
{
    public function __construct(protected readonly InstitutionService $institutionService, LoggerInterface $logger)
    {
        parent::__construct($logger);
    }

    #[Get(
        path: '/v1/institutions',
        summary: 'Get all known institutions',
        tags: ['institutions'],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'List of all known institutions, sorted by name. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'data',
                                description: 'List of institutions',
                                type: 'array',
                                items: new Items(
                                    properties: [
                                        new Property(property: 'id', description: 'ID of institution', type: 'integer', example: 29),
                                        new Property(property: 'name', description: 'Name of institution', type: 'string', example: 'Botanischer Garten und Botanisches Museum Berlin', nullable: true),
                                        new Property(property: 'code', description: 'Code of institution', type: 'string', example: 'B', nullable: true),
                                    ],
                                    type: 'object'
                                )
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 500,
                description: 'Data source not available - reported as an error, never as an empty list',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'database_unavailable'),
                                    new Property(property: 'status', type: 'integer', example: 500),
                                    new Property(property: 'message', type: 'string', example: 'The institutions could not be loaded.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
        ]
    )]
    #[Route('/v1/institutions', name: 'services_rest_institutions', methods: ['GET'])]
    public function institutions(Request $request): Response
    {
        try {
            $institutions = $this->institutionService->getInstitutions();
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'institutions');
        }

        return $this->successResponse(['data' => $institutions], $request);
    }

    #[Get(
        path: '/v1/institutions/{institution}',
        summary: 'Get one institution',
        tags: ['institutions'],
        parameters: [
            new PathParameter(
                name: 'institution',
                description: 'ID of institution',
                in: 'path',
                required: true,
                schema: new Schema(type: 'integer'),
                example: 29
            ),
        ],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'Institution. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(property: 'id', description: 'ID of institution', type: 'integer', example: 29),
                            new Property(property: 'name', description: 'Name of institution', type: 'string', example: 'Botanischer Garten und Botanisches Museum Berlin', nullable: true),
                            new Property(property: 'code', description: 'Code of institution', type: 'string', example: 'B', nullable: true),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 400,
                description: 'ID of institution is not an integer',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'invalid_id'),
                                    new Property(property: 'status', type: 'integer', example: 400),
                                    new Property(property: 'message', type: 'string', example: 'The institution ID "abc" is not a valid positive integer.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 404,
                description: 'Institution not found',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'institution_not_found'),
                                    new Property(property: 'status', type: 'integer', example: 404),
                                    new Property(property: 'message', type: 'string', example: 'Institution 29 was not found.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 500,
                description: 'Data source not available',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'database_unavailable'),
                                    new Property(property: 'status', type: 'integer', example: 500),
                                    new Property(property: 'message', type: 'string', example: 'The institution could not be loaded.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
        ]
    )]
    #[Route('/v1/institutions/{institution}', name: 'services_rest_institutions_show', methods: ['GET'])]
    public function institution(Request $request, string $institution): Response
    {
        $id = $this->parseId($institution);
        if (null === $id) {
            return $this->invalidIdResponse('institution', $institution);
        }

        try {
            $data = $this->institutionService->getInstitution($id);
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'institution');
        }

        if (null === $data) {
            return $this->errorResponse(Response::HTTP_NOT_FOUND, 'institution_not_found', sprintf('Institution %d was not found.', $id));
        }

        return $this->successResponse($data, $request);
    }

    #[Get(
        path: '/v1/institutions/{institution}/subcollections',
        summary: 'Get all subcollections of one institution',
        tags: ['institutions'],
        parameters: [
            new PathParameter(
                name: 'institution',
                description: 'ID of institution',
                in: 'path',
                required: true,
                schema: new Schema(type: 'integer'),
                example: 29
            ),
        ],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'List of all subcollections of the institution, sorted by name - empty if the institution has none. Duplicate short names are kept as separate records. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(property: 'institutionId', description: 'ID of institution', type: 'integer', example: 29),
                            new Property(
                                property: 'data',
                                description: 'List of subcollections',
                                type: 'array',
                                items: new Items(
                                    properties: [
                                        new Property(property: 'id', description: 'ID of subcollection', type: 'integer', example: 127),
                                        new Property(property: 'name', description: 'Name of subcollection', type: 'string', example: 'B-Phanerogamae'),
                                        new Property(property: 'shortName', description: 'Short name of subcollection, not unique', type: 'string', example: 'B-Phan'),
                                        new Property(property: 'description', description: 'Description of subcollection', type: 'string', example: 'Spermatophytes', nullable: true),
                                    ],
                                    type: 'object'
                                )
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 400,
                description: 'ID of institution is not an integer',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'invalid_id'),
                                    new Property(property: 'status', type: 'integer', example: 400),
                                    new Property(property: 'message', type: 'string', example: 'The institution ID "abc" is not a valid positive integer.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 404,
                description: 'Institution not found',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'institution_not_found'),
                                    new Property(property: 'status', type: 'integer', example: 404),
                                    new Property(property: 'message', type: 'string', example: 'Institution 29 was not found.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 500,
                description: 'Data source not available - reported as an error, never as an empty list',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'database_unavailable'),
                                    new Property(property: 'status', type: 'integer', example: 500),
                                    new Property(property: 'message', type: 'string', example: 'The subcollections could not be loaded.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
        ]
    )]
    #[Route('/v1/institutions/{institution}/subcollections', name: 'services_rest_institutions_subcollections', methods: ['GET'])]
    public function subcollections(Request $request, string $institution): Response
    {
        $id = $this->parseId($institution);
        if (null === $id) {
            return $this->invalidIdResponse('institution', $institution);
        }

        try {
            if (!$this->institutionService->hasInstitution($id)) {
                return $this->errorResponse(Response::HTTP_NOT_FOUND, 'institution_not_found', sprintf('Institution %d was not found.', $id));
            }

            $subcollections = $this->institutionService->getSubcollections($id);
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'subcollections');
        }

        return $this->successResponse([
            'institutionId' => $id,
            'data' => $subcollections,
        ], $request);
    }

    #[Get(
        path: '/v1/institutions/{institution}/subcollections/{collection}',
        summary: 'Get one subcollection of one institution',
        tags: ['institutions'],
        parameters: [
            new PathParameter(
                name: 'institution',
                description: 'ID of institution',
                in: 'path',
                required: true,
                schema: new Schema(type: 'integer'),
                example: 29
            ),
            new PathParameter(
                name: 'collection',
                description: 'ID of subcollection',
                in: 'path',
                required: true,
                schema: new Schema(type: 'integer'),
                example: 127
            ),
        ],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'Subcollection. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(property: 'id', description: 'ID of subcollection', type: 'integer', example: 127),
                            new Property(property: 'name', description: 'Name of subcollection', type: 'string', example: 'B-Phanerogamae'),
                            new Property(property: 'shortName', description: 'Short name of subcollection, not unique', type: 'string', example: 'B-Phan'),
                            new Property(property: 'description', description: 'Description of subcollection', type: 'string', example: 'Spermatophytes', nullable: true),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 400,
                description: 'ID of institution or subcollection is not an integer',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'invalid_id'),
                                    new Property(property: 'status', type: 'integer', example: 400),
                                    new Property(property: 'message', type: 'string', example: 'The subcollection ID "abc" is not a valid positive integer.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 404,
                description: 'Institution or subcollection not found, or the subcollection belongs to another institution',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'subcollection_not_found'),
                                    new Property(property: 'status', type: 'integer', example: 404),
                                    new Property(property: 'message', type: 'string', example: 'Subcollection 127 of institution 29 was not found.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 500,
                description: 'Data source not available',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'database_unavailable'),
                                    new Property(property: 'status', type: 'integer', example: 500),
                                    new Property(property: 'message', type: 'string', example: 'The subcollection could not be loaded.'),
                                ],
                                type: 'object'
                            ),
                        ],
                        type: 'object'
                    )
                )],
            ),
        ]
    )]
    #[Route('/v1/institutions/{institution}/subcollections/{collection}', name: 'services_rest_institutions_subcollection', methods: ['GET'])]
    public function subcollection(Request $request, string $institution, string $collection): Response
    {
        $institutionId = $this->parseId($institution);
        if (null === $institutionId) {
            return $this->invalidIdResponse('institution', $institution);
        }

        $collectionId = $this->parseId($collection);
        if (null === $collectionId) {
            return $this->invalidIdResponse('subcollection', $collection);
        }

        try {
            $data = $this->institutionService->getSubcollection($institutionId, $collectionId);
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'subcollection');
        }

        if (null === $data) {
            return $this->errorResponse(
                Response::HTTP_NOT_FOUND,
                'subcollection_not_found',
                sprintf('Subcollection %d of institution %d was not found.', $collectionId, $institutionId)
            );
        }

        return $this->successResponse($data, $request);
    }
}
