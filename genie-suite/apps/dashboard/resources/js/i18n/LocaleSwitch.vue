<script setup lang="ts">
import { LocaleSwitch } from '@genie/i18n';
import { __, locales } from '@/i18n';
</script>

<template>
    <LocaleSwitch :locales="locales" :label="__('Language')" />
</template>
