<?php

namespace Acpl\FlarumLSCache\Middleware;

use Acpl\FlarumLSCache\LSCache;
use Illuminate\Support\Str;
use Psr\Http\Message\ServerRequestInterface;

class PurgeCacheMiddleware extends AbstractPurgeCacheMiddleware
{
    protected function preparePurgeData(ServerRequestInterface $request): void
    {
        $routeName = $this->currentRouteName;

        if ($routeName === 'cache.clear' && $this->settings->get('acpl-lscache.clearing_cache_listener')) {
            $this->cachePurger->addPurgePath('*');

            return;
        }

        if ($routeName === 'permission') {
            $this->cachePurger->addPurgePath('*');

            return;
        }

        $rootRouteName = LSCache::extractRootRouteSingularName($routeName);
        $params = $this->getRouteParams($request);

        if (! empty($params['id']) && $this->shouldPurgeRoute($rootRouteName, $routeName)) {
            $this->cachePurger->addPurgeTag("{$rootRouteName}_{$params['id']}");
        }
    }

    protected function addStaleParamIfNeeded(array &$params): void
    {
        if ($this->currentRouteName === 'permission') {
            return;
        }

        parent::addStaleParamIfNeeded($params);
    }

    private function shouldPurgeRoute(string $rootRouteName, string $routeName): bool
    {
        return ! $this->cachePurger::isResourceSupportedByEvent($rootRouteName)
            && Str::endsWith($routeName, ['.create', '.update', '.delete']);
    }
}
