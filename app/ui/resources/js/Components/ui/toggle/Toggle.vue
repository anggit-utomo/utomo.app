<script setup lang="ts">
import type { ToggleEmits, ToggleProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import type { ToggleVariants } from "."
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { Toggle, useForwardPropsEmits } from "reka-ui"
import { toggleVariants } from "."

const props = withDefaults(
  defineProps<ToggleProps & {
    variant?: ToggleVariants["variant"]
    size?: ToggleVariants["size"]
    class?: HTMLAttributes["class"]
  }>(),
  {
    variant: "default",
    size: "default",
  },
)
const emits = defineEmits<ToggleEmits>()

const delegatedProps = reactiveOmit(props, "class", "variant", "size")
const forwarded = useForwardPropsEmits(delegatedProps, emits)
</script>

<template>
  <Toggle
    data-slot="toggle"
    v-bind="forwarded"
    :class="cn(toggleVariants({ variant: props.variant, size: props.size }), props.class)"
  >
    <slot />
  </Toggle>
</template>
