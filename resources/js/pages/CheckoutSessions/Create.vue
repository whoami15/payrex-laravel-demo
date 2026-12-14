<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { ExternalLink } from 'lucide-vue-next';
import { computed } from 'vue';
import LineItemList from './components/LineItemList.vue';
import CodeBlock from '@/components/CodeBlock.vue';
import InputError from '@/components/InputError.vue';
import OtherErrors from '@/components/OtherErrors.vue';
import ToggleGrid from '@/components/ToggleGrid.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/AppLayout.vue';
import { php, toPhpArguments, toPhpImports } from '@/lib/formatters';
import { paymentMethodOptions } from '@/lib/paymentMethods';

const props = defineProps({
    products: { type: Array, required: true },
    customers: { type: Array, required: true },
});

const breadcrumbs = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Checkout Sessions', href: '/checkout-sessions' },
    { title: 'Create' },
];

const form = useForm({
    line_items: [],
    description: '',
    payment_methods: ['card', 'gcash'],
    user_id: '',
    redirect_now: false,
});

function addProduct(product) {
    const existing = form.line_items.find(
        (item) => item.product_id === product.id,
    );
    if (existing) {
        existing.quantity++;
        return;
    }

    form.line_items.push({
        product_id: product.id,
        name: product.name,
        price: product.price,
        image: product.image,
        quantity: 1,
    });
}

function removeLineItem(index) {
    form.line_items.splice(index, 1);
}

function updateLineItemQuantity(index, delta) {
    const item = form.line_items[index];
    if (!item) return;
    item.quantity = Math.max(1, item.quantity + delta);
}

function togglePaymentMethod(method) {
    form.payment_methods = form.payment_methods.includes(method)
        ? form.payment_methods.filter((m) => m !== method)
        : [...form.payment_methods, method];
}

const selectedCustomer = computed(() => {
    if (!form.user_id) return null;
    return props.customers.find((c) => c.id === parseInt(form.user_id));
});

function submit(redirectNow = false) {
    form.redirect_now = redirectNow;
    form.transform((data) => ({
        ...data,
        line_items: data.line_items.map(({ product_id, quantity }) => ({
            product_id,
            quantity,
        })),
    })).post('/checkout-sessions');
}

const liveCode = computed(() => {
    const params = {};

    if (form.line_items.length) {
        params.line_items = form.line_items.map((item) => ({
            name: item.name,
            amount: item.price,
            quantity: item.quantity,
        }));
    }

    params.success_url = php("route('checkout.success')");
    params.cancel_url = php("route('checkout.cancel')");

    if (form.payment_methods.length) {
        params.payment_methods = form.payment_methods;
    }

    if (selectedCustomer.value) {
        params.customer_id = selectedCustomer.value.payrex_customer_id
            ? selectedCustomer.value.payrex_customer_id
            : php('$user->ensurePayrexCustomerId()');
    }

    if (form.description) params.description = form.description;

    return `${toPhpImports(['LegionHQ\\LaravelPayrex\\Facades\\Payrex'])}\n\n$checkout = Payrex::checkoutSessions()->create${toPhpArguments(params)};\n\nreturn $checkout->redirect();`;
});
</script>

<template>
    <Head title="Create Checkout Session" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="page-enter flex flex-1 flex-col gap-6 p-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Create Checkout Session
                </h1>
                <p class="text-sm text-muted-foreground">
                    Redirect customers to a PayRex-hosted payment page.
                </p>
            </div>

            <div class="grid gap-6 xl:grid-cols-5">
                <form
                    class="min-w-0 divide-y rounded-xl border bg-card xl:col-span-3"
                    @submit.prevent="submit()"
                >
                    <div class="grid gap-4 p-5 sm:grid-cols-[200px_1fr]">
                        <div>
                            <p class="text-sm font-medium">Line Items</p>
                            <p class="text-sm text-muted-foreground">
                                Products to include in the checkout.
                            </p>
                        </div>
                        <div class="min-w-0 space-y-3">
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    v-for="product in products"
                                    :key="product.id"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="font-medium"
                                    @click="addProduct(product)"
                                >
                                    {{ product.name }}
                                </Button>
                            </div>
                            <LineItemList
                                :line-items="form.line_items"
                                @remove="removeLineItem"
                                @update-quantity="updateLineItemQuantity"
                            />
                            <InputError :message="form.errors.line_items" />
                        </div>
                    </div>

                    <div class="grid gap-4 p-5 sm:grid-cols-[200px_1fr]">
                        <div>
                            <p class="text-sm font-medium">Details</p>
                            <p class="text-sm text-muted-foreground">
                                Optional settings for the session.
                            </p>
                        </div>
                        <div class="min-w-0 space-y-3">
                            <div class="space-y-2">
                                <Label for="description">Description</Label>
                                <Input
                                    id="description"
                                    v-model="form.description"
                                    type="text"
                                    placeholder="Order description"
                                />
                                <InputError
                                    :message="form.errors.description"
                                />
                            </div>
                            <div class="space-y-2">
                                <Label for="user_id">Customer</Label>
                                <Select id="user_id" v-model="form.user_id">
                                    <SelectTrigger class="w-full">
                                        <SelectValue
                                            placeholder="No customer"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="c in customers"
                                            :key="c.id"
                                            :value="String(c.id)"
                                        >
                                            {{ c.name }} ({{ c.email }}){{
                                                c.payrex_customer_id
                                                    ? ''
                                                    : ' — new'
                                            }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.user_id" />
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-4 p-5 sm:grid-cols-[200px_1fr]">
                        <div>
                            <p class="text-sm font-medium">Payment Methods</p>
                            <p class="text-sm text-muted-foreground">
                                Methods available at checkout.
                            </p>
                        </div>
                        <div class="min-w-0">
                            <ToggleGrid
                                :options="paymentMethodOptions"
                                :selected="form.payment_methods"
                                @toggle="togglePaymentMethod"
                            />
                            <InputError
                                :message="form.errors.payment_methods"
                            />
                        </div>
                    </div>

                    <div class="grid gap-4 p-5 sm:grid-cols-[200px_1fr]">
                        <OtherErrors
                            class="sm:col-start-2"
                            :errors="form.errors"
                            :fields="[
                                'line_items',
                                'description',
                                'user_id',
                                'payment_methods',
                            ]"
                        />
                        <div class="flex flex-wrap gap-2 sm:col-start-2">
                            <Button
                                type="submit"
                                :disabled="form.processing"
                                class="flex-1"
                            >
                                <Spinner
                                    v-if="form.processing && !form.redirect_now"
                                />
                                Create &amp; View Details
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="form.processing"
                                class="flex-1"
                                @click="submit(true)"
                            >
                                <Spinner
                                    v-if="form.processing && form.redirect_now"
                                />
                                <ExternalLink v-else class="size-4" />
                                Create &amp; Redirect Now
                            </Button>
                        </div>
                    </div>
                </form>

                <div class="xl:col-span-2">
                    <div class="xl:sticky xl:top-4">
                        <CodeBlock title="API Call Preview" :code="liveCode" />
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
