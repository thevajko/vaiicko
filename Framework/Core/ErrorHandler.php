<?php

namespace Framework\Core;

use Framework\Http\HttpException;
use Framework\Http\Responses\JsonResponse;
use Framework\Http\Responses\Response;
use Framework\Http\Responses\ViewResponse;

/**
 * Class ErrorHandler
 *
 * The default error handler (Config::$errorHandlerClass): turns an error into a response for the client. A client that
 * wants JSON (e.g. fetch() with the header Accept: application/json) gets JSON, other clients get the error page
 * App/Views/_Error/error.view.php. Details of the error (messages and stack traces) are included only if
 * Config::$showExceptionDetails is enabled (APP_DEBUG=true), they must never be shown on a public server.
 *
 * @package Framework\Core
 */
class ErrorHandler implements IHandleError
{
    /**
     * Creates the response for the error.
     *
     * @param App $app The application.
     * @param HttpException $exception The error (other exceptions are wrapped in it as the previous exception).
     * @return Response JSON or the error page, with the status code of the error.
     */
    public function handleError(App $app, HttpException $exception): Response
    {
        $showDetails = $app->getConfig()->showExceptionDetails;

        if ($app->getRequest()->wantsJson()) {
            $data = [
                'code' => $exception->getCode(),
                'status' => $exception->getMessage(),
            ];
            if ($showDetails) {
                $data['stack'] = self::exceptionStack($exception);
            }
            return (new JsonResponse($data))->setStatusCode($exception->getCode());
        }

        $data = [
            'exception' => $exception,
            'showDetail' => $showDetails,
        ];
        return (new ViewResponse($app, '_Error/error', $data))->setStatusCode($exception->getCode());
    }

    /**
     * Returns the messages and stack traces of the exception and all its previous exceptions.
     *
     * @param \Throwable $throwable The exception.
     * @return array<int, array{message: string, trace: string}> The chain of exceptions, the outermost first.
     */
    private static function exceptionStack(\Throwable $throwable): array
    {
        $stack = [];
        for ($current = $throwable; $current !== null; $current = $current->getPrevious()) {
            $stack[] = ['message' => $current->getMessage(), 'trace' => $current->getTraceAsString()];
        }
        return $stack;
    }
}
