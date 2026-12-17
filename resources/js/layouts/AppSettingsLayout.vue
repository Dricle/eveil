<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import type { NavigationMenuItem } from '@nuxt/ui'
import { computed } from 'vue'
import PageHeader from '@/components/PageHeader.vue'
import SectionLayout from '@/components/SectionLayout.vue'
import { relativeUrl } from '@/lib/utils'
import agents from '@/routes/app-settings/agents'
import billing from '@/routes/app-settings/billing'
import emailExamples from '@/routes/app-settings/email-examples'
import google from '@/routes/app-settings/google'
import hosts from '@/routes/app-settings/hosts'
import limits from '@/routes/app-settings/limits'
import linkedin from '@/routes/app-settings/linkedin'
import microsoft from '@/routes/app-settings/microsoft'
import provider from '@/routes/app-settings/provider'
import redditReplyExamples from '@/routes/app-settings/reddit-reply-examples'
import sending from '@/routes/app-settings/sending'
import socialPostExamples from '@/routes/app-settings/social-post-examples'

defineProps<{
    title: string
}>()

const page = usePage()

const items = computed<NavigationMenuItem[]>(() =>
    [
        {
            label: 'AI provider',
            icon: 'i-lucide-key-round',
            to: relativeUrl(provider.edit.url())
        },
        { label: 'Agents', icon: 'i-lucide-bot', to: relativeUrl(agents.index.url()) },
        { label: 'Google', icon: 'i-lucide-mail', to: relativeUrl(google.edit.url()) },
        { label: 'Microsoft', icon: 'i-lucide-mail', to: relativeUrl(microsoft.edit.url()) },
        { label: 'LinkedIn', icon: 'i-lucide-share-2', to: relativeUrl(linkedin.edit.url()) },
        { label: 'Limits', icon: 'i-lucide-gauge', to: relativeUrl(limits.edit.url()) },
        { label: 'Sending', icon: 'i-lucide-send', to: relativeUrl(sending.edit.url()) },
        { label: 'Host registry', icon: 'i-lucide-globe', to: relativeUrl(hosts.index.url()) },
        { label: 'Email examples', icon: 'i-lucide-mail-plus', to: relativeUrl(emailExamples.index.url()) },
        { label: 'Post examples', icon: 'i-lucide-thumbs-up', to: relativeUrl(socialPostExamples.index.url()) },
        { label: 'Reddit reply examples', icon: 'i-lucide-thumbs-up', to: relativeUrl(redditReplyExamples.index.url()) },
        // `billing.*` is never read on self-hosted (`.ai/rules/cloud.md`), so
        // the tab itself only exists where the settings would do anything.
        ...(page.props.edition === 'cloud'
            ? [{ label: 'Billing', icon: 'i-lucide-credit-card', to: relativeUrl(billing.edit.url()) }]
            : [])
    ].map(item => ({
        ...item,
        // `item.to` is absolute in prod (`AppServiceProvider` forces an
        // absolute root URL app-wide there) but `page.url` from Inertia is
        // always relative - strip the origin before comparing, same fix as
        // `AppLayout.vue`'s and `SettingsLayout.vue`'s sidebars.
        active: page.url.startsWith(item.to.replace(/^https?:\/\/[^/]+/, ''))
    }))
)
</script>

<template>
    <SectionLayout back-label="All app settings">
        <template #aside>
            <div class="p-4">
                <p class="mb-3 px-1.5 text-xs text-dimmed">
                    Applies to every project on this install.
                </p>

                <UNavigationMenu
                    :items="items"
                    orientation="vertical"
                    :ui="{ link: 'p-1.5 overflow-hidden' }"
                />
            </div>
        </template>

        <PageHeader :title="title" />

        <UAlert
            v-if="page.props.status"
            color="primary"
            variant="subtle"
            icon="i-lucide-check"
            :description="page.props.status"
        />

        <!-- Cards stay full width, the fields inside them do not: an input
             stretched across a wide screen is hard to read back. -->
        <div class="space-y-4 [&_form]:max-w-3xl">
            <slot />
        </div>
    </SectionLayout>
</template>
