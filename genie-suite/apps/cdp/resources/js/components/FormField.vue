<script setup lang="ts">
import { Label } from '@genie/ui/components/label';

defineProps<{ id: string; label: string; error?: string }>();
</script>

<template>
    <div class="grid gap-2">
        <Label :for="id">{{ label }}</Label>
        <slot />
        <p v-if="error" class="text-sm text-destructive">{{ error }}</p>
    </div>
</template>
