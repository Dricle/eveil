<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3'
import type { DropdownMenuItem, NavigationMenuItem } from '@nuxt/ui'
import { computed, ref, watch } from 'vue'
import AppLogo from '@/components/AppLogo.vue'
import ChatPanel from '@/components/chat/ChatPanel.vue'
import ChatToggleButton from '@/components/chat/ChatToggleButton.vue'
import { chatOpen } from '@/composables/useChatPanel'
import { PLATFORM_LABEL } from '@/lib/social'
import { host, relativeUrl } from '@/lib/utils'
import { switchProjectUrl } from '@/lib/switchProjectUrl'
import { dashboard, inbox, logout } from '@/routes'
import adRoutes from '@/routes/ads'
import campaigns from '@/routes/campaigns'
import companies from '@/routes/companies'
import insightRoutes from '@/routes/insights'
import launchRoutes from '@/routes/launch'
import redditReplies from '@/routes/reddit/replies'
import seo from '@/routes/seo'
import socialPosts from '@/routes/social/posts'
import { profile } from '@/routes/account'
import appSettings from '@/routes/app-settings/provider'
import { create as createProject } from '@/routes/projects'
import { create as createOrganization } from '@/routes/organizations'
import mailboxes from '@/routes/settings/mailboxes'
import organizationBilling from '@/routes/settings/organization/billing'
import { dashboard as organizationDashboard } from '@/routes/organization'
import organizationGeneral from '@/routes/settings/organization/general'
import projectSettings from '@/routes/settings/project'
import targets from '@/routes/targets'

const page = usePage()

const open = ref(true)

// Below `lg` the sidebar is a slide-over: picking a page has to close it, or
// the page just chosen stays hidden behind it.
watch(() => page.url, () => {
    if (window.matchMedia('(max-width: 1023px)').matches) {
        open.value = false
    }
})

// `chatOpen` itself lives in `useChatPanel` (a module-scoped singleton, not a
// local ref): a page outside this layout - the Dashboard's "Discuss with
// Evie" button - opens the panel and queues a message without reaching into
// `ChatPanel`'s own chat instance. AppLayout is still a single persistent
// instance across navigations (the layout-stack migration), so nothing here
// needed to change for that reason.

// AppServiceProvider forces an absolute root URL for the whole app in prod
// (needed so a password-reset email doesn't link to plain http), and
// Wayfinder bakes that into every generated `xxx.url()` call at build time -
// so these return absolute URLs in prod but relative ones in local dev.
// `page.url` from Inertia is always relative. Nuxt UI's own built-in
// active-link detection compares the two directly and would silently never
// match in prod, so every item needs its href's origin stripped before
// comparing - a plain `to`+`exact` pair on the item is not enough here.
// The same absolute-URL mismatch also makes Nuxt UI's `ULink` treat every
// nav item as an external link in prod (skipping Inertia's SPA visit
// entirely) unless the `to` itself is relativised too - see every `to:`
// below.
function isCurrent (path: string): boolean {
    return page.url.startsWith(relativeUrl(path))
}

// Muted counts for Targets/Leads, a filled pill for Inbox: the same
// distinction the design draws between "here is how many" and "these are
// waiting on you". Absent entirely while no project is selected, or while a
// count is zero - a "0" badge on every item on first load reads as broken,
// not as empty.
const navCounts = computed(() => page.props.navCounts)

// Every item below needs a project to link into, so there is nothing to show
// until one is selected (the create-project and account/app-settings screens
// render this layout too, with `currentProject` null).
// The organization overview still sits under a project's URL (that is what
// names the organization), but everything on screen is org-wide.
const onOverview = computed(() => page.component === 'OrganizationDashboard')

const items = computed<NavigationMenuItem[]>(() => {
    const project = page.props.currentProject

    if (project === null) {
        return []
    }

    // "All projects" is a scope, not a section of one project: Targets, Leads
    // or Inbox would silently mean the project in the URL, so the sidebar
    // only offers what belongs to the organization.
    if (onOverview.value) {
        return [
            {
                label: 'All projects',
                icon: 'i-lucide-layout-grid',
                to: relativeUrl(organizationDashboard.url({ project: project.slug })),
                active: true
            },
            {
                label: 'Organization settings',
                icon: 'i-lucide-settings',
                to: relativeUrl(organizationGeneral.edit.url({ project: project.slug }))
            }
        ]
    }

    return [
        {
            label: 'Dashboard',
            icon: 'i-lucide-house',
            to: relativeUrl(dashboard.url({ project: project.slug })),
            active: page.url === relativeUrl(dashboard.url({ project: project.slug }))
        },
        {
            label: 'Insights',
            icon: 'i-lucide-radar',
            to: relativeUrl(insightRoutes.index.url({ project: project.slug })),
            active: isCurrent(insightRoutes.index.url({ project: project.slug })),
            badge: navCounts.value?.insights
                ? { label: navCounts.value.insights, color: 'primary', variant: 'solid' }
                : undefined
        },
        { label: 'Email', type: 'label' },
        {
            label: 'Targets',
            icon: 'i-lucide-crosshair',
            to: relativeUrl(targets.index.url({ project: project.slug })),
            active: isCurrent(targets.index.url({ project: project.slug })) || page.url.startsWith(`/app/${project.slug}/discovery-runs`),
            badge: navCounts.value?.targets
                ? { label: navCounts.value.targets, color: 'neutral', variant: 'ghost' }
                : undefined
        },
        {
            label: 'Leads',
            icon: 'i-lucide-building-2',
            to: relativeUrl(companies.index.url({ project: project.slug })),
            active: isCurrent(companies.index.url({ project: project.slug })),
            badge: navCounts.value?.leads
                ? { label: navCounts.value.leads, color: 'neutral', variant: 'ghost' }
                : undefined
        },
        {
            label: 'Campaigns',
            icon: 'i-lucide-send',
            to: relativeUrl(campaigns.index.url({ project: project.slug })),
            active: isCurrent(campaigns.index.url({ project: project.slug }))
        },
        {
            label: 'Inbox',
            icon: 'i-lucide-inbox',
            to: relativeUrl(inbox.url({ project: project.slug })),
            active: isCurrent(inbox.url({ project: project.slug })),
            badge: navCounts.value?.inbox
                ? { label: navCounts.value.inbox, color: 'primary', variant: 'solid' }
                : undefined
        },

        { label: 'Channels', type: 'label' },

        // One entry per network, so a first-time user sees at a glance where
        // Eveil posts. All of them open the same queue page.
        ...(['linkedin', 'x', 'bluesky', 'instagram'] as const).map(platform => ({
            label: PLATFORM_LABEL[platform],
            icon: { linkedin: 'line-md:linkedin', x: 'line-md:twitter-x', bluesky: 'line-md:bluesky', instagram: 'line-md:instagram' }[platform],
            to: relativeUrl(socialPosts.index.url({ project: project.slug, platform })),
            active: page.url.startsWith(`/app/${project.slug}/posts/${platform}`),
            badge: navCounts.value?.[platform]
                ? { label: navCounts.value[platform], color: 'primary' as const, variant: 'solid' as const }
                : undefined
        })),

        {
            label: 'Reddit',
            icon: 'line-md:reddit',
            to: relativeUrl(redditReplies.index.url({ project: project.slug })),
            active: page.url.startsWith(`/app/${project.slug}/reddit`),
            badge: navCounts.value?.reddit
                ? { label: navCounts.value.reddit, color: 'primary', variant: 'solid' }
                : undefined
        },

        {
            label: 'SEO',
            icon: 'i-lucide-file-text',
            to: relativeUrl(seo.index.url({ project: project.slug })),
            active: page.url.startsWith(`/app/${project.slug}/seo`),
            badge: navCounts.value?.seo
                ? { label: navCounts.value.seo, color: 'primary', variant: 'solid' }
                : undefined
        },

        {
            label: 'Launch',
            icon: 'i-lucide-rocket',
            to: relativeUrl(launchRoutes.index.url({ project: project.slug })),
            active: page.url.startsWith(`/app/${project.slug}/launch`),
            badge: navCounts.value?.launch
                ? { label: navCounts.value.launch, color: 'neutral', variant: 'ghost' }
                : undefined
        },

        {
            label: 'Ads',
            icon: 'i-lucide-megaphone',
            to: relativeUrl(adRoutes.index.url({ project: project.slug })),
            active: page.url.startsWith(`/app/${project.slug}/ads`),
            badge: navCounts.value?.ads
                ? { label: navCounts.value.ads, color: 'primary', variant: 'solid' }
                : undefined
        },

        { label: 'Setup', type: 'label' },

        {
            label: 'Settings',
            icon: 'i-lucide-settings',
            to: relativeUrl(projectSettings.edit.url({ project: project.slug })),
            // Broad on purpose: mailboxes, billing, members and other settings
            // pages all live under this one prefix, not just the project-edit page.
            active: page.url.startsWith(`/app/${project.slug}/settings`)
        }
    ]
})

// The phone bar carries what gets done away from a desk: see what happened,
// clear what waits, answer. Everything else is behind "Menu".
const bottomBar = computed(() => {
    const project = page.props.currentProject

    if (project === null) {
        return []
    }

    const home = relativeUrl(dashboard.url({ project: project.slug }))
    const replies = relativeUrl(inbox.url({ project: project.slug }))

    return [
        { label: 'Home', icon: 'i-lucide-house', to: home, active: page.url === home },
        { label: 'To review', icon: 'i-lucide-list-checks', to: `${home}#review`, active: page.url === `${home}#review` },
        { label: 'Inbox', icon: 'i-lucide-inbox', to: replies, active: page.url.startsWith(replies), count: navCounts.value?.inbox }
    ]
})

// The full banner for a broken mailbox lives on the dashboard only: the pill
// in the top bar already says it everywhere else, and a banner on every screen
// pushed the actual page below the fold.
const brokenAlerts = computed(() => page.component === 'Dashboard' ? page.props.setup?.broken ?? [] : [])

// The project list is the switcher, not a nav entry: every screen below the
// dashboard belongs to one project, so choosing it is context, not navigation.
// Two dropdowns, not one: an organization and a project are different kinds
// of choice, and the header reads left to right as org / project / section.
const currentOrganizationId = computed(() => page.props.currentProject?.organization_id ?? null)

const currentOrganization = computed(() =>
    page.props.organizations.find(organization => organization.id === currentOrganizationId.value) ?? null)

const currentOrgProjects = computed(() =>
    page.props.projects.filter(project => project.organization_id === currentOrganizationId.value))

function firstProjectOf (organizationId: number) {
    return page.props.projects.find(project => project.organization_id === organizationId)
}

// Picking another organization has no "just switch context" route of its
// own: it lands on whichever of its projects sorts first, or on creating one
// when it has none yet. Picking a project in the SAME organization only ever
// does the latter. Each row carries its own avatar initial and meta line
// (`item-leading` / item `description`), rather than the plain icon+label a
// bare `DropdownMenuItem` gives you, to read the way the design has it.
const orgMenu = computed<DropdownMenuItem[][]>(() => [
    page.props.organizations.map((organization) => {
        const isCurrent = organization.id === currentOrganizationId.value
        const project = firstProjectOf(organization.id)
        const count = page.props.projects.filter(p => p.organization_id === organization.id).length

        return {
            label: organization.name,
            description: `${count} project${count === 1 ? '' : 's'}`,
            initial: organization.name.charAt(0).toUpperCase(),
            current: isCurrent,
            class: isCurrent ? 'bg-primary/10' : '',
            to: (!isCurrent && !project) ? relativeUrl(createProject.url({ query: { organization_id: organization.id } })) : undefined,
            onSelect: (!isCurrent && project) ? () => router.visit(switchProjectUrl(project.slug)) : undefined
        }
    }),
    [
        {
            label: 'New organization',
            icon: 'i-lucide-plus',
            to: relativeUrl(createOrganization.url())
        }
    ]
])

const projectMenu = computed<DropdownMenuItem[][]>(() => [
    ...(currentOrgProjects.value.length > 1 && page.props.currentProject
        ? [[{
                label: 'All projects',
                description: `${currentOrgProjects.value.length} projects side by side`,
                icon: 'i-lucide-layout-grid',
                current: onOverview.value,
                class: onOverview.value ? 'bg-primary/10' : '',
                to: relativeUrl(organizationDashboard.url({ project: page.props.currentProject.slug }))
            }]]
        : []),
    currentOrgProjects.value.map((project) => {
        const isCurrent = !onOverview.value && project.id === page.props.currentProject?.id

        return {
            label: project.name,
            description: project.analyzed ? host(project.url) : undefined,
            initial: project.name.charAt(0).toUpperCase(),
            current: isCurrent,
            analyzing: !project.analyzed,
            class: isCurrent ? 'bg-primary/10' : '',
            onSelect: () => router.visit(switchProjectUrl(project.slug))
        }
    }),
    [
        {
            label: 'New project',
            icon: 'i-lucide-plus',
            // `projects.store` sits outside `{project:slug}`, so the server
            // cannot tell which organization is current: name it explicitly.
            to: relativeUrl(createProject.url(currentOrganizationId.value
                ? { query: { organization_id: currentOrganizationId.value } }
                : undefined))
        }
    ]
])

// The header's breadcrumb tail, so the org / project switcher reads all the
// way out to where you are: "org / project / Targets", the way the design
// has it, rather than stopping at the project.
const currentSectionLabel = computed(() => items.value.find(item => item.active)?.label ?? null)

// App settings are a scope of their own, whoever runs the install and never
// somebody granted access through an organization, so the entry only exists
// for them and hangs off the user menu rather than the project nav. "Settings"
// in the sidebar is the current project's; this one is the whole app's.
const userMenu = computed<DropdownMenuItem[][]>(() => [
    [
        { label: 'Account', icon: 'i-lucide-user', to: relativeUrl(profile.url()) },
        ...(page.props.auth.user.is_super_admin
            ? [{ label: 'App settings', icon: 'i-lucide-server-cog', to: relativeUrl(appSettings.edit.url()) }]
            : []),
        {
            label: 'Log out',
            icon: 'i-lucide-log-out',
            onSelect: () => router.post(logout.url())
        }
    ]
])
</script>

<template>
    <!-- h-screen rather than the docs' flex-1: this layout IS the page frame,
         there is no outer flex parent to grow inside of. -->
    <div class="flex h-dvh w-full">
        <USidebar
            v-model:open="open"
            collapsible="icon"
            :ui="{ footer: 'flex-col items-stretch', container: 'h-full bg-muted dark:bg-[oklch(14.2%_0.005_229)]' }"
        >
            <template #header>
                <!-- The mark, not a switcher: an organization and a project
                     are chosen in the header now, breadcrumb-style, so the
                     sidebar opens on the one thing that never changes. -->
                <div class="flex items-center gap-2 overflow-hidden px-1.5 py-1">
                    <AppLogo class="size-[22px] shrink-0" />
                    <span
                        v-if="open"
                        class="truncate text-[15px] font-semibold text-highlighted"
                    >Eveil</span>
                </div>
            </template>

            <UNavigationMenu
                :items="items"
                orientation="vertical"
                :ui="{ link: 'p-1.5 overflow-hidden' }"
            />

            <template #footer>
                <!-- Follows the system until somebody picks otherwise. The
                     collapsed sidebar has no room for the select. -->
                <UColorModeSelect
                    v-if="open"
                    class="w-full"
                    aria-label="Theme"
                />
                <UColorModeButton v-else />

                <UDropdownMenu
                    :items="userMenu"
                    class="w-full"
                >
                    <UButton
                        :label="page.props.auth.user.name"
                        icon="i-lucide-user"
                        color="neutral"
                        variant="ghost"
                        block
                        class="justify-start overflow-hidden"
                    />
                </UDropdownMenu>
            </template>
        </USidebar>

        <div class="flex min-w-0 flex-1 flex-col overflow-hidden bg-default">
            <div
                class="flex h-[52px] shrink-0 items-center gap-1 border-b border-default px-2 md:px-4"
            >
                <UButton
                    :class="{ 'max-md:hidden': bottomBar.length }"
                    icon="i-lucide-panel-left"
                    color="neutral"
                    variant="ghost"
                    aria-label="Toggle sidebar"
                    @click="open = !open"
                />

                <!-- The org / project switcher, breadcrumb-style: two
                     dropdowns and a trailing section label, so a screen
                     always reads "where you are, all the way out". -->
                <div class="flex min-w-0 flex-1 items-center gap-0.5 text-[13.5px]">
                    <UDropdownMenu
                        :items="orgMenu"
                        :ui="{ content: 'w-72' }"
                    >
                        <UButton
                            color="neutral"
                            variant="ghost"
                            size="sm"
                            trailing-icon="i-lucide-chevron-down"
                            class="max-w-48 min-w-0 gap-1.5 font-medium text-muted max-sm:shrink-0"
                            :ui="{ trailingIcon: 'size-3 opacity-50', label: 'truncate' }"
                        >
                            <span class="grid size-[18px] shrink-0 place-items-center rounded-[5px] bg-accented text-[9.5px] font-semibold text-toned">
                                {{ currentOrganization?.name.charAt(0).toUpperCase() }}
                            </span>
                            <span class="truncate max-sm:sr-only">{{ currentOrganization?.name ?? 'No organization' }}</span>
                        </UButton>

                        <template #item-leading="{ item }">
                            <span
                                class="grid size-6 shrink-0 place-items-center rounded-md text-[11px] font-semibold"
                                :class="item.current ? 'bg-accented text-toned' : 'bg-elevated text-muted'"
                            >{{ item.initial }}</span>
                        </template>
                        <template #item-trailing="{ item }">
                            <UIcon
                                v-if="item.current"
                                name="i-lucide-check"
                                class="size-4 text-primary"
                            />
                        </template>
                    </UDropdownMenu>

                    <span class="text-dimmed">/</span>

                    <UDropdownMenu
                        :items="projectMenu"
                        :ui="{ content: 'w-72' }"
                    >
                        <UButton
                            color="neutral"
                            variant="ghost"
                            size="sm"
                            trailing-icon="i-lucide-chevron-down"
                            class="min-w-0 max-w-48 gap-1.5 font-medium text-highlighted"
                            :ui="{ trailingIcon: 'size-3 opacity-50', label: 'truncate' }"
                        >
                            <span class="grid size-[18px] shrink-0 place-items-center rounded-[5px] bg-primary text-[9.5px] font-semibold text-inverted">
                                <UIcon
                                    v-if="onOverview"
                                    name="i-lucide-layout-grid"
                                    class="size-3"
                                />
                                <template v-else>{{ page.props.currentProject?.name.charAt(0).toUpperCase() }}</template>
                            </span>
                            <span class="truncate">{{ onOverview ? 'All projects' : (page.props.currentProject?.name ?? 'No project') }}</span>
                        </UButton>

                        <template #item-leading="{ item }">
                            <span
                                class="grid size-6 shrink-0 place-items-center rounded-md text-[11px] font-semibold"
                                :class="item.current ? 'bg-primary text-inverted' : 'bg-elevated text-muted'"
                            >
                                <UIcon
                                    v-if="item.icon"
                                    :name="item.icon"
                                    class="size-3.5"
                                />
                                <template v-else>{{ item.initial }}</template>
                            </span>
                        </template>
                        <template #item-trailing="{ item }">
                            <span
                                v-if="item.analyzing"
                                class="inline-flex items-center gap-1.5 text-xs text-warning"
                            >
                                <span class="size-1 rounded-full bg-warning" />
                                Analyzing
                            </span>
                            <UIcon
                                v-else-if="item.current"
                                name="i-lucide-check"
                                class="size-4 text-primary"
                            />
                        </template>
                    </UDropdownMenu>

                    <template v-if="currentSectionLabel">
                        <span class="text-dimmed max-lg:hidden">/</span>
                        <span class="shrink-0 px-1.5 text-muted max-lg:hidden">{{ currentSectionLabel }}</span>
                    </template>
                </div>

                <slot name="header" />

                <!-- App-wide status, not page content - the header bar is
                     reserved for exactly this (`.ai/rules/js.md`). A mailbox
                     that stopped itself is easy to miss on a page that never
                     mentions mailboxes, so it gets a permanent pill here on
                     top of the full alert below. -->
                <div class="ml-auto flex shrink-0 items-center gap-1 md:gap-2">
                    <!-- Evie is a project's chat, not the app's: every chat
                         route lives under `{project:slug}`, so the panel has
                         nothing to talk to on a page reachable with none
                         selected (`projects/create`, `account/*`, `app-settings/*`). -->
                    <ChatToggleButton
                        v-if="page.props.currentProject"
                        v-model:open="chatOpen"
                    />

                    <UButton
                        v-if="page.props.setup?.broken?.length"
                        :to="relativeUrl(mailboxes.index.url({ project: page.props.currentProject!.slug }))"
                        :label="page.props.setup.broken.length === 1
                            ? '1 mailbox paused'
                            : `${page.props.setup.broken.length} mailboxes paused`"
                        :aria-label="`${page.props.setup.broken.length} mailbox(es) paused`"
                        :ui="{ label: 'max-lg:hidden' }"
                        icon="i-lucide-mail-warning"
                        color="error"
                        variant="subtle"
                        size="sm"
                        class="rounded-full"
                    />

                    <UButton
                        v-if="page.props.wallet"
                        :href="relativeUrl(organizationBilling.edit.url({ project: page.props.currentProject!.slug }))"
                        :label="`${page.props.wallet.balance.toLocaleString()} credits`"
                        class="max-sm:hidden"
                        icon="i-lucide-coins"
                        color="neutral"
                        variant="subtle"
                        size="sm"
                    />
                </div>
            </div>

            <div class="flex-1 overflow-y-auto">
                <!-- Both of these stop the product working and neither announces
                     itself: without a provider key every agent dies in the
                     queue, and without a mailbox a campaign can be written and
                     activated and still never send anything. -->
                <div
                    v-if="page.props.setup?.provider || page.props.setup?.mailbox || brokenAlerts.length"
                    class="space-y-2 px-4 pt-4"
                >
                    <UAlert
                        v-if="page.props.setup?.provider"
                        color="warning"
                        variant="subtle"
                        icon="i-lucide-key-round"
                        title="No AI provider key yet"
                        description="Nothing the agents do can run without one: analysing a site, deriving segments, qualifying a company, writing a sequence. Jobs will queue and fail."
                        :actions="[{ label: 'Add the key', to: relativeUrl(appSettings.edit.url()), color: 'warning', variant: 'solid' }]"
                    />

                    <UAlert
                        v-if="page.props.setup?.mailbox"
                        color="warning"
                        variant="subtle"
                        icon="i-lucide-mail"
                        title="No mailbox connected to this project"
                        description="Everything up to writing a sequence works, but nothing can be sent: a campaign will activate and then sit there. Connect one, and tick this project."
                        :actions="[{ label: 'Connect a mailbox', to: relativeUrl(mailboxes.index.url({ project: page.props.currentProject!.slug })), color: 'warning', variant: 'solid' }]"
                    />

                    <!-- A mailbox that stopped itself is not missing, it is
                         broken, and nothing else on any screen says so: the
                         campaign stays active, the sequence stays due, and the
                         run simply never moves. The server's own sentence is
                         printed verbatim because it names the setting to
                         change; a paraphrase of it would not. -->
                    <UAlert
                        v-for="mailbox in brokenAlerts"
                        :key="mailbox.id"
                        color="error"
                        variant="subtle"
                        icon="i-lucide-mail-warning"
                        :title="mailbox.status === 'error'
                            ? `${mailbox.email} cannot send`
                            : `${mailbox.email} has been paused`"
                        :description="mailbox.error
                            ? `The mail server said: ${mailbox.error}`
                            : 'Nothing leaves this address until it is switched back on. Sequences using it stay where they are.'"
                        :actions="[{ label: 'Fix the mailbox', to: relativeUrl(mailboxes.index.url({ project: page.props.currentProject!.slug })), color: 'error', variant: 'solid' }]"
                    />
                </div>

                <slot />
            </div>

            <nav
                v-if="bottomBar.length"
                aria-label="Main"
                class="flex shrink-0 border-t border-default bg-default pb-[env(safe-area-inset-bottom)] md:hidden"
            >
                <Link
                    v-for="item in bottomBar"
                    :key="item.label"
                    :href="item.to"
                    :aria-current="item.active ? 'page' : undefined"
                    class="flex min-h-14 flex-1 flex-col items-center justify-center gap-1 text-[11px] font-medium"
                    :class="item.active ? 'text-primary' : 'text-muted'"
                >
                    <span class="relative">
                        <UIcon
                            :name="item.icon"
                            class="size-5"
                        />
                        <span
                            v-if="item.count"
                            class="absolute -top-1.5 left-3 rounded-full bg-primary px-1 text-[10px] leading-4 text-inverted"
                        >{{ item.count }}</span>
                    </span>
                    {{ item.label }}
                </Link>
                <button
                    type="button"
                    class="flex min-h-14 flex-1 cursor-pointer flex-col items-center justify-center gap-1 text-[11px] font-medium text-muted"
                    @click="open = !open"
                >
                    <UIcon
                        name="i-lucide-menu"
                        class="size-5"
                    />
                    Menu
                </button>
            </nav>
        </div>

        <ChatPanel
            v-if="page.props.currentProject"
            :open="chatOpen"
        />
    </div>
</template>
