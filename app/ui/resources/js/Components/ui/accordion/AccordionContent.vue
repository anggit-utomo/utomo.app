<script setup lang="ts">
import type { AccordionContentProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AccordionContent } from "reka-ui"

const props = defineProps<AccordionContentProps & { class?: HTMLAttributes["class"] }>()
const delegatedProps = reactiveOmit(props, "class")
</script>

<template>
  <AccordionContent
    data-slot="accordion-content"
    v-bind="delegatedProps"
    class="overflow-hidden text-sm transition-[height,opacity] duration-300 ease-out motion-reduce:transition-none"
  >
    <div :class="cn('pt-0 pb-4 [&_a]:link-underline [&_a]:hover:text-foreground [&_p:not(:last-child)]:mb-4', props.class)">
      <slot />
    </div>
  </AccordionContent>
</template>
