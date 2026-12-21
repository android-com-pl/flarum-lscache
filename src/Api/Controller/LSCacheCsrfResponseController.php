<?php

namespace Acpl\FlarumLSCache\Api\Controller;

use Acpl\FlarumLSCache\CacheHeader;
use Acpl\FlarumLSCache\CachePolicy;
use Flarum\Http\SessionConfig;
use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * This controller is used to respond to CSRF requests.
 */
class LSCacheCsrfResponseController implements RequestHandlerInterface
{
    public function __construct(protected SessionConfig $sessionConfig)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // Subtract 2 minutes (120 seconds)
        // from the session lifetime to set the cache to expire before the actual session does.
        // This is to prevent a potential issue where an expired CSRF token might be served from the cache.
        $ttl = ($this->sessionConfig->lifetime() * 60) - 120;

        return (new EmptyResponse())
            ->withHeader(
                CacheHeader::CACHE_CONTROL,
                $ttl > 0 ? CachePolicy::PRIVATE->maxAge($ttl) : CachePolicy::NO_CACHE->value,
            );
    }
}
