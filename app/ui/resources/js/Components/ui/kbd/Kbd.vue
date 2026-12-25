<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <kbd
    data-slot="kbd"
    :class="
      cn(
        'pointer-events-none inline-flex h-[18px] w-fit min-w-[18px] items-center justify-center gap-1 rounded-[3px] bg-secondary px-1 font-sans text-xs font-medium text-muted-foreground shadow-button select-none in-data-[slot=tooltip-content]:bg-primary-foreground/20 in-data-[slot=tooltip-content]:text-primary-foreground in-data-[slot=tooltip-content]:shadow-none dark:in-data-[slot=tooltip-content]:bg-primary-foreground/10 [&_svg:not([class*=\'size-\'])]:size-3',
        props.class,
      )
    "
  >
    <slot />
  </kbd>
</template>
