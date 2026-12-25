<script setup lang="ts">
import type { AccordionRootEmits, AccordionRootProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AccordionRoot, useForwardPropsEmits } from "reka-ui"

const props = withDefaults(
  defineProps<AccordionRootProps & { class?: HTMLAttributes["class"] }>(),
  {
    collapsible: true,
  },
)
const emits = defineEmits<AccordionRootEmits>()

const delegatedProps = reactiveOmit(props, "class")
const forwarded = useForwardPropsEmits(delegatedProps, emits)
</script>

<template>
  <AccordionRoot
    data-slot="accordion"
    v-bind="forwarded"
    :class="cn('flex w-full flex-col', props.class)"
  >
    <slot />
  </AccordionRoot>
</template>
