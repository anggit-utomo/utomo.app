<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { cn } from "cn"

const props = defineProps<{
  errors?: Array<{ message?: string } | string | undefined>
  class?: HTMLAttributes["class"]
}>()
</script>

<template>
  <div
    role="alert"
    data-slot="field-error"
    :class="cn('text-xs leading-4 font-medium text-destructive', props.class)"
  >
    <slot>
      <template v-if="props.errors && props.errors.length === 1">
        {{ typeof props.errors[0] === "string" ? props.errors[0] : props.errors[0]?.message }}
      </template>
      <ul v-else-if="props.errors && props.errors.length > 1" class="ml-4 flex list-disc flex-col gap-1">
        <li v-for="(err, idx) in props.errors" :key="idx">
          {{ typeof err === "string" ? err : err?.message }}
        </li>
      </ul>
    </slot>
  </div>
</template>
