<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3'
import { ref, watch } from 'vue'
import BrandAssets from '@/components/BrandAssets.vue'
import ChannelCards from '@/components/ChannelCards.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from '@/layouts/SettingsLayout.vue'
import companyRoutes from '@/routes/settings/companies'
import contactRoutes from '@/routes/settings/contacts'
import projectRoutes from '@/routes/settings/project'
import videoPreferencesRoutes from '@/routes/settings/video-preferences'
import type { ChannelToggle, ProjectDetail, VideoStyleOption, VideoVoiceModeOption } from '@/types'

defineOptions({ layout: [AppLayout, [SettingsLayout, { title: 'Project' }]] })

const props = defineProps<{
    project: ProjectDetail
    channels: ChannelToggle[]
    videoStyles: VideoStyleOption[]
    videoVoiceModes: VideoVoiceModeOption[]
}>()

const toast = useToast()

const confirmingCompanyDelete = ref(false)
const confirmingLeadDelete = ref(false)
const confirmingDelete = ref(false)

// Every field is bound, never left to `default-value`: Nuxt UI reads that prop
// once at mount, and Vue then patches a form element's value against what the
// DOM holds, so every later render writes the frozen first value back over what
// was typed. Saving re-renders this page, which is exactly when it bites.
const name = ref(props.project.name)
const url = ref(props.project.url)
const dailyLeadLimit = ref(props.project.daily_lead_limit)
const leadLimit = ref(props.project.lead_limit)

const videoPreferredStyles = ref<string[]>(props.project.video_preferences?.styles ?? [])
const videoVoiceMode = ref<string>(props.project.video_preferences?.voice_mode ?? 'auto')
const videoVoiceId = ref<string>(props.project.video_preferences?.voice_id ?? '')
const videoCaptions = ref<boolean>(props.project.video_preferences?.captions ?? true)
const savingVideoPrefs = ref(false)

watch(() => props.project, (project) => {
    name.value = project.name
    url.value = project.url
    dailyLeadLimit.value = project.daily_lead_limit
    leadLimit.value = project.lead_limit
    videoPreferredStyles.value = project.video_preferences?.styles ?? []
    videoVoiceMode.value = project.video_preferences?.voice_mode ?? 'auto'
    videoVoiceId.value = project.video_preferences?.voice_id ?? ''
    videoCaptions.value = project.video_preferences?.captions ?? true
})

function toggleVideoStyle (value: string) {
    if (videoPreferredStyles.value.includes(value)) {
        videoPreferredStyles.value = videoPreferredStyles.value.filter(s => s !== value)
    } else {
        videoPreferredStyles.value = [...videoPreferredStyles.value, value]
    }
}

function saveVideoPreferences () {
    savingVideoPrefs.value = true
    router.put(videoPreferencesRoutes.update.url({ project: props.project.slug }), {
        styles: videoPreferredStyles.value,
        voice_mode: videoVoiceMode.value,
        voice_id: videoVoiceId.value.trim() || null,
        captions: videoCaptions.value
    }, {
        preserveScroll: true,
        onSuccess: () => toast.add({ title: 'Video defaults saved', color: 'success' }),
        onError: () => toast.add({ title: 'Could not save video defaults', color: 'error' }),
        onFinish: () => savingVideoPrefs.value = false
    })
}

// One thing at a time: four short screens instead of one long scroll. Panels
// are hidden, not removed, so a half-typed field survives a tab switch.
const TABS = [
    { label: 'General', value: 'general', icon: 'i-lucide-folder-cog' },
    { label: 'Channels', value: 'channels', icon: 'i-lucide-radio' },
    { label: 'Brand', value: 'brand', icon: 'i-lucide-palette' },
    { label: 'Danger zone', value: 'danger', icon: 'i-lucide-triangle-alert' }
]
const tab = ref('general')
</script>

<template>
    <Head title="Project" />

    <div class="space-y-4">
        <UTabs
            v-model="tab"
            :items="TABS"
            :content="false"
            class="overflow-x-auto"
            :ui="{ list: 'w-max min-w-full', trigger: 'shrink-0 grow-0', label: 'overflow-visible' }"
        />

        <div
            v-show="tab === 'general'"
            class="space-y-4"
        >
            <UCard>
                <template #header>
                    <h2 class="font-medium">
                        Project
                    </h2>
                </template>

                <Form
                    v-slot="{ errors, processing, recentlySuccessful }"
                    v-bind="projectRoutes.update.form({ project: project.slug })"
                    class="space-y-4"
                >
                    <UFormField
                        label="Name"
                        name="name"
                        :error="errors.name"
                    >
                        <UInput
                            v-model="name"
                            name="name"
                            required
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        label="Website"
                        help="Changing it rebuilds the project knowledge."
                        name="url"
                        :error="errors.url"
                    >
                        <UInput
                            v-model="url"
                            name="url"
                            required
                            class="w-full"
                        />
                    </UFormField>

                    <!-- Continuous discovery's throttle: how far it may go
                         before it stops on its own, for today and forever. -->
                    <UFormField
                        label="New leads per day"
                        name="daily_lead_limit"
                        :error="errors.daily_lead_limit"
                        help="Lead search pauses for the day once reached."
                    >
                        <UInput
                            v-model="dailyLeadLimit"
                            type="number"
                            name="daily_lead_limit"
                            min="1"
                            placeholder="No daily cap"
                            class="w-full"
                        />
                    </UFormField>

                    <UFormField
                        label="New leads, ever"
                        name="lead_limit"
                        :error="errors.lead_limit"
                        help="Lead search stops for good once reached."
                    >
                        <UInput
                            v-model="leadLimit"
                            type="number"
                            name="lead_limit"
                            min="1"
                            placeholder="No lifetime cap"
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
        </div>

        <div
            v-show="tab === 'channels'"
            class="space-y-4"
        >
            <UCard>
                <template #header>
                    <h2 class="font-medium">
                        Channels
                    </h2>
                </template>

                <ChannelCards :channels="channels" />
            </UCard>
        </div>

        <div
            v-show="tab === 'brand'"
            class="space-y-4"
        >
            <BrandAssets
                :assets="project.brand_assets"
                :brand-style="project.brand_style"
                :slug="project.slug"
            />

            <UCard>
                <template #header>
                    <div>
                        <h2 class="font-medium">
                            Video defaults
                        </h2>
                        <p class="mt-0.5 text-sm text-muted">
                            Optional. Leave untouched to rotate automatically across every motion-design archetype.
                        </p>
                    </div>
                </template>

                <form
                    class="space-y-5"
                    @submit.prevent="saveVideoPreferences"
                >
                    <UFormField
                        label="Visual archetypes"
                        help="Select specific styles to limit auto-rotation, or leave all unchecked to use every archetype."
                    >
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <button
                                v-for="style in videoStyles"
                                :key="style.value"
                                type="button"
                                class="flex items-start gap-2.5 rounded-lg p-3 text-left ring transition-colors"
                                :class="videoPreferredStyles.includes(style.value) ? 'bg-primary/5 ring-primary' : 'ring-default hover:bg-elevated/50'"
                                @click="toggleVideoStyle(style.value)"
                            >
                                <UIcon
                                    :name="videoPreferredStyles.includes(style.value) ? 'i-lucide-square-check' : 'i-lucide-square'"
                                    class="mt-0.5 size-4 shrink-0"
                                    :class="videoPreferredStyles.includes(style.value) ? 'text-primary' : 'text-muted'"
                                />
                                <div class="min-w-0">
                                    <div class="text-sm font-medium">
                                        {{ style.label }}
                                    </div>
                                    <p class="mt-0.5 text-xs text-muted">
                                        {{ style.description }}
                                    </p>
                                </div>
                            </button>
                        </div>
                    </UFormField>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <UFormField
                            label="Default audio mode"
                            help="Auto pairs music-only with kinetic/poster styles and voiceover with narrative styles."
                        >
                            <USelect
                                v-model="videoVoiceMode"
                                :items="videoVoiceModes"
                                class="w-full"
                            />
                        </UFormField>

                        <UFormField
                            label="Custom ElevenLabs Voice ID"
                            help="Optional. A voice this instance's ElevenLabs account can use. When it cannot, a narrator from the list reads instead."
                        >
                            <UInput
                                v-model="videoVoiceId"
                                placeholder="Leave empty to auto-pick a narrator"
                                class="w-full"
                            />
                        </UFormField>
                    </div>

                    <USwitch
                        v-model="videoCaptions"
                        label="Synced kinetic captions"
                        description="Display word-by-word highlighted subtitles automatically on voiced videos."
                    />

                    <div>
                        <UButton
                            type="submit"
                            label="Save video defaults"
                            :loading="savingVideoPrefs"
                        />
                    </div>
                </form>
            </UCard>
        </div>

        <div
            v-show="tab === 'danger'"
            class="space-y-4"
        >
            <UCard class="border-error/60 bg-error/5">
                <template #header>
                    <h2 class="flex items-center gap-1.5 font-medium text-error">
                        <UIcon
                            name="i-lucide-triangle-alert"
                            class="size-4"
                        />
                        Delete all companies
                    </h2>
                </template>

                <p class="text-sm text-muted">
                    Notes and fit scores go too. Leads stay. Cannot be undone.
                </p>

                <template #footer>
                    <UButton
                        color="error"
                        variant="solid"
                        icon="i-lucide-triangle-alert"
                        label="Delete all companies"
                        @click="confirmingCompanyDelete = true"
                    />
                </template>
            </UCard>

            <UCard class="border-error/60 bg-error/5">
                <template #header>
                    <h2 class="flex items-center gap-1.5 font-medium text-error">
                        <UIcon
                            name="i-lucide-triangle-alert"
                            class="size-4"
                        />
                        Delete all leads
                    </h2>
                </template>

                <p class="text-sm text-muted">
                    Notes and message history go too. Companies stay. Cannot be undone.
                </p>

                <template #footer>
                    <UButton
                        color="error"
                        variant="solid"
                        icon="i-lucide-triangle-alert"
                        label="Delete all leads"
                        @click="confirmingLeadDelete = true"
                    />
                </template>
            </UCard>

            <UCard class="border-error/60 bg-error/5">
                <template #header>
                    <h2 class="flex items-center gap-1.5 font-medium text-error">
                        <UIcon
                            name="i-lucide-triangle-alert"
                            class="size-4"
                        />
                        Delete this project
                    </h2>
                </template>

                <p class="text-sm text-muted">
                    Its leads, companies and campaigns go too. Cannot be undone.
                </p>

                <template #footer>
                    <UButton
                        color="error"
                        variant="solid"
                        icon="i-lucide-triangle-alert"
                        label="Delete project"
                        @click="confirmingDelete = true"
                    />
                </template>
            </UCard>
        </div>
    </div>

    <UModal
        v-model:open="confirmingCompanyDelete"
        title="Delete all companies"
    >
        <template #body>
            <p class="text-sm text-muted">
                Every company found for <strong>{{ project.name }}</strong>
                will be deleted. Leads are untouched.
            </p>
        </template>

        <template #footer>
            <div class="flex w-full justify-end gap-2">
                <UButton
                    label="Cancel"
                    color="neutral"
                    variant="ghost"
                    @click="confirmingCompanyDelete = false"
                />
                <UButton
                    label="Delete all companies"
                    color="error"
                    @click="router.delete(companyRoutes.destroyAll.url({ project: project.slug }))"
                />
            </div>
        </template>
    </UModal>

    <UModal
        v-model:open="confirmingLeadDelete"
        title="Delete all leads"
    >
        <template #body>
            <p class="text-sm text-muted">
                Every lead found for <strong>{{ project.name }}</strong>
                will be deleted. Companies are untouched.
            </p>
        </template>

        <template #footer>
            <div class="flex w-full justify-end gap-2">
                <UButton
                    label="Cancel"
                    color="neutral"
                    variant="ghost"
                    @click="confirmingLeadDelete = false"
                />
                <UButton
                    label="Delete all leads"
                    color="error"
                    @click="router.delete(contactRoutes.destroyAll.url({ project: project.slug }))"
                />
            </div>
        </template>
    </UModal>

    <UModal
        v-model:open="confirmingDelete"
        title="Delete project"
    >
        <template #body>
            <p class="text-sm text-muted">
                <strong>{{ project.name }}</strong> and everything
                found for it will be deleted.
            </p>
        </template>

        <template #footer>
            <div class="flex w-full justify-end gap-2">
                <UButton
                    label="Cancel"
                    color="neutral"
                    variant="ghost"
                    @click="confirmingDelete = false"
                />
                <UButton
                    label="Delete"
                    color="error"
                    @click="router.delete(projectRoutes.destroy.url({ project: project.slug }))"
                />
            </div>
        </template>
    </UModal>
</template>
