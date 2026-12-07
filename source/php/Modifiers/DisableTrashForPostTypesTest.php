<?php

namespace EventManager\Modifiers;

use PHPUnit\Framework\TestCase;
use WP_Post;
use WpService\Contracts\AddFilter;
use WpService\Contracts\WpDeletePost;

class DisableTrashForPostTypesTest extends TestCase
{
    /**
     * @testdox attaches to filter hook pre_trash_post
     */
    public function testAttachesToHookPreTrashPost(): void
    {
        $wpService = static::createWpService();
        $modifier  = new DisableTrashForPostTypes([], $wpService);

        $modifier->addHooks();

        static::assertCount(1, $wpService->addedFilters);
        static::assertSame('pre_trash_post', $wpService->addedFilters[0]['hookName']);
    }

    /**
     * @testdox deletes the post if it belongs to a post type with disabled trash
     */
    public function testDeletesPostIfBelongsToPostTypeWithDisabledTrash(): void
    {
        $wpService = static::createWpService();
        $modifier  = new DisableTrashForPostTypes(['post'], $wpService);

        $post            = new \WP_Post([]);
        $post->ID        = 1;
        $post->post_type = 'post';
        $modifier->disableTrashForPostTypes(true, $post);

        static::assertSame([$post->ID], $wpService->deletedPosts);
    }

    /**
     * @testdox does not delete the post if it belongs to a post type with enabled trash
     */
    public function testDoesNotDeletePostIfBelongsToPostTypeWithEnabledTrash(): void
    {
        $wpService = static::createWpService();
        $modifier  = new DisableTrashForPostTypes(['post'], $wpService);

        $post            = new \WP_Post([]);
        $post->ID        = 1;
        $post->post_type = 'page';
        $modifier->disableTrashForPostTypes(true, $post);

        static::assertSame([], $wpService->deletedPosts);
    }

    private static function createWpService(): AddFilter&WpDeletePost
    {
        return new class implements AddFilter, WpDeletePost {
            public array $addedFilters = [];
            public array $deletedPosts = [];
            public function addFilter(string $hookName, callable $callback, int $priority = 10, int $acceptedArgs = 1): true
            {
                $this->addedFilters[] = [
                    'hookName'     => $hookName,
                    'callback'     => $callback,
                    'priority'     => $priority,
                    'acceptedArgs' => $acceptedArgs,
                ];
                return true;
            }

            public function wpDeletePost(int $postId = 0, bool $forceDelete = false): WP_Post|false|null
            {
                $this->deletedPosts[] = $postId;
                return new \WP_Post([]);
            }
        };
    }
}
