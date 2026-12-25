<script setup lang="ts">
import type { ToggleGroupItemProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import type { ToggleVariants } from "@/components/ui/toggle"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { ToggleGroupItem, useForwardProps } from "reka-ui"
import { inject } from "vue"
import { toggleVariants } from "@/components/ui/toggle"

const props = withDefaults(
  defineProps<ToggleGroupItemProps & {
    variant?: ToggleVariants["variant"]
    size?: ToggleVariants["size"]
    class?: HTMLAttributes["class"]
  }>(),
  {
    variant: "default",
    size: "default",
  },
)

const context = inject<{
  variant?: ToggleVariants["variant"]
  size?: ToggleVariants["size"]
  spacing?: number
}>("toggleGroup", {})

const delegatedProps = reactiveOmit(props, "class", "variant", "size")
const forwardedProps = useForwardProps(delegatedProps)
</script>

<template>
  <ToggleGroupItem
    data-slot="toggle-group-item"
    :data-variant="context.variant || props.variant"
    :data-size="context.size || props.size"
    :data-spacing="context.spacing"
    v-bind="forwardedProps"
    :class="
      cn(
        'shrink-0 focus:z-10 focus-visible:z-10 group-data-[spacing=0]/toggle-group:px-2 group-data-[spacing=0]/toggle-group:data-[state=off]:bg-transparent group-data-[spacing=0]/toggle-group:data-[state=off]:text-muted-foreground group-data-[spacing=0]/toggle-group:data-[state=off]:shadow-none group-data-[spacing=0]/toggle-group:data-[state=off]:hover:bg-accent group-data-[spacing=0]/toggle-group:data-[state=off]:hover:text-foreground group-data-[spacing=0]/toggle-group:data-[state=on]:bg-secondary group-data-[spacing=0]/toggle-group:data-[state=on]:text-foreground group-data-[spacing=0]/toggle-group:data-[state=on]:shadow-button',
        toggleVariants({
          variant: context.variant || props.variant,
          size: context.size || props.size,
        }),
        props.class,
      )
    "
  >
    <slot />
  </ToggleGroupItem>
</template>
