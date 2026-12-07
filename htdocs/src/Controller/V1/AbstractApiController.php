<?php

declare(strict_types=1);

namespace App\Controller\V1;

use FOS\RestBundle\Controller\AbstractFOSRestController;
use JACQ\Exception\DataInconsistencyException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared behaviour of the JSON endpoints of this service.
 *
 * Caching is declared by the `#[Cache]` attribute of the respective controller.
 * The sources do not document changes (a `DateCreated` column only), therefore a
 * successful response is tagged with the hash of its own content: a client
 * revalidates with `If-None-Match` and gets a 304 as long as the published data
 * are identical, without the service having to know when they changed. Responses
 * which do not describe their data successfully are marked as not cacheable here
 * - the `#[Cache]` attribute leaves headers set by the controller alone.
 */
abstract class AbstractApiController extends AbstractFOSRestController
{
    public function __construct(protected readonly LoggerInterface $logger) {}

    /**
     * The entity tag is derived from the published content, so that a client can
     * revalidate with `If-None-Match`.
     *
     * @param array<string,mixed> $data
     */
    protected function successResponse(array $data, Request $request): Response
    {
        $response = $this->handleView($this->view($data, Response::HTTP_OK));
        $response->setEtag(hash('sha256', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }

    /**
     * Errors are published in one machine readable shape and are never cached.
     */
    protected function errorResponse(int $status, string $code, string $message): Response
    {
        $response = $this->handleView(
            $this->view(['error' => ['code' => $code, 'status' => $status, 'message' => $message]], $status)
        );

        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('must-revalidate');

        return $response;
    }

    /**
     * A path parameter which is not an ID at all is a bad request and never a
     * search for that value.
     */
    protected function invalidIdResponse(string $parameter, string $id): Response
    {
        return $this->errorResponse(
            Response::HTTP_BAD_REQUEST,
            'invalid_id',
            sprintf('The %s ID "%s" is not a valid positive integer.', $parameter, $id)
        );
    }

    /**
     * Turns the value of an ID path parameter into an integer, null when it is
     * not a positive integer.
     */
    protected function parseId(string $id): ?int
    {
        if (1 !== preg_match('/^[1-9][0-9]*$/', $id)) {
            return null;
        }

        $parsed = filter_var($id, FILTER_VALIDATE_INT);

        return false === $parsed ? null : $parsed;
    }

    /**
     * Failures are reported as an error and never as an empty result list, so
     * that a client can distinguish "no data" from "no usable data source".
     */
    protected function failureResponse(\Throwable $e, string $subject): Response
    {
        if ($e instanceof DataInconsistencyException) {
            $this->logger->error($e->getMessage(), ['exception' => $e::class]);

            return $this->errorResponse(Response::HTTP_INTERNAL_SERVER_ERROR, 'data_inconsistency', $e->getMessage());
        }

        $message = sprintf('The %s could not be loaded.', $subject);
        $this->logger->error($message, [
            'exception' => $e::class,
            'reason' => self::redact($e->getMessage()),
        ]);

        return $this->errorResponse(Response::HTTP_INTERNAL_SERVER_ERROR, 'database_unavailable', $message);
    }

    /**
     * Messages of the database layer can contain user, host and further details of
     * the connection, therefore the value behind such a keyword is filtered out
     * before the message reaches the log. The class of the exception and the
     * message itself stay readable, so that a missing column is still traceable.
     */
    private static function redact(string $message): string
    {
        return (string) preg_replace(
            '/\b(user|username|password|passwd|dbname|database|host|dsn)\b\W*\K[^,;)\n]+/i',
            '[filtered]',
            $message
        );
    }
}
