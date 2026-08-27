<?php

namespace Wallabag\Event\Subscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Gives successful HTML page responses a short, private freshness window so
 * quick repeat navigations (back/forward, redirect chains) are served from the
 * browser cache instead of re-rendering and re-downloading the document, while
 * still picking up content changes within seconds.
 */
class HtmlCacheControlSubscriber implements EventSubscriberInterface
{
    private const FRESHNESS_WINDOW_SECONDS = 30;

    public static function getSubscribedEvents(): array
    {
        // Runs late so it sees the final response, but before the default
        // "no caching for sessions" headers are the only thing sent.
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        if (!$request->isMethodCacheable() || !$response->isSuccessful()) {
            return;
        }

        $contentType = $response->headers->get('Content-Type', '');
        if ('' !== $contentType && !str_contains($contentType, 'text/html')) {
            return;
        }

        // Explicit caching decisions made by a controller stay untouched.
        if ($response->headers->hasCacheControlDirective('no-store')
            || $response->headers->hasCacheControlDirective('s-maxage')
            || ($response->getMaxAge() ?? 0) > 0) {
            return;
        }

        $response->setPrivate();
        $response->setMaxAge(self::FRESHNESS_WINDOW_SECONDS);
        $response->headers->removeCacheControlDirective('must-revalidate');
    }
}
