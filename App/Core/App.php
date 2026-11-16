<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Main application class of the framework.
 *
 * Manages the application lifecycle and coordinates HTTP request processing
 * using the router, controllers and response objects.
 */
final class App
{
    public function __construct(
        private Router $router,
        private Response $response
    ) {}

    public function run(): void
    {
        $request = new Request();

        try {
            [$controllerClass, $method, $params] = $this->router->match($request);

            $controller = new $controllerClass($request, $this->response);

            $response = $controller->$method(...array_values($params));

            if (!$response instanceof Response) {
                throw new \RuntimeException('Controller must return a Response instance.');
            }

            $response->send();

        } catch (HttpException $e) {
            $this->sendError($request, $e->statusCode, $e->getMessage());

        } catch (\Throwable $e) {
            error_log((string) $e);

            $message = defined('APP_ENV') && APP_ENV === 'development'
                ? sprintf('%s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine())
                : 'Internal Server Error';

            $this->sendError($request, 500, $message);
        }
    }

    private function sendError(Request $request, int $status, string $message): void
    {
        // The transfer has already started, so the response cannot be replaced.
        if (headers_sent()) {
            return;
        }

        $this->response->reset();

        if ($request->wantsJson()) {
            $this->response->json(['error' => ['status' => $status, 'message' => $message]], $status);
        } else {
            $this->response->html('<h1>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h1>', $status);
        }

        $this->response->send();
    }
}
