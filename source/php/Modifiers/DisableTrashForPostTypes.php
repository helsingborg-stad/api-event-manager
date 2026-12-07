<?php

namespace EventManager\Modifiers;

use EventManager\HooksRegistrar\Hookable;
use WpService\Contracts\AddFilter;
use WpService\Contracts\WpDeletePost;

class DisableTrashForPostTypes implements Hookable
{
    public function __construct(private array $disabledPostTypes, private AddFilter&WpDeletePost $wpService)
    {
    }

    public function addHooks(): void
    {
        $this->wpService->addFilter('pre_trash_post', [$this, 'disableTrashForPostTypes'], 10, 2);
    }

    public function disableTrashForPostTypes(bool|null $preTrash, \WP_Post $post): bool
    {
        if (in_array($post->post_type, $this->disabledPostTypes, true)) {
            $this->wpService->wpDeletePost($post->ID, true);
            return true;
        }

        return $preTrash;
    }
}
