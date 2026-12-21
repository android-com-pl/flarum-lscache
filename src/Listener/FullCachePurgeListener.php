<?php

namespace Acpl\FlarumLSCache\Listener;

/** @extends AbstractCachePurgeListener<object> */
class FullCachePurgeListener extends AbstractCachePurgeListener
{
    protected function addPurgeData(object $event): void
    {
        $this->purger->addPurgePath('*');
    }
}
