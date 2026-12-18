<?php

//phpcs:disable Generic.Files.LineLength.TooLong

namespace EventManager;

use AcfService\AcfService;
use EventManager\CleanupUnusedTags\CleanupUnusedTags;
use EventManager\PostTableColumns\Column as PostTableColumn;
use EventManager\PostTableColumns\ColumnCellContent\NestedMetaStringCellContent;
use EventManager\PostTableColumns\ColumnCellContent\TermNameCellContent;
use EventManager\PostTableColumns\ColumnSorters\MetaStringSort;
use EventManager\PostTableColumns\ColumnSorters\NestedMetaStringSort;
use EventManager\PostTableColumns\Helpers\GetNestedArrayStringValueRecursive;
use EventManager\SetPostTermsFromContent\SetPostTermsFromContent;
use EventManager\TagReader\TagReader;
use EventManager\ContentExpirationManagement\ExpiredEvents;
use EventManager\CronScheduler\CronSchedulerInterface;
use EventManager\HooksRegistrar\HooksRegistrarInterface;
use WpService\WpService;

class App
{
    public function __construct(
        private AppConfigInterface $appConfig,
        private WpService $wpService,
        private AcfService $acfService,
        private HooksRegistrarInterface $hooksRegistrar,
        private CronSchedulerInterface $cronScheduler
    ) {
    }

    public function loadPluginTextDomain(): void
    {
        $loadTextDomain = new \EventManager\Helper\LoadTextDomain($this->appConfig->getTextDomain(), $this->wpService);
        $this->hooksRegistrar->register($loadTextDomain);
    }

    public function setupAcfExportManager(): void
    {
        $acfExportManager = new \EventManager\Helper\RegisterAcfExportManager($this->wpService);
        $this->hooksRegistrar->register($acfExportManager);
    }

    public function preventAcfFieldGroupToHideTheContentEditor(): void
    {
        $preventAcfFieldGroupToHideTheContentEditor = new \EventManager\Modifiers\PreventAcfFieldGroupToHideTheContentEditor('event', $this->wpService);
        $this->hooksRegistrar->register($preventAcfFieldGroupToHideTheContentEditor);
    }

    public function setupPluginSettingsPage(): void
    {
        $adminSettingsPage = new \EventManager\Settings\AdminSettingsPage($this->wpService, $this->acfService);
        $this->hooksRegistrar->register($adminSettingsPage);
    }

    public function setupCleanupUnusedTags(): void
    {
        $cleanUpUnusedTags = new CleanupUnusedTags('keyword', $this->wpService);
        $this->hooksRegistrar->register($cleanUpUnusedTags);
    }

    public function setPostTermsFromPostContent(): void
    {
        $tagReader               = new TagReader();
        $setPostTermsFromContent = new SetPostTermsFromContent($this->appConfig->getEventPostType(), 'keyword', $tagReader, $this->wpService);

        $this->hooksRegistrar->register($setPostTermsFromContent);
    }

    public function setPostMunicipalityTermsFromPostLocation(): void
    {
        $setPostTermsFromContent = new SetPostMunicipalityTermsFromPostLocation\SetPostMunicipalityTermsFromPostLocation($this->wpService, $this->acfService);

        $this->hooksRegistrar->register($setPostTermsFromContent);
    }

    public function cleanUpExpiredEvents(): void
    {
        $cleanupExpiredEvents = $this->wpService->getOption('options_cleanup_cleanupExpiredEvents') === '1';

        if (!$cleanupExpiredEvents) {
            return;
        }

        $deleteExpiredPostsAfter   = strtotime($this->wpService->getOption('options_cleanup_deleteExpiredPostsAfter', '-1 month'));
        $eventGracePeriodTimestamp = strtotime('-1 day');

        $eventsInGracePeriod      = new ExpiredEvents($eventGracePeriodTimestamp, $this->wpService, $this->acfService);
        $eventsReadyForDeletion   = new ExpiredEvents($deleteExpiredPostsAfter, $this->wpService, $this->acfService);
        $adminNotifyExpiredEvents = new \EventManager\ContentExpirationManagement\AdminNotifyExpiredPost([$eventsInGracePeriod], $this->wpService);
        $deleteExpiredEvents      = new \EventManager\ContentExpirationManagement\DeleteExpiredPosts([$eventsReadyForDeletion], $this->wpService);

        $this->cronScheduler->addEvent(new \EventManager\CronScheduler\CronEvent('daily', 'event_manager_delete_expired_events_cron', [$deleteExpiredEvents, 'delete']));

        $this->hooksRegistrar->register($adminNotifyExpiredEvents);
    }

    public function modifyAdminTablesColumns(): void
    {
        /**
         * Table Columns
         */
        $organizationCellContent =  new TermNameCellContent('organization', $this->wpService);
        $organizationCellSort    = new MetaStringSort('organization');
        $organizationColumn      = new PostTableColumn($this->wpService->__('Organizer', 'api-event-manager'), 'organization', $organizationCellContent, $organizationCellSort);
        $locationCellContent     =  new NestedMetaStringCellContent('location.address', $this->wpService, new GetNestedArrayStringValueRecursive());
        $locationCellSort        = new NestedMetaStringSort('location.address', $this->wpService, new GetNestedArrayStringValueRecursive());
        $locationColumn          = new PostTableColumn($this->wpService->__('Location', 'api-event-manager'), 'location.address', $locationCellContent, $locationCellSort);
        $postTableColumnsManager = new \EventManager\PostTableColumns\Manager(['event'], $this->wpService);
        $postTableColumnsManager->register($organizationColumn);
        $postTableColumnsManager->register($locationColumn);
        $this->hooksRegistrar->register($postTableColumnsManager);

        /**
         * Table Content
         */
        $this->hooksRegistrar->register(
            new \EventManager\PreGetPostModifiers\LimitEventTableResultsByUserRole($this->wpService, $this->acfService)
        );
        $this->hooksRegistrar->register(
            new \EventManager\PreGetUsersModifiers\ListOnlyUsersFromSameOrganization($this->wpService, $this->acfService)
        );
        /**
         * Table filters
         */
        $eventPostStatusFilter = new \EventManager\PostTableFilters\EventPostStatusFilter($this->wpService);
        $eventPostStatusFilter->hideViewsFromEventTable(); // Hide views from table to avoid confusion.
        $postTableFiltersRegistrar = new \EventManager\PostTableFilters\Registrar([
        $eventPostStatusFilter
        ], $this->wpService);

        $this->hooksRegistrar->register($postTableFiltersRegistrar);
    }

    public function disableGutenbergEditor(): void
    {
        $disableGutenbergEditor = new \EventManager\Modifiers\DisableGutenbergEditor($this->wpService);
        $this->hooksRegistrar->register($disableGutenbergEditor);
    }

    public function setupPostTypes(): void
    {
        $eventPostType = new \EventManager\PostTypes\Event($this->wpService, $this->appConfig->getEventPostType());
        $this->hooksRegistrar->register($eventPostType);
    }

    public function disableTrashForPostTypes(): void
    {
        $postTypes                = [$this->appConfig->getEventPostType()];
        $disableTrashForPostTypes = new \EventManager\Modifiers\DisableTrashForPostTypes($postTypes, $this->wpService);
        $this->hooksRegistrar->register($disableTrashForPostTypes);
    }

    public function setupTaxonomies(): void
    {
        $this->hooksRegistrar->register(new \EventManager\Taxonomies\Audience($this->wpService));
        $this->hooksRegistrar->register(new \EventManager\Taxonomies\Keyword($this->wpService));
        $this->hooksRegistrar->register(new \EventManager\Taxonomies\Accessibility($this->wpService));
        $this->hooksRegistrar->register(new \EventManager\Taxonomies\Category($this->wpService));
        $this->hooksRegistrar->register(new \EventManager\Taxonomies\Municipality($this->wpService));
    }

    public function setupOrganizations(): void
    {
        $taxonomy = $this->appConfig->getOrganizationTaxonomy();

        $this->hooksRegistrar->register(new \EventManager\Organizations\OrganizationTaxonomy($this->wpService, $taxonomy));

        $this->wpService->addAction('init', function () use ($taxonomy) {
            if ($this->wpService->currentUserCan('administrator')) {
                $this->hooksRegistrar->register(new \EventManager\Organizations\TaxonomyUserCountColumn($this->wpService, $taxonomy));
                $this->hooksRegistrar->register(new \EventManager\Organizations\UserTableOrganizationColumn($this->wpService, $taxonomy));
                $this->hooksRegistrar->register(new \EventManager\User\UserTableFilterForm\UserTableFilterForm($this->wpService));
                $this->hooksRegistrar->register(new \EventManager\Organizations\UserTableOrganizationFilter($this->wpService, $taxonomy));
                $this->hooksRegistrar->register(new \EventManager\Organizations\MissingOrganizationAdminNotice($this->wpService, $this->acfService, $this->createOrganizationAdminUser(), $taxonomy));
            }
        });
    }

    public function setupUserRoles(): void
    {
        $userRoles = [
            new \EventManager\User\Role('organization_administrator', 'Organization Administrator', ['read', 'upload_files']),
            new \EventManager\User\Role('organization_member', 'Organization Member', ['read', 'upload_files']),
            new \EventManager\User\Role('pending_organization_member', 'Pending Organization Member', ['read', 'upload_files']),
        ];

        $this->hooksRegistrar->register(new \EventManager\User\RoleRegistrar($userRoles, $this->wpService));
    }

    public function setupUserCapabilities(): void
    {
        // Override Municipio admin restriction
        $this->hooksRegistrar->register(new \EventManager\User\OverrideMunicipioUserAdminRestriction($this->wpService));

        $postBelongsToSameOrganizationAsUser = new \EventManager\User\UserHasCap\Implementations\Helpers\PostBelongsToSameOrganizationAsUser($this->wpService, $this->acfService);
        $usersBelongsToSameOrganization      = new \EventManager\User\UserHasCap\Implementations\Helpers\UsersBelongsToSameOrganization($this->acfService);
        $userBelongsToOrganization           = new \EventManager\User\UserHasCap\Implementations\Helpers\UserBelongsToOrganization($this->acfService);

        $capabilities = [
            new \EventManager\User\UserHasCap\Implementations\AssignEventTerms(),
            new \EventManager\User\UserHasCap\Implementations\AssignOrganizationTerms($this->appConfig->getOrganizationTaxonomy()),
            new \EventManager\User\UserHasCap\Implementations\EditEvents(),
            new \EventManager\User\UserHasCap\Implementations\EditEvent($postBelongsToSameOrganizationAsUser, $this->wpService),
            new \EventManager\User\UserHasCap\Implementations\EditOthersEvents(),
            new \EventManager\User\UserHasCap\Implementations\PublishEvent(),
            new \EventManager\User\UserHasCap\Implementations\DeleteEvent($postBelongsToSameOrganizationAsUser),
            new \EventManager\User\UserHasCap\Implementations\ListUsers(),
            new \EventManager\User\UserHasCap\Implementations\EditUsers(),
            new \EventManager\User\UserHasCap\Implementations\EditUser(),
            new \EventManager\User\UserHasCap\Implementations\DeleteUser($usersBelongsToSameOrganization),
            new \EventManager\User\UserHasCap\Implementations\PromoteUsers(),
            new \EventManager\User\UserHasCap\Implementations\PromoteUser($usersBelongsToSameOrganization),
            new \EventManager\User\UserHasCap\Implementations\PromoteUserToRole(),
            new \EventManager\User\UserHasCap\Implementations\CreateUsers(),
            new \EventManager\User\UserHasCap\Implementations\ManageOrganizations(),
            new \EventManager\User\UserHasCap\Implementations\EditOrganizations(),
            new \EventManager\User\UserHasCap\Implementations\EditOrganization($userBelongsToOrganization),
        ];

        $this->hooksRegistrar->register(new \EventManager\User\UserHasCap\Registrar($capabilities, $this->wpService));
        $this->hooksRegistrar->register(new \EventManager\CustomUserCapabilities\PromoteUserToRole($this->wpService));
    }

    public function setupAcfFieldContentModifiers(): void
    {
        $acfFieldContentModifierRegistrar = new \EventManager\AcfFieldContentModifiers\Registrar([
            new \EventManager\AcfFieldContentModifiers\FilterAcfAudienceSelectField('field_65a52a6374b0c', $this->wpService),
        ], $this->wpService);

        $this->hooksRegistrar->register($acfFieldContentModifierRegistrar);

        $filterAcfOrganizerSelectInPostForm = new \EventManager\AcfFieldContentModifiers\FilterAcfOrganizerSelectField('field_68d28e231ee5d', $this->wpService, $this->acfService);
        $filterAcfOrganizerSelectInUserForm = new \EventManager\AcfFieldContentModifiers\FilterAcfOrganizerSelectField('field_660d16683130c', $this->wpService, $this->acfService);

        $this->hooksRegistrar->register($filterAcfOrganizerSelectInPostForm);
        $this->hooksRegistrar->register($filterAcfOrganizerSelectInUserForm);
    }

    public function setupAcfSavePostActions(): void
    {
        $acfSavepostRegistrar = new AcfSavePostActions\Registrar([
            new AcfSavePostActions\CreateNewOrganizerFromEventSubmit\CreateNewOrganizerFromEventSubmit(
                $this->wpService,
                $this->acfService,
                'organization'
            )
        ], $this->wpService);

        $this->hooksRegistrar->register($acfSavepostRegistrar);
    }

    public function createUserWhenOrganizationCreated(): void
    {
        $createUserWhenOrganizationCreated = new CreateUserWhenOrganizationCreated\CreateUserWhenOrganizationCreated(
            $this->wpService,
            $this->createOrganizationAdminUser()
        );
        $this->hooksRegistrar->register($createUserWhenOrganizationCreated);
    }

    /**
     * Creates the shared service used to create and connect organization administrator users.
     */
    private function createOrganizationAdminUser(): \EventManager\Organizations\CreateOrganizationAdminUser
    {
        $createUserFromEmail = new \EventManager\Helper\CreateUserFromEmail($this->wpService);

        return new \EventManager\Organizations\CreateOrganizationAdminUser(
            $this->wpService,
            $this->acfService,
            $createUserFromEmail
        );
    }

    public function setupFeatureToShowOrHideAcfFieldsOnFrontendAndInAdmin(): void
    {
        $fieldSettingHidePublic = new \EventManager\FieldSettingHidePublic($this->wpService, $this->acfService);
        $fieldSettingHidePublic->addHooks();
        $fieldSettingHidePrivate = new \EventManager\FieldSettingHidePrivate($this->wpService, $this->acfService);
        $fieldSettingHidePrivate->addHooks();
    }

    public function setupNotifications(): void
    {
        $notificationsSender   = new \EventManager\Notifications\EmailNotificationSender($this->wpService);
        $markdownParser        = new \EventManager\Notifications\MarkdownParser\MarkdownParser();
        $notificationsConfig   = new \EventManager\Notifications\NotificationsConfig($notificationsSender, $this->acfService, $markdownParser, $this->wpService);
        $notificationsDirector = new \EventManager\Notifications\NotificationsDirector($notificationsConfig);

        $this->hooksRegistrar->register(new \EventManager\Notifications\SendNotificationsOnHooks($this->wpService, $notificationsDirector));
        $this->hooksRegistrar->register(new \EventManager\Notifications\NotificationsEditor\NotificationsEditor($this->acfService, $this->wpService));
    }
}
