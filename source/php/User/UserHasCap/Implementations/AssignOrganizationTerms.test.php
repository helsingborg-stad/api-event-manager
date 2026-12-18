<?php

namespace EventManager\User\UserHasCap\Implementations;

use PHPUnit\Framework\TestCase;
use WP_User;

class AssignOrganizationTermsTest extends TestCase
{
    /**
     * @testdox userHasCap() allows $role to assign organization terms
     * @dataProvider allowedRolesProvider
     */
    public function testUserHasCapAllowsGivenRolesToAssignOrganizationTerms(string $role)
    {
        $assignOrganizationTerms = new AssignOrganizationTerms('organization');
        $user                    = $this->createUserWithRoles([$role]);

        $result = $assignOrganizationTerms->userHasCap([], [], ['assign_organization'], $user);

        $this->assertTrue($result['assign_organization']);
    }

    public static function allowedRolesProvider(): array
    {
        return [
            ['organization_administrator'],
            ['organization_member'],
            ['pending_organization_member'],
            ['administrator'],
        ];
    }

    /**
     * @testdox userHasCap() keeps organization term assignment denied for other roles
     */
    public function testUserHasCapKeepsDeniedForOtherRoles()
    {
        $assignOrganizationTerms = new AssignOrganizationTerms('organization');
        $user                    = $this->createUserWithRoles(['subscriber']);
        $allcaps                 = ['assign_organization' => false];

        $result = $assignOrganizationTerms->userHasCap($allcaps, [], ['assign_organization'], $user);

        $this->assertEquals($allcaps, $result);
    }

    /**
     * @testdox userHasCap() returns $allcaps unchanged for other capabilities
     */
    public function testUserHasCapReturnsAllcapsUnchangedForOtherCapabilities()
    {
        $assignOrganizationTerms = new AssignOrganizationTerms('organization');
        $user                    = $this->createUserWithRoles(['organization_administrator']);
        $allcaps                 = ['edit_posts' => false];

        $result = $assignOrganizationTerms->userHasCap($allcaps, [], ['edit_posts'], $user);

        $this->assertEquals($allcaps, $result);
    }

    /**
     * @testdox userHasCap() uses the configured taxonomy name for the capability
     */
    public function testUserHasCapUsesConfiguredTaxonomyName()
    {
        $assignOrganizationTerms = new AssignOrganizationTerms('custom_org');
        $user                    = $this->createUserWithRoles(['organization_administrator']);

        $result = $assignOrganizationTerms->userHasCap([], [], ['assign_custom_org'], $user);

        $this->assertTrue($result['assign_custom_org']);
    }

    private function createUserWithRoles(array $roles): WP_User
    {
        $user        = new WP_User();
        $user->roles = $roles;

        return $user;
    }
}
