<script setup lang="ts">
import { Button } from '@genie/ui/components/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { __ } from '@/i18n';
import { answer, asking } from '@/unsaved';

/**
 * Leave Without Saving? (CDP prototype v1.1 `shell.js` `__leave`), asked by `@/unsaved` for every editor on the page.
 * The layout holds the one dialog. It is drawn only while asked, so it opens over a sheet that asks it too. Leave is
 * the design system's solid destructive button, as the prototype's `danger-solid`, beside its outline one.
 */
</script>

<template>
    <Dialog v-if="asking" :open="true" @update:open="(open) => open || answer(false)">
        <DialogContent class="sm:max-w-[400px]" data-test="leave-dialog">
            <DialogHeader>
                <DialogTitle>{{ __('Leave Without Saving?') }}</DialogTitle>
                <DialogDescription>{{ __('Your changes on this page will be lost.') }}</DialogDescription>
            </DialogHeader>
            <div class="flex justify-end gap-2">
                <Button type="button" variant="outline" data-test="keep-editing" @click="answer(false)">{{ __('Keep Editing') }}</Button>
                <Button type="button" variant="destructive" data-test="leave-page" @click="answer(true)">{{ __('Leave') }}</Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
