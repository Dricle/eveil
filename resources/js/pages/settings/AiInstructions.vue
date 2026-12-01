<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3'
import { ref, watch } from 'vue'
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from '@/layouts/SettingsLayout.vue'
import { PLATFORM_LABEL } from '@/lib/social'
import emailInstructionsRoutes from '@/routes/settings/ai-instructions/emails'
import postInstructionsRoutes from '@/routes/settings/ai-instructions/posts'
import type { SocialPlatform } from '@/types'

defineOptions({ layout: [AppLayout, [SettingsLayout, { title: 'AI instructions' }]] })

const props = defineProps<{
    promptInstructions: string | null
    postInstructions: Record<SocialPlatform, string | null>
}>()

const page = usePage()

const PLATFORMS: SocialPlatform[] = ['linkedin', 'x', 'bluesky', 'instagram']

// Same icons as the sidebar's channel entries.
const PLATFORM_ICON: Record<SocialPlatform, string> = {
    linkedin: 'line-md:linkedin',
    x: 'line-md:twitter-x',
    bluesky: 'line-md:bluesky',
    instagram: 'line-md:instagram'
}

const TABS = [
    { label: 'Emails', icon: 'i-lucide-mail', value: 'emails' },
    ...PLATFORMS.map(platform => ({ label: PLATFORM_LABEL[platform], icon: PLATFORM_ICON[platform], value: platform }))
]

const tab = ref('emails')

const EXAMPLES: Record<SocialPlatform, string> = {
    linkedin: 'E.g. more casual, first person, short punchy lines.',
    x: 'E.g. playful, no hashtags, always end with a question.',
    bluesky: 'E.g. conversational, no hashtags, one emoji at most.',
    instagram: 'E.g. warm and visual, a question to end on, bright photos rather than illustrations.'
}

// Local drafts synced from the props, not `default-value`: Nuxt UI's textarea
// reads that once and every re-render (this page's own redirect after
// saving) would silently stomp whatever the user just typed.
const emailInstructions = ref(props.promptInstructions ?? '')
watch(() => props.promptInstructions, value => emailInstructions.value = value ?? '', { immediate: true })

const postDrafts = ref<Record<SocialPlatform, string>>({ linkedin: '', x: '', bluesky: '', instagram: '' })
watch(() => props.postInstructions, (value) => {
    postDrafts.value = { linkedin: value.linkedin ?? '', x: value.x ?? '', bluesky: value.bluesky ?? '', instagram: value.instagram ?? '' }
}, { immediate: true, deep: true })
</script>

<template>
    <Head title="AI instructions" />

    <UCard>
        <template #header>
            <UTabs
                v-model="tab"
                :items="TABS"
                :content="false"
            />
        </template>

        <!-- Panels under v-show, so text typed in one tab survives a switch. -->
        <Form
            v-show="tab === 'emails'"
            v-slot="{ errors, processing, recentlySuccessful }"
            v-bind="emailInstructionsRoutes.update.form({ project: page.props.currentProject!.slug })"
            class="space-y-4"
        >
            <UFormField
                name="prompt_instructions"
                :error="errors.prompt_instructions"
            >
                <UTextarea
                    v-model="emailInstructions"
                    name="prompt_instructions"
                    placeholder="E.g. write in French, never use emoji, say vous rather than tu."
                    :rows="8"
                    :maxlength="2000"
                    class="w-full"
                />
            </UFormField>

            <div class="flex items-center gap-3">
                <UButton
                    type="submit"
                    :loading="processing"
                    label="Save"
                />
                <span
                    v-if="recentlySuccessful"
                    class="text-sm text-muted"
                >Saved.</span>
            </div>
        </Form>

        <Form
            v-for="platform in PLATFORMS"
            v-show="tab === platform"
            :key="platform"
            v-slot="{ errors, processing, recentlySuccessful }"
            v-bind="postInstructionsRoutes.update.form({ project: page.props.currentProject!.slug, platform })"
            class="space-y-4"
        >
            <UFormField
                name="instructions"
                :error="errors.instructions"
            >
                <UTextarea
                    v-model="postDrafts[platform]"
                    name="instructions"
                    :placeholder="EXAMPLES[platform]"
                    :rows="8"
                    :maxlength="2000"
                    class="w-full"
                />
            </UFormField>

            <div class="flex items-center gap-3">
                <UButton
                    type="submit"
                    :loading="processing"
                    label="Save"
                />
                <span
                    v-if="recentlySuccessful"
                    class="text-sm text-muted"
                >Saved.</span>
            </div>
        </Form>
    </UCard>
</template>
