<?php

declare(strict_types=1);

namespace App\Controller\V1;

use App\Service\CoordinateBoundaryService;
use App\Service\CoordinateConversionService;
use App\Service\GeoVocabularyService;
use OpenApi\Attributes\Get;
use OpenApi\Attributes\Header;
use OpenApi\Attributes\Items;
use OpenApi\Attributes\MediaType;
use OpenApi\Attributes\PathParameter;
use OpenApi\Attributes\Property;
use OpenApi\Attributes\QueryParameter;
use OpenApi\Attributes\Schema;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

class GeoController extends AbstractApiController
{
    public function __construct(protected readonly GeoVocabularyService $geoVocabularyService, protected readonly CoordinateConversionService $coordinateConversionService, protected readonly CoordinateBoundaryService $coordinateBoundaryService, LoggerInterface $logger)
    {
        parent::__construct($logger);
    }

    #[Get(
        path: '/v1/geo/convert',
        summary: 'convert one system (e.g. Coordinates) into another (e.g. UTM), using WGS 84',
        tags: ['geo'],
        parameters: [
            new QueryParameter(
                name: 'lat',
                description: 'This is latitude',
                in: 'query',
                required: false,
                schema: new Schema(type: 'number', format: 'float'),
                example: 48.21
            ),
            new QueryParameter(
                name: 'lon',
                description: 'This is longitude',
                in: 'query',
                required: false,
                schema: new Schema(type: 'number', format: 'float'),
                example: 16.37
            ),
            new QueryParameter(
                name: 'utm',
                description: 'convert from UTM',
                in: 'query',
                required: false,
                schema: new Schema(type: 'string'),
                example: '33 N 601779 5340548'
            ),
            new QueryParameter(
                name: 'mgrs',
                description: 'convert from MGRS',
                in: 'query',
                required: false,
                schema: new Schema(type: 'string'),
                example: '33UXP0177940548'
            ),
        ],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'List of taxa names',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        type: 'array',
                        items: new Items(
                            properties: [
                                new Property(property: 'zone', type: 'integer', example: 33),
                                new Property(property: 'hemisphere', type: 'string', example: 'N'),
                                new Property(property: 'easting', type: 'integer', example: 601779),
                                new Property(property: 'northing', type: 'integer', example: 5340548),
                                new Property(property: 'string', type: 'string', example: '33U 601779 5340548'),
                            ],
                            type: 'object'
                        )
                    )
                ),
                ]
            ),
            new \OpenApi\Attributes\Response(
                response: 400,
                description: 'Bad Request'
            ),
        ]
    )]
    #[Route('/v1/geo/convert', name: 'services_rest_geo_convert', methods: ['GET'])]
    public function convert(#[MapQueryParameter] ?float $lat, #[MapQueryParameter] ?float $lon, #[MapQueryParameter] ?string $utm, #[MapQueryParameter] ?string $mgrs): Response
    {
        if (isset($lat, $lon)) {   // from lat/lon
            $data = ['utm' => $this->coordinateConversionService->latlon2utm($lat, $lon)];
        } elseif (isset($utm)) {                      // from UTM
            $data = ['latlon' => $this->coordinateConversionService->utm2latlon($utm)];
        } elseif (isset($mgrs)) {                     // from MGRS
            $conv = $this->coordinateConversionService->mgrs2utm($mgrs);
            if (empty($conv['error'])) {
                $data = ['utm' => $conv,
                    'latlon' => $this->coordinateConversionService->utm2latlon($conv['string'])];
            } else {
                $data = ['error' => $conv['error']];
            }
        } else {
            $data = ['error' => 'nothing to do'];
        }
        $view = $this->view($data, 200);

        return $this->handleView($view);
    }

    #[Get(
        path: '/v1/geo/checkBoundaries',
        summary: 'check if lat/lon coordinates are within boundaries of a given nation',
        tags: ['geo'],
        parameters: [
            new QueryParameter(
                name: 'lat',
                description: 'This is latitude',
                in: 'query',
                required: true,
                schema: new Schema(type: 'number', format: 'float'),
                example: 48.21
            ),
            new QueryParameter(
                name: 'lon',
                description: 'This is longitude',
                in: 'query',
                required: true,
                schema: new Schema(type: 'number', format: 'float'),
                example: 16.37
            ),
            new QueryParameter(
                name: 'nationID',
                description: 'nationID',
                in: 'query',
                required: true,
                schema: new Schema(type: 'integer'),
                example: 70
            ),
            new QueryParameter(
                name: 'provinceID',
                description: 'province ID',
                in: 'query',
                required: false,
                schema: new Schema(type: 'integer'),
                example: 622
            ),
        ],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'List of taxa names',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        type: 'array',
                        items: new Items(
                            properties: [
                                new Property(
                                    property: 'nation',
                                    properties: [
                                        new Property(property: 'nrBoundaries', type: 'integer', example: 1),
                                        new Property(property: 'inside', type: 'boolean', example: true),
                                    ],
                                    type: 'object'
                                ),
                            ],
                            type: 'object'
                        )
                    )
                ),
                ]
            ),
            new \OpenApi\Attributes\Response(
                response: 400,
                description: 'Bad Request'
            ),
        ]
    )]
    #[Route('/v1/geo/checkBoundaries', name: 'services_rest_geo_checkBoundaries', methods: ['GET'])]
    public function checkBoundaries(#[MapQueryParameter] float $lat, #[MapQueryParameter] float $lon, #[MapQueryParameter] int $nationID, #[MapQueryParameter] ?int $provinceID): Response
    {
        $data = [];
        $data['nation'] = $this->coordinateBoundaryService->nationBoundaries($nationID, $lat, $lon);
        if (isset($provinceID)) {
            $data['province'] = $this->coordinateBoundaryService->provinceBoundaries($provinceID, $lat, $lon);
        }
        // TODO better to use http codes, left for backward compatibility
        $data['error'] = (empty($data['nation'])) ? 'nothing to do' : '';
        $view = $this->view($data, 200);

        return $this->handleView($view);
    }

    #[Get(
        path: '/v1/geo/vocabularies',
        summary: 'Get all countries together with their provinces',
        tags: ['geo'],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'Complete snapshot of all countries and provinces, both ordered by name. Countries without provinces have an empty list. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'countries',
                                description: 'List of countries',
                                type: 'array',
                                items: new Items(
                                    properties: [
                                        new Property(property: 'id', description: 'ID of country', type: 'integer', example: 27),
                                        new Property(property: 'name', description: 'English name of country', type: 'string', example: 'Cuba', nullable: true),
                                        new Property(property: 'nameGerman', description: 'German name of country', type: 'string', example: 'Kuba', nullable: true),
                                        new Property(property: 'isoAlpha2', description: 'ISO 3166-1 alpha-2 code of country', type: 'string', example: 'CU', nullable: true),
                                        new Property(
                                            property: 'provinces',
                                            description: 'Provinces of the country, empty if it has none',
                                            type: 'array',
                                            items: new Items(
                                                properties: [
                                                    new Property(property: 'id', description: 'ID of province', type: 'integer', example: 302),
                                                    new Property(property: 'countryId', description: 'ID of the country of the province', type: 'integer', example: 27),
                                                    new Property(property: 'name', description: 'Name of province', type: 'string', example: 'La Habana', nullable: true),
                                                    new Property(property: 'localName', description: 'Local name of province', type: 'string', example: null, nullable: true),
                                                    new Property(property: 'code', description: 'Code of province', type: 'string', example: null, nullable: true),
                                                ],
                                                type: 'object'
                                            )
                                        ),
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
                description: 'Data source not available or provinces referring to an unknown country - reported as an error, never as an incomplete list',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'database_unavailable', enum: ['database_unavailable', 'data_inconsistency']),
                                    new Property(property: 'status', type: 'integer', example: 500),
                                    new Property(property: 'message', type: 'string', example: 'The countries and provinces could not be loaded.'),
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
    #[Route('/v1/geo/vocabularies', name: 'services_rest_geo_vocabularies', methods: ['GET'])]
    public function vocabularies(Request $request): Response
    {
        try {
            $countries = $this->geoVocabularyService->getVocabularies();
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'countries and provinces');
        }

        return $this->successResponse(['countries' => $countries], $request);
    }

    #[Get(
        path: '/v1/geo/nations',
        summary: 'Get all countries',
        tags: ['geo'],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'List of all countries including those without provinces, ordered by name. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'data',
                                description: 'List of countries',
                                type: 'array',
                                items: new Items(
                                    properties: [
                                        new Property(property: 'id', description: 'ID of country', type: 'integer', example: 27),
                                        new Property(property: 'name', description: 'English name of country', type: 'string', example: 'Cuba', nullable: true),
                                        new Property(property: 'nameGerman', description: 'German name of country', type: 'string', example: 'Kuba', nullable: true),
                                        new Property(property: 'isoAlpha2', description: 'ISO 3166-1 alpha-2 code of country', type: 'string', example: 'CU', nullable: true),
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
                                    new Property(property: 'message', type: 'string', example: 'The countries could not be loaded.'),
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
    #[Route('/v1/geo/nations', name: 'services_rest_geo_nations', methods: ['GET'])]
    public function nations(Request $request): Response
    {
        try {
            $countries = $this->geoVocabularyService->getNations();
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'countries');
        }

        return $this->successResponse(['data' => $countries], $request);
    }

    #[Get(
        path: '/v1/geo/nations/{nationId}',
        summary: 'Get one country',
        tags: ['geo'],
        parameters: [
            new PathParameter(
                name: 'nationId',
                description: 'ID of country',
                in: 'path',
                required: true,
                schema: new Schema(type: 'integer'),
                example: 27
            ),
        ],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'Country. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(property: 'id', description: 'ID of country', type: 'integer', example: 27),
                            new Property(property: 'name', description: 'English name of country', type: 'string', example: 'Cuba', nullable: true),
                            new Property(property: 'nameGerman', description: 'German name of country', type: 'string', example: 'Kuba', nullable: true),
                            new Property(property: 'isoAlpha2', description: 'ISO 3166-1 alpha-2 code of country', type: 'string', example: 'CU', nullable: true),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 400,
                description: 'ID of country is not an integer',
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
                                    new Property(property: 'message', type: 'string', example: 'The country ID "abc" is not a valid positive integer.'),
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
                description: 'Country not found',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'country_not_found'),
                                    new Property(property: 'status', type: 'integer', example: 404),
                                    new Property(property: 'message', type: 'string', example: 'Country 999999 was not found.'),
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
                                    new Property(property: 'message', type: 'string', example: 'The country could not be loaded.'),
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
    #[Route('/v1/geo/nations/{nationId}', name: 'services_rest_geo_nation', methods: ['GET'])]
    public function nation(Request $request, string $nationId): Response
    {
        $id = $this->parseId($nationId);
        if (null === $id) {
            return $this->invalidIdResponse('country', $nationId);
        }

        try {
            $country = $this->geoVocabularyService->getNation($id);
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'country');
        }

        if (null === $country) {
            return $this->errorResponse(Response::HTTP_NOT_FOUND, 'country_not_found', sprintf('Country %d was not found.', $id));
        }

        return $this->successResponse($country, $request);
    }

    #[Get(
        path: '/v1/geo/nations/{nationId}/provinces',
        summary: 'Get all provinces of one country',
        tags: ['geo'],
        parameters: [
            new PathParameter(
                name: 'nationId',
                description: 'ID of country',
                in: 'path',
                required: true,
                schema: new Schema(type: 'integer'),
                example: 27
            ),
        ],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'List of all provinces of the country, ordered by name - empty if the country has none. Duplicate names are kept as separate records. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(property: 'countryId', description: 'ID of country', type: 'integer', example: 27),
                            new Property(
                                property: 'data',
                                description: 'List of provinces',
                                type: 'array',
                                items: new Items(
                                    properties: [
                                        new Property(property: 'id', description: 'ID of province', type: 'integer', example: 302),
                                        new Property(property: 'countryId', description: 'ID of the country of the province', type: 'integer', example: 27),
                                        new Property(property: 'name', description: 'Name of province', type: 'string', example: 'La Habana', nullable: true),
                                        new Property(property: 'localName', description: 'Local name of province', type: 'string', example: null, nullable: true),
                                        new Property(property: 'code', description: 'Code of province', type: 'string', example: null, nullable: true),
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
                description: 'ID of country is not an integer',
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
                                    new Property(property: 'message', type: 'string', example: 'The country ID "abc" is not a valid positive integer.'),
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
                description: 'Country not found',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'country_not_found'),
                                    new Property(property: 'status', type: 'integer', example: 404),
                                    new Property(property: 'message', type: 'string', example: 'Country 999999 was not found.'),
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
                                    new Property(property: 'message', type: 'string', example: 'The provinces could not be loaded.'),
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
    #[Route('/v1/geo/nations/{nationId}/provinces', name: 'services_rest_geo_nation_provinces', methods: ['GET'])]
    public function provinces(Request $request, string $nationId): Response
    {
        $id = $this->parseId($nationId);
        if (null === $id) {
            return $this->invalidIdResponse('country', $nationId);
        }

        try {
            if (!$this->geoVocabularyService->hasNation($id)) {
                return $this->errorResponse(Response::HTTP_NOT_FOUND, 'country_not_found', sprintf('Country %d was not found.', $id));
            }

            $provinces = $this->geoVocabularyService->getProvinces($id);
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'provinces');
        }

        return $this->successResponse([
            'countryId' => $id,
            'data' => $provinces,
        ], $request);
    }

    #[Get(
        path: '/v1/geo/provinces/{provinceId}',
        summary: 'Get one province',
        tags: ['geo'],
        parameters: [
            new PathParameter(
                name: 'provinceId',
                description: 'ID of province',
                in: 'path',
                required: true,
                schema: new Schema(type: 'integer'),
                example: 302
            ),
        ],
        responses: [
            new \OpenApi\Attributes\Response(
                response: 200,
                description: 'Province. Cacheable for the period announced by the Cache-Control header.',
                headers: [new Header(header: 'ETag', description: 'Entity tag of this response - send it back as If-None-Match to get a 304 as long as the content is unchanged.', schema: new Schema(type: 'string'))],
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(property: 'id', description: 'ID of province', type: 'integer', example: 302),
                            new Property(property: 'countryId', description: 'ID of the country of the province', type: 'integer', example: 27),
                            new Property(property: 'name', description: 'Name of province', type: 'string', example: 'La Habana', nullable: true),
                            new Property(property: 'localName', description: 'Local name of province', type: 'string', example: null, nullable: true),
                            new Property(property: 'code', description: 'Code of province', type: 'string', nullable: true, example: null),
                        ],
                        type: 'object'
                    )
                )],
            ),
            new \OpenApi\Attributes\Response(
                response: 400,
                description: 'ID of province is not an integer',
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
                                    new Property(property: 'message', type: 'string', example: 'The province ID "abc" is not a valid positive integer.'),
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
                description: 'Province not found',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'province_not_found'),
                                    new Property(property: 'status', type: 'integer', example: 404),
                                    new Property(property: 'message', type: 'string', example: 'Province 999999 was not found.'),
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
                description: 'Data source not available or province referring to no country',
                content: [new MediaType(
                    mediaType: 'application/json',
                    schema: new Schema(
                        properties: [
                            new Property(
                                property: 'error',
                                description: 'Error description',
                                properties: [
                                    new Property(property: 'code', type: 'string', example: 'database_unavailable', enum: ['database_unavailable', 'data_inconsistency']),
                                    new Property(property: 'status', type: 'integer', example: 500),
                                    new Property(property: 'message', type: 'string', example: 'The province could not be loaded.'),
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
    #[Route('/v1/geo/provinces/{provinceId}', name: 'services_rest_geo_province', methods: ['GET'])]
    public function province(Request $request, string $provinceId): Response
    {
        $id = $this->parseId($provinceId);
        if (null === $id) {
            return $this->invalidIdResponse('province', $provinceId);
        }

        try {
            $province = $this->geoVocabularyService->getProvince($id);
        } catch (\Throwable $e) {
            return $this->failureResponse($e, 'province');
        }

        if (null === $province) {
            return $this->errorResponse(Response::HTTP_NOT_FOUND, 'province_not_found', sprintf('Province %d was not found.', $id));
        }

        return $this->successResponse($province, $request);
    }
}
