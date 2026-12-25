<script setup lang="ts">
import type { ToggleGroupRootEmits, ToggleGroupRootProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import type { ToggleVariants } from "@/components/ui/toggle"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { ToggleGroupRoot, useForwardPropsEmits } from "reka-ui"
import { provide } from "vue"

const props = withDefaults(
  defineProps<ToggleGroupRootProps & {
    variant?: ToggleVariants["variant"]
    size?: ToggleVariants["size"]
    spacing?: number
    class?: HTMLAttributes["class"]
  }>(),
  {
    variant: "default",
    size: "default",
    spacing: 2,
  },
)
const emits = defineEmits<ToggleGroupRootEmits>()

provide("toggleGroup", {
  variant: props.variant,
  size: props.size,
  spacing: props.spacing,
})

const delegatedProps = reactiveOmit(props, "class", "variant", "size", "spacing")
const forwarded = useForwardPropsEmits(delegatedProps, emits)
</script>

<template>
  <ToggleGroupRoot
    data-slot="toggle-group"
    :data-variant="props.variant"
    :data-size="props.size"
    :data-spacing="props.spacing"
    :style="{ '--gap': props.spacing }"
    v-bind="forwarded"
    :class="
      cn(
        'group/toggle-group relative isolate flex w-fit flex-row items-center gap-[--spacing(var(--gap))] rounded-md data-[spacing=0]:rounded-lg data-[spacing=0]:bg-muted data-[spacing=0]:p-[3px] data-[orientation=vertical]:flex-col data-[orientation=vertical]:items-stretch',
        props.class,
      )
    "
  >
    <slot />
  </ToggleGroupRoot>
</template>
