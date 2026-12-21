<?php

namespace Acpl\FlarumLSCache\Provider;

use Acpl\FlarumLSCache\Middleware\{
    CacheControlMiddleware,
    CacheTagsMiddleware,
    PurgeCacheMiddleware,
    StatusCodesCacheMiddleware,
    VaryCookieMiddleware
};
use Flarum\Foundation\AbstractServiceProvider;

class LSCacheServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->extend('flarum.api_client.exclude_middleware', static fn (array $middleware): array => [
            ...$middleware,
            VaryCookieMiddleware::class,
            CacheControlMiddleware::class,
            CacheTagsMiddleware::class,
            StatusCodesCacheMiddleware::class,
            PurgeCacheMiddleware::class,
        ]);
    }
}
