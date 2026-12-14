<script setup>
import { Deferred, Head, router, useHttp } from '@inertiajs/vue3';
import { AlertCircle, Trash2, Wallet, Zap } from 'lucide-vue-next';
import { computed, markRaw, nextTick, onMounted, shallowRef } from 'vue';
import CodeBlock from '@/components/CodeBlock.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import FeatureHeader from '@/components/FeatureHeader.vue';
import ToggleGrid from '@/components/ToggleGrid.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatSnakeCase, formatTimestamp } from '@/lib/formatters';
import { paymentMethodOptions } from '@/lib/paymentMethods';

const props = defineProps({
    user: { type: Object, required: true },
    publicKey: { type: String, default: '' },
    supportedPaymentMethods: { type: Array, required: true },
    paymentMethods: { type: Object, default: undefined },
});

const breadcrumbs = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Feature Showcase' },
    { title: 'Saved Payment Methods' },
];

const methodOptions = computed(() =>
    paymentMethodOptions.filter((option) =>
        props.supportedPaymentMethods.includes(option.value),
    ),
);

const http = useHttp({ payment_methods: [...props.supportedPaymentMethods] });
const consent = shallowRef(false);
const setup = shallowRef(null);
const saving = shallowRef(false);
const errorMessage = shallowRef('');
const setupStatus = shallowRef(null);

function toggleMethod(method) {
    http.payment_methods = http.payment_methods.includes(method)
        ? http.payment_methods.filter((m) => m !== method)
        : [...http.payment_methods, method];
}

function cancelSetup() {
    setup.value = null;
    errorMessage.value = '';
}

function startSetup() {
    if (!consent.value || http.payment_methods.length === 0) return;

    if (typeof window.Payrex !== 'function') {
        errorMessage.value =
            'PayRex.js failed to load. Check your connection and reload the page.';
        return;
    }

    errorMessage.value = '';
    setupStatus.value = null;

    http.post('/features/saved-payment-methods/setup-intent', {
        onSuccess: async (data) => {
            const payrex = window.Payrex(props.publicKey);
            const elements = payrex.elements({
                clientSecret: data.client_secret,
            });
            const paymentElement = elements.create('payment', {
                layout: 'accordion',
            });

            setup.value = {
                payrex: markRaw(payrex),
                elements: markRaw(elements),
                returnUrl: data.return_url,
            };

            await nextTick();
            paymentElement.mount('#setup-payment-element');
        },
        onError: (errors) => {
            errorMessage.value =
                errors.error ||
                errors.message ||
                'Could not start saving a payment method.';
        },
    });
}

async function savePaymentMethod() {
    if (!setup.value) return;

    saving.value = true;
    errorMessage.value = '';

    try {
        await setup.value.payrex.attachPaymentMethod({
            elements: setup.value.elements,
            options: { return_url: setup.value.returnUrl },
        });

        // PayRex redirects the customer when the account is saved, so this is
        // only reached when it wasn't. PayRex's form shows the reason.
        errorMessage.value =
            'Your account was not saved. Check the form and try again.';
    } catch (error) {
        errorMessage.value =
            error?.message ?? 'Saving the payment method failed.';
    } finally {
        saving.value = false;
    }
}

function showSetupStatus(status) {
    setupStatus.value = status;
    setup.value = null;
    consent.value = false;
    router.reload({ only: ['paymentMethods'] });
}

onMounted(async () => {
    const clientSecret = new URLSearchParams(window.location.search).get(
        'setup_intent_client_secret',
    );

    if (!clientSecret || !props.publicKey) return;

    if (typeof window.Payrex !== 'function') {
        errorMessage.value =
            'PayRex.js failed to load. Could not check the setup intent status.';
        return;
    }

    try {
        const setupIntent = await window
            .Payrex(props.publicKey)
            .getSetupIntent(clientSecret);

        showSetupStatus(setupIntent.status);
    } catch (error) {
        errorMessage.value =
            error?.message ?? 'Could not verify the saved payment method.';
    } finally {
        window.history.replaceState({}, '', window.location.pathname);
    }
});

const chargeAmounts = shallowRef({});
const chargingId = shallowRef(null);
const deletingId = shallowRef(null);
const chargeError = shallowRef('');

function setChargeAmount(id, value) {
    chargeAmounts.value = { ...chargeAmounts.value, [id]: value };
}

function charge(method) {
    chargingId.value = method.id;
    chargeError.value = '';

    router.post(
        `/features/saved-payment-methods/${method.id}/charge`,
        {
            amount: parseFloat(chargeAmounts.value[method.id] ?? ''),
            description: 'Charge on a saved payment method',
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                chargeError.value =
                    Object.values(errors)[0] ||
                    'Could not charge the payment method.';
            },
            onFinish: () => {
                chargingId.value = null;
            },
        },
    );
}

function deleteMethod(id) {
    deletingId.value = id;

    router.delete(`/features/saved-payment-methods/${id}`, {
        preserveScroll: true,
        onFinish: () => {
            deletingId.value = null;
        },
    });
}

function methodLabel(type) {
    return (
        paymentMethodOptions.find((option) => option.value === type)?.label ??
        formatSnakeCase(type)
    );
}

function methodSummary(method) {
    return (
        method.details?.phone ??
        method.details?.last4 ??
        method.details?.status ??
        method.type
    );
}

const statusMessages = {
    succeeded: 'Payment method saved.',
    processing: 'Saving is still in progress. Refresh in a moment.',
    awaiting_payment_method: 'Saving failed. Try again or pick another method.',
};
</script>

<template>
    <Head title="Saved Payment Methods" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="page-enter flex flex-1 flex-col gap-6 p-4">
            <FeatureHeader
                title="Saved Payment Methods"
                docs="guide/saved-payment-methods"
                controller="app/Http/Controllers/Feature/SavedPaymentMethodsController.php"
            >
                Save a customer's GCash or Maya account with a setup intent,
                then charge it later without the customer present. Setup intents
                are in closed beta at PayRex; live mode needs PayRex to enable
                them.
            </FeatureHeader>

            <div
                v-if="!publicKey"
                class="flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/50 dark:bg-amber-950/50"
            >
                <AlertCircle
                    class="size-5 shrink-0 text-amber-600 dark:text-amber-400"
                />
                <p class="text-sm">
                    Set <code>PAYREX_PUBLIC_KEY</code> in your
                    <code>.env</code> to load PayRex.js.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div class="min-w-0 space-y-6">
                    <div class="rounded-xl border bg-card">
                        <div class="flex items-start gap-4 p-6">
                            <div
                                class="flex size-12 shrink-0 items-center justify-center rounded-lg bg-muted"
                            >
                                <Wallet class="size-6 text-muted-foreground" />
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold">
                                    Save a payment method
                                </h2>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Saved to
                                    <code>{{
                                        user.payrex_customer_id ??
                                        'a new PayRex customer'
                                    }}</code>
                                    for {{ user.name }}.
                                </p>
                            </div>
                        </div>

                        <div class="space-y-4 border-t px-6 py-4">
                            <template v-if="!setup">
                                <ToggleGrid
                                    :options="methodOptions"
                                    :selected="http.payment_methods"
                                    @toggle="toggleMethod"
                                />

                                <Label class="flex items-center gap-3">
                                    <Checkbox v-model="consent" />
                                    <span class="text-sm">
                                        Save my payment method for future
                                        payments
                                    </span>
                                </Label>

                                <Button
                                    size="sm"
                                    :disabled="
                                        http.processing ||
                                        !consent ||
                                        !publicKey ||
                                        http.payment_methods.length === 0
                                    "
                                    @click="startSetup"
                                >
                                    <Spinner v-if="http.processing" />
                                    Continue
                                </Button>
                            </template>

                            <template v-else>
                                <div id="setup-payment-element" />

                                <div class="flex items-center gap-2">
                                    <Button
                                        size="sm"
                                        :disabled="saving"
                                        @click="savePaymentMethod"
                                    >
                                        <Spinner v-if="saving" />
                                        Save payment method
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        :disabled="saving"
                                        @click="cancelSetup"
                                    >
                                        Cancel
                                    </Button>
                                </div>
                            </template>

                            <p
                                v-if="errorMessage"
                                class="text-sm text-red-600 dark:text-red-400"
                            >
                                {{ errorMessage }}
                            </p>

                            <p
                                v-if="setupStatus"
                                class="text-sm text-muted-foreground"
                            >
                                {{
                                    statusMessages[setupStatus] ??
                                    `Setup intent status: ${setupStatus}`
                                }}
                            </p>
                        </div>
                    </div>

                    <div class="rounded-xl border bg-card">
                        <div class="flex items-start gap-4 p-6">
                            <div
                                class="flex size-12 shrink-0 items-center justify-center rounded-lg bg-muted"
                            >
                                <Zap class="size-6 text-muted-foreground" />
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold">
                                    Saved methods
                                </h2>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Charge one without the customer present, or
                                    remove it.
                                </p>
                            </div>
                        </div>

                        <div class="border-t">
                            <Deferred data="paymentMethods">
                                <template #fallback>
                                    <div class="space-y-3 px-6 py-4">
                                        <Skeleton
                                            v-for="i in 2"
                                            :key="i"
                                            class="h-10 w-full"
                                        />
                                    </div>
                                </template>

                                <div
                                    v-if="paymentMethods?.error"
                                    class="px-6 py-4 text-sm break-words text-destructive"
                                >
                                    {{ paymentMethods.error }}
                                </div>

                                <EmptyState
                                    v-else-if="
                                        !paymentMethods ||
                                        paymentMethods.data.length === 0
                                    "
                                    :icon="Wallet"
                                    title="No saved payment methods"
                                    description="Save one above to charge it later."
                                />

                                <div v-else>
                                    <p
                                        v-if="chargeError"
                                        class="border-b px-6 py-3 text-sm text-destructive"
                                    >
                                        {{ chargeError }}
                                    </p>
                                    <ul class="divide-y">
                                        <li
                                            v-for="method in paymentMethods.data"
                                            :key="method.id"
                                            class="flex flex-col gap-3 px-6 py-4 xl:flex-row xl:items-center"
                                        >
                                            <div class="min-w-0 flex-1">
                                                <div
                                                    class="flex items-center gap-2"
                                                >
                                                    <span
                                                        class="text-sm font-medium"
                                                    >
                                                        {{
                                                            methodLabel(
                                                                method.type,
                                                            )
                                                        }}
                                                    </span>
                                                    <Badge variant="secondary">
                                                        {{
                                                            methodSummary(
                                                                method,
                                                            )
                                                        }}
                                                    </Badge>
                                                </div>
                                                <p
                                                    class="mt-1 inline-block max-w-full truncate font-mono text-xs text-muted-foreground"
                                                >
                                                    {{ method.id }} ·
                                                    {{
                                                        formatTimestamp(
                                                            method.created_at,
                                                        )
                                                    }}
                                                </p>
                                            </div>

                                            <div
                                                class="flex items-center gap-2"
                                            >
                                                <Input
                                                    type="number"
                                                    min="20"
                                                    step="0.01"
                                                    placeholder="Amount (₱)"
                                                    aria-label="Charge amount in pesos"
                                                    class="h-8 w-32"
                                                    :model-value="
                                                        chargeAmounts[method.id]
                                                    "
                                                    @update:model-value="
                                                        setChargeAmount(
                                                            method.id,
                                                            $event,
                                                        )
                                                    "
                                                />
                                                <Button
                                                    size="sm"
                                                    :disabled="
                                                        chargingId ===
                                                            method.id ||
                                                        !chargeAmounts[
                                                            method.id
                                                        ]
                                                    "
                                                    @click="charge(method)"
                                                >
                                                    <Spinner
                                                        v-if="
                                                            chargingId ===
                                                            method.id
                                                        "
                                                    />
                                                    Charge
                                                </Button>
                                                <ConfirmDialog
                                                    title="Remove this payment method?"
                                                    description="The customer has to save it again to be charged with it."
                                                    confirm-label="Remove"
                                                    variant="destructive"
                                                    @confirm="
                                                        deleteMethod(method.id)
                                                    "
                                                >
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        class="size-8"
                                                        aria-label="Remove payment method"
                                                        :disabled="
                                                            deletingId ===
                                                            method.id
                                                        "
                                                    >
                                                        <Spinner
                                                            v-if="
                                                                deletingId ===
                                                                method.id
                                                            "
                                                        />
                                                        <Trash2
                                                            v-else
                                                            class="size-4"
                                                        />
                                                    </Button>
                                                </ConfirmDialog>
                                            </div>
                                        </li>
                                    </ul>
                                </div>
                            </Deferred>
                        </div>
                    </div>
                </div>

                <div class="min-w-0 space-y-4">
                    <CodeBlock
                        title="1. Start a setup intent"
                        code="
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;

// Creates the PayRex customer first when the model has none
$setupIntent = $user->createPayrexSetupIntent(
    paymentMethods: ['gcash', 'maya'],
    usage: SetupIntentUsage::OffSession,
);

return ['client_secret' => $setupIntent->clientSecret];
                    "
                    />

                    <CodeBlock
                        title="2. Save it with PayRex.js"
                        lang="javascript"
                        code="
const payrex = window.Payrex(publicKey);
const elements = payrex.elements({ clientSecret });
elements.create('payment').mount('#payment-element');

await payrex.attachPaymentMethod({
    elements,
    options: { return_url: returnUrl },
});

// PayRex redirects to returnUrl when the account is saved,
// so this line is only reached when it wasn't
                    "
                    />

                    <CodeBlock
                        title="3. Charge it later"
                        code="
use LegionHQ\LaravelPayrex\Exceptions\ChargeUnconfirmedException;

// $id comes from the URL: look it up among the user's own methods
$method = $user->payrexPaymentMethods()
    ->collect()
    ->firstWhere('id', $id) ?? abort(404);

try {
    $paymentIntent = $user->chargeWithPayrex(
        15000, // in centavos: ₱150.00
        $method,
    );
} catch (ChargeUnconfirmedException $exception) {
    // No answer from PayRex: the customer may have been charged.
    // Retrieve this payment intent before you charge again
    $paymentIntent = $exception->paymentIntent;
}

// Usually still 'processing': the final state arrives as
// a PaymentIntentSucceeded webhook event
                    "
                    />

                    <CodeBlock
                        title="Testing"
                        code="
Payrex::fake([
    'GET customers/*/payment_methods' => [
        'data' => [['id' => 'pm_1']],
    ],
]);

$this->actingAs($user)
    ->post('/features/saved-payment-methods/pm_1/charge', [
        'amount' => 150,
    ]);

Payrex::assertSent(fn ($request) => $request->is(
    'POST', 'payment_intents/*/attach',
) && $request['payment_method_id'] === 'pm_1');
                    "
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
