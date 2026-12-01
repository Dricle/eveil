import { defineConfig } from 'vitepress';

export default defineConfig({
    title: 'Eveil Docs',
    description: 'How Eveil works, and how to self-host it: the open-source alternative to lemlist.',
    cleanUrls: true,
    themeConfig: {
        nav: [
            { text: 'Introduction', link: '/intro' },
            { text: 'Product', link: '/product/getting-started' },
            { text: 'Self-hosting', link: '/self-hosted/installation' },
            { text: 'eveil.cloud', link: 'https://eveil.cloud' },
        ],
        sidebar: {
            '/product/': [
                {
                    text: 'Using Eveil',
                    items: [
                        { text: 'Getting started', link: '/product/getting-started' },
                        { text: 'Autonomy levels', link: '/product/autonomy' },
                        { text: 'Improving campaigns', link: '/product/outreach' },
                        { text: 'How discovery finds companies', link: '/product/discovery' },
                        { text: 'Statuses and the inbox', link: '/product/statuses' },
                        { text: 'The timeline', link: '/product/timeline' },
                        { text: 'Chatting with Evie', link: '/product/evie' },
                        { text: 'Insights', link: '/product/insights' },
                        { text: 'Connecting a mailbox', link: '/product/mailboxes' },
                        { text: 'Posting to LinkedIn', link: '/product/linkedin' },
                        { text: 'Posting to X, Bluesky and Instagram', link: '/product/social' },
                        { text: 'Replying on Reddit', link: '/product/reddit' },
                        { text: 'SEO articles', link: '/product/seo' },
                        { text: 'Launching your product', link: '/product/launch' },
                        { text: 'Running ads', link: '/product/ads' },
                        { text: 'API', link: '/product/api' },
                        { text: 'Webhooks and CRM sync', link: '/product/webhooks' },
                        { text: 'Connecting services with Composio', link: '/product/integrations' },
                    ],
                },
            ],
            // Self-hosting is its own sidebar, shown only under /self-hosted/:
            // deliberately the LAST section a cloud user ever needs to open.
            '/self-hosted/': [
                {
                    text: 'Self-hosting',
                    items: [
                        { text: 'Installation', link: '/self-hosted/installation' },
                        { text: 'Configuration', link: '/self-hosted/configuration' },
                        // Directly after Configuration, which is where the
                        // sending mailbox gets connected: the next thing to
                        // know is that you are then the sender of record.
                        { text: 'What you are responsible for', link: '/self-hosted/responsibilities' },
                        { text: 'Commands', link: '/self-hosted/commands' },
                        { text: 'Updating', link: '/self-hosted/updating' },
                        { text: 'Backup', link: '/self-hosted/backup' },
                    ],
                },
            ],
        },
        socialLinks: [
            { icon: 'github', link: 'https://github.com/Dricle/eveil' },
        ],
        search: {
            provider: 'local',
        },
    },
});
