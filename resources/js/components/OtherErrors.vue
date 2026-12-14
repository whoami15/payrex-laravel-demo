<script setup>
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';

const props = defineProps({
    errors: { type: Object, required: true },
    fields: { type: Array, required: true },
});

// PayRex names its own parameters, such as customer_id, which may not match a field of the form.
const otherErrors = computed(() =>
    Object.entries(props.errors).filter(([key]) => !props.fields.includes(key)),
);
</script>

<template>
    <div v-if="otherErrors.length" class="space-y-1">
        <InputError
            v-for="[key, message] in otherErrors"
            :key="key"
            :message="message"
        />
    </div>
</template>
