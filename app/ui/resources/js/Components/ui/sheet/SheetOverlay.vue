<script setup lang="ts">
import type { DialogOverlayProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { DialogOverlay } from "reka-ui"

const props = defineProps<DialogOverlayProps & { class?: HTMLAttributes["class"] }>()
const delegatedProps = reactiveOmit(props, "class")
</script>

<template>
  <DialogOverlay
    data-slot="sheet-overlay"
    v-bind="delegatedProps"
    :class="
      cn(
        'fixed inset-0 bg-black/30 transition-opacity duration-200 ease-out starting:opacity-0 supports-backdrop-filter:backdrop-blur-[2px] dark:bg-black/90 data-[state=closed]:opacity-0',
        props.class,
      )
    "
  />
</template>
