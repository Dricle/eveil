<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import type { NavigationMenuItem } from '@nuxt/ui'
import { computed } from 'vue'
import PageHeader from '@/components/PageHeader.vue'
import SectionLayout from '@/components/SectionLayout.vue'
import { relativeUrl } from '@/lib/utils'
import general from '@/routes/settings/organization/general'
import billing from '@/routes/settings/organization/billing'
import knowledgeBase from '@/routes/settings/knowledge-base'
import linkedin from '@/routes/settings/linkedin'
import mailboxes from '@/routes/settings/mailboxes'
import members from '@/routes/settings/members'
import bluesky from '@/routes/settings/bluesky'
import instagram from '@/routes/settings/instagram'
import composio from '@/routes/settings/composio'
import adPlatforms from '@/routes/settings/ad-platforms'
import project from '@/routes/settings/project'
import aiInstructions from '@/routes/settings/ai-instructions'
import autonomy from '@/routes/settings/autonomy'
import apiTokens from '@/routes/settings/api-tokens'
import webhooks from '@/routes/settings/webhooks'

defineProps<{
    title: string
}>()

const page = usePage()

// `item.to` is absolute in prod (`AppServiceProvider` forces an absolute
// root URL app-wide there) but `page.url` from Inertia is always relative -
// strip the origin before comparing, same fix as `AppLayout.vue`'s sidebar.
function withActive (item: NavigationMenuItem): NavigationMenuItem {
    return {
        ...item,
        active: page.url.startsWith((item.to as string).replace(/^https?:\/\/[^/]+/, ''))
    }
}

// Two groups: what belongs to THIS product (project scope) versus what
// belongs to the organization behind it - a mailbox or a LinkedIn account is
// often shared across several products, project name/knowledge never is.
const projectItems = computed<NavigationMenuItem[]>(() => [
    { label: 'Project', icon: 'i-lucide-folder-cog', to: relativeUrl(project.edit.url({ project: page.props.currentProject!.slug })) },
    { label: 'Project knowledge', icon: 'i-lucide-book-open', to: relativeUrl(knowledgeBase.edit.url({ project: page.props.currentProject!.slug })) },
    { label: 'AI instructions', icon: 'i-lucide-sparkles', to: relativeUrl(aiInstructions.edit.url({ project: page.props.currentProject!.slug })) },
    { label: 'Autonomy', icon: 'i-lucide-gauge', to: relativeUrl(autonomy.edit.url({ project: page.props.currentProject!.slug })) },
    { label: 'Webhooks', icon: 'i-lucide-webhook', to: relativeUrl(webhooks.index.url({ project: page.props.currentProject!.slug })) }
].map(withActive))

// Accounts the app sends or publishes through. Organization-wide, and a group
// of their own so they are not hunted for among members and billing.
const connectionItems = computed<NavigationMenuItem[]>(() => [
    { label: 'Mailboxes', icon: 'i-lucide-mail', to: relativeUrl(mailboxes.index.url({ project: page.props.currentProject!.slug })) },
    // No brand icon available (only the `lucide` icon set is installed, and
    // it carries no LinkedIn glyph): a generic one rather than a broken
    // reference.
    { label: 'LinkedIn', icon: 'i-lucide-share-2', to: relativeUrl(linkedin.index.url({ project: page.props.currentProject!.slug })) },
    { label: 'Bluesky', icon: 'i-lucide-at-sign', to: relativeUrl(bluesky.index.url({ project: page.props.currentProject!.slug })) },
    { label: 'Instagram', icon: 'i-lucide-instagram', to: relativeUrl(instagram.index.url({ project: page.props.currentProject!.slug })) },
    { label: 'Composio', icon: 'i-lucide-plug-zap', to: relativeUrl(composio.edit.url({ project: page.props.currentProject!.slug })) },
    { label: 'Ad platforms', icon: 'i-lucide-megaphone', to: relativeUrl(adPlatforms.index.url({ project: page.props.currentProject!.slug })) }
].map(withActive))

const organizationItems = computed<NavigationMenuItem[]>(() => [
    { label: 'Organization', icon: 'i-lucide-building-2', to: relativeUrl(general.edit.url({ project: page.props.currentProject!.slug })) },
    { label: 'Members', icon: 'i-lucide-users', to: relativeUrl(members.index.url({ project: page.props.currentProject!.slug })) },
    { label: 'API', icon: 'i-lucide-key-round', to: relativeUrl(apiTokens.index.url({ project: page.props.currentProject!.slug })) },
    // Cloud only: self-hosted has no wallet, no plan, nothing this screen
    // would show.
    ...(page.props.edition === 'cloud'
        ? [{ label: 'Billing', icon: 'i-lucide-credit-card', to: relativeUrl(billing.edit.url({ project: page.props.currentProject!.slug })) }]
        : [])
].map(withActive))
</script>

<template>
    <SectionLayout back-label="All settings">
        <template #aside>
            <div class="p-4 space-y-4">
                <div>
                    <div class="px-2 pt-1 pb-1 font-mono text-[10px] font-medium tracking-wider text-dimmed uppercase">
                        Project
                    </div>
                    <UNavigationMenu
                        :items="projectItems"
                        orientation="vertical"
                        :ui="{ link: 'p-1.5 overflow-hidden' }"
                    />
                </div>

                <div>
                    <div class="px-2 pt-1 pb-1 font-mono text-[10px] font-medium tracking-wider text-dimmed uppercase">
                        Connections
                    </div>
                    <UNavigationMenu
                        :items="connectionItems"
                        orientation="vertical"
                        :ui="{ link: 'p-1.5 overflow-hidden' }"
                    />
                </div>

                <div>
                    <div class="px-2 pt-1 pb-1 font-mono text-[10px] font-medium tracking-wider text-dimmed uppercase">
                        Organization
                    </div>
                    <UNavigationMenu
                        :items="organizationItems"
                        orientation="vertical"
                        :ui="{ link: 'p-1.5 overflow-hidden' }"
                    />
                </div>
            </div>
        </template>

        <PageHeader :title="title" />

        <!-- Cards stay full width, the fields inside them do not: an input
             stretched across a wide screen is hard to read back. -->
        <div class="space-y-4 [&_form]:max-w-3xl">
            <slot />
        </div>
    </SectionLayout>
</template>
