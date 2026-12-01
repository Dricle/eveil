<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, nextTick, ref, watch } from 'vue'
import PageHeader from '@/components/PageHeader.vue'
import ResultsStrip from '@/components/ResultsStrip.vue'
import ArticleCard from '@/components/ArticleCard.vue'
import ConversationPanel from '@/components/ConversationPanel.vue'
import RedditThreadCard from '@/components/RedditThreadCard.vue'
import SocialPostCard from '@/components/SocialPostCard.vue'
import AppLayout from '@/layouts/AppLayout.vue'
import { openEvieChat } from '@/composables/useChatPanel'
import { groupThreads } from '@/lib/reddit'
import { PLATFORM_LABEL } from '@/lib/social'
import { relativeUrl } from '@/lib/utils'
import { onboarding as onboardingRoute } from '@/routes'
import companies from '@/routes/companies'
import discoveryRuns from '@/routes/discovery-runs'
import insightRoutes from '@/routes/insights'
import recommendationRoutes from '@/routes/recommendations'
import autonomySettings from '@/routes/settings/autonomy'
import targets from '@/routes/targets'
import type { Article, Conversation, DashboardCampaign, DashboardDiscoveryRun, DashboardReply, DashboardStats, Mailbox, Recommendation, RedditReply, SocialAccount, SocialPost } from '@/types'

defineOptions({ layout: AppLayout })

const props = defineProps<{
    onboarding: boolean
    greeting: { name: string | null, days_running: number }
    stats: DashboardStats
    autonomy: {
        email: 'supervised' | 'semi_auto' | 'autonomous'
        linkedin: 'supervised' | 'autonomous'
        bluesky: 'supervised' | 'autonomous'
        instagram: 'supervised' | 'autonomous'
    }
    newLeadsCount: number
    openRecommendations: Recommendation[]
    runningDiscoveryRun: DashboardDiscoveryRun | null
    campaigns: DashboardCampaign[]
    mailboxes: Mailbox[]
    latestReplies: DashboardReply[]
    review: {
        redditReplies: RedditReply[]
        socialPosts: SocialPost[]
        socialAccounts: SocialAccount[]
        conversations: Conversation[]
        articles: Article[]
    }
}>()

const page = usePage()
const toast = useToast()

const replyRate = computed(() => props.stats.sent
    ? `${(props.stats.replies / props.stats.sent * 100).toFixed(1)}% of sends`
    : 'n/a')

// The phone bar's "To review" lands here. The page scrolls inside the layout,
// not the window, so the browser's own jump to a #fragment never happens.
watch(() => page.url, async (url) => {
    if (url.endsWith('#review')) {
        await nextTick()
        document.getElementById('review')?.scrollIntoView({ behavior: 'smooth' })
    }
}, { immediate: true })

// Everything waiting on a person, whatever the channel. The chosen one is read
// and decided right here, in the SAME component the channel's own page
// renders. Held as a key, not the item itself: once handled, the page reloads,
// the item leaves the list and the next one takes its place on its own.
type ReviewKind = 'reddit' | 'social' | 'email' | 'article'

const PLATFORM_ICON = { linkedin: 'line-md:linkedin', x: 'line-md:twitter-x', bluesky: 'line-md:bluesky', instagram: 'line-md:instagram' }

const redditThreads = computed(() => groupThreads(props.review.redditReplies))

const reviewItems = computed(() => [
    ...redditThreads.value.map(thread => ({
        kind: 'reddit' as ReviewKind,
        id: thread.permalink,
        icon: 'line-md:reddit',
        label: 'Reddit reply',
        title: thread.threadTitle ?? 'Reddit thread',
        detail: `${thread.subreddit ? `r/${thread.subreddit} · ` : ''}${thread.replies.length} ${thread.replies.length === 1 ? 'draft' : 'drafts'}`
    })),
    ...props.review.socialPosts.map(post => ({
        kind: 'social' as ReviewKind,
        id: String(post.id),
        icon: PLATFORM_ICON[post.platform],
        label: `${PLATFORM_LABEL[post.platform]} post`,
        title: post.body.split('\n')[0],
        detail: post.evidence
    })),
    ...props.review.articles.map(article => ({
        kind: 'article' as ReviewKind,
        id: String(article.id),
        icon: 'i-lucide-file-text',
        label: 'SEO article',
        title: article.title,
        detail: article.evidence
    })),
    ...props.review.conversations.map(conversation => ({
        kind: 'email' as ReviewKind,
        id: String(conversation.id),
        icon: 'i-lucide-mail',
        label: 'Email reply',
        title: conversation.lead.name ?? conversation.lead.email ?? 'Unknown',
        detail: conversation.messages.find(message => message.direction === 'inbound')?.body ?? ''
    }))
])

const picked = ref<string | null>(null)
const pane = ref<HTMLElement | null>(null)

const current = computed(() =>
    reviewItems.value.find(item => `${item.kind}:${item.id}` === picked.value) ?? reviewItems.value[0] ?? null)

// On a phone the item opens under the list, out of sight until scrolled to.
async function pick (item: { kind: ReviewKind, id: string }) {
    picked.value = `${item.kind}:${item.id}`

    if (window.matchMedia('(max-width: 1023px)').matches) {
        await nextTick()
        pane.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    }
}

const reviewThread = computed(() => current.value?.kind === 'reddit'
    ? redditThreads.value.find(thread => thread.permalink === current.value!.id) ?? null
    : null)
const reviewSocialPost = computed(() => current.value?.kind === 'social'
    ? props.review.socialPosts.find(post => String(post.id) === current.value!.id) ?? null
    : null)
const reviewConversation = computed(() => current.value?.kind === 'email'
    ? props.review.conversations.find(conversation => String(conversation.id) === current.value!.id) ?? null
    : null)
const reviewArticle = computed(() => current.value?.kind === 'article'
    ? props.review.articles.find(article => String(article.id) === current.value!.id) ?? null
    : null)

const waiting = computed(() => reviewItems.value.length + (props.newLeadsCount > 0 ? 1 : 0))

const headline = computed(() => {
    if (!waiting.value) {
        return 'You are all caught up'
    }

    return waiting.value === 1 ? '1 thing needs you' : `${waiting.value} things need you`
})

const funnel = computed(() => [
    { icon: 'i-lucide-building-2', value: props.stats.companies_found, label: 'companies found', note: `${props.stats.companies_kept.toLocaleString()} kept` },
    { icon: 'i-lucide-send', value: props.stats.sent, label: 'emails sent', note: null },
    { icon: 'i-lucide-reply', value: props.stats.replies, label: 'replies', note: replyRate.value },
    { icon: 'i-lucide-star', value: props.stats.positive, label: 'interested', note: `${props.stats.awaiting_human} waiting on you`, good: true }
])

// One row per channel: what it is doing and who has the last word. The full
// explanation of each level lives on the autonomy settings screen.
const DECIDES = {
    supervised: 'You approve',
    semi_auto: 'You approve companies',
    autonomous: 'Eveil, on its own'
}

const channels = computed(() => {
    const drafts = (platform: string) => props.review.socialPosts.filter(post => post.platform === platform).length
    const waitingText = (count: number) => count ? `${count} ${count === 1 ? 'draft' : 'drafts'} waiting` : 'Nothing waiting'
    const connected = (platform: string) => props.review.socialAccounts.some(account => account.platform === platform)

    const active = props.mailboxes.filter(mailbox => mailbox.status === 'active')
    const stopped = props.mailboxes.length - active.length
    const email = !props.mailboxes.length
        ? 'No mailbox connected'
        : [
                `${active.reduce((total, mailbox) => total + mailbox.sent_today, 0)} sent today`,
                stopped ? `${stopped} ${stopped === 1 ? 'mailbox' : 'mailboxes'} stopped` : null
            ].filter(Boolean).join(', ')

    const network = (platform: 'linkedin' | 'bluesky' | 'instagram') => ({
        name: PLATFORM_LABEL[platform],
        icon: PLATFORM_ICON[platform],
        doing: connected(platform) ? waitingText(drafts(platform)) : 'No account connected',
        decides: DECIDES[props.autonomy[platform]]
    })

    return [
        { name: 'Email', icon: 'i-lucide-mail', doing: email, decides: DECIDES[props.autonomy.email] },
        network('linkedin'),
        { name: 'X', icon: PLATFORM_ICON.x, doing: waitingText(drafts('x')), decides: 'You post' },
        network('bluesky'),
        network('instagram'),
        { name: 'Reddit', icon: 'line-md:reddit', doing: waitingText(props.review.redditReplies.length), decides: 'You post' }
    ]
})

const decidingRecommendation = ref<string | null>(null)

function decideRecommendation (recommendation: Recommendation, status: 'done' | 'archived') {
    decidingRecommendation.value = recommendation.key
    router.put(recommendationRoutes.status.url({ project: page.props.currentProject!.slug, key: recommendation.key }), { status }, {
        preserveScroll: true,
        onSuccess: () => toast.add({ title: status === 'done' ? 'Marked as done' : 'Dismissed', color: 'neutral' }),
        onFinish: () => decidingRecommendation.value = null
    })
}

function discussRecommendations () {
    openEvieChat('Let\'s discuss the open ideas.')
}

// The run has no live tick from the server, only a start time: a plain "since
// HH:MM" reads honestly, rather than a counter that implies a poll this page
// does not do.
function since (value: string | null) {
    return value === null ? '' : `since ${new Date(value).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })}`
}
</script>

<template>
    <Head title="Dashboard" />

    <div class="space-y-8 p-4 md:p-6">
        <PageHeader :title="headline">
            <template #actions>
                <UButton
                    :to="relativeUrl(targets.index.url({ project: page.props.currentProject!.slug }))"
                    icon="i-lucide-radar"
                    color="neutral"
                    variant="subtle"
                    label="Find more customers"
                />
                <UButton
                    icon="i-lucide-sparkles"
                    color="neutral"
                    variant="subtle"
                    label="Ask Evie"
                    @click="openEvieChat()"
                />
            </template>
        </PageHeader>

        <!-- The one search spending budget right now, in a sentence. -->
        <div
            v-if="runningDiscoveryRun"
            class="-mt-5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted"
        >
            <UIcon
                name="i-lucide-loader-circle"
                class="size-4 shrink-0 animate-spin text-primary motion-reduce:animate-none"
            />
            <span class="min-w-0 flex-1 basis-60 sm:flex-none">
                Searching{{ runningDiscoveryRun.target_profile_name ? ` for ${runningDiscoveryRun.target_profile_name}` : '' }}:
                {{ runningDiscoveryRun.candidates_found }} {{ runningDiscoveryRun.candidates_found === 1 ? 'candidate' : 'candidates' }} found {{ since(runningDiscoveryRun.started_at) }}.
            </span>
            <UButton
                color="neutral"
                variant="link"
                size="xs"
                label="Stop"
                @click="router.post(discoveryRuns.cancel.url({ project: page.props.currentProject!.slug, discovery_run: runningDiscoveryRun.id }), {}, { preserveScroll: true })"
            />
        </div>

        <UAlert
            v-if="onboarding"
            color="primary"
            variant="subtle"
            icon="i-lucide-compass"
            title="Finish setting up"
            description="Your site has been read, or is being read. Agree with what it understood and the search starts. That is the whole setup."
            :actions="[{ label: 'Continue', to: relativeUrl(onboardingRoute.url({ project: page.props.currentProject!.slug })), color: 'primary', variant: 'solid' }]"
        />

        <section
            v-if="waiting"
            id="review"
            aria-label="Waiting for you"
            class="grid grid-cols-1 overflow-hidden rounded-xl ring ring-default lg:grid-cols-[20rem_minmax(0,1fr)]"
        >
            <div class="border-default bg-muted max-lg:border-b lg:border-e">
                <h3 class="flex items-center gap-2 px-4 py-3 font-semibold text-highlighted">
                    <UIcon
                        name="i-lucide-list-checks"
                        class="size-4 text-primary"
                    />
                    Waiting for you
                </h3>

                <div class="max-h-[32rem] overflow-y-auto">
                    <!-- Companies are approved on their own screen: there can
                         be hundreds, and they are judged side by side. -->
                    <ULink
                        v-if="newLeadsCount > 0"
                        :to="relativeUrl(companies.index.url({ project: page.props.currentProject!.slug }, { query: { view: 'awaiting' } }))"
                        class="flex items-center gap-3 border-t border-default px-4 py-3 hover:bg-elevated"
                    >
                        <UIcon
                            name="i-lucide-building-2"
                            class="size-5 shrink-0 text-muted"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block text-xs text-muted">Companies</span>
                            <span class="block text-sm font-medium text-highlighted">{{ newLeadsCount }} {{ newLeadsCount === 1 ? 'contact' : 'contacts' }} to approve</span>
                        </span>
                        <UIcon
                            name="i-lucide-arrow-right"
                            class="size-4 shrink-0 text-dimmed"
                        />
                    </ULink>

                    <button
                        v-for="item in reviewItems"
                        :key="`${item.kind}:${item.id}`"
                        type="button"
                        :aria-pressed="item === current"
                        class="flex w-full cursor-pointer items-center gap-3 border-t border-default px-4 py-3 text-left"
                        :class="item === current ? 'bg-primary/10' : 'hover:bg-elevated'"
                        @click="pick(item)"
                    >
                        <UIcon
                            :name="item.icon"
                            class="size-5 shrink-0"
                            :class="item === current ? 'text-primary' : 'text-muted'"
                        />
                        <span class="min-w-0 flex-1">
                            <span class="block text-xs text-muted">{{ item.label }}</span>
                            <span class="block truncate text-sm font-medium text-highlighted">{{ item.title }}</span>
                        </span>
                    </button>
                </div>
            </div>

            <div
                ref="pane"
                class="min-w-0"
            >
                <div
                    v-if="reviewConversation"
                    class="flex max-h-[36rem] min-h-96 flex-col"
                >
                    <ConversationPanel
                        :key="reviewConversation.id"
                        :conversation="reviewConversation"
                        :sent="false"
                    />
                </div>
                <div
                    v-else-if="current"
                    class="[&>*]:ring-0"
                >
                    <RedditThreadCard
                        v-if="reviewThread"
                        :key="reviewThread.permalink"
                        :thread="reviewThread"
                    />
                    <SocialPostCard
                        v-else-if="reviewSocialPost"
                        :key="reviewSocialPost.id"
                        :post="reviewSocialPost"
                        :accounts="review.socialAccounts.filter(account => account.platform === reviewSocialPost!.platform)"
                    />
                    <ArticleCard
                        v-else-if="reviewArticle"
                        :key="reviewArticle.id"
                        :article="reviewArticle"
                        expanded
                    />
                </div>
                <p
                    v-else
                    class="p-6 text-sm text-muted"
                >
                    Companies found by the search are waiting for your yes. Nothing is sent to them before that.
                </p>
            </div>
        </section>

        <section
            v-else
            id="review"
            class="flex items-center gap-3 rounded-xl p-5 ring ring-default"
        >
            <UIcon
                name="i-lucide-circle-check"
                class="size-6 shrink-0 text-success"
            />
            <p class="text-sm text-muted">
                Nothing to decide. New drafts and replies show up here as Eveil produces them.
            </p>
        </section>

        <section aria-label="Email results">
            <h3 class="mb-3 font-semibold text-highlighted">
                Email results, all time
            </h3>
            <ResultsStrip :steps="funnel" />
        </section>

        <section aria-label="Your channels">
            <h3 class="mb-2 font-semibold text-highlighted">
                Your channels
            </h3>
            <ul class="divide-y divide-default border-y border-default">
                <li
                    v-for="channel in channels"
                    :key="channel.name"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-sm"
                >
                    <span class="flex w-32 items-center gap-2.5 font-medium text-highlighted">
                        <UIcon
                            :name="channel.icon"
                            class="size-5 shrink-0 text-muted"
                        />
                        {{ channel.name }}
                    </span>
                    <span class="min-w-0 flex-1 text-muted">{{ channel.doing }}</span>
                    <ULink
                        :to="relativeUrl(autonomySettings.edit.url({ project: page.props.currentProject!.slug }))"
                        class="flex items-center gap-1.5 text-primary max-sm:w-full max-sm:ps-7.5"
                    >
                        <UIcon
                            :name="channel.decides === 'Eveil, on its own' ? 'i-lucide-zap' : 'i-lucide-user-check'"
                            class="size-4 shrink-0"
                        />
                        {{ channel.decides }}
                    </ULink>
                </li>
            </ul>
        </section>

        <section
            v-if="openRecommendations.length"
            aria-label="Ideas"
        >
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h3 class="flex items-center gap-2 font-semibold text-highlighted">
                    <UIcon
                        name="i-lucide-lightbulb"
                        class="size-4 text-primary"
                    />
                    Ideas
                </h3>
                <UButton
                    class="ms-auto"
                    icon="i-lucide-sparkles"
                    color="neutral"
                    variant="ghost"
                    size="xs"
                    label="Discuss with Evie"
                    @click="discussRecommendations"
                />
                <UButton
                    icon="i-lucide-radar"
                    color="neutral"
                    variant="ghost"
                    size="xs"
                    label="All insights"
                    :to="relativeUrl(insightRoutes.index.url({ project: page.props.currentProject!.slug }))"
                />
            </div>

            <div class="grid grid-cols-1 gap-3 lg:grid-cols-2 2xl:grid-cols-3">
                <div
                    v-for="recommendation in openRecommendations"
                    :key="recommendation.key"
                    class="flex flex-col gap-2 rounded-lg p-4 text-sm ring ring-default"
                >
                    <p class="font-medium text-highlighted">
                        {{ recommendation.idea }}
                    </p>
                    <p class="line-clamp-3 text-muted">
                        {{ recommendation.evidence }}
                    </p>
                    <div class="mt-auto flex flex-wrap items-center gap-2">
                        <span class="text-xs text-muted">{{ recommendation.impact }} impact, {{ recommendation.effort }} effort</span>
                        <UButton
                            class="ms-auto"
                            color="neutral"
                            variant="ghost"
                            size="xs"
                            icon="i-lucide-x"
                            label="Reject"
                            :loading="decidingRecommendation === recommendation.key"
                            @click="decideRecommendation(recommendation, 'archived')"
                        />
                        <UButton
                            color="neutral"
                            variant="subtle"
                            size="xs"
                            icon="i-lucide-check"
                            label="Done"
                            :loading="decidingRecommendation === recommendation.key"
                            @click="decideRecommendation(recommendation, 'done')"
                        />
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
