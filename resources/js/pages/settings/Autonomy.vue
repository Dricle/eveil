<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3'
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from '@/layouts/SettingsLayout.vue'
import autonomyRoutes from '@/routes/settings/autonomy'

defineOptions({ layout: [AppLayout, [SettingsLayout, { title: 'Autonomy' }]] })

const props = defineProps<{
    emailAutonomyLevel: 'supervised' | 'semi_auto' | 'autonomous'
    linkedinAutonomyLevel: 'supervised' | 'autonomous'
    blueskyAutonomyLevel: 'supervised' | 'autonomous'
    instagramAutonomyLevel: 'supervised' | 'autonomous'
    adsAutonomyLevel: 'supervised' | 'semi_auto' | 'autonomous'
}>()

const page = usePage()
const toast = useToast()

const form = useForm({
    email_autonomy_level: props.emailAutonomyLevel,
    linkedin_autonomy_level: props.linkedinAutonomyLevel,
    bluesky_autonomy_level: props.blueskyAutonomyLevel,
    instagram_autonomy_level: props.instagramAutonomyLevel,
    ads_autonomy_level: props.adsAutonomyLevel
})

// Same words as `docs/product/autonomy.md`: the two places this is
// explained must not drift apart.
const EMAIL = [
    {
        value: 'supervised',
        label: 'Supervised',
        description: 'Nothing happens until you click. You start every search, say yes or no to each company, and start every campaign yourself.'
    },
    {
        value: 'semi_auto',
        label: 'Semi-auto',
        description: 'You approve companies, Eveil emails the people there by itself after that.'
    },
    {
        value: 'autonomous',
        label: 'Autonomous',
        description: 'Eveil does everything, you just read the replies. It emails every company it finds that looks like a good fit, and writes the campaigns itself.'
    }
]

const LINKEDIN = [
    {
        value: 'supervised',
        label: 'Supervised',
        description: 'Every post waits for you to approve it.'
    },
    {
        value: 'autonomous',
        label: 'Autonomous',
        description: 'Posts are published as soon as they are written. A post naming a client, or a project with several LinkedIn accounts, still waits for you.'
    }
]

const BLUESKY = [
    {
        value: 'supervised',
        label: 'Supervised',
        description: 'Every post waits for you to approve it.'
    },
    {
        value: 'autonomous',
        label: 'Autonomous',
        description: 'Posts are published as soon as they are written. A post naming a client, or a project with several Bluesky accounts, still waits for you.'
    }
]

const INSTAGRAM = [
    {
        value: 'supervised',
        label: 'Supervised',
        description: 'Every post and its image wait for you to approve them.'
    },
    {
        value: 'autonomous',
        label: 'Autonomous',
        description: 'Posts are published with their image as soon as they are written. A post naming a client, or a project with several Instagram accounts, still waits for you.'
    }
]

const ADS = [
    {
        value: 'supervised',
        label: 'Supervised',
        description: 'Eveil proposes every new campaign, ad and budget raise, and nothing spends more until you approve it.'
    },
    {
        value: 'semi_auto',
        label: 'Semi-auto',
        description: 'Eveil optimizes what already runs on its own: new ads and budget shifts. New campaigns still wait for you.'
    },
    {
        value: 'autonomous',
        label: 'Autonomous',
        description: 'Eveil runs your ads end to end, launching, testing and scaling on its own.'
    }
]

// One row per channel. The explanation shown is the picked level's only: five
// channels times three paragraphs was a page nobody read to the end.
const CHANNELS = [
    { field: 'email_autonomy_level', name: 'Emails', icon: 'i-lucide-mail', levels: EMAIL, note: 'Emails only ever go out from mailboxes you connected, and anything you set aside stays set aside.' },
    { field: 'linkedin_autonomy_level', name: 'LinkedIn', icon: 'line-md:linkedin', levels: LINKEDIN, note: null },
    { field: 'bluesky_autonomy_level', name: 'Bluesky', icon: 'line-md:bluesky', levels: BLUESKY, note: null },
    { field: 'instagram_autonomy_level', name: 'Instagram', icon: 'line-md:instagram', levels: INSTAGRAM, note: null },
    { field: 'ads_autonomy_level', name: 'Ads', icon: 'i-lucide-megaphone', levels: ADS, note: 'Eveil never spends past your monthly budget, and pausing or lowering spend never waits for you.' }
] as const

const FIXED = [
    { name: 'X', icon: 'line-md:twitter-x', text: 'Eveil drafts posts, you post them yourself: publishing through X\'s API is paid per post.' },
    { name: 'Reddit', icon: 'line-md:reddit', text: 'Eveil drafts replies, you post them yourself: posting on its own could get your account banned.' }
]

function description (channel: typeof CHANNELS[number]): string {
    return channel.levels.find(level => level.value === form[channel.field])?.description ?? ''
}

function pick (channel: typeof CHANNELS[number], value: string): void {
    Object.assign(form, { [channel.field]: value })
}

function save () {
    form.put(autonomyRoutes.update.url({ project: page.props.currentProject!.slug }), {
        preserveScroll: true,
        onSuccess: () => toast.add({ title: 'Autonomy saved', color: 'success' })
    })
}
</script>

<template>
    <Head title="Autonomy" />

    <div class="space-y-4">
        <p class="text-sm text-muted">
            How much Eveil does before asking you, channel by channel.
        </p>

        <ul class="divide-y divide-default rounded-xl ring ring-default">
            <li
                v-for="channel in CHANNELS"
                :key="channel.field"
                class="space-y-2 p-4"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="flex items-center gap-2.5 font-medium text-highlighted">
                        <UIcon
                            :name="channel.icon"
                            class="size-5 shrink-0 text-muted"
                        />
                        {{ channel.name }}
                    </h3>

                    <UFieldGroup
                        role="group"
                        :aria-label="`${channel.name} autonomy`"
                    >
                        <UButton
                            v-for="level in channel.levels"
                            :key="level.value"
                            type="button"
                            size="sm"
                            :label="level.label"
                            :aria-pressed="form[channel.field] === level.value"
                            :color="form[channel.field] === level.value ? 'primary' : 'neutral'"
                            :variant="form[channel.field] === level.value ? 'solid' : 'outline'"
                            @click="pick(channel, level.value)"
                        />
                    </UFieldGroup>
                </div>

                <p class="max-w-[75ch] text-sm text-muted">
                    {{ description(channel) }}
                    <template v-if="channel.note">
                        {{ channel.note }}
                    </template>
                </p>

                <p
                    v-if="form.errors[channel.field]"
                    class="text-sm text-error"
                >
                    {{ form.errors[channel.field] }}
                </p>
            </li>

            <li
                v-for="channel in FIXED"
                :key="channel.name"
                class="flex flex-wrap items-center gap-x-4 gap-y-1 p-4 text-sm"
            >
                <h3 class="flex w-32 items-center gap-2.5 font-medium text-highlighted">
                    <UIcon
                        :name="channel.icon"
                        class="size-5 shrink-0 text-muted"
                    />
                    {{ channel.name }}
                </h3>
                <p class="min-w-0 flex-1 basis-60 text-muted">
                    Always supervised. {{ channel.text }}
                </p>
            </li>
        </ul>

        <UButton
            label="Save"
            :loading="form.processing"
            @click="save"
        />
    </div>
</template>
