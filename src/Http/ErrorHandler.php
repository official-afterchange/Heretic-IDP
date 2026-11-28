<?php

declare(strict_types=1);

namespace Heretic\Idp\Http;

use Heretic\Idp\Yggdrasil\YggdrasilException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Throwable;

/**
 * Renders every error as a Yggdrasil-style JSON payload.
 */
final readonly class ErrorHandler
{
    public function __construct(private ResponseFactoryInterface $responseFactory)
    {
    }

    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ): ResponseInterface {
        $response = $this->responseFactory->createResponse();

        if ($exception instanceof YggdrasilException) {
            return Json::respond($response, $exception->toArray(), $exception->status);
        }

        if ($exception instanceof HttpNotFoundException) {
            return Json::respond($response, [
                'error' => 'Not Found',
                'errorMessage' => 'The server has not found anything matching the request URI',
            ], 404);
        }

        if ($exception instanceof HttpMethodNotAllowedException) {
            return Json::respond($response, [
                'error' => 'Method Not Allowed',
                'errorMessage' => 'The method specified in the request is not allowed for the resource identified by the request URI',
            ], 405)->withHeader('Allow', implode(', ', $exception->getAllowedMethods()));
        }

        if ($exception instanceof HttpException) {
            return Json::respond($response, [
                'error' => $exception->getTitle(),
                'errorMessage' => $exception->getMessage(),
            ], $exception->getCode());
        }

        if ($logErrors) {
            error_log($logErrorDetails ? (string) $exception : $exception->getMessage());
        }

        $payload = ['error' => 'InternalServerError', 'errorMessage' => 'An internal error occurred.'];
        if ($displayErrorDetails) {
            $payload['cause'] = $exception::class . ': ' . $exception->getMessage();
        }

        return Json::respond($response, $payload, 500);
    }
}
