<script setup lang="ts">
import type { ToasterProps } from "vue-sonner"
import {
  AlertTriangle,
  CheckCircle2,
  Info,
  Loader2,
  XCircle,
} from "@lucide/vue"
import { Toaster as Sonner } from "vue-sonner"

const props = defineProps<ToasterProps>()
</script>

<template>
  <Sonner
    class="toaster group"
    :duration="6000"
    :style="{
      fontFamily: 'var(--font-sans)',
      '--normal-bg': 'var(--popover)',
      '--normal-text': 'var(--popover-foreground)',
      '--normal-border': 'transparent',
      '--border-radius': 'var(--radius)',
    }"
    :toast-options="{
      classes: {
        toast: 'gap-1.5! px-3.5! py-3! text-sm! leading-5! tracking-normal shadow-menu! focus-visible:outline-2! focus-visible:outline-offset-2! focus-visible:outline-ring!',
        title: 'font-medium! text-popover-foreground!',
        description: 'text-muted-foreground!',
        actionButton: 'h-7! rounded-md! bg-primary! px-2.5! text-xs! text-primary-foreground! shadow-primary!',
        cancelButton: 'h-7! rounded-md! bg-secondary! px-2.5! text-xs! text-secondary-foreground! shadow-button!',
      },
    }"
    v-bind="props"
  >
    <template #success-icon>
      <CheckCircle2 class="size-4 text-green-600 dark:text-green-400" />
    </template>
    <template #info-icon>
      <Info class="size-4 text-blue-600 dark:text-blue-400" />
    </template>
    <template #warning-icon>
      <AlertTriangle class="size-4 text-amber-600 dark:text-amber-400" />
    </template>
    <template #error-icon>
      <XCircle class="size-4 text-destructive" />
    </template>
    <template #loading-icon>
      <Loader2 class="size-4 animate-spin text-muted-foreground motion-reduce:animate-none" />
    </template>
  </Sonner>
</template>
