<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import type { NavigationMenuItem } from '@nuxt/ui'
import { computed } from 'vue'
import PageHeader from '@/components/PageHeader.vue'
import SectionLayout from '@/components/SectionLayout.vue'
import { relativeUrl } from '@/lib/utils'
import { deleteMethod, password, profile, twoFactor } from '@/routes/account'
import assistants from '@/routes/account/assistants'

defineProps<{
    title: string
}>()

const page = usePage()

const items = computed<NavigationMenuItem[]>(() =>
    [
        { label: 'Profile', icon: 'i-lucide-user', to: relativeUrl(profile.url()) },
        { label: 'Password', icon: 'i-lucide-key-round', to: relativeUrl(password.url()) },
        {
            label: 'Two-factor authentication',
            icon: 'i-lucide-shield-check',
            to: relativeUrl(twoFactor.url())
        },
        { label: 'Connected assistants', icon: 'i-lucide-bot', to: relativeUrl(assistants.index.url()) },
        {
            label: 'Delete account',
            icon: 'i-lucide-trash-2',
            to: relativeUrl(deleteMethod.url())
        }
    ].map(item => ({ ...item, active: page.url.startsWith(item.to) }))
)
</script>

<template>
    <SectionLayout back-label="Account menu">
        <template #aside>
            <div class="p-4">
                <UNavigationMenu
                    :items="items"
                    orientation="vertical"
                    :ui="{ link: 'p-1.5 overflow-hidden' }"
                />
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
