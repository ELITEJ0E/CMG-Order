<script setup lang="ts">
import { IconLayoutSidebar } from '@tabler/icons-vue'
import type { HTMLAttributes } from "vue"
import { cn } from "../../lib/utils"
import { Button } from '../button'
import { useSidebar } from "./utils"

const props = withDefaults(defineProps<{
  class?: HTMLAttributes["class"]
  /** Accessible name, already translated. */
  label?: string
}>(), {
  label: "Toggle Sidebar",
})

const { toggleSidebar } = useSidebar()
</script>

<template>
  <Button
    data-sidebar="trigger"
    data-slot="sidebar-trigger"
    variant="ghost"
    size="icon"
    :class="cn('h-7 w-7', props.class)"
    @click="toggleSidebar"
  >
    <IconLayoutSidebar />
    <span class="sr-only">{{ label }}</span>
  </Button>
</template>
