<?php

namespace EventManager\User\UserHasCap\Implementations;

use EventManager\User\UserHasCap\UserHasCapInterface;
use WP_User;

/**
 * Grants assignment of organization taxonomy terms to users that can create events.
 *
 * Required since the organization field on events saves its value as terms, and
 * ACF requires the taxonomy's assign_terms capability for that.
 */
class AssignOrganizationTerms implements UserHasCapInterface
{
    /**
     * @var string[]
     */
    private array $allowedRoles = [
        'organization_administrator',
        'organization_member',
        'pending_organization_member',
        'administrator',
    ];

    public function __construct(private string $organizationTaxonomy)
    {
    }

    /**
     * Filters user capabilities for organization term assignment.
     *
     * @param bool[]   $allcaps All capabilities for the current user.
     * @param string[] $caps    Primitive capabilities.
     * @param array    $args    Arguments passed to the capability check.
     * @param WP_User  $user    Current user.
     *
     * @return bool[]
     */
    public function userHasCap(array $allcaps, array $caps, array $args, WP_User $user): array
    {
        $capability = 'assign_' . $this->organizationTaxonomy;

        if (!isset($args[0]) || $args[0] !== $capability) {
            return $allcaps;
        }

        if (!empty(array_intersect($this->allowedRoles, (array) $user->roles))) {
            $allcaps[$capability] = true;
        }

        return $allcaps;
    }
}
