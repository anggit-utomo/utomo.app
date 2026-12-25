<script setup lang="ts">
import type { ButtonVariants } from '@/components/ui/button'
import type { AlertDialogActionProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { cn } from "cn"
import { AlertDialogAction } from "reka-ui"
import { buttonVariants } from '@/components/ui/button'

const props = defineProps<AlertDialogActionProps & {
  class?: HTMLAttributes["class"]
  variant?: ButtonVariants["variant"]
}>()

const delegatedProps = reactiveOmit(props, "class", "variant")
</script>

<template>
  <AlertDialogAction
    v-bind="delegatedProps"
    :class="cn(
      buttonVariants({ variant: props.variant }),
      props.variant === 'destructive' && 'bg-red-600 text-white shadow-primary hover:bg-red-700 dark:bg-red-600 dark:hover:bg-red-500',
      props.class,
    )"
  >
    <slot />
  </AlertDialogAction>
</template>
