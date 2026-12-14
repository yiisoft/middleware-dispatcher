<?php

declare(strict_types=1);

namespace Yiisoft\Middleware\Dispatcher;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function array_reverse;

/**
 * @phpstan-import-type MiddlewareFactoryClosure from MiddlewareStack
 * @phpstan-import-type MiddlewareDefinition from MiddlewareFactory
 */
final class MiddlewareDispatcher
{
    /**
     * Contains a middleware pipeline handler.
     *
     * @var MiddlewareStack|null The middleware stack.
     */
    private ?MiddlewareStack $stack = null;

    /**
     * @var array<array-key, MiddlewareDefinition>
     */
    private array $middlewareDefinitions = [];

    /**
     * @param array<array-key, MiddlewareDefinition> $middlewareDefinitions Middleware handlers. Last specified handler will be
     * executed first. Each array element is:
     *
     * - A name of PSR-15 middleware class. The middleware instance will be obtained from container executed.
     * - A callable with `function(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface`
     *   signature.
     * - A controller handler action in format `[TestController::class, 'index']`. `TestController` instance will
     *   be created and `index()` method will be executed.
     * - A function returning a middleware. The middleware returned will be executed.
     * - An array definition of middleware ({@link https://github.com/yiisoft/definitions#arraydefinition}).
     *
     * For handler action and callable
     * typed parameters are automatically injected using dependency injection container.
     * Current request and handler could be obtained by type-hinting for {@see ServerRequestInterface}
     * and {@see RequestHandlerInterface}.
     */
    public function __construct(
        private readonly MiddlewareFactory $middlewareFactory,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
        array $middlewareDefinitions = [],
    ) {
        $this->middlewareDefinitions = array_reverse($middlewareDefinitions);
    }

    /**
     * Dispatch request through middleware to get response.
     *
     * @param ServerRequestInterface $request Request to pass to middleware.
     * @param RequestHandlerInterface $fallbackHandler Handler to use in case no middleware produced response.
     */
    public function dispatch(
        ServerRequestInterface $request,
        RequestHandlerInterface $fallbackHandler,
    ): ResponseInterface {
        $this->stack ??= new MiddlewareStack($this->buildMiddlewares(), $fallbackHandler, $this->eventDispatcher);

        return $this->stack->handle($request);
    }

    /**
     * Returns new instance with middleware handlers replaced with the ones provided.
     *
     * @param array<array-key, MiddlewareDefinition> $middlewareDefinitions Middleware handlers. Last specified handler will be
     * executed first. See {@see __construct()} for the list of supported definition formats.
     *
     * @deprecated since 5.5.0, pass middleware definitions to the {@see __construct()} instead.
     */
    public function withMiddlewares(array $middlewareDefinitions): self
    {
        $new = clone $this;
        $new->middlewareDefinitions = array_reverse($middlewareDefinitions);

        // Fixes a memory leak.
        unset($new->stack);
        $new->stack = null;

        return $new;
    }

    /**
     * @return bool Whether there are middleware defined in the dispatcher.
     */
    public function hasMiddlewares(): bool
    {
        return $this->middlewareDefinitions !== [];
    }

    /**
     * @return MiddlewareFactoryClosure[]
     */
    private function buildMiddlewares(): array
    {
        $middlewares = [];
        $factory = $this->middlewareFactory;

        foreach ($this->middlewareDefinitions as $middlewareDefinition) {
            $middlewares[] = static fn(): MiddlewareInterface => $factory->create($middlewareDefinition);
        }

        return $middlewares;
    }
}
