<?php

namespace Acpl\FlarumLSCache\Listener;

use Flarum\Extension\Event\{Disabled, Enabled};
use Flarum\Foundation\Event\ClearingCache;

/** @extends AbstractCachePurgeListener<ClearingCache|Enabled|Disabled> */
class ClearingCacheListener extends AbstractCachePurgeListener
{
    protected function addPurgeData(object $event): void
    {
        if ($this->settings->get('acpl-lscache.clearing_cache_listener')) {
            $this->purger->addPurgePath('*');
        }
    }
}
