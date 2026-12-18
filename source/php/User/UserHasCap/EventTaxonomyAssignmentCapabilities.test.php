<?php

namespace EventManager\User\UserHasCap;

use AcfService\Implementations\FakeAcfService;
use EventManager\App;
use EventManager\AppConfig;
use EventManager\CronScheduler\CronEventInterface;
use EventManager\CronScheduler\CronSchedulerInterface;
use EventManager\HooksRegistrar\Hookable;
use EventManager\HooksRegistrar\HooksRegistrarInterface;
use EventManager\Taxonomies\Taxonomy;
use EventManager\User\RoleRegistrar;
use EventManager\User\UserHasCap\Registrar as UserHasCapRegistrar;
use PHPUnit\Framework\TestCase;
use WP_Role;
use WP_User;
use WpService\Implementations\FakeWpService;

/**
 * Guards the invariant that every role able to create events can also assign terms
 * in every taxonomy attached to events.
 *
 * Event forms save taxonomy fields as terms, and ACF (since 6.8.13) only does that
 * when the user has the taxonomy's assign_terms capability. A role that lacks it can
 * still create events, but its taxonomy selections are silently dropped, which in turn
 * can lock the user out of the event they just saved.
 *
 * The roles, taxonomies and user_has_cap filters are read from App, so the test
 * follows whatever the plugin registers.
 */
class EventTaxonomyAssignmentCapabilitiesTest extends TestCase
{
    /**
     * The capability WordPress checks before letting a user create events, derived
     * from the event post type's capability_type ['event', 'events'].
     */
    private const CREATE_EVENTS_CAPABILITY = 'edit_events';

    /**
     * WordPress' default assign_terms capability for taxonomies that don't set one.
     */
    private const DEFAULT_ASSIGN_TERMS_CAPABILITY = 'edit_posts';

    /**
     * WordPress' own administrator role, which the plugin doesn't register but extends.
     */
    private const ADMINISTRATOR_ROLE = 'administrator';

    private FakeWpService $wpService;

    /**
     * @var Hookable[] Everything App registered with the hooks registrar.
     */
    private array $registeredHookables = [];

    protected function setUp(): void
    {
        $this->wpService = new FakeWpService([
            'addAction' => true,
            'addFilter' => true,
            'addRole'   => fn (string $role, string $displayName, array $capabilities) => new WP_Role($role, $capabilities),
            '__'        => fn (string $text): string => $text,
        ]);

        $app = new App(
            new AppConfig(),
            $this->wpService,
            new FakeAcfService(),
            $this->createRecordingHooksRegistrar(),
            $this->createNullCronScheduler()
        );

        $app->setupUserRoles();
        $app->setupTaxonomies();
        $app->setupOrganizations();
        $app->setupUserCapabilities();
    }

    /**
     * @testdox roles that can create events can assign terms in every event taxonomy
     */
    public function testRolesThatCanCreateEventsCanAssignTermsInEveryEventTaxonomy(): void
    {
        $roles            = $this->getRoles();
        $eventTaxonomies  = $this->getEventTaxonomies();
        $capabilityFilter = $this->getUserHasCapFilters();

        $eventCreatingRoles = array_filter(
            array_keys($roles),
            fn (string $role) => $this->roleCan($role, $roles[$role], self::CREATE_EVENTS_CAPABILITY, $capabilityFilter)
        );

        $this->assertNotEmpty($eventCreatingRoles, 'Expected at least one role to be able to create events.');
        $this->assertNotEmpty($eventTaxonomies, 'Expected at least one taxonomy attached to events.');

        $missing = [];

        foreach ($eventCreatingRoles as $role) {
            foreach ($eventTaxonomies as $taxonomy) {
                $assignTermsCapability = $taxonomy->getArgs()['capabilities']['assign_terms']
                    ?? self::DEFAULT_ASSIGN_TERMS_CAPABILITY;

                if (!$this->roleCan($role, $roles[$role], $assignTermsCapability, $capabilityFilter)) {
                    $missing[] = sprintf('%s cannot %s (taxonomy "%s")', $role, $assignTermsCapability, $taxonomy->getName());
                }
            }
        }

        $this->assertSame([], $missing, "Roles that can create events must be able to assign every event taxonomy:\n" . implode("\n", $missing));
    }

    /**
     * @return array<string, string[]> Role name => the role's stored capabilities.
     */
    private function getRoles(): array
    {
        foreach ($this->registered(RoleRegistrar::class) as $roleRegistrar) {
            $roleRegistrar->registerRoles();
        }

        $roles = [self::ADMINISTRATOR_ROLE => []];

        foreach ($this->wpService->methodCalls['addRole'] ?? [] as [$role, $displayName, $capabilities]) {
            $roles[$role] = $capabilities;
        }

        return $roles;
    }

    /**
     * @return Taxonomy[]
     */
    private function getEventTaxonomies(): array
    {
        return array_values(array_filter(
            $this->registered(Taxonomy::class),
            fn (Taxonomy $taxonomy) => $taxonomy->getObjectType() === 'event'
        ));
    }

    /**
     * @return callable[] The user_has_cap filters, in registration order.
     */
    private function getUserHasCapFilters(): array
    {
        foreach ($this->registered(UserHasCapRegistrar::class) as $userHasCapRegistrar) {
            $userHasCapRegistrar->addHooks();
        }

        $filters = array_filter(
            $this->wpService->methodCalls['addFilter'] ?? [],
            fn (array $call) => $call[0] === 'user_has_cap'
        );

        return array_values(array_map(fn (array $call) => $call[1], $filters));
    }

    /**
     * Mirrors WP_User::has_cap(): start from the role's capabilities, run the
     * user_has_cap filters, and read the requested capability.
     *
     * @param string[]   $roleCapabilities
     * @param callable[] $filters
     */
    private function roleCan(string $role, array $roleCapabilities, string $capability, array $filters): bool
    {
        $user    = $this->createUserWithRoles([$role]);
        $allcaps = array_fill_keys($roleCapabilities, true) + [$role => true];

        foreach ($filters as $filter) {
            $allcaps = $filter($allcaps, [$capability], [$capability, $user->ID], $user);
        }

        return !empty($allcaps[$capability]);
    }

    /**
     * @template T
     * @param class-string<T> $class
     * @return T[]
     */
    private function registered(string $class): array
    {
        return array_values(array_filter(
            $this->registeredHookables,
            fn (Hookable $hookable) => $hookable instanceof $class
        ));
    }

    /**
     * A user whose has_cap() answers from its roles, as WordPress does for role names.
     *
     * @param string[] $roles
     */
    private function createUserWithRoles(array $roles): WP_User
    {
        $user        = new class extends WP_User {
            public function has_cap($cap, ...$args) // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
            {
                return in_array($cap, $this->roles, true);
            }
        };
        $user->ID    = 1;
        $user->roles = $roles;

        return $user;
    }

    /**
     * Records registered hookables without adding their hooks.
     */
    private function createRecordingHooksRegistrar(): HooksRegistrarInterface
    {
        $registeredHookables = &$this->registeredHookables;

        return new class ($registeredHookables) implements HooksRegistrarInterface {
            public function __construct(private array &$registeredHookables)
            {
            }

            public function register(Hookable $object): HooksRegistrarInterface
            {
                $this->registeredHookables[] = $object;
                return $this;
            }
        };
    }

    private function createNullCronScheduler(): CronSchedulerInterface
    {
        return new class implements CronSchedulerInterface {
            public function addEvent(CronEventInterface $cronEvent): void
            {
            }
        };
    }
}
