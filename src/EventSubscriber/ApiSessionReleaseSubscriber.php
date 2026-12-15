<?php

namespace Wexample\SymfonyApi\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Wexample\SymfonyApi\Api\Controller\AbstractApiController;

/**
 * A read of the api lets the session go before its action runs: the reader
 * is known by then (the firewall has read it), and a session held to the
 * end locks every other request of the same visitor until it is over — a
 * dashboard's charts asked together then answered one after another, the
 * last past its caller's patience. What writes to it afterwards — the
 * firewall keeping its token — takes it again, briefly, at the end.
 */
class ApiSessionReleaseSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // Last: after whatever reads the session before the action.
        return [KernelEvents::CONTROLLER => ['onController', -255]];
    }

    public function onController(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $controller = $event->getController();

        if (! in_array($request->getMethod(), [Request::METHOD_GET, Request::METHOD_HEAD], true)
            || ! is_array($controller)
            || ! $controller[0] instanceof AbstractApiController
            || ! $request->hasSession()
        ) {
            return;
        }

        $session = $request->getSession();

        if ($session->isStarted()) {
            $session->save();
        }
    }
}
