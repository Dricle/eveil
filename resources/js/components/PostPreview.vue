<script setup lang="ts">
import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import type { SocialAccount, SocialPlatform } from '@/types'

// What the post will look like on its network: the real text, the media that
// goes out with it and the account it goes out from. An approximation of each
// feed, never invented likes, comments or handles.
const props = defineProps<{
    platform: SocialPlatform
    body: string
    account?: Pick<SocialAccount, 'display_name' | 'handle'> | null
    imageUrl?: string | null
    videoUrl?: string | null
    videoSize?: [number, number]
    /** When it went out. A draft reads "now", as it would on publishing. */
    publishedAt?: string | null
}>()

const page = usePage()

// X has no connected account, so the project stands in for the author.
const name = computed(() => props.account?.display_name || page.props.currentProject!.name)
const handle = computed(() => props.account?.handle ?? null)

// Links, hashtags and mentions are coloured as the feeds colour them. Split
// into spans rather than built as HTML: the body is somebody's text.
const parts = computed(() => props.body
    .split(/(https?:\/\/\S+|(?<![\w/])[#@][\p{L}\p{N}_.]*[\p{L}\p{N}_])/u)
    .map((text, index) => ({ text, link: index % 2 === 1 })))

const when = computed(() => props.publishedAt ? new Date(props.publishedAt).toLocaleDateString() : 'now')

const SKIN = {
    linkedin: {
        frame: 'max-w-[35rem] rounded-lg border-[#e0dfdc] bg-white text-[#191919] dark:border-[#38434f] dark:bg-[#1b1f23] dark:text-[#e9e9ea]',
        link: 'text-[#0a66c2] dark:text-[#71b7fb]',
        avatar: 'rounded-full',
        actions: [['i-lucide-thumbs-up', 'Like'], ['i-lucide-message-square', 'Comment'], ['i-lucide-repeat-2', 'Repost'], ['i-lucide-send', 'Send']]
    },
    x: {
        frame: 'max-w-[37.5rem] rounded-2xl border-[#eff3f4] bg-white text-[#0f1419] dark:border-[#2f3336] dark:bg-black dark:text-[#e7e9ea]',
        link: 'text-[#1d9bf0]',
        avatar: 'rounded-full',
        actions: [['i-lucide-message-circle', 'Reply'], ['i-lucide-repeat-2', 'Repost'], ['i-lucide-heart', 'Like'], ['i-lucide-bookmark', 'Bookmark'], ['i-lucide-share', 'Share']]
    },
    bluesky: {
        frame: 'max-w-[37.5rem] rounded-xl border-[#dce2ea] bg-white text-[#0b0f14] dark:border-[#2e3a4a] dark:bg-[#161e27] dark:text-[#f1f3f5]',
        link: 'text-[#0085ff]',
        avatar: 'rounded-full',
        actions: [['i-lucide-message-circle', 'Reply'], ['i-lucide-repeat-2', 'Repost'], ['i-lucide-heart', 'Like'], ['i-lucide-share', 'Share']]
    },
    instagram: {
        frame: 'max-w-[29rem] rounded-lg border-[#dbdbdb] bg-white text-black dark:border-[#262626] dark:bg-black dark:text-[#f5f5f5]',
        link: 'text-[#00376b] dark:text-[#e0f1ff]',
        avatar: 'rounded-full ring-2 ring-[#d62976] ring-offset-2 ring-offset-white dark:ring-offset-black',
        actions: [['i-lucide-heart', 'Like'], ['i-lucide-message-circle', 'Comment'], ['i-lucide-send', 'Share']]
    }
} as const

const skin = computed(() => SKIN[props.platform])
const instagram = computed(() => props.platform === 'instagram')
</script>

<template>
    <article
        class="w-full overflow-hidden border text-sm leading-normal"
        :class="skin.frame"
        :aria-label="`Preview of the ${platform} post`"
    >
        <header class="flex items-center gap-3 p-3">
            <span
                class="grid size-10 shrink-0 place-items-center bg-[#8a99a6] font-semibold text-white"
                :class="skin.avatar"
                aria-hidden="true"
            >{{ name.charAt(0).toUpperCase() }}</span>
            <div class="min-w-0 flex-1">
                <p class="truncate font-semibold">
                    {{ instagram && handle ? handle : name }}
                    <span
                        v-if="handle && (platform === 'x' || platform === 'bluesky')"
                        class="font-normal opacity-60"
                    >@{{ handle }}</span>
                </p>
                <p
                    v-if="!instagram"
                    class="flex items-center gap-1 text-xs opacity-60"
                >
                    {{ when }}
                    <UIcon
                        v-if="platform === 'linkedin'"
                        name="i-lucide-globe"
                        class="size-3"
                    />
                </p>
            </div>
            <UIcon
                name="i-lucide-ellipsis"
                class="size-5 shrink-0 opacity-60"
            />
        </header>

        <!-- Instagram leads with the picture and puts the words under it. -->
        <p
            v-if="!instagram"
            class="whitespace-pre-wrap break-words px-3 pb-3"
        >
            <span
                v-for="(part, index) in parts"
                :key="index"
                :class="part.link ? skin.link : undefined"
            >{{ part.text }}</span>
        </p>

        <video
            v-if="videoUrl"
            :key="videoUrl"
            :src="videoUrl"
            controls
            playsinline
            preload="metadata"
            class="max-h-[32rem] w-full bg-black"
            :style="videoSize ? { aspectRatio: `${videoSize[0]} / ${videoSize[1]}` } : undefined"
        />
        <img
            v-else-if="imageUrl"
            :src="imageUrl"
            alt="The image published with this post"
            class="w-full"
        >
        <div
            v-else-if="instagram"
            class="grid aspect-square w-full place-items-center bg-black/5 dark:bg-white/5"
        >
            <span class="flex flex-col items-center gap-2 opacity-60">
                <UIcon
                    name="i-lucide-image"
                    class="size-8"
                />
                No image yet
            </span>
        </div>

        <footer
            class="flex items-center gap-1 px-3 py-2 opacity-60"
            :class="instagram ? 'justify-start gap-4' : 'justify-between border-t border-current/10'"
            aria-hidden="true"
        >
            <span
                v-for="[icon, label] in skin.actions"
                :key="label"
                class="flex items-center gap-1.5 py-1 text-xs font-semibold"
            >
                <UIcon
                    :name="icon"
                    :class="instagram ? 'size-6' : 'size-4'"
                />
                <span
                    v-if="platform === 'linkedin'"
                    class="max-sm:hidden"
                >{{ label }}</span>
            </span>
            <UIcon
                v-if="instagram"
                name="i-lucide-bookmark"
                class="ml-auto size-6"
            />
        </footer>

        <p
            v-if="instagram"
            class="whitespace-pre-wrap break-words px-3 pb-3"
        >
            <strong class="me-1">{{ handle ?? name }}</strong><span
                v-for="(part, index) in parts"
                :key="index"
                :class="part.link ? skin.link : undefined"
            >{{ part.text }}</span>
        </p>
    </article>
</template>
