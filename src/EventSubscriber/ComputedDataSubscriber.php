<?php

namespace Wexample\SymfonyApi\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;
use Wexample\SymfonyApi\Exception\DataComputingException;
use Wexample\SymfonyApi\Helper\ApiHelper;
use Wexample\SymfonyApi\Service\ComputedDataService;

/**
 * Computed data around its answer (ComputedDataService): "being computed"
 * answered 202 with a `Retry-After`, which the api's client waits for and
 * asks again (js-api) — sooner when the answer names the entity it is
 * computed into (`X-Computed-Entity`: `<entity-name>/<id>`), whose live
 * updates tell its end; when the data held was computed, told as
 * `X-Computed-At`; what was left for after the answer computed once it is
 * sent.
 */
class ComputedDataSubscriber implements EventSubscriberInterface
{
    final public const string HEADER_COMPUTED_AT = 'X-Computed-At';

    final public const string HEADER_COMPUTED_ENTITY = 'X-Computed-Entity';

    public function __construct(
        private readonly ComputedDataService $computed,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Before the api renders any exception as an error (0).
            KernelEvents::EXCEPTION => ['onException', 2],
            KernelEvents::RESPONSE => 'onResponse',
            KernelEvents::TERMINATE => 'onTerminate',
        ];
    }

    public function onException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        while (null !== $exception && ! $exception instanceof DataComputingException) {
            $exception = $exception->getPrevious();
        }

        if (! $exception instanceof DataComputingException) {
            return;
        }

        $response = AbstractApiController::apiResponse(
            message: $exception->getMessage(),
            type: ApiHelper::RESPONSE_TYPE_SUCCESS,
            data: ['computing' => true, 'retry_after' => $exception->retryAfter],
            code: Response::HTTP_ACCEPTED,
        )->toJsonResponse();
        $response->headers->set('Retry-After', (string) $exception->retryAfter);

        if (null !== $exception->entityName && null !== $exception->entityId) {
            $response->headers->set(self::HEADER_COMPUTED_ENTITY, $exception->entityName.'/'.$exception->entityId);
        }
        $response->headers->set('Cache-Control', 'no-store');

        $event->allowCustomResponseCode();
        $event->setResponse($response);
    }

    public function onResponse(ResponseEvent $event): void
    {
        $at = $event->getRequest()->attributes->get(ComputedDataService::REQUEST_ATTRIBUTE_COMPUTED_AT);

        if (null !== $at) {
            $event->getResponse()->headers->set(self::HEADER_COMPUTED_AT, gmdate(DATE_ATOM, $at));
        }
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $this->computed->runPending($event->getRequest());
    }
}
