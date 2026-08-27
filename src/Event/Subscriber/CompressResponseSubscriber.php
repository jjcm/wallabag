<?php

namespace Wallabag\Event\Subscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Compresses dynamically rendered text responses (HTML, JSON, XML…) when the
 * client supports it, so the document that gates first paint costs a fraction
 * of the bytes. Static assets are covered by their precompressed siblings;
 * this handles what PHP renders per request. Skips responses an upstream
 * proxy or another listener already encoded.
 */
class CompressResponseSubscriber implements EventSubscriberInterface
{
    private const MIN_LENGTH = 1024;
    private const COMPRESSIBLE = [
        'text/html', 'text/plain', 'text/css', 'text/javascript', 'text/xml',
        'application/json', 'application/javascript', 'application/xml',
        'application/rss+xml', 'application/atom+xml', 'image/svg+xml',
    ];

    public static function getSubscribedEvents(): array
    {
        // Very late, so the final response body is what gets compressed.
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -1024],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();
        $request = $event->getRequest();

        if ($response->headers->has('Content-Encoding')
            || $response instanceof \Symfony\Component\HttpFoundation\StreamedResponse
            || $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            return;
        }

        if (!str_contains($request->headers->get('Accept-Encoding', ''), 'gzip')) {
            return;
        }

        $content = $response->getContent();
        if (false === $content || \strlen($content) < self::MIN_LENGTH) {
            return;
        }

        $contentType = strtolower(explode(';', $response->headers->get('Content-Type', 'text/html'))[0]);
        if (!\in_array(trim($contentType) ?: 'text/html', self::COMPRESSIBLE, true)) {
            return;
        }

        $compressed = gzencode($content, 6);
        if (false === $compressed || \strlen($compressed) >= \strlen($content)) {
            return;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', (string) \strlen($compressed));
        $vary = $response->getVary();
        if (!\in_array('Accept-Encoding', $vary, true)) {
            $response->setVary(array_merge($vary, ['Accept-Encoding']));
        }
    }
}
