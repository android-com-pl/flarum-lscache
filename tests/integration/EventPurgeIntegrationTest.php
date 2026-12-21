<?php

namespace Acpl\FlarumLSCache\Tests\integration;

use Acpl\FlarumLSCache\Compatibility\Flarum\{LikesEventSubscriber, TagsEventSubscriber};
use Acpl\FlarumLSCache\Compatibility\FoF\{MergeDiscussionsEventSubscriber, MovePostsSubscriber};
use Acpl\FlarumLSCache\Listener\DiscussionEventSubscriber;
use Acpl\FlarumLSCache\Utility\LSCachePurger;
use Flarum\Api\Client;
use Flarum\Approval\Event\PostWasApproved;
use Flarum\Discussion\Discussion;
use Flarum\Discussion\Event\Hidden;
use Flarum\Extend;
use Flarum\Extend\ExtenderInterface;
use Flarum\Extension\Event\Enabled as ExtensionEnabled;
use Flarum\Extension\Extension;
use Flarum\Foundation\IconImage\Event\IconImageChanged;
use Flarum\Likes\Event\PostWasLiked;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Tags\Event\DiscussionWasTagged;
use Flarum\User\User;
use FoF\MergeDiscussions\Events\DiscussionWasMerged;
use FoF\MovePosts\Event\PostsMoved;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Events\Dispatcher;
use Laminas\Diactoros\Response\EmptyResponse;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[AllowMockObjectsWithoutExpectations]
class EventPurgeIntegrationTest extends ResourceTagsTest
{
    protected function setUp(): void
    {
        parent::setUp();

        // HTTP tests run under CLI; keep purge data for middleware instead of sending a CLI job.
        $purger = $this->createPartialMock(LSCachePurger::class, ['executePurge']);
        $purger->clearPurgeData();
        $this->extend(new class($purger) implements ExtenderInterface {
            public function __construct(private LSCachePurger $purger)
            {
            }

            public function extend(Container $container, ?Extension $extension = null): void
            {
                $container->instance(LSCachePurger::class, $this->purger);
            }
        });
    }

    public static function tagChanges(): array
    {
        return [
            'replace tag' => [[['type' => 'tags', 'id' => '2']]],
            'remove all tags' => [[]],
        ];
    }

    #[DataProvider('tagChanges')]
    public function test_retagging_purges_old_and_current_tag_pages(array $newTags): void
    {
        $this->extension('flarum-tags');
        $this->prepareDatabase([
            'tags' => [
                ['id' => 1, 'name' => 'Old tag', 'slug' => 'old-tag', 'color' => '#123456'],
                ['id' => 2, 'name' => 'New tag', 'slug' => 'new-tag', 'color' => '#123456'],
            ],
            'discussion_tag' => [['discussion_id' => 1, 'tag_id' => 1]],
        ]);

        $response = $this->send($this->request('PATCH', '/api/discussions/1', [
            'authenticatedAs' => 1,
            'json' => ['data' => [
                'type' => 'discussions',
                'id' => '1',
                'relationships' => ['tags' => ['data' => $newTags]],
            ]],
        ]));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertEquals(array_column($newTags, 'id'), Discussion::findOrFail(1)->tags->modelKeys());
        $tags = explode(',', $response->getHeaderLine('X-LiteSpeed-Purge'));
        foreach (['discussion_1', 'index', 'discussions', 'tags', 'tag_old-tag'] as $tag) {
            self::assertContains("tag=$tag", $tags);
        }
        if ($newTags !== []) {
            self::assertContains('tag=tag_new-tag', $tags);
        }
    }

    public function test_renaming_user_purges_old_and_new_profile_pages(): void
    {
        $response = $this->send($this->request('PATCH', '/api/users/2', [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'users', 'id' => '2', 'attributes' => ['username' => 'renamed']]],
        ]));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('renamed', User::findOrFail(2)->username);
        $tags = explode(',', $response->getHeaderLine('X-LiteSpeed-Purge'));
        foreach (['user_normal', 'user_renamed', 'user_2', 'default', 'index', 'posts', 'discussions', 'discussion_1'] as $tag) {
            self::assertContains("tag=$tag", $tags);
        }
    }

    public function test_changing_exclusions_does_not_purge_existing_cache(): void
    {
        $response = $this->send($this->request('POST', '/api/settings', [
            'authenticatedAs' => 1,
            'json' => ['acpl-lscache.cache_exclude' => '^/discussions$'],
        ]));

        self::assertSame(204, $response->getStatusCode());
        self::assertFalse($response->hasHeader('X-LiteSpeed-Purge'));
    }

    public static function authorlessEvents(): array
    {
        return [
            'discussion' => [DiscussionEventSubscriber::class, ['discussion_1']],
            'retagging' => [TagsEventSubscriber::class, ['discussion_1', 'tags']],
            'liking' => [LikesEventSubscriber::class, ['discussion_1', 'post_1', 'user_admin']],
            'merging' => [MergeDiscussionsEventSubscriber::class, ['discussion_1', 'discussion_2', 'post_1']],
            'moving' => [MovePostsSubscriber::class, ['discussion_1', 'discussion_2', 'post_1']],
        ];
    }

    #[DataProvider('authorlessEvents')]
    public function test_events_without_authors_still_purge_content(string $subscriberClass, array $expectedTags): void
    {
        $container = $this->app()->getContainer();
        $discussion = Discussion::findOrFail(1);
        $discussion->user_id = null;
        $discussion->setRelation('user', null)->setRelation('tags', new Collection());
        $post = Post::findOrFail(1);
        $post->user_id = null;
        $post->setRelation('user', null)->setRelation('discussion', $discussion);
        $otherDiscussion = new Discussion();
        $otherDiscussion->id = 2;
        $actor = User::findOrFail(1);
        $event = match ($subscriberClass) {
            DiscussionEventSubscriber::class => new Hidden($discussion),
            TagsEventSubscriber::class => new DiscussionWasTagged($discussion, $actor, []),
            LikesEventSubscriber::class => new PostWasLiked($post, $actor),
            MergeDiscussionsEventSubscriber::class => new DiscussionWasMerged($actor, new Collection([$post]), $discussion, new Collection([$otherDiscussion])),
            MovePostsSubscriber::class => new PostsMoved(new Collection([$post]), $otherDiscussion, $discussion, $actor),
        };
        $purger = $container->make(LSCachePurger::class);
        $events = new Dispatcher();
        (new $subscriberClass($purger, $container->make(SettingsRepositoryInterface::class)))->subscribe($events);
        $events->dispatch($event);

        $tags = $purger->getPurgeData()['tags'];
        foreach ($expectedTags as $tag) {
            self::assertContains($tag, $tags);
        }
        self::assertNotContains('user_', $tags);
    }

    public function test_merging_purges_destination_source_and_post_list(): void
    {
        $this->extension('fof-merge-discussions');
        $this->prepareDatabase([
            'discussions' => [[
                'id' => 2,
                'title' => 'Source discussion',
                'slug' => 'source-discussion',
                'created_at' => '2026-01-02 12:00:00',
                'last_posted_at' => '2026-01-02 12:00:00',
                'user_id' => 2,
                'first_post_id' => 2,
                'last_post_id' => 2,
                'last_post_number' => 1,
                'comment_count' => 1,
                'participant_count' => 1,
            ]],
            'posts' => [[
                'id' => 2,
                'number' => 1,
                'discussion_id' => 2,
                'created_at' => '2026-01-02 12:00:00',
                'user_id' => 2,
                'type' => 'comment',
                'content' => '<t><p>Source post</p></t>',
            ]],
        ]);

        $response = $this->send($this->request('POST', '/api/discussions/1/merge', [
            'authenticatedAs' => 1,
            'json' => ['ids' => [2], 'ordering' => 'suffix'],
        ]));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertNull(Discussion::find(2));
        self::assertSame(1, Post::findOrFail(2)->discussion_id);
        $tags = explode(',', $response->getHeaderLine('X-LiteSpeed-Purge'));
        foreach (['discussion_1', 'discussion_2', 'index', 'discussions', 'posts', 'post_2', 'user_2', 'user_normal'] as $tag) {
            self::assertContains("tag=$tag", $tags);
        }
    }

    public function test_admin_cache_clear_emits_purge_all_header_when_enabled(): void
    {
        $response = $this->send($this->request('DELETE', '/api/cache', ['authenticatedAs' => 1]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('*', $response->getHeaderLine('X-LiteSpeed-Purge'));
    }

    public function test_admin_cache_clear_skips_purge_when_listener_disabled(): void
    {
        $this->setting('acpl-lscache.clearing_cache_listener', false);
        $response = $this->send($this->request('DELETE', '/api/cache', ['authenticatedAs' => 1]));

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->hasHeader('X-LiteSpeed-Purge'));
    }

    public function test_permission_update_emits_purge_all_header(): void
    {
        $this->setting('acpl-lscache.serve_stale', true);
        $response = $this->send($this->request('POST', '/api/permission', [
            'authenticatedAs' => 1,
            'json' => [
                'permission' => 'viewForum',
                'groupIds' => [3],
            ],
        ]));

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('*', $response->getHeaderLine('X-LiteSpeed-Purge'));
    }

    public function test_internal_api_client_write_preserves_purge_for_outer_http_response(): void
    {
        $captured = new \stdClass();
        $captured->inner = null;
        $this->extend((new Extend\Routes('forum'))->post('/mcp-sim', 'mcp.sim', fn () => new class($this->app()->getContainer()->make(Client::class), $captured) implements RequestHandlerInterface {
            public function __construct(private Client $api, private \stdClass $captured)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->captured->inner = $this->api
                    ->withActor(User::findOrFail(1))
                    ->withBody([
                        'data' => [
                            'type' => 'discussions',
                            'id' => '1',
                            'attributes' => ['title' => 'Renamed via internal API'],
                        ],
                    ])
                    ->patch('/discussions/1');

                return new EmptyResponse(200);
            }
        }));

        $response = $this->send($this->request('POST', '/mcp-sim', ['authenticatedAs' => 1]));

        self::assertInstanceOf(ResponseInterface::class, $captured->inner);
        self::assertSame(200, $captured->inner->getStatusCode());
        self::assertFalse($captured->inner->hasHeader('X-LiteSpeed-Purge'));
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $tags = explode(',', $response->getHeaderLine('X-LiteSpeed-Purge'));
        self::assertContains('tag=discussion_1', $tags);
        self::assertContains('tag=discussions', $tags);
    }

    public function test_flarum_21_events_add_expected_purge_data(): void
    {
        $this->extension('flarum-tags');
        $this->prepareDatabase([
            'tags' => [['id' => 1, 'name' => 'General', 'slug' => 'general', 'color' => '#123456']],
            'discussion_tag' => [['discussion_id' => 1, 'tag_id' => 1]],
        ]);

        $container = $this->app()->getContainer();
        $events = $container->make(\Illuminate\Contracts\Events\Dispatcher::class);
        $purger = $container->make(LSCachePurger::class);

        $post = Post::findOrFail(1);
        $actor = User::findOrFail(1);
        $events->dispatch(new PostWasApproved($post, $actor));
        self::assertContains('tags', $purger->getPurgeData()['tags']);
        self::assertContains('tag_general', $purger->getPurgeData()['tags']);

        $purger->clearPurgeData();
        $events->dispatch(new IconImageChanged($post, $actor));
        self::assertSame(['*'], $purger->getPurgeData()['paths']);

        $purger->clearPurgeData();
        $extension = $container->make(\Flarum\Extension\ExtensionManager::class)->getExtension('acpl-lscache');
        self::assertNotNull($extension);
        $events->dispatch(new ExtensionEnabled($extension));
        self::assertSame(['*'], $purger->getPurgeData()['paths']);
    }

    public function test_toggling_open_as_app_purges_service_worker_and_offline_tags(): void
    {
        $response = $this->send($this->request('POST', '/api/settings', [
            'authenticatedAs' => 1,
            'json' => ['open_as_app' => true],
        ]));

        self::assertSame(204, $response->getStatusCode());
        $tags = explode(',', $response->getHeaderLine('X-LiteSpeed-Purge'));
        foreach (['serviceWorker', 'serviceWorker.part', 'offline'] as $tag) {
            self::assertContains("tag=$tag", $tags);
        }
    }
}
