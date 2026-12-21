import Extend from 'flarum/common/extenders';
import app from 'flarum/admin/app';
import Link from 'flarum/common/components/Link';
import LSCacheSupportTest from './components/LSCacheSupportTest';
import { PURGE_ICON } from '../common/constants';

export default [
  new Extend.Admin()
    .customSetting(() => <LSCacheSupportTest />)
    .tab(() => ({
      id: 'caching',
      label: app.translator.trans('acpl-lscache.admin.tabs.caching'),
      icon: 'fas fa-bolt',
    }))
    .tab(() => ({
      id: 'rules',
      label: app.translator.trans('acpl-lscache.admin.tabs.rules'),
      icon: 'fas fa-filter',
    }))
    .section(() => ({
      id: 'public_cache',
      tab: 'caching',
      label: app.translator.trans('acpl-lscache.admin.sections.public_cache'),
    }))
    .section(() => ({
      id: 'automatic_purging',
      tab: 'caching',
      label: app.translator.trans('acpl-lscache.admin.sections.automatic_purging'),
    }))
    .section(() => ({
      id: 'paths_and_qs',
      tab: 'rules',
      label: app.translator.trans('acpl-lscache.admin.sections.paths_and_qs'),
    }))
    .section(() => ({
      id: 'status_codes',
      tab: 'rules',
      label: app.translator.trans('acpl-lscache.admin.sections.status_codes'),
    }))
    .setting(() => ({
      setting: 'acpl-lscache.cache_enabled',
      section: 'public_cache',
      label: app.translator.trans('acpl-lscache.admin.cache_enabled_label'),
      help: app.translator.trans('acpl-lscache.admin.cache_enabled_help', {
        a: (
          <Link
            href="https://docs.litespeedtech.com/lscache/noplugin/installation/#verify-your-site-is-being-cached"
            external={true}
            target="_blank"
            rel="noopener noreferrer"
          />
        ),
      }),
      type: 'boolean',
    }))
    .setting(() => ({
      setting: 'acpl-lscache.public_cache_ttl',
      section: 'public_cache',
      label: app.translator.trans('acpl-lscache.admin.public_cache_ttl_label'),
      help: app.translator.trans('acpl-lscache.admin.public_cache_ttl_help'),
      type: 'number',
      min: 30,
    }))
    .setting(() => ({
      setting: 'acpl-lscache.serve_stale',
      section: 'public_cache',
      label: app.translator.trans('acpl-lscache.admin.serve_stale_label'),
      help: app.translator.trans('acpl-lscache.admin.serve_stale_help'),
      type: 'boolean',
    }))
    .setting(() => ({
      setting: 'acpl-lscache.clearing_cache_listener',
      section: 'automatic_purging',
      label: app.translator.trans('acpl-lscache.admin.clearing_cache_listener_label'),
      help: app.translator.trans('acpl-lscache.admin.clearing_cache_listener_help'),
      type: 'boolean',
    }))
    .setting(() => ({
      setting: 'acpl-lscache.purge_on_discussion_update',
      section: 'automatic_purging',
      label: app.translator.trans('acpl-lscache.admin.purge_on_discussion_update_label'),
      help: app.translator.trans('acpl-lscache.admin.purge_on_discussion_update_help', {
        a: (
          <Link
            href="https://docs.litespeedtech.com/lscache/devguide/controls/#cache-tag"
            external={true}
            target="_blank"
            rel="noopener noreferrer"
          />
        ),
      }),
      type: 'textarea',
    }))
    .setting(() => ({
      setting: 'acpl-lscache.cache_exclude',
      section: 'paths_and_qs',
      label: app.translator.trans('acpl-lscache.admin.cache_exclude_label'),
      help: app.translator.trans('acpl-lscache.admin.cache_exclude_help'),
      type: 'textarea',
    }))
    .setting(() => ({
      setting: 'acpl-lscache.drop_qs',
      section: 'paths_and_qs',
      label: app.translator.trans('acpl-lscache.admin.drop_qs_label'),
      help: app.translator.trans('acpl-lscache.admin.drop_qs_help', {
        br: <br />,
        a: (
          <Link
            href="https://docs.litespeedtech.com/lscache/start/#drop-junk-query-strings"
            external={true}
            target="_blank"
            rel="noopener noreferrer"
          />
        ),
      }),
      type: 'textarea',
    }))
    .setting(() => ({
      setting: 'acpl-lscache.status_codes_cache',
      section: 'status_codes',
      label: app.translator.trans('acpl-lscache.admin.status_codes_cache_label'),
      help: app.translator.trans('acpl-lscache.admin.status_codes_cache_help'),
      type: 'textarea',
    }))
    .permission(
      () => ({
        icon: PURGE_ICON,
        label: app.translator.trans('acpl-lscache.admin.permissions.purge'),
        permission: 'lscache.purge',
      }),
      'moderate'
    ),
];
