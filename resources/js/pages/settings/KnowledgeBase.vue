<script setup lang="ts">
import { Form, Head, router, usePoll } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import KnowledgeBaseForm from '@/components/KnowledgeBaseForm.vue'
import OpenQuestions from '@/components/OpenQuestions.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import SettingsLayout from '@/layouts/SettingsLayout.vue'
import projectRoutes from '@/routes/settings/project'
import repositories from '@/routes/settings/repositories'
import type { CodeRepositoryRow, ProjectDetail, RepoAnalysisSummary } from '@/types'

defineOptions({ layout: [AppLayout, [SettingsLayout, { title: 'Project knowledge' }]] })

const props = defineProps<{ project: ProjectDetail }>()

const repoUrl = ref('')

const resultRepoId = ref<number | null>(null)
const resultRepo = computed(() => props.project.code_repositories.find(repo => repo.id === resultRepoId.value) ?? null)
const resultSummary = computed(() => resultRepo.value?.last_analysis?.summary as RepoAnalysisSummary | undefined)

// Never sent back from the server: blank always means "unchanged" here,
// never "no token stored".
const githubToken = ref('')
// A stored token shows as saved, not as an empty field asking for it again.
const replacingToken = ref(false)

const analysing = computed(() => props.project.last_analysis?.running === true)

// A done or archived idea is decided; this screen is the portrait, not the
// idea's history, so it shows the same open set as the Dashboard card.
const openRecommendations = computed(() =>
    (props.project.knowledge_base?.recommendations ?? []).filter(recommendation => recommendation.status === 'proposed'))

// Any repo still reading, not just the site: the same "reading X" banner
// language, shown for whichever kind is actually in flight.
const analysingRepo = computed(() =>
    props.project.code_repositories.some(repo => repo.last_analysis?.running === true))

// Only while a crawl or a repo read is out. Nothing else on this page
// changes on its own.
const busy = computed(() => analysing.value || analysingRepo.value)
const poll = usePoll(3000, { only: ['project'] }, { autoStart: busy.value })

watch(busy, isBusy => isBusy ? poll.start() : poll.stop())

// The POST round-trips almost instantly, but the row only flips to
// `running` once a queue worker actually picks the job up, so this stays
// "retrying" past the request itself, until a poll shows a NEW analysis row
// for this repo (by id, not just status: a repo that fails again just as
// fast would otherwise look identical to one that never started retrying).
const retryingRepoId = ref<number | null>(null)
const retryingFromAnalysisId = ref<number | null>(null)

watch(() => props.project.code_repositories, (repos) => {
    const repo = repos.find(repo => repo.id === retryingRepoId.value)
    if (repo && repo.last_analysis?.id !== retryingFromAnalysisId.value) {
        retryingRepoId.value = null
    }
}, { deep: true })

function retryRepo (repo: CodeRepositoryRow) {
    retryingRepoId.value = repo.id
    retryingFromAnalysisId.value = repo.last_analysis?.id ?? null
    poll.start()
    router.post(repositories.retry.url({ project: props.project.slug, codeRepository: repo.id }), {}, {
        preserveScroll: true,
        onError: () => { retryingRepoId.value = null }
    })
}

// Every read of a repo is the deep, tool-calling agent now, and it is
// priced high enough (600 credits) that a stray click must not fire it:
// linking and re-analysing both gate through one of these confirm modals.
const confirmingLink = ref(false)

const confirmingRetryRepoId = ref<number | null>(null)
const confirmingRetryRepo = computed(() =>
    props.project.code_repositories.find(repo => repo.id === confirmingRetryRepoId.value) ?? null)

function confirmRetry () {
    if (!confirmingRetryRepo.value) {
        return
    }

    retryRepo(confirmingRetryRepo.value)
    confirmingRetryRepoId.value = null
}

// The portrait first: it is what every email and post is written from.
const tabs = computed(() => [
    { label: 'What Eveil knows', value: 'portrait', icon: 'i-lucide-book-open' },
    { label: 'Open questions', value: 'questions', icon: 'i-lucide-circle-help', badge: props.project.open_questions?.length || undefined },
    { label: 'Code', value: 'code', icon: 'i-lucide-git-branch' },
    { label: 'Ideas', value: 'ideas', icon: 'i-lucide-lightbulb', badge: openRecommendations.value.length || undefined }
])
const tab = ref('portrait')
</script>

<template>
    <Head title="Project knowledge" />

    <div class="space-y-4">
        <UAlert
            v-if="project.last_analysis?.status === 'failed'"
            color="error"
            variant="subtle"
            icon="i-lucide-triangle-alert"
            title="The site could not be read"
            :description="project.last_analysis.error ?? undefined"
        />

        <UAlert
            v-else-if="analysing"
            color="neutral"
            variant="subtle"
            icon="i-lucide-loader"
            :ui="{ icon: 'animate-spin' }"
            title="Reading the site"
            :description="`${project.last_analysis?.pages_read ?? 0} of up to ${project.last_analysis?.pages_planned ?? 0} pages read. The portrait appears here once the model has seen them.`"
        />

        <UAlert
            v-else-if="!project.analyzed"
            color="neutral"
            variant="subtle"
            icon="i-lucide-loader"
            title="Reading the site"
            description="The portrait appears here once the analysis finishes."
        />

        <!-- A crawl that lost pages still produces a portrait. Saying which
             pages are missing is what separates a thin summary from a
             wrong one. -->
        <UAlert
            v-if="project.last_analysis?.failures.length"
            color="warning"
            variant="subtle"
            icon="i-lucide-file-warning"
            :title="`${project.last_analysis.failures.length} page(s) could not be read`"
        >
            <template #description>
                <ul class="mt-1 space-y-1">
                    <li
                        v-for="failure in project.last_analysis.failures"
                        :key="failure.url"
                        class="truncate"
                    >
                        <span class="text-dimmed">{{ failure.url }}</span>: {{ failure.reason }}
                    </li>
                </ul>
            </template>
        </UAlert>

        <UTabs
            v-model="tab"
            :items="tabs"
            :content="false"
            class="overflow-x-auto"
            :ui="{ list: 'w-max min-w-full', trigger: 'shrink-0 grow-0', label: 'overflow-visible' }"
        />

        <div
            v-show="tab === 'questions'"
            class="space-y-4"
        >
            <OpenQuestions
                :questions="project.open_questions"
                title="Open questions"
            />
        </div>

        <div
            v-show="tab === 'code'"
            class="space-y-4"
        >
            <UCard>
                <template #header>
                    <h2 class="font-medium">
                        Code repositories
                    </h2>
                    <p class="mt-1 text-sm text-muted">
                        Source often names capabilities the site never mentions, or
                        contradicts something it oversells. GitHub only, for now.
                        The model roams the repo itself, deciding what to open:
                        600 credits per link or re-run.
                    </p>
                </template>

                <div
                    v-if="project.has_github_token && !replacingToken"
                    class="mb-4 flex items-center gap-3 border-b border-default pb-4 text-sm"
                >
                    <UIcon
                        name="i-lucide-key-round"
                        class="size-4 text-success"
                    />
                    <span class="flex-1">GitHub token saved</span>
                    <UButton
                        color="neutral"
                        variant="subtle"
                        size="sm"
                        label="Replace"
                        @click="replacingToken = true"
                    />
                </div>

                <Form
                    v-else
                    v-slot="{ errors, processing }"
                    v-bind="projectRoutes.update.form({ project: project.slug })"
                    class="mb-4 flex items-start gap-3 border-b border-default pb-4"
                    @success="githubToken = ''; replacingToken = false"
                >
                    <input
                        type="hidden"
                        name="name"
                        :value="project.name"
                    >
                    <input
                        type="hidden"
                        name="url"
                        :value="project.url"
                    >
                    <UFormField
                        class="flex-1"
                        label="GitHub token"
                        name="github_token"
                        :error="errors.github_token"
                        help="Only for a private repository. A fine-grained token scoped to that repo is safest."
                    >
                        <UInput
                            v-model="githubToken"
                            name="github_token"
                            type="password"
                            placeholder="github_pat_…"
                            class="w-full"
                        />
                    </UFormField>
                    <UButton
                        type="submit"
                        class="mt-6"
                        :loading="processing"
                        label="Save"
                    />
                    <UButton
                        v-if="project.has_github_token"
                        class="mt-6"
                        color="neutral"
                        variant="ghost"
                        label="Cancel"
                        @click="githubToken = ''; replacingToken = false"
                    />
                </Form>

                <div
                    v-if="!project.code_repositories.length"
                    class="text-sm text-muted"
                >
                    No repository linked yet.
                </div>

                <div
                    v-else
                    class="space-y-2"
                >
                    <div
                        v-for="repo in project.code_repositories"
                        :key="repo.id"
                        class="flex items-center justify-between gap-3 rounded-lg bg-elevated p-3 text-sm"
                    >
                        <div class="min-w-0">
                            <a
                                :href="repo.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="truncate font-medium hover:underline"
                            >{{ repo.name }}</a>
                            <p class="text-xs text-dimmed">
                                <template v-if="repo.last_analysis?.running">
                                    Exploring… {{ repo.last_analysis.pages_read }} file(s) read so far
                                </template>
                                <template v-else-if="retryingRepoId === repo.id">
                                    Retrying…
                                </template>
                                <template v-else-if="repo.last_analysis?.status === 'failed'">
                                    {{ repo.last_analysis.error ?? 'Could not be read.' }}
                                </template>
                                <template v-else-if="repo.last_analysis">
                                    Explored, {{ repo.last_analysis.pages_read }} file(s) read.
                                </template>
                                <template v-else>
                                    Not read yet.
                                </template>
                            </p>
                        </div>

                        <div class="flex shrink-0 items-center gap-1">
                            <UButton
                                v-if="repo.last_analysis?.summary"
                                type="button"
                                color="neutral"
                                variant="ghost"
                                icon="i-lucide-file-text"
                                size="sm"
                                label="Result"
                                @click="resultRepoId = repo.id"
                            />
                            <UButton
                                v-if="repo.last_analysis?.running !== true"
                                type="button"
                                :color="repo.last_analysis?.status === 'failed' ? 'error' : 'neutral'"
                                variant="ghost"
                                icon="i-lucide-rotate-cw"
                                size="sm"
                                :label="repo.last_analysis?.status === 'failed' ? 'Retry' : 'Re-analyze'"
                                :loading="retryingRepoId === repo.id"
                                :disabled="retryingRepoId === repo.id"
                                @click="confirmingRetryRepoId = repo.id"
                            />
                            <UButton
                                type="button"
                                color="error"
                                variant="ghost"
                                icon="i-lucide-trash-2"
                                size="sm"
                                @click="router.delete(repositories.destroy.url({ project: project.slug, codeRepository: repo.id }))"
                            />
                        </div>
                    </div>
                </div>

                <template #footer>
                    <UButton
                        type="button"
                        icon="i-lucide-plus"
                        label="Link a repository"
                        @click="confirmingLink = true"
                    />
                </template>
            </UCard>
        </div>

        <div
            v-show="tab === 'ideas'"
            class="space-y-4"
        >
            <p
                v-if="!openRecommendations.length"
                class="text-sm text-muted"
            >
                No open idea right now.
            </p>

            <UCard v-if="openRecommendations.length">
                <template #header>
                    <h2 class="font-medium">
                        Ideas
                    </h2>
                    <p class="mt-1 text-sm text-muted">
                        Acquisition levers and features competitors have that the product is
                        missing, each grounded in something specific the portrait, the repo or
                        a competitor's site actually shows. Still open ones only - the
                        Dashboard is where you mark one done or discuss it with Evie.
                    </p>
                </template>

                <div class="space-y-3">
                    <div
                        v-for="idea in openRecommendations"
                        :key="idea.key"
                        class="rounded-lg bg-elevated p-3"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-medium">
                                {{ idea.idea }}
                            </p>
                            <div class="flex shrink-0 gap-1.5">
                                <UBadge
                                    v-if="idea.kind === 'feature'"
                                    color="info"
                                    variant="subtle"
                                    size="sm"
                                    label="Missing feature"
                                />
                                <UBadge
                                    :color="idea.impact === 'high' ? 'success' : idea.impact === 'medium' ? 'warning' : 'neutral'"
                                    variant="subtle"
                                    size="sm"
                                    :label="`${idea.impact} impact`"
                                />
                                <UBadge
                                    :color="idea.effort === 'low' ? 'success' : idea.effort === 'medium' ? 'warning' : 'neutral'"
                                    variant="subtle"
                                    size="sm"
                                    :label="`${idea.effort} effort`"
                                />
                            </div>
                        </div>
                        <p class="mt-1 text-sm text-muted">
                            {{ idea.evidence }}
                        </p>
                    </div>
                </div>
            </UCard>
        </div>

        <div
            v-show="tab === 'portrait'"
            class="space-y-4"
        >
            <p
                v-if="!project.knowledge_base"
                class="text-sm text-muted"
            >
                Nothing yet: the site has not been read.
            </p>

            <template v-if="project.knowledge_base">
                <div class="flex flex-wrap items-center gap-2 text-sm text-muted">
                    <UBadge
                        v-if="project.edited_by_user"
                        color="primary"
                        variant="subtle"
                        icon="i-lucide-pencil"
                        label="Edited by you"
                    />
                    <span v-if="project.edited_by_user">
                        A later analysis will not overwrite this.
                    </span>
                    <span v-else-if="project.knowledge_base.confidence !== undefined">
                        Written from {{ project.last_analysis?.pages_read ?? 0 }} pages,
                        confidence {{ project.knowledge_base.confidence }}/100.
                    </span>
                </div>

                <UCard>
                    <KnowledgeBaseForm :knowledge-base="project.knowledge_base" />
                </UCard>
            </template>
        </div>
    </div>

    <UModal
        :open="confirmingLink"
        title="Link a repository"
        :ui="{ content: 'max-w-md' }"
        @update:open="open => { confirmingLink = open }"
    >
        <template #body>
            <Form
                v-slot="{ errors, processing }"
                v-bind="repositories.store.form({ project: project.slug })"
                @success="() => { repoUrl = ''; confirmingLink = false }"
            >
                <UFormField
                    name="url"
                    :error="errors.url"
                    help="GitHub only, for now."
                >
                    <UInput
                        v-model="repoUrl"
                        name="url"
                        placeholder="https://github.com/owner/repo"
                        class="w-full"
                        autofocus
                    />
                </UFormField>
                <p class="mt-3 text-sm text-muted">
                    Linking starts a deep, tool-calling read of the whole repo:
                    the model decides what to open. Costs 600 credits.
                </p>
                <div class="mt-4 flex justify-end gap-2">
                    <UButton
                        type="button"
                        label="Cancel"
                        color="neutral"
                        variant="ghost"
                        @click="confirmingLink = false"
                    />
                    <UButton
                        type="submit"
                        label="Link & spend 600 credits"
                        :loading="processing"
                    />
                </div>
            </Form>
        </template>
    </UModal>

    <UModal
        :open="confirmingRetryRepoId !== null"
        title="Re-analyze this repo?"
        :ui="{ content: 'max-w-md' }"
        @update:open="open => { if (!open) confirmingRetryRepoId = null }"
    >
        <template #body>
            <p class="text-sm text-muted">
                Reading <strong>{{ confirmingRetryRepo?.name }}</strong> again runs
                the full deep exploration from scratch, 600 credits.
            </p>
        </template>

        <template #footer>
            <div class="flex w-full justify-end gap-2">
                <UButton
                    label="Cancel"
                    color="neutral"
                    variant="ghost"
                    @click="confirmingRetryRepoId = null"
                />
                <UButton
                    label="Confirm & spend 600 credits"
                    @click="confirmRetry"
                />
            </div>
        </template>
    </UModal>

    <UModal
        :open="resultRepo !== null"
        :title="resultRepo?.name"
        description="Exploration result"
        :ui="{ content: 'max-w-lg' }"
        @update:open="open => { if (!open) resultRepoId = null }"
    >
        <template #body>
            <div
                v-if="resultSummary"
                class="space-y-4 text-sm"
            >
                <div class="flex items-center justify-between">
                    <h3 class="font-medium">
                        Capabilities
                    </h3>
                    <UBadge
                        color="neutral"
                        variant="subtle"
                        size="sm"
                        :label="`${resultSummary.confidence}/100 confidence`"
                    />
                </div>
                <ul
                    v-if="resultSummary.capabilities.length"
                    class="list-disc space-y-1 pl-4"
                >
                    <li
                        v-for="item in resultSummary.capabilities"
                        :key="item"
                    >
                        {{ item }}
                    </li>
                </ul>
                <p
                    v-else
                    class="text-muted"
                >
                    Nothing found.
                </p>

                <div>
                    <h3 class="mb-1 font-medium">
                        Hidden features
                    </h3>
                    <ul
                        v-if="resultSummary.hidden_features.length"
                        class="list-disc space-y-1 pl-4"
                    >
                        <li
                            v-for="item in resultSummary.hidden_features"
                            :key="item"
                        >
                            {{ item }}
                        </li>
                    </ul>
                    <p
                        v-else
                        class="text-muted"
                    >
                        Nothing the site doesn't already say.
                    </p>
                </div>

                <div>
                    <h3 class="mb-1 font-medium">
                        Tech stack
                    </h3>
                    <div class="flex flex-wrap gap-1.5">
                        <UBadge
                            v-for="item in resultSummary.tech_stack"
                            :key="item"
                            color="neutral"
                            variant="subtle"
                            :label="item"
                        />
                        <span
                            v-if="!resultSummary.tech_stack.length"
                            class="text-muted"
                        >Nothing named.</span>
                    </div>
                </div>

                <div v-if="resultRepo?.last_analysis?.files.length">
                    <h3 class="mb-1 font-medium">
                        Files read ({{ resultRepo.last_analysis.files.length }})
                    </h3>
                    <ul class="max-h-40 space-y-0.5 overflow-y-auto font-mono text-xs text-muted">
                        <li
                            v-for="file in resultRepo.last_analysis.files"
                            :key="file.url"
                            class="truncate"
                        >
                            {{ file.url }}
                        </li>
                    </ul>
                </div>
            </div>
        </template>
    </UModal>
</template>
