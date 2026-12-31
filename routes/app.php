<?php

use App\Cloud\Http\Controllers\AutoTopUpController;
use App\Cloud\Http\Controllers\BillingPortalController;
use App\Cloud\Http\Controllers\CheckoutController;
use App\Cloud\Http\Controllers\OrganizationBillingController;
use App\Cloud\Http\Controllers\PaymentMethodController;
use App\Enums\PlatformAppKind;
use App\Http\Controllers\Account\AccountDeletionController;
use App\Http\Controllers\Account\ConnectedAssistantController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Http\Controllers\AdAccountController;
use App\Http\Controllers\AdBudgetController;
use App\Http\Controllers\AdController;
use App\Http\Controllers\AdCreativeImageController;
use App\Http\Controllers\AdDecisionController;
use App\Http\Controllers\AdOAuthController;
use App\Http\Controllers\AdReviewController;
use App\Http\Controllers\AiInstructionsController;
use App\Http\Controllers\AppHomeController;
use App\Http\Controllers\AppSettings\AgentController;
use App\Http\Controllers\AppSettings\BillingController;
use App\Http\Controllers\AppSettings\CreditPriceController;
use App\Http\Controllers\AppSettings\EmailExampleController;
use App\Http\Controllers\AppSettings\EmailExampleThresholdController;
use App\Http\Controllers\AppSettings\GoogleMailCredentialsController;
use App\Http\Controllers\AppSettings\KnownHostController;
use App\Http\Controllers\AppSettings\LimitController;
use App\Http\Controllers\AppSettings\LinkedinCredentialsController;
use App\Http\Controllers\AppSettings\LinkedinStatsCredentialsController;
use App\Http\Controllers\AppSettings\MicrosoftMailCredentialsController;
use App\Http\Controllers\AppSettings\ProviderController;
use App\Http\Controllers\AppSettings\ProviderTestController;
use App\Http\Controllers\AppSettings\RedditReplyExampleController;
use App\Http\Controllers\AppSettings\RedditReplyExampleHarvestController;
use App\Http\Controllers\AppSettings\RedditReplyExampleThresholdController;
use App\Http\Controllers\AppSettings\SendingController;
use App\Http\Controllers\AppSettings\SocialExampleThresholdController;
use App\Http\Controllers\AppSettings\SocialPostExampleController;
use App\Http\Controllers\ArticleCadenceController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\Auth\GoogleSignInController;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\SetupController;
use App\Http\Controllers\AutonomyController;
use App\Http\Controllers\BrandAssetController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignEnrolmentController;
use App\Http\Controllers\CampaignGenerationController;
use App\Http\Controllers\CampaignStatusController;
use App\Http\Controllers\CampaignStepController;
use App\Http\Controllers\CampaignStepOrderController;
use App\Http\Controllers\ChannelController;
use App\Http\Controllers\CodeRepositoryController;
use App\Http\Controllers\CompanyApprovalController;
use App\Http\Controllers\CompanyBulkDeleteController;
use App\Http\Controllers\CompanyBulkStatusController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyNoteController;
use App\Http\Controllers\CompanyStatusController;
use App\Http\Controllers\Composio\ComposioKeyController;
use App\Http\Controllers\Composio\ComposioOAuthController;
use App\Http\Controllers\ContactBulkDeleteController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactSearchController;
use App\Http\Controllers\ContactStatusController;
use App\Http\Controllers\ConversationAttentionController;
use App\Http\Controllers\ConversationReplyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscoveryLinkController;
use App\Http\Controllers\DiscoveryRunCancellationController;
use App\Http\Controllers\DiscoveryRunController;
use App\Http\Controllers\DiscoveryTaskReplayController;
use App\Http\Controllers\EmailInstructionsController;
use App\Http\Controllers\EmailVoiceDraftController;
use App\Http\Controllers\EvieChatController;
use App\Http\Controllers\GoogleMailOAuthController;
use App\Http\Controllers\IdeaController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\InsightReadController;
use App\Http\Controllers\InstagramConnectionController;
use App\Http\Controllers\InstagramOAuthController;
use App\Http\Controllers\KnownClientController;
use App\Http\Controllers\LaunchController;
use App\Http\Controllers\LaunchDraftController;
use App\Http\Controllers\LaunchItemController;
use App\Http\Controllers\LaunchKitController;
use App\Http\Controllers\LaunchSubmissionController;
use App\Http\Controllers\LaunchTagsController;
use App\Http\Controllers\LaunchVenueController;
use App\Http\Controllers\LeadImportController;
use App\Http\Controllers\LeadNoteController;
use App\Http\Controllers\LinkedinOAuthController;
use App\Http\Controllers\LinkedinStatsOAuthController;
use App\Http\Controllers\MailboxController;
use App\Http\Controllers\MailboxReactivateController;
use App\Http\Controllers\MailboxTestController;
use App\Http\Controllers\MicrosoftMailOAuthController;
use App\Http\Controllers\OnboardingAnalysisController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OnboardingSearchController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OrganizationDashboardController;
use App\Http\Controllers\OutreachDecisionController;
use App\Http\Controllers\PlatformAppController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectKnowledgeBaseController;
use App\Http\Controllers\RecommendationStatusController;
use App\Http\Controllers\RedditCadenceController;
use App\Http\Controllers\RedditReplyController;
use App\Http\Controllers\ReviewScheduleController;
use App\Http\Controllers\Settings\ApiTokenController;
use App\Http\Controllers\Settings\MemberController;
use App\Http\Controllers\Settings\WebhookController;
use App\Http\Controllers\Settings\WebhookTestController;
use App\Http\Controllers\SocialAccountController;
use App\Http\Controllers\SocialCadenceController;
use App\Http\Controllers\SocialInstructionsController;
use App\Http\Controllers\SocialPostController;
use App\Http\Controllers\SocialPostImageController;
use App\Http\Controllers\SocialPostVideoController;
use App\Http\Controllers\SocialPostVideoFileController;
use App\Http\Controllers\SocialPostVideoPreviewController;
use App\Http\Controllers\StepVariantController;
use App\Http\Controllers\StepVariantGenerationController;
use App\Http\Controllers\TargetProfileActivationController;
use App\Http\Controllers\TargetProfileController;
use App\Http\Controllers\TargetProfileDerivationController;
use App\Http\Controllers\TargetProfileSubredditController;
use App\Http\Controllers\TargetProfileSubredditsController;
use App\Http\Controllers\VideoAssetController;
use App\Http\Controllers\VideoPreferencesController;
use App\Http\Controllers\VideoRuntimeController;
use Illuminate\Support\Facades\Route;

/*
 * The Inertia application. Everything here is prefixed with `/app` by
 * bootstrap/app.php, and Fortify's auth routes are prefixed to match
 * (config/fortify.php).
 */

Route::middleware('guest')->group(function (): void {
    Route::get('setup', [SetupController::class, 'create'])->name('setup');
    Route::post('setup', [SetupController::class, 'store']);
    Route::get('oauth/google/login', [GoogleSignInController::class, 'redirect'])->name('oauth.google.login');
});

/*
 * Reachable whether the visitor is authenticated or not: an existing user
 * just accepts, a brand new one sets a name and password first. Neither
 * branch is `guest`-only, which is why this is not in the group above.
 *
 * No `{token}`: the query string itself (organization, email, role,
 * signature) IS the invite, via `URL::temporarySignedRoute`. The GET route
 * is what the signature is generated against; the POST reuses the identical
 * query string and validates it the same way.
 */
Route::get('invitations/accept', [InvitationController::class, 'show'])->name('invitations.accept');
Route::post('invitations/accept', [InvitationController::class, 'store']);

/*
 * What a video's live preview loads. The preview runs sandboxed, with no
 * session, so neither route can ask for one: the runtime is the same file
 * for everyone, and an image is reached only through a signed, expiring
 * link that the preview of a post in its project hands out.
 */
Route::get('video/runtime/{file}', [VideoRuntimeController::class, 'show'])
    ->where('file', 'runtime\.js|fonts/[A-Za-z]+\.ttf|sounds/[a-z]+\.mp3')
    ->name('video.runtime.show');
Route::get('video/assets/{media}', [VideoAssetController::class, 'show'])
    ->whereNumber('media')
    ->middleware('signed')
    ->name('video.assets.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    /*
     * The bare app entry point: picks whichever project was last visited (a
     * hint only, never re-read as authority - see `SetCurrentProject`) or the
     * first one visible, else sends a projectless user to create one.
     */
    // Named `app.home`, not `home`: `routes/web.php` already owns that name
    // for the marketing site's root.
    Route::get('/', [AppHomeController::class, 'index'])->name('app.home');

    /*
     * Creating a project is the other thing reachable without one already
     * selected. Everything else would have nothing to show.
     */
    Route::get('projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');

    Route::get('organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
    Route::post('organizations', [OrganizationController::class, 'store'])->name('organizations.store');

    /*
     * Everything below belongs to one project, named in the URL rather than
     * carried in session: two tabs pointed at two different projects must
     * never be able to make one save into the other's data. `project.set`
     * (`SetCurrentProject`) resolves and authorizes `{project}` (404, not a
     * silent fallback, if this user cannot see it) before anything below runs.
     */
    Route::prefix('{project:slug}')->middleware('project.set')->group(function (): void {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        /*
         * The organization's projects side by side. Under `{project:slug}`
         * like everything else: the current project is what says which
         * organization this is, and where "back" goes.
         */
        Route::get('organization', [OrganizationDashboardController::class, 'index'])->name('organization.dashboard');

        /*
         * Where one acquisition idea stands, said by the user or by Evie on
         * their behalf: the Dashboard card only ever shows the open ones,
         * so this is the only status the idea's row can move to by hand.
         */
        Route::put('recommendations/{key}/status', [RecommendationStatusController::class, 'update'])
            ->name('recommendations.status');

        /*
         * Everything Eveil noticed while reading, in one feed: competitor
         * mentions on Reddit, missing features, acquisition levers, article
         * ideas. Read, act on, or turn down.
         */
        Route::get('insights', [InsightController::class, 'index'])->name('insights.index');
        Route::post('insights/read', [InsightReadController::class, 'store'])->name('insights.read');
        Route::put('insights/{insight}', [InsightController::class, 'update'])->name('insights.update');

        /*
         * The first ten minutes. Somebody who has just given the address of
         * their product watches it being read, agrees with what was understood,
         * and sees the search start: rather than landing on a dashboard of
         * zeroes with four screens to find in the right order.
         */
        Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding');
        Route::post('onboarding/searches', [OnboardingSearchController::class, 'store'])
            ->name('onboarding.searches');
        Route::post('onboarding/analysis', [OnboardingAnalysisController::class, 'store'])
            ->name('onboarding.analysis');

        /*
         * The persistent chat panel: app-wide, not tied to any one page's
         * props, so it is a plain JSON/SSE endpoint rather than an Inertia
         * render. GET restores the transcript on mount/project switch, POST
         * streams one turn (or resumes a paused one with approval decisions),
         * DELETE is what "clear" sends to start a fresh conversation.
         */
        Route::get('chat', [EvieChatController::class, 'index'])->name('chat.show');
        Route::post('chat', [EvieChatController::class, 'store'])->name('chat.store');
        Route::delete('chat', [EvieChatController::class, 'destroy'])->name('chat.destroy');

        /*
         * The current project is already the `{project:slug}` segment every
         * route in this group sits under, so none of these need to repeat it.
         */
        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::redirect('/', '/app/settings/project');

            Route::get('project', [ProjectController::class, 'edit'])->name('project.edit');
            Route::put('project', [ProjectController::class, 'update'])->name('project.update');
            Route::delete('project', [ProjectController::class, 'destroy'])->name('project.destroy');
            // The project's visual identity library: logo, illustrations,
            // style examples, which generated images draw from.
            Route::get('brand-assets/{asset}', [BrandAssetController::class, 'show'])->whereNumber('asset')->name('brand-assets.show');
            Route::post('brand-assets', [BrandAssetController::class, 'store'])->name('brand-assets.store');
            Route::delete('brand-assets/{asset}', [BrandAssetController::class, 'destroy'])->whereNumber('asset')->name('brand-assets.destroy');
            Route::put('video-preferences', [VideoPreferencesController::class, 'update'])->name('video-preferences.update');

            /*
             * The same danger zone, one size down from `project.destroy`:
             * every company, or every contact, gone at once so discovery can
             * start over without losing the project itself. Two routes, not
             * one, because they are two separate confirmations in the UI -
             * see `settings/Project.vue`.
             */
            Route::delete('companies', [CompanyBulkDeleteController::class, 'destroy'])
                ->name('companies.destroy-all');
            Route::delete('contacts', [ContactBulkDeleteController::class, 'destroy'])
                ->name('contacts.destroy-all');

            Route::put('channels/{channel}', [ChannelController::class, 'update'])->name('channels.update');

            Route::get('autonomy', [AutonomyController::class, 'edit'])->name('autonomy.edit');
            Route::put('autonomy', [AutonomyController::class, 'update'])->name('autonomy.update');

            /*
             * Tokens for `routes/api.php` and the MCP server. Organization-
             * scoped: the organization owns each token, which reaches all of
             * its projects.
             */
            Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
            Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
            Route::delete('api-tokens/{token}', [ApiTokenController::class, 'destroy'])
                ->whereNumber('token')
                ->name('api-tokens.destroy');

            /*
             * Project-scoped, unlike tokens: one client's CRM must never
             * receive another client's leads.
             */
            Route::get('webhooks', [WebhookController::class, 'index'])->name('webhooks.index');
            Route::post('webhooks', [WebhookController::class, 'store'])->name('webhooks.store');
            Route::delete('webhooks/{webhook}', [WebhookController::class, 'destroy'])
                ->whereNumber('webhook')
                ->name('webhooks.destroy');
            Route::post('webhooks/{webhook}/test', [WebhookTestController::class, 'store'])
                ->whereNumber('webhook')
                ->name('webhooks.test');

            /*
             * Every writing-tone box together - see `AiInstructionsController`.
             * Each saves through its own route since a different agent, or a
             * different network, reads each one (`EveilAgent::
             * emailWritingInstructions()` / `postInstructions()`). The
             * literal `emails` segment comes before {platform}.
             */
            Route::get('ai-instructions', [AiInstructionsController::class, 'edit'])
                ->name('ai-instructions.edit');
            Route::put('ai-instructions/emails', [EmailInstructionsController::class, 'update'])
                ->name('ai-instructions.emails.update');
            Route::post('ai-instructions/emails/draft', [EmailVoiceDraftController::class, 'store'])
                ->name('ai-instructions.emails.draft');
            Route::put('ai-instructions/{platform}', [SocialInstructionsController::class, 'update'])
                ->name('ai-instructions.posts.update');

            /*
             * Organization-scoped, same reasoning as mailboxes below: a
             * rename has nothing to do with which project is currently
             * selected, only with which organization owns it.
             */
            Route::get('organization/general', [OrganizationController::class, 'edit'])
                ->name('organization.general.edit');
            Route::put('organization/general', [OrganizationController::class, 'update'])
                ->name('organization.general.update');

            /*
             * Mailboxes belong to the ORGANIZATION, so these sit outside
             * anything project-scoped: one address is often used by two
             * products and never by a third, and which projects may send
             * through it is a grant on the pivot.
             */
            Route::get('mailboxes', [MailboxController::class, 'index'])->name('mailboxes.index');
            Route::post('mailboxes', [MailboxController::class, 'store'])->name('mailboxes.store');
            Route::get('mailboxes/google/connect', [GoogleMailOAuthController::class, 'redirect'])
                ->name('mailboxes.google.connect');
            Route::get('mailboxes/microsoft/connect', [MicrosoftMailOAuthController::class, 'redirect'])
                ->name('mailboxes.microsoft.connect');
            Route::put('mailboxes/{mailbox}', [MailboxController::class, 'update'])->name('mailboxes.update');
            Route::delete('mailboxes/{mailbox}', [MailboxController::class, 'destroy'])->name('mailboxes.destroy');
            Route::post('mailboxes/{mailbox}/test', [MailboxTestController::class, 'store'])
                ->name('mailboxes.test');
            Route::post('mailboxes/{mailbox}/reactivate', [MailboxReactivateController::class, 'store'])
                ->name('mailboxes.reactivate');

            /*
             * LinkedIn, Bluesky and Instagram accounts belong to the ORGANIZATION, same
             * reasoning as mailboxes above: one identity is often posted
             * through by several products and never a third. Each network
             * connects its own way (OAuth for LinkedIn, an app password for
             * Bluesky); granting to projects and disconnecting are shared.
             * The posting cadence lives on each network's queue instead: it
             * is a decision about that queue's rhythm, not the account.
             */
            Route::get('linkedin', [SocialAccountController::class, 'index'])->defaults('platform', 'linkedin')->name('linkedin.index');
            Route::get('linkedin/connect', [LinkedinOAuthController::class, 'redirect'])
                ->name('linkedin.connect');
            /*
             * The SECOND, optional OAuth connection - the Community
             * Management app, per account, only ever reachable once that
             * account already exists.
             */
            Route::get('linkedin/{socialAccount}/stats/connect', [LinkedinStatsOAuthController::class, 'redirect'])
                ->name('linkedin.stats.connect');

            /*
             * No OAuth callback for Bluesky: an app password is checked
             * on submit. X has no account at all: it is posted by hand.
             */
            Route::get('bluesky', [SocialAccountController::class, 'index'])->defaults('platform', 'bluesky')->name('bluesky.index');
            Route::post('bluesky', [SocialAccountController::class, 'store'])->name('bluesky.store');

            Route::get('instagram', [SocialAccountController::class, 'index'])->defaults('platform', 'instagram')->name('instagram.index');
            /*
             * Instagram's second way in: the organization's own Meta app,
             * which takes priority over Composio for an account connected
             * both ways. Each way can be dropped on its own.
             */
            Route::get('instagram/meta/connect', [InstagramOAuthController::class, 'redirect'])
                ->name('instagram.meta.connect');
            Route::delete('instagram/{socialAccount}/connections/{connection}', [InstagramConnectionController::class, 'destroy'])
                ->whereIn('connection', ['meta', 'composio'])
                ->name('instagram.connections.destroy');

            // The organization's own Composio key, every Composio connection's way in.
            Route::get('composio', [ComposioKeyController::class, 'edit'])->name('composio.edit');
            Route::put('composio', [ComposioKeyController::class, 'update'])->name('composio.update');
            Route::delete('composio', [ComposioKeyController::class, 'destroy'])->name('composio.destroy');

            /*
             * Any `ComposioToolkit` connects on Composio's hosted page, then comes
             * back to the one shared `oauth.composio.callback`.
             */
            Route::get('composio/{toolkit}/connect', [ComposioOAuthController::class, 'redirect'])
                ->name('composio.connect');
            // An organization's own OAuth apps: the ad networks' are listed
            // on their page, the Meta app for Instagram on Instagram's.
            Route::get('ad-platforms', [PlatformAppController::class, 'index'])->name('ad-platforms.index');
            Route::put('platform-apps/{platform}', [PlatformAppController::class, 'update'])->name('platform-apps.update')
                ->whereIn('platform', array_column(PlatformAppKind::bringYourOwn(), 'value'));
            Route::delete('platform-apps/{platform}', [PlatformAppController::class, 'destroy'])->name('platform-apps.destroy')
                ->whereIn('platform', array_column(PlatformAppKind::bringYourOwn(), 'value'));

            Route::put('social-accounts/{socialAccount}', [SocialAccountController::class, 'update'])
                ->name('social-accounts.update');
            Route::delete('social-accounts/{socialAccount}', [SocialAccountController::class, 'destroy'])
                ->name('social-accounts.destroy');

            /*
             * Cloud billing. The route exists in both editions (one repo,
             * nothing withheld) but is reachable only through a nav link
             * cloud renders: self-hosted has no Stripe key, so a direct hit
             * here fails at the Stripe call rather than doing anything.
             */
            Route::get('organization/billing', [OrganizationBillingController::class, 'edit'])
                ->name('organization.billing.edit');
            Route::post('organization/billing/checkout', [CheckoutController::class, 'store'])
                ->name('organization.billing.checkout');
            Route::put('organization/billing/auto-topup', [AutoTopUpController::class, 'update'])
                ->name('organization.billing.auto-topup');
            Route::get('organization/billing/portal', [BillingPortalController::class, 'create'])
                ->name('organization.billing.portal');

            /*
             * Off-session charging needs a card on file before the wallet
             * ever crosses the threshold. Stripe-hosted (Checkout in `setup`
             * mode, no line items): the redirect IS the whole flow, nothing
             * to render on our side.
             */
            Route::get('organization/billing/payment-method', [PaymentMethodController::class, 'create'])
                ->name('organization.billing.payment-method.create');

            /*
             * Organization-scoped, same reasoning as mailboxes above: who is
             * on the team has nothing to do with which project is currently
             * selected, only with which organization owns it.
             */
            Route::get('members', [MemberController::class, 'index'])->name('members.index');
            Route::post('members', [MemberController::class, 'store'])->name('members.store');
            Route::put('members/{user}', [MemberController::class, 'update'])->name('members.update');
            Route::delete('members/{user}', [MemberController::class, 'destroy'])->name('members.destroy');

            Route::get('knowledge-base', [ProjectKnowledgeBaseController::class, 'edit'])
                ->name('knowledge-base.edit');
            Route::put('knowledge-base', [ProjectKnowledgeBaseController::class, 'update'])
                ->name('knowledge-base.update');
            /*
             * Answered from onboarding as well as from here, which is why it
             * redirects back rather than to the settings screen.
             */
            Route::put('knowledge-base/answers', [ProjectKnowledgeBaseController::class, 'answer'])
                ->name('knowledge-base.answers');

            /*
             * Embedded in the Knowledge Base screen, not a page of its own.
             * `store` and `retry` both start the deep, tool-calling read
             * (`App\Jobs\ExploreRepo`, priced at `CreditPrice::current
             * ('repo-explorer')`): the frontend confirms the cost before
             * either request is sent.
             */
            Route::post('repositories', [CodeRepositoryController::class, 'store'])
                ->name('repositories.store');
            Route::delete('repositories/{codeRepository}', [CodeRepositoryController::class, 'destroy'])
                ->name('repositories.destroy');
            Route::post('repositories/{codeRepository}/retry', [CodeRepositoryController::class, 'retry'])
                ->name('repositories.retry');
        });

        /*
         * One queue per network, each its own nav item, all on the same
         * `social_posts` rows. A nav item rather than a Settings page: new
         * drafts appear on their own schedule, same reasoning as Targets
         * living outside Settings. LinkedIn and Bluesky drafts are approved
         * and published through the network's API (`approve`); X drafts are
         * posted by hand and their URL pasted back (`publish`).
         *
         * {platform} is a `SocialPlatform` value and {social_post} a number,
         * so the two never read as each other.
         */
        Route::prefix('posts')->name('social.posts.')->group(function (): void {
            Route::get('{platform}', [SocialPostController::class, 'index'])->name('index');
            Route::put('{platform}/cadence', [SocialCadenceController::class, 'update'])->name('cadence');
            Route::post('{platform}/generate', [SocialPostController::class, 'generate'])->name('generate');

            Route::whereNumber('social_post')->group(function (): void {
                Route::put('{social_post}', [SocialPostController::class, 'update'])->name('update');
                Route::post('{social_post}/approve', [SocialPostController::class, 'approve'])->name('approve');
                Route::post('{social_post}/publish', [SocialPostController::class, 'publish'])->name('publish');
                /*
                 * Reject keeps the row (with an optional reason, fed back
                 * into the writer's prompt); destroy is a hard delete. Two
                 * different actions on purpose.
                 */
                Route::post('{social_post}/reject', [SocialPostController::class, 'reject'])->name('reject');
                Route::delete('{social_post}', [SocialPostController::class, 'destroy'])->name('destroy');
                Route::post('{social_post}/promote', [SocialPostController::class, 'promote'])->name('promote');
                /*
                 * A draft keeps every image drawn for it: ask for another,
                 * pick one, and the picked one is what gets published.
                 */
                Route::post('{social_post}/images', [SocialPostImageController::class, 'store'])->name('images.store');
                Route::get('{social_post}/images/{image}', [SocialPostImageController::class, 'show'])->whereNumber('image')->name('images.show');
                Route::put('{social_post}/images/{image}', [SocialPostImageController::class, 'update'])->whereNumber('image')->name('images.update');
                /*
                 * The video that goes out instead of the image, on a network
                 * that takes one: its editor, a new version from what the
                 * user said, the rendered file, and the live preview.
                 */
                Route::get('{social_post}/video', [SocialPostVideoController::class, 'show'])->name('video.show');
                Route::post('{social_post}/video', [SocialPostVideoController::class, 'store'])->name('video.store');
                Route::put('{social_post}/video', [SocialPostVideoController::class, 'update'])->name('video.update');
                Route::get('{social_post}/video/file', [SocialPostVideoFileController::class, 'show'])->name('video.file');
                Route::get('{social_post}/video/preview', [SocialPostVideoPreviewController::class, 'show'])->name('video.preview');
            });
        });

        // Links in emails sent before the queues merged.
        Route::get('linkedin/posts', fn () => to_route('social.posts.index', 'linkedin'));

        /*
         * Ads: Eveil runs them inside one monthly budget per project, spread
         * over the accounts switched on, the agent proposing and code
         * applying (`AdProposals`). A nav item: the
         * decision feed changes every day on its own. {platform} is an
         * `AdPlatform` value; accounts and decisions are numbers looked up
         * after `project.set`, never route-model-bound.
         */
        Route::prefix('ads')->name('ads.')->group(function (): void {
            Route::get('/', [AdController::class, 'index'])->name('index');
            Route::get('connect/{platform}', [AdOAuthController::class, 'redirect'])->name('connect');
            Route::post('reviews', [AdReviewController::class, 'store'])->name('reviews.store');
            Route::put('budget', [AdBudgetController::class, 'update'])->name('budget.update');

            Route::whereNumber(['adAccount', 'adDecision', 'adCreative'])->group(function (): void {
                Route::get('creatives/{adCreative}/image', [AdCreativeImageController::class, 'show'])->name('creatives.image');
                Route::put('accounts/{adAccount}', [AdAccountController::class, 'update'])->name('accounts.update');
                Route::delete('accounts/{adAccount}', [AdAccountController::class, 'destroy'])->name('accounts.destroy');
                Route::put('decisions/{adDecision}', [AdDecisionController::class, 'update'])->name('decisions.update');
            });
        });

        /*
         * SEO: for now the article queue, later more. Nothing publishes on
         * its own: the user copies an article into their own CMS and gives
         * the URL back.
         */
        Route::prefix('seo')->name('seo.')->group(function (): void {
            Route::get('/', [ArticleController::class, 'index'])->name('index');
            /*
             * Literal segments before {article} below, same trap as
             * a post id.
             */
            Route::put('articles/cadence', [ArticleCadenceController::class, 'update'])
                ->name('articles.cadence');
            Route::post('articles/generate', [ArticleController::class, 'generate'])
                ->name('articles.generate');
            Route::put('articles/{article}', [ArticleController::class, 'update'])
                ->name('articles.update');
            Route::post('articles/{article}/publish', [ArticleController::class, 'publish'])
                ->name('articles.publish');
            Route::post('articles/{article}/reject', [ArticleController::class, 'reject'])
                ->name('articles.reject');
            Route::delete('articles/{article}', [ArticleController::class, 'destroy'])
                ->name('articles.destroy');
            Route::post('ideas/dismiss-all', [IdeaController::class, 'dismissAll'])
                ->name('ideas.dismiss-all');
            Route::post('ideas/{idea}/write', [IdeaController::class, 'write'])
                ->name('ideas.write');
            Route::post('ideas/{idea}/dismiss', [IdeaController::class, 'dismiss'])
                ->name('ideas.dismiss');
        });

        /*
         * The queue every drafted reply lands in - one page, since there is
         * no account to manage separately (Reddit is currently blocking new
         * OAuth app registration, so this feature has no account at all).
         * Nothing posts on its own: the user copies the body and posts it
         * on reddit.com themselves.
         */
        Route::prefix('reddit')->name('reddit.')->group(function (): void {
            Route::get('replies', [RedditReplyController::class, 'index'])->name('replies.index');
            /*
             * Literal segment before {reddit_reply} below, same trap as
             * a post id.
             */
            Route::put('replies/cadence', [RedditCadenceController::class, 'update'])
                ->name('replies.cadence');
            Route::post('replies/scan', [RedditReplyController::class, 'scan'])
                ->name('replies.scan');
            Route::delete('replies/thread', [RedditReplyController::class, 'destroyThread'])
                ->name('replies.destroyThread');
            Route::post('replies/manual', [RedditReplyController::class, 'manual'])
                ->name('replies.manual');
            Route::post('replies/{reddit_reply}/approve', [RedditReplyController::class, 'approve'])
                ->name('replies.approve');
            Route::post('replies/{reddit_reply}/reject', [RedditReplyController::class, 'reject'])
                ->name('replies.reject');
            Route::delete('replies/{reddit_reply}', [RedditReplyController::class, 'destroy'])
                ->name('replies.destroy');
            Route::post('replies/{reddit_reply}/promote', [RedditReplyController::class, 'promote'])
                ->name('replies.promote');
        });

        /*
         * The launch checklist: venues the product gets posted to by hand
         * (launch platforms, directories, communities), their copy and the
         * URL of every post. Rows are project-scoped, so ids are looked up
         * in the controllers, never bound.
         */
        Route::prefix('launch')->name('launch.')->group(function (): void {
            Route::get('/', [LaunchController::class, 'index'])->name('index');
            Route::put('tags', [LaunchTagsController::class, 'update'])->name('tags.update');
            Route::post('kit', [LaunchKitController::class, 'store'])->name('kit.store');
            Route::post('venues', [LaunchVenueController::class, 'store'])->name('venues.store');
            Route::delete('items/{launch_item}/venue', [LaunchVenueController::class, 'destroy'])->name('venues.destroy');
            Route::patch('items/{launch_item}', [LaunchItemController::class, 'update'])->name('items.update');
            Route::post('items/{launch_item}/draft', [LaunchDraftController::class, 'store'])->name('items.draft');
            Route::post('items/{launch_item}/submissions', [LaunchSubmissionController::class, 'store'])->name('items.submissions.store');
        });

        /*
         * Not under settings: who the search goes after is read and corrected
         * before every run, and the runs themselves land beside it. Settings is
         * for what you set once.
         */
        /*
         * Targets. The profiles ARE the navigation of this section: each one
         * has its own page and its own searches, so every route under it
         * shares the list and the state of a running derivation.
         */
        Route::middleware('targets.share')->group(function (): void {
            Route::post('targets/derive', [TargetProfileDerivationController::class, 'store'])
                ->name('targets.derive');
            Route::get('targets/{target}/searches', [DiscoveryRunController::class, 'index'])
                ->name('targets.searches');
            Route::resource('targets', TargetProfileController::class)
                ->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
            Route::post('targets/{target}/activation', [TargetProfileActivationController::class, 'store'])
                ->name('targets.activation');
            Route::post('targets/{target}/subreddits', [TargetProfileSubredditsController::class, 'store'])
                ->name('targets.subreddits');
            Route::post('targets/{target}/subreddit', [TargetProfileSubredditController::class, 'store'])
                ->name('targets.subreddit.store');
            Route::delete('targets/{target}/subreddit/{subreddit}', [TargetProfileSubredditController::class, 'destroy'])
                ->name('targets.subreddit.destroy');

            /*
             * One flag stops a run and one dispatch replays a single node,
             * which is why neither needs more than a POST.
             */
            Route::post('discovery-runs/{discovery_run}/cancel', [DiscoveryRunCancellationController::class, 'store'])
                ->name('discovery-runs.cancel');
            Route::post('discovery-tasks/{discovery_task}/replay', [DiscoveryTaskReplayController::class, 'store'])
                ->name('discovery-tasks.replay');
            Route::resource('discovery-runs', DiscoveryRunController::class)
                ->only(['show', 'store']);
        });

        /*
         * What those searches came back with. Saying where a company stands
         * keeps the row: deleting it would only mean the next run finds the
         * company again, and four of the statuses exist precisely so it is
         * never written to.
         */
        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::put('companies/{company}/status', [CompanyStatusController::class, 'update'])
            ->name('companies.status');

        /*
         * The account-level timeline: free text typed by hand, never sent
         * anywhere. Same reasoning as `contacts/{contact}/notes` below.
         */
        Route::post('companies/{company}/notes', [CompanyNoteController::class, 'store'])
            ->name('companies.notes.store');
        Route::delete('companies/{company}/notes/{note}', [CompanyNoteController::class, 'destroy'])
            ->name('companies.notes.destroy');

        Route::get('companies/{company}', [CompanyController::class, 'show'])->name('companies.show');

        /*
         * A lead somebody already had. A button on Companies, never a section
         * of its own: pasting links is one way companies arrive, not a place
         * you go. Same reasoning as `contacts/import` below.
         */
        Route::post('companies/links', [DiscoveryLinkController::class, 'store'])
            ->name('companies.links.store');

        /*
         * A client the user already had before any search ran. Emails or
         * websites, marked `client` on arrival so a later discovery run never
         * writes the row `new` in the first place.
         */
        Route::post('companies/known-clients', [KnownClientController::class, 'store'])
            ->name('companies.known-clients.store');

        /*
         * And the people at them. One search covers one company, or every kept
         * company nobody has looked at yet: clicking forty times is work the
         * app should be doing.
         */
        Route::get('contacts', [ContactController::class, 'index'])->name('contacts.index');
        Route::post('contacts/search', [ContactSearchController::class, 'store'])->name('contacts.search');
        Route::put('contacts/{contact}/status', [ContactStatusController::class, 'update'])
            ->name('contacts.status');

        /*
         * The timeline: free text typed by hand, never sent anywhere. The
         * contact sheet and the inbox's side panel both write here, so
         * either one adding a note is instantly the other's history too.
         */
        Route::post('contacts/{contact}/notes', [LeadNoteController::class, 'store'])
            ->name('contacts.notes.store');
        Route::delete('contacts/{contact}/notes/{note}', [LeadNoteController::class, 'destroy'])
            ->name('contacts.notes.destroy');

        /*
         * One person's whole history. Where the address came from, which
         * sequences they are in, every mail either way. Registered after the
         * literal segments above so `contacts/import` is never read as an id.
         */
        Route::get('contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');

        /*
         * What gets written to them. The agent writes the sequence from the
         * product and the segment; the editor is where it gets corrected, and
         * composing one by hand is the escape hatch rather than the front door.
         */
        Route::post('campaigns/generate', [CampaignGenerationController::class, 'store'])
            ->name('campaigns.generate');
        /*
         * The segments with nothing written for them. What is missing never
         * appears on a list of what exists, so it takes a button of its own.
         */
        Route::post('campaigns/generate/missing', [CampaignGenerationController::class, 'missing'])
            ->name('campaigns.generate.missing');
        Route::put('campaigns/{campaign}/step-order', [CampaignStepOrderController::class, 'update'])
            ->name('campaigns.step-order');
        /*
         * The one switch that makes mail leave, thrown from the list as much as
         * from the campaign, so it is not part of the campaign's own form.
         */
        Route::put('campaigns/{campaign}/status', [CampaignStatusController::class, 'update'])
            ->name('campaigns.status');
        /*
         * The same enrolment the switch performs, on demand: people approved
         * after a campaign started are otherwise waiting on a scheduled tick
         * that a supervised project never gets.
         */
        Route::post('campaigns/{campaign}/enrol', [CampaignEnrolmentController::class, 'store'])
            ->name('campaigns.enrol');
        Route::resource('campaigns.steps', CampaignStepController::class)
            ->only(['store', 'update', 'destroy'])
            ->shallow(false);
        /*
         * A step's mail is one variant among possibly several: this is the
         * A/B test itself, a second wording added under the same step.
         */
        Route::resource('campaigns.steps.variants', StepVariantController::class)
            ->only(['store', 'update', 'destroy'])
            ->shallow(false);
        /*
         * The agent writes the second wording; the CRUD route above is the
         * escape hatch for editing or replacing it by hand afterwards.
         */
        Route::post('campaigns/{campaign}/steps/{step}/variants/generate', [StepVariantGenerationController::class, 'store'])
            ->name('campaigns.steps.variants.generate');
        /*
         * Rewriting one existing version per an instruction, rather than
         * adding another one to A/B test against it.
         */
        Route::post('campaigns/{campaign}/steps/{step}/variants/{variant}/regenerate', [StepVariantGenerationController::class, 'regenerate'])
            ->name('campaigns.steps.variants.regenerate');
        /*
         * The second page of one campaign, the way a target profile has its
         * searches: the mails and the run are read at different moments, and
         * one screen carrying both means scrolling past the run to edit a mail.
         */
        Route::get('campaigns/{campaign}/delivery', [CampaignController::class, 'delivery'])
            ->name('campaigns.delivery');
        Route::put('campaigns/decisions/{outreachDecision}', [OutreachDecisionController::class, 'update'])
            ->whereNumber('outreachDecision')
            ->name('campaigns.decisions.update');
        Route::put('review-schedule', [ReviewScheduleController::class, 'update'])->name('review-schedule.update');
        Route::resource('campaigns', CampaignController::class)
            ->only(['index', 'store', 'show', 'update', 'destroy']);

        /*
         * Who answered, filed one folder per status plus `sent` - see
         * `InboxController`. Only real conversations reach any folder but
         * `sent`: a lead that was written to and said nothing is a sequence
         * still running, not an inbox entry. Answering by hand stops the
         * sequence: somebody being written to by a person must not also get
         * the queued follow-up.
         *
         * `{folder?}` is a route segment rather than a query param on
         * purpose: a param a pagination link can silently drop switches the
         * screen back to the default folder mid-click, which is exactly the
         * bug a segment makes impossible.
         */
        Route::get('inbox/{folder?}', [InboxController::class, 'index'])->name('inbox');
        Route::post('inbox/{conversation}/reply', [ConversationReplyController::class, 'store'])
            ->name('inbox.reply');
        Route::put('inbox/{conversation}/attention', [ConversationAttentionController::class, 'update'])
            ->name('inbox.attention');

        /*
         * A list somebody already had. A button on Leads, never a section of
         * its own: importing is one way leads arrive, not a place you go.
         */
        Route::get('contacts/import/template', [LeadImportController::class, 'show'])
            ->name('contacts.template');
        Route::post('contacts/import', [LeadImportController::class, 'store'])->name('contacts.import');

        /*
         * The go-ahead on a company, which is what lets the people found there
         * enter a sequence. Taken in batches because that is how the list is
         * worked through.
         */
        Route::put('companies/approval', [CompanyApprovalController::class, 'update'])
            ->name('companies.approval');

        /*
         * Where several companies stand, taken in one go from the bulk
         * toolbar - same reasoning as `companies/approval` above.
         */
        Route::put('companies/status', [CompanyBulkStatusController::class, 'update'])
            ->name('companies.status.bulk');
    });

    /*
     * Every OAuth redirect_uri, grouped under one reserved top-level segment
     * rather than one per provider: each is registered as a fixed URL on the
     * provider's side, so none can carry a `{project:slug}` segment - that
     * would make it a different URL per project, and a provider only
     * whitelists one static value. Which organization/account/project a
     * callback belongs to travels through the session instead (set by each
     * `redirect()`, itself still reached from inside a project).
     */
    Route::prefix('oauth')->name('oauth.')->group(function (): void {
        Route::get('linkedin/callback', [LinkedinOAuthController::class, 'callback'])
            ->name('linkedin.callback');
        Route::get('linkedin/stats/callback', [LinkedinStatsOAuthController::class, 'callback'])
            ->name('linkedin.stats.callback');
        Route::get('ads/{platform}/callback', [AdOAuthController::class, 'callback'])
            ->name('ads.callback');
        Route::get('composio/callback', [ComposioOAuthController::class, 'callback'])
            ->name('composio.callback');
        Route::get('instagram/callback', [InstagramOAuthController::class, 'callback'])
            ->name('instagram.callback');
        // Open to a guest: signing in with Google comes back here too.
        // Connecting a mailbox still needs a signed-in user.
        Route::get('google/callback', [GoogleMailOAuthController::class, 'callback'])
            ->withoutMiddleware(['auth', 'verified'])
            ->name('google.callback');
        // Open to a guest: the Microsoft 365 admin approving Eveil for an
        // organization lands here too. Connecting still needs a signed-in user.
        Route::get('microsoft/callback', [MicrosoftMailOAuthController::class, 'callback'])
            ->withoutMiddleware(['auth', 'verified'])
            ->name('microsoft.callback');
    });

    /*
     * App settings: instance scope. One install, one operator, never granted through an
     * organization. Outside `{project:slug}` on purpose: which model an agent
     * runs on has nothing to do with whichever project is selected.
     */
    Route::prefix('app-settings')->name('app-settings.')->middleware('can:manage-app-settings')->group(function (): void {
        Route::redirect('/', '/app/app-settings/provider');

        Route::get('provider', [ProviderController::class, 'edit'])->name('provider.edit');
        Route::put('provider', [ProviderController::class, 'update'])->name('provider.update');
        Route::delete('provider/{provider}/{index}', [ProviderController::class, 'destroy'])->name('provider.destroy');
        Route::post('provider/{provider}/test', [ProviderTestController::class, 'store'])->name('provider.test');

        Route::get('google', [GoogleMailCredentialsController::class, 'edit'])->name('google.edit');
        Route::put('google', [GoogleMailCredentialsController::class, 'update'])->name('google.update');
        Route::delete('google', [GoogleMailCredentialsController::class, 'destroy'])->name('google.destroy');

        Route::get('microsoft', [MicrosoftMailCredentialsController::class, 'edit'])->name('microsoft.edit');
        Route::put('microsoft', [MicrosoftMailCredentialsController::class, 'update'])->name('microsoft.update');
        Route::delete('microsoft', [MicrosoftMailCredentialsController::class, 'destroy'])->name('microsoft.destroy');

        Route::get('linkedin', [LinkedinCredentialsController::class, 'edit'])->name('linkedin.edit');
        Route::put('linkedin', [LinkedinCredentialsController::class, 'update'])->name('linkedin.update');
        Route::delete('linkedin', [LinkedinCredentialsController::class, 'destroy'])->name('linkedin.destroy');
        Route::put('linkedin/stats', [LinkedinStatsCredentialsController::class, 'update'])
            ->name('linkedin.stats.update');
        Route::delete('linkedin/stats', [LinkedinStatsCredentialsController::class, 'destroy'])
            ->name('linkedin.stats.destroy');

        Route::get('agents', [AgentController::class, 'index'])->name('agents.index');
        /*
         * Before `agents/{agent}`, or the word `provider` would be read as an
         * agent slug and 404.
         */
        Route::put('agents/provider', [AgentController::class, 'switchProvider'])
            ->name('agents.provider');
        Route::put('agents', [AgentController::class, 'updateMany'])->name('agents.update-many');
        Route::put('agents/{agent}', [AgentController::class, 'update'])->name('agents.update');
        Route::delete('agents/{agent}', [AgentController::class, 'destroy'])->name('agents.destroy');
        Route::post('agents/{agent}/credit-price', [CreditPriceController::class, 'store'])->name('agents.credit-price');

        Route::get('limits', [LimitController::class, 'edit'])->name('limits.edit');
        Route::put('limits', [LimitController::class, 'update'])->name('limits.update');

        Route::get('sending', [SendingController::class, 'edit'])->name('sending.edit');
        Route::put('sending', [SendingController::class, 'update'])->name('sending.update');

        Route::get('hosts', [KnownHostController::class, 'index'])->name('hosts.index');
        Route::put('hosts/{known_host}', [KnownHostController::class, 'update'])->name('hosts.update');

        // Cloud only in practice (`billing.*` is never read on self-hosted),
        // but not edition-gated at the route: `.ai/rules/controllers.md`'s
        // "404 for access, not a feature that doesn't apply here" - the nav
        // tab hides itself off `edition` instead.
        Route::get('billing', [BillingController::class, 'edit'])->name('billing.edit');
        Route::put('billing', [BillingController::class, 'update'])->name('billing.update');

        Route::get('email-examples', [EmailExampleController::class, 'index'])->name('email-examples.index');
        Route::post('email-examples', [EmailExampleController::class, 'store'])->name('email-examples.store');
        Route::delete('email-examples/{emailExample}', [EmailExampleController::class, 'destroy'])
            ->name('email-examples.destroy');
        Route::put('email-examples/thresholds', [EmailExampleThresholdController::class, 'update'])
            ->name('email-examples.thresholds');

        Route::get('social-post-examples', [SocialPostExampleController::class, 'index'])
            ->name('social-post-examples.index');
        Route::post('social-post-examples', [SocialPostExampleController::class, 'store'])
            ->name('social-post-examples.store');
        Route::delete('social-post-examples/{socialPostExample}', [SocialPostExampleController::class, 'destroy'])
            ->name('social-post-examples.destroy');
        Route::put('social-post-examples/threshold/{platform}', [SocialExampleThresholdController::class, 'update'])
            ->name('social-post-examples.threshold');

        Route::get('reddit-reply-examples', [RedditReplyExampleController::class, 'index'])
            ->name('reddit-reply-examples.index');
        Route::post('reddit-reply-examples', [RedditReplyExampleController::class, 'store'])
            ->name('reddit-reply-examples.store');
        Route::delete('reddit-reply-examples/{redditReplyExample}', [RedditReplyExampleController::class, 'destroy'])
            ->name('reddit-reply-examples.destroy');
        Route::put('reddit-reply-examples/threshold', [RedditReplyExampleThresholdController::class, 'update'])
            ->name('reddit-reply-examples.threshold');
        Route::put('reddit-reply-examples/harvest', [RedditReplyExampleHarvestController::class, 'update'])
            ->name('reddit-reply-examples.harvest');
    });

    /*
     * Account management. The forms post to Fortify's own update routes, so
     * most of these only need to render a page. Deliberately outside
     * `{project:slug}`: somebody with no project still has an account.
     */
    Route::prefix('account')->name('account.')->group(function (): void {
        Route::redirect('/', '/app/account/profile');

        Route::inertia('profile', 'account/Profile')->name('profile');
        Route::inertia('password', 'account/Password')->name('password');
        Route::get('two-factor', [TwoFactorController::class, 'edit'])->name('two-factor');
        Route::get('assistants', [ConnectedAssistantController::class, 'index'])->name('assistants.index');
        Route::delete('assistants/{client}', [ConnectedAssistantController::class, 'destroy'])
            ->whereUuid('client')
            ->name('assistants.destroy');
        Route::inertia('delete', 'account/Delete')->name('delete');

        Route::delete('/', [AccountDeletionController::class, 'destroy'])->name('destroy');
    });
});
