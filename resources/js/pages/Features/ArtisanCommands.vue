<script setup>
import { Head } from '@inertiajs/vue3';
import { Terminal } from 'lucide-vue-next';
import CodeBlock from '@/components/CodeBlock.vue';
import FeatureHeader from '@/components/FeatureHeader.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/AppLayout.vue';

const breadcrumbs = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Feature Showcase' },
    { title: 'Artisan Commands' },
];

const commands = [
    {
        name: 'payrex:install',
        description:
            'Publish the config file and the migration, and offer to run your migrations.',
        example: 'php artisan payrex:install',
    },
    {
        name: 'payrex:webhook-create',
        description:
            'Interactively create a new webhook endpoint. Prompts for URL, events, and description.',
        example: 'php artisan payrex:webhook-create',
    },
    {
        name: 'payrex:webhook-list',
        description: 'List all webhook endpoints registered with PayRex.',
        example: 'php artisan payrex:webhook-list',
    },
    {
        name: 'payrex:webhook-test {type?}',
        description:
            'Send a fake webhook event to your listeners, with the fields you set with --data.',
        example:
            'php artisan payrex:webhook-test payment_intent.succeeded --data=amount=50000',
    },
    {
        name: 'about --only=payrex',
        description:
            'Show the package version, the mode of your keys, and the webhook route.',
        example: 'php artisan about --only=payrex',
    },
];
</script>

<template>
    <Head title="Artisan Commands" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="page-enter flex flex-1 flex-col gap-6 p-4">
            <FeatureHeader
                title="Artisan Commands"
                docs="guide/artisan-commands"
            >
                The package has Artisan commands to create and list webhook
                endpoints, and to test your listeners without PayRex.
            </FeatureHeader>

            <Card>
                <CardHeader>
                    <div class="flex items-center gap-3">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted"
                        >
                            <Terminal class="size-5 text-muted-foreground" />
                        </div>
                        <div>
                            <CardTitle class="text-sm font-medium">
                                Available Commands
                            </CardTitle>
                            <p class="text-sm text-muted-foreground">
                                {{ commands.length }} commands for setup,
                                webhook endpoints and testing.
                            </p>
                        </div>
                    </div>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div
                        v-for="cmd in commands"
                        :key="cmd.name"
                        class="space-y-2"
                    >
                        <div>
                            <code class="text-sm font-semibold">{{
                                cmd.name
                            }}</code>
                            <p class="mt-0.5 text-sm text-muted-foreground">
                                {{ cmd.description }}
                            </p>
                        </div>
                        <CodeBlock lang="bash" :code="cmd.example" />
                    </div>
                </CardContent>
            </Card>
        </div>
    </AppLayout>
</template>
