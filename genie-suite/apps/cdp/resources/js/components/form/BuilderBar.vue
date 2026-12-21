<script setup lang="ts">
/**
 * A builder's action bar (CDP prototype v1.1 `builder-frame.js` `BFRAME.bar`, Wave 3's one-screen editor): pinned
 * under the top bar while the page scrolls, naming the record on the left (its tile, name and chips) and holding the
 * save state and every action on the right, so the page never builds a second row of actions.
 */
</script>

<template>
    <div class="step-bar bbar" data-test="builder-bar">
        <div class="bbar-l"><slot name="left" /></div>
        <div class="bbar-r"><slot /></div>
    </div>
</template>
