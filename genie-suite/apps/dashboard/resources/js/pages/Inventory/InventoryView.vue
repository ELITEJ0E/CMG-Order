<script setup lang="ts">
import DomainPageView from '@/components/dashboard/domain/DomainPageView.vue';
import { inventoryPage } from '@/data/domain-pages/inventory';
import type { DomainPageProps } from '@/types/domain-pages';

defineProps<DomainPageProps>();
</script>

<template>
    <DomainPageView :config="inventoryPage" v-bind="$props" />
</template>
