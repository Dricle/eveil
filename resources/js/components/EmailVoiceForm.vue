<script setup lang="ts">
import { useForm, useHttp, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { relativeUrl } from '@/lib/utils'
import emailVoiceRoutes from '@/routes/settings/ai-instructions/emails'

const props = defineProps<{
    instructions: string | null
    defaultVoice: string
    suggestion: string | null
    canDraft: boolean
    draftCredits: number | null
    startWithSuggestion?: boolean
}>()

const emit = defineEmits<{ saved: [] }>()
const page = usePage()
const toast = useToast()
const project = computed(() => ({ project: page.props.currentProject!.slug }))
const error = ref('')
const sample = ref<{ subject: string, body: string } | null>(null)
const form = useForm({
    prompt_instructions: (props.startWithSuggestion ? props.suggestion : null) ?? props.instructions ?? ''
})
const draftRequest = useHttp<{
    mode: 'suggestion' | 'preview'
    prompt_instructions: string
}, { suggestion: string } | { subject: string, body: string }>({ mode: 'preview', prompt_instructions: '' })
const busy = computed(() => form.processing || draftRequest.processing)

watch(() => props.instructions, (instructions) => {
    form.prompt_instructions = instructions ?? ''
})

watch(() => form.prompt_instructions, () => {
    sample.value = null
    error.value = ''
    form.clearErrors('prompt_instructions')
})

function paidLabel (label: string) {
    const credits = props.draftCredits
    return credits === null ? label : `${label} (${credits} ${credits === 1 ? 'credit' : 'credits'})`
}

async function draft (mode: 'suggestion' | 'preview') {
    error.value = ''
    if (mode === 'suggestion' && props.suggestion) {
        form.prompt_instructions = props.suggestion
        return
    }

    draftRequest.mode = mode
    draftRequest.prompt_instructions = mode === 'preview' ? form.prompt_instructions : ''
    try {
        const result = await draftRequest.post(relativeUrl(emailVoiceRoutes.draft.url(project.value)), {
            onHttpException (response) {
                error.value = (JSON.parse(response.data) as { message?: string }).message ?? ''
            },
            onError (errors) {
                error.value = errors.mode ?? errors.prompt_instructions ?? ''
            }
        })

        if (result) {
            if ('suggestion' in result) {
                form.prompt_instructions = result.suggestion
            } else {
                sample.value = result
            }
        }
    } catch {
        error.value ||= 'Eveil could not draft the email voice right now. Try again.'
    }
}

function save () {
    error.value = ''
    const showError = () => {
        error.value = 'The email voice could not be saved. Try again.'
        return false
    }

    form.put(relativeUrl(emailVoiceRoutes.update.url(project.value)), {
        preserveScroll: true,
        onSuccess: (page) => {
            form.prompt_instructions = (page.props.promptInstructions as string | null) ?? ''
            toast.add({ title: 'Email voice saved', color: 'success' })
            emit('saved')
        },
        onHttpException: showError,
        onNetworkError: showError
    })
}
</script>

<template>
    <form
        class="space-y-4"
        @submit.prevent="save"
    >
        <UFormField
            label="Email voice"
            name="prompt_instructions"
            description="Describe how you greet people, explain your product and ask for a reply."
            :error="form.errors.prompt_instructions"
        >
            <UTextarea
                v-model="form.prompt_instructions"
                name="prompt_instructions"
                placeholder="Use short paragraphs. Say vous rather than tu. Open with one concrete question."
                :rows="6"
                :maxlength="2000"
                :disabled="busy"
                class="w-full"
            />
        </UFormField>

        <div class="flex flex-wrap gap-2">
            <UButton
                v-if="suggestion || canDraft"
                type="button"
                color="neutral"
                variant="subtle"
                icon="i-lucide-sparkles"
                :label="suggestion ? 'Suggest from website' : paidLabel('Suggest from project knowledge')"
                :loading="draftRequest.processing && draftRequest.mode === 'suggestion'"
                :disabled="busy"
                @click="draft('suggestion')"
            />
            <UButton
                v-if="canDraft"
                type="button"
                color="neutral"
                variant="subtle"
                icon="i-lucide-eye"
                :label="paidLabel('Preview')"
                :loading="draftRequest.processing && draftRequest.mode === 'preview'"
                :disabled="busy"
                @click="draft('preview')"
            />
            <UButton
                v-if="form.prompt_instructions !== defaultVoice"
                type="button"
                color="neutral"
                variant="ghost"
                label="Restore default"
                :disabled="busy"
                @click="form.prompt_instructions = defaultVoice"
            />
        </div>

        <p
            v-if="error"
            role="alert"
            class="text-sm text-error"
        >
            {{ error }}
        </p>

        <section
            v-if="sample"
            aria-live="polite"
            class="space-y-2 rounded-lg border border-default p-3"
        >
            <p class="text-xs text-muted">
                Example for a fictional recipient. No email was sent.
            </p>
            <p class="text-sm font-medium">
                {{ sample.subject }}
            </p>
            <p class="whitespace-pre-wrap text-sm">
                {{ sample.body }}
            </p>
        </section>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
            <UButton
                type="submit"
                label="Save voice"
                :loading="form.processing"
                :disabled="busy || form.prompt_instructions === (instructions ?? '')"
            />
            <p class="text-sm text-muted">
                Applies to newly generated emails, including upcoming sends in active campaigns.
            </p>
        </div>
    </form>
</template>
