<?php

declare(strict_types=1);

namespace Yiisoft\Middleware\Dispatcher\Debug;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionClass;
use Yiisoft\Middleware\Dispatcher\Event\AfterMiddleware;
use Yiisoft\Middleware\Dispatcher\Event\BeforeMiddleware;
use Yiisoft\Yii\Debug\Collector\CollectorTrait;
use Yiisoft\Yii\Debug\Collector\SummaryCollectorInterface;
use Yiisoft\Yii\Debug\Collector\TimelineCollector;

use function count;
use function is_array;
use function is_string;
use function is_object;

/**
 * Collects data about middleware executed during request handling.
 *
 * @phpstan-type BeforeActionData = array{name: string, time: float, memory: int, request: ServerRequestInterface}
 * @phpstan-type AfterActionData = array{name: string, time: float, memory: int, response: ResponseInterface|null}
 * @phpstan-type ActionHandlerData = array{
 *     name: string,
 *     startTime: float,
 *     request: ServerRequestInterface,
 *     response: ResponseInterface|null,
 *     endTime: float,
 *     memory: int,
 * }
 */
final class MiddlewareCollector implements SummaryCollectorInterface
{
    use CollectorTrait;

    /**
     * @var array<int, BeforeActionData>
     */
    private array $beforeStack = [];

    /**
     * @var array<int, AfterActionData>
     */
    private array $afterStack = [];

    public function __construct(
        private readonly TimelineCollector $timelineCollector,
    ) {}

    /**
     * @return array{}|array{
     *     beforeStack: array<int, BeforeActionData>,
     *     actionHandler: ActionHandlerData|array{},
     *     afterStack: array<int, AfterActionData>,
     * }
     */
    public function getCollected(): array
    {
        if (!$this->isActive()) {
            return [];
        }
        $beforeStack = $this->beforeStack;
        $afterStack = $this->afterStack;
        $beforeAction = array_pop($beforeStack);
        $afterAction = array_shift($afterStack);
        $actionHandler = [];

        if (is_array($beforeAction) && is_array($afterAction)) {
            $actionHandler = $this->getActionHandler($beforeAction, $afterAction);
        }

        return [
            'beforeStack' => $beforeStack,
            'actionHandler' => $actionHandler,
            'afterStack' => $afterStack,
        ];
    }

    public function collect(BeforeMiddleware|AfterMiddleware $event): void
    {
        if (!$this->isActive()) {
            return;
        }

        if (
            method_exists($event->getMiddleware(), '__debugInfo')
            && (new ReflectionClass($event->getMiddleware()))->isAnonymous()
        ) {
            $debugInfo = $event->getMiddleware()->__debugInfo();
            /** @var mixed $callback */
            $callback = is_array($debugInfo) ? ($debugInfo['callback'] ?? null) : null;
            $name = $event->getMiddleware()::class;

            if (is_string($callback)) {
                $name = '{closure:' . $callback . '}';
            } elseif (is_array($callback)) {
                [$class, $method] = $callback;
                if (is_string($class) && is_string($method)) {
                    $name = $class . '::' . $method;
                } elseif (is_object($class) && is_string($method)) {
                    $name = $class::class . '::' . $method;
                }
            } elseif (is_object($callback)) {
                $name = 'object(Closure)#' . spl_object_id($callback);
            }
        } else {
            $name = $event->getMiddleware()::class;
        }
        if ($event instanceof BeforeMiddleware) {
            $this->beforeStack[] = [
                'name' => $name,
                'time' => microtime(true),
                'memory' => memory_get_usage(),
                'request' => $event->getRequest(),
            ];
        } else {
            $this->afterStack[] = [
                'name' => $name,
                'time' => microtime(true),
                'memory' => memory_get_usage(),
                'response' => $event->getResponse(),
            ];
        }
        $this->timelineCollector->collect($this, spl_object_id($event));
    }

    /**
     * @return array{}|array{total: int}
     */
    public function getSummary(): array
    {
        if (!$this->isActive()) {
            return [];
        }
        return [
            'total' => ($total = count($this->beforeStack)) > 0 ? $total - 1 : 0, // Remove action handler
        ];
    }

    private function reset(): void
    {
        $this->beforeStack = [];
        $this->afterStack = [];
    }

    /**
     * @param BeforeActionData $beforeAction
     * @param AfterActionData $afterAction
     *
     * @return ActionHandlerData
     */
    private function getActionHandler(array $beforeAction, array $afterAction): array
    {
        return [
            'name' => $beforeAction['name'],
            'startTime' => $beforeAction['time'],
            'request' => $beforeAction['request'],
            'response' => $afterAction['response'],
            'endTime' => $afterAction['time'],
            'memory' => $afterAction['memory'],
        ];
    }
}
