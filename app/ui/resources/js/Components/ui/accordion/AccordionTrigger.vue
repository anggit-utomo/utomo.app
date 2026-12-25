<script setup lang="ts">
import type { AccordionTriggerProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { ChevronDown, ChevronUp } from "@lucide/vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AccordionHeader, AccordionTrigger, useForwardProps } from "reka-ui"

const props = defineProps<AccordionTriggerProps & { class?: HTMLAttributes["class"] }>()
const delegatedProps = reactiveOmit(props, "class")
const forwardedProps = useForwardProps(delegatedProps)
</script>

<template>
  <AccordionHeader class="flex">
    <AccordionTrigger
      data-slot="accordion-trigger"
      v-bind="forwardedProps"
      :class="
        cn(
          'group/accordion-trigger relative flex flex-1 items-start justify-between gap-4 rounded-md py-4 text-left text-sm font-medium transition-colors duration-150 ease-out outline-none hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-disabled:pointer-events-none aria-disabled:opacity-60',
          props.class,
        )
      "
    >
      <slot />
      <span class="pointer-events-none ml-auto grid shrink-0 *:[grid-area:1/1]">
        <ChevronDown class="size-4 shrink-0 text-muted-foreground transition-[opacity,filter] duration-200 ease-out group-data-[state=open]/accordion-trigger:opacity-0 group-data-[state=open]/accordion-trigger:blur-[4px] motion-reduce:transition-none" />
        <ChevronUp class="size-4 shrink-0 text-foreground opacity-0 blur-[4px] transition-[opacity,filter] duration-200 ease-out group-data-[state=open]/accordion-trigger:opacity-100 group-data-[state=open]/accordion-trigger:blur-none motion-reduce:transition-none" />
      </span>
    </AccordionTrigger>
  </AccordionHeader>
</template>
